<?php

namespace CipiGui\Support;

use Illuminate\Support\HtmlString;

/**
 * The panel's pages are built once, when a release is made, into dist/ — the
 * package ships them, and a server needs no Node. This reads Vite's manifest
 * and says which files a page loads; {@see \CipiGui\Http\Controllers\AssetsController}
 * serves them.
 */
final class Assets
{
    private const ENTRY = 'resources/js/app.tsx';

    /** @var array<string, mixed>|null */
    private static ?array $manifest = null;

    public static function dir(): string
    {
        return Theme::packageRoot().'/dist';
    }

    /** @return array<string, mixed> */
    public static function manifest(): array
    {
        if (self::$manifest !== null) {
            return self::$manifest;
        }
        $path = self::dir().'/.vite/manifest.json';
        $decoded = is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;

        return self::$manifest = is_array($decoded) ? $decoded : [];
    }

    /** Changes when the built files do: a page open on older ones reloads itself. */
    public static function version(): string
    {
        $path = self::dir().'/.vite/manifest.json';

        return is_readable($path) ? substr((string) md5_file($path), 0, 12) : 'none';
    }

    public static function url(string $file): string
    {
        return route('cipi-gui.assets.dist', ['path' => $file], false);
    }

    /** The stylesheet and the script of the pages, as tags. */
    public static function tags(): HtmlString
    {
        $entry = self::manifest()[self::ENTRY] ?? null;
        if (! is_array($entry) || ! is_string($entry['file'] ?? null)) {
            return new HtmlString('<!-- cipi-gui: the pages are not built (dist/ is missing): npm ci && npm run build -->');
        }
        $tags = [];
        foreach ((array) ($entry['css'] ?? []) as $css) {
            $tags[] = '<link rel="stylesheet" href="'.e(self::url((string) $css)).'">';
        }
        $tags[] = '<script type="module" src="'.e(self::url($entry['file'])).'"></script>';

        return new HtmlString(implode("\n    ", $tags));
    }

    public static function flush(): void
    {
        self::$manifest = null;
    }
}
