<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Access\Models\Role;
use App\Modules\Core\Audit\Models\AuditLog;
use App\Modules\Core\Organization\Models\Company;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Core\Settings\Http\Middleware\EnsureModuleEnabled;
use App\Modules\Core\Settings\Models\NumberSeries;
use App\Modules\Core\Settings\Services\NumberSeriesService;
use App\Modules\Core\Settings\Services\SettingService;
use App\Support\Exceptions\ApiException;
use App\Support\India\FinancialYear;
use Database\Seeders\AccessSeeder;
use Database\Seeders\NumberSeriesSeeder;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Support\Facades\Route;

it('enforces authentication and core.setting permissions on settings and number-series endpoints', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class]);

    $this->getJson('/api/v1/settings')->assertUnauthorized();
    $this->getJson('/api/v1/settings/effective')->assertUnauthorized();
    $this->putJson('/api/v1/settings', [])->assertUnauthorized();
    $this->getJson('/api/v1/number-series')->assertUnauthorized();
    $this->postJson('/api/v1/number-series', [])->assertUnauthorized();

    $sales = User::factory()->create(['is_active' => true]);
    $sales->assignRole('Sales');

    $this->actingAs($sales)->getJson('/api/v1/settings')->assertForbidden();
    $this->actingAs($sales)->putJson('/api/v1/settings', [
        'key' => 'gst.jewellery_rate',
        'value' => '3.50',
        'effective_from' => '2026-04-01',
    ])->assertForbidden();
    $this->actingAs($sales)->getJson('/api/v1/number-series')->assertForbidden();
    $this->actingAs($sales)->postJson('/api/v1/number-series', [])->assertForbidden();

    // Any authenticated user can read lightweight effective flags.
    $effective = $this->actingAs($sales)
        ->getJson('/api/v1/settings/effective')
        ->assertOk()
        ->assertJsonPath('data.modules.wholesale', true);
    expect($effective->json('data.values')['gst.jewellery_rate'])->toBe('3.00');

    // View-only role can read but cannot write.
    $viewerRole = Role::query()->create([
        'name' => 'Setting Viewer',
        'guard_name' => 'web',
        'is_system' => false,
        'version' => 1,
    ]);
    $viewerRole->givePermissionTo('core.setting.view');
    $viewer = User::factory()->create(['is_active' => true]);
    $viewer->assignRole($viewerRole);

    $this->actingAs($viewer)->getJson('/api/v1/settings')->assertOk();
    $this->actingAs($viewer)->getJson('/api/v1/number-series')->assertOk();
    $this->actingAs($viewer)->putJson('/api/v1/settings', [
        'key' => 'gst.jewellery_rate',
        'value' => '3.50',
        'effective_from' => '2026-04-01',
    ])->assertForbidden();
});

it('resolves effective-dated settings and per-location overrides with decimal string precision', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class]);

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $locations = Location::query()->orderBy('id')->get();
    $locA = $locations[0];
    $locB = $locations[1];

    // Save two dated company-wide GST rates.
    $this->actingAs($owner)
        ->putJson('/api/v1/settings', [
            'key' => 'gst.jewellery_rate',
            'value' => '3.00',
            'effective_from' => '2026-04-01',
        ])
        ->assertOk()
        ->assertJsonPath('data.value', '3.00');

    $this->actingAs($owner)
        ->putJson('/api/v1/settings', [
            'key' => 'gst.jewellery_rate',
            'value' => '4.25',
            'effective_from' => '2027-01-01',
        ])
        ->assertOk()
        ->assertJsonPath('data.value', '4.25');

    // Update same date replaces atomically via NULL-safe unique key.
    $this->actingAs($owner)
        ->putJson('/api/v1/settings', [
            'key' => 'gst.jewellery_rate',
            'value' => '4.50',
            'effective_from' => '2027-01-01',
        ])
        ->assertOk()
        ->assertJsonPath('data.value', '4.50');

    // Resolve before and after boundary.
    $before = $this->actingAs($owner)
        ->getJson('/api/v1/settings?as_of=2026-12-31')
        ->assertOk()
        ->json('data.settings');
    $gstBefore = collect($before)->firstWhere('key', 'gst.jewellery_rate');
    expect($gstBefore['effective_value'])->toBe('3.00');
    expect($gstBefore['source'])->toBe('company');
    expect($gstBefore['history'])->toHaveCount(2);

    $after = $this->actingAs($owner)
        ->getJson('/api/v1/settings?as_of=2027-01-01')
        ->assertOk()
        ->json('data.settings');
    $gstAfter = collect($after)->firstWhere('key', 'gst.jewellery_rate');
    expect($gstAfter['effective_value'])->toBe('4.50');

    // Reject float values strictly.
    $this->actingAs($owner)
        ->putJson('/api/v1/settings', [
            'key' => 'gst.jewellery_rate',
            'value' => 3.5,
            'effective_from' => '2026-04-01',
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'SETTING_INVALID_VALUE');

    // Reject negative decimal and bad enum.
    $this->actingAs($owner)
        ->putJson('/api/v1/settings', [
            'key' => 'cash.receipt_limit',
            'value' => '-10.00',
            'effective_from' => '2026-04-01',
        ])
        ->assertStatus(422);

    $this->actingAs($owner)
        ->putJson('/api/v1/settings', [
            'key' => 'karigar.loss_basis',
            'value' => 'invalid_basis',
            'effective_from' => '2026-04-01',
        ])
        ->assertStatus(422);

    // Reject location override when disallowed.
    $this->actingAs($owner)
        ->putJson('/api/v1/settings', [
            'key' => 'gst.jewellery_rate',
            'value' => '5.00',
            'effective_from' => '2026-04-01',
            'location_id' => $locA->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'SETTING_LOCATION_OVERRIDE_NOT_ALLOWED');

    // Allow per-location override for huid.required.
    $this->actingAs($owner)
        ->putJson('/api/v1/settings', [
            'key' => 'huid.required',
            'value' => true,
            'effective_from' => '2026-04-01',
            'location_id' => $locA->id,
        ])
        ->assertOk();

    $settings = app(SettingService::class);
    expect($settings->resolve('huid.required', '2026-05-01', $locA->id)['value'])->toBeTrue();
    expect($settings->resolve('huid.required', '2026-05-01', $locA->id)['source'])->toBe('location');
    expect($settings->resolve('huid.required', '2026-05-01', $locB->id)['value'])->toBeFalse();
    expect($settings->resolve('huid.required', '2026-05-01', $locB->id)['source'])->toBe('default');

    expect(AuditLog::query()->where('action', 'setting.saved')->count())->toBe(4);
});

it('blocks disabled optional modules with EnsureModuleEnabled middleware', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class]);

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    Route::middleware(['auth:sanctum', EnsureModuleEnabled::class.':wholesale'])
        ->get('/api/v1/_test-wholesale-ping', static fn () => response()->json(['ok' => true]));

    $this->actingAs($owner)->getJson('/api/v1/_test-wholesale-ping')->assertOk();

    $this->actingAs($owner)
        ->putJson('/api/v1/settings', [
            'key' => 'module.wholesale.enabled',
            'value' => false,
            'effective_from' => '2026-01-01',
        ])
        ->assertOk();

    $this->actingAs($owner)
        ->getJson('/api/v1/_test-wholesale-ping')
        ->assertForbidden()
        ->assertJsonPath('code', 'MODULE_DISABLED');
});

it('manages number series, enforces GST 16-char cap, optimistic locks, and allocates atomically', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class]);

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $locations = Location::query()->orderBy('id')->get();
    $locA = $locations[0];
    $locB = $locations[1];

    // Reject GST invoice series exceeding 16 characters (prefix 12 + padding 5 = 17).
    $this->actingAs($owner)
        ->postJson('/api/v1/number-series', [
            'doc_type' => 'sales_invoice',
            'location_id' => $locA->id,
            'fin_year' => '2026-27',
            'prefix' => 'INV/MUM/262/',
            'next_number' => 1,
            'padding' => 5,
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'NUMBER_SERIES_GST_LENGTH_EXCEEDED');

    // Create valid sales invoice series for locA and locB.
    $createRes = $this->actingAs($owner)
        ->postJson('/api/v1/number-series', [
            'doc_type' => 'sales_invoice',
            'location_id' => $locA->id,
            'fin_year' => '2026-27',
            'prefix' => 'SI/MAIN/',
            'next_number' => 1,
            'padding' => 4,
        ])
        ->assertCreated()
        ->assertJsonPath('data.preview', 'SI/MAIN/0001')
        ->assertJsonPath('data.version', 1);

    $seriesId = (int) $createRes->json('data.id');

    // Duplicate (doc_type, location_id, fin_year) returns 409.
    $this->actingAs($owner)
        ->postJson('/api/v1/number-series', [
            'doc_type' => 'sales_invoice',
            'location_id' => $locA->id,
            'fin_year' => '2026-27',
            'prefix' => 'SI/DUP/',
            'next_number' => 1,
            'padding' => 4,
        ])
        ->assertConflict()
        ->assertJsonPath('code', 'NUMBER_SERIES_DUPLICATE');

    // Update increments version; stale version returns 409 VERSION_CONFLICT.
    $this->actingAs($owner)
        ->putJson("/api/v1/number-series/{$seriesId}", [
            'prefix' => 'SI/MUM/',
            'next_number' => 10,
            'padding' => 4,
            'version' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('data.preview', 'SI/MUM/0010')
        ->assertJsonPath('data.version', 2);

    $this->actingAs($owner)
        ->putJson("/api/v1/number-series/{$seriesId}", [
            'prefix' => 'SI/OLD/',
            'next_number' => 1,
            'padding' => 4,
            'version' => 1,
        ])
        ->assertConflict()
        ->assertJsonPath('code', 'VERSION_CONFLICT');

    // Sequential allocation increments under lock.
    $service = app(NumberSeriesService::class);
    expect($service->nextNumber('sales_invoice', $locA->id, '2026-12-30'))->toBe('SI/MUM/0010');
    expect($service->nextNumber('sales_invoice', $locA->id, '2027-03-31'))->toBe('SI/MUM/0011');

    // Missing series for another location or next FY fails loudly.
    expect(fn () => $service->nextNumber('sales_invoice', $locB->id, '2026-12-30'))
        ->toThrow(ApiException::class);
    expect(fn () => $service->nextNumber('sales_invoice', $locA->id, '2027-04-01'))
        ->toThrow(ApiException::class);

    // Overflow beyond padding throws NUMBER_SERIES_OVERFLOW.
    NumberSeries::query()->whereKey($seriesId)->update(['next_number' => 10000]);
    try {
        $service->nextNumber('sales_invoice', $locA->id, '2026-12-30');
        $this->fail('Expected NUMBER_SERIES_OVERFLOW exception.');
    } catch (ApiException $e) {
        expect($e->errorCode)->toBe('NUMBER_SERIES_OVERFLOW');
    }

    expect(AuditLog::query()->where('action', 'number_series.created')->count())->toBe(1);
    expect(AuditLog::query()->where('action', 'number_series.updated')->count())->toBe(1);
});

it('seeds default number series idempotently for active locations', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class]);
    $this->seed(NumberSeriesSeeder::class);

    $startMonth = (int) (Company::query()->value('financial_year_start_month') ?? FinancialYear::DEFAULT_START_MONTH);
    $expectedFy = FinancialYear::current($startMonth);
    $activeLocationsCount = Location::query()->where('is_active', true)->count();
    $firstCount = NumberSeries::query()->where('fin_year', $expectedFy)->count();

    expect($firstCount)->toBe($activeLocationsCount * 6);

    // Running again does not duplicate rows.
    $this->seed(NumberSeriesSeeder::class);
    expect(NumberSeries::query()->where('fin_year', $expectedFy)->count())->toBe($firstCount);
});
