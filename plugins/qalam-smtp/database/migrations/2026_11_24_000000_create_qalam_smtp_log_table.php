<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_smtp_log', function (Blueprint $table) {
            $table->id();
            $table->string('to', 500);
            $table->string('subject', 500)->nullable();
            $table->string('mailer', 40)->nullable();
            $table->string('status', 16)->default('sending')->index();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_smtp_log');
    }
};
