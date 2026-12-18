@if(($jobRunning ?? false) && ! ($showJobOverlay ?? false))
    {{-- Closed with "Run in background": keep polling, so the page reloads its data when the job finishes. --}}
    <span wire:poll.{{ config('cipi-gui.job_poll_interval_ms', 1500) }}ms="pollJob" aria-hidden="true"></span>
@endif
@if($showJobOverlay ?? false)
@php
    $status = $activeJobStatus ?? 'pending';
    $secrets = $status === 'completed' ? $this->jobSecrets() : [];
    $backupFile = $status === 'completed' ? $this->jobBackupFile() : null;
@endphp
<div class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="job-overlay-title"
     @if($jobRunning ?? false) wire:poll.{{ config('cipi-gui.job_poll_interval_ms', 1500) }}ms="pollJob" @endif>
    <div class="modal-content modal-lg">
        <div class="modal-header">
            <div class="flex items-center gap-3 min-w-0">
                @if($status === 'completed')
                    <div class="job-status-icon job-status-icon-success" aria-hidden="true"><x-cipi::icon name="check" stroke="2.5" /></div>
                @elseif($status === 'failed')
                    <div class="job-status-icon job-status-icon-error" aria-hidden="true"><x-cipi::icon name="x" stroke="2.5" /></div>
                @else
                    <div class="spinner spinner-lg" aria-hidden="true"></div>
                @endif
                <div class="min-w-0">
                    <h2 id="job-overlay-title" class="modal-title truncate">{{ $jobLabel ?: 'Processing…' }}</h2>
                    <p class="text-xs text-muted mt-0.5 flex flex-wrap items-center gap-2">
                        <span class="badge {{ $status === 'completed' ? 'badge-green' : ($status === 'failed' ? 'badge-red' : 'badge-accent') }}">{{ ucfirst($status) }}</span>
                        @if($activeJobStartedAt)
                            {{-- When the job started and ended are attributes, read at every tick: with the end
                                 as Alpine state, set up once, the clock of a finished job kept counting on
                                 Livewire 3 (x-data is not read again when it changes). --}}
                            <span class="tabular-nums" data-job-clock
                                  data-start="{{ (int) $activeJobStartedAt }}" data-end="{{ $activeJobFinishedAt ? (int) $activeJobFinishedAt : '' }}"
                                  x-data="{ now: Date.now(), timer: null,
                                            init() { this.timer = setInterval(() => { this.now = Date.now(); if (this.$el.dataset.end) clearInterval(this.timer) }, 1000) },
                                            destroy() { clearInterval(this.timer) } }"
                                  x-text="cipiDuration((($el.dataset.end ? Number($el.dataset.end) : now) - Number($el.dataset.start)) / 1000)"></span>
                        @endif
                        @if($activeJobType)
                            <code class="text-2xs">{{ $activeJobType }}</code>
                        @endif
                    </p>
                </div>
            </div>
            @if(!($jobRunning ?? false))
                <button type="button" class="btn btn-ghost btn-icon btn-sm" wire:click="dismissJob" aria-label="Close"><x-cipi::icon name="x" /></button>
            @endif
        </div>

        <div class="modal-body space-y-4">
            @php $published = $this->jobDeployPublished(); @endphp
            @if($activeJobError)
                @if($published)
                    <x-cipi::alert type="warn" title="The release is live, but the command then failed">{{ $activeJobError }}</x-cipi::alert>
                @else
                    <x-cipi::alert type="danger" title="The job failed">{{ $activeJobError }}</x-cipi::alert>
                @endif
            @endif

            @if($showDeployHints && !empty($deployHints))
                <x-cipi::alert type="{{ $published ? 'info' : 'warn' }}" title="{{ $published ? 'What to check' : 'Deploy troubleshooting' }}">
                    <ul class="space-y-1 mt-1" style="list-style:disc;padding-left:1.1rem;">
                        @foreach($deployHints as $hint)
                            <li>{{ $hint }}</li>
                        @endforeach
                    </ul>
                </x-cipi::alert>
            @endif

            @if(in_array($status, ['completed', 'failed'], true))
                @include('cipi-gui::partials.job-repository-access')
                @if($ymlResult = $this->jobYmlApply())
                    @include('cipi-gui::partials.yml-apply-result', ['ymlResult' => $ymlResult])
                @endif
                @if($status === 'completed' && ($engineGone = $this->jobEngineUninstall()))
                    @include('cipi-gui::partials.job-engine-uninstall', ['engineGone' => $engineGone])
                @endif
            @endif

            @if($secrets !== [])
                <div class="card p-4" style="border-color: var(--accent-line);">
                    <div class="flex items-center gap-2 mb-2">
                        <x-cipi::icon name="key" class="h-4 w-4 text-accent" />
                        <p class="font-semibold text-strong">Save these credentials now</p>
                    </div>
                    <p class="text-xs text-muted mb-2">They are shown once and are not stored by the panel.</p>
                    @foreach($secrets as $secret)
                        <x-cipi::secret :label="$secret['label']" :value="$secret['value']" :masked="$secret['masked']" />
                    @endforeach
                </div>
            @endif

            @if($backupFile !== null)
                <div class="card p-4" data-backup-file>
                    <div class="flex items-center gap-2 mb-2">
                        <x-cipi::icon name="database" class="h-4 w-4 text-muted" />
                        <p class="font-semibold text-strong">Backup saved on the server</p>
                    </div>
                    <p class="text-xs text-muted mb-2">The file stays there: Restore can read it back from this path.</p>
                    <x-cipi::secret label="Backup file" :value="$backupFile" />
                </div>
            @endif

            @php $liveLines = ($jobRunning ?? false) ? $this->jobLiveLines() : []; @endphp
            {{-- Four things can stand here, one after the other: the wait, the output as it comes, the
                 output of the finished job, its result. Each has a wire:key, so one is never patched
                 into the next: the live terminal sits in a wrapper the final one does not have, and
                 patched in place the wrapper became the terminal, the terminal its header — with
                 the Copy and MD buttons of a finished job left pointing at nothing. --}}
            @if($liveLines !== [])
                {{-- The job is running and its command has printed something: follow it. --}}
                <div data-job-live wire:key="job-terminal-live">
                    @include('cipi-gui::partials.terminal', ['lines' => $liveLines, 'title' => 'cipi · '.($activeJobType ?? 'output'), 'subtitle' => 'live', 'follow' => true])
                </div>
            @elseif($activeJobOutput)
                @include('cipi-gui::partials.terminal', ['lines' => explode("\n", $activeJobOutput), 'title' => 'cipi · '.($activeJobType ?? 'output'), 'terminalKey' => 'job-terminal-output'])
            @elseif($activeJobResult && $secrets === [] && $backupFile === null)
                @include('cipi-gui::partials.terminal', [
                    'lines' => explode("\n", json_encode($activeJobResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)),
                    'title' => 'result.json',
                    'terminalKey' => 'job-terminal-result',
                ])
            @elseif($jobRunning ?? false)
                <div class="terminal" wire:key="job-terminal-waiting">
                    <div class="terminal-header">
                        <span class="terminal-dot" style="background:#ff5f57;"></span>
                        <span class="terminal-dot" style="background:#febc2e;"></span>
                        <span class="terminal-dot" style="background:#28c840;"></span>
                        <span class="terminal-title">waiting for the server…</span>
                    </div>
                    <div class="terminal-body">
                        <div class="terminal-line dim">$ queued on the Cipi API — its output shows here as the command prints it</div>
                        <div class="terminal-line"><span class="spinner" style="width:.75rem;height:.75rem;vertical-align:middle;"></span></div>
                    </div>
                </div>
            @endif

            @if($activeJobId)
                <p class="text-2xs text-subtle font-mono">job {{ $activeJobId }}</p>
            @endif
        </div>

        <div class="modal-footer">
            @if($jobRunning ?? false)
                <span class="text-xs text-muted mr-auto self-center">The job keeps running on the server if you close this; the page updates when it finishes.</span>
                <button type="button" wire:click="dismissJob" class="btn btn-secondary">Run in background</button>
            @else
                <button type="button" wire:click="dismissJob" class="btn btn-primary">Done</button>
            @endif
        </div>
    </div>
</div>
@endif
