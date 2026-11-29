<?php

namespace CipiGui\Support;

/**
 * The WordPress object cache of an app (`cipi cache <app> object`, Cipi 5.20.0):
 * a Valkey of the app's own and Cipi's WP_REDIS_* lines in wp-config.php. The
 * values its form takes, checked as the server checks them, and how its state
 * reads.
 *
 * The page cache answers the visitors who are not signed in without PHP. The
 * object cache speeds up what it never answers — wp-admin, signed-in visitors,
 * carts and checkouts — by keeping in memory what WordPress would ask MariaDB
 * again at every request. WordPress uses it once the plugin Redis Object Cache
 * has installed its drop-in (Settings → Redis → Enable Object Cache).
 */
final class ObjectCache
{
    /** The memory of its Valkey: quick choices of the form. */
    public const MEMORY_CHOICES = ['32mb' => '32 MB', '64mb' => '64 MB', '128mb' => '128 MB', '256mb' => '256 MB', '512mb' => '512 MB', '1gb' => '1 GB'];

    public const PLUGIN_URL = 'https://wordpress.org/plugins/redis-cache/';

    /** "64m", "64MB", "1g" → "64mb", "1gb"; null when it is not a size from 16 MB to 8 GB. */
    public static function memoryNormalize(string $memory): ?string
    {
        if (preg_match('/^([1-9][0-9]{0,4})(m|mb|g|gb)$/i', trim($memory), $m) !== 1) {
            return null;
        }
        $unit = strtolower($m[2][0]);
        $mb = (int) $m[1] * ($unit === 'g' ? 1024 : 1);

        return $mb >= 16 && $mb <= 8192 ? $m[1].$unit.'b' : null;
    }

    public static function memoryMb(string $memory): int
    {
        $n = self::memoryNormalize($memory);

        return $n === null ? 0 : (int) $n * (str_ends_with($n, 'gb') ? 1024 : 1);
    }

    public static function memoryLabel(string $memory): string
    {
        $n = self::memoryNormalize($memory);

        return $n === null ? $memory : ((int) $n).' '.(str_ends_with($n, 'gb') ? 'GB' : 'MB');
    }

    /**
     * Where the app stands, for the badge and the next step:
     * ready · plugin (on, WordPress has no drop-in yet) · other-dropin ·
     * config (Cipi's lines are not in wp-config.php any more) · stopped ·
     * disabled (off, WP_REDIS_DISABLED while the drop-in is there) · off ·
     * not-wordpress · unsupported.
     *
     * @param  array<string, mixed>|null  $status
     */
    public static function state(?array $status): string
    {
        if ($status === null || ! ($status['supported'] ?? false)) {
            return 'unsupported';
        }
        if (! ($status['wordpress'] ?? false)) {
            return 'not-wordpress';
        }
        $config = (string) (($status['config']['state'] ?? null) ?: 'none');
        $dropin = (string) ($status['dropin'] ?? 'none');
        if (! ($status['enabled'] ?? false)) {
            return $config === 'disabled' ? 'disabled' : 'off';
        }

        return match (true) {
            ($status['instance'] ?? null) !== 'running' => 'stopped',
            $config !== 'on' => 'config',
            $dropin === 'redis-cache' => 'ready',
            $dropin === 'none' => 'plugin',
            default => 'other-dropin',
        };
    }

    /** [badge class, label] of a state. */
    public static function badge(string $state): array
    {
        return match ($state) {
            'ready' => ['badge-green', 'On — WordPress uses it'],
            'plugin' => ['badge-amber', 'On — one step in WordPress'],
            'other-dropin' => ['badge-amber', 'On — another drop-in'],
            'config' => ['badge-red', 'wp-config.php changed'],
            'stopped' => ['badge-red', 'Valkey stopped'],
            'disabled' => ['badge-gray', 'Off — drop-in still there'],
            'off' => ['badge-gray', 'Off'],
            default => ['badge-gray', 'Not available'],
        };
    }

    /** The share of reads found, for people: "94.7%", or "—" before any read. */
    public static function hitRatio(mixed $ratio): string
    {
        return is_numeric($ratio) ? rtrim(rtrim(number_format((float) $ratio, 1, '.', ''), '0'), '.').'%' : '—';
    }
}
