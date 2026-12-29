<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Core\Auth\Support\TotpService;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withHeaders;

function spaOriginHeaders(): array
{
    return [
        'Origin' => 'http://127.0.0.1:4200',
        'Referer' => 'http://127.0.0.1:4200/',
    ];
}

it('enables, confirms, challenges on login, prevents replay, and disables two-factor auth', function (): void {
    $this->travelTo(now()->startOfMinute()->addSeconds(10));

    $user = User::factory()->create([
        'email' => 'twofa@alankarjewels.in',
        'password' => Hash::make('Alankar@2026!'),
    ]);

    actingAs($user, 'web');

    // Requires current password to enable 2FA
    withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/two-factor/enable', [
        'current_password' => 'WrongPassword1!',
    ])->assertUnprocessable();

    $enableResponse = withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/two-factor/enable', [
        'current_password' => 'Alankar@2026!',
    ]);

    $enableResponse->assertOk()
        ->assertJsonStructure([
            'data' => ['secret', 'otpauth_url', 'recovery_codes'],
        ]);

    $secret = (string) $enableResponse->json('data.secret');
    expect($enableResponse->json('data.recovery_codes'))->toHaveCount(8);

    // Not confirmed until verified with a live TOTP code
    $user->refresh();
    expect($user->hasEnabledTwoFactorAuthentication())->toBeFalse();

    $totp = new TotpService();
    $confirmCode = $totp->currentCode($secret, now()->timestamp);

    withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/two-factor/confirm', [
        'code' => '000000',
    ])->assertUnprocessable();

    withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/two-factor/confirm', [
        'code' => $confirmCode,
    ])->assertOk()
        ->assertJsonPath('data.user.two_factor_enabled', true);

    $user->refresh();
    expect($user->hasEnabledTwoFactorAuthentication())->toBeTrue();

    // Logout and sign back in using 2FA challenge
    withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/logout')->assertNoContent();

    withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/login', [
        'email' => 'twofa@alankarjewels.in',
        'password' => 'Alankar@2026!',
    ])->assertOk()
        ->assertJsonPath('data.two_factor', true)
        ->assertJsonPath('data.user', null);

    // Must not be logged in yet before completing challenge
    $this->assertGuest('web');
    withHeaders(spaOriginHeaders())->getJson('/api/v1/auth/me')->assertUnauthorized();

    // Replaying the same confirmation code in the same 30s window is blocked
    withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/two-factor-challenge', [
        'code' => $confirmCode,
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'TWO_FACTOR_CODE_USED');

    // Advancing 30 seconds generates the next valid TOTP slice
    $this->travel(31)->seconds();
    $nextCode = $totp->currentCode($secret, now()->timestamp);

    withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/two-factor-challenge', [
        'code' => $nextCode,
    ])->assertOk()
        ->assertJsonPath('data.two_factor', false)
        ->assertJsonPath('data.user.email', 'twofa@alankarjewels.in');

    // Disable 2FA requires current password
    withHeaders(spaOriginHeaders())->deleteJson('/api/v1/auth/two-factor', [
        'current_password' => 'Alankar@2026!',
    ])->assertOk()
        ->assertJsonPath('data.user.two_factor_enabled', false);
});

it('consumes a single-use recovery code and rejects expired challenges', function (): void {
    $recoveryCodes = ['AAAA-1111', 'BBBB-2222'];
    $user = User::factory()->withTwoFactor(null, $recoveryCodes)->create([
        'email' => 'recovery@alankarjewels.in',
        'password' => Hash::make('Alankar@2026!'),
    ]);

    withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/login', [
        'email' => 'recovery@alankarjewels.in',
        'password' => 'Alankar@2026!',
    ])->assertOk()
        ->assertJsonPath('data.two_factor', true);

    withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/two-factor-challenge', [
        'recovery_code' => 'AAAA-1111',
    ])->assertOk()
        ->assertJsonPath('data.user.id', $user->id);

    // Same recovery code cannot be reused
    withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/logout')->assertNoContent();
    withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/login', [
        'email' => 'recovery@alankarjewels.in',
        'password' => 'Alankar@2026!',
    ])->assertOk();

    withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/two-factor-challenge', [
        'recovery_code' => 'AAAA-1111',
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'TWO_FACTOR_INVALID_RECOVERY_CODE');

    // Expired 2FA challenge after TTL (> 300s) is rejected
    $this->travel(305)->seconds();
    withHeaders(spaOriginHeaders())->postJson('/api/v1/auth/two-factor-challenge', [
        'recovery_code' => 'BBBB-2222',
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'TWO_FACTOR_CHALLENGE_EXPIRED');
});
