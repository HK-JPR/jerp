<?php

declare(strict_types=1);

use App\Modules\Core\Access\Http\Controllers\CostFieldRegistryController;
use App\Modules\Core\Access\Http\Controllers\PermissionRegistryController;
use App\Modules\Core\Access\Http\Controllers\RoleController;
use App\Modules\Core\Access\Http\Controllers\UserController;
use App\Modules\Core\Access\Http\Controllers\UserScopeController;
use App\Modules\Core\Access\Http\Middleware\BuildScopeContext;
use App\Modules\Core\Audit\Http\Controllers\AuditLogController;
use App\Modules\Core\Auth\Http\Controllers\AuthController;
use App\Modules\Core\Auth\Http\Controllers\TwoFactorController;
use App\Modules\Core\Auth\Http\Middleware\EnforceSessionIdleTimeout;
use App\Modules\Core\Calculations\Http\Controllers\CalculationPreviewController;
use App\Modules\Core\Documents\Http\Controllers\ApprovalController;
use App\Modules\Core\Documents\Http\Controllers\WorkflowController;
use App\Modules\Core\Organization\Http\Controllers\CompanyController;
use App\Modules\Core\Organization\Http\Controllers\DepartmentController;
use App\Modules\Core\Organization\Http\Controllers\GstStateController;
use App\Modules\Core\Organization\Http\Controllers\LocationController;
use App\Modules\Core\Settings\Http\Controllers\NumberSeriesController;
use App\Modules\Core\Settings\Http\Controllers\SettingController;
use Illuminate\Support\Facades\Route;

Route::get('/health', \App\Modules\Core\Http\Controllers\HealthController::class)->name('api.v1.health');

Route::prefix('auth')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('api.v1.auth.login');

    Route::post('/two-factor-challenge', [AuthController::class, 'twoFactorChallenge'])
        ->middleware('throttle:two-factor')
        ->name('api.v1.auth.two-factor-challenge');

    Route::middleware(['auth:sanctum', EnforceSessionIdleTimeout::class, BuildScopeContext::class])->group(function (): void {
        Route::get('/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        Route::get('/scopes', [UserScopeController::class, 'me'])->name('api.v1.auth.scopes.index');
        Route::put('/scope', [UserScopeController::class, 'switchActive'])->name('api.v1.auth.scopes.update');
        Route::post('/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
        Route::put('/password', [AuthController::class, 'changePassword'])->name('api.v1.auth.password');

        Route::post('/two-factor/enable', [TwoFactorController::class, 'enable'])->name('api.v1.auth.two-factor.enable');
        Route::post('/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('api.v1.auth.two-factor.confirm');
        Route::delete('/two-factor', [TwoFactorController::class, 'disable'])->name('api.v1.auth.two-factor.disable');
    });
});

Route::middleware(['auth:sanctum', EnforceSessionIdleTimeout::class, BuildScopeContext::class])->group(function (): void {
    Route::get('/organization/states', GstStateController::class)->name('api.v1.organization.states');

    Route::get('/company', [CompanyController::class, 'show'])->name('api.v1.company.show');
    Route::put('/company', [CompanyController::class, 'update'])->name('api.v1.company.update');

    Route::get('/locations', [LocationController::class, 'index'])->name('api.v1.locations.index');
    Route::post('/locations', [LocationController::class, 'store'])->name('api.v1.locations.store');
    Route::get('/locations/{location}', [LocationController::class, 'show'])->name('api.v1.locations.show');
    Route::put('/locations/{location}', [LocationController::class, 'update'])->name('api.v1.locations.update');
    Route::post('/locations/{location}/activate', [LocationController::class, 'activate'])->name('api.v1.locations.activate');
    Route::post('/locations/{location}/deactivate', [LocationController::class, 'deactivate'])->name('api.v1.locations.deactivate');

    Route::get('/departments', [DepartmentController::class, 'index'])->name('api.v1.departments.index');
    Route::post('/departments', [DepartmentController::class, 'store'])->name('api.v1.departments.store');
    Route::get('/departments/{department}', [DepartmentController::class, 'show'])->name('api.v1.departments.show');
    Route::put('/departments/{department}', [DepartmentController::class, 'update'])->name('api.v1.departments.update');
    Route::post('/departments/{department}/activate', [DepartmentController::class, 'activate'])->name('api.v1.departments.activate');
    Route::post('/departments/{department}/deactivate', [DepartmentController::class, 'deactivate'])->name('api.v1.departments.deactivate');

    Route::get('/access/permissions', PermissionRegistryController::class)->name('api.v1.access.permissions');
    Route::get('/access/cost-fields', CostFieldRegistryController::class)->name('api.v1.access.cost-fields');

    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('api.v1.audit-logs.index');
    Route::get('/audit-logs/export', [AuditLogController::class, 'export'])->name('api.v1.audit-logs.export');
    Route::get('/audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('api.v1.audit-logs.show');

    Route::get('/settings/effective', [SettingController::class, 'effective'])->name('api.v1.settings.effective');
    Route::get('/settings', [SettingController::class, 'index'])->name('api.v1.settings.index');
    Route::put('/settings', [SettingController::class, 'update'])->name('api.v1.settings.update');

    Route::get('/number-series', [NumberSeriesController::class, 'index'])->name('api.v1.number-series.index');
    Route::post('/number-series', [NumberSeriesController::class, 'store'])->name('api.v1.number-series.store');
    Route::put('/number-series/{numberSeries}', [NumberSeriesController::class, 'update'])->name('api.v1.number-series.update');

    Route::get('/workflows/registry', [WorkflowController::class, 'registry'])->name('api.v1.workflows.registry');
    Route::get('/workflows', [WorkflowController::class, 'index'])->name('api.v1.workflows.index');
    Route::post('/workflows', [WorkflowController::class, 'store'])->name('api.v1.workflows.store');
    Route::get('/workflows/{workflow}', [WorkflowController::class, 'show'])->name('api.v1.workflows.show');
    Route::put('/workflows/{workflow}', [WorkflowController::class, 'update'])->name('api.v1.workflows.update');
    Route::post('/workflows/{workflow}/publish', [WorkflowController::class, 'publish'])->name('api.v1.workflows.publish');
    Route::post('/workflows/{workflow}/clone', [WorkflowController::class, 'clone'])->name('api.v1.workflows.clone');

    Route::get('/approvals', [ApprovalController::class, 'index'])->name('api.v1.approvals.index');
    Route::get('/approvals/{approval}', [ApprovalController::class, 'show'])->name('api.v1.approvals.show');
    Route::post('/approvals/{approval}/approve', [ApprovalController::class, 'approve'])->name('api.v1.approvals.approve');
    Route::post('/approvals/{approval}/reject', [ApprovalController::class, 'reject'])->name('api.v1.approvals.reject');

    Route::get('/roles', [RoleController::class, 'index'])->name('api.v1.roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->name('api.v1.roles.store');
    Route::get('/roles/{role}', [RoleController::class, 'show'])->name('api.v1.roles.show');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->name('api.v1.roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('api.v1.roles.destroy');

    Route::get('/users', [UserController::class, 'index'])->name('api.v1.users.index');
    Route::post('/users', [UserController::class, 'store'])->name('api.v1.users.store');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('api.v1.users.show');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('api.v1.users.update');
    Route::get('/users/{user}/scopes', [UserScopeController::class, 'show'])->name('api.v1.users.scopes.show');
    Route::put('/users/{user}/scopes', [UserScopeController::class, 'update'])->name('api.v1.users.scopes.update');
    Route::post('/users/{user}/activate', [UserController::class, 'activate'])->name('api.v1.users.activate');
    Route::post('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('api.v1.users.deactivate');

    Route::post('/calculations/preview', CalculationPreviewController::class)->name('api.v1.calculations.preview');
});
