<x-cipi::drawer show="mobileNavOpen" class="md:hidden">
    <div class="sidebar-brand">
        @include('cipi-gui::partials.logo')
        <span class="brand-name">cipi</span>
        <button type="button" class="btn btn-ghost btn-icon btn-sm ml-auto" x-on:click="mobileNavOpen = false" aria-label="Close menu">
            <x-cipi::icon name="x" />
        </button>
    </div>
    @livewire('cipi-gui.nav', ['mobile' => true], key('nav-mobile'))
    <div class="border-t p-3">
        <form method="POST" action="{{ route('cipi-gui.logout') }}">
            @csrf
            <button type="submit" class="nav-link nav-button"><x-cipi::icon name="logout" /> Sign out</button>
        </form>
    </div>
</x-cipi::drawer>
