<?php

namespace CipiGui\Screens\Testing;

/**
 * The source a screen is drawn by, for {@see TestableScreen::assertPageSays()}:
 * its page in resources/js/pages — or, for a screen mounted inside another
 * one, the component that draws it — with the layout it is drawn in, and
 * every file of the panel these import, read once per test run.
 */
final class PageSource
{
    /** Screens with no page of their own, and the file that draws each. */
    private const MOUNTED = [
        'log-viewer' => 'components/log-viewer.tsx',
        'metrics' => 'components/metrics.tsx',
        'notifications' => 'sections/server/notifications.tsx',
        'firewall' => 'sections/server/firewall.tsx',
        'connector-accounts' => 'pages/integrations.tsx',
        'passkey-list' => 'pages/settings.tsx',
        'header' => 'layouts/app-layout.tsx',
        'nav' => 'layouts/app-layout.tsx',
    ];

    /** @var array<string, string> */
    private static array $read = [];

    public static function of(string $page): string
    {
        if (isset(self::$read[$page])) {
            return self::$read[$page];
        }
        $root = self::root();
        $entry = self::MOUNTED[$page] ?? "pages/{$page}.tsx";
        if (! is_file($root.'/'.$entry)) {
            throw new \InvalidArgumentException("No page draws the screen {$page}: resources/js/{$entry} is missing.");
        }

        // Every page is drawn inside the panel's layout (app.tsx wraps it): its texts — the job overlay's, the
        // header's — are the page's too.
        $layout = str_starts_with($entry, 'pages/auth/') ? 'layouts/auth-layout.tsx' : 'layouts/app-layout.tsx';
        $seen = [];
        $todo = [$root.'/'.$entry, $root.'/'.$layout, $root.'/app.tsx'];
        while ($todo !== []) {
            $file = array_pop($todo);
            if (isset($seen[$file])) {
                continue;
            }
            $seen[$file] = (string) file_get_contents($file);
            preg_match_all('~(?:from|import)\s+[\'"]((?:@/|\.{1,2}/)[^\'"]+)[\'"]~', $seen[$file], $m);
            foreach ($m[1] as $spec) {
                $base = str_starts_with($spec, '@/') ? $root.'/'.substr($spec, 2) : dirname($file).'/'.$spec;
                foreach (['', '.tsx', '.ts', '/index.tsx', '/index.ts'] as $ext) {
                    $path = realpath($base.$ext);
                    if ($path !== false && is_file($path)) {
                        $todo[] = $path;
                        break;
                    }
                }
            }
        }

        return self::$read[$page] = implode("\n", $seen);
    }

    private static function root(): string
    {
        return (string) realpath(__DIR__.'/../../../resources/js');
    }
}
