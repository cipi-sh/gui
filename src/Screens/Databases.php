<?php

namespace CipiGui\Screens;

use CipiGui\Screens\Concerns\InteractsWithCipiServer;
use CipiGui\Screens\Concerns\ManagesAsyncJobs;
use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Support\DumpLinks;
use CipiGui\Support\Panel;
use CipiGui\Screens\Attributes\Locked;
use CipiGui\Screens\Attributes\Title;
use CipiGui\Screens\Attributes\Url;
use CipiGui\Support\PublicId;

#[Title('Databases')]
class Databases extends Screen
{
    use InteractsWithCipiServer;
    use ManagesAsyncJobs;

    /**
     * `app` and `link` say which app a database belongs to (API 1.39+ / Cipi ≥
     * 5.9.0): linked (cipi db link), own (created with a Laravel app) or
     * namespace (<app>_…). `linkable` is false on a server that does not report it.
     *
     * @var array<int, array{name: string, size: ?string, engine: ?string, user: ?string, app: ?string, link: ?string, linkable: bool, server_id: int, server_name: string, can_manage: bool}>
     */
    public array $databases = [];

    /** @var array<int, list<array{engine: string, status?: string, port?: int|null, default?: bool}>> server id => installed engines */
    public array $enginesByServer = [];

    /** @var array<int, string> server id => default engine */
    public array $defaultEngineByServer = [];

    /** @var array<int, string> server id => why its databases could not be loaded */
    public array $serverErrors = [];

    /**
     * Servers that say they have no database server on the machine (Cipi
     * 5.34.0+): their apps are on SQLite, or read theirs elsewhere — Amazon
     * RDS, another host. Nothing to list there, and nothing to create.
     *
     * @var array<int, bool>
     */
    public array $noLocalServer = [];

    /** Servers whose API has no /dbs/engines (API < 1.12). */
    public array $enginesUnsupported = [];

    public bool $loading = true;

    /** Settings → Panel: every server in one list (fleet view) or the current server only. */
    public bool $fleet = true;

    /** Server whose databases are shown — 0 for every server (`?server=`). */
    #[Url(as: 'server', except: 0, server: true)]
    public int $scopeServerId = 0;

    #[Url(as: 'engine', except: 'all')]
    public string $engineFilter = 'all';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    // Create
    public bool $showCreateModal = false;

    public int $createServerId = 0;

    public string $dbName = '';

    public string $dbEngine = '';

    /** App the new database is shown as belonging to ('' = none) — API 1.39+ / Cipi ≥ 5.9.0. */
    public string $dbApp = '';

    /**
     * What a server can do beyond the list, asked when a dialog needs it:
     * server id → ['uploads' => limits of a dump upload, or null] — null on a
     * server before API 1.39 / Cipi 5.9.0, which also has no links.
     *
     * @var array<int, array{uploads: ?array{max_size: int, chunk_size: int}}>
     */
    public array $features = [];

    /** @var array<int, list<string>> server id → its app names, for the dialogs that link a database */
    public array $appsByServer = [];

    // Link to an app
    public ?string $linkName = null;

    public ?string $linkEngine = null;

    public string $linkApp = '';

    // Restore
    public ?string $restoreName = null;

    public ?string $restoreEngine = null;

    public string $restoreFile = '';

    public string $restoreConfirmation = '';

    /** file (a dump already on the server) | upload (one sent from this computer) */
    public string $restoreMode = 'file';

    /** Pending backup job: the file it returns is remembered for restore. */
    public ?string $pendingBackup = null;

    /**
     * The finished backup whose dump can be downloaded: its job, its database,
     * and what the server says (API 1.64+ / Cipi ≥ 6.0.5) — `allowed` is false
     * when the panel's token there does not name the dbs-download ability.
     *
     * @var array{job: string, database: string, allowed: bool, minutes: int}|null
     */
    #[Locked]
    public ?array $backupDownload = null;

    public function mount(): void
    {
        $this->ensureServerSelected();
        $this->fleet = Panel::fleetView();

        if (! $this->fleet) {
            $this->scopeServerId = (int) ($this->serverId ?? 0);
        }
    }

    /** Called by wire:init so the page paints before the servers answer. */
    public function loadDatabases(): void
    {
        $this->loading = true;
        $this->error = null;
        $this->databases = [];
        $this->enginesByServer = [];
        $this->defaultEngineByServer = [];
        $this->serverErrors = [];
        $this->enginesUnsupported = [];
        $this->noLocalServer = [];

        $servers = $this->fleet ? $this->activeServers() : collect(array_filter([$this->currentServer()]));

        if ($servers->isEmpty()) {
            $this->loading = false;

            return;
        }

        $user = $this->panelUser();
        $engines = CipiApiClient::getForMany($servers, '/dbs/engines');
        $lists = CipiApiClient::getForMany($servers, '/dbs');

        foreach ($servers as $server) {
            $id = $server->id;
            $engineResult = $engines[$id] ?? ['data' => null, 'error' => 'No response', 'status' => 503];
            $listResult = $lists[$id] ?? ['data' => null, 'error' => 'No response', 'status' => 503];

            if (is_array($engineResult['data'])) {
                $installed = array_values(array_filter(
                    is_array($engineResult['data']['engines'] ?? null) ? $engineResult['data']['engines'] : [],
                    fn ($item) => is_array($item) && is_string($item['engine'] ?? null) && in_array($item['status'] ?? '', ['installed', 'running'], true),
                ));
                $this->enginesByServer[$id] = $installed;
                // Said in so many words, and never guessed from an empty list: an older server says nothing.
                if (($engineResult['data']['local'] ?? null) === false) {
                    $this->noLocalServer[$id] = true;
                }
                $this->rememberEngineServers($id, is_array($engineResult['data']['engines'] ?? null) ? $engineResult['data']['engines'] : []);
                $default = $engineResult['data']['default'] ?? null;
                foreach ($installed as $item) {
                    if (! is_string($default) && ! empty($item['default'])) {
                        $default = $item['engine'];
                    }
                }
                $this->defaultEngineByServer[$id] = is_string($default) && $default !== '' ? $default : (string) ($installed[0]['engine'] ?? '');
            } elseif (in_array((int) ($engineResult['status'] ?? 0), [403, 404, 405, 501], true)) {
                $this->enginesUnsupported[$id] = true;
                $this->enginesByServer[$id] = [];
            }

            if (! is_array($listResult['data'])) {
                // No database server, so no list: before Cipi 6.3.0 it is a 503 ("No database
                // engines installed"). It is what the page explains, not a server that is down.
                if (isset($this->noLocalServer[$id])) {
                    continue;
                }
                $this->serverErrors[$id] = $this->friendlyApiError(new CipiApiException((string) ($listResult['error'] ?: 'No response'), (int) ($listResult['status'] ?? 500)));

                continue;
            }

            $canManage = Access::canManageServer($user, $id);
            foreach ($listResult['data'] as $db) {
                if (! is_array($db) || ! isset($db['name']) || self::isClientNoise((string) $db['name'])) {
                    continue;
                }
                $this->databases[] = [
                    'name' => (string) $db['name'],
                    'size' => isset($db['size']) ? (string) $db['size'] : null,
                    'engine' => isset($db['engine']) && is_string($db['engine']) && $db['engine'] !== '' ? $db['engine'] : null,
                    'user' => isset($db['user']) ? (string) $db['user'] : null,
                    'app' => isset($db['app']) && is_string($db['app']) && $db['app'] !== '' ? $db['app'] : null,
                    'link' => isset($db['link']) && is_string($db['link']) && $db['link'] !== '' ? $db['link'] : null,
                    'linkable' => array_key_exists('link', $db),
                    'server_id' => $id,
                    'server_name' => $server->name,
                    'can_manage' => $canManage,
                ];
            }
        }

        usort($this->databases, fn (array $a, array $b) => strcmp($a['name'], $b['name']) ?: strcmp($a['server_name'], $b['server_name']));
        $this->loading = false;
    }

    /**
     * A line a database client printed on stderr, listed as a database by a
     * server whose CLI read both streams as one: "mysql: [Warning] Using a
     * password on the command line interface can be insecure." on a server
     * switched to MySQL, "WARNING: …" from psql. Not a database: not shown,
     * not offered to back up or delete.
     */
    public static function isClientNoise(string $name): bool
    {
        return preg_match('/^(mysql|mariadb|mysqldump|mariadb-dump|psql):\s*\[?(warning|note|error)\b/i', $name) === 1
            || preg_match('/^(WARNING|NOTICE|DETAIL|HINT|ERROR):\s/', $name) === 1
            || str_contains($name, 'Using a password on the command line');
    }

    /** Show one server's databases (0 = every server). */
    /** @param  int|string  $serverId  the server's UUID (5.2.0), or 0 for every server */
    public function setScope(int|string $serverId): void
    {
        if ($this->fleet) {
            $this->scopeServerId = max(0, $this->serverRef($serverId));
        }
    }

    /** The server of the create dialog, as its menu names it: its UUID (5.2.0). */
    public function chooseCreateServer(int|string $serverId): void
    {
        $this->createServerId = max(0, $this->serverRef($serverId));
        if (method_exists($this, 'updatedCreateServerId')) {
            $this->updatedCreateServerId($this->createServerId);
        }
    }

    public function setEngineFilter(string $engine): void
    {
        $this->engineFilter = $engine;
    }

    // ── create ───────────────────────────────────────────────────────

    public function openCreate(): void
    {
        $this->reset(['dbName', 'dbApp']);
        $this->resetErrorBag();
        $this->error = null;

        $target = $this->scopeServerId !== 0 ? $this->scopeServerId : (int) ($this->serverId ?? 0);
        $this->selectCreateServer($target);
        $this->showCreateModal = true;
    }

    public function closeCreate(): void
    {
        $this->showCreateModal = false;
    }

    public function updatedCreateServerId(mixed $value): void
    {
        $this->selectCreateServer((int) $value);
    }

    /** The servers a database can be created on: managed by the user, and with a database server. */
    protected function creatableServers(): \Illuminate\Support\Collection
    {
        return $this->manageableServers()->reject(fn ($server) => isset($this->noLocalServer[$server->id]))->values();
    }

    protected function selectCreateServer(int $id): void
    {
        $servers = $this->creatableServers();
        $server = $servers->firstWhere('id', $id) ?? $servers->first();

        if (! $server) {
            $this->createServerId = 0;

            return;
        }

        $this->createServerId = $server->id;
        $this->serverId = $server->id;

        if (! array_key_exists($server->id, $this->enginesByServer) && ! isset($this->enginesUnsupported[$server->id])) {
            $this->loadEnginesOf($server->id);
        }

        $engines = array_column($this->enginesByServer[$server->id] ?? [], 'engine');
        $this->dbEngine = in_array($this->dbEngine, $engines, true) ? $this->dbEngine : (string) ($this->defaultEngineByServer[$server->id] ?? ($engines[0] ?? ''));

        // "Belongs to app": only where the server can keep the link.
        if ($this->linksSupported($server->id)) {
            $this->loadAppsOf($server->id);
        }
        if (! in_array($this->dbApp, $this->appsByServer[$server->id] ?? [], true)) {
            $this->dbApp = '';
        }
    }

    /**
     * What the action server offers beyond the list (dump upload, links), asked
     * once per page: one request, answered from the API's config.
     *
     * @return array{uploads: ?array{max_size: int, chunk_size: int}}
     */
    protected function featuresOf(int $serverId): array
    {
        if (! isset($this->features[$serverId])) {
            $limits = null;
            try {
                $data = $this->client()->dbUploadLimits();
                if ($data !== null) {
                    $limits = ['max_size' => (int) $data['max_size'], 'chunk_size' => (int) $data['chunk_size']];
                }
            } catch (CipiApiException) {
                // No route (API before 1.39), a 503 (Cipi before 5.9.0), a token without dbs-manage: not offered.
            }
            $this->features[$serverId] = ['uploads' => $limits];
        }

        return $this->features[$serverId];
    }

    /** The server keeps database ↔ app links: its list says so, or its API is 1.39+ on Cipi 5.9.0+. */
    protected function linksSupported(int $serverId): bool
    {
        foreach ($this->databases as $db) {
            if ((int) $db['server_id'] === $serverId && $db['linkable']) {
                return true;
            }
        }

        return $this->featuresOf($serverId)['uploads'] !== null;
    }

    /** App names of the action server, for a select. The user sees only the apps they may view. */
    protected function loadAppsOf(int $serverId): void
    {
        if (isset($this->appsByServer[$serverId])) {
            return;
        }

        $names = [];
        try {
            $user = $this->panelUser();
            $seesAll = Access::seesAllAppsOn($user, $serverId);
            foreach ($this->client()->listApps() as $app) {
                $name = is_array($app) ? (string) ($app['app'] ?? '') : '';
                if ($name !== '' && ($seesAll || Access::can($user, 'view', $serverId, $name))) {
                    $names[] = $name;
                }
            }
            sort($names);
        } catch (CipiApiException) {
            // The dialog works without the select.
        }
        $this->appsByServer[$serverId] = $names;
    }

    /** Engines of one server, for the create dialog when the list was loaded for another scope. */
    protected function loadEnginesOf(int $serverId): void
    {
        try {
            $data = $this->client()->listDatabaseEngines();
            $this->rememberEngineServers($serverId, is_array($data['engines'] ?? null) ? $data['engines'] : []);
            $installed = array_values(array_filter(
                is_array($data['engines'] ?? null) ? $data['engines'] : [],
                fn ($item) => is_array($item) && is_string($item['engine'] ?? null) && in_array($item['status'] ?? '', ['installed', 'running'], true),
            ));
            $this->enginesByServer[$serverId] = $installed;
            if (($data['local'] ?? null) === false) {
                $this->noLocalServer[$serverId] = true;
            }
            $default = $data['default'] ?? null;
            $this->defaultEngineByServer[$serverId] = is_string($default) && $default !== '' ? $default : (string) ($installed[0]['engine'] ?? '');
        } catch (CipiApiException $e) {
            if ($this->isUnsupported($e)) {
                $this->enginesUnsupported[$serverId] = true;
                $this->enginesByServer[$serverId] = [];
            } else {
                $this->handleApiError($e);
            }
        }
    }

    public function createDatabase(): void
    {
        if ($this->createServerId === 0 || ! $this->useServer($this->createServerId) || ! $this->serverAllowed(Access::MANAGE, $this->createServerId)) {
            return;
        }
        if (isset($this->noLocalServer[$this->createServerId])) {
            $this->addError('dbName', 'This server has no database server: install one from Server → Databases first.');

            return;
        }

        $engines = array_column($this->enginesByServer[$this->createServerId] ?? [], 'engine');
        $rules = ['dbName' => ['required', 'regex:/^[a-z][a-z0-9]{2,31}$/']];
        if ($engines !== []) {
            $rules['dbEngine'] = ['required', 'in:'.implode(',', $engines)];
        }

        $this->validate($rules, ['dbName.regex' => 'Use 3–32 lowercase letters or digits, starting with a letter (same rule as app names).']);

        $name = $this->dbName;
        $engine = $this->dbEngine !== '' ? $this->dbEngine : null;

        // The app comes from the list the dialog offered, never from the request alone.
        $app = $this->dbApp !== '' && in_array($this->dbApp, $this->appsByServer[$this->createServerId] ?? [], true) ? $this->dbApp : null;
        if ($this->dbApp !== '' && $app === null) {
            $this->addError('dbApp', 'Choose one of the apps of this server.');

            return;
        }

        $label = "Create database {$name}".($app !== null ? " for {$app}" : '').$this->jobServerSuffix();
        if ($this->startJob($label, fn (CipiApiClient $api) => $api->createDatabase($name, $engine, $app))) {
            $this->showCreateModal = false;
        }
    }

    // ── link to an app ────────────────────────────────────────────────

    public function openLink(string $name, string $engine = '', int|string $serverId = 0): void
    {
        if (! $this->useServer($this->serverRef($serverId)) || ! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->resetErrorBag();
        $this->loadAppsOf((int) $this->serverId);
        $this->linkName = $name;
        $this->linkEngine = $engine !== '' ? $engine : null;
        $this->linkApp = '';
        foreach ($this->databases as $db) {
            if ($db['name'] === $name && (int) $db['server_id'] === (int) $this->serverId && ($db['engine'] ?? '') === $engine && $db['link'] === 'linked') {
                $this->linkApp = (string) $db['app'];
            }
        }
    }

    public function closeLink(): void
    {
        $this->linkName = null;
    }

    public function saveLink(): void
    {
        if ($this->linkName === null || ! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $apps = $this->appsByServer[(int) $this->serverId] ?? [];
        $this->validate(['linkApp' => ['required', 'in:'.implode(',', $apps)]], ['linkApp.required' => 'Choose one of the apps of this server.', 'linkApp.in' => 'Choose one of the apps of this server.']);

        try {
            $this->client()->linkDatabase($this->linkName, $this->linkApp, $this->linkEngine);
            $this->dispatch('notify', type: 'success', message: "{$this->linkName} is now shown as a database of {$this->linkApp}.");
            $this->linkName = null;
            $this->loadDatabases();
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    public function unlink(string $name, string $engine = '', int|string $serverId = 0): void
    {
        if (! $this->useServer($this->serverRef($serverId)) || ! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        try {
            $this->client()->unlinkDatabase($name, $engine !== '' ? $engine : null);
            $this->dispatch('notify', type: 'success', message: "{$name} is no longer linked to an app. The database itself is untouched.");
            $this->linkName = null;
            $this->loadDatabases();
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    // ── row actions (each row carries its server) ─────────────────────

    public function backup(string $name, string $engine = '', int|string $serverId = 0): void
    {
        if (! $this->useServer($this->serverRef($serverId)) || ! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->backupDownload = null;
        $this->pendingBackup = $name;
        $this->startJob("Back up {$name}".$this->jobServerSuffix(), fn (CipiApiClient $api) => $api->backupDatabase($name, $engine !== '' ? $engine : null));
    }

    /**
     * Download the dump of the backup in the dialog: the server makes a link,
     * the panel keeps it in the session and the browser is sent to the
     * panel's own (DbDumpController). What the server refuses is said in the
     * dialog: a dump over its limit, one no longer there, a token without the ability.
     */
    public function downloadBackup(): void
    {
        $dump = $this->jobBackupDownload();
        if ($dump === null || ! $dump['allowed'] || ! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->resetErrorBag('backupDownload');
        try {
            $link = $this->client()->dbDumpLink($this->backupDownload['database'], $this->backupDownload['job']);
        } catch (CipiApiException $e) {
            $this->addError('backupDownload', $this->friendlyApiError($e));

            return;
        }

        $id = DumpLinks::keep((int) $this->serverId, $this->backupDownload['database'], $this->backupDownload['job'], $link);
        if ($id === null) {
            $this->addError('backupDownload', 'The server did not give a link to the dump.');

            return;
        }
        $this->dispatch('save-file', url: route('cipi-gui.db-dumps.show', ['id' => $id], false));
    }

    protected function jobBackupDownload(): ?array
    {
        $dump = $this->backupDownload;

        return $dump !== null && $this->activeJobStatus === 'completed' && $dump['job'] === $this->activeJobId
            ? ['allowed' => $dump['allowed'], 'minutes' => $dump['minutes']]
            : null;
    }

    /** Asked once a backup has finished: nothing is offered by a server that cannot do it. */
    protected function offerBackupDownload(string $database): void
    {
        try {
            $limits = $this->client()->dbDumpLimits();
        } catch (CipiApiException) {
            return; // No route (API before 1.64), a 503 (Cipi before 6.0.5): the path in the dialog, as before.
        }
        if ($limits !== null) {
            $this->backupDownload = ['job' => (string) $this->activeJobId, 'database' => $database, 'allowed' => $limits['allowed'], 'minutes' => max(1, (int) ($limits['link_minutes'] ?? 5))];
        }
    }

    public function openRestore(string $name, string $engine = '', int|string $serverId = 0): void
    {
        if (! $this->useServer($this->serverRef($serverId)) || ! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->resetErrorBag();
        $this->restoreName = $name;
        $this->restoreEngine = $engine !== '' ? $engine : null;
        $this->restoreFile = $this->rememberedBackups()[$name] ?? '/var/log/cipi/backups/'; // where cipi db backup saves
        $this->restoreConfirmation = '';
        $this->restoreMode = 'file';
        $this->featuresOf((int) $this->serverId); // can this server take an upload?
    }

    public function setRestoreMode(string $mode): void
    {
        $this->resetErrorBag();
        $this->restoreMode = $mode === 'upload' && ($this->features[(int) $this->serverId]['uploads'] ?? null) !== null ? 'upload' : 'file';
    }

    /**
     * Restore from a dump the browser has just finished uploading (the Restore
     * dialog sends it in chunks through DbUploadController, then calls this
     * with the id the server gave). Same confirmation, same permission.
     */
    public function restoreFromUpload(string $uploadId): void
    {
        if ($this->restoreName === null) {
            return;
        }
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uploadId)) {
            $this->addError('restoreUpload', 'The upload did not finish. Choose the file again.');

            return;
        }

        $this->validate(
            ['restoreConfirmation' => ['required', 'in:'.$this->restoreName]],
            ['restoreConfirmation.in' => 'Type the database name to confirm.', 'restoreConfirmation.required' => 'Type the database name to confirm.'],
        );

        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $name = (string) $this->restoreName;
        $engine = $this->restoreEngine;

        if ($this->startJob("Restore {$name} from the uploaded dump".$this->jobServerSuffix(), fn (CipiApiClient $api) => $api->restoreDatabaseFromUpload($name, $uploadId, $engine))) {
            $this->restoreName = null;
        }
    }

    public function closeRestore(): void
    {
        $this->restoreName = null;
    }

    public function restore(): void
    {
        $this->validate([
            'restoreFile' => ['required', 'string', 'max:512', 'regex:#^/[\w./-]+\.sql\.gz$#'],
            'restoreConfirmation' => ['required', 'in:'.$this->restoreName],
        ], [
            'restoreFile.regex' => 'Use an absolute path to a .sql.gz dump on the server.',
            'restoreConfirmation.in' => 'Type the database name to confirm.',
        ]);

        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $name = (string) $this->restoreName;
        $file = $this->restoreFile;
        $engine = $this->restoreEngine;

        if ($this->startJob("Restore {$name}".$this->jobServerSuffix(), fn (CipiApiClient $api) => $api->restoreDatabase($name, $file, $engine))) {
            $this->restoreName = null;
        }
    }

    public function regeneratePassword(string $name, string $engine = '', int|string $serverId = 0): void
    {
        if (! $this->useServer($this->serverRef($serverId)) || ! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->startJob("New password for {$name}".$this->jobServerSuffix(), fn (CipiApiClient $api) => $api->regenerateDbPassword($name, $engine !== '' ? $engine : null));
    }

    /** " on fra1" when more than one server is in view. */
    protected function jobServerSuffix(): string
    {
        if (! $this->fleet || $this->activeServers()->count() < 2) {
            return '';
        }

        return ' on '.($this->currentServer()?->name ?? 'server');
    }

    /** @return array<string, string> last backup file per database on the action server (this session) */
    protected function rememberedBackups(): array
    {
        return (array) (session('cipi_gui_db_backups', [])[$this->serverId] ?? []);
    }

    protected function onJobCompleted(array $data): void
    {
        $file = $data['result']['file'] ?? null;
        if ($this->pendingBackup && is_string($file) && $file !== '') {
            $all = session('cipi_gui_db_backups', []);
            $all[$this->serverId][$this->pendingBackup] = $file;
            session(['cipi_gui_db_backups' => $all]);
            $this->offerBackupDownload($this->pendingBackup);
        }
        $this->pendingBackup = null;

        $this->loadDatabases();
    }

    protected function onJobFailed(array $data): void
    {
        $this->pendingBackup = null;
        $this->loadDatabases(); // the server may have changed partway
    }

    /**
     * What the engine "mariadb" is called across these servers: "MySQL" when
     * every one of them that has it runs MySQL, "MariaDB / MySQL" when they
     * differ, "MariaDB" otherwise (and when none says).
     *
     * @param  list<int>  $serverIds
     */
    protected function mysqlLabelFor(array $serverIds): string
    {
        $kinds = [];
        foreach ($serverIds as $id) {
            $has = false;
            foreach ($this->enginesByServer[$id] ?? [] as $item) {
                if (($item['engine'] ?? null) === 'mariadb') {
                    $has = true;
                    $runs = is_string($item['server'] ?? null) ? $item['server'] : $this->mysqlServerOf($id);
                    $kinds[$runs === 'mysql' ? 'mysql' : 'mariadb'] = true;
                }
            }
            if (! $has && in_array($id, array_map('intval', array_column($this->databases, 'server_id')), true)) {
                // No engine list from that server (an older API): what the panel last knew.
                $kinds[$this->mysqlServerOf($id)] = true;
            }
        }

        return match (true) {
            isset($kinds['mysql'], $kinds['mariadb']) => 'MariaDB / MySQL',
            isset($kinds['mysql']) => 'MySQL',
            default => 'MariaDB',
        };
    }

    public function render(): ScreenView
    {
        $servers = $this->fleet ? $this->activeServers() : collect(array_filter([$this->currentServer()]));
        $scopeServer = $this->scopeServerId !== 0 ? $servers->firstWhere('id', $this->scopeServerId) : null;
        if (! $this->fleet) {
            $scopeServer = $servers->first();
        }
        $scopeId = $scopeServer?->id ?? 0;

        $serverCounts = [];
        foreach ($this->databases as $db) {
            $serverCounts[$db['server_id']] = ($serverCounts[$db['server_id']] ?? 0) + 1;
        }

        $scoped = $scopeId === 0 ? $this->databases : array_values(array_filter($this->databases, fn (array $db) => (int) $db['server_id'] === $scopeId));

        // Engine cards: the engines installed on the servers in view, with how many databases each holds.
        $engineCards = [];
        foreach ($servers as $server) {
            if ($scopeId !== 0 && $server->id !== $scopeId) {
                continue;
            }
            foreach ($this->enginesByServer[$server->id] ?? [] as $item) {
                $engine = (string) $item['engine'];
                $engineCards[$engine] ??= ['engine' => $engine, 'servers' => 0, 'port' => null, 'default' => false];
                $engineCards[$engine]['servers']++;
                $engineCards[$engine]['port'] = $item['port'] ?? $engineCards[$engine]['port'];
                if ($scopeId !== 0 && ($this->defaultEngineByServer[$server->id] ?? '') === $engine) {
                    $engineCards[$engine]['default'] = true;
                }
            }
        }

        $counts = ['all' => count($scoped)];
        foreach ($scoped as $db) {
            $engine = $db['engine'] ?? 'mariadb';
            $counts[$engine] = ($counts[$engine] ?? 0) + 1;
            $engineCards[$engine] ??= ['engine' => $engine, 'servers' => 0, 'port' => null, 'default' => false];
        }
        ksort($engineCards);

        // The engine "mariadb" is whatever runs on port 3306 of each server in
        // view: MariaDB, or MySQL after `cipi db switch mysql`. The card, the
        // filter and the intro say which — both when the fleet has both.
        $inView = $scopeId === 0 ? $servers : $servers->where('id', $scopeId);
        $mysqlLabel = $this->mysqlLabelFor($inView->pluck('id')->map(fn ($id) => (int) $id)->all());
        foreach ($engineCards as $engine => $card) {
            $engineCards[$engine]['label'] = $engine === 'mariadb' ? $mysqlLabel : $this->engineLabel($engine);
        }

        $needle = mb_strtolower(trim($this->search));
        $visible = array_values(array_filter($scoped, fn (array $db) => ($this->engineFilter === 'all' || ($db['engine'] ?? 'mariadb') === $this->engineFilter)
            && ($needle === '' || str_contains(mb_strtolower($db['name'].' '.($db['user'] ?? '').' '.$db['server_name']), $needle))));

        $errors = $scopeId === 0 ? $this->serverErrors : array_intersect_key($this->serverErrors, [$scopeId => true]);

        // The two menus above the list: every server, and the engines of the servers in view.
        $serverOptions = [['value' => '0', 'label' => 'All servers', 'count' => count($this->databases)]];
        foreach ($servers as $s) {
            $serverOptions[] = ['value' => $s->publicId(), 'label' => $s->name, 'hint' => $s->host, 'count' => $serverCounts[$s->id] ?? 0, 'dot' => isset($this->serverErrors[$s->id]) ? 'dot-red' : 'dot-green'];
        }
        $engineOptions = [['value' => 'all', 'label' => 'All engines', 'count' => $counts['all'] ?? count($scoped)]];
        foreach ($engineCards as $card) {
            $engineOptions[] = ['value' => $card['engine'], 'label' => $card['label'], 'count' => $counts[$card['engine']] ?? 0];
        }
        $createServers = $this->creatableServers();
        $backups = [];
        foreach ((array) session('cipi_gui_db_backups', []) as $serverId => $files) {
            $backups[(int) $serverId] = (array) $files;
        }

        // A server as the page names it: its UUID (5.2.0).
        $brief = fn ($server) => $server ? ['id' => $server->publicId(), 'name' => (string) $server->name, 'host' => (string) $server->host] : null;
        $everyServer = $this->fleet && $servers->count() > 1 && $scopeId === 0;
        $inViewCount = $inView->count();
        $noLocal = $inView->filter(fn ($s) => isset($this->noLocalServer[$s->id]))->values();

        // The rows as the page shows them: the engine by its name on that server, the app a database belongs to, its last backup.
        $rows = [];
        foreach ($visible as $db) {
            $engine = (string) ($db['engine'] ?? '');
            $last = $backups[$db['server_id']][$db['name']] ?? null;
            $rows[] = [
                'name' => (string) $db['name'],
                // Its server's UUID (5.2.0): what the row's buttons send.
                'server_id' => (string) PublicId::server((int) $db['server_id']),
                'server_name' => (string) $db['server_name'],
                'engine' => $engine,
                'engine_label' => $this->engineLabel($engine ?: null, (int) $db['server_id']),
                'user' => $db['user'] ?? null,
                'size' => $db['size'] ?? null,
                'app' => $db['app'] ?: null,
                'app_url' => $db['app'] ? route('cipi-gui.apps.show', ['name' => $db['app'], 'server' => PublicId::server((int) $db['server_id'])]) : null,
                'app_title' => match ($db['link']) {
                    'linked' => 'Linked to this app here or with cipi db link',
                    'own' => 'Created with the app',
                    default => 'Named after the app ('.$db['app'].'_…)',
                },
                'link' => $db['link'],
                'linkable' => (bool) $db['linkable'],
                'can_manage' => (bool) $db['can_manage'],
                'last' => $last ? basename((string) $last) : null,
                'last_path' => $last ? (string) $last : null,
            ];
        }

        $cards = [];
        foreach (array_values($engineCards) as $card) {
            $cards[] = $card + ['count' => (int) ($counts[$card['engine']] ?? 0)];
        }
        $serverErrors = [];
        foreach ($errors as $id => $message) {
            $serverErrors[] = ['id' => (string) PublicId::server((int) $id), 'name' => (string) ($servers->firstWhere('id', $id)?->name ?? 'Server'), 'message' => (string) $message];
        }
        $createEngines = [];
        foreach ($this->enginesByServer[$this->createServerId] ?? [] as $item) {
            $createEngines[] = [
                'engine' => (string) $item['engine'],
                'label' => (string) ($item['label'] ?? $this->engineLabel($item['engine'], $this->createServerId)),
                'default' => ($this->defaultEngineByServer[$this->createServerId] ?? null) === $item['engine'],
                'port' => $item['port'] ?? null,
            ];
        }
        $upload = $this->restoreName !== null ? ($this->features[(int) $this->serverId]['uploads'] ?? null) : null;
        $linked = false;
        foreach ($visible as $row) {
            if ($this->linkName !== null && $row['name'] === $this->linkName && (int) $row['server_id'] === (int) $this->serverId && ($row['engine'] ?? '') === ($this->linkEngine ?? '') && $row['link'] === 'linked') {
                $linked = true;
            }
        }
        $zero = '00000000-0000-0000-0000-000000000000';

        return $this->view('databases', [
            'servers' => $servers->map($brief)->values()->all(),
            'fleet' => $this->fleet,
            'multiServer' => $this->fleet && $servers->count() > 1,
            'everyServer' => $everyServer,
            'scopeServer' => $brief($scopeServer),
            'scopeId' => $scopeId === 0 ? '0' : (string) PublicId::server($scopeId),
            'serverErrors' => $serverErrors,
            'scopeFailed' => $scopeId !== 0 ? isset($this->serverErrors[$scopeId]) : ($this->databases === [] && $this->serverErrors !== []),
            'engineCards' => $cards,
            // The servers in view that have no database server of their own.
            'noLocal' => $noLocal->map(fn ($s) => ['id' => $s->publicId(), 'name' => (string) $s->name, 'url' => route('cipi-gui.server-manage', ['serverId' => PublicId::server($s->id), 'tab' => 'engines'])])->all(),
            'inViewCount' => $inViewCount,
            'nothingLocal' => $noLocal->count() === $inViewCount && $inViewCount > 0,
            'serverOptions' => $serverOptions,
            'engineOptions' => $engineOptions,
            'mysqlLabel' => $mysqlLabel,
            'scopedCount' => count($scoped),
            'rows' => $rows,
            'canCreate' => $createServers->isNotEmpty(),
            'createServers' => $createServers->map($brief)->values()->all(),
            'createServer' => $brief($createServers->firstWhere('id', $this->createServerId)),
            // What the dialog's menu of servers has chosen, as it names them.
            'createServerKey' => $this->createServerId !== 0 ? (string) PublicId::server($this->createServerId) : '',
            'createEngines' => $createEngines,
            'createApps' => $this->showCreateModal ? array_values($this->appsByServer[$this->createServerId] ?? []) : [],
            'linkApps' => $this->linkName !== null ? array_values($this->appsByServer[(int) $this->serverId] ?? []) : [],
            'linked' => $linked,
            'showAppColumn' => (bool) array_filter($scoped, fn (array $db) => $db['linkable']),
            // A dump sent from the browser: where its pieces go, and how large they and the whole may be.
            'upload' => $upload === null ? null : [
                'startUrl' => route('cipi-gui.db-uploads.start'),
                'chunkUrl' => str_replace($zero, '__ID__', route('cipi-gui.db-uploads.chunk', ['id' => $zero])),
                'cancelUrl' => str_replace($zero, '__ID__', route('cipi-gui.db-uploads.cancel', ['id' => $zero])),
                'server' => (string) PublicId::server((int) ($this->serverId ?? 0)),
                'maxSize' => (int) $upload['max_size'],
                'maxLabel' => \CipiGui\Http\Controllers\DbUploadController::humanBytes((int) $upload['max_size']),
                'chunkSize' => max(1, min((int) $upload['chunk_size'], \CipiGui\Http\Controllers\DbUploadController::panelChunkBytes())),
            ],
            'actionServerId' => (string) PublicId::server((int) ($this->serverId ?? 0)),
            'isAdmin' => Access::isAdmin($this->panelUser()),
            'urls' => ['servers' => route('cipi-gui.servers')],
        ])->title($scopeServer ? 'Databases · '.$scopeServer->name : 'Databases');
    }
}
