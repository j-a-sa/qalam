<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_smtp_oauth', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 16);
            $table->string('email', 255);
            $table->string('client_id', 500);
            $table->text('client_secret');
            $table->string('tenant', 100)->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('error_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_smtp_oauth');
    }
};
