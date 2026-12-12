<?php

use App\Api\Abilities;
use App\Api\ApiException;
use App\Api\Controllers\ContentController;
use App\Api\Controllers\IndexController;
use App\Api\Controllers\MediaController;
use App\Api\Controllers\MenuController;
use App\Api\Controllers\PostRevisionsController;
use App\Api\Controllers\SettingsController;
use App\Api\Controllers\TermController;
use App\Api\Controllers\TypeController;
use App\Api\Controllers\UserController;
use App\Api\Middleware\EnsureContentType;
use App\Models\Post;
use Illuminate\Support\Facades\Route;

$token = fn (string ...$abilities) => ['auth:sanctum', ...array_map(fn (string $ability) => 'ability:'.$ability, $abilities)];

Route::get('/', IndexController::class)->name('api.index');

Route::get('settings', [SettingsController::class, 'show'])->name('api.settings.show');
Route::patch('settings', [SettingsController::class, 'update'])->middleware($token(Abilities::SETTINGS_WRITE))->name('api.settings.update');

foreach (['posts' => Post::TYPE_POST, 'pages' => Post::TYPE_PAGE] as $segment => $type) {
    Route::prefix($segment)->name("api.{$segment}.")->group(function () use ($type, $token) {
        Route::get('/', [ContentController::class, 'index'])->defaults('type', $type)->name('index');
        Route::post('/', [ContentController::class, 'store'])->defaults('type', $type)->middleware($token(Abilities::CONTENT_WRITE))->name('store');
        Route::get('{id}', [ContentController::class, 'show'])->defaults('type', $type)->name('show');
        Route::patch('{id}', [ContentController::class, 'update'])->defaults('type', $type)->middleware($token(Abilities::CONTENT_WRITE))->name('update');
        Route::delete('{id}', [ContentController::class, 'destroy'])->defaults('type', $type)->middleware($token(Abilities::CONTENT_WRITE))->name('destroy');
        Route::get('{id}/revisions', [PostRevisionsController::class, 'index'])->defaults('type', $type)->middleware($token(Abilities::CONTENT_READ))->name('revisions');
        Route::get('{id}/autosave', [PostRevisionsController::class, 'autosave'])->defaults('type', $type)->middleware($token(Abilities::CONTENT_READ))->name('autosave');
        Route::put('{id}/autosave', [PostRevisionsController::class, 'saveAutosave'])->defaults('type', $type)->middleware($token(Abilities::CONTENT_WRITE))->name('autosave.save');
        Route::delete('{id}/autosave', [PostRevisionsController::class, 'deleteAutosave'])->defaults('type', $type)->middleware($token(Abilities::CONTENT_WRITE))->name('autosave.delete');
        Route::post('{id}/preview-link', [PostRevisionsController::class, 'previewLink'])->defaults('type', $type)->middleware($token(Abilities::CONTENT_READ))->name('preview-link');
    });
}

Route::get('types', [TypeController::class, 'index'])->name('api.types.index');

Route::prefix('content/{type}')->where(['type' => '[a-z][a-z0-9-]{1,29}'])->middleware(EnsureContentType::class)->name('api.content.')->group(function () use ($token) {
    Route::get('/', [ContentController::class, 'index'])->name('index');
    Route::post('/', [ContentController::class, 'store'])->middleware($token(Abilities::CONTENT_WRITE))->name('store');
    Route::get('{id}', [ContentController::class, 'show'])->name('show');
    Route::patch('{id}', [ContentController::class, 'update'])->middleware($token(Abilities::CONTENT_WRITE))->name('update');
    Route::delete('{id}', [ContentController::class, 'destroy'])->middleware($token(Abilities::CONTENT_WRITE))->name('destroy');
});

Route::get('revisions/{revision}', [PostRevisionsController::class, 'show'])->whereNumber('revision')->middleware($token(Abilities::CONTENT_READ))->name('api.revisions.show');
Route::post('revisions/{revision}/restore', [PostRevisionsController::class, 'restore'])->whereNumber('revision')->middleware($token(Abilities::CONTENT_WRITE))->name('api.revisions.restore');
Route::get('preview/{post}', [PostRevisionsController::class, 'preview'])->whereNumber('post')->middleware('signed')->name('api.preview');

foreach (['categories' => 'category', 'tags' => 'tag'] as $segment => $taxonomy) {
    Route::prefix($segment)->name("api.{$segment}.")->group(function () use ($taxonomy, $token) {
        Route::get('/', [TermController::class, 'index'])->defaults('taxonomy', $taxonomy)->name('index');
        Route::post('/', [TermController::class, 'store'])->defaults('taxonomy', $taxonomy)->middleware($token(Abilities::CONTENT_WRITE))->name('store');
        Route::get('{id}', [TermController::class, 'show'])->defaults('taxonomy', $taxonomy)->name('show');
        Route::patch('{id}', [TermController::class, 'update'])->defaults('taxonomy', $taxonomy)->middleware($token(Abilities::CONTENT_WRITE))->name('update');
        Route::delete('{id}', [TermController::class, 'destroy'])->defaults('taxonomy', $taxonomy)->middleware($token(Abilities::CONTENT_WRITE))->name('destroy');
    });
}

Route::prefix('media')->name('api.media.')->group(function () use ($token) {
    Route::get('/', [MediaController::class, 'index'])->middleware($token(Abilities::CONTENT_READ))->name('index');
    Route::post('/', [MediaController::class, 'store'])->middleware($token(Abilities::MEDIA_WRITE))->name('store');
    Route::post('move', [MediaController::class, 'move'])->middleware($token(Abilities::MEDIA_WRITE))->name('move');
    Route::get('{media}', [MediaController::class, 'show'])->whereNumber('media')->middleware($token(Abilities::CONTENT_READ))->name('show');
    Route::patch('{media}', [MediaController::class, 'update'])->whereNumber('media')->middleware($token(Abilities::MEDIA_WRITE))->name('update');
    Route::delete('{media}', [MediaController::class, 'destroy'])->whereNumber('media')->middleware($token(Abilities::MEDIA_WRITE))->name('destroy');
});

Route::prefix('menus')->name('api.menus.')->group(function () use ($token) {
    Route::get('/', [MenuController::class, 'index'])->name('index');
    Route::post('/', [MenuController::class, 'store'])->middleware($token(Abilities::CONTENT_WRITE))->name('store');
    Route::get('{menu}', [MenuController::class, 'show'])->whereNumber('menu')->name('show');
    Route::patch('{menu}', [MenuController::class, 'update'])->whereNumber('menu')->middleware($token(Abilities::CONTENT_WRITE))->name('update');
    Route::delete('{menu}', [MenuController::class, 'destroy'])->whereNumber('menu')->middleware($token(Abilities::CONTENT_WRITE))->name('destroy');
});

Route::prefix('users')->name('api.users.')->group(function () use ($token) {
    Route::get('/', [UserController::class, 'index'])->name('index');
    Route::post('/', [UserController::class, 'store'])->middleware($token(Abilities::USERS_WRITE))->name('store');
    Route::get('me', [UserController::class, 'me'])->middleware('auth:sanctum')->name('me');
    Route::get('{user}', [UserController::class, 'show'])->name('show');
    Route::patch('{user}', [UserController::class, 'update'])->whereNumber('user')->middleware($token(Abilities::USERS_WRITE))->name('update');
    Route::delete('{user}', [UserController::class, 'destroy'])->whereNumber('user')->middleware($token(Abilities::USERS_WRITE))->name('destroy');
});

Route::fallback(fn () => throw ApiException::notFound());
