<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_social_share_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('network', 20)->unique();
            $table->string('name', 190)->nullable();
            $table->json('settings')->nullable();
            $table->text('secrets')->nullable();
            $table->boolean('auto')->default(true);
            $table->string('status', 12)->default('connected');
            $table->text('error')->nullable();
            $table->timestamp('error_at')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_social_share_queue', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('post_id');
            $table->string('network', 20);
            $table->unsignedInteger('round')->default(0);
            $table->string('origin', 12)->default('publish');
            $table->string('status', 12)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('due_at')->nullable();
            $table->text('message')->nullable();
            $table->string('error', 500)->nullable();
            $table->string('remote_id', 190)->nullable();
            $table->string('remote_url', 500)->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['post_id', 'network', 'round']);
            $table->index(['status', 'due_at']);
        });

        Schema::create('qalam_social_share_posts', function (Blueprint $table) {
            $table->unsignedBigInteger('post_id')->primary();
            $table->json('networks')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('share_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_social_share_posts');
        Schema::dropIfExists('qalam_social_share_queue');
        Schema::dropIfExists('qalam_social_share_accounts');
    }
};
