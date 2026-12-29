<?php

declare(strict_types=1);

use App\Modules\Core\Auth\Http\Controllers\AuthController;
use App\Modules\Core\Auth\Http\Controllers\TwoFactorController;
use App\Modules\Core\Auth\Http\Middleware\EnforceSessionIdleTimeout;
use App\Modules\Core\Organization\Http\Controllers\CompanyController;
use App\Modules\Core\Organization\Http\Controllers\DepartmentController;
use App\Modules\Core\Organization\Http\Controllers\LocationController;
use App\Modules\Core\Organization\Http\Controllers\StateCodeController;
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

Route::middleware(['auth:sanctum', EnforceSessionIdleTimeout::class])->group(function (): void {
    Route::get('/reference/state-codes', StateCodeController::class)->name('api.v1.reference.state-codes');

    Route::get('/company', [CompanyController::class, 'show'])->name('api.v1.company.show');
    Route::put('/company', [CompanyController::class, 'update'])->name('api.v1.company.update');

    Route::get('/locations', [LocationController::class, 'index'])->name('api.v1.locations.index');
    Route::post('/locations', [LocationController::class, 'store'])->name('api.v1.locations.store');
    Route::get('/locations/{location}', [LocationController::class, 'show'])->name('api.v1.locations.show');
    Route::put('/locations/{location}', [LocationController::class, 'update'])->name('api.v1.locations.update');

    Route::get('/departments', [DepartmentController::class, 'index'])->name('api.v1.departments.index');
    Route::post('/departments', [DepartmentController::class, 'store'])->name('api.v1.departments.store');
    Route::get('/departments/{department}', [DepartmentController::class, 'show'])->name('api.v1.departments.show');
    Route::put('/departments/{department}', [DepartmentController::class, 'update'])->name('api.v1.departments.update');
});
