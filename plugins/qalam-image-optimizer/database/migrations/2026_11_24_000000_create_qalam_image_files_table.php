<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_image_files', function (Blueprint $table) {
            $table->id();
            $table->string('path', 500)->unique();
            $table->unsignedBigInteger('original_bytes')->default(0);
            $table->unsignedBigInteger('bytes')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('webp', 510)->nullable();
            $table->unsignedBigInteger('webp_bytes')->nullable();
            $table->string('avif', 510)->nullable();
            $table->unsignedBigInteger('avif_bytes')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_image_files');
    }
};
