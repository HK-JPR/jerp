<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Organization\Models\Location;
use Database\Seeders\OrganizationSeeder;

beforeEach(function (): void {
    $this->seed(OrganizationSeeder::class);
});

it('rejects unauthenticated access to locations endpoints', function (): void {
    $location = Location::query()->firstOrFail();

    $this->getJson('/api/v1/locations')->assertUnauthorized();
    $this->getJson("/api/v1/locations/{$location->id}")->assertUnauthorized();
    $this->postJson('/api/v1/locations', [])->assertUnauthorized();
    $this->putJson("/api/v1/locations/{$location->id}", [])->assertUnauthorized();
});

it('forbids users without location permissions', function (): void {
    $user = User::factory()->create();
    $location = Location::query()->firstOrFail();

    $this->actingAs($user)->getJson('/api/v1/locations')->assertForbidden();
    $this->actingAs($user)->getJson("/api/v1/locations/{$location->id}")->assertForbidden();
    $this->actingAs($user)->postJson('/api/v1/locations', [])->assertForbidden();
    $this->actingAs($user)->putJson("/api/v1/locations/{$location->id}", [])->assertForbidden();
});

it('lists, filters, sorts, and caps pagination for locations', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.location.view');

    Location::factory()->create([
        'code' => 'JAIP',
        'name' => 'Jaipur Showroom',
        'city' => 'Jaipur',
        'state_code' => '08',
        'is_active' => false,
    ]);

    $this->actingAs($user)
        ->getJson('/api/v1/locations?filter[state_code]=08&filter[is_active]=0&sort=-code&per_page=999')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 200)
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.code', 'JAIP')
        ->assertJsonPath('data.0.is_active', false);

    $this->actingAs($user)
        ->getJson('/api/v1/locations?q=Workshop')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.code', 'WRKS');
});

it('creates, updates, deactivates, and guards version conflicts for locations', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(['settings.location.view', 'settings.location.create', 'settings.location.edit']);

    $created = $this->actingAs($user)
        ->postJson('/api/v1/locations', [
            'code' => 'jaip',
            'name' => 'Jaipur Showroom',
            'city' => 'Jaipur',
            'pincode' => '302003',
            'state_code' => '08',
            'gstin' => '08AABCA1234F1Z5',
            'is_active' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.code', 'JAIP')
        ->assertJsonPath('data.version', 1)
        ->json('data');

    // Duplicate code rejected
    $this->actingAs($user)
        ->postJson('/api/v1/locations', [
            'code' => 'JAIP',
            'name' => 'Duplicate Jaipur',
            'state_code' => '08',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);

    // Mismatched GSTIN rejected
    $this->actingAs($user)
        ->postJson('/api/v1/locations', [
            'code' => 'DLHI',
            'name' => 'Delhi Branch',
            'state_code' => '07',
            'gstin' => '27AABCA1234F1Z5',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['gstin']);

    // Update & deactivate
    $this->actingAs($user)
        ->putJson("/api/v1/locations/{$created['id']}", [
            'code' => 'JAIP',
            'name' => 'Jaipur Flagship',
            'city' => 'Jaipur',
            'state_code' => '08',
            'gstin' => '08AABCA1234F1Z5',
            'is_active' => false,
            'version' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Jaipur Flagship')
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.version', 2);

    // Stale version rejected
    $this->actingAs($user)
        ->putJson("/api/v1/locations/{$created['id']}", [
            'code' => 'JAIP',
            'name' => 'Stale Update',
            'state_code' => '08',
            'version' => 1,
        ])
        ->assertConflict()
        ->assertJsonPath('code', 'VERSION_CONFLICT');

    $this->actingAs($user)
        ->getJson('/api/v1/locations/999999')
        ->assertNotFound();
});
