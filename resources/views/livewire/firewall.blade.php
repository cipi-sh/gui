@php
    use CipiGui\Support\Firewall as F;
    $ufw = (array) ($firewall['ufw'] ?? []);
    $f2b = (array) ($firewall['fail2ban'] ?? []);
    $cs = (array) ($firewall['crowdsec'] ?? []);
    // The rescue listener left off (Cipi 5.32.0+), and the ways back after a ban the server finds.
    $csKnowsRescue = F::knowsRescueChoice($firewall ?? null);
    $csRecovery = F::recovery($firewall ?? null);
    $zt = (array) ($firewall['zero_trust'] ?? []);
    $rip = is_array($firewall['real_ip'] ?? null) ? $firewall['real_ip'] : null;
    $protected = (array) ($firewall['protected_ports'] ?? []);
    $allRules = array_values((array) ($ufw['rules'] ?? []));
@endphp
<div wire:init="init" data-firewall>
    @if(! $loaded)
        <div class="card" aria-busy="true" data-firewall-loading>
            <div class="space-y-3">
                <div class="skeleton h-4 w-40"></div>
                <div class="skeleton h-12 w-full"></div>
                <div class="skeleton h-12 w-full"></div>
                <div class="skeleton h-4 w-1/2"></div>
            </div>
            <p class="sr-only">Loading the firewall from the server…</p>
        </div>
    @elseif($unsupported)
        <x-cipi::alert type="warn" title="The firewall is not available on this server" data-firewall-unsupported>
            It needs an up-to-date Cipi on the server — <code>sudo cipi self-update &amp;&amp; sudo cipi api update</code> —
            and a token with <code>firewall-view</code> and <code>firewall-manage</code> (recreate it from <a href="{{ route('cipi-gui.servers') }}" class="text-link">Connections</a>).
            @if($unsupportedReason !== '')
                <p class="mt-2">The server answered: <span class="font-mono text-xs break-words">{{ $unsupportedReason }}</span></p>
            @endif
            <p class="mt-3"><button type="button" wire:click="load" class="btn btn-secondary btn-sm"><x-cipi::icon name="refresh" /> Check again</button></p>
        </x-cipi::alert>
    @elseif($error !== null && $firewall === [])
        <x-cipi::alert type="danger" title="The firewall could not be read" data-tab-error>
            <span class="font-mono text-xs break-words">{{ $error }}</span>
            <p class="mt-3"><button type="button" wire:click="load" class="btn btn-secondary btn-sm"><x-cipi::icon name="refresh" /> Try again</button></p>
        </x-cipi::alert>
    @else
        <div class="space-y-4">
            {{-- ── At a glance ──────────────────────────────────────── --}}
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4" data-firewall-summary>
                <div class="card">
                    <p class="stat-label">UFW</p>
                    <p class="stat-value-sm">
                        @if(empty($ufw['installed'])) <span class="badge badge-gray">Not installed</span>
                        @elseif(! empty($ufw['active'])) <span class="badge badge-green">Active</span>
                        @else <span class="badge badge-red">Inactive</span> @endif
                    </p>
                    <p class="text-xs text-muted mt-1">Default: {{ $ufw['default_incoming'] ?? '?' }} incoming · {{ count($allRules) }} {{ \Illuminate\Support\Str::plural('rule', count($allRules)) }}</p>
                </div>
                <div class="card">
                    <p class="stat-label">Always open</p>
                    <p class="stat-value-sm font-mono text-sm">{{ $protected ? implode(', ', $protected) : '—' }}</p>
                    <p class="text-xs text-muted mt-1">SSH, HTTP, HTTPS: how the server is reached</p>
                </div>
                <div class="card">
                    <p class="stat-label">fail2ban</p>
                    <p class="stat-value-sm">
                        @if(! empty($f2b['running'])) <span class="badge badge-green">Running</span>
                        @elseif(! empty($f2b['installed'])) <span class="badge badge-red">Stopped</span>
                        @else <span class="badge badge-gray">Not installed</span> @endif
                    </p>
                    <p class="text-xs text-muted mt-1">{{ $f2b['attempts'] ?? '?' }} failed SSH logins → ban {{ F::duration($f2b['bantime'] ?? null) }}</p>
                </div>
                <div class="card">
                    <p class="stat-label">CrowdSec</p>
                    <p class="stat-value-sm">
                        @if(! empty($cs['running'])) <span class="badge badge-green">Running</span>
                        @elseif(! empty($cs['installed'])) <span class="badge badge-red">Stopped</span>
                        @else <span class="badge badge-gray">Off</span> @endif
                    </p>
                    <p class="text-xs text-muted mt-1">{{ count($bans) }} {{ \Illuminate\Support\Str::plural('address', count($bans)) }} banned now</p>
                </div>
            </div>

            @php $ztLocks = F::zeroTrustLocks($zt); @endphp
            @if($ztLocks !== null)
                <x-cipi::alert type="info" data-firewall-zt>
                    {{ $ztLocks['text'] }}
                    @if($ztLocks['mesh']) The mesh network's locks are reopened in the <a href="?tab=zt" class="text-link" data-firewall-zt-tab>Zero Trust tab</a>; at the server: @else Unlock on the server with @endif
                    @foreach($ztLocks['commands'] as $ztCommand)
                        <code>{{ $ztCommand }}</code>{{ $loop->last ? '.' : ' /' }}
                    @endforeach
                </x-cipi::alert>
            @endif
            @if(! empty($ufw['installed']) && empty($ufw['active']))
                <x-cipi::alert type="danger" title="UFW is not active">Rules are kept, but nothing is filtered. Turn it on at the server: <code>ufw enable</code>.</x-cipi::alert>
            @endif

            {{-- ── UFW rules ────────────────────────────────────────── --}}
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="card card-flush lg:col-span-2" data-firewall-rules>
                    <div class="card-header p-5 mb-0">
                        <div>
                            <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="shield" /> Rules</h2>
                            <p class="card-subtitle">UFW, in the order it reads them; everything not allowed is {{ $ufw['default_incoming'] ?? 'denied' }}. A rule kept by a Cipi feature, or that keeps the server reachable, is changed with that feature, not here.</p>
                        </div>
                    </div>
                    <div class="table-scroll">
                        <table class="table-compact table-stack stack-all">
                            <thead><tr><th>Port</th><th>Action</th><th>From</th><th class="at-md">IP</th><th class="text-right cell-actions"></th></tr></thead>
                            <tbody>
                                @foreach($allRules as $i => $rule)
                                    @continue(($rule['kind'] ?? '') === 'block')
                                    <tr wire:key="fw-rule-{{ $i }}-{{ md5(json_encode($rule)) }}">
                                        <td class="font-mono text-strong">
                                            {{ F::portLabel($rule) }}
                                            @if(($rule['app'] ?? '') !== '')<span class="block text-2xs text-subtle font-sans">profile {{ $rule['app'] }}</span>@endif
                                        </td>
                                        <td data-label="Action">
                                            <span class="badge {{ ($rule['action'] ?? '') === 'allow' ? 'badge-green' : (($rule['action'] ?? '') === 'limit' ? 'badge-amber' : 'badge-red') }}">{{ ucfirst((string) ($rule['action'] ?? '?')) }}</span>
                                            @if(($rule['direction'] ?? 'in') === 'out')<span class="badge badge-gray ml-1">out</span>@endif
                                        </td>
                                        <td class="font-mono text-xs" data-label="From">{{ F::fromLabel($rule) }}@if(($rule['interface'] ?? '') !== '')<span class="text-subtle"> on {{ $rule['interface'] }}</span>@endif</td>
                                        <td class="text-xs text-muted whitespace-nowrap at-md" data-label="IP">{{ F::familyLabel($rule['family'] ?? null) }}</td>
                                        <td class="text-right whitespace-nowrap cell-actions">
                                            @if(($rule['managed_by'] ?? '') === 'http3')
                                                <span class="badge badge-neutral" title="HTTP/3's port: it closes when HTTP/3 is turned off, on this page">HTTP/3</span>
                                            @elseif(! empty($rule['protected']))
                                                <span class="badge badge-accent" title="Keeps the server reachable: closed only with Zero Trust — the mesh network in the Zero Trust tab, Cloudflare's lock at the server">Kept open</span>
                                            @elseif($managed = F::managedLabel($rule['managed_by'] ?? null))
                                                <span class="badge badge-neutral" title="{{ $rule['comment'] ?? '' }}">{{ $managed }}</span>
                                            @elseif($canManage && ! empty($rule['removable']))
                                                <button type="button" wire:click="removeRule({{ $i }})" data-confirm="Remove the rule {{ ucfirst((string) ($rule['action'] ?? '')) }} {{ F::portLabel($rule) }} from {{ F::fromLabel($rule) }}?" class="btn btn-ghost btn-sm danger" wire:loading.attr="disabled" wire:target="removeRule">Remove</button>
                                            @elseif(($rule['kind'] ?? '') === 'other')
                                                <span class="text-2xs text-subtle" title="Made at the server with ufw: changed there">ufw</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                @if($sections['rules'] === [])
                                    <tr><td colspan="5" class="text-muted">No rules: with the default policy, nothing comes in.</td></tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card" data-firewall-open>
                    <div class="card-header"><div><h2 class="card-title">Open a port</h2><p class="card-subtitle">To everyone, or to one address or range only.</p></div></div>
                    @if($canManage)
                        <form wire:submit="addRule" class="space-y-3">
                            <div class="grid grid-cols-3 gap-2">
                                <div class="col-span-2">
                                    <label for="fw-port">Port or range</label>
                                    <input id="fw-port" type="text" wire:model="rulePort" placeholder="8080 or 8000:8100" class="font-mono" inputmode="numeric" autocomplete="off">
                                </div>
                                <div>
                                    <label for="fw-proto">Protocol</label>
                                    <select id="fw-proto" wire:model="ruleProto"><option value="tcp">TCP</option><option value="udp">UDP</option></select>
                                </div>
                            </div>
                            @error('rulePort') <p class="field-error">{{ $message }}</p> @enderror
                            @error('ruleProto') <p class="field-error">{{ $message }}</p> @enderror
                            <div>
                                <label for="fw-from">From <span class="text-subtle font-normal">(optional)</span></label>
                                <input id="fw-from" type="text" wire:model="ruleFrom" placeholder="Everyone — or 203.0.113.10, 10.0.0.0/8" class="font-mono" autocomplete="off">
                                @error('ruleFrom') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <button type="submit" class="btn btn-primary w-full" wire:loading.attr="disabled" wire:target="addRule">Open port</button>
                        </form>
                        <p class="field-hint mt-3">A database or a cache port opened to everyone is reachable from the whole Internet: prefer an address.</p>
                    @else
                        <p class="text-muted">Changing the firewall needs Manage access to this server.</p>
                    @endif
                </div>
            </div>

            {{-- ── Blocked addresses ────────────────────────────────── --}}
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="card card-flush lg:col-span-2" data-firewall-blocks>
                    <div class="card-header p-5 mb-0">
                        <div>
                            <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="lock" /> Blocked addresses</h2>
                            <p class="card-subtitle">No port of the server answers them, whatever the rules above allow. Until unblocked — unlike a ban.</p>
                        </div>
                    </div>
                    <ul class="px-5 pb-5">
                        @forelse($sections['blocks'] as $rule)
                            <li class="list-row" wire:key="fw-block-{{ $rule['from'] }}">
                                <span class="font-mono text-strong">{{ $rule['from'] }} <span class="text-2xs text-subtle font-sans">{{ F::familyLabel($rule['family'] ?? null) }}</span></span>
                                @if($canManage && ! empty($rule['removable']))
                                    <button type="button" wire:click="unblock(@js($rule['from']))" data-confirm="Unblock {{ $rule['from'] }}?" class="btn btn-ghost btn-sm" wire:loading.attr="disabled" wire:target="unblock">Unblock</button>
                                @endif
                            </li>
                        @empty
                            <li class="text-muted">No address is blocked.</li>
                        @endforelse
                    </ul>
                </div>
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Block an address</h2></div>
                    @if($canManage)
                        <form wire:submit="blockAddress" class="space-y-3">
                            <input type="text" wire:model="blockAddress" placeholder="198.51.100.23 or 198.51.100.0/24" class="font-mono" aria-label="IP or CIDR" autocomplete="off">
                            @error('blockAddress') <p class="field-error">{{ $message }}</p> @enderror
                            <button type="submit" class="btn btn-danger w-full" wire:loading.attr="disabled" wire:target="blockAddress">Block</button>
                        </form>
                        <p class="field-hint mt-3">The server refuses to block the address this panel calls it from.</p>
                    @else
                        <p class="text-muted">Blocking needs Manage access to this server.</p>
                    @endif
                </div>
            </div>

            {{-- ── Bans: fail2ban + CrowdSec ────────────────────────── --}}
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="card card-flush lg:col-span-2" data-firewall-bans>
                    <div class="card-header p-5 mb-0">
                        <div>
                            <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="warning" /> Banned now</h2>
                            <p class="card-subtitle">Banned for a while by fail2ban — <strong>sshd</strong> after failed SSH logins, <strong>recidive</strong> for a week when an address is banned again and again within a day{{ ! empty($cs['running']) ? ' — and by CrowdSec (its scenarios)' : '' }}. <strong>Lift</strong> takes away every ban of the address; <strong>×</strong> on one of them lifts that one only. A lifted ban starts short again next time.</p>
                        </div>
                        <span class="badge {{ count($bans) ? 'badge-amber' : 'badge-green' }}">{{ count($bans) }}</span>
                    </div>
                    <div class="table-scroll">
                        <table class="table-compact table-stack stack-all">
                            <thead><tr><th>Address</th><th class="at-md">By</th><th class="at-md">Reason</th><th class="text-right cell-actions"></th></tr></thead>
                            <tbody>
                                @forelse($bans as $ban)
                                    <tr wire:key="fw-ban-{{ $ban['ip'] }}">
                                        <td class="font-mono text-strong">{{ $ban['ip'] }}</td>
                                        <td class="text-xs at-md" data-label="By" data-ban-sources>
                                            <span class="flex flex-wrap gap-1">
                                                @foreach($ban['sources'] as $src)
                                                    <span class="badge {{ $src['repeat'] ? 'badge-amber' : 'badge-gray' }} inline-flex items-center gap-1" wire:key="fw-ban-{{ $ban['ip'] }}-{{ $src['from'] }}" data-ban-source="{{ $src['from'] }}">
                                                        {{ $src['label'] }}@if($src['left'] !== '')<span class="text-subtle font-normal">· {{ $src['left'] }}</span>@endif
                                                        @if($canManage && $src['liftable'] && count($ban['sources']) > 1)
                                                            <button type="button" wire:click="unban(@js($ban['ip']), @js($src['from']))" data-confirm="Lift the {{ $src['label'] }} ban of {{ $ban['ip'] }}? Its other bans stay." class="btn btn-ghost btn-icon btn-xs leading-none" title="Lift this ban only" aria-label="Lift the {{ $src['label'] }} ban of {{ $ban['ip'] }}" wire:loading.attr="disabled" wire:target="unban">×</button>
                                                        @endif
                                                    </span>
                                                @endforeach
                                            </span>
                                        </td>
                                        <td class="text-xs text-muted at-md" data-label="Reason">{{ $ban['reason'] ?: '—' }}@if($ban['duration'] !== '')<span class="block text-2xs text-subtle">{{ $ban['duration'] }} left</span>@endif</td>
                                        <td class="text-right cell-actions">
                                            @if($canManage)
                                                <button type="button" wire:click="unban(@js($ban['ip']))" data-confirm="{{ count($ban['sources']) > 1 ? 'Lift every ban of '.$ban['ip'].' ('.implode(', ', array_column($ban['sources'], 'from')).')?' : 'Lift the ban of '.$ban['ip'].'?' }}" class="btn btn-ghost btn-sm" wire:loading.attr="disabled" wire:target="unban">{{ count($ban['sources']) > 1 ? 'Lift all' : 'Lift' }}</button>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted">Nobody is banned right now.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card" data-firewall-attempts>
                    <div class="card-header"><div><h2 class="card-title">SSH login attempts</h2><p class="card-subtitle">Failed SSH logins, within {{ F::duration($f2b['findtime'] ?? null) }}, before fail2ban bans the address for {{ F::duration($f2b['bantime'] ?? null) }} — longer for repeat offenders.</p></div></div>
                    @if($canManage && ! empty($f2b['installed']))
                        <form wire:submit="saveAttempts" class="space-y-3">
                            <div class="flex items-start gap-2">
                                <div class="flex-1">
                                    <label for="fw-attempts">Failed logins → ban</label>
                                    <input id="fw-attempts" type="number" min="1" max="100" wire:model="attempts" class="font-mono">
                                    @error('attempts') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                                <button type="submit" class="btn btn-primary field-action" wire:loading.attr="disabled" wire:target="saveAttempts">Save</button>
                            </div>
                        </form>
                        <p class="field-hint mt-3">
                            Default {{ $f2b['attempts_default'] ?? 3 }}.
                            @if(($f2b['attempts_custom'] ?? null) !== null)
                                <button type="button" wire:click="defaultAttempts" class="text-link">Back to the default</button>
                            @endif
                        </p>
                        @if(! empty($f2b['attempts_pending']))
                            <x-cipi::alert type="warn" class="mt-3">Saved as {{ $f2b['attempts_custom'] }}, but fail2ban still runs with {{ $f2b['attempts'] }}: restart it from the Services tab.</x-cipi::alert>
                        @endif
                    @elseif(empty($f2b['installed']))
                        <p class="text-muted">fail2ban is not installed on this server.</p>
                    @else
                        <p class="text-2xl font-semibold text-strong">{{ $f2b['attempts'] ?? '—' }}</p>
                    @endif
                    @if(! empty($f2b['installed']) && empty($f2b['running']))
                        <x-cipi::alert type="danger" class="mt-3">fail2ban is not running: nobody is being banned. Restart it from the Services tab.</x-cipi::alert>
                    @endif
                </div>
            </div>

            {{-- ── The visitor's address behind Cloudflare ──────────── --}}
            <div class="card" data-firewall-real-ip>
                <div class="card-header">
                    <div>
                        <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="globe" /> Cloudflare real IP</h2>
                        <p class="card-subtitle">For domains proxied by Cloudflare (the orange cloud): nginx, the logs, fail2ban, CrowdSec and the apps see the visitor instead of Cloudflare. Only requests from Cloudflare's ranges are believed, so the header cannot be forged from anywhere else; domains not behind Cloudflare are unaffected.</p>
                    </div>
                    @if($rip !== null)
                        <span class="badge {{ ! empty($rip['enabled']) ? 'badge-green' : 'badge-gray' }}">{{ ! empty($rip['enabled']) ? 'On' : 'Off' }}</span>
                    @endif
                </div>

                @if($rip === null)
                    <p class="text-sm text-muted" data-real-ip-unsupported>Not available on this server yet: update Cipi on it (<code>sudo cipi self-update</code>). Until then it is turned on at the server with <code>sudo cipi nginx real-ip cloudflare</code>.</p>
                @elseif(($rip['kept_by'] ?? null) === 'other')
                    <x-cipi::alert type="info">nginx already has a <code>real_ip</code> configuration Cipi did not write (<code>set_real_ip_from</code> in /etc/nginx): it is changed at the server, not here.</x-cipi::alert>
                @elseif(! empty($rip['enabled']))
                    <dl class="kv mb-4">
                        <dt>Header</dt><dd class="font-mono">{{ $rip['header'] ?? 'CF-Connecting-IP' }}</dd>
                        <dt>Trusted ranges</dt><dd>{{ (int) ($rip['ranges'] ?? 0) }} @if(! empty($rip['refreshed_at']))<span class="text-muted">· fetched {{ \CipiGui\Support\Clock::format($rip['refreshed_at']) }}</span>@endif @if(! empty($rip['nightly_refresh']))<span class="block text-xs text-muted">Fetched again every night.</span>@endif</dd>
                        <dt>Kept by</dt><dd>{{ match ($rip['kept_by'] ?? null) { 'zero-trust' => 'Zero Trust', 'both' => 'This setting and Zero Trust', default => 'This setting' } }}</dd>
                    </dl>
                    <p class="text-xs text-muted mb-4">PHP-FPM apps read the visitor as <code>REMOTE_ADDR</code> (<code>$request->ip()</code>, no TrustProxies change); Octane and Node apps in <code>X-Forwarded-For</code>. A firewall ban stops direct connections only: a visitor who comes through Cloudflare is blocked at Cloudflare.</p>
                    @if(in_array($rip['kept_by'] ?? null, ['zero-trust', 'both'], true))
                        <x-cipi::alert type="info" class="mb-4">Zero Trust needs it: it stays on until Zero Trust is disabled.</x-cipi::alert>
                    @endif
                    @if($canManage)
                        <div class="flex flex-wrap justify-end gap-2">
                            <button type="button" wire:click="refreshRealIp" class="btn btn-secondary" wire:loading.attr="disabled" wire:target="refreshRealIp,enableRealIp,disableRealIp"><x-cipi::icon name="refresh" /> Fetch the ranges again</button>
                            @if(! empty($rip['can_disable']))
                                <button type="button" wire:click="disableRealIp"
                                    data-confirm="{{ ! empty($rip['bans_active'])
                                        ? 'Turn Cloudflare real IP off? With a domain still proxied by Cloudflare, every visitor becomes one of Cloudflare\'s addresses again, and fail2ban or CrowdSec could ban Cloudflare itself — taking those sites down. Set those domains to DNS only in Cloudflare first.'
                                        : 'Turn Cloudflare real IP off? Domains proxied by Cloudflare will show Cloudflare\'s addresses again, in the logs and in the apps.' }}"
                                    class="btn btn-ghost danger" wire:loading.attr="disabled" wire:target="refreshRealIp,enableRealIp,disableRealIp">Turn off</button>
                            @endif
                        </div>
                    @endif
                @else
                    <p class="text-sm text-soft mb-4">Off: nginx sees the address of each connection — for a domain behind Cloudflare's proxy, one of Cloudflare's, so every visitor looks alike and a ban would hit Cloudflare. Turning it on fetches Cloudflare's public ranges (no token needed), tells nginx to trust <code>CF-Connecting-IP</code> from them only, and keeps fail2ban and CrowdSec from ever banning them. Tested with <code>nginx -t</code> first: refused, nothing changes.</p>
                    @if($canManage)
                        <button type="button" wire:click="enableRealIp" data-confirm="Take the visitor's address from Cloudflare for requests coming from Cloudflare's ranges? nginx reloads." class="btn btn-primary" wire:loading.attr="disabled" wire:target="enableRealIp"><x-cipi::icon name="power" /> Turn on</button>
                    @else
                        <p class="text-muted text-sm">Changing it needs Manage access to this server.</p>
                    @endif
                @endif
            </div>

            {{-- ── HTTP/2 and HTTP/3 ────────────────────────────────── --}}
            <div class="card" data-firewall-protocols>
                <div class="card-header">
                    <div>
                        <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="bolt" /> HTTP/2 and HTTP/3</h2>
                        <p class="card-subtitle">Off until you turn them on, each for the whole server. Off, the sites answer HTTP/1.1 over TLS and nginx's HTTP/2 and HTTP/3 code cannot be reached at all; on, a page loads over fewer and faster connections — HTTP/3 most of all on phones and unsteady networks.</p>
                    </div>
                </div>

                @if($protocols === null)
                    <p class="text-sm text-muted" data-protocols-unsupported>Not available on this server yet: update Cipi on it (<code>sudo cipi self-update</code>).</p>
                @else
                    @php
                        $h2 = $protocols['http2'];
                        $h3 = $protocols['http3'];
                        $lockedBy = $h3['holders'] !== [] ? implode(' and ', $h3['holders']) : null;
                    @endphp
                    @if($protocols['blocked'] !== null)
                        <x-cipi::alert type="warn" class="mb-4" data-protocols-blocked>{{ $protocols['blocked'] }} Neither is turned on until nginx is updated, at the server: <code>sudo cipi nginx upgrade</code>.</x-cipi::alert>
                    @endif
                    @if($protocols['unattended'])
                        <x-cipi::alert type="warn" class="mb-4" data-protocols-unattended>nginx's nightly update is off on this server: with {{ $h2['enabled'] && $h3['enabled'] ? 'HTTP/2 and HTTP/3' : ($h3['enabled'] ? 'HTTP/3' : 'HTTP/2') }} on, its next security fixes wait for someone to install them. Turn it back on at the server: <code>sudo cipi autoupdate on nginx</code>.</x-cipi::alert>
                    @endif
                    <ul>
                        <li class="list-row items-start" data-protocol="http2">
                            <div class="flex-1 min-w-0" style="min-width: 16rem;">
                                <p class="flex items-center gap-2 font-semibold text-strong">HTTP/2 <span class="badge {{ $h2['enabled'] ? 'badge-green' : 'badge-gray' }}">{{ $h2['enabled'] ? 'On' : 'Off' }}</span></p>
                                @if($h2['enabled'])
                                    <p class="text-sm text-soft mt-1">Every HTTPS site of this server answers it: the apps, the panel and its API. A browser that does not ask for it gets HTTP/1.1.</p>
                                @elseif(! $h2['available'])
                                    <p class="text-sm text-soft mt-1" data-protocol-unavailable>{{ $h2['reason'] ?? 'The nginx of this server cannot do it.' }}</p>
                                @else
                                    <p class="text-sm text-soft mt-1">Turned on, every HTTPS site of this server answers it: the apps, the panel and its API. A browser that does not ask for it gets HTTP/1.1, as now.</p>
                                @endif
                                @if($h2['elsewhere'] !== [])
                                    <p class="text-xs text-muted mt-1">Also turned on in configuration Cipi did not write: <span class="font-mono break-words">{{ implode(', ', $h2['elsewhere']) }}</span> — that is changed at the server.</p>
                                @endif
                            </div>
                            @if($canManage)
                                @if($h2['enabled'])
                                    <button type="button" wire:click="setProtocol('http2', false)" data-confirm="Turn HTTP/2 off? The sites go back to HTTP/1.1 over TLS.{{ $h3['enabled'] ? ' HTTP/3 stays on.' : '' }}" class="btn btn-ghost danger" wire:loading.attr="disabled" wire:target="setProtocol">Turn off</button>
                                @elseif($h2['can_enable'])
                                    <button type="button" wire:click="setProtocol('http2', true)" data-confirm="Turn HTTP/2 on for every HTTPS site of this server? nginx is tested first, then reloads." class="btn btn-primary" wire:loading.attr="disabled" wire:target="setProtocol"><x-cipi::icon name="power" /> Turn on</button>
                                @endif
                            @endif
                        </li>
                        <li class="list-row items-start" data-protocol="http3">
                            <div class="flex-1 min-w-0" style="min-width: 16rem;">
                                <p class="flex items-center gap-2 font-semibold text-strong">HTTP/3 <span class="badge {{ $h3['enabled'] ? ($h3['port'] === 'closed' ? 'badge-red' : 'badge-green') : 'badge-gray' }}">{{ $h3['enabled'] ? 'On' : 'Off' }}</span></p>
                                @if($h3['enabled'])
                                    <p class="text-sm text-soft mt-1">{{ $h3['vhosts'] }} of {{ $h3['https_vhosts'] }} {{ $h3['https_vhosts'] === 1 ? 'app' : 'apps' }} on HTTPS {{ $h3['vhosts'] === 1 ? 'answers' : 'answer' }} it, over QUIC on 443/udp. An app answers it from the moment it has a certificate; the panel and its API stay on TCP.</p>
                                    @if($h3['without'] !== [])
                                        <p class="text-xs text-muted mt-1">Left without it: <span class="font-mono">{{ implode(', ', $h3['without']) }}</span> — {{ count($h3['without']) === 1 ? 'its vhost is' : 'their vhosts are' }} not written the way Cipi writes them.</p>
                                    @endif
                                    @if($h3['port'] === 'open')
                                        <p class="text-xs text-muted mt-1">443/udp is open in this firewall.</p>
                                    @elseif($h3['port'] === 'held')
                                        <p class="text-xs text-muted mt-1" data-protocol-held>443/udp is closed with 80/443, which Zero Trust keeps to {{ $lockedBy }}: it opens with them at the unlock. Behind Cloudflare, visitors get HTTP/3 from Cloudflare.</p>
                                    @elseif($h3['port'] === 'unfiltered')
                                        <p class="text-xs text-muted mt-1">No firewall is active on this server: nothing here filters 443/udp.</p>
                                    @else
                                        <x-cipi::alert type="danger" class="mt-3" data-protocol-closed>443/udp is closed in this firewall: HTTP/3 cannot be reached. <em>Check it again</em> opens it.</x-cipi::alert>
                                    @endif
                                    @if(! $h2['enabled'])
                                        <p class="text-xs text-muted mt-1">HTTP/2 is off: a visitor whose network blocks UDP gets HTTP/1.1. The two are usually on together.</p>
                                    @endif
                                @elseif(! $h3['available'])
                                    <p class="text-sm text-soft mt-1" data-protocol-unavailable>{{ $h3['reason'] ?? 'The nginx of this server cannot do it.' }}</p>
                                @else
                                    <p class="text-sm text-soft mt-1">Turned on, every app with a certificate answers it over QUIC, on 443/udp — opened in this firewall — and tells browsers so: a browser uses it from its second request. The panel and its API stay on TCP.</p>
                                    @if($lockedBy !== null)
                                        <p class="text-xs text-muted mt-1" data-protocol-held>Zero Trust keeps 80/443 to {{ $lockedBy }}: 443/udp would stay closed with them.</p>
                                    @endif
                                @endif
                                @if($h3['elsewhere'] !== [])
                                    <p class="text-xs text-muted mt-1">QUIC is already set up in configuration Cipi did not write: <span class="font-mono break-words">{{ implode(', ', $h3['elsewhere']) }}</span> — that is changed at the server, not here.</p>
                                @endif
                            </div>
                            @if($canManage)
                                @if($h3['enabled'])
                                    <div class="flex flex-wrap justify-end gap-2">
                                        @if($protocols['blocked'] === null && ($h3['port'] === 'closed' || $h3['without'] !== []))
                                            <button type="button" wire:click="setProtocol('http3', true)" class="btn btn-secondary" wire:loading.attr="disabled" wire:target="setProtocol"><x-cipi::icon name="refresh" /> Check it again</button>
                                        @endif
                                        <button type="button" wire:click="setProtocol('http3', false)" data-confirm="Turn HTTP/3 off? 443/udp is closed and the apps answer over TCP only." class="btn btn-ghost danger" wire:loading.attr="disabled" wire:target="setProtocol">Turn off</button>
                                    </div>
                                @elseif($h3['can_enable'])
                                    <button type="button" wire:click="setProtocol('http3', true)" data-confirm="Turn HTTP/3 on for every app with a certificate? 443/udp is opened in the firewall; nginx is tested first, then reloads." class="btn btn-primary" wire:loading.attr="disabled" wire:target="setProtocol"><x-cipi::icon name="power" /> Turn on</button>
                                @endif
                            @endif
                        </li>
                    </ul>
                    <p class="text-xs text-muted mt-3">A firewall in front of the server — your provider's — has to let 443/udp through too. A domain proxied by Cloudflare gets HTTP/2 and HTTP/3 from Cloudflare, on or off here. Every change is tested with <code>nginx -t</code> first: refused, nothing changes.</p>
                    @if(! $canManage)
                        <p class="text-muted text-sm mt-2">Changing them needs Manage access to this server.</p>
                    @endif
                @endif
            </div>
            {{-- ── Names under another app's wildcard ───────────────── --}}
            @if($wildcards !== null)
                @php $held = array_values(array_filter((array) ($wildcards['names'] ?? []), fn ($h) => is_array($h) && ! empty($h['name']))); @endphp
                <div class="card" data-firewall-wildcards>
                    <div class="card-header">
                        <div>
                            <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="shield" /> Names under another app's wildcard</h2>
                            <p class="card-subtitle">With <code>*.example.com</code> on one app and <code>crm.example.com</code> on another, nginx answers <code>https://crm.example.com</code> with the wildcard's app for as long as crm has no certificate of its own. Cipi refuses those requests instead, until the name has HTTPS.</p>
                        </div>
                        @if($canManage)
                            <button type="button" wire:click="syncWildcards" class="btn btn-ghost btn-sm" title="Write the guard again from what nginx loads: for a vhost changed by hand">Check again</button>
                        @endif
                    </div>
                    @if(count($held) === 0)
                        <p class="text-sm text-muted" data-wildcards-none>None held: every name under a wildcard answers where the wildcard does.</p>
                    @else
                        <div class="table-scroll">
                            <table class="table-stack stack-all">
                                <thead><tr><th>Name</th><th>Under</th><th class="at-md">Refused on</th><th class="cell-actions"></th></tr></thead>
                                <tbody>
                                    @foreach($held as $name)
                                        @php
                                            $on = array_filter([! empty($name['https']) ? 'HTTPS' : null, ! empty($name['http3']) ? 'HTTP/3' : null]);
                                            $families = (array) ($name['sockets'] ?? []);
                                            $oneFamily = (in_array('tcp4', $families, true) xor in_array('tcp6', $families, true)) || (in_array('quic4', $families, true) xor in_array('quic6', $families, true));
                                        @endphp
                                        <tr wire:key="held-{{ $name['name'] }}">
                                            <td class="font-mono text-xs text-strong">{{ $name['name'] }}@if(! empty($name['app']))<span class="block text-2xs text-subtle font-sans">app {{ $name['app'] }}</span>@endif</td>
                                            <td class="font-mono text-xs" data-label="Under">{{ $name['wildcard'] ?? '—' }}@if(! empty($name['wildcard_app']))<span class="block text-2xs text-subtle font-sans">app {{ $name['wildcard_app'] }}</span>@endif</td>
                                            <td class="at-md" data-label="Refused on">
                                                @if($oneFamily)
                                                    <span class="badge badge-amber" title="Its vhost listens on one address family only there: a vhost edited by hand">{{ implode(', ', $families) }}</span>
                                                @else
                                                    @foreach($on as $where)<span class="badge badge-amber">{{ $where }}</span> @endforeach
                                                @endif
                                            </td>
                                            <td class="text-right cell-actions">
                                                @if(! empty($name['https']) && ! empty($name['app']))
                                                    <a href="{{ route('cipi-gui.apps.show', ['name' => $name['app'], 'server' => $serverId]) }}" class="btn btn-ghost btn-sm">Install its certificate</a>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="field-hint mt-3">Plain HTTP always reaches the right app. A name leaves this list by itself once its app has a certificate.</p>
                    @endif
                </div>
            @endif

            {{-- ── CrowdSec ─────────────────────────────────────────── --}}
            <div class="card" data-firewall-crowdsec>
                <div class="card-header">
                    <div>
                        <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="signal" /> CrowdSec</h2>
                        <p class="card-subtitle">Optional, next to fail2ban: reads the SSH and nginx logs, bans what its scenarios and the community recognise, through a firewall bouncer. Not a WAF.</p>
                    </div>
                    @if(! empty($cs['installed']))
                        <span class="badge {{ ! empty($cs['running']) ? 'badge-green' : 'badge-red' }}">{{ ! empty($cs['running']) ? 'Running' : 'Stopped' }}</span>
                    @else
                        <span class="badge badge-gray">Off</span>
                    @endif
                </div>

                @if(empty($cs['installed']))
                    @if(! empty($cs['enable_blockers']))
                        <x-cipi::alert type="warn" class="mb-4" title="This server cannot take CrowdSec now" data-crowdsec-blockers>
                            <ul class="space-y-1">@foreach($cs['enable_blockers'] as $why)<li>{{ $why }}</li>@endforeach</ul>
                        </x-cipi::alert>
                    @endif
                    <p class="text-sm text-soft mb-4">Enabling installs the engine and a firewall bouncer, allowlists private networks, Let's Encrypt, the GitHub/GitLab/Bitbucket webhooks and this panel's address, and starts a rescue listener whose one-shot link is mailed to the server's notification address. It takes a few minutes and about {{ $cs['ram_required_mb'] ?? 512 }} MB of RAM ({{ $cs['ram_available_mb'] ?? '?' }} MB free).</p>
                    @if($canManage && $csKnowsRescue)
                        <div class="mb-4 space-y-2" data-crowdsec-no-rescue>
                            <label class="check"><input type="checkbox" wire:model.live="csNoRescue"> Without the rescue listener — no extra port, no link in the mailbox</label>
                            @if($csNoRescue)
                                <div class="text-sm text-soft pl-6 space-y-2">
                                    <p>A CrowdSec ban drops every packet from an address. Without the rescue, the way back after one is:</p>
                                    <ul class="list-disc pl-5 space-y-1" data-crowdsec-recovery>
                                        @foreach($csRecovery as $way)
                                            <li wire:key="cs-way-{{ $loop->index }}">{{ $way['detail'] }}</li>
                                        @endforeach
                                        <li>this panel: its address goes on the allowlist, and from another server it can lift a ban</li>
                                    </ul>
                                    <label class="check"><input type="checkbox" wire:model="csConsoleAccess"> The provider's console is my way back too</label>
                                </div>
                            @endif
                        </div>
                    @endif
                    @if($canManage)
                        <button type="button" wire:click="enableCrowdsec" data-confirm="Install and enable CrowdSec on this server{{ $csNoRescue && $csKnowsRescue ? ', without the rescue listener' : '' }}? It takes a few minutes." class="btn btn-primary" @disabled(! empty($cs['enable_blockers']) || $jobRunning)><x-cipi::icon name="power" /> Enable CrowdSec</button>
                    @endif
                @else
                    <dl class="kv mb-4">
                        <dt>Bouncer</dt><dd>{{ $cs['bouncer'] ?? '—' }}@if(($cs['mode'] ?? '') !== '') <span class="text-muted">· {{ $cs['mode'] }}</span>@endif</dd>
                        <dt>Decisions</dt><dd>{{ count((array) ($cs['decisions'] ?? [])) }} — in <em>Banned now</em> above</dd>
                        @if(! empty($cs['rescue_off']))
                            <dt>Rescue</dt><dd data-crowdsec-rescue="off">Off <span class="text-muted">· no port, no token</span>
                                <span class="block text-xs text-muted">@if($csRecovery !== [])The way back after a ban: {{ implode('; ', array_column($csRecovery, 'detail')) }}.@elseif(! empty($cs['rescue_console_access']))The way back after a ban: the provider's console.@else<span class="text-warn">No way back after a ban was found: a mesh network, SSH through the tunnel, or an address on the allowlist below.</span>@endif</span></dd>
                        @else
                            <dt>Rescue</dt><dd data-crowdsec-rescue="{{ $cs['rescue'] ?? '' }}">{{ $cs['rescue'] ?? '—' }}@if(! empty($cs['rescue_port'])) <span class="text-muted">· port {{ $cs['rescue_port'] }}</span>@endif <span class="block text-xs text-muted">Break-glass, at the server only: <code>sudo cipi crowdsec rescue token</code></span></dd>
                        @endif
                    </dl>
                    @if($canManage && $csKnowsRescue)
                        <div class="mb-4 p-4 rounded-lg bg-raised space-y-2" data-crowdsec-rescue-switch>
                            @if(! empty($cs['rescue_off']))
                                <p class="text-sm text-soft">The rescue listener is a TLS port on the server that, with the one-shot link mailed to the notification address, lifts a ban on whoever opens it. It is off by your choice, and stays off through updates.</p>
                                <button type="button" wire:click="crowdsecRescueOn" data-confirm="Turn the rescue listener on? It opens a port in 47000–47999 and mails a new one-shot link to the server's notification address." class="btn btn-secondary btn-sm" wire:loading.attr="disabled" wire:target="crowdsecRescueOn">Turn the rescue on</button>
                            @else
                                <p class="text-sm text-soft">Without the rescue listener the server has no extra port and no link in the mailbox; after a ban you come back another way: @if($csRecovery !== []){{ implode('; ', array_column($csRecovery, 'detail')) }}.@else none was found — a mesh network, SSH through the Cloudflare Tunnel, or an address on the allowlist below would be one.@endif</p>
                                @if($csRecovery === [])
                                    <label class="check"><input type="checkbox" wire:model="csConsoleAccess"> The provider's console is my way back</label>
                                @endif
                                <button type="button" wire:click="crowdsecRescueOff" data-confirm="Turn the rescue listener off? Its port closes and the link in earlier mails stops working. The server refuses without another way back after a ban." class="btn btn-secondary btn-sm" wire:loading.attr="disabled" wire:target="crowdsecRescueOff">Turn the rescue off</button>
                            @endif
                        </div>
                    @endif
                    @if(! empty($cs['running']) && ($cs['bouncer'] ?? '') !== 'running')
                        <x-cipi::alert type="danger" class="mb-4">The engine is up but the bouncer is not: its decisions are not enforced. Restart <code>crowdsec-firewall-bouncer</code> from the Services tab.</x-cipi::alert>
                    @endif

                    <p class="label">Never banned <span class="text-subtle font-normal">— besides localhost, private networks, Let's Encrypt and the Git webhooks</span></p>
                    <ul class="mb-4">
                        @forelse((array) ($cs['allowlist'] ?? []) as $net)
                            <li class="list-row" wire:key="cs-allow-{{ $net }}">
                                <span class="font-mono text-strong">{{ $net }}</span>
                                @if($canManage)
                                    <button type="button" wire:click="crowdsecUnallow(@js($net))" data-confirm="Let CrowdSec ban {{ $net }} again?" class="btn btn-ghost btn-sm danger" wire:loading.attr="disabled" wire:target="crowdsecUnallow">Remove</button>
                                @endif
                            </li>
                        @empty
                            <li class="text-muted text-sm">No address of your own yet.</li>
                        @endforelse
                    </ul>
                    @if($canManage)
                        <form wire:submit="crowdsecAllow" class="flex flex-wrap items-start gap-2">
                            <div class="flex-1" style="min-width: 14rem;">
                                <input type="text" wire:model="allowAddress" placeholder="Your office: 203.0.113.0/24" class="font-mono" aria-label="IP or CIDR CrowdSec never bans" autocomplete="off">
                                @error('allowAddress') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <button type="submit" class="btn btn-secondary" wire:loading.attr="disabled" wire:target="crowdsecAllow">Never ban it</button>
                        </form>
                        <div class="flex justify-end mt-4">
                            <button type="button" wire:click="disableCrowdsec" data-confirm="Disable CrowdSec? Its firewall rules are flushed and its packages removed; fail2ban stays." class="btn btn-ghost danger" @disabled($jobRunning)>Disable CrowdSec</button>
                        </div>
                    @endif
                @endif
            </div>
        </div>
    @endif

    @include('cipi-gui::partials.job-overlay')
</div>
