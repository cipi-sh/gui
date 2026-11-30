{{--
    The sections of a server or an app, grouped: a sticky column next to the
    content from lg up (the sidebar then keeps only its icons), and the same
    list in a drawer below (partials/section-nav-drawer).

    $sections  heading => [key => label] (Support\Sections::group)
    $activeTab the current key
    $counts    key => number shown next to the label
    $backHref, $backLabel  where "back" goes
    $ariaLabel what the sections are, for screen readers ("Server sections")
    $drawer    true inside the drawer: picking a section closes it
--}}
@php $drawer ??= false; @endphp
<nav @class(['section-nav', 'section-nav-column hidden lg:block' => ! $drawer]) aria-label="{{ $ariaLabel }}"
     x-data="{ reveal() { const a = this.$el.querySelector('.active'); if (a) this.$el.scrollTop += a.getBoundingClientRect().top - this.$el.getBoundingClientRect().top - this.$el.clientHeight / 2; } }"
     @if($drawer) x-effect="open && $nextTick(() => reveal())" @else x-init="$nextTick(() => reveal())" @endif>
    <a href="{{ $backHref }}" class="section-nav-back"><x-cipi::icon name="chevron-left" /> {{ $backLabel }}</a>
    @foreach($sections as $heading => $items)
        <p class="nav-section">{{ $heading }}</p>
        @foreach($items as $tab => $tabLabel)
            <button type="button" wire:click="setTab('{{ $tab }}')" @if($drawer) x-on:click="open = false" @endif
                    class="nav-link nav-button {{ $activeTab === $tab ? 'active' : '' }}" @if($activeTab === $tab) aria-current="page" @endif>
                <span class="truncate">{{ $tabLabel }}</span>
                @if(! empty($counts[$tab]))<span class="nav-meta">{{ $counts[$tab] }}</span>@endif
            </button>
        @endforeach
    @endforeach
</nav>
