<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_security_traffic', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->string('path', 255);
            $table->smallInteger('status')->default(200);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('referrer', 255)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('is_bot')->default(false);
            $table->string('country', 2)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_security_traffic');
    }
};
