<?php

namespace CipiGui\Support;

/**
 * The nginx page cache of an app (`cipi cache`, Cipi 5.17.0): the values its
 * form takes, checked as the server checks them, and how its numbers read.
 * From Cipi 5.20.0 it is kept on disk or in memory (a tmpfs of its own).
 *
 * The page cache is not OPcache. OPcache is on already on every Cipi server
 * and keeps PHP's compiled code in memory — PHP still runs at every request.
 * With the page cache nginx answers with the page itself, and PHP does not run.
 */
final class PageCache
{
    /** How long a page is kept: quick choices of the form (any value the rule accepts can be typed). */
    public const TTL_CHOICES = ['1m' => '1 minute', '5m' => '5 minutes', '10m' => '10 minutes', '30m' => '30 minutes', '1h' => '1 hour', '6h' => '6 hours', '1d' => '1 day', '7d' => '7 days'];

    public const SIZE_CHOICES = ['128m' => '128 MB', '256m' => '256 MB', '512m' => '512 MB', '1g' => '1 GB', '2g' => '2 GB', '5g' => '5 GB'];

    /** How many paths of its own an app may keep out of its cache. */
    public const EXCLUDE_MAX = 50;

    /** Cookies of its own an app may name: a request with one skips its cache. */
    public const COOKIES_MAX = 20;

    /** A cookie's name: letters, digits, _ and -, with a * at its end for a family. */
    public const COOKIE_PATTERN = '/^[A-Za-z0-9_-]{1,64}\*?$/';

    /**
     * The names written in the form — one per line, or separated by commas or
     * spaces — once each.
     *
     * @return list<string>
     */
    public static function cookiesParse(string $text): array
    {
        return array_values(array_unique(preg_split('/[\s,]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }

    /**
     * What is wrong with a list of cookies, or null.
     *
     * @param  list<string>  $names
     */
    public static function cookiesError(array $names): ?string
    {
        if (count($names) > self::COOKIES_MAX) {
            return 'Up to '.self::COOKIES_MAX.' cookies — one with a * covers a family: pll_*';
        }
        foreach ($names as $name) {
            if ($name === '*') {
                return '* is every cookie: name the one that changes the page — wmc_current_currency, pll_*';
            }
            if (preg_match(self::COOKIE_PATTERN, $name) !== 1) {
                return '"'.mb_substr($name, 0, 60).'" is not the name of a cookie: letters, digits, _ and -, with a * at its end for every name that starts so.';
            }
        }

        return null;
    }

    /**
     * The app's own cookies as the server gave them, each one a name.
     *
     * @param  array<string, mixed>|null  $cache
     * @return list<string>
     */
    public static function cookies(?array $cache): array
    {
        $names = array_values(array_filter((array) ($cache['cookies'] ?? []), 'is_string'));

        return array_values(array_filter($names, fn (string $n) => preg_match(self::COOKIE_PATTERN, $n) === 1));
    }

    /**
     * The paths written in the form — one per line, or separated by commas or
     * spaces (a path holds neither) — as the server keeps them: each with its
     * leading /, several * as one, once.
     *
     * @return list<string>
     */
    public static function excludeParse(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $path) {
            $path = (string) preg_replace('/\*{2,}/', '*', '/'.ltrim($path, '/'));
            if (! in_array($path, $out, true)) {
                $out[] = $path;
            }
        }

        return $out;
    }

    /**
     * What is wrong with a list of paths, or null: checked as the server
     * checks it — letters, digits, . _ ~ % - / and * for anything.
     *
     * @param  list<string>  $paths
     */
    public static function excludeError(array $paths): ?string
    {
        if (count($paths) > self::EXCLUDE_MAX) {
            return 'Up to '.self::EXCLUDE_MAX.' paths — one with a * covers many: /shop/*';
        }
        foreach ($paths as $path) {
            if ($path === '/*') {
                return '/* is every page: turn the cache off instead.';
            }
            if (preg_match('#^/[A-Za-z0-9._~%/*-]{0,127}$#', $path) !== 1) {
                return '"'.mb_substr($path, 0, 60).'" is not a path: letters, digits, . _ ~ % - / and * for anything — /cart*, /feed, /shop/*/reviews.';
            }
        }

        return null;
    }

    /**
     * The app's own paths as the server gave them, and nothing that is not one.
     *
     * @param  array<string, mixed>|null  $cache
     * @return list<string>
     */
    public static function excludes(?array $cache): array
    {
        $paths = array_values(array_filter((array) ($cache['exclude'] ?? []), 'is_string'));

        return array_values(array_filter($paths, fn (string $p) => preg_match('#^/[A-Za-z0-9._~%/*-]{0,127}$#', $p) === 1));
    }

    /** A number and s, m, h or d — one second to thirty days. */
    public static function ttlSeconds(string $ttl): ?int
    {
        if (preg_match('/^([1-9][0-9]{0,6})(s|m|h|d)$/', $ttl, $m) !== 1) {
            return null;
        }
        $seconds = (int) $m[1] * ['s' => 1, 'm' => 60, 'h' => 3600, 'd' => 86400][$m[2]];

        return $seconds >= 1 && $seconds <= 2592000 ? $seconds : null;
    }

    public static function ttlValid(string $ttl): bool
    {
        return self::ttlSeconds($ttl) !== null;
    }

    /** Megabytes or gigabytes, 16m to 100g. */
    public static function sizeValid(string $size): bool
    {
        if (preg_match('/^([1-9][0-9]{0,5})(m|g)$/', $size, $m) !== 1) {
            return false;
        }
        $mb = (int) $m[1] * ($m[2] === 'g' ? 1024 : 1);

        return $mb >= 16 && $mb <= 102400;
    }

    /** "10m" → "10 minutes", "1h" → "1 hour". */
    public static function ttlLabel(string $ttl): string
    {
        if (preg_match('/^([1-9][0-9]{0,6})(s|m|h|d)$/', $ttl, $m) !== 1) {
            return $ttl;
        }
        $unit = ['s' => 'second', 'm' => 'minute', 'h' => 'hour', 'd' => 'day'][$m[2]];

        return $m[1].' '.$unit.((int) $m[1] === 1 ? '' : 's');
    }

    /** "256m" → "256 MB", "2g" → "2 GB". */
    /** Where the pages are kept (Cipi 5.20.0): the disk, or a tmpfs of the app's own. */
    public const STORAGES = ['disk' => 'On disk', 'memory' => 'In memory'];

    /** Megabytes of a size as the page cache writes it ("256m", "2g"); 0 when it is not one. */
    public static function sizeMb(string $size): int
    {
        return preg_match('/^([1-9][0-9]{0,5})(m|g)$/', $size, $m) === 1 ? (int) $m[1] * ($m[2] === 'g' ? 1024 : 1) : 0;
    }

    /**
     * The tmpfs a cache of this size gets in memory, as the server counts it:
     * the size and a quarter more, 32 MB at least — room for what nginx writes
     * before its cache manager deletes the oldest pages.
     */
    public static function tmpfsMb(string $size): int
    {
        $mb = self::sizeMb($size);

        return $mb === 0 ? 0 : $mb + max(intdiv($mb, 4), 32);
    }

    public static function storageValid(string $storage): bool
    {
        return array_key_exists($storage, self::STORAGES);
    }

    public static function sizeLabel(string $size): string
    {
        return preg_match('/^([1-9][0-9]{0,5})(m|g)$/', $size, $m) === 1 ? $m[1].' '.($m[2] === 'g' ? 'GB' : 'MB') : $size;
    }

    public static function bytes(int|float $bytes): string
    {
        return match (true) {
            $bytes >= 1073741824 => number_format($bytes / 1073741824, 1).' GB',
            $bytes >= 1048576 => number_format($bytes / 1048576, 1).' MB',
            $bytes >= 1024 => number_format($bytes / 1024).' KB',
            default => ((int) $bytes).' B',
        };
    }

    /**
     * What a custom deploy recipe or a script runs, as the app's user, to
     * empty the cache: the server's own words when it gives them.
     *
     * @param  array<string, mixed>|null  $cache
     */
    /** Pages to purge at once, as the server takes them. */
    public const PURGE_MAX = 500;

    public const WP_PLUGIN_REPO = 'https://github.com/cipi-sh/cache-wp';

    public const WP_PLUGIN_ZIP = 'https://github.com/cipi-sh/cache-wp/releases/latest/download/cipi-cache.zip';

    public const PHP_PACKAGE_REPO = 'https://github.com/cipi-sh/cache-php';

    /**
     * The pages written in the form — one per line, or separated by spaces
     * or commas — as the server takes them: a path (/blog/post/), a prefix
     * (/blog/*), a URL of the app. A query string or a fragment goes. Once each.
     *
     * @return list<string>
     */
    public static function purgeParse(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $page) {
            $prefix = str_ends_with($page, '*');
            $page = (string) preg_replace('/[?#].*$/s', '', rtrim($page, '*'));
            if (! preg_match('#^https?://#i', $page) && ! str_starts_with($page, '/')) {
                $page = '/'.$page;
            }
            $page .= $prefix ? '*' : '';
            if (! in_array($page, $out, true)) {
                $out[] = $page;
            }
        }

        return $out;
    }

    /** @param  list<string>  $pages */
    public static function purgeError(array $pages): ?string
    {
        if ($pages === []) {
            return 'Write at least one page: /blog/hello-world/, or /blog/* for every page under it.';
        }
        if (count($pages) > self::PURGE_MAX) {
            return 'Up to '.self::PURGE_MAX.' pages at once — one with a * covers many: /blog/*';
        }
        foreach ($pages as $page) {
            if (preg_match('#^(https?://[A-Za-z0-9.-]{1,253}(:[0-9]{1,5})?)?/[A-Za-z0-9._~%:@!,;=+/-]{0,2047}\*?$#', $page) !== 1) {
                return '"'.mb_substr($page, 0, 60).'" is not a page: a path (/blog/post/), every page under one (/blog/*), or a URL of this app — a * at the end only.';
            }
        }

        return null;
    }

    public static function clearCommand(?array $cache, string $app): string
    {
        $command = $cache['clear_command'] ?? null;

        return is_string($command) && preg_match('#^sudo /usr/local/bin/cipi-cache-clear [a-z][a-z0-9]{2,31}$#', $command) === 1
            ? $command
            : 'sudo /usr/local/bin/cipi-cache-clear '.$app;
    }
}
