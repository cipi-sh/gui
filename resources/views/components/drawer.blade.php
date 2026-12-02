{{--
    A panel that slides in from the left over a dimmed page, on narrow screens.
    `show` is the Alpine variable that opens it (mobileNavOpen, open): a click
    on the dimmed page or Escape sets it back to false.
--}}
@props(['show'])
<div x-show="{{ $show }}" x-cloak
     x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
     x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
     {{ $attributes->merge(['class' => 'mobile-nav-overlay']) }}
     x-on:click="{{ $show }} = false"
     x-on:keydown.escape.window="{{ $show }} = false">
    <aside class="mobile-nav-drawer" x-on:click.stop x-show="{{ $show }}"
           x-transition:enter="transition ease-out duration-200" x-transition:enter-start="-translate-x-full" x-transition:enter-end="translate-x-0"
           x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="-translate-x-full">
        {{ $slot }}
    </aside>
</div>
