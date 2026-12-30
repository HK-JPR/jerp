<?php

declare(strict_types=1);

use App\Models\User;

it('rejects unauthenticated requests for GST states', function (): void {
    $this->getJson('/api/v1/organization/states')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('returns official GST state codes for authenticated users', function (): void {
    $user = User::factory()->create(['is_active' => true]);

    $response = $this->actingAs($user)
        ->getJson('/api/v1/organization/states')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                '*' => ['code', 'name'],
            ],
        ]);

    $codes = collect($response->json('data'))->pluck('code');
    expect($codes)->toContain('27', '08', '97')
        ->and($codes)->not->toContain('MH');
});
