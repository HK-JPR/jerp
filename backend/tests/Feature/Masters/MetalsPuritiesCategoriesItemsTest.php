<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Audit\Models\AuditLog;
use App\Modules\Core\Documents\Models\Document;
use App\Modules\Core\Documents\Models\DocumentLine;
use App\Modules\Core\Documents\Models\WorkflowDefinition;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Masters\Models\Category;
use App\Modules\Masters\Models\Item;
use App\Modules\Masters\Models\Metal;
use App\Modules\Masters\Models\Purity;
use Database\Seeders\AccessSeeder;
use Database\Seeders\MastersSeeder;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\WorkflowDefinitionSeeder;
use Illuminate\Database\QueryException;

it('manages metals and purities with exact decimals, optimistic locking, and active-purities guard', function (): void {
    $this->seed([AccessSeeder::class, MastersSeeder::class]);
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $metalRes = $this->actingAs($owner)
        ->postJson('/api/v1/masters/metals', ['code' => 'pd', 'name' => 'Palladium'])
        ->assertCreated()
        ->assertJsonPath('data.code', 'PD');

    $metalId = (int) $metalRes->json('data.id');

    $purityRes = $this->actingAs($owner)
        ->postJson('/api/v1/masters/purities', [
            'metal_id' => $metalId,
            'name' => '950 Pd',
            'percent' => '95',
        ])
        ->assertCreated()
        ->assertJsonPath('data.percent', '95.000');

    $purityId = (int) $purityRes->json('data.id');

    // Cannot deactivate metal while purity is active.
    $this->actingAs($owner)
        ->postJson("/api/v1/masters/metals/{$metalId}/deactivate", ['version' => 1])
        ->assertStatus(409)
        ->assertJsonPath('code', 'METAL_HAS_ACTIVE_PURITIES');

    // Stale version conflict on purity update.
    $this->actingAs($owner)
        ->putJson("/api/v1/masters/purities/{$purityId}", [
            'metal_id' => $metalId,
            'name' => '950 Pd',
            'percent' => '95.500',
            'version' => 99,
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'VERSION_CONFLICT');

    // Deactivate purity, then metal can be deactivated.
    $this->actingAs($owner)
        ->postJson("/api/v1/masters/purities/{$purityId}/deactivate", ['version' => 1])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    $this->actingAs($owner)
        ->postJson("/api/v1/masters/metals/{$metalId}/deactivate", ['version' => 1])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    expect(AuditLog::query()->where('action', 'master.metal.created')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'master.purity.deactivated')->exists())->toBeTrue();
});

it('prevents category hierarchy cycles, guards active children, and persists items with huid_exempt', function (): void {
    $this->seed([AccessSeeder::class, MastersSeeder::class]);
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $root = Category::query()->whereNull('parent_id')->where('name', 'Gold Jewellery')->firstOrFail();
    $child = Category::query()->where('parent_id', $root->id)->firstOrFail();

    // Cannot set root's parent to its child (cycle).
    $this->actingAs($owner)
        ->putJson("/api/v1/masters/categories/{$root->id}", [
            'parent_id' => $child->id,
            'name' => $root->name,
            'metal_id' => $root->metal_id,
            'hsn_code' => $root->hsn_code,
            'tax_code_id' => $root->tax_code_id,
            'allowed_loss_percent' => '1.500',
            'version' => $root->version,
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CATEGORY_CYCLE');

    // Cannot deactivate root while children are active.
    $this->actingAs($owner)
        ->postJson("/api/v1/masters/categories/{$root->id}/deactivate", ['version' => $root->version])
        ->assertStatus(409)
        ->assertJsonPath('code', 'CATEGORY_HAS_ACTIVE_CHILDREN');

    // Create item with huid_exempt flag.
    $itemRes = $this->actingAs($owner)
        ->postJson('/api/v1/masters/items', [
            'category_id' => $child->id,
            'code' => 'PK22',
            'name' => 'Polki Choker',
            'unit' => 'gram',
            'stock_type' => 'tagged',
            'huid_exempt' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.huid_exempt', true)
        ->assertJsonPath('data.code', 'PK22');

    expect(Item::query()->whereKey($itemRes->json('data.id'))->value('huid_exempt'))->toBeTrue();
});

it('enforces document_lines foreign keys to items and purities', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class, WorkflowDefinitionSeeder::class, MastersSeeder::class]);

    $loc = Location::query()->firstOrFail();
    $dept = Department::query()->firstOrFail();
    $wf = WorkflowDefinition::query()->where('doc_type', 'sales_invoice')->firstOrFail();
    $item = Item::query()->firstOrFail();
    $purity = Purity::query()->firstOrFail();

    $doc = Document::query()->create([
        'doc_type' => 'sales_invoice',
        'doc_date' => '2026-12-30',
        'location_id' => $loc->id,
        'department_id' => $dept->id,
        'status' => Document::STATUS_DRAFT,
        'workflow_version_id' => $wf->id,
    ]);

    $line = DocumentLine::query()->create([
        'document_id' => $doc->id,
        'item_id' => $item->id,
        'purity_id' => $purity->id,
    ]);
    expect($line->id)->toBeGreaterThan(0);

    expect(fn () => DocumentLine::query()->create([
        'document_id' => $doc->id,
        'item_id' => 999999,
        'purity_id' => $purity->id,
    ]))->toThrow(QueryException::class);

    // Ensure Metal count stays idempotent across repeated seeding.
    $this->seed(MastersSeeder::class);
    expect(Metal::query()->count())->toBe(3);
});
