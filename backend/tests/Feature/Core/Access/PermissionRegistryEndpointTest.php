<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\AccessSeeder;

it('rejects unauthenticated and unauthorized users from reading the permission registry', function (): void {
    $this->seed(AccessSeeder::class);

    $this->getJson('/api/v1/access/permissions')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');

    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole('Sales');

    $this->actingAs($user)
        ->getJson('/api/v1/access/permissions')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('returns structured permission registry for users with core.role.view', function (): void {
    $this->seed(AccessSeeder::class);

    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole('Owner');

    $this->actingAs($user)
        ->getJson('/api/v1/access/permissions')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'actions',
                'modules' => [
                    '*' => [
                        'key',
                        'label',
                        'entities' => [
                            '*' => ['key', 'label', 'actions'],
                        ],
                    ],
                ],
                'special' => [
                    '*' => ['name', 'label', 'description'],
                ],
            ],
        ]);
});
