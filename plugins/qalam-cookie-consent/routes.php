<?php

use Illuminate\Support\Facades\Route;
use QalamCookieConsent\Http\SeenController;

Route::post('/qalam-cookie-consent/seen', SeenController::class)->middleware('throttle:30,1')->name('qalam-cookie-consent.seen');
