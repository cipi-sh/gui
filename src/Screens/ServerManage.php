<?php

namespace CipiGui\Screens;

use CipiGui\Screens\Concerns\InteractsWithCipiServer;
use CipiGui\Screens\Concerns\ManagesAsyncJobs;
use CipiGui\Screens\Concerns\ReadsAccessCommands;
use CipiGui\Screens\Concerns\ReadsTogether;
use CipiGui\Screens\Concerns\ManagesAuditTrail;
use CipiGui\Screens\Concerns\ManagesBackups;
use CipiGui\Screens\Concerns\ManagesCertificateAuthorities;
use CipiGui\Screens\Concerns\ManagesEngineUninstall;
use CipiGui\Screens\Concerns\ManagesMesh;
use CipiGui\Screens\Concerns\ManagesPhpIni;
use CipiGui\Screens\Concerns\ManagesServerAws;
use CipiGui\Screens\Concerns\ManagesServerServerless;
use CipiGui\Screens\Concerns\ManagesServerDomain;
use CipiGui\Screens\Concerns\ManagesSync;
use CipiGui\Screens\Concerns\ManagesSixServer;
use CipiGui\Screens\Concerns\ManagesUpdatePolicy;
use CipiGui\Models\CipiServer;
use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;
use CipiGui\Support\Panel;
use CipiGui\Support\PublicId;
use CipiGui\Support\Sections;
use CipiGui\Screens\Attributes\Url;

class ServerManage extends Screen
{
    use InteractsWithCipiServer;
    use ManagesAsyncJobs;
    use ManagesAuditTrail;
    use ManagesPhpIni;
    use ManagesBackups;
    use ManagesCertificateAuthorities;
    use ManagesEngineUninstall;
    use ManagesMesh;
    use ManagesServerAws;
    use ManagesServerServerless;
    use ManagesServerDomain;
    use ManagesSync;
    use ManagesUpdatePolicy;
    use ManagesSixServer;
    use ReadsAccessCommands;
    use ReadsTogether;

    public const TABS = [
        'overview' => 'Overview',
        'domain' => 'Domain',
        'metrics' => 'Metrics',
        'disk' => 'Disk',
        'health' => 'Health',
        'monitor' => 'Monitor',
        'notifications' => 'Notifications',
        'traffic' => 'Traffic',
        'analytics' => 'Analytics',
        'optimizer' => 'Optimizer',
        'balancers' => 'Balancers',
        'php' => 'PHP',
        'node' => 'Node',
        'engines' => 'Databases',
        'services' => 'Services',
        'packages' => 'Packages',
        'docker' => 'Docker',
        'search' => 'Search',
        'mailer' => 'Mailer',
        'storage' => 'Storage',
        'firewall' => 'Firewall',
        'shield' => 'Shield',
        'scanner' => 'Security scanner',
        'certificates' => 'Certificates',
        'encryption' => 'Encryption',
        'ssh' => 'SSH',
        'zt' => 'Zero Trust',
        'ip' => 'API access',
        'audit' => 'Audit trail',
        'backups' => 'Backups',
        'sync' => 'Transfer',
        'updates' => 'Updates',
        'wordpress' => 'WordPress',
        'aws' => 'AWS',
        'serverless' => 'Lambda',
    ];

    /**
     * The section column groups TABS under these headings, in this order:
     * what the server is, how it is doing, what it serves, what runs on it,
     * what Cipi adds to it, what protects it, who reaches it, what is done
     * to it, and the cloud it works with.
     */
    public const TAB_GROUPS = [
        'General' => ['overview', 'domain'],
        'Monitoring' => ['metrics', 'disk', 'health', 'monitor', 'notifications'],
        'Web' => ['traffic', 'analytics', 'optimizer', 'balancers'],
        'Stack' => ['php', 'node', 'engines', 'services', 'packages'],
        'Add-ons' => ['docker', 'search', 'mailer', 'storage'],
        'Security' => ['firewall', 'shield', 'scanner', 'certificates', 'encryption'],
        'Access' => ['ssh', 'zt', 'ip', 'audit'],
        'Operations' => ['backups', 'sync', 'updates', 'wordpress'],
        'Cloud' => ['aws', 'serverless'],
    ];

    /** Names a section had before: an address that has one still opens it (Notifications was "smtp" until 5.1.0). */
    public const TAB_ALIASES = ['smtp' => 'notifications'];

    #[Url(as: 'tab', except: 'overview')]
    public string $activeTab = 'overview';

    #[Locked]
    public bool $loading = true;

    /** @var array<string, bool> tab => endpoint missing or ability not granted */
    #[Locked]
    public array $unsupported = [];

    /** @var array<string, string> tab => what the server answered when it refused (shown with "Not available") */
    #[Locked]
    public array $unsupportedReason = [];

    /**
     * @var array<string, string> tab => why its read failed, for any other reason.
     *                            Shown in the section: empty data is not what the server said.
     */
    #[Locked]
    public array $tabError = [];

    /** @var array<string, bool> */
    #[Locked]
    public array $loaded = [];

    #[Locked]
    public array $status = [];

    /** @var array{default: ?string, installable: list<string>, versions: list<array>} */
    #[Locked]
    public array $phpData = ['default' => null, 'installable' => [], 'versions' => []];

    public string $phpInstallVersion = '8.5';

    /** @var array{default: ?string, engines: list<array>} */
    #[Locked]
    public array $enginesData = ['default' => null, 'engines' => []];

    #[Locked]
    public array $sshKeys = [];

    public string $sshKey = '';

    #[Locked]
    public array $services = [];

    /**
     * Valkey per app (Cipi 5.17.0): {shared_port, apps, shared, isolated};
     * null when the server does not say. No password is in it.
     */
    #[Locked]
    public ?array $valkey = null;

    /** Why the Valkey card cannot be used on this server; null when it can. */
    #[Locked]
    public ?string $valkeyUnavailable = null;

    /** The shared instance was emptied from this page (its password changed with it). */
    #[Locked]
    public bool $valkeyFlushed = false;

    #[Locked]
    public array $healthChecks = [];

    /** The server's API is older than 1.42 (or its Cipi than 5.12): only the SMTP form of before. */
    #[Locked]
    public bool $notificationsLegacy = false;

    #[Locked]
    public array $smtp = [];

    public string $smtpHost = '';

    public string $smtpPort = '587';

    public string $smtpUser = '';

    public string $smtpPassword = '';

    public string $smtpFrom = '';

    public string $smtpTo = '';

    public bool $smtpTls = true;

    public bool $smtpEnabled = true;

    public bool $smtpSendTest = true;

    #[Locked]
    public array $nodeRuntimes = [];

    /**
     * The Rust toolchain of Laravel Rust apps (Node tab): the server's stable
     * Rust, pinned toolchains, the apps. Null on a server that does not report it.
     * What the server said, not what a request says: the apps a cache may be
     * removed for are read from it.
     */
    #[Locked]
    public ?array $rustStatus = null;

    /**
     * The Go of Laravel Go apps (Node tab): the server's stable Go, the apps
     * and the Go each runs on. Null on a server that does not report it.
     *
     * @var array<string, mixed>|null
     */
    #[Locked]
    public ?array $goStatus = null;

    /** Node major to install (Node tab; API 1.39+ / Cipi ≥ 5.9.0). */
    public string $nodeInstallMajor = '';

    /** Move the SSR apps to the new binary right after an upgrade (blue/green, no downtime). */
    public bool $nodeUpgradeRestart = true;

    /** Even majors offered for install, newest first; what is installed is left out. */
    public const NODE_MAJORS = ['26', '24', '22', '20'];

    #[Locked]
    public array $packages = [];

    #[Locked]
    public array $monitor = [];

    /** `GET /api/zt`, as the server last answered: what the mesh card offers comes from it. */
    #[Locked]
    public array $zt = [];

    #[Locked]
    public array $ipWhitelist = [];

    public string $ipWhitelistEntry = '';

    #[Locked]
    public array $search = [];

    /** `cipi disk --json` — API 1.33+ */
    #[Locked]
    public array $disk = [];

    /** `cipi disk db --json` — one entry per installed engine */
    #[Locked]
    public array $diskDbs = [];

    #[Locked]
    public ?string $diskDbsError = null;

    /** @param  int|string|null  $serverId  its UUID; its number, in an address from before 5.2.0 */
    public function mount(int|string|null $serverId = null): void
    {
        $openable = Access::serversWithLevel($this->panelUser());

        // An address carries text: /server/1 is the number of an address from before. A number
        // given by the panel itself (a screen opened in code, a test) is taken as it is.
        $byNumber = is_string($serverId) && ctype_digit($serverId);
        $serverId = $serverId === null ? null : (PublicId::serverId($serverId) ?? 0);

        if ($serverId !== null && ! $openable->contains('id', $serverId)) {
            abort(403, 'Your access does not include this server.');
        }

        $uuid = $byNumber && $serverId !== null ? PublicId::server($serverId) : null;
        if ($uuid !== null && \Illuminate\Support\Str::isUuid($uuid)) {
            // /server/1 from a bookmark or a link: the same page at its address now, ?tab= and the rest with it.
            // (Before `php artisan migrate` gives servers their UUID there is none: the page opens where it is.)
            $query = request()->query();
            $this->redirect(route('cipi-gui.server-manage', ['serverId' => $uuid]).($query !== [] ? '?'.http_build_query($query) : ''));

            return;
        }

        if ($serverId === null) {
            // No id in the URL: the server last looked at, when its page may be opened, else the first one.
            $fromSession = (int) session('cipi_gui_server_id');
            $serverId = $openable->contains('id', $fromSession) ? $fromSession : $openable->first()?->id;
        }

        if ($serverId !== null) {
            $this->serverId = $serverId;
            session(['cipi_gui_server_id' => $serverId]);
        }

        $this->activeTab = self::TAB_ALIASES[$this->activeTab] ?? $this->activeTab;
        if (! array_key_exists($this->activeTab, self::TABS)) {
            $this->activeTab = 'overview';
        }

        // Nothing is asked of the server here: the page is sent at once and
        // init() (wire:init in the view) loads the tab in view.
    }

    /** Called by wire:init so the page paints before the server answers. */
    /** The sections of this page are the server's: what one read is kept per server ({@see ReadsTogether}). */
    protected function readsScope(): string
    {
        return (string) ($this->serverId ?? 0);
    }

    public function init(): void
    {
        if (! ($this->loaded[$this->activeTab] ?? false)) {
            $this->loadTab($this->activeTab);
        }
        $this->loading = false;
    }

    public function setTab(string $tab): void
    {
        $tab = self::TAB_ALIASES[$tab] ?? $tab;
        if (! array_key_exists($tab, self::TABS)) {
            return;
        }

        $this->activeTab = $tab;

        if (! ($this->loaded[$tab] ?? false)) {
            $this->loadTab($tab);
        } elseif ($tab === 'services' && ! ($this->loaded['valkey'] ?? false)) {
            // The Overview has read the services already — not Valkey per app, which only this tab shows.
            $this->loadValkey();
        }
    }

    /**
     * This page needs a level on the server (view or manage): an app on it is
     * not enough. The shared lookup accepts any server the user may open and
     * falls back to the one last looked at in the session, so a user with
     * nothing but an app on a server read that server's page at /server
     * (4.2.0). Asked of Access on every request.
     */
    protected function currentServer(): ?CipiServer
    {
        $id = (int) ($this->serverId ?? 0);

        if ($id === 0 || ! Access::canViewServer($this->panelUser(), $id)) {
            return null;
        }

        return CipiServer::where('is_active', true)->find($id);
    }

    /** The picker on the page (Settings → Panel → server picker): open another server. */
    public function switchServer(mixed $id): void
    {
        $id = PublicId::serverId($id) ?? 0;
        if ($id > 0 && Access::serversWithLevel($this->panelUser())->contains('id', $id)) {
            session(['cipi_gui_server_id' => $id]);
            $this->redirect(route('cipi-gui.server-manage', ['serverId' => PublicId::server($id)]));
        }
    }

    public function refresh(): void
    {
        $this->loaded = [];
        $this->unsupportedReason = [];
        $this->tabError = [];
        $this->accessCommands = null;
        $this->loadTab($this->activeTab);
        $this->dispatch('notify', type: 'info', message: 'Refreshed.');
    }

    protected function loadTab(string $tab): void
    {
        if (! $this->currentServer()) {
            return;
        }

        $this->error = null;

        // What the section read the last time is asked at once ({@see ReadsTogether}); the disk's
        // two measures, the first time too: each takes as long as the server needs to measure.
        $ahead = $tab === 'disk' ? [['/disk', [], $this->client()->diskTimeout()], ['/disk/dbs', [], $this->client()->diskTimeout()]] : [];
        $this->readTogether($tab, function () use ($tab) {
            $loader = match ($tab) {
                'overview' => function () {
                    // Four answers, each a `sudo cipi …` on the server: asked together.
                    $this->client()->prefetch(['/status', '/services', '/monitor', '/health']);
                    try {
                        $this->status = $this->client()->getStatus();
                        // An IPv6 address the page shows is one: anything else the server says there (a zone, a note) is none.
                        if (isset($this->status['system']) && is_array($this->status['system']) && array_key_exists('ipv6', $this->status['system'])) {
                            $ipv6 = $this->status['system']['ipv6'];
                            $this->status['system']['ipv6'] = is_string($ipv6) && filter_var($ipv6, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? $ipv6 : null;
                        }
                        $this->currentServer()?->rememberHostname($this->status);
                        $this->guard('services', fn () => $this->services = $this->client()->listServices());
                        $this->guard('monitor', fn () => $this->monitor = $this->client()->monitorStatus());
                        $this->guard('health', fn () => $this->healthChecks = $this->client()->listHealth());
                    } finally {
                        CipiApiClient::forgetPrefetched();
                    }
                },
                'disk' => function () {
                    $this->disk = $this->client()->diskUsage();
                    $this->diskDbs = [];
                    $this->diskDbsError = null;
                    try {
                        $this->diskDbs = $this->client()->diskDatabases();
                    } catch (CipiApiException $e) {
                        // The app report is still worth showing when an engine query fails.
                        $this->diskDbsError = $this->friendlyApiError($e);
                    }
                },
                'php' => function () {
                    $this->phpData = $this->client()->listPhp() + ['default' => null, 'installable' => [], 'versions' => []];
                    $installed = array_column($this->phpData['versions'], 'version');
                    $candidates = array_values(array_diff($this->phpData['installable'] ?: ['8.3', '8.4', '8.5'], $installed));
                    $this->phpInstallVersion = $candidates[0] ?? '';
                    // The php.ini values of the server, under its versions.
                    $this->loadPhpIni();
                },
                'node' => function () {
                    $this->nodeRuntimes = array_values(array_filter($this->client()->listNodeRuntimes(), fn ($r) => is_array($r) && ! empty($r['major'])));
                    $installable = $this->nodeInstallable();
                    if (! in_array($this->nodeInstallMajor, $installable, true)) {
                        $this->nodeInstallMajor = $installable[0] ?? '';
                    }
                    // A server that does not know the route yet has no Rust card: nothing to say.
                    try {
                        $this->rustStatus = $this->client()->rustStatus();
                    } catch (CipiApiException) {
                        $this->rustStatus = null;
                    }
                    // The same for Go: no card on a server that does not know the route.
                    try {
                        $go = $this->client()->goStatus();
                        // An answer that says nothing is not a server without Go: it is one that does not report it.
                        $this->goStatus = array_key_exists('installed', $go) ? $go : null;
                    } catch (CipiApiException) {
                        $this->goStatus = null;
                    }
                },
                'backups' => fn () => $this->loadBackups(),
                // The wildcard record of the server: webhooks Cipi answers, a name for the API, previews.
                'domain' => fn () => $this->loadServerDomain(),
                'certificates' => fn () => $this->loadCertificateAuthorities(),
                'engines' => function () {
                    $this->enginesData = $this->client()->listDatabaseEngines() + ['default' => null, 'engines' => []];
                    $this->rememberEngineServers($this->currentServer()?->id, (array) $this->enginesData['engines']);
                },
                'services' => function () {
                    // Two answers, each a `sudo cipi …` on the server: asked together.
                    $this->client()->prefetch(['/services', '/valkey']);
                    try {
                        $this->services = $this->client()->listServices();
                        $this->loadValkey();
                    } finally {
                        CipiApiClient::forgetPrefetched();
                    }
                },
                'health' => fn () => $this->healthChecks = $this->client()->listHealth(),
                'monitor' => fn () => $this->monitor = $this->client()->monitorStatus(),
                // A screen of its own (Metrics) reads, polls and draws it.
                'metrics' => fn () => null,
                // So does the firewall (Firewall, API 1.44+ / Cipi 5.14.0): UFW, fail2ban, CrowdSec.
                'firewall' => fn () => null,
                // Every channel and trigger (Notifications, API 1.42+); the SMTP form of before otherwise.
                'notifications' => function () {
                    $this->notificationsLegacy = false;
                    try {
                        $this->client()->notifications();
                    } catch (CipiApiException $e) {
                        if (! $this->isUnsupported($e) && $e->getStatusCode() !== 503) {
                            throw $e;
                        }
                        $this->notificationsLegacy = true;
                        $this->syncSmtp($this->client()->getSmtp());
                    }
                },
                'ssh' => fn () => $this->sshKeys = $this->client()->listSshKeys(),
                'search' => fn () => $this->search = $this->client()->searchStatus(),
                'packages' => fn () => $this->packages = $this->client()->listPackages(),
                'zt' => fn () => $this->zt = $this->loadZt(),
                'sync' => fn () => $this->loadSync(),
                'updates' => fn () => $this->loadUpdatePolicy(),
                'aws' => fn () => $this->loadAws(),
                // Whether AWS itself is set up, then what Lambda has on this server.
                'serverless' => fn () => [$this->loadAws(), $this->loadServerless()],
                'ip' => fn () => $this->ipWhitelist = $this->client()->getIpWhitelist(),
                'audit' => fn () => $this->loadAuditTrail(),
                default => $this->sixServerLoader($tab),
            };

            if ($loader) {
                $this->guard($tab, $loader);
            }
            // What this section may do to the server itself, and what is done at its shell.
            $this->loadAccessCommands($tab);
            // Cipi 6: its cards in tabs that were there before, and the lists of a service that is installed.
            $this->sixServerCards($tab);
            $this->sixServerMore($tab);
        }, $ahead);
    }

    /**
     * Run a loader; a missing endpoint or ability marks only that section as
     * unsupported. Either way the reason is kept for the section to show: a
     * read that failed must not look like a server with nothing in it (the
     * Backups tab read "not configured" out of an error — 4.2.1).
     */
    protected function guard(string $tab, callable $loader): void
    {
        unset($this->unsupportedReason[$tab], $this->tabError[$tab]);

        try {
            $loader();
            $this->unsupported[$tab] = false;
        } catch (CipiApiException $e) {
            if ($this->isUnsupported($e) || $e->getStatusCode() === 503) {
                $this->unsupported[$tab] = true;
                $this->unsupportedReason[$tab] = $this->apiReason($e);
            } else {
                $this->handleApiError($e);
                $this->tabError[$tab] = $this->apiReason($e);
            }
        } finally {
            $this->loaded[$tab] = true;
        }
    }

    /** The API's answer in one line, with its status: "… (HTTP 503)". */
    protected function apiReason(CipiApiException $e): string
    {
        $message = trim((string) preg_replace('/\s+/', ' ', $this->friendlyApiError($e)));
        $message = mb_strlen($message) > 400 ? mb_substr($message, 0, 400).'…' : $message;
        $status = $e->getStatusCode();

        return $status > 0 && ! str_contains($message, (string) $status) ? $message.' (HTTP '.$status.')' : $message;
    }

    // ── PHP: the server's php.ini values (Cipi 5.35.0) ────────────────

    /** The server's own settings: no app. */
    protected function phpIniApp(): ?string
    {
        return null;
    }

    protected function phpIniMayWrite(): bool
    {
        return $this->serverAllowed(Access::MANAGE, (int) $this->serverId);
    }

    // ── PHP / engines / services ──────────────────────────────────────

    public function installPhp(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->validate(['phpInstallVersion' => ['required', 'regex:/^\d+\.\d+$/']]);

        $version = $this->phpInstallVersion;
        $this->startJob('Install PHP '.$version, fn (CipiApiClient $api) => $api->installPhp($version));
    }

    public function installEngine(string $engine): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->startJob('Install '.$this->engineLabel($engine), fn (CipiApiClient $api) => $api->installDbEngine($engine));
    }

    public function restartService(string $name): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->startJob('Restart '.$name, fn (CipiApiClient $api) => $api->restartService($name));
    }

    // ── Valkey per app (API 1.47+ / Cipi ≥ 5.17.0) ────────────────────

    /**
     * Who is on the server's shared Valkey and who has an instance of its own.
     * Read with the Services tab, and optional: a server that does not answer
     * it still shows its services.
     */
    protected function loadValkey(): void
    {
        $this->valkeyUnavailable = null;
        // Next to the tabs in $loaded, so that whatever empties it (a refresh, a finished job) has Valkey read again.
        $this->loaded['valkey'] = true;
        try {
            $data = $this->client()->valkey();
            $this->valkey = is_array($data['apps'] ?? null) ? $data : null;
        } catch (CipiApiException $e) {
            $this->valkey = null;
            $this->valkeyUnavailable = match (true) {
                // An API that does not have it yet: the Services tab stays as it was.
                in_array($e->getStatusCode(), [404, 405, 501], true) => null,
                $e->getStatusCode() === 403 => 'The panel\'s token lacks the services-view and services-manage abilities: create a new one from Connections.',
                default => self::versionless(self::plainCliText($e->getMessage())),
            };
        }
    }

    /** @return list<string> the apps that still share the server's instance — and its password */
    public function valkeyShared(): array
    {
        return array_values(array_filter((array) ($this->valkey['shared'] ?? []), 'is_string'));
    }

    protected function valkeyUses(string $app): ?string
    {
        foreach ((array) ($this->valkey['apps'] ?? []) as $row) {
            if (is_array($row) && ($row['app'] ?? null) === $app) {
                return is_string($row['uses'] ?? null) ? $row['uses'] : null;
            }
        }

        return null;
    }

    /** Give one app its own instance: its keys are copied, its workers restart. */
    public function isolateValkey(string $app): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || $this->valkeyUses($app) !== 'shared') {
            return;
        }

        $this->startJob("Valkey of its own for {$app}", fn (CipiApiClient $api) => $api->valkeyIsolate($app));
    }

    /** The same for every app still on the shared instance. */
    public function isolateAllValkey(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || $this->valkeyShared() === []) {
            return;
        }

        $this->startJob('Valkey of its own for every app', fn (CipiApiClient $api) => $api->valkeyIsolate(null));
    }

    /** Back to the shared instance: every other app on it can read this app's cache, sessions and queues. */
    public function shareValkey(string $app): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || $this->valkeyUses($app) !== 'own') {
            return;
        }

        $this->startJob("{$app} back on the shared Valkey", fn (CipiApiClient $api) => $api->valkeyShare($app));
    }

    public function restartValkey(string $app): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || $this->valkeyUses($app) !== 'own') {
            return;
        }

        try {
            $data = $this->client()->valkeyRestart($app);
            if (is_array($data['apps'] ?? null)) {
                $this->valkey = $data;
            }
            $this->dispatch('notify', type: 'success', message: "The Valkey of {$app} was restarted.");
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    /**
     * Once nobody is left on the shared instance: delete what it still holds
     * and change its password. The new password stays on the server.
     */
    public function flushSharedValkey(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || $this->valkey === null || $this->valkeyShared() !== []) {
            return;
        }

        try {
            $data = $this->client()->valkeyFlushShared();
            if (is_array($data['apps'] ?? null)) {
                $this->valkey = $data;
            }
            $this->valkeyFlushed = true;
            $this->dispatch('notify', type: 'success', message: 'Shared Valkey emptied, and its password changed.');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    // ── Node runtimes (API 1.39+ / Cipi ≥ 5.9.0) ──────────────────────

    /** @return list<string> majors that can still be installed */
    public function nodeInstallable(): array
    {
        $installed = array_map(fn ($r) => (string) ($r['major'] ?? ''), $this->nodeRuntimes);

        return array_values(array_diff(self::NODE_MAJORS, $installed));
    }

    public function installNode(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->validate(['nodeInstallMajor' => ['required', 'in:'.implode(',', $this->nodeInstallable())]], ['nodeInstallMajor.required' => 'Choose a Node major to install.', 'nodeInstallMajor.in' => 'Choose a Node major to install.']);

        $major = $this->nodeInstallMajor;
        $this->startJob('Install Node '.$major, fn (CipiApiClient $api) => $api->nodeInstall($major));
    }

    public function upgradeNode(string $major = ''): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || ! $this->nodeMajorKnown($major, allowEmpty: true)) {
            return;
        }

        $restart = $this->nodeUpgradeRestart;
        $this->startJob($major !== '' ? 'Upgrade Node '.$major : 'Upgrade every Node runtime', fn (CipiApiClient $api) => $api->nodeUpgrade($major !== '' ? $major : null, $restart));
    }

    public function setNodeDefault(string $major): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || ($major !== 'system' && ! $this->nodeMajorKnown($major))) {
            return;
        }

        $this->startJob($major === 'system' ? 'Server default: system Node' : 'Server default: Node '.$major, fn (CipiApiClient $api) => $api->nodeSetDefault($major));
    }

    public function removeNode(string $major): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || ! $this->nodeMajorKnown($major)) {
            return;
        }

        $this->startJob('Remove Node '.$major, fn (CipiApiClient $api) => $api->nodeRemove($major));
    }

    /** The major is one of the runtimes the page lists (never a value the request made up). */
    protected function nodeMajorKnown(string $major, bool $allowEmpty = false): bool
    {
        if ($major === '') {
            return $allowEmpty;
        }

        foreach ($this->nodeRuntimes as $runtime) {
            if ((string) ($runtime['major'] ?? '') === $major && $major !== 'system') {
                return true;
            }
        }

        return false;
    }

    // ── The Rust toolchain of Laravel Rust apps ───────────────────────

    /** install, update, prune: each a job on the server. */
    public function rustAction(string $action): void
    {
        $labels = ['install' => 'Install Rust', 'update' => 'Update Rust', 'prune' => 'Remove unused Rust toolchains'];
        if (! isset($labels[$action]) || ! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->startJob($labels[$action], fn (CipiApiClient $api) => $api->rustJob($action));
    }

    /** The build cache of one Laravel Rust app — an app the page lists, never a name the request made up. */
    public function cleanRust(string $app): void
    {
        $known = array_column((array) ($this->rustStatus['apps'] ?? []), 'app');
        if (! preg_match('/^[a-z][a-z0-9]{2,31}$/', $app) || ! in_array($app, $known, true) || ! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->startJob('Remove the build cache of '.$app, fn (CipiApiClient $api) => $api->rustClean($app));
    }

    // ── The Go of Laravel Go apps ─────────────────────────────────────

    /** install, update: each a job on the server. */
    public function goAction(string $action): void
    {
        $labels = ['install' => 'Install Go', 'update' => 'Update Go'];
        if (! isset($labels[$action]) || ! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->startJob($labels[$action], fn (CipiApiClient $api) => $api->goJob($action));
    }

    /** The caches of one Laravel Go app — an app the page lists, never a name the request made up. */
    public function cleanGo(string $app): void
    {
        $known = array_column((array) ($this->goStatus['apps'] ?? []), 'app');
        if (! preg_match('/^[a-z][a-z0-9]{2,31}$/', $app) || ! in_array($app, $known, true) || ! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->startJob('Remove the build caches of '.$app, fn (CipiApiClient $api) => $api->goClean($app));
    }

    // ── Optional packages (API 1.44+ / Cipi ≥ 5.14.0) ─────────────────

    public function installPackage(string $id): void
    {
        $pkg = $this->knownPackage($id);
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || $pkg === null || ! empty($pkg['installed'])) {
            return;
        }

        $label = ! empty($pkg['outdated']) && ! empty($pkg['version']) ? 'Update '.$id.' to '.$pkg['version'] : 'Install '.$id;
        $this->startPackageJob($label, fn (CipiApiClient $api) => $api->installPackage($id));
    }

    public function removePackage(string $id): void
    {
        $pkg = $this->knownPackage($id);
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || $pkg === null || (empty($pkg['installed']) && empty($pkg['partial']) && empty($pkg['outdated']))) {
            return;
        }

        $this->startPackageJob('Remove '.$id, fn (CipiApiClient $api) => $api->removePackage($id));
    }

    /**
     * A server whose API is older than 1.44 lists the catalog but has no route
     * to change it: say what to update instead of "route not found".
     */
    protected function startPackageJob(string $label, callable $request): void
    {
        try {
            $this->dispatchJob($request($this->client()), $label);
        } catch (CipiApiException $e) {
            $noRoute = in_array($e->getStatusCode(), [404, 405], true)
                && preg_match('/could not be found|not supported for route|^Not Found$/i', $e->getMessage()) === 1;
            if (! $noRoute) {
                $this->handleApiError($e);

                return;
            }

            $message = 'This server cannot install or remove packages from the panel yet: it needs an up-to-date Cipi (sudo cipi self-update && sudo cipi api update). Until then: sudo cipi package install <id> on the server.';
            $this->error = $message;
            $this->dispatch('notify', type: 'error', message: $message);
        }
    }

    /**
     * The entry is one the page lists, from the server's own catalog (never an id the request made up).
     *
     * @return array<string, mixed>|null
     */
    protected function knownPackage(string $id): ?array
    {
        foreach ($this->packages as $pkg) {
            if (is_array($pkg) && ($pkg['id'] ?? null) === $id) {
                return $pkg;
            }
        }

        return null;
    }

    // ── SSH keys ──────────────────────────────────────────────────────

    public function addSshKey(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->sshKey = trim($this->sshKey);
        $this->validate(['sshKey' => ['required', 'string', 'min:40', 'regex:/^(ssh-(ed25519|rsa)|ecdsa-sha2-nistp(256|384|521)|sk-ssh-ed25519@openssh\.com)\s+\S+/']], [
            'sshKey.regex' => 'Paste a public key (ssh-ed25519 AAAA… comment).',
        ]);

        try {
            $this->client()->addSshKey($this->sshKey);
            $this->sshKey = '';
            $this->sshKeys = $this->client()->listSshKeys();
            $this->dispatch('notify', type: 'success', message: 'SSH key added for the cipi user.');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    public function removeSshKey(int $id): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        try {
            $this->client()->removeSshKey($id);
            $this->sshKeys = $this->client()->listSshKeys();
            $this->dispatch('notify', type: 'success', message: 'SSH key removed.');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    // ── SMTP ──────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $smtp */
    protected function syncSmtp(array $smtp): void
    {
        $this->smtp = $smtp;
        $this->smtpHost = (string) ($smtp['host'] ?? '');
        $this->smtpPort = (string) ($smtp['port'] ?? '587');
        $this->smtpUser = (string) ($smtp['user'] ?? '');
        $this->smtpFrom = (string) ($smtp['from'] ?? '');
        $this->smtpTo = (string) ($smtp['to'] ?? '');
        $this->smtpTls = (bool) ($smtp['tls'] ?? true);
        $this->smtpEnabled = empty($smtp['configured']) ? true : (bool) ($smtp['enabled'] ?? true);
        $this->smtpPassword = ''; // never returned by the API
    }

    public function saveSmtp(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->validate([
            'smtpHost' => ['required', 'string', 'max:255'],
            'smtpPort' => ['required', 'integer', 'min:1', 'max:65535'],
            'smtpUser' => ['required', 'string', 'max:255'],
            'smtpPassword' => [empty($this->smtp['configured']) ? 'required' : 'nullable', 'string', 'max:512'],
            'smtpFrom' => ['required', 'email', 'max:255'],
            'smtpTo' => ['required', 'email', 'max:255'],
        ]);

        $payload = [
            'host' => $this->smtpHost,
            'port' => (int) $this->smtpPort,
            'user' => $this->smtpUser,
            'from' => $this->smtpFrom,
            'to' => $this->smtpTo,
            'tls' => $this->smtpTls,
            'enabled' => $this->smtpEnabled,
            'test' => $this->smtpSendTest,
        ];
        if ($this->smtpPassword !== '') {
            $payload['password'] = $this->smtpPassword;
        }

        $this->smtpCall(fn (CipiApiClient $api) => $api->updateSmtp($payload), $this->smtpSendTest ? 'SMTP saved — test email sent to '.$this->smtpTo.'.' : 'SMTP saved.');
    }

    public function enableSmtp(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->smtpCall(fn (CipiApiClient $api) => $api->enableSmtp(), 'Email notifications enabled.');
    }

    public function disableSmtp(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->smtpCall(fn (CipiApiClient $api) => $api->disableSmtp(), 'Email notifications paused.');
    }

    public function testSmtp(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->smtpCall(fn (CipiApiClient $api) => $api->testSmtp(), 'Test email sent to '.($this->smtp['to'] ?? 'the recipient').'.');
    }

    public function deleteSmtp(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->smtpCall(fn (CipiApiClient $api) => $api->deleteSmtp(), 'SMTP configuration removed.');
    }

    /** @param  callable(CipiApiClient): array  $call */
    protected function smtpCall(callable $call, string $success): void
    {
        try {
            $this->syncSmtp($call($this->client()));
            $this->dispatch('notify', type: 'success', message: $success);
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    // ── API IP whitelist ──────────────────────────────────────────────

    public function addIpWhitelistEntry(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->ipWhitelistEntry = trim($this->ipWhitelistEntry);
        $this->validate(['ipWhitelistEntry' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) {
            [$ip, $mask] = array_pad(explode('/', $value, 2), 2, null);
            if (! filter_var($ip, FILTER_VALIDATE_IP) || ($mask !== null && ! ctype_digit($mask))) {
                $fail('Enter an IPv4/IPv6 address or a CIDR range.');
            }
        }]]);

        $this->ipCall(fn (CipiApiClient $api) => $api->addIpWhitelistEntry($this->ipWhitelistEntry), $this->ipWhitelistEntry.' can now call the API.');
        $this->ipWhitelistEntry = '';
    }

    public function removeIpWhitelistEntry(string $ip): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->ipCall(fn (CipiApiClient $api) => $api->removeIpWhitelistEntry($ip), $ip.' removed from the API whitelist.');
    }

    public function allowAllIpWhitelist(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->ipCall(fn (CipiApiClient $api) => $api->allowAllIpWhitelist(), 'The API accepts every client IP again.');
    }

    /** @param  callable(CipiApiClient): array  $call */
    protected function ipCall(callable $call, string $success): void
    {
        try {
            $this->ipWhitelist = $call($this->client());
            $this->dispatch('notify', type: 'success', message: $success);
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    protected function onJobCompleted(array $data): void
    {
        // A transfer that ended, well or not: the key the wizard added on the target goes.
        $this->syncAfterJob($data);
        $this->loaded = [];
        $this->loadTab($this->activeTab);
    }

    /** A failed install or restart may have changed the server partway: show what it has now. */
    protected function onJobFailed(array $data): void
    {
        $this->onJobCompleted($data);
    }

    // ── Disk report helpers (same rounding as `cipi disk`) ────────────

    /** GB with two decimals, MB below 0.01 GB so a small database does not read as zero. */
    public function diskSize(int|float|string|null $kb, int|float|string|null $gb = null): string
    {
        $kb = is_numeric($kb) ? (int) $kb : (is_numeric($gb) ? (int) round((float) $gb * 1048576) : 0);

        return match (true) {
            $kb >= 10486 => number_format($kb / 1048576, 2).' GB',
            $kb >= 103 => number_format($kb / 1024, 1).' MB',
            $kb > 0 => '<0.1 MB',
            default => '0.00 GB',
        };
    }

    public function diskMb(int|float|string|null $mb): string
    {
        if (! is_numeric($mb)) {
            return '—';
        }
        $mb = (float) $mb;

        return $mb > 0 && $mb < 0.1 ? '<0.1 MB' : number_format($mb, 1).' MB';
    }

    public function diskMeterClass(int|float|null $percent, int $warn = 80, int $danger = 90): string
    {
        return match (true) {
            $percent === null => '',
            $percent >= $danger => 'is-danger',
            $percent >= $warn => 'is-warn',
            default => '',
        };
    }

    public function monitorStateClass(?string $state): string
    {
        return match ($state) {
            'ok' => 'badge-green',
            'warn', 'warning' => 'badge-amber',
            'crit', 'critical', 'fail', 'failed' => 'badge-red',
            default => 'badge-gray',
        };
    }

    // ── what a section shows, worked out here ────────────────────────

    /** @return array<string, mixed> what the open section needs beside the state: labels, sizes, lists already worked out */
    protected function tabView(string $tab): array
    {
        $method = 'tabView'.str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $tab)));

        return method_exists($this, $method) ? $this->{$method}() : [];
    }

    /** @return array<string, mixed> */
    protected function tabViewDisk(): array
    {
        $apps = [];
        foreach (is_array($this->disk['apps'] ?? null) ? $this->disk['apps'] : [] as $row) {
            $limit = is_numeric($row['limit_gb'] ?? null) ? $row['limit_gb'] + 0 : null;
            $apps[] = [
                'app' => (string) ($row['app'] ?? ''),
                'files' => $this->diskSize($row['files_kb'] ?? null, $row['files_gb'] ?? 0),
                'database' => $this->diskSize($row['database_kb'] ?? null, $row['database_gb'] ?? 0),
                'total' => $this->diskSize($row['total_kb'] ?? null, $row['total_gb'] ?? 0),
                'share' => (float) ($row['percent'] ?? 0),
                'limit' => $limit,
                'limit_percent' => $limit !== null ? (int) ($row['limit_percent'] ?? 0) : null,
                'over' => ! empty($row['over_limit']),
            ];
        }
        $engines = [];
        foreach ($this->diskDbs as $engine) {
            $kind = (string) ($engine['engine'] ?? '');
            $items = [];
            foreach (is_array($engine['databases'] ?? null) ? $engine['databases'] : [] as $db) {
                $count = $kind === 'valkey' ? ($db['keys'] ?? null) : ($kind === 'meilisearch' ? ($db['documents'] ?? null) : null);
                $items[] = ['name' => (string) ($db['name'] ?? '—'), 'count' => $count !== null ? number_format((int) $count) : null, 'size' => $this->diskMb($db['size_mb'] ?? null)];
            }
            $engines[] = [
                'engine' => $kind,
                'label' => $this->engineLabel($kind),
                'note' => (string) ($engine['note'] ?? ''),
                'on_disk' => isset($engine['on_disk_mb']) ? $this->diskMb($engine['on_disk_mb']) : null,
                'memory' => $kind === 'valkey' && isset($engine['memory_mb']) ? $this->diskMb($engine['memory_mb']) : null,
                'items' => $items,
            ];
        }

        return ['apps' => $apps, 'engines' => $engines];
    }

    /** @return array<string, mixed> */
    protected function tabViewPhp(): array
    {
        $offered = $this->phpData['installable'] ?: ['8.3', '8.4', '8.5'];

        return [
            'legacy' => array_values(array_map('strval', \CipiGui\Support\PhpVersions::legacy($this->phpData))),
            'offered' => array_values(array_map('strval', $offered)),
            'installable' => array_values(array_map('strval', array_diff($offered, array_column($this->phpData['versions'] ?? [], 'version')))),
            'ini' => $this->phpIniView(),
        ];
    }

    /** @return array<string, mixed> */
    protected function tabViewEngines(): array
    {
        $labels = [];
        foreach ($this->enginesData['engines'] ?? [] as $engine) {
            $key = (string) ($engine['engine'] ?? '');
            $labels[$key] = (string) ($engine['label'] ?? $this->engineLabel($key ?: null));
        }

        return [
            'labels' => $labels,
            // A server that can replace or remove a database server from here says so with the `local` key (Cipi 5.34.0+).
            'replaceable' => array_key_exists('local', $this->enginesData),
            'uninstall' => $this->uninstallEngine === null ? null : [
                'label' => $this->uninstallLabel(),
                'databases' => $this->uninstallNames('databases'),
                'local' => $this->uninstallNames('apps_local'),
                'elsewhere' => $this->uninstallNames('apps_elsewhere'),
                'switch' => $this->uninstallSwitchLabel(),
                'canSwitch' => $this->uninstallCanSwitch(),
                'answers' => $this->uninstallAnswers(),
                'needsForce' => $this->uninstallNeedsForce(),
                'after' => $this->uninstallAfter(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    protected function tabViewServices(): array
    {
        return ['valkeyShared' => $this->valkeyShared()];
    }

    /** @return array<string, mixed> */
    protected function tabViewMonitor(): array
    {
        $checks = [];
        foreach ((array) ($this->monitor['checks'] ?? []) as $check) {
            $config = is_array($check['config'] ?? null) ? $check['config'] : [];
            $thresholds = [];
            foreach ($config as $key => $value) {
                if ($key !== 'enabled') {
                    $thresholds[] = $key.'='.(is_bool($value) ? ($value ? 'on' : 'off') : (is_scalar($value) ? $value : json_encode($value)));
                }
            }
            $checks[] = [
                'check' => (string) ($check['check'] ?? '—'),
                'state' => (string) ($check['state'] ?? 'pending'),
                'enabled' => (bool) ($config['enabled'] ?? true),
                'thresholds' => implode(' · ', $thresholds),
                'last_alert' => ! empty($check['last_alert']) ? \Illuminate\Support\Carbon::createFromTimestamp((int) $check['last_alert'])->diffForHumans() : null,
            ];
        }

        return ['checks' => $checks, 'reminder' => $this->monitor['reminder_minutes'] ?? null];
    }

    /**
     * The firewall, the metrics and the notifications are screens of their
     * own, mounted in the page: opened with this server, chosen here and signed.
     *
     * @return array<string, mixed>
     */
    protected function tabViewFirewall(): array
    {
        $this->child('firewall', ['serverId' => $this->serverId]);

        return [];
    }

    /** @return array<string, mixed> */
    protected function tabViewMetrics(): array
    {
        $this->child('metrics', ['serverId' => $this->serverId]);

        return [];
    }

    /** @return array<string, mixed> */
    protected function tabViewNotifications(): array
    {
        if (! $this->notificationsLegacy) {
            $this->child('notifications', ['serverId' => $this->serverId]);
        }

        return [];
    }

    /** @return array<string, mixed> */
    protected function tabViewNode(): array
    {
        return ['installable' => $this->nodeInstallable()];
    }

    public function render(): ScreenView
    {
        $server = $this->currentServer();
        $fleet = Panel::fleetView();
        $picker = [];
        foreach ($fleet && Panel::serverNav() === 'picker' ? Access::serversWithLevel($this->panelUser()) : [] as $other) {
            $picker[] = ['id' => $other->publicId(), 'name' => (string) $other->name];
        }
        $loaded = (bool) ($this->loaded[$this->activeTab] ?? false);

        return $this->view('server-manage', [
            'canManage' => $server ? Access::canManageServer($this->panelUser(), $server->id) : false,
            'picker' => $picker,
            // The server as the page names it. Its token and its address's secrets stay here.
            'server' => $server === null ? null : [
                'id' => $server->publicId(),
                'name' => (string) $server->name,
                'host' => (string) $server->host,
                'ip' => $server->ip ? (string) $server->ip : null,
                'machine' => CipiServer::cleanHostname($this->status['system']['hostname'] ?? null) ?? ($server->hostname ? (string) $server->hostname : null),
            ],
            'urls' => $server === null ? ['servers' => route('cipi-gui.servers')] : [
                'servers' => route('cipi-gui.servers'),
                'apps' => route('cipi-gui.apps', ['server' => $server->publicId()]),
                // The page of an app of this server: __APP__ is the app's name.
                'app' => route('cipi-gui.apps.show', ['name' => '__APP__', 'server' => $server->publicId()]),
            ],
            'tabs' => self::TABS,
            'tab' => $server !== null && $loaded && ! ($this->unsupported[$this->activeTab] ?? false) ? $this->tabView($this->activeTab) : [],
            'sectionNav' => [
                'sections' => Sections::group(self::TABS, self::TAB_GROUPS),
                'activeTab' => $this->activeTab,
                'counts' => [],
                // Fleet view: the dashboard is the list of servers; one server: its overview.
                'backHref' => route('cipi-gui.dashboard'),
                'backLabel' => 'Dashboard',
                'ariaLabel' => 'Server sections',
            ],
        ])->title($server ? 'Server · '.$server->name : 'Server');
    }
}
