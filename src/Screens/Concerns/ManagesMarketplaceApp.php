<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Screens\Attributes\Locked;
use CipiGui\Services\CipiApiException;
use CipiGui\Support\Marketplace;

/**
 * App → Overview, for an app installed from the marketplace (API 1.67+ / Cipi
 * 6.3.0+): which application it is. A new password for its administrator and
 * its update are operations of {@see \CipiGui\Support\Ops}.
 */
trait ManagesMarketplaceApp
{
    /** Its entry in the server's catalogue; null until it is read, and where it cannot be. */
    #[Locked]
    public ?array $marketApp = null;

    #[Locked]
    public bool $marketAppLoaded = false;

    public function loadMarketApp(): void
    {
        $id = $this->app['marketplace']['id'] ?? null;
        $this->marketApp = null;
        $this->marketAppLoaded = true;
        if (! is_string($id) || ! $this->allowed('view')) {
            return;
        }

        try {
            $answer = $this->client()->op('marketplace.show', ['id' => $id]);
            $entry = $answer['data']['apps'][0] ?? null;
            $this->marketApp = is_array($entry) ? Marketplace::entry($entry) : null;
        } catch (CipiApiException) {
            // What the app says of itself is enough: the entry's id and its administrator.
        }
    }
}
