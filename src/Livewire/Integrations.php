<?php

namespace CipiGui\Livewire;

use CipiGui\Infrastructure\Connectors;
use CipiGui\Services\Access;
use CipiGui\Support\ConnectionsNav;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Integrations (admins): every provider the panel can drive — clouds and
 * servers, domains and DNS, object storage, email, monitoring, security — in
 * one place, under Connections in the sidebar. It was a card of Settings; the
 * accounts are still kept by ConnectorAccounts, which this page shows whole or
 * one group at a time (`?category=`). An integration with an account has an
 * entry of its own in the sidebar, and its page (Infrastructure).
 */
#[Layout('cipi-gui::layouts.app')]
class Integrations extends Component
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

    public function render()
    {
        $category = $this->known($this->category);
        $label = $category === ConnectionsNav::ALL ? null : (Connectors::CATEGORIES[$category] ?? $category);

        return view('cipi-gui::livewire.integrations', [
            'category' => $category,
            'categoryLabel' => $label,
            'sectionNav' => ConnectionsNav::for($category),
        ])->title($label !== null ? 'Integrations · '.$label : 'Integrations');
    }
}
