<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Catalog\AreaController;
use App\Http\Controllers\Catalog\LobsterSpeciesController;
use App\Http\Controllers\Catalog\SizeGradeController;
use App\Http\Controllers\Farm\FarmController;
use App\Http\Controllers\User\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/areas', AreaController::class);
    Route::get('/lobster-species', LobsterSpeciesController::class);
    Route::get('/size-grades', SizeGradeController::class);
});

Route::prefix('v1/auth')->middleware('throttle:registration')->group(function (): void {
    Route::post('/register', RegisterController::class);
});

Route::post('/v1/auth/login', LoginController::class)
    ->middleware('throttle:login');

Route::post('/v1/auth/logout', LogoutController::class)
    ->middleware(['auth:sanctum', 'active']);

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::get('/v1/me', [ProfileController::class, 'show']);
    Route::patch('/v1/me', [ProfileController::class, 'update']);
});

Route::prefix('v1/farmer')
    ->middleware(['auth:sanctum', 'active', 'role:FARMER'])
    ->group(function (): void {
        Route::get('/farm', [FarmController::class, 'show']);
        Route::post('/farm', [FarmController::class, 'store']);
        Route::patch('/farm', [FarmController::class, 'update']);
    });
