<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withHeaders;
use function Pest\Laravel\withUnencryptedCookies;

use Symfony\Component\HttpFoundation\Cookie;

function statefulSpaHeaders(): array
{
    return [
        'Origin' => 'http://127.0.0.1:4200',
        'Referer' => 'http://127.0.0.1:4200/',
    ];
}

it('requires authentication on /api/v1/auth/me and logout', function (): void {
    getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertJson([
            'code' => 'UNAUTHENTICATED',
        ]);

    withHeaders(statefulSpaHeaders())
        ->postJson('/api/v1/auth/logout')
        ->assertUnauthorized();
});

it('signs in via stateful sanctum session, updates last_login_at, and logs out', function (): void {
    $user = User::factory()->create([
        'email' => 'owner@alankarjewels.in',
        'password' => Hash::make('Alankar@2026!'),
        'last_login_at' => null,
    ]);

    $loginResponse = withHeaders(statefulSpaHeaders())->postJson('/api/v1/auth/login', [
        'email' => 'OWNER@alankarjewels.in',
        'password' => 'Alankar@2026!',
    ]);

    $loginResponse->assertOk()
        ->assertJsonPath('data.two_factor', false)
        ->assertJsonPath('data.user.email', 'owner@alankarjewels.in')
        ->assertJsonPath('data.user.two_factor_enabled', false)
        ->assertJsonPath('data.session.idle_timeout_minutes', 120);

    expect((string) $loginResponse->getContent())
        ->not->toContain('two_factor_secret')
        ->not->toContain('two_factor_recovery_codes');

    $user->refresh();
    expect($user->last_login_at)->not->toBeNull();

    withHeaders(statefulSpaHeaders())
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->id);

    withHeaders(statefulSpaHeaders())
        ->postJson('/api/v1/auth/logout')
        ->assertNoContent();

    $this->assertGuest('web');
});

it('enforces csrf protection on login requests when csrf middleware is active', function (): void {
    User::factory()->create([
        'email' => 'csrf@alankarjewels.in',
        'password' => Hash::make('Alankar@2026!'),
    ]);

    $this->app->bind(
        PreventRequestForgery::class,
        static fn (): PreventRequestForgery => new class (
            app(),
            app('encrypter'),
        ) extends PreventRequestForgery {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        },
    );

    $csrfResponse = withHeaders(statefulSpaHeaders())->get('/sanctum/csrf-cookie');
    $csrfResponse->assertNoContent();

    $xsrfCookie = $csrfResponse->getCookie('XSRF-TOKEN', false);
    /** @var string $sessionCookieName */
    $sessionCookieName = config('session.cookie');
    $sessionCookie = $csrfResponse->getCookie($sessionCookieName, false);

    assert($xsrfCookie instanceof Cookie && $sessionCookie instanceof Cookie);

    withUnencryptedCookies([
        $sessionCookieName => (string) $sessionCookie->getValue(),
        'XSRF-TOKEN' => (string) $xsrfCookie->getValue(),
    ])->withHeaders(statefulSpaHeaders())->postJson('/api/v1/auth/login', [
        'email' => 'csrf@alankarjewels.in',
        'password' => 'Alankar@2026!',
    ])->assertStatus(419);

    withUnencryptedCookies([
        $sessionCookieName => (string) $sessionCookie->getValue(),
        'XSRF-TOKEN' => (string) $xsrfCookie->getValue(),
    ])->withHeaders([
        ...statefulSpaHeaders(),
        'X-XSRF-TOKEN' => (string) $xsrfCookie->getValue(),
    ])->postJson('/api/v1/auth/login', [
        'email' => 'csrf@alankarjewels.in',
        'password' => 'Alankar@2026!',
    ])->assertOk();
});

it('rejects invalid credentials and inactive accounts', function (): void {
    User::factory()->create([
        'email' => 'active@alankarjewels.in',
        'password' => Hash::make('Alankar@2026!'),
    ]);

    User::factory()->inactive()->create([
        'email' => 'inactive@alankarjewels.in',
        'password' => Hash::make('Alankar@2026!'),
    ]);

    withHeaders(statefulSpaHeaders())->postJson('/api/v1/auth/login', [
        'email' => 'active@alankarjewels.in',
        'password' => 'WrongPassword1!',
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'AUTH_INVALID_CREDENTIALS');

    withHeaders(statefulSpaHeaders())->postJson('/api/v1/auth/login', [
        'email' => 'inactive@alankarjewels.in',
        'password' => 'Alankar@2026!',
    ])->assertForbidden()
        ->assertJsonPath('code', 'ACCOUNT_INACTIVE');
});

it('rate limits repeated login attempts for the same email and ip', function (): void {
    User::factory()->create([
        'email' => 'limit@alankarjewels.in',
        'password' => Hash::make('Alankar@2026!'),
    ]);

    for ($i = 0; $i < 5; $i++) {
        withHeaders(statefulSpaHeaders())->postJson('/api/v1/auth/login', [
            'email' => 'limit@alankarjewels.in',
            'password' => 'WrongPassword1!',
        ])->assertUnprocessable();
    }

    withHeaders(statefulSpaHeaders())->postJson('/api/v1/auth/login', [
        'email' => 'limit@alankarjewels.in',
        'password' => 'WrongPassword1!',
    ])->assertStatus(429)
        ->assertJsonPath('code', 'RATE_LIMITED');
});

it('keeps actingAs users cleanly authenticated on /api/v1/auth/me', function (): void {
    $user = User::factory()->create();
    actingAs($user, 'web');

    withHeaders(statefulSpaHeaders())
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.user.email', $user->email);
});
