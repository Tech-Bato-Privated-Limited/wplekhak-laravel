<?php

use Illuminate\Support\Facades\Route;
use WPLekhak\Laravel\Http\Controllers\BlogController;

Route::prefix(config('wplekhak.blog.prefix', 'blog'))
    ->middleware('web')
    ->name('wplekhak.blog.')
    ->group(function () {
        Route::get('/', [BlogController::class, 'index'])->name('index');
        Route::get('{slug}', [BlogController::class, 'show'])->name('show');
    });
