<?php

namespace CipiGui\Support;

use CipiGui\Infrastructure\Connectors;
use CipiGui\Models\CipiConnectorAccount;
use CipiGui\Models\CipiServer;

/**
 * The section column of what the panel is connected to (partials/section-nav):
 * the servers, and the integrations — every one of them, and group by group.
 * The Connections page and the Integrations page show the same column, so
 * going from one to the other is one click; an entry is a link to its page.
 * The sidebar has one entry for both, Connections, which opens the servers:
 * the integrations are reached from this column.
 */
final class ConnectionsNav
{
    /** The key of the Connections page in the column. */
    public const SERVERS = 'servers';

    /** The key of the whole catalogue in the column, and the value of `?category=` that is no filter. */
    public const ALL = 'all';

    /**
     * What partials/section-nav takes.
     *
     * @param  string  $active  SERVERS, ALL, or a key of Connectors::CATEGORIES
     * @return array<string, mixed>
     */
    public static function for(string $active): array
    {
        $groups = Connectors::grouped();
        $connected = self::connectedKeys();

        $categories = [];
        $counts = [self::SERVERS => self::serverCount(), self::ALL => count($connected)];
        $links = [self::SERVERS => route('cipi-gui.servers'), self::ALL => route('cipi-gui.integrations')];
        foreach ($groups as $category => $entries) {
            $categories[$category] = Connectors::CATEGORIES[$category] ?? $category;
            $counts[$category] = count(array_filter($entries, fn (array $entry) => in_array($entry['connector']->key(), $connected, true)));
            $links[$category] = route('cipi-gui.integrations', ['category' => $category]);
        }

        return [
            'sections' => [
                'Connections' => [self::SERVERS => 'Servers'],
                'Integrations' => [self::ALL => 'All integrations'] + $categories,
            ],
            'activeTab' => $active,
            'counts' => $counts,
            'links' => $links,
            'backHref' => route('cipi-gui.dashboard'),
            'backLabel' => 'Dashboard',
            'ariaLabel' => 'Connections',
        ];
    }

    /** @return list<string> the connectors that have an account */
    private static function connectedKeys(): array
    {
        try {
            return CipiConnectorAccount::query()->distinct()->pluck('connector')->all();
        } catch (\Throwable) {
            // Before the migration ran (a panel just updated): no account yet.
            return [];
        }
    }

    private static function serverCount(): int
    {
        try {
            return CipiServer::query()->count();
        } catch (\Throwable) {
            return 0;
        }
    }
}
