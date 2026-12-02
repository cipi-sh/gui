{{--
    A filter of a list as a menu: a button that says what the list is narrowed to, and the choices under it.
    It takes any number of them — from eight on, a field at the top finds one by what it is called.

    name     what is filtered ("Server", "Type"): the word before the value, and the name of the list
    options  list of ['value' => …, 'label' => …, 'count' => int|null, 'dot' => 'dot-green'|null, 'hint' => string|null]
             the first one is "everything" (All servers, All types): the filter is set when another is chosen
    value    the chosen option's value
    action   the Livewire method that takes a value: wire:click="{action}(value)"
    all      false when there is no "everything": one of the options is always chosen (an account)
--}}
@props(['name', 'options', 'value', 'action', 'searchFrom' => 8, 'all' => true])
@php
    $options = array_values($options);
    $current = collect($options)->first(fn ($o) => (string) $o['value'] === (string) $value) ?? $options[0];
    $isSet = $all && (string) $current['value'] !== (string) $options[0]['value'];
    $searchable = count($options) > $searchFrom;
    $key = \Illuminate\Support\Str::slug($name);
@endphp
<div {{ $attributes->merge(['class' => 'filter-menu']) }} data-filter-menu="{{ $key }}"
     x-data="{
         open: false, q: '',
         options() { return [...this.$refs.list.querySelectorAll('[role=option]')].filter((o) => o.offsetParent !== null); },
         move(by) { const o = this.options(); const i = o.indexOf(document.activeElement); (o[i + by] ?? o[by > 0 ? 0 : o.length - 1])?.focus(); },
         shows(el) { const q = this.q.trim().toLowerCase(); return q === '' || el.dataset.search.includes(q); },
         none() { return this.q.trim() !== '' && ! [...this.$refs.list.querySelectorAll('[data-search]')].some((el) => this.shows(el)); },
     }"
     x-on:click.outside="open = false" x-on:keydown.escape.stop="open = false; $refs.button.focus()"
     x-on:keydown.arrow-down.prevent="open ? move(1) : (open = true)" x-on:keydown.arrow-up.prevent="open && move(-1)">
    <button type="button" x-ref="button" @class(['filter-menu-btn', 'is-set' => $isSet])
            x-on:click="open = ! open; q = ''; if (open) $nextTick(() => ($refs.search ?? options()[0])?.focus({ preventScroll: true }))"
            :aria-expanded="open" aria-haspopup="listbox" aria-label="{{ $name }}: {{ $current['label'] }}">
        <span class="filter-menu-name">{{ $name }}</span>
        <span class="filter-menu-value">
            @if(! empty($current['dot']))<span class="dot dot-sm {{ $current['dot'] }}"></span>@endif
            <span class="truncate">{{ $current['label'] }}</span>
        </span>
        @if(isset($current['count']))<span class="count">{{ $current['count'] }}</span>@endif
        <x-cipi::icon name="chevron-down" />
    </button>
    <div class="filter-menu-panel" x-show="open" x-cloak x-transition.opacity.duration.150ms>
        @if($searchable)
            <div class="filter-menu-search">
                <div class="search-input">
                    <x-cipi::icon name="search" />
                    <input type="search" x-ref="search" x-model="q" placeholder="Find a {{ mb_strtolower($name) }}…" aria-label="Find a {{ mb_strtolower($name) }}" autocomplete="off"
                           x-on:keydown.enter.prevent="options()[0]?.click()">
                </div>
            </div>
        @endif
        <div class="filter-menu-list" role="listbox" aria-label="{{ $name }}" x-ref="list">
            @foreach($options as $i => $option)
                @php $selected = (string) $option['value'] === (string) $current['value']; @endphp
                <button type="button" role="option" aria-selected="{{ $selected ? 'true' : 'false' }}" wire:key="filter-{{ $key }}-{{ $option['value'] }}"
                        wire:click="{{ $action }}({{ \Illuminate\Support\Js::from($option['value']) }})" x-on:click="open = false"
                        @class(['filter-option', 'filter-option-first' => $all && $i === 0 && count($options) > 1, 'is-empty' => ($option['count'] ?? null) === 0])
                        data-filter-option="{{ $option['value'] }}" data-search="{{ mb_strtolower($option['label'].' '.($option['hint'] ?? '')) }}" x-show="shows($el)">
                    @if(! empty($option['dot']))<span class="dot dot-sm {{ $option['dot'] }}"></span>@endif
                    <span class="filter-option-text">
                        <span class="block truncate">{{ $option['label'] }}</span>
                        @if(! empty($option['hint']))<span class="filter-option-hint truncate">{{ $option['hint'] }}</span>@endif
                    </span>
                    @if(isset($option['count']))<span class="count">{{ $option['count'] }}</span>@endif
                    <x-cipi::icon name="check" class="filter-option-check" />
                </button>
            @endforeach
            @if($searchable)
                <p class="filter-menu-none" x-show="none()" x-cloak>Nothing by that name.</p>
            @endif
        </div>
    </div>
</div>
