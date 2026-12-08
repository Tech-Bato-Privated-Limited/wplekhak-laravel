<?php

namespace WPLekhak\Laravel\Events;

use Illuminate\Database\Eloquent\Model;

/** A WPLekhak article was saved as a post (listen to clear caches, ping sitemaps, notify...). */
final class ArticleSaved
{
    public function __construct(public readonly Model $post, public readonly array $payload, public readonly bool $created) {}
}
