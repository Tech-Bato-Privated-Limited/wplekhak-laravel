<?php

namespace WPLekhak\Laravel;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use WPLekhak\Laravel\Contracts\PostHandler;
use WPLekhak\Laravel\Events\ArticleSaved;
use WPLekhak\Laravel\Events\ArticleUnpublished;

/**
 * Saves WPLekhak articles into any Eloquent post model, using the mapping in
 * config/wplekhak.php (filled in by `php artisan wplekhak:install`).
 */
class PostMapper implements PostHandler
{
    public function store(array $payload): array
    {
        // The same article (uuid) never creates two posts.
        $post = $this->findByUuid($payload['uuid']);
        $created = $post === null;
        $post ??= $this->newModel();

        if ($created) {
            $post->forceFill($this->config('defaults', []));
        }

        $this->fill($post, $payload);
        $post->save();
        $this->afterSave($post, $payload);
        $this->rememberUuid($payload['uuid'], $post);
        event(new ArticleSaved($post, $payload, $created));

        return $this->result($post);
    }

    public function update(string|int $id, array $payload): array
    {
        $post = $this->newModel()->newQuery()->findOrFail($id);

        $this->fill($post, $payload);
        $post->save();
        $this->afterSave($post, $payload);
        event(new ArticleSaved($post, $payload, false));

        return $this->result($post);
    }

    public function destroy(string|int $id): void
    {
        $post = $this->newModel()->newQuery()->findOrFail($id);

        // "Unpublish" = back to draft when the site can store that; otherwise delete.
        if ($column = $this->field('status')) {
            $post->forceFill([$column => $this->config('status_values.draft', 'draft')])->save();
        } elseif ($column = $this->field('published_flag')) {
            $post->forceFill([$column => false])->save();
        } else {
            $post->delete();
        }

        event(new ArticleUnpublished($id));
    }

    public function categories(): array
    {
        $model = $this->config('category.model');

        if (! $model || ! class_exists($model)) {
            return [];
        }

        $column = $this->config('category.match_column', 'name');

        return $model::query()->orderBy($column)->limit(500)->pluck($column)
            ->map(fn ($name) => is_array($name) ? (string) reset($name) : (string) $name)->all();
    }

    private function fill(Model $post, array $p): void
    {
        $publishing = ($p['status'] ?? 'draft') === 'publish';

        $map = [
            'uuid' => $p['uuid'] ?? null,
            'title' => $p['title'] ?? null,
            'slug' => $this->uniqueSlug($post, $p['slug'] ?? null, $p['title'] ?? ''),
            'body_html' => ContentComposer::compose($p, ! $this->field('summary'), ! $this->field('faq')),
            'excerpt' => $p['excerpt'] ?? null,
            'summary' => $this->maybeJson($post, 'summary', $p['summary'] ?? []),
            'faq' => $this->maybeJson($post, 'faq', $p['faq'] ?? []),
            'meta_title' => $p['meta_title'] ?? null,
            'meta_description' => $p['meta_description'] ?? null,
            'status' => $this->config('status_values.'.($p['status'] ?? 'draft'), $p['status'] ?? 'draft'),
            'published_flag' => $publishing,
            'publish_at' => $this->publishAt($p, $post),
            'language' => $p['language'] ?? null,
            'category' => $p['category'] ?? null,          // a plain text column (relations: see 'category')
            'tags' => $this->maybeJson($post, 'tags', $p['tags'] ?? []),
        ];

        $locale = $p['language'] ?? app()->getLocale();
        $translatable = method_exists($post, 'getTranslatableAttributes') ? $post->getTranslatableAttributes() : [];

        foreach ($map as $key => $value) {
            if (! $column = $this->field($key)) {
                continue;
            }

            // spatie/laravel-translatable: store the text under the article's language.
            if (in_array($column, $translatable, true) && method_exists($post, 'setTranslation')) {
                $post->setTranslation($column, $locale, $value);
            } else {
                $post->forceFill([$column => $value]);
            }
        }

        if (($column = $this->config('image.field')) && ! empty($p['image']['url'])) {
            $image = $this->config('image.store', 'download') === 'url'
                ? $p['image']['url']
                : $this->downloadImage($p['image']['url'], $p['uuid']);
            $post->forceFill([$column => $image ?? $post->getAttribute($column)]);
        }
    }

    private function afterSave(Model $post, array $p): void
    {
        $this->syncCategory($post, $p);
        $this->syncTags($post, $p);

        // spatie/laravel-medialibrary
        if (($collection = $this->config('image.media_collection')) && ! empty($p['image']['url']) && method_exists($post, 'addMediaFromUrl')) {
            try {
                $post->clearMediaCollection($collection);
                $post->addMediaFromUrl($p['image']['url'])->toMediaCollection($collection);
            } catch (Throwable $e) {
                report($e); // the post itself is saved; only the image failed
            }
        }
    }

    private function syncCategory(Model $post, array $p): void
    {
        $relation = $this->config('category.relation');
        $model = $this->config('category.model');

        if (! $relation || ! $model || empty($p['category']) || ! method_exists($post, $relation)) {
            return;
        }

        $column = $this->config('category.match_column', 'name');
        $category = $this->findNamed($model, $column, $p['category'])
            ?? ($this->config('category.create_missing', true) ? $this->createNamed($model, $column, $p['category']) : null);

        if (! $category) {
            return;
        }

        $related = $post->{$relation}();
        if (method_exists($related, 'associate')) {
            $related->associate($category);
            $post->save();
        } elseif (method_exists($related, 'syncWithoutDetaching')) {
            $related->syncWithoutDetaching([$category->getKey()]); // categories as a many-to-many
        }
    }

    private function syncTags(Model $post, array $p): void
    {
        $relation = $this->config('tags.relation');
        $model = $this->config('tags.model');

        if (! $relation || ! $model || ! isset($p['tags']) || ! method_exists($post, $relation)) {
            return;
        }

        $column = $this->config('tags.match_column', 'name');
        $ids = collect($p['tags'])->filter()->map(
            fn ($name) => ($this->findNamed($model, $column, $name) ?? $this->createNamed($model, $column, $name))->getKey()
        )->all();

        $post->{$relation}()->sync($ids);
    }

    private function findNamed(string $model, string $column, string $name): ?Model
    {
        $query = $model::query();
        $instance = new $model;

        // Translatable names are JSON: match the name in any language.
        if (method_exists($instance, 'getTranslatableAttributes') && in_array($column, $instance->getTranslatableAttributes(), true)) {
            return $query->where($column, 'like', '%'.json_encode($name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).'%')->first();
        }

        return $query->where($column, $name)->first();
    }

    private function createNamed(string $modelClass, string $column, string $name): Model
    {
        /** @var Model $model */
        $model = new $modelClass;

        if (method_exists($model, 'setTranslation') && in_array($column, $model->getTranslatableAttributes(), true)) {
            $model->setTranslation($column, app()->getLocale(), $name);
        } else {
            $model->forceFill([$column => $name]);
        }

        if ($column !== 'slug' && Schema::hasColumn($model->getTable(), 'slug')) {
            $model->forceFill(['slug' => Str::slug(Str::ascii($name)) ?: Str::lower(Str::random(8))]);
        }

        $model->save();

        return $model;
    }

    private function uniqueSlug(Model $post, ?string $slug, string $title): ?string
    {
        $column = $this->field('slug');
        if (! $column) {
            return null;
        }

        $base = Str::limit(Str::slug($slug ?: Str::ascii($title)) ?: Str::lower(Str::random(8)), 180, '');
        $candidate = $base;
        $i = 2;

        while ($post->newQuery()
            ->where($column, $candidate)
            ->when($post->exists, fn ($q) => $q->whereKeyNot($post->getKey()))
            ->exists()) {
            $candidate = "{$base}-{$i}";
            $i++;
        }

        return $candidate;
    }

    private function publishAt(array $p, Model $post): ?Carbon
    {
        if (! empty($p['publish_at'])) {
            return Carbon::parse($p['publish_at']);
        }

        if (($p['status'] ?? 'draft') !== 'publish') {
            return null;
        }

        // Keep the first publish date when an update is sent.
        $column = $this->field('publish_at');
        $existing = $column ? $post->getAttribute($column) : null;

        return $existing ? Carbon::parse($existing) : now();
    }

    private function maybeJson(Model $post, string $key, array $value): mixed
    {
        $column = $this->field($key);

        // A cast column (array/json) takes the array; a plain one gets JSON text.
        return $column && $post->hasCast($column) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    private function downloadImage(string $url, string $uuid): ?string
    {
        try {
            $response = Http::timeout(30)->get($url);
        } catch (Throwable) {
            return null;
        }

        $type = (string) $response->header('Content-Type');
        if (! $response->successful() || ! str_starts_with($type, 'image/') || strlen($response->body()) > 10 * 1024 * 1024) {
            return null;
        }

        $extension = match (true) {
            str_contains($type, 'png') => 'png',
            str_contains($type, 'webp') => 'webp',
            str_contains($type, 'gif') => 'gif',
            default => 'jpg',
        };

        $path = trim((string) $this->config('image.directory', 'wplekhak'), '/').'/'.Str::slug($uuid).".{$extension}";
        Storage::disk($this->config('image.disk', 'public'))->put($path, $response->body());

        return $path;
    }

    private function findByUuid(string $uuid): ?Model
    {
        if ($column = $this->field('uuid')) {
            return $this->newModel()->newQuery()->where($column, $uuid)->first();
        }

        $id = Cache::get("wplekhak:uuid:{$uuid}");

        return $id ? $this->newModel()->newQuery()->find($id) : null;
    }

    private function rememberUuid(string $uuid, Model $post): void
    {
        if (! $this->field('uuid')) {
            Cache::put("wplekhak:uuid:{$uuid}", $post->getKey(), now()->addDays(365));
        }
    }

    private function result(Model $post): array
    {
        $slug = ($column = $this->field('slug')) ? (string) $post->getAttribute($column) : '';
        $route = $this->config('url_route');
        $pattern = (string) $this->config('url_pattern', '');

        $url = match (true) {
            $route && Route::has($route) => route($route, $slug !== '' ? $slug : $post->getKey()),
            $pattern !== '' => url(strtr($pattern, ['{slug}' => $slug, '{id}' => (string) $post->getKey()])),
            default => null,
        };

        return ['id' => $post->getKey(), 'url' => $url];
    }

    private function newModel(): Model
    {
        $class = $this->config('model');

        if (! $class || ! class_exists($class)) {
            throw new RuntimeException("Post model [{$class}] not found. Run `php artisan wplekhak:install`.");
        }

        return new $class;
    }

    private function field(string $key): ?string
    {
        return $this->config("fields.{$key}");
    }

    private function config(string $key, mixed $default = null): mixed
    {
        return config("wplekhak.{$key}", $default);
    }
}
