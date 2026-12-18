<?php

namespace CipiGui\Screens;

use Cipi\Connectors\Connectors;
use CipiGui\Services\Access;
use CipiGui\Support\ConnectionsNav;
use Illuminate\Support\Facades\Auth;
use CipiGui\Screens\Attributes\Url;

/**
 * Integrations (admins): every provider the panel can drive — clouds and
 * servers, domains and DNS, object storage, email, monitoring, security — in
 * one place, under Connections in the sidebar. It was a card of Settings; the
 * accounts are still kept by ConnectorAccounts, which this page shows whole or
 * one group at a time (`?category=`). An integration with an account has an
 * entry of its own in the sidebar, and its page (Infrastructure).
 */
class Integrations extends Screen
{
    /** all, or a key of Connectors::CATEGORIES. */
    #[Url(as: 'category', except: ConnectionsNav::ALL)]
    public string $category = ConnectionsNav::ALL;

    public function mount(): void
    {
        abort_unless(Access::isAdmin(Auth::user()), 403);

        $this->category = $this->known($this->category);
    }

    /** A role taken away closes the page at the next click. */
    public function hydrate(): void
    {
        abort_unless(Access::isAdmin(Auth::user()), 403);
    }

    private function known(string $category): string
    {
        return isset(Connectors::grouped()[$category]) ? $category : ConnectionsNav::ALL;
    }

    public function render(): ScreenView
    {
        $category = $this->known($this->category);
        $label = $category === ConnectionsNav::ALL ? null : (Connectors::CATEGORIES[$category] ?? $category);

        // A group at a time is the same list, shorter: mounted again when the group changes.
        $this->child('connector-accounts', ['category' => $category]);

        return $this->view('integrations', [
            'category' => $category,
            'categoryLabel' => $label,
            'sectionNav' => ConnectionsNav::for($category),
            'urls' => ['servers' => route('cipi-gui.servers')],
        ])->title($label !== null ? 'Integrations · '.$label : 'Integrations');
    }
}
