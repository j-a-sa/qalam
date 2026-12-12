<?php

use Illuminate\Support\Facades\Route;
use QalamSeo\Ai\Http\LlmsController;

Route::withoutMiddleware('web')->group(function () {
    Route::get('/llms.txt', [LlmsController::class, 'index'])->middleware('throttle:60,1,qalam-seo-llms')->name('qalam-seo.llms');
    Route::get('/llms-full.txt', [LlmsController::class, 'full'])->middleware('throttle:20,1,qalam-seo-llms-full')->name('qalam-seo.llms-full');
});
