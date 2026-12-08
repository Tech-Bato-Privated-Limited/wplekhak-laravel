<?php

namespace WPLekhak\Laravel\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The ready-made blog for sites without a posts table
 * (`php artisan wplekhak:install --blog`). Table: wplekhak_posts.
 */
class Post extends Model
{
    protected $table = 'wplekhak_posts';

    protected $guarded = ['id'];

    protected $casts = [
        'summary' => 'array',
        'faq' => 'array',
        'tags' => 'array',
        'published_at' => 'datetime',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
