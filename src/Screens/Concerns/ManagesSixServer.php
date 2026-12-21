<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\CipiApiException;

/**
 * Cipi 6 on a server's page: the features of the server as a whole, each a
 * tab that reads its answers through {@see ManagesOps}, and the cards Cipi 6
 * added to tabs that were there before (the SSH port, real client addresses,
 * swap, point-in-time recovery, the slow query log, log forwarding).
 *
 * A server that does not know a feature says so in the tab; a card it does
 * not know is simply not drawn.
 */
trait ManagesSixServer
{
    use ManagesOps;

    /** Tab => slot => [operation, inputs]: the first read decides whether the tab is supported. */
    protected const SIX_SERVER_TABS = [
        'shield' => ['waf' => ['waf.status'], 'shields' => ['shield.list']],
        'scanner' => ['scanner' => ['secscan.list'], 'tools' => ['secscan.tools']],
        'encryption' => ['encryption' => ['encryption.status']],
        'traffic' => ['traffic' => ['traffic.list', ['range' => '24h']], 'timing' => ['traffic.timing']],
        'analytics' => ['analytics' => ['analytics.list'], 'geo' => ['analytics.geo']],
        'optimizer' => ['optimizer' => ['optimizer.list'], 'engine' => ['optimizer.engine']],
        'wordpress' => ['wordpress' => ['wp.list']],
        'balancers' => ['balancers' => ['balancer.list']],
        'docker' => ['docker' => ['docker.list'], 'presets' => ['docker.presets']],
        'mailer' => ['mailer' => ['mailer.status']],
        'storage' => ['storage' => ['storage.status']],
    ];

    /** Cards in tabs that were there before: tab => section => reads. Each is its own: one a server lacks hides that card only. */
    protected const SIX_SERVER_CARDS = [
        'ssh' => ['sshport' => ['sshport' => ['sshport.show']]],
        'firewall' => ['realip' => ['realip' => ['realip.sources']]],
        'services' => ['swap' => ['swap' => ['swap.show']], 'logforward' => ['logforward' => ['logforward.status']]],
        'engines' => ['pitr' => ['pitr' => ['pitr.status']], 'slowlog' => ['slowlog' => ['slowlog.status']]],
    ];

    /** The loader of a Cipi 6 tab, or of a tab's Cipi 6 cards; null for any other tab. */
    protected function sixServerLoader(string $tab): ?callable
    {
        if (isset(self::SIX_SERVER_TABS[$tab])) {
            return fn () => $this->opsSection($tab, self::SIX_SERVER_TABS[$tab]);
        }

        return null;
    }

    /** Read the Cipi 6 cards of a tab, after the tab's own answers. */
    protected function sixServerCards(string $tab): void
    {
        // Every card's reads asked at once: each card is its own, the waiting is not.
        $all = array_merge([], ...array_values(array_map('array_values', self::SIX_SERVER_CARDS[$tab] ?? [])));
        if (count($all) > 1) {
            $this->client()->prefetchOps($all);
        }
        foreach (self::SIX_SERVER_CARDS[$tab] ?? [] as $section => $reads) {
            $this->opsSection($section, $reads);
        }
    }

    /** The extra mail and storage lists, read when their service is installed. */
    protected function sixServerMore(string $tab): void
    {
        $more = match (true) {
            $tab === 'mailer' && ($this->six['mailer']['installed'] ?? false) => ['domains' => ['mailer.domains'], 'users' => ['mailer.users'], 'queue' => ['mailer.queue']],
            // Can this server deliver at all (before installing) is not read here: it asks the DNS and
            // tries port 25, seconds the section would wait for. The page asks it once the section shows.
            $tab === 'storage' && ($this->six['storage']['installed'] ?? false) => ['buckets' => ['storage.buckets'], 'keys' => ['storage.keys']],
            default => [],
        };
        if ($tab === 'storage' && ($this->six['storage']['installed'] ?? false)) {
            // The names of this server's apps, to link one to a bucket: names only.
            try {
                $this->six['appNames'] = array_values(array_filter(array_map(fn ($a) => is_array($a) ? ($a['app'] ?? $a['name'] ?? null) : null, $this->client()->listApps()), 'is_string'));
            } catch (CipiApiException) {
                $this->six['appNames'] = [];
            }
        }
        if (count($more) > 1) {
            // Asked at once; each read below then takes its own answer.
            $this->client()->prefetchOps(array_values($more));
        }
        foreach ($more as $slot => $read) {
            // Each its own: one that cannot be read leaves its card a note, never the tab.
            try {
                $this->opsRead([$slot => $read]);
            } catch (CipiApiException $e) {
                $this->sixErrors[$slot] = $this->friendlyApiError($e);
            }
        }
    }

    protected function opsReload(): void
    {
        $this->loaded = [];
        $this->loadTab($this->activeTab);
    }
}
