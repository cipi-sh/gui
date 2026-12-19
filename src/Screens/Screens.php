<?php

namespace CipiGui\Screens;

/**
 * The screens of the panel, by name. A name the page sends that is not here
 * is not a screen: no class is ever made from what the browser says.
 */
final class Screens
{
    /** @var array<string, class-string<Screen>> */
    public const MAP = [
        'dashboard' => Dashboard::class,
        'servers' => Servers::class,
        'server-manage' => ServerManage::class,
        'apps' => Apps::class,
        'app-detail' => AppDetail::class,
        'databases' => Databases::class,
        'log-viewer' => LogViewer::class,
        'metrics' => Metrics::class,
        'notifications' => Notifications::class,
        'firewall' => Firewall::class,
        'settings' => Settings::class,
        'team' => Team::class,
        'infrastructure' => Infrastructure::class,
        'connector-accounts' => ConnectorAccounts::class,
        'integrations' => Integrations::class,
        'passkey-list' => PasskeyList::class,
        'header' => Header::class,
        'nav' => Nav::class,
    ];

    /** Opened, and acted on, by admins of the panel only — what the cipi-gui.admin middleware guards for their pages. */
    public const ADMIN = ['servers', 'team', 'integrations', 'infrastructure', 'connector-accounts'];

    /** @return class-string<Screen> */
    public static function classOf(string $name): string
    {
        return self::MAP[$name] ?? throw ScreenException::unknown($name);
    }

    public static function adminOnly(string $name): bool
    {
        return in_array($name, self::ADMIN, true);
    }

    public static function nameOf(string $class): string
    {
        $name = array_search($class, self::MAP, true);

        return is_string($name) ? $name : throw ScreenException::unknown($class);
    }
}
