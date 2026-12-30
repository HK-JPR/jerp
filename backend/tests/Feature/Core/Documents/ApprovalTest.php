<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Access\Models\UserScope;
use App\Modules\Core\Access\Scope\ScopeContext;
use App\Modules\Core\Access\Scope\ScopeContextHolder;
use App\Modules\Core\Audit\Models\AuditLog;
use App\Modules\Core\Documents\Models\Approval;
use App\Modules\Core\Documents\Models\Document;
use App\Modules\Core\Documents\Models\WorkflowDefinition;
use App\Modules\Core\Documents\Services\WorkflowTransitionService;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use Database\Seeders\AccessSeeder;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\UserScopeSeeder;
use Database\Seeders\WorkflowDefinitionSeeder;

function createPendingApprovalFor(
    User $requester,
    Location $location,
    Department $department,
    string $docType = 'sales_invoice',
    string $total = '25000.00',
    array $context = ['discount_percent' => '8.00'],
): array {
    $workflow = WorkflowDefinition::query()
        ->where('doc_type', $docType)
        ->where('status', WorkflowDefinition::STATUS_PUBLISHED)
        ->orderByDesc('version')
        ->firstOrFail();

    $document = Document::query()->create([
        'doc_type' => $docType,
        'doc_date' => '2026-12-30',
        'location_id' => $location->id,
        'department_id' => $department->id,
        'status' => Document::STATUS_DRAFT,
        'workflow_version_id' => $workflow->id,
        'total' => $total,
        'discount' => '2000.00',
        'created_by' => $requester->id,
    ]);

    app(ScopeContextHolder::class)->set(ScopeContext::forUser($requester));

    $result = app(WorkflowTransitionService::class)->attemptTransition(
        $document,
        'post',
        $requester,
        $context,
    );

    return [$result['document'], $result['approval']];
}

it('enforces auth, permission, and strict location-department scope on approvals inbox', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class, UserScopeSeeder::class, WorkflowDefinitionSeeder::class]);

    $this->getJson('/api/v1/approvals')->assertUnauthorized();

    $sales = User::factory()->create(['is_active' => true]);
    $sales->assignRole('Sales');
    $this->actingAs($sales)->getJson('/api/v1/approvals')->assertForbidden();

    $locA = Location::factory()->create(['code' => 'LOCA', 'name' => 'Loc A', 'is_active' => true]);
    $locB = Location::factory()->create(['code' => 'LOCB', 'name' => 'Loc B', 'is_active' => true]);
    $dept1 = Department::factory()->create(['code' => 'D1', 'name' => 'Gold', 'is_general' => false, 'is_active' => true]);
    $dept2 = Department::factory()->create(['code' => 'D2', 'name' => 'Diamond', 'is_general' => false, 'is_active' => true]);

    UserScope::query()->create(['user_id' => $sales->id, 'location_id' => $locA->id, 'department_id' => $dept1->id]);
    UserScope::query()->create(['user_id' => $sales->id, 'location_id' => $locB->id, 'department_id' => $dept1->id]);
    UserScope::query()->create(['user_id' => $sales->id, 'location_id' => $locA->id, 'department_id' => $dept2->id]);

    [, $visibleApproval] = createPendingApprovalFor($sales, $locA, $dept1);
    [, $otherLocationApproval] = createPendingApprovalFor($sales, $locB, $dept1);
    [, $otherDeptApproval] = createPendingApprovalFor($sales, $locA, $dept2);

    $manager = User::factory()->create(['is_active' => true]);
    $manager->assignRole('Store manager');
    UserScope::query()->create(['user_id' => $manager->id, 'location_id' => $locA->id, 'department_id' => $dept1->id]);

    $res = $this->actingAs($manager)->getJson('/api/v1/approvals')->assertOk();
    $ids = collect($res->json('data'))->pluck('id')->all();

    expect($ids)->toBe([$visibleApproval->id]);
    $this->actingAs($manager)->getJson("/api/v1/approvals/{$otherLocationApproval->id}")->assertNotFound();
    $this->actingAs($manager)->getJson("/api/v1/approvals/{$otherDeptApproval->id}")->assertNotFound();

    // Document fails closed when no scope context is set.
    app(ScopeContextHolder::class)->set(null);
    expect(Document::query()->count())->toBe(0);
});

it('blocks self-approval, auditor decisions, and wrong roles, and supports approve + post effect execution', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class, UserScopeSeeder::class, WorkflowDefinitionSeeder::class]);

    $loc = Location::query()->where('is_active', true)->firstOrFail();
    $dept = Department::query()->where('is_active', true)->firstOrFail();

    $sales = User::factory()->create(['is_active' => true]);
    $sales->assignRole('Sales');
    UserScope::query()->create(['user_id' => $sales->id, 'location_id' => $loc->id, 'department_id' => $dept->id]);

    $manager1 = User::factory()->create(['is_active' => true]);
    $manager1->assignRole('Store manager');
    UserScope::query()->create(['user_id' => $manager1->id, 'location_id' => $loc->id, 'department_id' => $dept->id]);

    $manager2 = User::factory()->create(['is_active' => true]);
    $manager2->assignRole('Store manager');
    UserScope::query()->create(['user_id' => $manager2->id, 'location_id' => $loc->id, 'department_id' => $dept->id]);

    $auditor = User::factory()->create(['is_active' => true]);
    $auditor->assignRole('Auditor');
    UserScope::query()->create(['user_id' => $auditor->id, 'location_id' => $loc->id, 'department_id' => $dept->id]);

    $accountant = User::factory()->create(['is_active' => true]);
    $accountant->assignRole('Accountant');
    UserScope::query()->create(['user_id' => $accountant->id, 'location_id' => $loc->id, 'department_id' => $dept->id]);

    // Self-approval blocked even if requester is a Store manager.
    [$selfDoc, $selfApproval] = createPendingApprovalFor($manager1, $loc, $dept);
    $this->actingAs($manager1)
        ->postJson("/api/v1/approvals/{$selfApproval->id}/approve", ['version' => 1])
        ->assertForbidden()
        ->assertJsonPath('code', 'SELF_APPROVAL_FORBIDDEN');

    // Auditor is read-only.
    $this->actingAs($auditor)
        ->postJson("/api/v1/approvals/{$selfApproval->id}/approve", ['version' => 1])
        ->assertForbidden();

    // Accountant lacks sales.invoice.approve permission.
    $this->actingAs($accountant)
        ->postJson("/api/v1/approvals/{$selfApproval->id}/approve", ['version' => 1])
        ->assertForbidden();

    // Reject requires a note.
    $this->actingAs($manager2)
        ->postJson("/api/v1/approvals/{$selfApproval->id}/reject", ['version' => 1])
        ->assertStatus(422);

    // Reject with note returns document back to draft.
    $this->actingAs($manager2)
        ->postJson("/api/v1/approvals/{$selfApproval->id}/reject", [
            'version' => 1,
            'note' => 'Discount exceeds festive cap.',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.document.status', 'draft');

    // Stale version fails with 409 VERSION_CONFLICT.
    $this->actingAs($manager2)
        ->postJson("/api/v1/approvals/{$selfApproval->id}/approve", ['version' => 1])
        ->assertStatus(409)
        ->assertJsonPath('code', 'VERSION_CONFLICT');

    // Fresh approval flow -> approve -> re-attempt post runs required effects inside TX.
    [$doc, $approval] = createPendingApprovalFor($sales, $loc, $dept);
    $this->actingAs($manager1)
        ->postJson("/api/v1/approvals/{$approval->id}/approve", [
            'version' => 1,
            'note' => 'Approved for loyal customer.',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'approved');

    $capturedEffects = [];
    app(ScopeContextHolder::class)->set(ScopeContext::forUser($sales));
    $posted = app(WorkflowTransitionService::class)->attemptTransition(
        $doc->fresh(),
        'post',
        $sales,
        ['discount_percent' => '8.00'],
        null,
        static function (Document $d, array $effects) use (&$capturedEffects): void {
            $capturedEffects = $effects;
        },
    );

    expect($posted['outcome'])->toBe('transitioned')
        ->and($posted['document']->status)->toBe(Document::STATUS_POSTED)
        ->and($capturedEffects)->toBe(['post_stock', 'post_accounts'])
        ->and(AuditLog::query()->where('action', 'approval.approved')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'approval.rejected')->exists())->toBeTrue();
});

it('omits purchase cost fields from ApprovalResource for users without cost.view', function (): void {
    $this->seed([AccessSeeder::class, OrganizationSeeder::class, UserScopeSeeder::class, WorkflowDefinitionSeeder::class]);

    $loc = Location::query()->where('is_active', true)->firstOrFail();
    $dept = Department::query()->where('is_active', true)->firstOrFail();
    $workflow = WorkflowDefinition::query()->where('doc_type', 'purchase_bill')->firstOrFail();

    $requester = User::factory()->create(['is_active' => true]);
    $requester->assignRole('Admin');

    $doc = Document::query()->create([
        'doc_type' => 'purchase_bill',
        'doc_date' => '2026-12-30',
        'location_id' => $loc->id,
        'department_id' => $dept->id,
        'status' => Document::STATUS_PENDING_APPROVAL,
        'workflow_version_id' => $workflow->id,
        'total' => '550000.00',
        'created_by' => $requester->id,
    ]);

    $approval = Approval::query()->create([
        'document_id' => $doc->id,
        'workflow_version_id' => $workflow->id,
        'transition_action' => 'post',
        'target_status' => 'posted',
        'rule' => [
            'role' => 'Owner',
            'matched_conditions' => [],
            'evaluated_values' => ['purchase_total' => '550000.00', 'cost_metal' => '490000.00'],
        ],
        'required_role' => 'Owner',
        'status' => Approval::STATUS_PENDING,
        'requested_by' => $requester->id,
        'requested_at' => now(),
        'version' => 1,
    ]);

    $noCostViewer = User::factory()->create(['is_active' => true]);
    $noCostViewer->givePermissionTo('core.approval.view');
    UserScope::query()->create(['user_id' => $noCostViewer->id, 'location_id' => $loc->id, 'department_id' => $dept->id]);

    $response = $this->actingAs($noCostViewer)
        ->getJson("/api/v1/approvals/{$approval->id}")
        ->assertOk();

    expect($response->json('data.document'))->not->toHaveKey('purchase_total')
        ->and($response->json('data.document'))->not->toHaveKey('total')
        ->and($response->json('data.rule.evaluated_values'))->not->toHaveKey('purchase_total')
        ->and($response->json('data.rule.evaluated_values'))->not->toHaveKey('cost_metal');

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');
    UserScope::query()->create(['user_id' => $owner->id, 'location_id' => $loc->id, 'department_id' => $dept->id]);
    $ownerRes = $this->actingAs($owner)
        ->getJson("/api/v1/approvals/{$approval->id}")
        ->assertOk();

    expect($ownerRes->json('data.document.purchase_total'))->toBe('550000.00')
        ->and($ownerRes->json('data.rule.evaluated_values.cost_metal'))->toBe('490000.00');
});
