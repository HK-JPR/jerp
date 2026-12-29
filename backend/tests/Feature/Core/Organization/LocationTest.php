<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Organization\Models\Location;

it('rejects unauthenticated and inactive access to location endpoints', function (): void {
    $location = Location::factory()->create();

    $this->getJson('/api/v1/locations')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');

    $this->postJson('/api/v1/locations', ['code' => 'NEW', 'name' => 'New', 'state_code' => '27'])
        ->assertUnauthorized();

    $this->getJson("/api/v1/locations/{$location->id}")->assertUnauthorized();

    $inactive = User::factory()->create(['is_active' => false]);

    $this->actingAs($inactive)
        ->getJson('/api/v1/locations')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    $this->actingAs($inactive)
        ->postJson('/api/v1/locations', ['code' => 'NEW', 'name' => 'New', 'state_code' => '27'])
        ->assertForbidden();
});

it('lists locations with pagination, search, filters, and allowlisted sorting', function (): void {
    $user = User::factory()->create(['is_active' => true]);

    Location::factory()->create([
        'code' => 'MAIN',
        'name' => 'Main Showroom',
        'city' => 'Mumbai',
        'state_code' => '27',
        'is_active' => true,
    ]);
    Location::factory()->create([
        'code' => 'WH01',
        'name' => 'Jaipur Vault',
        'city' => 'Jaipur',
        'state_code' => '08',
        'is_active' => false,
    ]);

    $this->actingAs($user)
        ->getJson('/api/v1/locations?filter[state_code]=27&filter[is_active]=true&sort=-code')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'MAIN')
        ->assertJsonPath('data.0.state_name', 'Maharashtra')
        ->assertJsonPath('meta.total', 1);

    $this->actingAs($user)
        ->getJson('/api/v1/locations?search=Jaipur&sort=invalid_column')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'WH01');

    // per_page > 200 rejected by validation
    $this->actingAs($user)
        ->getJson('/api/v1/locations?per_page=500')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['per_page']);
});

it('creates, updates, deactivates, and reactivates a location with optimistic locking', function (): void {
    $user = User::factory()->create(['is_active' => true]);

    $created = $this->actingAs($user)
        ->postJson('/api/v1/locations', [
            'code' => 'main-01',
            'name' => 'Flagship Showroom',
            'city' => 'Pune',
            'state_code' => '27',
            'pincode' => '411001',
            'gstin' => '27aaaca1234a1z5',
        ])
        ->assertCreated()
        ->assertJsonPath('data.code', 'MAIN-01')
        ->assertJsonPath('data.gstin', '27AAACA1234A1Z5')
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.version', 1);

    $id = $created->json('data.id');

    // Case-insensitive duplicate code fails with 422
    $this->actingAs($user)
        ->postJson('/api/v1/locations', [
            'code' => 'MAIN-01',
            'name' => 'Duplicate',
            'state_code' => '27',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);

    // Update increments version
    $this->actingAs($user)
        ->putJson("/api/v1/locations/{$id}", [
            'code' => 'MAIN-01',
            'name' => 'Flagship Showroom Pune',
            'city' => 'Pune',
            'state_code' => '27',
            'gstin' => '27AAACA1234A1Z5',
            'version' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Flagship Showroom Pune')
        ->assertJsonPath('data.version', 2);

    // Stale version update returns 409
    $this->actingAs($user)
        ->putJson("/api/v1/locations/{$id}", [
            'code' => 'MAIN-01',
            'name' => 'Stale Update',
            'state_code' => '27',
            'version' => 1,
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'VERSION_CONFLICT');

    // Deactivate & reactivate via explicit actions
    $this->actingAs($user)
        ->postJson("/api/v1/locations/{$id}/deactivate", ['version' => 2])
        ->assertOk()
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.version', 3);

    $this->actingAs($user)
        ->postJson("/api/v1/locations/{$id}/activate", ['version' => 2])
        ->assertStatus(409)
        ->assertJsonPath('code', 'VERSION_CONFLICT');

    $this->actingAs($user)
        ->postJson("/api/v1/locations/{$id}/activate", ['version' => 3])
        ->assertOk()
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.version', 4);

    // Missing location returns standard 404 JSON
    $this->actingAs($user)
        ->getJson('/api/v1/locations/999999')
        ->assertNotFound()
        ->assertJsonPath('code', 'NOT_FOUND');
});

it('rejects mismatched GSTIN state prefix on locations', function (): void {
    $user = User::factory()->create(['is_active' => true]);

    $this->actingAs($user)
        ->postJson('/api/v1/locations', [
            'code' => 'RJ01',
            'name' => 'Jaipur Branch',
            'state_code' => '08',
            'gstin' => '27AAACA1234A1Z5',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['gstin']);
});
