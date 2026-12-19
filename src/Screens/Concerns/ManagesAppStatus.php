<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\CipiApiException;
use CipiGui\Support\PageCache;
use CipiGui\Screens\Attributes\Locked;

/**
 * App → Health: how the app is doing inside, beyond its HTTP check — the
 * scheduler's last run and how it ended, the processes Supervisor runs for it
 * (queue workers, Horizon, Reverb, Octane, its own server), the size of its
 * databases and of its Valkey, and what is wrong in its .env or its setup
 * (`cipi app status <app> --json`). Read-only, measured when the tab opens.
 */
trait ManagesAppStatus
{
    /** The report as the server gave it; null until read. */
    #[Locked]
    public ?array $appStatus = null;

    public bool $appStatusLoaded = false;

    /** Why nothing is shown: an older server, a token without the ability, the server's words. */
    #[Locked]
    public ?string $appStatusUnavailable = null;

    public function loadAppStatus(): void
    {
        $this->appStatusUnavailable = null;

        try {
            $data = $this->client()->appStatus($this->appName);
            foreach (['processes', 'databases', 'checks'] as $list) {
                $data[$list] = array_values(array_filter((array) ($data[$list] ?? []), 'is_array'));
            }
            $this->appStatus = $data;
        } catch (CipiApiException $e) {
            $this->appStatus = null;
            $this->appStatusUnavailable = match (true) {
                $e->getStatusCode() === 403 => 'The panel\'s token cannot read the status of an app: create a new one from Connections.',
                in_array($e->getStatusCode(), [404, 405, 501, 503], true) => 'The health of an app needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).',
                default => self::versionless(self::plainCliText($e->getMessage())),
            };
        } finally {
            $this->appStatusLoaded = true;
        }
    }

    /** [label, badge class] of the scheduler's state. */
    public function schedulerStateBadge(?string $state): array
    {
        return match ($state) {
            'ok' => ['Running on time', 'badge-green'],
            'late' => ['Late', 'badge-amber'],
            'failing' => ['Last run failed', 'badge-red'],
            'waiting' => ['No run yet', 'badge-neutral'],
            'off' => ['Off', 'badge-neutral'],
            default => ['Not for this app', 'badge-neutral'],
        };
    }

    /** Badge class of a process state as Supervisor says it. */
    public function processStateClass(?string $state): string
    {
        return match (strtoupper((string) $state)) {
            'RUNNING' => 'badge-green',
            'STARTING', 'STOPPING', 'BACKOFF' => 'badge-amber',
            'FATAL', 'EXITED', 'UNKNOWN' => 'badge-red',
            default => 'badge-neutral',
        };
    }

    public function statusBytes(mixed $bytes): string
    {
        return is_numeric($bytes) ? PageCache::bytes((float) $bytes) : '—';
    }

    /** "12 s ago", "4 min ago", "3 h ago" — from the age the server measured. */
    public function statusAge(mixed $seconds): string
    {
        if (! is_numeric($seconds)) {
            return '—';
        }
        $s = max(0, (int) $seconds);

        return match (true) {
            $s < 90 => $s.' s ago',
            $s < 5400 => round($s / 60).' min ago',
            $s < 172800 => round($s / 3600).' h ago',
            default => round($s / 86400).' days ago',
        };
    }
}
