{{-- Server → Databases → Uninstall…: a database server replaced by the other one on port 3306,
     or taken off the machine. The server says what it would do first — its databases, the apps
     that still read it, the default engine afterwards — and nothing is sent before a choice. --}}
@if($uninstallEngine !== null)
    @php
        $uLabel = $this->uninstallLabel();
        $uPlan = $uninstallPlan ?? [];
        $uDatabases = $this->uninstallNames('databases');
        $uLocal = $this->uninstallNames('apps_local');
        $uElsewhere = $this->uninstallNames('apps_elsewhere');
        $uSwitch = $this->uninstallSwitchLabel();
        $uCanSwitch = $this->uninstallCanSwitch();
        $uAnswers = $this->uninstallAnswers();
    @endphp
    <x-cipi::modal :title="'Uninstall '.$uLabel" close="closeUninstall" size="lg" persistent data-engine-uninstall-dialog :subtitle="'On '.($server?->name ?? 'this server').' — replace it, or take the database server off the machine.'">
        @if($uninstallPlan === null)
            <div class="modal-body">
                <x-cipi::alert type="warn" data-uninstall-unavailable><span class="text-sm">{{ $uninstallPlanError ?? 'The server did not say what uninstalling it would do.' }}</span></x-cipi::alert>
            </div>
            <div class="modal-footer">
                <button type="button" wire:click="closeUninstall" class="btn btn-secondary">Close</button>
            </div>
        @else
            <form wire:submit="uninstallEngineNow" data-engine-uninstall-plan="{{ $uninstallEngine }}">
                <div class="modal-body space-y-4">
                    @unless($uAnswers)
                        <x-cipi::alert type="warn" data-uninstall-silent :title="$uLabel.' does not answer'">
                            <span class="text-sm">Its databases cannot be listed or dumped. Start it from Server → Services to keep a last dump — or remove it without one.</span>
                        </x-cipi::alert>
                    @endunless

                    <div class="space-y-2">
                        @if($uSwitch !== null)
                            <label class="check-card" data-uninstall-switch="{{ $uCanSwitch ? 'possible' : 'not-possible' }}" @unless($uCanSwitch) style="opacity:.65;cursor:not-allowed" @endunless>
                                <input type="radio" wire:model.live="uninstallAction" value="switch" @disabled(! $uCanSwitch)>
                                <span>
                                    <span class="check-card-title">Replace it with {{ $uSwitch }}</span>
                                    <span class="check-card-text">
                                        @if($uCanSwitch)
                                            {{ $uSwitch }} takes its place on the same port. Nothing is converted: there are no databases to convert.
                                        @else
                                            Not on this server: {{ $uSwitch }} takes its place only where the port has no databases and no apps, because the data is not converted.
                                            @if($uDatabases !== [] || $uLocal !== [])
                                                Here it has {{ count($uDatabases) }} {{ \Illuminate\Support\Str::plural('database', count($uDatabases)) }}{{ $uLocal !== [] ? ' and '.count($uLocal).' '.\Illuminate\Support\Str::plural('app', count($uLocal)).' reading it' : '' }}.
                                            @endif
                                        @endif
                                    </span>
                                </span>
                            </label>
                        @endif
                        <label class="check-card" data-uninstall-remove>
                            <input type="radio" wire:model.live="uninstallAction" value="remove">
                            <span>
                                <span class="check-card-title">Remove it from this server</span>
                                <span class="check-card-text">For a server whose apps read their database elsewhere — Amazon RDS, another host. {{ $this->uninstallAfter() }}</span>
                            </span>
                        </label>
                        @error('uninstallAction') <p class="field-error">{{ $message }}</p> @enderror
                    </div>

                    @if($uninstallAction === 'remove')
                        <div class="space-y-4" data-uninstall-remove-details>
                            <div>
                                <p class="label">Databases</p>
                                @if(! $uAnswers)
                                    <p class="text-sm text-muted">Not known: {{ $uLabel }} does not answer.</p>
                                @elseif($uDatabases === [])
                                    <p class="text-sm text-muted">None.</p>
                                @else
                                    <p class="text-sm" data-uninstall-databases>
                                        @foreach($uDatabases as $name)<span class="badge badge-neutral badge-mono">{{ $name }}</span> @endforeach
                                    </p>
                                @endif
                                <p class="field-hint">
                                    A last dump of each is kept on the server, under <code>/var/backups/cipi-db-uninstall</code>, and the data directory is moved aside, not deleted. The command-line clients stay installed. The job says where both are.
                                </p>
                                <label class="check text-sm mt-2">
                                    <input type="checkbox" wire:model.live="uninstallNoDump"> No last dump
                                </label>
                                @error('uninstallNoDump') <p class="field-error">{{ $message }}</p> @enderror
                                @if($uninstallNoDump)
                                    <p class="field-hint">Nothing is dumped: what is left of the databases is the data directory, moved aside.</p>
                                @endif
                            </div>

                            @if($uLocal !== [])
                                <x-cipi::alert type="danger" data-uninstall-apps-local :title="count($uLocal) === 1 ? 'One app still reads this server' : count($uLocal).' apps still read this server'">
                                    <p class="text-sm">
                                        @foreach($uLocal as $name)<strong class="text-strong">{{ $name }}</strong>@if(! $loop->last), @endif @endforeach
                                        — {{ count($uLocal) === 1 ? 'its' : 'their' }} <code>.env</code> points at the database on this machine, and {{ count($uLocal) === 1 ? 'it stops' : 'they stop' }} working when it is removed. Move {{ count($uLocal) === 1 ? 'its' : 'their' }} database first, or remove it all the same.
                                    </p>
                                    <label class="check text-sm mt-2">
                                        <input type="checkbox" wire:model.live="uninstallForce"> Remove it although {{ count($uLocal) === 1 ? 'this app still reads' : 'these apps still read' }} it
                                    </label>
                                    @error('uninstallForce') <p class="field-error">{{ $message }}</p> @enderror
                                </x-cipi::alert>
                            @elseif($this->uninstallNeedsForce())
                                <x-cipi::alert type="danger" data-uninstall-apps-local title="Apps still read this server">
                                    <label class="check text-sm">
                                        <input type="checkbox" wire:model.live="uninstallForce"> Remove it although apps still read it
                                    </label>
                                    @error('uninstallForce') <p class="field-error">{{ $message }}</p> @enderror
                                </x-cipi::alert>
                            @endif
                            @if($uElsewhere !== [])
                                <p class="text-xs text-muted" data-uninstall-apps-elsewhere>Not touched — they read their database elsewhere, or have none: {{ implode(', ', $uElsewhere) }}.</p>
                            @endif

                            <div>
                                <label for="uninstall-confirm">Type <code>{{ $uninstallEngine }}</code> to confirm</label>
                                <input id="uninstall-confirm" type="text" wire:model="uninstallConfirmation" class="font-mono" autocomplete="off" autocapitalize="none" spellcheck="false">
                                @error('uninstallConfirmation') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" wire:click="closeUninstall" class="btn btn-secondary">Cancel</button>
                    @if($uninstallAction === 'switch')
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="uninstallEngineNow">Replace with {{ $uSwitch }}</button>
                    @elseif($uninstallAction === 'remove')
                        <button type="submit" class="btn btn-danger-solid" wire:loading.attr="disabled" wire:target="uninstallEngineNow"><x-cipi::icon name="trash" /> Remove {{ $uLabel }}</button>
                    @else
                        <button type="submit" class="btn btn-primary" disabled>Choose one</button>
                    @endif
                </div>
            </form>
        @endif
    </x-cipi::modal>
@endif
