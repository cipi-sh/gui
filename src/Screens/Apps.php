<?php

namespace CipiGui\Screens;

use CipiGui\Screens\Concerns\InstallsFromMarketplace;
use CipiGui\Screens\Concerns\InteractsWithCipiServer;
use CipiGui\Screens\Concerns\ManagesAsyncJobs;
use CipiGui\Models\CipiServer;
use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Support\AppEnv;
use CipiGui\Support\AppGroups;
use CipiGui\Support\BuildCommand;
use CipiGui\Support\Panel;
use CipiGui\Support\PhpVersions;
use CipiGui\Screens\Attributes\On;
use CipiGui\Screens\Attributes\Title;
use CipiGui\Screens\Attributes\Url;
use CipiGui\Support\PublicId;

#[Title('Apps')]
class Apps extends Screen
{
    use InstallsFromMarketplace;
    use InteractsWithCipiServer;
    use ManagesAsyncJobs;

    /** Framework presets — same defaults as `cipi app create --node --framework=…` (lib/node.sh). */
    public const NODE_PRESETS = [
        'next' => ['label' => 'Next.js', 'mode' => 'ssr', 'build' => 'npm run build', 'start' => 'npx next start -H 127.0.0.1', 'output' => ''],
        'nuxt' => ['label' => 'Nuxt', 'mode' => 'ssr', 'build' => 'npm run build', 'start' => 'node .output/server/index.mjs', 'output' => ''],
        'sveltekit' => ['label' => 'SvelteKit', 'mode' => 'ssr', 'build' => 'npm run build', 'start' => 'node build', 'output' => ''],
        'astro' => ['label' => 'Astro', 'mode' => 'ssr', 'build' => 'npm run build', 'start' => 'node ./dist/server/entry.mjs', 'output' => ''],
        'remix' => ['label' => 'Remix', 'mode' => 'ssr', 'build' => 'npm run build', 'start' => 'npm run start', 'output' => ''],
        'vite' => ['label' => 'Vite', 'mode' => 'spa', 'build' => 'npm run build', 'start' => '', 'output' => 'dist'],
    ];

    /** @var array<int, array> every app of every server that answered, each with `server_id` and `server_name` */
    public array $apps = [];

    /** @var array<int, string> server id → why its apps could not be loaded */
    public array $serverErrors = [];

    public bool $loading = true;

    /**
     * "<server id>:<app>" → the app's last finished deploy, null when it was
     * never deployed (API 1.39+ / Cipi ≥ 5.9.0). Filled after the list is on
     * the page: one more round to the servers, which the list does not wait for.
     *
     * @var array<string, array{result: string, kind: string, release: ?string, duration: ?int, finished_at: ?string, trigger: ?string}|null>
     */
    public array $lastDeploys = [];

    public bool $deploysLoaded = false;

    /** At least one server in the list reports last deploys: the column is worth showing. */
    public bool $deploysSupported = false;

    /** Server whose apps are shown — 0 for every connected server (`?server=` in the URL). */
    #[Url(as: 'server', except: 0, server: true)]
    public int $scopeServerId = 0;

    /** Settings → Panel: every server in one list (fleet view) or the current server only. */
    public bool $fleet = true;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** all, or a key of APP_TYPES (`?type=` in the URL): laravel, laravel-rust, symfony, wordpress, node, custom. */
    #[Url(as: 'type', except: 'all')]
    public string $kindFilter = 'all';

    public bool $showCreateModal = false;

    /** Server the create form targets (its engines, PHP versions and Node runtimes). */
    public int $createServerId = 0;

    /** The create form was closed with something typed in it: reopening restores it. */
    public bool $createDraft = false;

    public string $deleteAppName = '';

    public string $deleteServerName = '';

    public string $deleteConfirmation = '';

    // Create form
    public string $user = '';

    public string $domain = '';

    public string $repository = '';

    /** The repository is a public one that is not ours: read over https, deployed by hand (no webhook). */
    public bool $publicRepo = false;

    /** Empty: the server deploys main when the repository has it, else the repository's default branch. */
    public string $branch = '';

    /** Environment label (`env`, API 1.36+): production, staging, … — free text within AppEnv::PATTERN. */
    public string $env = AppEnv::DEFAULT;

    public string $php = '8.5';

    /** laravel | custom | node */
    /** Custom and Node apps: the name of a new database to create with the app (empty: none). */
    public string $dbName = '';

    /** laravel | wordpress | symfony | rust | go | node | custom — what the create form is making. */
    public string $appKind = 'laravel';

    /** The create form's kinds that are an app type named by `framework` (API 1.52+ / Cipi 5.23.0+). */
    public const FRAMEWORK_KINDS = ['wordpress' => 'wordpress', 'symfony' => 'symfony', 'rust' => 'laravel-rust', 'go' => 'laravel-go'];

    /** The kinds that are a binary built at every deploy: Laravel Rust and Laravel Go take the same things. */
    public const COMPILED_KINDS = ['rust', 'go'];

    /**
     * WordPress: how the repository is laid out, and the docroot each layout is sent with.
     * Classic: WordPress at the root. Bedrock: served from web/, WordPress in web/wp. Radicle:
     * served from public/, WordPress in public/wp. Both read the release's .env.
     */
    public const WORDPRESS_LAYOUTS = ['classic' => '', 'bedrock' => 'web', 'radicle' => 'public'];

    /** classic | bedrock | radicle — a key of WORDPRESS_LAYOUTS. */
    public string $wordpressLayout = 'classic';

    /** WordPress and Laravel Rust apps get a database named like the app: this says none. */
    public bool $noDb = false;

    /** The kinds whose .env Cipi writes: their database can be somewhere else (API 1.67+ / Cipi 6.3.0+). */
    public const DB_ELSEWHERE_KINDS = ['laravel', 'wordpress', 'symfony', 'rust', 'go'];

    /** server | sqlite | external | none — where the new app's database is. */
    public string $dbWhere = 'server';

    /** A database elsewhere: mariadb (MySQL and MariaDB) or pgsql, its address and its login. */
    public string $extEngine = 'mariadb';

    public string $extHost = '';

    public string $extPort = '';

    public string $extName = '';

    public string $extUser = '';

    /** Sent once with the app and dropped here: the panel does not keep it. */
    public string $extPassword = '';

    public bool $extSsl = false;

    /** The server tries the connection before it makes the app, unless told not to. */
    public bool $extCheck = true;

    /** The create form's server has no database server (Cipi 5.34.0+ says so). */
    public bool $noLocalServer = false;

    /** The create form's server takes an app on SQLite or on a database elsewhere. */
    public bool $elsewhereSupported = false;

    /** Laravel Rust: its queue worker and its scheduler, on unless turned off. */
    public bool $rustQueue = true;

    public bool $rustScheduler = true;

    /** Laravel Rust, Laravel Go: Inertia server-side rendering, a Node process beside the app (Rust: one app per server). */
    public bool $rustSsr = false;

    /** Laravel Go: the main package when it is not the repository's root (./cmd/server). */
    public string $goMain = '';

    /**
     * Directories the app writes to while it runs, kept between releases beyond what the
     * type shares (public/uploads, var/data): one per line. Every type but custom (API 1.55+).
     */
    public string $createSharedDirs = '';

    /** bluegreen | recreate, for an app with a server of its own: Node SSR, Laravel Rust, Laravel Go. */
    public string $createSwitch = 'bluegreen';

    /** Symfony: a Messenger worker on the async transport, made with the app. */
    public bool $symfonyWorker = false;

    /** Symfony: a worker on the Scheduler's transport (scheduler_default). */
    public bool $symfonyScheduler = false;

    public string $docroot = '';

    public string $engine = '';

    public bool $octane = false;

    /** Laravel only: asset build run inside every deploy (`node_build`, API 1.34+ / Cipi 5.6.0+). */
    public string $assetBuild = '';

    public string $nodeMode = 'spa';

    public string $nodeFramework = '';

    public string $nodeVersion = '';

    public string $nodeBuild = '';

    public string $nodeStart = '';

    public string $nodeOutput = '';

    public string $nodeHealthPath = '';

    /** @var list<array{major: string, version: ?string, default: bool, apps?: list<string>}> */
    public array $nodeRuntimes = [];

    public bool $nodeUnsupported = false;

    /** @var array<int, array{engine: string, status?: string, port?: int|null, default?: bool}> */
    public array $availableEngines = [];

    /** @var list<string> The installed versions a new app can use (legacy ones left out). */
    public array $installedPhpVersions = [];

    /** @var list<string> Installed too, and not offered: 7.4–8.2 on a server set up before Cipi 4.5.4. */
    public array $legacyPhpVersions = [];

    public ?string $defaultPhpVersion = null;

    public function mount(): void
    {
        // ?server= also selects that server for the rest of the panel (shareable links).
        $this->ensureServerSelected();
        $this->fleet = Panel::fleetView();

        if (! $this->fleet) {
            $this->scopeServerId = (int) ($this->serverId ?? 0);
        }
    }

    /** Called by wire:init so the page paints before the servers answer. */
    public function loadApps(): void
    {
        $this->loading = true;
        $this->error = null;
        $this->apps = [];
        $this->serverErrors = [];
        $this->lastDeploys = [];
        $this->deploysLoaded = false;
        $this->deploysSupported = false;

        $servers = $this->fleet ? $this->activeServers() : collect(array_filter([$this->currentServer()]));

        if ($servers->isEmpty()) {
            $this->loading = false;

            return;
        }

        $user = $this->panelUser();
        $results = CipiApiClient::appsForMany($servers);

        foreach ($servers as $server) {
            $result = $results[$server->id] ?? ['apps' => null, 'error' => 'No response', 'status' => 503];

            if ($result['apps'] === null) {
                $this->serverErrors[$server->id] = $this->friendlyApiError(
                    new CipiApiException((string) ($result['error'] ?: 'No response'), (int) ($result['status'] ?? 500)),
                );

                continue;
            }

            $seesAll = Access::seesAllAppsOn($user, $server->id);
            foreach ($result['apps'] as $app) {
                if (! is_array($app) || ! isset($app['app'])) {
                    continue;
                }
                if (! $seesAll && ! Access::can($user, 'view', $server->id, (string) $app['app'])) {
                    continue; // not one of this user's apps
                }
                $app = $this->normalizeApp($app);
                $app['server_id'] = $server->id;
                $app['server_name'] = $server->name;
                $app['can'] = Access::appAbilityMap($user, $server->id, (string) $app['app']);
                $this->apps[] = $app;
            }
        }

        usort($this->apps, fn (array $a, array $b) => strcmp($a['app'], $b['app']) ?: strcmp($a['server_name'], $b['server_name']));
        $this->apps = $this->applySessionAppPatches($this->apps);
        $this->loading = false;
    }

    /**
     * When each app was last deployed and how it went — asked once the list is
     * shown (wire:init in the view), of the servers whose apps are in it. A
     * server without the endpoint (older API or Cipi) simply has no answer.
     */
    public function loadLastDeploys(): void
    {
        $this->deploysLoaded = true;
        $this->lastDeploys = [];
        $this->deploysSupported = false;

        $serverIds = array_values(array_unique(array_map(fn (array $app) => (int) $app['server_id'], $this->apps)));
        if ($serverIds === []) {
            return;
        }

        $servers = $this->activeServers()->whereIn('id', $serverIds);
        if ($servers->isEmpty()) {
            return;
        }

        $answers = CipiApiClient::lastDeploysForMany($servers);
        foreach ($this->apps as $app) {
            $serverId = (int) $app['server_id'];
            if (! is_array($answers[$serverId] ?? null)) {
                continue;
            }
            $this->deploysSupported = true;
            $run = $answers[$serverId][$app['app']] ?? null;
            $this->lastDeploys[$serverId.':'.$app['app']] = is_array($run) ? [
                'result' => ($run['result'] ?? '') === 'failed' ? 'failed' : 'ok',
                'kind' => ($run['kind'] ?? '') === 'rollback' ? 'rollback' : 'deploy',
                'release' => is_scalar($run['release'] ?? null) ? (string) $run['release'] : null,
                'duration' => is_numeric($run['duration'] ?? null) ? (int) $run['duration'] : null,
                'finished_at' => is_string($run['finished_at'] ?? null) ? $run['finished_at'] : null,
                'trigger' => is_string($run['trigger'] ?? null) ? $run['trigger'] : null,
                // The commit of the release that went live and its title (API 1.55+ / Cipi 5.26.0+).
                'commit' => is_string($run['commit'] ?? null) && preg_match('/^[0-9a-f]{7,40}$/', $run['commit']) ? $run['commit'] : null,
                'subject' => is_string($run['subject'] ?? null) && trim($run['subject']) !== '' ? mb_substr(trim($run['subject']), 0, 200) : null,
            ] : null;
        }
    }

    /**
     * The cell of the Last deploy column: a state dot, a relative time and the
     * full story as a tooltip. Null when the server has no answer for the app.
     *
     * @param  array<string, mixed>  $app
     * @return array{state: string, when: string, title: string, subject?: ?string}|null
     */
    public function lastDeployCell(array $app): ?array
    {
        $key = (int) $app['server_id'].':'.$app['app'];
        if (! array_key_exists($key, $this->lastDeploys)) {
            return null;
        }

        $run = $this->lastDeploys[$key];
        if ($run === null) {
            return ['state' => 'none', 'when' => 'never', 'title' => 'No deploy recorded yet'];
        }

        $at = \CipiGui\Support\Clock::local($run['finished_at']);
        $what = $run['kind'] === 'rollback' ? 'Rollback' : 'Deploy';
        $commit = $run['commit'] ?? null;
        $subject = $run['subject'] ?? null;
        $title = $what.($run['result'] === 'failed' ? ' failed' : ' OK')
            .($subject !== null ? ' · '.$subject : '')
            .($commit !== null ? ' ('.substr($commit, 0, 7).')' : '')
            .($run['release'] !== null ? ' · release '.$run['release'] : '')
            .($run['duration'] !== null ? ' · took '.\CipiGui\Support\DeployLog::format($run['duration']) : '')
            .($run['trigger'] !== null ? ' · by '.\CipiGui\Support\DeployLog::triggerLabel($run['trigger']) : '')
            .($at ? ' · '.$at->format('Y-m-d H:i').' '.\CipiGui\Support\Clock::abbreviation() : '');

        return [
            'state' => $run['result'] === 'failed' ? 'failed' : ($run['kind'] === 'rollback' ? 'rollback' : 'ok'),
            'when' => $at ? $at->diffForHumans(['short' => true, 'parts' => 1]) : '—',
            'title' => $title,
            'subject' => $subject,
        ];
    }

    /** @param  array<string, mixed>  $app */
    public function siteUrl(array $app): string
    {
        return (($app['force_https'] ?? false) ? 'https://' : 'http://').ltrim(str_replace('*.', '', (string) $app['domain']), '.');
    }

    /** Show one server's apps (0 = every server). A filter on the loaded list, kept in the URL. */
    /** @param  int|string  $serverId  the server's UUID (5.2.0), or 0 for every server */
    public function setScope(int|string $serverId): void
    {
        if ($this->fleet) {
            $this->scopeServerId = max(0, $this->serverRef($serverId));
        }
    }

    public function setKindFilter(string $kind): void
    {
        $this->kindFilter = isset(self::APP_TYPES[$kind]) ? $kind : 'all';
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->kindFilter = 'all';
        if ($this->fleet) {
            $this->scopeServerId = 0;
        }
    }

    // ── Create ────────────────────────────────────────────────────────

    public function openCreate(): void
    {
        $this->resetErrorBag();
        $this->error = null;

        if (! $this->createDraft) {
            $this->resetCreateFields();
        }

        // A kept draft stays on the server it was written for; otherwise the server
        // in view, or the current one.
        $target = $this->createDraft && $this->createServerId !== 0
            ? $this->createServerId
            : ($this->scopeServerId !== 0 ? $this->scopeServerId : (int) ($this->serverId ?? 0));

        $this->selectCreateServer($target, keepChoices: $this->createDraft);
        $this->showCreateModal = true;
    }

    /**
     * Hide the dialog. Nothing typed is lost: a click outside the dialog does not
     * close it, and Cancel or Escape keep the draft until the app is created or the
     * form is cleared.
     */
    public function closeCreate(): void
    {
        $this->showCreateModal = false;
        $this->resetErrorBag();
        $this->createDraft = $this->hasCreateInput();
    }

    public function clearCreateForm(): void
    {
        $this->resetCreateFields();
        $this->resetErrorBag();
        $this->loadCreateOptions(keepChoices: false);
    }

    public function updatedCreateServerId(mixed $value): void
    {
        $this->selectCreateServer((int) $value, keepChoices: true);
    }

    /** The server of the create dialog, as its menu names it: its UUID (5.2.0). */
    public function chooseCreateServer(int|string $serverId): void
    {
        $this->selectCreateServer(max(0, $this->serverRef($serverId)), keepChoices: true);
    }

    protected function resetCreateFields(): void
    {
        $this->reset([
            'user', 'domain', 'repository', 'branch', 'env', 'docroot', 'engine', 'dbName',
            'nodeMode', 'nodeFramework', 'nodeVersion', 'nodeBuild', 'nodeStart',
            'nodeOutput', 'nodeHealthPath', 'octane', 'assetBuild',
            'wordpressLayout', 'noDb', 'rustQueue', 'rustScheduler', 'rustSsr', 'goMain', 'symfonyWorker', 'symfonyScheduler', 'publicRepo',
            'createSharedDirs', 'createSwitch',
            'dbWhere', 'extEngine', 'extHost', 'extPort', 'extName', 'extUser', 'extPassword', 'extSsl', 'extCheck',
            ...self::MARKET_FIELDS,
        ]);
        $this->appKind = 'laravel';
        $this->createDraft = false;
    }

    protected function hasCreateInput(): bool
    {
        foreach (['user', 'domain', 'repository', 'docroot', 'dbName', 'assetBuild', 'nodeFramework', 'nodeBuild', 'nodeStart', 'nodeOutput', 'nodeHealthPath', 'extHost', 'extName', 'extUser'] as $field) {
            if (trim((string) $this->{$field}) !== '') {
                return true;
            }
        }

        return trim($this->branch) !== '' || $this->env !== AppEnv::DEFAULT || $this->appKind !== 'laravel' || $this->octane;
    }

    /** Make $id the server the create form (and the create job) talks to, and load what it offers. Only servers the user manages. */
    protected function selectCreateServer(int $id, bool $keepChoices): void
    {
        $servers = $this->manageableServers();
        $server = $servers->firstWhere('id', $id) ?? $servers->first();

        if (! $server) {
            $this->createServerId = 0;

            return;
        }

        $this->createServerId = $server->id;
        $this->serverId = $server->id;
        $this->loadCreateOptions($keepChoices);
    }

    /** Engines, PHP versions and Node runtimes of the create server — keeping a draft's choices when it still offers them. */
    protected function loadCreateOptions(bool $keepChoices): void
    {
        $engine = $this->engine;
        $php = $this->php;
        $nodeVersion = $this->nodeVersion;

        $this->loadAvailableEngines();
        $this->loadInstalledPhpVersions();
        $this->loadNodeRuntimes();
        $this->marketLoaded = false;
        if ($this->appKind === 'marketplace') {
            $this->loadMarket();
        }

        if ($keepChoices && $engine !== '' && in_array($engine, array_column($this->availableEngines, 'engine'), true)) {
            $this->engine = $engine;
        }
        if ($keepChoices && $nodeVersion !== '' && in_array($nodeVersion, array_map(fn (array $r) => (string) $r['major'], $this->nodeRuntimes), true)) {
            $this->nodeVersion = $nodeVersion;
        }
        $this->php = $keepChoices && in_array($php, $this->installedPhpVersions, true) ? $php : $this->defaultPhpForNewApp();
        $this->settleDbWhere();
    }

    /**
     * Where the database of the kind chosen can be on the create server: here, a file, elsewhere, or none
     * where there is no database server and the kind can do without. Empty: the form does not ask.
     *
     * @return list<string>
     */
    protected function dbPlaces(): array
    {
        if ($this->appKind === 'marketplace') {
            return $this->marketDbPlaces();
        }
        if (! $this->elsewhereSupported || ! in_array($this->appKind, self::DB_ELSEWHERE_KINDS, true)) {
            return [];
        }

        return array_values(array_filter([
            $this->noLocalServer ? null : 'server',
            $this->appKind === 'wordpress' ? null : 'sqlite',
            'external',
            $this->noLocalServer && $this->appKind !== 'laravel' ? 'none' : null,
        ]));
    }

    /** Keep the place chosen while the server and the kind still have it; else the first: this server, or SQLite without one. */
    protected function settleDbWhere(): void
    {
        $places = $this->dbPlaces();
        if (! in_array($this->dbWhere, $places, true)) {
            $this->dbWhere = $places[0] ?? 'server';
        }
    }

    public function updatedDbWhere(): void
    {
        $this->settleDbWhere();
        // "No database" is ticked for a database here: it does not follow to another place.
        if ($this->dbWhere !== 'server') {
            $this->noDb = false;
        }
    }

    /** The create form says where the app's database is, and it is not this server. */
    protected function dbIsElsewhere(): bool
    {
        return $this->dbWhere !== 'server' && in_array($this->dbWhere, $this->dbPlaces(), true);
    }

    /** @return array<string, mixed> */
    protected function dbElsewhereRules(): array
    {
        if (! $this->dbIsElsewhere() || $this->dbWhere !== 'external') {
            return [];
        }
        foreach (['extHost', 'extPort', 'extName', 'extUser'] as $field) {
            $this->{$field} = trim($this->{$field});
        }
        // The address as providers show it: host:port.
        if ($this->extPort === '' && preg_match('/^([^:]+):(\d{1,5})$/', $this->extHost, $m) === 1) {
            [$this->extHost, $this->extPort] = [$m[1], $m[2]];
        }

        return [
            'extEngine' => ['required', 'in:mariadb,pgsql'],
            'extHost' => ['required', 'regex:/^[A-Za-z0-9_]([A-Za-z0-9._-]{0,251}[A-Za-z0-9])?$/'],
            'extPort' => ['nullable', 'integer', 'between:1,65535'],
            'extName' => ['nullable', 'regex:/^[A-Za-z0-9_][A-Za-z0-9_$.-]{0,63}$/'],
            'extUser' => ['nullable', 'regex:/^[^\s\'"\\\\`#]{1,128}$/'],
            'extPassword' => ['required', 'string', 'max:256', 'not_regex:/[\x00-\x1f\x7f]/'],
        ];
    }

    /** @return array<string, string> */
    protected function dbElsewhereMessages(): array
    {
        return [
            'extHost.required' => 'The address of the database is required.',
            'extHost.regex' => 'A name or an IPv4 address, such as db.example.com, without https:// or mysql://.',
            'extPort.integer' => 'A port is a number between 1 and 65535.',
            'extPort.between' => 'A port is a number between 1 and 65535.',
            'extName.regex' => 'A database name: letters, digits, _, $, . and - (64 characters at most).',
            'extUser.regex' => 'A user name without blanks, quotes, # or backslashes.',
            'extPassword.required' => 'The password of the database user is required.',
            'extPassword.max' => 'A password of 256 characters at most.',
            'extPassword.not_regex' => 'A password on one line.',
        ];
    }

    /** What the API is told of a database that is not this server's. @return array<string, mixed> */
    protected function dbElsewherePayload(): array
    {
        if (! $this->dbIsElsewhere()) {
            return [];
        }
        if ($this->dbWhere !== 'external') {
            return $this->dbWhere === 'sqlite' ? ['sqlite' => true] : ['no_db' => true];
        }
        $engine = $this->appKind === 'wordpress' || $this->marketOnMysql() ? 'mariadb' : $this->extEngine;
        $payload = ['engine' => $engine, 'db_host' => $this->extHost, 'db_password' => $this->extPassword];
        foreach (['db_name' => $this->extName, 'db_user' => $this->extUser] as $key => $value) {
            if ($value !== '') {
                $payload[$key] = $value;
            }
        }
        if ($this->extPort !== '') {
            $payload['db_port'] = (int) $this->extPort;
        }
        if ($this->extSsl && $this->appKind === 'laravel' && $engine === 'mariadb') {
            $payload['db_ssl'] = true;
        }
        if (! $this->extCheck) {
            $payload['db_check'] = false;
        }

        return $payload;
    }

    public function setAppKind(string $kind): void
    {
        $previous = $this->appKind;
        $this->appKind = in_array($kind, ['laravel', 'wordpress', 'symfony', 'rust', 'go', 'node', 'custom', 'marketplace'], true) ? $kind : 'laravel';
        $this->resetErrorBag();

        // The engine a type starts from is its own: PostgreSQL for a Laravel Rust app where the server
        // has it (preferredEngine), the server's default for the others. A choice made within a type stays.
        if ($this->availableEngines !== [] && in_array($this->appKind, self::COMPILED_KINDS, true) !== in_array($previous, self::COMPILED_KINDS, true)) {
            $this->engine = $this->preferredEngine();
        }

        if ($this->appKind !== 'laravel') {
            $this->octane = false;
        }
        // A Laravel, a Symfony and a Laravel Rust app are created with a database: an engine is chosen from the start.
        if (in_array($this->appKind, ['laravel', 'symfony', 'rust', 'go'], true) && $this->engine === '' && $this->availableEngines !== []) {
            $this->engine = $this->preferredEngine();
        }
        if ($this->appKind !== 'wordpress') {
            $this->wordpressLayout = 'classic';
        }
        if (! in_array($this->appKind, ['wordpress', 'symfony', 'rust', 'go'], true)) {
            $this->noDb = false;
        }
        // What one type asks for does not follow to another.
        if ($this->appKind !== 'symfony') {
            $this->symfonyWorker = false;
            $this->symfonyScheduler = false;
        }
        if (! in_array($this->appKind, self::COMPILED_KINDS, true)) {
            $this->rustSsr = false;
        }
        if ($this->appKind !== 'go') {
            $this->goMain = '';
        }
        if ($this->appKind !== 'marketplace') {
            $this->marketId = '';
        } elseif (! $this->marketLoaded || $this->marketUnavailable !== null) {
            $this->loadMarket();
        }
        $this->settleDbWhere();

        // A Laravel Rust app builds its frontend with one of the server's Node versions.
        if (in_array($this->appKind, ['node', 'rust', 'go'], true) && $this->nodeRuntimes === [] && ! $this->nodeUnsupported) {
            $this->loadNodeRuntimes();
        }
    }

    public function updatedNodeFramework(string $value): void
    {
        if (isset(self::NODE_PRESETS[$value])) {
            $this->nodeMode = self::NODE_PRESETS[$value]['mode'];
        }
    }

    /** Placeholder values shown in the Node fields (what Cipi applies when left empty). */
    public function nodePreset(): array
    {
        return self::NODE_PRESETS[$this->nodeFramework] ?? [
            'mode' => $this->nodeMode,
            'build' => 'npm run build',
            'start' => 'npm run start',
            'output' => 'dist',
        ];
    }

    protected function loadInstalledPhpVersions(): void
    {
        $this->installedPhpVersions = (array) config('cipi-gui.php_versions', ['8.4', '8.5']);
        $this->legacyPhpVersions = [];
        $this->defaultPhpVersion = null;

        try {
            $data = $this->client()->listPhp();
            if (isset($data['default']) && is_string($data['default']) && $data['default'] !== '') {
                $this->defaultPhpVersion = $data['default'];
            }
            // A legacy version is installed and cannot host a new app: the API
            // refuses it, so it is not offered (nor proposed as the default,
            // on a server whose `php` command is still one).
            $versions = PhpVersions::assignable($data);
            $this->legacyPhpVersions = PhpVersions::legacy($data);
            if ($versions !== []) {
                $this->installedPhpVersions = $versions;
            }
        } catch (CipiApiException) {
            // Older API or missing php-view: keep the config hints.
        }
    }

    protected function defaultPhpForNewApp(): string
    {
        if ($this->defaultPhpVersion !== null && in_array($this->defaultPhpVersion, $this->installedPhpVersions, true)) {
            return $this->defaultPhpVersion;
        }

        return end($this->installedPhpVersions) ?: '8.5';
    }

    protected function loadNodeRuntimes(): void
    {
        $this->nodeRuntimes = [];
        $this->nodeUnsupported = false;
        $this->nodeVersion = '';

        try {
            $this->nodeRuntimes = array_values(array_filter(
                $this->client()->listNodeRuntimes(),
                fn ($item) => is_array($item) && ! empty($item['major']),
            ));
        } catch (CipiApiException $e) {
            if ($this->isUnsupported($e)) {
                $this->nodeUnsupported = true;

                return;
            }
            $this->handleApiError($e);
        }
    }

    protected function loadAvailableEngines(): void
    {
        $this->availableEngines = [];
        $this->engine = '';
        $this->noLocalServer = false;
        $this->elsewhereSupported = false;

        try {
            $data = $this->client()->listDatabaseEngines();
            // Both said in so many words: an older server says nothing, and drops the fields it does not know.
            $this->noLocalServer = ($data['local'] ?? null) === false;
            $this->elsewhereSupported = ($data['apps_elsewhere'] ?? null) === true;
            $engines = is_array($data['engines'] ?? null) ? $data['engines'] : [];
            $this->rememberEngineServers($this->currentServer()?->id, $engines);

            $this->availableEngines = array_values(array_filter(
                $engines,
                fn ($item) => is_array($item)
                    && is_string($item['engine'] ?? null)
                    && in_array($item['status'] ?? '', ['installed', 'running'], true),
            ));

            $this->engine = $this->preferredEngine();
        } catch (CipiApiException $e) {
            // Older API without /dbs/engines — omit the engine selector.
            if (! $this->isUnsupported($e)) {
                $this->handleApiError($e);
            }
        }
    }

    /**
     * The engine the form starts from. A Laravel Rust app compiles its database driver into the binary,
     * and the skeleton Laravel publishes builds PostgreSQL's alone: where the server has PostgreSQL the
     * form starts there, so that skeleton deploys as it is. Every other type: the server's default.
     */
    protected function preferredEngine(): string
    {
        if (in_array($this->appKind, self::COMPILED_KINDS, true) && $this->hasPostgres()) {
            return 'pgsql';
        }

        return $this->defaultEngine();
    }

    /**
     * The branch, when one was typed. Left empty, nothing is sent and the server decides: main when the
     * repository has it, else the branch the repository calls its default — "main" filled in by the form
     * made an app of a repository whose only branch is 0.x fail its first deploy. A server before that
     * takes main, as it did when the form sent it.
     *
     * @return array{branch?: string}
     */
    protected function branchPayload(): array
    {
        $branch = trim($this->branch);

        return $branch === '' ? [] : ['branch' => $branch];
    }

    /**
     * `public` only when ticked, and only with a repository: a public
     * repository that is not ours is read over https, with no deploy key and
     * no webhook on it — the app deploys when asked, never on push.
     *
     * @return array{public?: true}
     */
    protected function publicRepoPayload(): array
    {
        return $this->publicRepo && trim($this->repository) !== '' ? ['public' => true] : [];
    }

    /** An app with a server of its own, as the form stands: Node SSR, Laravel Rust, Laravel Go. */
    public function createHasOwnServer(): bool
    {
        return in_array($this->appKind, self::COMPILED_KINDS, true) || ($this->appKind === 'node' && $this->nodeMode === 'ssr');
    }

    /**
     * shared_dirs and switch for the create payload, only when set: a server that does not
     * know them is never sent them. Null, with the error on its field, for a directory that
     * is not one of the repository.
     *
     * @return array{shared_dirs?: list<string>, switch?: string}|null
     */
    protected function sharedSwitchPayload(): ?array
    {
        $payload = [];
        if ($this->appKind !== 'custom') {
            $dirs = [];
            foreach (preg_split('/[\s,]+/', $this->createSharedDirs) ?: [] as $dir) {
                $dir = preg_replace('#^(\./)+#', '', rtrim(trim($dir), '/')) ?? '';
                if ($dir === '' || in_array($dir, $dirs, true)) {
                    continue;
                }
                if (! preg_match('#^[A-Za-z0-9_][A-Za-z0-9._/-]{0,120}$#', $dir) || str_contains($dir, '..') || str_contains($dir, '//')) {
                    $this->addError('createSharedDirs', "'{$dir}' is not a directory inside the repository: public/uploads, var/data.");

                    return null;
                }
                $dirs[] = $dir;
            }
            if (count($dirs) > 10) {
                $this->addError('createSharedDirs', 'At most 10 directories.');

                return null;
            }
            if ($dirs !== []) {
                $payload['shared_dirs'] = $dirs;
            }
        }
        // Blue/green is what every such app does: only the other choice is said.
        if ($this->createHasOwnServer() && $this->createSwitch === 'recreate') {
            $payload['switch'] = 'recreate';
        }

        return $payload;
    }

    /** Whether the create form's server has PostgreSQL among its engines. */
    protected function hasPostgres(): bool
    {
        return in_array('pgsql', array_column($this->availableEngines, 'engine'), true);
    }

    protected function defaultEngine(): string
    {
        foreach ($this->availableEngines as $item) {
            if (! empty($item['default'])) {
                return (string) $item['engine'];
            }
        }

        return (string) ($this->availableEngines[0]['engine'] ?? '');
    }

    /**
     * WordPress, Symfony, Laravel Rust (API 1.52+ / Cipi 5.23.0+): `framework` names the type and a
     * repository is required, as for a Laravel app — an SFTP-only site is a custom app.
     */
    protected function createFrameworkApp(): void
    {
        $framework = self::FRAMEWORK_KINDS[$this->appKind];
        $isRust = in_array($this->appKind, self::COMPILED_KINDS, true);   // Laravel Rust or Laravel Go
        $this->goMain = $this->appKind === 'go' ? trim($this->goMain) : '';
        $isWordPress = $this->appKind === 'wordpress';
        $reserved = implode(',', (array) config('cipi-gui.reserved_usernames', []));
        $engines = array_column($this->availableEngines, 'engine');

        $this->env = trim($this->env);
        $elsewhere = $this->dbIsElsewhere();
        $this->dbName = $this->noDb || $elsewhere ? '' : trim($this->dbName);
        $this->assetBuild = trim($this->assetBuild);

        $rules = [
            'user' => ['required', 'regex:/^[a-z][a-z0-9]{2,31}$/', 'not_in:'.$reserved],
            'domain' => ['required', 'string', 'max:255', 'regex:/^(\*\.)?([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i'],
            'env' => ['required', 'string', 'max:'.AppEnv::MAX_LENGTH, AppEnv::rule()],
            'repository' => ['required', 'string', 'max:512'],
            'branch' => ['nullable', 'string', 'max:64'],
        ];
        if ($this->dbName !== '') {
            $rules['dbName'] = ['regex:/^[a-z][a-z0-9_]{1,63}$/'];
        }
        if ($isRust) {
            $rules += [
                'nodeVersion' => ['nullable', 'string', 'max:8'],
                'nodeBuild' => ['nullable', 'string', 'max:256'],
                'nodeHealthPath' => ['nullable', 'string', 'max:128', 'regex:/^\//'],
            ];
            if ($this->goMain !== '' && $this->goMain !== '.') {
                $rules['goMain'] = ['string', 'max:130', 'regex:/^\.\/[A-Za-z0-9_][A-Za-z0-9_.\/-]{0,127}$/', 'not_regex:/\.\./'];
            }
        } else {
            $rules['php'] = ['required', 'regex:/^\d+\.\d+$/'];
            $rules['assetBuild'] = ['nullable', 'string', BuildCommand::rule()];
            if ($isWordPress) {
                $rules['wordpressLayout'] = ['required', 'in:'.implode(',', array_keys(self::WORDPRESS_LAYOUTS))];
            } else {
                $rules['docroot'] = ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\/-]*$/'];
            }
        }
        // An engine is chosen for the database of a Laravel Rust and of a Symfony app (each has one
        // unless told not to). WordPress runs on MySQL/MariaDB: nothing to choose.
        $wantsEngine = $engines !== [] && ! $isWordPress && ! $this->noDb && ! $elsewhere;
        if ($wantsEngine) {
            if ($this->engine === '') {
                $this->engine = $this->preferredEngine();
            }
            $rules['engine'] = ['required', 'in:'.implode(',', $engines)];
        }

        if ($this->createServerId === 0 || ! $this->serverAllowed(Access::MANAGE, $this->createServerId)) {
            return;
        }

        $this->validate($rules + $this->dbElsewhereRules(), $this->dbElsewhereMessages() + [
            'repository.required' => 'A Git repository is required: each deploy is a release of it. A site uploaded over SFTP is a Custom PHP app.',
            'dbName.regex' => 'A database name: lowercase letters, digits and _, starting with a letter (2 to 64 characters).',
            'user.regex' => 'Use 3–32 lowercase letters or digits, starting with a letter.',
            'user.not_in' => 'This name is reserved on Cipi servers.',
            'domain.regex' => 'Enter a hostname such as app.example.com or *.example.com.',
            'env.regex' => AppEnv::message(),
            'env.max' => AppEnv::message(),
            'nodeHealthPath.regex' => 'The health path starts with /.',
            'goMain.regex' => 'The main package is a directory of the repository, such as ./cmd/server.',
            'goMain.not_regex' => 'The main package is a directory of the repository, such as ./cmd/server.',
        ]);

        $payload = [
            'user' => $this->user, 'domain' => strtolower($this->domain), 'env' => $this->env,
            'framework' => $framework, 'repository' => $this->repository,
        ] + $this->branchPayload() + $this->publicRepoPayload();
        if ($isRust) {
            foreach (['node_version' => $this->nodeVersion, 'build' => $this->nodeBuild, 'health_path' => $this->nodeHealthPath] as $key => $value) {
                if (trim($value) !== '') {
                    $payload[$key] = trim($value);
                }
            }
            // On by default on the server: only "off" is said.
            if (! $this->rustQueue) {
                $payload['queue'] = false;
            }
            if (! $this->rustScheduler) {
                $payload['scheduler'] = false;
            }
            if ($this->rustSsr) {
                $payload['ssr'] = true;
            }
            if ($this->goMain !== '' && $this->goMain !== '.') {
                $payload['go_main'] = $this->goMain;
            }
        } else {
            $payload['php'] = $this->php;
            // Symfony: Messenger workers made with the app — off unless asked for.
            if ($this->appKind === 'symfony') {
                if ($this->symfonyWorker) {
                    $payload['worker'] = true;
                }
                if ($this->symfonyScheduler) {
                    $payload['scheduler'] = true;
                }
            }
            if ($isWordPress) {
                if (($layoutDocroot = self::WORDPRESS_LAYOUTS[$this->wordpressLayout]) !== '') {
                    $payload['docroot'] = $layoutDocroot;
                }
            } elseif (! $isWordPress && trim($this->docroot) !== '') {
                $payload['docroot'] = trim($this->docroot);
            }
            if ($this->assetBuild !== '') {
                $payload['node_build'] = $this->assetBuild;
            }
        }
        if ($elsewhere) {
            $payload += $this->dbElsewherePayload();
        } elseif ($this->noDb) {
            $payload['no_db'] = true;
        } elseif ($this->dbName !== '') {
            $payload['db'] = $this->dbName;
        }
        if ($wantsEngine && $this->engine !== '') {
            $payload['engine'] = $this->engine;
        }

        if (($extra = $this->sharedSwitchPayload()) === null) {
            return;
        }
        $payload += $extra;

        $label = ['wordpress' => 'WordPress', 'symfony' => 'Symfony', 'rust' => 'Laravel Rust', 'go' => 'Laravel Go'][$this->appKind];
        if ($this->startJob("Create {$label} app {$this->user}".$this->jobServerSuffix(), fn (CipiApiClient $api) => $api->createApp($payload))) {
            $this->showCreateModal = false;
            $this->createDraft = true;
            $this->extPassword = '';
        }
    }

    public function createApp(): void
    {
        if ($this->appKind === 'marketplace') {
            $this->installFromMarket();

            return;
        }
        if (isset(self::FRAMEWORK_KINDS[$this->appKind])) {
            $this->createFrameworkApp();

            return;
        }

        $isNode = $this->appKind === 'node';
        $isCustom = $this->appKind === 'custom';
        $reserved = implode(',', (array) config('cipi-gui.reserved_usernames', []));

        $this->env = trim($this->env);

        $rules = [
            'user' => ['required', 'regex:/^[a-z][a-z0-9]{2,31}$/', 'not_in:'.$reserved],
            'domain' => ['required', 'string', 'max:255', 'regex:/^(\*\.)?([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i'],
            'env' => ['required', 'string', 'max:'.AppEnv::MAX_LENGTH, AppEnv::rule()],
            'octane' => ['boolean'],
        ];

        if ($isNode) {
            $rules += [
                'repository' => ['required', 'string', 'max:512'],
                'branch' => ['nullable', 'string', 'max:64'],
                'nodeMode' => ['required', 'in:spa,static,ssr'],
                'nodeFramework' => ['nullable', 'in:'.implode(',', array_keys(self::NODE_PRESETS))],
                'nodeVersion' => ['nullable', 'string', 'max:8'],
                'nodeBuild' => ['nullable', 'string', 'max:256'],
                'nodeStart' => ['nullable', 'string', 'max:256'],
                'nodeOutput' => ['nullable', 'string', 'max:128'],
                'nodeHealthPath' => ['nullable', 'string', 'max:128', 'regex:/^\//'],
            ];
        } else {
            $rules['php'] = ['required', 'regex:/^\d+\.\d+$/'];

            if (! $isCustom) {
                $rules['repository'] = ['required', 'string', 'max:512'];
                $rules['branch'] = ['nullable', 'string', 'max:64'];
                if ($this->availableEngines !== [] && ! $this->dbIsElsewhere()) {
                    $rules['engine'] = ['required', 'in:'.implode(',', array_column($this->availableEngines, 'engine'))];
                }
                $this->assetBuild = trim($this->assetBuild);
                $rules['assetBuild'] = ['nullable', 'string', BuildCommand::rule()];
            } else {
                $rules['repository'] = ['nullable', 'string', 'max:512'];
                $rules['branch'] = ['nullable', 'string', 'max:64'];
                $rules['docroot'] = ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\/-]*$/'];
            }
        }

        // A database made with a custom or a Node app: a Laravel app is created with its own.
        $this->dbName = $isNode || $isCustom ? trim($this->dbName) : '';
        if ($this->dbName !== '') {
            $rules['dbName'] = ['regex:/^[a-z][a-z0-9_]{1,63}$/'];
            // One engine on the server: there is no list to choose from, and nothing to ask.
            if ($this->engine === '' && $this->availableEngines !== []) {
                $this->engine = $this->preferredEngine();
            }
            if ($this->availableEngines !== []) {
                $rules['engine'] = ['required', 'in:'.implode(',', array_column($this->availableEngines, 'engine'))];
            }
        }

        if ($this->createServerId === 0 || ! $this->serverAllowed(Access::MANAGE, $this->createServerId)) {
            return;
        }

        $this->validate($rules + $this->dbElsewhereRules(), $this->dbElsewhereMessages() + [
            'dbName.regex' => 'A database name: lowercase letters, digits and _, starting with a letter (2 to 64 characters).',
            'user.regex' => 'Use 3–32 lowercase letters or digits, starting with a letter.',
            'user.not_in' => 'This name is reserved on Cipi servers.',
            'domain.regex' => 'Enter a hostname such as app.example.com or *.example.com.',
            'env.regex' => AppEnv::message(),
            'env.max' => AppEnv::message(),
            'nodeHealthPath.regex' => 'The health path starts with /.',
            'goMain.regex' => 'The main package is a directory of the repository, such as ./cmd/server.',
            'goMain.not_regex' => 'The main package is a directory of the repository, such as ./cmd/server.',
        ]);

        // `env` is validated and dropped by servers before API 1.36 (production there).
        $payload = ['user' => $this->user, 'domain' => strtolower($this->domain), 'env' => $this->env];

        if ($isNode) {
            $payload += ['node' => $this->nodeMode, 'repository' => $this->repository] + $this->branchPayload() + $this->publicRepoPayload();
            foreach ([
                'framework' => $this->nodeFramework,
                'node_version' => $this->nodeVersion,
                'build' => $this->nodeBuild,
                'start' => $this->nodeMode === 'ssr' ? $this->nodeStart : '',
                'output' => $this->nodeMode !== 'ssr' ? $this->nodeOutput : '',
                'health_path' => $this->nodeMode === 'ssr' ? $this->nodeHealthPath : '',
            ] as $key => $value) {
                if (trim($value) !== '') {
                    $payload[$key] = trim($value);
                }
            }
        } else {
            $payload += ['php' => $this->php, 'custom' => $isCustom];

            if ($this->repository !== '') {
                $payload['repository'] = $this->repository;
                $payload += $this->branchPayload() + $this->publicRepoPayload();
            }
            // Always said for a custom app: "/" is htdocs itself. A Cipi older
            // than 5.18.0 asks for the docroot when it is not given, with no
            // terminal to answer, and the create stops right there.
            if ($isCustom) {
                $payload['docroot'] = $this->docroot !== '' ? $this->docroot : '/';
            }
            if (! $isCustom && $this->dbIsElsewhere()) {
                $payload += $this->dbElsewherePayload();
            } elseif (! $isCustom && $this->engine !== '') {
                $payload['engine'] = $this->engine;
            }
            if (! $isCustom && $this->octane) {
                $payload['octane'] = true;
            }
            // Only Laravel apps take node_build; the API answers 422 on custom and Node apps.
            if (! $isCustom && $this->assetBuild !== '') {
                $payload['node_build'] = $this->assetBuild;
            }
        }

        if ($this->dbName !== '') {
            $payload['db'] = $this->dbName;
            if ($this->engine !== '') {
                $payload['engine'] = $this->engine;
            }
        }

        if (($extra = $this->sharedSwitchPayload()) === null) {
            return;
        }
        $payload += $extra;

        if ($this->startJob("Create app {$this->user}".$this->jobServerSuffix(), fn (CipiApiClient $api) => $api->createApp($payload))) {
            // Kept until the job succeeds, so a refused name or domain can be fixed and resent. Not the password.
            $this->showCreateModal = false;
            $this->createDraft = true;
            $this->extPassword = '';
        }
    }

    /** " on fra1" when more than one server is connected — jobs can target any of them. */
    protected function jobServerSuffix(): string
    {
        if (CipiServer::where('is_active', true)->count() < 2) {
            return '';
        }

        return ' on '.($this->currentServer()?->name ?? 'server');
    }

    // ── Row actions (each row carries its server) ─────────────────────

    public function deploy(string $name, int|string $serverId = 0): void
    {
        if (! $this->useServer($this->serverRef($serverId)) || ! $this->appAllowed('deploy', (int) $this->serverId, $name)) {
            return;
        }

        $this->startJob("Deploy {$name}".$this->jobServerSuffix(), fn (CipiApiClient $api) => $api->deploy($name));
    }

    public function toggleSuspend(string $name, bool $suspended, int|string $serverId = 0): void
    {
        if (! $this->useServer($this->serverRef($serverId)) || ! $this->appAllowed('edit', (int) $this->serverId, $name)) {
            return;
        }

        $this->startJob(
            ($suspended ? 'Unsuspend ' : 'Suspend ').$name.$this->jobServerSuffix(),
            fn (CipiApiClient $api) => $suspended ? $api->unsuspendApp($name) : $api->suspendApp($name),
        );
    }

    public function confirmDeleteApp(string $name, int|string $serverId = 0): void
    {
        if (! $this->useServer($this->serverRef($serverId)) || ! $this->appAllowed('delete', (int) $this->serverId, $name)) {
            return;
        }

        $this->deleteAppName = $name;
        $this->deleteServerName = (string) ($this->currentServer()?->name ?? '');
        $this->deleteConfirmation = '';
        $this->resetErrorBag();
    }

    public function cancelDeleteApp(): void
    {
        $this->deleteAppName = '';
        $this->deleteServerName = '';
        $this->deleteConfirmation = '';
    }

    public function deleteApp(): void
    {
        $name = $this->deleteAppName;
        if ($name === '') {
            return;
        }

        if ($this->deleteConfirmation !== $name) {
            $this->addError('deleteConfirmation', 'Type the app name to confirm.');

            return;
        }

        if (! $this->appAllowed('delete', (int) $this->serverId, $name)) {
            return;
        }

        if ($this->startJob("Delete app {$name}".$this->jobServerSuffix(), fn (CipiApiClient $api) => $api->deleteApp($name))) {
            $this->cancelDeleteApp();
        }
    }

    protected function onJobCompleted(array $data): void
    {
        if (str_starts_with($this->jobLabel, 'Create app') || (str_starts_with($this->jobLabel, 'Install ') && $this->appKind === 'marketplace')) {
            $this->resetCreateFields();
        }

        $this->loadApps();
    }

    /** The server may have changed partway (an app half created or deleted): show what it has now. */
    protected function onJobFailed(array $data): void
    {
        $this->loadApps();
    }

    /** @param  array<string, mixed>  $patch */
    #[On('app-changed')]
    public function onAppChanged(string $name, array $patch, ?int $serverId = null): void
    {
        foreach ($this->apps as $index => $app) {
            if (($app['app'] ?? '') === $name && ($serverId === null || (int) ($app['server_id'] ?? 0) === $serverId)) {
                $this->apps[$index] = array_merge($app, $patch);

                return;
            }
        }
    }

    public function render(): ScreenView
    {
        $servers = $this->fleet ? $this->activeServers() : collect(array_filter([$this->currentServer()]));
        $scopeServer = $this->scopeServerId !== 0 ? $servers->firstWhere('id', $this->scopeServerId) : null;
        if (! $this->fleet) {
            $scopeServer = $servers->first();
        }
        $scopeId = $scopeServer?->id ?? 0;
        $createServers = $this->manageableServers();

        // The previews of a branch go under the app they are of: what is counted, and filtered, is the app.
        $groups = AppGroups::of($this->apps);

        $serverCounts = [];
        foreach ($groups as $group) {
            $serverCounts[$group['app']['server_id']] = ($serverCounts[$group['app']['server_id']] ?? 0) + 1;
        }

        $scoped = $scopeId === 0 ? $groups : array_values(array_filter($groups, fn (array $group) => (int) $group['app']['server_id'] === $scopeId));

        // A type the URL names and this panel does not know is no filter.
        $type = isset(self::APP_TYPES[$this->kindFilter]) ? $this->kindFilter : 'all';
        $counts = ['all' => count($scoped)] + array_fill_keys(array_keys(self::APP_TYPES), 0);
        foreach ($scoped as $group) {
            $counts[$this->appType($group['app'])]++;
        }

        // The two menus above the list: every server, and every type an app can be.
        $serverOptions = [['value' => '0', 'label' => 'All servers', 'count' => count($groups)]];
        foreach ($servers as $s) {
            $serverOptions[] = ['value' => $s->publicId(), 'label' => $s->name, 'hint' => $s->host, 'count' => $serverCounts[$s->id] ?? 0, 'dot' => isset($this->serverErrors[$s->id]) ? 'dot-red' : 'dot-green'];
        }
        $typeOptions = [['value' => 'all', 'label' => 'All types', 'count' => $counts['all']]];
        foreach (self::APP_TYPES as $key => $label) {
            $typeOptions[] = ['value' => $key, 'label' => $label, 'count' => $counts[$key]];
        }

        // A preview is made like its app: the type that is asked for is the app's.
        $visible = $type === 'all' ? $scoped : array_values(array_filter($scoped, fn (array $group) => $this->appType($group['app']) === $type));

        // A preview is also found by its branch, which is what it is called in the list.
        $needle = mb_strtolower(trim($this->search));
        if ($needle !== '') {
            $visible = AppGroups::matching($visible, function (array $app) use ($needle): bool {
                $haystack = mb_strtolower(implode(' ', [
                    $app['app'] ?? '', $app['domain'] ?? '', implode(' ', $app['aliases'] ?? []), $app['repository'] ?? '', $app['server_name'] ?? '', $app['env'] ?? '',
                    ($app['preview_of'] ?? null) !== null ? ($app['branch'] ?? '') : '',
                ]));

                return str_contains($haystack, $needle);
            });
        }

        $errors = $scopeId === 0 ? $this->serverErrors : array_intersect_key($this->serverErrors, [$scopeId => true]);

        // What the page reads of each row: what the list says of an app, worked out here.
        $rows = array_map(function (array $app): array {
            $kind = $this->appKind($app);
            $linked = array_values(array_filter($app['databases'] ?? [], 'is_array'));

            return [
                'app' => (string) $app['app'],
                'server_id' => (string) PublicId::server((int) $app['server_id']),
                'server_name' => (string) $app['server_name'],
                'domain' => (string) ($app['domain'] ?? ''),
                'aliases' => count($app['aliases'] ?? []),
                'env' => (string) ($app['env'] ?? ''),
                'branch' => (string) ($app['branch'] ?? ''),
                'kind' => $kind,
                'kind_label' => $this->appKindLabel($app),
                'runtime_label' => $this->appRuntimeLabel($app),
                'runtime' => $kind === 'node' ? 'Node '.(($app['node_version'] ?? '') ?: 'default') : 'PHP '.(($app['php'] ?? '') ?: '—'),
                'octane' => ! empty($app['octane']) ? $this->runtimeLabel($app['octane'], $app['octane_port'] ?? null) : null,
                'engine_label' => $kind === 'laravel' || ($app['db_at'] ?? null) !== null ? $this->databaseLabel($app) : null,
                'linked' => array_map(fn (array $d) => ['name' => (string) ($d['name'] ?? ''), 'engine' => $this->engineLabel($d['engine'] ?? null)], $linked),
                'has_repository' => ($app['repository'] ?? '') !== '',
                'suspended' => (bool) ($app['suspended'] ?? false),
                'force_https' => (bool) ($app['force_https'] ?? false),
                'basic_auth' => (bool) ($app['basic_auth'] ?? false),
                'redirect_to' => ! empty($app['redirect']['enabled']) ? (string) ($app['redirect']['to'] ?? '') : null,
                'preview_of' => $app['preview_of'] ?? null,
                'nested' => (bool) ($app['nested'] ?? false),
                'has_nested' => (bool) ($app['has_nested'] ?? false),
                'nested_last' => (bool) ($app['nested_last'] ?? false),
                'can' => array_map('boolval', $app['can'] ?? []),
                'url' => route('cipi-gui.apps.show', ['name' => $app['app'], 'server' => PublicId::server((int) $app['server_id'])]),
                'site_url' => $this->siteUrl($app),
                'icon' => \Illuminate\Support\Facades\URL::signedRoute('cipi-gui.site-icon', ['site' => $this->siteUrl($app), 'name' => $app['app']], absolute: false),
                'last_deploy' => $this->deploysLoaded ? $this->lastDeployCell($app) : null,
            ];
        }, AppGroups::rows($visible));

        // A server as the page names it: its UUID (5.2.0).
        $brief = fn (?CipiServer $server): ?array => $server ? ['id' => $server->publicId(), 'name' => (string) $server->name, 'host' => (string) $server->host] : null;
        $user = $this->panelUser();
        $preset = $this->nodePreset();

        return $this->view('apps', [
            'servers' => $servers->map($brief)->values()->all(),
            'fleet' => $this->fleet,
            'multiServer' => $this->fleet && $servers->count() > 1,
            'createServers' => $createServers->map($brief)->values()->all(),
            'canCreate' => $createServers->isNotEmpty(),
            'scopeServer' => $brief($scopeServer),
            'scopeId' => $scopeId === 0 ? '0' : (string) PublicId::server($scopeId),
            'serverErrors' => array_map(fn (int $id) => ['id' => (string) PublicId::server($id), 'name' => $servers->firstWhere('id', $id)?->name ?? 'Server', 'message' => $errors[$id]], array_keys($errors)),
            'scopeFailed' => $scopeId !== 0 ? isset($this->serverErrors[$scopeId]) : ($this->apps === [] && $this->serverErrors !== []),
            'scopedCount' => count($scoped),
            'rows' => $rows,
            'visibleCount' => count($visible),
            'visiblePreviews' => AppGroups::previewCount($visible),
            'typeFilter' => $type,
            'typeLabel' => self::APP_TYPES[$type] ?? '',
            'serverOptions' => $serverOptions,
            'typeOptions' => $typeOptions,
            'isAdmin' => Access::isAdmin($user),
            'otherServers' => ! $this->fleet && $servers->count() === 1 && Access::visibleServers($user)->count() > 1,
            'urls' => [
                'servers' => route('cipi-gui.servers'),
                'php' => route('cipi-gui.server-manage', ['serverId' => PublicId::server($this->createServerId ?: null)]).'?tab=php',
            ],
            // The create dialog.
            'createServer' => $brief($servers->firstWhere('id', $this->createServerId)),
            // What the dialog's menu of servers has chosen, as it names them.
            'createServerKey' => $this->createServerId !== 0 ? (string) PublicId::server($this->createServerId) : '',
            'phpVersions' => array_values($this->installedPhpVersions !== [] ? $this->installedPhpVersions : config('cipi-gui.php_versions')),
            'presets' => array_map(fn (array $p) => (string) $p['label'], self::NODE_PRESETS),
            'preset' => ['build' => (string) ($preset['build'] ?? ''), 'start' => (string) ($preset['start'] ?? ''), 'output' => (string) ($preset['output'] ?? '')],
            'ownServer' => $this->createHasOwnServer(),
            'engines' => array_map(fn (array $item) => [
                'engine' => (string) $item['engine'],
                'label' => (string) ($item['label'] ?? $this->engineLabel($item['engine'])),
                'default' => ! empty($item['default']),
                'port' => $item['port'] ?? null,
            ], $this->availableEngines),
            // Where the new app's database can be; empty where the server cannot be asked for another place.
            'dbPlaces' => $this->dbPlaces(),
            // The application of the marketplace runs on MySQL and MariaDB alone.
            'marketOnMysql' => $this->marketOnMysql(),
            'buildPlaceholder' => BuildCommand::PLACEHOLDER,
            'buildMaxLength' => BuildCommand::MAX_LENGTH,
            'envSuggestions' => AppEnv::SUGGESTIONS,
            'envMaxLength' => AppEnv::MAX_LENGTH,
        ])->title($scopeServer ? 'Apps · '.$scopeServer->name : 'Apps');
    }
}
