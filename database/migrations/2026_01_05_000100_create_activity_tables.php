<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name', 120)->nullable();
            $table->string('source', 10)->default('web');
            $table->string('action', 100);
            $table->string('subject')->nullable();
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('properties')->nullable();
            $table->json('changes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('action');
            $table->index('created_at');
            $table->index(['subject_type', 'subject_id']);
            $table->index('source');
        });

        Schema::create('tool_runs', function (Blueprint $table) {
            $table->id();
            $table->string('tool', 64);
            $table->string('status', 16)->default('running');
            $table->json('params')->nullable();
            $table->json('state')->nullable();
            $table->unsignedInteger('progress')->default(0);
            $table->unsignedInteger('total')->nullable();
            $table->unsignedInteger('affected')->default(0);
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['tool', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_runs');
        Schema::dropIfExists('activity_log');
    }
};
