<?php

namespace CipiGui\Services;

use CipiGui\Models\CipiServer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class CipiApiClient
{
    /**
     * Answers asked ahead with prefetch(), by "<server id> <path>[?query]" —
     * each is used by the next get() of that path, once.
     *
     * @var array<string, Response|\Throwable>
     */
    protected static array $prefetched = [];

    public function __construct(
        protected CipiServer $server,
    ) {}

    public static function for(CipiServer $server): self
    {
        return new self($server);
    }

    /**
     * GET the same path on many servers concurrently (dashboard, fleet-wide app list).
     *
     * @param  iterable<CipiServer>  $servers
     * @param  bool  $markErrors  false for an optional extra: a server that fails it keeps its connection state
     * @return array<int, array{data: mixed, error: ?string, status: ?int}> keyed by server id —
     *                                                                        `data` is the `data` of the answer, null when the server failed
     */
    public static function getForMany(iterable $servers, string $path, bool $markErrors = true): array
    {
        $servers = collect($servers)->keyBy('id');
        if ($servers->isEmpty()) {
            return [];
        }

        $responses = Http::pool(fn (Pool $pool) => $servers->map(
            fn (CipiServer $server) => self::configure($pool->as((string) $server->id), $server)->get($server->api_url.$path),
        )->all());

        $results = [];
        foreach ($servers as $id => $server) {
            $response = $responses[(string) $id] ?? null;
            $client = new self($server);

            if (! $response instanceof Response) {
                $message = $response instanceof \Throwable ? $response->getMessage() : 'No response';
                if ($markErrors) {
                    $server->markError('Connection failed: '.$message);
                }
                $results[$id] = ['data' => null, 'error' => 'Unable to connect to server. Check the URL and network.', 'status' => 503];

                continue;
            }

            // An optional extra (a column of a list): its failure says nothing
            // about the connection the main request has just established.
            if (! $markErrors && ! $response->successful()) {
                $results[$id] = ['data' => null, 'error' => 'HTTP '.$response->status(), 'status' => $response->status()];

                continue;
            }

            try {
                $results[$id] = ['data' => $client->handle($response)['data'] ?? [], 'error' => null, 'status' => null];
            } catch (CipiApiException $e) {
                $results[$id] = ['data' => null, 'error' => $e->getMessage(), 'status' => $e->getStatusCode()];
            }
        }

        return $results;
    }

    /**
     * GET /api/status on many servers concurrently (dashboard).
     *
     * @param  iterable<CipiServer>  $servers
     * @return array<int, array{status: ?array, error: ?string}> keyed by server id
     */
    public static function statusForMany(iterable $servers): array
    {
        $servers = collect($servers);
        $results = self::getForMany($servers, '/status');
        // The machine's own name comes with the status: kept, so every list can show it.
        foreach ($servers as $server) {
            if (is_array($results[$server->id]['data'] ?? null)) {
                $server->rememberHostname($results[$server->id]['data']);
            }
        }

        return array_map(
            fn (array $result) => ['status' => is_array($result['data']) ? $result['data'] : null, 'error' => $result['error']],
            $results,
        );
    }

    /**
     * GET /api/apps on many servers concurrently (the apps list across the fleet).
     *
     * @param  iterable<CipiServer>  $servers
     * @return array<int, array{apps: ?array, error: ?string, status: ?int}> keyed by server id
     */
    public static function appsForMany(iterable $servers): array
    {
        return array_map(
            fn (array $result) => ['apps' => is_array($result['data']) ? array_values($result['data']) : null, 'error' => $result['error'], 'status' => $result['status']],
            self::getForMany($servers, '/apps'),
        );
    }

    /**
     * Ask several GET paths of this server at once and keep the answers for the
     * calls that follow: the next get() of one of these paths takes its answer
     * from here instead of going out again. A page that needs five answers
     * before it can render then waits for the slowest of them, not for their
     * sum — each is a `sudo cipi …` on the server.
     *
     * Nothing else changes for the caller: an answer is used once, by the same
     * method that would have asked for it, and its errors surface there. Call
     * forgetPrefetched() when the block that needs them is over, so an answer
     * nobody took is not served to a later call.
     *
     * A path already asked ahead, and not taken yet, is not asked again.
     *
     * @param  list<string|array{0: string, 1?: array<string, mixed>, 2?: ?int}>  $paths  a path, or [path, query, timeout]
     */
    public function prefetch(array $paths): void
    {
        $requests = [];
        foreach ($paths as $entry) {
            [$path, $query, $timeout] = is_array($entry)
                ? [(string) ($entry[0] ?? ''), (array) ($entry[1] ?? []), isset($entry[2]) && is_int($entry[2]) ? $entry[2] : null]
                : [(string) $entry, [], null];
            if ($path === '' || $path[0] !== '/') {
                continue;
            }
            $key = $this->prefetchKey($path, $query);
            if (! isset(self::$prefetched[$key])) {
                $requests[$key] = [$path, $query, $timeout];
            }
        }
        if (count($requests) < 2) {
            return; // one request gains nothing from a pool
        }

        $server = $this->server;
        try {
            $responses = Http::pool(function (Pool $pool) use ($requests, $server) {
                $out = [];
                foreach ($requests as $key => [$path, $query, $timeout]) {
                    $request = self::configure($pool->as($key), $server);
                    $out[] = ($timeout !== null ? $request->timeout($timeout) : $request)->get($server->api_url.$path, $query);
                }

                return $out;
            });
        } catch (\Throwable) {
            return; // the calls go out one by one, as they did before
        }

        foreach ($requests as $key => $_) {
            $response = $responses[$key] ?? null;
            if ($response instanceof Response || $response instanceof \Throwable) {
                self::$prefetched[$key] = $response;
            }
        }
    }

    /** Drop what prefetch() fetched and nobody used — unless a block that holds them is still running. */
    public static function forgetPrefetched(): void
    {
        if (self::$holding > 0) {
            return;
        }
        self::$prefetched = [];
    }

    /** Blocks running inside held(): what is asked ahead stays until the outermost one ends. */
    private static int $holding = 0;

    /** The GETs asked while recorded() runs: [path, query, timeout] each. */
    private static ?array $recorded = null;

    /**
     * Run $block with what is asked ahead kept until it ends: a section asks
     * every read it will make at once, and a loader inside it that asks its own
     * ahead (the Overview, the Services) and forgets them does not drop the
     * section's.
     *
     * @template T
     *
     * @param  callable(): T  $block
     * @return T
     */
    public static function held(callable $block): mixed
    {
        self::$holding++;
        try {
            return $block();
        } finally {
            self::$holding--;
            self::forgetPrefetched();
        }
    }

    /**
     * Run $block and say which GETs it made, in order, without repeats: what a
     * section of a page reads, so that the next time they can be asked at once.
     *
     * @return list<array{0: string, 1: array<string, mixed>, 2: ?int}>
     */
    public static function recorded(callable $block): array
    {
        $outer = self::$recorded;
        self::$recorded = [];
        try {
            $block();

            return array_values(array_unique(self::$recorded, SORT_REGULAR));
        } finally {
            $made = self::$recorded ?? [];
            self::$recorded = $outer === null ? null : array_merge($outer, $made);
        }
    }

    /** @param  array<string, mixed>  $query */
    protected function prefetchKey(string $path, array $query = []): string
    {
        return $this->server->id.' '.$path.($query !== [] ? '?'.http_build_query($query) : '');
    }

    // ── Apps ──────────────────────────────────────────────────────────

    public function listApps(): array
    {
        return $this->get('/apps')['data'] ?? [];
    }

    public function showApp(string $name): array
    {
        return $this->get("/apps/{$name}")['data'] ?? [];
    }

    public function createApp(array $payload): array
    {
        return $this->post('/apps', $payload);
    }

    public function editApp(string $name, array $payload): array
    {
        return $this->put("/apps/{$name}", $payload);
    }

    /**
     * A copy of an app as an app of its own (`cipi app clone`, async job `app-clone`):
     * a Laravel app, and a custom one with its files and databases (API 1.55+ /
     * Cipi ≥ 5.26.0 for a custom app). $payload: domain, name?, branch?, env?, with_db?.
     */
    public function cloneApp(string $name, array $payload): array
    {
        return $this->post("/apps/{$name}/clone", $payload);
    }

    /**
     * How an app is doing inside (API 1.55+ / Cipi ≥ 5.26.0): the scheduler's last
     * run, the processes, the size of the databases and of the Valkey, checks on
     * the .env. Read-only, measured on request.
     *
     * @return array<string, mixed>
     */
    public function appStatus(string $name): array
    {
        $data = $this->get("/apps/{$name}/status")['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * Recreate GitHub/GitLab webhook (API 1.15+ / Cipi CLI ≥ 5.0.6).
     */
    public function recreateWebhook(string $name, bool $rotateSecret = false): array
    {
        return $this->post("/apps/{$name}/webhook/recreate", [
            'rotate_secret' => $rotateSecret,
        ]);
    }

    public function deleteApp(string $name): array
    {
        return $this->delete("/apps/{$name}");
    }

    /**
     * Take an app offline with an HTTP 503 maintenance page (async job).
     */
    public function suspendApp(string $name): array
    {
        return $this->post("/apps/{$name}/suspend");
    }

    /**
     * Bring a suspended app back online (async job).
     */
    public function unsuspendApp(string $name): array
    {
        return $this->post("/apps/{$name}/unsuspend");
    }

    /**
     * Restore the app home permission model (async job — API 1.31+ / Cipi ≥ 5.2.1).
     */
    public function fixPermissions(string $name): array
    {
        return $this->post("/apps/{$name}/fix-permissions");
    }

    public function basicAuthStatus(string $name): array
    {
        return $this->get("/apps/{$name}/basicauth")['data'] ?? [];
    }

    public function basicAuthEnable(string $name, array $payload = []): array
    {
        return $this->post("/apps/{$name}/basicauth/enable", $payload)['data'] ?? [];
    }

    public function basicAuthDisable(string $name): array
    {
        return $this->post("/apps/{$name}/basicauth/disable")['data'] ?? [];
    }

    /**
     * The SBOM of an app (API 1.57+ / Cipi ≥ 5.29.0): `summary` is the panel's
     * {app, release, commit, counts, components…}; `cyclonedx` and `spdx` the
     * document itself, to hand over as a file.
     *
     * @return array<string, mixed>
     */
    public function appSbom(string $name, string $format = 'summary', bool $dev = false): array
    {
        $doc = $this->get("/apps/{$name}/sbom", array_filter(['format' => $format, 'dev' => $dev ? 1 : null], fn ($v) => $v !== null), 120);

        return $format === 'summary' ? (array) ($doc['data'] ?? []) : $doc;
    }

    /**
     * The audit trail of the API (1.57+, ability audit-view), newest first:
     * {data: [records], meta: {page, per_page, total, days}}.
     *
     * @param  array<string, scalar|null>  $filters  days, app, token, event, method, status, actor, ip, page, per_page
     * @return array<string, mixed>
     */
    public function auditLog(array $filters = []): array
    {
        return $this->get('/audit-log', array_filter($filters, fn ($v) => $v !== null && $v !== ''));
    }

    /**
     * The hash chain of the trail: {records, first_seq, last_seq, chain: ok|broken|empty, broken_at, reason}
     * and, from API 1.58 on, the server's ledger under `server` (chain: ok|broken|empty|unavailable).
     */
    public function auditLogVerify(): array
    {
        return $this->get('/audit-log/verify', [], 120)['data'] ?? [];
    }

    /** PHP functions disabled in the app's PHP-FPM pool (API 1.56+ / Cipi 5.28.1+): {app, php, functions, suggested}. */
    public function disableFunctions(string $name): array
    {
        return $this->get("/apps/{$name}/disable-functions")['data'] ?? [];
    }

    /**
     * Add functions to the app's list — an async job (it restarts the app's
     * PHP-FPM). Nothing in the API takes one off: that is the server's shell.
     *
     * @param  list<string>  $functions
     */
    public function addDisableFunctions(string $name, array $functions): array
    {
        return $this->post("/apps/{$name}/disable-functions", ['functions' => array_values($functions)]);
    }

    /** cipi/agent routes left out of basic auth (API 1.41+): {mode, public, prefix}. */
    public function basicAuthAgent(string $name): array
    {
        return $this->get("/apps/{$name}/basicauth/agent")['data'] ?? [];
    }

    public function setBasicAuthAgent(string $name, string $mode): array
    {
        return $this->put("/apps/{$name}/basicauth/agent", ['mode' => $mode])['data'] ?? [];
    }

    public function appLogs(string $name, array $query = []): array
    {
        return $this->get("/apps/{$name}/logs", $query)['data'] ?? [];
    }

    // ── App .env (API 1.14+ / Cipi CLI ≥ 5.0.3) ───────────────────────

    public function showEnv(string $name): array
    {
        return $this->get("/apps/{$name}/env")['data'] ?? [];
    }

    /**
     * @param  array<string, string>  $set
     * @param  list<string>  $unset
     * @param  list<string>|null  $order  every key once, applied after set/unset (API 1.43, Cipi 5.13.0)
     */
    public function updateEnv(string $name, array $set = [], array $unset = [], ?array $order = null): array
    {
        $payload = [];
        if ($set !== []) {
            $payload['set'] = $set;
        }
        if ($unset !== []) {
            $payload['unset'] = $unset;
        }
        if ($order !== null && $order !== []) {
            $payload['order'] = array_values($order);
        }

        return $this->put("/apps/{$name}/env", $payload)['data'] ?? [];
    }

    /**
     * The .env as it is — comments, blank lines, spaces (cipi/api 1.49.1,
     * Cipi 5.19.2; 404 or 501 before).
     *
     * @return array{app?: string, text?: string}
     */
    public function showEnvRaw(string $name): array
    {
        return $this->get("/apps/{$name}/env/raw")['data'] ?? [];
    }

    /**
     * Replace the whole .env with $text, written byte for byte.
     *
     * @return array{app?: string, text?: string} the file as it is now
     */
    public function updateEnvRaw(string $name, string $text): array
    {
        return $this->put("/apps/{$name}/env/raw", ['text' => $text])['data'] ?? [];
    }

    // ── Shared auth.json (Composer — not HTTP Basic Auth) ─────────────

    public function showAuthJson(string $name): array
    {
        return $this->get("/apps/{$name}/auth")['data'] ?? [];
    }

    public function createAuthJson(string $name, bool $force = false): array
    {
        $payload = $force ? ['force' => true] : [];

        return $this->post("/apps/{$name}/auth", $payload)['data'] ?? [];
    }

    public function updateAuthJson(string $name, string $rawJson): array
    {
        return $this->putRaw("/apps/{$name}/auth", $rawJson)['data'] ?? [];
    }

    public function deleteAuthJson(string $name): array
    {
        return $this->delete("/apps/{$name}/auth")['data'] ?? [];
    }

    // ── Artisan (async — Laravel apps only) ───────────────────────────

    public function runArtisan(string $name, string $command): array
    {
        return $this->post("/apps/{$name}/artisan", ['command' => $command]);
    }

    // ── Whitelisted app run (composer/npm/…) ──────────────────────────

    public function listRunCommands(): array
    {
        return $this->get('/run-commands')['data'] ?? [];
    }

    /**
     * The whitelist with what is worth running in this app, by its type (API 1.53+).
     *
     * @return array{app?: string, type?: string, commands?: list<string>, suggested?: list<string>}
     */
    public function appRunCommands(string $name): array
    {
        $data = $this->get("/apps/{$name}/run-commands")['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    public function runAppCommand(string $name, string $command): array
    {
        return $this->post("/apps/{$name}/run", ['command' => $command]);
    }

    // ── Aliases ───────────────────────────────────────────────────────

    public function listAliases(string $app): array
    {
        return $this->get("/apps/{$app}/aliases")['data'] ?? [];
    }

    public function addAlias(string $app, string $alias): array
    {
        return $this->post("/apps/{$app}/aliases/{$alias}");
    }

    public function removeAlias(string $app, string $alias): array
    {
        return $this->delete("/apps/{$app}/aliases/{$alias}");
    }

    // ── Deploy ────────────────────────────────────────────────────────

    /**
     * $verbose (API 1.62+ / Cipi 5.34.0+): 1 shows the commands Deployer runs,
     * 2 their output too, 3 everything — `cipi deploy <app> -v|-vv|-vvv`, in
     * the job's output like every other line. 0 sends nothing, as before.
     */
    public function deploy(string $app, int $verbose = 0): array
    {
        return $this->post("/apps/{$app}/deploy", self::verbosity($verbose));
    }

    public function deployRollback(string $app, int $verbose = 0): array
    {
        return $this->post("/apps/{$app}/deploy/rollback", self::verbosity($verbose));
    }

    /** @return array{verbose?: int} */
    protected static function verbosity(int $verbose): array
    {
        return $verbose > 0 ? ['verbose' => min($verbose, 3)] : [];
    }

    /**
     * The deploy key of an app (API 1.62+ / Cipi 5.34.0+): `public_key`, `type`,
     * `fingerprint`, `repository`, `branch`, `public_repository`, `needed`,
     * `provider`, `provider_label`, `token` (one for that forge is saved on the
     * server), `registered` (Cipi put the key on the forge), `where` (the lines
     * saying where to add it by hand).
     *
     * @return array<string, mixed>
     */
    public function deployKey(string $app): array
    {
        $data = $this->get("/apps/{$app}/deploy-key")['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * A new deploy key, in one synchronous request: put on the forge first when
     * the server has a token for it. A forge that refuses answers 422 with
     * `forge_refused` and nothing changed; $manual does not ask the forge at
     * all — the key is made, and deploys fail until somebody adds it to the
     * repository. The answer is the key, with `regenerated`, `manual`,
     * `previous_fingerprint`, `previous_removed`, `repository_access`.
     *
     * @return array<string, mixed>
     */
    public function regenerateDeployKey(string $app, bool $manual = false): array
    {
        // The server writes the key, asks the forge and reads the repository with it.
        $timeout = max((int) config('cipi-gui.http_timeout', 30), 90);
        $data = $this->request('post', "/apps/{$app}/deploy-key/regenerate", data: ['manual' => $manual], timeout: $timeout)['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    public function deployUnlock(string $app): array
    {
        return $this->post("/apps/{$app}/deploy/unlock");
    }

    /**
     * Hash-chained deploy ledger records, oldest first (API 1.31+ / Cipi ≥ 5.4.0).
     */
    public function deployAudit(string $app, int $days = 90): array
    {
        return $this->get("/apps/{$app}/deploy/audit", ['days' => $days])['data'] ?? [];
    }

    /**
     * Whether a deploy is running right now — whoever started it: the panel, `cipi
     * deploy`, a Git push through the webhook, a rollback — queued behind the
     * webhook's per-minute cron, or left interrupted; and how the last one ended
     * (`cipi deploy --status --json`, API 1.37+ / Cipi ≥ 5.8.4). $tail > 0 adds
     * the last lines of the deploy log.
     */
    public function deployStatus(string $app, int $tail = 0): array
    {
        return $this->get("/apps/{$app}/deploy/status", $tail > 0 ? ['tail' => $tail] : [])['data'] ?? [];
    }

    /**
     * Past deploys and rollbacks of an app, newest first, with their duration
     * (`cipi deploy --history`, API 1.39+ / Cipi ≥ 5.9.0) — from the deploy log
     * and its rotated files, so a deploy of last week still has one. Null when
     * the server does not have the endpoint or answers something else.
     *
     * @return list<array<string, mixed>>|null
     */
    public function deployHistory(string $app, int $limit = 100): ?array
    {
        $data = $this->get("/apps/{$app}/deploy/history", ['limit' => max(1, min(500, $limit))])['data'] ?? null;
        if (! is_array($data) || ! is_array($data['runs'] ?? null)) {
            return null;
        }

        return array_values(array_filter($data['runs'], 'is_array'));
    }

    /**
     * GET /api/deploys/last on many servers at once (API 1.39+ / Cipi ≥ 5.9.0):
     * every app's last finished deploy, for the apps list.
     *
     * @param  iterable<CipiServer>  $servers
     * @return array<int, array<string, array<string, mixed>|null>|null> server id → app → run (null: never deployed); null for a server without the endpoint
     */
    public static function lastDeploysForMany(iterable $servers): array
    {
        $out = [];
        foreach (self::getForMany($servers, '/deploys/last', markErrors: false) as $id => $result) {
            $out[$id] = is_array($result['data']) && $result['error'] === null ? $result['data'] : null;
        }

        return $out;
    }

    // ── Deploy config (structured deploy.php options — API 1.31+ / Cipi ≥ 5.0.3) ──

    public function showDeployConfig(string $app): array
    {
        return $this->get("/apps/{$app}/deploy-config")['data'] ?? [];
    }

    public function updateDeployConfig(string $app, array $payload): array
    {
        return $this->put("/apps/{$app}/deploy-config", $payload)['data'] ?? [];
    }

    // ── cipi.yml (API 1.35+ / Cipi ≥ 5.6.4) ───────────────────────────

    /**
     * `cipi yml plan <app> --json`: the cipi.yml of the live release, whether it is
     * valid, what `apply` would change, what blocks it, and the auto-apply flag.
     * `file` is null when the release has none; `valid` and `in_sync` are null when
     * there is nothing to compare. `env` (API 1.36+) is the app's environment label:
     * the server reads `cipi-<env>.yml` first and falls back to `cipi.yml`; null on
     * servers that do not report it.
     *
     * @return array{app: string, env: ?string, file: ?string, auto: bool, valid: ?bool, in_sync: ?bool, errors: list<string>, warnings: list<string>, changes: list<array{kind: string, summary: string}>, blockers: list<string>, notes: list<string>}
     */
    public function ymlStatus(string $app): array
    {
        $data = $this->get("/apps/{$app}/yml")['data'] ?? [];
        $data = is_array($data) ? $data : [];

        $lines = fn (mixed $list): array => is_array($list)
            ? array_values(array_map('strval', array_filter($list, fn ($l) => is_scalar($l) && (string) $l !== '')))
            : [];
        $flag = fn (mixed $value): ?bool => is_bool($value) ? $value : null;

        $changes = [];
        foreach (is_array($data['changes'] ?? null) ? $data['changes'] : [] as $change) {
            if (is_array($change) && is_scalar($change['summary'] ?? null) && (string) $change['summary'] !== '') {
                $changes[] = ['kind' => is_scalar($change['kind'] ?? null) ? (string) $change['kind'] : '', 'summary' => (string) $change['summary']];
            }
        }

        return [
            'app' => is_string($data['app'] ?? null) ? $data['app'] : $app,
            'env' => is_string($data['env'] ?? null) && trim($data['env']) !== '' ? trim($data['env']) : null,
            'file' => is_string($data['file'] ?? null) && $data['file'] !== '' ? $data['file'] : null,
            'auto' => ($data['auto'] ?? false) === true,
            'valid' => $flag($data['valid'] ?? null),
            'in_sync' => $flag($data['in_sync'] ?? null),
            'errors' => $lines($data['errors'] ?? null),
            'warnings' => $lines($data['warnings'] ?? null),
            'changes' => $changes,
            'blockers' => $lines($data['blockers'] ?? null),
            'notes' => $lines($data['notes'] ?? null),
        ];
    }

    /**
     * Apply the release's cipi.yml (async job `app-yml-apply`). The finished job's
     * `result` carries `outcome`, `applied`, `failed`, `failures`, `blockers`, `errors`.
     */
    public function ymlApply(string $app): array
    {
        return $this->post("/apps/{$app}/yml/apply");
    }

    /**
     * Apply cipi.yml after every successful deploy — CLI, panel and Git webhook.
     *
     * @return array{app?: string, auto?: bool, sudoers?: bool, file?: ?string}
     */
    public function ymlAutoEnable(string $app): array
    {
        return $this->post("/apps/{$app}/yml/auto/enable")['data'] ?? [];
    }

    /** @return array{app?: string, auto?: bool, sudoers?: bool, file?: ?string} */
    public function ymlAutoDisable(string $app): array
    {
        return $this->post("/apps/{$app}/yml/auto/disable")['data'] ?? [];
    }

    // ── App / path redirects (API 1.31+ / Cipi ≥ 5.3.1, sudoers ≥ 5.4.1) ──

    public function listRedirects(string $app): array
    {
        return $this->get("/apps/{$app}/redirects")['data'] ?? [];
    }

    /**
     * Set (or replace) the whole-app redirect: every hostname → target URL.
     */
    public function setAppRedirect(string $app, string $to, int $code = 301, bool $keepPath = true): array
    {
        return $this->put("/apps/{$app}/redirect", [
            'to' => $to,
            'code' => $code,
            'keep_path' => $keepPath,
        ])['data'] ?? [];
    }

    public function enableAppRedirect(string $app): array
    {
        return $this->post("/apps/{$app}/redirect/enable")['data'] ?? [];
    }

    public function disableAppRedirect(string $app): array
    {
        return $this->post("/apps/{$app}/redirect/disable")['data'] ?? [];
    }

    public function unsetAppRedirect(string $app): array
    {
        return $this->delete("/apps/{$app}/redirect")['data'] ?? [];
    }

    /**
     * Add (or update) a path redirect. A `from` ending in `/` is a prefix match.
     */
    public function addPathRedirect(string $app, string $from, string $to, int $code = 301, bool $keepPath = true): array
    {
        return $this->post("/apps/{$app}/redirects", [
            'from' => $from,
            'to' => $to,
            'code' => $code,
            'keep_path' => $keepPath,
        ])['data'] ?? [];
    }

    public function removePathRedirect(string $app, string $from): array
    {
        return $this->request('delete', "/apps/{$app}/redirects", data: ['from' => $from])['data'] ?? [];
    }

    // ── Prefix reverse proxies (API 1.31+ / Cipi ≥ 5.3.1, sudoers ≥ 5.4.1) ──

    public function listProxies(string $app): array
    {
        return $this->get("/apps/{$app}/proxies")['data'] ?? [];
    }

    public function addProxy(string $app, array $payload): array
    {
        return $this->post("/apps/{$app}/proxies", $payload)['data'] ?? [];
    }

    public function removeProxy(string $app, string $prefix): array
    {
        return $this->request('delete', "/apps/{$app}/proxies", data: ['prefix' => $prefix])['data'] ?? [];
    }

    // An app's own nginx directives (API 1.44+ / Cipi ≥ 5.14.0). Synchronous:
    // nginx is tested and reloaded before the answer; a refused text is a 422
    // whose `reasons` say why, and nothing has changed.

    public function showNginx(string $app): array
    {
        return $this->get("/apps/{$app}/nginx")['data'] ?? [];
    }

    public function updateNginx(string $app, string $config): array
    {
        return $this->put("/apps/{$app}/nginx", ['config' => $config])['data'] ?? [];
    }

    public function resetNginx(string $app): array
    {
        return $this->request('delete', "/apps/{$app}/nginx")['data'] ?? [];
    }

    // The nginx page cache of an app (API 1.47+ / Cipi ≥ 5.17.0): nginx keeps
    // the page PHP made and answers the next visitors without running PHP.
    // Not OPcache, which is always on. Synchronous; a refusal is a 422.

    /** supported, kind, enabled, active, ttl, size, clear_on_deploy, exclude, files, bytes, clear_command. */
    public function pageCache(string $app): array
    {
        return $this->get("/apps/{$app}/cache")['data'] ?? [];
    }

    /** `enabled` and, with it on, `ttl`, `size`, `clear_on_deploy`; what is left out stays. */
    public function setPageCache(string $app, array $payload): array
    {
        return $this->put("/apps/{$app}/cache", $payload)['data'] ?? [];
    }

    /**
     * The whole list of the app's own paths that are never cached (`/cart*`,
     * `/feed`); an empty one for none. With the cache off it waits for it.
     *
     * @param  list<string>  $paths
     */
    public function setPageCacheExclude(string $app, array $paths): array
    {
        return $this->put("/apps/{$app}/cache/exclude", ['exclude' => array_values($paths)])['data'] ?? [];
    }

    /**
     * The cookies of its own that keep a request out of the app's cache: the
     * whole list (`wmc_current_currency`, `pll_*`); an empty one for none
     * (API 1.63+ / Cipi 5.35.0+). With the cache off it waits for it.
     *
     * @param  list<string>  $names
     */
    public function setPageCacheCookies(string $app, array $names): array
    {
        return $this->put("/apps/{$app}/cache/cookies", ['cookies' => array_values($names)])['data'] ?? [];
    }

    /** The cache after it, with `cleared` (pages deleted). */
    public function clearPageCache(string $app): array
    {
        return $this->post("/apps/{$app}/cache/clear")['data'] ?? [];
    }

    /**
     * Some pages: paths (/blog/post/), prefixes (/blog/*) or URLs of the app.
     * `purged` is the cached files deleted.
     *
     * @param  list<string>  $pages
     */
    public function purgePageCache(string $app, array $pages): array
    {
        return $this->post("/apps/{$app}/cache/purge", ['paths' => array_values($pages)])['data'] ?? [];
    }

    // The WordPress object cache of an app (Cipi ≥ 5.20.0): a Valkey of its own and
    // Cipi's WP_REDIS_* lines in wp-config.php. Synchronous; no password is ever in an answer.

    public function objectCache(string $app): array
    {
        return $this->get("/apps/{$app}/cache/object")['data'] ?? [];
    }

    /** `{enabled: true, memory: "64mb"}` turns it on (or sets its memory); `{enabled: false}` turns it off. */
    public function setObjectCache(string $app, array $payload): array
    {
        return $this->put("/apps/{$app}/cache/object", $payload)['data'] ?? [];
    }

    /** The object cache after it, with `flushed` (keys deleted). */
    public function flushObjectCache(string $app): array
    {
        return $this->post("/apps/{$app}/cache/object/flush")['data'] ?? [];
    }

    // The PHP of an Octane app (API 1.47+ / Cipi ≥ 5.17.0): what answers
    // requests (inside its FrankenPHP build), what runs the rest.

    /** php, octane_php, build, frankenphp, state, restart_pending, available_php, fix. */
    public function octane(string $app): array
    {
        return $this->get("/apps/{$app}/octane")['data'] ?? [];
    }

    /** Async job (`octane-php`): Octane and the server's PHP on one version, by its number. */
    public function octanePhp(string $app, string $php): array
    {
        return $this->put("/apps/{$app}/octane/php", ['php' => $php]);
    }

    /** Async job (`octane-restart`): restarted on its build, and checked. */
    public function octaneRestart(string $app): array
    {
        return $this->post("/apps/{$app}/octane/restart");
    }

    /** Async job (`frankenphp-upgrade`, API 1.40+): the newest build on the app's own PHP. */
    public function frankenphpUpgrade(string $app): array
    {
        return $this->post('/frankenphp/upgrade', ['app' => $app]);
    }

    // ── Node apps + runtimes (API 1.31+ / Cipi ≥ 5.4.0) ───────────────

    /**
     * @return list<array{major: string, version: ?string, default: bool, apps: list<string>}>
     */
    public function listNodeRuntimes(): array
    {
        $data = $this->get('/node')['data'] ?? [];

        if (isset($data['runtimes']) && is_array($data['runtimes'])) {
            $data = $data['runtimes'];
        }

        return is_array($data) ? array_values($data) : [];
    }

    public function nodeStatus(string $app): array
    {
        return $this->get("/apps/{$app}/node")['data'] ?? [];
    }

    /**
     * Blue/green restart of an SSR Node app (async job).
     */
    public function nodeRestart(string $app): array
    {
        return $this->post("/apps/{$app}/node/restart");
    }

    // Node runtimes on the server (API 1.39+ / Cipi ≥ 5.9.0) — async jobs.

    public function nodeInstall(string $major): array
    {
        return $this->post('/node/install', ['major' => $major]);
    }

    /** Latest patch of one major, or of every installed one; $restart moves SSR apps to it blue/green. */
    public function nodeUpgrade(?string $major = null, bool $restart = false): array
    {
        $payload = ['restart' => $restart];
        if ($major !== null && $major !== '') {
            $payload['major'] = $major;
        }

        return $this->post('/node/upgrade', $payload);
    }

    /** @param  string  $major  an installed major, or `system` */
    public function nodeSetDefault(string $major): array
    {
        return $this->put('/node/default', ['major' => $major]);
    }

    public function nodeRemove(string $major): array
    {
        return $this->delete('/node/'.rawurlencode($major));
    }

    // ── The Rust toolchain of Laravel Rust apps (API 1.52+ / Cipi ≥ 5.23.0) ──

    /**
     * The server's stable Rust, the toolchains an app's rust-toolchain.toml
     * pins and each Laravel Rust app with its options (`cipi rust status --json`).
     *
     * @return array{installed?: bool, version?: ?string, cargo?: ?string, min_version?: ?string, meets_minimum?: bool, apps?: list<array<string, mixed>>, toolchains?: list<array{name: string, apps: list<string>}>, toolchains_max?: ?int}
     */
    public function rustStatus(): array
    {
        $data = $this->get('/rust')['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /** Async job: `install`, `update` or `prune` (rust-install, rust-update, rust-prune). */
    public function rustJob(string $action): array
    {
        return $this->post('/rust/'.rawurlencode($action));
    }

    /** Async job (`rust-clean`): a Laravel Rust app's build cache removed. */
    public function rustClean(string $app): array
    {
        return $this->post("/apps/{$app}/rust/clean");
    }

    // ── The Go of Laravel Go apps ─────────────────────────────────────

    /**
     * The server's stable Go and each Laravel Go app with its options and the
     * Go its binary was built with (`cipi go status --json`).
     *
     * @return array<string, mixed>
     */
    public function goStatus(): array
    {
        $data = $this->get('/go')['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /** Async job: `install` or `update` (go-install, go-update). */
    public function goJob(string $action): array
    {
        return $this->post('/go/'.rawurlencode($action));
    }

    /** Async job (`go-clean`): a Laravel Go app's module cache and build cache removed. */
    public function goClean(string $app): array
    {
        return $this->post("/apps/{$app}/go/clean");
    }

    // ── Names under another app's wildcard (API 1.52+ / Cipi ≥ 5.23.0) ──

    /**
     * What Cipi holds until it has HTTPS of its own (`cipi nginx wildcards --json`).
     *
     * @return array{active?: bool, file?: ?string, names?: list<array{name: string, wildcard: string, app: ?string, wildcard_app: ?string, https: bool, http3: bool, sockets: list<string>}>}
     */
    public function nginxWildcards(): array
    {
        $data = $this->get('/nginx/wildcards')['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /** The guard written again from what nginx loads; answers the report. */
    public function nginxWildcardsSync(): array
    {
        $data = $this->post('/nginx/wildcards/sync')['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    // ── The server's own domain, webhooks Cipi answers, previews of a branch (API 1.53+ / Cipi ≥ 5.24.0) ──

    /**
     * The wildcard record of the server (`cipi server domain status --json`).
     *
     * @return array{configured?: bool, domain?: ?string, wildcard?: ?string, webhooks?: ?array{host: string, url: string, certificate: bool, https: bool, apps: list<string>}, api_suggestion?: ?string, api_domain?: ?string, preview_pattern?: ?string, previews?: list<array{name: string, app: string, branch: string, domain: string}>}
     */
    public function serverDomain(): array
    {
        $data = $this->get('/server/domain')['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /** Async job (`server-domain-set`): the DNS check, the webhook vhost, its certificate, every app's endpoint. */
    public function setServerDomain(string $domain, bool $ssl = true, bool $skipDnsCheck = false): array
    {
        $payload = ['domain' => $domain];
        if (! $ssl) {
            $payload['ssl'] = false;
        }
        if ($skipDnsCheck) {
            $payload['skip_dns_check'] = true;
        }

        return $this->put('/server/domain', $payload);
    }

    /** Async job (`server-domain-remove`). */
    public function removeServerDomain(): array
    {
        return $this->delete('/server/domain');
    }

    /** Every app's webhook endpoint written again; answers the domain. */
    public function syncServerDomain(): array
    {
        $data = $this->post('/server/domain/sync')['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * The Git webhook of an app, of any type: where a push goes, who answers
     * it, its secret, whether it deploys by itself, what the provider has.
     *
     * @return array<string, mixed>
     */
    public function showWebhook(string $app): array
    {
        $data = $this->get("/apps/{$app}/webhook")['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /** A push deploys by itself, or is ignored. Answers the webhook after the change. */
    public function setWebhookAuto(string $app, bool $auto): array
    {
        $data = $this->put("/apps/{$app}/webhook/auto", ['auto' => $auto])['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * A new secret, registered on the Git provider when the server can.
     *
     * @return array{data: array<string, mixed>, registered: bool, message: string}
     */
    public function rotateWebhook(string $app): array
    {
        $response = $this->post("/apps/{$app}/webhook/rotate");

        return [
            'data' => is_array($response['data'] ?? null) ? $response['data'] : [],
            'registered' => (bool) ($response['registered'] ?? false),
            'message' => (string) ($response['message'] ?? ''),
        ];
    }

    /**
     * Previews of a branch: of the server, or of one app.
     *
     * @return array{server_domain?: ?string, previews?: list<array<string, mixed>>}
     */
    public function listPreviews(?string $app = null): array
    {
        $data = $this->get($app === null ? '/previews' : "/apps/{$app}/previews")['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /** Async job (`preview-create`): it ends with the first deploy. */
    public function createPreview(string $app, string $branch, ?string $db = null, bool $keep = false): array
    {
        $payload = ['branch' => $branch];
        if ($db !== null && $db !== '') {
            $payload['db'] = $db;
        }
        if ($keep) {
            $payload['keep'] = true;
        }

        return $this->post("/apps/{$app}/previews", $payload);
    }

    /** Kept, or removed, when its branch is deleted. Answers the preview. */
    public function keepPreview(string $preview, bool $keep): array
    {
        $data = $this->put("/previews/{$preview}/keep", ['keep' => $keep])['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /** Async job (`preview-delete`): host, certificate, database, files. */
    public function deletePreview(string $preview): array
    {
        return $this->delete("/previews/{$preview}");
    }

    // ── Meilisearch / Laravel Scout (API 1.31+ / Cipi ≥ 5.2.2) ────────

    public function searchStatus(): array
    {
        return $this->get('/search')['data'] ?? [];
    }

    public function enableSearch(string $app): array
    {
        return $this->post("/apps/{$app}/search/enable")['data'] ?? [];
    }

    public function disableSearch(string $app): array
    {
        return $this->post("/apps/{$app}/search/disable")['data'] ?? [];
    }

    // ── Host insights (API 1.31+; packages install/remove 1.44+) ──────

    /**
     * @return list<array{id: string, packages: list<string>, description?: string, kind?: string, binaries?: list<string>, missing?: list<string>, installed: bool, partial?: bool, source?: string, version?: ?string, installed_version?: ?string, outdated?: bool}>
     */
    public function listPackages(): array
    {
        $data = $this->get('/packages')['data'] ?? [];

        if (isset($data['packages']) && is_array($data['packages'])) {
            $data = $data['packages'];
        }

        return is_array($data) ? array_values($data) : [];
    }

    /** Install one entry of the server's closed catalog, or update an outdated upstream one — a job (`package-install`; API 1.44+ / Cipi ≥ 5.14.0, `packages-manage`). */
    public function installPackage(string $id): array
    {
        return $this->post('/packages/'.rawurlencode($id));
    }

    /** Remove one catalog entry, and only what nothing else needs — a job (`package-remove`). */
    public function removePackage(string $id): array
    {
        return $this->delete('/packages/'.rawurlencode($id));
    }

    public function monitorStatus(): array
    {
        return $this->get('/monitor')['data'] ?? [];
    }

    // ── Metrics & health history (API 1.41+ / Cipi ≥ 5.11.0) ──────────

    /** Host now, per app latest values + last-hour trend + uptime 24h/7d/30d, recent events, collector state. */
    public function metricsOverview(): array
    {
        return $this->get('/metrics')['data'] ?? [];
    }

    /**
     * ~240 points of [ts, avg, max] per metric. $app null = the host.
     *
     * @param  list<string>  $metrics
     */
    public function metricsSeries(?string $app, array $metrics = [], ?string $range = null): array
    {
        $query = array_filter(['metrics' => implode(',', $metrics), 'range' => $range], fn ($v) => $v !== null && $v !== '');

        return $this->get($app !== null ? "/apps/{$app}/metrics" : '/metrics/series', $query)['data'] ?? [];
    }

    public function metricsUptime(?string $app = null, ?string $range = null): array
    {
        return $this->get('/metrics/uptime', array_filter(['app' => $app, 'range' => $range], fn ($v) => $v !== null))['data'] ?? [];
    }

    /** @return list<array{ts: int, source: string, subject: string, status: string, summary: string}> */
    public function metricsEvents(?string $app = null, ?string $range = null, int $limit = 100, ?string $source = null): array
    {
        $query = array_filter(['app' => $app, 'range' => $range, 'limit' => $limit, 'source' => $source], fn ($v) => $v !== null);

        return $this->get('/metrics/events', $query)['data']['events'] ?? [];
    }

    public function metricsSettings(): array
    {
        return $this->get('/metrics/settings')['data'] ?? [];
    }

    /** @param  array<string, bool|int>  $settings  enabled, probe, raw_days, rollup_days, resolution_minutes, events_days */
    public function updateMetricsSettings(array $settings): array
    {
        return $this->put('/metrics/settings', $settings)['data'] ?? [];
    }

    public function setMetricsHeartbeat(string $url, int $every = 1): array
    {
        return $this->put('/metrics/heartbeat', ['url' => $url, 'every' => $every])['data'] ?? [];
    }

    public function deleteMetricsHeartbeat(): array
    {
        return $this->delete('/metrics/heartbeat')['data'] ?? [];
    }

    public function testMetricsHeartbeat(): array
    {
        return $this->post('/metrics/heartbeat/test')['data'] ?? [];
    }

    /**
     * Zero Trust: Cloudflare Tunnel and the mesh network, with what this
     * panel may do from where it calls. $client is the address of the person
     * at the panel: when the panel runs on the server it manages, the server
     * then also says whether closing 80/443 would close their page.
     */
    public function ztStatus(?string $client = null): array
    {
        return $this->get('/zt', $client !== null && $client !== '' ? ['client' => $client] : [])['data'] ?? [];
    }

    // ── Zero Trust: the mesh network — Tailscale, NetBird (ability zt-manage) ──
    // Synchronous on the server; each answers with Zero Trust after the change.
    // $client is the address of the person at the panel (see ztStatus): the
    // answer is then read for them too, and `lock http` is refused when it
    // would close the page they are on.

    /**
     * Join a network. The server installs the client and signs in: it can
     * take a minute or two, so the call gets a long timeout.
     *
     * @param  array<string, mixed>  $options  provider, key, hostname, control_url, tags, direct, accept_dns, accept_routes, ssh
     * @return array{data: ?array, message: string}
     */
    public function ztMeshJoin(array $options, ?string $client = null): array
    {
        return $this->ztMeshChange('post', '/zt/mesh', $options, $client, max(240, (int) config('cipi-gui.http_timeout', 30)));
    }

    /** Leave the network: what its locks closed is reopened first. */
    public function ztMeshLeave(?string $client = null): array
    {
        return $this->ztMeshChange('delete', '/zt/mesh', [], $client, max(120, (int) config('cipi-gui.http_timeout', 30)));
    }

    /** Close the SSH port (`ssh`) or 80/443 (`http`) to the world: open on the mesh only. */
    public function ztMeshLock(string $port, ?string $client = null): array
    {
        return $this->ztMeshChange('post', '/zt/mesh/lock', ['port' => $port], $client);
    }

    /** Reopen it to the world. */
    public function ztMeshUnlock(string $port, ?string $client = null): array
    {
        return $this->ztMeshChange('delete', '/zt/mesh/lock', ['port' => $port], $client);
    }

    /** Tailscale SSH on or off. */
    public function ztMeshSsh(bool $enabled, ?string $client = null): array
    {
        return $this->ztMeshChange('put', '/zt/mesh/ssh', ['enabled' => $enabled], $client);
    }

    /** @return array{data: ?array, message: string} */
    protected function ztMeshChange(string $method, string $path, array $data, ?string $client = null, ?int $timeout = null): array
    {
        if ($client !== null && $client !== '') {
            $data['client'] = $client;
        }
        $response = $this->request($method, $path, data: $data, timeout: $timeout);

        return [
            'data' => is_array($response['data'] ?? null) ? $response['data'] : null,
            'message' => (string) ($response['message'] ?? ''),
        ];
    }

    // ── Moving apps to another server (cipi sync — ability sync-manage) ──

    /** This server's sync key: what a target must trust before this server can push to it. */
    public function syncKey(): array
    {
        return $this->get('/sync/key')['data'] ?? [];
    }

    /** Does the target accept this server's key, does Cipi answer there. Nothing is sent. */
    public function syncCheck(string $host, int $port = 22): array
    {
        return $this->request('post', '/sync/check', data: ['host' => $host, 'port' => $port], timeout: max(60, (int) config('cipi-gui.http_timeout', 30)))['data'] ?? [];
    }

    /** On the target: let the server this key belongs to push here. `changed`: false when it was trusted already. */
    public function syncTrust(string $key): array
    {
        return $this->request('post', '/sync/trust', data: ['key' => $key])['data'] ?? [];
    }

    /** On the target: take that key back out. */
    public function syncUntrust(string $key): array
    {
        return $this->request('delete', '/sync/trust', data: ['key' => $key])['data'] ?? [];
    }

    /**
     * The transfer, as a job of the source: export, send, import on the target.
     *
     * @param  array{host: string, port?: int, apps?: list<string>, with_db?: bool, with_storage?: bool}  $payload
     */
    public function syncPush(array $payload): array
    {
        return $this->request('post', '/sync/push', data: $payload);
    }

    // ── Disk usage (read-only — API 1.33+ / Cipi ≥ 5.5.2 for the API sudoers) ──

    /**
     * `cipi disk --json`: the filesystem /home is on, then every app largest first
     * (files, database, total, share of the disk, soft limit). Sizes are measured
     * on request, so the call gets its own timeout.
     *
     * @return array{disk?: array, apps?: list<array>, apps_total_gb?: float, apps_percent?: float, other_gb?: float, other_percent?: float}
     */
    public function diskUsage(): array
    {
        $data = $this->get('/disk', timeout: $this->diskTimeout())['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * `cipi disk db --json`: every database of every installed engine, in MB.
     *
     * @return list<array{engine: string, databases: list<array>, on_disk_mb: ?float, memory_mb: ?float, note: ?string}>
     */
    public function diskDatabases(): array
    {
        $data = $this->get('/disk/dbs', timeout: $this->diskTimeout())['data'] ?? [];

        return is_array($data) ? array_values(array_filter($data, fn ($e) => is_array($e) && ! empty($e['engine']))) : [];
    }

    public function diskTimeout(): int
    {
        return max((int) config('cipi-gui.http_disk_timeout', 180), (int) config('cipi-gui.http_timeout', 30));
    }

    // ── API client IP whitelist (API 1.31+ / Cipi ≥ 5.0.8) ────────────

    /**
     * May the panel give access to this server (`cipi api access-commands`):
     * supported, enabled, chosen. Changed at the server's shell only.
     *
     * @return array<string, mixed>
     */
    public function accessCommands(): array
    {
        return $this->get('/access-commands')['data'] ?? [];
    }

    public function getIpWhitelist(): array
    {
        return $this->get('/ip-whitelist')['data'] ?? [];
    }

    /**
     * @param  list<string>  $entries
     */
    public function setIpWhitelist(array $entries, bool $ensureClientIp = true): array
    {
        return $this->put('/ip-whitelist', [
            'entries' => $entries,
            'ensure_client_ip' => $ensureClientIp,
        ])['data'] ?? [];
    }

    public function addIpWhitelistEntry(string $ip): array
    {
        return $this->post('/ip-whitelist', ['ip' => $ip])['data'] ?? [];
    }

    public function removeIpWhitelistEntry(string $ip): array
    {
        return $this->request('delete', '/ip-whitelist', data: ['ip' => $ip])['data'] ?? [];
    }

    public function allowAllIpWhitelist(): array
    {
        return $this->post('/ip-whitelist/allow-all')['data'] ?? [];
    }

    // ── Firewall: UFW, fail2ban, CrowdSec (API 1.44+ / Cipi ≥ 5.14.0) ─

    /** UFW rules, protected ports, Zero Trust locks, fail2ban, CrowdSec: `cipi firewall status --json`. */
    public function firewall(): array
    {
        return $this->get('/firewall')['data'] ?? [];
    }

    /** @return array{data: ?array, message: string} the firewall after the change, and what the CLI said */
    public function firewallAllow(string $port, ?string $from = null, string $proto = 'tcp'): array
    {
        return $this->firewallChange('post', '/firewall/rules', ['port' => $port, 'from' => $from, 'proto' => $proto]);
    }

    /** The rule `allow` (or, with $action deny, `deny`) made: the same port, source and protocol. */
    public function firewallRemove(string $port, ?string $from = null, string $proto = 'tcp', string $action = 'allow'): array
    {
        return $this->firewallChange('delete', '/firewall/rules', ['port' => $port, 'from' => $from, 'proto' => $proto, 'action' => $action]);
    }

    public function firewallBlock(string $address): array
    {
        return $this->firewallChange('post', '/firewall/blocks', ['address' => $address]);
    }

    public function firewallUnblock(string $address): array
    {
        return $this->firewallChange('delete', '/firewall/blocks', ['address' => $address]);
    }

    /** null: back to the default. */
    public function firewallAttempts(?int $attempts): array
    {
        return $this->firewallChange('put', '/firewall/attempts', ['attempts' => $attempts]);
    }

    /**
     * fail2ban's jails and CrowdSec's decisions alike; with $from one source only — a jail
     * (recidive, sshd, …) or crowdsec (API 1.59+, Cipi 5.31+).
     */
    public function firewallUnban(string $ip, ?string $from = null): array
    {
        return $this->firewallChange('delete', '/firewall/bans', ['ip' => $ip, 'from' => $from]);
    }

    public function crowdsecAllow(string $address): array
    {
        return $this->firewallChange('post', '/firewall/crowdsec/allowlist', ['address' => $address]);
    }

    public function crowdsecUnallow(string $address): array
    {
        return $this->firewallChange('delete', '/firewall/crowdsec/allowlist', ['address' => $address]);
    }

    /** nginx takes the visitor's address from Cloudflare (CF-Connecting-IP); again, the ranges are fetched anew. */
    public function firewallRealIpEnable(): array
    {
        return $this->firewallChange('put', '/firewall/real-ip', []);
    }

    /** Cloudflare's ranges fetched again (the server does it every night too). */
    public function firewallRealIpRefresh(): array
    {
        return $this->firewallChange('post', '/firewall/real-ip/refresh', []);
    }

    /** Back to the address of each connection. */
    public function firewallRealIpDisable(): array
    {
        return $this->firewallChange('delete', '/firewall/real-ip', []);
    }

    /**
     * HTTP/2 or HTTP/3 for the whole server, on or off (`PUT|DELETE
     * /firewall/http2`, `/firewall/http3`). HTTP/2: every HTTPS vhost. HTTP/3:
     * every app with a certificate, and 443/udp in the firewall.
     */
    public function firewallProtocol(string $protocol, bool $on): array
    {
        if (! in_array($protocol, ['http2', 'http3'], true)) {
            throw new \InvalidArgumentException('The protocol is http2 or http3.');
        }

        return $this->firewallChange($on ? 'put' : 'delete', '/firewall/'.$protocol, []);
    }

    /**
     * Async job (`crowdsec-enable`): the panel's address goes on CrowdSec's allowlist.
     * $rescue (API 1.60+, Cipi 5.32+): false leaves the rescue listener off —
     * $consoleAccess saying the provider's console is the way back after a ban —,
     * true starts it, null keeps the server's choice (and is not sent).
     */
    public function crowdsecEnable(?bool $rescue = null, bool $consoleAccess = false): array
    {
        $body = $rescue === null ? [] : ['rescue' => $rescue] + ($rescue === false && $consoleAccess ? ['console_access' => true] : []);

        return $this->post('/firewall/crowdsec/enable', $body);
    }

    /**
     * CrowdSec's rescue listener on (a new token, mailed by the server) or off:
     * no port, no token (API 1.60+, Cipi 5.32+). Off without another way back
     * after a ban, and without $consoleAccess, is the server's refusal (422).
     */
    public function crowdsecRescue(bool $enabled, bool $consoleAccess = false): array
    {
        return $this->firewallChange('post', '/firewall/crowdsec/rescue', ['enabled' => $enabled] + (! $enabled && $consoleAccess ? ['console_access' => true] : []));
    }

    /** Async job (`crowdsec-disable`); fail2ban stays. */
    public function crowdsecDisable(): array
    {
        return $this->post('/firewall/crowdsec/disable');
    }

    /** @return array{data: ?array, message: string} */
    protected function firewallChange(string $method, string $path, array $data): array
    {
        $data = array_filter($data, fn ($v) => $v !== '' && ! ($v === null && $path !== '/firewall/attempts'));
        $response = $this->request($method, $path, data: $data);

        return [
            'data' => is_array($response['data'] ?? null) ? $response['data'] : null,
            'message' => (string) ($response['message'] ?? ''),
        ];
    }

    // ── WWW redirects (Cipi 4.8+ / API 1.12+) ─────────────────────────

    public function wwwStatus(string $app): array
    {
        return $this->get("/apps/{$app}/www")['data'] ?? [];
    }

    public function wwwAdd(string $app): array
    {
        return $this->post("/apps/{$app}/www/add");
    }

    public function wwwForceToRoot(string $app): array
    {
        return $this->post("/apps/{$app}/www/force-to-root");
    }

    public function wwwForceFromRoot(string $app): array
    {
        return $this->post("/apps/{$app}/www/force-from-root");
    }

    public function wwwClear(string $app): array
    {
        return $this->post("/apps/{$app}/www/clear");
    }

    // ── SSL ───────────────────────────────────────────────────────────

    /**
     * Issue or renew the Let's Encrypt certificate. `$replaceCustom`: the app
     * is served with a certificate of the operator's own, and Let's Encrypt's
     * takes its place once issued — without it the server refuses (409).
     */
    public function installSsl(string $app, bool $replaceCustom = false): array
    {
        return $this->post("/apps/{$app}/ssl", $replaceCustom ? ['replace_custom' => true] : []);
    }

    /**
     * The certificate of its own an app has: `installed`, `active` (the app is
     * served with it), `names`, `issuer`, `not_after`, `expires_at`,
     * `days_left`, `chain_length`… Never the certificate, never the key.
     *
     * @return array<string, mixed>
     */
    public function showCustomCertificate(string $app): array
    {
        $data = $this->get("/apps/{$app}/ssl/custom")['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * Install a certificate of the operator's own, or the next one over it.
     * One synchronous request: the server hands the key to Cipi on standard
     * input and keeps it nowhere else. A 422 is the server's refusal, in its
     * words; `notes` is what it warned about and did anyway.
     *
     * @return array{data: array<string, mixed>, notes: list<string>}
     */
    public function installCustomCertificate(string $app, string $certificate, string $privateKey, ?string $chain = null): array
    {
        $payload = ['certificate' => $certificate, 'private_key' => $privateKey];
        if ($chain !== null && trim($chain) !== '') {
            $payload['chain'] = $chain;
        }

        return $this->customCertificateAnswer($this->put("/apps/{$app}/ssl/custom", $payload));
    }

    /**
     * Remove it: the app goes back to its Let's Encrypt certificate, or to
     * http:// when it has none — `notes` says which.
     *
     * @return array{data: array<string, mixed>, notes: list<string>}
     */
    public function removeCustomCertificate(string $app): array
    {
        return $this->customCertificateAnswer($this->delete("/apps/{$app}/ssl/custom"));
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array{data: array<string, mixed>, notes: list<string>}
     */
    protected function customCertificateAnswer(array $response): array
    {
        return [
            'data' => is_array($response['data'] ?? null) ? $response['data'] : [],
            'notes' => array_values(array_filter((array) ($response['notes'] ?? []), 'is_string')),
        ];
    }

    public function forceSsl(string $app): array
    {
        return $this->post("/apps/{$app}/ssl/force");
    }

    // ── Certificate authorities of a private network ──────────────────

    /**
     * The CAs of your own the server trusts besides the public ones: name,
     * subject, issuer, expires, sha256.
     *
     * @return list<array<string, mixed>>
     */
    public function trustedCas(): array
    {
        $data = $this->get('/ssl/trust')['data'] ?? [];

        return array_values(array_filter(is_array($data) ? $data : [], 'is_array'));
    }

    /**
     * Trust a CA: its PEM certificate, in one synchronous request. A 422 is the
     * server's refusal in its words (a server's certificate, an expired one…).
     *
     * @return array<string, mixed> the CA, with `added` false when it was trusted already
     */
    public function trustCa(string $certificate, ?string $name = null): array
    {
        $payload = ['certificate' => $certificate];
        if ($name !== null && $name !== '') {
            $payload['name'] = $name;
        }
        $data = $this->post('/ssl/trust', $payload)['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /** @return list<array<string, mixed>> the CAs still trusted */
    public function untrustCa(string $name): array
    {
        $data = $this->delete('/ssl/trust/'.rawurlencode($name))['data'] ?? [];

        return array_values(array_filter(is_array($data) ? $data : [], 'is_array'));
    }

    /**
     * Where new certificates are asked for: `ca` (letsencrypt | custom), `server`,
     * `eab`, `eab_kid`, `reachable`, `error`, `certificates`. Never the HMAC key.
     *
     * @return array<string, mixed>
     */
    public function acme(): array
    {
        $data = $this->get('/ssl/acme')['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /** @return array<string, mixed> */
    public function setAcme(string $server, ?string $eabKid = null, ?string $eabHmac = null): array
    {
        $payload = ['server' => $server];
        if ($eabKid !== null && $eabKid !== '') {
            $payload['eab_kid'] = $eabKid;
            $payload['eab_hmac'] = (string) $eabHmac;
        }
        $data = $this->put('/ssl/acme', $payload)['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /** @return array<string, mixed> */
    public function removeAcme(): array
    {
        $data = $this->delete('/ssl/acme')['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    // ── Databases ─────────────────────────────────────────────────────

    public function listDatabaseEngines(): array
    {
        return $this->get('/dbs/engines')['data'] ?? [];
    }

    public function listDatabases(?string $engine = null): array
    {
        $query = [];
        if ($engine !== null && $engine !== '') {
            $query['engine'] = $engine;
        }

        $data = $this->get('/dbs', $query)['data'] ?? [];

        if (isset($data['databases']) && is_array($data['databases'])) {
            $data = $data['databases'];
        }

        if (! is_array($data)) {
            return [];
        }

        $normalized = [];

        foreach ($data as $item) {
            $app = null;
            $link = null;
            $linkable = false;
            if (is_string($item)) {
                $name = $item;
                $size = null;
                $dbEngine = null;
                $user = null;
            } elseif (is_array($item)) {
                $name = $item['name'] ?? $item['database'] ?? null;
                $size = $item['size'] ?? null;
                $dbEngine = $item['engine'] ?? null;
                $user = $item['user'] ?? null;
                // API 1.39+ / Cipi ≥ 5.9.0: the app a database belongs to.
                $app = $item['app'] ?? null;
                $link = $item['link'] ?? null;
                $linkable = array_key_exists('link', $item);
            } else {
                continue;
            }

            if (! is_string($name) || $name === '') {
                continue;
            }

            if (in_array(strtolower($name), ['databases', 'name', 'database', 'size', 'engine', 'user'], true)) {
                continue;
            }

            $normalized[] = [
                'name' => $name,
                'size' => is_string($size) ? $size : null,
                'engine' => is_string($dbEngine) && $dbEngine !== '' ? $dbEngine : null,
                'user' => is_string($user) && $user !== '' ? $user : null,
                'app' => is_string($app) && $app !== '' ? $app : null,
                // linked (cipi db link) | own (created with a Laravel app) | namespace (<app>_…)
                'link' => is_string($link) && $link !== '' ? $link : null,
                // false on a server that does not report links (before API 1.39 / Cipi 5.9.0)
                'linkable' => $linkable,
            ];
        }

        return $normalized;
    }

    /** @param  ?string  $app  show the database as this app's (API 1.39+ / Cipi ≥ 5.9.0) */
    public function createDatabase(string $name, ?string $engine = null, ?string $app = null): array
    {
        $payload = ['name' => $name];
        if ($engine !== null && $engine !== '') {
            $payload['engine'] = $engine;
        }
        if ($app !== null && $app !== '') {
            $payload['app'] = $app;
        }

        return $this->post('/dbs', $payload);
    }

    /** Show a database as an app's (`cipi db link`, API 1.39+ / Cipi ≥ 5.9.0). Synchronous. */
    public function linkDatabase(string $name, string $app, ?string $engine = null): array
    {
        $payload = ['app' => $app];
        if ($engine !== null && $engine !== '') {
            $payload['engine'] = $engine;
        }

        return $this->post("/dbs/{$name}/link", $payload)['data'] ?? [];
    }

    public function unlinkDatabase(string $name, ?string $engine = null): array
    {
        return $this->delete("/dbs/{$name}/link", $engine !== null && $engine !== '' ? ['engine' => $engine] : [])['data'] ?? [];
    }

    // Dump upload in chunks (API 1.39+ / Cipi ≥ 5.9.0): start → chunks in order → restore with the upload id.

    /** @return array{max_size: int, chunk_size: int, extensions: list<string>}|null null when the server has no upload */
    public function dbUploadLimits(): ?array
    {
        $data = $this->get('/dbs/uploads/limits')['data'] ?? null;

        return is_array($data) && isset($data['max_size'], $data['chunk_size']) ? $data : null;
    }

    /** @return array{upload_id: string, size: int, chunk_size: int, chunks: int, max_size: int} */
    public function startDbUpload(string $filename, int $size): array
    {
        return $this->post('/dbs/uploads', ['filename' => $filename, 'size' => $size])['data'] ?? [];
    }

    /**
     * Send one chunk (multipart). $contents is the chunk itself: a few
     * megabytes, never the whole dump.
     *
     * @return array{upload_id: string, received: int, size: int, next: int, complete: bool}
     */
    public function sendDbUploadChunk(string $uploadId, int $index, string $contents): array
    {
        $url = $this->server->api_url.'/dbs/uploads/'.rawurlencode($uploadId).'/chunks';

        try {
            $response = self::configure(Http::createPendingRequest(), $this->server)
                ->timeout(max(120, (int) config('cipi-gui.http_timeout', 30)))
                ->attach('chunk', $contents, 'chunk.bin')
                ->post($url, ['index' => (string) $index]);
        } catch (ConnectionException $e) {
            throw new CipiApiException('Unable to connect to server. Check the URL and network.', 503, ['connection' => $e->getMessage()], $e);
        }

        return $this->handle($response)['data'] ?? [];
    }

    public function cancelDbUpload(string $uploadId): void
    {
        $this->delete('/dbs/uploads/'.rawurlencode($uploadId));
    }

    // The dump of a finished backup, downloaded (API 1.64+ / Cipi ≥ 6.0.5): a link, then the file at it.

    /** @return array{allowed: bool, ability: string, max_size: int, link_minutes: int}|null null when the server has no download */
    public function dbDumpLimits(): ?array
    {
        $data = $this->get('/dbs/dumps/limits')['data'] ?? null;

        return is_array($data) && is_bool($data['allowed'] ?? null) ? $data : null;
    }

    /** A link to the dump that the backup job $jobId of $name left. @return array{url: string, filename: string, size: int, expires_at: string} */
    public function dbDumpLink(string $name, string $jobId): array
    {
        return $this->post('/dbs/'.rawurlencode($name).'/dumps/'.rawurlencode($jobId).'/link')['data'] ?? [];
    }

    /**
     * Open the dump at $path (DumpLinks): its bytes as they arrive, never the
     * whole of it in memory. The time limit is for a server that stops
     * sending, and a redirect is not followed: the file is on that server.
     */
    public function openDbDump(string $path): \Psr\Http\Message\StreamInterface
    {
        try {
            $response = self::configure(Http::createPendingRequest(), $this->server)
                ->withOptions(['stream' => true, 'allow_redirects' => false, 'read_timeout' => 60])
                ->timeout(300)
                ->get($this->server->api_url.$path);
        } catch (ConnectionException $e) {
            throw new CipiApiException('Unable to connect to server. Check the URL and network.', 503, ['connection' => $e->getMessage()], $e);
        }
        if ($response->status() !== 200) {
            $this->handle($response);
            throw new CipiApiException('The server did not send the dump.', 502);
        }

        return $response->toPsrResponse()->getBody();
    }

    /** Restore a database from a dump uploaded with startDbUpload()/sendDbUploadChunk() (async job). */
    public function restoreDatabaseFromUpload(string $name, string $uploadId, ?string $engine = null): array
    {
        $payload = ['upload_id' => $uploadId];
        if ($engine !== null && $engine !== '') {
            $payload['engine'] = $engine;
        }

        return $this->post("/dbs/{$name}/restore", $payload);
    }

    // ── Backups (API 1.39+ / Cipi ≥ 5.9.0) ────────────────────────────

    /**
     * Destinations (never their keys), profiles with what each covers, last
     * run, overdue, running, and what no enabled profile takes.
     */
    public function backupStatus(): array
    {
        return $this->get('/backups')['data'] ?? [];
    }

    /**
     * Runs each destination holds, per profile. Lists the buckets: slower than
     * the rest, so it gets the long timeout.
     *
     * @return array{profiles: array<string, list<array{run: string, destinations: list<string>}>>, errors: list<string>}
     */
    public function backupRuns(?string $profile = null): array
    {
        $data = $this->get('/backups/runs', $profile !== null && $profile !== '' ? ['profile' => $profile] : [], $this->diskTimeout())['data'] ?? [];

        return [
            'profiles' => is_array($data['profiles'] ?? null) ? $data['profiles'] : [],
            'errors' => array_values(array_filter((array) ($data['errors'] ?? []), 'is_string')),
        ];
    }

    /** Start a run in the background: one profile, or every enabled one. Returns at once. */
    public function backupRun(?string $profile = null): array
    {
        return $this->post('/backups/run', $profile !== null && $profile !== '' ? ['profile' => $profile] : [])['data'] ?? [];
    }

    /** Read the newest run back and check that it opens (async job). */
    public function backupVerify(?string $profile = null): array
    {
        return $this->post('/backups/verify', $profile !== null && $profile !== '' ? ['profile' => $profile] : []);
    }

    /** @param  array<string, mixed>  $payload */
    public function createBackupProfile(array $payload): array
    {
        return $this->post('/backups/profiles', $payload)['data'] ?? [];
    }

    /** @param  array<string, mixed>  $payload */
    public function updateBackupProfile(string $name, array $payload): array
    {
        return $this->put('/backups/profiles/'.rawurlencode($name), $payload)['data'] ?? [];
    }

    public function deleteBackupProfile(string $name): array
    {
        return $this->delete('/backups/profiles/'.rawurlencode($name))['data'] ?? [];
    }

    public function toggleBackupProfile(string $name, bool $enabled): array
    {
        return $this->post('/backups/profiles/'.rawurlencode($name).'/'.($enabled ? 'enable' : 'disable'))['data'] ?? [];
    }

    /** @return array{ok: bool, output: string} */
    public function testBackupDestinations(?string $name = null): array
    {
        $data = $this->post('/backups/destinations/test', $name !== null && $name !== '' ? ['name' => $name] : [])['data'] ?? [];

        return ['ok' => (bool) ($data['ok'] ?? false), 'output' => (string) ($data['output'] ?? '')];
    }

    // SFTP backup destinations (API 1.48+ / Cipi ≥ 5.18.0): a server over SSH,
    // with a key the server makes — no secret goes through the panel.

    /** @param  array{name: string, host: string, user: string, port?: int, path?: string, profiles?: list<string>}  $payload  profiles: sent there too (Cipi 5.19.1+) */
    public function createSftpDestination(array $payload): array
    {
        return $this->post('/backups/destinations', ['type' => 'sftp'] + $payload)['data'] ?? [];
    }

    /** @param  array<string, mixed>  $payload  host, port, user, path, new_key */
    public function updateSftpDestination(string $name, array $payload): array
    {
        return $this->put('/backups/destinations/'.rawurlencode($name), $payload)['data'] ?? [];
    }

    public function backupDestinationKey(string $name): string
    {
        return (string) ($this->get('/backups/destinations/'.rawurlencode($name).'/key')['data']['public_key'] ?? '');
    }

    public function deleteBackupDestination(string $name): array
    {
        return $this->request('delete', '/backups/destinations/'.rawurlencode($name))['data'] ?? [];
    }

    // Backups set up from the panel (API 1.49+ / Cipi ≥ 5.19.0): the setup on
    // the server, S3 buckets (on a par with the SFTP servers), the encryption
    // key, the retention now. A secret key
    // is sent once, in the body of a synchronous request; the API hands it to
    // the CLI on its standard input and never answers it.

    /** @param  array{name: string, bucket: string, key: string, secret: string, region?: string, endpoint?: string, profiles?: list<string>}  $payload  profiles: sent there too (Cipi 5.19.1+) */
    public function createS3Destination(array $payload): array
    {
        return $this->post('/backups/destinations', ['type' => 's3'] + $payload)['data'] ?? [];
    }

    /** @param  array<string, string>  $payload  bucket, key, secret (left out: kept), region, endpoint */
    public function updateS3Destination(string $name, array $payload): array
    {
        return $this->put('/backups/destinations/'.rawurlencode($name), $payload)['data'] ?? [];
    }

    /**
     * `cipi backup configure`: backups on the server — the local folder and
     * the nightly profile. S3 buckets and SFTP servers are then destinations.
     *
     * @return array<string, mixed> the backup status after it
     */
    public function configureBackups(): array
    {
        return $this->put('/backups/config', [])['data'] ?? [];
    }

    /** The encryption key — shown once, never kept by the panel. */
    public function backupKey(): string
    {
        return (string) ($this->get('/backups/key')['data']['key'] ?? '');
    }

    public function rotateBackupKey(): array
    {
        return $this->post('/backups/key/rotate')['data'] ?? [];
    }

    /** The retention applied now: a job (`backup-prune`). */
    public function pruneBackups(?string $profile = null, bool $dryRun = false): array
    {
        return $this->post('/backups/prune', array_filter(['profile' => $profile, 'dry_run' => $dryRun ?: null], fn ($v) => $v !== null));
    }

    // How the server updates Cipi (API 1.48+ / Cipi ≥ 5.18.0): the release
    // signature check and the delay. Both off unless turned on.

    public function selfUpdatePolicy(): array
    {
        return $this->get('/self-update/policy')['data'] ?? [];
    }

    /** @param  array{verify?: bool, delay_hours?: int, fingerprint?: string}  $payload */
    public function setSelfUpdatePolicy(array $payload): array
    {
        return $this->put('/self-update/policy', $payload)['data'] ?? [];
    }

    // ── AWS: SES and S3 for an app, on a server on EC2 (API 1.58+) ────
    // Reads need aws-view, changes aws-manage and are jobs. Nothing here
    // deletes: an identity, a bucket and AWS itself are the server's shell.

    /** {installed, ec2, account, region, role, installed_at, guard, boundary_policy, suggested_role, apps}. */
    public function aws(): array
    {
        return $this->get('/aws')['data'] ?? [];
    }

    /** The IAM policies to create: {account, region, boundary_name, role_name, boundary_policy, server_policy} — and server_lambda_policy(_name) on a server that knows Lambda, server_data_policy(_name) on one that knows RDS, ElastiCache and SQS. */
    public function awsPolicy(): array
    {
        return $this->get('/aws/policy')['data'] ?? [];
    }

    /** The role checked, the metadata guard on: a job. */
    public function awsInstall(): array
    {
        return $this->post('/aws/install');
    }

    /** {app, target, region, user, key_id, mail, storage} — and database, cache, queues on a server that knows them; the key id, never a secret. SES is asked: up to a minute. */
    public function appAws(string $name): array
    {
        return $this->get("/apps/{$name}/aws", [], 60)['data'] ?? [];
    }

    /** {app, target, ok, checks: [{status, item, hint}]}: what the app's code still needs. */
    public function appAwsDoctor(string $name): array
    {
        return $this->get("/apps/{$name}/aws/doctor", [], 60)['data'] ?? [];
    }

    public function appAwsMailOn(string $name, string $domain, bool $force = false): array
    {
        return $this->post("/apps/{$name}/aws/mail", ['domain' => $domain] + ($force ? ['force' => true] : []));
    }

    /** The app's earlier mail settings back; the identity stays. */
    public function appAwsMailOff(string $name): array
    {
        return $this->delete("/apps/{$name}/aws/mail");
    }

    /** @param  list<string>  $public  the prefixes anyone may read; they replace the bucket's */
    public function appAwsStorageOn(string $name, array $public, bool $force = false): array
    {
        return $this->post("/apps/{$name}/aws/storage", ['public' => array_values($public)] + ($force ? ['force' => true] : []));
    }

    /** Back to the server's disk; the bucket and its files stay. */
    public function appAwsStorageOff(string $name): array
    {
        return $this->delete("/apps/{$name}/aws/storage");
    }

    /** Copy a folder of ~/shared to the bucket; nothing is deleted. */
    public function appAwsSync(string $name, ?string $from, ?string $to): array
    {
        return $this->post("/apps/{$name}/aws/storage/sync", array_filter(['from' => $from, 'to' => $to], fn ($v) => $v !== null && $v !== ''));
    }

    public function appAwsRotateKey(string $name): array
    {
        return $this->post("/apps/{$name}/aws/keys/rotate");
    }

    // ── AWS: an app's database on RDS, its cache on ElastiCache, its jobs on SQS (API 1.60+) ────
    // Reads need aws-view, changes aws-manage and are jobs: creating an
    // instance and copying a database are followed for up to two hours.
    // Nothing here deletes: a database, a cache or queues on AWS, and an
    // instance, are the server's shell.

    /** {network, instances: [{id, kind, engine, version, class, shared, app, endpoint, port, status, created_at, apps}]}. AWS is asked: up to a minute. */
    public function awsInstances(): array
    {
        return $this->get('/aws/instances', [], 60)['data'] ?? [];
    }

    /**
     * The app's database copied to RDS and used there: a job.
     *
     * @param  array{dedicated?: bool, class?: string, storage?: int, copy?: bool, replace?: bool, force?: bool}  $options  what is left out keeps the server's default
     */
    public function appAwsDatabaseOn(string $name, array $options = []): array
    {
        return $this->post("/apps/{$name}/aws/database", $options);
    }

    /** Back to the database on the server, as it was; the one on RDS stays. The API asks for yes: the app leaves what it wrote on RDS. */
    public function appAwsDatabaseOff(string $name): array
    {
        return $this->request('delete', "/apps/{$name}/aws/database", data: ['yes' => true]);
    }

    /** @param  array{dedicated?: bool, class?: string, sessions?: bool}  $options  sessions left out keeps what the app has */
    public function appAwsCacheOn(string $name, array $options = []): array
    {
        return $this->post("/apps/{$name}/aws/cache", $options);
    }

    /** Back to Valkey on the server; the cache on ElastiCache stays. */
    public function appAwsCacheOff(string $name): array
    {
        return $this->delete("/apps/{$name}/aws/cache");
    }

    /** @param  list<string>  $names  1 to 10, the first is the default queue */
    public function appAwsQueuesOn(string $name, array $names): array
    {
        return $this->post("/apps/{$name}/aws/queues", ['names' => array_values($names)]);
    }

    /** Back to the app's own queue connection; the queues and their jobs stay. */
    public function appAwsQueuesOff(string $name): array
    {
        return $this->delete("/apps/{$name}/aws/queues");
    }

    // ── Lambda: a Laravel app on AWS Lambda too, on a server set up for AWS (API 1.59+) ────
    // Reads need serverless-view, changes serverless-manage and are jobs.
    // Never from here: artisan on Lambda (`serverless run`) and removing
    // Lambda from the server (`serverless uninstall`) — the server's shell.

    /** {setup, nat, vpc, subnet, cidr, private_ip, bucket, proxy, ports, setup_at, apps: [{app, mode, version, routes, live}]}. */
    public function serverless(): array
    {
        return $this->get('/serverless', [], 60)['data'] ?? [];
    }

    /** The functions' private subnet, the NAT, the proxy, the bucket: a job. */
    public function serverlessSetup(?string $nat = null): array
    {
        return $this->post('/serverless/setup', $nat !== null ? ['nat' => $nat] : []);
    }

    /**
     * {app, enabled, mode, memory, timeout, concurrency, concurrency_reserved, routes, version, alias_version,
     * release, release_on_ec2, in_sync, deployed_at, php, arch, functions, env, primary} — no secret.
     * In primary mode ACM is asked about the certificate: up to a minute.
     */
    public function appServerless(string $name): array
    {
        return $this->get("/apps/{$name}/serverless", [], 60)['data'] ?? [];
    }

    /** {app, mode, ok, checks: [{status, item, hint}]}: what the app still needs to run on Lambda. */
    public function appServerlessDoctor(string $name, bool $primary = false): array
    {
        return $this->get("/apps/{$name}/serverless/doctor", $primary ? ['mode' => 'primary'] : [], 90)['data'] ?? [];
    }

    /** {app, function, since, lines}: what CloudWatch has, the last 2000 lines. */
    public function appServerlessLogs(string $name, string $since = '1h', string $function = 'web'): array
    {
        return $this->get("/apps/{$name}/serverless/logs", ['since' => $since, 'function' => $function], 90)['data'] ?? [];
    }

    /** {app, filename, yaml}: a serverless.yml for plain Bref, with what Cipi made. */
    public function appServerlessEject(string $name): array
    {
        return $this->get("/apps/{$name}/serverless/eject", [], 60)['data'] ?? [];
    }

    /**
     * Turn Lambda on, or change its settings: a job. What is left out keeps its value;
     * routes_vps as [] means none.
     *
     * @param  array{mode: string, routes?: list<string>, memory?: int, timeout?: int, concurrency?: int, assets?: list<string>, routes_vps?: list<string>, origin?: string}  $settings
     */
    public function appServerlessEnable(string $name, array $settings): array
    {
        return $this->post("/apps/{$name}/serverless", $settings);
    }

    /** Lambda off for the app: what Cipi made on AWS is removed; the app stays on the server. A job. */
    public function appServerlessDisable(string $name): array
    {
        return $this->delete("/apps/{$name}/serverless");
    }

    /** The release on the server, on Lambda too: a job. */
    public function appServerlessDeploy(string $name, bool $force = false): array
    {
        return $this->post("/apps/{$name}/serverless/deploy", $force ? ['force' => true] : []);
    }

    /** The app's .env to the function — secrets to SSM: a job. */
    public function appServerlessEnvSync(string $name): array
    {
        return $this->post("/apps/{$name}/serverless/env/sync");
    }

    /** Primary mode: the checks, then the DNS records that send the domains to CloudFront. A job. */
    public function appServerlessCutover(string $name): array
    {
        return $this->post("/apps/{$name}/serverless/cutover");
    }

    /** Primary mode: the DNS records that send the domains back to this server. A job. */
    public function appServerlessFailback(string $name): array
    {
        return $this->post("/apps/{$name}/serverless/failback");
    }

    public function backupDatabase(string $name, ?string $engine = null): array
    {
        $payload = [];
        if ($engine !== null && $engine !== '') {
            $payload['engine'] = $engine;
        }

        return $this->post("/dbs/{$name}/backup", $payload);
    }

    public function restoreDatabase(string $name, string $file, ?string $engine = null): array
    {
        $payload = ['file' => $file];
        if ($engine !== null && $engine !== '') {
            $payload['engine'] = $engine;
        }

        return $this->post("/dbs/{$name}/restore", $payload);
    }

    public function regenerateDbPassword(string $name, ?string $engine = null): array
    {
        $payload = [];
        if ($engine !== null && $engine !== '') {
            $payload['engine'] = $engine;
        }

        return $this->post("/dbs/{$name}/password", $payload);
    }

    // ── PHP (API 1.15+ / Cipi CLI ≥ 5.0.6) ────────────────────────────

    /**
     * @return array{default: ?string, installable: list<string>, versions: list<array{version: string, status: string, apps: int, default: bool}>}
     */
    public function listPhp(): array
    {
        return $this->get('/php')['data'] ?? ['default' => null, 'installable' => [], 'versions' => []];
    }

    public function installPhp(string $version): array
    {
        return $this->post('/php/install', ['version' => $version]);
    }

    // ── PHP settings (API 1.63+ / Cipi 5.35.0+) ───────────────────────

    /**
     * The PHP settings of the server, or of one app: {scope, app, php,
     * versions, fpm, settings: [{key, type, description, value, source, set,
     * server_value?}]}.
     */
    public function phpIni(?string $app = null): array
    {
        return $this->get($app === null ? '/php/ini' : "/apps/{$app}/ini")['data'] ?? [];
    }

    /**
     * Queue writing settings (name → value) for the server or one app: one
     * restart of PHP-FPM. The job's result says what was written and what was
     * raised with it.
     *
     * @param  array<string, string>  $settings
     */
    public function setPhpIni(?string $app, array $settings): array
    {
        return $this->put($app === null ? '/php/ini' : "/apps/{$app}/ini", ['settings' => $settings]);
    }

    /**
     * Queue taking values back: an app follows the server again, the server
     * PHP's own default.
     *
     * @param  list<string>  $keys
     */
    public function unsetPhpIni(?string $app, array $keys): array
    {
        return $this->delete($app === null ? '/php/ini' : "/apps/{$app}/ini", ['keys' => array_values($keys)]);
    }

    // ── DB engines manage (API 1.15+) ─────────────────────────────────

    public function installDbEngine(string $engine): array
    {
        return $this->post('/dbs/engines/install', ['engine' => $engine]);
    }

    /**
     * What uninstalling a database server would do (API 1.62+ / Cipi 5.34.0+),
     * read-only: its `databases`, the `apps` and which of them still read this
     * server (`apps_local`), whether it can be replaced (`switch`: null for
     * PostgreSQL) and what removing it leaves (`remove.needs_force`,
     * `remove.default_after`). $engine is `mariadb`, `mysql` or `pgsql`.
     *
     * @return array<string, mixed>
     */
    public function dbEngineUninstallPlan(string $engine): array
    {
        $data = $this->get('/dbs/engines/'.rawurlencode($engine).'/uninstall')['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * Replace the server on port 3306 with the other one ($action `switch`), or
     * remove the database server from the machine (`remove`): a job. $force
     * removes it although apps still read it; $noDump keeps no last dump. Both
     * are for a removal only.
     */
    public function uninstallDbEngine(string $engine, string $action, bool $force = false, bool $noDump = false): array
    {
        $payload = ['action' => $action];
        if ($action === 'remove') {
            $payload += ['force' => $force, 'no_dump' => $noDump];
        }

        return $this->post('/dbs/engines/'.rawurlencode($engine).'/uninstall', $payload);
    }

    // ── SSH keys (API 1.15+) ──────────────────────────────────────────

    public function listSshKeys(): array
    {
        return $this->get('/ssh/keys')['data'] ?? [];
    }

    public function addSshKey(string $key): array
    {
        return $this->post('/ssh/keys', ['key' => $key])['data'] ?? [];
    }

    public function removeSshKey(int $id): array
    {
        return $this->delete("/ssh/keys/{$id}")['data'] ?? [];
    }

    // ── Services (API 1.15+) ──────────────────────────────────────────

    public function listServices(?string $service = null): array
    {
        $query = $service ? ['service' => $service] : [];

        return $this->get('/services', $query)['data'] ?? [];
    }

    public function restartService(string $name): array
    {
        return $this->post("/services/{$name}/restart");
    }

    // ── SMTP (API 1.16+ / Cipi CLI ≥ 5.0.7) ───────────────────────────

    public function getSmtp(): array
    {
        return $this->get('/smtp')['data'] ?? [];
    }

    public function updateSmtp(array $payload): array
    {
        return $this->put('/smtp', $payload)['data'] ?? [];
    }

    public function enableSmtp(): array
    {
        return $this->post('/smtp/enable')['data'] ?? [];
    }

    public function disableSmtp(): array
    {
        return $this->post('/smtp/disable')['data'] ?? [];
    }

    public function testSmtp(): array
    {
        return $this->post('/smtp/test')['data'] ?? [];
    }

    public function deleteSmtp(): array
    {
        return $this->delete('/smtp')['data'] ?? [];
    }

    // ── Valkey per app (API 1.47+ / Cipi ≥ 5.17.0). No password is ever in an answer. ──

    /** shared_port, apps [{app, uses: own|shared|external|none, port, instance, memory, keys}], shared, isolated. */
    public function valkey(): array
    {
        return $this->get('/valkey')['data'] ?? [];
    }

    /** Async job (`valkey-isolate`): one app, or — null — every app on the shared instance. */
    public function valkeyIsolate(?string $app, bool $copy = true): array
    {
        return $this->post('/valkey/isolate', ($app === null ? ['all' => true] : ['app' => $app]) + ($copy ? [] : ['copy' => false]));
    }

    /** Async job (`valkey-share`): back to the shared instance; its own is removed. */
    public function valkeyShare(string $app, bool $copy = true): array
    {
        return $this->post('/valkey/share', ['app' => $app] + ($copy ? [] : ['copy' => false]));
    }

    /** The list after the restart. */
    public function valkeyRestart(string $app): array
    {
        return $this->post('/valkey/'.rawurlencode($app).'/restart')['data'] ?? [];
    }

    /** Empties the shared instance and changes its password; 409 while an app uses it. */
    public function valkeyFlushShared(): array
    {
        return $this->post('/valkey/flush-shared')['data'] ?? [];
    }

    // ── Notifications: every channel and trigger (API 1.42+ / Cipi CLI ≥ 5.12.0) ──

    /** {channels: [...], triggers: {enabled, total}, types: [...]} — secrets come back as *_set only. */
    public function notifications(): array
    {
        return $this->get('/notifications')['data'] ?? [];
    }

    /** @return array{channel: ?array, test: ?array} */
    public function addNotificationChannel(array $payload): array
    {
        return $this->post('/notifications/channels', $payload)['data'] ?? [];
    }

    /** Only the fields given change; a secret left out is kept. */
    public function updateNotificationChannel(string $id, array $payload): array
    {
        return $this->put('/notifications/channels/'.rawurlencode($id), $payload)['data'] ?? [];
    }

    public function removeNotificationChannel(string $id): array
    {
        return $this->delete('/notifications/channels/'.rawurlencode($id))['data'] ?? [];
    }

    public function setNotificationChannelEnabled(string $id, bool $enabled): array
    {
        return $this->post('/notifications/channels/'.rawurlencode($id).'/'.($enabled ? 'enable' : 'disable'))['data'] ?? [];
    }

    /** {ok, message}; a refused test (422) comes back as ok: false with the reason. */
    public function testNotificationChannel(string $id): array
    {
        try {
            return $this->post('/notifications/channels/'.rawurlencode($id).'/test')['data'] ?? ['ok' => true, 'message' => 'Test sent'];
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                return ['ok' => false, 'message' => $e->getMessage()];
            }
            throw $e;
        }
    }

    /** {triggers: [{id, category, label, enabled}], enabled, total} */
    public function notificationTriggers(): array
    {
        return $this->get('/notifications/triggers')['data'] ?? [];
    }

    /** @param  array<string, bool>  $triggers */
    public function updateNotificationTriggers(array $payload): array
    {
        return $this->put('/notifications/triggers', $payload)['data'] ?? [];
    }

    public function resetNotificationTriggers(): array
    {
        return $this->post('/notifications/triggers/reset')['data'] ?? [];
    }

    /** How notifications read (API 1.47+ / Cipi ≥ 5.17.0): timezone, server_timezone, server_name, hostname, now. */
    public function notificationSettings(): array
    {
        return $this->get('/notifications/settings')['data'] ?? [];
    }

    /** `timezone` and/or `server_name`; null puts the server's own time zone, or the hostname, back. */
    public function updateNotificationSettings(array $payload): array
    {
        return $this->put('/notifications/settings', $payload)['data'] ?? [];
    }

    // ── Healthchecks (API 1.16+) ──────────────────────────────────────

    /**
     * Server-wide HTTP healthchecks (API 1.16+).
     */
    public function listHealth(): array
    {
        return $this->get('/health')['data'] ?? [];
    }

    public function getAppHealth(string $name): array
    {
        return $this->get("/apps/{$name}/health")['data'] ?? [];
    }

    public function setAppHealth(string $name, ?string $url = null, int $expect = 200): array
    {
        $payload = ['expect' => $expect];
        if ($url !== null && $url !== '') {
            $payload['url'] = $url;
        }

        return $this->put("/apps/{$name}/health", $payload)['data'] ?? [];
    }

    public function unsetAppHealth(string $name): array
    {
        return $this->delete("/apps/{$name}/health")['data'] ?? [];
    }

    public function checkAppHealth(string $name): array
    {
        return $this->post("/apps/{$name}/health/check")['data'] ?? [];
    }

    // ── Jobs & Status ─────────────────────────────────────────────────

    public function getJob(string $id): array
    {
        return $this->get("/jobs/{$id}")['data'] ?? [];
    }

    public function getStatus(): array
    {
        return $this->get('/status')['data'] ?? [];
    }

    public function testConnection(): array
    {
        return $this->getStatus();
    }

    // ── HTTP layer ────────────────────────────────────────────────────

    // ── Cipi 6: one call for every operation of the table (Support\Ops) ────

    /**
     * An operation of Cipi 6 by its id, with its inputs: the ones its path
     * names go there, the others in the query (GET, DELETE) or in the body.
     * An id that is not in the table, or an input the operation does not
     * take, never leaves the panel.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>  the API's answer whole: {data} — or {job_id, status} for a job
     */
    public function op(string $id, array $input = []): array
    {
        [$method, $path, $input] = self::opTarget($id, $input);

        return match ($method) {
            'GET' => $this->get($path, $input, self::OP_READ_TIMEOUT),
            'DELETE' => $this->delete($path, $input),
            'PUT' => $this->put($path, $input),
            default => $this->post($path, $input),
        };
    }

    /** Seconds a read of the operations' table may take: some ask the internet (DNS, a port), or measure. */
    public const OP_READ_TIMEOUT = 60;

    /**
     * Where an operation goes: its method, its path with the inputs that are
     * part of it, and the rest of its inputs — what was left empty is not sent.
     *
     * @return array{0: string, 1: string, 2: array<string, mixed>}
     */
    public static function opTarget(string $id, array $input = []): array
    {
        $op = \CipiGui\Support\Ops::get($id);
        if ($op === null) {
            throw new CipiApiException("Unknown operation '{$id}'", 0);
        }
        $input = array_intersect_key($input, array_flip($op['in']));
        $path = $op['path'];
        foreach (\CipiGui\Support\Ops::pathInputs($id) as $name) {
            $value = $input[$name] ?? null;
            if (! is_scalar($value) || (string) $value === '') {
                throw new CipiApiException("The operation '{$id}' needs '{$name}'", 422);
            }
            $path = str_replace('{'.$name.'}', rawurlencode((string) $value), $path);
            unset($input[$name]);
        }
        // What was left empty is not sent: the API reads an absent input as "not given".
        $input = array_filter($input, fn ($v) => $v !== null && $v !== '');

        return [$op['method'], $path, $input];
    }

    /**
     * Ask several reads of the operations' table at once (prefetch()): id => inputs.
     * One that is not a read, or lacks an input of its path, is left to be asked as it is.
     *
     * @param  array<int, array{0: string, 1?: array<string, mixed>}>  $reads
     */
    public function prefetchOps(array $reads): void
    {
        $paths = [];
        foreach ($reads as $read) {
            try {
                [$method, $path, $query] = self::opTarget((string) $read[0], (array) ($read[1] ?? []));
            } catch (CipiApiException) {
                continue;
            }
            if ($method === 'GET') {
                $paths[] = [$path, $query, self::OP_READ_TIMEOUT];
            }
        }
        $this->prefetch($paths);
    }

    protected function get(string $path, array $query = [], ?int $timeout = null): array
    {
        return $this->request('get', $path, query: $query, timeout: $timeout);
    }

    protected function post(string $path, array $data = []): array
    {
        return $this->request('post', $path, data: $data);
    }

    protected function put(string $path, array $data = []): array
    {
        return $this->request('put', $path, data: $data);
    }

    /**
     * PUT with a raw JSON body (used by auth.json replace — not a wrapped payload).
     */
    protected function putRaw(string $path, string $rawBody): array
    {
        return $this->request('putRaw', $path, rawBody: $rawBody);
    }

    protected function delete(string $path, array $query = []): array
    {
        return $this->request('delete', $path, query: $query);
    }

    /** @param  ?int  $timeout  Per-call override of `http_timeout` (seconds) for slow endpoints. */
    protected function request(string $method, string $path, array $data = [], array $query = [], ?string $rawBody = null, ?int $timeout = null): array
    {
        $url = $this->server->api_url.$path;

        if ($method === 'get' && self::$recorded !== null) {
            self::$recorded[] = [$path, $query, $timeout];
        }

        // An answer asked ahead with prefetch(): taken once, handled like any other.
        if ($method === 'get' && self::$prefetched !== []) {
            $key = $this->prefetchKey($path, $query);
            if (isset(self::$prefetched[$key])) {
                $ahead = self::$prefetched[$key];
                unset(self::$prefetched[$key]);
                if ($ahead instanceof Response) {
                    return $this->handle($ahead);
                }
                $this->server->markError('Connection failed: '.$ahead->getMessage());
                throw new CipiApiException(
                    'Unable to connect to server. Check the URL and network.',
                    503,
                    ['connection' => $ahead->getMessage()],
                    $ahead instanceof \Exception ? $ahead : null,
                );
            }
        }

        try {
            $pending = self::configure(Http::createPendingRequest(), $this->server);
            if ($timeout !== null) {
                $pending = $pending->timeout($timeout);
            }

            /** @var Response $response */
            $response = match ($method) {
                'get' => $pending->get($url, $query),
                'post' => $pending->post($url, $data),
                'put' => $pending->put($url, $data),
                'putRaw' => $pending->withBody($rawBody ?? '', 'application/json')->put($url),
                'delete' => match (true) {
                    $data !== [] => $pending->delete($url, $data),
                    $query !== [] => $pending->withQueryParameters($query)->delete($url),
                    default => $pending->delete($url),
                },
                default => throw new CipiApiException("Unsupported HTTP method: {$method}"),
            };
        } catch (ConnectionException $e) {
            $this->server->markError('Connection failed: '.$e->getMessage());
            throw new CipiApiException(
                'Unable to connect to server. Check the URL and network.',
                503,
                ['connection' => $e->getMessage()],
                $e,
            );
        }

        return $this->handle($response);
    }

    protected static function configure(PendingRequest $request, CipiServer $server): PendingRequest
    {
        // Behind Cloudflare Access (cipi zt access enable --api): the service token, with every call.
        $access = $server->cloudflareAccessHeaders();
        if ($access !== []) {
            $request = $request->withHeaders($access);
        }

        // Who is signed in to the panel: the API's audit trail (1.57+) keeps it
        // next to the token, as the person the panel acted for.
        $actor = self::actor();
        if ($actor !== null) {
            $request = $request->withHeaders(['X-Cipi-Actor' => $actor]);
            // …and where that person is (API 1.58+): the panel calls the API
            // from its own server, which is all the API sees — 127.0.0.1 when
            // both are on one machine.
            $ip = self::actorIp();
            if ($ip !== null) {
                $request = $request->withHeaders(['X-Cipi-Actor-Ip' => $ip]);
            }
        }

        return $request
            ->withToken((string) $server->token)
            ->acceptJson()
            ->withUserAgent('cipi-gui/'.\CipiGui\Support\Theme::VERSION)
            ->timeout((int) config('cipi-gui.http_timeout', 30))
            ->connectTimeout((int) config('cipi-gui.http_connect_timeout', 10));
    }

    /**
     * The address of the browser of who is signed in, as this panel sees it
     * (behind a proxy: what the app's trusted proxies resolve); null in a
     * queue job or a command, and for anything that is not one IP address.
     */
    public static function actorIp(): ?string
    {
        try {
            if (app()->runningInConsole()) {
                return null;
            }
            $ip = request()->ip();
        } catch (\Throwable) {
            return null;
        }

        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null;
    }

    /** The signed-in user's e-mail, one printable line of at most 190 characters; null outside a request. */
    public static function actor(): ?string
    {
        try {
            $email = \Illuminate\Support\Facades\Auth::user()?->email;
        } catch (\Throwable) {
            return null;
        }
        if (! is_string($email)) {
            return null;
        }
        $email = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', $email));

        return $email === '' ? null : mb_substr($email, 0, 190);
    }

    protected function handle(Response $response): array
    {
        if ($response->successful()) {
            $this->server->markConnected();

            return $response->json() ?? [];
        }

        $body = $response->json();
        $status = $response->status();

        // 4xx answers such as 404/409/422 prove the server is reachable; only
        // auth failures and server errors flag the connection as broken.
        // So does a 503 that only says the server's Cipi is older than a feature needs.
        $needsNewerCipi = $status === 503 && is_array($body) && str_contains((string) ($body['error'] ?? ''), ' needs Cipi ');
        if ($status === 401 || ($status === 403 && str_contains((string) ($body['error'] ?? ''), 'IP not allowed')) || ($status >= 500 && ! $needsNewerCipi)) {
            $this->server->markError($body['error'] ?? $body['message'] ?? "HTTP {$status}");
        } else {
            $this->server->markConnected();
        }

        throw CipiApiException::fromResponse($status, is_array($body) ? $body : null);
    }
}
