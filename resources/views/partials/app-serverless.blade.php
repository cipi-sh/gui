{{-- App → Lambda: a Laravel app on AWS Lambda too, with Bref (cipi serverless). Included by livewire/app-detail. Nothing here runs artisan on Lambda or removes Lambda from the server. --}}
@php
    $as = $appSls ?? null;
    $asOn = (bool) ($as['enabled'] ?? false);
    $asMode = (string) ($as['mode'] ?? '');
    $asP = is_array($as['primary'] ?? null) ? $as['primary'] : [];
    $asEdit = (bool) ($can['edit'] ?? false);
    $asDeploy = (bool) ($can['deploy'] ?? false);
    $asLogs = (bool) ($can['logs'] ?? false);
    $asCert = (string) ($asP['cert_status'] ?? '');
    $asLive = (bool) ($asP['live'] ?? false);
    $asDist = (string) ($asP['distribution_domain'] ?? '');
    $asEnv = is_array($as['env'] ?? null) ? $as['env'] : [];
@endphp
<div class="space-y-4" data-app-serverless>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="bolt" /> Lambda</h2>
            <p class="card-subtitle">The app on AWS Lambda too, with Bref. <strong>Offload</strong>: a few URL prefixes go to a function — a PDF, an export, an import — and the rest stays on this server, under nginx. <strong>Primary</strong>: the whole app behind CloudFront and API Gateway, with this server as the fallback. Every deploy here is a deploy on Lambda too; the database, Valkey and mail stay on this server.</p>
        </div>
        <button type="button" class="btn btn-secondary btn-sm" wire:click="loadAppServerless" wire:loading.attr="disabled" wire:target="loadAppServerless"><x-cipi::icon name="refresh" /> Read again</button>
    </div>

    @if(! $appSlsLoaded)
        <div class="card"><div class="skeleton h-32 w-full"></div></div>
    @elseif($appSlsUnavailable)
        <x-cipi::alert type="info" data-app-serverless-unavailable>
            {{ $appSlsUnavailable }}
            @if($appSlsNotSetUp && $serverId)
                <a href="{{ route('cipi-gui.server-manage', ['serverId' => $serverId, 'tab' => 'serverless']) }}" class="text-link">Server → Lambda</a>
            @endif
        </x-cipi::alert>
    @else
        @if($asOn)
            {{-- What is live --}}
            <div class="card" data-app-serverless-state="{{ $asMode }}">
                <div class="card-header">
                    <div>
                        <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="rocket" /> On Lambda — {{ $asMode === 'primary' ? 'the whole app' : 'some routes' }}</h3>
                        <p class="card-subtitle font-mono">{{ $as['functions']['web'] ?? '' }} · {{ $as['memory'] ?? '—' }} MB · {{ $as['timeout'] ?? '—' }} s · concurrency {{ $as['concurrency'] ?? '—' }}@if(($as['concurrency_reserved'] ?? null) === false) <span class="text-warn">(not reserved: the account's quota is too low)</span>@endif · PHP {{ $as['php'] ?? '—' }} {{ $as['arch'] ?? '' }}</p>
                    </div>
                    <span class="badge badge-green">{{ $asMode }}</span>
                </div>
                <div class="px-5 pb-5 space-y-4">
                    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-x-6 gap-y-3 text-sm">
                        <div><dt class="text-muted">Live</dt><dd class="text-strong">version <span class="font-mono">{{ $as['alias_version'] ?? $as['version'] ?? '—' }}</span>, release <span class="font-mono">{{ $as['release'] ?? '—' }}</span></dd></div>
                        <div><dt class="text-muted">Deployed</dt><dd class="text-strong">{{ \CipiGui\Support\Clock::local($as['deployed_at'] ?? null)?->diffForHumans() ?? '—' }}</dd></div>
                        <div><dt class="text-muted">Environment</dt><dd class="text-strong">{{ (int) ($asEnv['ssm'] ?? 0) }} secrets in SSM, {{ (int) ($asEnv['inline'] ?? 0) }} settings inline <span class="text-muted text-xs">· synced {{ \CipiGui\Support\Clock::local($asEnv['synced_at'] ?? null)?->diffForHumans() ?? '—' }}</span></dd></div>
                    </dl>
                    @if(($as['in_sync'] ?? true) === false)
                        <x-cipi::alert type="warning" data-app-serverless-drift>This server runs release <span class="font-mono">{{ $as['release_on_ec2'] ?? '—' }}</span>, Lambda <span class="font-mono">{{ $as['release'] ?? '—' }}</span>: the last deploy on Lambda did not go through. Deploy on Lambda again — the reason is in the deploy's notification and in the function's logs.</x-cipi::alert>
                    @endif
                    @if($asMode === 'offload')
                        <div data-app-serverless-routes>
                            <p class="text-sm text-muted mb-1">Sent to Lambda by nginx (with this app's basic auth, if it has one) — everything else stays here:</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach((array) ($as['routes'] ?? []) as $r)
                                    <span class="badge badge-gray font-mono" wire:key="sls-route-{{ $loop->index }}">{{ $r }}</span>
                                @endforeach
                            </div>
                            <p class="field-hint mt-2">Lambda's own limits: a request body up to 4 MB (past it nginx answers 413), an answer up to about 6 MB.</p>
                        </div>
                    @endif
                    @if($asDeploy)
                        <div class="flex flex-wrap items-center gap-3">
                            <button type="button" class="btn btn-secondary btn-sm" wire:click="deployServerless" data-confirm="Deploy the release of this server on Lambda? The function is checked first; the live version changes only if the check passes." @disabled($jobRunning)><x-cipi::icon name="rocket" /> Deploy on Lambda</button>
                            <label class="check text-sm"><input type="checkbox" wire:model="slsDeployForce"> even if it is already there</label>
                            <button type="button" class="btn btn-secondary btn-sm" wire:click="syncServerlessEnv" data-confirm="Send the app's .env to the function again? Secrets go to SSM Parameter Store, never into the function's settings; a new version goes live after the check." @disabled($jobRunning)><x-cipi::icon name="key" /> Sync the environment</button>
                        </div>
                    @endif
                </div>
            </div>

            @if($asMode === 'primary')
                {{-- Primary: certificate, CloudFront, the DNS --}}
                <div class="card" data-app-serverless-primary="{{ $asLive ? 'live' : ($asDist !== '' ? 'ready' : 'pending') }}">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="globe" /> CloudFront in front of the app</h3>
                            <p class="card-subtitle">{{ implode(', ', (array) ($asP['domains'] ?? [])) }} — the build and static files from S3, a few prefixes kept on this server, everything else to the function.</p>
                        </div>
                        <span class="badge {{ $asLive ? 'badge-green' : 'badge-gray' }}">{{ $asLive ? 'traffic on Lambda' : 'traffic on this server' }}</span>
                    </div>
                    <div class="px-5 pb-5 space-y-4">
                        <p class="text-sm">Certificate (ACM, us-east-1):
                            @if($asCert === 'ISSUED')<span class="badge badge-green">issued</span>
                            @elseif($asCert !== '')<span class="badge badge-amber">{{ strtolower(str_replace('_', ' ', $asCert)) }}</span>
                            @else<span class="text-muted">—</span>@endif
                        </p>
                        @if($asCert !== 'ISSUED' && !empty($asP['cert_records']))
                            <div data-app-serverless-cert>
                                <p class="text-sm text-soft mb-2">Add these records at the DNS of the domains: AWS checks them by itself, then issues the certificate. They do not move any traffic.</p>
                                <div class="overflow-x-auto">
                                    <table class="table-compact table-plain table-fit w-full">
                                        <thead><tr><th>Type</th><th>Name</th><th>Value</th></tr></thead>
                                        <tbody>
                                            @foreach((array) $asP['cert_records'] as $r)
                                                <tr wire:key="sls-cert-{{ $loop->index }}">
                                                    <td class="text-xs">{{ $r['type'] ?? 'CNAME' }}</td>
                                                    <td class="text-xs"><x-cipi::copyable :value="(string) ($r['name'] ?? '')" class="font-mono" /></td>
                                                    <td class="text-xs"><x-cipi::copyable :value="(string) ($r['value'] ?? '')" class="font-mono" /></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <p class="field-hint mt-2">Once it is issued (Read again), save the settings below once more: that creates CloudFront.</p>
                            </div>
                        @endif
                        @if($asDist !== '')
                            <p class="text-sm">Try it before moving the DNS: <a href="https://{{ $asDist }}" target="_blank" rel="noopener" class="text-link font-mono">https://{{ $asDist }}</a> <x-cipi::icon name="external" class="inline h-3 w-3" /></p>
                            <p class="text-xs text-muted">API Gateway <span class="font-mono">{{ $asP['api_endpoint'] ?? '—' }}</span>@if(!empty($asP['cutover_at'])) · cut over {{ \CipiGui\Support\Clock::local($asP['cutover_at'])?->diffForHumans() }}@endif @if(!empty($asP['failback_at'])) · back on this server {{ \CipiGui\Support\Clock::local($asP['failback_at'])?->diffForHumans() }}@endif</p>
                            @if($asEdit)
                                <div class="flex flex-wrap gap-2">
                                    @if(! $asLive)
                                        <button type="button" class="btn btn-primary btn-sm" wire:click="cutoverServerless" data-confirm="Cut over {{ $appName }} to CloudFront? The certificate, the distribution and the test URL are checked; then the job's output gives the DNS records to change at your DNS provider — traffic moves when you change them." @disabled($jobRunning)><x-cipi::icon name="bolt" /> Cutover</button>
                                    @else
                                        <button type="button" class="btn btn-secondary btn-sm" wire:click="failbackServerless" data-confirm="Send {{ $appName }} back to this server? The job's output gives the DNS records to put back; this server answers as it always did, with its own certificate." @disabled($jobRunning)><x-cipi::icon name="rollback" /> Failback</button>
                                    @endif
                                </div>
                                <p class="field-hint">Cipi does not change your DNS: the job's output says which records to change, and where they point.</p>
                            @endif
                        @endif
                    </div>
                </div>
            @endif
        @endif

        {{-- Settings: turn on, change, turn off --}}
        <div class="card" data-app-serverless-settings="{{ $asOn ? 'on' : 'off' }}">
            <div class="card-header">
                <div>
                    <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="adjustments-horizontal" /> {{ $asOn ? 'Settings' : 'Turn Lambda on' }}</h3>
                    <p class="card-subtitle">
                        @if($asOn)
                            Saved, they are deployed on Lambda at once. An app whose cipi.yml has <code>serverless:</code> gets those settings back at its next apply — change them there.
                        @else
                            AWS must be set up on this server, with the third policy on its role (Server → AWS). The first app turned on sets Lambda up on the server too: a private subnet, the proxy, a bucket. The app needs <code>bref/bref</code> and <code>bref/laravel-bridge</code> (and <code>bref/secrets-loader</code>) in its composer.json, deployed — Check below says what is missing.
                        @endif
                    </p>
                </div>
            </div>
            <div class="px-5 pb-5">
                @if($asEdit)
                    <form wire:submit="enableServerless" class="space-y-4" data-app-serverless-form>
                        <div class="flex flex-col gap-2">
                            <label class="check"><input type="radio" wire:model.live="slsMode" value="offload"> <span><strong>Offload</strong> — some routes on Lambda, the rest on this server</span></label>
                            <label class="check"><input type="radio" wire:model.live="slsMode" value="primary"> <span><strong>Primary</strong> — the whole app on Lambda, behind CloudFront; this server as the fallback</span></label>
                            @error('slsMode') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        @if($slsMode === 'offload')
                            <div>
                                <label for="sls-routes">The prefixes Lambda answers</label>
                                <input id="sls-routes" type="text" wire:model="slsRoutes" placeholder="/pdf/, /exports/" autocomplete="off" spellcheck="false" class="font-mono">
                                <p class="field-hint">Up to 10, each starting and ending with /. A prefix already used by a proxy, a redirect or a static route of the app is refused.</p>
                                @error('slsRoutes') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                        @else
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label for="sls-assets">From S3, as they are in public/</label>
                                    <input id="sls-assets" type="text" wire:model="slsAssets" placeholder="empty: build, favicon.ico, … found by the server" autocomplete="off" spellcheck="false" class="font-mono">
                                    <p class="field-hint">Up to 20 files or folders. Uploaded files (storage/) are not here: in primary mode they belong on S3 (App → AWS).</p>
                                    @error('slsAssets') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label for="sls-vps">Kept on this server</label>
                                    <input id="sls-vps" type="text" wire:model="slsRoutesVps" placeholder="/exports/, /horizon/" autocomplete="off" spellcheck="false" class="font-mono">
                                    <p class="field-hint">Up to 4 prefixes CloudFront sends here rather than to the function — long work, websockets. Empty: none.</p>
                                    @error('slsRoutesVps') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="sls-origin">This server, for CloudFront</label>
                                    <input id="sls-origin" type="text" wire:model="slsOrigin" placeholder="empty: the instance's public name" autocomplete="off" spellcheck="false" class="font-mono">
                                    <p class="field-hint">A hostname of this server that answers with the app's certificate, for the prefixes kept here — origin.example.com.</p>
                                    @error('slsOrigin') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        @endif
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label for="sls-memory">Memory (MB)</label>
                                <input id="sls-memory" type="number" min="128" max="10240" step="64" wire:model="slsMemory">
                                @error('slsMemory') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="sls-timeout">Timeout (s)</label>
                                <input id="sls-timeout" type="number" min="1" max="{{ $slsMode === 'primary' ? 28 : 900 }}" wire:model="slsTimeout">
                                @error('slsTimeout') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="sls-concurrency">Concurrency</label>
                                <input id="sls-concurrency" type="number" min="1" max="1000" wire:model="slsConcurrency">
                                <p class="field-hint">Requests at the same time, at most: it also caps the connections to this server's database.</p>
                                @error('slsConcurrency') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary" data-confirm="{{ $asOn ? 'Save the Lambda settings of '.$appName.'? They are deployed on Lambda at once.' : 'Turn Lambda on for '.$appName.'? Its role, its function and its parameters are created on AWS, and the current release is deployed there.' }}" @disabled($jobRunning)>{{ $asOn ? 'Save the settings' : 'Turn Lambda on' }}</button>
                            @if($asOn)
                                <button type="button" class="btn btn-danger" wire:click="disableServerless" data-confirm="Turn Lambda off for {{ $appName }}? Its routes come back to this server first, then its functions, role, parameters{{ $asMode === 'primary' ? ', CloudFront distribution and certificate' : '' }} are removed from AWS. {{ $asLive ? 'It is cut over: fail back first, and wait for DNS.' : '' }}" @disabled($jobRunning || $asLive)><x-cipi::icon name="power" /> Turn Lambda off</button>
                            @endif
                        </div>
                    </form>
                @else
                    <p class="text-sm text-muted">Turning Lambda on and changing its settings needs Edit on this app.</p>
                @endif
            </div>
        </div>

        {{-- What the app needs --}}
        <div class="card" data-app-serverless-doctor>
            <div class="card-header">
                <div>
                    <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="wrench" /> What the app needs</h3>
                    <p class="card-subtitle">Bref and its Laravel bridge in the release, the PHP version, sessions, cache and database that work from Lambda, the size of vendor/ and of the environment, the version live on Lambda{{ $slsMode === 'primary' || $asMode === 'primary' ? ', the certificate and CloudFront' : '' }}.</p>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" wire:click="checkAppServerless" wire:loading.attr="disabled" wire:target="checkAppServerless">Check</button>
            </div>
            <div class="px-5 pb-5">
                @if($appSlsDoctorError)
                    <p class="text-sm text-muted">{{ $appSlsDoctorError }}</p>
                @elseif($appSlsDoctor !== null)
                    <ul class="space-y-2 text-sm">
                        @foreach((array) ($appSlsDoctor['checks'] ?? []) as $c)
                            @php
                                $st = (string) ($c['status'] ?? 'info');
                                [$stIcon, $stClass] = match ($st) { 'ok' => ['check-circle', 'text-success'], 'fail' => ['x-circle', 'text-danger'], 'warn' => ['warning', 'text-warn'], default => ['info', 'text-muted'] };
                            @endphp
                            <li class="flex gap-2" data-serverless-check="{{ $st }}" wire:key="sls-check-{{ $loop->index }}">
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

        @if($asOn && $asLogs)
            {{-- The function's logs --}}
            <div class="card" data-app-serverless-logs>
                <div class="card-header">
                    <div>
                        <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="list" /> The function's logs</h3>
                        <p class="card-subtitle">What CloudWatch has: Laravel's log (it writes to stderr on Lambda), PHP's errors, the time and memory of each request.</p>
                    </div>
                </div>
                <div class="px-5 pb-5 space-y-3">
                    <form wire:submit="readServerlessLogs" class="flex flex-wrap items-start gap-3">
                        <div>
                            <label for="sls-log-fn">Function</label>
                            <select id="sls-log-fn" wire:model="slsLogFunction">
                                <option value="web">web — the requests</option>
                                <option value="artisan">artisan — the commands</option>
                            </select>
                        </div>
                        <div>
                            <label for="sls-log-since">Since</label>
                            <select id="sls-log-since" wire:model="slsLogSince">
                                @foreach(['15m' => '15 minutes', '1h' => 'an hour', '6h' => '6 hours', '1d' => 'a day', '7d' => 'a week'] as $v => $l)
                                    <option value="{{ $v }}">{{ $l }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="btn btn-secondary field-action" wire:loading.attr="disabled" wire:target="readServerlessLogs">Read</button>
                    </form>
                    @if($appSlsLogsError)
                        <p class="text-sm text-muted">{{ $appSlsLogsError }}</p>
                    @elseif($appSlsLogs !== null)
                        @if(($appSlsLogs['lines'] ?? []) === [])
                            <p class="text-sm text-muted">Nothing in this time.</p>
                        @else
                            @include('cipi-gui::partials.terminal', ['lines' => (array) $appSlsLogs['lines'], 'title' => ($as['functions'][$appSlsLogs['function'] ?? 'web'] ?? 'lambda'), 'subtitle' => 'since '.($appSlsLogs['since'] ?? ''), 'terminalKey' => 'sls-logs'])
                        @endif
                    @endif
                </div>
            </div>
        @endif

        @if($asOn)
            {{-- Leaving Cipi --}}
            <div class="card" data-app-serverless-eject>
                <div class="card-header">
                    <div>
                        <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="document" /> A serverless.yml for plain Bref</h3>
                        <p class="card-subtitle">The same function, role and settings for the Serverless Framework, if one day the app leaves Cipi. Nothing changes on AWS: it is a file to keep.</p>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" wire:click="ejectServerless" wire:loading.attr="disabled" wire:target="ejectServerless">Show</button>
                </div>
                @if($appSlsEjectError)
                    <p class="px-5 pb-5 text-sm text-muted">{{ $appSlsEjectError }}</p>
                @elseif($appSlsEject !== null)
                    <div class="px-5 pb-5 space-y-2">
                        <div class="flex justify-end"><x-cipi::copy :value="(string) ($appSlsEject['yaml'] ?? '')" label="Copy" /></div>
                        <pre class="infra-result">{{ $appSlsEject['yaml'] ?? '' }}</pre>
                    </div>
                @endif
            </div>
        @endif

        <p class="field-hint">Done on the server, not here: artisan on Lambda — <code>sudo cipi serverless run {{ $appName }} -- about</code> — and removing Lambda from the server once no app uses it — <code>sudo cipi serverless uninstall</code>.</p>
    @endif
</div>
