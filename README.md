# WPLekhak for Laravel

Publish articles written in [WPLekhak](https://wplekhak.com) straight into your Laravel website.

It works with **any** Laravel site (10, 11, 12 or 13; PHP 8.1+):

- **You already have a blog or news table?** The install command finds it and matches its columns
  (`title` or `name` or `headline`, `content` or `body`, `is_published` or `status`, and so on),
  including category and tag relations, images and multi-language columns.
- **No blog yet?** It adds a ready-made one: a `wplekhak_posts` table and pages at `/blog`.

## Install (2 minutes)

```bash
composer require wplekhak/laravel
php artisan wplekhak:install
```

The install command:

1. creates a shared secret and adds it to `.env` as `WPLEKHAK_SECRET`,
2. finds your posts model (or offers the ready-made blog),
3. matches its columns and asks about anything it cannot guess (for example the author for new posts),
4. writes `config/wplekhak.php` and prints what to paste into WPLekhak.

Then in WPLekhak: **Sites → Add a site → Laravel**, enter your site address and the secret, and press
**Test connection**.

Check the setup any time:

```bash
php artisan wplekhak:check
```

## What gets saved

| From WPLekhak | Into your site |
|---|---|
| Title, slug (kept unique), article HTML | your title, slug and body columns |
| Key points and FAQ | their own columns, or added to the body |
| Excerpt, SEO title, SEO description | matching columns, when you have them |
| Draft / publish | a status column (`draft`/`published`, or your values), or a true/false column such as `is_published` |
| Publish date | `published_at` or similar (kept when the article is updated) |
| Category and tags | your `category()` / `tags()` relations (missing ones are created), or plain columns |
| Featured image | a copy on your disk, the image address, or your Spatie media library collection |

The same article sent twice updates the same post (it never makes duplicates). "Unpublish" in
WPLekhak sets the post back to draft (or deletes it when your table has no status).

## Options

Everything is in `config/wplekhak.php`; each option is explained in
[the package config](config/wplekhak.php). Common changes:

```php
'defaults' => ['user_id' => 1],                 // values for required columns
'status_values' => ['draft' => 0, 'publish' => 1],
'url_route' => 'blog.show',                     // how WPLekhak links to a post
'image' => ['field' => 'cover', 'store' => 'url'],
'blog' => ['layout' => 'layouts.app'],          // show the ready-made blog inside your layout
```

`.env` settings: `WPLEKHAK_SECRET`, `WPLEKHAK_PATH` (default `api/wplekhak`), `WPLEKHAK_ALLOWED_IPS`,
`WPLEKHAK_ENABLED`, `WPLEKHAK_BLOG_ROUTES`.

## Hooks

```php
use WPLekhak\Laravel\Events\ArticleSaved;

Event::listen(function (ArticleSaved $event) {
    // $event->post, $event->payload, $event->created
    Cache::forget('home-page');
});
```

Also `ArticleUnpublished`. For full control (several tables, custom logic), implement
`WPLekhak\Laravel\Contracts\PostHandler` and set `'handler' => App\WPLekhak\MyHandler::class`.

## Security

Every request is signed with the shared secret (HMAC-SHA256 over the timestamp and body) and must be
less than 5 minutes old; anything else is refused. The secret never leaves your `.env` and WPLekhak.
Optionally limit requests to WPLekhak's IP addresses with `WPLEKHAK_ALLOWED_IPS`.

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/wplekhak/health` | Connection test (and setup problems) |
| GET | `/api/wplekhak/categories` | Your category names |
| POST | `/api/wplekhak/posts` | Create a post |
| PUT | `/api/wplekhak/posts/{id}` | Update a post |
| DELETE | `/api/wplekhak/posts/{id}` | Unpublish |

## License

MIT
