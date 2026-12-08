<?php

namespace WPLekhak\Laravel\Events;

/** WPLekhak unpublished a post (set back to draft, or deleted when there is no status). */
final class ArticleUnpublished
{
    public function __construct(public readonly string|int $id) {}
}
