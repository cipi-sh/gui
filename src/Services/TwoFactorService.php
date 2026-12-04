<?php

namespace CipiGui\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use CipiGui\Support\Panel;
use CipiGui\Support\Theme;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorService
{
    /** Set at the SSO callback: the identity provider ran its own MFA (SsoController). */
    public const SSO_SESSION = 'cipi_gui_sso';

    /** Column of the users table: the time step of the last code taken (4.18.1). */
    public const LAST_STEP = 'two_factor_last_step';

    /** The secret being enrolled on the setup page, until the first code confirms it. */
    public const SETUP_SECRET = 'cipi_gui_2fa_setup_secret';

    public function __construct(
        protected Google2FA $google2fa = new Google2FA,
    ) {}

    /**
     * The account must set up 2FA before anything else (4.6.0): an admin
     * requires it for everyone (Team), the account has none, and this session
     * did not come through SSO — the identity provider runs its own MFA, and
     * the panel never asks for its code after SSO.
     */
    public static function setupRequired(?object $user, ?Session $session): bool
    {
        return Panel::enforceTwoFactor() && self::setupRequiredIfEnforced($user, $session);
    }

    /**
     * A second factor: the authenticator app's code, or a passkey (4.8.0) — it
     * is the device and the face, finger or PIN that unlocks it.
     */
    public static function hasSecondFactor(?object $user): bool
    {
        return $user !== null && ((bool) ($user->two_factor_enabled ?? false) || Passkeys::has($user));
    }

    /** The same question as if 2FA were required: no second factor on the account, and not an SSO session. */
    public static function setupRequiredIfEnforced(?object $user, ?Session $session): bool
    {
        if ($user === null || self::hasSecondFactor($user)) {
            return false;
        }

        return ! ($session !== null && $session->get(self::SSO_SESSION));
    }

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey();
    }

    public function getQrCodeUrl(Authenticatable $user, string $secret): string
    {
        // The name an authenticator files the code under. Not APP_NAME: a
        // fresh install has "Laravel" there. An APP_NAME somebody set (a
        // company's name for its panel) is kept, so a re-enrolment lands in
        // the same entry.
        $appName = trim((string) config('app.name', ''));
        $company = $appName === '' || $appName === 'Laravel' ? Theme::NAME : $appName;

        return $this->google2fa->getQRCodeUrl(
            $company,
            $user->email,
            $secret,
        );
    }

    /** The QR code of the otpauth:// URL, as inline SVG (Settings and the setup page). */
    public function qrCodeSvg(Authenticatable $user, string $secret): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd));

        return $writer->writeString($this->getQrCodeUrl($user, $secret));
    }

    public function verify(Authenticatable $user, string $code): bool
    {
        if (! $user->two_factor_secret) {
            return false;
        }

        try {
            $secret = Crypt::decryptString($user->two_factor_secret);
        } catch (\Throwable) {
            return false;
        }

        return $this->acceptCode($user, $secret, $code);
    }

    /**
     * A code is good once (4.18.1): the time step it belongs to is kept, and a
     * code of that step or an older one is refused — the same six digits,
     * seen over a shoulder or taken from a log, open nothing a second time.
     * An account whose users table has no column for it (the migration did not
     * run) keeps the old check.
     */
    protected function acceptCode(Authenticatable $user, string $secret, string $code): bool
    {
        if (! self::tracksUse($user)) {
            return (bool) $this->google2fa->verifyKey($secret, $code);
        }

        // Read from the table, not from the model in hand: a request that came a moment earlier moved it.
        $last = (int) $user->newQuery()->whereKey($user->getKey())->value(self::LAST_STEP);
        $step = $this->google2fa->verifyKeyNewer($secret, $code, $last);

        if ($step === false || $step === null) {
            return false;
        }

        $step = is_int($step) ? $step : $this->google2fa->getTimestamp();

        // Only one of two requests with the same code may move the step forward.
        return $user->newQuery()
            ->whereKey($user->getKey())
            ->where(fn ($q) => $q->whereNull(self::LAST_STEP)->orWhere(self::LAST_STEP, '<', $step))
            ->update([self::LAST_STEP => $step]) === 1;
    }

    protected static function tracksUse(Authenticatable $user): bool
    {
        return $user instanceof Model && Schema::hasColumn($user->getTable(), self::LAST_STEP);
    }

    /** Also moves 2FA to a new device: the secret is replaced once a code of the new one checks out. */
    public function enable(Authenticatable $user, string $secret, string $code): bool
    {
        $step = $this->google2fa->verifyKeyNewer($secret, $code, 0);

        if ($step === false || $step === null) {
            return false;
        }

        $attributes = [
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_enabled' => true,
            'two_factor_confirmed_at' => now(),
        ];

        // The code that confirmed the secret is spent: it cannot be the one that signs in.
        if (self::tracksUse($user)) {
            $attributes[self::LAST_STEP] = is_int($step) ? $step : $this->google2fa->getTimestamp();
        }

        $user->forceFill($attributes)->save();

        return true;
    }

    public function disable(Authenticatable $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_enabled' => false,
            'two_factor_confirmed_at' => null,
            ...(self::tracksUse($user) ? [self::LAST_STEP => null] : []),
        ])->save();
    }
}
