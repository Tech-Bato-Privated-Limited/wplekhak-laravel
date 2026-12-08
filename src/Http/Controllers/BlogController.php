<?php

namespace WPLekhak\Laravel\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;
use WPLekhak\Laravel\Models\Post;

/** /blog and /blog/{slug} for the ready-made blog. */
class BlogController extends Controller
{
    public function index(): View
    {
        return view('wplekhak::index', [
            'posts' => Post::published()->latest('published_at')->paginate((int) config('wplekhak.blog.per_page', 12)),
        ]);
    }

    public function show(string $slug): View
    {
        return view('wplekhak::show', ['post' => Post::published()->where('slug', $slug)->firstOrFail()]);
    }
}
