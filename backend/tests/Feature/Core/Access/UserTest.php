<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Access\Models\Role;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;

it('rejects unauthenticated and unauthorized user management requests', function (): void {
    $this->seed(AccessSeeder::class);

    $this->getJson('/api/v1/users')->assertUnauthorized();

    $cashier = User::factory()->create(['is_active' => true]);
    $cashier->assignRole('Cashier');

    $this->actingAs($cashier)
        ->getJson('/api/v1/users')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('creates users with multiple roles, sums permissions and max discount percent, and exposes them in /auth/me', function (): void {
    $this->seed(AccessSeeder::class);
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $salesRole = Role::query()->where('name', 'Sales')->firstOrFail();
    $managerRole = Role::query()->where('name', 'Store manager')->firstOrFail();

    $created = $this->actingAs($owner)
        ->postJson('/api/v1/users', [
            'name' => 'Priya Sharma',
            'email' => 'PRIYA@ALANKARJEWELS.IN',
            'mobile' => '+919820111222',
            'password' => 'StrongPass@2026!',
            'role_ids' => [$salesRole->id, $managerRole->id],
            'is_active' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.email', 'priya@alankarjewels.in')
        ->assertJsonPath('data.max_discount_percent', '10.00')
        ->assertJsonPath('data.version', 1);

    $priya = User::query()->findOrFail($created->json('data.id'));

    $meResponse = $this->actingAs($priya)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.user.max_discount_percent', '10.00');

    expect($meResponse->json('data.user.roles'))->toEqualCanonicalizing(['Sales', 'Store manager'])
        ->and($meResponse->json('data.user.permissions'))->toContain('sales.invoice.create', 'cost.view', 'discount.limit');
});

it('revokes database sessions on deactivation and admin password reset, and blocks self or last-Owner lockout', function (): void {
    $this->seed(AccessSeeder::class);
    config()->set('session.driver', 'database');

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');
    $ownerRole = Role::query()->where('name', 'Owner')->firstOrFail();
    $salesRole = Role::query()->where('name', 'Sales')->firstOrFail();

    // Cannot deactivate yourself
    $this->actingAs($owner)
        ->postJson("/api/v1/users/{$owner->id}/deactivate", ['version' => $owner->version])
        ->assertStatus(409)
        ->assertJsonPath('code', 'SELF_DEACTIVATION_BLOCKED');

    // Cannot strip Owner role from the last active Owner
    $this->actingAs($owner)
        ->putJson("/api/v1/users/{$owner->id}", [
            'name' => $owner->name,
            'email' => $owner->email,
            'role_ids' => [$salesRole->id],
            'version' => $owner->version,
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'LAST_OWNER_PROTECTED');

    // Second user with an active DB session
    $staff = User::factory()->create(['is_active' => true]);
    $staff->assignRole('Sales');

    DB::table('sessions')->insert([
        'id' => 'staff-session-1',
        'user_id' => $staff->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => 'test',
        'last_activity' => now()->timestamp,
    ]);

    // Admin password reset revokes sessions
    $this->actingAs($owner)
        ->putJson("/api/v1/users/{$staff->id}", [
            'name' => $staff->name,
            'email' => $staff->email,
            'password' => 'ResetPass@2026!',
            'role_ids' => [$salesRole->id],
            'version' => $staff->version,
        ])
        ->assertOk()
        ->assertJsonPath('data.version', 2);

    expect(DB::table('sessions')->where('user_id', $staff->id)->count())->toBe(0);

    // Deactivation revokes sessions too
    DB::table('sessions')->insert([
        'id' => 'staff-session-2',
        'user_id' => $staff->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => 'test',
        'last_activity' => now()->timestamp,
    ]);

    $this->actingAs($owner)
        ->postJson("/api/v1/users/{$staff->id}/deactivate", ['version' => 2])
        ->assertOk()
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.version', 3);

    expect(DB::table('sessions')->where('user_id', $staff->id)->count())->toBe(0);

    // Adding a second Owner allows removing Owner from the first
    $this->actingAs($owner)
        ->postJson("/api/v1/users/{$staff->id}/activate", ['version' => 3])
        ->assertOk();

    $this->actingAs($owner)
        ->putJson("/api/v1/users/{$staff->id}", [
            'name' => $staff->name,
            'email' => $staff->email,
            'role_ids' => [$ownerRole->id],
            'version' => 4,
        ])
        ->assertOk();

    $this->actingAs($owner)
        ->putJson("/api/v1/users/{$owner->id}", [
            'name' => $owner->name,
            'email' => $owner->email,
            'role_ids' => [$salesRole->id],
            'version' => $owner->version,
        ])
        ->assertOk();
});
