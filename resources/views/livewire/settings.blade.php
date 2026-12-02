<div>
    <x-cipi::page-header title="Settings" subtitle="Your account and the security of this panel." />

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="lg:col-span-2 space-y-4">
            @if($isAdmin)
                <div class="card">
                    <div class="card-header"><div><h2 class="card-title flex items-center gap-2"><x-cipi::icon name="dashboard" /> Panel</h2><p class="card-subtitle">For everyone who signs in. Admins decide.</p></div></div>
                    <form wire:submit="savePanel" class="space-y-4">
                        <label class="check-card">
                            <input type="checkbox" wire:model="fleetView">
                            <span>
                                <span class="check-card-title">Fleet view</span>
                                <span class="check-card-text">Apps and databases of every connected server in one list, with a server column and filter; no server switcher in the header. Off: one server at a time, picked from the header, as in older versions.</span>
                            </span>
                        </label>
                        <div>
                            <label for="panel-server-nav">Server page, in fleet view</label>
                            <select id="panel-server-nav" wire:model="serverNav" @disabled(! $fleetView)>
                                <option value="sidebar">One entry per server in the sidebar</option>
                                <option value="picker">One “Server” entry, with a picker on the page</option>
                            </select>
                            <p class="field-hint">The sidebar list suits a handful of servers; the picker scales to many.</p>
                            @error('serverNav') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <span class="flex flex-col gap-1">
                                <a href="{{ route('cipi-gui.team') }}" class="text-link text-sm">Team: users, roles, invites and required 2FA →</a>
                                <a href="{{ route('cipi-gui.integrations') }}" class="text-link text-sm" data-settings-integrations>Integrations: Cloudflare, AWS, DigitalOcean, Resend… have a page of their own →</a>
                            </span>
                            <button type="submit" class="btn btn-primary">Save panel settings</button>
                        </div>
                    </form>
                </div>

                <div class="card">
                    <div class="card-header">
                        <div><h2 class="card-title flex items-center gap-2"><x-cipi::icon name="key" /> Single sign-on</h2><p class="card-subtitle">Sign in through the organisation's identity provider over OpenID Connect — Microsoft Entra ID, Google Workspace, Okta, Keycloak… The provider runs its own MFA, so the panel's 2FA step is not asked for after SSO.</p></div>
                        <span class="badge {{ $sso['enabled'] ? 'badge-green' : 'badge-neutral' }}">{{ $sso['enabled'] ? 'On' : 'Off' }}</span>
                    </div>
                    @if($sso['enabled'])
                        <dl class="kv">
                            <dt>Provider</dt><dd>{{ $sso['label'] }} <span class="text-muted">· {{ $sso['host'] }}</span></dd>
                            <dt>SSO only</dt><dd>{{ $sso['only'] ? 'Yes — password sign-in is off for everyone' : 'No — password sign-in stays available' }}</dd>
                            <dt>Auto-provisioned domains</dt><dd>@if($sso['domains']){{ implode(', ', $sso['domains']) }} <span class="text-muted">— the first sign-in creates a user with no access; grant it in Team</span>@else<span class="text-muted">None — only existing and invited accounts can sign in</span>@endif</dd>
                            <dt>Redirect URI</dt><dd><x-cipi::copyable :value="$sso['redirect']" class="font-mono text-xs" /> <span class="block text-xs text-muted">Register it at the identity provider.</span></dd>
                        </dl>
                    @else
                        <p class="text-sm text-soft">Off — everyone signs in with email and password.</p>
                    @endif
                    <p class="field-hint mt-4">Set up on the server that hosts the panel, where its <code>.env</code> is written: <code>sudo cipi gui sso set --issuer=… --client-id=… --client-secret=…</code>, then <code>sudo cipi gui sso status</code>, <code>sudo cipi gui sso only on|off</code>, <code>sudo cipi gui sso disable</code>.</p>
                </div>

            @endif

            <div class="card">
                <div class="card-header"><div><h2 class="card-title">Profile</h2><p class="card-subtitle">Used to sign in and shown in the header.</p></div><span class="badge {{ $role === 'admin' ? 'badge-accent' : 'badge-neutral' }}">{{ $role === 'admin' ? 'Admin' : 'User' }}</span></div>
                <form wire:submit="saveProfile" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="profile-name">Name</label>
                            <input id="profile-name" type="text" wire:model="name" autocomplete="name">
                            @error('name') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="profile-email">Email</label>
                            <input id="profile-email" type="email" wire:model="email" autocomplete="email">
                            @error('email') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div x-data>
                        <label for="profile-timezone">Time zone</label>
                        <div class="flex flex-col sm:flex-row gap-2">
                            <select id="profile-timezone" wire:model="timezone" x-ref="tz" class="flex-1 min-w-0">
                                @foreach($this->zones() as $region => $zones)
                                    <optgroup label="{{ $region }}">
                                        @foreach($zones as $zone)
                                            <option value="{{ $zone }}">{{ $zone }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            {{-- The browser knows where you are; the choice is still yours, and saved with the profile. --}}
                            <button type="button" class="btn btn-secondary whitespace-nowrap"
                                    x-on:click="const tz = Intl.DateTimeFormat().resolvedOptions().timeZone; const sel = $refs.tz;
                                                if ([...sel.options].some((o) => o.value === tz)) { sel.value = tz; sel.dispatchEvent(new Event('input', { bubbles: true })); sel.dispatchEvent(new Event('change', { bubbles: true })); }
                                                else { $dispatch('notify', { type: 'error', message: 'This browser reports ' + tz + ', which is not in the list.' }); }">
                                Use my browser's
                            </button>
                        </div>
                        <p class="field-hint mt-1">Every time the panel shows — deploys, the audit, alerts — is in this zone. Accounts start on UTC.</p>
                        @error('timezone') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex justify-end"><button type="submit" class="btn btn-primary">Save profile</button></div>
                </form>
            </div>

            <div class="card">
                <div class="card-header"><div><h2 class="card-title">Password</h2><p class="card-subtitle">At least 12 characters with upper and lower case, a number and a symbol. Other sessions are signed out.</p></div></div>
                <form wire:submit="changePassword" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="pw-current">Current password</label>
                            <input id="pw-current" type="password" wire:model="currentPassword" autocomplete="current-password">
                            @error('currentPassword') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="pw-new">New password</label>
                            <input id="pw-new" type="password" wire:model="newPassword" autocomplete="new-password">
                            @error('newPassword') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="pw-confirm">Confirm</label>
                            <input id="pw-confirm" type="password" wire:model="newPasswordConfirmation" autocomplete="new-password">
                            @error('newPasswordConfirmation') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="flex justify-end"><button type="submit" class="btn btn-primary">Change password</button></div>
                </form>
            </div>

            <div class="card">
                <div class="card-header">
                    <div><h2 class="card-title flex items-center gap-2"><x-cipi::icon name="shield" /> Two-factor authentication</h2><p class="card-subtitle">A 6-digit code from an authenticator app (1Password, Aegis, Google Authenticator…) on every sign-in.</p></div>
                    <span class="flex items-center gap-1">
                        @if($twoFactorRequired)<span class="badge badge-accent" title="An admin requires it for every account">Required</span>@endif
                        <span class="badge {{ $twoFactorEnabled ? 'badge-green' : 'badge-amber' }}">{{ $twoFactorEnabled ? 'On' : 'Off' }}</span>
                    </span>
                </div>

                @if($setupSecret)
                    @if($twoFactorEnabled)
                        <x-cipi::alert type="info" class="mb-4">Moving 2FA to a new device: the current one keeps working until a code from the new one checks out.</x-cipi::alert>
                    @endif
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
                        <div>
                            @if($qrCodeSvg)<div class="qr-box">{!! $qrCodeSvg !!}</div>@endif
                            <div class="mt-3"><x-cipi::secret label="Setup key" :value="$setupSecret" /></div>
                        </div>
                        <form wire:submit="confirmTwoFactor" class="space-y-4">
                            <ol class="space-y-2 text-sm text-soft" style="list-style: decimal; padding-left: 1.1rem;">
                                <li>Scan the QR code with your authenticator app, or type the setup key.</li>
                                <li>Enter the 6-digit code it shows.</li>
                            </ol>
                            <div>
                                <label for="tfa-code">Verification code</label>
                                <input id="tfa-code" type="text" wire:model="verificationCode" maxlength="6" inputmode="numeric" autocomplete="one-time-code" placeholder="000000" class="otp-input" autofocus>
                                @error('verificationCode') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="btn-group">
                                <button type="submit" class="btn btn-primary">{{ $twoFactorEnabled ? 'Use the new device' : 'Turn on 2FA' }}</button>
                                <button type="button" wire:click="cancelSetup" class="btn btn-secondary">Cancel</button>
                            </div>
                        </form>
                    </div>
                @elseif($twoFactorEnabled)
                    @if($twoFactorRequired)
                        <x-cipi::alert type="info" class="mb-4" data-2fa-required>An admin requires two-factor authentication for every account on this panel: it stays on. A new phone? Move it there.</x-cipi::alert>
                        <button type="button" wire:click="startTwoFactorSetup" class="btn btn-secondary"><x-cipi::icon name="shield" /> Move to a new device</button>
                    @else
                        <form wire:submit="disableTwoFactor" class="flex flex-wrap items-start gap-3">
                            <div class="flex-1" style="min-width: 14rem;">
                                <label for="tfa-pass">Confirm with your password to turn it off</label>
                                <input id="tfa-pass" type="password" wire:model="disablePassword" autocomplete="current-password">
                                @error('disablePassword') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <button type="submit" class="btn btn-danger field-action">Disable 2FA</button>
                        </form>
                        <p class="field-hint mt-3"><button type="button" wire:click="startTwoFactorSetup" class="text-link">Move it to a new device</button> · Locked out? On the server: <code>sudo cipi gui reset-user</code>.</p>
                    @endif
                    @if($twoFactorRequired)
                        <p class="field-hint mt-3">Locked out? An admin resets it from Team, or on the server: <code>sudo cipi gui reset-user</code>.</p>
                    @endif
                @else
                    @if($twoFactorRequired)
                        <x-cipi::alert type="info" class="mb-4">An admin requires two-factor authentication for every account. You signed in through single sign-on, whose MFA counts; set it up here to sign in with your password too.</x-cipi::alert>
                    @else
                        <x-cipi::alert type="warn" class="mb-4">This panel can deploy and delete apps on every connected server. Protect it with a second factor.</x-cipi::alert>
                    @endif
                    <button wire:click="startTwoFactorSetup" class="btn btn-primary"><x-cipi::icon name="shield" /> Set up 2FA</button>
                @endif
            </div>

            @livewire('cipi-gui.passkey-list')

        </div>

        <div class="space-y-4">
            <div class="card">
                <div class="card-header"><h2 class="card-title">About</h2></div>
                <dl class="kv">
                    @foreach($versions as $label => $version)
                        <dt>{{ $label }}</dt><dd class="font-mono text-xs">{{ $version }}</dd>
                    @endforeach
                </dl>
                <p class="field-hint mt-4">Each server shows the Cipi and API versions it runs at the top of its own page.</p>
                <p class="field-hint mt-1">Update with <code>sudo cipi gui update</code> on the server that hosts the panel.</p>
            </div>
            <div class="card">
                <div class="card-header"><h2 class="card-title">Resources</h2></div>
                <ul class="space-y-2 text-sm">
                    <li><a href="https://cipi.sh/docs/gui" target="_blank" rel="noopener" class="text-link">Panel documentation</a></li>
                    <li><a href="https://cipi.sh/docs/advanced#cipi-api" target="_blank" rel="noopener" class="text-link">REST API &amp; tokens</a></li>
                    <li><a href="https://github.com/cipi-sh/gui" target="_blank" rel="noopener" class="text-link">cipi-sh/gui on GitHub</a></li>
                    <li><a href="https://cipi.sh/whats-new" target="_blank" rel="noopener" class="text-link">What's new in Cipi</a></li>
                </ul>
            </div>
        </div>
    </div>
</div>
