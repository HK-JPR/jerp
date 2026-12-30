<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Access\Scope\ScopeContext;
use App\Modules\Core\Access\Scope\ScopeContextHolder;
use App\Modules\Core\Audit\Models\AuditLog;
use App\Modules\Core\Documents\Models\Document;
use App\Modules\Core\Documents\Models\WorkflowDefinition;
use App\Modules\Core\Documents\Services\WorkflowTransitionService;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use Database\Seeders\AccessSeeder;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\UserScopeSeeder;
use Database\Seeders\WorkflowDefinitionSeeder;

it('enforces auth and core.setting permissions on workflow endpoints', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class, WorkflowDefinitionSeeder::class]);

    $this->getJson('/api/v1/workflows/registry')->assertUnauthorized();
    $this->getJson('/api/v1/workflows')->assertUnauthorized();
    $this->postJson('/api/v1/workflows', [])->assertUnauthorized();

    $sales = User::factory()->create(['is_active' => true]);
    $sales->assignRole('Sales');
    $this->actingAs($sales)->getJson('/api/v1/workflows')->assertForbidden();
    $this->actingAs($sales)->getJson('/api/v1/workflows/registry')->assertForbidden();

    $auditor = User::factory()->create(['is_active' => true]);
    $auditor->assignRole('Auditor');
    $this->actingAs($auditor)->getJson('/api/v1/workflows/registry')->assertOk();
    $this->actingAs($auditor)->getJson('/api/v1/workflows')->assertOk();
    $this->actingAs($auditor)->postJson('/api/v1/workflows', [
        'doc_type' => 'sales_invoice',
        'definition' => [],
    ])->assertForbidden();
});

it('seeds default published workflows idempotently and enforces immutability and cloning', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class, UserScopeSeeder::class, WorkflowDefinitionSeeder::class]);
    $this->seed(WorkflowDefinitionSeeder::class);

    $salesV1 = WorkflowDefinition::query()
        ->where('doc_type', 'sales_invoice')
        ->where('version', 1)
        ->firstOrFail();

    expect($salesV1->isPublished())->toBeTrue()
        ->and(WorkflowDefinition::query()->where('doc_type', 'sales_invoice')->count())->toBe(1);

    // Direct model mutation/delete on published workflow fails.
    expect(fn () => $salesV1->update(['lock_version' => 99]))->toThrow(LogicException::class);
    expect(fn () => $salesV1->delete())->toThrow(LogicException::class);

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    // API edit on published returns 409 WORKFLOW_NOT_DRAFT.
    $this->actingAs($owner)
        ->putJson("/api/v1/workflows/{$salesV1->id}", [
            'definition' => $salesV1->definition,
            'lock_version' => $salesV1->lock_version,
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'WORKFLOW_NOT_DRAFT');

    // Clone to draft v2.
    $cloneRes = $this->actingAs($owner)
        ->postJson("/api/v1/workflows/{$salesV1->id}/clone")
        ->assertCreated()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.lock_version', 1);

    $v2Id = (int) $cloneRes->json('data.id');
    $v2Def = $cloneRes->json('data.definition');
    $v2Def['transitions'][0]['approval']['when'][0]['value'] = '10.00';

    // Update draft v2 with valid lock_version succeeds.
    $this->actingAs($owner)
        ->putJson("/api/v1/workflows/{$v2Id}", [
            'definition' => $v2Def,
            'lock_version' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('data.lock_version', 2);

    // Stale lock_version returns 409 VERSION_CONFLICT.
    $this->actingAs($owner)
        ->putJson("/api/v1/workflows/{$v2Id}", [
            'definition' => $v2Def,
            'lock_version' => 1,
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'VERSION_CONFLICT');

    // Publish fails when required effects are stripped.
    $brokenDef = $v2Def;
    $brokenDef['transitions'][0]['effects'] = ['post_stock'];
    $this->actingAs($owner)
        ->putJson("/api/v1/workflows/{$v2Id}", [
            'definition' => $brokenDef,
            'lock_version' => 2,
        ])
        ->assertOk();

    $this->actingAs($owner)
        ->postJson("/api/v1/workflows/{$v2Id}/publish", ['lock_version' => 3])
        ->assertStatus(422)
        ->assertJsonPath('code', 'WORKFLOW_PUBLISH_VALIDATION_FAILED');

    // Restore required effects and publish v2.
    $this->actingAs($owner)
        ->putJson("/api/v1/workflows/{$v2Id}", [
            'definition' => $v2Def,
            'lock_version' => 3,
        ])
        ->assertOk();

    $this->actingAs($owner)
        ->postJson("/api/v1/workflows/{$v2Id}/publish", ['lock_version' => 4])
        ->assertOk()
        ->assertJsonPath('data.status', 'published');

    expect(AuditLog::query()->where('action', 'workflow.cloned')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'workflow.published')->exists())->toBeTrue();
});

it('keeps existing documents pinned to their original workflow version after a newer version is published', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class, UserScopeSeeder::class, WorkflowDefinitionSeeder::class]);

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');
    $location = Location::query()->where('is_active', true)->firstOrFail();
    $department = Department::query()->where('is_active', true)->firstOrFail();
    \App\Modules\Core\Access\Models\UserScope::query()->create([
        'user_id' => $owner->id,
        'location_id' => $location->id,
        'department_id' => $department->id,
    ]);
    $v1 = WorkflowDefinition::query()->where('doc_type', 'sales_invoice')->where('version', 1)->firstOrFail();

    // Create v2 requiring approval only above 15%.
    $v2Def = $v1->definition;
    $v2Def['transitions'][0]['approval']['when'][0]['value'] = '15.00';
    $v2Res = $this->actingAs($owner)
        ->postJson('/api/v1/workflows', [
            'doc_type' => 'sales_invoice',
            'definition' => $v2Def,
        ])
        ->assertCreated();
    $v2Id = (int) $v2Res->json('data.id');
    $this->actingAs($owner)
        ->postJson("/api/v1/workflows/{$v2Id}/publish", ['lock_version' => 1])
        ->assertOk();

    // Document pinned to v1 (threshold 5.00%) still triggers approval at 6.00%.
    $doc = Document::query()->create([
        'doc_type' => 'sales_invoice',
        'doc_date' => '2026-12-30',
        'location_id' => $location->id,
        'department_id' => $department->id,
        'status' => Document::STATUS_DRAFT,
        'workflow_version_id' => $v1->id,
        'total' => '10000.00',
        'created_by' => $owner->id,
    ]);

    app(ScopeContextHolder::class)->set(ScopeContext::forUser($owner));

    $result = app(WorkflowTransitionService::class)->attemptTransition(
        $doc,
        'post',
        $owner,
        ['discount_percent' => '6.00'],
    );

    expect($result['outcome'])->toBe('approval_required')
        ->and($result['document']->status)->toBe(Document::STATUS_PENDING_APPROVAL)
        ->and($result['approval'])->not->toBeNull();
});
