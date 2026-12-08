<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The ready-made blog's table (published by `php artisan wplekhak:install --blog`). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wplekhak_posts', function (Blueprint $table) {
            $table->id();
            $table->string('wplekhak_uuid', 64)->nullable()->unique();
            $table->string('title');
            $table->string('slug')->unique();
            $table->longText('content');
            $table->text('excerpt')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->string('category')->nullable()->index();
            $table->json('tags')->nullable();
            $table->string('featured_image', 2048)->nullable();
            $table->string('language', 10)->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wplekhak_posts');
    }
};
