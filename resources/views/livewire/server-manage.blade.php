<div wire:init="init" @class(['section-layout' => $server])>
    @if($server)
        @include('cipi-gui::partials.section-nav', $sectionNav)
    @endif
    <div class="min-w-0">
    <x-cipi::page-header :title="$server?->name ?? 'Server'">
        <x-slot:eyebrow><x-cipi::icon name="server" class="h-3.5 w-3.5" /> Server</x-slot:eyebrow>
        <x-slot:meta>
            @if($server)
                @php $machine = \CipiGui\Models\CipiServer::cleanHostname($status['system']['hostname'] ?? null) ?? $server->hostname; @endphp
                @if($machine)<span class="badge badge-accent badge-mono" title="The machine's own name (hostname): what a notification calls this server" data-server-hostname>{{ $machine }}</span> · @endif
                <span class="font-mono text-xs">{{ $server->host }}</span>@if($server->ip) · <x-cipi::copyable :value="$server->ip" label="Copy IP" class="font-mono text-xs" />@endif
                @if(!empty($status['system']['cipi'])) · Cipi {{ $status['system']['cipi'] }}@endif
                @if(!empty($status['system']['api'])) · API {{ $status['system']['api'] }}@endif
            @else
                Connect a server to manage PHP, Node, services, notifications, the firewall and API access.
            @endif
        </x-slot:meta>
        @if($server)
            <x-slot:actions>
                @if($picker->count() > 1)
                    <select class="w-auto" aria-label="Server" wire:change="switchServer($event.target.value)">
                        @foreach($picker as $s)
                            <option value="{{ $s->id }}" @selected($s->id === $server->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                @endif
                <a href="{{ route('cipi-gui.apps', ['server' => $server->id]) }}" class="btn btn-secondary"><x-cipi::icon name="apps" /> Apps</a>
                <button type="button" wire:click="refresh" class="btn btn-secondary" wire:loading.attr="disabled" wire:target="refresh,setTab">
                    <x-cipi::icon name="refresh" wire:loading.class="animate-spin" wire:target="refresh,setTab" /> Refresh
                </button>
            </x-slot:actions>
        @endif
    </x-cipi::page-header>

    @if(! $server)
        <div class="card">
            <x-cipi::empty icon="servers" title="No server selected">
                <x-slot:actions><a href="{{ route('cipi-gui.servers') }}" class="btn btn-primary">Connect a server</a></x-slot:actions>
            </x-cipi::empty>
        </div>
    @else
        @include('cipi-gui::partials.section-nav-drawer', $sectionNav)

        @if($error)
            <x-cipi::alert type="danger" class="mb-4">{{ $error }}</x-cipi::alert>
        @endif

        @unless($canManage)
            <x-cipi::alert type="info" class="mb-4">Read-only: your access lets you look at this server, not change it.</x-cipi::alert>
        @endunless

        @if(($loaded[$activeTab] ?? false) && $activeTab !== 'backups' && ! ($unsupported[$activeTab] ?? false) && ($tabError[$activeTab] ?? '') !== '')
            {{-- The read failed: what follows is empty because of that, not because the server has nothing. --}}
            <x-cipi::alert type="danger" class="mb-4" title="This section could not be read" data-tab-error>
                What is shown below is not what the server holds.
                <p class="mt-2">The server answered: <span class="font-mono text-xs break-words">{{ $tabError[$activeTab] }}</span></p>
                <p class="mt-3"><button type="button" wire:click="refresh" class="btn btn-secondary btn-sm" wire:loading.attr="disabled" wire:target="refresh"><x-cipi::icon name="refresh" /> Try again</button></p>
            </x-cipi::alert>
        @endif

        @if(! ($loaded[$activeTab] ?? false))
            {{-- The page is sent before the server is asked (wire:init): this is what shows meanwhile. --}}
            <div class="card" data-tab-loading aria-busy="true">
                <div class="space-y-3">
                    <div class="skeleton h-4 w-40"></div>
                    <div class="skeleton h-4 w-full"></div>
                    <div class="skeleton h-4 w-3/4"></div>
                    <div class="skeleton h-4 w-1/2"></div>
                </div>
                <p class="sr-only">Loading {{ $tabs[$activeTab] ?? 'this section' }} from the server…</p>
            </div>
        @elseif($unsupported[$activeTab] ?? false)
            <x-cipi::alert type="warn" title="Not available on this server">
                This section needs a newer Cipi API or a token with the matching abilities.
                Run <code>sudo cipi self-update &amp;&amp; sudo cipi api update</code> on the server and recreate the token from
                <a href="{{ route('cipi-gui.servers') }}" class="text-link">Connections</a>.
                @if($activeTab === 'backups') (abilities <code>backups-view</code> and <code>backups-manage</code>) @elseif($activeTab === 'domain') (abilities <code>apps-view</code> and <code>nginx-manage</code>) @elseif($activeTab === 'certificates') (ability <code>ssl-manage</code>) @elseif($activeTab === 'metrics') (abilities <code>metrics-view</code> and <code>metrics-manage</code>) @elseif($activeTab === 'smtp') (abilities <code>smtp-view</code> and <code>smtp-manage</code>, or <code>notifications-view</code> and <code>notifications-manage</code>) @elseif($activeTab === 'audit') (ability <code>audit-view</code>: a token made before the audit trail existed does not have it) @endif
                @if(($unsupportedReason[$activeTab] ?? '') !== '')
                    <p class="mt-2" data-tab-reason>The server answered: <span class="font-mono text-xs break-words">{{ $unsupportedReason[$activeTab] }}</span></p>
                @endif
                <p class="mt-3"><button type="button" wire:click="refresh" class="btn btn-secondary btn-sm" wire:loading.attr="disabled" wire:target="refresh"><x-cipi::icon name="refresh" /> Check again</button></p>
            </x-cipi::alert>
        @elseif($activeTab === 'backups' && ($tabError['backups'] ?? '') !== '')
            {{-- A read that failed is not a server without backups: no empty state here. --}}
            <x-cipi::alert type="danger" title="The backup status could not be read" data-tab-error>
                The server did not return its backup status, so nothing is shown rather than a guess.
                <p class="mt-2">The server answered: <span class="font-mono text-xs break-words">{{ $tabError['backups'] }}</span></p>
                <p class="mt-2">What the panel asks for is <code>sudo cipi backup status --json</code>, run by the API on the server. To read the same there:
                    <code>sudo -u www-data sudo -n /usr/local/bin/cipi backup status --json</code></p>
                <p class="mt-3"><button type="button" wire:click="refresh" class="btn btn-secondary btn-sm" wire:loading.attr="disabled" wire:target="refresh"><x-cipi::icon name="refresh" /> Try again</button></p>
            </x-cipi::alert>
        @elseif($activeTab === 'overview')
            @php
                $sys = $status['system'] ?? [];
                $res = $status['resources'] ?? [];
                $disk = $res['disk'] ?? [];
                $cpu = (int) ($res['cpu']['usage_percent'] ?? 0);
                $mem = $res['memory'] ?? [];
                $checks = is_array($monitor['checks'] ?? null) ? $monitor['checks'] : [];
                $alerts = array_filter($checks, fn ($c) => in_array($c['state'] ?? null, ['warn', 'crit', 'fail'], true));
                $failingHealth = array_filter($healthChecks, fn ($h) => ($h['state'] ?? null) === 'fail');
            @endphp
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="card">
                    <div class="card-header"><h2 class="card-title">System</h2></div>
                    <dl class="kv">
                        <dt>Name here</dt><dd class="font-semibold text-strong">{{ $server->name }}</dd>
                        <dt>Hostname</dt><dd class="font-mono text-xs">@if(!empty($sys['hostname']))<x-cipi::copyable :value="$sys['hostname']" label="Copy hostname" />@else — @endif</dd>
                        <dt>OS</dt><dd>{{ $sys['os'] ?? '—' }}</dd>
                        <dt>Cipi</dt><dd>{{ $sys['cipi'] ?? '—' }}</dd>
                        <dt>Public IP</dt><dd class="font-mono text-xs">@if($publicIp = $sys['ip'] ?? $server->ip)<x-cipi::copyable :value="$publicIp" label="Copy IP" />@else — @endif</dd>
                        {{-- For the AAAA record of a domain: every vhost listens on IPv6 too (cipi/api 1.44+). --}}
                        @php $publicIpv6 = is_string($sys['ipv6'] ?? null) && filter_var($sys['ipv6'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? $sys['ipv6'] : null; @endphp
                        @if($publicIpv6)
                            <dt>Public IPv6</dt><dd class="font-mono text-xs"><x-cipi::copyable :value="$publicIpv6" label="Copy IPv6" data-server-ipv6 /></dd>
                        @endif
                        <dt>Uptime</dt><dd>{{ isset($sys['uptime']) ? preg_replace('/^up\s+/', '', $sys['uptime']) : '—' }}</dd>
                        <dt>Apps</dt><dd><a href="{{ route('cipi-gui.apps', ['server' => $server->id]) }}" class="text-link">{{ $status['apps'] ?? 0 }}</a></dd>
                    </dl>
                </div>
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Resources</h2></div>
                    <div class="space-y-4">
                        <div>
                            <div class="metric-row"><span class="stat-label">CPU</span><span class="stat-value-sm tabular-nums">{{ $cpu }}%</span></div>
                            <div class="progress-bar"><div class="progress-fill {{ $cpu >= 90 ? 'is-danger' : ($cpu >= 75 ? 'is-warn' : '') }}" style="width: {{ $cpu }}%"></div></div>
                        </div>
                        <div>
                            @php $mp = (int) ($mem['usage_percent'] ?? 0); @endphp
                            <div class="metric-row"><span class="stat-label">Memory</span><span class="stat-value-sm tabular-nums">{{ $mp }}%</span></div>
                            <div class="progress-bar"><div class="progress-fill {{ $mp >= 90 ? 'is-danger' : ($mp >= 75 ? 'is-warn' : '') }}" style="width: {{ $mp }}%"></div></div>
                            @if(isset($mem['used_mb'], $mem['total_mb']))<p class="stat-meta mt-1">{{ number_format($mem['used_mb']) }} / {{ number_format($mem['total_mb']) }} MB</p>@endif
                        </div>
                        <div>
                            @php $dp = (int) ($disk['usage_percent'] ?? 0); @endphp
                            <div class="metric-row"><span class="stat-label">Disk /</span><span class="stat-value-sm tabular-nums">{{ $dp }}%</span></div>
                            <div class="progress-bar"><div class="progress-fill {{ $dp >= 90 ? 'is-danger' : ($dp >= 80 ? 'is-warn' : '') }}" style="width: {{ $dp }}%"></div></div>
                            <p class="stat-meta mt-1">{{ ($disk['used'] ?? '?').' / '.($disk['total'] ?? '?') }} — <button type="button" wire:click="setTab('disk')" class="text-link">per-app usage →</button></p>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Attention</h2></div>
                    @if(! $alerts && ! $failingHealth)
                        <div class="flex items-center gap-3 text-success"><x-cipi::icon name="check-circle" class="h-5 w-5" /><span>No monitor alerts or failing healthchecks.</span></div>
                    @else
                        <ul class="space-y-2">
                            @foreach($alerts as $check)
                                <li class="flex items-center justify-between gap-2"><span class="font-mono text-xs">monitor · {{ $check['check'] }}</span><span class="badge {{ $this->monitorStateClass($check['state']) }}">{{ $check['state'] }}</span></li>
                            @endforeach
                            @foreach($failingHealth as $h)
                                <li class="flex items-center justify-between gap-2"><a href="{{ route('cipi-gui.apps.show', ['name' => $h['app'], 'server' => $server->id]) }}" class="font-mono text-xs text-link">health · {{ $h['app'] }}</a><span class="badge badge-red">{{ $h['failcount'] ?? 0 }} fails</span></li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="flex flex-wrap gap-2 mt-4 pt-4 border-t">
                        <button type="button" wire:click="setTab('monitor')" class="btn btn-secondary btn-sm">Monitor</button>
                        <button type="button" wire:click="setTab('health')" class="btn btn-secondary btn-sm">Healthchecks</button>
                    </div>
                </div>

                <div class="card card-flush lg:col-span-2">
                    <div class="card-header p-5 mb-0">
                        <h2 class="card-title">Services</h2>
                        <button type="button" wire:click="setTab('services')" class="btn btn-ghost btn-sm">All services →</button>
                    </div>
                    <div class="table-scroll">
                        <table class="table-compact table-fit">
                            <tbody>
                                @foreach(array_slice($services ?: array_map(fn ($n, $s) => ['name' => $n, 'status' => $s, 'since' => null], array_keys($status['services'] ?? []), $status['services'] ?? []), 0, 9) as $svc)
                                    <tr>
                                        <td class="font-mono text-xs text-strong"><span class="dot {{ ($svc['status'] ?? '') === 'running' ? 'dot-green' : 'dot-red' }} mr-2"></span>{{ $svc['name'] }}</td>
                                        <td class="text-xs text-muted">{{ $svc['status'] ?? '' }}@if(!empty($svc['since'])) · since {{ $svc['since'] }}@endif</td>
                                        <td class="text-right">@if($canManage)<button type="button" wire:click="restartService(@js($svc['name']))" data-confirm="Restart {{ $svc['name'] }}?" class="btn btn-ghost btn-xs" @disabled(($svc['status'] ?? '') === 'not_installed')>Restart</button>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h2 class="card-title">PHP-FPM</h2><button type="button" wire:click="setTab('php')" class="btn btn-ghost btn-sm">Manage →</button></div>
                    <ul>
                        @forelse((array) ($status['php'] ?? []) as $row)
                            <li class="list-row"><span class="font-medium">PHP {{ $row['version'] ?? '?' }}</span><span class="text-xs text-muted">{{ $row['pools'] ?? 0 }} {{ \Illuminate\Support\Str::plural('pool', $row['pools'] ?? 0) }} · {{ $row['status'] ?? '' }}</span></li>
                        @empty
                            <li class="text-muted">No PHP information.</li>
                        @endforelse
                    </ul>
                </div>
            </div>

        @elseif($activeTab === 'disk')
            @php
                $fs = is_array($disk['disk'] ?? null) ? $disk['disk'] : [];
                $fsPercent = (int) ($fs['used_percent'] ?? 0);
                $sizeGb = (float) ($fs['size_gb'] ?? 0);
                $diskApps = is_array($disk['apps'] ?? null) ? $disk['apps'] : [];
                $overLimit = count(array_filter($diskApps, fn ($a) => ! empty($a['over_limit'])));
            @endphp
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
                <div class="card">
                    <div class="metric-row"><span class="stat-label">Filesystem {{ $fs['mount'] ?? '/' }}</span><span class="stat-value-sm tabular-nums">{{ $fsPercent }}%</span></div>
                    <div class="progress-bar"><div class="progress-fill {{ $this->diskMeterClass($fsPercent) }}" style="width: {{ min(100, $fsPercent) }}%"></div></div>
                    <p class="stat-meta mt-1 tabular-nums">{{ number_format((float) ($fs['used_gb'] ?? 0), 2) }} / {{ number_format($sizeGb, 2) }} GB used · {{ number_format((float) ($fs['free_gb'] ?? 0), 2) }} GB free</p>
                </div>
                <div class="card">
                    <p class="stat-label">All apps</p>
                    <p class="stat-value mt-1 tabular-nums">{{ number_format((float) ($disk['apps_total_gb'] ?? 0), 2) }} GB</p>
                    <p class="stat-meta {{ $overLimit ? 'text-danger' : '' }}">{{ $disk['apps_percent'] ?? 0 }}% of the disk · {{ count($diskApps) }} {{ \Illuminate\Support\Str::plural('app', count($diskApps)) }}{{ $overLimit ? ' · '.$overLimit.' over the limit' : '' }}</p>
                </div>
                <div class="card">
                    <p class="stat-label">Everything else</p>
                    <p class="stat-value mt-1 tabular-nums">{{ number_format((float) ($disk['other_gb'] ?? 0), 2) }} GB</p>
                    <p class="stat-meta">{{ $disk['other_percent'] ?? 0 }}% — system, packages, logs, local backups, other databases</p>
                </div>
            </div>

            <div class="card card-flush mb-4">
                <div class="card-header p-5 mb-0">
                    <div>
                        <h2 class="card-title">Apps</h2>
                        <p class="card-subtitle">Files are the app home (releases, shared storage, logs); the database is the one named after the app, plus <code>DB_DATABASE</code> of <code>shared/.env</code> when it points elsewhere. Largest first, as a share of the {{ number_format($sizeGb, 2) }} GB on {{ $fs['mount'] ?? '/' }}.</p>
                    </div>
                </div>
                <div class="table-scroll">
                    <table class="table-stack stack-all">
                        <thead><tr><th>App</th><th class="text-right at-md">Files</th><th class="text-right at-md">Database</th><th class="text-right">Total</th><th class="at-lg">Disk</th><th class="at-lg">Limit</th></tr></thead>
                        <tbody>
                            @forelse($diskApps as $row)
                                @php
                                    $limit = is_numeric($row['limit_gb'] ?? null) ? $row['limit_gb'] + 0 : null;
                                    $limitPercent = $limit !== null ? (int) ($row['limit_percent'] ?? 0) : null;
                                    $share = (float) ($row['percent'] ?? 0);
                                @endphp
                                <tr wire:key="disk-app-{{ $row['app'] }}">
                                    <td><a href="{{ route('cipi-gui.apps.show', ['name' => $row['app'], 'server' => $server->id]) }}" class="row-link font-mono">{{ $row['app'] }}</a></td>
                                    <td class="text-right tabular-nums at-md" data-label="Files">{{ $this->diskSize($row['files_kb'] ?? null, $row['files_gb'] ?? 0) }}</td>
                                    <td class="text-right tabular-nums at-md" data-label="Database">{{ $this->diskSize($row['database_kb'] ?? null, $row['database_gb'] ?? 0) }}</td>
                                    <td class="text-right tabular-nums text-strong" data-label="Total">{{ $this->diskSize($row['total_kb'] ?? null, $row['total_gb'] ?? 0) }}</td>
                                    <td class="at-lg" style="min-width: 8rem" data-label="Disk">
                                        <div class="metric-row"><span class="text-xs tabular-nums">{{ number_format($share, 1) }}%</span></div>
                                        <div class="progress-bar"><div class="progress-fill" style="width: {{ min(100, $share) }}%"></div></div>
                                    </td>
                                    <td class="at-lg" data-label="Limit">
                                        @if($limit === null)
                                            <span class="text-muted">—</span>
                                        @elseif(! empty($row['over_limit']))
                                            <span class="badge badge-red tabular-nums">{{ $limit }} GB · {{ $limitPercent }}% · over</span>
                                        @elseif($limitPercent >= 90)
                                            <span class="badge badge-amber tabular-nums">{{ $limit }} GB · {{ $limitPercent }}%</span>
                                        @else
                                            <span class="badge badge-neutral tabular-nums">{{ $limit }} GB · {{ $limitPercent }}%</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-muted">No apps yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card-footer">
                    <p class="text-xs text-muted">Measured when this tab opens. Soft limit per app: <code>sudo cipi app limits &lt;app&gt; --disk=&lt;GB&gt;</code> on the host — the monitor check <code>app_disk</code> warns at 90% and alerts when over; nothing is blocked.</p>
                    <button type="button" wire:click="refresh" class="btn btn-secondary btn-sm" wire:loading.attr="disabled" wire:target="refresh"><x-cipi::icon name="refresh" wire:loading.class="animate-spin" wire:target="refresh" /> Measure again</button>
                </div>
            </div>

            @if($diskDbsError)
                <x-cipi::alert type="warning" class="mb-4">Database sizes: {{ $diskDbsError }}</x-cipi::alert>
            @endif
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                @forelse($diskDbs as $engine)
                    @php
                        $kind = $engine['engine'] ?? '';
                        $isValkey = $kind === 'valkey';
                        $isSearch = $kind === 'meilisearch';
                        $items = is_array($engine['databases'] ?? null) ? $engine['databases'] : [];
                    @endphp
                    <div class="card card-flush" wire:key="disk-engine-{{ $kind }}">
                        <div class="card-header p-5 mb-0">
                            <div>
                                <h2 class="card-title">{{ $this->engineLabel($kind) }}</h2>
                                <p class="card-subtitle">{{ count($items) }} {{ \Illuminate\Support\Str::plural($isSearch ? 'index' : 'database', count($items)) }}{{ !empty($engine['note']) ? ' · '.$engine['note'] : '' }}</p>
                            </div>
                            @if(isset($engine['on_disk_mb']))<span class="badge badge-neutral tabular-nums">{{ $this->diskMb($engine['on_disk_mb']) }} on disk</span>@endif
                        </div>
                        <div class="table-scroll">
                        <table class="table-compact table-fit">
                            <thead><tr><th>{{ $isSearch ? 'Index' : 'Database' }}</th>@if($isValkey)<th class="text-right">Keys</th>@elseif($isSearch)<th class="text-right">Documents</th>@endif<th class="text-right">Size</th></tr></thead>
                            <tbody>
                                @forelse($items as $db)
                                    <tr>
                                        <td class="font-mono text-strong break-all">{{ $db['name'] ?? '—' }}</td>
                                        @if($isValkey)<td class="text-right tabular-nums">{{ isset($db['keys']) ? number_format((int) $db['keys']) : '—' }}</td>@elseif($isSearch)<td class="text-right tabular-nums">{{ isset($db['documents']) ? number_format((int) $db['documents']) : '—' }}</td>@endif
                                        <td class="text-right tabular-nums">{{ $this->diskMb($db['size_mb'] ?? null) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-muted">{{ $isSearch ? 'No indexes.' : ($isValkey ? 'No keys stored.' : 'No databases.') }}</td></tr>
                                @endforelse
                                @if($isValkey && isset($engine['memory_mb']))
                                    <tr><td class="text-xs text-muted" colspan="2">Memory in use</td><td class="text-right tabular-nums text-xs text-muted">{{ $this->diskMb($engine['memory_mb']) }}</td></tr>
                                @endif
                            </tbody>
                        </table>
                        </div>
                    </div>
                @empty
                    @unless($diskDbsError)<div class="card text-muted">No database engine found.</div>@endunless
                @endforelse
            </div>

        @elseif($activeTab === 'php')
            @php $legacyPhp = \CipiGui\Support\PhpVersions::legacy($phpData); @endphp
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="card card-flush lg:col-span-2">
                    <div class="card-header p-5 mb-0"><div><h2 class="card-title">Installed PHP versions</h2><p class="card-subtitle">Each app picks its own version; switching is per app from its configuration.</p></div></div>
                    <div class="table-scroll">
                    <table class="table-stack">
                        <thead><tr><th>Version</th><th>FPM</th><th>Apps</th><th class="cell-actions"></th></tr></thead>
                        <tbody>
                            @forelse($phpData['versions'] as $row)
                                <tr>
                                    <td class="font-semibold text-strong">PHP {{ $row['version'] }}@if(in_array((string) $row['version'], $legacyPhp, true)) <span class="badge badge-gray" title="Installed by an older Cipi. Apps on it keep running; no app can be created on it or moved to it." data-php-legacy="{{ $row['version'] }}">legacy</span>@endif</td>
                                    <td data-label="FPM"><span class="badge {{ ($row['status'] ?? '') === 'running' ? 'badge-green' : 'badge-amber' }}">{{ $row['status'] ?? 'unknown' }}</span></td>
                                    <td class="tabular-nums" data-label="Apps">{{ $row['apps'] ?? 0 }}</td>
                                    <td class="text-right cell-actions">@if(!empty($row['default']) || ($phpData['default'] ?? null) === $row['version'])<span class="badge badge-accent">CLI default</span>@endif</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-muted">No PHP versions detected.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    </div>
                    @if($legacyPhp !== [])
                        <p class="field-hint p-5 pt-3">PHP {{ implode(', ', $legacyPhp) }}: legacy, installed by an older Cipi. The apps on {{ count($legacyPhp) === 1 ? 'it' : 'them' }} keep running and can be moved to a current version from their configuration; no app can be created on or moved to a legacy version, and a server with Deployer 8 refuses to deploy one that is. Remove a version no app uses on the host: <code>sudo cipi php remove &lt;version&gt;</code>.</p>
                    @endif
                </div>
                <div class="card">
                    <div class="card-header"><div><h2 class="card-title">Install PHP</h2><p class="card-subtitle">FPM, CLI and the extensions Laravel needs. Takes a few minutes.</p></div></div>
                    @if(! $canManage)
                        <p class="text-muted">Installing a PHP version needs Manage access to this server.</p>
                    @elseif($phpInstallVersion === '')
                        <p class="text-muted">Every installable version ({{ implode(', ', $phpData['installable'] ?: ['8.3', '8.4', '8.5']) }}) is already installed.</p>
                    @else
                        <form wire:submit="installPhp" class="space-y-3">
                            <select wire:model="phpInstallVersion" aria-label="PHP version">
                                @foreach(array_diff($phpData['installable'] ?: ['8.3', '8.4', '8.5'], array_column($phpData['versions'], 'version')) as $ver)
                                    <option value="{{ $ver }}">PHP {{ $ver }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-primary w-full">Install</button>
                        </form>
                    @endif
                    <p class="field-hint mt-3">Removing a version and changing the CLI default stay on the host (<code>sudo cipi php</code>).</p>
                </div>
            </div>

            <div class="mt-4">
                @include('cipi-gui::partials.php-ini', ['phpIniAppName' => null, 'phpIniWrite' => $canManage])
            </div>

        @elseif($activeTab === 'node')
            @php
                $nodeDefault = collect($nodeRuntimes)->firstWhere('default', true);
                $nodeInstallable = $this->nodeInstallable();
                $nodeManaged = array_values(array_filter($nodeRuntimes, fn ($r) => ($r['major'] ?? '') !== 'system'));
            @endphp
            <div class="card card-flush">
                <div class="card-header p-5 mb-0">
                    <div>
                        <h2 class="card-title">Node runtimes</h2>
                        <p class="card-subtitle">Official builds, one directory per major, side by side. The server default is what Laravel asset builds and <code>sudo cipi app run npm</code> use; a Node app keeps the major it was given.</p>
                    </div>
                    @if($canManage && count($nodeManaged) > 0)
                        <div class="flex items-center gap-3">
                            <label class="flex items-center gap-1.5 text-xs text-muted" title="After an upgrade, move the SSR apps to the new binary — blue/green, with no downtime. Unticked, each takes it at its next deploy."><input type="checkbox" wire:model="nodeUpgradeRestart"> restart SSR apps</label>
                            <button type="button" wire:click="upgradeNode('')" data-confirm="Upgrade every Node runtime to its latest patch?" data-confirm-label="Upgrade all" class="btn btn-secondary btn-sm"><x-cipi::icon name="bolt" /> Upgrade all</button>
                        </div>
                    @endif
                </div>
                <div class="table-scroll">
                    <table class="table-stack stack-all">
                        <thead><tr><th>Major</th><th>Version</th><th class="at-md">Apps</th><th></th>@if($canManage)<th class="text-right">Actions</th>@endif</tr></thead>
                        <tbody>
                            @forelse($nodeRuntimes as $runtime)
                                @php $major = (string) $runtime['major']; $isSystem = $major === 'system'; $inUse = count((array) ($runtime['apps'] ?? [])) > 0; @endphp
                                <tr wire:key="node-{{ $major }}">
                                    <td class="font-semibold text-strong">{{ $isSystem ? 'System Node' : 'Node '.$major }}@if($isSystem)<span class="block text-2xs text-subtle font-normal">the NodeSource package</span>@endif</td>
                                    <td class="font-mono text-xs" data-label="Version">{{ $runtime['version'] ?? '—' }}</td>
                                    <td class="at-md" data-label="Apps">
                                        <div class="flex flex-wrap gap-1">
                                            @forelse((array) ($runtime['apps'] ?? []) as $nodeApp)
                                                <a href="{{ route('cipi-gui.apps.show', ['name' => $nodeApp, 'server' => $server->id]) }}" class="badge badge-neutral">{{ $nodeApp }}</a>
                                            @empty
                                                <span class="text-subtle text-xs">—</span>
                                            @endforelse
                                        </div>
                                    </td>
                                    <td class="text-right">@if(!empty($runtime['default']))<span class="badge badge-accent">Server default</span>@endif</td>
                                    @if($canManage)
                                        <td class="cell-actions">
                                            <div class="btn-actions">
                                                @if(empty($runtime['default']))
                                                    <button type="button" wire:click="setNodeDefault(@js($major))" data-confirm="Make {{ $isSystem ? 'the system Node' : 'Node '.$major }} the server default? Laravel asset builds and cipi app run use it from their next run; Node apps keep their own version." data-confirm-label="Set as default" class="btn btn-ghost btn-sm">Set as default</button>
                                                @endif
                                                @unless($isSystem)
                                                    <button type="button" wire:click="upgradeNode(@js($major))" class="btn btn-ghost btn-sm" title="Latest patch of Node {{ $major }}"><x-cipi::icon name="bolt" /> Upgrade</button>
                                                    <button type="button" wire:click="removeNode(@js($major))" data-confirm="Remove Node {{ $major }} from this server?" data-confirm-label="Remove" class="btn btn-ghost btn-sm danger" @disabled($inUse || ! empty($runtime['default'])) title="{{ $inUse ? 'Used by: '.implode(', ', (array) $runtime['apps']) : (! empty($runtime['default']) ? 'It is the server default: choose another default first' : 'Remove Node '.$major) }}">Remove</button>
                                                @endunless
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="{{ $canManage ? 5 : 4 }}" class="text-muted">No Node runtimes installed.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($canManage)
                <div class="card mt-4 max-w-xl">
                    <div class="card-header"><div><h2 class="card-title">Install a Node major</h2><p class="card-subtitle">From nodejs.org, checked against the release's checksums.</p></div></div>
                    @if(count($nodeInstallable) > 0)
                        <form wire:submit="installNode" class="flex items-start gap-2">
                            <div class="flex-1">
                                <label for="node-major">Major</label>
                                <select id="node-major" wire:model="nodeInstallMajor">
                                    @foreach($nodeInstallable as $candidate)
                                        <option value="{{ $candidate }}">Node {{ $candidate }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary field-action"><x-cipi::icon name="download" /> Install</button>
                        </form>
                        @error('nodeInstallMajor') <p class="field-error">{{ $message }}</p> @enderror
                    @else
                        <p class="text-sm text-muted">Every major the panel offers is installed. Another one: <code>sudo cipi node install &lt;major&gt;</code> on the server.</p>
                    @endif
                </div>
            @endif

            {{-- The Rust toolchain: what Laravel Rust apps are compiled with. Shown once the server reports it. --}}
            @if($rustStatus !== null)
                @php
                    $rustInstalled = ! empty($rustStatus['installed']);
                    $rustApps = array_values(array_filter((array) ($rustStatus['apps'] ?? []), fn ($a) => is_array($a) && ! empty($a['app'])));
                    $rustToolchains = array_values(array_filter((array) ($rustStatus['toolchains'] ?? []), fn ($t) => is_array($t) && ! empty($t['name'])));
                    $rustUnused = array_values(array_filter($rustToolchains, fn ($t) => count((array) ($t['apps'] ?? [])) === 0));
                @endphp
                <div class="card card-flush mt-4" data-rust-toolchain>
                    <div class="card-header p-5 mb-0">
                        <div>
                            <h2 class="card-title">Rust toolchain</h2>
                            <p class="card-subtitle">What Laravel Rust apps are compiled with: one stable Rust for the server, and the toolchain a repository pins with <code>rust-toolchain.toml</code> beside it. An update restarts nothing: each app is rebuilt by its next deploy.</p>
                        </div>
                        @if($canManage)
                            <div class="flex items-center gap-2">
                                @if($rustInstalled)
                                    @if(count($rustUnused) > 0)
                                        <button type="button" wire:click="rustAction('prune')" data-confirm="Remove the toolchains no app builds with ({{ implode(', ', array_column($rustUnused, 'name')) }})?" data-confirm-label="Remove" class="btn btn-ghost btn-sm">Remove unused</button>
                                    @endif
                                    <button type="button" wire:click="rustAction('update')" data-confirm="Update Rust to the latest stable? Apps keep running the binary they have until their next deploy." data-confirm-label="Update" class="btn btn-secondary btn-sm"><x-cipi::icon name="bolt" /> Update</button>
                                @else
                                    <button type="button" wire:click="rustAction('install')" class="btn btn-primary btn-sm"><x-cipi::icon name="download" /> Install Rust</button>
                                @endif
                            </div>
                        @endif
                    </div>
                    <div class="px-5 pb-4 text-sm">
                        @if($rustInstalled)
                            <span class="font-semibold text-strong">Rust {{ $rustStatus['version'] ?? '—' }}</span>
                            <span class="text-muted">· stable · cargo {{ $rustStatus['cargo'] ?? '—' }}</span>
                            @if(empty($rustStatus['meets_minimum']) && ! empty($rustStatus['min_version']))
                                <span class="badge badge-amber ml-2">Laravel Rust needs {{ $rustStatus['min_version'] }} or later</span>
                            @endif
                            @foreach($rustToolchains as $toolchain)
                                <span class="badge badge-neutral ml-2" title="{{ count((array) ($toolchain['apps'] ?? [])) > 0 ? 'Pinned by: '.implode(', ', (array) $toolchain['apps']) : 'No app builds with it' }}">{{ $toolchain['name'] }}</span>
                            @endforeach
                        @else
                            <span class="text-muted">Not installed. It comes with the first Laravel Rust app.</span>
                        @endif
                    </div>
                    @if(count($rustApps) > 0)
                        <div class="table-scroll">
                            <table class="table-stack stack-all">
                                <thead><tr><th>App</th><th>Toolchain</th><th class="at-md">Beside the app</th>@if($canManage)<th class="text-right">Actions</th>@endif</tr></thead>
                                <tbody>
                                    @foreach($rustApps as $rustApp)
                                        @php
                                            $rustOn = array_keys(array_filter(['Queue worker' => ! empty($rustApp['queue']), 'Scheduler' => ! empty($rustApp['scheduler']), 'Inertia SSR' => ! empty($rustApp['ssr']), 'Reverb' => ! empty($rustApp['reverb'])]));
                                        @endphp
                                        <tr wire:key="rust-{{ $rustApp['app'] }}">
                                            <td><a href="{{ route('cipi-gui.apps.show', ['name' => $rustApp['app'], 'server' => $server->id]) }}" class="font-semibold text-strong">{{ $rustApp['app'] }}</a></td>
                                            <td class="font-mono text-xs" data-label="Toolchain">{{ $rustApp['toolchain'] ?? 'stable' }}</td>
                                            <td class="at-md" data-label="Beside the app">
                                                <div class="flex flex-wrap gap-1">
                                                    @forelse($rustOn as $rustPart)
                                                        <span class="badge badge-neutral">{{ $rustPart }}</span>
                                                    @empty
                                                        <span class="text-subtle text-xs">—</span>
                                                    @endforelse
                                                </div>
                                            </td>
                                            @if($canManage)
                                                <td class="cell-actions">
                                                    <div class="btn-actions">
                                                        <button type="button" wire:click="cleanRust(@js($rustApp['app']))" data-confirm="Remove the build cache of {{ $rustApp['app'] }}? Its next deploy compiles every crate again: several minutes." data-confirm-label="Remove cache" class="btn btn-ghost btn-sm">Clean build cache</button>
                                                    </div>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endif

            {{-- Go: what Laravel Go apps are compiled with. Shown once the server reports it. --}}
            @if($goStatus !== null)
                @php
                    $goInstalled = ! empty($goStatus['installed']);
                    $goApps = array_values(array_filter((array) ($goStatus['apps'] ?? []), fn ($a) => is_array($a) && ! empty($a['app'])));
                @endphp
                <div class="card card-flush mt-4" data-go-toolchain>
                    <div class="card-header p-5 mb-0">
                        <div>
                            <h2 class="card-title">Go</h2>
                            <p class="card-subtitle">What Laravel Go apps are compiled with: one stable Go for the server. A <code>go.mod</code> that asks for a newer one is followed by Go itself, for that app alone. An update restarts nothing: each app is rebuilt by its next deploy.</p>
                        </div>
                        @if($canManage)
                            <div class="flex items-center gap-2">
                                @if($goInstalled)
                                    <button type="button" wire:click="goAction('update')" data-confirm="Update Go to the latest stable? Apps keep running the binary they have until their next deploy." data-confirm-label="Update" class="btn btn-secondary btn-sm"><x-cipi::icon name="bolt" /> Update</button>
                                @else
                                    <button type="button" wire:click="goAction('install')" class="btn btn-primary btn-sm"><x-cipi::icon name="download" /> Install Go</button>
                                @endif
                            </div>
                        @endif
                    </div>
                    <div class="px-5 pb-4 text-sm">
                        @if($goInstalled)
                            <span class="font-semibold text-strong">Go {{ $goStatus['version'] ?? '—' }}</span>
                            <span class="text-muted">· stable</span>
                            @if(empty($goStatus['meets_minimum']) && ! empty($goStatus['min_version']))
                                <span class="badge badge-amber ml-2">Laravel Go needs {{ $goStatus['min_version'] }} or later</span>
                            @endif
                        @else
                            <span class="text-muted">Not installed. It comes with the first Laravel Go app.</span>
                        @endif
                    </div>
                    @if(count($goApps) > 0)
                        <div class="table-scroll">
                            <table class="table-stack stack-all">
                                <thead><tr><th>App</th><th>Runs on</th><th class="at-md">Beside the app</th>@if($canManage)<th class="text-right">Actions</th>@endif</tr></thead>
                                <tbody>
                                    @foreach($goApps as $goApp)
                                        @php
                                            $goOn = array_keys(array_filter(['Queue worker' => ! empty($goApp['queue']), 'Scheduler' => ! empty($goApp['scheduler']), 'Inertia SSR' => ! empty($goApp['ssr']), 'Reverb' => ! empty($goApp['reverb'])]));
                                            $goBuilt = is_string($goApp['built_with'] ?? null) && $goApp['built_with'] !== '' ? $goApp['built_with'] : null;
                                            $goOwn = $goBuilt !== null && $goBuilt !== ($goStatus['version'] ?? null);
                                        @endphp
                                        <tr wire:key="go-{{ $goApp['app'] }}">
                                            <td><a href="{{ route('cipi-gui.apps.show', ['name' => $goApp['app'], 'server' => $server->id]) }}" class="font-semibold text-strong">{{ $goApp['app'] }}</a></td>
                                            <td class="font-mono text-xs" data-label="Runs on" data-go-built="{{ $goBuilt ?? 'none' }}">
                                                @if($goBuilt !== null)
                                                    Go {{ $goBuilt }}
                                                    @if($goOwn)<span class="badge badge-neutral ml-1" title="The Go its go.mod asks for, or the server's has changed since its last deploy">its own</span>@endif
                                                @else
                                                    <span class="text-subtle">not deployed yet</span>
                                                @endif
                                            </td>
                                            <td class="at-md" data-label="Beside the app">
                                                <div class="flex flex-wrap gap-1">
                                                    @forelse($goOn as $goPart)
                                                        <span class="badge badge-neutral">{{ $goPart }}</span>
                                                    @empty
                                                        <span class="text-subtle text-xs">—</span>
                                                    @endforelse
                                                </div>
                                            </td>
                                            @if($canManage)
                                                <td class="cell-actions">
                                                    <div class="btn-actions">
                                                        <button type="button" wire:click="cleanGo(@js($goApp['app']))" data-confirm="Remove the build caches of {{ $goApp['app'] }}? Its next deploy downloads every module and compiles from the start." data-confirm-label="Remove caches" class="btn btn-ghost btn-sm">Clean build caches</button>
                                                    </div>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endif

        @elseif($activeTab === 'backups')
            @include('cipi-gui::partials.server-backups')

        @elseif($activeTab === 'engines')
            @if(($enginesData['local'] ?? null) === false)
                {{-- No MariaDB, MySQL or PostgreSQL on the machine (cipi db uninstall, Cipi 5.34.0+): said by the server, never guessed. --}}
                <x-cipi::alert type="info" class="mb-4" title="No database server on this machine" data-no-local-db>
                    <span class="text-sm">The apps of this server read their database elsewhere — Amazon RDS, another host. Nothing here listens on port 3306 or 5432. @if($canManage) Install one below when an app needs a database on this server. @endif</span>
                </x-cipi::alert>
            @endif
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @forelse($enginesData['engines'] ?? [] as $engine)
                    @php $ready = in_array($engine['status'] ?? '', ['installed', 'running'], true); @endphp
                    <div class="card">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="card-title">{{ $engine['label'] ?? $this->engineLabel($engine['engine'] ?? null) }}</h2>
                                <p class="card-subtitle">{{ $ready ? 'Installed'.(!empty($engine['port']) ? ' · port '.$engine['port'] : '') : 'Not installed' }}</p>
                            </div>
                            <div class="flex gap-1">
                                @if(!empty($engine['default']) || ($enginesData['default'] ?? null) === ($engine['engine'] ?? null))<span class="badge badge-accent">Default</span>@endif
                                <span class="badge {{ $ready ? 'badge-green' : 'badge-gray' }}">{{ $engine['status'] ?? '' }}</span>
                            </div>
                        </div>
                        @if(($engine['engine'] ?? null) === 'mariadb' && $ready && isset($engine['server']))
                            {{-- Which server runs on port 3306 is chosen on the server only (cipi db switch, Cipi 5.13.0). --}}
                            <p class="text-xs text-muted mt-3" data-engine-server="{{ $engine['server'] }}">
                                @if(array_key_exists('local', $enginesData))
                                    {{-- A server that can replace it from here (Cipi 5.34.0+): Uninstall… --}}
                                    @if($engine['server'] === 'mysql')
                                        MySQL runs in place of MariaDB on port 3306. Back to MariaDB, while there are no databases: <strong>Uninstall…</strong>
                                    @else
                                        MySQL instead of MariaDB, on a server with no databases yet: <strong>Uninstall…</strong>
                                    @endif
                                @elseif($engine['server'] === 'mysql')
                                    MySQL runs in place of MariaDB on port 3306. Back to MariaDB, while there are no databases: <code>sudo cipi db switch mariadb</code> on the server.
                                @else
                                    MySQL instead of MariaDB, on a server with no databases yet: <code>sudo cipi db switch mysql</code> on the server.
                                @endif
                            </p>
                        @endif
                        @if(! $ready && $canManage)
                            <button type="button" wire:click="installEngine('{{ $engine['engine'] }}')" data-confirm="Install {{ $engine['label'] ?? $this->engineLabel($engine['engine']) }} on this server?" class="btn btn-primary btn-sm mt-4">Install</button>
                        @endif
                        @if($ready && $canManage && array_key_exists('local', $enginesData) && in_array($engine['engine'] ?? null, ['mariadb', 'pgsql'], true))
                            {{-- Replace it with the other server on port 3306, or take it off the machine: the server says what it would do first. --}}
                            <button type="button" wire:click="openUninstall('{{ $engine['engine'] }}')" wire:loading.attr="disabled" wire:target="openUninstall" class="btn btn-ghost btn-sm danger mt-4" data-engine-uninstall="{{ $engine['engine'] }}">Uninstall…</button>
                        @endif
                    </div>
                @empty
                    <div class="card text-muted">No engine information.</div>
                @endforelse
            </div>
            <p class="field-hint mt-3">Per-database sizes: <button type="button" wire:click="setTab('disk')" class="text-link">Disk tab</button>.</p>
            @include('cipi-gui::partials.server-engine-uninstall')

        @elseif($activeTab === 'services')
            <div class="card card-flush">
                <div class="table-scroll">
                <table class="table-stack stack-all">
                    <thead><tr><th>Service</th><th>State</th><th class="at-md">Since</th><th class="cell-actions"></th></tr></thead>
                    <tbody>
                        @forelse($services as $svc)
                            @php $state = $svc['status'] ?? 'unknown'; @endphp
                            <tr>
                                <td class="font-mono text-strong">{{ $svc['name'] }}</td>
                                <td><span class="badge {{ $state === 'running' ? 'badge-green' : ($state === 'not_installed' ? 'badge-gray' : 'badge-red') }}">{{ str_replace('_', ' ', $state) }}</span></td>
                                <td class="text-xs text-muted at-md" data-label="Since">{{ $svc['since'] ?? '—' }}</td>
                                <td class="text-right cell-actions">@if($canManage)<button type="button" wire:click="restartService(@js($svc['name']))" data-confirm="Restart {{ $svc['name'] }}?" class="btn btn-secondary btn-sm" @disabled($state === 'not_installed')><x-cipi::icon name="refresh" /> Restart</button>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">No services returned.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </div>

            {{-- Valkey per app (Cipi 5.17.0): who shares the server's instance, who has its own. --}}
            @php
                $vkApps = array_values(array_filter((array) ($valkey['apps'] ?? []), 'is_array'));
                $vkShared = $this->valkeyShared();
                $vkOwn = count(array_filter($vkApps, fn ($a) => ($a['uses'] ?? null) === 'own'));
                $vkPort = (int) ($valkey['shared_port'] ?? 6379);
            @endphp
            @if($valkey !== null || $valkeyUnavailable)
                <div class="card card-flush mt-4" data-valkey>
                    <div class="card-header p-5 mb-0">
                        <div>
                            <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="database" /> Valkey per app
                                @if($valkey !== null && $vkApps !== [])
                                    <span class="badge {{ $vkShared === [] ? 'badge-green' : 'badge-amber' }}" data-valkey-summary>{{ $vkShared === [] ? 'Every app isolated' : count($vkShared).' on the shared instance' }}</span>
                                @endif
                            </h2>
                            <p class="card-subtitle">Cache, sessions and queues of a Laravel app live in Valkey. On the server's shared instance every app holds the same password, so each one can read and write the others' keys. An app with an instance of its own — its port, its password, its memory limit — cannot.</p>
                        </div>
                        @if($canManage && $valkey !== null)
                            <div class="btn-group">
                                @if(count($vkShared) > 0)
                                    <button type="button" wire:click="isolateAllValkey" data-confirm="Give {{ implode(', ', $vkShared) }} an instance of its own each? Each app goes into maintenance mode for the seconds its keys take to copy, and its workers restart." class="btn btn-primary btn-sm" data-valkey-isolate-all><x-cipi::icon name="shield" /> Isolate {{ count($vkShared) === 1 ? $vkShared[0] : 'all '.count($vkShared) }}</button>
                                @elseif($vkOwn > 0 && ! $valkeyFlushed)
                                    <button type="button" wire:click="flushSharedValkey" data-confirm="Delete every key in the shared Valkey (127.0.0.1:{{ $vkPort }}) and change its password? No app uses it any more: what it holds is their old cache, sessions and jobs." class="btn btn-secondary btn-sm" data-valkey-flush><x-cipi::icon name="trash" /> Empty the shared instance</button>
                                @endif
                            </div>
                        @endif
                    </div>
                    @if($valkeyUnavailable)
                        <p class="text-muted px-5 pb-5" data-valkey-unavailable>{{ $valkeyUnavailable }}</p>
                    @elseif($vkApps === [])
                        <p class="text-muted px-5 pb-5">No Laravel app on this server.</p>
                    @else
                        <div class="table-scroll">
                            <table class="table-stack stack-all">
                                <thead><tr><th>App</th><th class="at-lg">Uses</th><th class="at-md">Instance</th><th>Memory</th><th class="at-md">Keys</th><th class="cell-actions"></th></tr></thead>
                                <tbody>
                                    @foreach($vkApps as $vk)
                                        @php $uses = (string) ($vk['uses'] ?? 'none'); $vkApp = (string) ($vk['app'] ?? ''); @endphp
                                        <tr wire:key="valkey-{{ $vkApp }}">
                                            <td><a href="{{ route('cipi-gui.apps.show', ['name' => $vkApp, 'server' => $server->id]) }}" class="row-link">{{ $vkApp }}</a></td>
                                            <td class="at-lg" data-label="Uses">
                                                <span class="badge {{ ['own' => 'badge-green', 'shared' => 'badge-amber', 'external' => 'badge-blue'][$uses] ?? 'badge-gray' }}">{{ ['own' => 'Its own', 'shared' => 'Shared', 'external' => 'Elsewhere', 'none' => 'None'][$uses] ?? $uses }}</span>
                                            </td>
                                            <td class="font-mono text-xs at-md" data-label="Instance">
                                                @if($uses === 'own' && !empty($vk['port']))
                                                    127.0.0.1:{{ (int) $vk['port'] }} @if(($vk['instance'] ?? null) !== 'running')<span class="badge badge-red">{{ $vk['instance'] ?? 'stopped' }}</span>@endif
                                                @elseif($uses === 'shared')
                                                    127.0.0.1:{{ $vkPort }} <span class="text-subtle">· with {{ max(0, count($vkShared) - 1) }} other{{ count($vkShared) - 1 === 1 ? '' : 's' }}</span>
                                                @elseif($uses === 'external')
                                                    <span class="text-subtle">another host, or a REDIS_URL — as its .env says</span>
                                                @else
                                                    <span class="text-subtle">—</span>
                                                @endif
                                            </td>
                                            <td class="text-xs text-muted tabular-nums" data-label="Memory">{{ $vk['memory'] ?? '—' }}</td>
                                            <td class="text-xs text-muted tabular-nums at-md" data-label="Keys">{{ isset($vk['keys']) ? number_format((int) $vk['keys']) : '—' }}</td>
                                            <td class="text-right cell-actions">
                                                @if($canManage)
                                                    <div class="btn-actions">
                                                        @if($uses === 'shared')
                                                            <button type="button" wire:click="isolateValkey(@js($vkApp))" data-confirm="Give {{ $vkApp }} its own Valkey instance? It goes into maintenance mode for the seconds its keys take to copy, and its workers restart." class="btn btn-secondary btn-sm" data-valkey-isolate><x-cipi::icon name="shield" /> Isolate</button>
                                                        @elseif($uses === 'own')
                                                            <button type="button" wire:click="restartValkey(@js($vkApp))" data-confirm="Restart the Valkey of {{ $vkApp }}? It saves on the way down and loads on the way up." class="btn btn-ghost btn-sm"><x-cipi::icon name="refresh" /> Restart</button>
                                                            <button type="button" wire:click="shareValkey(@js($vkApp))" data-confirm="Move {{ $vkApp }} back to the shared Valkey and remove its instance? Every other app on the shared instance can then read its cache, sessions and queues." class="btn btn-ghost btn-sm danger">Share again</button>
                                                        @endif
                                                    </div>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="field-hint px-5 pb-5">
                            @if($vkShared !== [])
                                <strong>Isolate</strong> copies the app's keys to a new instance with the app in maintenance mode for those seconds, points its <code>.env</code> at it and restarts its workers — nobody is signed out, no queued job is lost. New Laravel apps get their own instance from the start.
                            @elseif($valkeyFlushed)
                                Shared instance emptied: its new password is on the server only — <code>sudo cipi credentials</code>.
                            @elseif($vkOwn > 0)
                                No app uses the shared instance any more. It still holds their old keys, and every app has seen its password: <strong>Empty the shared instance</strong> deletes them and changes it. The new password stays on the server (<code>sudo cipi credentials</code>).
                            @endif
                            No password travels through the panel. On the server: <code>sudo cipi valkey list</code>.
                        </p>
                    @endif
                </div>
            @endif

        @elseif($activeTab === 'health')
            <div class="card card-flush">
                <div class="card-header p-5 mb-0"><div><h2 class="card-title">HTTP healthchecks</h2><p class="card-subtitle">Every 5 minutes, and right after each app's deploys (the deploy's verdict reports it); three failures in a row notify <code>health_fail</code>. Configure them per app.</p></div></div>
                <div class="table-scroll">
                <table class="table-stack stack-all">
                    <thead><tr><th>App</th><th class="at-md">URL</th><th class="at-lg">Expect</th><th>State</th></tr></thead>
                    <tbody>
                        @forelse($healthChecks as $h)
                            <tr>
                                <td><a href="{{ route('cipi-gui.apps.show', ['name' => $h['app'], 'server' => $server->id]) }}" class="row-link">{{ $h['app'] }}</a></td>
                                <td class="font-mono text-xs break-all at-md" data-label="URL">{{ $h['url'] ?? '' }}</td>
                                <td class="tabular-nums at-lg" data-label="Expect">{{ $h['expect'] ?? 200 }}</td>
                                <td>
                                    @php $hs = $h['state'] ?? null; @endphp
                                    <span class="badge {{ $hs === 'ok' ? 'badge-green' : ($hs === 'fail' ? 'badge-red' : 'badge-gray') }}">{{ $hs ? strtoupper($hs) : 'Pending' }}</span>
                                    @if(($h['failcount'] ?? 0) > 0)<span class="text-xs text-danger ml-1">{{ $h['failcount'] }} fails</span>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">No healthchecks yet — enable one from an app's overview.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </div>

        @elseif($activeTab === 'metrics')
            @livewire('cipi-gui.metrics', ['serverId' => $serverId], key('metrics-server-'.$serverId))

        @elseif($activeTab === 'monitor')
            <div class="card card-flush">
                <div class="card-header p-5 mb-0">
                    <div>
                        <h2 class="card-title">System monitor</h2>
                        <p class="card-subtitle">Runs every 5 minutes, alerts on state changes{{ isset($monitor['reminder_minutes']) ? ' and reminds every '.$monitor['reminder_minutes'].' min while failing' : '' }}. Tune with <code>sudo cipi monitor set</code>.</p>
                    </div>
                </div>
                <div class="table-scroll">
                <table class="table-stack stack-all">
                    <thead><tr><th>Check</th><th>State</th><th class="at-md">Thresholds</th><th class="at-lg">Last alert</th></tr></thead>
                    <tbody>
                        @forelse((array) ($monitor['checks'] ?? []) as $check)
                            @php $config = is_array($check['config'] ?? null) ? $check['config'] : []; @endphp
                            <tr class="{{ ($config['enabled'] ?? true) ? '' : 'opacity-60' }}">
                                <td class="font-mono text-strong">{{ $check['check'] ?? '—' }}</td>
                                <td><span class="badge {{ $this->monitorStateClass($check['state'] ?? null) }}">{{ $check['state'] ?? 'pending' }}</span>@if(! ($config['enabled'] ?? true))<span class="badge badge-gray ml-1">disabled</span>@endif</td>
                                <td class="text-xs text-muted font-mono at-md" data-label="Thresholds">
                                    {{ collect($config)->except('enabled')->map(fn ($v, $k) => $k.'='.(is_bool($v) ? ($v ? 'on' : 'off') : $v))->implode(' · ') ?: '—' }}
                                </td>
                                <td class="text-xs text-muted at-lg" data-label="Last alert">{{ !empty($check['last_alert']) ? \Illuminate\Support\Carbon::createFromTimestamp((int) $check['last_alert'])->diffForHumans() : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">No checks returned.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </div>

        @elseif($activeTab === 'smtp' && ! $notificationsLegacy)
            @livewire('cipi-gui.notifications', ['serverId' => $serverId], key('notifications-'.$serverId))

        @elseif($activeTab === 'smtp')
            <x-cipi::alert type="info" class="mb-4" data-notifications-legacy>
                This server manages only email from the panel. With an up-to-date Cipi
                (<code>sudo cipi self-update &amp;&amp; sudo cipi api update</code>) this tab manages every channel — Slack, Discord, Telegram, ntfy,
                Pushover, Resend, SES, webhooks — and which events notify.
            </x-cipi::alert>
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="card lg:col-span-2">
                    <div class="card-header">
                        <div><h2 class="card-title flex items-center gap-2"><x-cipi::icon name="mail" /> Email notifications</h2><p class="card-subtitle">Deploys, healthchecks, monitor alerts, security events. The password is never sent back.</p></div>
                        @if(!empty($smtp['configured']))
                            <span class="badge {{ !empty($smtp['enabled']) ? 'badge-green' : 'badge-amber' }}">{{ !empty($smtp['enabled']) ? 'Enabled' : 'Paused' }}</span>
                        @else
                            <span class="badge badge-gray">Not configured</span>
                        @endif
                    </div>
                    <form wire:submit="saveSmtp" class="space-y-4" @if(! $canManage) inert @endif>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div class="sm:col-span-2">
                                <label for="smtp-host">SMTP host</label>
                                <input id="smtp-host" type="text" wire:model="smtpHost" placeholder="smtp.example.com" autocomplete="off">
                                @error('smtpHost') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="smtp-port">Port</label>
                                <input id="smtp-port" type="number" wire:model="smtpPort" min="1" max="65535">
                                @error('smtpPort') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="smtp-user">Username</label>
                                <input id="smtp-user" type="text" wire:model="smtpUser" autocomplete="off">
                                @error('smtpUser') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="sm:col-span-2">
                                <label for="smtp-pass">Password</label>
                                <input id="smtp-pass" type="password" wire:model="smtpPassword" autocomplete="new-password" placeholder="{{ !empty($smtp['configured']) ? 'Unchanged' : '' }}">
                                @error('smtpPassword') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="sm:col-span-2">
                                <label for="smtp-from">From</label>
                                <input id="smtp-from" type="email" wire:model="smtpFrom" placeholder="cipi@example.com">
                                @error('smtpFrom') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="smtp-to">Send alerts to</label>
                                <input id="smtp-to" type="email" wire:model="smtpTo" placeholder="ops@example.com">
                                @error('smtpTo') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-4">
                            <label class="check"><input type="checkbox" wire:model="smtpTls"> STARTTLS / TLS</label>
                            <label class="check"><input type="checkbox" wire:model="smtpEnabled"> Enabled</label>
                            <label class="check"><input type="checkbox" wire:model="smtpSendTest"> Send a test email</label>
                            <button type="submit" class="btn btn-primary ml-auto">Save</button>
                        </div>
                    </form>
                </div>
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Actions</h2></div>
                    @if(! $canManage)
                        <p class="text-muted">Managing notifications needs Manage access to this server.</p>
                    @elseif(!empty($smtp['configured']))
                        <div class="space-y-2">
                            <button type="button" wire:click="testSmtp" class="btn btn-secondary w-full">Send test email</button>
                            @if(!empty($smtp['enabled']))
                                <button type="button" wire:click="disableSmtp" class="btn btn-secondary w-full">Pause notifications</button>
                            @else
                                <button type="button" wire:click="enableSmtp" class="btn btn-primary w-full">Resume notifications</button>
                            @endif
                            <button type="button" wire:click="deleteSmtp" data-confirm="Remove the SMTP configuration from this server?" class="btn btn-ghost danger w-full">Remove configuration</button>
                        </div>
                    @else
                        <p class="text-muted">Save a configuration first.</p>
                    @endif
                    <p class="field-hint mt-4">On this server, Slack, Discord, Telegram, ntfy and webhook channels, and which events notify, are set on the host with <code>sudo cipi notification</code>.</p>
                </div>
            </div>

        @elseif($activeTab === 'ssh')
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="card card-flush lg:col-span-2">
                    <div class="card-header p-5 mb-0"><div><h2 class="card-title">Authorized keys — cipi user</h2><p class="card-subtitle">App users have their own SSH access (<code>sudo cipi ssh apps</code>).</p></div></div>
                    <div class="table-scroll">
                    <table class="table-stack stack-all">
                        <thead><tr><th class="no-stack at-sm">#</th><th>Key</th><th class="at-md">Fingerprint</th><th class="cell-actions"></th></tr></thead>
                        <tbody>
                            @forelse($sshKeys as $key)
                                <tr>
                                    <td class="font-mono text-xs text-subtle no-stack at-sm">{{ $key['id'] }}</td>
                                    <td><p class="font-medium text-strong">{{ $key['comment'] ?: '—' }}</p><p class="text-2xs text-subtle font-mono">{{ $key['type'] }}</p></td>
                                    <td class="font-mono text-2xs text-muted break-all at-md" data-label="Fingerprint">{{ $key['fingerprint'] }}</td>
                                    <td class="text-right cell-actions">
                                        @if(!empty($key['current_session']))
                                            <span class="badge badge-accent" title="Used by the current SSH session — cannot be removed from here">In use</span>
                                        @elseif($canManage)
                                            <button type="button" wire:click="removeSshKey({{ (int) $key['id'] }})" data-confirm="Remove the key {{ $key['comment'] ?: '#'.$key['id'] }}?" class="btn btn-ghost btn-sm danger">Remove</button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-muted">No keys.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Add a key</h2></div>
                    @if($canManage)
                        <form wire:submit="addSshKey" class="space-y-3">
                            <textarea wire:model="sshKey" rows="5" placeholder="ssh-ed25519 AAAA… you@laptop" class="font-mono text-xs" aria-label="Public key"></textarea>
                            @error('sshKey') <p class="field-error">{{ $message }}</p> @enderror
                            <button type="submit" class="btn btn-primary w-full">Add key</button>
                        </form>
                    @else
                        <p class="text-muted">Adding keys needs Manage access to this server.</p>
                    @endif
                </div>
            </div>

        @elseif($activeTab === 'firewall')
            @livewire('cipi-gui.firewall', ['serverId' => $serverId], key('firewall-'.$serverId))

        @elseif($activeTab === 'search')
            <div class="card">
                <div class="card-header">
                    <div><h2 class="card-title">Meilisearch</h2><p class="card-subtitle">Install, upgrade and key rotation stay on the host (<code>sudo cipi search</code>); enable it per Laravel app.</p></div>
                    <span class="badge {{ !empty($search['installed']) ? (!empty($search['running']) ? 'badge-green' : 'badge-amber') : 'badge-gray' }}">{{ !empty($search['installed']) ? (!empty($search['running']) ? 'Running' : 'Stopped') : 'Not installed' }}</span>
                </div>
                @if(!empty($search['installed']))
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-5">
                        <div><p class="stat-label">Version</p><p class="stat-value-sm">{{ $search['version'] ?? '—' }}</p></div>
                        <div><p class="stat-label">Health</p><p class="stat-value-sm">{{ $search['health'] ?? '—' }}</p></div>
                        <div><p class="stat-label">Data</p><p class="stat-value-sm">{{ $search['data_size'] ?? '—' }}</p></div>
                        <div><p class="stat-label">Listen</p><p class="stat-value-sm font-mono text-sm">{{ ($search['host'] ?? '127.0.0.1').':'.($search['port'] ?? 7700) }}</p></div>
                    </div>
                    @php $searchApps = is_array($search['apps'] ?? null) ? $search['apps'] : []; @endphp
                    <p class="label">Apps using it</p>
                    @forelse($searchApps as $name => $meta)
                        <div class="list-row"><a href="{{ route('cipi-gui.apps.show', ['name' => $name, 'server' => $server->id]) }}" class="row-link">{{ $name }}</a>@if(is_array($meta) && !empty($meta['prefix']))<span class="font-mono text-xs text-muted">index prefix {{ $meta['prefix'] }}*</span>@endif</div>
                    @empty
                        <p class="text-muted">No app has search enabled yet.</p>
                    @endforelse
                @else
                    <p class="text-muted">Run <code>sudo cipi search install</code> on the host, then enable it from a Laravel app's overview.</p>
                @endif
            </div>

        @elseif($activeTab === 'packages')
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @forelse($packages as $pkg)
                    @php
                        $pkgId = (string) ($pkg['id'] ?? '');
                        $pkgInstalled = ! empty($pkg['installed']);
                        $pkgPartial = ! $pkgInstalled && ! empty($pkg['partial']);
                        $pkgLibraries = ($pkg['kind'] ?? '') === 'libraries';
                        $pkgUpstream = ($pkg['source'] ?? '') === 'upstream';
                        $pkgOutdated = ! $pkgInstalled && ! empty($pkg['outdated']);
                        $pkgVersion = (string) ($pkg['version'] ?? '');
                    @endphp
                    <div class="card flex flex-col" data-package="{{ $pkgId }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h2 class="card-title font-mono flex items-center gap-2">{{ $pkgId !== '' ? $pkgId : '—' }} @if($pkgLibraries)<span class="badge badge-gray" title="System libraries for software the app brings itself">Libraries</span>@endif @if($pkgUpstream)<span class="badge badge-gray" title="An upstream release pinned in Cipi by version and SHA-256: a download that does not match is refused">Upstream{{ $pkgVersion !== '' ? ' '.$pkgVersion : '' }}</span>@endif</h2>
                                <p class="card-subtitle">{{ $pkg['description'] ?? '' }}</p>
                            </div>
                            <span class="badge {{ $pkgInstalled ? 'badge-green' : ($pkgPartial || $pkgOutdated ? 'badge-amber' : 'badge-gray') }}">{{ $pkgInstalled ? 'Installed' : ($pkgOutdated ? 'Update available' : ($pkgPartial ? 'Partial' : 'Not installed')) }}</span>
                        </div>
                        @if(!empty($pkg['binaries']))<p class="text-xs text-muted mt-3">Commands: <span class="font-mono">{{ implode(', ', (array) $pkg['binaries']) }}</span></p>@endif
                        @if($pkgId === 'browsershot')<p class="text-xs text-muted mt-2">Chrome itself comes from Puppeteer in the app (<code>npm install puppeteer</code>): this entry installs the libraries it needs to start.</p>@endif
                        @if($pkgPartial && !empty($pkg['missing']))<p class="text-xs text-warn mt-2">Missing: <span class="font-mono">{{ implode(' ', (array) $pkg['missing']) }}</span></p>@endif
                        @if($pkgOutdated)<p class="text-xs text-warn mt-2">{{ $pkg['installed_version'] ?? 'An older version' }} is installed; this Cipi pins {{ $pkgVersion }}.</p>@endif
                        @if(!empty($pkg['packages']))<p class="font-mono text-2xs text-subtle mt-3">apt: {{ implode(' ', $pkg['packages']) }}</p>@endif
                        @if($canManage && $pkgId !== '')
                            <div class="flex justify-end gap-2 mt-auto pt-3">
                                @if($pkgInstalled || $pkgPartial || $pkgOutdated)
                                    <button type="button" wire:click="removePackage(@js($pkgId))" data-confirm="Remove {{ $pkgId }} from this server? Apps that use it stop working; what other packages still need stays installed." data-confirm-label="Remove" class="btn btn-ghost btn-sm danger" @disabled($jobRunning)>Remove</button>
                                @endif
                                @unless($pkgInstalled)
                                    @php $pkgAction = $pkgOutdated ? 'Update' : ($pkgPartial ? 'Complete' : 'Install'); @endphp
                                    <button type="button" wire:click="installPackage(@js($pkgId))" data-confirm="{{ $pkgOutdated ? 'Update '.$pkgId.' to '.$pkgVersion : $pkgAction.' '.$pkgId }} on this server? {{ $pkgUpstream ? 'The download is checked against its pinned SHA-256; it can take a few minutes.' : 'apt can take a few minutes.' }}" data-confirm-label="{{ $pkgAction }}" class="btn btn-secondary btn-sm" @disabled($jobRunning)>{{ $pkgOutdated ? 'Update to '.$pkgVersion : ($pkgPartial ? 'Complete install' : 'Install') }}</button>
                                @endunless
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="card text-muted">No packages returned.</div>
                @endforelse
            </div>
            <p class="field-hint mt-3">A closed catalog: the server installs only these entries — from Ubuntu's own repositories, or, marked <em>Upstream</em>, releases Cipi pins by version and SHA-256 (the <code>sec-*</code> scanners Hackly runs) — and removes only what no other package needs. Installing and removing from the panel needs an up-to-date Cipi and a token with <code>packages-manage</code>; until then run <code>sudo cipi package install &lt;id&gt;</code> on the host.</p>

        @elseif($activeTab === 'zt')
            @php
                $ztd = is_array($zt['details'] ?? null) ? $zt['details'] : null;
                $ztList = fn ($v) => is_array($v) && $v !== [] ? implode(', ', array_map('strval', $v)) : null;
                $ztAccess = function ($a) use ($ztList) {
                    if (! is_array($a) || empty($a['enabled'])) { return null; }
                    $who = ($a['allow'] ?? []) === ['none'] ? 'service tokens only' : ($ztList($a['allow'] ?? []) ?? 'anyone signed in');
                    return ($ztList($a['paths'] ?? []) ? 'on '.$ztList($a['paths']) : 'the whole site').' · '.$who;
                };
            @endphp
            @if($ztd === null)
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div class="card">
                        <div class="card-header">
                            <div><h2 class="card-title flex items-center gap-2"><x-cipi::icon name="cloud" /> Cloudflare Zero Trust</h2><p class="card-subtitle">Status only — every change stays with the operator on the CLI (<code>sudo cipi zt</code>).</p></div>
                            <span class="badge {{ !empty($zt['enabled']) ? 'badge-green' : 'badge-gray' }}">{{ !empty($zt['enabled']) ? 'Enabled' : 'Disabled' }}</span>
                        </div>
                        <dl class="kv">
                            <dt>cloudflared</dt><dd>{{ $zt['cloudflared'] ?? '—' }}</dd>
                            <dt>Tunnel</dt><dd class="font-mono text-xs">{{ $zt['tunnel'] ?? '—' }}</dd>
                            <dt>Real IP header</dt><dd class="font-mono text-xs">{{ $zt['real_ip'] ?? '—' }}</dd>
                            <dt>HTTP lock</dt><dd>{{ in_array($zt['lock_http'] ?? null, ['true', true, '1'], true) ? 'On — only Cloudflare reaches 80/443' : 'Off' }}</dd>
                            <dt>SSH lock</dt><dd>{{ in_array($zt['lock_ssh'] ?? null, ['true', true, '1'], true) ? 'On' : 'Off' }}</dd>
                            <dt>SSH hostname</dt><dd class="font-mono text-xs">{{ $zt['ssh_hostname'] ?? '—' }}</dd>
                        </dl>
                    </div>
                    @if(!empty($zt['raw']))
                        <div>@include('cipi-gui::partials.terminal', ['lines' => explode("\n", (string) $zt['raw']), 'title' => 'cipi zt status', 'autoScroll' => false])</div>
                    @endif
                </div>
            @else
                @php
                    $tun = is_array($ztd['tunnel'] ?? null) ? $ztd['tunnel'] : [];
                    $cfStatus = (string) ($tun['status'] ?? '');
                    $lock = is_array($ztd['lock'] ?? null) ? $ztd['lock'] : [];
                @endphp
                <div class="space-y-4" data-zt-details>
                    <div class="card">
                        <div class="card-header">
                            <div><h2 class="card-title flex items-center gap-2"><x-cipi::icon name="cloud" /> Cloudflare Zero Trust</h2><p class="card-subtitle">The tunnel that publishes the sites. Status only — it is changed at the server's shell (<code>sudo cipi zt</code>). Cloudflare's DNS and zones are in Infrastructure → Cloudflare.</p></div>
                            <span class="badge {{ empty($ztd['enabled']) ? 'badge-gray' : (in_array($cfStatus, ['healthy', ''], true) && ! empty($tun['running']) ? 'badge-green' : ($cfStatus === 'degraded' ? 'badge-amber' : 'badge-red')) }}" data-zt-state>
                                {{ empty($ztd['enabled']) ? 'Disabled' : (empty($tun['running']) ? 'cloudflared stopped' : ($cfStatus !== '' ? 'Tunnel '.$cfStatus : 'Running')) }}
                            </span>
                        </div>
                        @if(! empty($ztd['enabled']))
                            <dl class="kv">
                                <dt>Tunnel</dt><dd class="font-mono text-xs">{{ $tun['name'] ?? $tun['id'] ?? '—' }}@if(! empty($tun['replica'])) <span class="badge badge-blue">replica of {{ $tun['replica_from'] ?? 'another server' }}</span>@endif</dd>
                                <dt>Connectors</dt><dd>
                                    @forelse((array) ($tun['connectors'] ?? []) as $cn)
                                        <span class="block text-xs"><span class="font-mono">{{ $ztList($cn['origin_ips'] ?? []) ?? '?' }}</span> · {{ (int) ($cn['conns'] ?? 0) }} connections @if(! empty($cn['this_server']))<span class="badge badge-neutral">this server</span>@endif</span>
                                    @empty
                                        <span class="text-muted">{{ empty($ztd['token']) ? 'Cloudflare not asked: no token on the server' : 'none' }}</span>
                                    @endforelse
                                </dd>
                                <dt>Real IP</dt><dd>{{ ! empty($ztd['real_ip']) ? 'CF-Connecting-IP' : 'off' }}</dd>
                                <dt>HTTP 80/443</dt><dd>{{ ! empty($lock['http']) ? (($lock['http_mode'] ?? '') === 'dark' ? 'Closed — every site comes through the tunnel' : 'Cloudflare\'s addresses only') : 'Open' }}</dd>
                                <dt>SSH 22</dt><dd>{{ ! empty($lock['ssh']) ? 'Closed — SSH through the tunnel only' : 'Open' }}</dd>
                            </dl>
                        @else
                            <p class="text-sm text-soft">Off on this server. <code>sudo cipi zt token set</code>, then <code>sudo cipi zt enable</code>.</p>
                        @endif
                    </div>

                    @php
                        $mesh = is_array($ztd['mesh'] ?? null) ? $ztd['mesh'] : null;
                        $meshView = \CipiGui\Support\Firewall::mesh($mesh);
                    @endphp
                    @if($meshView === null)
                        <x-cipi::alert type="info" data-zt-mesh-update>
                            A mesh network — Tailscale or NetBird — reaches the server on a private address, so SSH and the panel need not be open to the Internet. Joining one from here needs an up-to-date Cipi on this server: <code>sudo cipi self-update &amp;&amp; sudo cipi api update</code>.
                        </x-cipi::alert>
                    @else
                        @php
                            $meshLock = is_array($mesh['lock'] ?? null) ? $mesh['lock'] : [];
                            $meshPeers = is_array($mesh['peers'] ?? null) ? $mesh['peers'] : [];
                            $meshSshInfo = is_array($mesh['ssh'] ?? null) ? $mesh['ssh'] : [];
                            $meshCommand = $meshSshInfo['command'] ?? null;
                            $meshBlocked = \CipiGui\Support\Mesh::blocked($mesh);
                            $meshRoute = \CipiGui\Support\Mesh::route($mesh);
                            $meshSeen = \CipiGui\Support\Mesh::seen($mesh);
                            $meshIsTailscale = ($mesh['provider'] ?? null) === 'tailscale';
                            $meshCfLock = is_array($ztd['lock'] ?? null) ? $ztd['lock'] : [];
                        @endphp
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4" data-zt-mesh>
                            <div class="card lg:col-span-2">
                                <div class="card-header">
                                    <div><h2 class="card-title flex items-center gap-2"><x-cipi::icon name="share" /> Mesh network</h2><p class="card-subtitle">Tailscale or NetBird: how the people who run the server reach it — SSH, the panel, the API and the sites, on a private address only the devices of the network can route to. Cloudflare publishes the sites; the mesh is the way in for you.</p></div>
                                    <span class="badge badge-{{ $meshView['tone'] }}" data-zt-mesh-state>{{ $meshView['badge'] }}</span>
                                </div>
                                @if($meshMessage !== null)
                                    <x-cipi::alert type="success" class="mb-3" data-zt-mesh-message><span class="whitespace-pre-wrap">{{ $meshMessage }}</span></x-cipi::alert>
                                @endif
                                @if($meshView['on'])
                                    @foreach((array) ($mesh['warnings'] ?? []) as $meshWarning)
                                        <x-cipi::alert type="warning" class="mb-3">{{ $meshWarning }}</x-cipi::alert>
                                    @endforeach
                                    <dl class="kv">
                                        <dt>Network</dt><dd>{{ $meshView['label'] }}{{ ! empty($mesh['network']) ? ' · '.$mesh['network'] : '' }} @if(! empty($mesh['control_url']))<span class="badge badge-blue">{{ $mesh['control_url'] }}</span>@endif</dd>
                                        <dt>Address</dt><dd class="font-mono text-xs">{{ $mesh['ip'] ?? '—' }}{{ ! empty($mesh['fqdn']) ? ' · '.$mesh['fqdn'] : '' }}</dd>
                                        <dt>State</dt><dd>{{ $mesh['state'] ?? '—' }} · {{ (int) ($meshPeers['online'] ?? 0) }} of {{ (int) ($meshPeers['total'] ?? 0) }} peers online</dd>
                                        @if($meshView['key'] !== null)
                                            <dt>Node key</dt><dd>{{ $meshView['key'] }}</dd>
                                        @endif
                                        <dt>SSH over the mesh</dt><dd>@if($meshCommand)<code>{{ $meshCommand }}</code> · @endif {{ $meshView['ssh'] }}@if($meshSeen !== null)<span class="block text-xs text-muted" data-zt-mesh-seen>{{ $meshSeen }}</span>@endif</dd>
                                        <dt>SSH 22</dt><dd>{{ ! empty($meshLock['ssh']) ? 'Closed to the world — from the network only' : 'Open' }}</dd>
                                        <dt>HTTP 80/443</dt><dd>{{ ! empty($meshLock['http']) ? 'Closed to the world — the sites, the panel and the API answer on the network only' : 'Open' }}</dd>
                                        @if($meshRoute !== null)
                                            <dt>This panel</dt><dd class="text-xs" data-zt-mesh-route>{{ $meshRoute }}</dd>
                                        @endif
                                    </dl>
                                @elseif($canManage)
                                    <form wire:submit="joinMesh" class="space-y-3" data-zt-mesh-join>
                                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                            <div>
                                                <label for="mesh-provider">Network</label>
                                                <select id="mesh-provider" wire:model.live="meshProvider">
                                                    @foreach(\CipiGui\Support\Mesh::PROVIDERS as $meshId => $meshName)
                                                        <option value="{{ $meshId }}">{{ $meshName }}</option>
                                                    @endforeach
                                                </select>
                                                @error('meshProvider') <p class="field-error">{{ $message }}</p> @enderror
                                            </div>
                                            <div class="md:col-span-2">
                                                <label for="mesh-key">{{ \CipiGui\Support\Mesh::keyName($meshProvider) }}</label>
                                                <input id="mesh-key" type="password" wire:model="meshKey" class="font-mono" autocomplete="off" spellcheck="false" placeholder="{{ $meshProvider === 'netbird' ? 'XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX' : 'tskey-auth-…' }}">
                                                @error('meshKey') <p class="field-error">{{ $message }}</p> @enderror
                                            </div>
                                        </div>
                                        <p class="field-hint">
                                            @if($meshProvider === 'netbird')
                                                Made in NetBird under <strong>Setup Keys</strong>: one-off is enough, and its groups decide what the server may reach.
                                            @else
                                                Made in the Tailscale admin console under <strong>Settings → Keys</strong>: one-off is enough. Give the key a <strong>tag</strong> — a tagged machine has a key that never expires, which closing SSH asks for.
                                            @endif
                                            The key is sent to the server once and kept nowhere in the panel. Left empty, a client that is already installed and connected on the server is taken as it is.
                                        </p>
                                        <details class="rounded-lg" @if($meshHostname !== '' || $meshControlUrl !== '' || $meshTags !== '' || $meshDirect || $meshAcceptDns || $meshAcceptRoutes || $meshSsh || $errors->hasAny(['meshHostname', 'meshControlUrl', 'meshTags'])) open @endif data-zt-mesh-options>
                                            <summary class="text-sm cursor-pointer">More options</summary>
                                            <div class="space-y-3 mt-3">
                                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                                    <div>
                                                        <label for="mesh-hostname">Name on the network <span class="text-subtle font-normal">(optional)</span></label>
                                                        <input id="mesh-hostname" type="text" wire:model="meshHostname" class="font-mono" autocomplete="off" placeholder="The server's hostname">
                                                        @error('meshHostname') <p class="field-error">{{ $message }}</p> @enderror
                                                    </div>
                                                    @if($meshProvider === 'tailscale')
                                                        <div>
                                                            <label for="mesh-tags">Tags <span class="text-subtle font-normal">(optional)</span></label>
                                                            <input id="mesh-tags" type="text" wire:model="meshTags" class="font-mono" autocomplete="off" placeholder="cipi, prod">
                                                            @error('meshTags') <p class="field-error">{{ $message }}</p> @enderror
                                                        </div>
                                                    @endif
                                                </div>
                                                <div>
                                                    <label for="mesh-control">Coordination server <span class="text-subtle font-normal">(optional)</span></label>
                                                    <input id="mesh-control" type="url" wire:model="meshControlUrl" class="font-mono" autocomplete="off" placeholder="{{ $meshProvider === 'netbird' ? 'https://netbird.example.com — a self-hosted NetBird' : 'https://headscale.example.com — a Headscale' }}">
                                                    @error('meshControlUrl') <p class="field-error">{{ $message }}</p> @enderror
                                                </div>
                                                <div><label class="check"><input type="checkbox" wire:model="meshDirect"> Direct connections — also open the client's UDP port, so devices connect straight to the server instead of through a relay</label></div>
                                                <div><label class="check"><input type="checkbox" wire:model="meshAcceptDns"> Let the network set the server's DNS</label></div>
                                                <div><label class="check"><input type="checkbox" wire:model="meshAcceptRoutes"> Accept the routes other machines of the network advertise</label></div>
                                                @if($meshProvider === 'tailscale')
                                                    <div><label class="check"><input type="checkbox" wire:model="meshSsh"> Tailscale SSH — the tailnet's policy says who signs in, without the server's keys</label></div>
                                                @endif
                                            </div>
                                        </details>
                                        <div class="flex items-center gap-3">
                                            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="joinMesh"><x-cipi::icon name="link" /> Join the network</button>
                                            <span class="text-xs text-muted" wire:loading wire:target="joinMesh">Installing the client and signing in — a minute or two…</span>
                                        </div>
                                    </form>
                                @else
                                    <p class="text-sm text-soft">Off on this server. Joining a network needs Manage access to this server.</p>
                                @endif
                            </div>

                            <div class="card" data-zt-mesh-actions>
                                @if($meshView['on'])
                                    <div class="card-header"><div><h2 class="card-title flex items-center gap-2"><x-cipi::icon name="lock" /> Close the server to the world</h2><p class="card-subtitle">Each port stays open on the network. Nothing is closed by joining.</p></div></div>
                                    @if(! $canManage)
                                        <p class="text-muted">Changing this needs Manage access to this server.</p>
                                    @elseif(! $meshBlocked['managed'])
                                        <p class="text-sm text-soft" data-zt-mesh-shell>This server does not say what the panel may do with its mesh: update Cipi on it (<code>sudo cipi self-update &amp;&amp; sudo cipi api update</code>), or use <code>sudo cipi zt {{ $mesh['provider'] ?? 'tailscale' }}</code> at its shell.</p>
                                    @else
                                        <ul class="space-y-4">
                                            <li data-zt-mesh-ssh>
                                                <div class="flex items-center justify-between gap-3">
                                                    <span class="text-strong text-sm">SSH</span>
                                                    @if(! empty($meshLock['ssh']))
                                                        <button type="button" wire:click="unlockMesh('ssh')" data-confirm="Reopen SSH to the world? Port 22 answers every address again; fail2ban keeps watching it." data-confirm-label="Reopen SSH" class="btn btn-secondary btn-sm" wire:loading.attr="disabled" wire:target="unlockMesh, lockMesh"><x-cipi::icon name="unlock" /> Reopen</button>
                                                    @else
                                                        <button type="button" wire:click="lockMesh('ssh')" data-confirm="Close SSH to the world? Port 22 will answer on the {{ $meshView['label'] }} network only: from then on a device outside it cannot sign in, and if the server leaves the network the provider's console is the way back." data-confirm-label="Close SSH" data-confirm-danger class="btn btn-danger btn-sm" @disabled($meshBlocked['lock_ssh'] !== null) wire:loading.attr="disabled" wire:target="unlockMesh, lockMesh"><x-cipi::icon name="lock" /> Close</button>
                                                    @endif
                                                </div>
                                                @if(empty($meshLock['ssh']) && $meshBlocked['lock_ssh'] !== null)
                                                    <p class="field-hint" data-zt-mesh-why="ssh">{{ $meshBlocked['lock_ssh'] }}</p>
                                                @elseif(! empty($meshLock['ssh']) && ! empty($meshCfLock['ssh']))
                                                    <p class="field-hint">Cloudflare's own lock holds SSH too: reopening here leaves it closed until <code>sudo cipi zt ssh unlock</code> at the server.</p>
                                                @endif
                                            </li>
                                            <li data-zt-mesh-http>
                                                <div class="flex items-center justify-between gap-3">
                                                    <span class="text-strong text-sm">HTTP 80/443</span>
                                                    @if(! empty($meshLock['http']))
                                                        <button type="button" wire:click="unlockMesh('http')" data-confirm="Reopen 80/443 to the world? The sites, the panel and the API answer every address again." data-confirm-label="Reopen 80/443" class="btn btn-secondary btn-sm" wire:loading.attr="disabled" wire:target="unlockMesh, lockMesh"><x-cipi::icon name="unlock" /> Reopen</button>
                                                    @else
                                                        <button type="button" wire:click="lockMesh('http')" data-confirm="Close 80/443 to the world? Every site of this server, its panel and its API will answer on the {{ $meshView['label'] }} network only — visitors from the Internet get nothing, unless the sites are published through the Cloudflare tunnel." data-confirm-label="Close 80/443" data-confirm-danger class="btn btn-danger btn-sm" @disabled($meshBlocked['lock_http'] !== null) wire:loading.attr="disabled" wire:target="unlockMesh, lockMesh"><x-cipi::icon name="lock" /> Close</button>
                                                    @endif
                                                </div>
                                                @if(empty($meshLock['http']) && $meshBlocked['lock_http'] !== null)
                                                    <p class="field-hint" data-zt-mesh-why="http">{{ $meshBlocked['lock_http'] }}</p>
                                                @elseif(! empty($meshLock['http']) && ! empty($meshCfLock['http']))
                                                    <p class="field-hint">Cloudflare's own lock holds 80/443 too: reopening here leaves them closed until <code>sudo cipi zt unlock http</code> at the server.</p>
                                                @endif
                                            </li>
                                            @if($meshIsTailscale)
                                                <li data-zt-mesh-tailscale-ssh>
                                                    <div class="flex items-center justify-between gap-3">
                                                        <span class="text-strong text-sm">Tailscale SSH</span>
                                                        @if(! empty($meshSshInfo['provider_ssh']))
                                                            <button type="button" wire:click="setMeshSsh(false)" class="btn btn-secondary btn-sm" wire:loading.attr="disabled" wire:target="setMeshSsh">Turn off</button>
                                                        @else
                                                            <button type="button" wire:click="setMeshSsh(true)" data-confirm="Turn Tailscale SSH on? On the tailnet address, port 22 is then answered by Tailscale: who signs in, and as which user, is decided by the tailnet's policy — not by the keys on this server." data-confirm-label="Turn on" class="btn btn-secondary btn-sm" wire:loading.attr="disabled" wire:target="setMeshSsh">Turn on</button>
                                                        @endif
                                                    </div>
                                                    <p class="field-hint">{{ ! empty($meshSshInfo['provider_ssh']) ? 'On: the tailnet\'s policy says who signs in. With it on, SSH is closed to the world at the server\'s shell, not from here.' : 'Off: SSH over the network is OpenSSH, with the server\'s keys.' }}</p>
                                                </li>
                                            @endif
                                        </ul>
                                        <div class="mt-5 pt-4" style="border-top: 1px solid var(--border)" data-zt-mesh-leave>
                                            <button type="button" wire:click="leaveMesh" data-confirm="Leave the {{ $meshView['label'] }} network? What its locks closed is reopened to the world first, then the client is removed from the server. The machine stays listed in the provider's console until it is deleted there." data-confirm-label="Leave the network" data-confirm-danger class="btn btn-ghost btn-sm danger" @disabled($meshBlocked['leave'] !== null) wire:loading.attr="disabled" wire:target="leaveMesh"><x-cipi::icon name="link-slash" /> Leave the network</button>
                                            @if($meshBlocked['leave'] !== null)
                                                <p class="field-hint" data-zt-mesh-why="leave">{{ $meshBlocked['leave'] }}</p>
                                            @endif
                                        </div>
                                    @endif
                                @else
                                    <div class="card-header"><div><h2 class="card-title">In three steps</h2></div></div>
                                    <ol class="space-y-3 text-sm text-soft list-decimal pl-5">
                                        <li><span class="text-strong">Join.</span> The server installs the client, signs in with the key and lets the network through its firewall. Nothing is closed.</li>
                                        <li><span class="text-strong">Sign in once over it.</span> From a device of the network, <code>ssh cipi@&lt;the server's address on it&gt;</code>: that login is the proof the way in works.</li>
                                        <li><span class="text-strong">Close what you want.</span> SSH, then 80/443 if the sites are private or come through Cloudflare — each with its own button, each reopened the same way.</li>
                                    </ol>
                                    <p class="field-hint mt-4">One mesh per server; Cloudflare Tunnel may be on beside it. The same at the server's shell: <code>sudo cipi zt tailscale</code>, <code>sudo cipi zt netbird</code>.</p>
                                @endif
                            </div>
                        </div>
                    @endif

                    @if(! empty($ztd['enabled']))
                        <div class="card card-flush">
                            <div class="card-header p-5 mb-0"><div><h2 class="card-title">Hostnames</h2><p class="card-subtitle">What the tunnel serves and who may open it.</p></div></div>
                            <div class="table-scroll">
                                <table class="table-compact table-stack stack-all" data-zt-hostnames>
                                    <thead><tr><th>App</th><th>Domains</th><th>Access</th><th class="at-lg">Service tokens</th><th class="at-xl">After deploy</th></tr></thead>
                                    <tbody>
                                        @foreach((array) ($ztd['hostnames'] ?? []) as $h)
                                            <tr wire:key="zth-{{ $h['app'] ?? $loop->index }}">
                                                <td class="text-strong">{{ $h['app'] ?? '' }}@if(! empty($h['preview']))<span class="badge badge-blue ml-1">preview of {{ $h['preview']['parent'] ?? '' }}</span>@endif</td>
                                                <td class="font-mono text-xs" data-label="Domains">{{ $ztList($h['domains'] ?? []) ?? '—' }}</td>
                                                <td class="text-xs" data-label="Access">{{ $ztAccess($h['access'] ?? null) ?? 'public' }}</td>
                                                <td class="text-xs at-lg" data-label="Service tokens">{{ $ztList($h['service_tokens'] ?? []) ?? '—' }}</td>
                                                <td class="text-xs at-xl" data-label="After deploy">{{ ! empty($h['purge_on_deploy']) ? 'purges Cloudflare\'s cache' : '—' }}</td>
                                            </tr>
                                        @endforeach
                                        @foreach(['gui' => 'Panel', 'api' => 'API'] as $k => $label)
                                            @if(is_array($ztd[$k] ?? null) && ! empty($ztd[$k]['on_tunnel']))
                                                <tr wire:key="zth-{{ $k }}">
                                                    <td class="text-strong">{{ $label }}</td>
                                                    <td class="font-mono text-xs" data-label="Domains">{{ $ztd[$k]['domain'] ?? '' }}</td>
                                                    <td class="text-xs" data-label="Access">{{ $ztAccess($ztd[$k]['access'] ?? null) ?? 'public' }}</td>
                                                    <td class="text-xs at-lg" data-label="Service tokens">{{ $ztList($ztd[$k]['service_tokens'] ?? []) ?? '—' }}</td>
                                                    <td class="at-xl" data-label="After deploy"></td>
                                                </tr>
                                            @endif
                                        @endforeach
                                        @foreach((array) ($ztd['tcp'] ?? []) as $t)
                                            <tr wire:key="ztt-{{ $t['hostname'] ?? $loop->index }}">
                                                <td class="text-strong">{{ $t['service'] ?? 'tcp' }} <span class="text-muted">· 127.0.0.1:{{ $t['port'] ?? '' }}</span></td>
                                                <td class="font-mono text-xs" data-label="Domains">{{ $t['hostname'] ?? '' }}</td>
                                                <td class="text-xs" data-label="Access">{{ $ztList($t['allow'] ?? []) ?? 'anyone signed in' }}</td>
                                                <td class="at-lg" data-label="Service tokens"></td><td class="at-xl" data-label="After deploy"></td>
                                            </tr>
                                        @endforeach
                                        @if(is_array($ztd['ssh'] ?? null))
                                            <tr wire:key="zth-ssh">
                                                <td class="text-strong">SSH</td>
                                                <td class="font-mono text-xs" data-label="Domains">{{ $ztd['ssh']['hostname'] ?? '' }}</td>
                                                <td class="text-xs" data-label="Access">{{ $ztAccess($ztd['ssh']['access'] ?? null) ?? '—' }}@if(! empty($ztd['ssh']['certificates']['enabled']))<span class="block">short-lived certificates: {{ collect((array) ($ztd['ssh']['certificates']['users'] ?? []))->map(fn ($p, $u) => $u.' ← '.implode(', ', (array) $p))->implode('; ') }}</span>@endif</td>
                                                <td class="at-lg" data-label="Service tokens"></td><td class="at-xl" data-label="After deploy"></td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                            @if(! empty($ztd['missing']))
                                <p class="text-xs text-muted px-5 py-3">Not on the tunnel: {{ implode(', ', (array) $ztd['missing']) }} — <code>sudo cipi zt hostname add &lt;app&gt;</code>, or everything at once with <code>sudo cipi zt lockdown</code>.</p>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

        @elseif($activeTab === 'domain')
            @include('cipi-gui::partials.server-domain')
        @elseif($activeTab === 'certificates')
            @include('cipi-gui::partials.server-certificates')
        @elseif($activeTab === 'updates')
            @include('cipi-gui::partials.server-updates')
        @elseif($activeTab === 'aws')
            @include('cipi-gui::partials.server-aws')
        @elseif($activeTab === 'serverless')
            @include('cipi-gui::partials.server-serverless')
        @elseif($activeTab === 'sync')
            @include('cipi-gui::partials.server-sync')

        @elseif($activeTab === 'audit')
            @php
                $records = is_array($auditTrail['data'] ?? null) ? $auditTrail['data'] : [];
                $meta = is_array($auditTrail['meta'] ?? null) ? $auditTrail['meta'] : [];
                $total = (int) ($meta['total'] ?? 0);
                $perPage = max(1, (int) ($meta['per_page'] ?? 50));
                $pages = (int) ceil($total / $perPage);
                $srvSide = is_array($meta['sources']['server'] ?? null) ? $meta['sources']['server'] : null;
                $hasSources = is_array($meta['sources'] ?? null);
            @endphp
            <div class="space-y-4" data-audit-trail>
                <div class="card">
                    <div class="card-header">
                        <div>
                            <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="shield" /> Audit trail</h2>
                            <p class="card-subtitle">Who changed what on this server: through this panel, the API and MCP — by which token, for whom, from where — and on the server itself with <code>sudo cipi</code> over SSH, by cron or by a timer — the user who logged in, the SSH key and address of the session, the command without its secrets. Reads of a secret (an app's <code>.env</code>, the backup key) and refused requests too.</p>
                        </div>
                        <button type="button" wire:click="verifyAuditTrail" wire:loading.attr="disabled" wire:target="verifyAuditTrail" class="btn btn-secondary btn-sm"><x-cipi::icon name="shield" /> Verify the chains</button>
                    </div>
                    @if($auditChain !== null)
                        @php
                            $chains = [['The panel and the API', $auditChain, 'sudo cipi compliance']];
                            if (is_array($auditChain['server'] ?? null)) {
                                $chains[] = ['The server', $auditChain['server'], 'sudo cipi audit verify'];
                            }
                        @endphp
                        <div class="px-5 pb-4 space-y-2">
                            @foreach($chains as [$chainName, $ch, $chainCmd])
                                @php $chain = (string) ($ch['chain'] ?? ''); @endphp
                                <div data-audit-chain="{{ $chain }}">
                                    @if($chain === 'ok')
                                        <x-cipi::alert type="success">{{ $chainName }}: intact — {{ (int) ($ch['records'] ?? 0) }} records, #{{ $ch['first_seq'] ?? '?' }} to #{{ $ch['last_seq'] ?? '?' }}. Each one carries the hash of the one before it.</x-cipi::alert>
                                    @elseif($chain === 'empty')
                                        <x-cipi::alert type="info">{{ $chainName }}: nothing recorded yet.</x-cipi::alert>
                                    @elseif($chain === 'broken')
                                        <x-cipi::alert type="danger" title="{{ $chainName }}: the chain is broken at record #{{ $ch['broken_at'] ?? '?' }}">{{ $ch['reason'] ?? '' }}. Compare it with root's copy on the server: <code>{{ $chainCmd }}</code>.</x-cipi::alert>
                                    @elseif($chain === 'unavailable')
                                        <x-cipi::alert type="info">{{ $chainName }}: {{ $ch['reason'] ?? 'not available here' }}</x-cipi::alert>
                                    @else
                                        <x-cipi::alert type="warn">{{ $chainName }}: the chain could not be checked — {{ $ch['reason'] ?? '' }}</x-cipi::alert>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <form wire:submit="filterAuditTrail" class="px-5 pb-5 flex flex-wrap items-start gap-3" data-audit-filters>
                        <div class="w-24">
                            <label for="audit-days">Days</label>
                            <input id="audit-days" type="number" min="1" max="3650" wire:model="auditDays">
                            @error('auditDays') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="w-40">
                            <label for="audit-app">App</label>
                            <input id="audit-app" type="text" wire:model="auditApp" placeholder="any" class="font-mono">
                            @error('auditApp') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="audit-source">Where</label>
                            <select id="audit-source" wire:model="auditSource">
                                <option value="all">everywhere</option>
                                <option value="api">this panel, the API, MCP</option>
                                <option value="server">the server (sudo cipi)</option>
                            </select>
                        </div>
                        <div>
                            <label for="audit-kind">Kind</label>
                            <select id="audit-kind" wire:model="auditEvent">
                                <option value="">everything</option>
                                <option value="cli.action">changes on the server</option>
                                <option value="api.request">changes through the API</option>
                                <option value="api.read">secrets read</option>
                                <option value="mcp.call">MCP tools</option>
                                <option value="auth.denied">refused</option>
                            </select>
                        </div>
                        <label class="check field-action"><input type="checkbox" wire:model="auditShowReads"> Who opened this page</label>
                        <button type="submit" class="btn btn-primary field-action">Show</button>
                    </form>
                </div>

                @if($srvSide !== null && ($srvSide['available'] ?? true) === false && ! empty($srvSide['reason']))
                    <x-cipi::alert type="info" data-audit-server-missing>Changes made on the server over SSH are not in this list. {{ $srvSide['reason'] }}</x-cipi::alert>
                @elseif($auditTrail !== [] && ! $hasSources && $auditSource !== 'api')
                    <x-cipi::alert type="info" data-audit-server-missing>Changes made on the server over SSH are not in this list: this server's API does not read them yet. On the server: <code>sudo cipi self-update && sudo cipi api update</code>.</x-cipi::alert>
                @endif

                <div class="card">
                    @if($records === [])
                        <p class="text-sm text-muted">Nothing recorded in these {{ (int) ($meta['days'] ?? $auditDays) }} days.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="table-compact table-plain table-stack w-full">
                                <thead><tr><th>#</th><th>When</th><th>Who</th><th>From</th><th>What</th><th>Result</th></tr></thead>
                                <tbody>
                                    @foreach($records as $r)
                                        @php
                                            $isServer = ($r['source'] ?? 'api') === 'server';
                                            [$evLabel, $evClass] = $isServer ? $this->auditOriginBadge($r['origin'] ?? null) : $this->auditEventBadge($r['event'] ?? null);
                                            $when = \CipiGui\Support\Clock::local($r['ts'] ?? null);
                                            $st = (int) ($r['status'] ?? 0);
                                            $actorIp = (string) ($r['actor_ip'] ?? '');
                                            $seenIp = (string) ($r['ip'] ?? '');
                                        @endphp
                                        <tr wire:key="audit-{{ $isServer ? 's' : 'a' }}-{{ $r['seq'] ?? $loop->index }}" data-audit-seq="{{ $r['seq'] ?? '' }}" data-audit-source="{{ $isServer ? 'server' : 'api' }}">
                                            <td data-label="#" class="tabular-nums text-xs text-muted" title="{{ $isServer ? 'The server\'s ledger' : 'The API\'s trail' }}">{{ $isServer ? 'S' : '' }}{{ $r['seq'] ?? '' }}</td>
                                            <td data-label="When" class="text-xs whitespace-nowrap" title="{{ $r['ts'] ?? '' }}">{{ $when ? $when->format('Y-m-d H:i:s') : ($r['ts'] ?? '') }}</td>
                                            <td data-label="Who" class="text-xs">
                                                @if($isServer)
                                                    <span class="font-mono">{{ ($r['operator'] ?? '') !== '' ? $r['operator'] : (($r['sudo_user'] ?? '') !== '' ? $r['sudo_user'] : 'root') }}</span>
                                                    @if(!empty($r['key']))<div class="text-muted" title="{{ $r['key_fp'] ?? '' }}">key {{ $r['key'] }}</div>@elseif(!empty($r['key_fp']))<div class="text-muted font-mono">{{ $r['key_fp'] }}</div>@endif
                                                @else
                                                    <span class="font-mono">{{ $r['token']['name'] ?? '—' }}</span>
                                                    @if(!empty($r['actor']))<div class="text-muted">{{ $r['actor'] }}</div>@endif
                                                @endif
                                            </td>
                                            <td data-label="From" class="font-mono text-xs">
                                                @if($isServer)
                                                    {{ $seenIp !== '' ? $seenIp : '—' }}
                                                @elseif($actorIp !== '' && $actorIp !== $seenIp)
                                                    <span title="The address the panel saw for the person signed in">{{ $actorIp }}</span>
                                                    <div class="text-muted" title="The address the API saw: the panel">via {{ $seenIp }}</div>
                                                @else
                                                    {{ $seenIp }}
                                                @endif
                                            </td>
                                            <td data-label="What" class="text-xs">
                                                <span class="badge {{ $evClass }}">{{ $evLabel }}</span>
                                                @if($isServer)
                                                    <span>{{ $r['action'] ?? '' }}</span>
                                                    @if(!empty($r['command']))<div class="text-muted font-mono">{{ $r['command'] }}</div>@endif
                                                @elseif(!empty($r['tool']))
                                                    <span class="font-mono">{{ $r['tool'] }}</span>
                                                @else
                                                    <span class="font-mono">{{ $r['method'] ?? '' }} {{ $r['path'] ?? '' }}</span>
                                                @endif
                                                @if(!empty($r['app']) && ! $isServer)<span class="text-muted"> · {{ $r['app'] }}</span>@endif
                                            </td>
                                            <td data-label="Result">
                                                @if($isServer)
                                                    <span class="badge badge-green">done</span>
                                                @else
                                                    <span class="badge {{ $st >= 400 ? 'badge-red' : ($st >= 300 ? 'badge-amber' : 'badge-green') }}">{{ $st }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if($pages > 1)
                            <div class="flex items-center justify-between mt-3 text-sm">
                                <span class="text-muted">Page {{ $auditPage }} of {{ $pages }} · {{ $total }} records</span>
                                <span class="flex gap-2">
                                    @if($auditPage > 1)<button type="button" wire:click="auditTrailPage({{ $auditPage - 1 }})" class="btn btn-ghost btn-sm">Newer</button>@endif
                                    @if($auditPage < $pages)<button type="button" wire:click="auditTrailPage({{ $auditPage + 1 }})" class="btn btn-ghost btn-sm">Older</button>@endif
                                </span>
                            </div>
                        @endif
                        @if(!empty($meta['truncated']))<p class="field-hint mt-2">{{ $meta['truncated'] }}</p>@endif
                    @endif
                    <p class="field-hint mt-3">The person next to a token, and the address next to the panel's, are what the panel says: the API records them as claimed. Who did something on the server is read by the server itself — the user who logged in, the SSH key of the session — and kept by root in <code>/var/log/cipi/actions.jsonl</code>; everything is copied to <code>/var/log/cipi/audit.log</code>, sealed every night. On the server: <code>sudo cipi audit</code>.</p>
                </div>
            </div>
        @elseif($activeTab === 'ip')
            @php $entries = is_array($ipWhitelist['entries'] ?? null) ? $ipWhitelist['entries'] : []; @endphp
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="card lg:col-span-2">
                    <div class="card-header">
                        <div><h2 class="card-title flex items-center gap-2"><x-cipi::icon name="shield" /> API IP whitelist</h2><p class="card-subtitle">Who may call <code>/api</code> and <code>/mcp</code> on this server.</p></div>
                        <span class="badge {{ !empty($ipWhitelist['allow_all']) ? 'badge-amber' : 'badge-green' }}">{{ !empty($ipWhitelist['allow_all']) ? 'Open to any IP' : 'Restricted' }}</span>
                    </div>
                    @if(!empty($ipWhitelist['client_ip']))
                        <x-cipi::alert type="info" class="mb-4">This panel calls the API from <code>{{ $ipWhitelist['client_ip'] }}</code>. Cipi refuses to drop it — you cannot lock yourself out from here.</x-cipi::alert>
                    @endif
                    <ul>
                        @forelse($entries as $entry)
                            <li class="list-row">
                                <span class="font-mono text-strong">{{ $entry }}@if(($ipWhitelist['client_ip'] ?? null) === $entry)<span class="badge badge-accent ml-2">this panel</span>@endif</span>
                                @if($canManage && $entry !== '*' && ($ipWhitelist['client_ip'] ?? null) !== $entry)
                                    <button type="button" wire:click="removeIpWhitelistEntry(@js($entry))" data-confirm="Remove {{ $entry }}?" class="btn btn-ghost btn-sm danger">Remove</button>
                                @endif
                            </li>
                        @empty
                            <li class="text-muted">No entries.</li>
                        @endforelse
                    </ul>
                </div>
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Allow an address</h2></div>
                    @if($canManage)
                        <form wire:submit="addIpWhitelistEntry" class="space-y-3">
                            <input type="text" wire:model="ipWhitelistEntry" placeholder="203.0.113.10 or 10.0.0.0/8" class="font-mono" aria-label="IP or CIDR">
                            @error('ipWhitelistEntry') <p class="field-error">{{ $message }}</p> @enderror
                            <button type="submit" class="btn btn-primary w-full">Add</button>
                        </form>
                    @else
                        <p class="text-muted">Changing the whitelist needs Manage access to this server.</p>
                    @endif
                    @if($canManage && !empty($entries) && empty($ipWhitelist['allow_all']))
                        <button type="button" wire:click="allowAllIpWhitelist" data-confirm="Allow every client IP to call the API?" class="btn btn-ghost w-full mt-3">Allow all IPs</button>
                    @endif
                    <p class="field-hint mt-3">Stored in <code>{{ $ipWhitelist['file'] ?? '/etc/cipi/api-ip-whitelist' }}</code>.</p>
                </div>
            </div>
        @endif
    @endif

    @include('cipi-gui::partials.job-overlay')
    </div>
</div>
