<?php

use Illuminate\Support\Facades\Route;
use WPLekhak\Laravel\Http\Controllers\ReceiverController;
use WPLekhak\Laravel\Http\Middleware\VerifySignature;

Route::prefix(config('wplekhak.routes.prefix', 'api/wplekhak'))
    ->middleware(array_merge(config('wplekhak.routes.middleware', ['api']), [VerifySignature::class, 'throttle:60,1']))
    ->name('wplekhak.')
    ->group(function () {
        Route::get('health', [ReceiverController::class, 'health'])->name('health');
        Route::get('categories', [ReceiverController::class, 'categories'])->name('categories');
        Route::post('posts', [ReceiverController::class, 'store'])->name('store');
        Route::put('posts/{id}', [ReceiverController::class, 'update'])->name('update');
        Route::delete('posts/{id}', [ReceiverController::class, 'destroy'])->name('destroy');
    });
