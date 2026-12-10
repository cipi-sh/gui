{{-- App → AWS: mail through SES, files on an S3 bucket of the app's own (cipi aws). Included by livewire/app-detail. Nothing here deletes. --}}
@php
    $aa = $appAws ?? null;
    $aaMail = is_array($aa['mail'] ?? null) ? $aa['mail'] : null;
    $aaStorage = is_array($aa['storage'] ?? null) ? $aa['storage'] : null;
    $aaTarget = (string) ($aa['target'] ?? '');
    $aaSupported = in_array($aaTarget, ['laravel', 'symfony', 'wp-dotenv', 'wp-config'], true);
    $aaEdit = (bool) ($can['edit'] ?? false);
    $aaMailOn = $aaMail && ! empty($aaMail['attached']);
    $aaStorageOn = $aaStorage && ! empty($aaStorage['attached']);
    $aaWp = str_starts_with($aaTarget, 'wp-');
@endphp
<div class="space-y-4" data-app-aws>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="cloud" /> AWS</h2>
            <p class="card-subtitle">The app's mail through Amazon SES and its files on an S3 bucket of its own. The server gives the app an IAM user of its own and writes its key where the app reads it — the panel never sees the secret.</p>
        </div>
        <button type="button" class="btn btn-secondary btn-sm" wire:click="loadAppAws" wire:loading.attr="disabled" wire:target="loadAppAws"><x-cipi::icon name="refresh" /> Read again</button>
    </div>

    @if(! $appAwsLoaded)
        <div class="card"><div class="skeleton h-32 w-full"></div></div>
    @elseif($appAwsUnavailable)
        <x-cipi::alert type="info" data-app-aws-unavailable>
            {{ $appAwsUnavailable }}
            @if($appAwsNotSetUp && $serverId)
                <a href="{{ route('cipi-gui.server-manage', ['serverId' => $serverId, 'tab' => 'aws']) }}" class="text-link">Server → AWS</a>
            @endif
        </x-cipi::alert>
    @elseif(! $aaSupported)
        <x-cipi::alert type="info" data-app-aws-unsupported>SES and S3 are wired for Laravel, Symfony and WordPress apps: this one is none of them.</x-cipi::alert>
    @else
        <p class="text-xs text-muted" data-app-aws-target>Wired as {{ $this->awsTargetLabel($aaTarget) }} · {{ $aa['region'] ?? '' }}@if(!empty($aa['user'])) · IAM user <span class="font-mono">{{ $aa['user'] }}</span>, key <span class="font-mono">{{ $aa['key_id'] ?? '—' }}</span>@endif</p>

        {{-- Mail through SES --}}
        <div class="card" data-app-aws-mail="{{ $aaMailOn ? 'on' : ($aaMail ? 'off' : 'none') }}">
            <div class="card-header">
                <div>
                    <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="mail" /> Mail through SES</h3>
                    <p class="card-subtitle">
                        @if($aaTarget === 'laravel') MAIL_MAILER=ses in the app's .env.
                        @elseif($aaTarget === 'symfony') MAILER_DSN=ses+api://… in the app's .env (symfony/amazon-mailer).
                        @else The keys WP Offload SES reads.
                        @endif
                        The earlier settings come back when it is turned off.
                    </p>
                </div>
                @if($aaMail)
                    <span class="badge {{ $aaMailOn ? 'badge-green' : 'badge-gray' }}">{{ $aaMailOn ? 'On' : 'Off' }}</span>
                @endif
            </div>
            <div class="px-5 pb-5 space-y-4">
                @if($aaMail)
                    <p class="text-sm">
                        <span class="font-mono text-strong">{{ $aaMail['domain'] ?? '' }}</span>
                        @if(!empty($aaMail['verified']))
                            <span class="badge badge-green">verified</span>
                        @else
                            <span class="badge badge-amber">not verified yet</span>
                        @endif
                        @if(!empty($aaMail['dkim_status']))<span class="text-muted text-xs">DKIM {{ strtolower((string) $aaMail['dkim_status']) }}</span>@endif
                    </p>
                    @if(empty($aaMail['verified']) && !empty($aaMail['records']))
                        <div data-app-aws-dkim>
                            <p class="text-sm text-soft mb-2">Add these records at the DNS of the domain; SES checks them by itself.</p>
                            <div class="overflow-x-auto">
                                <table class="table-compact table-plain table-fit w-full">
                                    <thead><tr><th>Type</th><th>Name</th><th>Value</th></tr></thead>
                                    <tbody>
                                        @foreach((array) $aaMail['records'] as $r)
                                            <tr wire:key="aws-dkim-{{ $loop->index }}">
                                                <td class="text-xs">{{ $r['type'] ?? 'CNAME' }}</td>
                                                <td class="text-xs"><x-cipi::copyable :value="(string) ($r['name'] ?? '')" class="font-mono" /></td>
                                                <td class="text-xs"><x-cipi::copyable :value="(string) ($r['value'] ?? '')" class="font-mono" /></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                    @if(($aaMail['sandbox'] ?? null) === true)
                        <x-cipi::alert type="warning" data-app-aws-sandbox>The AWS account is in the SES sandbox: it sends only to addresses verified in SES. Ask AWS for production access in the SES console of {{ $aa['region'] ?? 'the region' }}.</x-cipi::alert>
                    @endif
                    @if(isset($aaMail['max_24h']) && is_numeric($aaMail['max_24h']))
                        <p class="text-xs text-muted">Up to {{ number_format((int) $aaMail['max_24h']) }} messages a day for the account.</p>
                    @endif
                @endif
                @if($aaEdit)
                    @if($aaMailOn)
                        <button type="button" class="btn btn-secondary btn-sm" wire:click="awsMailOff" data-confirm="Stop sending the mail of {{ $appName }} through SES? Its earlier mail settings come back; the SES identity stays." @disabled($jobRunning)>Turn off</button>
                    @else
                        <form wire:submit="awsMailOn" class="space-y-3" data-app-aws-mail-form>
                            <div>
                                <label for="aws-mail-domain">The domain the app sends from</label>
                                <input id="aws-mail-domain" type="text" wire:model="awsMailDomain" placeholder="example.com" autocomplete="off" spellcheck="false" class="font-mono">
                                @error('awsMailDomain') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <label class="check"><input type="checkbox" wire:model="awsMailForce"> Replace AWS keys the app already has</label>
                            <button type="submit" class="btn btn-primary" data-confirm="Send the mail of {{ $appName }} through SES? The app gets an IAM user of its own and its mail settings change." @disabled($jobRunning)>{{ $aaMail ? 'Turn on again' : 'Send through SES' }}</button>
                        </form>
                    @endif
                @endif
            </div>
        </div>

        {{-- Files on S3 --}}
        <div class="card" data-app-aws-storage="{{ $aaStorageOn ? 'on' : ($aaStorage ? 'off' : 'none') }}">
            <div class="card-header">
                <div>
                    <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="package" /> Files on S3</h3>
                    <p class="card-subtitle">
                        A bucket of the app's own: versioning (old versions kept 30 days), no ACLs, HTTPS only. Anyone may read only what is under the public prefixes.
                        @if($aaTarget === 'laravel') FILESYSTEM_DISK=s3 and AWS_BUCKET in the app's .env.
                        @elseif($aaTarget === 'symfony') AWS_BUCKET in the app's .env, for a Flysystem S3 storage.
                        @else The settings WP Offload Media reads.
                        @endif
                    </p>
                </div>
                @if($aaStorage)
                    <span class="badge {{ $aaStorageOn ? 'badge-green' : 'badge-gray' }}">{{ $aaStorageOn ? 'On' : 'Off' }}</span>
                @endif
            </div>
            <div class="px-5 pb-5 space-y-4">
                @if($aaStorage)
                    <p class="text-sm">Bucket <x-cipi::copyable :value="(string) ($aaStorage['bucket'] ?? '')" class="font-mono" />
                        · public: @if(!empty($aaStorage['public']))<span class="font-mono">{{ implode(', ', (array) $aaStorage['public']) }}</span>@else <span class="text-muted">nothing (private)</span>@endif
                    </p>
                @endif
                @if($aaEdit)
                    <form wire:submit="awsStorageOn" class="space-y-3" data-app-aws-storage-form>
                        <div>
                            <label for="aws-public">Prefixes anyone may read</label>
                            <input id="aws-public" type="text" wire:model="awsPublic" placeholder="avatars/, media/ — empty: all private" autocomplete="off" spellcheck="false" class="font-mono">
                            @error('awsPublic') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        @unless($aaStorageOn)
                            <label class="check"><input type="checkbox" wire:model="awsStorageForce"> Replace AWS keys the app already has</label>
                        @endunless
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary" data-confirm="{{ $aaStorageOn ? 'Set the public prefixes of the bucket? Those given replace the ones it has.' : 'Keep the files of '.$appName.' on a bucket of its own? Its storage settings change; files already on the server are not moved.' }}" @disabled($jobRunning)>{{ $aaStorageOn ? 'Save the prefixes' : ($aaStorage ? 'Turn on again' : 'Use a bucket') }}</button>
                            @if($aaStorageOn)
                                <button type="button" class="btn btn-secondary" wire:click="awsStorageOff" data-confirm="Put the files of {{ $appName }} back on the server's disk? The bucket and its files stay." @disabled($jobRunning)>Turn off</button>
                            @endif
                        </div>
                    </form>

                    @if($aaStorage)
                        <form wire:submit="awsSync" class="space-y-3 p-4 rounded-lg bg-raised" data-app-aws-sync>
                            <p class="text-sm text-soft"><strong class="text-strong">Copy existing files to the bucket.</strong> Nothing is deleted, on either side; a copy that stops goes on where it was when run again.</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label for="aws-sync-from">Folder in ~/shared</label>
                                    <input id="aws-sync-from" type="text" wire:model="awsSyncFrom" placeholder="{{ $aaWp ? 'wp-content/uploads' : 'storage/app/public' }}" autocomplete="off" spellcheck="false" class="font-mono">
                                    @error('awsSyncFrom') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label for="aws-sync-to">Prefix in the bucket</label>
                                    <input id="aws-sync-to" type="text" wire:model="awsSyncTo" placeholder="{{ $aaWp ? 'wp-content/uploads/' : 'avatars/' }}" autocomplete="off" spellcheck="false" class="font-mono">
                                    @error('awsSyncTo') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            <button type="submit" class="btn btn-secondary btn-sm" data-confirm="Copy these files to the bucket? A large folder can take a while." @disabled($jobRunning)><x-cipi::icon name="upload" /> Copy</button>
                        </form>
                    @endif
                @endif
            </div>
        </div>

        {{-- What the code still needs --}}
        <div class="card" data-app-aws-doctor>
            <div class="card-header">
                <div>
                    <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="wrench" /> What the app's code needs</h3>
                    <p class="card-subtitle">The packages or plugins that read these settings, the firewall rule that keeps the server's role for root, the domain in SES.</p>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" wire:click="checkAppAws" wire:loading.attr="disabled" wire:target="checkAppAws">Check</button>
            </div>
            <div class="px-5 pb-5">
                @if($appAwsDoctorError)
                    <p class="text-sm text-muted">{{ $appAwsDoctorError }}</p>
                @elseif($appAwsDoctor !== null)
                    <ul class="space-y-2 text-sm">
                        @foreach((array) ($appAwsDoctor['checks'] ?? []) as $c)
                            @php
                                $st = (string) ($c['status'] ?? 'info');
                                [$stIcon, $stClass] = match ($st) { 'ok' => ['check-circle', 'text-success'], 'fail' => ['x-circle', 'text-danger'], 'warn' => ['warning', 'text-warn'], default => ['info', 'text-muted'] };
                            @endphp
                            <li class="flex gap-2" data-aws-check="{{ $st }}" wire:key="aws-check-{{ $loop->index }}">
                                <x-cipi::icon :name="$stIcon" class="h-4 w-4 shrink-0 mt-0.5 {{ $stClass }}" />
                                <span><span class="text-strong">{{ $c['item'] ?? '' }}</span>@if(!empty($c['hint'])) <span class="text-muted">— <span class="font-mono text-xs">{{ $c['hint'] }}</span></span>@endif</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="text-sm text-muted">Not checked yet.</p>
                @endif
            </div>
        </div>

        @if($aaEdit && !empty($aa['key_id']))
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" class="btn btn-secondary btn-sm" wire:click="awsRotateKey" data-confirm="Give the IAM user of {{ $appName }} a new access key? It is written where the app reads it, then the old one is deleted. A Laravel app with a cached config picks it up at its next deploy." @disabled($jobRunning)><x-cipi::icon name="key" /> Rotate the access key</button>
            </div>
        @endif
        <p class="field-hint">Turning off keeps the SES identity, the bucket and its files. Deleting them is done on the server: <code>sudo cipi aws mail {{ $appName }} destroy --confirm={{ $appName }}</code>, <code>sudo cipi aws storage {{ $appName }} destroy --confirm={{ $appName }}</code> (a bucket with files is refused).</p>
    @endif
</div>
