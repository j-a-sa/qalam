<?php

use App\Http\Controllers\Admin\UpdateProgressController;
use App\Http\Middleware\SetAdminLocale;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/update-progress')->middleware(SetAdminLocale::class)->name('admin.update-progress.')->group(function () {
    Route::get('/', [UpdateProgressController::class, 'show'])->name('show');
    Route::post('continue', [UpdateProgressController::class, 'continue'])->name('continue');
    Route::post('dismiss', [UpdateProgressController::class, 'dismiss'])->name('dismiss');
});

Route::post('admin/update-notice/dismiss', [\App\Http\Controllers\Admin\UpdateNoticeController::class, 'dismiss'])
    ->middleware(SetAdminLocale::class)
    ->name('admin.update-notice.dismiss');

Route::withoutMiddleware(['web', Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:10,1')
    ->post('qalam/opcache-reset', App\Http\Controllers\OpcacheResetController::class)
    ->name('qalam.opcache-reset');

Route::prefix('qalam/passkeys')->middleware([SetAdminLocale::class, 'throttle:20,1'])->name('qalam.passkeys.')->group(function () {
    Route::post('login/options', [\App\Http\Controllers\PasskeyController::class, 'loginOptions'])->name('login.options');
    Route::post('login', [\App\Http\Controllers\PasskeyController::class, 'login'])->middleware('guest')->name('login');
    Route::middleware('auth')->group(function () {
        Route::post('register/options', [\App\Http\Controllers\PasskeyController::class, 'registrationOptions'])->name('register.options');
        Route::post('register', [\App\Http\Controllers\PasskeyController::class, 'register'])->name('register');
    });
});

Route::withoutMiddleware(['web', Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:60,1')
    ->post(\App\Core\Security\Csp::REPORT_PATH, \App\Http\Controllers\CspReportController::class)
    ->name('qalam.csp-report');
