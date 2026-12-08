<?php

namespace WPLekhak\Laravel;

use Illuminate\Support\ServiceProvider;
use WPLekhak\Laravel\Console\CheckCommand;
use WPLekhak\Laravel\Console\InstallCommand;
use WPLekhak\Laravel\Contracts\PostHandler;
use WPLekhak\Laravel\Models\Post;

class WPLekhakServiceProvider extends ServiceProvider
{
    public const VERSION = '1.0.0';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/wplekhak.php', 'wplekhak');

        $this->app->bind(PostHandler::class, function ($app) {
            $custom = config('wplekhak.handler');

            return $custom ? $app->make($custom) : $app->make(PostMapper::class);
        });
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'wplekhak');

        if (config('wplekhak.routes.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        }

        // The ready-made blog pages, only when the ready-made blog is used.
        if (config('wplekhak.model') === Post::class && config('wplekhak.blog.routes', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/blog.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/wplekhak.php' => config_path('wplekhak.php')], 'wplekhak-config');
            $this->publishes([__DIR__.'/../database/migrations' => database_path('migrations')], 'wplekhak-migrations');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/wplekhak')], 'wplekhak-views');
            $this->commands([InstallCommand::class, CheckCommand::class]);
        }
    }
}
