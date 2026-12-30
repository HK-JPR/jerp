<?php

declare(strict_types=1);

use App\Modules\Core\Access\Http\Middleware\BuildScopeContext;
use App\Modules\Core\Auth\Http\Middleware\EnforceSessionIdleTimeout;
use App\Modules\Core\Settings\Http\Middleware\EnsureModuleEnabled;
use App\Modules\Masters\Http\Controllers\CategoryController;
use App\Modules\Masters\Http\Controllers\ChargeChartController;
use App\Modules\Masters\Http\Controllers\ItemController;
use App\Modules\Masters\Http\Controllers\MetalController;
use App\Modules\Masters\Http\Controllers\MetalRateController;
use App\Modules\Masters\Http\Controllers\PartyController;
use App\Modules\Masters\Http\Controllers\PaymentModeController;
use App\Modules\Masters\Http\Controllers\PurityController;
use App\Modules\Masters\Http\Controllers\StoneController;
use App\Modules\Masters\Http\Controllers\TaxCodeController;
use Illuminate\Support\Facades\Route;

Route::prefix('masters')
    ->middleware([
        'auth:sanctum',
        EnforceSessionIdleTimeout::class,
        BuildScopeContext::class,
        EnsureModuleEnabled::class.':masters',
    ])
    ->group(function (): void {
        // Metals
        Route::get('/metals', [MetalController::class, 'index'])->name('api.v1.masters.metals.index');
        Route::post('/metals', [MetalController::class, 'store'])->name('api.v1.masters.metals.store');
        Route::get('/metals/{metal}', [MetalController::class, 'show'])->name('api.v1.masters.metals.show');
        Route::put('/metals/{metal}', [MetalController::class, 'update'])->name('api.v1.masters.metals.update');
        Route::post('/metals/{metal}/activate', [MetalController::class, 'activate'])->name('api.v1.masters.metals.activate');
        Route::post('/metals/{metal}/deactivate', [MetalController::class, 'deactivate'])->name('api.v1.masters.metals.deactivate');

        // Purities
        Route::get('/purities', [PurityController::class, 'index'])->name('api.v1.masters.purities.index');
        Route::post('/purities', [PurityController::class, 'store'])->name('api.v1.masters.purities.store');
        Route::get('/purities/{purity}', [PurityController::class, 'show'])->name('api.v1.masters.purities.show');
        Route::put('/purities/{purity}', [PurityController::class, 'update'])->name('api.v1.masters.purities.update');
        Route::post('/purities/{purity}/activate', [PurityController::class, 'activate'])->name('api.v1.masters.purities.activate');
        Route::post('/purities/{purity}/deactivate', [PurityController::class, 'deactivate'])->name('api.v1.masters.purities.deactivate');

        // Tax Codes
        Route::get('/tax-codes/effective', [TaxCodeController::class, 'effective'])->name('api.v1.masters.tax-codes.effective');
        Route::get('/tax-codes', [TaxCodeController::class, 'index'])->name('api.v1.masters.tax-codes.index');
        Route::post('/tax-codes', [TaxCodeController::class, 'store'])->name('api.v1.masters.tax-codes.store');
        Route::get('/tax-codes/{taxCode}', [TaxCodeController::class, 'show'])->name('api.v1.masters.tax-codes.show');
        Route::put('/tax-codes/{taxCode}', [TaxCodeController::class, 'update'])->name('api.v1.masters.tax-codes.update');
        Route::post('/tax-codes/{taxCode}/activate', [TaxCodeController::class, 'activate'])->name('api.v1.masters.tax-codes.activate');
        Route::post('/tax-codes/{taxCode}/deactivate', [TaxCodeController::class, 'deactivate'])->name('api.v1.masters.tax-codes.deactivate');

        // Charge Charts
        Route::get('/charge-charts', [ChargeChartController::class, 'index'])->name('api.v1.masters.charge-charts.index');
        Route::post('/charge-charts', [ChargeChartController::class, 'store'])->name('api.v1.masters.charge-charts.store');
        Route::get('/charge-charts/{chargeChart}', [ChargeChartController::class, 'show'])->name('api.v1.masters.charge-charts.show');
        Route::put('/charge-charts/{chargeChart}', [ChargeChartController::class, 'update'])->name('api.v1.masters.charge-charts.update');
        Route::post('/charge-charts/{chargeChart}/activate', [ChargeChartController::class, 'activate'])->name('api.v1.masters.charge-charts.activate');
        Route::post('/charge-charts/{chargeChart}/deactivate', [ChargeChartController::class, 'deactivate'])->name('api.v1.masters.charge-charts.deactivate');

        // Categories
        Route::get('/categories', [CategoryController::class, 'index'])->name('api.v1.masters.categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('api.v1.masters.categories.store');
        Route::get('/categories/{category}', [CategoryController::class, 'show'])->name('api.v1.masters.categories.show');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('api.v1.masters.categories.update');
        Route::post('/categories/{category}/activate', [CategoryController::class, 'activate'])->name('api.v1.masters.categories.activate');
        Route::post('/categories/{category}/deactivate', [CategoryController::class, 'deactivate'])->name('api.v1.masters.categories.deactivate');

        // Items
        Route::get('/items', [ItemController::class, 'index'])->name('api.v1.masters.items.index');
        Route::post('/items', [ItemController::class, 'store'])->name('api.v1.masters.items.store');
        Route::get('/items/{item}', [ItemController::class, 'show'])->name('api.v1.masters.items.show');
        Route::put('/items/{item}', [ItemController::class, 'update'])->name('api.v1.masters.items.update');
        Route::post('/items/{item}/activate', [ItemController::class, 'activate'])->name('api.v1.masters.items.activate');
        Route::post('/items/{item}/deactivate', [ItemController::class, 'deactivate'])->name('api.v1.masters.items.deactivate');

        // Stones
        Route::get('/stones', [StoneController::class, 'index'])->name('api.v1.masters.stones.index');
        Route::post('/stones', [StoneController::class, 'store'])->name('api.v1.masters.stones.store');
        Route::get('/stones/{stone}', [StoneController::class, 'show'])->name('api.v1.masters.stones.show');
        Route::put('/stones/{stone}', [StoneController::class, 'update'])->name('api.v1.masters.stones.update');
        Route::post('/stones/{stone}/activate', [StoneController::class, 'activate'])->name('api.v1.masters.stones.activate');
        Route::post('/stones/{stone}/deactivate', [StoneController::class, 'deactivate'])->name('api.v1.masters.stones.deactivate');

        // Payment Modes
        Route::get('/payment-modes', [PaymentModeController::class, 'index'])->name('api.v1.masters.payment-modes.index');
        Route::post('/payment-modes', [PaymentModeController::class, 'store'])->name('api.v1.masters.payment-modes.store');
        Route::get('/payment-modes/{paymentMode}', [PaymentModeController::class, 'show'])->name('api.v1.masters.payment-modes.show');
        Route::put('/payment-modes/{paymentMode}', [PaymentModeController::class, 'update'])->name('api.v1.masters.payment-modes.update');
        Route::post('/payment-modes/{paymentMode}/activate', [PaymentModeController::class, 'activate'])->name('api.v1.masters.payment-modes.activate');
        Route::post('/payment-modes/{paymentMode}/deactivate', [PaymentModeController::class, 'deactivate'])->name('api.v1.masters.payment-modes.deactivate');

        // Parties (shared company-wide)
        Route::get('/parties', [PartyController::class, 'index'])->name('api.v1.masters.parties.index');
        Route::post('/parties', [PartyController::class, 'store'])->name('api.v1.masters.parties.store');
        Route::get('/parties/{party}', [PartyController::class, 'show'])->name('api.v1.masters.parties.show');
        Route::put('/parties/{party}', [PartyController::class, 'update'])->name('api.v1.masters.parties.update');
        Route::post('/parties/{party}/activate', [PartyController::class, 'activate'])->name('api.v1.masters.parties.activate');
        Route::post('/parties/{party}/deactivate', [PartyController::class, 'deactivate'])->name('api.v1.masters.parties.deactivate');
        Route::post('/parties/{party}/reveal-pan', [PartyController::class, 'revealPan'])->name('api.v1.masters.parties.reveal-pan');

        // Daily Metal Rates (append-only)
        Route::get('/rates/today', [MetalRateController::class, 'today'])->name('api.v1.masters.rates.today');
        Route::get('/rates', [MetalRateController::class, 'index'])->name('api.v1.masters.rates.index');
        Route::post('/rates', [MetalRateController::class, 'store'])->name('api.v1.masters.rates.store');
    });
