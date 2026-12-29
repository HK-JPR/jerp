<?php

declare(strict_types=1);

use App\Modules\Core\Auth\Support\TotpService;

it('matches rfc 6238 sha1 test vectors truncated to 6 digits', function (int $timestamp, string $expectedCode): void {
    // ASCII "12345678901234567890" encoded in Base32
    $rfcSecret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
    $totp = new TotpService();

    expect($totp->currentCode($rfcSecret, $timestamp))->toBe($expectedCode)
        ->and($totp->verifyCode($rfcSecret, $expectedCode, $timestamp, 0))->not->toBeNull();
})->with([
    't=59' => [59, '287082'],
    't=1111111109' => [1111111109, '081804'],
    't=1234567890' => [1234567890, '005924'],
]);

it('accepts codes within +-1 time step tolerance and rejects outside window or malformed codes', function (): void {
    $totp = new TotpService();
    $secret = $totp->generateSecret();
    $baseTime = 1_700_000_000;
    $prevCode = $totp->currentCode($secret, $baseTime - 30);
    $staleCode = $totp->currentCode($secret, $baseTime - 90);

    expect($totp->verifyCode($secret, $prevCode, $baseTime, 1))->toBe(intdiv($baseTime - 30, 30))
        ->and($totp->verifyCode($secret, $staleCode, $baseTime, 1))->toBeNull()
        ->and($totp->verifyCode($secret, '12ab56', $baseTime, 1))->toBeNull()
        ->and($totp->verifyCode($secret, '12345', $baseTime, 1))->toBeNull();
});

it('builds valid provisioning uri and unique formatted recovery codes', function (): void {
    $totp = new TotpService();
    $secret = $totp->generateSecret();
    $uri = $totp->provisioningUri('Jewellery ERP', 'aarav@alankarjewels.in', $secret);
    $codes = $totp->generateRecoveryCodes(8);

    expect($uri)->toStartWith('otpauth://totp/')
        ->toContain('secret='.$secret)
        ->toContain('digits=6')
        ->toContain('period=30')
        ->and($codes)->toHaveCount(8)
        ->and(array_unique($codes))->toHaveCount(8);

    foreach ($codes as $code) {
        expect($code)->toMatch('/^[A-F0-9]{4}-[A-F0-9]{4}$/');
    }
});
