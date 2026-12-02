<?php

namespace CipiGui\Support;

/**
 * The list of apps, with the previews of a branch under the app they are of
 * (`preview_of`, cipi/api 1.53+). On the server a preview is an app of its
 * own; in the list it is a row of the app whose branch it is, not one more app.
 *
 * A preview whose app is not in the list — the user may not see that app, or
 * the server no longer has it — stays a row of its own, and says whose it is.
 */
final class AppGroups
{
    /**
     * @param  list<array<string, mixed>>  $apps  normalized apps, each with `app`, `server_id` and `preview_of`
     * @return list<array{app: array<string, mixed>, previews: list<array<string, mixed>>}> the apps in the order given, each with its previews by branch
     */
    public static function of(array $apps): array
    {
        // Where each app goes: under the app it is a preview of, when that app is in the list.
        $under = [];
        foreach ($apps as $app) {
            $under[self::key($app, (string) ($app['app'] ?? ''))] = null;
        }
        foreach ($apps as $app) {
            $of = self::previewOf($app);
            if ($of !== null && $of !== ($app['app'] ?? null) && array_key_exists(self::key($app, $of), $under)) {
                $under[self::key($app, (string) ($app['app'] ?? ''))] = self::key($app, $of);
            }
        }

        // An app of its own: not a preview, a preview whose app is not here — or the preview
        // of a preview, which the server does not make: one level is all the list has.
        $own = [];
        foreach ($apps as $app) {
            $key = self::key($app, (string) ($app['app'] ?? ''));
            if ($under[$key] === null || $under[$under[$key]] !== null) {
                $own[$key] = ['app' => $app, 'previews' => []];
            }
        }
        foreach ($apps as $app) {
            $key = self::key($app, (string) ($app['app'] ?? ''));
            if (! isset($own[$key])) {
                $own[$under[$key]]['previews'][] = $app;
            }
        }

        foreach ($own as &$group) {
            usort($group['previews'], fn (array $a, array $b) => strnatcasecmp((string) ($a['branch'] ?? ''), (string) ($b['branch'] ?? ''))
                ?: strcmp((string) ($a['app'] ?? ''), (string) ($b['app'] ?? '')));
        }
        unset($group);

        return array_values($own);
    }

    /**
     * What a search leaves. An app that matches keeps its previews; previews
     * that match under an app that does not are shown under it all the same —
     * a preview is never without the app it is of.
     *
     * @param  list<array{app: array<string, mixed>, previews: list<array<string, mixed>>}>  $groups
     * @param  callable(array<string, mixed>): bool  $matches
     * @return list<array{app: array<string, mixed>, previews: list<array<string, mixed>>}>
     */
    public static function matching(array $groups, callable $matches): array
    {
        $kept = [];
        foreach ($groups as $group) {
            if ($matches($group['app'])) {
                $kept[] = $group;

                continue;
            }
            $previews = array_values(array_filter($group['previews'], $matches));
            if ($previews !== []) {
                $kept[] = ['app' => $group['app'], 'previews' => $previews];
            }
        }

        return $kept;
    }

    /**
     * The rows of the list, top to bottom: an app (`has_nested` when previews
     * follow it), then its previews — each marked `nested`, the last one of
     * an app `nested_last` too.
     *
     * @param  list<array{app: array<string, mixed>, previews: list<array<string, mixed>>}>  $groups
     * @return list<array<string, mixed>>
     */
    public static function rows(array $groups): array
    {
        $rows = [];
        foreach ($groups as $group) {
            $last = count($group['previews']) - 1;
            $rows[] = ['has_nested' => $last >= 0, 'nested' => false, 'nested_last' => false] + $group['app'];
            foreach ($group['previews'] as $index => $preview) {
                $rows[] = ['has_nested' => false, 'nested' => true, 'nested_last' => $index === $last] + $preview;
            }
        }

        return $rows;
    }

    /**
     * How many previews are under an app in these groups.
     *
     * @param  list<array{app: array<string, mixed>, previews: list<array<string, mixed>>}>  $groups
     */
    public static function previewCount(array $groups): int
    {
        return array_sum(array_map(fn (array $group) => count($group['previews']), $groups));
    }

    /** @param  array<string, mixed>  $app */
    private static function previewOf(array $app): ?string
    {
        $of = $app['preview_of'] ?? null;

        return is_string($of) && $of !== '' ? $of : null;
    }

    /** An app is found by its server and its name: two servers can each have a `shop`. */
    private static function key(array $app, string $name): string
    {
        return (int) ($app['server_id'] ?? 0).':'.$name;
    }
}
