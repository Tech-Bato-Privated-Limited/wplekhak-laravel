# Changelog

## 1.0.0

- `php artisan wplekhak:install`: finds your posts model and matches its columns, or sets up a ready-made blog.
- `php artisan wplekhak:check`, plus setup problems in the connection test.
- Status text or true/false publish columns, category and tag relations or plain columns, image copy/address/media library,
  spatie translatable columns, named routes for post links, `ArticleSaved` / `ArticleUnpublished` events, custom handlers.
- Signed requests (HMAC-SHA256, 5-minute window).
