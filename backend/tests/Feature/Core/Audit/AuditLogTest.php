<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Access\Models\Role;
use App\Modules\Core\Access\Models\UserScope;
use App\Modules\Core\Audit\Models\AuditLog;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

it('enforces append-only immutability on AuditLog model', function (): void {
    $entry = app(AuditService::class)->record(
        action: 'company.updated',
        entity: 'company',
        entityId: 1,
        old: ['city' => 'Mumbai'],
        new: ['city' => 'Jaipur'],
    );

    expect(fn () => $entry->update(['action' => 'tampered']))->toThrow(LogicException::class);
    expect(fn () => $entry->delete())->toThrow(LogicException::class);
    expect(AuditLog::query()->find($entry->id)?->action)->toBe('company.updated');
});

it('rejects unauthenticated and unauthorized access to audit list, show, and export endpoints', function (): void {
    $this->seed(AccessSeeder::class);

    $entry = app(AuditService::class)->record(action: 'auth.login', entity: 'auth', entityId: 1);

    $this->getJson('/api/v1/audit-logs')->assertUnauthorized();
    $this->getJson("/api/v1/audit-logs/{$entry->id}")->assertUnauthorized();
    $this->get('/api/v1/audit-logs/export')->assertUnauthorized();

    $sales = User::factory()->create(['is_active' => true]);
    $sales->assignRole('Sales');

    $this->actingAs($sales)->getJson('/api/v1/audit-logs')->assertForbidden();
    $this->actingAs($sales)->getJson("/api/v1/audit-logs/{$entry->id}")->assertForbidden();
    $this->actingAs($sales)->get('/api/v1/audit-logs/export')->assertForbidden();

    // View-only custom role cannot export.
    $viewOnlyRole = Role::query()->create([
        'name' => 'Audit Viewer',
        'guard_name' => 'web',
        'is_system' => false,
        'version' => 1,
    ]);
    $viewOnlyRole->givePermissionTo('core.audit.view');
    $viewer = User::factory()->create(['is_active' => true]);
    $viewer->assignRole($viewOnlyRole);

    $this->actingAs($viewer)->getJson('/api/v1/audit-logs')->assertOk();
    $this->actingAs($viewer)->get('/api/v1/audit-logs/export')->assertForbidden();
});

it('strips secrets before persistence and filters cost/margin values on API read and CSV export', function (): void {
    $this->seed(AccessSeeder::class);

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $auditNoCostRole = Role::query()->create([
        'name' => 'Audit No Cost',
        'guard_name' => 'web',
        'is_system' => false,
        'version' => 1,
    ]);
    $auditNoCostRole->givePermissionTo(['core.audit.view', 'core.audit.export']);
    $noCostUser = User::factory()->create(['is_active' => true]);
    $noCostUser->assignRole($auditNoCostRole);

    $entry = app(AuditService::class)->record(
        action: 'tag.updated',
        entity: 'tag',
        entityId: 'TAG-1001',
        old: [
            'net_wt' => '10.000',
            'cost_metal' => '90000.00',
            'margin_percent' => '12.00',
            'password' => 'SuperSecret123!',
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
        ],
        new: [
            'net_wt' => '12.000',
            'cost_metal' => '108000.00',
            'margin_percent' => '15.00',
            'password' => 'NewSecret456!',
            'token' => 'tok_abc',
        ],
        actor: $owner,
    );

    // Secrets are never stored in DB.
    $fresh = AuditLog::query()->findOrFail($entry->id);
    expect($fresh->old)->not->toHaveKey('password')
        ->and($fresh->old)->not->toHaveKey('two_factor_secret')
        ->and($fresh->new)->not->toHaveKey('password')
        ->and($fresh->new)->not->toHaveKey('token');

    // Owner (has cost.view + margin.view) sees full diff.
    $this->actingAs($owner)
        ->getJson("/api/v1/audit-logs/{$entry->id}")
        ->assertOk()
        ->assertJsonPath('data.old.cost_metal', '90000.00')
        ->assertJsonPath('data.new.margin_percent', '15.00');

    // Viewer without cost.view/margin.view gets zero cost or margin keys in JSON or CSV export.
    $restricted = $this->actingAs($noCostUser)
        ->getJson("/api/v1/audit-logs/{$entry->id}")
        ->assertOk()
        ->assertJsonPath('data.old.net_wt', '10.000')
        ->assertJsonPath('data.new.net_wt', '12.000');

    expect($restricted->json('data.old'))->not->toHaveKey('cost_metal')
        ->and($restricted->json('data.new'))->not->toHaveKey('margin_percent')
        ->and($restricted->json('data.changed_fields'))->toBe(['net_wt']);

    $csvResponse = $this->actingAs($noCostUser)->get('/api/v1/audit-logs/export')->assertOk();
    $csvContent = $csvResponse->streamedContent();
    expect($csvContent)->toContain('tag.updated')
        ->and($csvContent)->toContain('12.000')
        ->and($csvContent)->not->toContain('108000.00')
        ->and($csvContent)->not->toContain('cost_metal')
        ->and($csvContent)->not->toContain('margin_percent');
});

it('isolates scoped audit log entries by user_scopes while allowing global entries and neutralizes CSV formulas', function (): void {
    $this->seed(AccessSeeder::class);

    $locA = Location::factory()->create(['code' => 'LA', 'name' => 'Loc A']);
    $locB = Location::factory()->create(['code' => 'LB', 'name' => 'Loc B']);
    $deptA = Department::factory()->create(['code' => 'DA', 'name' => 'Dept A']);
    $deptB = Department::factory()->create(['code' => 'DB', 'name' => 'Dept B']);

    $auditor = User::factory()->create(['is_active' => true]);
    $auditor->assignRole('Auditor');
    UserScope::query()->create(['user_id' => $auditor->id, 'location_id' => $locA->id, 'department_id' => $deptA->id]);

    $audit = app(AuditService::class);
    $globalEntry = $audit->record('company.updated', 'company', 1, new: ['legal_name' => '=CMD()']);
    $inScopeEntry = $audit->record('tag.created', 'tag', 10, new: ['note' => '+1+1'], locationId: $locA->id, departmentId: $deptA->id);
    $outScopeEntry = $audit->record('tag.created', 'tag', 11, locationId: $locB->id, departmentId: $deptB->id);

    $listIds = collect($this->actingAs($auditor)->getJson('/api/v1/audit-logs')->assertOk()->json('data'))
        ->pluck('id')
        ->all();

    expect($listIds)->toContain($globalEntry->id, $inScopeEntry->id)
        ->and($listIds)->not->toContain($outScopeEntry->id);

    $this->actingAs($auditor)->getJson("/api/v1/audit-logs/{$outScopeEntry->id}")->assertNotFound();

    // Formula injection cells are escaped in CSV output.
    expect(AuditService::escapeCsvCell('=SUM(A1)'))->toBe("'=SUM(A1)")
        ->and(AuditService::escapeCsvCell('+cmd'))->toBe("'+cmd")
        ->and(AuditService::escapeCsvCell('-1'))->toBe("'-1")
        ->and(AuditService::escapeCsvCell('@foo'))->toBe("'@foo")
        ->and(AuditService::escapeCsvCell('normal'))->toBe('normal');
});

it('records real audit entries across Phase 1 services and rolls back atomically on transaction failure', function (): void {
    $this->seed(AccessSeeder::class);

    $owner = User::factory()->create([
        'email' => 'audit-owner@alankarjewels.in',
        'password' => Hash::make('Alankar@2026!'),
        'is_active' => true,
    ]);
    $owner->assignRole('Owner');

    $headers = [
        'Origin' => 'http://127.0.0.1:4200',
        'Referer' => 'http://127.0.0.1:4200/',
    ];

    $this->withHeaders($headers)->postJson('/api/v1/auth/login', [
        'email' => 'audit-owner@alankarjewels.in',
        'password' => 'Alankar@2026!',
    ])->assertOk();

    $locRes = $this->actingAs($owner)->postJson('/api/v1/locations', [
        'code' => 'AUD1',
        'name' => 'Audit Showroom',
        'state_code' => '27',
    ])->assertCreated();

    $deptRes = $this->actingAs($owner)->postJson('/api/v1/departments', [
        'code' => 'ADEP',
        'name' => 'Audit Dept',
        'is_general' => false,
    ])->assertCreated();

    $this->actingAs($owner)->putJson("/api/v1/users/{$owner->id}/scopes", [
        'version' => $owner->fresh()->version,
        'scopes' => [
            ['location_id' => $locRes->json('data.id'), 'department_id' => $deptRes->json('data.id')],
        ],
    ])->assertOk();

    $actions = AuditLog::query()->pluck('action')->all();
    expect($actions)->toContain('auth.login', 'location.created', 'department.created', 'user.scopes_updated');

    // Failed transaction must leave no orphaned audit log row.
    $countBefore = AuditLog::query()->count();
    try {
        DB::transaction(static function (): void {
            app(AuditService::class)->record('test.rollback', 'test', 999);
            throw new RuntimeException('boom');
        });
    } catch (RuntimeException) {
        // Expected rollback.
    }

    expect(AuditLog::query()->count())->toBe($countBefore);
});
