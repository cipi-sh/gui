<?php

namespace CipiGui\Support;

/** The catalogue of `cipi marketplace` (API 1.67+ / Cipi 6.3.0+), as the pages read it. */
final class Marketplace
{
    /**
     * An entry as the page reads it: every field of its own type, whatever the server says.
     *
     * @param  array<string, mixed>  $app
     * @return array<string, mixed>|null
     */
    public static function entry(array $app): ?array
    {
        $text = fn (mixed $v): string => is_string($v) ? $v : '';
        $url = fn (mixed $v): string => is_string($v) && str_starts_with($v, 'https://') ? $v : '';
        $id = $text($app['id'] ?? null);
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/D', $id) !== 1) {
            return null;
        }
        $needs = [];
        foreach (is_array($app['needs'] ?? null) ? $app['needs'] : [] as $need) {
            if (is_array($need) && $text($need['name'] ?? null) !== '') {
                $needs[] = ['name' => $text($need['name']), 'why' => $text($need['why'] ?? null), 'installed' => ($need['installed'] ?? null) === true];
            }
        }

        return [
            'id' => $id,
            'name' => $text($app['name'] ?? null) ?: $id,
            'tagline' => $text($app['tagline'] ?? null),
            'about' => $text($app['about'] ?? null),
            'kind' => ($app['kind'] ?? null) === 'app' ? 'app' : 'files',
            'database' => in_array($app['database'] ?? null, ['any', 'mysql', 'none'], true) ? $app['database'] : 'none',
            'login' => in_array($app['login'] ?? null, ['email', 'user', 'password', 'key'], true) ? $app['login'] : 'none',
            'asks' => array_values(array_intersect(['admin_email', 'admin_user', 'imap_host', 'smtp_host'], is_array($app['asks'] ?? null) ? $app['asks'] : [])),
            'default_user' => $text($app['default_user'] ?? null),
            'needs' => $needs,
            'source' => $url($app['source'] ?? null),
            'site' => $url($app['site'] ?? null),
            'license' => $text($app['license'] ?? null),
        ];
    }
}
