<?php

/*
|--------------------------------------------------------------------------
| WPLekhak: receive articles on this Laravel site
|--------------------------------------------------------------------------
| Run `php artisan wplekhak:install` and this file is filled in for you: it
| finds your posts table and matches its columns. Run `php artisan
| wplekhak:check` any time to see if everything still lines up.
*/

return [

    // Shared secret: the same value goes into WPLekhak (Sites → Laravel).
    'secret' => env('WPLEKHAK_SECRET', env('AUTOWRITER_SECRET')),

    'routes' => [
        'enabled' => (bool) env('WPLEKHAK_ENABLED', true),
        'prefix' => env('WPLEKHAK_PATH', 'api/wplekhak'),
        'middleware' => ['api'],
    ],

    // Requests older than this many seconds are rejected (stops replayed requests).
    'max_clock_skew' => 300,

    // Optional: only accept requests from these IP addresses (comma separated; empty = any).
    'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('WPLEKHAK_ALLOWED_IPS', ''))))),

    // Optional: your own class implementing WPLekhak\Laravel\Contracts\PostHandler.
    // When set, it replaces the automatic mapping below completely.
    'handler' => null,

    // Your Eloquent post model. WPLekhak\Laravel\Models\Post is the ready-made blog.
    'model' => 'App\\Models\\Post',

    // WPLekhak field => your column. null = this site has no such column.
    'fields' => [
        'uuid' => null,               // a unique string column stops duplicates (else the cache is used)
        'title' => 'title',
        'slug' => 'slug',
        'body_html' => 'content',
        'excerpt' => 'excerpt',
        'summary' => null,            // key points (JSON/text); null = shown at the top of the body
        'faq' => null,                // FAQ (JSON/text); null = added to the end of the body
        'meta_title' => null,
        'meta_description' => null,
        'status' => 'status',         // a text status column ("draft"/"published"), or null
        'published_flag' => null,     // OR a true/false column such as is_published
        'publish_at' => 'published_at',
        'language' => null,
        'category' => null,           // a plain text category column (for a relation use 'category' below)
        'tags' => null,               // a plain JSON/text tags column (for a relation use 'tags' below)
    ],

    // What WPLekhak's "draft" and "publish" mean in your status column.
    'status_values' => [
        'draft' => 'draft',
        'publish' => 'published',
    ],

    // Category: a BelongsTo relation on the post model, or null to ignore categories.
    'category' => [
        'relation' => null,           // e.g. 'category'
        'model' => null,              // e.g. 'App\\Models\\Category'
        'match_column' => 'name',
        'create_missing' => true,
    ],

    // Tags: a BelongsToMany relation, or null to ignore tags.
    'tags' => [
        'relation' => null,           // e.g. 'tags'
        'model' => null,              // e.g. 'App\\Models\\Tag'
        'match_column' => 'name',
    ],

    // Featured image.
    'image' => [
        'field' => null,              // column for the image, e.g. 'featured_image'
        'store' => 'download',        // 'download' = save a copy on this site, 'url' = keep the image's web address
        'disk' => 'public',
        'directory' => 'wplekhak',
        'media_collection' => null,   // spatie/laravel-medialibrary collection, e.g. 'featured'
    ],

    // Fixed values for every new post, e.g. ['user_id' => 1] for required columns.
    'defaults' => [],

    // Public address of a post, shown inside WPLekhak. {slug} and {id} are replaced.
    // Or set 'url_route' to a named route that takes the slug, e.g. 'blog.show'.
    'url_pattern' => '/blog/{slug}',
    'url_route' => null,

    // The ready-made blog (only used when 'model' is WPLekhak\Laravel\Models\Post).
    'blog' => [
        'routes' => (bool) env('WPLEKHAK_BLOG_ROUTES', true),
        'prefix' => 'blog',
        'per_page' => 12,
        'layout' => null,             // a Blade layout of your site to extend (with a 'content' section), or null
    ],
];
