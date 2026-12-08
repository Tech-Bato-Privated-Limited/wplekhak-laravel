<?php

namespace WPLekhak\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;
use WPLekhak\Laravel\Models\Post;
use WPLekhak\Laravel\Setup\SchemaInspector;

/**
 * One command to connect this site: makes the secret, finds the posts table and
 * matches its columns (or sets up the ready-made blog), and writes config/wplekhak.php.
 */
class InstallCommand extends Command
{
    protected $signature = 'wplekhak:install
        {--blog : Use the ready-made blog (a new wplekhak_posts table and /blog pages)}
        {--model= : Your post model class, e.g. App\\Models\\Post}
        {--force : Overwrite an existing config/wplekhak.php}
        {--config-path= : Where to write the config (default: config/wplekhak.php)}
        {--env-path= : The .env file to add the secret to (default: .env)}';

    protected $description = 'Connect this Laravel site to WPLekhak: finds your posts table and writes config/wplekhak.php';

    public function handle(SchemaInspector $inspector): int
    {
        $this->components->info('Connecting this site to WPLekhak');

        $configPath = $this->option('config-path') ?: config_path('wplekhak.php');
        if (File::exists($configPath) && ! $this->option('force')
            && ! ($this->input->isInteractive() && $this->confirm('config/wplekhak.php already exists. Replace it?', false))) {
            $this->components->warn('Kept the existing config/wplekhak.php (use --force to replace it).');

            return $this->call('wplekhak:check');
        }

        $secret = $this->sharedSecret();

        [$mapping, $notes] = $this->mapping($inspector);
        if ($mapping === null) {
            return self::FAILURE;
        }

        File::ensureDirectoryExists(dirname($configPath));
        File::put($configPath, $this->configFile($mapping));
        config(['wplekhak' => array_replace_recursive(config('wplekhak', []), $mapping, ['secret' => $secret])]);
        if (File::exists(app()->getCachedConfigPath())) {
            $this->callSilently('config:clear');
        }

        $this->newLine();
        $this->components->twoColumnDetail('<fg=green>Saved</>', str_replace(base_path().DIRECTORY_SEPARATOR, '', $configPath));
        foreach ($notes as $note) {
            $this->components->warn($note);
        }

        $problems = $inspector->problems();
        foreach ($problems as $problem) {
            $this->components->error($problem);
        }

        $this->newLine();
        $this->line('  <options=bold>Now, in WPLekhak:</> Sites → Add a site → <options=bold>Laravel</>');
        $this->components->twoColumnDetail('Site address', (string) config('app.url'));
        $this->components->twoColumnDetail('Shared secret', $secret);
        $this->components->twoColumnDetail('API path', (string) config('wplekhak.routes.prefix', 'api/wplekhak'));
        $this->line('  Then press <options=bold>Test connection</>.');

        return $problems ? self::FAILURE : self::SUCCESS;
    }

    /** The shared secret: kept from .env, or a new one added to it. */
    private function sharedSecret(): string
    {
        $envPath = $this->option('env-path') ?: app()->environmentFilePath();
        $env = File::exists($envPath) ? File::get($envPath) : '';

        if (preg_match('/^WPLEKHAK_SECRET=(.+)$/m', $env, $match) && trim($match[1], " \"'") !== '') {
            $this->components->twoColumnDetail('Secret', 'kept from .env');

            return trim($match[1], " \"'");
        }

        $secret = Str::random(48);
        File::put($envPath, rtrim($env).($env === '' ? '' : "\n\n")."# WPLekhak (same value as in WPLekhak → Sites)\nWPLEKHAK_SECRET={$secret}\n");
        $this->components->twoColumnDetail('Secret', 'new, added to .env as WPLEKHAK_SECRET');

        return $secret;
    }

    /** @return array{0: ?array, 1: list<string>} */
    private function mapping(SchemaInspector $inspector): array
    {
        if ($this->option('blog')) {
            return [$this->blogMapping(), []];
        }

        $class = $this->option('model');
        if (! $class) {
            $candidates = $inspector->candidates();
            $choices = array_map(fn ($c) => "{$c['class']} (table {$c['table']})", array_filter($candidates, fn ($c) => $c['class'] !== Post::class));
            $blog = 'The ready-made blog (new table wplekhak_posts, pages at /'.config('wplekhak.blog.prefix', 'blog').')';

            if (! $choices) {
                $this->components->warn('No posts table found in this app.');
                if ($this->input->isInteractive() && ! $this->confirm('Use the ready-made blog?', true)) {
                    $this->components->error('Nothing to save articles into. Create a posts model, or run again with --blog.');

                    return [null, []];
                }

                return [$this->blogMapping(), []];
            }

            $picked = $this->input->isInteractive()
                ? $this->choice('Where should WPLekhak articles be saved?', [...array_values($choices), $blog], 0)
                : array_values($choices)[0];

            if ($picked === $blog) {
                return [$this->blogMapping(), []];
            }
            $class = Str::before($picked, ' (');
        }

        if (! class_exists($class)) {
            $this->components->error("The model {$class} does not exist.");

            return [null, []];
        }

        $found = $inspector->mappingFor($class);
        $mapping = $found['config'];

        $this->newLine();
        $this->line('  <options=bold>Matched columns</> ('.(new $class)->getTable().')');
        foreach ($mapping['fields'] as $field => $column) {
            $this->components->twoColumnDetail($field, $column ? "<fg=green>{$column}</>" : '<fg=gray>—</>');
        }
        foreach (['category', 'tags'] as $relation) {
            if ($mapping[$relation]['relation']) {
                $this->components->twoColumnDetail("{$relation} (relation)", "<fg=green>{$mapping[$relation]['relation']}()</> → {$mapping[$relation]['model']}");
            }
        }
        if ($mapping['image']['field']) {
            $this->components->twoColumnDetail('image', "<fg=green>{$mapping['image']['field']}</>");
        }
        if ($mapping['fields']['status']) {
            $mapping['status_values'] = [
                'draft' => $this->askOrDefault('Value of the status column for a draft', (string) $mapping['status_values']['draft']),
                'publish' => $this->askOrDefault('Value of the status column for a published post', (string) $mapping['status_values']['publish']),
            ];
        }

        // Columns that must have a value (e.g. the author).
        foreach ($found['required'] as $column) {
            $suggested = in_array($column, SchemaInspector::AUTHOR_COLUMNS, true) ? $this->firstUserId() : null;
            $value = $this->askOrDefault("Every post needs a value for {$column}. What should new articles use?", $suggested === null ? null : (string) $suggested);
            if ($value !== null && $value !== '') {
                $mapping['defaults'][$column] = is_numeric($value) ? (int) $value : $value;
            }
        }

        $mapping += $this->postAddress();

        return [$mapping, $found['notes']];
    }

    private function blogMapping(): array
    {
        $target = database_path('migrations/2026_01_01_000000_create_wplekhak_posts_table.php');
        if (! File::exists($target) && ! Schema::hasTable('wplekhak_posts')) {
            File::copy(__DIR__.'/../../database/migrations/2026_01_01_000000_create_wplekhak_posts_table.php', $target);
            $this->components->twoColumnDetail('Migration', 'added (wplekhak_posts)');

            if ($this->input->isInteractive() && $this->confirm('Create the wplekhak_posts table now (php artisan migrate)?', true)) {
                $this->call('migrate', ['--path' => str_replace(base_path().DIRECTORY_SEPARATOR, '', $target), '--force' => true]);
            } else {
                $this->components->warn('Run php artisan migrate to create the wplekhak_posts table.');
            }
        }

        return [
            'model' => Post::class,
            'fields' => [
                'uuid' => 'wplekhak_uuid', 'title' => 'title', 'slug' => 'slug', 'body_html' => 'content', 'excerpt' => 'excerpt',
                'summary' => null, 'faq' => null, 'meta_title' => 'meta_title', 'meta_description' => 'meta_description',
                'status' => 'status', 'published_flag' => null, 'publish_at' => 'published_at', 'language' => 'language',
                'category' => 'category', 'tags' => 'tags',
            ],
            'status_values' => ['draft' => 'draft', 'publish' => 'published'],
            'category' => ['relation' => null, 'model' => null, 'match_column' => 'name', 'create_missing' => true],
            'tags' => ['relation' => null, 'model' => null, 'match_column' => 'name'],
            'image' => ['field' => 'featured_image', 'store' => 'download', 'disk' => 'public', 'directory' => 'wplekhak', 'media_collection' => null],
            'defaults' => [],
            'url_pattern' => '/'.trim((string) config('wplekhak.blog.prefix', 'blog'), '/').'/{slug}',
            'url_route' => 'wplekhak.blog.show',
        ];
    }

    /** How to build a post's public address: a named route if the site has one. */
    private function postAddress(): array
    {
        $route = collect(['blog.show', 'posts.show', 'post.show', 'articles.show', 'article.show', 'news.show', 'blog.post'])->first(fn ($name) => Route::has($name));
        if ($route) {
            $this->components->twoColumnDetail('Post address', "route {$route}");

            return ['url_pattern' => '/blog/{slug}', 'url_route' => $route];
        }

        $pattern = $this->askOrDefault('Address of a post on your site ({slug} or {id} is filled in)', '/blog/{slug}');

        return ['url_pattern' => $pattern, 'url_route' => null];
    }

    /** Ask when someone is at the keyboard; otherwise take the suggested answer. */
    private function askOrDefault(string $question, ?string $default = null): ?string
    {
        return $this->input->isInteractive() ? $this->ask($question, $default) : $default;
    }

    private function firstUserId(): ?int
    {
        try {
            return Schema::hasTable('users') ? DB::table('users')->orderBy('id')->value('id') : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** config/wplekhak.php with the found mapping (env() calls kept for the secret and paths). */
    private function configFile(array $m): string
    {
        $x = fn ($value, int $indent = 1) => $this->export($value, $indent);

        return <<<PHP
<?php

// Written by `php artisan wplekhak:install`. Check it any time: `php artisan wplekhak:check`.
// Every option is explained in vendor/wplekhak/laravel/config/wplekhak.php.

return [
    'secret' => env('WPLEKHAK_SECRET'),

    'routes' => [
        'enabled' => (bool) env('WPLEKHAK_ENABLED', true),
        'prefix' => env('WPLEKHAK_PATH', 'api/wplekhak'),
        'middleware' => ['api'],
    ],

    'max_clock_skew' => 300,
    'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('WPLEKHAK_ALLOWED_IPS', ''))))),
    'handler' => null,

    'model' => {$x($m['model'])},

    'fields' => {$x($m['fields'])},

    'status_values' => {$x($m['status_values'])},

    'category' => {$x($m['category'])},

    'tags' => {$x($m['tags'])},

    'image' => {$x($m['image'])},

    'defaults' => {$x($m['defaults'])},

    'url_pattern' => {$x($m['url_pattern'])},
    'url_route' => {$x($m['url_route'])},

    'blog' => [
        'routes' => (bool) env('WPLEKHAK_BLOG_ROUTES', true),
        'prefix' => 'blog',
        'per_page' => 12,
        'layout' => null,
    ],
];

PHP;
    }

    private function export(mixed $value, int $indent): string
    {
        if (! is_array($value)) {
            return $value === null ? 'null' : var_export($value, true);
        }
        if ($value === []) {
            return '[]';
        }

        $pad = str_repeat('    ', $indent + 1);
        $lines = array_map(fn ($k, $v) => $pad.var_export($k, true).' => '.$this->export($v, $indent + 1).',', array_keys($value), $value);

        return "[\n".implode("\n", $lines)."\n".str_repeat('    ', $indent).']';
    }
}
