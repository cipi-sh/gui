<?php

namespace CipiGui\Http\Controllers;

use CipiGui\Support\Assets;
use CipiGui\Support\Theme;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AssetsController
{
    public function favicon(): BinaryFileResponse|Response
    {
        $path = Theme::faviconPath();

        if (! is_readable($path)) {
            abort(404);
        }

        return response()->file($path, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * A built file of the pages (dist/, made by Vite): scripts, styles, fonts.
     * Its name carries a hash of its content, so it is kept for a year. Only
     * what Vite put in dist/assets is served — a path that leaves it is not.
     */
    public function dist(string $path): BinaryFileResponse|Response
    {
        if (! preg_match('#^assets/[A-Za-z0-9._-]+$#', $path) || str_contains($path, '..')) {
            abort(404);
        }
        $file = Assets::dir().'/'.$path;
        if (! is_file($file) || ! is_readable($file)) {
            abort(404);
        }
        $type = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'js', 'mjs' => 'text/javascript; charset=utf-8',
            'css' => 'text/css; charset=utf-8',
            'woff2' => 'font/woff2',
            'woff' => 'font/woff',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'json', 'map' => 'application/json',
            default => 'application/octet-stream',
        };

        return response()->file($file, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
