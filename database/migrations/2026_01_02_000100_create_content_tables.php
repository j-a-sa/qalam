<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('disk', 32)->default('uploads');
            $table->string('folder', 120)->nullable()->index();
            $table->string('path');
            $table->string('filename');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->json('alt')->nullable();
            $table->json('caption')->nullable();
            $table->json('variants')->nullable();
            $table->json('formats')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('mime');
            $table->index('created_at', 'media_created_at_index');
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('locale', 5)->default('ar');
            $table->string('translation_group', 26)->nullable()->index();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->index('locale', 'categories_locale_index');
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 5)->default('ar');
            $table->string('translation_group', 26)->nullable()->index();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
            $table->index('locale', 'tags_locale_index');
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30)->default('post');
            $table->string('locale', 5)->default('ar');
            $table->string('direction', 3)->default('rtl');
            $table->char('translation_group', 26)->nullable()->index();
            $table->string('title');
            $table->string('slug');
            $table->text('excerpt')->nullable();
            $table->json('content')->nullable();
            $table->longText('content_html')->nullable();
            $table->json('custom_code')->nullable();
            $table->longText('search_text')->nullable();
            $table->longText('search_index')->nullable();
            $table->string('status', 12)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->string('template', 100)->nullable();
            $table->integer('menu_order')->default(0);
            $table->foreignId('featured_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->foreignId('og_image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->boolean('noindex')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['type', 'slug']);
            $table->index(['type', 'status', 'published_at']);
            $table->index(['status', 'published_at'], 'posts_status_published_at_index');
            $table->index(['locale', 'status', 'published_at'], 'posts_locale_status_published_index');
            $table->index('locale');
        });

        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('posts', function (Blueprint $table) {
                $table->fullText('search_index', 'posts_search_index_fulltext');
            });
        }

        Schema::create('search_words', function (Blueprint $table) {
            $table->string('word', 64)->primary();
            $table->unsignedTinyInteger('length')->index();
        });

        Schema::create('post_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('excerpt')->nullable();
            $table->json('content')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('post_autosaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->text('excerpt')->nullable();
            $table->json('content')->nullable();
            $table->timestamp('based_on')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['post_id', 'user_id']);
        });

        Schema::create('category_post', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->primary(['category_id', 'post_id']);
        });

        Schema::create('post_tag', function (Blueprint $table) {
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['post_id', 'tag_id']);
        });

        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('location', 64)->nullable();
            $table->string('locale', 5)->default('ar');
            $table->timestamps();
            $table->unique(['location', 'locale']);
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $table->integer('sort')->default(0);
            $table->string('type', 12)->default('custom');
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('label')->nullable();
            $table->string('url', 2048)->nullable();
            $table->boolean('open_new_tab')->default(false);
            $table->timestamps();
            $table->index(['menu_id', 'sort'], 'menu_items_menu_sort_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menus');
        Schema::dropIfExists('post_tag');
        Schema::dropIfExists('category_post');
        Schema::dropIfExists('post_autosaves');
        Schema::dropIfExists('post_revisions');
        Schema::dropIfExists('search_words');
        Schema::dropIfExists('posts');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('media');
    }
};
