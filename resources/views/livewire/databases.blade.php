<div wire:init="loadDatabases">
    @include('cipi-gui::partials.dump-upload-script')
    <x-cipi::page-header title="Databases">
        <x-slot:meta>
            @if($scopeServer)
                {{ $mysqlLabel }} and PostgreSQL databases on <strong class="text-strong">{{ $scopeServer->name }}</strong>.
                @if($multiServer)<button type="button" wire:click="setScope(0)" class="text-link">Show every server</button>@endif
            @elseif($multiServer)
                {{ $mysqlLabel }} and PostgreSQL databases on every connected server.
            @elseif($servers->isNotEmpty())
                {{ $mysqlLabel }} and PostgreSQL databases on <strong class="text-strong">{{ $servers->first()->name }}</strong>.
            @endif
        </x-slot:meta>
        @if($servers->isNotEmpty())
            <x-slot:actions>
                <button type="button" wire:click="loadDatabases" class="btn btn-secondary" wire:loading.attr="disabled" wire:target="loadDatabases">
                    <x-cipi::icon name="refresh" wire:loading.class="animate-spin" wire:target="loadDatabases" /> Refresh
                </button>
                @if($canCreate)
                    <button type="button" wire:click="openCreate" class="btn btn-primary"><x-cipi::icon name="plus" /> New database</button>
                @endif
            </x-slot:actions>
        @endif
    </x-cipi::page-header>

    @if($servers->isEmpty())
        <div class="card">
            @if($isAdmin)
                <x-cipi::empty icon="servers" title="No server connected">
                    <x-slot:actions><a href="{{ route('cipi-gui.servers') }}" class="btn btn-primary">Connect a server</a></x-slot:actions>
                </x-cipi::empty>
            @else
                <x-cipi::empty icon="lock" title="No access yet">An admin of this panel has not given you a server yet.</x-cipi::empty>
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
                    <button type="button" wire:click="loadDatabases" class="btn btn-secondary btn-sm">Retry</button>
                    @if($isAdmin)<a href="{{ route('cipi-gui.servers') }}" class="btn btn-ghost btn-sm">Check connections</a>@endif
                </div>
            </x-cipi::alert>
        @endif

        @if(! $loading && $engineCards !== [])
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
                @foreach($engineCards as $card)
                    <div class="card" wire:key="engine-card-{{ $card['engine'] }}">
                        <div class="flex items-center justify-between gap-2">
                            <p class="stat-label">{{ $card['label'] }}</p>
                            @if($card['default'])
                                <span class="badge badge-accent">Default</span>
                            @endif
                        </div>
                        <p class="stat-value mt-1">{{ $counts[$card['engine']] ?? 0 }}</p>
                        <p class="stat-meta">
                            {{ \Illuminate\Support\Str::plural('database', $counts[$card['engine']] ?? 0) }}
                            @if($scopeId !== 0 && ! empty($card['port'])) · port {{ $card['port'] }}
                            @elseif($multiServer && $scopeId === 0 && $card['servers'] > 0) · on {{ $card['servers'] }} {{ \Illuminate\Support\Str::plural('server', $card['servers']) }}
                            @endif
                        </p>
                    </div>
                @endforeach
            </div>
        @elseif(! $loading && $enginesUnsupported !== [])
            <x-cipi::alert type="info" class="mb-4">This server does not report its engines yet (update Cipi on it): databases are listed without engine information.</x-cipi::alert>
        @endif

        @if(! $loading && $noLocal->isNotEmpty())
            {{-- A server with no MariaDB, MySQL or PostgreSQL of its own (cipi db uninstall, Cipi 5.34.0+). --}}
            <x-cipi::alert type="info" class="mb-4" data-no-local-db :title="$inViewCount === 1 ? 'No database server on this machine' : 'No database server on '.$noLocal->pluck('name')->join(', ', ' and ')">
                <span class="text-sm">
                    {{ $noLocal->count() === 1 ? 'Its apps read' : 'Their apps read' }} their database elsewhere — Amazon RDS, another host — so there is nothing to list, back up or create here.
                    MariaDB, MySQL or PostgreSQL is installed again from
                    @foreach($noLocal as $s)<a href="{{ route('cipi-gui.server-manage', ['serverId' => $s->id, 'tab' => 'engines']) }}" class="text-link">{{ $inViewCount === 1 ? 'Server → Databases' : $s->name.' → Databases' }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach
                </span>
            </x-cipi::alert>
        @endif

        <div class="filter-bar" data-databases-filters>
            @if($multiServer)
                <x-cipi::filter-menu name="Server" :options="$serverOptions" :value="$scopeId" action="setScope" />
            @endif
            <x-cipi::filter-menu name="Engine" :options="$engineOptions" :value="$engineFilter" action="setEngineFilter" />
            <div class="search-input">
                <x-cipi::icon name="search" />
                <input type="search" wire:model.live.debounce.250ms="search" placeholder="{{ $multiServer && $scopeId === 0 ? 'Search databases, servers…' : 'Search databases…' }}" aria-label="Search databases">
            </div>
        </div>

        @if($loading)
            <div class="card card-flush">
                @foreach(range(1, 3) as $i)
                    <div class="flex items-center gap-4 px-5 py-4 border-b"><div class="skeleton h-4 w-32"></div><div class="skeleton h-4 w-24"></div><div class="skeleton h-4 w-20 ml-auto"></div></div>
                @endforeach
            </div>
        @elseif($scopedCount === 0 && ($scopeId !== 0 ? isset($serverErrors[$scopeId]) : ($databases === [] && $serverErrors !== [])))
            <div class="card">
                <x-cipi::empty icon="warning" :title="$scopeServer ? 'Databases on '.$scopeServer->name.' could not be loaded' : 'Databases could not be loaded'">
                    The server did not answer — the reason is above.
                    <x-slot:actions><button type="button" wire:click="loadDatabases" class="btn btn-primary">Try again</button></x-slot:actions>
                </x-cipi::empty>
            </div>
        @elseif($scopedCount === 0)
            <div class="card">
                @php $nothingLocal = $noLocal->count() === $inViewCount && $inViewCount > 0; @endphp
                <x-cipi::empty icon="database" :title="$nothingLocal ? 'No database server here' : ($scopeServer ? 'No databases on '.$scopeServer->name.' yet' : 'No databases yet')">
                    @if($nothingLocal)
                        The apps read their database elsewhere.
                    @else
                        Laravel apps get their own database automatically. @if($canCreate) Create extra ones here — credentials are shown once. @endif
                    @endif
                    @if($canCreate && ! $nothingLocal)
                        <x-slot:actions><button type="button" wire:click="openCreate" class="btn btn-primary"><x-cipi::icon name="plus" /> Create database</button></x-slot:actions>
                    @endif
                </x-cipi::empty>
            </div>
        @elseif(empty($visible))
            <div class="card"><x-cipi::empty icon="search" title="No databases match your filters" /></div>
        @else
            <div class="card card-flush">
                <div class="table-scroll">
                    {{-- User and the labels of the actions leave first, then the app and the last backup, then engine and
                         server, which go under the name; on a phone a row is a block. --}}
                    <table class="table-stack" data-databases-table>
                        <thead>
                            <tr><th>Database</th>@if($multiServer && $scopeId === 0)<th class="at-md">Server</th>@endif @if($showAppColumn)<th class="at-lg" title="The app a database belongs to: created with it, named after it, or linked here">App</th>@endif<th class="at-md">Engine</th><th class="at-xl">User</th><th class="text-right">Size</th><th class="at-lg">Last backup</th><th class="text-right">Actions</th></tr>
                        </thead>
                        <tbody>
                            @foreach($visible as $db)
                                @php $engine = $db['engine'] ?? ''; $last = $backups[$db['server_id']][$db['name']] ?? null; @endphp
                                <tr wire:key="db-{{ $db['server_id'] }}-{{ $engine }}-{{ $db['name'] }}">
                                    <td>
                                        <span class="font-mono font-semibold text-strong break-words">{{ $db['name'] }}</span>
                                        <div class="below-md mt-1" data-db-compact>
                                            <span class="flex flex-wrap items-center gap-1.5 text-xs text-subtle">
                                                <span class="badge {{ $engine === 'pgsql' ? 'badge-blue' : 'badge-neutral' }}">{{ $this->engineLabel($engine ?: null, (int) $db['server_id']) }}</span>
                                                @if($multiServer && $scopeId === 0)<span class="inline-flex items-center gap-1 badge-clip"><x-cipi::icon name="server" class="h-3 w-3" /> <span class="truncate">{{ $db['server_name'] }}</span></span>@endif
                                                @if($showAppColumn && $db['app'])<span class="inline-flex items-center gap-1"><x-cipi::icon name="apps" class="h-3 w-3" /> {{ $db['app'] }}</span>@endif
                                            </span>
                                        </div>
                                    </td>
                                    @if($multiServer && $scopeId === 0)
                                        <td class="whitespace-nowrap at-md"><button type="button" wire:click="setScope({{ $db['server_id'] }})" class="badge badge-neutral badge-clip" title="Only the databases on {{ $db['server_name'] }}"><x-cipi::icon name="server" class="h-3 w-3" /> <span class="truncate">{{ $db['server_name'] }}</span></button></td>
                                    @endif
                                    @if($showAppColumn)
                                        <td class="whitespace-nowrap at-lg" data-db-app>
                                            @if($db['app'])
                                                <a href="{{ route('cipi-gui.apps.show', ['name' => $db['app'], 'server' => $db['server_id']]) }}" class="row-link" title="{{ match($db['link']) { 'linked' => 'Linked to this app here or with cipi db link', 'own' => 'Created with the app', default => 'Named after the app ('.$db['app'].'_…)' } }}">{{ $db['app'] }}</a>
                                                @if($db['link'] === 'linked')<span class="badge badge-mono ml-1">linked</span>@endif
                                            @elseif($db['linkable'])
                                                <span class="text-subtle">—</span>
                                            @else
                                                <span class="text-subtle" title="This server does not report it yet: update Cipi on it">n/a</span>
                                            @endif
                                        </td>
                                    @endif
                                    <td class="at-md"><span class="badge {{ $engine === 'pgsql' ? 'badge-blue' : 'badge-neutral' }}">{{ $this->engineLabel($engine ?: null, (int) $db['server_id']) }}</span></td>
                                    <td class="font-mono text-xs text-muted at-xl">{{ $db['user'] ?? '—' }}</td>
                                    <td class="text-right tabular-nums text-soft whitespace-nowrap" data-label="Size">{{ $db['size'] ?? '—' }}</td>
                                    <td class="text-xs text-muted font-mono truncate at-lg" style="max-width: 16rem;" title="{{ $last ?? '' }}">{{ $last ? basename($last) : '—' }}</td>
                                    <td class="cell-actions">
                                        @if($db['can_manage'])
                                            <div class="btn-actions">
                                                <button type="button" wire:click="backup(@js($db['name']), @js($engine), {{ $db['server_id'] }})" class="btn btn-ghost btn-sm" title="Back up {{ $db['name'] }}: a dump in /home/cipi/backups" aria-label="Back up {{ $db['name'] }}"><x-cipi::icon name="download" /> <span class="at-xl">Backup</span></button>
                                                <button type="button" wire:click="openRestore(@js($db['name']), @js($engine), {{ $db['server_id'] }})" class="btn btn-ghost btn-sm" title="Restore {{ $db['name'] }} from a dump" aria-label="Restore {{ $db['name'] }}"><x-cipi::icon name="upload" /> <span class="at-xl">Restore</span></button>
                                                <button type="button" wire:click="regeneratePassword(@js($db['name']), @js($engine), {{ $db['server_id'] }})" data-confirm="Generate a new password for {{ $db['name'] }}? Apps using it need the new DB_PASSWORD." class="btn btn-ghost btn-sm" title="New password for {{ $db['name'] }}" aria-label="New password for {{ $db['name'] }}"><x-cipi::icon name="key" /> <span class="at-xl">New password</span></button>
                                                @if($db['linkable'] && $db['link'] !== 'own')
                                                    <button type="button" wire:click="openLink(@js($db['name']), @js($engine), {{ $db['server_id'] }})" class="btn btn-ghost btn-sm" title="{{ $db['link'] === 'linked' ? 'Linked to '.$db['app'].' — change or remove the link' : 'Show this database as an app\'s' }}"><x-cipi::icon name="link" /> <span class="at-xl">{{ $db['link'] === 'linked' ? 'Linked' : 'Link' }}</span></button>
                                                @endif
                                            </div>
                                        @else
                                            <p class="text-xs text-subtle text-right">read-only</p>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <p class="text-xs text-subtle mt-3">
                {{ count($visible) }} of {{ $scopedCount }} databases
                @if($scopeServer) on {{ $scopeServer->name }} @elseif($multiServer) on {{ $servers->count() }} servers @endif
                · Dropping a database stays on the server CLI (<code>sudo cipi db delete</code>) by design.
            </p>
        @endif
    @endif

    @if($showCreateModal)
        <x-cipi::modal title="Create database" close="closeCreate" persistent :subtitle="'On '.($createServer?->name ?? 'this server').' — a user with the same name is created; its password is shown once.'">
            <form wire:submit="createDatabase">
                <div class="modal-body space-y-4">
                    @if($createServers->count() > 1)
                        <div>
                            <label for="db-server">Server</label>
                            <select id="db-server" wire:model.live="createServerId">
                                @foreach($createServers as $s)
                                    <option value="{{ $s->id }}">{{ $s->name }} — {{ $s->host }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div>
                        <label for="db-name">Name</label>
                        <input id="db-name" type="text" wire:model="dbName" placeholder="analytics" autocomplete="off" autofocus>
                        @error('dbName') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    @if(count($createEngines) > 0)
                        <div>
                            <span class="label">Engine</span>
                            <div class="grid grid-cols-2 gap-2">
                                @foreach($createEngines as $item)
                                    <label class="check-card" wire:key="create-engine-{{ $createServerId }}-{{ $item['engine'] }}">
                                        <input type="radio" wire:model="dbEngine" value="{{ $item['engine'] }}">
                                        <span><span class="check-card-title">{{ $item['label'] ?? $this->engineLabel($item['engine'], $createServerId) }}</span><span class="check-card-text">{{ $createDefaultEngine === $item['engine'] ? 'Server default' : 'Installed' }}@if(!empty($item['port'])) · :{{ $item['port'] }}@endif</span></span>
                                    </label>
                                @endforeach
                            </div>
                            @error('dbEngine') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    @if(count($createApps) > 0)
                        <div>
                            <label for="db-app">Belongs to app <span class="text-subtle font-normal">— optional</span></label>
                            <select id="db-app" wire:model="dbApp">
                                <option value="">No app — a database on its own</option>
                                @foreach($createApps as $appName)
                                    <option value="{{ $appName }}">{{ $appName }}</option>
                                @endforeach
                            </select>
                            <p class="field-hint">For the database of a WordPress or another custom app, or a second database of a Laravel app: it is then shown with that app, here and on the server. A label only — nothing is written to the app.</p>
                            @error('dbApp') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" wire:click="closeCreate" class="btn btn-secondary">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create database</button>
                </div>
            </form>
        </x-cipi::modal>
    @endif

    @if($linkName)
        <x-cipi::modal title="Link {{ $linkName }} to an app" close="closeLink" persistent subtitle="It is then shown as that app's database — here, in the apps list and in cipi db list. A label: the database keeps its user and password, and stays when the app is deleted.">
            <form wire:submit="saveLink">
                <div class="modal-body space-y-4">
                    @if(count($linkApps) > 0)
                        <div>
                            <label for="link-app">App</label>
                            <select id="link-app" wire:model="linkApp">
                                <option value="">Choose an app…</option>
                                @foreach($linkApps as $appName)
                                    <option value="{{ $appName }}">{{ $appName }}</option>
                                @endforeach
                            </select>
                            @error('linkApp') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    @else
                        <p class="text-muted text-sm">There is no app on this server to link it to.</p>
                    @endif
                </div>
                <div class="modal-footer">
                    @foreach($visible as $row)
                        @if($row['name'] === $linkName && (int) $row['server_id'] === $actionServerId && ($row['engine'] ?? '') === ($linkEngine ?? '') && $row['link'] === 'linked')
                            <button type="button" wire:click="unlink(@js($linkName), @js($linkEngine ?? ''), {{ $actionServerId }})" class="btn btn-ghost danger" style="margin-right:auto">Remove the link</button>
                        @endif
                    @endforeach
                    <button type="button" wire:click="closeLink" class="btn btn-secondary">Cancel</button>
                    <button type="submit" class="btn btn-primary" @disabled(count($linkApps) === 0)><x-cipi::icon name="link" /> Link</button>
                </div>
            </form>
        </x-cipi::modal>
    @endif

    @if($restoreName)
        <x-cipi::modal title="Restore {{ $restoreName }}" close="closeRestore" persistent>
            @if($restoreUpload)
                <div class="modal-tabs" role="tablist" aria-label="Where the dump is">
                    <button type="button" role="tab" aria-selected="{{ $restoreMode === 'file' ? 'true' : 'false' }}" wire:click="setRestoreMode('file')" class="modal-tab {{ $restoreMode === 'file' ? 'active' : '' }}">A file on the server</button>
                    <button type="button" role="tab" aria-selected="{{ $restoreMode === 'upload' ? 'true' : 'false' }}" wire:click="setRestoreMode('upload')" class="modal-tab {{ $restoreMode === 'upload' ? 'active' : '' }}"><x-cipi::icon name="upload" /> Upload a dump</button>
                </div>
            @endif

            @if($restoreMode === 'upload' && $restoreUpload)
                <div wire:key="restore-upload-{{ $actionServerId }}-{{ $restoreName }}"
                     x-data="cipiDumpUpload({
                         startUrl: @js(route('cipi-gui.db-uploads.start')),
                         chunkUrl: @js(route('cipi-gui.db-uploads.chunk', ['id' => '00000000-0000-0000-0000-000000000000'])).replace('00000000-0000-0000-0000-000000000000', '__ID__'),
                         cancelUrl: @js(route('cipi-gui.db-uploads.cancel', ['id' => '00000000-0000-0000-0000-000000000000'])).replace('00000000-0000-0000-0000-000000000000', '__ID__'),
                         server: {{ $actionServerId }},
                         maxSize: {{ (int) $restoreUpload['max_size'] }},
                         chunkSize: {{ max(1, min((int) $restoreUpload['chunk_size'], $uploadChunkBytes)) }},
                         csrf: @js(csrf_token()),
                     })">
                    <div class="modal-body space-y-4">
                        <x-cipi::alert type="warn">The dump replaces the current contents of <strong>{{ $restoreName }}</strong>. Take a backup first if you may need them.</x-cipi::alert>
                        <div>
                            <label for="restore-upload">Dump file on this computer</label>
                            <input id="restore-upload" type="file" accept=".sql,.gz,application/gzip,application/sql" x-on:change="pick($event)" x-bind:disabled="busy">
                            <p class="field-hint">A <code>.sql</code> or <code>.sql.gz</code> up to {{ \CipiGui\Http\Controllers\DbUploadController::humanBytes((int) $restoreUpload['max_size']) }}. It is sent in pieces, checked on the server, and deleted there when the restore ends. A larger one: copy it to the server and use its path.</p>
                            <p class="field-error" x-show="tooLarge" x-cloak>This file is <span x-text="file ? human(file.size) : ''"></span>: over the server's limit.</p>
                            <p class="field-error" x-show="wrongType" x-cloak>Only .sql and .sql.gz files can be restored.</p>
                            <p class="field-error" x-show="error !== ''" x-cloak x-text="error" role="alert"></p>
                            @error('restoreUpload') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div x-show="state === 'uploading' || state === 'restoring'" x-cloak>
                            <div class="upload-bar" role="progressbar" aria-label="Upload progress" aria-valuemin="0" aria-valuemax="100" x-bind:aria-valuenow="percent"><div class="upload-bar-fill" x-bind:style="'width:' + percent + '%'"></div></div>
                            <p class="text-xs text-muted mt-1.5 tabular-nums">
                                <span x-show="state === 'uploading'"><span x-text="human(sent)"></span> of <span x-text="file ? human(file.size) : ''"></span> · <span x-text="percent"></span>%</span>
                                <span x-show="state === 'restoring'">Uploaded — starting the restore…</span>
                            </p>
                        </div>
                        <div>
                            <label for="restore-confirm">Type <code>{{ $restoreName }}</code> to confirm</label>
                            <input id="restore-confirm" type="text" wire:model="restoreConfirmation" autocomplete="off" x-bind:disabled="busy">
                            @error('restoreConfirmation') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" x-show="state !== 'uploading'" wire:click="closeRestore" x-bind:disabled="state === 'restoring'">Cancel</button>
                        <button type="button" class="btn btn-secondary" x-show="state === 'uploading'" x-cloak x-on:click="cancel()">Stop the upload</button>
                        <button type="button" class="btn btn-danger-solid" x-on:click="if ($wire.restoreConfirmation === @js($restoreName)) { send() } else { error = 'Type the database name to confirm.' }" x-bind:disabled="!ready"><x-cipi::icon name="upload" /> Upload and restore</button>
                    </div>
                </div>
            @else
                <form wire:submit="restore">
                    <div class="modal-body space-y-4">
                        <x-cipi::alert type="warn">The dump replaces the current contents of <strong>{{ $restoreName }}</strong>. Take a backup first if you may need them.</x-cipi::alert>
                        <div>
                            <label for="restore-file">Dump file on the server</label>
                            <input id="restore-file" type="text" wire:model="restoreFile" class="font-mono" placeholder="/home/cipi/backups/{{ $restoreName }}_2026-10-07_0300.sql.gz">
                            <p class="field-hint">A <code>.sql.gz</code> created by Backup or <code>sudo cipi db backup</code>.</p>
                            @error('restoreFile') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="restore-confirm">Type <code>{{ $restoreName }}</code> to confirm</label>
                            <input id="restore-confirm" type="text" wire:model="restoreConfirmation" autocomplete="off">
                            @error('restoreConfirmation') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" wire:click="closeRestore" class="btn btn-secondary">Cancel</button>
                        <button type="submit" class="btn btn-danger-solid"><x-cipi::icon name="upload" /> Restore</button>
                    </div>
                </form>
            @endif
        </x-cipi::modal>
    @endif

    @include('cipi-gui::partials.job-overlay')
</div>
