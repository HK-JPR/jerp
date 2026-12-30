<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Access\Cost\CostAwareResource;
use App\Modules\Core\Access\Cost\CostFieldRegistry;
use App\Modules\Core\Access\Cost\CostVisibilityGuard;
use App\Modules\Core\Access\Cost\RedactsCostFields;
use App\Modules\Core\Access\Models\Role;
use App\Support\Exceptions\ApiException;
use Database\Seeders\AccessSeeder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

it('requires authentication on /api/v1/access/cost-fields and returns accurate permission flags per role', function (): void {
    $this->seed(AccessSeeder::class);

    $this->getJson('/api/v1/access/cost-fields')->assertUnauthorized();

    $sales = User::factory()->create(['is_active' => true]);
    $sales->assignRole('Sales');

    $this->actingAs($sales)
        ->getJson('/api/v1/access/cost-fields')
        ->assertOk()
        ->assertJsonPath('data.permissions', [
            'cost.view' => false,
            'margin.view' => false,
        ])
        ->assertJsonPath('data.global.cost_metal', 'cost.view')
        ->assertJsonPath('data.global.margin_percent', 'margin.view');

    $prodMgr = User::factory()->create(['is_active' => true]);
    $prodMgr->assignRole('Production manager');

    $this->actingAs($prodMgr)
        ->getJson('/api/v1/access/cost-fields')
        ->assertOk()
        ->assertJsonPath('data.permissions', [
            'cost.view' => true,
            'margin.view' => false,
        ]);

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $this->actingAs($owner)
        ->getJson('/api/v1/access/cost-fields')
        ->assertOk()
        ->assertJsonPath('data.permissions', [
            'cost.view' => true,
            'margin.view' => true,
        ]);
});

it('omits restricted keys completely in CostAwareResource and RedactsCostFields trait across nested lines', function (): void {
    $this->seed(AccessSeeder::class);

    $samplePayload = [
        'tag_no' => 'TAG-1001',
        'net_wt' => '12.000',
        'sale_rate' => '10000.00',
        'cost_metal' => '112000.00',
        'cost_making' => '5400.00',
        'cost_stone' => '6800.00',
        'cost_other' => '250.00',
        'cost_total' => '124450.00',
        'stock_value' => '124450.00',
        'profit' => '15150.00',
        'margin_percent' => '10.85',
        'lines' => [
            [
                'item' => 'Ring',
                'line_total' => '139600.00',
                'purchase_rate' => '9100.00',
                'karigar_labour_amount' => '3200.00',
                'gross_profit' => '15150.00',
            ],
        ],
    ];

    $makeResource = static fn (array $data): CostAwareResource => new class ($data) extends CostAwareResource {
        protected function costEntity(): ?string
        {
            return 'tag';
        }

        /** @return array<string, mixed> */
        protected function resourceAttributes(Request $request): array
        {
            /** @var array<string, mixed> $payload */
            $payload = $this->resource;

            return $payload;
        }
    };

    $makeTraitResource = static fn (array $data): JsonResource => new class ($data) extends JsonResource {
        use RedactsCostFields;

        /** @return array<string, mixed> */
        public function toArray(Request $request): array
        {
            /** @var array<string, mixed> $payload */
            $payload = $this->resource;

            /** @var array<string, mixed> $filtered */
            $filtered = $this->omitCostFields($payload, $request, 'tag');

            return $filtered;
        }
    };

    $makeRequest = static function (?User $user): Request {
        $req = Request::create('/api/v1/tags', 'GET');
        $req->setUserResolver(static fn (): ?User => $user);

        return $req;
    };

    // 1. No user context => fail closed (zero cost or margin keys anywhere, including nested lines).
    $guestOut = $makeResource($samplePayload)->toArray($makeRequest(null));
    expect($guestOut)->toHaveKeys(['tag_no', 'net_wt', 'sale_rate', 'lines'])
        ->and($guestOut['lines'][0])->toBe(['item' => 'Ring', 'line_total' => '139600.00']);
    foreach (array_keys(CostFieldRegistry::allFields()) as $restricted) {
        expect($guestOut)->not->toHaveKey($restricted)
            ->and($guestOut['lines'][0])->not->toHaveKey($restricted);
    }

    // 2. Inactive Owner => fail closed.
    $inactiveOwner = User::factory()->create(['is_active' => false]);
    $inactiveOwner->assignRole('Owner');
    $inactiveOut = $makeTraitResource($samplePayload)->toArray($makeRequest($inactiveOwner));
    expect($inactiveOut)->not->toHaveKey('cost_metal')
        ->and($inactiveOut)->not->toHaveKey('margin_percent')
        ->and($inactiveOut['lines'][0])->not->toHaveKey('purchase_rate');

    // 3. cost.view only (Production manager) => gets cost keys, zero margin keys.
    $prodMgr = User::factory()->create(['is_active' => true]);
    $prodMgr->assignRole('Production manager');
    $costOnlyOut = $makeResource($samplePayload)->toArray($makeRequest($prodMgr));
    expect($costOnlyOut['cost_metal'])->toBe('112000.00')
        ->and($costOnlyOut['lines'][0]['purchase_rate'])->toBe('9100.00')
        ->and($costOnlyOut)->not->toHaveKey('profit')
        ->and($costOnlyOut)->not->toHaveKey('margin_percent')
        ->and($costOnlyOut['lines'][0])->not->toHaveKey('gross_profit');

    // 4. margin.view only (custom role) => gets margin keys, zero cost keys.
    $marginRole = Role::query()->create([
        'name' => 'Margin Reviewer',
        'guard_name' => 'web',
        'is_system' => false,
        'version' => 1,
    ]);
    $marginRole->givePermissionTo('margin.view');
    $marginUser = User::factory()->create(['is_active' => true]);
    $marginUser->assignRole($marginRole);

    $marginOnlyOut = $makeResource($samplePayload)->toArray($makeRequest($marginUser));
    expect($marginOnlyOut['profit'])->toBe('15150.00')
        ->and($marginOnlyOut['margin_percent'])->toBe('10.85')
        ->and($marginOnlyOut['lines'][0]['gross_profit'])->toBe('15150.00')
        ->and($marginOnlyOut)->not->toHaveKey('cost_metal')
        ->and($marginOnlyOut)->not->toHaveKey('stock_value')
        ->and($marginOnlyOut['lines'][0])->not->toHaveKey('purchase_rate')
        ->and($marginOnlyOut['lines'][0])->not->toHaveKey('karigar_labour_amount');

    // 5. Both permissions (Owner) => receives everything untouched.
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');
    $ownerOut = $makeResource($samplePayload)->toArray($makeRequest($owner));
    expect($ownerOut)->toBe($samplePayload);
});

it('blocks sorting, filtering, and selecting unauthorized cost/margin fields with HTTP 403', function (): void {
    $this->seed(AccessSeeder::class);

    $sales = User::factory()->create(['is_active' => true]);
    $sales->assignRole('Sales');

    $prodMgr = User::factory()->create(['is_active' => true]);
    $prodMgr->assignRole('Production manager');

    // Allowed public query passes for Sales.
    CostVisibilityGuard::assertQueryAllowed(
        ['sort' => '-tag_no,gross_wt', 'filter' => ['status' => 'in_stock'], 'fields' => 'tag_no,net_wt'],
        $sales,
        'tag',
    );

    // Every restricted query variant fails with 403 COST_FIELD_FORBIDDEN.
    $blockedQueries = [
        ['sort' => 'cost_metal'],
        ['sort' => '-margin_percent'],
        ['sort' => 'name,tags.purchase_rate'],
        ['filter' => ['cost_metal' => '1000']],
        ['filter' => ['cost_metal_min' => '1000']],
        ['filter' => ['COST_OTHER' => '50']],
        ['fields' => 'tag_no,stock_value'],
        ['columns' => ['tag_no', 'karigar_labour_charge']],
    ];

    foreach ($blockedQueries as $query) {
        try {
            CostVisibilityGuard::assertQueryAllowed($query, $sales, 'tag');
            $this->fail('Expected 403 ApiException for query: '.json_encode($query));
        } catch (ApiException $e) {
            expect($e->statusCode)->toBe(403)
                ->and($e->errorCode)->toBe('COST_FIELD_FORBIDDEN');
        }
    }

    // Production manager (cost.view only) may sort by cost_metal, but NOT margin_percent.
    CostVisibilityGuard::assertQueryAllowed(['sort' => '-cost_metal'], $prodMgr, 'tag');

    expect(fn () => CostVisibilityGuard::assertQueryAllowed(['sort' => 'margin_percent'], $prodMgr, 'tag'))
        ->toThrow(ApiException::class);

    // Fail-closed for null user.
    expect(fn () => CostVisibilityGuard::assertQueryAllowed(['sort' => 'cost_metal'], null, 'tag'))
        ->toThrow(ApiException::class);
});

it('drops restricted Excel/PDF columns, sanitizes audit/notification payloads, and guards tag templates', function (): void {
    $this->seed(AccessSeeder::class);

    $sales = User::factory()->create(['is_active' => true]);
    $sales->assignRole('Sales');

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $columns = [
        ['key' => 'tag_no', 'label' => 'Tag No'],
        ['key' => 'net_wt', 'label' => 'Net Wt'],
        ['key' => 'cost_metal', 'label' => 'Metal Cost'],
        ['key' => 'custom_landed', 'label' => 'Landed Value', 'permission' => 'cost.view'],
        ['key' => 'margin_percent', 'label' => 'Margin %'],
    ];

    $salesCols = CostFieldRegistry::filterColumns($columns, $sales, 'tag');
    expect(array_column($salesCols, 'key'))->toBe(['tag_no', 'net_wt']);

    $ownerCols = CostFieldRegistry::filterColumns($columns, $owner, 'tag');
    expect(array_column($ownerCols, 'key'))->toBe(['tag_no', 'net_wt', 'cost_metal', 'custom_landed', 'margin_percent']);

    // String column list mode.
    expect(CostFieldRegistry::filterColumns(['tag_no', 'stock_value', 'gross_wt'], $sales))
        ->toBe(['tag_no', 'gross_wt']);

    // Audit/notification sanitization: default omits keys completely; optional placeholder mode redacts values.
    $audit = [
        'action' => 'tag.updated',
        'old' => ['net_wt' => '10.000', 'cost_metal' => '90000.00', 'margin_percent' => '12.00'],
        'new' => ['net_wt' => '12.000', 'cost_metal' => '108000.00', 'margin_percent' => '15.00'],
    ];

    $omitted = CostFieldRegistry::filterPayload($audit, $sales, 'tag');
    expect($omitted['old'])->toBe(['net_wt' => '10.000'])
        ->and($omitted['new'])->toBe(['net_wt' => '12.000']);

    $redacted = CostFieldRegistry::filterPayload($audit, $sales, 'tag', redactWithPlaceholder: true);
    expect($redacted['old']['cost_metal'])->toBe(CostFieldRegistry::REDACTED_VALUE)
        ->and($redacted['new']['margin_percent'])->toBe(CostFieldRegistry::REDACTED_VALUE);

    // Queued job simulation: serialized user_id reloaded cleanly, fails closed if missing/inactive.
    $reloadedSales = User::query()->find($sales->id);
    expect(CostFieldRegistry::filterPayload($audit, $reloadedSales, 'tag')['new'])->toBe(['net_wt' => '12.000']);

    // Tag template guard for cost_code.
    CostFieldRegistry::assertTagTemplateFieldAllowed('tag_no', $sales);
    CostFieldRegistry::assertTagTemplateFieldAllowed('cost_code', $owner);

    expect(fn () => CostFieldRegistry::assertTagTemplateFieldAllowed('cost_code', $sales))
        ->toThrow(ApiException::class);
});
