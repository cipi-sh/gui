<div class="section-layout" data-integrations="{{ $category }}">
    @include('cipi-gui::partials.section-nav', $sectionNav)
    <div class="min-w-0">
        <x-cipi::page-header title="Integrations" subtitle="The providers around your servers, driven from here.">
            <x-slot:eyebrow><x-cipi::icon name="puzzle" class="h-3.5 w-3.5" /> Connections</x-slot:eyebrow>
        </x-cipi::page-header>

        @include('cipi-gui::partials.section-nav-drawer', $sectionNav)

        {{-- A group at a time is the same list, shorter: mounted again when the group changes. --}}
        @livewire('cipi-gui.connector-accounts', ['category' => $category], key('connectors-'.$category))
    </div>
</div>
