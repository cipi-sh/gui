{{-- Server → Domain: a wildcard record that points at the server. Under it Cipi answers the
     Git webhook of every app (the cipi/agent package becomes optional), suggests a name for
     the API and makes the previews of a branch. --}}
@php
    $sd = $serverDomain ?? [];
    $sdOn = (bool) ($sd['configured'] ?? false);
    $sdBase = (string) ($sd['domain'] ?? '');
    $sdHooks = is_array($sd['webhooks'] ?? null) ? $sd['webhooks'] : [];
    $sdApps = array_values(array_filter((array) ($sdHooks['apps'] ?? []), 'is_string'));
    $sdPreviews = array_values(array_filter((array) ($sd['previews'] ?? []), 'is_array'));
    $sdCert = (bool) ($sdHooks['certificate'] ?? false);
    $sdExample = $sdBase !== '' ? $sdBase : 'example.com';
@endphp
<div class="grid grid-cols-1 lg:grid-cols-5 gap-4" data-server-domain="{{ $sdOn ? 'on' : 'off' }}">
    <div class="lg:col-span-3 space-y-4">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="globe" /> The server's domain</h2>
                    <p class="card-subtitle">One wildcard DNS record that points at this server — <code>*.example.com</code>, or a level down, <code>*.cipi.example.com</code>. Cipi makes the names it needs under it; your apps keep the domains they have.</p>
                </div>
                @if($sdOn)<span class="badge badge-green">*.{{ $sdBase }}</span>@else<span class="badge badge-neutral">Not set</span>@endif
            </div>

            <form wire:submit="saveServerDomain" class="space-y-4">
                <div>
                    <label for="sd-domain">Wildcard record</label>
                    <input id="sd-domain" type="text" wire:model="serverDomainInput" class="font-mono" placeholder="*.example.com" autocomplete="off" autocapitalize="none" spellcheck="false" @disabled(! $canManage)>
                    @error('serverDomainInput') <p class="field-error">{{ $message }}</p> @enderror
                    <p class="field-hint">Create the record at your DNS provider first: type <code>A</code>, name <code>*</code> (or <code>*.cipi</code>), value this server's address{{ ($sdIp = \CipiGui\Livewire\AppDetail::serverIp($server)) ? ' — '.$sdIp : '' }}. Cipi checks that it reaches the server before it changes anything.</p>
                </div>
                @if($canManage)
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                        <label class="check-card">
                            <input type="checkbox" wire:model="serverDomainSsl">
                            <span><span class="check-card-title">Issue the certificate</span><span class="check-card-text">For the webhook address. Git providers call <code>https</code>: leave it on.</span></span>
                        </label>
                        <label class="check-card">
                            <input type="checkbox" wire:model="serverDomainSkipDns">
                            <span><span class="check-card-title">Skip the DNS check</span><span class="check-card-text">Only when the server sits behind a proxy and cannot see its own public address.</span></span>
                        </label>
                    </div>
                @endif
                @if($serverDomainRefused)
                    <x-cipi::alert type="danger" title="Refused — nothing changed" data-server-domain-refused><span class="text-sm">{{ $serverDomainRefused }}</span></x-cipi::alert>
                @endif
                @if($canManage)
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="btn-group">
                            @if($sdOn)
                                <button type="button" wire:click="syncServerDomain" class="btn btn-ghost btn-sm" title="Write every app's webhook endpoint again" wire:loading.attr="disabled" wire:target="syncServerDomain"><x-cipi::icon name="refresh" /> Write endpoints again</button>
                                <button type="button" wire:click="removeServerDomain" class="btn btn-ghost btn-sm"
                                        data-confirm="Remove the server's domain? The webhook address stops answering: webhooks Cipi registered go back to each app's own domain, where a Laravel app needs the cipi/agent package to deploy on push."
                                        data-confirm-label="Remove domain"><x-cipi::icon name="trash" /> Remove</button>
                            @endif
                        </div>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveServerDomain">{{ $sdOn ? 'Save domain' : 'Set domain' }}</button>
                    </div>
                @else
                    <p class="text-xs text-muted">Changing the server's domain needs the Manage level on this server.</p>
                @endif
            </form>
        </div>

        @if($sdOn)
            <div class="card card-flush" data-server-domain-previews>
                <div class="card-header p-5 mb-0">
                    <div>
                        <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="branch" /> Previews</h2>
                        <p class="card-subtitle">Branches with an address of their own under <code>{{ $sdBase }}</code>. They are created from an app's Previews section and removed when their branch is deleted.</p>
                    </div>
                    <span class="badge">{{ count($sdPreviews) }}</span>
                </div>
                @if($sdPreviews === [])
                    <p class="px-5 pb-5 text-sm text-muted">None yet.</p>
                @else
                    <div class="table-scroll">
                        <table class="table-compact table-stack stack-all" data-server-domain-previews-table>
                            <thead><tr><th>App</th><th>Branch</th><th>Address</th></tr></thead>
                            <tbody>
                                @foreach($sdPreviews as $preview)
                                    <tr wire:key="sd-preview-{{ $preview['name'] ?? $loop->index }}">
                                        <td><a href="{{ route('cipi-gui.apps.show', ['name' => (string) ($preview['app'] ?? ''), 'server' => $server?->id, 'tab' => 'previews']) }}" class="text-link">{{ $preview['app'] ?? '' }}</a></td>
                                        <td data-label="Branch"><span class="font-mono text-sm">{{ $preview['branch'] ?? '' }}</span></td>
                                        <td data-label="Address"><a href="https://{{ $preview['domain'] ?? '' }}" target="_blank" rel="noopener" class="text-sm text-soft inline-flex items-center gap-1 break-all">{{ $preview['domain'] ?? '' }} <x-cipi::icon name="external" class="h-3.5 w-3.5" /></a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    </div>

    <div class="lg:col-span-2 space-y-4">
        <div class="card">
            <div class="card-header"><h2 class="card-title">What Cipi does with it</h2></div>
            <div class="space-y-4 text-sm">
                <div data-server-domain-webhooks>
                    <p class="font-medium text-strong flex items-center gap-1.5"><x-cipi::icon name="link" class="h-4 w-4 text-muted" /> Deploy on push, for every app</p>
                    <p class="text-muted mt-1">The Git webhook of each app is answered by Cipi at <code class="break-all">https://webhooks.{{ $sdExample }}/&lt;app&gt;</code>, so a Laravel app deploys on push without the <code>cipi/agent</code> package. Where the package is installed, its own webhook comes first.</p>
                    @if($sdOn)
                        <p class="mt-2">
                            @if($sdCert)
                                <span class="badge badge-green"><x-cipi::icon name="lock" class="h-3 w-3" /> Certificate installed</span>
                            @else
                                <span class="badge badge-amber">No certificate yet</span>
                            @endif
                            <span class="text-xs text-muted ml-1">{{ count($sdApps) }} {{ count($sdApps) === 1 ? 'app answers' : 'apps answer' }} there</span>
                        </p>
                        @unless($sdCert)
                            <p class="text-xs text-warn mt-2" data-server-domain-nocert>Git providers call <code>https</code>: webhooks there fail until the certificate is issued. Save the domain again with the certificate on.</p>
                        @endunless
                    @endif
                </div>
                <div data-server-domain-previews-note>
                    <p class="font-medium text-strong flex items-center gap-1.5"><x-cipi::icon name="branch" class="h-4 w-4 text-muted" /> A preview for a branch</p>
                    <p class="text-muted mt-1">From an app's Previews section, a branch gets <code class="break-all">&lt;app&gt;-&lt;branch&gt;-&lt;random&gt;.{{ $sdExample }}</code> with its own database and HTTPS, deployed at every push and removed when the branch is deleted.</p>
                </div>
                <div data-server-domain-api>
                    <p class="font-medium text-strong flex items-center gap-1.5"><x-cipi::icon name="code" class="h-4 w-4 text-muted" /> A name for the API</p>
                    <p class="text-muted mt-1">
                        @if(($sd['api_domain'] ?? '') !== '' && ($sd['api_domain'] ?? null) !== null)
                            The API of this server answers at <code class="break-all">{{ $sd['api_domain'] }}</code>.
                        @else
                            A server whose API is installed without naming a domain is offered <code class="break-all">api.{{ $sdExample }}</code>.
                        @endif
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
