<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Organization\Models\Department;
use Database\Seeders\OrganizationSeeder;

beforeEach(function (): void {
    $this->seed(OrganizationSeeder::class);
});

it('rejects unauthenticated access to departments endpoints', function (): void {
    $department = Department::query()->firstOrFail();

    $this->getJson('/api/v1/departments')->assertUnauthorized();
    $this->getJson("/api/v1/departments/{$department->id}")->assertUnauthorized();
    $this->postJson('/api/v1/departments', [])->assertUnauthorized();
    $this->putJson("/api/v1/departments/{$department->id}", [])->assertUnauthorized();
});

it('forbids users without department permissions', function (): void {
    $user = User::factory()->create();
    $department = Department::query()->firstOrFail();

    $this->actingAs($user)->getJson('/api/v1/departments')->assertForbidden();
    $this->actingAs($user)->getJson("/api/v1/departments/{$department->id}")->assertForbidden();
    $this->actingAs($user)->postJson('/api/v1/departments', [])->assertForbidden();
    $this->actingAs($user)->putJson("/api/v1/departments/{$department->id}", [])->assertForbidden();
});

it('lists, creates, updates, and prevents deactivating the General department', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(['settings.department.view', 'settings.department.create', 'settings.department.edit']);

    $this->actingAs($user)
        ->getJson('/api/v1/departments?sort=code')
        ->assertOk()
        ->assertJsonPath('meta.total', 3);

    $created = $this->actingAs($user)
        ->postJson('/api/v1/departments', [
            'code' => 'vlt',
            'name' => 'Vault',
            'is_active' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.code', 'VLT')
        ->assertJsonPath('data.is_general', false)
        ->assertJsonPath('data.version', 1)
        ->json('data');

    // Duplicate code rejected
    $this->actingAs($user)
        ->postJson('/api/v1/departments', [
            'code' => 'VLT',
            'name' => 'Vault Duplicate',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);

    // Non-general department can be deactivated
    $this->actingAs($user)
        ->putJson("/api/v1/departments/{$created['id']}", [
            'code' => 'VLT',
            'name' => 'Main Vault',
            'is_active' => false,
            'version' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.version', 2);

    // Stale version rejected
    $this->actingAs($user)
        ->putJson("/api/v1/departments/{$created['id']}", [
            'code' => 'VLT',
            'name' => 'Stale Vault',
            'is_active' => true,
            'version' => 1,
        ])
        ->assertConflict()
        ->assertJsonPath('code', 'VERSION_CONFLICT');

    // General department cannot be deactivated
    $general = Department::query()->where('is_general', true)->firstOrFail();

    $this->actingAs($user)
        ->putJson("/api/v1/departments/{$general->id}", [
            'code' => $general->code,
            'name' => $general->name,
            'is_active' => false,
            'version' => $general->version,
        ])
        ->assertConflict()
        ->assertJsonPath('code', 'PROTECTED_RECORD');

    // General department can still be renamed while active
    $this->actingAs($user)
        ->putJson("/api/v1/departments/{$general->id}", [
            'code' => $general->code,
            'name' => 'General Office',
            'is_active' => true,
            'version' => $general->version,
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'General Office')
        ->assertJsonPath('data.is_general', true)
        ->assertJsonPath('data.is_active', true);
});
