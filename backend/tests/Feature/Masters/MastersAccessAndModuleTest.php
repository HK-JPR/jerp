<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Settings\Services\SettingService;
use Database\Seeders\AccessSeeder;
use Database\Seeders\MastersSeeder;

it('enforces authentication and entity permissions across masters endpoints', function (): void {
    $this->seed([AccessSeeder::class, MastersSeeder::class]);

    foreach (['metals', 'purities', 'tax-codes', 'charge-charts', 'categories', 'items', 'stones', 'payment-modes'] as $resource) {
        $this->getJson("/api/v1/masters/{$resource}")->assertUnauthorized();
    }

    $noPermUser = User::factory()->create(['is_active' => true]);
    foreach (['metals', 'purities', 'tax-codes', 'charge-charts', 'categories', 'items', 'stones', 'payment-modes'] as $resource) {
        $this->actingAs($noPermUser)->getJson("/api/v1/masters/{$resource}")->assertForbidden();
    }

    // Cashier can read tax codes and payment modes for billing, but cannot edit them or read metals.
    $cashier = User::factory()->create(['is_active' => true]);
    $cashier->assignRole('Cashier');
    $this->actingAs($cashier)->getJson('/api/v1/masters/tax-codes')->assertOk();
    $this->actingAs($cashier)->getJson('/api/v1/masters/payment-modes')->assertOk();
    $this->actingAs($cashier)->postJson('/api/v1/masters/tax-codes', [
        'code' => 'GST12',
        'name' => 'GST 12%',
        'rate' => '12.000',
        'effective_from' => '2026-04-01',
    ])->assertForbidden();
    $this->actingAs($cashier)->getJson('/api/v1/masters/metals')->assertForbidden();
});

it('blocks masters api with 403 MODULE_DISABLED when module.masters.enabled is false', function (): void {
    $this->seed([AccessSeeder::class, MastersSeeder::class]);

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    app(SettingService::class)->save('module.masters.enabled', false, '2026-04-01', null, $owner);

    $this->actingAs($owner)
        ->getJson('/api/v1/masters/metals')
        ->assertForbidden()
        ->assertJsonPath('code', 'MODULE_DISABLED');

    $this->actingAs($owner)
        ->getJson('/api/v1/masters/items')
        ->assertForbidden()
        ->assertJsonPath('code', 'MODULE_DISABLED');
});
