<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Access\Models\Role;
use Database\Seeders\AccessSeeder;

it('rejects unauthenticated and unauthorized role management requests', function (): void {
    $this->seed(AccessSeeder::class);

    $this->getJson('/api/v1/roles')->assertUnauthorized();
    $this->postJson('/api/v1/roles', ['name' => 'Custom', 'permissions' => []])->assertUnauthorized();

    $sales = User::factory()->create(['is_active' => true]);
    $sales->assignRole('Sales');

    $this->actingAs($sales)
        ->getJson('/api/v1/roles')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    $this->actingAs($sales)
        ->postJson('/api/v1/roles', ['name' => 'Blocked', 'permissions' => []])
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('creates, updates, validates discount percent, enforces optimistic locking, and deletes unused custom roles', function (): void {
    $this->seed(AccessSeeder::class);
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    // Invalid discount percent (> 100) rejected
    $this->actingAs($owner)
        ->postJson('/api/v1/roles', [
            'name' => 'Senior Sales',
            'permissions' => ['sales.invoice.view', 'discount.limit'],
            'max_discount_percent' => '150.00',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['max_discount_percent']);

    // Unknown permission rejected
    $this->actingAs($owner)
        ->postJson('/api/v1/roles', [
            'name' => 'Senior Sales',
            'permissions' => ['made.up.permission'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['permissions.0']);

    $created = $this->actingAs($owner)
        ->postJson('/api/v1/roles', [
            'name' => 'Senior Sales',
            'permissions' => ['sales.invoice.view', 'discount.limit'],
            'max_discount_percent' => '7.5',
        ])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Senior Sales')
        ->assertJsonPath('data.max_discount_percent', '7.50')
        ->assertJsonPath('data.version', 1);

    $roleId = $created->json('data.id');

    // Update clears max_discount_percent when discount.limit is removed
    $this->actingAs($owner)
        ->putJson("/api/v1/roles/{$roleId}", [
            'name' => 'Floor Executive',
            'permissions' => ['sales.invoice.view', 'inventory.tag.view'],
            'max_discount_percent' => '5.00',
            'version' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Floor Executive')
        ->assertJsonPath('data.max_discount_percent', null)
        ->assertJsonPath('data.version', 2);

    // Stale version returns 409
    $this->actingAs($owner)
        ->putJson("/api/v1/roles/{$roleId}", [
            'name' => 'Stale',
            'permissions' => ['sales.invoice.view'],
            'version' => 1,
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'VERSION_CONFLICT');

    // Role assigned to a user cannot be deleted
    $member = User::factory()->create(['is_active' => true]);
    $member->assignRole(Role::query()->findOrFail($roleId));

    $this->actingAs($owner)
        ->deleteJson("/api/v1/roles/{$roleId}", ['version' => 2])
        ->assertStatus(409)
        ->assertJsonPath('code', 'ROLE_IN_USE');

    // Unassigning allows deletion
    $member->syncRoles([]);
    $this->actingAs($owner)
        ->deleteJson("/api/v1/roles/{$roleId}", ['version' => 2])
        ->assertNoContent();
});

it('protects the system Owner role from deletion, renaming, and permission stripping', function (): void {
    $this->seed(AccessSeeder::class);
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $ownerRole = Role::query()->where('name', 'Owner')->firstOrFail();

    $this->actingAs($owner)
        ->deleteJson("/api/v1/roles/{$ownerRole->id}", ['version' => $ownerRole->version])
        ->assertStatus(409)
        ->assertJsonPath('code', 'SYSTEM_ROLE_PROTECTED');

    $this->actingAs($owner)
        ->putJson("/api/v1/roles/{$ownerRole->id}", [
            'name' => 'Super Owner',
            'permissions' => $ownerRole->permissions->pluck('name')->all(),
            'version' => $ownerRole->version,
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'SYSTEM_ROLE_PROTECTED');

    $this->actingAs($owner)
        ->putJson("/api/v1/roles/{$ownerRole->id}", [
            'name' => 'Owner',
            'permissions' => ['sales.invoice.view'],
            'version' => $ownerRole->version,
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'SYSTEM_ROLE_PROTECTED');
});

it('runs AccessSeeder idempotently', function (): void {
    $this->seed(AccessSeeder::class);
    $this->seed(AccessSeeder::class);

    expect(Role::query()->count())->toBe(9);
});
