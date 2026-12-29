<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Organization\Models\Company;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use Database\Seeders\OrganizationSeeder;

it('rejects unauthenticated and inactive access to department endpoints', function (): void {
    $this->getJson('/api/v1/departments')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');

    $inactive = User::factory()->create(['is_active' => false]);

    $this->actingAs($inactive)
        ->getJson('/api/v1/departments')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('lists departments with search and filters', function (): void {
    $user = User::factory()->create(['is_active' => true]);
    Department::factory()->general()->create();
    Department::factory()->create(['code' => 'RET', 'name' => 'Retail', 'is_general' => false, 'is_active' => true]);
    Department::factory()->create(['code' => 'OLD', 'name' => 'Legacy', 'is_general' => false, 'is_active' => false]);

    $this->actingAs($user)
        ->getJson('/api/v1/departments?filter[is_general]=true')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'GEN');

    $this->actingAs($user)
        ->getJson('/api/v1/departments?search=Retail&filter[is_active]=true')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'RET');
});

it('enforces single General department promotion and blocks deactivating or unsetting General', function (): void {
    $user = User::factory()->create(['is_active' => true]);

    $gen = $this->actingAs($user)
        ->postJson('/api/v1/departments', [
            'code' => 'gen',
            'name' => 'General',
            'is_general' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.code', 'GEN')
        ->assertJsonPath('data.is_general', true)
        ->assertJsonPath('data.version', 1);

    $genId = $gen->json('data.id');

    // Cannot deactivate the General department
    $this->actingAs($user)
        ->postJson("/api/v1/departments/{$genId}/deactivate", ['version' => 1])
        ->assertStatus(409)
        ->assertJsonPath('code', 'GENERAL_DEPARTMENT_PROTECTED');

    // Cannot unset is_general directly on the active General department
    $this->actingAs($user)
        ->putJson("/api/v1/departments/{$genId}", [
            'code' => 'GEN',
            'name' => 'General',
            'is_general' => false,
            'version' => 1,
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'GENERAL_DEPARTMENT_PROTECTED');

    // Create another department and promote it to General -> atomically clears GEN
    $ops = $this->actingAs($user)
        ->postJson('/api/v1/departments', [
            'code' => 'OPS',
            'name' => 'Operations',
            'is_general' => false,
        ])
        ->assertCreated();

    $opsId = $ops->json('data.id');

    $this->actingAs($user)
        ->putJson("/api/v1/departments/{$opsId}", [
            'code' => 'OPS',
            'name' => 'Operations',
            'is_general' => true,
            'version' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('data.is_general', true)
        ->assertJsonPath('data.version', 2);

    $oldGen = Department::query()->findOrFail($genId);
    expect($oldGen->is_general)->toBeFalse()
        ->and($oldGen->version)->toBe(2);

    // Former General department can now be deactivated cleanly
    $this->actingAs($user)
        ->postJson("/api/v1/departments/{$genId}/deactivate", ['version' => 2])
        ->assertOk()
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.version', 3);

    // Cannot promote an inactive department to General
    $this->actingAs($user)
        ->putJson("/api/v1/departments/{$genId}", [
            'code' => 'GEN',
            'name' => 'General',
            'is_general' => true,
            'version' => 3,
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'GENERAL_DEPARTMENT_PROTECTED');
});

it('runs OrganizationSeeder idempotently', function (): void {
    $this->seed(OrganizationSeeder::class);
    $this->seed(OrganizationSeeder::class);

    expect(Company::query()->count())->toBe(1)
        ->and(Location::query()->count())->toBe(3)
        ->and(Department::query()->count())->toBe(4)
        ->and(Department::query()->where('is_general', true)->count())->toBe(1);
});
