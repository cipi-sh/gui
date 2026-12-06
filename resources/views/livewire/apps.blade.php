<div wire:init="loadApps">
    <x-cipi::page-header title="Apps">
        <x-slot:meta>
            @if($scopeServer)
                Laravel, Node and custom PHP apps on <strong class="text-strong">{{ $scopeServer->name }}</strong>.
                @if($multiServer)<button type="button" wire:click="setScope(0)" class="text-link">Show every server</button>@endif
                @if(! $fleet && $servers->count() === 1 && \CipiGui\Services\Access::visibleServers(auth()->user())->count() > 1) <span class="text-subtle">Switch server from the header.</span>@endif
            @elseif($multiServer)
                Laravel, Node and custom PHP apps on every connected server.
            @elseif($servers->isNotEmpty())
                Laravel, Node and custom PHP apps on <strong class="text-strong">{{ $servers->first()->name }}</strong>.
            @endif
        </x-slot:meta>
        @if($servers->isNotEmpty())
            <x-slot:actions>
                <button type="button" wire:click="loadApps" class="btn btn-secondary" wire:loading.attr="disabled" wire:target="loadApps">
                    <x-cipi::icon name="refresh" wire:loading.class="animate-spin" wire:target="loadApps" /> Refresh
                </button>
                @if($canCreate)
                    <button type="button" wire:click="openCreate" class="btn btn-primary"><x-cipi::icon name="plus" /> New app</button>
                @endif
            </x-slot:actions>
        @endif
    </x-cipi::page-header>

    @if($servers->isEmpty())
        <div class="card">
            @if(\CipiGui\Services\Access::isAdmin(auth()->user()))
                <x-cipi::empty icon="servers" title="No server connected">
                    Connect a Cipi server first; its apps will show up here.
                    <x-slot:actions><a href="{{ route('cipi-gui.servers') }}" class="btn btn-primary">Connect a server</a></x-slot:actions>
                </x-cipi::empty>
            @else
                <x-cipi::empty icon="lock" title="No access yet">An admin of this panel has not given you a server or an app yet.</x-cipi::empty>
            @endif
        </div>
    @else
        @if($error)
            <x-cipi::alert type="danger" class="mb-4">{{ $error }}</x-cipi::alert>
        @endif

        @if(! $loading && $serverErrors !== [])
            <x-cipi::alert type="danger" class="mb-4" :title="count($serverErrors) === 1 ? 'One server did not answer' : count($serverErrors).' servers did not answer'">
                <ul class="space-y-0.5">
                    @foreach($serverErrors as $id => $message)
                        <li><strong class="text-strong">{{ $servers->firstWhere('id', $id)?->name ?? 'Server '.$id }}</strong> — {{ $message }}</li>
                    @endforeach
                </ul>
                <div class="flex flex-wrap gap-2 mt-2">
                    <button type="button" wire:click="loadApps" class="btn btn-secondary btn-sm">Retry</button>
                    <a href="{{ route('cipi-gui.servers') }}" class="btn btn-ghost btn-sm">Check connections</a>
                </div>
            </x-cipi::alert>
        @endif

        <div class="filter-bar" data-apps-filters>
            @if($multiServer)
                <x-cipi::filter-menu name="Server" :options="$serverOptions" :value="$scopeId" action="setScope" />
            @endif
            <x-cipi::filter-menu name="Type" :options="$typeOptions" :value="$typeFilter" action="setKindFilter" />
            <div class="search-input">
                <x-cipi::icon name="search" />
                <input type="search" wire:model.live.debounce.250ms="search" placeholder="{{ $multiServer && $scopeId === 0 ? 'Search name, domain, alias, server…' : 'Search name, domain, alias…' }}" aria-label="Search apps">
            </div>
        </div>

        @if($loading)
            <div class="card card-flush">
                @foreach(range(1, 4) as $i)
                    <div class="flex items-center gap-4 px-5 py-4 border-b">
                        <div class="skeleton h-4 w-32"></div><div class="skeleton h-4 w-48"></div><div class="skeleton h-4 w-24 ml-auto"></div>
                    </div>
                @endforeach
            </div>
        @elseif($scopedCount === 0 && ($scopeId !== 0 ? isset($serverErrors[$scopeId]) : ($apps === [] && $serverErrors !== [])))
            <div class="card">
                <x-cipi::empty icon="warning" :title="$scopeServer ? 'Apps on '.$scopeServer->name.' could not be loaded' : 'Apps could not be loaded'">
                    The server did not answer — the reason is above.
                    <x-slot:actions><button type="button" wire:click="loadApps" class="btn btn-primary">Try again</button></x-slot:actions>
                </x-cipi::empty>
            </div>
        @elseif($scopedCount === 0)
            <div class="card">
                <x-cipi::empty icon="apps" :title="$scopeServer ? 'No apps on '.$scopeServer->name.' yet' : 'No apps yet'">
                    @if($canCreate)
                        Create a Laravel app (FPM or Octane), a Node app (SPA, static or SSR) or a custom PHP site.
                        Cipi provisions the user, vhost, database, workers and deploy key.
                        <x-slot:actions><button type="button" wire:click="openCreate" class="btn btn-primary"><x-cipi::icon name="plus" /> Create the first app</button></x-slot:actions>
                    @else
                        Nothing to show for your access on {{ $scopeServer?->name ?? 'these servers' }}.
                    @endif
                </x-cipi::empty>
            </div>
        @elseif(empty($visibleApps))
            <div class="card">
                <x-cipi::empty icon="search" title="No apps match">
                    Nothing matches{{ $search !== '' ? ' “'.$search.'”' : '' }}{{ $typeFilter !== 'all' ? ' in '.$typeLabel.' apps' : '' }}{{ $scopeServer ? ' on '.$scopeServer->name : '' }}.
                    <x-slot:actions><button type="button" class="btn btn-secondary" wire:click="clearFilters">Clear filters</button></x-slot:actions>
                </x-cipi::empty>
            </div>
        @else
            {{-- The last deploy of each app is asked once the list is on the page (and again after a reload). --}}
            @if(! $deploysLoaded)
                <div wire:init="loadLastDeploys" wire:key="last-deploys-{{ count($apps) }}" hidden></div>
            @endif
            {{-- Phones: compact cards. The preview of a branch is a card under its app's, called by its branch. --}}
            <div class="space-y-2 md:hidden">
                @foreach($visibleApps as $app)
                    @php $kind = $this->appKind($app); $nested = $app['nested']; @endphp
                    <a href="{{ route('cipi-gui.apps.show', ['name' => $app['app'], 'server' => $app['server_id']]) }}" @class(['card card-hover p-4', 'card-nested' => $nested]) wire:key="app-card-{{ $app['server_id'] }}-{{ $app['app'] }}" @if($nested) data-app-nested="{{ $app['preview_of'] }}" title="{{ $app['app'] }}: the preview of this branch of {{ $app['preview_of'] }}" @endif>
                        <div class="flex items-start justify-between gap-3">
                            @if($nested)
                                <x-cipi::icon name="branch" class="h-4 w-4 mt-0.5 shrink-0 text-muted" />
                            @else
                                <x-cipi::site-icon :site="$this->siteUrl($app)" :name="$app['app']" class="mt-0.5" />
                            @endif
                            <div class="min-w-0 flex-1">
                                @if($nested)
                                    <p class="font-semibold text-strong font-mono text-sm truncate">{{ $app['branch'] ?: $app['app'] }}</p>
                                    <p class="text-xs text-muted truncate">{{ $app['domain'] }}</p>
                                @else
                                    <p class="font-semibold text-strong">{{ $app['app'] }}</p>
                                    <p class="text-xs text-muted truncate">{{ $app['domain'] }}</p>
                                    @if($multiServer && $scopeId === 0)
                                        <p class="text-xs text-subtle truncate mt-0.5 flex items-center gap-1"><x-cipi::icon name="server" class="h-3 w-3" /> {{ $app['server_name'] }}</p>
                                    @endif
                                @endif
                            </div>
                            <span class="badge {{ ($app['suspended'] ?? false) ? 'badge-amber' : 'badge-green' }}">{{ ($app['suspended'] ?? false) ? 'Suspended' : 'Live' }}</span>
                        </div>
                        <div class="flex flex-wrap gap-1 mt-3">
                            <span class="badge {{ $this->envBadgeClass($app['env']) }}" title="Environment" data-app-env="{{ $app['env'] }}">{{ $app['env'] }}</span>
                            {{-- Under its app, a preview is its branch and its environment: its type is the app's. --}}
                            @unless($nested)
                                <span class="badge {{ $kind === 'laravel' ? 'badge-accent' : ($kind === 'node' ? 'badge-blue' : 'badge-neutral') }}">{{ $this->appKindLabel($app) }}</span>
                                @if($app['preview_of'] ?? null)<span class="badge badge-blue" title="{{ $app['app'] }}: the preview of a branch of {{ $app['preview_of'] }}, removed when the branch is deleted" data-app-preview-of="{{ $app['preview_of'] }}"><x-cipi::icon name="branch" class="h-3 w-3" /> Preview</span>@endif
                            @endunless
                            <span class="badge">{{ $this->appRuntimeLabel($app) }}</span>
                            @if($kind === 'laravel')<span class="badge">{{ $this->engineLabel($app['engine']) }}</span>@endif
                        </div>
                    </a>
                @endforeach
            </div>

            {{-- The columns leave as the table loses room, least needed first (branch and database, runtime and
                 last deploy, type and server): what the last two said is then under the app's name. --}}
            <div class="card card-flush hidden md:block">
                <div class="table-scroll">
                    <table class="table-fit" data-apps-table>
                        <thead>
                            <tr>
                                <th>App</th>
                                @if($multiServer && $scopeId === 0)<th class="at-md">Server</th>@endif
                                <th class="at-md">Type</th>
                                <th class="at-lg">Runtime</th>
                                <th class="at-xl">Database</th>
                                <th class="at-xl">Branch</th>
                                @if(! $deploysLoaded || $deploysSupported)<th class="at-lg" title="The last finished deploy or rollback, whoever started it">Last deploy</th>@endif
                                <th>Status</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($visibleApps as $app)
                                {{-- $nested: the preview of a branch, under the app it is of — called by its branch, and what it has of its app (type, server) is not said twice. --}}
                                @php
                                    $kind = $this->appKind($app);
                                    $url = route('cipi-gui.apps.show', ['name' => $app['app'], 'server' => $app['server_id']]);
                                    $siteUrl = $this->siteUrl($app);
                                    $nested = $app['nested'];
                                @endphp
                                <tr wire:key="app-{{ $app['server_id'] }}-{{ $app['app'] }}" @class(['row-has-nested' => $app['has_nested'], 'row-nested' => $nested, 'row-nested-last' => $app['nested_last']]) @if($nested) data-app-nested="{{ $app['preview_of'] }}" @endif>
                                    <td>
                                        <div class="flex items-center gap-3">
                                            @if($nested)
                                                <span class="tree-elbow" aria-hidden="true"></span>
                                            @else
                                                <x-cipi::site-icon :site="$siteUrl" :name="$app['app']" />
                                            @endif
                                            <div class="min-w-0">
                                                <span class="inline-flex items-center gap-2">
                                                    @if($nested)
                                                        <a href="{{ $url }}" class="row-link row-link-branch" title="{{ $app['app'] }}: the preview of this branch of {{ $app['preview_of'] }}"><x-cipi::icon name="branch" class="h-3.5 w-3.5" /><span class="font-mono">{{ $app['branch'] ?: $app['app'] }}</span></a>
                                                    @else
                                                        <a href="{{ $url }}" class="row-link">{{ $app['app'] }}</a>
                                                    @endif
                                                    <span class="badge {{ $this->envBadgeClass($app['env']) }}" title="Environment: {{ $app['env'] }}" data-app-env="{{ $app['env'] }}">{{ $app['env'] }}</span>
                                                </span>
                                                <p class="text-xs text-muted flex items-center gap-1 mt-0.5">
                                                    <span class="truncate" style="max-width: 18rem;">{{ $app['domain'] }}</span>
                                                    @if(count($app['aliases']) > 0)
                                                        <span class="text-subtle">+{{ count($app['aliases']) }}</span>
                                                    @endif
                                                </p>
                                                <div class="below-md mt-1" data-app-compact>
                                                    <span class="flex flex-wrap items-center gap-1.5 text-xs text-subtle">
                                                        @if($nested)
                                                            <span class="badge badge-blue"><x-cipi::icon name="branch" class="h-3 w-3" /> Preview</span>
                                                        @else
                                                            <span class="badge {{ $kind === 'laravel' ? 'badge-accent' : ($kind === 'node' ? 'badge-blue' : 'badge-neutral') }}">{{ $this->appKindLabel($app) }}</span>
                                                            @if($multiServer && $scopeId === 0)<span class="inline-flex items-center gap-1 badge-clip"><x-cipi::icon name="server" class="h-3 w-3" /> <span class="truncate">{{ $app['server_name'] }}</span></span>@endif
                                                        @endif
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    @if($multiServer && $scopeId === 0)
                                        <td class="whitespace-nowrap at-md">
                                            @unless($nested)
                                                <button type="button" wire:click="setScope({{ $app['server_id'] }})" class="badge badge-neutral badge-clip" title="Only the apps on {{ $app['server_name'] }}"><x-cipi::icon name="server" class="h-3 w-3" /> <span class="truncate">{{ $app['server_name'] }}</span></button>
                                            @endunless
                                        </td>
                                    @endif
                                    <td class="at-md">
                                        @unless($nested)<span class="badge {{ $kind === 'laravel' ? 'badge-accent' : ($kind === 'node' ? 'badge-blue' : 'badge-neutral') }}">{{ $this->appKindLabel($app) }}</span>@endunless
                                        @if($app['preview_of'] ?? null)<span class="badge badge-blue" title="{{ $app['app'] }}: the preview of a branch of {{ $app['preview_of'] }}, removed when the branch is deleted" data-app-preview-of="{{ $app['preview_of'] }}"><x-cipi::icon name="branch" class="h-3 w-3" /> Preview</span>@endif
                                    </td>
                                    <td class="text-soft whitespace-nowrap at-lg">
                                        @if($kind === 'node')
                                            Node {{ $app['node_version'] ?: 'default' }}
                                        @else
                                            PHP {{ $app['php'] ?: '—' }}
                                            @if($app['octane'])
                                                <span class="badge badge-mono ml-1" title="{{ $this->runtimeLabel($app['octane'], $app['octane_port']) }}">Octane</span>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="text-muted at-xl">
                                        @php $linkedDbs = $app['databases'] ?? []; @endphp
                                        @if($kind === 'laravel')
                                            {{ $this->engineLabel($app['engine']) }}@if($linkedDbs) <span class="badge badge-mono ml-1" title="Linked: {{ implode(', ', array_column($linkedDbs, 'name')) }}" data-linked-dbs>+{{ count($linkedDbs) }}</span>@endif
                                        @elseif($linkedDbs)
                                            <span class="font-mono text-xs" title="Linked with cipi db link: {{ implode(', ', array_map(fn ($d) => $d['name'].' ('.$this->engineLabel($d['engine']).')', $linkedDbs)) }}" data-linked-dbs>{{ $linkedDbs[0]['name'] }}@if(count($linkedDbs) > 1) <span class="text-subtle">+{{ count($linkedDbs) - 1 }}</span>@endif</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="text-muted font-mono text-xs at-xl">{{ $app['branch'] ?: '—' }}</td>
                                    @if(! $deploysLoaded || $deploysSupported)
                                        <td class="whitespace-nowrap text-xs at-lg" data-last-deploy>
                                            @if(! $deploysLoaded)
                                                <span class="skeleton inline-block h-3 w-16"></span>
                                            @elseif($cell = $this->lastDeployCell($app))
                                                {{-- "failed" / "rollback" on a line of their own: on the time's line they widen the column once it loads and push the row actions onto a second line. --}}
                                                <span class="inline-flex items-start gap-1.5 {{ $cell['state'] === 'none' ? 'text-subtle' : 'text-soft' }}" title="{{ $cell['title'] }}">
                                                    @if($cell['state'] !== 'none')<span class="dot {{ $cell['state'] === 'failed' ? 'dot-red' : ($cell['state'] === 'rollback' ? 'dot-amber' : 'dot-green') }}" style="width:.4rem;height:.4rem;box-shadow:none;margin-top:.3rem"></span>@endif
                                                    <span>{{ $cell['when'] }}@if($cell['state'] === 'failed')<span class="block text-danger">failed</span>@elseif($cell['state'] === 'rollback')<span class="block text-muted">rollback</span>@endif
                                                        {{-- The title of the commit that went live, cut to the column: the whole line is in the tooltip. --}}
                                                        @if(! empty($cell['subject']))<span class="block truncate text-2xs text-subtle" style="max-width:11rem" data-last-deploy-subject>{{ $cell['subject'] }}</span>@endif
                                                    </span>
                                                </span>
                                            @else
                                                <span class="text-subtle" title="This server does not report it yet: update Cipi on it">—</span>
                                            @endif
                                        </td>
                                    @endif
                                    <td>
                                        <div class="flex flex-wrap gap-1">
                                            @if($app['suspended'] ?? false)
                                                <span class="badge badge-amber">Suspended</span>
                                            @else
                                                <span class="badge badge-green">Live</span>
                                            @endif
                                            @if($app['force_https'] ?? false)
                                                <span class="badge" title="HTTP → HTTPS redirect"><x-cipi::icon name="lock" class="h-3 w-3" /> HTTPS</span>
                                            @endif
                                            @if($app['basic_auth'] ?? false)
                                                <span class="badge" title="HTTP basic auth"><x-cipi::icon name="key" class="h-3 w-3" /> Auth</span>
                                            @endif
                                            @if(!empty($app['redirect']['enabled']))
                                                <span class="badge badge-blue" title="Redirects to {{ $app['redirect']['to'] ?? '' }}">Redirect</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="btn-actions">
                                            @php $can = $app['can'] ?? []; @endphp
                                            @if(($kind !== 'custom' || $app['repository'] !== '') && ($can['deploy'] ?? false))
                                                <button type="button" wire:click="deploy('{{ $app['app'] }}', {{ $app['server_id'] }})" class="btn btn-ghost btn-sm" title="Deploy {{ $app['app'] }}{{ $multiServer ? ' on '.$app['server_name'] : '' }}" aria-label="Deploy {{ $app['app'] }}"><x-cipi::icon name="rocket" /> <span class="at-lg">Deploy</span></button>
                                            @endif
                                            <a href="{{ $url }}" class="btn btn-secondary btn-sm">{{ ($can['edit'] ?? false) ? 'Manage' : 'Open' }}</a>
                                            <div class="dropdown" x-data="{ open: false }" x-on:click.outside="open = false">
                                                <button type="button" class="btn btn-ghost btn-icon btn-sm" x-on:click="open = !open" aria-label="More actions for {{ $app['app'] }}"><x-cipi::icon name="more" /></button>
                                                <div class="dropdown-menu" x-show="open" x-cloak x-transition.opacity.duration.150ms>
                                                    <a href="{{ $siteUrl }}" target="_blank" rel="noopener" class="dropdown-item"><x-cipi::icon name="external" /> Open site</a>
                                                    @if($can['logs'] ?? false)
                                                        <a href="{{ $url }}&tab=logs" class="dropdown-item"><x-cipi::icon name="document" /> Logs</a>
                                                    @endif
                                                    @if($can['edit'] ?? false)
                                                        <button type="button" class="dropdown-item" x-on:click="open = false"
                                                                wire:click="toggleSuspend('{{ $app['app'] }}', {{ ($app['suspended'] ?? false) ? 'true' : 'false' }}, {{ $app['server_id'] }})"
                                                                data-confirm="{{ ($app['suspended'] ?? false) ? 'Bring '.$app['app'].' back online?' : 'Take '.$app['app'].' offline with an HTTP 503 maintenance page?' }}">
                                                            <x-cipi::icon :name="($app['suspended'] ?? false) ? 'play' : 'pause'" /> {{ ($app['suspended'] ?? false) ? 'Unsuspend' : 'Suspend' }}
                                                        </button>
                                                    @endif
                                                    @if($can['delete'] ?? false)
                                                        <div class="dropdown-divider"></div>
                                                        <button type="button" class="dropdown-item danger" wire:click="confirmDeleteApp('{{ $app['app'] }}', {{ $app['server_id'] }})" x-on:click="open = false"><x-cipi::icon name="trash" /> Delete app</button>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            {{-- Apps are what is counted: the previews of a branch are under theirs. --}}
            <p class="text-xs text-subtle mt-3" data-apps-count>
                {{ $visibleCount }} of {{ $scopedCount }} apps
                @if($scopeServer) on {{ $scopeServer->name }} @elseif($multiServer) on {{ $servers->count() }} servers @endif
                @if($visiblePreviews > 0)<span data-apps-previews>· {{ $visiblePreviews }} {{ $visiblePreviews === 1 ? 'preview of a branch' : 'previews of a branch' }}</span>@endif
            </p>
        @endif
    @endif

    {{-- Create modal --}}
    @if($showCreateModal)
        @php $preset = $this->nodePreset(); @endphp
        <x-cipi::modal title="Create app" close="closeCreate" size="lg" persistent :subtitle="'On '.($createServer?->name ?? 'this server').' — Cipi provisions the Linux user, vhost, PHP pool or Node runtime, and deploy key.'">
            <form wire:submit="createApp">
                <div class="modal-body space-y-5">
                    @if($createDraft)
                        <x-cipi::alert type="info">
                            Picked up where you left off — nothing typed here is lost when the dialog closes.
                            <button type="button" wire:click="clearCreateForm" class="text-link ml-1">Clear the form</button>
                        </x-cipi::alert>
                    @endif

                    @if($createServers->count() > 1)
                        <div>
                            <label for="app-server">Server</label>
                            <select id="app-server" wire:model.live="createServerId">
                                @foreach($createServers as $s)
                                    <option value="{{ $s->id }}">{{ $s->name }} — {{ $s->host }}</option>
                                @endforeach
                            </select>
                            <p class="field-hint">PHP versions, database engines and Node runtimes below are the ones installed there.</p>
                        </div>
                    @endif

                    <div>
                        <span class="label">App type</span>
                        <div class="type-picker" role="radiogroup">
                            @foreach([
                                'laravel' => ['Laravel', 'PHP-FPM or Octane, database, queue worker, scheduler'],
                                'wordpress' => ['WordPress', 'From Git, zero-downtime releases — classic, Bedrock or Radicle, uploads kept'],
                                'symfony' => ['Symfony', 'From Git, zero-downtime releases — Composer, cache, Doctrine migrations'],
                                'rust' => ['Laravel Rust', 'Beta — compiled on deploy, blue/green, database, worker, scheduler'],
                                'go' => ['Laravel Go', 'Beta — go build on deploy, blue/green, database, worker, scheduler'],
                                'node' => ['Node', 'Next, Nuxt, SvelteKit, Astro, Remix or Vite — SPA, static or SSR'],
                                'custom' => ['Custom PHP', 'Any PHP or static site — Git or SFTP only, your docroot'],
                            ] as $kind => [$label, $hint])
                                <button type="button" role="radio" aria-checked="{{ $appKind === $kind ? 'true' : 'false' }}" wire:click="setAppKind('{{ $kind }}')" class="type-option {{ $appKind === $kind ? 'active' : '' }}">
                                    <strong>{{ $label }}</strong>
                                    <span>{{ $hint }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="app-user">App name (Linux user)</label>
                            <input id="app-user" type="text" wire:model="user" placeholder="myapp" autocomplete="off" autofocus>
                            @error('user') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="app-domain">Primary domain</label>
                            <input id="app-domain" type="text" wire:model="domain" placeholder="app.example.com or *.example.com" autocomplete="off">
                            @error('domain') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div class="sm:col-span-2">
                            <label for="app-repo">Repository <span class="text-subtle font-normal">{{ $publicRepo ? '(its https address)' : ($appKind === 'custom' ? '(optional — empty for SFTP only)' : '(Git SSH URL)') }}</span></label>
                            <input id="app-repo" type="text" wire:model="repository" placeholder="git@github.com:org/repo.git" autocomplete="off">
                            @error('repository') <p class="field-error">{{ $message }}</p> @enderror
                            <label class="check text-sm mt-2" data-create-public-repo>
                                <input type="checkbox" wire:model.live="publicRepo">
                                A public repository that is not mine
                            </label>
                            @if($publicRepo)
                                <p class="field-hint" data-create-public-repo-note>Its <code>https://</code> address is enough: Cipi reads it without a deploy key. Only its owner can add a webhook to it, so pushes cannot deploy this app — you deploy it from the panel or the server when you want the latest commit.</p>
                            @endif
                            @if(in_array($appKind, ['wordpress', 'symfony', 'rust', 'go'], true))
                                <p class="field-hint" data-create-repo-required>Required: every deploy is a release of this repository. A site uploaded over SFTP, with no repository, is a <strong>Custom PHP</strong> app.</p>
                            @endif
                            @if($appKind === 'custom')
                                <p class="field-hint" data-create-coming-soon>Without a repository the files come over SFTP, and the domain shows a <em>Coming soon</em> page until your <code>index.php</code> or <code>index.html</code> is in the document root.</p>
                            @endif
                        </div>
                        <div>
                            <label for="app-branch">Branch <span class="text-subtle font-normal">(optional)</span></label>
                            <input id="app-branch" type="text" wire:model="branch" placeholder="the repository's own" autocomplete="off" spellcheck="false" data-create-branch>
                            <p class="field-hint">Empty: <code>main</code> when the repository has it, otherwise its default branch.</p>
                            @error('branch') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="app-env">Environment</label>
                            <input id="app-env" type="text" wire:model="env" list="app-env-options" class="font-mono" placeholder="production" maxlength="{{ $envMaxLength }}" autocomplete="off" autocapitalize="none" spellcheck="false">
                            <datalist id="app-env-options">
                                @foreach($envSuggestions as $suggestion)<option value="{{ $suggestion }}"></option>@endforeach
                            </datalist>
                            @error('env') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <p class="field-hint sm:col-span-2 self-center">
                            Tells the environments of a project apart — production, staging, development, testing or your own word (lowercase letters, digits, <code>-</code> and <code>_</code>).
                            Shown as a badge in the lists, and deploys read <code>cipi-&lt;environment&gt;.yml</code> before <code>cipi.yml</code>. A server that does not know environments yet keeps every app as production.
                        </p>
                    </div>

                    @if($appKind === 'node')
                        @if($nodeUnsupported)
                            <x-cipi::alert type="warn">Node apps need an up-to-date Cipi on the server (<code>sudo cipi self-update &amp;&amp; sudo cipi api update</code>) and the <code>node-view</code> ability. You can still submit — the server answers if it cannot.</x-cipi::alert>
                        @endif
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label for="node-framework">Framework</label>
                                <select id="node-framework" wire:model.live="nodeFramework">
                                    <option value="">None (set commands)</option>
                                    @foreach($presets as $key => $p)
                                        <option value="{{ $key }}">{{ $p['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="node-mode">Mode</label>
                                <select id="node-mode" wire:model.live="nodeMode">
                                    <option value="spa">SPA — client-side routing</option>
                                    <option value="static">Static — prebuilt files</option>
                                    <option value="ssr">SSR — Node process</option>
                                </select>
                                @error('nodeMode') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="node-version">Node version</label>
                                <select id="node-version" wire:model="nodeVersion">
                                    <option value="">Server default</option>
                                    @foreach($nodeRuntimes as $runtime)
                                        <option value="{{ $runtime['major'] }}">Node {{ $runtime['major'] }}{{ !empty($runtime['version']) ? ' ('.$runtime['version'].')' : '' }}{{ !empty($runtime['default']) ? ' · default' : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="node-build">Build command</label>
                                <input id="node-build" type="text" wire:model="nodeBuild" class="font-mono" placeholder="{{ $preset['build'] ?: 'npm run build' }}">
                            </div>
                            @if($nodeMode === 'ssr')
                                <div>
                                    <label for="node-start">Start command</label>
                                    <input id="node-start" type="text" wire:model="nodeStart" class="font-mono" placeholder="{{ $preset['start'] ?: 'npm run start' }}">
                                    <p class="field-hint">Cipi sets <code>PORT</code> and <code>HOST</code>.</p>
                                </div>
                                <div>
                                    <label for="node-health">Health path</label>
                                    <input id="node-health" type="text" wire:model="nodeHealthPath" class="font-mono" placeholder="/">
                                    <p class="field-hint">Checked before each blue/green switch.</p>
                                    @error('nodeHealthPath') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            @else
                                <div>
                                    <label for="node-output">Output directory</label>
                                    <input id="node-output" type="text" wire:model="nodeOutput" class="font-mono" placeholder="{{ $preset['output'] ?: 'dist' }}">
                                </div>
                            @endif
                        </div>
                        <p class="field-hint">Empty fields use the framework defaults shown as placeholders.</p>
                    @elseif(in_array($appKind, ['rust', 'go'], true))
                        @if($appKind === 'go')
                        <x-cipi::alert type="info" data-create-go-beta>Laravel for Go is in beta and this app type is experimental. The first deploy downloads every module and compiles the app: allow a minute or two. The database driver is Go code of the app: Laravel's skeleton lists PostgreSQL's (<code>postgres.Driver</code>) only, and a deploy adds the one of another engine to the build.</x-cipi::alert>
                        @else
                        <x-cipi::alert type="info" data-create-rust-beta>Laravel for Rust is in beta and this app type is experimental. The first deploy installs nothing more but compiles every crate: allow several minutes. The database driver is compiled into the app: Laravel's skeleton enables PostgreSQL's (<code>database-postgres</code>) only, and a deploy adds the one of another engine to the build.</x-cipi::alert>
                        @endif
                        @php
                            // The engine the app's database will be on: the one chosen, or the server's only one.
                            $rustEngine = $noDb ? '' : ($engine !== '' ? $engine : (string) ($availableEngines[0]['engine'] ?? ''));
                        @endphp
                        @if($rustEngine !== '' && $rustEngine !== 'pgsql' && $appKind === 'go')
                            <x-cipi::alert type="info" data-create-go-driver>
                                The database of this app will be {{ $this->engineLabel($rustEngine) }}. Laravel's skeleton lists the PostgreSQL driver only, so the deploy adds <code>mysql.Driver</code> to the build itself: nothing to change in the repository. Listed in <code>bootstrap/app.go</code>, the driver is in your own builds too.
                            </x-cipi::alert>
                        @elseif($rustEngine !== '' && $rustEngine !== 'pgsql')
                            <x-cipi::alert type="info" data-create-rust-driver>
                                The database of this app will be {{ $this->engineLabel($rustEngine) }}. Laravel's skeleton builds the PostgreSQL driver only, so the deploy adds <code>database-mysql</code> to the build itself: nothing to change in the repository. Named among the features of <code>laravel-rust</code> in its <code>Cargo.toml</code>, the driver is in your own builds too.
                            </x-cipi::alert>
                        @endif
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label for="rust-node-version">Node version <span class="text-subtle font-normal">(frontend build)</span></label>
                                <select id="rust-node-version" wire:model="nodeVersion">
                                    <option value="">Server default</option>
                                    @foreach($nodeRuntimes as $runtime)
                                        <option value="{{ $runtime['major'] }}">Node {{ $runtime['major'] }}{{ !empty($runtime['version']) ? ' ('.$runtime['version'].')' : '' }}{{ !empty($runtime['default']) ? ' · default' : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="rust-build">Frontend build</label>
                                <input id="rust-build" type="text" wire:model="nodeBuild" class="font-mono" placeholder="npm run build">
                                <p class="field-hint">Skipped when the repository has no <code>package.json</code>.</p>
                            </div>
                            <div>
                                <label for="rust-health">Health path</label>
                                <input id="rust-health" type="text" wire:model="nodeHealthPath" class="font-mono" placeholder="/up">
                                <p class="field-hint">Checked before each blue/green switch.</p>
                                @error('nodeHealthPath') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        @if($appKind === 'go')
                            <div data-create-go-main>
                                <label for="go-main">Main package <span class="text-subtle font-normal">(optional)</span></label>
                                <input id="go-main" type="text" wire:model="goMain" class="font-mono" placeholder="./cmd/server" autocomplete="off" maxlength="130">
                                <p class="field-hint">Only when the program is not in the root of the repository.</p>
                                @error('goMain') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                        @endif
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <label class="check-card">
                                <input type="checkbox" wire:model="rustQueue">
                                <span>
                                    <span class="check-card-title">Queue worker</span>
                                    <span class="check-card-text">The app's own binary with <code>queue:work</code>, restarted on each new release.</span>
                                </span>
                            </label>
                            <label class="check-card">
                                <input type="checkbox" wire:model="rustScheduler">
                                <span>
                                    <span class="check-card-title">Scheduler</span>
                                    <span class="check-card-text"><code>schedule:run</code> every minute, from the release being served.</span>
                                </span>
                            </label>
                            <label class="check-card sm:col-span-2" data-create-rust-ssr>
                                <input type="checkbox" wire:model="rustSsr">
                                <span>
                                    <span class="check-card-title">Inertia server-side rendering</span>
                                    <span class="check-card-text">A Node process beside the app renders the first page: <code>npm run build:ssr</code> on deploy, <code>INERTIA_SSR=true</code> in the <code>.env</code>. @if($appKind === 'go') Each app has an SSR server of its own, on its own port. @else One app per server can have it: the job refuses a second. @endif</span>
                                </span>
                            </label>
                        </div>
                    @else
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="app-php">PHP version</label>
                                <select id="app-php" wire:model="php">
                                    @foreach($phpVersions as $ver)
                                        <option value="{{ $ver }}">PHP {{ $ver }}{{ $ver === $defaultPhpVersion ? ' · default' : '' }}</option>
                                    @endforeach
                                </select>
                                <p class="field-hint">Versions installed on {{ $createServer?->name ?? 'this server' }} · <a href="{{ route('cipi-gui.server-manage', ['serverId' => $createServerId ?: null]) }}?tab=php" class="text-link">install another</a></p>
                                @if($legacyPhpVersions !== [])
                                    <p class="field-hint" data-php-legacy>PHP {{ implode(', ', $legacyPhpVersions) }} {{ count($legacyPhpVersions) === 1 ? 'is' : 'are' }} installed too, but legacy: not available to a new app.</p>
                                @endif
                                @error('php') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            @if($appKind === 'laravel' && count($availableEngines) > 0)
                                <div>
                                    <label for="app-engine">Database engine</label>
                                    <select id="app-engine" wire:model="engine">
                                        @foreach($availableEngines as $item)
                                            <option value="{{ $item['engine'] }}">{{ $item['label'] ?? $this->engineLabel($item['engine']) }}{{ !empty($item['default']) ? ' · default' : '' }}{{ !empty($item['port']) ? ' · :'.$item['port'] : '' }}</option>
                                        @endforeach
                                    </select>
                                    @error('engine') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            @elseif($appKind === 'custom')
                                <div>
                                    <label for="app-docroot">Document root</label>
                                    <input id="app-docroot" type="text" wire:model="docroot" class="font-mono" placeholder="(home root) or public">
                                    @error('docroot') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            @elseif($appKind === 'symfony')
                                <div>
                                    <label for="app-docroot">Document root <span class="text-subtle font-normal">(optional)</span></label>
                                    <input id="app-docroot" type="text" wire:model="docroot" class="font-mono" placeholder="public">
                                    <p class="field-hint">The folder of the front controller, inside the release.</p>
                                    @error('docroot') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            @elseif($appKind === 'wordpress')
                                <div data-create-wp-layout>
                                    <label for="app-wp-layout">Project layout</label>
                                    <select id="app-wp-layout" wire:model.live="wordpressLayout">
                                        <option value="classic">Classic WordPress</option>
                                        <option value="bedrock">Bedrock (roots.io)</option>
                                        <option value="radicle">Radicle (roots.io)</option>
                                    </select>
                                    <p class="field-hint">
                                        @if($wordpressLayout === 'bedrock')
                                            Served from <code>web/</code>, WordPress in <code>web/wp</code>, configured by <code>.env</code>.
                                        @elseif($wordpressLayout === 'radicle')
                                            Served from <code>public/</code>, WordPress in <code>public/wp</code>, configured by <code>.env</code>.
                                        @else
                                            WordPress at the root of the repository: Cipi writes its <code>wp-config.php</code>.
                                        @endif
                                    </p>
                                    @error('wordpressLayout') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            @endif
                        </div>
                        @if(in_array($appKind, ['wordpress', 'symfony'], true))
                            <div>
                                <label for="app-fw-build">Build command <span class="text-subtle font-normal">(optional)</span></label>
                                <input id="app-fw-build" type="text" wire:model="assetBuild" class="font-mono" placeholder="{{ $buildPlaceholder }}" maxlength="{{ $buildMaxLength }}" autocomplete="off" spellcheck="false">
                                <p class="field-hint">Front-end assets ({{ $appKind === 'symfony' ? 'Encore, Vite' : 'a theme built with Vite or webpack' }}): runs on every deploy, before the release goes live.</p>
                                @error('assetBuild') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            @if($appKind === 'wordpress')
                                <p class="field-hint" data-create-wp-git>Plugins, themes and WordPress itself come from the repository (or Composer): wp-admin does not install or update them, because each deploy replaces the release whole. Uploads are kept in <code>shared/</code>.</p>
                            @endif
                        @endif
                        @if($appKind === 'laravel')
                            <label class="check-card">
                                <input type="checkbox" wire:model="octane">
                                <span>
                                    <span class="check-card-title">Laravel Octane (FrankenPHP)</span>
                                    <span class="check-card-text">Nginx proxies to a long-lived Octane worker instead of PHP-FPM. Needs <code>laravel/octane</code> in the repo and more RAM.</span>
                                </span>
                            </label>
                            <div>
                                <label for="app-asset-build">Build command <span class="text-subtle font-normal">(optional)</span></label>
                                <input id="app-asset-build" type="text" wire:model="assetBuild" class="font-mono" placeholder="{{ $buildPlaceholder }}" maxlength="{{ $buildMaxLength }}" autocomplete="off" spellcheck="false">
                                <p class="field-hint">Front-end assets: runs on every deploy after <code>composer install</code>, before the release goes live. Starts with npm, npx, yarn, pnpm, bun or node; <code>&amp;&amp;</code> and <code>;</code> are allowed, pipes and redirects are not. Empty to skip. A server that does not know it yet ignores it: set it later under Deploy → Deploy pipeline.</p>
                                @error('assetBuild') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                        @endif
                    @endif
                    {{-- Symfony: Messenger and the Scheduler are components an app may not have — off unless asked for. --}}
                    @if($appKind === 'symfony')
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" data-create-symfony-workers>
                            <label class="check-card">
                                <input type="checkbox" wire:model="symfonyWorker">
                                <span>
                                    <span class="check-card-title">Messenger worker</span>
                                    <span class="check-card-text"><code>messenger:consume async</code> under Supervisor, started again on each new release. For an app that has <code>symfony/messenger</code>.</span>
                                </span>
                            </label>
                            <label class="check-card">
                                <input type="checkbox" wire:model="symfonyScheduler">
                                <span>
                                    <span class="check-card-title">Scheduler</span>
                                    <span class="check-card-text">A worker on <code>scheduler_default</code>, the transport of <code>symfony/scheduler</code>.</span>
                                </span>
                            </label>
                        </div>
                    @endif
                    {{-- A custom or a Node app has no database of its own: one can be made with it. --}}
                    @if($appKind !== 'laravel')
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" data-create-db>
                            <div>
                                @if(in_array($appKind, ['wordpress', 'symfony', 'rust', 'go'], true))
                                    <label for="app-db">Database</label>
                                    <input id="app-db" type="text" wire:model="dbName" class="font-mono" placeholder="named like the app" autocomplete="off" maxlength="64" @disabled($noDb)>
                                    <label class="inline-flex items-center gap-2 mt-2 text-sm font-normal" data-create-no-db>
                                        <input type="checkbox" wire:model.live="noDb"> No database
                                    </label>
                                @else
                                    <label for="app-db">New database <span class="text-subtle font-normal">(optional)</span></label>
                                    <input id="app-db" type="text" wire:model="dbName" class="font-mono" placeholder="{{ $appKind === 'custom' ? 'wpblog' : 'appdata' }} — empty for none" autocomplete="off" maxlength="64">
                                @endif
                                @error('dbName') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            @if(count($availableEngines) > 1 && $appKind !== 'wordpress' && ! (in_array($appKind, ['rust', 'go', 'symfony'], true) && $noDb))
                                <div>
                                    <label for="app-db-engine">Database engine</label>
                                    <select id="app-db-engine" wire:model.live="engine">
                                        @foreach($availableEngines as $item)
                                            <option value="{{ $item['engine'] }}">{{ $item['label'] ?? $this->engineLabel($item['engine']) }}{{ !empty($item['default']) ? ' · default' : '' }}</option>
                                        @endforeach
                                    </select>
                                    @error('engine') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            @endif
                            <p class="field-hint sm:col-span-2">
                                Created with the app and shown as its own: a user of the same name and a generated password, which the result of the job shows once.
                                @if($appKind === 'wordpress') On MySQL/MariaDB, and already written to the app's <code>.env</code> with its salts. @endif
                                @if(in_array($appKind, ['rust', 'go'], true)) Already written to the app's <code>.env</code> as <code>DATABASE_URL</code>. @endif
                                @if($appKind === 'symfony') Already written to the app's <code>.env.local</code> as <code>DATABASE_URL</code>, with Messenger on it and a Valkey instance of the app's own as <code>REDIS_URL</code>. @endif
                                @if($appKind === 'custom') WordPress and the like ask for exactly these: database name, user, password, host <code>127.0.0.1</code>. @endif
                                A server that does not know the option creates the app without it: the database is then one click away in <strong>Databases</strong>.
                            </p>
                        </div>
                    @endif
                    {{-- Kept between releases beyond what the type shares, and how a server of the app's own is replaced at a deploy. Both can be changed later from the app's page. --}}
                    @if($appKind !== 'custom')
                        <details class="create-advanced" data-create-advanced @if($createSharedDirs !== '' || $createSwitch !== 'bluegreen') open @endif>
                            <summary class="text-sm text-soft cursor-pointer select-none">Shared directories{{ $this->createHasOwnServer() ? ' and deploy switch' : '' }}</summary>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-3">
                                <div class="sm:col-span-2" data-create-shared-dirs>
                                    <label for="app-shared-dirs">Shared directories <span class="text-subtle font-normal">(optional)</span></label>
                                    <textarea id="app-shared-dirs" wire:model="createSharedDirs" rows="2" class="font-mono" placeholder="public/uploads" autocomplete="off" spellcheck="false"></textarea>
                                    <p class="field-hint">Folders the app writes to while it runs — uploads, the folder of an SQLite file — kept in <code>shared/</code> and linked into every release, so a deploy does not lose them. One per line, inside the repository. {{ ['laravel' => 'storage/ is', 'rust' => 'storage/ is', 'go' => 'storage/ is', 'symfony' => 'var/log and var/sessions are', 'wordpress' => 'The uploads folder is'][$appKind] ?? 'Nothing is' }} shared already.</p>
                                    @error('createSharedDirs') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                                @if($this->createHasOwnServer())
                                    <div class="sm:col-span-2" data-create-switch>
                                        <label for="app-switch">Deploy switch</label>
                                        <select id="app-switch" wire:model="createSwitch">
                                            <option value="bluegreen">Blue/green — the new release starts beside the one serving</option>
                                            <option value="recreate">Stop, then start — the serving release stops first</option>
                                        </select>
                                        <p class="field-hint">Stop, then start is for an app that cannot run twice at once (an SQLite file, a lock, a fixed port): the site answers 502 for the seconds in between.</p>
                                    </div>
                                @endif
                            </div>
                        </details>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" wire:click="closeCreate" class="btn btn-secondary">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="createApp">
                        <x-cipi::icon name="plus" /> Create {{ ['custom' => 'custom app', 'wordpress' => 'WordPress app', 'symfony' => 'Symfony app', 'rust' => 'Laravel Rust app', 'go' => 'Laravel Go app'][$appKind] ?? ucfirst($appKind).' app' }}
                    </button>
                </div>
            </form>
        </x-cipi::modal>
    @endif

    @if($deleteAppName !== '')
        <x-cipi::modal title="Delete app" close="cancelDeleteApp">
            <form wire:submit="deleteApp">
                <div class="modal-body space-y-4">
                    <x-cipi::alert type="danger" title="This cannot be undone">
                        Deleting <strong>{{ $deleteAppName }}</strong>@if($deleteServerName !== '' && $multiServer) on <strong>{{ $deleteServerName }}</strong>@endif removes its Linux user and home, vhost, PHP pool or Node process, workers, and its database.
                    </x-cipi::alert>
                    <div>
                        <label for="delete-confirm">Type <code>{{ $deleteAppName }}</code> to confirm</label>
                        <input id="delete-confirm" type="text" wire:model="deleteConfirmation" autocomplete="off" autofocus>
                        @error('deleteConfirmation') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" wire:click="cancelDeleteApp" class="btn btn-secondary">Cancel</button>
                    <button type="submit" class="btn btn-danger-solid"><x-cipi::icon name="trash" /> Delete app</button>
                </div>
            </form>
        </x-cipi::modal>
    @endif

    @include('cipi-gui::partials.job-overlay')
</div>
