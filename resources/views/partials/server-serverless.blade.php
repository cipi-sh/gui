{{-- Server → Lambda: what the server set up so its Laravel apps can run on AWS Lambda too (cipi serverless). Nothing here removes it. --}}
@php
    $sl = $slsServer ?? [];
    $slApps = is_array($sl['apps'] ?? null) ? $sl['apps'] : [];
    $slSetup = (bool) ($sl['setup'] ?? false);
    $slPorts = array_map('intval', (array) ($sl['ports'] ?? []));
    $slPortName = fn (int $p) => match ($p) { 3306 => 'MySQL / MariaDB', 5432 => 'PostgreSQL', 6379 => 'Valkey / Redis', 11211 => 'Memcached', 25, 465, 587, 2525 => 'mail', default => '' };
    // AWS itself: read with the tab — Lambda needs it set up first.
    $slAwsKnown = is_array($awsServer ?? null);
    $slAwsReady = $slAwsKnown && ! empty($awsServer['installed']);
    $slNotEc2 = $slAwsKnown && empty($awsServer['ec2']);
@endphp
<div class="grid grid-cols-1 lg:grid-cols-5 gap-4" data-server-serverless>
    <div class="lg:col-span-3 space-y-4">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="bolt" /> Lambda for the Laravel apps of this server</h2>
                    <p class="card-subtitle">A Laravel app of this server can run on AWS Lambda too, with Bref: a few routes (offload — the rest stays here, under nginx) or the whole app behind CloudFront (primary — this server stays the fallback). Each deploy here is a deploy on Lambda too; the app's database, Valkey and mail stay on this server, reached from a private subnet.</p>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" wire:click="loadServerless" wire:loading.attr="disabled" wire:target="loadServerless"><x-cipi::icon name="refresh" /> Read again</button>
            </div>

            @if($slsUnavailable)
                <x-cipi::alert type="warning" data-serverless-unavailable>
                    {{ $slsUnavailable }}
                    @if($slsAwsMissing)
                        <a href="{{ route('cipi-gui.server-manage', ['serverId' => $serverId, 'tab' => 'aws']) }}" class="text-link">Server → AWS</a>
                    @endif
                </x-cipi::alert>
            @elseif($slsServer === null)
                <div class="skeleton h-24 w-full"></div>
            @elseif($slNotEc2)
                <x-cipi::alert type="info" data-serverless-not-ec2>This server is not an EC2 instance: Lambda for its apps needs a Cipi server on EC2, in the VPC the functions join.</x-cipi::alert>
            @elseif(! $slSetup)
                <div class="space-y-4" data-serverless-setup>
                    @if($slAwsKnown && ! $slAwsReady)
                        <x-cipi::alert type="info" data-serverless-aws-first>AWS is not set up on this server yet: do that first, with the third policy attached to the role — <a href="{{ route('cipi-gui.server-manage', ['serverId' => $serverId, 'tab' => 'aws']) }}" class="text-link">Server → AWS</a>.</x-cipi::alert>
                    @else
                        <p class="text-sm text-soft">Before setting it up, in the AWS console:</p>
                        <ol class="list-decimal pl-5 space-y-2 text-sm text-soft">
                            <li>Update the boundary policy <code>cipi-app-boundary</code> with the document of today (Server → AWS → the policies): it now lets a function write its logs, join the subnet and read its own parameters.</li>
                            <li>IAM → Policies → Create policy with the third document, named <code>cipi-server-lambda</code>, and attach it to the role of the instance next to <code>cipi-server</code>.</li>
                        </ol>
                        <p class="text-sm text-soft">Setting up creates, in the server's VPC and availability zone: a small private subnet for the functions (a /26 nobody else uses), two security groups — the functions reach this server and nothing else does — a bucket for the packages, an IAM user that may only invoke the functions, and the proxy nginx sends offloaded routes to. Run again, it puts back what is missing.</p>
                        <div>
                            <span class="block text-sm text-muted mb-1">The functions' way out to the internet (AWS APIs, Stripe, …)</span>
                            <div class="flex flex-col gap-2">
                                <label class="check"><input type="radio" wire:model="slsNat" value="instance"> <span><strong>Through this server</strong> — no cost; the server forwards their traffic (its firewall keeps doing its job).</span></label>
                                <label class="check"><input type="radio" wire:model="slsNat" value="gateway"> <span><strong>A NAT gateway</strong> — AWS bills it by the hour and by the GB; the functions reach the internet even with this server down.</span></label>
                            </div>
                            @error('slsNat') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        @if($canManage)
                            <button type="button" class="btn btn-primary" wire:click="setupServerless" data-confirm="Set up Lambda on this server? A subnet, two security groups, a bucket, an IAM user and a proxy are created; the firewall opens the ports the functions use, to the subnet alone." @disabled($jobRunning)><x-cipi::icon name="bolt" /> Set up Lambda</button>
                        @endif
                    @endif
                </div>
            @else
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm" data-serverless-ready>
                    <div><dt class="text-muted">Subnet of the functions</dt><dd class="font-mono text-strong">{{ $sl['subnet'] ?? '—' }} <span class="text-muted">{{ $sl['cidr'] ?? '' }}</span></dd></div>
                    <div><dt class="text-muted">This server, for the functions</dt><dd class="font-mono text-strong">{{ $sl['private_ip'] ?? '—' }}</dd></div>
                    <div><dt class="text-muted">Way out to the internet</dt><dd class="text-strong">{{ ($sl['nat'] ?? '') === 'gateway' ? 'a NAT gateway' : 'through this server' }}</dd></div>
                    <div>
                        <dt class="text-muted">Proxy for offloaded routes</dt>
                        <dd data-serverless-proxy="{{ ! empty($sl['proxy']) ? 'on' : 'off' }}">
                            @if(! empty($sl['proxy']))<span class="badge badge-green">running</span>@else<span class="badge badge-red">not running</span>@endif
                        </dd>
                    </div>
                    <div><dt class="text-muted">Bucket of the packages</dt><dd class="font-mono text-strong text-xs">{{ $sl['bucket'] ?? '—' }}</dd></div>
                    <div><dt class="text-muted">Set up</dt><dd class="text-strong">{{ \CipiGui\Support\Clock::local($sl['setup_at'] ?? null)?->diffForHumans() ?? '—' }}</dd></div>
                    <div class="sm:col-span-2">
                        <dt class="text-muted">Open to the functions, and only to them</dt>
                        <dd class="text-strong">
                            @forelse($slPorts as $p)
                                <span class="badge badge-gray font-mono" wire:key="sls-port-{{ $p }}">{{ $p }}@if($slPortName($p) !== '') <span class="text-muted">{{ $slPortName($p) }}</span>@endif</span>
                            @empty
                                <span class="text-muted">nothing yet — an app's first deploy on Lambda opens what its .env uses</span>
                            @endforelse
                        </dd>
                    </div>
                </dl>
                @if(empty($sl['proxy']))
                    <x-cipi::alert type="warning" class="mt-4">The proxy is not running: offloaded routes answer 502. Set Lambda up again to put it back.</x-cipi::alert>
                @endif
                <div class="flex flex-wrap items-start gap-3 mt-4">
                    @if($canManage)
                        <div>
                            <label for="sls-nat">Way out</label>
                            <select id="sls-nat" wire:model="slsNat">
                                <option value="instance">through this server</option>
                                <option value="gateway">a NAT gateway</option>
                            </select>
                        </div>
                        <button type="button" class="btn btn-secondary field-action" wire:click="setupServerless" data-confirm="Set Lambda up again? What is missing is put back; with another way out, the route of the subnet changes." @disabled($jobRunning)><x-cipi::icon name="refresh" /> Set up again</button>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <div class="lg:col-span-2 space-y-4">
        <div class="card" data-serverless-apps>
            <div class="card-header"><h3 class="card-title">Apps on Lambda</h3></div>
            @if($slApps === [])
                <p class="text-sm text-muted">No app is on Lambda yet. Turn it on from a Laravel app's Lambda section, or with <code>serverless:</code> in its cipi.yml.</p>
            @else
                <table class="table-compact table-plain table-fit w-full">
                    <thead><tr><th>App</th><th>Mode</th><th>Version</th></tr></thead>
                    <tbody>
                        @foreach($slApps as $a)
                            <tr wire:key="sls-app-{{ $a['app'] ?? $loop->index }}">
                                <td class="font-mono text-xs"><a href="{{ route('cipi-gui.apps.show', ['name' => (string) ($a['app'] ?? ''), 'server' => $serverId, 'tab' => 'serverless']) }}" class="text-link">{{ $a['app'] ?? '' }}</a></td>
                                <td class="text-xs">
                                    {{ $a['mode'] ?? '' }}
                                    @if(($a['mode'] ?? '') === 'offload' && !empty($a['routes']))<span class="font-mono text-muted">{{ implode(', ', (array) $a['routes']) }}</span>@endif
                                    @if(($a['mode'] ?? '') === 'primary')<span class="badge {{ !empty($a['live']) ? 'badge-green' : 'badge-gray' }}">{{ !empty($a['live']) ? 'cut over' : 'not cut over' }}</span>@endif
                                </td>
                                <td class="font-mono text-xs">{{ $a['version'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <p class="field-hint">Removing Lambda from the server is done on the server, once no app is on it: <code>sudo cipi serverless uninstall</code>. Artisan on Lambda, too, is the server's shell: <code>sudo cipi serverless run &lt;app&gt; -- about</code> (migrations already run here, at each deploy).</p>
    </div>
</div>
