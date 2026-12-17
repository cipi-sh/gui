{{-- App → Deploy → Deploy key: the key the app reads its repository with — to copy, its
     fingerprint, whether Cipi put it on the Git forge or where to add it by hand — and a new
     one. A forge that refuses a new key changes nothing: the key can then be made without it. --}}
@php
    $dk = $deployKey ?? [];
    $dkForge = $this->deployKeyForge();
    $dkNeeded = (bool) ($dk['needed'] ?? true);
    $dkRegistered = (bool) ($dk['registered'] ?? false);
    $dkWhere = array_values(array_filter((array) ($dk['where'] ?? []), fn ($line) => is_string($line) && $line !== ''));
    $dkPublic = is_string($dk['public_key'] ?? null) ? $dk['public_key'] : '';
    $dkBusy = $this->deployActive();
@endphp
<div class="mt-5 pt-4 border-t" data-deploy-key="{{ ! $deployKeyLoaded ? 'loading' : ($deployKeyUnavailable ? 'unavailable' : ($dkRegistered ? 'registered' : ($dkNeeded ? 'by-hand' : 'not-needed'))) }}">
    <p class="font-medium text-strong mb-1 flex items-center gap-1.5"><x-cipi::icon name="key" class="h-4 w-4 text-muted" /> Deploy key</p>
    @if(! $deployKeyLoaded)
        <div class="skeleton h-20 w-full"></div>
    @elseif($deployKeyUnavailable)
        <p class="text-xs text-muted" data-deploy-key-unavailable>{{ $deployKeyUnavailable }}</p>
    @else
        <p class="text-xs text-muted mb-3">
            @if(! $dkNeeded)
                {{ ($dk['public_repository'] ?? false) ? 'The repository is public: the app reads it without a key.' : 'The app has no repository to read with it.' }}
            @else
                The app reads <code class="break-all">{{ $dk['repository'] ?? $app['repository'] }}</code>@if(!empty($dk['branch'])), branch <code>{{ $dk['branch'] }}</code>,@endif with this key. It is the public half: the private one never leaves the server.
            @endif
        </p>

        @if($deployKeyChanged)
            @php $dkc = $deployKeyChanged; @endphp
            @if($dkc['registered'])
                <x-cipi::alert :type="in_array($dkc['access'], ['denied', 'nobranch'], true) ? 'warn' : 'success'" class="mb-3" data-deploy-key-changed="registered" :title="'New key, added to the repository on '.$dkForge">
                    <span class="text-xs">
                        @if($dkc['previous_removed'])The old key was taken off the repository.
                        @elseif($dkc['previous'])The old key is still on the repository: remove <code class="break-all">{{ $dkc['previous'] }}</code> there.
                        @endif
                        @if($dkc['access'] === 'ok')The server reads the repository with the new one.
                        @elseif($dkc['access'] === 'nobranch')The server reads the repository with the new one, but not the branch <code>{{ $dk['branch'] ?? '' }}</code>@if($dkc['error']): {{ $dkc['error'] }}@endif
                        @elseif($dkc['access'] === 'denied')The server cannot read the repository with it yet{{ $dkc['error'] ? ': '.$dkc['error'] : '.' }}
                        @endif
                    </span>
                </x-cipi::alert>
            @elseif($dkNeeded)
                <x-cipi::alert type="warn" class="mb-3" data-deploy-key-changed="by-hand" title="New key made — add it to the repository">
                    <span class="text-xs">
                        Deploys of {{ $app['app'] }} fail until the key below is on the repository, as a read-only deploy key.
                        @if($dkc['previous'])Then remove the old one there: <code class="break-all" data-deploy-key-previous>{{ $dkc['previous'] }}</code>.@endif
                    </span>
                </x-cipi::alert>
            @else
                <x-cipi::alert type="success" class="mb-3" data-deploy-key-changed="not-needed"><span class="text-xs">New key made.</span></x-cipi::alert>
            @endif
        @endif

        <div class="space-y-2 text-xs">
            @if($dkPublic !== '')
                <div>
                    <p class="text-muted mb-1">Public key</p>
                    <x-cipi::copyable :value="$dkPublic" label="Copy the deploy key" class="font-mono break-all" data-deploy-key-public />
                </div>
            @endif
            @if(!empty($dk['fingerprint']))
                <div>
                    <p class="text-muted mb-1">Fingerprint</p>
                    <span class="font-mono break-all" data-deploy-key-fingerprint>{{ $dk['fingerprint'] }}</span>@if(!empty($dk['type'])) <span class="text-muted">· {{ $dk['type'] }}</span>@endif
                </div>
            @endif
            @if($dkNeeded)
                <div data-deploy-key-registered="{{ $dkRegistered ? 'yes' : 'no' }}">
                    @if($dkRegistered)
                        <p class="text-muted">Added to the repository on {{ $dkForge }} by Cipi{{ !empty($dk['title']) ? ', as '.$dk['title'] : '' }}.</p>
                    @else
                        <p class="text-muted">
                            Not added by Cipi{{ ! ($dk['token'] ?? false) && !empty($dk['provider']) ? ': the server has no token for '.$dkForge : '' }}.
                            Add it to the repository as a read-only deploy key:
                        </p>
                        @if($dkWhere !== [])
                            <ul class="mt-1 space-y-1 text-soft" data-deploy-key-where>
                                @foreach($dkWhere as $line)
                                    <li>{{ $line }}</li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                </div>
            @endif
        </div>

        @if($deployKeyRefused)
            <x-cipi::alert type="danger" class="mt-3" data-deploy-key-refused :title="$dkForge.' did not take the new key — nothing changed'">
                <p class="text-xs">{{ $deployKeyRefused }}</p>
                <p class="text-xs mt-2">The app still reads the repository with the key above. A new one can be made without asking {{ $dkForge }}: deploys then fail until you add it to the repository yourself.</p>
                @if($can['deploy'] ?? false)
                    <div class="btn-group mt-2">
                        <button type="button" wire:click="regenerateDeployKey(true)" wire:loading.attr="disabled" wire:target="regenerateDeployKey" class="btn btn-secondary btn-sm"
                                data-confirm="Make the new key without {{ $dkForge }}? Deploys of {{ $app['app'] }} fail until you add the new key to the repository yourself."
                                data-confirm-label="Make it anyway" data-confirm-danger data-deploy-key-manual style="white-space:normal;height:auto;text-align:left">Make it anyway — I add it to the repository by hand</button>
                        <button type="button" wire:click="dismissDeployKeyRefusal" class="btn btn-ghost btn-sm">Keep the key</button>
                    </div>
                @endif
            </x-cipi::alert>
        @elseif($deployKeyError)
            <x-cipi::alert type="danger" class="mt-3" data-deploy-key-error title="Refused — nothing changed"><span class="text-xs">{{ $deployKeyError }}</span></x-cipi::alert>
        @endif

        @if(($can['deploy'] ?? false) && ! $deployKeyRefused)
            <div class="btn-group mt-3">
                <button type="button" wire:click="regenerateDeployKey" wire:loading.attr="disabled" wire:target="regenerateDeployKey" @disabled($dkBusy) class="btn btn-secondary btn-sm"
                        data-confirm="{{ $this->deployKeyConfirm() }}" data-confirm-label="New key" @if($dkNeeded && ! $this->deployKeyGoesOnForge()) data-confirm-danger @endif
                        @if($dkBusy) title="Not while a deploy is running" @endif data-deploy-key-regenerate><x-cipi::icon name="key" /> Regenerate</button>
            </div>
        @endif
    @endif
</div>
