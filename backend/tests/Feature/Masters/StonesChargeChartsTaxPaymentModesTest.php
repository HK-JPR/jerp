<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Masters\Models\PaymentMode;
use App\Modules\Masters\Models\Stone;
use App\Modules\Masters\Models\TaxCode;
use Database\Seeders\AccessSeeder;
use Database\Seeders\MastersSeeder;

it('resolves effective-dated tax codes accurately', function (): void {
    $this->seed([AccessSeeder::class, MastersSeeder::class]);
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $this->actingAs($owner)
        ->postJson('/api/v1/masters/tax-codes', [
            'code' => 'GST3',
            'name' => 'Revised Jewellery GST',
            'rate' => '4.000',
            'effective_from' => '2027-04-01',
        ])
        ->assertCreated()
        ->assertJsonPath('data.rate', '4.000');

    $this->actingAs($owner)
        ->getJson('/api/v1/masters/tax-codes/effective?code=GST3&as_of=2026-12-30')
        ->assertOk()
        ->assertJsonPath('data.rate', '3.000');

    $this->actingAs($owner)
        ->getJson('/api/v1/masters/tax-codes/effective?code=GST3&as_of=2027-04-01')
        ->assertOk()
        ->assertJsonPath('data.rate', '4.000');

    // Run seeder again to verify idempotency.
    $this->seed(MastersSeeder::class);
    expect(TaxCode::query()->where('code', 'GST3')->count())->toBe(2);
});

it('manages stones, slabbed charge charts, and payment modes with strict decimal strings', function (): void {
    $this->seed([AccessSeeder::class, MastersSeeder::class]);
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    // Stones
    $stoneRes = $this->actingAs($owner)
        ->postJson('/api/v1/masters/stones', [
            'name' => 'Yellow Sapphire',
            'type' => 'precious',
            'unit' => 'carat',
            'rate' => '3200.5',
        ])
        ->assertCreated()
        ->assertJsonPath('data.rate', '3200.50');

    expect(Stone::query()->whereKey($stoneRes->json('data.id'))->value('rate'))->toBe('3200.50');

    // Charge Chart with invalid float rejected.
    $this->actingAs($owner)
        ->postJson('/api/v1/masters/charge-charts', [
            'name' => 'Bad Float Chart',
            'rules' => [
                'making_type' => 'per_gram',
                'making_value' => 850.5,
                'wastage_percent' => '0.000',
                'slabs' => [],
            ],
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CHARGE_CHART_INVALID_RULES');

    // Valid slabbed Charge Chart.
    $chartRes = $this->actingAs($owner)
        ->postJson('/api/v1/masters/charge-charts', [
            'name' => 'Bridal Heavy Slabs',
            'rules' => [
                'making_type' => 'per_gram',
                'making_value' => '900.00',
                'wastage_percent' => '2.000',
                'slabs' => [
                    ['min_wt' => '0.000', 'max_wt' => '20.000', 'making_type' => 'per_gram', 'making_value' => '950.00', 'wastage_percent' => '2.500'],
                    ['min_wt' => '20.000', 'max_wt' => null, 'making_type' => 'percent_of_metal', 'making_value' => '11.00', 'wastage_percent' => '1.500'],
                ],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('data.rules.making_value', '900.00');

    $this->actingAs($owner)
        ->postJson("/api/v1/masters/charge-charts/{$chartRes->json('data.id')}/deactivate", ['version' => 1])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    // Payment Mode
    $modeRes = $this->actingAs($owner)
        ->postJson('/api/v1/masters/payment-modes', [
            'code' => 'rtgs',
            'name' => 'RTGS',
            'is_cash' => false,
            'requires_reference' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.code', 'RTGS')
        ->assertJsonPath('data.requires_reference', true);

    expect(PaymentMode::query()->whereKey($modeRes->json('data.id'))->value('is_cash'))->toBeFalse();
});
