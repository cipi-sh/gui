<div class="section-layout" data-integrations="{{ $category }}">
    @include('cipi-gui::partials.section-nav', $sectionNav)
    <div class="min-w-0">
        <x-cipi::page-header title="Integrations" subtitle="The providers around your servers, driven from here.">
            {{-- Connections is the entry of the sidebar this page is under: the servers are a click away, here and in the section column. --}}
            <x-slot:eyebrow><x-cipi::icon name="puzzle" class="h-3.5 w-3.5" /> <a href="{{ route('cipi-gui.servers') }}">Connections</a></x-slot:eyebrow>
        </x-cipi::page-header>

        @include('cipi-gui::partials.section-nav-drawer', $sectionNav)

        {{-- A group at a time is the same list, shorter: mounted again when the group changes. --}}
        @livewire('cipi-gui.connector-accounts', ['category' => $category], key('connectors-'.$category))
    </div>
</div>
