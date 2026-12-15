{{-- Server → Certificates: the certificate authorities of a private network. The CAs of your
     own the server trusts besides the public ones, and where new certificates are asked for:
     Let's Encrypt, or the ACME server of that CA. --}}
@php
    $acme = $acmeCa ?? [];
    $acmeOn = ($acme['ca'] ?? 'letsencrypt') === 'custom' && ($acme['server'] ?? '') !== '';
    $acmeCerts = array_values(array_filter((array) ($acme['certificates'] ?? []), 'is_string'));
    $acmeReach = $acme['reachable'] ?? null;
@endphp
<div class="grid grid-cols-1 lg:grid-cols-5 gap-4" data-server-certificates>
    <div class="lg:col-span-3 space-y-4">
        <div class="card" data-acme="{{ $acmeOn ? 'custom' : 'letsencrypt' }}">
            <div class="card-header">
                <div>
                    <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="lock-closed" /> Where certificates come from</h2>
                    <p class="card-subtitle">Every certificate this server asks for — apps, previews, this panel and the API — comes from Let's Encrypt, or from the ACME server of a CA of your own (step-ca, Vault PKI, EJBCA…) when the internet cannot reach the server. Each certificate renews where it was issued.</p>
                </div>
                @if($acmeOn)<span class="badge badge-accent">Your CA</span>@else<span class="badge badge-green">Let's Encrypt</span>@endif
            </div>

            @if($acmeOn)
                <dl class="kv mb-5 text-sm" data-acme-status>
                    <dt>Answers</dt>
                    <dd>@if($acmeReach === true)<span class="text-success">yes</span>@elseif($acmeReach === false)<span class="text-danger">no</span> — {{ $acme['error'] ?? '' }}@else — @endif</dd>
                    @if($acme['eab'] ?? false)<dt>Account binding</dt><dd>key id <code>{{ $acme['eab_kid'] ?? '?' }}</code></dd>@endif
                    <dt>Certificates</dt><dd>{{ $acmeCerts === [] ? 'none yet' : implode(', ', $acmeCerts) }}</dd>
                </dl>
            @endif

            <form wire:submit="saveAcme" class="space-y-4">
                <div>
                    <label for="acme-server">ACME directory</label>
                    <input id="acme-server" type="url" wire:model="acmeServer" class="font-mono" placeholder="https://ca.internal:9000/acme/acme/directory" autocomplete="off" autocapitalize="none" spellcheck="false" @disabled(! $canManage)>
                    @error('acmeServer') <p class="field-error">{{ $message }}</p> @enderror
                    <p class="field-hint">The server asks it for its directory before anything is saved. If its certificate comes from your CA, trust the CA first (below).</p>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label for="acme-kid">Account binding: key id <span class="text-muted">(optional)</span></label>
                        <input id="acme-kid" type="text" wire:model="acmeEabKid" class="font-mono" autocomplete="off" spellcheck="false" @disabled(! $canManage)>
                        @error('acmeEabKid') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="acme-hmac">HMAC key</label>
                        <input id="acme-hmac" type="password" wire:model="acmeEabHmac" class="font-mono" autocomplete="new-password" spellcheck="false" @disabled(! $canManage)>
                        @error('acmeEabHmac') <p class="field-error">{{ $message }}</p> @enderror
                        <p class="field-hint">Only when your CA asks for an external account binding. Kept in the server's vault, never shown again.</p>
                    </div>
                </div>
                @if($acmeRefused)
                    <x-cipi::alert type="danger" title="Refused — nothing changed" data-acme-refused><span class="text-sm">{{ $acmeRefused }}</span></x-cipi::alert>
                @endif
                @if($canManage)
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="btn-group">
                            @if($acmeOn)
                                <button type="button" wire:click="removeAcme" class="btn btn-ghost btn-sm"
                                        data-confirm="Ask new certificates of Let's Encrypt again? The ones your CA issued keep renewing from it until they are asked for again."
                                        data-confirm-label="Back to Let's Encrypt"><x-cipi::icon name="rollback" /> Back to Let's Encrypt</button>
                            @endif
                        </div>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveAcme">{{ $acmeOn ? 'Save ACME server' : 'Use this ACME server' }}</button>
                    </div>
                @else
                    <p class="text-xs text-muted">Changing where certificates come from needs the Manage level on this server.</p>
                @endif
            </form>
        </div>

        <div class="card card-flush" data-trusted-cas>
            <div class="card-header p-5 mb-0">
                <div>
                    <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="shield" /> Trusted certificate authorities</h2>
                    <p class="card-subtitle">CAs of your own this server trusts besides the public ones. curl and the health check after a deploy, PHP, Git, Composer and certbot on the server trust what they sign: an app served with a certificate of your CA, an internal Git server, the ACME server above.</p>
                </div>
                <span class="badge">{{ count($trustedCas) }}</span>
            </div>
            @if($trustedCas === [])
                <p class="px-5 pb-4 text-sm text-muted">None besides the public ones.</p>
            @else
                <div class="table-scroll">
                    <table class="table-compact table-stack stack-all" data-trusted-cas-table>
                        <thead><tr><th>Name</th><th>Subject</th><th>Expires</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach($trustedCas as $ca)
                                <tr wire:key="ca-{{ $ca['name'] ?? $loop->index }}">
                                    <td class="font-mono text-xs whitespace-nowrap" data-label="Name">{{ $ca['name'] ?? '' }}</td>
                                    <td class="text-xs" data-label="Subject">{{ $ca['subject'] ?? '—' }}<span class="block text-2xs text-subtle font-mono break-all" title="SHA-256">{{ $ca['sha256'] ?? '' }}</span></td>
                                    <td class="text-xs tabular-nums whitespace-nowrap" data-label="Expires">{{ $ca['expires'] ?? '—' }}</td>
                                    <td class="text-right">@if($canManage)<button type="button" wire:click="untrustCa(@js($ca['name'] ?? ''))" class="btn btn-ghost btn-xs"
                                            data-confirm="Stop trusting {{ $ca['name'] ?? '' }}? What it signed is no longer trusted on this server: health checks, Git and calls to services that use it fail until another CA covers them."
                                            data-confirm-label="Stop trusting"><x-cipi::icon name="trash" /> Remove</button>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if($canManage)
                <form wire:submit="trustCa" class="p-5 space-y-3 border-t" data-trust-ca-form>
                    <div>
                        <label for="ca-pem">The CA's certificate (PEM)</label>
                        <textarea id="ca-pem" wire:model="caPem" rows="6" class="font-mono text-xs" placeholder="-----BEGIN CERTIFICATE-----&#10;…&#10;-----END CERTIFICATE-----" spellcheck="false"></textarea>
                        @error('caPem') <p class="field-error">{{ $message }}</p> @enderror
                        <p class="field-hint">The root certificate of your CA — never a key. One per name.</p>
                    </div>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="w-64">
                            <label for="ca-name">Name <span class="text-muted">(optional)</span></label>
                            <input id="ca-name" type="text" wire:model="caName" class="font-mono" placeholder="from the certificate" autocomplete="off" spellcheck="false">
                            @error('caName') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="trustCa"><x-cipi::icon name="plus" /> Trust this CA</button>
                    </div>
                    @if($caRefused)
                        <x-cipi::alert type="danger" title="Refused — nothing changed" data-ca-refused><span class="text-sm">{{ $caRefused }}</span></x-cipi::alert>
                    @endif
                </form>
            @endif
        </div>
    </div>

    <div class="lg:col-span-2 space-y-4">
        <div class="card">
            <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="info" /> On a private network</h3>
            <ul class="mt-3 space-y-2 text-sm text-muted list-disc pl-5">
                <li>A server the internet cannot reach gets no certificate from Let's Encrypt over HTTP. Your CA's ACME server, here, issues and renews them instead.</li>
                <li>A certificate you already have is installed per app (App → Domains → SSL), and for this panel and the API on the server: <code>sudo cipi gui ssl --cert=… --key=…</code>, <code>sudo cipi api ssl --cert=… --key=…</code>.</li>
                <li>A domain on Cloudflare can still have Let's Encrypt's certificates over DNS, with nothing reaching the server: App → Domains → SSL → Cloudflare DNS.</li>
                <li>The panel trusts what the server it runs on trusts: to reach the API of a server with a certificate of your CA, trust the CA on this one too.</li>
            </ul>
            <p class="mt-3 text-xs"><a href="https://cipi.sh/guides/cipi-private-network" target="_blank" rel="noopener" class="text-link">Cipi on a private network <x-cipi::icon name="external" class="h-3 w-3 inline" /></a></p>
        </div>
    </div>
</div>
