{{-- Below lg, where the section column would leave the content no room: a button that opens partials/section-nav in a drawer. --}}
<div class="section-nav-toggle lg:hidden" x-data="{ open: false }">
    <button type="button" class="btn btn-secondary w-full" x-on:click="open = true" :aria-expanded="open">
        <x-cipi::icon name="menu" />
        <span class="text-subtle">Section</span>
        <span class="truncate">{{ collect($sections)->collapse()->get($activeTab, '') }}</span>
        <x-cipi::icon name="chevron-down" class="ml-auto" />
    </button>
    <x-cipi::drawer show="open">
        <div class="sidebar-brand">
            <span class="text-strong font-semibold">{{ $ariaLabel }}</span>
            <button type="button" class="btn btn-ghost btn-icon btn-sm ml-auto" x-on:click="open = false" aria-label="Close sections">
                <x-cipi::icon name="x" />
            </button>
        </div>
        @include('cipi-gui::partials.section-nav', ['drawer' => true])
    </x-cipi::drawer>
</div>
