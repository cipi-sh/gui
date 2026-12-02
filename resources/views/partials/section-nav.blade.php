{{--
    The sections of a server or an app, grouped: a sticky column next to the
    content where there is room for it (the sidebar is then a rail of icons
    that opens when pointed at), and the same list in a drawer where there is
    not (partials/section-nav-drawer). The stylesheet says which:
    .section-nav-column, .section-nav-toggle.

    $sections  heading => [key => label] (Support\Sections::group)
    $activeTab the current key
    $counts    key => number shown next to the label
    $backHref, $backLabel  where "back" goes
    $ariaLabel what the sections are, for screen readers ("Server sections")
    $links     key => URL, for a section that is a page of its own (Connections, Integrations): a link, not a tab
    $drawer    true inside the drawer: picking a section closes it
--}}
@php $drawer ??= false; $links ??= []; @endphp
<nav @class(['section-nav', 'section-nav-column' => ! $drawer]) aria-label="{{ $ariaLabel }}"
     x-data="{ reveal() { const a = this.$el.querySelector('.active'); if (a) this.$el.scrollTop += a.getBoundingClientRect().top - this.$el.getBoundingClientRect().top - this.$el.clientHeight / 2; } }"
     @if($drawer) x-effect="open && $nextTick(() => reveal())" @else x-init="$nextTick(() => reveal())" @endif>
    <a href="{{ $backHref }}" class="section-nav-back"><x-cipi::icon name="chevron-left" /> {{ $backLabel }}</a>
    @foreach($sections as $heading => $items)
        <p class="nav-section">{{ $heading }}</p>
        @foreach($items as $tab => $tabLabel)
            @if(isset($links[$tab]))
                <a href="{{ $links[$tab] }}" class="nav-link {{ $activeTab === $tab ? 'active' : '' }}" @if($activeTab === $tab) aria-current="page" @endif data-section-link="{{ $tab }}">
                    <span class="truncate">{{ $tabLabel }}</span>
                    @if(! empty($counts[$tab]))<span class="nav-meta">{{ $counts[$tab] }}</span>@endif
                </a>
            @else
                <button type="button" wire:click="setTab('{{ $tab }}')" @if($drawer) x-on:click="open = false" @endif
                        class="nav-link nav-button {{ $activeTab === $tab ? 'active' : '' }}" @if($activeTab === $tab) aria-current="page" @endif>
                    <span class="truncate">{{ $tabLabel }}</span>
                    @if(! empty($counts[$tab]))<span class="nav-meta">{{ $counts[$tab] }}</span>@endif
                </button>
            @endif
        @endforeach
    @endforeach
</nav>
