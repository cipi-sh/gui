@php
    $terminalLines = $lines ?? [];
    $terminalText = implode("\n", $terminalLines);
    // stripPrompt: the lines are commands to run — copy them without the "$ " prompt.
    $terminalCopy = ($stripPrompt ?? false)
        ? implode("\n", array_map(fn ($l) => preg_replace('/^\$ /', '', $l), $terminalLines))
        : $terminalText;
    // Written here, not by a Blade condition inside the tag: nothing to tell apart from the tag's own attributes.
    $terminalKeyAttribute = is_string($terminalKey ?? null) && $terminalKey !== '' ? ' wire:key="'.e($terminalKey).'"' : '';
@endphp
{{-- What the two buttons copy is an attribute of the terminal (data-copy), read when a button is
     pressed — not Alpine state of the terminal. A terminal is drawn again and again while it is on
     the page (a job that prints, a log that is paged, a command that changes), and state set up
     once, from the first lines, does not follow: on Livewire 3 the buttons kept copying what was
     there at first, and where one terminal was patched into another (the live output of a job into
     its final one) they copied nothing — "raw is not defined". An attribute is the server's last
     word after every update. Each button keeps its own "Copied" for itself.
     terminalKey: a wire:key for the terminal, where it stands in for another element (the job
     overlay): it is then drawn new, not patched over what was there. --}}
<div class="terminal" data-terminal data-copy="{{ $terminalCopy }}"{!! $terminalKeyAttribute !!}>
    <div class="terminal-header">
        <span class="terminal-dot" style="background:#ff5f57;"></span>
        <span class="terminal-dot" style="background:#febc2e;"></span>
        <span class="terminal-dot" style="background:#28c840;"></span>
        <span class="terminal-title" title="{{ $title ?? 'output' }}">{{ $title ?? 'output' }}</span>
        <div class="terminal-header-actions">
            @if(isset($subtitle))
                <span class="hidden sm:inline">{{ $subtitle }}</span>
            @endif
            @if($terminalText !== '')
                <button type="button" class="terminal-copy-btn" data-terminal-copy="text" x-data="{ copied: false }"
                        x-on:click="window.cipiCopy(window.cipiTerminalText($el)).then(() => { copied = true; setTimeout(() => copied = false, 1600) })" :title="copied ? 'Copied' : 'Copy text'">
                    <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                </button>
                <button type="button" class="terminal-copy-btn" data-terminal-copy="markdown" x-data
                        x-on:click="window.cipiCopy(window.cipiCodeBlock(window.cipiTerminalText($el)))" title="Copy as a Markdown code block">MD</button>
            @endif
        </div>
    </div>
    {{-- follow: the lines keep coming (a running job). The view stays on the last one
         as they arrive, unless the reader has scrolled up to look at something. --}}
    <div class="terminal-body {{ ($tall ?? false) ? 'tall' : '' }}"
         @if($follow ?? false)
             x-data="{ stick: true }"
             x-on:scroll.passive="stick = $el.scrollTop + $el.clientHeight >= $el.scrollHeight - 24"
             x-init="$el.scrollTop = $el.scrollHeight; new MutationObserver(() => { if (stick) $el.scrollTop = $el.scrollHeight }).observe($el, { childList: true, subtree: true, characterData: true })"
         @elseif($autoScroll ?? true) x-init="$el.scrollTop = $el.scrollHeight" @endif>
        @forelse($terminalLines as $line)
            @php
                $lower = strtolower($line);
                $trim = ltrim($line);
                $class = match (true) {
                    str_contains($lower, '[error]') || str_contains($lower, '.error:') || str_contains($lower, 'error:') || str_contains($lower, 'fatal') || str_contains($lower, 'failed') || (bool) preg_match('/"\s(5\d\d)\s/', $line) => 'error',
                    str_contains($lower, 'warn') => 'warn',
                    str_starts_with($trim, '✓') || str_contains($lower, 'successfully') || str_contains($line, ' DONE') => 'ok',
                    str_starts_with($trim, '$ ') || str_starts_with($trim, '→') => 'prompt',
                    str_starts_with($trim, '#') || str_starts_with($trim, '--') || str_starts_with($trim, 'task ') => 'dim',
                    default => '',
                };
            @endphp
            <div class="terminal-line {{ $class }}">{{ $line === '' ? ' ' : $line }}</div>
        @empty
            <div class="terminal-line dim">{{ $emptyText ?? 'No output.' }}</div>
        @endforelse
    </div>
</div>
