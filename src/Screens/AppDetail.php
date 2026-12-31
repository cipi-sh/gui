<?php

namespace CipiGui\Screens;

use CipiGui\Screens\Concerns\InteractsWithCipiServer;
use CipiGui\Screens\Concerns\ManagesAppStatus;
use CipiGui\Screens\Concerns\ManagesSbom;
use CipiGui\Screens\Concerns\ManagesAppAws;
use CipiGui\Screens\Concerns\ManagesAppServerless;
use CipiGui\Screens\Concerns\ManagesAsyncJobs;
use CipiGui\Screens\Concerns\ManagesClone;
use CipiGui\Screens\Concerns\ManagesPreviews;
use CipiGui\Screens\Concerns\ManagesCustomCertificate;
use CipiGui\Screens\Concerns\ManagesDeployKey;
use CipiGui\Screens\Concerns\ManagesMarketplaceApp;
use CipiGui\Screens\Concerns\ManagesOps;
use CipiGui\Screens\Concerns\ReadsTogether;
use CipiGui\Screens\Concerns\ManagesPhpIni;
use CipiGui\Screens\Concerns\ManagesWebhook;
use CipiGui\Models\CipiServer;
use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Support\Ops;
use CipiGui\Support\AppEnv;
use CipiGui\Support\BuildCommand;
use CipiGui\Support\Clock;
use CipiGui\Support\DeployLog;
use CipiGui\Support\EnvText;
use CipiGui\Support\ObjectCache;
use CipiGui\Support\PageCache;
use CipiGui\Support\PhpVersions;
use CipiGui\Support\Presets;
use CipiGui\Support\PublicId;
use CipiGui\Support\Sections;
use Illuminate\Support\Carbon;
use CipiGui\Screens\Attributes\Locked;
use CipiGui\Screens\Attributes\Url;

class AppDetail extends Screen
{
    use InteractsWithCipiServer {
        client as protected serverClient;
    }
    use ManagesAsyncJobs {
        jobLiveLines as protected jobOutputLines;
    }
    use ManagesPreviews;
    use ManagesClone;
    use ManagesAppStatus;
    use ManagesSbom;
    use ManagesAppAws;
    use ManagesAppServerless;
    use ManagesCustomCertificate;
    use ManagesDeployKey;
    use ManagesPhpIni;
    use ManagesMarketplaceApp;
    use ManagesWebhook;
    use ManagesOps;
    use ReadsTogether;

    /** The lists the panel ships with; what the tabs show is Presets::get(), which an admin can edit. */
    public const ARTISAN_PRESETS = Presets::DEFAULTS[Presets::ARTISAN];

    public const RUN_PRESETS = Presets::DEFAULTS[Presets::RUN];

    /**
     * The section column groups tabs() under these headings, in this order:
     * the app, how it is doing, how the web reaches it, how it is shipped,
     * what it runs with, what protects it, the cloud it works with, and what
     * is run in it. The SBOM is what a release is made of — a security
     * matter, beside the scanner, not a step of the deploy.
     */
    public const TAB_GROUPS = [
        'General' => ['overview', 'logs'],
        'Monitoring' => ['health', 'metrics', 'traffic', 'analytics'],
        'Web' => ['domains', 'routing', 'cache', 'optimizer'],
        'Deploy' => ['deploy', 'previews', 'yml'],
        'Configuration' => ['env', 'php', 'octane', 'authjson'],
        'Security' => ['shield', 'scanner', 'sbom', 'access'],
        'Cloud' => ['aws', 'serverless'],
        'Tools' => ['wordpress', 'artisan', 'run'],
    ];

    /**
     * The sections Cipi 6 added, with the reads each one opens on:
     * section => slot => [operation, inputs]. The first read decides whether
     * the server knows the feature at all.
     */
    protected const SIX_TABS = [
        'shield' => ['shield' => ['shield.show'], 'wafTop' => ['waf.top', ['range' => '24h']], 'wafEvents' => ['waf.events', ['limit' => 50]]],
        'scanner' => ['scanner' => ['secscan.status'], 'issues' => ['secscan.issues'], 'reports' => ['secscan.reports'], 'tools' => ['secscan.tools']],
        'optimizer' => ['optimizer' => ['optimizer.status'], 'rules' => ['optimizer.show'], 'versions' => ['optimizer.versions'], 'engine' => ['optimizer.engine']],
        'analytics' => ['analytics' => ['analytics.show', ['range' => '7d']]],
        'traffic' => ['traffic' => ['traffic.show', ['range' => '24h']], 'timing' => ['traffic.timing']],
        'wordpress' => ['wordpress' => ['wp.status'], 'snapshots' => ['wp.snapshots']],
    ];

    /** What an operation of Cipi 6 asks of the person, beyond seeing the app: operation => abilities. */
    protected const SIX_NEEDS = [
        // What visitors did — addresses, paths: the app's logs, said another way.
        'waf.events' => ['logs'], 'waf.top' => ['logs'], 'analytics.show' => ['logs'], 'traffic.show' => ['logs'], 'secscan.errors' => ['logs'],
        // A link that signs in to WordPress as an administrator: as much as running a command in the app.
        'wp.login' => ['edit', 'run'],
    ];

    /** What an app's page may read of a feature as a whole: the engine's state, never the other apps. */
    protected const SIX_ENGINE_READS = ['waf.status', 'secscan.tools', 'optimizer.engine', 'traffic.timing', 'analytics.geo'];

    /**
     * The app this page is about, from the route. Locked: the screen takes what
     * the browser sends for its public properties, and with this one writable a
     * request could point an open page at another app of the server (4.2.0).
     */
    #[Locked]
    public string $appName;

    public ?array $app = null;

    /** @var array<int, string> */
    public array $aliases = [];

    public bool $loading = true;

    #[Url(as: 'tab', except: 'overview')]
    public string $activeTab = 'overview';

    /**
     * What the signed-in user may do on this app (view, deploy, edit, env, logs,
     * run, delete) — for the view, which shows or hides tabs and buttons with it.
     * Locked, and read again from the grants on every request (hydrate()): it is
     * never the authority. Actions ask Access through allowed(), every call to
     * the server goes through client().
     *
     * @var array<string, bool>
     */
    #[Locked]
    public array $can = [];

    // Edit form
    public string $editPhp = '';

    public string $editBranch = '';

    /** Environment label (`env`, API 1.36+). */
    public string $editEnv = AppEnv::DEFAULT;

    public string $editRepository = '';

    /** The repository is a public one that is not ours: read over https, deployed by hand. */
    public bool $editPublic = false;

    public string $editDomain = '';

    // Node fields (Node apps; the version pin also applies to Laravel builds — API 1.31+)
    public string $editNodeVersion = '';

    public string $editBuild = '';

    public string $editStart = '';

    public string $editOutput = '';

    public string $editHealthPath = '';

    public string $editNodeMode = '';

    /**
     * Directories shared between releases beyond what the type shares, one per line
     * (or with commas): public/uploads, var/data. Not for a custom app (API 1.55+).
     */
    public string $editSharedDirs = '';

    /** bluegreen | recreate: how a deploy of an app with a server of its own moves to the new release. */
    public string $editSwitch = 'bluegreen';

    public ?array $nodeInfo = null;

    /** @var list<array{major: string, version: ?string, default: bool, apps?: list<string>}> */
    public array $nodeRuntimes = [];

    /** @var list<string> The installed versions the app can be moved to (legacy ones left out). */
    public array $installedPhpVersions = [];

    /** @var list<string> Installed too, and not assignable: 7.4–8.2 on a server set up before Cipi 4.5.4. */
    public array $legacyPhpVersions = [];

    public bool $phpListUnsupported = false;

    // Aliases / WWW
    public string $newAlias = '';

    public ?array $wwwStatus = null;

    public bool $wwwUnsupported = false;

    // Basic auth
    public ?array $basicAuth = null;

    /** cipi/agent routes and basic auth (API 1.41+): {mode, public, prefix}; null when unknown. */
    public ?array $basicAuthAgent = null;

    public string $basicAuthUser = 'admin';

    public string $basicAuthPassword = '';

    public ?string $generatedPassword = null;

    // PHP functions disabled for this app (API 1.56+, Cipi 5.28.1+): {app, php, functions, suggested}
    public ?array $disableFunctions = null;

    /** Why the list could not be read (an older API or core, an app with no PHP-FPM pool). */
    public ?string $disableFunctionsError = null;

    public string $disableFunctionsInput = '';

    // .env (Laravel apps — API 1.14+)
    /** @var array<int, array{key: string, value: string}> */
    public array $envRows = [];

    /** @var array<string, string> */
    public array $envOriginal = [];

    public bool $envLoaded = false;

    public bool $envUnsupported = false;

    public string $envNewKey = '';

    /** The app's own nginx directives, as the form holds them. */
    public string $nginxConfig = '';

    /** …and as the server has them. */
    public string $nginxSaved = '';

    public bool $nginxLoaded = false;

    /** In the app's vhost right now (not while the app is suspended). */
    public bool $nginxActive = false;

    public int $nginxMaxBytes = 32768;

    /** Why the card cannot be used on this server; null when it can. */
    public ?string $nginxUnavailable = null;

    /** @var list<string> why the last text was refused, line by line */
    public array $nginxReasons = [];

    // ── the nginx page cache of the app (Cipi 5.17.0) ──

    /** As the server has it: supported, kind, enabled, active, ttl, size, clear_on_deploy, exclude, files, bytes, clear_command. */
    public ?array $pageCache = null;

    public bool $pageCacheLoaded = false;

    /** Why the tab cannot be used on this server; null when it can. */
    public ?string $pageCacheUnavailable = null;

    /** Why the last change was refused (the server's words); nothing changed. */
    public ?string $pageCacheRefused = null;

    public string $cacheTtl = '10m';

    public string $cacheSize = '256m';

    public bool $cacheClearOnDeploy = true;

    /** The app's own paths that are never cached, one per line, as the form holds them. */
    public string $cacheExclude = '';

    /** The cookies of its own that keep a request out of the cache, one per line (Cipi 5.35.0). */
    public string $cacheCookies = '';

    public ?string $cacheCookiesRefused = null;

    /** Why the last list of paths was refused (the server's words); nothing changed. */
    public ?string $cacheExcludeRefused = null;

    /** Pages to purge, as typed: one per line. */
    public string $cachePurge = '';

    public ?string $cachePurgeRefused = null;

    /** Where the pages are kept (Cipi 5.20.0): disk or memory. Sent only to a server that says it has it. */
    public string $cacheStorage = 'disk';

    // ── the WordPress object cache of the app (Cipi 5.20.0) ──

    /** As the server has it: supported, wordpress, enabled, memory, ready, config, dropin, instance, port, keys, hits, misses, hit_ratio, ram. */
    public ?array $objectCache = null;

    public bool $objectCacheLoaded = false;

    /** Why the card cannot be used on this server; null when it can. */
    public ?string $objectCacheUnavailable = null;

    /** Why the last change was refused (the server's words); nothing changed. */
    public ?string $objectCacheRefused = null;

    public string $objectCacheMemory = '64mb';

    // ── the Valkey of a Laravel app (Cipi 5.17.0), from its own page ──

    /** Its row of GET /valkey: uses (own, shared, external, none), port, instance, memory, keys. */
    public ?array $appValkey = null;

    public bool $appValkeyLoaded = false;

    public ?string $appValkeyUnavailable = null;

    // ── the PHP of an Octane app (Cipi 5.17.0) ──

    /** php, octane_php, build, frankenphp, state, restart_pending, available_php, fix. */
    public ?array $octane = null;

    public bool $octaneLoaded = false;

    public ?string $octaneUnavailable = null;

    /** The PHP version the form would put the app on. */
    public string $octanePhpTarget = '';

    /** The .env as text, while the text panel is open. */
    public string $envText = '';

    /** null (closed), `paste` (add and update from a pasted block) or `edit` (the whole file as text). */
    public ?string $envTextMode = null;

    /**
     * `edit` on the file itself: the text is the .env as the server has it —
     * comments, blank lines, spaces — and Save writes it back as typed. False
     * on a server that cannot read and write the file as text: then `edit`
     * shows the list as KEY=value lines, applied to the list as before.
     */
    public bool $envTextRaw = false;

    /** The file as it was read, to tell whether the text changed. */
    public string $envTextOriginal = '';

    public string $envNewValue = '';

    // Shared auth.json (Composer — not HTTP Basic Auth)
    public ?string $authJsonContent = null;

    public bool $authJsonLoaded = false;

    public bool $authJsonExists = false;

    public bool $authJsonUnsupported = false;

    // Artisan / app run
    public string $artisanCommand = '';

    public string $runCommand = '';

    /** @var list<string> */
    public array $runAllowedCommands = [];

    /** @var list<string> */
    public array $runNotes = [];

    public bool $runLoaded = false;

    public bool $runUnsupported = false;

    // Delete
    public bool $showDeleteModal = false;

    public string $deleteConfirmation = '';

    // HTTP healthcheck (API 1.16+)
    public array $health = [];

    public bool $healthUnsupported = false;

    public bool $healthEnabled = false;

    public string $healthUrl = '';

    public string $healthExpect = '200';

    public ?array $healthCheckResult = null;

    // Routing (API 1.31+ / Cipi ≥ 5.3.1)
    public ?array $appRedirect = null;

    /** @var list<array{from: string, to: string, code: int, keep_path: bool}> */
    public array $pathRedirects = [];

    /** @var list<array<string, mixed>> */
    public array $proxies = [];

    public bool $routingLoaded = false;

    public bool $routingUnsupported = false;

    public string $redirectTo = '';

    public string $redirectCode = '301';

    public bool $redirectKeepPath = true;

    public string $pathRedirectFrom = '';

    public string $pathRedirectTo = '';

    public string $pathRedirectCode = '301';

    public bool $pathRedirectKeepPath = true;

    public string $proxyPrefix = '';

    public string $proxyUpstream = '';

    public bool $proxyStripPrefix = false;

    public bool $proxyPreserveHost = false;

    public string $proxyTimeout = '60';

    public bool $proxyBuffering = true;

    // Deploy config (structured deploy.php options)
    public bool $deployConfigLoaded = false;

    public bool $deployConfigUnsupported = false;

    public string $dcKeepReleases = '5';

    public bool $dcMigrate = true;

    public bool $dcOptimize = true;

    public bool $dcStorageLink = true;

    public bool $dcQueueRestart = true;

    public bool $dcHorizonTerminate = false;

    public bool $dcPredeploySnapshot = false;

    public string $dcNodeBuild = '';

    public string $dcExtraArtisan = '';

    /** Seconds the frontend build of a deploy may run, and every other command (the server's numbers). */
    public string $dcBuildTimeout = '1800';

    public string $dcStepTimeout = '300';

    /** The server answered with the two clocks: only then are they shown, and sent back. */
    #[Locked]
    public bool $dcTimeouts = false;

    // Deploy audit ledger (API 1.31+ / Cipi ≥ 5.4.0)
    /** @var list<array<string, mixed>> */
    public array $auditRecords = [];

    public bool $auditLoaded = false;

    public bool $auditUnsupported = false;

    public string $auditDays = '90';

    /** @var array<int, int> index in $auditRecords → seconds that deploy took, from the deploy log banners (Cipi 5.6+) */
    public array $auditTook = [];

    /** The server has no `cipi deploy --history` (before API 1.39 / Cipi 5.9.0): durations come from deploy.log alone. */
    public bool $deployHistoryUnsupported = false;

    // Deploy in progress (API 1.37+ / Cipi ≥ 5.8.4): `cipi deploy --status`, polled while the page is open
    /** Lines of the deploy log asked for with every status read, shown live under the banner. */
    public const DEPLOY_TAIL_LINES = 15;

    /** @var array<string, mixed>|null the last status read (its tail kept apart); null before the first read */
    public ?array $deployStatus = null;

    /** The route is missing (older API), the token lacks deploy-manage, or the server's Cipi has no --status: nothing is shown or polled. */
    public bool $deployStatusUnsupported = false;

    /** @var list<string> the last lines of the deploy log while a deploy runs, waits or was left interrupted */
    public array $deployTail = [];

    // One deploy's lines of the deploy log, opened from the audit table
    public ?int $auditLogIndex = null;

    /** @var list<string> */
    public array $auditLogLines = [];

    /** The deploy is older than what the panel reads of the log (the last two pages of 1000 lines). */
    public bool $auditLogMissing = false;

    // cipi.yml (API 1.35+ / Cipi ≥ 5.6.4)
    /** @var array{app: string, file: ?string, auto: bool, valid: ?bool, in_sync: ?bool, errors: list<string>, warnings: list<string>, changes: list<array{kind: string, summary: string}>, blockers: list<string>, notes: list<string>}|null */
    public ?array $yml = null;

    /** null, or why the tab cannot be shown: `ability` (token lacks yml-view) or `server` (API or Cipi too old) */
    public ?string $ymlUnsupported = null;

    /** The server's own message when it answered 503 (Cipi too old, or the command failed). */
    public ?string $ymlUnsupportedDetail = null;

    /** Whether the sudo rule for webhook deploys is in place, as reported by the last auto-apply toggle. */
    public ?bool $ymlSudoers = null;

    /** @var array{outcome: string, applied: int, failed: int, failures: list<string>, blockers: list<string>, errors: list<string>}|null */
    public ?array $ymlLastApply = null;

    // Meilisearch / Laravel Scout (API 1.31+ / Cipi ≥ 5.2.2)
    public ?array $searchStatus = null;

    public bool $searchUnsupported = false;

    public function mount(?string $name = null): void
    {
        $this->appName = $name ?? (string) request()->route('name');

        if ($this->appName === '') {
            abort(404);
        }

        $this->ensureServerSelected();
        $this->refreshAbilities();

        // What the page asks the server before it can render goes out together
        // (CipiApiClient::prefetch): the deploy status with the overview's lists.
        $this->prefetchDeployStatus = true;
        try {
            // What is asked ahead stays until the page is ready: a section read inside does not drop it.
            CipiApiClient::held(function () {
                $this->loadApp();

                if ($this->app !== null && ! array_key_exists($this->activeTab, $this->tabs())) {
                    $this->activeTab = 'overview';
                }

                if ($this->app !== null && $this->activeTab !== 'overview') {
                    $this->loadTab($this->activeTab);
                }

                // A deploy may be running as the page opens: say so at once, not at the first poll.
                if ($this->app !== null) {
                    $this->pollDeployStatus(true);
                }
            });
        } finally {
            $this->prefetchDeployStatus = false;
            CipiApiClient::forgetPrefetched();
        }
    }

    /** Set by mount() only (not a public property: the browser cannot reach it). */
    protected bool $prefetchDeployStatus = false;

    /**
     * The GET paths the loaders of the overview are about to ask, for this
     * kind of app — exactly those, so every prefetched answer is taken.
     *
     * @return list<string|array{0: string, 1: array<string, mixed>}>
     */
    protected function overviewPaths(): array
    {
        $paths = ['/php', '/node', "/apps/{$this->appName}/health"];
        if ($this->isNodeApp($this->app ?? [])) {
            $paths[] = "/apps/{$this->appName}/node";
        }
        if ($this->isLaravelApp($this->app ?? [])) {
            $paths[] = '/search';
        }
        if ($this->prefetchDeployStatus) {
            $paths[] = ["/apps/{$this->appName}/deploy/status", ['tail' => self::DEPLOY_TAIL_LINES]];
        }
        if (($this->app['engine'] ?? '') === 'mariadb' && ($this->app['db_at'] ?? null) === null && $this->serverId !== null
            && ! \Illuminate\Support\Facades\Cache::has('cipi-gui.mysql-server.'.$this->serverId)) {
            $paths[] = '/dbs/engines'; // MariaDB or MySQL (ensureEngineServers)
        }

        return $paths;
    }

    /**
     * Every request after the first. The page's state comes back from the
     * browser: what is signed (the snapshot) is what the server last sent, but a
     * grant may have changed since. The abilities are read again from the
     * grants, and a user who can no longer view the app is out — whatever the
     * page they still have open says.
     */
    public function hydrate(): void
    {
        $this->refreshAbilities();
    }

    /** Abilities of the signed-in user on this app, as granted right now; 403 without `view`. */
    protected function refreshAbilities(): void
    {
        $this->can = Access::appAbilityMap($this->panelUser(), (int) ($this->serverId ?? 0), $this->appName);

        if (! ($this->can['view'] ?? false)) {
            abort(403, 'Your access does not include this app.');
        }
    }

    /**
     * The one way this page reaches a server: the panel's own token does the
     * work, so nothing is sent for an app the signed-in user may not view on
     * the server in use — asked of Access at the moment of the call, not taken
     * from the page.
     */
    protected function client(): CipiApiClient
    {
        if (! Access::can($this->panelUser(), 'view', (int) ($this->serverId ?? 0), $this->appName)) {
            abort(403, 'Your access does not include this app.');
        }

        return $this->serverClient();
    }

    public function loadApp(): void
    {
        $this->loading = true;
        $this->error = null;

        try {
            $data = $this->client()->showApp($this->appName);
            if (! isset($data['app'])) {
                throw new CipiApiException("App '{$this->appName}' was not found on this server.", 404);
            }
            $this->app = $this->normalizeApp($data);
            $this->aliases = $this->app['aliases'];
            $this->editPhp = $this->app['php'] !== '' ? $this->app['php'] : '8.5';
            $this->editBranch = $this->app['branch'];
            $this->editEnv = $this->app['env'];
            $this->editRepository = $this->app['repository'];
            $this->editPublic = (bool) $this->app['public_repository'];
            $this->editDomain = $this->app['domain'];
            $this->editNodeMode = (string) ($this->app['node_mode'] ?? '');
            $this->editNodeVersion = (string) ($this->app['node_version'] ?? '');
            $this->editSharedDirs = implode("\n", $this->app['shared_dirs']);
            $this->editSwitch = $this->app['switch'] ?? 'bluegreen';
            // Asked at once instead of one after the other: each is a `sudo cipi …`
            // on the server, and the page waited for their sum.
            $this->client()->prefetch($this->overviewPaths());
            if (($this->app['engine'] ?? '') === 'mariadb' && ($this->app['db_at'] ?? null) === null) {
                // MariaDB or MySQL on port 3306 (Cipi 5.13.0): known once per server.
                $this->ensureEngineServers();
            }
            $this->loadInstalledPhpVersions();
            $this->loadNodeRuntimes();
            $this->loadNodeStatus();
            $this->loadHealth();
            if ($this->isLaravelApp($this->app)) {
                $this->loadSearchStatus();
            }
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        } finally {
            $this->loading = false;
            if (! $this->prefetchDeployStatus) {
                CipiApiClient::forgetPrefetched();
            }
        }
    }

    /** @return array<string, string> */
    public function tabs(): array
    {
        $app = $this->app ?? [];
        $isLaravel = $this->isLaravelApp($app);
        $isNode = $this->isNodeApp($app);

        $can = fn (string $ability) => $this->can[$ability] ?? false;

        $tabs = ['overview' => 'Overview'];
        if ($can('view')) {
            // How the app is doing inside: scheduler, processes, databases, Valkey, the .env.
            $tabs['health'] = 'Health';
            // A screen of its own (Metrics) reads, polls and draws it.
            $tabs['metrics'] = 'Metrics';
        }
        $tabs += [
            'domains' => 'Domains & SSL',
            'routing' => 'Routing',
        ];
        if (! $isNode) {
            // The page cache — nginx answers with the page PHP made, without running PHP (not
            // OPcache, which is always on) — and, next to it, WordPress's object cache or a
            // Laravel app's own Valkey.
            $tabs['cache'] = 'Cache';
        }
        if (! $isNode && ! in_array($this->appFramework($app), ['laravel-rust', 'laravel-go'], true)) {
            // The app's php.ini values: upload and memory limits, timeouts — its own, or the server's.
            // Not for an app PHP does not run: Node, Laravel Rust, Laravel Go.
            $tabs['php'] = 'PHP';
        }
        if ($this->isOctaneApp($app)) {
            $tabs['octane'] = 'Octane';
        }
        $tabs['deploy'] = 'Deploy';
        if ($this->appCanHavePreviews($app)) {
            // A branch of the repository on a URL of its own, under the server's domain.
            $tabs['previews'] = 'Previews';
        }
        $tabs['yml'] = 'cipi.yml';
        if ($can('view')) {
            // What the release is made of: Composer, Cargo, Go, npm, WordPress — CycloneDX and SPDX.
            $tabs['sbom'] = 'SBOM';
        }
        // Every app deployed in releases has a .env of its own: WordPress, Symfony, Node and
        // Laravel Rust apps as well as Laravel ones. A custom app has none.
        if ($this->appHasEnvFile($app) && $can('env')) {
            $tabs['env'] = 'Environment';
        }
        if (! $isNode && $can('env')) {
            $tabs['authjson'] = 'Composer auth';
        }
        if ($can('view')) {
            // Cipi 6. Shield: rate limits, IP rules, blocked paths, bots and the WAF, for this app.
            $tabs['shield'] = 'Shield';
            // The Security Scanner: what is exposed, outdated or misconfigured — issues and reports.
            $tabs['scanner'] = 'Security scanner';
            // The Optimizer: what nginx sends is rewritten by rules — SEO, translations, images.
            $tabs['optimizer'] = 'Optimizer';
        }
        if ($can('view') && $can('logs')) {
            // What visitors did: requests, statuses, addresses — from the access log, and kept for months when turned on.
            $tabs['traffic'] = 'Traffic';
            $tabs['analytics'] = 'Analytics';
        }
        if ($can('view') && in_array($this->appType($app), ['wordpress', 'custom'], true)) {
            // Core, plugins and themes: what is outdated, updated with a snapshot to go back to.
            // A custom app is WordPress when its files are (the server looks for wp-load.php):
            // that is the WordPress Cipi updates itself — one made as WordPress is updated by a deploy.
            $tabs['wordpress'] = 'WordPress';
        }
        if ($can('view') && in_array($this->appType($app), ['laravel', 'symfony', 'wordpress', 'custom'], true)) {
            // Mail through SES and files on S3, on a server on EC2: Laravel, Symfony, WordPress
            // (a custom app is one when it has a wp-config.php — the server says).
            $tabs['aws'] = 'AWS';
        }
        if ($isLaravel && $can('view')) {
            // On AWS Lambda too, with Bref: a few routes (offload) or the whole app (primary).
            $tabs['serverless'] = 'Lambda';
        }
        if ($isLaravel && $can('run')) {
            $tabs['artisan'] = 'Artisan';
        }
        if ($can('run')) {
            $tabs['run'] = 'Commands';
        }
        if ($can('edit')) {
            $tabs['access'] = 'Access';
        }
        if ($can('logs')) {
            $tabs['logs'] = 'Logs';
        }

        return $tabs;
    }

    /**
     * A preview is another branch of the app's repository, made like the app:
     * for every type deployed from one. Not for a preview itself.
     *
     * @param  array<string, mixed>  $app
     */
    protected function appCanHavePreviews(array $app): bool
    {
        return $this->appType($app) !== 'custom'
            && (string) ($app['repository'] ?? '') !== ''
            && $this->appPreviewOf($app) === null;
    }

    /** The app's deploy options: every type deployed in releases has some. */
    protected function appHasDeployOptions(array $app): bool
    {
        return $this->appType($app) !== 'custom';
    }

    /**
     * Directories shared between releases can be set for every type deployed in releases,
     * on a server that says which ones it shares (API 1.55+). Not a custom app: its folder
     * is the app.
     *
     * @param  array<string, mixed>  $app
     */
    public function appTakesSharedDirs(array $app): bool
    {
        return $this->appType($app) !== 'custom' && ($app['shared_dirs_known'] ?? false) === true;
    }

    /**
     * An app with a server of its own — Node SSR, Laravel Rust, Laravel Go — on a server that
     * says how its deploys switch (API 1.55+).
     *
     * @param  array<string, mixed>  $app
     */
    public function appHasOwnServer(array $app): bool
    {
        return $this->isNodeApp($app) && ($app['node_mode'] ?? null) === 'ssr' && ($app['switch'] ?? null) !== null;
    }

    /** What every app of this type shares already, for the hint under the field. */
    public function sharedDirsDefault(array $app): string
    {
        return match ($this->appType($app)) {
            'laravel', 'laravel-rust', 'laravel-go' => 'storage/',
            'symfony' => 'var/log and var/sessions',
            'wordpress' => 'the uploads folder',
            default => 'nothing',
        };
    }

    /** @return list<string> the directories typed, one per line or with commas, cleaned */
    protected function sharedDirsList(string $text): array
    {
        $dirs = [];
        foreach (preg_split('/[\s,]+/', $text) ?: [] as $dir) {
            $dir = preg_replace('#^(\./)+#', '', rtrim(trim($dir), '/')) ?? '';
            if ($dir !== '' && ! in_array($dir, $dirs, true)) {
                $dirs[] = $dir;
            }
        }

        return $dirs;
    }

    public function setTab(string $tab): void
    {
        if (! array_key_exists($tab, $this->tabs())) {
            return;
        }

        $this->activeTab = $tab;
        $this->loadTab($tab);
    }

    /** The sections of this page are this app's, on its server ({@see ReadsTogether}). */
    protected function readsScope(): string
    {
        return ($this->currentServer()?->id ?? 0).'|'.$this->appName;
    }

    /** A section's reads, asked at once the second time ({@see ReadsTogether}). */
    protected function loadTab(string $tab): void
    {
        $this->readTogether($tab, fn () => $this->loadSection($tab));
    }

    protected function loadSection(string $tab): void
    {
        match ($tab) {
            'domains' => [$this->loadWwwStatus(), $this->loadCustomCert()],
            'routing' => [$this->loadRouting(), $this->loadNginx()],
            'cache' => [$this->loadPageCache(), $this->loadCacheExtras()],
            'php' => $this->loadPhpIni(),
            'octane' => $this->loadOctane(),
            'deploy' => $this->loadDeployTab(),
            'previews' => $this->loadPreviews(),
            'health' => $this->loadAppStatus(),
            'sbom' => $this->loadSbom(),
            'yml' => $this->loadYml(),
            'env' => $this->loadEnv(),
            'authjson' => $this->loadAuthJson(),
            'run' => $this->loadRunCommands(),
            'access' => [$this->loadBasicAuth(), $this->loadDisableFunctions()],
            'aws' => $this->loadAppAws(),
            'serverless' => $this->loadAppServerless(),
            'analytics' => $this->loadAppAnalytics(),
            'wordpress' => $this->loadAppWordpress(),
            'traffic' => $this->opsSection('traffic', ['traffic' => ['traffic.show', ['range' => $this->trafficRange, 'top' => 10]]]),
            default => isset(self::SIX_TABS[$tab]) ? $this->opsSection($tab, self::SIX_TABS[$tab]) : null,
        };
    }

    // ── Cipi 6: the operations of this app ({@see ManagesOps}) ────────

    /** WordPress, or what the server says when the app's files are not WordPress. */
    protected function loadAppWordpress(): void
    {
        $this->opsSection('wordpress', self::SIX_TABS['wordpress']);
        $why = (string) ($this->sixErrors['@wordpress'] ?? '');
        if (($this->six['@wordpress'] ?? null) === 'error' && str_contains($why, 'does not run WordPress')) {
            $this->six['wordpress'] = ['wordpress' => false];
            $this->six['@wordpress'] = 'ok';
            unset($this->sixErrors['@wordpress']);
        }
        if (($this->six['@wordpress'] ?? null) === 'error' && str_contains($why, 'WP-CLI is not installed')) {
            $this->six['wordpress'] = ['wordpress' => true, 'wp_cli' => false];
            $this->six['@wordpress'] = 'ok';
            unset($this->sixErrors['@wordpress']);
        }
    }

    /** The window the Traffic tab reads of the access log. */
    #[Locked]
    public string $trafficRange = '24h';

    public function trafficShow(string $range): void
    {
        if (! $this->allowed('view') || ! $this->allowed('logs') || ! in_array($range, ['1h', '6h', '24h', '7d', '30d'], true)) {
            return;
        }
        $this->trafficRange = $range;
        $this->opRead('traffic', 'traffic.show', ['range' => $range, 'top' => 10]);
    }

    /** The period the Analytics tab shows: kept, so a change made on the tab reads the same period again. */
    #[Locked]
    public array $analyticsPeriod = ['range' => '7d'];

    protected function loadAppAnalytics(): void
    {
        $this->opsSection('analytics', ['analytics' => ['analytics.show', $this->analyticsPeriod + ['top' => 10]]]);
        if (($this->six['@analytics'] ?? null) === 'ok') {
            // On or off, and since when: the server's list has it, and only this app's row is kept.
            $this->opsOwnRow('analyticsState', 'analytics.list', ['geo']);
        }
    }

    /** Show another period: one of the ranges, or two days. */
    public function analyticsShow(string $range = '', string $from = '', string $to = ''): void
    {
        if (! $this->allowed('view') || ! $this->allowed('logs')) {
            return;
        }
        $day = '/^\d{4}-\d{2}-\d{2}$/';
        if ($from !== '' && preg_match($day, $from) === 1 && ($to === '' || preg_match($day, $to) === 1)) {
            $this->analyticsPeriod = ['from' => $from, 'to' => $to !== '' ? $to : gmdate('Y-m-d')];
        } elseif (in_array($range, ['today', 'yesterday', '24h', '7d', '30d', '90d', '12m', '24m'], true)) {
            $this->analyticsPeriod = ['range' => $range];
        } else {
            return;
        }
        $this->opRead('analytics', 'analytics.show', $this->analyticsPeriod + ['top' => 10]);
    }


    protected function opsApp(): ?string
    {
        return $this->appName;
    }

    protected function opsReload(): void
    {
        $this->loadTab($this->activeTab);
    }

    /**
     * On an app's page an operation is about this app, and asks for an
     * ability on it: seeing it to read, Edit to change — and Logs for what
     * visitors did. Of a feature as a whole the page reads the engine's
     * state only: a list of every app of the server is the server's page.
     *
     * @param  array{method: string, path: string, level: string, job: bool, in: list<string>, what: string, secret: ?string}  $op
     */
    protected function opsMay(string $id, array $op): bool
    {
        if (! Ops::ofApp($id)) {
            return in_array($id, self::SIX_ENGINE_READS, true) && $this->allowed('view');
        }
        foreach (self::SIX_NEEDS[$id] ?? [$op['level'] === 'manage' ? 'edit' : 'view'] as $ability) {
            if (! $this->allowed($ability)) {
                return false;
            }
        }

        return true;
    }

    protected function loadDeployTab(): void
    {
        // Every app deployed in releases has deploy options: the releases kept and the two
        // clocks for all, and what its recipe can turn on or off for each type.
        if ($this->appHasDeployOptions($this->app ?? [])) {
            $this->loadDeployConfig();
        }
        // Where a push goes and whether it deploys: for whoever may edit the app.
        if ((string) ($this->app['repository'] ?? '') !== '' && $this->allowed('edit')) {
            $this->loadWebhook();
        }
        // The key the app reads its repository with: for whoever sees the app.
        if ((string) ($this->app['repository'] ?? '') !== '') {
            $this->loadDeployKey();
        }
        if (! $this->auditLoaded) {
            $this->loadDeployAudit();
        }
    }

    // ── Overview: PHP / Node / health / search ────────────────────────

    protected function loadInstalledPhpVersions(): void
    {
        $this->phpListUnsupported = false;
        $this->legacyPhpVersions = [];
        $fallback = (array) config('cipi-gui.php_versions', ['8.4', '8.5']);

        try {
            $data = $this->client()->listPhp();
            // The app keeps a legacy version it already runs on (the form shows
            // it as the current one); no app can be moved to one.
            $versions = PhpVersions::assignable($data);
            $this->legacyPhpVersions = PhpVersions::legacy($data);
            $this->installedPhpVersions = $versions !== [] || $this->legacyPhpVersions !== [] ? $versions : $fallback;
        } catch (CipiApiException $e) {
            $this->phpListUnsupported = $this->isUnsupported($e);
            $this->installedPhpVersions = $fallback;
        }
    }

    protected function loadNodeRuntimes(): void
    {
        $this->nodeRuntimes = [];

        try {
            $this->nodeRuntimes = array_values(array_filter(
                $this->client()->listNodeRuntimes(),
                fn ($item) => is_array($item) && ! empty($item['major']),
            ));
        } catch (CipiApiException $e) {
            if (! $this->isUnsupported($e)) {
                $this->handleApiError($e);
            }
        }
    }

    protected function loadNodeStatus(): void
    {
        $this->nodeInfo = null;

        if (! $this->isNodeApp($this->app ?? [])) {
            return;
        }

        try {
            $status = $this->client()->nodeStatus($this->appName);
            $this->nodeInfo = $status;
            if (! empty($status['version'])) {
                $this->editNodeVersion = (string) $status['version'];
            }
            if (! empty($status['mode'])) {
                $this->editNodeMode = (string) $status['mode'];
            }
            $this->editBuild = (string) ($status['build'] ?? '');
            $this->editStart = (string) ($status['start'] ?? '');
            $this->editOutput = (string) ($status['output'] ?? '');
            $this->editHealthPath = (string) ($status['health_path'] ?? '');
        } catch (CipiApiException $e) {
            if (! $this->isUnsupported($e)) {
                $this->handleApiError($e);
            }
        }
    }

    protected function loadHealth(): void
    {
        $this->healthUnsupported = false;
        $this->healthCheckResult = null;
        $domain = str_replace('*.', '', (string) ($this->app['domain'] ?? ''));
        $default = $domain !== '' ? 'https://'.$domain.($this->isLaravelApp($this->app ?? []) ? '/up' : '/') : '';

        try {
            $this->health = $this->client()->getAppHealth($this->appName);
            $this->healthEnabled = (bool) ($this->health['enabled'] ?? false);
            $this->healthUrl = (string) ($this->health['url'] ?? $default);
            $this->healthExpect = (string) ($this->health['expect'] ?? 200);
        } catch (CipiApiException) {
            $this->healthUnsupported = true;
            $this->health = [];
            $this->healthEnabled = false;
            $this->healthUrl = $default;
            $this->healthExpect = '200';
        }
    }

    public function saveHealth(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->validate([
            'healthUrl' => ['nullable', 'string', 'max:512', 'regex:/^https?:\/\/.+/i'],
            'healthExpect' => ['required', 'integer', 'min:100', 'max:599'],
        ], ['healthUrl.regex' => 'The URL must start with http:// or https://']);

        try {
            $url = trim($this->healthUrl);
            $this->health = $this->client()->setAppHealth($this->appName, $url !== '' ? $url : null, (int) $this->healthExpect);
            $this->healthEnabled = true;
            $this->healthCheckResult = null;
            $this->dispatch('notify', type: 'success', message: 'Healthcheck saved — probed every 5 minutes.');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    public function disableHealth(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        try {
            $this->health = $this->client()->unsetAppHealth($this->appName);
            $this->healthEnabled = false;
            $this->healthCheckResult = null;
            $this->dispatch('notify', type: 'success', message: 'Healthcheck disabled.');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    public function runHealthCheck(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        try {
            $this->healthCheckResult = $this->client()->checkAppHealth($this->appName);
            $ok = (bool) ($this->healthCheckResult['ok'] ?? false);
            $this->dispatch('notify',
                type: $ok ? 'success' : 'error',
                message: $ok
                    ? 'Healthcheck OK ('.($this->healthCheckResult['got'] ?? '').')'
                    : 'Healthcheck failed: got '.($this->healthCheckResult['got'] ?? '?').', expected '.($this->healthCheckResult['expect'] ?? '?'),
            );
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    public function saveApp(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $isNode = $this->isNodeApp($this->app ?? []);
        $this->editEnv = trim($this->editEnv);

        $rules = [
            'editBranch' => ['nullable', 'string', 'max:64'],
            'editEnv' => ['required', 'string', 'max:'.AppEnv::MAX_LENGTH, AppEnv::rule()],
            'editRepository' => ['nullable', 'string', 'max:512'],
            'editDomain' => ['nullable', 'string', 'max:255', 'regex:/^(\*\.)?([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i'],
            'editNodeVersion' => ['nullable', 'string', 'max:8'],
        ];

        if ($isNode) {
            $rules += [
                'editNodeMode' => ['required', 'in:spa,static,ssr'],
                'editBuild' => ['nullable', 'string', 'max:256'],
                'editStart' => ['nullable', 'string', 'max:256'],
                'editOutput' => ['nullable', 'string', 'max:128'],
                'editHealthPath' => ['nullable', 'string', 'max:128'],
            ];
        } else {
            $rules['editPhp'] = ['required', 'regex:/^\d+\.\d+$/'];
        }

        $this->validate($rules, [
            'editDomain.regex' => 'Enter a hostname such as app.example.com or *.example.com.',
            'editEnv.regex' => AppEnv::message(),
            'editEnv.max' => AppEnv::message(),
        ]);

        // Unchanged is always fine — an app on a legacy version keeps it while
        // its branch or domain is edited. A change has to be to a version the
        // server has and still gives to apps.
        $phpChanged = ! $isNode && $this->editPhp !== (string) $this->app['php'];
        if ($phpChanged && ($this->installedPhpVersions !== [] || $this->legacyPhpVersions !== []) && ! in_array($this->editPhp, $this->installedPhpVersions, true)) {
            $pick = $this->installedPhpVersions !== [] ? 'pick: '.implode(', ', $this->installedPhpVersions) : 'install a current version from Server → PHP';
            $this->addError('editPhp', in_array($this->editPhp, $this->legacyPhpVersions, true)
                ? 'PHP '.$this->editPhp.' is a legacy version: an app cannot be moved to it. '.ucfirst($pick).'.'
                : 'PHP '.$this->editPhp.' is not installed on this server. Install it from Server → PHP, or '.$pick.'.');

            return;
        }

        $payload = [];
        if (! $isNode && $this->editPhp !== '' && $this->editPhp !== (string) $this->app['php']) {
            $payload['php'] = $this->editPhp;
        }
        if ($this->editBranch !== (string) $this->app['branch']) {
            $payload['branch'] = $this->editBranch;
        }
        if ($this->editEnv !== (string) $this->app['env']) {
            $payload['env'] = $this->editEnv;
        }
        if ($this->editRepository !== (string) $this->app['repository']) {
            $payload['repository'] = $this->editRepository;
        }
        // Sent when it changes, and again with a new repository that is public too.
        if ($this->editPublic !== (bool) $this->app['public_repository'] || ($this->editPublic && isset($payload['repository']))) {
            if ($this->editPublic && trim($this->editRepository) === '') {
                $this->addError('editRepository', 'A public repository needs its address.');

                return;
            }
            $payload['public'] = $this->editPublic;
        }
        if ($this->editDomain !== '' && $this->editDomain !== (string) $this->app['domain']) {
            $payload['domain'] = strtolower($this->editDomain);
        }

        // node_version also pins a Laravel app's asset build to a Node major.
        $currentNodeVersion = (string) ($this->app['node_version'] ?? '');
        $nodeVersion = trim($this->editNodeVersion);
        if ($nodeVersion !== $currentNodeVersion) {
            if ($nodeVersion === '' || $nodeVersion === 'default') {
                if ($currentNodeVersion !== '') {
                    $payload['node_version'] = 'default';
                }
            } else {
                $payload['node_version'] = $nodeVersion;
            }
        }

        if ($isNode) {
            if ($this->editNodeMode !== '' && $this->editNodeMode !== (string) ($this->app['node_mode'] ?? '')) {
                $payload['node'] = $this->editNodeMode;
            }

            foreach (['build' => $this->editBuild, 'start' => $this->editStart, 'output' => $this->editOutput, 'health_path' => $this->editHealthPath] as $key => $value) {
                $value = trim($value);
                if ($value !== '' && $value !== (string) ($this->nodeInfo[$key] ?? '')) {
                    $payload[$key] = $value;
                }
            }
        }

        // The shared directories: the whole list, sent when it differs from the app's.
        if ($this->appTakesSharedDirs($this->app ?? [])) {
            $dirs = $this->sharedDirsList($this->editSharedDirs);
            foreach ($dirs as $dir) {
                if (! preg_match('#^[A-Za-z0-9_][A-Za-z0-9._/-]{0,120}$#', $dir) || str_contains($dir, '..') || str_contains($dir, '//')) {
                    $this->addError('editSharedDirs', "'{$dir}' is not a directory inside the repository: public/uploads, var/data.");

                    return;
                }
            }
            if (count($dirs) > 10) {
                $this->addError('editSharedDirs', 'At most 10 directories.');

                return;
            }
            if ($dirs !== $this->app['shared_dirs']) {
                $payload['shared_dirs'] = $dirs;
            }
        }
        if ($this->appHasOwnServer($this->app ?? []) && in_array($this->editSwitch, ['bluegreen', 'recreate'], true)
            && $this->editSwitch !== ($this->app['switch'] ?? 'bluegreen')) {
            $payload['switch'] = $this->editSwitch;
        }

        if ($payload === []) {
            $this->dispatch('notify', type: 'info', message: 'Nothing changed.');

            return;
        }

        $this->startJob('Update '.$this->appName, fn (CipiApiClient $api) => $api->editApp($this->appName, $payload));
    }

    // ── Lifecycle actions (async jobs) ────────────────────────────────

    public function suspendApp(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob('Suspend '.$this->appName, fn (CipiApiClient $api) => $api->suspendApp($this->appName));
    }

    public function unsuspendApp(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob('Unsuspend '.$this->appName, fn (CipiApiClient $api) => $api->unsuspendApp($this->appName));
    }

    public function fixPermissions(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob('Fix permissions', fn (CipiApiClient $api) => $api->fixPermissions($this->appName));
    }

    public function restartNode(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob('Restart Node (blue/green)', fn (CipiApiClient $api) => $api->nodeRestart($this->appName));
    }

    public function recreateWebhook(bool $rotateSecret = false): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob(
            $rotateSecret ? 'Recreate webhook + rotate secret' : 'Recreate webhook',
            fn (CipiApiClient $api) => $api->recreateWebhook($this->appName, $rotateSecret),
        );
    }

    public function deploy(): void
    {
        if (! $this->allowed('deploy')) {
            return;
        }

        $verbose = $this->deployVerbosity();
        $this->startJob('Deploy '.$this->appName.$this->deployVerbosityLabel(), fn (CipiApiClient $api) => $api->deploy($this->appName, $verbose));
    }

    public function rollback(): void
    {
        if (! $this->allowed('deploy')) {
            return;
        }

        $verbose = $this->deployVerbosity();
        $this->startJob('Roll back '.$this->appName.$this->deployVerbosityLabel(), fn (CipiApiClient $api) => $api->deployRollback($this->appName, $verbose));
    }

    public function unlockDeploy(): void
    {
        if (! $this->allowed('deploy')) {
            return;
        }

        $this->startJob($this->pausedCommit() !== null ? 'Resume automatic deploys' : 'Unlock deploy', fn (CipiApiClient $api) => $api->deployUnlock($this->appName));
    }

    /**
     * The commit whose automatic deploy failed (Cipi 5.13.0): the webhook does
     * not deploy it again. A new push deploys as usual; a deploy from here that
     * succeeds, or unlockDeploy(), resumes it.
     */
    public function pausedCommit(): ?string
    {
        $commit = $this->deployStatus['paused_commit'] ?? null;

        return is_string($commit) && preg_match('/^[0-9a-f]{7,64}$/', $commit) ? $commit : null;
    }

    public function installSsl(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        // An app served with a certificate of its own keeps it unless that is what is asked.
        if ($this->customCertServed()) {
            $this->dispatch('notify', type: 'info', message: 'This app is served with a certificate of your own. Use "Replace with Let\'s Encrypt" to issue one in its place.');

            return;
        }

        $this->startJob("Let's Encrypt certificate", fn (CipiApiClient $api) => $api->installSsl($this->appName));
    }

    public function forceSsl(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob('Force HTTPS', fn (CipiApiClient $api) => $api->forceSsl($this->appName));
    }

    // ── Domains: aliases + www ────────────────────────────────────────

    public function loadWwwStatus(): void
    {
        $this->wwwUnsupported = false;

        try {
            $this->wwwStatus = $this->client()->wwwStatus($this->appName);
        } catch (CipiApiException $e) {
            if ($this->isUnsupported($e)) {
                $this->wwwStatus = null;
                $this->wwwUnsupported = true;

                return;
            }

            $this->handleApiError($e);
        }
    }

    public function wwwAdd(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob('Add www/apex alias', fn (CipiApiClient $api) => $api->wwwAdd($this->appName));
    }

    public function wwwForceToRoot(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob('Redirect www → apex', fn (CipiApiClient $api) => $api->wwwForceToRoot($this->appName));
    }

    public function wwwForceFromRoot(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob('Redirect apex → www', fn (CipiApiClient $api) => $api->wwwForceFromRoot($this->appName));
    }

    public function wwwClear(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob('Clear www redirect', fn (CipiApiClient $api) => $api->wwwClear($this->appName));
    }

    public function addAlias(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->newAlias = strtolower(trim($this->newAlias));
        $this->validate(['newAlias' => ['required', 'string', 'max:255', 'regex:/^(\*\.)?([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/']], [
            'newAlias.regex' => 'Enter a hostname such as www.example.com.',
        ]);

        $alias = $this->newAlias;
        if ($this->startJob("Add alias {$alias}", fn (CipiApiClient $api) => $api->addAlias($this->appName, $alias))) {
            $this->newAlias = '';
        }
    }

    public function removeAlias(string $alias): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob("Remove alias {$alias}", fn (CipiApiClient $api) => $api->removeAlias($this->appName, $alias));
    }

    // ── Routing: app/path redirects + proxies ─────────────────────────

    // ── next to the page cache: WordPress's object cache, a Laravel app's Valkey ──

    /** What the Cache tab shows next to the page cache: for WordPress its object cache, for Laravel its Valkey. */
    protected function loadCacheExtras(): void
    {
        $app = $this->app ?? [];
        if ($this->isCustomApp($app) && ! $this->isNodeApp($app)) {
            $this->loadObjectCache();
        } elseif ($this->isLaravelApp($app)) {
            $this->loadAppValkey();
        }
    }

    public function loadObjectCache(): void
    {
        $this->objectCacheLoaded = false;
        $this->objectCacheUnavailable = null;
        $this->objectCacheRefused = null;

        try {
            $this->syncObjectCache($this->client()->objectCache($this->appName));
        } catch (CipiApiException $e) {
            $this->objectCache = null;
            $this->objectCacheUnavailable = match (true) {
                $e->getStatusCode() === 403 => 'The panel\'s token lacks the services-view and services-manage abilities: create a new one from Connections.',
                in_array($e->getStatusCode(), [404, 405, 501], true) => 'The object cache needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).',
                default => self::versionless(self::plainCliText($e->getMessage())),
            };
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function syncObjectCache(array $data): void
    {
        $this->objectCache = $data;
        $memory = is_string($data['memory'] ?? null) ? ObjectCache::memoryNormalize($data['memory']) : null;
        $this->objectCacheMemory = $memory ?? '64mb';
        $this->objectCacheRefused = null;
        $this->objectCacheLoaded = true;
    }

    /** On with the memory the form says — or, on already, its new memory (what it holds stays). */
    public function saveObjectCache(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->resetErrorBag('objectCacheMemory');
        $memory = ObjectCache::memoryNormalize($this->objectCacheMemory);
        if ($memory === null) {
            $this->addError('objectCacheMemory', 'Megabytes or gigabytes, from 16 MB to 8 GB — 64mb, 256mb, 1gb.');

            return;
        }

        $wasOn = (bool) ($this->objectCache['enabled'] ?? false);
        $this->objectCacheChange(
            fn (CipiApiClient $api) => $api->setObjectCache($this->appName, ['enabled' => true, 'memory' => $memory]),
            $wasOn ? 'Object cache: its memory is '.ObjectCache::memoryLabel($memory).' now — what it holds stays.' : 'Object cache on — a Valkey of its own, and its lines in wp-config.php.',
        );
    }

    public function disableObjectCache(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->objectCacheChange(
            fn (CipiApiClient $api) => $api->setObjectCache($this->appName, ['enabled' => false]),
            'Object cache off — its Valkey and its memory are gone; WordPress asks the database again.',
        );
    }

    /** Empty it now. Whoever may empty the page cache may empty this one. */
    public function flushObjectCache(): void
    {
        if (! $this->allowed(($this->can['deploy'] ?? false) ? 'deploy' : 'edit')) {
            return;
        }

        try {
            $data = $this->client()->flushObjectCache($this->appName);
            $keys = (int) ($data['flushed'] ?? 0);
            $this->syncObjectCache($data);
            $this->dispatch('notify', type: 'success', message: $keys === 1 ? 'Object cache emptied — 1 key.' : "Object cache emptied — {$keys} keys.");
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    /** @param  callable(CipiApiClient): array  $request */
    protected function objectCacheChange(callable $request, string $success): void
    {
        $this->objectCacheRefused = null;
        try {
            $this->syncObjectCache($request($this->client()));
            $this->dispatch('notify', type: 'success', message: $success);
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                // Refused — not WordPress, a WP_REDIS_ constant of its own, the RAM — and nothing changed.
                $this->objectCacheRefused = self::plainCliText($e->getMessage());

                return;
            }
            $this->handleApiError($e);
        }
    }

    /**
     * A Valkey instance is the server's: giving an app one, moving it back,
     * restarting it — whoever manages the server, as on its Services tab.
     */
    public function canManageValkey(): bool
    {
        return Access::canManageServer($this->panelUser(), (int) ($this->serverId ?? 0));
    }

    public function loadAppValkey(): void
    {
        $this->appValkeyLoaded = false;
        $this->appValkeyUnavailable = null;

        try {
            $data = $this->client()->valkey();
            $this->appValkey = null;
            foreach ((array) ($data['apps'] ?? []) as $row) {
                if (is_array($row) && ($row['app'] ?? null) === $this->appName) {
                    $this->appValkey = $row;
                }
            }
            $this->appValkeyLoaded = true;
        } catch (CipiApiException $e) {
            $this->appValkey = null;
            $this->appValkeyUnavailable = match (true) {
                in_array($e->getStatusCode(), [404, 405, 501], true) => 'Valkey per app needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).',
                $e->getStatusCode() === 403 => 'The panel\'s token lacks the services-view and services-manage abilities: create a new one from Connections.',
                default => self::versionless(self::plainCliText($e->getMessage())),
            };
        }
    }

    /** Give this app a Valkey of its own: its keys copied with it in maintenance mode for seconds, its workers restarted. */
    public function isolateAppValkey(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) ($this->serverId ?? 0)) || ($this->appValkey['uses'] ?? null) !== 'shared') {
            return;
        }

        $this->startJob("Valkey of its own for {$this->appName}", fn (CipiApiClient $api) => $api->valkeyIsolate($this->appName));
    }

    /** Back to the shared instance: every other app on it can read this app's cache, sessions and queues. */
    public function shareAppValkey(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) ($this->serverId ?? 0)) || ($this->appValkey['uses'] ?? null) !== 'own') {
            return;
        }

        $this->startJob("{$this->appName} back on the shared Valkey", fn (CipiApiClient $api) => $api->valkeyShare($this->appName));
    }

    public function restartAppValkey(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) ($this->serverId ?? 0)) || ($this->appValkey['uses'] ?? null) !== 'own') {
            return;
        }

        try {
            $this->client()->valkeyRestart($this->appName);
            $this->loadAppValkey();
            $this->dispatch('notify', type: 'success', message: "The Valkey of {$this->appName} was restarted.");
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    // ── nginx directives of the app ──────────────────────────────────

    /**
     * The directives are nginx configuration: a wrong line takes the site down,
     * and they sit next to every other app's. So they are for whoever manages
     * the server, not for an ability on one app.
     */
    public function canManageNginx(): bool
    {
        return Access::canManageServer($this->panelUser(), (int) ($this->serverId ?? 0));
    }

    public function loadNginx(): void
    {
        $this->nginxLoaded = false;
        $this->nginxUnavailable = null;
        $this->nginxReasons = [];
        if (! $this->canManageNginx()) {
            return;
        }

        try {
            $this->syncNginx($this->client()->showNginx($this->appName));
        } catch (CipiApiException $e) {
            $this->nginxUnavailable = match (true) {
                $e->getStatusCode() === 403 => 'The panel\'s token lacks the nginx-view and nginx-manage abilities: create a new one from Connections.',
                in_array($e->getStatusCode(), [404, 405, 501], true) => 'Editing nginx directives needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).',
                default => self::versionless(self::plainCliText($e->getMessage())),
            };
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function syncNginx(array $data): void
    {
        $this->nginxSaved = is_string($data['config'] ?? null) ? $data['config'] : '';
        $this->nginxConfig = $this->nginxSaved;
        $this->nginxActive = (bool) ($data['active'] ?? false);
        $this->nginxMaxBytes = is_numeric($data['max_bytes'] ?? null) && (int) $data['max_bytes'] > 0 ? (int) $data['max_bytes'] : 32768;
        $this->nginxReasons = [];
        $this->nginxLoaded = true;
    }

    public function saveNginx(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) ($this->serverId ?? 0))) {
            return;
        }

        $this->nginxReasons = [];
        $config = str_replace(["\r\n", "\r"], "\n", $this->nginxConfig);
        if (strlen($config) > $this->nginxMaxBytes) {
            $this->nginxReasons = ['The directives are too long ('.intdiv($this->nginxMaxBytes, 1024).' KB at most).'];

            return;
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $config)) {
            $this->nginxReasons = ['The directives hold a control character.'];

            return;
        }

        try {
            $empty = trim($config) === '';
            $this->syncNginx($empty ? $this->client()->resetNginx($this->appName) : $this->client()->updateNginx($this->appName, $config));
            $this->dispatch('notify', type: 'success', message: $empty ? 'nginx directives removed.' : 'nginx directives saved — nginx reloaded with them.');
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                // The text was refused — by the subset the API takes, or by nginx -t — and nothing changed.
                $reasons = $e->getDetails()['reasons'] ?? [];
                $this->nginxReasons = array_slice(array_map(fn ($r) => self::plainCliText((string) $r), $reasons ?: [$e->getMessage()]), 0, 25);

                return;
            }
            $this->handleApiError($e);
        }
    }

    public function resetNginx(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) ($this->serverId ?? 0))) {
            return;
        }

        try {
            $this->syncNginx($this->client()->resetNginx($this->appName));
            $this->dispatch('notify', type: 'success', message: 'nginx directives removed.');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    // ── Page cache: nginx answers with the page PHP made ──────────────

    public function loadPageCache(): void
    {
        $this->pageCacheLoaded = false;
        $this->pageCacheUnavailable = null;
        $this->pageCacheRefused = null;

        try {
            $this->syncPageCache($this->client()->pageCache($this->appName));
        } catch (CipiApiException $e) {
            $this->pageCache = null;
            $this->pageCacheUnavailable = match (true) {
                $e->getStatusCode() === 403 => 'The panel\'s token lacks the nginx-view and nginx-manage abilities: create a new one from Connections.',
                in_array($e->getStatusCode(), [404, 405, 501], true) => 'The page cache needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).',
                default => self::versionless(self::plainCliText($e->getMessage())),
            };
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function syncPageCache(array $data): void
    {
        $this->pageCache = $data;
        $this->cacheTtl = is_string($data['ttl'] ?? null) && $data['ttl'] !== '' ? $data['ttl'] : '10m';
        $this->cacheSize = is_string($data['size'] ?? null) && $data['size'] !== '' ? $data['size'] : '256m';
        $this->cacheClearOnDeploy = (bool) ($data['clear_on_deploy'] ?? true);
        $this->cacheExclude = implode("\n", PageCache::excludes($data));
        $this->cacheCookies = implode("\n", PageCache::cookies($data));
        $this->cacheCookiesRefused = null;
        $this->cacheStorage = is_string($data['storage'] ?? null) && PageCache::storageValid($data['storage']) ? $data['storage'] : 'disk';
        $this->pageCacheRefused = null;
        $this->cacheExcludeRefused = null;
        $this->pageCacheLoaded = true;
    }

    /** Turn the cache on with what the form says, or — on already — change it. */
    public function savePageCache(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->resetErrorBag(['cacheTtl', 'cacheSize']);
        $this->cacheTtl = strtolower(trim($this->cacheTtl));
        $this->cacheSize = strtolower(trim($this->cacheSize));
        if (! PageCache::ttlValid($this->cacheTtl)) {
            $this->addError('cacheTtl', 'A number and s, m, h or d — 30s, 10m, 1h, 7d. Thirty days at most.');

            return;
        }
        if (! PageCache::sizeValid($this->cacheSize)) {
            $this->addError('cacheSize', 'Megabytes or gigabytes, from 16m to 100g — 256m, 2g.');

            return;
        }

        $payload = ['enabled' => true, 'ttl' => $this->cacheTtl, 'size' => $this->cacheSize, 'clear_on_deploy' => $this->cacheClearOnDeploy];
        // Only to a server that says where its pages are: an older one would not know the field.
        if ($this->pageCacheHasStorage()) {
            if (! PageCache::storageValid($this->cacheStorage)) {
                $this->addError('cacheStorage', 'On disk or in memory.');

                return;
            }
            $payload['storage'] = $this->cacheStorage;
        }
        $wasOn = (bool) ($this->pageCache['enabled'] ?? false);
        $wasMemory = ($this->pageCache['storage'] ?? 'disk') === 'memory';
        $this->pageCacheChange(
            $payload,
            match (true) {
                ! $wasOn => 'Page cache on — nginx keeps the pages PHP makes from now'.(($payload['storage'] ?? 'disk') === 'memory' ? ', in memory.' : '.'),
                ($payload['storage'] ?? null) === 'memory' && ! $wasMemory => 'Page cache in memory now — a tmpfs of its own; it fills again as pages are asked for.',
                ($payload['storage'] ?? null) === 'disk' && $wasMemory => 'Page cache back on disk — its memory was freed.',
                default => 'Page cache updated — nginx reloaded with it.',
            },
        );
    }

    /** The server keeps the pages on disk or in memory (Cipi 5.20.0+). */
    public function pageCacheHasStorage(): bool
    {
        return is_array($this->pageCache) && array_key_exists('storage', $this->pageCache);
    }

    public function disablePageCache(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->pageCacheChange(['enabled' => false], 'Page cache off — its pages were deleted, every request runs PHP again.');
    }

    /**
     * The paths of its own the app keeps out of its cache: the whole list, as
     * the form has it. With the cache off the server keeps it for later.
     */
    public function saveCacheExclude(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->resetErrorBag('cacheExclude');
        $this->cacheExcludeRefused = null;
        $paths = PageCache::excludeParse($this->cacheExclude);
        if ($error = PageCache::excludeError($paths)) {
            $this->addError('cacheExclude', $error);

            return;
        }

        try {
            $this->syncPageCache($this->client()->setPageCacheExclude($this->appName, $paths));
            $this->dispatch('notify', type: 'success', message: match (true) {
                $paths === [] => 'No path of its own any more — the rules of every app stay.',
                (bool) ($this->pageCache['enabled'] ?? false) => 'Paths saved — nginx reloaded with them.',
                default => 'Paths saved — they apply when the page cache is turned on.',
            });
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                // Refused — a path, or nginx -t — and nothing changed.
                $this->cacheExcludeRefused = self::plainCliText($e->getMessage());

                return;
            }
            $this->handleApiError($e);
        }
    }

    /**
     * The cookies of its own that keep a request out of the app's cache: the
     * whole list, as the form has it. A visitor who sends one reaches PHP;
     * the others keep the cached page. With the cache off the server keeps
     * the list for later.
     */
    public function saveCacheCookies(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->resetErrorBag('cacheCookies');
        $this->cacheCookiesRefused = null;
        $names = PageCache::cookiesParse($this->cacheCookies);
        if ($error = PageCache::cookiesError($names)) {
            $this->addError('cacheCookies', $error);

            return;
        }

        try {
            $this->syncPageCache($this->client()->setPageCacheCookies($this->appName, $names));
            $this->dispatch('notify', type: 'success', message: match (true) {
                $names === [] => 'No cookie of its own any more — the rules of every app stay.',
                (bool) ($this->pageCache['enabled'] ?? false) => 'Cookies saved — nginx reloaded with them.',
                default => 'Cookies saved — they apply when the page cache is turned on.',
            });
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                // Refused — a name, or nginx -t — and nothing changed.
                $this->cacheCookiesRefused = self::plainCliText($e->getMessage());

                return;
            }
            $this->handleApiError($e);
        }
    }

    /** @param  array<string, mixed>  $payload */
    protected function pageCacheChange(array $payload, string $success): void
    {
        $this->pageCacheRefused = null;
        try {
            $this->syncPageCache($this->client()->setPageCache($this->appName, $payload));
            $this->dispatch('notify', type: 'success', message: $success);
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                // Refused — a value, the kind of app, or nginx -t — and nothing changed.
                $this->pageCacheRefused = self::plainCliText($e->getMessage());

                return;
            }
            $this->handleApiError($e);
        }
    }

    /** Delete every cached page now. Whoever may deploy the app may empty its cache: a deploy does. */
    public function clearPageCache(): void
    {
        // One of the two is enough; the one the user has is the one asked of Access.
        if (! $this->allowed(($this->can['deploy'] ?? false) ? 'deploy' : 'edit')) {
            return;
        }

        try {
            $data = $this->client()->clearPageCache($this->appName);
            $cleared = (int) ($data['cleared'] ?? 0);
            $this->syncPageCache($data);
            $this->dispatch('notify', type: 'success', message: $cleared === 1 ? 'Page cache emptied — 1 page.' : "Page cache emptied — {$cleared} pages.");
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    /**
     * Purge some pages, not all: those typed, on every domain of the app.
     * Whoever may empty the cache may purge some of it.
     */
    public function purgePageCache(): void
    {
        if (! $this->allowed(($this->can['deploy'] ?? false) ? 'deploy' : 'edit')) {
            return;
        }
        $this->resetErrorBag('cachePurge');
        $this->cachePurgeRefused = null;
        $pages = PageCache::purgeParse($this->cachePurge);
        if ($error = PageCache::purgeError($pages)) {
            $this->addError('cachePurge', $error);

            return;
        }

        try {
            $data = $this->client()->purgePageCache($this->appName, $pages);
            $files = (int) ($data['purged'] ?? 0);
            $this->cachePurge = '';
            $this->dispatch('notify', type: 'success', message: match (true) {
                ! ($data['enabled'] ?? true) => 'The page cache is off — nothing to purge.',
                $files === 0 => count($pages) === 1 ? 'That page was not in the cache — nothing to purge.' : 'None of those pages was in the cache — nothing to purge.',
                default => sprintf('Purged %d cached file%s for %d page%s — the rest of the cache stays.', $files, $files === 1 ? '' : 's', count($pages), count($pages) === 1 ? '' : 's'),
            });
            $this->loadPageCache();
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                $this->cachePurgeRefused = self::plainCliText($e->getMessage());

                return;
            }
            if (in_array($e->getStatusCode(), [404, 405], true) || str_contains($e->getMessage(), '5.18')) {
                $this->cachePurgeRefused = 'Purging some pages needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update). Empty the cache now still works.';

                return;
            }
            $this->handleApiError($e);
        }
    }

    // ── Octane: the PHP that answers requests, the PHP that runs the rest ──

    public function loadOctane(): void
    {
        $this->octaneLoaded = false;
        $this->octaneUnavailable = null;
        if ($this->installedPhpVersions === []) {
            $this->loadInstalledPhpVersions();
        }

        try {
            $this->octane = $this->client()->octane($this->appName);
            $current = (string) ($this->octane['php'] ?? '');
            if ($this->octanePhpTarget === '' || ! in_array($this->octanePhpTarget, $this->installedPhpVersions, true)) {
                $this->octanePhpTarget = $current;
            }
            $this->octaneLoaded = true;
        } catch (CipiApiException $e) {
            $this->octane = null;
            $this->octaneUnavailable = match (true) {
                $e->getStatusCode() === 403 => 'The panel\'s token lacks the php-view and php-manage abilities: create a new one from Connections.',
                in_array($e->getStatusCode(), [404, 405, 501], true) => 'Managing Octane from the panel needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).',
                default => self::versionless(self::plainCliText($e->getMessage())),
            };
        }
    }

    /** The PHP minor inside the FrankenPHP build ("8.6" of "8.6.0"), or null. */
    public function octaneBuildMinor(): ?string
    {
        return preg_match('/^(\d+\.\d+)/', (string) ($this->octane['octane_php'] ?? ''), $m) === 1 ? $m[1] : null;
    }

    /** Octane and the server's PHP on one version, by its number. */
    public function switchOctanePhp(?string $version = null): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $version = trim((string) ($version ?? $this->octanePhpTarget));
        if (preg_match('/^\d\.\d$/', $version) !== 1) {
            $this->addError('octanePhpTarget', 'Choose a PHP version.');

            return;
        }
        if ($this->installedPhpVersions !== [] && ! in_array($version, $this->installedPhpVersions, true)) {
            $this->addError('octanePhpTarget', "PHP {$version} is not installed on this server — install it from Server → PHP first.");

            return;
        }
        $this->resetErrorBag('octanePhpTarget');
        $this->octanePhpTarget = $version;

        $this->startJob("Octane on PHP {$version}", fn (CipiApiClient $api) => $api->octanePhp($this->appName, $version));
    }

    public function restartOctane(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob('Restart Octane', fn (CipiApiClient $api) => $api->octaneRestart($this->appName));
    }

    /** The newest FrankenPHP build on the PHP the app already has — never another PHP. */
    public function upgradeOctaneBuild(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob('Update the FrankenPHP build', fn (CipiApiClient $api) => $api->frankenphpUpgrade($this->appName));
    }

    public function loadRouting(): void
    {
        $this->routingUnsupported = false;

        try {
            $this->syncRedirects($this->client()->listRedirects($this->appName));
            $this->syncProxies($this->client()->listProxies($this->appName));
            $this->routingLoaded = true;
        } catch (CipiApiException $e) {
            if ($this->isUnsupported($e)) {
                $this->routingUnsupported = true;

                return;
            }

            $this->handleApiError($e);
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function syncRedirects(array $data): void
    {
        $this->appRedirect = is_array($data['redirect'] ?? null) ? $data['redirect'] : null;
        $this->pathRedirects = is_array($data['redirects'] ?? null) ? array_values($data['redirects']) : [];

        if ($this->appRedirect !== null) {
            $this->redirectTo = (string) ($this->appRedirect['to'] ?? '');
            $this->redirectCode = (string) ($this->appRedirect['code'] ?? 301);
            $this->redirectKeepPath = (bool) ($this->appRedirect['keep_path'] ?? true);
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function syncProxies(array $data): void
    {
        $this->proxies = is_array($data['proxies'] ?? null) ? array_values($data['proxies']) : [];
    }

    public function saveAppRedirect(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->validate([
            'redirectTo' => ['required', 'string', 'max:2048', 'regex:/^https?:\/\//i'],
            'redirectCode' => ['required', 'in:301,302,307,308'],
        ], ['redirectTo.regex' => 'Use an absolute URL starting with https://']);

        $this->routingCall(
            fn (CipiApiClient $api) => $this->syncRedirects($api->setAppRedirect($this->appName, trim($this->redirectTo), (int) $this->redirectCode, $this->redirectKeepPath)),
            'Whole-app redirect saved.',
        );
    }

    public function toggleAppRedirect(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $enabled = (bool) ($this->appRedirect['enabled'] ?? false);

        $this->routingCall(
            fn (CipiApiClient $api) => $this->syncRedirects($enabled ? $api->disableAppRedirect($this->appName) : $api->enableAppRedirect($this->appName)),
            $enabled ? 'Redirect disabled — the app serves traffic again.' : 'Redirect enabled.',
        );
    }

    public function removeAppRedirect(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->routingCall(function (CipiApiClient $api) {
            $this->syncRedirects($api->unsetAppRedirect($this->appName));
            $this->redirectTo = '';
            $this->redirectCode = '301';
            $this->redirectKeepPath = true;
        }, 'Whole-app redirect removed.');
    }

    public function addPathRedirect(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->validate([
            'pathRedirectFrom' => ['required', 'string', 'max:512', 'regex:/^\//'],
            'pathRedirectTo' => ['required', 'string', 'max:2048'],
            'pathRedirectCode' => ['required', 'in:301,302,307,308'],
        ], ['pathRedirectFrom.regex' => 'The path starts with /']);

        $this->routingCall(function (CipiApiClient $api) {
            $this->syncRedirects($api->addPathRedirect($this->appName, trim($this->pathRedirectFrom), trim($this->pathRedirectTo), (int) $this->pathRedirectCode, $this->pathRedirectKeepPath));
            $this->reset(['pathRedirectFrom', 'pathRedirectTo', 'pathRedirectCode', 'pathRedirectKeepPath']);
        }, 'Path redirect saved.');
    }

    public function removePathRedirect(string $from): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->routingCall(fn (CipiApiClient $api) => $this->syncRedirects($api->removePathRedirect($this->appName, $from)), 'Path redirect removed.');
    }

    public function addProxy(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->validate([
            'proxyPrefix' => ['required', 'string', 'max:512', 'regex:/^\//'],
            'proxyUpstream' => ['required', 'string', 'max:2048', 'regex:/^https?:\/\//i'],
            'proxyTimeout' => ['required', 'integer', 'min:1', 'max:3600'],
        ], ['proxyPrefix.regex' => 'The prefix starts with /', 'proxyUpstream.regex' => 'Use an http:// or https:// upstream URL']);

        $this->routingCall(function (CipiApiClient $api) {
            $this->syncProxies($api->addProxy($this->appName, [
                'prefix' => trim($this->proxyPrefix),
                'upstream' => trim($this->proxyUpstream),
                'strip_prefix' => $this->proxyStripPrefix,
                'preserve_host' => $this->proxyPreserveHost,
                'timeout' => (int) $this->proxyTimeout,
                'buffering' => $this->proxyBuffering,
            ]));
            $this->reset(['proxyPrefix', 'proxyUpstream', 'proxyStripPrefix', 'proxyPreserveHost', 'proxyTimeout', 'proxyBuffering']);
        }, 'Proxy saved.');
    }

    public function removeProxy(string $prefix): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->routingCall(fn (CipiApiClient $api) => $this->syncProxies($api->removeProxy($this->appName, $prefix)), 'Proxy removed.');
    }

    /** @param  callable(CipiApiClient): mixed  $call */
    protected function routingCall(callable $call, string $success): void
    {
        try {
            $call($this->client());
            $this->dispatch('notify', type: 'success', message: $success);
            $this->loadApp();
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    // ── Deploy config + audit ─────────────────────────────────────────

    public function loadDeployConfig(): void
    {
        $this->deployConfigUnsupported = false;

        if (! $this->appHasDeployOptions($this->app ?? [])) {
            $this->deployConfigUnsupported = true;

            return;
        }

        try {
            $this->syncDeployConfig($this->client()->showDeployConfig($this->appName));
            $this->deployConfigLoaded = true;
        } catch (CipiApiException $e) {
            if ($this->isUnsupported($e) || $e->getStatusCode() === 422) {
                $this->deployConfigUnsupported = true;

                return;
            }

            $this->handleApiError($e);
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function syncDeployConfig(array $data): void
    {
        $this->dcKeepReleases = (string) ($data['keep_releases'] ?? 5);
        $this->dcMigrate = (bool) ($data['migrate'] ?? true);
        $this->dcOptimize = (bool) ($data['optimize'] ?? true);
        $this->dcStorageLink = (bool) ($data['storage_link'] ?? true);
        $this->dcQueueRestart = (bool) ($data['queue_restart'] ?? true);
        $this->dcHorizonTerminate = (bool) ($data['horizon_terminate'] ?? false);
        $this->dcPredeploySnapshot = (bool) ($data['predeploy_snapshot'] ?? false);
        $this->dcNodeBuild = (string) ($data['node_build'] ?? '');
        $extra = is_array($data['extra_artisan'] ?? null) ? $data['extra_artisan'] : [];
        $this->dcExtraArtisan = implode("\n", array_map('strval', $extra));
        $this->dcTimeouts = is_numeric($data['build_timeout'] ?? null) && is_numeric($data['step_timeout'] ?? null);
        $this->dcBuildTimeout = (string) (int) ($data['build_timeout'] ?? 1800);
        $this->dcStepTimeout = (string) (int) ($data['step_timeout'] ?? 300);
    }

    public function saveDeployConfig(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $type = $this->appType($this->app ?? []);
        $this->dcNodeBuild = trim($this->dcNodeBuild);
        $this->validate([
            'dcKeepReleases' => ['required', 'integer', 'min:1', 'max:20'],
            'dcNodeBuild' => ['nullable', 'string', BuildCommand::rule()],
        ] + ($this->dcTimeouts ? [
            'dcBuildTimeout' => ['required', 'integer', 'min:60', 'max:3600'],
            'dcStepTimeout' => ['required', 'integer', 'min:60', 'max:1800'],
        ] : []), [], ['dcBuildTimeout' => 'build time limit', 'dcStepTimeout' => 'step time limit', 'dcKeepReleases' => 'releases to keep']);

        // What each recipe takes, and nothing else: the server refuses the whole save for an
        // option the type does not have. Artisan hooks are Laravel's; a Node and a Laravel Rust
        // app have their build command on the Node tab; WordPress has no migrations.
        $payload = ['keep_releases' => (int) $this->dcKeepReleases, 'predeploy_snapshot' => $this->dcPredeploySnapshot];
        if ($type === 'laravel') {
            $payload += [
                'migrate' => $this->dcMigrate,
                'optimize' => $this->dcOptimize,
                'storage_link' => $this->dcStorageLink,
                'queue_restart' => $this->dcQueueRestart,
                'horizon_terminate' => $this->dcHorizonTerminate,
                'node_build' => $this->dcNodeBuild,
                'extra_artisan' => array_values(array_filter(array_map('trim', explode("\n", $this->dcExtraArtisan)))),
            ];
        }
        if (in_array($type, ['symfony', 'laravel-rust', 'laravel-go'], true)) {
            $payload['migrate'] = $this->dcMigrate;
        }
        if (in_array($type, ['wordpress', 'symfony'], true)) {
            $payload['node_build'] = $this->dcNodeBuild;
        }
        // Only to a server that knows them: an older one would refuse the whole save.
        if ($this->dcTimeouts) {
            $payload += ['build_timeout' => (int) $this->dcBuildTimeout, 'step_timeout' => (int) $this->dcStepTimeout];
        }

        try {
            $data = $this->client()->updateDeployConfig($this->appName, $payload);
            $this->syncDeployConfig($data);
            $this->dispatch('notify', type: 'success', message: 'Deploy options saved — deploy.php regenerated.');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    public function updatedAuditDays(): void
    {
        $this->loadDeployAudit();
    }

    public function loadDeployAudit(): void
    {
        $this->auditUnsupported = false;

        $days = max(1, min(3650, (int) $this->auditDays ?: 90));
        $this->auditDays = (string) $days;

        try {
            $data = $this->client()->deployAudit($this->appName, $days);
            $records = is_array($data['records'] ?? null) ? $data['records'] : [];
            $this->auditRecords = array_reverse(array_values($records)); // newest first
            $this->auditTook = $this->auditRecords === [] ? [] : DeployLog::match($this->auditRecords, $this->deployLogBanners());
            $this->auditLoaded = true;
        } catch (CipiApiException $e) {
            if ($this->isUnsupported($e) || $e->getStatusCode() === 503) {
                $this->auditUnsupported = true;

                return;
            }

            $this->handleApiError($e);
        }
    }

    /**
     * How long each deploy took. The ledger has no duration of its own; Cipi
     * 5.6+ writes one per deploy to the deploy log, in its end banner.
     *
     * On API 1.39+ / Cipi 5.9.0+ the banners come from `cipi deploy --history`,
     * which reads the rotated logs too. Before that the panel read deploy.log
     * itself — and that file is rotated every night, so a deploy kept its time
     * until the first rotation only: one started by a Git push, looked at the
     * day after, never showed any. That reading is still what an older server
     * gets (the most recent 1000 lines of today's file).
     *
     * @return list<array{event: string, release: string, seconds: int}>
     */
    protected function deployLogBanners(): array
    {
        return $this->deployHistoryBanners() ?? DeployLog::banners($this->deployLogPages()['lines']);
    }

    /** @return list<array{event: string, release: string, seconds: int}>|null null when the server has no deploy history */
    protected function deployHistoryBanners(): ?array
    {
        if ($this->deployHistoryUnsupported) {
            return null;
        }

        try {
            $runs = $this->client()->deployHistory($this->appName, 500);
        } catch (CipiApiException) {
            $runs = null;
        }

        if ($runs === null) {
            $this->deployHistoryUnsupported = true;

            return null;
        }

        return DeployLog::bannersFromRuns($runs);
    }

    /**
     * The newest lines of the deploy log, oldest first: page 1 of the API's log
     * reader is the last 1000 lines, page 2 the 1000 before those. $pages > 1 reads
     * further back when the log has that much.
     *
     * @return array{lines: list<string>, total_pages: int}
     */
    protected function deployLogPages(int $pages = 1): array
    {
        $lines = [];
        $totalPages = 1;

        for ($page = 1; $page <= $pages && $page <= $totalPages; $page++) {
            try {
                $data = $this->client()->appLogs($this->appName, ['type' => 'deploy', 'per_page' => 1000, 'page' => $page]);
            } catch (CipiApiException) {
                break;
            }

            $older = [];
            foreach ((array) ($data['files'] ?? []) as $file) {
                if (! is_array($file) || ! is_array($file['lines'] ?? null)) {
                    continue;
                }
                $totalPages = max($totalPages, (int) ($file['total_pages'] ?? 1));
                foreach ($file['lines'] as $line) {
                    if (is_string($line)) {
                        $older[] = $line;
                    }
                }
            }
            $lines = array_merge($older, $lines);
        }

        return ['lines' => $lines, 'total_pages' => $totalPages];
    }

    /**
     * The lines of one deploy of the audit table — from its start banner to the
     * post-deploy steps, cipi.yml apply and healthcheck verdict that follow its end
     * banner — in a modal. The last 1000 lines of the log usually hold it; when
     * they do not, the 1000 before them are read too.
     */
    public function showAuditLog(int $index): void
    {
        if (! $this->allowed('logs')) {
            return;
        }
        if (! isset($this->auditRecords[$index])) {
            return;
        }

        $this->auditLogIndex = $index;
        $this->auditLogLines = [];
        $this->auditLogMissing = false;

        $pages = $this->deployLogPages();
        $sections = DeployLog::sections($pages['lines']);
        $matched = DeployLog::matchIndexes($this->auditRecords, $sections);
        if (! isset($matched[$index]) && $pages['total_pages'] > 1) {
            $pages = $this->deployLogPages(2);
            $sections = DeployLog::sections($pages['lines']);
            $matched = DeployLog::matchIndexes($this->auditRecords, $sections);
        }

        if (isset($matched[$index])) {
            $this->auditLogLines = DeployLog::slice($pages['lines'], $sections[$matched[$index]]);
        } else {
            $this->auditLogMissing = true;
        }
    }

    public function closeAuditLog(): void
    {
        $this->auditLogIndex = null;
        $this->auditLogLines = [];
        $this->auditLogMissing = false;
    }

    /**
     * The last published deploy's time and the average over the loaded ledger.
     *
     * @return array{last: int, average: int, count: int}|null
     */
    public function deployTimes(): ?array
    {
        $seconds = [];
        foreach ($this->auditRecords as $index => $record) {
            if (($record['event'] ?? '') === 'published' && isset($this->auditTook[$index])) {
                $seconds[] = $this->auditTook[$index];
            }
        }

        if ($seconds === []) {
            return null;
        }

        return ['last' => $seconds[0], 'average' => (int) round(array_sum($seconds) / count($seconds)), 'count' => count($seconds)];
    }

    // ── Deploy in progress — whoever started it ───────────────────────

    /**
     * `cipi deploy <app> --status` through the API (1.37+ / Cipi ≥ 5.8.4): whether a
     * deploy is running right now — started by the panel, `cipi deploy`, a Git push
     * through the webhook or a rollback — waiting for the webhook's per-minute
     * cron, or left interrupted. Polled while the page is open. When a run the
     * panel did not start ends, the page says how it went and reloads as it does
     * after one of its own jobs. $quiet reads the status without reporting a run
     * that ended (the page opening; a panel job that just reported it itself).
     */
    public function pollDeployStatus(bool $quiet = false): void
    {
        if ($this->deployStatusUnsupported || $this->app === null) {
            return;
        }

        try {
            $status = $this->client()->deployStatus($this->appName, self::DEPLOY_TAIL_LINES);
        } catch (CipiApiException $e) {
            // No route (older API), a token without deploy-manage, or a 503 from a
            // server whose Cipi has no --status yet: the feature is simply off. A
            // connection failure is transient and keeps what was shown.
            if ($this->isUnsupported($e) || ($e->getStatusCode() === 503 && ! isset($e->getDetails()['connection']))) {
                $this->deployStatusUnsupported = true;
                $this->deployStatus = null;
                $this->deployTail = [];
            }

            return;
        }

        $previous = $this->deployStatus;
        $tail = [];
        foreach ((array) ($status['tail'] ?? []) as $line) {
            if (is_string($line)) {
                $tail[] = $line;
            }
        }
        unset($status['tail']);

        $this->deployStatus = $status;
        $this->deployTail = $this->deployBanner() !== null ? $tail : [];

        if (! $quiet && $previous !== null && self::deployActiveIn($previous) && ! self::deployActiveIn($status)) {
            $this->onExternalDeployFinished($previous, $status);
        }
    }

    /**
     * The overlay of a running job follows its output. A deploy has a second
     * source: the last lines of deploy.log, which the page already reads for
     * the banner — so the overlay of a deploy is live on a server whose API
     * (1.37 to 1.43) does not give a running job's output yet.
     *
     * @return list<string>
     */
    public function jobLiveLines(): array
    {
        $lines = $this->jobOutputLines();
        if ($lines === [] && $this->jobRunning && $this->activeJobType === 'app-deploy' && $this->deployActive()) {
            return array_values(array_map('strval', $this->deployTail));
        }

        return $lines;
    }

    /** A deploy is running or about to: the buttons that would collide with it are off. */
    public function deployActive(): bool
    {
        return $this->deployStatus !== null && self::deployActiveIn($this->deployStatus);
    }

    /** @param  array<string, mixed>  $status */
    protected static function deployActiveIn(array $status): bool
    {
        return in_array($status['state'] ?? null, ['running', 'queued'], true);
    }

    /**
     * What the banner under the header says while a deploy runs, waits or was left
     * interrupted; null when idle or unknown.
     *
     * @return array{state: string, variant: string, title: string, detail: string, started_text: string, trigger: ?string, branch: string, from_release: string, started: ?Carbon, elapsed: ?int}|null
     */
    public function deployBanner(): ?array
    {
        $status = $this->deployStatus;
        if ($status === null) {
            return null;
        }

        $state = (string) ($status['state'] ?? 'idle');
        if (! in_array($state, ['running', 'queued', 'interrupted'], true)) {
            return null;
        }

        $current = is_array($status['current'] ?? null) ? $status['current'] : [];
        $trigger = is_string($current['trigger'] ?? null) && $current['trigger'] !== '' ? $current['trigger'] : null;
        $by = DeployLog::triggerLabel($trigger);
        $branch = (string) ($current['branch'] ?? '');
        $from = (string) ($current['from_release'] ?? '');
        $started = null;
        if (is_string($current['started_at'] ?? null) && $current['started_at'] !== '') {
            try {
                $started = Clock::local($current['started_at']);
            } catch (\Throwable) {
                $started = null;
            }
        }
        $elapsed = is_numeric($current['elapsed'] ?? null) ? max(0, (int) $current['elapsed']) : null;

        $title = match ($state) {
            'queued' => 'Deploy queued — a push was received',
            'interrupted' => 'The last deploy did not finish — started by '.$by,
            default => ($trigger === 'rollback' ? 'Rolling back' : 'Deploying').' — started by '.$by,
        };
        $detail = match (true) {
            $state === 'queued' => 'The webhook accepted it; the per-minute cron on the server starts it within a minute.',
            $state === 'interrupted' => 'Nothing is running it any more — a reboot, a killed process. Check the log below; if the lock it left behind is stuck, unlock it.',
            ($status['phase'] ?? null) === 'post-deploy' => 'The new release is live. The post-deploy steps, cipi.yml and the healthcheck are running.',
            default => 'Deployer is building the release: checkout, dependencies, build, migrations.'
                .($from !== '' && $from !== 'none' ? " Release {$from} stays live until the new one is ready." : ''),
        };

        $startedText = '';
        if ($started !== null) {
            $startedText = 'Started '.$started->format('H:i:s').($state === 'interrupted' ? ' on '.$started->format('Y-m-d') : '').'.';
        }

        return [
            'state' => $state,
            'variant' => $state === 'interrupted' ? 'warn' : 'info',
            'title' => $title,
            'detail' => $detail,
            'started_text' => $startedText,
            'trigger' => $trigger,
            'branch' => $branch,
            'from_release' => $from,
            'started' => $started,
            'elapsed' => $elapsed,
        ];
    }

    /**
     * A run the status was following has ended: a toast with the outcome, unless
     * the panel's own job for it is reporting it, then the same refresh as after a
     * finished job — the live release, the ledger, the tab in view, the Logs tab.
     *
     * @param  array<string, mixed>  $previous
     * @param  array<string, mixed>  $status
     */
    protected function onExternalDeployFinished(array $previous, array $status): void
    {
        $current = is_array($previous['current'] ?? null) ? $previous['current'] : [];
        $last = is_array($status['last'] ?? null) ? $status['last'] : [];
        $trigger = (string) ($current['trigger'] ?? $last['trigger'] ?? '');

        if (! $this->panelJobReportsThisDeploy($trigger)) {
            [$type, $message] = $this->deployOutcomeMessage($status, $trigger);
            $this->dispatch('notify', type: $type, message: $message);
        }

        $this->auditLoaded = false;
        $this->loadApp();
        match ($this->activeTab) {
            'deploy' => $this->loadDeployTab(),
            'yml' => $this->loadYml(),
            // A new release: what it is made of, read again.
            'sbom' => $this->loadSbom(),
            // A deploy here is a deploy on Lambda too: the live version, read again.
            'serverless' => $this->loadAppServerless(),
            default => null,
        };
        $this->dispatch('app-job-finished');
    }

    /**
     * The panel started this run itself and its job is still open here: the job's
     * own toast covers it, a second one would say the same thing twice.
     */
    protected function panelJobReportsThisDeploy(string $trigger): bool
    {
        if ($this->activeJobId === null) {
            return false;
        }

        return ($trigger === 'panel' && str_starts_with($this->jobLabel, 'Deploy '))
            || ($trigger === 'rollback' && str_starts_with($this->jobLabel, 'Roll back '));
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array{0: string, 1: string} toast type and message
     */
    protected function deployOutcomeMessage(array $status, string $trigger): array
    {
        $last = is_array($status['last'] ?? null) ? $status['last'] : [];
        $by = DeployLog::triggerLabel($trigger !== '' ? $trigger : (is_string($last['trigger'] ?? null) ? $last['trigger'] : null));

        if (($status['state'] ?? '') === 'interrupted') {
            return ['error', "The deploy started by {$by} did not finish — nothing is running it any more. Check the deploy log; unlock if the lock is stuck."];
        }

        $kind = ($last['kind'] ?? 'deploy') === 'rollback' ? 'Rollback' : 'Deploy';
        $release = (string) ($last['release'] ?? '');
        $took = is_numeric($last['duration'] ?? null) ? ' in '.DeployLog::format((int) $last['duration']) : '';

        if (($last['result'] ?? '') === 'ok') {
            return ['success', "{$kind} by {$by} finished{$took}".($release !== '' && $release !== '?' ? ": release {$release} is live." : '.')];
        }

        return ['error', "{$kind} by {$by} failed{$took}".($release !== '' && $release !== '?' ? " — release {$release} is still live." : '.')];
    }

    // ── cipi.yml: plan, apply, auto-apply ─────────────────────────────

    public function loadYml(): void
    {
        $this->ymlUnsupported = null;
        $this->ymlUnsupportedDetail = null;

        try {
            $this->yml = $this->client()->ymlStatus($this->appName);
        } catch (CipiApiException $e) {
            if ($reason = $this->ymlUnsupportedReason($e)) {
                $this->yml = null;
                $this->ymlUnsupported = $reason;
                $this->ymlUnsupportedDetail = $reason === 'server' && $e->getStatusCode() === 503 ? self::versionless($e->getMessage()) : null;

                return;
            }

            $this->handleApiError($e);
        }
    }

    /** Apply is pointless without a valid file, when nothing differs, or while something blocks it. */
    public function ymlCanApply(): bool
    {
        return $this->yml !== null
            && $this->yml['file'] !== null
            && $this->yml['valid'] === true
            && $this->yml['in_sync'] !== true
            && $this->yml['blockers'] === [];
    }

    public function applyYml(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        if (! $this->ymlCanApply()) {
            $this->dispatch('notify', type: 'info', message: 'Nothing to apply.');

            return;
        }

        try {
            $this->dispatchJob($this->client()->ymlApply($this->appName), 'Apply cipi.yml');
        } catch (CipiApiException $e) {
            $this->handleYmlManageError($e);
        }
    }

    public function enableYmlAuto(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->setYmlAuto(true);
    }

    public function disableYmlAuto(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->setYmlAuto(false);
    }

    protected function setYmlAuto(bool $enabled): void
    {
        try {
            $data = $enabled ? $this->client()->ymlAutoEnable($this->appName) : $this->client()->ymlAutoDisable($this->appName);
            $this->ymlSudoers = is_bool($data['sudoers'] ?? null) ? $data['sudoers'] : null;
            $this->dispatch('notify', type: 'success', message: $enabled
                ? 'Auto-apply on — cipi.yml is applied after every successful deploy.'
                : 'Auto-apply off — deploys no longer apply cipi.yml.');
            $this->loadYml();
        } catch (CipiApiException $e) {
            $this->handleYmlManageError($e);
        }
    }

    /** `ability` when the token lacks the ability, `server` when the API or Cipi is too old; null otherwise. */
    protected function ymlUnsupportedReason(CipiApiException $e): ?string
    {
        return match (true) {
            $e->getStatusCode() === 403 && ! str_contains($e->getMessage(), 'IP not allowed') => 'ability',
            in_array($e->getStatusCode(), [404, 405, 501], true) => 'server',
            // 503 is also what the client raises when the server cannot be reached.
            $e->getStatusCode() === 503 && ! isset($e->getDetails()['connection']) => 'server',
            default => null,
        };
    }

    protected function handleYmlManageError(CipiApiException $e): void
    {
        $message = match ($this->ymlUnsupportedReason($e)) {
            'ability' => 'This token lacks the yml-manage ability (403). Recreate it from Connections with yml-manage to apply cipi.yml and turn auto-apply on or off.',
            'server' => rtrim($e->getStatusCode() === 503 ? self::versionless($e->getMessage()) : 'Not available on this server', '.').' — cipi.yml from the panel needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).',
            default => $this->friendlyApiError($e),
        };

        $this->error = $message;
        $this->dispatch('notify', type: 'error', message: $message);
    }

    // ── Search (Meilisearch / Scout) ──────────────────────────────────

    public function loadSearchStatus(): void
    {
        $this->searchUnsupported = false;

        try {
            $this->searchStatus = $this->client()->searchStatus();
        } catch (CipiApiException $e) {
            if ($this->isUnsupported($e) || $e->getStatusCode() === 503) {
                $this->searchUnsupported = true;

                return;
            }

            $this->handleApiError($e);
        }
    }

    public function enableSearch(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        try {
            $this->client()->enableSearch($this->appName);
            $this->dispatch('notify', type: 'success', message: 'Search enabled — SCOUT_DRIVER=meilisearch with a scoped key.');
            $this->loadSearchStatus();
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    public function disableSearch(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        try {
            $this->client()->disableSearch($this->appName);
            $this->dispatch('notify', type: 'success', message: 'Search disabled — previous SCOUT_DRIVER restored.');
            $this->loadSearchStatus();
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    public function searchEnabledForApp(): bool
    {
        $apps = $this->searchStatus['apps'] ?? [];

        return is_array($apps) && array_key_exists($this->appName, $apps);
    }

    // ── Access: HTTP basic auth ───────────────────────────────────────

    public function loadBasicAuth(): void
    {
        try {
            $this->basicAuth = $this->client()->basicAuthStatus($this->appName);
            $this->basicAuth['enabled'] = $this->appFlagIsTrue($this->basicAuth['enabled'] ?? false);
        } catch (CipiApiException $e) {
            // An API before 1.43 on Cipi 5.11–5.12 answers the status as an error
            // (the command exited 1 after printing it): the state is in its text.
            $state = self::basicAuthStateFromCliText($e->getMessage());
            if ($state !== null) {
                $this->basicAuth = $state;
            } else {
                $this->handleApiError($e);
            }
        }
        $this->loadBasicAuthAgent();
    }

    /**
     * Whether the cipi/agent routes stay outside basic auth (Cipi 5.11.0). An
     * older API has no such route: the card then says nothing about it.
     */
    protected function loadBasicAuthAgent(): void
    {
        try {
            $this->basicAuthAgent = $this->client()->basicAuthAgent($this->appName);
        } catch (CipiApiException) {
            $this->basicAuthAgent = null;
        }
    }

    public function setBasicAuthAgent(string $mode): void
    {
        if (! $this->allowed('edit') || ! in_array($mode, ['public', 'protected'], true)) {
            return;
        }

        try {
            $this->basicAuthAgent = $this->client()->setBasicAuthAgent($this->appName, $mode);
            $this->dispatch('notify', type: 'success', message: $mode === 'public'
                ? 'cipi/agent routes are left out of basic auth when the release has the agent.'
                : 'cipi/agent routes stay behind basic auth.');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    public function enableBasicAuth(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->validate([
            'basicAuthUser' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'basicAuthPassword' => ['nullable', 'string', 'min:8', 'max:128'],
        ]);

        try {
            $result = $this->client()->basicAuthEnable($this->appName, array_filter([
                'user' => $this->basicAuthUser,
                'password' => $this->basicAuthPassword ?: null,
            ]));
            $this->basicAuth = $result;
            $this->basicAuth['enabled'] = $this->appFlagIsTrue($result['enabled'] ?? true);
            $this->generatedPassword = $result['password'] ?? null;
            $this->basicAuthPassword = '';
            $this->patchApp(['basic_auth' => true]);
            if (is_string($result['notice'] ?? null) && $result['notice'] !== '') {
                $this->dispatch('notify', type: 'warning', message: $result['notice']);
            } else {
                $this->dispatch('notify', type: 'success', message: 'Basic auth enabled.');
            }
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    public function disableBasicAuth(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        try {
            $this->client()->basicAuthDisable($this->appName);
            $this->basicAuth = ['enabled' => false, 'users' => []];
            $this->generatedPassword = null;
            $this->patchApp(['basic_auth' => false]);
            $this->dispatch('notify', type: 'success', message: 'Basic auth disabled.');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    // ── PHP: the app's php.ini values (Cipi 5.35.0) ───────────────────

    protected function phpIniApp(): ?string
    {
        return $this->appName;
    }

    protected function phpIniMayWrite(): bool
    {
        return $this->allowed('edit');
    }

    // ── Access: PHP functions disabled (Cipi 5.28.1) ──────────────────

    public function loadDisableFunctions(): void
    {
        try {
            $this->disableFunctions = $this->client()->disableFunctions($this->appName);
            $this->disableFunctionsError = null;
        } catch (CipiApiException $e) {
            // An API before 1.56 or a core before 5.28.1, or an app with no
            // PHP-FPM pool: said in the card, not as an error of the page.
            $this->disableFunctions = null;
            $this->disableFunctionsError = $e->getMessage();
        }
    }

    /**
     * Add to the app's list — what is typed, or (with $suggested) what Cipi's
     * webhook pools disable. An async job: it restarts the app's PHP-FPM. The
     * panel never takes a function off the list.
     */
    public function addDisableFunctions(bool $suggested = false): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $names = $suggested
            ? array_map('strval', (array) ($this->disableFunctions['suggested'] ?? []))
            : (preg_split('/[\s,]+/', strtolower(trim($this->disableFunctionsInput)), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $names = array_values(array_unique($names));
        foreach ($names as $name) {
            if (! preg_match('/^[a-z_][a-z0-9_]{0,63}$/', $name)) {
                $this->addError('disableFunctionsInput', "Not a PHP function name: {$name}");

                return;
            }
        }
        if ($names === [] || count($names) > 100) {
            $this->addError('disableFunctionsInput', $names === [] ? 'Name at least one function.' : 'At most 100 functions.');

            return;
        }

        if ($this->startJob('Disable PHP functions', fn (CipiApiClient $api) => $api->addDisableFunctions($this->appName, $names))) {
            $this->disableFunctionsInput = '';
        }
    }

    // ── .env ──────────────────────────────────────────────────────────

    public function loadEnv(): void
    {
        if (! $this->allowed('env')) {
            return;
        }

        $this->envUnsupported = false;
        $this->envLoaded = false;

        if (! $this->appHasEnvFile($this->app ?? [])) {
            $this->envUnsupported = true;

            return;
        }

        try {
            $data = $this->client()->showEnv($this->appName);
            $this->syncEnvRowsFromVars(is_array($data['vars'] ?? null) ? $data['vars'] : []);
            $this->envLoaded = true;
        } catch (CipiApiException $e) {
            if ($this->isUnsupported($e) || str_contains(strtolower($e->getMessage()), 'custom app')) {
                $this->envUnsupported = true;

                return;
            }

            $this->handleApiError($e);
        }
    }

    public function addEnvRow(): void
    {
        if (! $this->allowed('env')) {
            return;
        }

        $key = strtoupper(trim($this->envNewKey));
        if (! preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) {
            $this->addError('envNewKey', 'Keys use A–Z, 0–9 and _ and start with a letter.');

            return;
        }

        foreach ($this->envRows as $row) {
            if (strcasecmp($row['key'], $key) === 0) {
                $this->addError('envNewKey', "{$key} already exists — edit it in the list.");

                return;
            }
        }

        $this->envRows[] = ['key' => $key, 'value' => $this->envNewValue];
        $this->envNewKey = '';
        $this->envNewValue = '';
        $this->resetErrorBag('envNewKey');
    }

    /**
     * Open the text panel of the .env: `paste` takes a block of KEY=value lines
     * and adds or updates those keys; `edit` shows the whole list as text, and
     * what is applied replaces it — a line taken out is a key removed. Either
     * way the rows change, and nothing reaches the server before Save.
     */
    public function openEnvText(string $mode): void
    {
        if (! $this->allowed('env') || ! in_array($mode, ['paste', 'edit'], true)) {
            return;
        }

        $this->resetErrorBag('envText');
        $this->envTextRaw = false;
        $this->envTextOriginal = '';

        if ($mode === 'edit') {
            // The file itself, as it is: what is typed is what is saved.
            if ($this->envChangeCount() > 0) {
                $this->dispatch('notify', type: 'warning', message: 'Save or discard the changes in the list first: the text is the file as the server has it.');

                return;
            }
            try {
                $data = $this->client()->showEnvRaw($this->appName);
                if (is_string($data['text'] ?? null)) {
                    $this->envTextMode = 'edit';
                    $this->envTextRaw = true;
                    $this->envText = $data['text'];
                    $this->envTextOriginal = $this->envText;

                    return;
                }
            } catch (CipiApiException $e) {
                if (! $this->isUnsupported($e)) {
                    $this->handleApiError($e);

                    return;
                }
                // A server that cannot give the file as text: the list as text.
            }
        }

        $this->envTextMode = $mode;
        $this->envText = $mode === 'edit' ? EnvText::dump($this->envRows) : '';
    }

    public function closeEnvText(): void
    {
        $this->envTextMode = null;
        $this->envText = '';
        $this->envTextRaw = false;
        $this->envTextOriginal = '';
        $this->resetErrorBag('envText');
    }

    /**
     * Save the text of `edit` as the whole .env, exactly as typed: no line is
     * read, quoted, trimmed or moved. The list is read again afterwards.
     */
    public function saveEnvText(): void
    {
        if (! $this->allowed('env') || $this->envTextMode !== 'edit' || ! $this->envTextRaw) {
            return;
        }

        $this->resetErrorBag('envText');
        if ($this->envText === $this->envTextOriginal) {
            $this->dispatch('notify', type: 'info', message: 'No .env changes to save.');

            return;
        }
        if (trim($this->envText) === '') {
            $this->addError('envText', 'The text is empty: an empty .env would leave the app without its settings.');

            return;
        }
        if (strlen($this->envText) > EnvText::MAX_BYTES) {
            $this->addError('envText', 'The text is too long (64 KB at most).');

            return;
        }

        try {
            $this->client()->updateEnvRaw($this->appName, $this->envText);
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                $this->addError('envText', self::plainCliText($e->getMessage()));

                return;
            }
            $this->handleApiError($e);

            return;
        }

        $this->closeEnvText();
        $this->loadEnv();
        $this->dispatch('notify', type: 'success', message: '.env saved. Deploy or run config:cache to apply.');
    }

    public function applyEnvText(): void
    {
        if (! $this->allowed('env') || $this->envTextMode === null) {
            return;
        }

        $this->resetErrorBag('envText');
        $parsed = EnvText::parse($this->envText);
        if ($parsed['errors'] !== []) {
            $more = count($parsed['errors']) - 5;
            $this->addError('envText', implode(' ', array_slice($parsed['errors'], 0, 5)).($more > 0 ? " (+{$more} more)" : ''));

            return;
        }

        $replace = $this->envTextMode === 'edit';
        if (! $replace && $parsed['vars'] === []) {
            $this->addError('envText', 'Paste at least one KEY=value line.');

            return;
        }

        $result = EnvText::apply($this->envRows, $parsed['vars'], $replace);
        $this->envRows = $result['rows'];
        $this->closeEnvText();

        $parts = array_filter([
            $result['added'] ? $result['added'].' added' : null,
            $result['changed'] ? $result['changed'].' changed' : null,
            $result['removed'] ? $result['removed'].' removed' : null,
        ]);
        $note = $parsed['duplicates'] !== [] ? ' '.implode(', ', array_slice($parsed['duplicates'], 0, 3)).(count($parsed['duplicates']) > 3 ? '…' : '').' appeared twice: the last value is kept.' : '';
        $this->dispatch('notify', type: $parts === [] ? 'info' : 'success',
            message: ($parts === [] ? 'Nothing changes: the text says what the list already says.' : implode(', ', $parts).' — check the list, then Save .env.').$note);
    }

    /**
     * Move a row of the .env (drag and drop, or the up/down buttons). Saved
     * with the other changes: the order goes with them (API 1.43 / Cipi 5.13).
     */
    public function moveEnvRow(int $from, int $to): void
    {
        if (! $this->allowed('env')) {
            return;
        }
        $count = count($this->envRows);
        if ($from < 0 || $from >= $count || $to < 0 || $to >= $count || $from === $to) {
            return;
        }
        $rows = $this->envRows;
        [$row] = array_splice($rows, $from, 1);
        array_splice($rows, $to, 0, [$row]);
        $this->envRows = array_values($rows);
    }

    /**
     * Move the row of $key to where the row of $target is (drag and drop, the
     * arrow keys): keys, not positions, so a page drawn before the last change
     * can never move or overwrite the wrong row.
     */
    public function moveEnvKey(string $key, string $target): void
    {
        $keys = array_column($this->envRows, 'key');
        $from = array_search($key, $keys, true);
        $to = array_search($target, $keys, true);
        if ($from === false || $to === false) {
            return;
        }
        $this->moveEnvRow((int) $from, (int) $to);
    }

    /** True when the rows are not in the order of the file (keys added or removed aside). */
    public function envOrderChanged(): bool
    {
        $current = [];
        foreach ($this->envRows as $row) {
            $key = trim((string) ($row['key'] ?? ''));
            if ($key !== '' && array_key_exists($key, $this->envOriginal)) {
                $current[] = $key;
            }
        }
        $original = array_values(array_intersect(array_keys($this->envOriginal), $current));

        if ($current !== $original) {
            return true;
        }

        // A new key placed anywhere but at the end, where --set puts it.
        $seenNew = false;
        foreach ($this->envRows as $row) {
            $isNew = ! array_key_exists((string) ($row['key'] ?? ''), $this->envOriginal);
            if ($isNew) {
                $seenNew = true;
            } elseif ($seenNew) {
                return true;
            }
        }

        return false;
    }

    /** Remove the row of $key (by key: see moveEnvKey()). */
    public function removeEnvKey(string $key): void
    {
        $index = array_search($key, array_column($this->envRows, 'key'), true);
        if ($index !== false) {
            $this->removeEnvRow((int) $index);
        }
    }

    public function removeEnvRow(int $index): void
    {
        if (! $this->allowed('env')) {
            return;
        }

        if (isset($this->envRows[$index])) {
            unset($this->envRows[$index]);
            $this->envRows = array_values($this->envRows);
        }
    }

    public function resetEnv(): void
    {
        if (! $this->allowed('env')) {
            return;
        }

        $this->syncEnvRowsFromVars($this->envOriginal);
    }

    /** @return array{set: array<string, string>, unset: list<string>} */
    protected function envDiff(): array
    {
        $current = [];
        foreach ($this->envRows as $row) {
            $key = trim((string) ($row['key'] ?? ''));
            if ($key !== '') {
                $current[$key] = (string) ($row['value'] ?? '');
            }
        }

        $set = [];
        foreach ($current as $key => $value) {
            if (! array_key_exists($key, $this->envOriginal) || $this->envOriginal[$key] !== $value) {
                $set[$key] = $value;
            }
        }

        $unset = array_values(array_diff(array_keys($this->envOriginal), array_keys($current)));

        return ['set' => $set, 'unset' => $unset];
    }

    public function envChangeCount(): int
    {
        $diff = $this->envDiff();

        return count($diff['set']) + count($diff['unset']) + ($this->envOrderChanged() ? 1 : 0);
    }

    public function saveEnv(): void
    {
        if (! $this->allowed('env')) {
            return;
        }

        ['set' => $set, 'unset' => $unset] = $this->envDiff();
        $order = null;
        if ($this->envOrderChanged()) {
            $order = [];
            foreach ($this->envRows as $row) {
                $key = trim((string) ($row['key'] ?? ''));
                if ($key !== '') {
                    $order[] = $key;
                }
            }
        }

        if ($set === [] && $unset === [] && $order === null) {
            $this->dispatch('notify', type: 'info', message: 'No .env changes to save.');

            return;
        }

        try {
            $data = $this->client()->updateEnv($this->appName, $set, $unset, $order);
            $this->syncEnvRowsFromVars(is_array($data['vars'] ?? null) ? $data['vars'] : []);
            $changes = count($set) + count($unset) + ($order !== null ? 1 : 0);
            if ($order !== null && array_keys($this->envOriginal) !== $order) {
                // An API before 1.43 takes the keys and drops the order.
                $this->dispatch('notify', type: 'warning', message: '.env saved, but this server did not keep the new order — it needs an up-to-date Cipi (sudo cipi self-update && sudo cipi api update).');
            } else {
                $this->dispatch('notify', type: 'success', message: '.env saved ('.$changes.' '.\Illuminate\Support\Str::plural('change', $changes).'). Deploy or run config:cache to apply.');
            }
        } catch (CipiApiException $e) {
            if ($order !== null && $set === [] && $unset === [] && $e->getStatusCode() === 422 && ! str_contains(strtolower($e->getMessage()), 'order')) {
                // Only a new order, refused by an API before 1.43 ("set or unset").
                $this->dispatch('notify', type: 'warning', message: 'Reordering the .env needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).');

                return;
            }
            $this->handleApiError($e);
        }
    }

    /** @param  array<string, mixed>  $vars */
    protected function syncEnvRowsFromVars(array $vars): void
    {
        $normalized = [];
        foreach ($vars as $key => $value) {
            if (is_string($key) && $key !== '') {
                $normalized[$key] = is_scalar($value) || $value === null ? (string) $value : (string) json_encode($value);
            }
        }

        $this->envOriginal = $normalized;
        $this->envTextMode = null; // the text panel showed the rows that are being replaced
        $this->envText = '';
        $this->envTextRaw = false;
        $this->envTextOriginal = '';
        $this->envRows = [];
        foreach ($normalized as $key => $value) {
            $this->envRows[] = ['key' => $key, 'value' => $value];
        }
    }

    public function isSensitiveKey(string $key): bool
    {
        return (bool) preg_match('/(PASSWORD|PASS|SECRET|TOKEN|_KEY$|^APP_KEY$|PRIVATE|CREDENTIAL|DSN)/i', $key);
    }

    // ── Composer auth.json ────────────────────────────────────────────

    public function loadAuthJson(): void
    {
        if (! $this->allowed('env')) {
            return;
        }

        $this->authJsonUnsupported = false;
        $this->authJsonLoaded = false;
        $this->authJsonExists = false;
        $this->authJsonContent = null;

        try {
            $data = $this->client()->showAuthJson($this->appName);
            $this->authJsonContent = json_encode($data['content'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}';
            $this->authJsonExists = true;
            $this->authJsonLoaded = true;
        } catch (CipiApiException $e) {
            if (in_array($e->getStatusCode(), [403, 501], true)) {
                $this->authJsonUnsupported = true;

                return;
            }

            $message = strtolower($e->getMessage());
            if ($e->getStatusCode() === 404 || str_contains($message, 'not found') || str_contains($message, 'does not exist') || str_contains($message, 'no such file')) {
                $this->authJsonLoaded = true;
                $this->authJsonContent = $this->authJsonTemplate();

                return;
            }

            $this->handleApiError($e);
        }
    }

    protected function authJsonTemplate(): string
    {
        return json_encode([
            'http-basic' => ['repo.example.com' => ['username' => 'token', 'password' => 'secret']],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    public function saveAuthJson(): void
    {
        if (! $this->allowed('env')) {
            return;
        }

        $raw = trim($this->authJsonContent ?? '');
        $decoded = json_decode($raw, true);

        if ($raw === '' || ! is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
            $this->addError('authJsonContent', 'Invalid JSON: '.(json_last_error() !== JSON_ERROR_NONE ? json_last_error_msg() : 'an object is required'));

            return;
        }

        try {
            if (! $this->authJsonExists) {
                $this->client()->createAuthJson($this->appName, false);
            }
            $data = $this->client()->updateAuthJson($this->appName, $raw);
            $this->authJsonContent = json_encode($data['content'] ?? $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: $raw;
            $this->dispatch('notify', type: 'success', message: $this->authJsonExists ? 'auth.json saved.' : 'auth.json created.');
            $this->authJsonExists = true;
            $this->resetErrorBag('authJsonContent');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    public function deleteAuthJson(): void
    {
        if (! $this->allowed('env')) {
            return;
        }

        try {
            $this->client()->deleteAuthJson($this->appName);
            $this->authJsonExists = false;
            $this->authJsonContent = $this->authJsonTemplate();
            $this->dispatch('notify', type: 'success', message: 'auth.json deleted.');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    // ── Artisan + whitelisted commands ────────────────────────────────

    public function useArtisanPreset(string $command): void
    {
        $this->artisanCommand = $command;
    }

    // The one-click commands above each input: a list for the whole panel,
    // which its admins edit here (Support\Presets) — the defaults included.

    /** Which list is being edited: '' (none), 'artisan' or 'run'. */
    public string $presetEditing = '';

    public string $presetDraft = '';

    public function editPresets(string $kind): void
    {
        if (! Access::isAdmin($this->panelUser()) || ! Presets::isKind($kind) || ($kind !== Presets::ARTISAN && $kind !== $this->runPresetKind())) {
            return;
        }

        $this->resetErrorBag('presetDraft');
        $this->presetDraft = '';
        $this->presetEditing = $this->presetEditing === $kind ? '' : $kind;
    }

    /** Save the command in the box below the list — or, with nothing typed there, the one in the tab's input. */
    public function addPreset(string $kind): void
    {
        if (! $this->presetsAllowed($kind)) {
            return;
        }

        $command = trim($this->presetDraft) !== '' ? $this->presetDraft : ($kind === Presets::ARTISAN ? $this->artisanCommand : $this->runCommand);
        $label = $kind === Presets::ARTISAN ? '' : Presets::label($kind).' ';
        if ($error = Presets::error($kind, $command)) {
            $this->addError('presetDraft', $error);

            return;
        }

        $this->resetErrorBag('presetDraft');
        Presets::add($kind, $command);
        $this->presetDraft = '';
        $this->dispatch('notify', type: 'success', message: 'Saved to the list — for every '.$label.'app and everyone on the panel.');
    }

    public function removePreset(string $kind, string $command): void
    {
        if (! $this->presetsAllowed($kind)) {
            return;
        }

        Presets::remove($kind, $command);
    }

    public function resetPresets(string $kind): void
    {
        if (! $this->presetsAllowed($kind)) {
            return;
        }

        Presets::reset($kind);
        $this->dispatch('notify', type: 'success', message: 'The list is back to the panel\'s defaults.');
    }

    /** The Commands list of this app: each type of app has its own. */
    public function runPresetKind(): string
    {
        return Presets::runKind($this->appType($this->app ?? []));
    }

    /**
     * Editing the lists is for admins of the panel: they are shared by every app and every user.
     * On an app's page the lists are Artisan's and the one of its type — no other.
     */
    protected function presetsAllowed(string $kind): bool
    {
        if (! Presets::isKind($kind) || ($kind !== Presets::ARTISAN && $kind !== $this->runPresetKind())) {
            return false;
        }
        if (! Access::isAdmin($this->panelUser())) {
            $this->denied();

            return false;
        }

        return true;
    }

    public function runArtisan(): void
    {
        if (! $this->allowed('run')) {
            return;
        }

        $command = trim(preg_replace('/^(php\s+)?artisan\s+/', '', $this->artisanCommand) ?? '');
        if ($command === '') {
            $this->addError('artisanCommand', 'Enter an Artisan command.');

            return;
        }

        $this->startJob('artisan '.$command, fn (CipiApiClient $api) => $api->runArtisan($this->appName, $command));
    }

    public function loadRunCommands(): void
    {
        $this->runUnsupported = false;

        if ($this->runLoaded) {
            return;
        }

        try {
            $data = $this->client()->listRunCommands();
            $this->runAllowedCommands = array_values(array_filter((array) ($data['commands'] ?? []), fn ($c) => is_string($c) && $c !== ''));
            $this->runNotes = array_values(array_filter((array) ($data['notes'] ?? []), fn ($n) => is_string($n) && $n !== ''));
            $this->runLoaded = true;
        } catch (CipiApiException $e) {
            if ($this->isUnsupported($e)) {
                $this->runUnsupported = true;

                return;
            }

            $this->handleApiError($e);
        }
    }

    public function useRunPreset(string $command): void
    {
        $this->runCommand = $command;
    }

    public function runAppCommand(): void
    {
        if (! $this->allowed('run')) {
            return;
        }

        $command = trim($this->runCommand);
        if ($command === '') {
            $this->addError('runCommand', 'Enter a command.');

            return;
        }

        $this->startJob('$ '.$command, fn (CipiApiClient $api) => $api->runAppCommand($this->appName, $command));
    }

    // ── Delete ────────────────────────────────────────────────────────

    public function confirmDeleteApp(): void
    {
        if (! $this->allowed('delete')) {
            return;
        }

        $this->deleteConfirmation = '';
        $this->resetErrorBag('deleteConfirmation');
        $this->showDeleteModal = true;
    }

    public function cancelDeleteApp(): void
    {
        $this->showDeleteModal = false;
    }

    public function deleteApp(): void
    {
        if (! $this->allowed('delete')) {
            return;
        }

        if ($this->deleteConfirmation !== $this->appName) {
            $this->addError('deleteConfirmation', 'Type the app name to confirm.');

            return;
        }

        if ($this->startJob("Delete app {$this->appName}", fn (CipiApiClient $api) => $api->deleteApp($this->appName))) {
            $this->showDeleteModal = false;
        }
    }

    /** @param  array<string, mixed>  $patch */
    protected function patchApp(array $patch): void
    {
        if ($this->app !== null) {
            $this->app = array_merge($this->app, $patch);
        }

        $this->rememberAppPatch($this->appName, $patch);
    }

    protected function onJobCompleted(array $data): void
    {
        if (str_starts_with($this->jobLabel, 'Delete app')) {
            $this->redirect(route('cipi-gui.apps'));

            return;
        }

        $this->rememberYmlApply($data);
        // The ledger is read again when the Deploy tab is next shown: a deploy
        // started from the header while another tab was open changed it too.
        $this->auditLoaded = false;
        $this->loadApp();

        match ($this->activeTab) {
            'domains' => [$this->loadWwwStatus(), $this->loadCustomCert()],
            'routing' => $this->loadRouting(),
            'cache' => [$this->loadPageCache(), $this->loadCacheExtras()],   // a deploy empties it; a Valkey job changes it
            'octane' => $this->loadOctane(),
            'deploy' => $this->loadDeployTab(),
            'previews' => $this->loadPreviews(),   // one was created, or deleted
            'yml' => $this->loadYml(),
            'access' => $this->loadDisableFunctions(),   // functions were disabled
            'php' => $this->loadPhpIni(),   // a setting was written, or taken back
            'aws' => $this->loadAppAws(),   // mail or files turned on or off, a key rotated
            'serverless' => $this->loadAppServerless(),   // Lambda on or off, deployed, cut over
            default => isset(self::SIX_TABS[$this->activeTab]) ? $this->loadTab($this->activeTab) : null,   // Cipi 6: the rules applied, a scan ended…
        };

        // The job reported the deploy; the status must not report it a second time.
        $this->pollDeployStatus(true);

        $this->dispatch('app-job-finished'); // the Logs tab is a nested component: it reloads itself
    }

    protected function onJobFailed(array $data): void
    {
        // The ledger records failed deploys too.
        $this->auditLoaded = false;

        // A partial, blocked or invalid apply still fails the job: keep its result
        // and show the plan as it is now (a partial apply changed part of it).
        if ($this->rememberYmlApply($data)) {
            $this->loadApp();
            $this->loadYml();
        }

        // A deploy that published and failed afterwards changed the live
        // release: reload it as a completed deploy would.
        if ($this->jobDeployPublished()) {
            $this->loadApp();
        }

        if ($this->activeTab === 'deploy') {
            $this->loadDeployTab();
        }
        if ($this->activeTab === 'previews') {
            // A preview that failed at its first deploy exists all the same: show it.
            $this->loadPreviews();
        }
        if ($this->activeTab === 'octane') {
            // A switch that was rolled back left the app where it was: show it as it is.
            $this->loadApp();
            $this->loadOctane();
        }
        if ($this->activeTab === 'aws') {
            // A database or cache move that stopped part way (an instance still being created, a copy refused) is shown as it is.
            $this->loadAppAws();
        }

        $this->pollDeployStatus(true);

        $this->dispatch('app-job-finished');
    }

    protected function rememberYmlApply(array $data): bool
    {
        if (($data['type'] ?? null) !== 'app-yml-apply') {
            return false;
        }

        $this->ymlLastApply = $this->jobYmlApply();

        return true;
    }

    /**
     * The signed-in user has this ability on the app; a refusal is reported in
     * the page. Asked of Access on every call: `$can` is what the view shows,
     * not what an action may rely on.
     */
    /**
     * What a tab's page reads beyond the state: the values the tab works out
     * with this screen's own methods. Only the tab in front is asked.
     *
     * @return array<string, mixed>
     */
    protected function tabView(string $tab): array
    {
        $method = 'tabView'.str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $tab)));

        return method_exists($this, $method) ? $this->{$method}() : [];
    }

    /** @return array<string, mixed> */
    protected function tabViewDomains(): array
    {
        $own = $this->customCert ?? [];
        $installed = (bool) ($own['installed'] ?? false);

        return [
            'cert_served' => $this->customCertServed(),
            'cert_installed' => $installed,
            'cert_expiry' => $installed ? self::customCertExpiry($own) : null,
            'www_label' => $this->wwwRedirectLabel($this->wwwStatus['redirect'] ?? null),
        ];
    }

    /** @return array<string, mixed> */
    protected function tabViewCache(): array
    {
        $app = (string) ($this->app['app'] ?? $this->appName);
        $pc = $this->pageCache ?? [];
        $supported = (bool) ($pc['supported'] ?? true);
        $clear = PageCache::clearCommand($this->pageCache, $app);
        $serverIp = self::serverIp($this->currentServer());
        $mem = is_array($pc['memory'] ?? null) ? $pc['memory'] : [];
        $tmpfs = PageCache::tmpfsMb($this->cacheSize);
        $limit = (int) ($mem['limit_mb'] ?? 0);
        $others = (int) ($mem['others_mb'] ?? 0);

        $oc = $this->objectCache ?? [];
        $ocState = ObjectCache::state($this->objectCacheLoaded ? $this->objectCache : null);
        [$ocBadge, $ocBadgeLabel] = ObjectCache::badge($ocState);
        $ocRam = is_array($oc['ram'] ?? null) ? $oc['ram'] : [];

        return [
            'clear' => $clear,
            'some' => $clear." /blog/hello-world/ '/blog/*'",
            'check' => 'curl -sI '.$this->siteUrl().' | grep -i x-cache-status',
            // What goes in a recipe of one's own.
            'recipe' => [
                '// deploy.php (Deployer) — after the new release is live',
                "after('deploy:symlink', function () {",
                "    run('".$clear."');",
                '});',
                '',
                '# a shell script, or a CI job over SSH',
                'ssh '.$app.'@'.($serverIp ?: 'your-server')." '".$clear."'",
            ],
            'wordpress' => [
                '# as the app\'s user, in its WordPress folder',
                'cd ~/htdocs',
                'wp plugin install '.PageCache::WP_PLUGIN_ZIP.' --activate',
                'wp cipi-cache status',
            ],
            'php' => [
                'composer require cipi/cache',
                '',
                '// the pages a change touches, once at the end of the request',
                "CipiCache::purge('/blog/hello-world/', '/blog/*');",
                "CipiCache::purgeRoute('posts.show', \$post);",
            ],
            'ttl_choices' => self::options(PageCache::TTL_CHOICES, $this->cacheTtl, PageCache::ttlLabel($this->cacheTtl)),
            'size_choices' => self::options(PageCache::SIZE_CHOICES, $this->cacheSize, PageCache::sizeLabel($this->cacheSize)),
            'storages' => self::options(PageCache::STORAGES),
            'ttl_label' => $this->pageCacheLoaded ? PageCache::ttlLabel((string) ($pc['ttl'] ?? '10m')) : '10 minutes',
            'size_label' => PageCache::sizeLabel((string) ($pc['size'] ?? '')),
            'bytes' => PageCache::bytes((int) ($pc['bytes'] ?? 0)),
            // The app's own paths and cookies: shown when the server gives them.
            'has_exclude' => $this->pageCacheLoaded && array_key_exists('exclude', $pc) && $supported,
            'exclude' => PageCache::excludes($this->pageCache),
            'has_cookies' => $this->pageCacheLoaded && array_key_exists('cookies', $pc) && $supported,
            'cookies' => PageCache::cookies($this->pageCache),
            // Cipi 6: the app's own tracking parameters, and warming after a purge or a deploy.
            'has_params' => $this->pageCacheLoaded && array_key_exists('params', $pc) && $supported,
            'params' => array_values(array_filter((array) ($pc['params'] ?? []), 'is_string')),
            'params_max' => (int) ($pc['params_max'] ?? 20),
            'has_warm' => $this->pageCacheLoaded && array_key_exists('warm', $pc) && $supported,
            'warm' => (bool) ($pc['warm'] ?? false),
            'warm_max' => (int) ($pc['warm_max'] ?? 30),
            // Where the pages are kept: shown when the server says it.
            'has_storage' => $this->pageCacheLoaded && $this->pageCacheHasStorage(),
            'tmpfs_mb' => $tmpfs,
            'ram_mb' => (int) ($mem['ram_mb'] ?? 0),
            'limit_mb' => $limit,
            'others_mb' => $others,
            'memory_fits' => $limit === 0 || $others + $tmpfs <= $limit,
            'exclude_max' => PageCache::EXCLUDE_MAX,
            'cookies_max' => PageCache::COOKIES_MAX,
            'purge_max' => PageCache::PURGE_MAX,
            'wp_plugin_zip' => PageCache::WP_PLUGIN_ZIP,
            'wp_plugin_repo' => PageCache::WP_PLUGIN_REPO,
            'php_package_repo' => PageCache::PHP_PACKAGE_REPO,
            'oc' => [
                'state' => $ocState,
                'tone' => ['badge-green' => 'success', 'badge-amber' => 'medium', 'badge-red' => 'destructive'][$ocBadge] ?? 'muted',
                'label' => $ocBadgeLabel,
                'choices' => self::options(ObjectCache::MEMORY_CHOICES, $this->objectCacheMemory, ObjectCache::memoryLabel($this->objectCacheMemory)),
                'memory_label' => ObjectCache::memoryLabel((string) ($oc['memory'] ?? '64mb')),
                'hit_ratio' => ObjectCache::hitRatio($oc['hit_ratio'] ?? null),
                'conflict' => is_string($oc['config']['conflict'] ?? null) ? $oc['config']['conflict'] : null,
                'limit_mb' => (int) ($ocRam['limit_mb'] ?? 0),
                'others_mb' => (int) ($ocRam['others_mb'] ?? 0),
                'plugin_url' => ObjectCache::PLUGIN_URL,
            ],
            'valkey_manage' => $this->canManageValkey(),
        ];
    }

    /** @return array<string, mixed> */
    protected function tabViewOctane(): array
    {
        $oc = $this->octane ?? [];
        $fix = is_array($oc['fix'] ?? null) ? $oc['fix'] : null;
        $server = $this->currentServer();

        return [
            'minor' => $this->octaneBuildMinor(),
            'available' => array_values(array_filter((array) ($oc['available_php'] ?? []), 'is_string')),
            'fix_why' => $fix && ! empty($fix['why']) ? (string) $fix['why'] : null,
            'fix_command' => $fix && ! empty($fix['command']) ? (string) $fix['command'] : null,
            'fix_version' => $fix && preg_match('/^cipi frankenphp php \S+ (\d\.\d)$/', (string) ($fix['command'] ?? ''), $m) ? $m[1] : null,
            'server_php_url' => $this->serverPageUrl('php'),
        ];
    }

    /** @return array<string, mixed> */
    protected function tabViewDeploy(): array
    {
        $app = $this->app ?? [];
        $times = $this->auditLoaded && ! $this->auditUnsupported ? $this->deployTimes() : null;

        // The ledger's lines as the page shows them: when, in the reader's time zone; who, from what the server established or the app reported.
        $rows = [];
        foreach (array_values($this->auditRecords) as $i => $record) {
            $ts = Clock::local($record['ts'] ?? null);
            $claimed = is_array($record['claimed'] ?? null) ? array_filter($record['claimed']) : [];
            $subject = is_string($record['subject'] ?? null) ? trim($record['subject']) : '';
            $rows[] = [
                'index' => $i,
                'seq' => $record['seq'] ?? '',
                'ts' => $ts?->toIso8601String(),
                'raw_ts' => (string) ($record['ts'] ?? ''),
                'date' => $ts?->format('Y-m-d H:i'),
                'event' => (string) ($record['event'] ?? ''),
                'release' => (string) ($record['release'] ?? '—'),
                'commit' => ! empty($record['commit']) ? substr((string) $record['commit'], 0, 7) : null,
                'subject' => $subject !== '' ? $subject : null,
                'took' => isset($this->auditTook[$i]) ? DeployLog::format($this->auditTook[$i]) : null,
                'origin' => (string) ($record['origin'] ?? '—'),
                'trigger' => ! empty($record['trigger']) ? (string) $record['trigger'] : null,
                'operator' => trim((string) ($record['operator'] ?? '')),
                'claimed_actor' => trim((string) ($claimed['actor'] ?? '')),
                'claimed_source' => trim((string) ($claimed['source'] ?? '')),
                'claimed_ip' => ! empty($claimed['ip']) ? (string) $claimed['ip'] : null,
                'claimed' => $claimed === [] ? null : json_encode($claimed),
                'ip' => ! empty($record['ip']) ? (string) $record['ip'] : null,
            ];
        }

        $banner = $this->deployBanner();
        $live = null;
        if ($banner !== null) {
            $live = [
                'state' => $banner['state'],
                'ts' => $banner['started']?->toIso8601String(),
                'date' => $banner['started']?->format('Y-m-d H:i') ?? '',
                'from_release' => $banner['from_release'],
                'trigger' => $banner['trigger'],
                'took' => $banner['elapsed'] !== null && $banner['state'] === 'running' ? DeployLog::format($banner['elapsed']) : null,
            ];
        }

        $verbosity = [];
        foreach (self::DEPLOY_VERBOSITY as $level => [$option, $shows]) {
            $verbosity[] = ['value' => $level, 'option' => $option, 'shows' => $shows];
        }

        return [
            'paused' => $this->pausedCommit() !== null,
            'verbosity' => $verbosity,
            'times' => $times === null ? null : [
                'last' => DeployLog::format($times['last']),
                'average' => DeployLog::format($times['average']),
                'count' => (int) $times['count'],
            ],
            'webhook_mode' => $this->webhookLoaded && ! $this->webhookUnavailable ? $this->webhookMode() : null,
            'webhook_domain_url' => $this->webhookNeedsServerDomain() ? $this->serverPageUrl('domain') : null,
            'key_forge' => $this->deployKeyForge(),
            'key_confirm' => $this->deployKeyConfirm(),
            'key_goes_on_forge' => $this->deployKeyGoesOnForge(),
            'rows' => $rows,
            'live' => $live,
            'clock' => Clock::label(),
            'settings_url' => route('cipi-gui.settings'),
            'build_max' => BuildCommand::MAX_LENGTH,
            'runs_horizon' => array_key_exists('horizon', $app) ? (bool) $app['horizon'] : null,
        ];
    }

    /** @return array<string, mixed> */
    protected function tabViewPreviews(): array
    {
        $server = $this->currentServer();
        $rows = [];
        foreach ($this->previews as $preview) {
            $rows[] = [
                'name' => (string) ($preview['name'] ?? ''),
                'branch' => (string) ($preview['branch'] ?? ''),
                'url' => (string) ($preview['url'] ?? ''),
                'domain' => (string) ($preview['domain'] ?? ($preview['url'] ?? '')),
                'database' => ($preview['database'] ?? null) ?: null,
                'webhook' => (bool) ($preview['webhook'] ?? false),
                'auto' => (bool) ($preview['auto'] ?? true),
                'keep' => (bool) ($preview['keep'] ?? false),
                'page' => route('cipi-gui.apps.show', ['name' => $preview['name'] ?? ''] + ($server ? ['server' => $server->id] : [])),
            ];
        }

        return [
            'can' => $this->canManagePreviews(),
            'rows' => $rows,
            'db_modes' => self::options($this->previewDbModes()),
            'domain_url' => $this->serverPageUrl('domain'),
        ];
    }

    /** @return array<string, mixed> */
    protected function tabViewYml(): array
    {
        $env = (string) ($this->yml['env'] ?? ($this->app['env'] ?? 'production'));

        return [
            'can_apply' => $this->ymlCanApply(),
            // The server names the environment it planned for (API 1.36+); older ones do not, so the app's label is used.
            'env' => $env,
            'files' => AppEnv::ymlFiles($env),
            'servers_url' => route('cipi-gui.servers'),
        ];
    }

    /** @return array<string, mixed> */
    protected function tabViewEnv(): array
    {
        $sensitive = [];
        foreach ($this->envRows as $row) {
            $key = (string) ($row['key'] ?? '');
            if ($key !== '' && $this->isSensitiveKey($key)) {
                $sensitive[] = $key;
            }
        }

        return [
            'changes' => $this->envLoaded ? $this->envChangeCount() : 0,
            'order_changed' => $this->envLoaded && $this->envOrderChanged(),
            'sensitive' => $sensitive,
            'original' => array_keys($this->envOriginal),
        ];
    }

    /** @return array<string, mixed> */
    protected function tabViewArtisan(): array
    {
        return $this->presetView(Presets::ARTISAN);
    }

    /** @return array<string, mixed> */
    protected function tabViewRun(): array
    {
        $server = $this->currentServer();

        return $this->presetView($this->runPresetKind()) + [
            'packages_url' => $this->serverPageUrl('packages'),
        ];
    }

    /** @return array<string, mixed> what the list of one-click commands needs beside its commands */
    protected function presetView(string $kind): array
    {
        return [
            'preset_kind' => $kind,
            'preset_max' => Presets::MAX_LENGTH,
            'preset_placeholder' => Presets::placeholder($kind),
            'preset_label' => Presets::label($kind),
        ];
    }

    /** @return array<string, mixed> */
    protected function tabViewPhp(): array
    {
        return ['ini' => $this->phpIniView()];
    }

    /** @return array<string, mixed> */
    protected function tabViewHealth(): array
    {
        $st = $this->appStatus;
        if (! is_array($st)) {
            return ['status' => null];
        }
        $tone = fn (string $class) => ['badge-green' => 'success', 'badge-amber' => 'medium', 'badge-red' => 'destructive'][$class] ?? 'muted';
        $sched = is_array($st['scheduler'] ?? null) ? $st['scheduler'] : null;
        $checks = array_values((array) ($st['checks'] ?? []));
        [$schedLabel, $schedClass] = $this->schedulerStateBadge($sched['state'] ?? null);
        $valkey = is_array($st['valkey'] ?? null) ? $st['valkey'] : null;

        $processes = [];
        foreach ((array) ($st['processes'] ?? []) as $proc) {
            $processes[] = [
                'name' => (string) ($proc['name'] ?? '—'),
                'role' => (string) ($proc['role'] ?? ''),
                'state' => strtolower((string) ($proc['state'] ?? 'unknown')),
                'tone' => $tone($this->processStateClass($proc['state'] ?? null)),
            ];
        }
        $databases = [];
        foreach ((array) ($st['databases'] ?? []) as $db) {
            $databases[] = [
                'name' => (string) ($db['name'] ?? '—'),
                'engine' => $this->databaseLabel(['engine' => $db['engine'] ?? null, 'db_at' => in_array($db['at'] ?? null, ['sqlite', 'external'], true) ? $db['at'] : null]),
                'size' => $this->statusBytes($db['bytes'] ?? null),
                'tables' => isset($db['tables']) ? (int) $db['tables'] : null,
            ];
        }

        return ['status' => [
            'crit' => (int) ($st['summary']['crit'] ?? count(array_filter($checks, fn ($c) => ($c['level'] ?? '') === 'crit'))),
            'warn' => (int) ($st['summary']['warn'] ?? count(array_filter($checks, fn ($c) => ($c['level'] ?? '') === 'warn'))),
            'checked_at' => Clock::local($st['checked_at'] ?? null)?->toIso8601String(),
            'checks' => array_map(fn ($c) => [
                'check' => (string) ($c['check'] ?? ''),
                'level' => (string) ($c['level'] ?? ''),
                'message' => (string) ($c['message'] ?? $c['check'] ?? ''),
            ], $checks),
            'scheduler' => [
                'state' => (string) ($sched['state'] ?? 'n/a'),
                'label' => $schedLabel,
                'tone' => $tone($schedClass),
                'enabled' => (bool) ($sched['enabled'] ?? false),
                'last_run' => ! empty($sched['last_run']) ? Clock::local($sched['last_run'])?->format('Y-m-d H:i') : null,
                'age' => $this->statusAge($sched['age_seconds'] ?? null),
                'last_exit' => isset($sched['last_exit']) ? (int) $sched['last_exit'] : null,
            ],
            'processes' => $processes,
            'databases' => $databases,
            'valkey' => $valkey === null ? null : [
                'reachable' => (bool) ($valkey['reachable'] ?? true),
                'port' => $valkey['port'] ?? '?',
                'own' => ($valkey['target'] ?? '') === 'own',
                'used' => $this->statusBytes($valkey['used_memory'] ?? null),
                'max' => ! empty($valkey['maxmemory']) ? $this->statusBytes($valkey['maxmemory']) : null,
                'keys' => isset($valkey['keys']) ? (int) $valkey['keys'] : null,
            ],
        ]];
    }

    /** @return array<string, mixed> */
    protected function tabViewSbom(): array
    {
        $sb = $this->sbom;
        if (! is_array($sb)) {
            return ['sbom' => null];
        }
        $groups = [];
        foreach ($this->sbomGroups() as $eco => $list) {
            $rows = [];
            foreach ($list as $c) {
                $group = (string) ($c['group'] ?? '');
                $rows[] = [
                    'name' => $this->sbomName($c),
                    'kind' => str_starts_with($group, 'wordpress-') ? substr($group, 10) : null,
                    'purl' => (string) ($c['purl'] ?? ''),
                    'version' => (string) ($c['version'] ?? ''),
                    'license' => ! empty($c['licenses']) ? implode(' OR ', (array) $c['licenses']) : '',
                    'dev' => ! empty($c['dev']),
                ];
            }
            $groups[] = ['eco' => (string) $eco, 'label' => $this->sbomEcosystemLabel((string) $eco), 'rows' => $rows];
        }
        $counts = [];
        foreach ((is_array($sb['counts'] ?? null) ? $sb['counts'] : []) as $eco => $n) {
            $counts[] = ['eco' => (string) $eco, 'count' => (int) $n];
        }

        return ['sbom' => [
            'total' => (int) ($sb['total'] ?? 0),
            'counts' => $counts,
            'release' => (string) ($sb['release'] ?? '?'),
            'commit' => ! empty($sb['commit']) ? substr((string) $sb['commit'], 0, 12) : null,
            'sources' => array_values(array_map('strval', (array) ($sb['sources'] ?? []))),
            'generated_at' => Clock::local($sb['generated_at'] ?? null)?->toIso8601String(),
            'warnings' => array_values(array_map('strval', (array) ($sb['warnings'] ?? []))),
            'groups' => $groups,
        ]];
    }

    /** @return array<string, mixed> */
    protected function tabViewAws(): array
    {
        $aa = $this->appAws;
        $db = is_array($aa['database'] ?? null) ? $aa['database'] : null;
        $cache = is_array($aa['cache'] ?? null) ? $aa['cache'] : null;

        return [
            'target_label' => is_array($aa) ? $this->awsTargetLabel((string) ($aa['target'] ?? '')) : '',
            'server_url' => $this->serverPageUrl('aws'),
            'db_engine' => $db ? \CipiGui\Support\AwsData::engineLabel($db['engine'] ?? null, $db['version'] ?? null) : '',
            'db_since' => $db && ! empty($db['since']) ? (Clock::local($db['since'])?->toIso8601String() ?? (string) $db['since']) : null,
            'cache_engine' => $cache ? \CipiGui\Support\AwsData::engineLabel('valkey', $cache['version'] ?? null) : '',
        ];
    }

    /** @return array<string, mixed> */
    protected function tabViewServerless(): array
    {
        $as = $this->appSls ?? [];
        $primary = is_array($as['primary'] ?? null) ? $as['primary'] : [];
        $env = is_array($as['env'] ?? null) ? $as['env'] : [];
        $iso = fn ($value) => Clock::local($value ?: null)?->toIso8601String();

        return [
            'server_url' => $this->serverPageUrl('serverless'),
            'deployed_at' => $iso($as['deployed_at'] ?? null),
            'synced_at' => $iso($env['synced_at'] ?? null),
            'cutover_at' => $iso($primary['cutover_at'] ?? null),
            'failback_at' => $iso($primary['failback_at'] ?? null),
        ];
    }

    /**
     * Metrics and logs are screens of their own, mounted in the page: opened
     * with this app and this server, chosen here and signed.
     *
     * @return array<string, mixed>
     */
    protected function tabViewMetrics(): array
    {
        $this->child('metrics', ['serverId' => $this->serverId, 'app' => $this->appName]);

        return [];
    }

    /** @return array<string, mixed> */
    protected function tabViewLogs(): array
    {
        $this->child('log-viewer', [
            'app' => $this->appName,
            'serverId' => $this->serverId,
            'isCustomApp' => (bool) ($this->app['custom'] ?? false),
            'appType' => $this->appType($this->app ?? []),
        ]);

        return [];
    }

    /**
     * The choices of a select, in their order, as the page reads them — with
     * the value in use first when it is not one of them.
     *
     * @param  array<string, string>  $choices
     * @return list<array{value: string, label: string}>
     */
    protected static function options(array $choices, ?string $current = null, ?string $currentLabel = null): array
    {
        $options = [];
        if ($current !== null && $current !== '' && ! array_key_exists($current, $choices)) {
            $options[] = ['value' => $current, 'label' => (string) ($currentLabel ?? $current)];
        }
        foreach ($choices as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => (string) $label];
        }

        return $options;
    }

    protected function allowed(string $ability): bool
    {
        return $this->appAllowed($ability, (int) ($this->serverId ?? 0), $this->appName);
    }

    public function siteUrl(): string
    {
        $domain = ltrim(str_replace('*.', '', (string) ($this->app['domain'] ?? '')), '.');

        return (($this->app['force_https'] ?? false) ? 'https://' : 'http://').$domain;
    }

    public function repositoryUrl(): ?string
    {
        $repo = (string) ($this->app['repository'] ?? '');

        if (preg_match('#^git@([^:]+):(.+?)(\.git)?$#', $repo, $m)) {
            return 'https://'.$m[1].'/'.$m[2];
        }

        return preg_match('#^https?://#', $repo) ? preg_replace('/\.git$/', '', $repo) : null;
    }

    /**
     * The public address of the server the app runs on, as the panel knows it:
     * typed on Connections, or read from the server's status. null when it is
     * not an address — nothing is built into an `ssh` command from anything else.
     */
    public static function serverIp(?CipiServer $server): ?string
    {
        $ip = trim((string) ($server?->ip ?? ''));

        return $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }

    /** `ssh <user>@<address>` for the app, or null while its user or the server's address is not known. */
    public static function sshCommand(string $user, ?string $ip): ?string
    {
        return $user !== '' && $ip !== null ? "ssh {$user}@{$ip}" : null;
    }

    /**
     * The server page — or one of its tabs — for a link from this app's page:
     * only for whoever may open it. An app granted alone does not open its
     * server, and a link to a page that answers 403 is no link (4.x hid it too).
     */
    private function serverPageUrl(?string $tab = null): ?string
    {
        $serverId = (int) ($this->serverId ?? 0);
        if ($serverId === 0 || ! Access::canViewServer($this->panelUser(), $serverId)) {
            return null;
        }

        return route('cipi-gui.server-manage', ['serverId' => PublicId::server($serverId)] + ($tab !== null ? ['tab' => $tab] : []));
    }

    public function render(): ScreenView
    {
        $server = $this->currentServer();
        $serverIp = self::serverIp($server);

        $app = $this->app;
        $user = $this->panelUser();
        $phpVersions = array_values($this->installedPhpVersions !== [] || $this->legacyPhpVersions !== [] ? $this->installedPhpVersions : config('cipi-gui.php_versions'));
        $runKind = $this->runPresetKind();

        // What the page's header says of the app: worked out here, read as it is there.
        $head = null;
        if ($app !== null) {
            $kind = $this->appKind($app);
            $active = $this->deployActive();
            $banner = $this->deployBanner();
            $currentPhp = (string) ($app['php'] ?? '');
            $head = [
                'kind' => $kind,
                'is_node' => $kind === 'node',
                'is_laravel' => $kind === 'laravel',
                'is_ssr' => $kind === 'node' && ($app['node_mode'] ?? '') === 'ssr',
                'type' => $this->appType($app),
                'kind_label' => $this->appKindLabel($app),
                'runtime_label' => $this->appRuntimeLabel($app),
                'runtime' => $kind === 'node' ? null : $this->runtimeLabel($app['octane'] ?? null, $app['octane_port'] ?? null),
                'engine_label' => $this->databaseLabel($app),
                'db_at' => $app['db_at'] ?? null,
                'site_url' => $this->siteUrl(),
                'repo_url' => $this->repositoryUrl(),
                'app_user' => (string) ($app['user'] ?? ''),
                'preview_of_url' => ($app['preview_of'] ?? null) ? route('cipi-gui.apps.show', ['name' => $app['preview_of']] + ($server ? ['server' => $server->id] : [])) : null,
                'deploy_active' => $active,
                'banner' => $banner === null ? null : array_diff_key($banner, ['started' => true]) + ['elapsed_text' => $banner['elapsed'] !== null ? DeployLog::format($banner['elapsed']) : null],
                'paused_commit' => $active ? null : $this->pausedCommit(),
                'can_clone' => $this->canCloneApp(),
                'takes_shared_dirs' => $this->appTakesSharedDirs($app),
                'shared_dirs_default' => $this->appTakesSharedDirs($app) ? $this->sharedDirsDefault($app) : '',
                'own_server' => $this->appHasOwnServer($app),
                'search_enabled' => $this->searchEnabledForApp(),
                'node_mode_label' => $this->nodeModeLabel($this->nodeInfo['mode'] ?? null),
                'extra_php' => array_values(array_unique(array_filter([$currentPhp, $this->editPhp], fn ($v) => $v !== '' && ! in_array($v, $phpVersions, true)))),
                'on_legacy_php' => in_array($currentPhp, $this->legacyPhpVersions, true),
            ];
        }

        return $this->view('app-detail', [
            'phpVersions' => $phpVersions,
            'legacyPhpVersions' => $this->legacyPhpVersions,
            'server' => $server ? ['id' => $server->publicId(), 'name' => (string) $server->name, 'host' => (string) $server->host] : null,
            'serverIp' => $serverIp,
            'sshCommand' => self::sshCommand((string) ($this->app['user'] ?? ''), $serverIp),
            'head' => $head,
            'tabs' => $this->app ? $this->tabs() : [],
            'sectionNav' => [
                'sections' => $this->app ? Sections::group($this->tabs(), self::TAB_GROUPS) : [],
                'activeTab' => $this->activeTab,
                'counts' => [
                    'domains' => $this->aliases === [] ? 0 : count($this->aliases) + 1,
                    'routing' => count($this->app['redirects'] ?? []) + count($this->app['proxies'] ?? []),
                ],
                'backHref' => route('cipi-gui.apps', $server ? ['server' => $server->publicId()] : []),
                'backLabel' => 'Apps',
                'ariaLabel' => 'App sections',
            ],
            'urls' => [
                'apps' => route('cipi-gui.apps'),
                'server_apps' => $server ? route('cipi-gui.apps', ['server' => $server->publicId()]) : route('cipi-gui.apps'),
                'server' => $this->serverPageUrl(),
                'server_php' => route('cipi-gui.server-manage').'?tab=php',
                'servers' => route('cipi-gui.servers'),
            ],
            // What the tab in front works out for itself, beside the state.
            'tab' => $this->app ? $this->tabView($this->activeTab) : [],
            'artisanPresets' => Presets::get(Presets::ARTISAN),
            'runPresets' => Presets::get($runKind),
            'runKind' => $runKind,
            'appType' => $this->appType($this->app ?? []),
            'presetsCustom' => [Presets::ARTISAN => Presets::isCustom(Presets::ARTISAN), $runKind => Presets::isCustom($runKind)],
            'canManageServer' => $server ? Access::canManageServer($user, $server->id) : false,
            'canEditPresets' => Access::isAdmin($user),
            'isAdmin' => Access::isAdmin($user),
            'canManageNginx' => $this->app !== null && $this->canManageNginx(),
            'envSuggestions' => AppEnv::SUGGESTIONS,
            'envMaxLength' => AppEnv::MAX_LENGTH,
        ])->title($this->appName.($server ? ' · '.$server->name : ''));
    }
}
