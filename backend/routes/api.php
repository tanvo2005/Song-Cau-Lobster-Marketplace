<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/auth')->middleware('throttle:registration')->group(function (): void {
    Route::post('/register', RegisterController::class);
});

Route::post('/v1/auth/login', LoginController::class)
    ->middleware('throttle:login');

Route::post('/v1/auth/logout', LogoutController::class)
    ->middleware(['auth:sanctum', 'active']);
