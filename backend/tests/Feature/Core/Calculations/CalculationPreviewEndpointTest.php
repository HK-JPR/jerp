<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Access\Models\UserScope;
use App\Modules\Core\Organization\Models\Company;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Core\Settings\Models\Setting;
use App\Modules\Masters\Models\Category;
use App\Modules\Masters\Models\ChargeChart;
use App\Modules\Masters\Models\Item;
use App\Modules\Masters\Models\Metal;
use App\Modules\Masters\Models\MetalRate;
use App\Modules\Masters\Models\Party;
use App\Modules\Masters\Models\Purity;
use App\Modules\Masters\Models\Stone;
use App\Modules\Masters\Models\TaxCode;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed(AccessSeeder::class);

    $this->company = Company::factory()->create([
        'legal_name' => 'Alankar Jewels Pvt Ltd',
        'state_code' => '27',
    ]);

    $this->locMh = Location::factory()->create([
        'code' => 'MUM',
        'name' => 'Mumbai Flagship',
        'state_code' => '27',
        'is_active' => true,
    ]);

    $this->locKa = Location::factory()->create([
        'code' => 'BLR',
        'name' => 'Bengaluru Branch',
        'state_code' => '29',
        'is_active' => true,
    ]);

    $this->dept = Department::factory()->create([
        'code' => 'GEN',
        'name' => 'General',
        'is_general' => true,
        'is_active' => true,
    ]);

    $this->gold = Metal::query()->create(['code' => 'GOLD', 'name' => 'Gold', 'is_active' => true, 'version' => 1]);
    $this->purity22k = Purity::query()->create(['metal_id' => $this->gold->id, 'name' => '22K', 'percent' => '91.600', 'is_active' => true, 'version' => 1]);
    $this->purity18k = Purity::query()->create(['metal_id' => $this->gold->id, 'name' => '18K', 'percent' => '75.000', 'is_active' => true, 'version' => 1]);

    $this->gst3 = TaxCode::query()->create([
        'code' => 'GST3',
        'name' => 'Jewellery GST 3%',
        'rate' => '3.000',
        'effective_from' => '2017-07-01',
        'is_active' => true,
        'version' => 1,
    ]);

    $this->chart = ChargeChart::query()->create([
        'name' => 'Tiered Gold Making',
        'rules' => [
            'making_type' => 'fixed',
            'making_value' => '1000.00',
            'wastage_percent' => '0.000',
            'slabs' => [
                ['min_wt' => '0.000', 'max_wt' => '10.000', 'making_type' => 'per_piece', 'making_value' => '1500.00', 'wastage_percent' => '10.000'],
                ['min_wt' => '10.000', 'max_wt' => null, 'making_type' => 'per_gram', 'making_value' => '800.00', 'wastage_percent' => '0.000'],
            ],
        ],
        'is_active' => true,
        'version' => 1,
    ]);

    $this->category = Category::query()->create([
        'name' => 'Gold Necklaces',
        'metal_id' => $this->gold->id,
        'hsn_code' => '7113',
        'tax_code_id' => $this->gst3->id,
        'allowed_loss_percent' => '1.500',
        'is_active' => true,
        'version' => 1,
    ]);

    $this->item = Item::query()->create([
        'category_id' => $this->category->id,
        'code' => 'GN22',
        'name' => '22K Necklace',
        'unit' => 'gram',
        'stock_type' => 'tagged',
        'default_making_chart_id' => $this->chart->id,
        'huid_exempt' => false,
        'is_active' => true,
        'version' => 1,
    ]);

    $this->diamond = Stone::query()->create([
        'name' => 'Round Brilliant Diamond',
        'type' => 'diamond',
        'unit' => 'carat',
        'rate' => '4000.00',
        'is_active' => true,
        'version' => 1,
    ]);

    $this->partySameState = Party::query()->create([
        'code' => 'PTY-0001',
        'name' => 'Aarav Mehta',
        'types' => ['customer'],
        'state_code' => '27',
        'is_active' => true,
        'version' => 1,
    ]);

    $this->partyOtherState = Party::query()->create([
        'code' => 'PTY-0002',
        'name' => 'Priya Nair',
        'types' => ['customer'],
        'state_code' => '29',
        'is_active' => true,
        'version' => 1,
    ]);

    $this->owner = User::factory()->create(['is_active' => true]);
    $this->owner->assignRole('Owner');
    UserScope::query()->create(['user_id' => $this->owner->id, 'location_id' => $this->locMh->id, 'department_id' => $this->dept->id]);
    UserScope::query()->create(['user_id' => $this->owner->id, 'location_id' => $this->locKa->id, 'department_id' => $this->dept->id]);

    $this->salesUser = User::factory()->create(['is_active' => true]);
    $this->salesUser->assignRole('Sales');
    UserScope::query()->create(['user_id' => $this->salesUser->id, 'location_id' => $this->locMh->id, 'department_id' => $this->dept->id]);

    $this->prodUser = User::factory()->create(['is_active' => true]);
    $this->prodUser->assignRole('Production manager');
    UserScope::query()->create(['user_id' => $this->prodUser->id, 'location_id' => $this->locMh->id, 'department_id' => $this->dept->id]);
});

it('requires authentication and checks per-mode permissions', function (): void {
    $retailPayload = [
        'mode' => 'retail',
        'lines' => [
            ['gross_wt' => '12.500', 'purity_percent' => '91.600', 'rate' => '10000.00', 'tax_rate' => '3.000'],
        ],
    ];

    $this->postJson('/api/v1/calculations/preview', $retailPayload)->assertStatus(401);

    // User with no roles/permissions -> 403
    $bareUser = User::factory()->create(['is_active' => true]);
    $this->actingAs($bareUser);
    $this->postJson('/api/v1/calculations/preview', $retailPayload)->assertStatus(403);

    // Sales user can preview retail, but not karigar_reconciliation
    $this->actingAs($this->salesUser);
    $this->postJson('/api/v1/calculations/preview', $retailPayload)->assertOk();
    $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'karigar_reconciliation',
        'reconciliation' => [
            'issued' => ['net_wt' => '100.000', 'purity_percent' => '91.600'],
            'finished' => ['net_wt' => '92.000', 'purity_percent' => '91.600'],
            'allowed_loss_percent' => '1.500',
        ],
    ])->assertStatus(403);

    // Production manager can preview karigar_reconciliation, but not wholesale
    $this->actingAs($this->prodUser);
    $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'karigar_reconciliation',
        'reconciliation' => [
            'issued' => ['net_wt' => '100.000', 'purity_percent' => '91.600'],
            'finished' => ['net_wt' => '92.000', 'purity_percent' => '91.600'],
            'returned' => ['net_wt' => '5.000', 'purity_percent' => '91.600'],
            'scrap' => ['net_wt' => '1.000', 'purity_percent' => '91.600'],
            'allowed_loss_percent' => '1.500',
        ],
    ])->assertOk()
        ->assertJsonPath('data.loss_fine_wt', '1.832')
        ->assertJsonPath('data.allowed_loss_fine_wt', '1.264')
        ->assertJsonPath('data.excess_loss_fine_wt', '0.568')
        ->assertJsonPath('data.needs_approval', true);

    $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'wholesale',
        'lines' => [['net_wt' => '200.000', 'purity_percent' => '91.600', 'wastage_percent' => '2.000', 'labour_rate' => '250.00']],
    ])->assertStatus(403);
});

it('rejects out-of-scope location_id with 404 and float decimal values with 422', function (): void {
    $this->actingAs($this->salesUser);

    $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'retail',
        'location_id' => $this->locKa->id, // not assigned to salesUser
        'lines' => [
            ['gross_wt' => '12.500', 'purity_percent' => '91.600', 'rate' => '10000.00'],
        ],
    ])->assertStatus(404);

    $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'retail',
        'location_id' => $this->locMh->id,
        'lines' => [
            ['gross_wt' => 12.5, 'purity_percent' => '91.600', 'rate' => '10000.00'],
        ],
    ])->assertStatus(422);
});

it('resolves masters, location rate override, state GST mode, and enforces price.override', function (): void {
    $nowUtc = Carbon::now('UTC');

    // Company-wide rate
    MetalRate::query()->create([
        'metal_id' => $this->gold->id,
        'purity_id' => $this->purity22k->id,
        'location_id' => null,
        'sale_rate' => '9800.00',
        'buy_rate' => '9500.00',
        'effective_at' => $nowUtc,
        'user_id' => $this->owner->id,
        'created_at' => $nowUtc,
    ]);

    // Location override rate for Mumbai
    MetalRate::query()->create([
        'metal_id' => $this->gold->id,
        'purity_id' => $this->purity22k->id,
        'location_id' => $this->locMh->id,
        'sale_rate' => '10000.00',
        'buy_rate' => '9700.00',
        'effective_at' => $nowUtc,
        'user_id' => $this->owner->id,
        'created_at' => $nowUtc,
    ]);

    $this->actingAs($this->salesUser);

    // Example A via masters + same-state party auto-detection
    $res = $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'retail',
        'location_id' => $this->locMh->id,
        'party_id' => $this->partySameState->id,
        'lines' => [
            [
                'item_id' => $this->item->id,
                'purity_id' => $this->purity22k->id,
                'gross_wt' => '12.500',
                'stones' => [['stone_id' => $this->diamond->id, 'carats' => '2.500']],
            ],
        ],
    ])->assertOk();

    $res->assertJsonPath('data.is_inter_state', false)
        ->assertJsonPath('data.lines.0.rate', '10000.00')
        ->assertJsonPath('data.lines.0.rate_source', 'location')
        ->assertJsonPath('data.lines.0.rate_is_today', true)
        ->assertJsonPath('data.lines.0.net_wt', '12.000')
        ->assertJsonPath('data.lines.0.fine_wt', '10.992')
        ->assertJsonPath('data.lines.0.making_amount', '9600.00')
        ->assertJsonPath('data.lines.0.stone_amount', '10000.00')
        ->assertJsonPath('data.lines.0.taxable', '139600.00')
        ->assertJsonPath('data.lines.0.cgst', '2094.00')
        ->assertJsonPath('data.lines.0.sgst', '2094.00')
        ->assertJsonPath('data.lines.0.line_total', '143788.00')
        ->assertJsonPath('data.totals.payable', '143788.00');

    // Ensure no cost or margin keys leak
    expect($res->json('data.lines.0'))->not->toHaveKeys(['cost_metal', 'cost_total', 'margin', 'profit']);

    // Inter-state party auto-detection (Mumbai 27 -> Karnataka 29)
    $interRes = $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'retail',
        'location_id' => $this->locMh->id,
        'party_id' => $this->partyOtherState->id,
        'lines' => [
            [
                'item_id' => $this->item->id,
                'purity_id' => $this->purity22k->id,
                'gross_wt' => '12.500',
                'stones' => [['stone_id' => $this->diamond->id, 'carats' => '2.500']],
            ],
        ],
    ])->assertOk();

    $interRes->assertJsonPath('data.is_inter_state', true)
        ->assertJsonPath('data.lines.0.cgst', '0.00')
        ->assertJsonPath('data.lines.0.sgst', '0.00')
        ->assertJsonPath('data.lines.0.igst', '4188.00');

    // Sales user attempting rate override -> 403 PRICE_OVERRIDE_FORBIDDEN
    $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'retail',
        'location_id' => $this->locMh->id,
        'lines' => [
            [
                'purity_id' => $this->purity22k->id,
                'gross_wt' => '10.000',
                'rate' => '9999.00',
            ],
        ],
    ])->assertStatus(403)
        ->assertJsonPath('code', 'PRICE_OVERRIDE_FORBIDDEN');

    // Owner has price.override -> allowed
    $this->actingAs($this->owner);
    $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'retail',
        'location_id' => $this->locMh->id,
        'lines' => [
            [
                'purity_id' => $this->purity22k->id,
                'gross_wt' => '10.000',
                'rate' => '9999.00',
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('data.lines.0.rate_source', 'override')
        ->assertJsonPath('data.lines.0.metal_amount', '99990.00');
});

it('blocks missing today rate when setting is true and falls back when false', function (): void {
    $yesterdayUtc = Carbon::now('Asia/Kolkata')->subDay()->setTime(11, 0)->utc();

    MetalRate::query()->create([
        'metal_id' => $this->gold->id,
        'purity_id' => $this->purity18k->id,
        'location_id' => null,
        'sale_rate' => '8200.00',
        'buy_rate' => '7900.00',
        'effective_at' => $yesterdayUtc,
        'user_id' => $this->owner->id,
        'created_at' => $yesterdayUtc,
    ]);

    $this->actingAs($this->salesUser);

    // Default billing.require_today_rate is true -> 422 MISSING_TODAY_RATE
    $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'retail',
        'location_id' => $this->locMh->id,
        'lines' => [
            ['purity_id' => $this->purity18k->id, 'gross_wt' => '8.000'],
        ],
    ])->assertStatus(422)
        ->assertJsonPath('code', 'MISSING_TODAY_RATE');

    // Switch billing.require_today_rate off for Mumbai
    Setting::query()->create([
        'key' => 'billing.require_today_rate',
        'location_id' => $this->locMh->id,
        'value' => ['v' => false],
        'effective_from' => '2026-01-01',
    ]);

    $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'retail',
        'location_id' => $this->locMh->id,
        'lines' => [
            ['purity_id' => $this->purity18k->id, 'gross_wt' => '8.000'],
        ],
    ])->assertOk()
        ->assertJsonPath('data.lines.0.rate', '8200.00')
        ->assertJsonPath('data.lines.0.rate_is_today', false)
        ->assertJsonPath('data.lines.0.rate_source', 'company');
});

it('respects effective-dated settings for making basis and round-off', function (): void {
    Setting::query()->create([
        'key' => 'billing.making_per_gram_basis',
        'location_id' => null,
        'value' => ['v' => 'gross'],
        'effective_from' => '2026-06-01',
    ]);

    Setting::query()->create([
        'key' => 'billing.round_off_enabled',
        'location_id' => null,
        'value' => ['v' => false],
        'effective_from' => '2026-06-01',
    ]);

    $this->actingAs($this->owner);

    // Before 2026-06-01: defaults (net basis, round-off enabled)
    $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'retail',
        'as_of' => '2026-05-31',
        'is_inter_state' => false,
        'lines' => [
            [
                'gross_wt' => '12.500',
                'stone_carats' => '2.500',
                'purity_percent' => '91.600',
                'rate' => '10000.00',
                'making_type' => 'per_gram',
                'making_value' => '800.00',
                'tax_rate' => '3.000',
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('data.settings.making_per_gram_basis', 'net')
        ->assertJsonPath('data.lines.0.making_amount', '9600.00');

    // On/after 2026-06-01: gross basis, round-off disabled
    $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'retail',
        'as_of' => '2026-06-01',
        'is_inter_state' => true,
        'lines' => [
            [
                'gross_wt' => '12.500',
                'stone_carats' => '2.500',
                'purity_percent' => '91.600',
                'rate' => '10000.00',
                'making_type' => 'per_gram',
                'making_value' => '800.00',
                'tax_rate' => '3.000',
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('data.settings.making_per_gram_basis', 'gross')
        ->assertJsonPath('data.settings.round_off_enabled', false)
        ->assertJsonPath('data.lines.0.making_amount', '10000.00');
});

it('serves wholesale and rate cut previews with exact docs/07 outputs', function (): void {
    $this->actingAs($this->owner);

    $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'wholesale',
        'is_inter_state' => false,
        'lines' => [
            [
                'net_wt' => '200.000',
                'purity_percent' => '91.600',
                'wastage_percent' => '2.000',
                'labour_rate' => '250.00',
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('data.lines.0.billed_fine_wt', '187.200')
        ->assertJsonPath('data.lines.0.labour_amount', '50000.00')
        ->assertJsonPath('data.totals.party_metal_delta', '187.200')
        ->assertJsonPath('data.totals.party_money_delta', '50000.00');

    $this->postJson('/api/v1/calculations/preview', [
        'mode' => 'rate_cut',
        'rate_cut' => [
            'fine_wt' => '100.000',
            'rate' => '10900.00',
            'opening_metal_balance' => '187.200',
        ],
    ])->assertOk()
        ->assertJsonPath('data.metal_delta', '-100.000')
        ->assertJsonPath('data.money_amount', '1090000.00')
        ->assertJsonPath('data.closing_metal_balance', '87.200');
});
