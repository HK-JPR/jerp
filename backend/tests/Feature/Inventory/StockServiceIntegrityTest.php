<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Access\Cost\CostFieldRegistry;
use App\Modules\Core\Access\Models\UserScope;
use App\Modules\Core\Access\Scope\ScopeContext;
use App\Modules\Core\Access\Scope\ScopeContextHolder;
use App\Modules\Core\Documents\Models\Document;
use App\Modules\Core\Documents\Models\DocumentLine;
use App\Modules\Core\Documents\Models\WorkflowDefinition;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Core\Settings\Models\Setting;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Tag;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Masters\Models\Category;
use App\Modules\Masters\Models\Item;
use App\Modules\Masters\Models\Metal;
use App\Modules\Masters\Models\Party;
use App\Modules\Masters\Models\Purity;
use App\Modules\Masters\Models\Stone;
use App\Support\Exceptions\ApiException;
use Database\Seeders\AccessSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(AccessSeeder::class);

    $this->owner = User::factory()->create(['is_active' => true]);
    $this->owner->assignRole('Owner');

    $this->locMh = Location::factory()->create(['code' => 'MUM', 'name' => 'Mumbai', 'state_code' => '27', 'is_active' => true]);
    $this->locKa = Location::factory()->create(['code' => 'BLR', 'name' => 'Bengaluru', 'state_code' => '29', 'is_active' => true]);

    $this->deptShowroom = Department::factory()->create(['code' => 'SHW', 'name' => 'Showroom', 'is_general' => true, 'is_active' => true]);
    $this->deptVault = Department::factory()->create(['code' => 'VLT', 'name' => 'Vault', 'is_general' => false, 'is_active' => true]);

    UserScope::query()->create(['user_id' => $this->owner->id, 'location_id' => $this->locMh->id, 'department_id' => $this->deptShowroom->id]);
    UserScope::query()->create(['user_id' => $this->owner->id, 'location_id' => $this->locMh->id, 'department_id' => $this->deptVault->id]);
    UserScope::query()->create(['user_id' => $this->owner->id, 'location_id' => $this->locKa->id, 'department_id' => $this->deptShowroom->id]);

    $this->gold = Metal::query()->create(['code' => 'GOLD', 'name' => 'Gold', 'is_active' => true, 'version' => 1]);
    $this->silver = Metal::query()->create(['code' => 'SILVER', 'name' => 'Silver', 'is_active' => true, 'version' => 1]);

    $this->purity22k = Purity::query()->create(['metal_id' => $this->gold->id, 'name' => '22K', 'percent' => '91.600', 'is_active' => true, 'version' => 1]);
    $this->purity925 = Purity::query()->create(['metal_id' => $this->silver->id, 'name' => '925', 'percent' => '92.500', 'is_active' => true, 'version' => 1]);

    $this->goldCat = Category::query()->create(['name' => 'Gold Rings', 'metal_id' => $this->gold->id, 'hsn_code' => '7113', 'is_active' => true, 'version' => 1]);
    $this->silverCat = Category::query()->create(['name' => 'Silver Articles', 'metal_id' => $this->silver->id, 'hsn_code' => '7113', 'is_active' => true, 'version' => 1]);

    $this->goldRing = Item::query()->create([
        'category_id' => $this->goldCat->id,
        'code' => 'GR22',
        'name' => '22K Gold Ring',
        'unit' => 'gram',
        'stock_type' => 'tagged',
        'huid_exempt' => false,
        'is_active' => true,
        'version' => 1,
    ]);
    $this->exemptItem = Item::query()->create([
        'category_id' => $this->goldCat->id,
        'code' => 'KP22',
        'name' => 'Kundan Polki Stud',
        'unit' => 'gram',
        'stock_type' => 'tagged',
        'huid_exempt' => true,
        'is_active' => true,
        'version' => 1,
    ]);
    $this->silverItem = Item::query()->create([
        'category_id' => $this->silverCat->id,
        'code' => 'SA925',
        'name' => 'Silver Bowl',
        'unit' => 'gram',
        'stock_type' => 'tagged',
        'huid_exempt' => false,
        'is_active' => true,
        'version' => 1,
    ]);
    $this->bullion = Item::query()->create([
        'category_id' => $this->goldCat->id,
        'code' => 'GBUL',
        'name' => 'Gold Bullion',
        'unit' => 'gram',
        'stock_type' => 'loose',
        'huid_exempt' => true,
        'is_active' => true,
        'version' => 1,
    ]);

    $this->diamond = Stone::query()->create(['name' => 'Diamond', 'type' => 'diamond', 'unit' => 'carat', 'rate' => '4000.00', 'is_active' => true, 'version' => 1]);

    $this->karigar = Party::query()->create(['code' => 'PTY-K1', 'name' => 'Ramesh Karigar', 'types' => ['karigar'], 'is_active' => true, 'version' => 1]);
    $this->customer = Party::query()->create(['code' => 'PTY-C1', 'name' => 'Meera Mehta', 'types' => ['customer'], 'is_active' => true, 'version' => 1]);

    $this->workflow = WorkflowDefinition::query()->create([
        'doc_type' => 'sales_invoice',
        'version' => 1,
        'definition' => ['doc_type' => 'sales_invoice', 'statuses' => ['draft', 'posted', 'cancelled'], 'transitions' => []],
        'status' => WorkflowDefinition::STATUS_PUBLISHED,
        'lock_version' => 1,
    ]);

    $this->doc1 = Document::query()->create([
        'doc_type' => 'sales_invoice',
        'doc_date' => '2027-01-02',
        'location_id' => $this->locMh->id,
        'department_id' => $this->deptShowroom->id,
        'status' => Document::STATUS_DRAFT,
        'workflow_version_id' => $this->workflow->id,
    ]);
    $this->doc2 = Document::query()->create([
        'doc_type' => 'sales_invoice',
        'doc_date' => '2027-01-02',
        'location_id' => $this->locMh->id,
        'department_id' => $this->deptShowroom->id,
        'status' => Document::STATUS_DRAFT,
        'workflow_version_id' => $this->workflow->id,
    ]);

    $this->stock = app(StockService::class);
    $this->scopeHolder = app(ScopeContextHolder::class);
    $this->scopeHolder->set(ScopeContext::forUser($this->owner));
});

afterEach(function (): void {
    $this->scopeHolder->set(null);
});

it('creates tags with stones, exact decimal weights, active HUID uniqueness, and releases HUID when inactive', function (): void {
    $tag = $this->stock->createTag(
        data: [
            'tag_no' => 'TAG-0001',
            'item_id' => $this->goldRing->id,
            'purity_id' => $this->purity22k->id,
            'huid' => 'ab12cd',
            'gross_wt' => '12.500',
            'stone_wt' => '0.500',
            'pcs' => 1,
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptShowroom->id,
            'cost_metal' => '80000.00',
            'cost_making' => '5000.00',
            'cost_stone' => '6000.00',
            'cost_other' => '500.00',
            'cost_code' => 'XK-92',
            'stones' => [
                ['stone_id' => $this->diamond->id, 'pcs' => 2, 'carat' => '2.500', 'rate' => '4000.00', 'amount' => '10000.00'],
            ],
        ],
        docType: 'opening_stock',
        docId: 1001,
        actor: $this->owner,
    );

    expect($tag->huid)->toBe('AB12CD')
        ->and($tag->net_wt)->toBe('12.000')
        ->and($tag->fine_wt)->toBe('10.992')
        ->and($tag->status)->toBe(Tag::STATUS_IN_STOCK)
        ->and($tag->stones)->toHaveCount(1);

    // Duplicate tag_no rejected
    expect(fn () => $this->stock->createTag(
        data: [
            'tag_no' => 'TAG-0001',
            'item_id' => $this->goldRing->id,
            'purity_id' => $this->purity22k->id,
            'gross_wt' => '5.000',
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptShowroom->id,
        ],
        docType: 'opening_stock',
        docId: 1002,
        actor: $this->owner,
    ))->toThrow(ApiException::class);

    // Invalid HUID format rejected
    expect(fn () => $this->stock->createTag(
        data: [
            'tag_no' => 'TAG-0002',
            'item_id' => $this->goldRing->id,
            'purity_id' => $this->purity22k->id,
            'huid' => 'BAD!',
            'gross_wt' => '5.000',
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptShowroom->id,
        ],
        docType: 'opening_stock',
        docId: 1003,
        actor: $this->owner,
    ))->toThrow(ApiException::class);

    // Duplicate active HUID rejected
    expect(fn () => $this->stock->createTag(
        data: [
            'tag_no' => 'TAG-0003',
            'item_id' => $this->goldRing->id,
            'purity_id' => $this->purity22k->id,
            'huid' => 'AB12CD',
            'gross_wt' => '5.000',
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptShowroom->id,
        ],
        docType: 'opening_stock',
        docId: 1004,
        actor: $this->owner,
    ))->toThrow(ApiException::class);

    // Sell tag -> releases active_huid uniqueness so a new tag can reuse it
    $this->stock->sellTag($tag->id, 'sales_invoice', $this->doc1->id, $this->owner);

    $reused = $this->stock->createTag(
        data: [
            'tag_no' => 'TAG-0004',
            'item_id' => $this->goldRing->id,
            'purity_id' => $this->purity22k->id,
            'huid' => 'AB12CD',
            'gross_wt' => '6.000',
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptShowroom->id,
        ],
        docType: 'opening_stock',
        docId: 1005,
        actor: $this->owner,
    );

    expect($reused->huid)->toBe('AB12CD')
        ->and($this->stock->reconcileBalances())->toBe([]);
});

it('enforces sale eligibility (in_stock or reserved for the exact same document)', function (): void {
    $tag = $this->stock->createTag(
        data: [
            'tag_no' => 'TAG-RES1',
            'item_id' => $this->goldRing->id,
            'purity_id' => $this->purity22k->id,
            'huid' => 'RS1234',
            'gross_wt' => '10.000',
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptShowroom->id,
        ],
        docType: 'opening_stock',
        docId: 1,
        actor: $this->owner,
    );

    $reserved = $this->stock->reserveTag($tag->id, $this->doc1->id, $this->owner);
    expect($reserved->status)->toBe(Tag::STATUS_RESERVED)
        ->and($reserved->reserved_document_id)->toBe($this->doc1->id);

    // Selling from another document must fail with 409
    expect(fn () => $this->stock->sellTag($tag->id, 'sales_invoice', $this->doc2->id, $this->owner))
        ->toThrow(ApiException::class);

    // Selling from the reserving document succeeds
    $this->stock->sellTag($tag->id, 'sales_invoice', $this->doc1->id, $this->owner);
    $fresh = Tag::query()->findOrFail($tag->id);
    expect($fresh->status)->toBe(Tag::STATUS_SOLD)
        ->and($fresh->reserved_document_id)->toBeNull();

    // Double-selling a sold tag fails
    expect(fn () => $this->stock->sellTag($tag->id, 'sales_invoice', $this->doc2->id, $this->owner))
        ->toThrow(ApiException::class);

    expect($this->stock->reconcileBalances())->toBe([]);
});

it('enforces huid.required setting per location while exempting huid_exempt and non-gold items', function (): void {
    Setting::query()->create([
        'key' => 'huid.required',
        'location_id' => $this->locMh->id,
        'value' => ['v' => true],
        'effective_from' => '2026-01-01',
    ]);

    $goldNoHuid = $this->stock->createTag(
        data: [
            'tag_no' => 'TAG-NOHUID',
            'item_id' => $this->goldRing->id,
            'purity_id' => $this->purity22k->id,
            'gross_wt' => '5.000',
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptShowroom->id,
        ],
        docType: 'opening_stock',
        docId: 10,
        actor: $this->owner,
    );

    $exemptTag = $this->stock->createTag(
        data: [
            'tag_no' => 'TAG-EXEMPT',
            'item_id' => $this->exemptItem->id,
            'purity_id' => $this->purity22k->id,
            'gross_wt' => '5.000',
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptShowroom->id,
        ],
        docType: 'opening_stock',
        docId: 11,
        actor: $this->owner,
    );

    $silverTag = $this->stock->createTag(
        data: [
            'tag_no' => 'TAG-SILVER',
            'item_id' => $this->silverItem->id,
            'purity_id' => $this->purity925->id,
            'gross_wt' => '50.000',
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptShowroom->id,
        ],
        docType: 'opening_stock',
        docId: 12,
        actor: $this->owner,
    );

    expect(fn () => $this->stock->sellTag($goldNoHuid->id, 'sales_invoice', $this->doc1->id, $this->owner))
        ->toThrow(ApiException::class);

    $this->stock->sellTag($exemptTag->id, 'sales_invoice', $this->doc1->id, $this->owner);
    $this->stock->sellTag($silverTag->id, 'sales_invoice', $this->doc1->id, $this->owner);

    expect(Tag::query()->findOrFail($exemptTag->id)->status)->toBe(Tag::STATUS_SOLD)
        ->and(Tag::query()->findOrFail($silverTag->id)->status)->toBe(Tag::STATUS_SOLD)
        ->and(Tag::query()->findOrFail($goldNoHuid->id)->status)->toBe(Tag::STATUS_IN_STOCK);
});

it('tracks full tag lifecycle transitions and keeps stock_balances equal to stock_movements', function (): void {
    $tag = $this->stock->createTag(
        data: [
            'tag_no' => 'TAG-LIFE',
            'item_id' => $this->goldRing->id,
            'purity_id' => $this->purity22k->id,
            'huid' => 'LF9988',
            'gross_wt' => '20.000',
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptShowroom->id,
        ],
        docType: 'purchase_bill',
        docId: 50,
        actor: $this->owner,
    );

    $this->stock->issueTagToParty($tag->id, $this->customer->id, Tag::STATUS_ON_APPROVAL, 'approval_issue', 51, $this->owner);
    expect(Tag::query()->findOrFail($tag->id)->status)->toBe(Tag::STATUS_ON_APPROVAL)
        ->and($this->stock->reconcileBalances())->toBe([]);

    // Cannot sell while on_approval
    expect(fn () => $this->stock->sellTag($tag->id, 'sales_invoice', $this->doc1->id, $this->owner))
        ->toThrow(ApiException::class);

    $this->stock->returnTagFromParty($tag->id, 'approval_return', 52, actor: $this->owner);
    expect(Tag::query()->findOrFail($tag->id)->status)->toBe(Tag::STATUS_IN_STOCK)
        ->and($this->stock->reconcileBalances())->toBe([]);

    $this->stock->issueTagToParty($tag->id, $this->karigar->id, Tag::STATUS_WITH_KARIGAR, 'job_issue', 53, $this->owner);
    $this->stock->returnTagFromParty($tag->id, 'job_receipt', 54, $this->locMh->id, $this->deptVault->id, $this->owner);
    expect(Tag::query()->findOrFail($tag->id)->department_id)->toBe($this->deptVault->id)
        ->and($this->stock->reconcileBalances())->toBe([]);

    $this->stock->dispatchTag($tag->id, $this->owner);
    expect(Tag::query()->findOrFail($tag->id)->status)->toBe(Tag::STATUS_IN_TRANSIT);

    // Cannot sell while in_transit
    expect(fn () => $this->stock->sellTag($tag->id, 'sales_invoice', $this->doc1->id, $this->owner))
        ->toThrow(ApiException::class);

    $this->stock->receiveTag($tag->id, 'stock_transfer', 55, $this->locKa->id, $this->deptShowroom->id, $this->owner);
    $received = Tag::query()->findOrFail($tag->id);
    expect($received->status)->toBe(Tag::STATUS_IN_STOCK)
        ->and($received->location_id)->toBe($this->locKa->id)
        ->and($this->stock->reconcileBalances())->toBe([]);

    $this->stock->moveTag($tag->id, 'dept_move', 56, $this->locMh->id, $this->deptShowroom->id, $this->owner);
    $this->stock->sellTag($tag->id, 'sales_invoice', $this->doc1->id, $this->owner);
    $this->stock->returnSoldTag($tag->id, 'sales_return', 57, $this->locMh->id, $this->deptShowroom->id, $this->owner);
    $this->stock->meltTag($tag->id, 'melt_note', 58, $this->owner);

    expect(Tag::query()->findOrFail($tag->id)->status)->toBe(Tag::STATUS_MELTED)
        ->and($this->stock->reconcileBalances())->toBe([]);
});

it('handles loose stock moves and blocks negative stock atomically', function (): void {
    $this->stock->receiveLoose(
        data: [
            'item_id' => $this->bullion->id,
            'purity_id' => $this->purity22k->id,
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptVault->id,
            'pcs' => 2,
            'gross_wt' => '100.000',
            'net_wt' => '100.000',
            'fine_wt' => '91.600',
        ],
        docType: 'opening_stock',
        docId: 201,
        actor: $this->owner,
    );

    // Over-issue blocked without partial change
    expect(fn () => $this->stock->issueLoose(
        data: [
            'item_id' => $this->bullion->id,
            'purity_id' => $this->purity22k->id,
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptVault->id,
            'pcs' => 0,
            'gross_wt' => '100.001',
            'net_wt' => '100.001',
            'fine_wt' => '91.601',
        ],
        docType: 'job_issue',
        docId: 202,
        actor: $this->owner,
    ))->toThrow(ApiException::class);

    $this->stock->moveLoose(
        data: [
            'item_id' => $this->bullion->id,
            'purity_id' => $this->purity22k->id,
            'from_location_id' => $this->locMh->id,
            'from_department_id' => $this->deptVault->id,
            'to_location_id' => $this->locMh->id,
            'to_department_id' => $this->deptShowroom->id,
            'pcs' => 1,
            'gross_wt' => '40.000',
            'net_wt' => '40.000',
            'fine_wt' => '36.640',
        ],
        docType: 'dept_move',
        docId: 203,
        actor: $this->owner,
    );

    $vaultBal = StockBalance::query()
        ->where('item_id', $this->bullion->id)
        ->where('department_id', $this->deptVault->id)
        ->firstOrFail();

    expect($vaultBal->gross_wt)->toBe('60.000')
        ->and($vaultBal->fine_wt)->toBe('54.960')
        ->and($this->stock->reconcileBalances())->toBe([]);
});

it('enforces append-only movements, unique reversals, and document reversal', function (): void {
    $tag = $this->stock->createTag(
        data: [
            'tag_no' => 'TAG-REV1',
            'item_id' => $this->goldRing->id,
            'purity_id' => $this->purity22k->id,
            'huid' => 'RV1122',
            'gross_wt' => '10.000',
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptShowroom->id,
        ],
        docType: 'purchase_bill',
        docId: 300,
        actor: $this->owner,
    );

    $saleMovement = $this->stock->sellTag($tag->id, 'sales_invoice', $this->doc1->id, $this->owner);

    // Append-only guard
    expect(fn () => $saleMovement->update(['pcs' => 9]))->toThrow(LogicException::class)
        ->and(fn () => $saleMovement->delete())->toThrow(LogicException::class);

    $reversed = $this->stock->reverseDocument('sales_invoice', $this->doc1->id, 'sales_invoice_cancel', $this->doc1->id, $this->owner, 'Cancelled');
    expect($reversed)->toHaveCount(1)
        ->and($reversed[0]->reversal_of_id)->toBe($saleMovement->id)
        ->and(Tag::query()->findOrFail($tag->id)->status)->toBe(Tag::STATUS_IN_STOCK)
        ->and($this->stock->reconcileBalances())->toBe([]);

    // Cannot reverse twice
    expect(fn () => $this->stock->reverseMovement($saleMovement->id, 'sales_invoice_cancel', $this->doc1->id, $this->owner))
        ->toThrow(ApiException::class);

    // Cannot reverse a reversal
    expect(fn () => $this->stock->reverseMovement($reversed[0]->id, 'sales_invoice_cancel', $this->doc1->id, $this->owner))
        ->toThrow(ApiException::class);
});

it('detects corrupted stock_balances via stock:check-integrity and restores them with --rebuild', function (): void {
    $this->stock->receiveLoose(
        data: [
            'item_id' => $this->bullion->id,
            'purity_id' => $this->purity22k->id,
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptShowroom->id,
            'pcs' => 1,
            'gross_wt' => '50.000',
            'net_wt' => '50.000',
            'fine_wt' => '45.800',
        ],
        docType: 'opening_stock',
        docId: 400,
        actor: $this->owner,
    );

    expect(Artisan::call('stock:check-integrity'))->toBe(0);

    // Corrupt cached balance directly via query builder
    DB::table('stock_balances')
        ->where('item_id', $this->bullion->id)
        ->update(['net_wt' => '49.000']);

    expect($this->stock->reconcileBalances())->not->toBe([])
        ->and(Artisan::call('stock:check-integrity'))->toBe(1);

    expect(Artisan::call('stock:check-integrity', ['--rebuild' => true]))->toBe(0)
        ->and($this->stock->reconcileBalances())->toBe([]);

    $rebuilt = StockBalance::query()->where('item_id', $this->bullion->id)->firstOrFail();
    expect($rebuilt->net_wt)->toBe('50.000');
});

it('enforces fail-closed location-department scoping, dual-sided movement visibility, cost filtering, and document_lines FK', function (): void {
    $tagMh = $this->stock->createTag(
        data: [
            'tag_no' => 'TAG-SC1',
            'item_id' => $this->goldRing->id,
            'purity_id' => $this->purity22k->id,
            'gross_wt' => '5.000',
            'location_id' => $this->locMh->id,
            'department_id' => $this->deptShowroom->id,
            'cost_metal' => '35000.00',
            'cost_making' => '2500.00',
        ],
        docType: 'opening_stock',
        docId: 500,
        actor: $this->owner,
    );
    $tagKa = $this->stock->createTag(
        data: [
            'tag_no' => 'TAG-SC2',
            'item_id' => $this->goldRing->id,
            'purity_id' => $this->purity22k->id,
            'gross_wt' => '6.000',
            'location_id' => $this->locKa->id,
            'department_id' => $this->deptShowroom->id,
        ],
        docType: 'opening_stock',
        docId: 501,
        actor: $this->owner,
    );

    // Move tagMh from Mumbai to Bengaluru -> visible to users in EITHER location
    $move = $this->stock->moveTag($tagMh->id, 'transfer', 502, $this->locKa->id, $this->deptShowroom->id, $this->owner);

    // No context => zero rows (fail closed)
    $this->scopeHolder->set(null);
    expect(Tag::query()->count())->toBe(0)
        ->and(StockBalance::query()->count())->toBe(0)
        ->and(StockMovement::query()->visibleTo(null)->count())->toBe(0);

    // User limited to Mumbai Showroom sees only transfers touching Mumbai, not tagKa
    $salesMh = User::factory()->create(['is_active' => true]);
    $salesMh->assignRole('Sales');
    UserScope::query()->create(['user_id' => $salesMh->id, 'location_id' => $this->locMh->id, 'department_id' => $this->deptShowroom->id]);
    $mhCtx = ScopeContext::forUser($salesMh);
    $this->scopeHolder->set($mhCtx);

    expect(Tag::query()->pluck('id')->all())->toBe([]) // both tags now in Bengaluru
        ->and(StockMovement::query()->visibleTo($mhCtx)->pluck('id')->all())->toContain($move->id);

    // Cost fields omitted when user lacks cost.view
    $filtered = CostFieldRegistry::filterPayload($tagMh->fresh()->toArray(), $salesMh, 'tag');
    expect($filtered)->not->toHaveKeys(['cost_metal', 'cost_making', 'cost_stone', 'cost_other']);

    // Deferred FK document_lines.tag_id rejects nonexistent tag_id
    expect(fn () => DocumentLine::query()->create([
        'document_id' => $this->doc1->id,
        'tag_id' => 99999999,
        'item_id' => $this->goldRing->id,
        'purity_id' => $this->purity22k->id,
        'pcs' => 1,
    ]))->toThrow(QueryException::class);

    // Valid tag_id succeeds and prevents deleting referenced tag
    DocumentLine::query()->create([
        'document_id' => $this->doc1->id,
        'tag_id' => $tagKa->id,
        'item_id' => $this->goldRing->id,
        'purity_id' => $this->purity22k->id,
        'pcs' => 1,
    ]);
    expect(fn () => DB::table('tags')->where('id', $tagKa->id)->delete())->toThrow(QueryException::class);
});
