<?php

use App\Http\Controllers\InstallerController;
use App\Http\Middleware\RedirectIfInstalled;
use App\Http\Middleware\SetInstallerLocale;
use Illuminate\Support\Facades\Route;

Route::prefix('install')
    ->name('installer.')
    ->middleware([RedirectIfInstalled::class, SetInstallerLocale::class])
    ->group(function () {
        Route::get('/', [InstallerController::class, 'welcome'])->name('welcome');
        Route::get('/requirements', [InstallerController::class, 'requirements'])->name('requirements');
        Route::get('/database', [InstallerController::class, 'database'])->name('database');
        Route::post('/database', [InstallerController::class, 'saveDatabase'])->name('database.save')->middleware('throttle:10,1');
        Route::get('/site', [InstallerController::class, 'site'])->name('site');
        Route::post('/site', [InstallerController::class, 'saveSite'])->name('site.save');
    });

Route::get('/install/done', [InstallerController::class, 'done'])
    ->name('installer.done')
    ->middleware(SetInstallerLocale::class);
