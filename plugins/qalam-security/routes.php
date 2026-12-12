<?php

use App\Http\Middleware\StartSessionWhenPresent;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamSecurity\Http\TrafficController;

Route::withoutMiddleware(['web', ValidateCsrfToken::class])
    ->middleware(StartSessionWhenPresent::class)
    ->post('/qalam-security/traffic', TrafficController::class)
    ->name('qalam-security.traffic');
