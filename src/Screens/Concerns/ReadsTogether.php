<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\CipiApiClient;
use Illuminate\Support\Facades\Cache;

/**
 * A section of a page reads several answers of the server, each a
 * `sudo cipi …` there, one after the other: the section waited for their sum.
 * Here the reads a section made are kept (paths only, never an answer), and
 * the next time the section opens they are asked at once — it waits for the
 * slowest of them. What it reads differently this time is kept for the next.
 *
 * A read kept that the section no longer makes costs one answer nobody takes:
 * nothing reads it. A change is never asked ahead: only GETs are kept.
 */
trait ReadsTogether
{
    /** What identifies this page's sections: the server, and on an app's page the app. */
    abstract protected function readsScope(): string;

    /**
     * @param  list<array{0: string, 1?: array<string, mixed>, 2?: ?int}>  $ahead  reads to ask at once the first time too
     */
    protected function readTogether(string $section, callable $load, array $ahead = []): void
    {
        $key = 'cipi-gui:reads:'.sha1(static::class.'|'.$this->readsScope().'|'.$section);
        try {
            $known = Cache::get($key);
        } catch (\Throwable) {
            $known = null;
        }

        CipiApiClient::held(function () use ($key, $known, $load, $ahead) {
            $asked = array_merge($ahead, is_array($known) ? $known : []);
            if (count($asked) > 1) {
                try {
                    $this->client()->prefetch($asked);
                } catch (\Throwable) {
                    // Asked one by one, as before.
                }
            }
            $made = CipiApiClient::recorded($load);
            if ($made !== $known) {
                try {
                    Cache::put($key, array_slice($made, 0, 16), now()->addDays(30));
                } catch (\Throwable) {
                    // Nothing kept: the next time is as this one.
                }
            }
        });
    }
}
