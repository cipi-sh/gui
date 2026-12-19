<?php

namespace CipiGui\Screens;

use CipiGui\Services\Access;
use CipiGui\Services\OidcClient;
use CipiGui\Services\TwoFactorService;
use CipiGui\Support\Clock;
use CipiGui\Support\Lang;
use CipiGui\Support\Panel;
use CipiGui\Support\Theme;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use DateTimeZone;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use CipiGui\Screens\Attributes\Locked;
use CipiGui\Screens\Attributes\Title;
use Illuminate\Support\Facades\Schema;

#[Title('Settings')]
class Settings extends Screen
{
    public string $name = '';

    public string $email = '';

    /** IANA zone every time in the panel is shown in for this account; UTC until chosen. */
    public string $timezone = Clock::DEFAULT;

    /** The language the panel speaks to this account; '' follows the browser. */
    public string $locale = '';

    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPasswordConfirmation = '';

    // What the server decided: the page shows these, it does not write them.
    #[Locked]
    public bool $twoFactorEnabled = false;

    #[Locked]
    public ?string $setupSecret = null;

    #[Locked]
    public ?string $qrCodeSvg = null;

    public string $verificationCode = '';

    public string $disablePassword = '';

    // Panel (admins): fleet view and how a server is picked
    public bool $fleetView = true;

    public string $serverNav = 'sidebar';

    public function mount(): void
    {
        $user = Auth::user();
        $this->name = (string) ($user->name ?? '');
        $this->email = (string) ($user->email ?? '');
        $this->timezone = Clock::timezone($user);
        $this->locale = Lang::has($user->locale ?? null) ? (string) $user->locale : '';
        $this->twoFactorEnabled = (bool) ($user->two_factor_enabled ?? false);
        $this->fleetView = Panel::fleetView();
        $this->serverNav = Panel::serverNav();
    }

    /** Settings → Panel: saved for everyone, then the page reloads so the navigation follows. */
    public function savePanel(): void
    {
        if (! Access::isAdmin(Auth::user())) {
            $this->dispatch('notify', type: 'error', message: 'Only admins can change the panel settings.');

            return;
        }

        $this->validate(['serverNav' => ['required', 'in:sidebar,picker']]);

        Panel::set(Panel::FLEET_VIEW, $this->fleetView ? '1' : '0');
        Panel::set(Panel::SERVER_NAV, $this->serverNav);

        session()->flash('cipi_gui_flash', ['type' => 'success', 'message' => 'Panel settings saved.']);
        $this->redirect(route('cipi-gui.settings'));
    }

    public function saveProfile(): void
    {
        $user = Auth::user();

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique($user->getTable(), 'email')->ignore($user->getKey())],
            'timezone' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'locale' => ['nullable', 'string', Rule::in(array_keys(Lang::LOCALES))],
        ], [
            'timezone.in' => 'Pick a time zone from the list.',
            'locale.in' => 'Pick a language from the list.',
        ]);

        $fill = ['name' => $this->name, 'email' => $this->email, 'timezone' => $this->timezone];
        $speaks = self::hasLocaleColumn($user);
        $before = [Clock::timezone($user), Lang::has($user->locale ?? null) ? (string) $user->locale : ''];
        if ($speaks) {
            $fill['locale'] = $this->locale !== '' ? $this->locale : null;
        }
        $user->forceFill($fill)->save();

        // The language and the zone are in every page — its texts, its times: the page is read again with the new ones.
        if ($before !== [$this->timezone, $speaks ? $this->locale : $before[1]]) {
            session()->flash('cipi_gui_flash', ['type' => 'success', 'message' => 'Profile saved.']);
            $this->redirect(route('cipi-gui.settings'));

            return;
        }

        $this->dispatch('notify', type: 'success', message: 'Profile saved.');
        $this->dispatch('profile-changed'); // the header shows the name
    }

    /** A panel updated before its migration ran has no column yet: the choice is not offered, nothing breaks. */
    private static function hasLocaleColumn(object $user): bool
    {
        static $has = null;

        try {
            return $has ??= Schema::hasColumn($user->getTable(), 'locale');
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array<string, list<string>> zones grouped by region, for the profile's select */
    public function zones(): array
    {
        return Clock::zones();
    }

    public function changePassword(): void
    {
        $this->validate([
            'currentPassword' => ['required', 'string'],
            // Same policy as the `cipi gui` installer: 12+ chars, mixed case, digit, symbol.
            'newPassword' => ['required', 'string', 'different:currentPassword', Password::min(12)->mixedCase()->numbers()->symbols()],
            'newPasswordConfirmation' => ['required', 'same:newPassword'],
        ], [
            'newPasswordConfirmation.same' => 'The passwords do not match.',
            'newPassword.different' => 'Choose a password you have not used here.',
        ]);

        $user = Auth::user();

        if (! Hash::check($this->currentPassword, $user->getAuthPassword())) {
            $this->addError('currentPassword', 'The current password is not correct.');

            return;
        }

        $user->forceFill(['password' => Hash::make($this->newPassword)])->save();
        Auth::logoutOtherDevices($this->newPassword);

        $this->reset(['currentPassword', 'newPassword', 'newPasswordConfirmation']);
        $this->dispatch('notify', type: 'success', message: 'Password changed. Other sessions were signed out.');
    }

    /** Turn 2FA on — or, when it is on, move it to a new device: the old one keeps working until a code of the new one checks out. */
    public function startTwoFactorSetup(TwoFactorService $twoFactor): void
    {
        $user = Auth::user();
        $this->setupSecret = $twoFactor->generateSecret();
        $this->qrCodeSvg = $twoFactor->qrCodeSvg($user, $this->setupSecret);
    }

    public function confirmTwoFactor(TwoFactorService $twoFactor): void
    {
        $this->validate(['verificationCode' => ['required', 'digits:6']]);

        if (! $this->setupSecret) {
            $this->addError('verificationCode', 'Start the setup again.');

            return;
        }

        if (! $twoFactor->enable(Auth::user(), $this->setupSecret, $this->verificationCode)) {
            $this->addError('verificationCode', 'That code is not valid. Check the time on your phone and try again.');

            return;
        }

        session()->put('cipi_gui_2fa_verified', true);
        $moved = $this->twoFactorEnabled;
        $this->twoFactorEnabled = true;
        $this->reset(['setupSecret', 'qrCodeSvg', 'verificationCode']);
        $this->dispatch('notify', type: 'success', message: $moved ? 'Two-factor authentication moved to the new device.' : 'Two-factor authentication is on.');
    }

    public function disableTwoFactor(TwoFactorService $twoFactor): void
    {
        $this->validate(['disablePassword' => ['required', 'string']]);

        // Required for every account (Team, 4.6.0): it is moved, not turned off — unless a passkey stays as the second factor.
        if (Panel::enforceTwoFactor() && ! \CipiGui\Services\Passkeys::has(Auth::user())) {
            $this->addError('disablePassword', 'An admin requires two-factor authentication on this panel: it cannot be turned off. Move it to a new device, or add a passkey first.');
            $this->disablePassword = '';

            return;
        }

        $user = Auth::user();

        if (! Hash::check($this->disablePassword, $user->getAuthPassword())) {
            $this->addError('disablePassword', 'Incorrect password.');
            $this->disablePassword = '';

            return;
        }

        $twoFactor->disable($user);
        session()->forget('cipi_gui_2fa_verified');
        $this->twoFactorEnabled = false;
        $this->disablePassword = '';
        $this->dispatch('notify', type: 'success', message: 'Two-factor authentication is off.');
    }

    public function cancelSetup(): void
    {
        $this->reset(['setupSecret', 'qrCodeSvg', 'verificationCode']);
    }

    /** Settings → Panel → Single sign-on, read-only: the panel's .env is written by `cipi gui sso` on the server. */
    private function sso(): array
    {
        return [
            'enabled' => OidcClient::configured(),
            'label' => OidcClient::label(),
            'host' => OidcClient::issuerHost(),
            'only' => OidcClient::only(),
            'domains' => OidcClient::domains(),
            'redirect' => OidcClient::redirectUri(),
        ];
    }

    public function render(): ScreenView
    {
        $user = Auth::user();
        $zones = [];
        foreach ($this->zones() as $region => $list) {
            $zones[] = ['region' => (string) $region, 'zones' => array_values($list)];
        }
        $versions = [
            'cipi/gui' => Theme::VERSION,
            'Laravel' => app()->version(),
            'PHP' => PHP_VERSION,
        ];
        $rows = [];
        foreach ($versions as $label => $version) {
            $rows[] = ['label' => $label, 'version' => (string) $version];
        }
        // What "the browser's language" is for this browser, said in the list.
        $browser = Lang::resolve(null, request()->header('Accept-Language'));

        $this->child('passkey-list');

        return $this->view('settings', [
            'isAdmin' => Access::isAdmin($user),
            'role' => Access::role($user),
            'twoFactorRequired' => Panel::enforceTwoFactor(),
            // How single sign-on is set up, for the card only admins have.
            'sso' => Access::isAdmin($user) ? $this->sso() : null,
            'versions' => $rows,
            'zones' => $zones,
            'locales' => Lang::options(),
            'canChooseLocale' => self::hasLocaleColumn($user),
            'browserLocale' => Lang::LOCALES[$browser] ?? Lang::LOCALES[Lang::DEFAULT],
            // The QR code as a picture: the page shows it, it does not read its markup.
            'qr' => $this->qrCodeSvg ? 'data:image/svg+xml;base64,'.base64_encode($this->qrCodeSvg) : null,
            // The panel's own pages, for the card only admins have.
            'urls' => Access::isAdmin($user) ? [
                'team' => route('cipi-gui.team'),
                'integrations' => route('cipi-gui.integrations'),
            ] : [],
        ]);
    }
}
