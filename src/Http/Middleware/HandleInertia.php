<?php

namespace CipiGui\Http\Middleware;

use CipiGui\Screens\ScreenRunner;
use CipiGui\Services\Access;
use CipiGui\Services\TwoFactorService;
use CipiGui\Support\Assets;
use CipiGui\Support\Clock;
use CipiGui\Support\Lang;
use CipiGui\Support\Panel;
use CipiGui\Support\Theme;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * What every page of the panel is given: who is signed in, the language and
 * its texts, the panel's own settings, a message to show once — and, for the
 * pages behind the sign-in, what mounts the two parts of the layout that are
 * screens of their own (the navigation, the header).
 */
class HandleInertia extends Middleware
{
    protected $rootView = 'cipi-gui::app';

    public function version(Request $request): ?string
    {
        return Assets::version();
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();
        $locale = app()->getLocale();
        $session = $request->hasSession() ? $request->session() : null;
        // The layout's screens are for a session that is through: signed in, and past the second step.
        $through = $user !== null && $session !== null
            && ! $request->routeIs('cipi-gui.2fa*')
            && ($session->get('cipi_gui_2fa_verified') || $session->get(TwoFactorService::SSO_SESSION) || ! TwoFactorService::hasSecondFactor($user))
            && ! TwoFactorService::setupRequired($user, $session);

        return array_merge(parent::share($request), [
            'panel' => [
                'name' => Theme::NAME,
                'version' => Theme::VERSION,
                'prefix' => trim((string) config('cipi-gui.route_prefix', ''), '/'),
                'serverNav' => Panel::serverNav(),
                'fleetView' => Panel::fleetView(),
            ],
            'auth' => $user === null ? null : [
                'id' => $user->getAuthIdentifier(),
                'name' => (string) ($user->name ?? ''),
                'email' => (string) ($user->email ?? ''),
                'admin' => Access::isAdmin($user),
                'timezone' => Clock::timezone($user),
            ],
            'locale' => $locale,
            'locales' => Lang::options(),
            // English is the pages' own text: only another language sends its file.
            'messages' => (object) Lang::messages($locale),
            'layout' => $through ? fn () => [
                'nav' => ScreenRunner::mountToken('nav'),
                'navMobile' => ScreenRunner::mountToken('nav', ['mobile' => true]),
                'header' => ScreenRunner::mountToken('header'),
            ] : null,
            'flash' => fn () => $session?->pull('cipi_gui_flash'),
            'urls' => [
                'screen' => route('cipi-gui.screen.act', [], false),
                'mount' => route('cipi-gui.screen.mount', [], false),
                'logout' => route('cipi-gui.logout', [], false),
                'switchServer' => route('cipi-gui.servers.switch', [], false),
                'favicon' => route('cipi-gui.assets.favicon', [], false),
            ],
        ]);
    }
}
