<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

use function Pest\Laravel\get;
use function Pest\Laravel\withHeaders;
use function Pest\Laravel\withUnencryptedCookies;

use Symfony\Component\HttpFoundation\Cookie;

it('issues xsrf and httponly session cookies from sanctum csrf-cookie', function (): void {
    $response = get('/sanctum/csrf-cookie');

    $response->assertNoContent();

    $xsrfCookie = $response->getCookie('XSRF-TOKEN', false);
    expect($xsrfCookie)->toBeInstanceOf(Cookie::class);
    assert($xsrfCookie instanceof Cookie);
    expect($xsrfCookie->isHttpOnly())->toBeFalse()
        ->and($xsrfCookie->getSameSite())->toBe('lax')
        ->and($xsrfCookie->getValue())->not->toBe('');

    /** @var string $sessionCookieName */
    $sessionCookieName = config('session.cookie');
    $sessionCookie = $response->getCookie($sessionCookieName, false);
    expect($sessionCookie)->toBeInstanceOf(Cookie::class);
    assert($sessionCookie instanceof Cookie);
    expect($sessionCookie->isHttpOnly())->toBeTrue()
        ->and($sessionCookie->getSameSite())->toBe('lax')
        ->and($sessionCookie->getValue())->not->toBe('');
});

it('recognizes angular dev origins as stateful sanctum frontends', function (): void {
    $localhostOriginRequest = Request::create('/api/v1/health', 'GET');
    $localhostOriginRequest->headers->set('Origin', 'http://localhost:4200');

    $loopbackRefererRequest = Request::create('/api/v1/health', 'GET');
    $loopbackRefererRequest->headers->set('Referer', 'http://127.0.0.1:4200/');

    $untrustedRequest = Request::create('/api/v1/health', 'GET');
    $untrustedRequest->headers->set('Origin', 'https://untrusted.example');

    expect(EnsureFrontendRequestsAreStateful::fromFrontend($localhostOriginRequest))->toBeTrue()
        ->and(EnsureFrontendRequestsAreStateful::fromFrontend($loopbackRefererRequest))->toBeTrue()
        ->and(EnsureFrontendRequestsAreStateful::fromFrontend($untrustedRequest))->toBeFalse();
});

it('returns 401 json for unauthenticated sanctum routes even without accept json', function (): void {
    Route::middleware(['api', 'auth:sanctum'])->get(
        '/api/v1/_test/sanctum-auth-check',
        static fn (): JsonResponse => response()->json(['ok' => true]),
    );

    $response = withHeaders([
        'Accept' => 'text/html',
        'Origin' => 'http://127.0.0.1:4200',
    ])->get('/api/v1/_test/sanctum-auth-check');

    $response->assertUnauthorized()
        ->assertJsonStructure(['message']);
});

it('enforces csrf protection on stateful api requests and accepts valid xsrf tokens', function (): void {
    Route::middleware(['api', 'auth:sanctum'])->post(
        '/api/v1/_test/sanctum-stateful-probe',
        static fn (Request $request): JsonResponse => response()->json([
            'sanctum' => $request->attributes->get('sanctum'),
            'user_id' => $request->user()?->getKey(),
        ]),
    );

    $user = User::factory()->create();
    $this->actingAs($user, 'web');

    // Enable real CSRF validation for this request pipeline instead of unit-test bypass.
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

    $csrfResponse = withHeaders([
        'Origin' => 'http://127.0.0.1:4200',
        'Referer' => 'http://127.0.0.1:4200/',
    ])->get('/sanctum/csrf-cookie');

    $csrfResponse->assertNoContent();

    $xsrfCookie = $csrfResponse->getCookie('XSRF-TOKEN', false);
    /** @var string $sessionCookieName */
    $sessionCookieName = config('session.cookie');
    $sessionCookie = $csrfResponse->getCookie($sessionCookieName, false);

    assert($xsrfCookie instanceof Cookie && $sessionCookie instanceof Cookie);

    $rawXsrfValue = (string) $xsrfCookie->getValue();
    $rawSessionValue = (string) $sessionCookie->getValue();

    // Missing X-XSRF-TOKEN header must fail with 419 CSRF token mismatch.
    withUnencryptedCookies([
        $sessionCookieName => $rawSessionValue,
        'XSRF-TOKEN' => $rawXsrfValue,
    ])->withHeaders([
        'Origin' => 'http://127.0.0.1:4200',
        'Referer' => 'http://127.0.0.1:4200/',
    ])->postJson('/api/v1/_test/sanctum-stateful-probe')
        ->assertStatus(419);

    // Matching session cookie + X-XSRF-TOKEN header succeeds via Sanctum stateful pipeline.
    withUnencryptedCookies([
        $sessionCookieName => $rawSessionValue,
        'XSRF-TOKEN' => $rawXsrfValue,
    ])->withHeaders([
        'Origin' => 'http://127.0.0.1:4200',
        'Referer' => 'http://127.0.0.1:4200/',
        'X-XSRF-TOKEN' => $rawXsrfValue,
    ])->postJson('/api/v1/_test/sanctum-stateful-probe')
        ->assertOk()
        ->assertExactJson([
            'sanctum' => true,
            'user_id' => $user->getKey(),
        ]);
});

it('sets credentialed cors headers only for allowed frontend origins', function (): void {
    $allowedResponse = withHeaders([
        'Origin' => 'http://127.0.0.1:4200',
    ])->getJson('/api/v1/health');

    $allowedResponse->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'http://127.0.0.1:4200')
        ->assertHeader('Access-Control-Allow-Credentials', 'true');

    $disallowedResponse = withHeaders([
        'Origin' => 'https://untrusted.example',
    ])->getJson('/api/v1/health');

    $disallowedResponse->assertOk();
    expect($disallowedResponse->headers->get('Access-Control-Allow-Origin'))->toBeNull();
});
