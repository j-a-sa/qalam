<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_content_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('plural', 80);
            $table->string('slug', 30)->unique();
            $table->string('description', 500)->nullable();
            $table->string('icon', 60)->nullable();
            $table->json('supports')->nullable();
            $table->boolean('has_archive')->default(true);
            $table->unsignedSmallInteger('per_page')->default(12);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('qalam_field_groups', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->json('locations');
            $table->string('position', 8)->default('main');
            $table->json('fields');
            $table->boolean('show_on_frontend')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('qalam_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->unique()->constrained('posts')->cascadeOnDelete();
            $table->json('values');
            $table->timestamps();
        });

        Schema::create('qalam_taxonomies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('plural', 80);
            $table->string('slug', 30)->unique();
            $table->json('types');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('qalam_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taxonomy_id')->constrained('qalam_taxonomies')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 120);
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['taxonomy_id', 'slug']);
        });

        Schema::create('qalam_term_post', function (Blueprint $table) {
            $table->foreignId('term_id')->constrained('qalam_terms')->cascadeOnDelete();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->primary(['term_id', 'post_id']);
            $table->index('post_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_term_post');
        Schema::dropIfExists('qalam_terms');
        Schema::dropIfExists('qalam_taxonomies');
        Schema::dropIfExists('qalam_field_values');
        Schema::dropIfExists('qalam_field_groups');
        Schema::dropIfExists('qalam_content_types');
    }
};
