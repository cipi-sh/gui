{{-- A finished `cipi db uninstall`: what is left of the database server on the machine, and where. --}}
@if($engineGone['action'] === 'switched')
    <x-cipi::alert type="success" data-engine-uninstall-result="switched" :title="($engineGone['to'] ?? 'The other server').' runs in place of '.$engineGone['label']">
        <span class="text-sm">On the same port. The engine keeps its name for apps and databases.</span>
    </x-cipi::alert>
@else
    <x-cipi::alert :type="$engineGone['apps_local'] !== [] ? 'warn' : 'success'" data-engine-uninstall-result="removed" :title="$engineGone['label'].' was removed from this server'">
        <dl class="kv text-sm mt-1">
            <dt>Last dumps</dt>
            <dd>@if($engineGone['dumps'])<x-cipi::copyable :value="$engineGone['dumps']" label="Copy the path of the dumps" class="font-mono break-all" />@if($engineGone['databases'] !== []) — {{ count($engineGone['databases']) }} {{ \Illuminate\Support\Str::plural('database', count($engineGone['databases'])) }}@endif @else none kept @endif</dd>
            <dt>Data directory</dt>
            <dd>@if($engineGone['data_kept'])moved to <x-cipi::copyable :value="$engineGone['data_kept']" label="Copy the path of the data directory" class="font-mono break-all" />@else — @endif</dd>
            <dt>Default engine</dt>
            <dd>{{ $engineGone['default'] ?? 'none — no database server on this machine' }}</dd>
            @if($engineGone['apps_local'] !== [])
                <dt>Apps that read it</dt>
                <dd>{{ implode(', ', $engineGone['apps_local']) }} — the database on this server is gone: the <code>.env</code> has to point at the new one.</dd>
            @endif
        </dl>
    </x-cipi::alert>
@endif
