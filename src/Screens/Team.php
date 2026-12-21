<?php

namespace CipiGui\Screens;

use CipiGui\Models\CipiAppGrant;
use CipiGui\Models\CipiInvite;
use CipiGui\Models\CipiServer;
use CipiGui\Models\CipiServerGrant;
use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\TwoFactorService;
use CipiGui\Support\Panel;
use CipiGui\Support\PublicId;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use CipiGui\Screens\Attributes\Locked;
use CipiGui\Screens\Attributes\Title;

/**
 * Team (admins): who can sign in, what each user may do, and invite links.
 *
 * An admin sees and does everything. A user has a level on whole servers (view
 * or manage) and abilities on single apps, chosen here. An invite is a copyable
 * link that creates one account with a role and its grants — no email is sent.
 *
 * Two-factor authentication (4.6.0): an admin can require it for every account
 * — whoever has none is taken to its setup before anything else, at sign-in
 * and at the next page of a session already open — and reset another account's
 * 2FA (a lost phone). Sign-ins through SSO are left to the identity provider.
 */
#[Title('Team')]
class Team extends Screen
{
    public const INVITE_DAYS = 7;

    // ── access editor (invite and edit share it) ──
    public string $editorRole = Access::USER;

    // The editor names a server by its UUID (5.2.0), as the page does: byId() turns it back into
    // the number grants are kept by, only where they are saved.

    /** @var array<string, string> server UUID => '' | view | manage */
    public array $serverLevels = [];

    /** @var array<string, array<string, list<string>>> server UUID => app => abilities */
    public array $appGrants = [];

    // What the servers answered, and what this screen decided: shown by the page, never written by it.
    /** @var array<string, list<array{app: string, domain: string}>> server UUID => its apps */
    #[Locked]
    public array $serverApps = [];

    /** @var array<string, string> server UUID => why its apps could not be read */
    #[Locked]
    public array $serverAppErrors = [];

    #[Locked]
    public bool $appsLoaded = false;

    // ── invite ──
    public bool $showInvite = false;

    public string $inviteLabel = '';

    /** The link of one invite — the one just made, or one asked for by its row. It holds the invite's token: in the page only while shown. */
    #[Locked]
    public ?string $inviteLink = null;

    /** The invite whose link is shown from the list (its label), when it is not the one just made. */
    #[Locked]
    public ?string $shownInvite = null;

    // ── edit a user ──
    #[Locked]
    public ?int $editingUserId = null;

    #[Locked]
    public string $editingName = '';

    #[Locked]
    public ?int $deleteUserId = null;

    #[Locked]
    public ?int $resetTwoFactorUserId = null;

    /**
     * Every request, not only the first: the route's admin middleware covers
     * the page load, and an account that stopped being an admin could go on
     * acting from a page it still had open (4.2.0).
     */
    public function boot(): void
    {
        abort_unless(Access::isAdmin(Auth::user()), 403, 'Only admins can open this page.');
    }

    public function mount(): void
    {
        abort_unless(Access::isAdmin(Auth::user()), 403);
    }

    // ── invites ──────────────────────────────────────────────────────

    public function openInvite(): void
    {
        $this->resetEditor();
        $this->inviteLabel = '';
        $this->inviteLink = null;
        $this->shownInvite = null;
        $this->showInvite = true;
        $this->loadServerApps();
    }

    public function closeInvite(): void
    {
        $this->showInvite = false;
        $this->inviteLink = null;
    }

    public function createInvite(): void
    {
        $this->validate([
            'inviteLabel' => ['nullable', 'string', 'max:80'],
            'editorRole' => ['required', 'in:admin,user'],
        ]);

        [$servers, $apps] = $this->editorRole === Access::ADMIN ? [[], []] : Access::normalizeGrants($this->byId($this->serverLevels), $this->byId($this->appGrants));

        $invite = CipiInvite::create([
            'token' => Str::random(48),
            'label' => trim($this->inviteLabel) !== '' ? trim($this->inviteLabel) : null,
            'role' => $this->editorRole,
            'server_grants' => $servers,
            'app_grants' => $apps,
            'created_by' => Auth::id(),
            'expires_at' => now()->addDays(self::INVITE_DAYS),
        ]);

        $this->inviteLink = route('cipi-gui.invite', ['token' => $invite->token]);
        $this->dispatch('notify', type: 'success', message: 'Invite link created. Copy it and send it yourself.');
    }

    /** The link of a pending invite, asked for from its row: the list itself carries no token. */
    public function showInviteLink(int $id): void
    {
        $invite = CipiInvite::query()->pending()->whereKey($id)->first();
        if (! $invite) {
            $this->dispatch('notify', type: 'error', message: 'That invite is not open any more.');

            return;
        }
        $this->shownInvite = (string) ($invite->label ?: 'Invite #'.$invite->id);
        $this->inviteLink = route('cipi-gui.invite', ['token' => $invite->token]);
    }

    public function closeInviteLink(): void
    {
        $this->shownInvite = null;
        $this->inviteLink = null;
    }

    public function revokeInvite(int $id): void
    {
        CipiInvite::query()->whereKey($id)->whereNull('accepted_at')->delete();
        $this->dispatch('notify', type: 'info', message: 'Invite revoked.');
    }

    // ── two-factor authentication ────────────────────────────────────

    /**
     * Require 2FA for every account, or stop requiring it. Turning it on needs
     * the admin's own session to pass it — 2FA on, or signed in through SSO —
     * or the next page would take them to the setup as well.
     */
    public function setTwoFactorRequired(bool $required): void
    {
        $this->resetErrorBag('twoFactor');

        if ($required && TwoFactorService::setupRequiredIfEnforced(Auth::user(), session()->driver())) {
            $this->addError('twoFactor', 'Turn on two-factor authentication for your own account first (Settings): requiring it would take you to its setup too.');
            $this->dispatch('notify', type: 'error', message: 'Turn on your own 2FA first, in Settings.');

            return;
        }

        Panel::set(Panel::ENFORCE_2FA, $required ? '1' : '0');

        if (! $required) {
            $this->dispatch('notify', type: 'info', message: 'Two-factor authentication is optional again. Accounts that have it keep it.');

            return;
        }

        $pending = $this->userModel()::query()->get()->filter(fn ($u) => ! TwoFactorService::hasSecondFactor($u))->count();
        $this->dispatch('notify', type: 'success', message: $pending === 0
            ? 'Two-factor authentication is required. Every account already has it.'
            : 'Two-factor authentication is required. '.$pending.' '.Str::plural('account', $pending).' without it '.($pending === 1 ? 'sets' : 'set').' it up at the next page.');
    }

    /** @param  int|string  $userId  the account's UUID (5.2.0), or its number from an older page */
    public function confirmResetTwoFactor(int|string $userId): void
    {
        $userId = PublicId::userId($userId) ?? 0;
        if ($userId === 0) {
            return;
        }
        if ($userId === (int) Auth::id()) {
            $this->dispatch('notify', type: 'error', message: 'Your own 2FA is in Settings.');

            return;
        }

        $this->resetTwoFactorUserId = $userId;
    }

    public function cancelResetTwoFactor(): void
    {
        $this->resetTwoFactorUserId = null;
    }

    /** A lost phone: the account's 2FA is removed; where it is required, it is set up again at the next sign-in. */
    public function resetTwoFactor(TwoFactorService $twoFactor): void
    {
        $id = $this->resetTwoFactorUserId;
        $this->resetTwoFactorUserId = null;

        if (! $id || $id === (int) Auth::id()) {
            return;
        }

        $user = $this->userModel()::query()->find($id);
        if (! $user) {
            return;
        }

        $twoFactor->disable($user);
        // A lost phone takes its passkeys with it: they go too (4.8.0).
        try {
            \CipiGui\Models\CipiPasskey::query()->where('user_id', $user->getKey())->delete();
        } catch (\Throwable) {
            // Before the migration: no passkeys to remove.
        }
        $name = (string) ($user->name ?: $user->email);

        $this->dispatch('notify', type: 'success', message: Panel::enforceTwoFactor()
            ? "2FA of {$name} reset: they set it up again before anything else."
            : "2FA of {$name} turned off: they can set it up again in Settings.");
    }

    // ── users ────────────────────────────────────────────────────────

    /** @param  int|string  $userId  the account's UUID (5.2.0), or its number from an older page */
    public function openEdit(int|string $userId): void
    {
        $userId = PublicId::userId($userId) ?? 0;
        $user = $userId === 0 ? null : $this->userModel()::query()->find($userId);
        if (! $user) {
            return;
        }

        $this->resetEditor();
        $this->editingUserId = $userId;
        $this->editingName = (string) ($user->name ?? $user->email);
        $this->editorRole = Access::role($user);

        $grants = Access::grantsFor($user);
        foreach ($grants['servers'] as $serverId => $level) {
            if (($key = PublicId::server((int) $serverId)) !== null) {
                $this->serverLevels[$key] = $level;
            }
        }
        foreach ($grants['apps'] as $serverId => $apps) {
            if (($key = PublicId::server((int) $serverId)) === null) {
                continue;
            }
            foreach ($apps as $app => $abilities) {
                $this->appGrants[$key][$app] = $abilities;
            }
        }

        $this->loadServerApps();
    }

    public function closeEdit(): void
    {
        $this->editingUserId = null;
    }

    public function saveAccess(): void
    {
        $user = $this->editingUserId ? $this->userModel()::query()->find($this->editingUserId) : null;
        if (! $user) {
            return;
        }

        $this->validate(['editorRole' => ['required', 'in:admin,user']]);

        $self = (int) $user->getKey() === (int) Auth::id();
        if ($self && $this->editorRole !== Access::ADMIN) {
            $this->addError('editorRole', 'You cannot take the admin role away from yourself.');

            return;
        }

        if (Schema::hasColumn($user->getTable(), 'role')) {
            $user->forceFill(['role' => $this->editorRole])->save();
        }

        if ($this->editorRole === Access::USER) {
            Access::replaceGrants((int) $user->getKey(), $this->byId($this->serverLevels), $this->byId($this->appGrants));
        }

        Access::flush();
        $this->editingUserId = null;
        $this->dispatch('notify', type: 'success', message: "Access of {$this->editingName} saved.");
    }

    /** @param  int|string  $userId  the account's UUID (5.2.0), or its number from an older page */
    public function confirmDelete(int|string $userId): void
    {
        $userId = PublicId::userId($userId) ?? 0;
        if ($userId === 0) {
            return;
        }
        if ($userId === (int) Auth::id()) {
            $this->dispatch('notify', type: 'error', message: 'You cannot remove your own account.');

            return;
        }

        $this->deleteUserId = $userId;
    }

    public function cancelDelete(): void
    {
        $this->deleteUserId = null;
    }

    public function deleteUser(): void
    {
        $id = $this->deleteUserId;
        $this->deleteUserId = null;

        if (! $id || $id === (int) Auth::id()) {
            return;
        }

        $user = $this->userModel()::query()->find($id);
        if (! $user) {
            return;
        }

        CipiServerGrant::query()->where('user_id', $id)->delete();
        CipiAppGrant::query()->where('user_id', $id)->delete();
        $name = (string) ($user->name ?? $user->email);
        $user->delete();
        Access::flush();

        $this->dispatch('notify', type: 'success', message: "{$name} removed.");
    }

    // ── editor ───────────────────────────────────────────────────────

    protected function resetEditor(): void
    {
        $this->resetErrorBag();
        $this->editorRole = Access::USER;
        $this->serverLevels = [];
        $this->appGrants = [];
        foreach (CipiServer::query()->where('is_active', true)->get() as $server) {
            $this->serverLevels[$server->publicId()] = '';
        }
    }

    /**
     * What the editor holds, keyed by the servers' numbers again: what grants and invites
     * are kept by. A key that is neither a server's UUID nor its number is left out —
     * never cast: (int) of a UUID could be another server's number.
     *
     * @param  array<string|int, mixed>  $byUuid
     * @return array<int, mixed>
     */
    protected function byId(array $byUuid): array
    {
        $out = [];
        foreach ($byUuid as $key => $value) {
            if (($id = PublicId::serverId((string) $key)) !== null) {
                $out[$id] = $value;
            }
        }

        return $out;
    }

    /** The apps of every server, for the per-app checkboxes. One request per server, concurrently. */
    public function loadServerApps(): void
    {
        $servers = CipiServer::query()->where('is_active', true)->orderBy('name')->get();
        $this->serverApps = [];
        $this->serverAppErrors = [];

        foreach (CipiApiClient::appsForMany($servers) as $id => $result) {
            $serverId = PublicId::server((int) $id);
            if ($serverId === null) {
                continue;
            }
            if ($result['apps'] === null) {
                $this->serverAppErrors[$serverId] = (string) $result['error'];
                $this->serverApps[$serverId] = [];
            } else {
                $this->serverApps[$serverId] = array_values(array_map(
                    fn (array $app) => ['app' => (string) $app['app'], 'domain' => (string) ($app['domain'] ?? '')],
                    array_filter($result['apps'], fn ($app) => is_array($app) && isset($app['app'])),
                ));
            }

            // Granted apps the server no longer lists stay editable.
            $listed = array_column($this->serverApps[$serverId], 'app');
            foreach (array_keys($this->appGrants[$serverId] ?? []) as $app) {
                if (! in_array($app, $listed, true)) {
                    $this->serverApps[$serverId][] = ['app' => (string) $app, 'domain' => 'not on the server any more'];
                }
            }

            foreach ($this->serverApps[$serverId] as $app) {
                $this->appGrants[$serverId][$app['app']] ??= [];
            }
        }

        $this->appsLoaded = true;
    }

    /** @return class-string<\Illuminate\Database\Eloquent\Model> */
    protected function userModel(): string
    {
        return config('auth.providers.users.model', 'App\\Models\\User');
    }

    public function render(): ScreenView
    {
        $me = (int) Auth::id();
        $all = $this->userModel()::query()->orderBy('name')->get();
        $users = $all->map(fn ($user) => [
            // Its UUID (5.2.0): what the page sends back to edit or remove it.
            'id' => (string) PublicId::user($user),
            'name' => (string) ($user->name ?? ''),
            'email' => (string) ($user->email ?? ''),
            'role' => Access::role($user),
            'two_factor' => TwoFactorService::hasSecondFactor($user),
            'sso' => filled($user->sso_subject ?? null),
            'access' => Access::summary($user),
            'self' => (int) $user->getKey() === $me,
        ])->all();

        $required = Panel::enforceTwoFactor();
        $invites = [];
        foreach (CipiInvite::query()->pending()->orderByDesc('created_at')->get() as $invite) {
            $grantServers = count((array) ($invite->server_grants ?? []));
            $grantApps = array_sum(array_map('count', (array) ($invite->app_grants ?? [])));
            $parts = [];
            if ($grantServers) {
                $parts[] = $grantServers.' '.Str::plural('server', $grantServers);
            }
            if ($grantApps) {
                $parts[] = $grantApps.' '.Str::plural('app', $grantApps);
            }
            // An invite as the list shows it. Its token is not here: the link is asked for, one invite at a time (showInviteLink).
            $invites[] = [
                'id' => (int) $invite->id,
                'label' => (string) ($invite->label ?: 'Invite #'.$invite->id),
                'created' => (string) $invite->created_at?->diffForHumans(),
                'role' => (string) $invite->role,
                'access' => $invite->role === 'admin' ? 'Every server' : ($parts ? implode(' · ', $parts) : 'No access yet'),
                'expires' => (string) $invite->expires_at->diffForHumans(),
            ];
        }
        $servers = [];
        foreach (CipiServer::query()->where('is_active', true)->orderBy('name')->get() as $server) {
            $servers[] = ['id' => $server->publicId(), 'name' => (string) $server->name, 'host' => (string) $server->host];
        }
        $labels = fn (array $map) => array_map(fn ($key) => ['key' => (string) $key, 'label' => $map[$key][0], 'hint' => $map[$key][1]], array_keys($map));
        $brief = fn ($user) => $user ? ['name' => (string) ($user->name ?: $user->email)] : null;

        return $this->view('team', [
            'users' => $users,
            'invites' => $invites,
            'servers' => $servers,
            'abilities' => $labels(Access::ABILITY_LABELS),
            'levels' => $labels(Access::SERVER_LEVELS),
            'inviteDays' => self::INVITE_DAYS,
            'deleting' => $brief($this->deleteUserId ? $all->first(fn ($user) => (int) $user->getKey() === $this->deleteUserId) : null),
            'resetting' => $brief($this->resetTwoFactorUserId ? $all->first(fn ($user) => (int) $user->getKey() === $this->resetTwoFactorUserId) : null),
            'twoFactorRequired' => $required,
            'withoutTwoFactor' => collect($users)->reject(fn ($u) => $u['two_factor'])->map(fn ($u) => $u['name'] ?: $u['email'])->values()->all(),
            'me' => $me,
            'urls' => ['settings' => route('cipi-gui.settings')],
        ]);
    }
}
