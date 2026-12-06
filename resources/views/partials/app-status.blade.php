{{-- App → Health: how the app is doing inside (cipi app status). Included by livewire/app-detail. --}}
@php
    $st = $appStatus ?? null;
    $sched = is_array($st['scheduler'] ?? null) ? $st['scheduler'] : null;
    $procs = $st['processes'] ?? [];
    $dbs = $st['databases'] ?? [];
    $valkey = is_array($st['valkey'] ?? null) ? $st['valkey'] : null;
    $checks = $st['checks'] ?? [];
    $crit = (int) ($st['summary']['crit'] ?? count(array_filter($checks, fn ($c) => ($c['level'] ?? '') === 'crit')));
    $warn = (int) ($st['summary']['warn'] ?? count(array_filter($checks, fn ($c) => ($c['level'] ?? '') === 'warn')));
    $checkedAt = \CipiGui\Support\Clock::local($st['checked_at'] ?? null);
@endphp
<div class="space-y-4" data-app-status>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="heart" /> Health</h2>
            <p class="card-subtitle">What the HTTP check cannot see: the scheduler, the processes beside the app, the size of its data, what is wrong in its <code>.env</code>. Measured now, on the server.</p>
        </div>
        <button type="button" class="btn btn-secondary btn-sm" wire:click="loadAppStatus" wire:loading.attr="disabled" wire:target="loadAppStatus"><x-cipi::icon name="refresh" /> Check again</button>
    </div>

    @if(! $appStatusLoaded)
        <div class="card"><div class="skeleton h-32 w-full"></div></div>
    @elseif($appStatusUnavailable)
        <x-cipi::alert type="info">{{ $appStatusUnavailable }}</x-cipi::alert>
    @elseif($st)
        {{-- What is wrong first: nothing to read further when the list is empty. --}}
        <div class="card" data-status-checks>
            <div class="card-header">
                <div>
                    <h3 class="card-title flex items-center gap-2">
                        Checks
                        @if($crit > 0)<span class="badge badge-red">{{ $crit }} to fix</span>@endif
                        @if($warn > 0)<span class="badge badge-amber">{{ $warn }} to look at</span>@endif
                        @if($crit === 0 && $warn === 0)<span class="badge badge-green">All good</span>@endif
                    </h3>
                    @if($checkedAt)<p class="card-subtitle">Checked {{ $checkedAt->diffForHumans() }}</p>@endif
                </div>
            </div>
            @if($checks === [])
                <div class="px-5 pb-5"><p class="text-sm text-muted">Nothing found in the <code>.env</code> or the setup of this app.</p></div>
            @else
                <ul class="px-5 pb-5 space-y-2">
                    @foreach($checks as $check)
                        <li class="flex items-start gap-2 text-sm" data-check="{{ $check['check'] ?? '' }}" data-level="{{ $check['level'] ?? '' }}">
                            @php
                                $lvl = (string) ($check['level'] ?? '');
                                [$lvlIcon, $lvlClass] = match ($lvl) { 'crit' => ['x-circle', 'text-danger'], 'warn' => ['warning', 'text-warn'], default => ['info', 'text-muted'] };
                            @endphp
                            <x-cipi::icon :name="$lvlIcon" class="h-4 w-4 shrink-0 mt-0.5 {{ $lvlClass }}" />
                            <span>{{ $check['message'] ?? $check['check'] ?? '' }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="card" data-status-scheduler>
                <div class="card-header"><h3 class="card-title flex items-center gap-2"><x-cipi::icon name="clock" /> Scheduler</h3></div>
                @php [$schedLabel, $schedClass] = $this->schedulerStateBadge($sched['state'] ?? null); @endphp
                <dl class="kv">
                    <dt>State</dt><dd><span class="badge {{ $schedClass }}" data-scheduler-state="{{ $sched['state'] ?? 'n/a' }}">{{ $schedLabel }}</span></dd>
                    @if(($sched['state'] ?? null) !== 'n/a' && ($sched['enabled'] ?? false))
                        <dt>Last run</dt>
                        <dd>
                            @if(! empty($sched['last_run']))
                                {{ $this->statusAge($sched['age_seconds'] ?? null) }}
                                <span class="text-xs text-muted">· {{ \CipiGui\Support\Clock::local($sched['last_run'])?->format('Y-m-d H:i') }}</span>
                            @else
                                <span class="text-muted">None recorded yet</span>
                            @endif
                        </dd>
                        @if(isset($sched['last_exit']) && $sched['last_exit'] !== null)
                            <dt>Exit code</dt><dd class="font-mono text-xs {{ (int) $sched['last_exit'] === 0 ? '' : 'text-danger' }}">{{ (int) $sched['last_exit'] }}</dd>
                        @endif
                    @endif
                </dl>
                @if(($sched['state'] ?? null) === 'late')
                    <p class="px-5 pb-5 text-xs text-muted">It runs every minute: no run for longer than that means cron is not calling it, or a run never ends.</p>
                @elseif(($sched['state'] ?? null) === 'failing')
                    <p class="px-5 pb-5 text-xs text-muted">The last <code>schedule:run</code> ended with an error: the app's log says which task.</p>
                @endif
            </div>

            <div class="card" data-status-processes>
                <div class="card-header"><h3 class="card-title flex items-center gap-2"><x-cipi::icon name="cpu" /> Processes</h3></div>
                @if($procs === [])
                    <div class="px-5 pb-5"><p class="text-sm text-muted">No process runs beside this app: no queue worker, Horizon, Reverb or server of its own.</p></div>
                @else
                    <div class="table-scroll">
                        <table class="table-compact table-plain table-fit">
                            <tbody>
                                @foreach($procs as $proc)
                                    <tr wire:key="proc-{{ $proc['name'] ?? $loop->index }}">
                                        <td class="font-mono text-xs">{{ $proc['name'] ?? '—' }}</td>
                                        <td class="text-xs text-muted">{{ $proc['role'] ?? '' }}</td>
                                        <td class="text-right"><span class="badge {{ $this->processStateClass($proc['state'] ?? null) }}">{{ strtolower((string) ($proc['state'] ?? 'unknown')) }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="card" data-status-databases>
                <div class="card-header"><h3 class="card-title flex items-center gap-2"><x-cipi::icon name="database" /> Databases</h3></div>
                @if($dbs === [])
                    <div class="px-5 pb-5"><p class="text-sm text-muted">No database belongs to this app.</p></div>
                @else
                    <div class="table-scroll">
                        <table class="table-compact table-plain table-fit">
                            <tbody>
                                @foreach($dbs as $db)
                                    <tr wire:key="sdb-{{ $db['name'] ?? $loop->index }}">
                                        <td class="font-mono text-xs">{{ $db['name'] ?? '—' }}</td>
                                        <td class="text-xs text-muted">{{ $this->engineLabel($db['engine'] ?? null) }}</td>
                                        <td class="text-right tabular-nums text-xs">{{ $this->statusBytes($db['bytes'] ?? null) }}</td>
                                        <td class="text-right tabular-nums text-xs text-muted">{{ isset($db['tables']) && $db['tables'] !== null ? $db['tables'].' tables' : '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="card" data-status-valkey>
                <div class="card-header"><h3 class="card-title flex items-center gap-2"><x-cipi::icon name="bolt" /> Valkey</h3></div>
                @if($valkey === null)
                    <div class="px-5 pb-5"><p class="text-sm text-muted">This app does not use the server's Valkey.</p></div>
                @elseif(! ($valkey['reachable'] ?? true))
                    <div class="px-5 pb-5"><p class="text-sm text-danger">The Valkey on port {{ $valkey['port'] ?? '?' }} does not answer.</p></div>
                @else
                    <dl class="kv">
                        <dt>Instance</dt><dd>{{ ($valkey['target'] ?? '') === 'own' ? 'Its own' : 'Shared' }} <span class="font-mono text-xs text-muted">· port {{ $valkey['port'] ?? '?' }}</span></dd>
                        <dt>Memory</dt>
                        <dd class="tabular-nums">
                            {{ $this->statusBytes($valkey['used_memory'] ?? null) }}
                            @if(! empty($valkey['maxmemory']))<span class="text-muted"> of {{ $this->statusBytes($valkey['maxmemory']) }}</span>@endif
                        </dd>
                        <dt>Keys</dt><dd class="tabular-nums">{{ isset($valkey['keys']) && $valkey['keys'] !== null ? number_format((int) $valkey['keys']) : '—' }}</dd>
                    </dl>
                @endif
            </div>
        </div>
    @endif
</div>
