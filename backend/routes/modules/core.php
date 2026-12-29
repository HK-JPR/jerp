<?php

declare(strict_types=1);

use App\Modules\Core\Auth\Http\Controllers\AuthController;
use App\Modules\Core\Auth\Http\Controllers\TwoFactorController;
use App\Modules\Core\Auth\Http\Middleware\EnforceSessionIdleTimeout;
use Illuminate\Support\Facades\Route;

Route::get('/health', \App\Modules\Core\Http\Controllers\HealthController::class)->name('api.v1.health');

Route::prefix('auth')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('api.v1.auth.login');

    Route::post('/two-factor-challenge', [AuthController::class, 'twoFactorChallenge'])
        ->middleware('throttle:two-factor')
        ->name('api.v1.auth.two-factor-challenge');

    Route::middleware(['auth:sanctum', EnforceSessionIdleTimeout::class])->group(function (): void {
        Route::get('/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        Route::post('/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
        Route::put('/password', [AuthController::class, 'changePassword'])->name('api.v1.auth.password');

        Route::post('/two-factor/enable', [TwoFactorController::class, 'enable'])->name('api.v1.auth.two-factor.enable');
        Route::post('/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('api.v1.auth.two-factor.confirm');
        Route::delete('/two-factor', [TwoFactorController::class, 'disable'])->name('api.v1.auth.two-factor.disable');
    });
});
