<?php

use Illuminate\Support\Facades\Route;

Route::get('/hello-qalam', function () {
    $plugin = app(\App\Plugins\PluginManager::class)->instance('hello-qalam');

    return response()->json([
        'greeting' => $plugin->setting('greeting'),
        'published' => \HelloQalam\Greeting::query()->count(),
    ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
})->name('hello-qalam');
