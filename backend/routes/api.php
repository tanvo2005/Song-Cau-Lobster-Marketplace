<?php

use App\Http\Controllers\Auth\RegisterController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/auth')->middleware('throttle:registration')->group(function (): void {
    Route::post('/register', RegisterController::class);
});
