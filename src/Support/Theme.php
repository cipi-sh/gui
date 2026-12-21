<?php

namespace CipiGui\Support;

class Theme
{
    public const VERSION = '5.2.0';

    /**
     * The cipi/api release this panel is written against (minor). What a
     * server actually runs is its own to say: GET /api/status → system.api.
     */
    public const API = '1.52';

    /** The panel's name where a browser or an authenticator shows one: not the host app's APP_NAME ("Laravel" on a fresh install). */
    public const NAME = 'Cipi';

    public static function packageRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    /** The stylesheet of the pages, as built into dist/ (Vite's manifest names it). */
    public static function cssPath(): string
    {
        foreach (Assets::manifest() as $chunk) {
            if (($chunk['isEntry'] ?? false) && isset($chunk['css'][0])) {
                return Assets::dir().'/'.$chunk['css'][0];
            }
        }

        return Assets::dir().'/.vite/manifest.json';
    }

    public static function faviconPath(): string
    {
        return self::packageRoot().'/resources/assets/favicon.svg';
    }

    public static function css(): string
    {
        $path = self::cssPath();

        if (! is_readable($path)) {
            return '/* cipi-gui: stylesheet not found at '.$path.' */';
        }

        return (string) file_get_contents($path);
    }

    /** Changes when the built pages do (dist/): what was compiled from the old ones is cleared then. */
    public static function fingerprint(): string
    {
        $path = Assets::dir().'/.vite/manifest.json';

        return is_readable($path) ? (string) md5_file($path) : 'missing';
    }
}
