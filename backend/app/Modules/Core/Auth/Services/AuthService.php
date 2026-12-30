<?php

declare(strict_types=1);

namespace App\Modules\Core\Auth\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Auth\Exceptions\AuthFlowException;
use App\Modules\Core\Auth\Support\TotpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class AuthService
{
    private const CHALLENGE_SESSION_KEY = 'auth.two_factor';
    private const LAST_ACTIVITY_SESSION_KEY = 'auth.last_activity_at';

    public function __construct(
        private readonly TotpService $totp,
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @return array{two_factor: bool, user: User|null}
     */
    public function login(Request $request, string $email, string $password, bool $remember = false): array
    {
        if (! $request->hasSession()) {
            throw new AuthFlowException(
                'Stateful SPA session is required.',
                Response::HTTP_BAD_REQUEST,
                'SESSION_REQUIRED',
            );
        }

        $normalizedEmail = Str::lower(trim($email));

        /** @var User|null $user */
        $user = User::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            throw new AuthFlowException(
                'These credentials do not match our records.',
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'AUTH_INVALID_CREDENTIALS',
                ['email' => ['These credentials do not match our records.']],
            );
        }

        if (! $user->is_active) {
            throw new AuthFlowException(
                'This user account is deactivated.',
                Response::HTTP_FORBIDDEN,
                'ACCOUNT_INACTIVE',
                ['email' => ['This user account is deactivated.']],
            );
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $ttlSeconds = (int) config('security.auth.two_factor_challenge_ttl_seconds', 300);

            $request->session()->regenerate();
            $request->session()->put(self::CHALLENGE_SESSION_KEY, [
                'user_id' => $user->id,
                'remember' => $remember,
                'expires_at' => now()->addSeconds($ttlSeconds)->timestamp,
            ]);

            return [
                'two_factor' => true,
                'user' => null,
            ];
        }

        $this->establishAuthenticatedSession($request, $user, $remember);

        return [
            'two_factor' => false,
            'user' => $user,
        ];
    }

    public function verifyTwoFactorChallenge(Request $request, ?string $code, ?string $recoveryCode): User
    {
        if (! $request->hasSession()) {
            throw new AuthFlowException(
                'Stateful SPA session is required.',
                Response::HTTP_BAD_REQUEST,
                'SESSION_REQUIRED',
            );
        }

        $challenge = $request->session()->get(self::CHALLENGE_SESSION_KEY);

        if (! is_array($challenge) || ! isset($challenge['user_id'], $challenge['expires_at'])) {
            throw new AuthFlowException(
                'Two-factor authentication session expired. Please sign in again.',
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'TWO_FACTOR_CHALLENGE_EXPIRED',
                ['code' => ['Two-factor authentication session expired. Please sign in again.']],
            );
        }

        if (now()->timestamp > (int) $challenge['expires_at']) {
            $request->session()->forget(self::CHALLENGE_SESSION_KEY);

            throw new AuthFlowException(
                'Two-factor authentication session expired. Please sign in again.',
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'TWO_FACTOR_CHALLENGE_EXPIRED',
                ['code' => ['Two-factor authentication session expired. Please sign in again.']],
            );
        }

        /** @var User|null $user */
        $user = User::query()->find((int) $challenge['user_id']);

        if ($user === null || ! $user->is_active || ! $user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->forget(self::CHALLENGE_SESSION_KEY);

            throw new AuthFlowException(
                'Unable to complete two-factor authentication.',
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'TWO_FACTOR_INVALID_STATE',
                ['code' => ['Unable to complete two-factor authentication.']],
            );
        }

        $remember = (bool) ($challenge['remember'] ?? false);

        if (is_string($code) && trim($code) !== '') {
            $secret = (string) $user->two_factor_secret;
            $matchedSlice = $this->totp->verifyCode($secret, $code, now()->timestamp);

            if ($matchedSlice === null) {
                throw new AuthFlowException(
                    'The provided two-factor authentication code is invalid.',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                    'TWO_FACTOR_INVALID_CODE',
                    ['code' => ['The provided two-factor authentication code is invalid.']],
                );
            }

            $replayKey = sprintf('totp:used:%d:%d', $user->id, $matchedSlice);
            if (! Cache::add($replayKey, true, 120)) {
                throw new AuthFlowException(
                    'This authentication code has already been used. Wait for the next code.',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                    'TWO_FACTOR_CODE_USED',
                    ['code' => ['This authentication code has already been used. Wait for the next code.']],
                );
            }
        } elseif (is_string($recoveryCode) && trim($recoveryCode) !== '') {
            if (! $this->consumeRecoveryCode($user, trim($recoveryCode))) {
                throw new AuthFlowException(
                    'The provided recovery code is invalid.',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                    'TWO_FACTOR_INVALID_RECOVERY_CODE',
                    ['recovery_code' => ['The provided recovery code is invalid.']],
                );
            }
        } else {
            throw new AuthFlowException(
                'Provide an authenticator code or a recovery code.',
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'TWO_FACTOR_CODE_REQUIRED',
                ['code' => ['Provide an authenticator code or a recovery code.']],
            );
        }

        $request->session()->forget(self::CHALLENGE_SESSION_KEY);
        $this->establishAuthenticatedSession($request, $user, $remember);

        return $user;
    }

    public function logout(Request $request): void
    {
        $user = Auth::guard('web')->user();
        $actor = $user instanceof User ? $user : null;

        Auth::guard('web')->logout();
        Auth::forgetGuards();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($actor !== null) {
            $this->auditService->record(
                action: 'auth.logout',
                entity: 'auth',
                entityId: $actor->id,
                actor: $actor,
                request: $request,
            );
        }
    }

    /**
     * @return array{secret: string, otpauth_url: string, recovery_codes: list<string>}
     */
    public function enableTwoFactor(User $user): array
    {
        $secret = $this->totp->generateSecret();
        $plainRecoveryCodes = $this->totp->generateRecoveryCodes();
        $hashedRecoveryCodes = array_map(
            static fn (string $code): string => Hash::make($code),
            $plainRecoveryCodes,
        );

        $user->two_factor_secret = $secret;
        $user->two_factor_recovery_codes = $hashedRecoveryCodes;
        $user->two_factor_confirmed_at = null;
        $user->save();

        $this->auditService->record(
            action: 'auth.two_factor_enabled',
            entity: 'auth',
            entityId: $user->id,
            new: ['two_factor_confirmed' => false],
            actor: $user,
        );

        $appName = (string) config('app.name', 'Jewellery ERP');

        return [
            'secret' => $secret,
            'otpauth_url' => $this->totp->provisioningUri($appName, $user->email, $secret),
            'recovery_codes' => $plainRecoveryCodes,
        ];
    }

    public function confirmTwoFactor(User $user, string $code): User
    {
        if ($user->two_factor_secret === null || $user->two_factor_secret === '') {
            throw new AuthFlowException(
                'Two-factor authentication has not been initiated.',
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'TWO_FACTOR_NOT_INITIATED',
                ['code' => ['Two-factor authentication has not been initiated.']],
            );
        }

        $matchedSlice = $this->totp->verifyCode($user->two_factor_secret, $code, now()->timestamp);
        if ($matchedSlice === null) {
            throw new AuthFlowException(
                'The provided two-factor authentication code is invalid.',
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'TWO_FACTOR_INVALID_CODE',
                ['code' => ['The provided two-factor authentication code is invalid.']],
            );
        }

        $replayKey = sprintf('totp:used:%d:%d', $user->id, $matchedSlice);
        Cache::add($replayKey, true, 120);

        $user->two_factor_confirmed_at = now();
        $user->save();

        $this->auditService->record(
            action: 'auth.two_factor_confirmed',
            entity: 'auth',
            entityId: $user->id,
            new: ['two_factor_enabled' => true],
            actor: $user,
        );

        return $user;
    }

    public function disableTwoFactor(User $user): User
    {
        $user->two_factor_secret = null;
        $user->two_factor_recovery_codes = null;
        $user->two_factor_confirmed_at = null;
        $user->save();

        $this->auditService->record(
            action: 'auth.two_factor_disabled',
            entity: 'auth',
            entityId: $user->id,
            old: ['two_factor_enabled' => true],
            new: ['two_factor_enabled' => false],
            actor: $user,
        );

        return $user;
    }

    public function changePassword(Request $request, User $user, string $newPassword): User
    {
        $user->password = $newPassword;
        $user->password_changed_at = now();
        $user->save();

        if ($request->hasSession()) {
            $request->session()->put('password_hash_web', $user->getAuthPassword());
            $this->revokeOtherDatabaseSessions($user, $request->session()->getId());
        }

        $this->auditService->record(
            action: 'auth.password_changed',
            entity: 'auth',
            entityId: $user->id,
            new: ['password_changed' => true],
            actor: $user,
            request: $request,
        );

        return $user;
    }

    private function establishAuthenticatedSession(Request $request, User $user, bool $remember): void
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        $request->session()->put(self::LAST_ACTIVITY_SESSION_KEY, now()->timestamp);

        $user->forceFill(['last_login_at' => now()])->save();

        $this->auditService->record(
            action: 'auth.login',
            entity: 'auth',
            entityId: $user->id,
            new: ['email' => $user->email],
            actor: $user,
            request: $request,
        );
    }

    private function consumeRecoveryCode(User $user, string $candidate): bool
    {
        $codes = $user->two_factor_recovery_codes ?? [];
        $normalizedCandidate = strtoupper(trim($candidate));

        foreach ($codes as $index => $hashedCode) {
            if (Hash::check($normalizedCandidate, $hashedCode)) {
                unset($codes[$index]);
                $user->two_factor_recovery_codes = array_values($codes);
                $user->save();

                return true;
            }
        }

        return false;
    }

    private function revokeOtherDatabaseSessions(User $user, string $currentSessionId): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        $table = (string) config('session.table', 'sessions');
        DB::table($table)
            ->where('user_id', $user->id)
            ->where('id', '!=', $currentSessionId)
            ->delete();
    }
}
