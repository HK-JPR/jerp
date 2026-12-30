<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Core\Settings\Services\SettingService;
use App\Modules\Masters\Models\Metal;
use App\Modules\Masters\Models\MetalRate;
use App\Modules\Masters\Models\Purity;
use App\Modules\Masters\Services\MetalRateService;
use Database\Seeders\AccessSeeder;
use Database\Seeders\MastersSeeder;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\PartiesAndRatesSeeder;
use Illuminate\Support\Carbon;

it('enforces authentication, permissions, and module flag for metal rate endpoints', function (): void {
    $this->seed([AccessSeeder::class, MastersSeeder::class]);

    $this->getJson('/api/v1/masters/rates/today')->assertUnauthorized();
    $this->getJson('/api/v1/masters/rates')->assertUnauthorized();
    $this->postJson('/api/v1/masters/rates', [])->assertUnauthorized();

    $noPerm = User::factory()->create(['is_active' => true]);
    $this->actingAs($noPerm)->getJson('/api/v1/masters/rates/today')->assertForbidden();
    $this->actingAs($noPerm)->getJson('/api/v1/masters/rates')->assertForbidden();

    $viewer = User::factory()->create(['is_active' => true]);
    $viewer->givePermissionTo('masters.rate.view');
    $this->actingAs($viewer)->getJson('/api/v1/masters/rates/today')->assertOk();
    $this->actingAs($viewer)->getJson('/api/v1/masters/rates')->assertOk();
    $this->actingAs($viewer)->postJson('/api/v1/masters/rates', [])->assertForbidden();

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');
    app(SettingService::class)->save('module.masters.enabled', false, '2026-04-01', null, $owner);
    $this->actingAs($owner)
        ->getJson('/api/v1/masters/rates/today')
        ->assertForbidden()
        ->assertJsonPath('code', 'MODULE_DISABLED');
});

it('publishes append-only rates, rejects floats and mismatched purities, and guards against update/delete', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class, MastersSeeder::class]);

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $gold = Metal::query()->where('code', 'GOLD')->firstOrFail();
    $silver = Metal::query()->where('code', 'SILVER')->firstOrFail();
    $purity22k = Purity::query()->where('metal_id', $gold->id)->where('name', '22K')->firstOrFail();
    $purity999 = Purity::query()->where('metal_id', $silver->id)->where('name', '999 Fine')->firstOrFail();

    // Reject float rates.
    $this->actingAs($owner)->postJson('/api/v1/masters/rates', [
        'metal_id' => $gold->id,
        'purity_id' => $purity22k->id,
        'sale_rate' => 7050.5,
        'buy_rate' => '6850.00',
    ])->assertUnprocessable()->assertJsonValidationErrors(['sale_rate']);

    // Reject mismatched purity/metal.
    $this->actingAs($owner)->postJson('/api/v1/masters/rates', [
        'metal_id' => $gold->id,
        'purity_id' => $purity999->id,
        'sale_rate' => '95.00',
        'buy_rate' => '88.00',
    ])->assertUnprocessable()->assertJsonValidationErrors(['purity_id']);

    // Create valid rate.
    $createRes = $this->actingAs($owner)->postJson('/api/v1/masters/rates', [
        'metal_id' => $gold->id,
        'purity_id' => $purity22k->id,
        'sale_rate' => '7100.5',
        'buy_rate' => '6900.25',
    ]);

    $createRes->assertCreated()
        ->assertJsonPath('data.sale_rate', '7100.50')
        ->assertJsonPath('data.buy_rate', '6900.25')
        ->assertJsonPath('data.location_id', null);

    $rate = MetalRate::query()->findOrFail((int) $createRes->json('data.id'));

    // Append-only guards throw LogicException on update or delete.
    expect(fn () => $rate->update(['sale_rate' => '7200.00']))->toThrow(LogicException::class);
    expect(fn () => $rate->delete())->toThrow(LogicException::class);
});

it('resolves location override with company fallback, detects missing today rates, and filters history', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class, MastersSeeder::class]);

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $gold = Metal::query()->where('code', 'GOLD')->firstOrFail();
    $purity22k = Purity::query()->where('metal_id', $gold->id)->where('name', '22K')->firstOrFail();
    $purity18k = Purity::query()->where('metal_id', $gold->id)->where('name', '18K')->firstOrFail();
    $locations = Location::query()->orderBy('id')->take(2)->get();
    $locA = $locations->firstOrFail();
    $locB = $locations->count() > 1 ? $locations[1] : Location::query()->create([
        'code' => 'LOC-B',
        'name' => 'Branch B',
        'state_code' => '24',
        'is_active' => true,
        'version' => 1,
    ]);

    $yesterday = Carbon::now(MetalRateService::TIMEZONE)->subDay()->setTime(11, 0)->utc();
    $today = Carbon::now(MetalRateService::TIMEZONE)->setTime(9, 30)->utc();

    // Seed yesterday's company-wide 18K rate -> is_today must be false.
    MetalRate::query()->create([
        'metal_id' => $gold->id,
        'purity_id' => $purity18k->id,
        'location_id' => null,
        'sale_rate' => '5500.00',
        'buy_rate' => '5300.00',
        'effective_at' => $yesterday,
        'user_id' => $owner->id,
        'created_at' => $yesterday,
    ]);

    // Seed today's company-wide 22K rate and location A override.
    MetalRate::query()->create([
        'metal_id' => $gold->id,
        'purity_id' => $purity22k->id,
        'location_id' => null,
        'sale_rate' => '7000.00',
        'buy_rate' => '6800.00',
        'effective_at' => $today,
        'user_id' => $owner->id,
        'created_at' => $today,
    ]);
    MetalRate::query()->create([
        'metal_id' => $gold->id,
        'purity_id' => $purity22k->id,
        'location_id' => $locA->id,
        'sale_rate' => '7080.00',
        'buy_rate' => '6880.00',
        'effective_at' => $today,
        'user_id' => $owner->id,
        'created_at' => $today,
    ]);

    // Location A gets override for 22K, company fallback for 18K (is_today=false).
    $boardA = $this->actingAs($owner)->getJson("/api/v1/masters/rates/today?location_id={$locA->id}")
        ->assertOk()
        ->assertJsonPath('data.has_any_today_rate', true)
        ->assertJsonPath('data.has_all_today_rates', false);

    $ratesA = collect($boardA->json('data.rates'))->keyBy('purity_id');
    expect($ratesA[$purity22k->id]['sale_rate'])->toBe('7080.00')
        ->and($ratesA[$purity22k->id]['source'])->toBe('location')
        ->and($ratesA[$purity22k->id]['is_today'])->toBeTrue()
        ->and($ratesA[$purity18k->id]['sale_rate'])->toBe('5500.00')
        ->and($ratesA[$purity18k->id]['source'])->toBe('company')
        ->and($ratesA[$purity18k->id]['is_today'])->toBeFalse();

    // Location B falls back to company-wide for 22K.
    $boardB = $this->actingAs($owner)->getJson("/api/v1/masters/rates/today?location_id={$locB->id}")->assertOk();
    $ratesB = collect($boardB->json('data.rates'))->keyBy('purity_id');
    expect($ratesB[$purity22k->id]['sale_rate'])->toBe('7000.00')
        ->and($ratesB[$purity22k->id]['source'])->toBe('company');

    // History filter for company-wide only returns 2 rows.
    $this->actingAs($owner)->getJson('/api/v1/masters/rates?filter[location_id]=company')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    // Idempotent seeder check.
    $this->seed([PartiesAndRatesSeeder::class]);
    $countAfterSeed = MetalRate::query()->count();
    $this->seed([PartiesAndRatesSeeder::class]);
    expect(MetalRate::query()->count())->toBe($countAfterSeed);
});
