{{-- Server → AWS: SES, S3, RDS, ElastiCache and SQS for the apps of a server on EC2 (cipi aws). Nothing here deletes. --}}
@php
    $aw = $awsServer ?? [];
    $awApps = is_array($aw['apps'] ?? null) ? $aw['apps'] : [];
    $awInstalled = (bool) ($aw['installed'] ?? false);
    $awEc2 = (bool) ($aw['ec2'] ?? false);
    $awBoundary = (string) ($aw['boundary_policy'] ?? 'cipi-app-boundary');
    $awRole = (string) ($aw['suggested_role'] ?? 'cipi-server');
    $awLambda = 'cipi-server-lambda';
    $awDataPolicy = 'cipi-server-data';
    // RDS, ElastiCache and SQS: a server that knows them lists its instances (an empty list when none).
    $awData = array_key_exists('instances', $aw);
    $awInstances = is_array($aw['instances'] ?? null) ? $aw['instances'] : [];
    $awNet = is_array($aw['network'] ?? null) ? $aw['network'] : null;
@endphp
<div class="grid grid-cols-1 lg:grid-cols-5 gap-4" data-server-aws>
    <div class="lg:col-span-3 space-y-4">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="cloud" /> AWS for the apps of this server</h2>
                    <p class="card-subtitle">An app's mail through Amazon SES and its files on an S3 bucket of its own{{ $awData ? ', its database on RDS, its cache on ElastiCache and its jobs on SQS' : '' }} — for Laravel, Symfony and WordPress apps, on a server that runs on EC2. No key is typed here: the server uses the role of its instance, and gives each app an IAM user of its own.</p>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" wire:click="loadAws" wire:loading.attr="disabled" wire:target="loadAws"><x-cipi::icon name="refresh" /> Read again</button>
            </div>

            @if($awsUnavailable)
                <x-cipi::alert type="warning" data-aws-unavailable>{{ $awsUnavailable }}</x-cipi::alert>
            @elseif($awsServer === null)
                <div class="skeleton h-24 w-full"></div>
            @elseif(! $awEc2)
                <x-cipi::alert type="info" data-aws-not-ec2>This server is not an EC2 instance: SES and S3 for its apps need a Cipi server on EC2. An app on any server can still use them with keys of its own, in its Environment.</x-cipi::alert>
            @elseif(! $awInstalled)
                <div class="space-y-4" data-aws-setup>
                    <p class="text-sm text-soft">Set it up once, in the AWS console of account <span class="font-mono text-strong">{{ $aw['account'] ?? '?' }}</span> ({{ $aw['region'] ?? '?' }}):</p>
                    <ol class="list-decimal pl-5 space-y-2 text-sm text-soft">
                        <li>IAM → Policies → Create policy, with the first document below, named <code>{{ $awBoundary }}</code>: the most any app of this server can ever do. Cipi cannot change it.</li>
                        <li>IAM → Policies → Create policy, with the second document, named <code>{{ $awRole }}</code>.</li>
                        <li>IAM → Roles → Create role → AWS service: EC2 → attach <code>{{ $awRole }}</code>, named <code>{{ $awRole }}</code>.</li>
                        <li>EC2 → this instance → Actions → Security → Modify IAM role → <code>{{ $awRole }}</code>.</li>
                        <li>Then set it up here.</li>
                        <li>For Laravel apps on Lambda as well (Server → Lambda): IAM → Policies → Create policy with the third document, named <code>{{ $awLambda }}</code>, and attach it to the same role. Without it, SES and S3 work all the same.</li>
                        @if($awData)
                            <li>For apps' databases on RDS, caches on ElastiCache and jobs on SQS: IAM → Policies → Create policy with the fourth document, named <code>{{ $awDataPolicy }}</code>, and attach it to the same role. Without it, the rest works all the same.</li>
                        @endif
                    </ol>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="btn btn-secondary" wire:click="loadAwsPolicy" wire:loading.attr="disabled" wire:target="loadAwsPolicy"><x-cipi::icon name="document" /> Show the policies</button>
                        @if($canManage)
                            <button type="button" class="btn btn-primary" wire:click="installAws" data-confirm="Set up AWS on this server? The role of the instance is checked, and a firewall rule lets only root reach the instance metadata." @disabled($jobRunning)><x-cipi::icon name="shield" /> Set up AWS</button>
                        @endif
                    </div>
                </div>
            @else
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm" data-aws-installed>
                    <div><dt class="text-muted">Account</dt><dd class="font-mono text-strong">{{ $aw['account'] ?? '—' }} <span class="text-muted">{{ $aw['region'] ?? '' }}</span></dd></div>
                    <div><dt class="text-muted">Role of the instance</dt><dd class="font-mono text-strong">{{ $aw['role'] ?? '—' }}</dd></div>
                    <div>
                        <dt class="text-muted">Who may use the role</dt>
                        <dd data-aws-guard="{{ ! empty($aw['guard']) ? 'on' : 'off' }}">
                            @if(! empty($aw['guard']))
                                <span class="badge badge-green">root only</span>
                            @else
                                <span class="badge badge-red">anyone on the server</span>
                            @endif
                        </dd>
                    </div>
                    <div><dt class="text-muted">Set up</dt><dd class="text-strong">{{ \CipiGui\Support\Clock::local($aw['installed_at'] ?? null)?->diffForHumans() ?? '—' }}</dd></div>
                </dl>
                @if(empty($aw['guard']))
                    <x-cipi::alert type="warning" class="mt-4">The firewall rule that keeps the role for root is not working: any user of the server could use it. Set AWS up again to put it back.</x-cipi::alert>
                @endif
                <div class="flex flex-wrap gap-2 mt-4">
                    <button type="button" class="btn btn-secondary btn-sm" wire:click="loadAwsPolicy" wire:loading.attr="disabled" wire:target="loadAwsPolicy"><x-cipi::icon name="document" /> The policies</button>
                    @if($canManage)
                        <button type="button" class="btn btn-secondary btn-sm" wire:click="installAws" data-confirm="Set AWS up again? The role is checked again and the firewall rule written again." @disabled($jobRunning)><x-cipi::icon name="refresh" /> Set up again</button>
                    @endif
                </div>
            @endif
        </div>

        @if($awsPolicyError)
            <x-cipi::alert type="warning">{{ $awsPolicyError }}</x-cipi::alert>
        @elseif($awsPolicy)
            @php
                $awPolicies = [
                    [$awsPolicy['boundary_name'] ?? $awBoundary, $awsPolicy['boundary_policy'] ?? [], 'The most any app can ever do: SES sending, its own bucket, its own SQS queues — and, for an app on Lambda, its function\'s logs, the subnet and its own parameters.'],
                    [$awsPolicy['role_name'] ?? $awRole, $awsPolicy['server_policy'] ?? [], 'For the role of the instance: users only under /cipi/ and only with the boundary above, which it cannot change or remove.'],
                ];
                if (! empty($awsPolicy['server_lambda_policy'])) {
                    // A server whose API knows Lambda: the third policy, for the same role.
                    $awPolicies[] = [$awsPolicy['server_lambda_policy_name'] ?? $awLambda, $awsPolicy['server_lambda_policy'], 'For Lambda, attached to the same role: functions, roles and parameters only under cipi-, every role with the boundary above; the subnet, API Gateway, the certificate and CloudFront of an app in primary mode.'];
                }
                if (! empty($awsPolicy['server_data_policy'])) {
                    // A server whose API knows RDS, ElastiCache and SQS: the fourth policy, for the same role.
                    $awPolicies[] = [$awsPolicy['server_data_policy_name'] ?? $awDataPolicy, $awsPolicy['server_data_policy'], 'For RDS, ElastiCache and SQS, attached to the same role: instances, subnets and security groups only named cipi-, ElastiCache users of the apps, queues named *-cipi-*. Nothing it creates is public.'];
                }
            @endphp
            @foreach($awPolicies as [$pName, $pDoc, $pWhat])
                <div class="card" data-aws-policy="{{ $pName }}" wire:key="aws-policy-{{ $pName }}">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title font-mono">{{ $pName }}</h3>
                            <p class="card-subtitle">{{ $pWhat }}</p>
                        </div>
                        <x-cipi::copy :value="$this->awsPolicyJson($pDoc)" label="Copy" />
                    </div>
                    <pre class="infra-result">{{ $this->awsPolicyJson($pDoc) }}</pre>
                </div>
            @endforeach
        @endif
    </div>

    <div class="lg:col-span-2 space-y-4">
        <div class="card" data-aws-apps>
            <div class="card-header"><h3 class="card-title">Apps</h3></div>
            @if($awApps === [])
                <p class="text-sm text-muted">No app uses {{ $awData ? 'AWS' : 'SES or S3' }} yet. Turn {{ $awData ? 'each service' : 'them' }} on from an app's AWS section.</p>
            @else
                <table class="table-compact table-plain table-fit w-full">
                    <thead><tr><th>App</th><th>Mail</th><th>Files</th>@if($awData)<th>Data</th>@endif</tr></thead>
                    <tbody>
                        @foreach($awApps as $a)
                            <tr wire:key="aws-app-{{ $a['app'] ?? $loop->index }}">
                                <td class="font-mono text-xs">{{ $a['app'] ?? '' }}</td>
                                <td class="text-xs">@if(!empty($a['mail'])){{ $a['mail'] }} @unless(!empty($a['mail_attached']))<span class="badge badge-gray">off</span>@endunless @else — @endif</td>
                                <td class="text-xs">@if(!empty($a['bucket']))<span class="font-mono">{{ $a['bucket'] }}</span> @unless(!empty($a['storage_attached']))<span class="badge badge-gray">off</span>@endunless @else — @endif</td>
                                @if($awData)
                                    <td class="text-xs" data-aws-app-data>
                                        @php $awUses = array_filter(['RDS' => [$a['database'] ?? null, $a['database_attached'] ?? false], 'ElastiCache' => [$a['cache'] ?? null, $a['cache_attached'] ?? false], 'SQS' => [$a['queues'] ?? null, $a['queues_attached'] ?? false]], fn ($u) => ! empty($u[0])); @endphp
                                        @forelse($awUses as $awWhat => [$awWhere, $awOn])
                                            <span class="badge {{ $awOn ? 'badge-green' : 'badge-gray' }}" title="{{ is_array($awWhere) ? implode(', ', $awWhere) : $awWhere }}">{{ $awWhat }}@unless($awOn) off @endunless</span>
                                        @empty
                                            —
                                        @endforelse
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        @if($awData && $awInstalled)
            <div class="card" data-aws-instances>
                <div class="card-header">
                    <div>
                        <h3 class="card-title flex items-center gap-2"><x-cipi::icon name="server-stack" /> RDS and ElastiCache</h3>
                        <p class="card-subtitle">The instances of this server's apps: one of each shared by them, as MariaDB and Valkey are on the server, and those of an app's own. AWS bills each by the hour for as long as it exists.</p>
                    </div>
                </div>
                @if($awInstances === [])
                    <p class="text-sm text-muted">None yet. The first app that moves its database or its cache creates the shared one.</p>
                @else
                    <ul class="space-y-3 text-sm">
                        @foreach($awInstances as $in)
                            <li wire:key="aws-instance-{{ $in['id'] ?? $loop->index }}" data-aws-instance="{{ $in['id'] ?? '' }}">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-strong text-xs">{{ $in['id'] ?? '' }}</span>
                                    <span class="badge {{ ($in['shared'] ?? null) === false ? 'badge-blue' : 'badge-gray' }}">{{ ($in['shared'] ?? null) === false ? 'of '.($in['app'] ?? 'one app') : 'shared' }}</span>
                                    @if(!empty($in['status']))
                                        <span class="badge {{ $in['status'] === 'available' ? 'badge-green' : 'badge-amber' }}">{{ $in['status'] }}</span>
                                    @endif
                                </div>
                                <p class="text-xs text-muted">
                                    {{ ($in['kind'] ?? '') === 'cache' ? 'ElastiCache' : 'RDS' }} · {{ \CipiGui\Support\AwsData::engineLabel($in['engine'] ?? null, $in['version'] ?? null) }}@if(!empty($in['class'])) · {{ $in['class'] }}@endif
                                    · {{ !empty($in['apps']) ? implode(', ', (array) $in['apps']) : 'no app' }}
                                </p>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if($awNet)
                    <p class="text-xs text-muted mt-3" data-aws-network>Private subnets {{ implode(', ', array_map('strval', (array) ($awNet['cidrs'] ?? []))) }} in <span class="font-mono">{{ $awNet['vpc'] ?? '' }}</span>; reached only from this server, and from its Lambda functions once they are set up, through <span class="font-mono">{{ $awNet['sg'] ?? '' }}</span>.</p>
                @endif
            </div>
        @endif
        <p class="field-hint">Turning off keeps the SES identity, the bucket and its files{{ $awData ? ', the database on RDS, the cache and the queues' : '' }}. Deleting them, and removing AWS from the server, is done on the server: <code>sudo cipi aws mail|storage{{ $awData ? '|database|cache|queues' : '' }} &lt;app&gt; destroy --confirm=&lt;app&gt;</code>@if($awData), <code>sudo cipi aws instances destroy &lt;id&gt; --confirm=&lt;id&gt;</code> (an instance no app uses)@endif, <code>sudo cipi aws uninstall</code>.</p>
    </div>
</div>
