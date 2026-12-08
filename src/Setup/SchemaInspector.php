<?php

namespace WPLekhak\Laravel\Setup;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionMethod;
use Throwable;
use WPLekhak\Laravel\Models\Post as BuiltInPost;

/**
 * Looks at this site's code and database to find the posts model and match
 * its columns to WPLekhak's fields, so most sites need no manual mapping.
 */
class SchemaInspector
{
    /** Column names, most likely first, for each WPLekhak field. */
    public const SYNONYMS = [
        'uuid' => ['wplekhak_uuid', 'autowriter_uuid', 'external_id', 'source_uuid'],
        'title' => ['title', 'post_title', 'name', 'heading', 'headline'],
        'slug' => ['slug', 'post_name', 'permalink', 'url_slug', 'seo_slug'],
        'body_html' => ['content', 'body', 'post_content', 'description', 'details', 'html', 'text', 'article', 'content_html', 'body_html'],
        'excerpt' => ['excerpt', 'post_excerpt', 'summary', 'short_description', 'intro', 'teaser', 'lead', 'subtitle'],
        'summary' => ['key_points', 'summary_points', 'highlights'],
        'faq' => ['faq', 'faqs'],
        'meta_title' => ['meta_title', 'seo_title', 'og_title'],
        'meta_description' => ['meta_description', 'seo_description', 'meta_desc', 'og_description'],
        'status' => ['status', 'post_status', 'state'],
        'published_flag' => ['is_published', 'published', 'is_active', 'active', 'is_live', 'is_visible', 'visible', 'is_public'],
        'publish_at' => ['published_at', 'publish_at', 'publish_date', 'published_on', 'posted_at', 'post_date', 'date'],
        'language' => ['language', 'locale', 'lang'],
        'category' => ['category', 'category_name'],
        'tags' => ['tags'],
    ];

    public const IMAGE_COLUMNS = ['featured_image', 'image', 'thumbnail', 'cover_image', 'cover', 'banner', 'photo', 'image_url', 'thumbnail_url', 'featured_image_url', 'og_image'];

    public const AUTHOR_COLUMNS = ['user_id', 'author_id', 'created_by', 'admin_id', 'writer_id'];

    private const MODEL_NAMES = ['Post', 'BlogPost', 'Article', 'Blog', 'News', 'NewsItem', 'Story', 'Content', 'Entry'];

    /**
     * Eloquent models in app/ that look like posts, best first.
     *
     * @return list<array{class: string, table: string, score: int}>
     */
    public function candidates(): array
    {
        $found = [];

        foreach ($this->modelClasses() as $class) {
            try {
                $model = new $class;
                $table = $model->getTable();
                if (! Schema::hasTable($table)) {
                    continue;
                }
                $columns = Schema::getColumnListing($table);
            } catch (Throwable) {
                continue;
            }

            $score = (in_array(class_basename($class), self::MODEL_NAMES, true) ? 5 : 0)
                + ($this->pick($columns, 'title') ? 3 : 0)
                + ($this->pick($columns, 'body_html') ? 3 : 0)
                + ($this->pick($columns, 'slug') ? 1 : 0)
                + ($this->pick($columns, 'publish_at') || $this->pick($columns, 'status') ? 1 : 0);

            // Needs at least a title and a body to hold an article.
            if ($this->pick($columns, 'title') && $this->pick($columns, 'body_html')) {
                $found[] = ['class' => $class, 'table' => $table, 'score' => $score];
            }
        }

        usort($found, fn ($a, $b) => $b['score'] <=> $a['score']);

        return $found;
    }

    /**
     * A full mapping (the config/wplekhak.php values) for a model, plus notes.
     *
     * @return array{config: array, notes: list<string>, required: list<string>}
     */
    public function mappingFor(string $class): array
    {
        /** @var Model $model */
        $model = new $class;
        $table = $model->getTable();
        $columns = Schema::getColumnListing($table);
        $notes = [];

        $fields = [];
        foreach (array_keys(self::SYNONYMS) as $field) {
            $fields[$field] = $this->pick($columns, $field, exclude: array_filter($fields));
        }

        // A text status and a true/false flag both work; prefer the text status.
        if ($fields['status'] && $this->isBoolean($table, $fields['status'])) {
            $fields['published_flag'] ??= $fields['status'];
            $fields['status'] = null;
        }
        if ($fields['status']) {
            $fields['published_flag'] = null;
        }
        if ($fields['published_flag'] && ! $this->isBoolean($table, $fields['published_flag'])) {
            $fields['published_flag'] = null;
        }
        if (! $fields['status'] && ! $fields['published_flag']) {
            $notes[] = $fields['publish_at']
                ? "No status column: drafts are saved with an empty {$fields['publish_at']}."
                : 'No status or publish-date column: every article is saved as it is (drafts included).';
        }

        $image = collect(self::IMAGE_COLUMNS)->first(fn ($c) => in_array($c, $columns, true));
        $relations = $this->relations($model);

        $category = collect(['category', 'categories', 'postCategory', 'blogCategory'])
            ->first(fn ($name) => isset($relations[$name]));
        $tags = collect(['tags', 'postTags', 'keywords'])->first(fn ($name) => isset($relations[$name]) && $relations[$name]['type'] === 'many');
        // A relation wins over a plain column of the same idea.
        if ($category) {
            $fields['category'] = null;
        }
        if ($tags) {
            $fields['tags'] = null;
        }

        $config = [
            'model' => $class,
            'fields' => $fields,
            'status_values' => $this->statusValues($table, $fields['status']),
            'category' => [
                'relation' => $category,
                'model' => $category ? $relations[$category]['related'] : null,
                'match_column' => $category ? $this->nameColumn($relations[$category]['related']) : 'name',
                'create_missing' => true,
            ],
            'tags' => [
                'relation' => $tags,
                'model' => $tags ? $relations[$tags]['related'] : null,
                'match_column' => $tags ? $this->nameColumn($relations[$tags]['related']) : 'name',
            ],
            'image' => ['field' => $image, 'store' => $image && str_ends_with($image, '_url') ? 'url' : 'download', 'disk' => 'public', 'directory' => 'wplekhak', 'media_collection' => null],
            'defaults' => [],
        ];

        if (method_exists($model, 'getTranslatableAttributes')) {
            $notes[] = 'Translatable columns found (spatie/laravel-translatable): text is saved under the article\'s language.';
        }

        return ['config' => $config, 'notes' => $notes, 'required' => $this->requiredColumns($table, $config)];
    }

    /**
     * Columns that must have a value but get none from the mapping (e.g. user_id).
     *
     * @return list<string>
     */
    public function requiredColumns(string $table, array $config): array
    {
        $mapped = array_merge(array_values(array_filter($config['fields'])), array_keys($config['defaults'] ?? []), array_filter([$config['image']['field'] ?? null]));
        if ($config['category']['relation'] ?? null) {
            $mapped[] = Str::snake($config['category']['relation']).'_id';
        }

        try {
            $columns = method_exists(Schema::getFacadeRoot(), 'getColumns') ? Schema::getColumns($table) : [];
        } catch (Throwable) {
            $columns = [];
        }

        return collect($columns)
            ->filter(fn ($c) => ! $c['nullable'] && $c['default'] === null && ! ($c['auto_increment'] ?? false))
            ->pluck('name')
            ->reject(fn ($name) => in_array($name, [...$mapped, 'id', 'uuid', 'created_at', 'updated_at'], true))
            ->values()->all();
    }

    /**
     * Problems with the current configuration (empty = all good).
     *
     * @return list<string>
     */
    public function problems(): array
    {
        if (config('wplekhak.handler')) {
            return class_exists(config('wplekhak.handler')) ? [] : ['The custom handler class '.config('wplekhak.handler').' does not exist.'];
        }

        $problems = [];
        if ((string) config('wplekhak.secret') === '') {
            $problems[] = 'WPLEKHAK_SECRET is not set in .env.';
        }

        $class = config('wplekhak.model');
        if (! $class || ! class_exists($class)) {
            return [...$problems, "The post model {$class} does not exist. Run php artisan wplekhak:install."];
        }

        $table = (new $class)->getTable();
        if (! Schema::hasTable($table)) {
            return [...$problems, "The table {$table} does not exist. Run php artisan migrate."];
        }

        $columns = Schema::getColumnListing($table);
        foreach (array_filter((array) config('wplekhak.fields')) as $field => $column) {
            if (! in_array($column, $columns, true)) {
                $problems[] = "Column {$table}.{$column} (for {$field}) does not exist.";
            }
        }
        if (! config('wplekhak.fields.title') || ! config('wplekhak.fields.body_html')) {
            $problems[] = 'A title and a body column are required.';
        }
        if (($image = config('wplekhak.image.field')) && ! in_array($image, $columns, true)) {
            $problems[] = "Image column {$table}.{$image} does not exist.";
        }
        foreach ($this->requiredColumns($table, config('wplekhak')) as $column) {
            $problems[] = "Column {$table}.{$column} must have a value: add it to 'defaults' in config/wplekhak.php.";
        }

        return $problems;
    }

    /** The first column that matches a field's usual names. */
    public function pick(array $columns, string $field, array $exclude = []): ?string
    {
        foreach (self::SYNONYMS[$field] as $name) {
            if (in_array($name, $columns, true) && ! in_array($name, $exclude, true)) {
                return $name;
            }
        }

        return null;
    }

    /** @return list<class-string<Model>> */
    private function modelClasses(): array
    {
        $classes = [];
        $base = app()->getNamespace();

        $files = [
            ...(File::isDirectory(app_path('Models')) ? File::allFiles(app_path('Models')) : []),
            ...File::files(app_path()),
        ];

        foreach ($files as $file) {
            {
                $relative = Str::after($file->getPathname(), app_path().DIRECTORY_SEPARATOR);
                $class = $base.str_replace([DIRECTORY_SEPARATOR, '.php'], ['\\', ''], $relative);

                try {
                    if (class_exists($class) && is_subclass_of($class, Model::class) && ! (new ReflectionClass($class))->isAbstract()) {
                        $classes[] = $class;
                    }
                } catch (Throwable) {
                    // A file that is not a loadable class.
                }
            }
        }

        if (class_exists(BuiltInPost::class)) {
            $classes[] = BuiltInPost::class;
        }

        return array_values(array_unique($classes));
    }

    /** @return array<string, array{type: string, related: string}> */
    private function relations(Model $model): array
    {
        $relations = [];

        foreach ((new ReflectionClass($model))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $type = (string) $method->getReturnType();
            $typed = is_a($type, BelongsTo::class, true) || is_a($type, BelongsToMany::class, true);
            // Older models often have no return types: try the usual relation names.
            $usual = $type === '' && in_array($method->getName(), ['category', 'categories', 'postCategory', 'blogCategory', 'tags', 'postTags'], true);
            if ($method->getNumberOfParameters() > 0 || $method->class === Model::class || ! ($typed || $usual)) {
                continue;
            }

            try {
                $relation = $model->{$method->getName()}();
                if (! $relation instanceof BelongsTo && ! $relation instanceof BelongsToMany) {
                    continue;
                }
                $relations[$method->getName()] = [
                    'type' => $relation instanceof BelongsToMany ? 'many' : 'one',
                    'related' => get_class($relation->getRelated()),
                ];
            } catch (Throwable) {
                continue;
            }
        }

        return $relations;
    }

    private function nameColumn(string $class): string
    {
        try {
            $columns = Schema::getColumnListing((new $class)->getTable());
        } catch (Throwable) {
            return 'name';
        }

        return collect(['name', 'title', 'label', 'slug'])->first(fn ($c) => in_array($c, $columns, true)) ?? 'name';
    }

    private function isBoolean(string $table, string $column): bool
    {
        try {
            return in_array(strtolower(Schema::getColumnType($table, $column)), ['boolean', 'bool', 'tinyint', 'bit'], true);
        } catch (Throwable) {
            return false;
        }
    }

    /** Guess the stored words for draft/publish from the values already in the table. */
    private function statusValues(string $table, ?string $column): array
    {
        $values = ['draft' => 'draft', 'publish' => 'published'];
        if (! $column) {
            return $values;
        }

        try {
            $existing = \Illuminate\Support\Facades\DB::table($table)->distinct()->limit(20)->pluck($column)->map(fn ($v) => (string) $v)->all();
        } catch (Throwable) {
            return $values;
        }

        foreach (['publish' => ['published', 'publish', 'live', 'active', 'public', '1'], 'draft' => ['draft', 'pending', 'inactive', 'hidden', '0']] as $key => $options) {
            foreach ($options as $option) {
                if (in_array($option, $existing, true)) {
                    $values[$key] = is_numeric($option) ? (int) $option : $option;
                    break;
                }
            }
        }

        return $values;
    }
}
