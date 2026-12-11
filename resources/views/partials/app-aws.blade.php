{{-- App → AWS: mail through SES, files on an S3 bucket of the app's own, the database on RDS, the cache on ElastiCache, the jobs on SQS (cipi aws). Included by livewire/app-detail. Nothing here deletes. --}}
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
    // RDS, ElastiCache and SQS: a server that knows them gives the three keys, null when unused.
    $aaData = is_array($aa) && array_key_exists('database', $aa);
    $aaDb = is_array($aa['database'] ?? null) ? $aa['database'] : null;
    $aaCache = is_array($aa['cache'] ?? null) ? $aa['cache'] : null;
    $aaQueues = is_array($aa['queues'] ?? null) ? $aa['queues'] : null;
    $aaDbOn = $aaDb && ! empty($aaDb['attached']);
    $aaCacheOn = $aaCache && ! empty($aaCache['attached']);
    $aaQueuesOn = $aaQueues && ! empty($aaQueues['attached']);
    $aaJobs = in_array($aaTarget, ['laravel', 'symfony'], true);   // cache and queues: not WordPress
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

        @if($aaData)
            {{-- The database on RDS --}}
            @php
                $dbState = $aaDbOn ? 'on' : ($aaDb && ! empty($aaDb['pending']) ? 'pending' : ($aaDb ? 'off' : 'none'));
                $dbWhere = $aaDb ? (string) ($aaDb['instance'] ?? '') : '';
            @endphp
            <div class="card" data-app-aws-database="{{ $dbState }}">
                <div class="card-header">
                    <div>
                        <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="database" /> Database on RDS</h3>
                        <p class="card-subtitle">
                            The same engine and version as the server, so moving it is a copy. The app gets a database, a user and a password of its own on the instance, read over TLS.
                            @if($aaTarget === 'laravel') DB_HOST and the rest in the app's .env.
                            @elseif($aaTarget === 'symfony') DATABASE_URL in the app's .env.
                            @else DB_HOST, DB_NAME, DB_USER and DB_PASSWORD in the app's .env.
                            @endif
                        </p>
                    </div>
                    @if($aaDb)
                        <span class="badge {{ match ($dbState) { 'on' => 'badge-green', 'pending' => 'badge-amber', default => 'badge-gray' } }}">{{ match ($dbState) { 'on' => 'On', 'pending' => 'Waiting for the instance', default => 'Off' } }}</span>
                    @endif
                </div>
                <div class="px-5 pb-5 space-y-4">
                    @if($aaDb)
                        <p class="text-sm" data-app-aws-database-where>
                            <span class="font-mono text-strong">{{ $dbWhere }}</span>
                            <span class="badge {{ ($aaDb['shared'] ?? null) === false ? 'badge-blue' : 'badge-gray' }}">{{ ($aaDb['shared'] ?? null) === false ? 'the app\'s own' : 'shared by the server\'s apps' }}</span>
                            <span class="text-muted text-xs">{{ \CipiGui\Support\AwsData::engineLabel($aaDb['engine'] ?? null, $aaDb['version'] ?? null) }}@if(!empty($aaDb['class'])) · {{ $aaDb['class'] }}@endif @if(!empty($aaDb['status'])) · {{ $aaDb['status'] }}@endif</span>
                        </p>
                        <p class="text-xs text-muted">Database <span class="font-mono">{{ $aaDb['name'] ?? '' }}</span>, user <span class="font-mono">{{ $aaDb['user'] ?? '' }}</span>@if(!empty($aaDb['endpoint'])) · <x-cipi::copyable :value="(string) $aaDb['endpoint'].':'.(string) ($aaDb['port'] ?? '')" class="font-mono" />@endif
                            @if($aaDbOn && !empty($aaDb['since'])) · since {{ \CipiGui\Support\Clock::local($aaDb['since'])?->diffForHumans() ?? $aaDb['since'] }}@if(($aaDb['copied'] ?? null) === false), started without a copy @endif @endif
                        </p>
                        @if($dbState === 'pending')
                            <x-cipi::alert type="info" data-app-aws-database-pending>The RDS instance was still being created when the job ended. The app still uses the database on the server: turn it on again once the instance is available, and the move finishes.</x-cipi::alert>
                        @endif
                    @endif
                    @if($aaEdit)
                        @if($aaDbOn)
                            <button type="button" class="btn btn-secondary btn-sm" wire:click="awsDatabaseOff" data-confirm="Put {{ $appName }} back on the database on the server, as it was when it moved? What the app wrote on RDS since then stays there and is not copied back. The database on RDS stays." @disabled($jobRunning)>Back to the server's database</button>
                        @else
                            <form wire:submit="awsDatabaseOn" class="space-y-3" data-app-aws-database-form>
                                @unless($aaDb)
                                    <label class="check"><input type="checkbox" wire:model="awsDbDedicated"> An instance of the app's own, instead of the one the server's apps share</label>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label for="aws-db-class">Class</label>
                                            <input id="aws-db-class" type="text" wire:model="awsDbClass" placeholder="db.t4g.micro" autocomplete="off" spellcheck="false" class="font-mono">
                                            @error('awsDbClass') <p class="field-error">{{ $message }}</p> @enderror
                                        </div>
                                        <div>
                                            <label for="aws-db-storage">Storage (GB)</label>
                                            <input id="aws-db-storage" type="text" inputmode="numeric" wire:model="awsDbStorage" placeholder="20" autocomplete="off" class="font-mono">
                                            @error('awsDbStorage') <p class="field-error">{{ $message }}</p> @enderror
                                        </div>
                                    </div>
                                    <p class="field-hint">Class and storage are for an instance created now: a shared instance that is there already is used as it is. Creating one takes 5 to 15 minutes, and AWS bills it by the hour for as long as it exists.</p>
                                @endunless
                                <fieldset class="space-y-1">
                                    <legend class="text-sm text-soft">The data</legend>
                                    <label class="check"><input type="radio" wire:model.live="awsDbCopy" value="copy"> Copy the app's database from the server</label>
                                    @if($aaDb)
                                        <label class="check"><input type="radio" wire:model.live="awsDbCopy" value="replace"> Copy it over what RDS holds from the last time</label>
                                    @endif
                                    <label class="check"><input type="radio" wire:model.live="awsDbCopy" value="none"> Do not copy: {{ $aaDb ? 'use what RDS holds' : 'start with an empty database' }}</label>
                                    @error('awsDbCopy') <p class="field-error">{{ $message }}</p> @enderror
                                </fieldset>
                                @if($aaTarget === 'laravel')
                                    <p class="field-hint">During the copy the app is in maintenance mode (php artisan down), and back up when it ends.</p>
                                @elseif($awsDbCopy !== 'none')
                                    <label class="check" data-app-aws-database-force><input type="checkbox" wire:model="awsDbForce"> Copy without a maintenance mode: what the app writes during the copy stays behind</label>
                                    <p class="field-hint">{{ $aaWp ? 'WordPress' : 'Symfony' }} has no maintenance mode Cipi can turn on: copy it when the site is quiet.</p>
                                @endif
                                <button type="submit" class="btn btn-primary" data-confirm="Move the database of {{ $appName }} to RDS? {{ $aaDb ? '' : 'An instance may be created first: 5 to 15 minutes, billed by the hour. ' }}The database on the server stays as it is." @disabled($jobRunning)>{{ $aaDb ? 'Turn on again' : 'Move to RDS' }}</button>
                            </form>
                        @endif
                    @endif
                </div>
            </div>

            @if($aaJobs)
                {{-- The cache on ElastiCache --}}
                @php $cacheState = $aaCacheOn ? 'on' : ($aaCache && ! empty($aaCache['pending']) ? 'pending' : ($aaCache ? 'off' : 'none')); @endphp
                <div class="card" data-app-aws-cache="{{ $cacheState }}">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="bolt" /> Cache on ElastiCache</h3>
                            <p class="card-subtitle">
                                Valkey on ElastiCache, over TLS. On the shared instance the app's user reaches only its own keys.
                                @if($aaTarget === 'laravel') REDIS_URL, REDIS_PREFIX and CACHE_STORE=redis in the app's .env — and SESSION_DRIVER=redis with the sessions.
                                @else REDIS_URL in the app's .env.
                                @endif
                            </p>
                        </div>
                        @if($aaCache)
                            <span class="badge {{ match ($cacheState) { 'on' => 'badge-green', 'pending' => 'badge-amber', default => 'badge-gray' } }}">{{ match ($cacheState) { 'on' => 'On', 'pending' => 'Waiting for the instance', default => 'Off' } }}</span>
                        @endif
                    </div>
                    <div class="px-5 pb-5 space-y-4">
                        @if($aaCache)
                            <p class="text-sm" data-app-aws-cache-where>
                                <span class="font-mono text-strong">{{ $aaCache['instance'] ?? '' }}</span>
                                <span class="badge {{ ($aaCache['shared'] ?? null) === false ? 'badge-blue' : 'badge-gray' }}">{{ ($aaCache['shared'] ?? null) === false ? 'the app\'s own' : 'shared by the server\'s apps' }}</span>
                                <span class="text-muted text-xs">{{ \CipiGui\Support\AwsData::engineLabel('valkey', $aaCache['version'] ?? null) }}@if(!empty($aaCache['class'])) · {{ $aaCache['class'] }}@endif @if(!empty($aaCache['status'])) · {{ $aaCache['status'] }}@endif</span>
                            </p>
                            <p class="text-xs text-muted">User <span class="font-mono">{{ $aaCache['user'] ?? '' }}</span>, keys under <span class="font-mono">{{ $aaCache['prefix'] ?? '' }}</span>@if(!empty($aaCache['sessions'])) · sessions too @endif</p>
                            @if($cacheState === 'pending')
                                <x-cipi::alert type="info" data-app-aws-cache-pending>The ElastiCache instance was still being created when the job ended. Turn it on again once the instance is available.</x-cipi::alert>
                            @endif
                            @if($aaCacheOn && ($aaCache['shared'] ?? null) !== false && $aaTarget === 'laravel')
                                <p class="field-hint">On a shared instance, php artisan cache:clear is refused: it would empty the other apps' keys too. Forget keys one by one, or use an instance of the app's own.</p>
                            @endif
                        @endif
                        @if($aaEdit)
                            <form wire:submit="awsCacheOn" class="space-y-3" data-app-aws-cache-form>
                                @unless($aaCache)
                                    <label class="check"><input type="checkbox" wire:model="awsCacheDedicated"> An instance of the app's own, instead of the one the server's apps share — it reaches every key</label>
                                    <div>
                                        <label for="aws-cache-class">Node type</label>
                                        <input id="aws-cache-class" type="text" wire:model="awsCacheClass" placeholder="cache.t4g.micro" autocomplete="off" spellcheck="false" class="font-mono">
                                        @error('awsCacheClass') <p class="field-error">{{ $message }}</p> @enderror
                                    </div>
                                    <p class="field-hint">The node type is for an instance created now: a shared instance that is there already is used as it is. Creating one takes 5 to 15 minutes, and AWS bills it by the hour for as long as it exists.</p>
                                @endunless
                                @if($aaTarget === 'laravel')
                                    <label class="check"><input type="checkbox" wire:model="awsCacheSessions"> Sessions on ElastiCache too — everyone signed in signs in again once</label>
                                @endif
                                <div class="flex flex-wrap gap-2">
                                    <button type="submit" class="btn btn-primary" data-confirm="{{ $aaCacheOn ? 'Save the cache settings of '.$appName.'?' : 'Keep the cache of '.$appName.' on ElastiCache? '.($aaCache ? '' : 'An instance may be created first: 5 to 15 minutes, billed by the hour. ').'What the cache holds now is not copied.' }}" @disabled($jobRunning)>{{ $aaCacheOn ? 'Save' : ($aaCache ? 'Turn on again' : 'Use ElastiCache') }}</button>
                                    @if($aaCacheOn)
                                        <button type="button" class="btn btn-secondary" wire:click="awsCacheOff" data-confirm="Put the cache of {{ $appName }} back on Valkey on the server? The cache on ElastiCache stays.{{ !empty($aaCache['sessions']) ? ' Everyone signed in signs in again once.' : '' }}" @disabled($jobRunning)>Turn off</button>
                                    @endif
                                </div>
                            </form>
                        @endif
                    </div>
                </div>

                {{-- The jobs on SQS --}}
                <div class="card" data-app-aws-queues="{{ $aaQueuesOn ? 'on' : ($aaQueues ? 'off' : 'none') }}">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="list-bullet" /> Jobs on SQS</h3>
                            <p class="card-subtitle">
                                Queues of the app's own, each with a dead-letter queue that keeps a job after 5 failed tries, for 14 days. The first is the default queue.
                                @if($aaTarget === 'laravel') QUEUE_CONNECTION=sqs in the app's .env; the workers of these queues read SQS. Not with Horizon.
                                @else MESSENGER_TRANSPORT_DSN (the first queue) and SQS_&lt;NAME&gt;_DSN in the app's .env (symfony/amazon-sqs-messenger).
                                @endif
                            </p>
                        </div>
                        @if($aaQueues)
                            <span class="badge {{ $aaQueuesOn ? 'badge-green' : 'badge-gray' }}">{{ $aaQueuesOn ? 'On' : 'Off' }}</span>
                        @endif
                    </div>
                    <div class="px-5 pb-5 space-y-4">
                        @if($aaQueues && !empty($aaQueues['queues']))
                            <div class="overflow-x-auto">
                                <table class="table-compact table-plain table-fit w-full" data-app-aws-queues-table>
                                    <thead><tr><th>Queue</th><th>On SQS</th><th>Waiting</th><th>Being run</th></tr></thead>
                                    <tbody>
                                        @foreach((array) $aaQueues['queues'] as $q)
                                            <tr wire:key="aws-queue-{{ $q['queue'] ?? $loop->index }}">
                                                <td class="font-mono text-xs">{{ $q['queue'] ?? '' }}@if($loop->first) <span class="badge badge-gray">default</span>@endif</td>
                                                <td class="font-mono text-xs text-muted">{{ $q['name'] ?? '' }}</td>
                                                <td class="text-xs">{{ isset($q['waiting']) && is_numeric($q['waiting']) ? number_format((int) $q['waiting']) : '—' }}</td>
                                                <td class="text-xs">{{ isset($q['in_flight']) && is_numeric($q['in_flight']) ? number_format((int) $q['in_flight']) : '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                        @if($aaEdit)
                            <form wire:submit="awsQueuesOn" class="space-y-3" data-app-aws-queues-form>
                                <div>
                                    <label for="aws-queue-names">Queues</label>
                                    <input id="aws-queue-names" type="text" wire:model="awsQueueNames" placeholder="default, pdf" autocomplete="off" spellcheck="false" class="font-mono">
                                    @error('awsQueueNames') <p class="field-error">{{ $message }}</p> @enderror
                                    <p class="field-hint">Up to 10. Those given replace the app's; a queue taken away stays on SQS with its jobs.</p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button type="submit" class="btn btn-primary" data-confirm="{{ $aaQueuesOn ? 'Set the SQS queues of '.$appName.'? The workers are restarted.' : 'Run the jobs of '.$appName.' on SQS? Jobs already waiting on the server\'s queue stay there: let the workers finish them first.' }}" @disabled($jobRunning)>{{ $aaQueuesOn ? 'Save the queues' : ($aaQueues ? 'Turn on again' : 'Use SQS') }}</button>
                                    @if($aaQueuesOn)
                                        <button type="button" class="btn btn-secondary" wire:click="awsQueuesOff" data-confirm="Put the jobs of {{ $appName }} back on its own queue connection? The SQS queues stay, with the jobs still waiting on them." @disabled($jobRunning)>Turn off</button>
                                    @endif
                                </div>
                            </form>
                        @endif
                    </div>
                </div>
            @endif
        @elseif(is_array($aa))
            <p class="field-hint" data-app-aws-data-unavailable>The database on RDS, the cache on ElastiCache and the jobs on SQS need an up-to-date Cipi on this server: <code>sudo cipi self-update &amp;&amp; sudo cipi api update</code>.</p>
        @endif

        {{-- What the code still needs --}}
        <div class="card" data-app-aws-doctor>
            <div class="card-header">
                <div>
                    <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="wrench" /> What the app's code needs</h3>
                    <p class="card-subtitle">The packages or plugins that read these settings, the firewall rule that keeps the server's role for root, the domain in SES{{ $aaData ? ', and whether the server reaches the database and the cache' : '' }}.</p>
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
        @if($aaData)
            <p class="field-hint" data-app-aws-data-destroy>The database on RDS, the cache and the queues stay as well when turned off. Deleting them is done on the server too: <code>sudo cipi aws database {{ $appName }} destroy --confirm={{ $appName }}</code> (a last dump is kept on the server; an instance of the app's own gets a final snapshot), <code>sudo cipi aws cache {{ $appName }} destroy --confirm={{ $appName }}</code>, <code>sudo cipi aws queues {{ $appName }} destroy --confirm={{ $appName }}</code>.</p>
        @endif
    @endif
</div>
