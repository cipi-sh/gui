<?php

namespace CipiGui\Services;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Failed sign-ins and failed 2FA codes are counted (4.18.1) and the next try
 * waits: nothing in front of the panel limited them before, so a password, or
 * the six digits of a code, could be tried as fast as the server answered.
 *
 * Two counters guard the password: one per email and address (the guess at one
 * account), one per address alone (many accounts from one place). The code is
 * counted per account — whoever holds the password is the one who needs it,
 * and may come from any address. A success clears what it was counted against.
 * Limits and lockout are the panel's config (cipi-gui.throttle).
 */
class AuthThrottle
{
    public static function loginKey(Request $request): string
    {
        return 'cipi-gui:login:'.Str::transliterate(Str::lower((string) $request->input('email'))).'|'.$request->ip();
    }

    public static function loginIpKey(Request $request): string
    {
        return 'cipi-gui:login-ip:'.$request->ip();
    }

    public static function twoFactorKey(object $user): string
    {
        return 'cipi-gui:2fa:'.$user->getAuthIdentifier();
    }

    /** Refuses (429) while the sign-in is locked: the same answer for a right password as for a wrong one. */
    public static function ensureLoginAllowed(Request $request): void
    {
        $account = self::limit('login_attempts', 5);
        $address = self::limit('login_ip_attempts', 30);

        if (RateLimiter::tooManyAttempts(self::loginKey($request), $account)
            || RateLimiter::tooManyAttempts(self::loginIpKey($request), $address)) {
            event(new Lockout($request));

            throw self::locked('email', max(
                RateLimiter::availableIn(self::loginKey($request)),
                RateLimiter::availableIn(self::loginIpKey($request)),
            ));
        }
    }

    public static function loginFailed(Request $request): void
    {
        $decay = self::decay();
        RateLimiter::hit(self::loginKey($request), $decay);
        RateLimiter::hit(self::loginIpKey($request), $decay);
    }

    public static function loginSucceeded(Request $request): void
    {
        RateLimiter::clear(self::loginKey($request));
    }

    public static function ensureTwoFactorAllowed(Request $request, object $user): void
    {
        $key = self::twoFactorKey($user);

        if (RateLimiter::tooManyAttempts($key, self::limit('two_factor_attempts', 5))) {
            event(new Lockout($request));

            throw self::locked('code', RateLimiter::availableIn($key));
        }
    }

    public static function twoFactorFailed(object $user): void
    {
        RateLimiter::hit(self::twoFactorKey($user), self::decay());
    }

    public static function twoFactorSucceeded(object $user): void
    {
        RateLimiter::clear(self::twoFactorKey($user));
    }

    protected static function locked(string $field, int $seconds): ValidationException
    {
        $seconds = max(1, $seconds);

        return ValidationException::withMessages([
            $field => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => $seconds]),
        ])->status(429);
    }

    protected static function limit(string $key, int $default): int
    {
        return max(1, (int) config('cipi-gui.throttle.'.$key, $default));
    }

    /** Seconds a failure counts for, and so how long a lockout lasts at most. */
    protected static function decay(): int
    {
        return max(1, (int) config('cipi-gui.throttle.lockout_seconds', 300));
    }
}
