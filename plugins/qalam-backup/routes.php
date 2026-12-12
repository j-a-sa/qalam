<?php

use App\Http\Middleware\SetAdminLocale;
use Illuminate\Support\Facades\Route;
use QalamBackup\Http\OAuthController;

Route::middleware(['throttle:20,1', SetAdminLocale::class])->get('/admin/qalam-backup/oauth/callback', [OAuthController::class, 'callback'])->name('qalam-backup.oauth.callback');
