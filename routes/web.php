<?php

use App\Content\Permalinks;
use App\Http\Controllers\FrontendController;
use App\Http\Controllers\SeoController;
use App\Http\Middleware\LanguagePrefix;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/sitemap-{part}.xml', [SeoController::class, 'sitemapPart'])->where('part', 'site|[0-9]{1,4}')->name('sitemap.part');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('/feed', [FrontendController::class, 'feed'])->name('feed');

Route::get('/qalam-preview', [FrontendController::class, 'preview'])->name('qalam.preview')->middleware('signed');

Route::get('/', [FrontendController::class, 'home'])->name('home');
// Search is never cached and runs LIKE queries, so limit it per visitor (30 a minute).
Route::get('/search', [FrontendController::class, 'search'])->name('search')->middleware('throttle:30,1');
Route::get('/'.Permalinks::base('post').'/{slug}', [FrontendController::class, 'post'])->name('post')->where('slug', '[^/]+');
Route::get('/'.Permalinks::base('category').'/{slug}', [FrontendController::class, 'category'])->name('category')->where('slug', '[^/]+');
Route::get('/'.Permalinks::base('author').'/{slug}', [FrontendController::class, 'author'])->name('author')->where('slug', '[^/]+');
Route::get('/'.Permalinks::base('tag').'/{slug}', [FrontendController::class, 'tag'])->name('tag')->where('slug', '[^/]+');

Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('localized.')->group(function () {
    Route::get('/', [FrontendController::class, 'home'])->name('home');
    Route::get('/feed', [FrontendController::class, 'feed'])->name('feed');
    Route::get('/search', [FrontendController::class, 'search'])->name('search')->middleware('throttle:30,1');
    Route::get('/'.Permalinks::base('post').'/{slug}', [FrontendController::class, 'post'])->name('post')->where('slug', '[^/]+');
    Route::get('/'.Permalinks::base('category').'/{slug}', [FrontendController::class, 'category'])->name('category')->where('slug', '[^/]+');
    Route::get('/'.Permalinks::base('tag').'/{slug}', [FrontendController::class, 'tag'])->name('tag')->where('slug', '[^/]+');
    Route::get('/{slug}', [FrontendController::class, 'page'])->name('page')->where('slug', '[^/]+');
});

Route::fallback([FrontendController::class, 'fallback'])->name('page');
