<?php

declare(strict_types=1);

namespace App\Modules\Core\Auth\Support;

use InvalidArgumentException;

final class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const PERIOD_SECONDS = 30;
    private const DIGITS = 6;

    public function generateSecret(int $byteLength = 20): string
    {
        if ($byteLength < 10) {
            throw new InvalidArgumentException('TOTP secret must be at least 10 bytes.');
        }

        return $this->base32Encode(random_bytes($byteLength));
    }

    public function provisioningUri(string $issuer, string $accountLabel, string $secret): string
    {
        $label = rawurlencode($issuer.':'.$accountLabel);
        $query = http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD_SECONDS,
        ], '', '&', PHP_QUERY_RFC3986);

        return "otpauth://totp/{$label}?{$query}";
    }

    public function currentCode(string $secret, ?int $timestamp = null): string
    {
        $time = $timestamp ?? time();
        $counter = intdiv($time, self::PERIOD_SECONDS);

        return $this->hotp($secret, $counter);
    }

    public function verifyCode(string $secret, string $code, ?int $timestamp = null, int $window = 1): ?int
    {
        $normalized = trim($code);
        if (preg_match('/^\d{6}$/', $normalized) !== 1) {
            return null;
        }

        $time = $timestamp ?? time();
        $currentCounter = intdiv($time, self::PERIOD_SECONDS);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $candidateCounter = $currentCounter + $offset;
            if ($candidateCounter < 0) {
                continue;
            }

            if (hash_equals($this->hotp($secret, $candidateCounter), $normalized)) {
                return $candidateCounter;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $hex = strtoupper(bin2hex(random_bytes(4)));
            $codes[] = substr($hex, 0, 4).'-'.substr($hex, 4, 4);
        }

        return $codes;
    }

    private function hotp(string $secret, int $counter): string
    {
        $binarySecret = $this->base32Decode($secret);
        $counterBytes = pack('N2', ($counter >> 32) & 0xFFFFFFFF, $counter & 0xFFFFFFFF);
        $hash = hash_hmac('sha1', $counterBytes, $binarySecret, true);

        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $binaryCode = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        $otp = $binaryCode % (10 ** self::DIGITS);

        return str_pad((string) $otp, self::DIGITS, '0', STR_PAD_LEFT);
    }

    private function base32Encode(string $binary): string
    {
        $bits = '';
        $length = strlen($binary);
        for ($i = 0; $i < $length; $i++) {
            $bits .= str_pad(decbin(ord($binary[$i])), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        $bitLength = strlen($bits);
        for ($i = 0; $i < $bitLength; $i += 5) {
            $chunk = str_pad(substr($bits, $i, 5), 5, '0', STR_PAD_RIGHT);
            $encoded .= self::BASE32_ALPHABET[(int) bindec($chunk)];
        }

        return $encoded;
    }

    private function base32Decode(string $secret): string
    {
        $cleaned = strtoupper(preg_replace('/[\s=]/', '', $secret) ?? '');
        if ($cleaned === '') {
            throw new InvalidArgumentException('TOTP secret cannot be empty.');
        }

        $bits = '';
        $length = strlen($cleaned);
        for ($i = 0; $i < $length; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $cleaned[$i]);
            if ($pos === false) {
                throw new InvalidArgumentException('TOTP secret contains invalid Base32 characters.');
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $binary = '';
        $bitLength = strlen($bits);
        for ($i = 0; $i + 8 <= $bitLength; $i += 8) {
            $binary .= chr((int) bindec(substr($bits, $i, 8)));
        }

        return $binary;
    }
}
