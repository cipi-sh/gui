{{--
    The PHP settings (php.ini) of the server, or of one app: memory and upload limits, timeouts,
    error display, sessions, OPcache. The server gives the settings that can be written; the form
    sends back the ones that changed, as one job — PHP-FPM restarts once.

    $phpIniAppName  the app's name, or null for the server's settings
    $phpIniWrite    whether the person may change them
--}}
@php
    $iniApp = $phpIniAppName ?? null;
    $iniWrite = (bool) ($phpIniWrite ?? false);
    $iniGroups = $phpIni !== null ? $this->phpIniGroups() : ['common' => [], 'more' => []];
    $iniOwn = collect((array) ($phpIni['settings'] ?? []))->where('set', true)->count();
    $iniMoreOwn = collect($iniGroups['more'])->where('set', true)->count();
    $iniFpm = (bool) ($phpIni['fpm'] ?? true);
    $iniVersions = array_values(array_filter((array) ($phpIni['versions'] ?? []), 'is_string'));
    $iniSources = [
        'app' => ['This app', 'badge-accent'],
        'limit' => ['App limits', 'badge-gray'],
        'server' => [$iniApp === null ? 'Set here' : 'Server', $iniApp === null ? 'badge-accent' : 'badge-gray'],
        'cipi' => ['Cipi', 'badge-gray'],
        'default' => ['PHP default', 'badge-gray'],
        'unset' => ['—', 'badge-gray'],
    ];
@endphp
<div class="card card-flush" data-php-ini="{{ $iniApp === null ? 'server' : 'app' }}">
    <div class="card-header p-5 mb-0">
        <div>
            <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="settings" /> PHP settings</h2>
            @if($iniApp === null)
                <p class="card-subtitle">The php.ini values of this server: upload and memory limits, timeouts, errors, OPcache. For every PHP installed, web requests and the command line alike. An app with a value of its own keeps it.</p>
            @else
                <p class="card-subtitle">The php.ini values of this app: upload and memory limits, timeouts, errors. It follows the server's unless it has one of its own here, for its web requests. Queue workers, artisan and cron run on PHP's command line, with the server's.</p>
            @endif
        </div>
        @if($phpIni !== null)
            <span class="badge {{ $iniOwn > 0 ? 'badge-accent' : 'badge-gray' }}" data-php-ini-own>{{ $iniOwn > 0 ? $iniOwn.($iniApp === null ? ' set here' : ' of its own') : ($iniApp === null ? 'PHP defaults' : 'Follows the server') }}</span>
        @endif
    </div>

    @if($phpIniError !== null)
        <p class="text-sm text-muted p-5 pt-0" data-php-ini-error>{{ $phpIniError }}</p>
    @elseif($phpIni === null)
        <div class="p-5 pt-0"><div class="skeleton h-20 w-full"></div></div>
    @else
        @if($iniApp !== null && ! $iniFpm)
            <div class="p-5 pt-0">
                <x-cipi::alert type="info" data-php-ini-no-fpm>This app is not served by PHP-FPM (Octane, or not PHP): a value written here goes in a pool that does not answer its requests. Set it for the server instead.</x-cipi::alert>
            </div>
        @endif
        <form wire:submit="savePhpIni">
            @foreach(['common' => null, 'more' => 'All the other settings'] as $iniGroup => $iniGroupTitle)
                @continue($iniGroups[$iniGroup] === [])
                @if($iniGroupTitle !== null)
                    <details class="php-ini-more" @if($iniMoreOwn > 0 || $errors->has('phpIniForm')) open @endif data-php-ini-more>
                        <summary class="p-5 text-sm font-semibold text-strong">{{ $iniGroupTitle }} <span class="text-muted font-normal">— errors, sessions, OPcache{{ $iniMoreOwn > 0 ? ' · '.$iniMoreOwn.($iniApp === null ? ' set here' : ' of its own') : '' }}</span></summary>
                @endif
                <div class="table-scroll">
                    <table class="table-stack">
                        <thead>
                            <tr>
                                <th>Setting</th>
                                <th>Value</th>
                                <th>Set by</th>
                                @if($iniApp !== null)<th class="at-md">Server</th>@endif
                                @if($iniWrite)<th class="text-right"></th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($iniGroups[$iniGroup] as $setting)
                                @php
                                    $iniKey = $setting['key'];
                                    $iniField = \CipiGui\Livewire\Concerns\ManagesPhpIni::phpIniField($iniKey);
                                    $iniType = (string) ($setting['type'] ?? '');
                                    $iniValue = (string) ($setting['value'] ?? '');
                                    [$iniSourceLabel, $iniSourceBadge] = $iniSources[$setting['source'] ?? 'unset'] ?? $iniSources['unset'];
                                @endphp
                                <tr wire:key="php-ini-{{ $iniField }}" data-php-ini-row="{{ $iniKey }}">
                                    <td>
                                        <label for="ini-{{ $iniField }}" class="font-mono text-sm text-strong">{{ $iniKey }}</label>
                                        <p class="text-xs text-muted">{{ $setting['description'] ?? '' }}</p>
                                    </td>
                                    <td data-label="Value">
                                        @if(! $iniWrite)
                                            <span class="font-mono text-sm">{{ $iniValue !== '' ? $iniValue : '—' }}</span>
                                        @elseif($iniType === 'flag')
                                            <select id="ini-{{ $iniField }}" wire:model="phpIniForm.{{ $iniField }}" class="w-32">
                                                @if(! in_array($iniValue, ['On', 'Off'], true))<option value="{{ $iniValue }}">{{ $iniValue !== '' ? $iniValue : '—' }}</option>@endif
                                                <option value="On">On</option>
                                                <option value="Off">Off</option>
                                            </select>
                                        @else
                                            <input id="ini-{{ $iniField }}" type="text" wire:model="phpIniForm.{{ $iniField }}" class="font-mono w-40" spellcheck="false" autocapitalize="off" autocomplete="off"
                                                   placeholder="{{ match($iniType) { 'size' => '64M', 'int' => '300', 'tz' => 'Europe/Rome', default => '' } }}" maxlength="64">
                                        @endif
                                    </td>
                                    <td data-label="Set by"><span class="badge {{ $iniSourceBadge }}" data-php-ini-source="{{ $setting['source'] ?? 'unset' }}">{{ $iniSourceLabel }}</span></td>
                                    @if($iniApp !== null)
                                        <td class="at-md font-mono text-sm text-muted" data-label="Server">{{ ($setting['server_value'] ?? '') !== '' ? $setting['server_value'] : '—' }}</td>
                                    @endif
                                    @if($iniWrite)
                                        <td class="text-right">
                                            @if(! empty($setting['set']))
                                                <button type="button" wire:click="unsetPhpIni(@js($iniKey))" class="btn btn-ghost btn-xs" data-php-ini-unset="{{ $iniKey }}"
                                                        data-confirm="{{ $iniApp === null ? "Take {$iniKey} back for this server? It follows PHP's own default again. Every PHP-FPM restarts: the apps are interrupted for a moment." : "Take {$iniKey} back for {$iniApp}? It follows the server's value again. PHP-FPM restarts: every app on its PHP version is interrupted for a moment." }}">Reset</button>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($iniGroupTitle !== null)
                    </details>
                @endif
            @endforeach

            <div class="p-5">
                @error('phpIniForm') <p class="field-error mb-3" data-php-ini-invalid>{{ $message }}</p> @enderror
                @if($iniWrite)
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="submit" class="btn btn-primary btn-sm" wire:loading.attr="disabled" wire:target="savePhpIni" data-php-ini-save
                                data-confirm="{{ $iniApp === null ? 'Save these PHP settings for the server? Every PHP-FPM restarts: the apps are interrupted for a moment.' : "Save these PHP settings for {$iniApp}? PHP-FPM restarts: every app on its PHP version is interrupted for a moment." }}"><x-cipi::icon name="check" /> Save changes</button>
                        <span class="text-xs text-muted">Only what you changed is sent. An upload size raises <code>post_max_size</code> and <code>memory_limit</code> with it when they would cap it.</span>
                    </div>
                @else
                    <p class="field-hint">{{ $iniApp === null ? 'Changing them needs Manage access to this server.' : 'Changing them needs the Edit ability on this app.' }}</p>
                @endif
                <p class="field-hint mt-3">
                    @if($iniApp === null)
                        @if(count($iniVersions) > 1)Written for PHP {{ implode(', ', $iniVersions) }}. @endif
                        Uploads are also capped by nginx (256M unless an app says otherwise).
                        What is not here — <code>open_basedir</code>, <code>disable_functions</code>, extensions — is managed by Cipi and cannot be set.
                    @else
                        PHP {{ $phpIni['php'] ?? '' }}. Memory comes from the app's limits unless it is set here. Uploads are also capped by nginx (256M unless this app says otherwise).
                    @endif
                </p>
            </div>
        </form>
    @endif
</div>
