<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\withHeaders;

it('extends active sessions within idle limit and expires idle sessions with SESSION_TIMEOUT', function (): void {
    config()->set('security.session.idle_timeout_minutes', 15);
    config()->set('session.lifetime', 15);

    User::factory()->create([
        'email' => 'idle@alankarjewels.in',
        'password' => Hash::make('Alankar@2026!'),
    ]);

    $headers = [
        'Origin' => 'http://127.0.0.1:4200',
        'Referer' => 'http://127.0.0.1:4200/',
    ];

    withHeaders($headers)->postJson('/api/v1/auth/login', [
        'email' => 'idle@alankarjewels.in',
        'password' => 'Alankar@2026!',
    ])->assertOk()
        ->assertJsonPath('data.session.idle_timeout_minutes', 15);

    // Activity at 10 minutes keeps session alive and slides window
    $this->travel(10)->minutes();
    withHeaders($headers)->getJson('/api/v1/auth/me')->assertOk();

    // Another 10 minutes (20 total, only 10 since last activity) still valid
    $this->travel(10)->minutes();
    withHeaders($headers)->getJson('/api/v1/auth/me')->assertOk();

    // Idle for 16 minutes (> 15) invalidates session and returns 401 SESSION_TIMEOUT
    $this->travel(16)->minutes();
    withHeaders($headers)->getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'SESSION_TIMEOUT');

    $this->assertGuest('web');

    withHeaders($headers)->getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');
});
