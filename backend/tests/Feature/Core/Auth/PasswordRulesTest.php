<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withHeaders;

function authSpaHeaders(): array
{
    return [
        'Origin' => 'http://127.0.0.1:4200',
        'Referer' => 'http://127.0.0.1:4200/',
    ];
}

it('enforces password complexity, current password check, and confirmation', function (string $weakPassword): void {
    $user = User::factory()->create([
        'password' => Hash::make('Alankar@2026!'),
    ]);

    actingAs($user, 'web');

    withHeaders(authSpaHeaders())->putJson('/api/v1/auth/password', [
        'current_password' => 'Alankar@2026!',
        'password' => $weakPassword,
        'password_confirmation' => $weakPassword,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);
})->with([
    'too short' => ['Short@1'],
    'missing uppercase' => ['lowercase@2026!'],
    'missing lowercase' => ['UPPERCASE@2026!'],
    'missing number' => ['NoNumbersHere!@'],
    'missing symbol' => ['NoSymbolsHere2026'],
    'same as current' => ['Alankar@2026!'],
]);

it('updates password, sets password_changed_at, and revokes other sessions', function (): void {
    config()->set('session.driver', 'database');

    $user = User::factory()->create([
        'email' => 'pw@alankarjewels.in',
        'password' => Hash::make('Alankar@2026!'),
        'password_changed_at' => null,
    ]);

    DB::table('sessions')->insert([
        'id' => 'other-device-session-id',
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'OtherBrowser',
        'payload' => base64_encode('test'),
        'last_activity' => now()->timestamp,
    ]);

    withHeaders(authSpaHeaders())->postJson('/api/v1/auth/login', [
        'email' => 'pw@alankarjewels.in',
        'password' => 'Alankar@2026!',
    ])->assertOk();

    // Wrong current password fails
    withHeaders(authSpaHeaders())->putJson('/api/v1/auth/password', [
        'current_password' => 'WrongCurrent@1',
        'password' => 'NewAlankar@2027!',
        'password_confirmation' => 'NewAlankar@2027!',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['current_password']);

    withHeaders(authSpaHeaders())->putJson('/api/v1/auth/password', [
        'current_password' => 'Alankar@2026!',
        'password' => 'NewAlankar@2027!',
        'password_confirmation' => 'NewAlankar@2027!',
    ])->assertOk();

    $user->refresh();
    expect(Hash::check('NewAlankar@2027!', $user->password))->toBeTrue()
        ->and($user->password_changed_at)->not->toBeNull()
        ->and(DB::table('sessions')->where('id', 'other-device-session-id')->exists())->toBeFalse();

    // Current session stays valid after password change
    withHeaders(authSpaHeaders())->getJson('/api/v1/auth/me')->assertOk();
});
