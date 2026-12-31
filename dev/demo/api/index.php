<?php

/**
 * Cipi GUI demo API — a stateful stand-in for `cipi api` (REST API 1.36, the firewall of 1.44,
 * the page cache, Octane's PHP and Valkey per app of 1.47).
 *
 * It answers the same paths, payloads and status codes the GUI consumes, with
 * realistic fixtures (fixtures.php) and async jobs that move pending → running →
 * completed and return CLI-like output. It never touches the host: it exists so
 * the panel can be developed, demoed and screenshotted without a Cipi server.
 *
 *   php -S 127.0.0.1:8787 dev/demo/api/index.php
 *
 * Several servers share one process. The profile comes from the first label of
 * the Host header (fra1.cipi-demo.test → fra1) or from a path prefix
 * (http://127.0.0.1:8787/fra1/api/status). State lives in CIPI_DEMO_STATE
 * (default: dev/demo/storage/state.json); delete the file to reset the demo.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

const API_VERSION = '1.36.0';
const JOB_PENDING_SECONDS = 0.6;
const JOB_RUNNING_SECONDS = 2.4;
/** The RAM of a demo server, for the share every cache in memory may take (a quarter). */
const DEMO_RAM_MB = 4096;
/** A dump upload: the largest file a demo server accepts, and the size of a piece. */
const DEMO_UPLOAD_MAX = 2147483648;
const DEMO_UPLOAD_CHUNK = 8388608;

/** The php.ini values a server installed by Cipi starts with, before anyone sets one. */
const DEMO_INI_CIPI = ['memory_limit' => '256M', 'upload_max_filesize' => '256M', 'post_max_size' => '256M', 'max_execution_time' => '300', 'max_input_time' => '300', 'expose_php' => 'Off'];

$statePath = getenv('CIPI_DEMO_STATE') ?: dirname(__DIR__).'/storage/state.json';

// ── Request ──────────────────────────────────────────────────────────────

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rawurldecode($path);
$host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'localhost'));
$rawBody = file_get_contents('php://input') ?: '';
$body = json_decode($rawBody, true);
$body = is_array($body) ? $body : [];
$query = $_GET;

$profile = null;
if (preg_match('#^/([a-z0-9-]+)(/api/.*)$#', $path, $m)) {
    $profile = $m[1];
    $path = $m[2];
} elseif (! filter_var($host, FILTER_VALIDATE_IP) && substr_count($host, '.') >= 2) {
    $profile = explode('.', $host)[0];
}

// A server that takes its time — CIPI_DEMO_SLOW="/disk=6,/mailer/check=4": what the panel does
// while it waits (run the demo API and the panel with PHP_CLI_SERVER_WORKERS=4, as a server would).
foreach (array_filter(explode(',', (string) getenv('CIPI_DEMO_SLOW'))) as $slowRule) {
    [$slowPath, $slowSeconds] = array_pad(explode('=', $slowRule, 2), 2, '0');
    if ($method === 'GET' && $path === '/api'.trim($slowPath)) {
        usleep((int) (min(30.0, max(0.0, (float) $slowSeconds)) * 1000000));
    }
}

// A stand-in provider, for the page of an integration: http://<demo>/boogle as the address of a Boogle account.
if ($profile === 'boogle') {
    require __DIR__.'/boogle.php';
    boogleHandle($method, $path, $body, $query, $statePath);
}

if ($path === '/' || $path === '') {
    respond(200, ['name' => 'Cipi GUI demo API', 'version' => API_VERSION, 'profiles' => array_keys(loadState($statePath)['servers'])]);
}

if (! str_starts_with($path, '/api/')) {
    respond(404, ['error' => 'Not found']);
}

$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if (! preg_match('/^Bearer\s+(\S{10,})$/i', $auth)) {
    respond(401, ['message' => 'Unauthenticated.']);
}

$fp = fopen($statePath.'.lock', 'c');
flock($fp, LOCK_EX);
$state = loadState($statePath);

$profile ??= array_key_first($state['servers']);
if (! isset($state['servers'][$profile])) {
    respond(404, ['error' => "Unknown demo server '{$profile}'"]);
}

$s = &$state['servers'][$profile];
$route = substr($path, 4); // strip "/api"

try {
    [$code, $payload] = handle($method, $route, $body, $query, $rawBody, $s, $state, $profile);
} catch (DemoHttpError $e) {
    [$code, $payload] = [$e->status, ['error' => $e->getMessage()]];
}

saveState($statePath, $state);
flock($fp, LOCK_UN);
respond($code, $payload);

// ── Router ───────────────────────────────────────────────────────────────

function handle(string $method, string $route, array $body, array $query, string $rawBody, array &$s, array &$state, string $profile): array
{
    $m = [];
    $r = function (string $pattern) use ($route, &$m): bool {
        return preg_match('#^'.$pattern.'$#', $route, $m) === 1;
    };
    $p = function (int $i) use (&$m): string {
        return $m[$i] ?? '';
    };

    // Status & jobs
    if ($method === 'GET' && $r('/status')) {
        $status = $s['status'];
        $status['apps'] = count($s['apps']);

        return [200, ['data' => $status]];
    }
    if ($method === 'GET' && $r('/jobs/([0-9a-f-]+)')) {
        return [200, ['data' => jobView($state, $p(1))]];
    }

    // Cipi 6: Shield and the WAF, and what follows (not on the staging profile)
    require_once __DIR__.'/six.php';
    require_once __DIR__.'/marketplace.php';
    if (($answer = demoMarketRoute($method, $route, $body, $s, $state, $profile) ?? demoSixRoute($method, $route, $body, $query, $s, $state, $profile)) !== null) {
        if ($answer[0] >= 400) {
            throw new DemoHttpError($answer[0], (string) ($answer[1]['error'] ?? 'Error'));
        }

        return $answer;
    }

    // Apps
    if ($method === 'GET' && $r('/apps')) {
        return [200, ['data' => array_values(array_map(fn ($a) => publicApp($a['info'], false), $s['apps']))]];
    }
    if ($method === 'POST' && $r('/apps')) {
        return createApp($s, $state, $profile, $body);
    }
    if ($r('/apps/([a-z][a-z0-9]{2,31})(/.*)?')) {
        $name = $p(1);
        $sub = $p(2);
        if (! isset($s['apps'][$name])) {
            throw new DemoHttpError(404, "App '{$name}' not found");
        }

        return appRoute($method, $sub, $name, $body, $query, $rawBody, $s, $state, $profile);
    }

    // The certificate authorities of a private network: `cipi ssl trust` and `cipi ssl acme`
    if ($r('/ssl/trust(/[a-z0-9-]+)?')) {
        $s['ssl_trust'] ??= demoTrustedCas($profile);
        $name = ltrim((string) $p(1), '/');
        if ($method === 'GET' && $name === '') {
            return [200, ['data' => array_values($s['ssl_trust'])]];
        }
        if ($method === 'POST' && $name === '') {
            $pem = (string) ($body['certificate'] ?? '');
            $n = preg_match_all('/^-----BEGIN CERTIFICATE-----\s*$/m', $pem);
            if ($n !== 1 || str_contains($pem, 'PRIVATE KEY')) {
                throw new DemoHttpError(422, $n > 1 ? "'certificate' holds {$n} certificates: one CA per name" : "'certificate' is not a PEM certificate (\"-----BEGIN CERTIFICATE-----\")");
            }
            $fp = strtoupper(implode(':', str_split(substr(hash('sha256', $pem), 0, 64), 2)));
            foreach ($s['ssl_trust'] as $ca) {
                if ($ca['sha256'] === $fp) {
                    return [200, ['data' => $ca + ['added' => false], 'message' => "Already trusted, as '{$ca['name']}'"]];
                }
            }
            $new = strtolower(trim((string) ($body['name'] ?? ''))) ?: 'company-ca-'.(count($s['ssl_trust']) + 1);
            if (isset($s['ssl_trust'][$new])) {
                throw new DemoHttpError(422, "'{$new}' is another CA already: another name, or remove it first");
            }
            $s['ssl_trust'][$new] = ['name' => $new, 'subject' => 'CN='.$new.',O=Example Corp', 'issuer' => 'CN='.$new.',O=Example Corp', 'expires' => '2036-12-15', 'sha256' => $fp, 'ca' => true, 'self_signed' => true];

            return [201, ['data' => $s['ssl_trust'][$new] + ['added' => true], 'message' => "Trusted: {$new}"]];
        }
        if ($method === 'DELETE' && $name !== '') {
            if (! isset($s['ssl_trust'][$name])) {
                throw new DemoHttpError(404, "No trusted CA named '{$name}'");
            }
            unset($s['ssl_trust'][$name]);

            return [200, ['data' => array_values($s['ssl_trust']), 'message' => "No longer trusted: {$name}"]];
        }
    }
    if ($r('/ssl/acme')) {
        $s['ssl_acme'] ??= demoAcme($profile);
        if ($method === 'PUT') {
            $server = trim((string) ($body['server'] ?? ''));
            if (! preg_match('#^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?(/[A-Za-z0-9._~%/-]*)?$#', $server)) {
                throw new DemoHttpError(422, "'server' is the https:// URL of the ACME directory, e.g. https://ca.internal:9000/acme/acme/directory");
            }
            if (! str_ends_with($server, '/directory')) {
                throw new DemoHttpError(422, "{$server} does not answer as an ACME server: it answers, but not with an ACME directory (no newAccount, newOrder): the URL ends in /directory");
            }
            $kid = trim((string) ($body['eab_kid'] ?? ''));
            $s['ssl_acme'] = ['ca' => 'custom', 'server' => $server, 'eab' => $kid !== '', 'eab_kid' => $kid !== '' ? $kid : null, 'set_at' => gmdate('Y-m-d\TH:i:s\Z'), 'reachable' => true, 'error' => null, 'certificates' => []];
        } elseif ($method === 'DELETE') {
            $s['ssl_acme'] = ['ca' => 'letsencrypt', 'server' => null, 'eab' => false, 'eab_kid' => null, 'set_at' => null, 'reachable' => null, 'error' => null, 'certificates' => []];
        }

        return [200, ['data' => $s['ssl_acme']]];
    }

    // The server's own domain, and the previews of a branch that live under it
    if ($r('/server/domain(/sync)?')) {
        $sub = (string) $p(1);
        if ($method === 'GET' && $sub === '') {
            return [200, ['data' => serverDomainView($s)]];
        }
        if ($method === 'POST' && $sub === '/sync') {
            if (($s['server_domain'] ?? '') === '') {
                throw new DemoHttpError(422, 'No server domain is set');
            }

            return [200, ['data' => serverDomainView($s), 'message' => 'Webhook endpoints written again']];
        }
        if ($method === 'PUT' && $sub === '') {
            $base = strtolower(rtrim(preg_replace('/^\*\./', '', trim((string) ($body['domain'] ?? ''))), '.'));
            if (! preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $base)) {
                throw new DemoHttpError(422, 'The domain is a wildcard record that points at the server: *.example.com, or *.cipi.example.com');
            }

            return [202, dispatchJob($state, $profile, 'server-domain-set', ['domain' => $base, 'ssl' => ($body['ssl'] ?? true) !== false])];
        }
        if ($method === 'DELETE' && $sub === '') {
            if (($s['server_domain'] ?? '') === '') {
                throw new DemoHttpError(422, 'No server domain is set');
            }
            if (previewRows($s) !== []) {
                throw new DemoHttpError(422, 'Previews live under '.$s['server_domain'].': '.implode(', ', array_column(previewRows($s), 'name')).'. Delete them first.');
            }

            return [202, dispatchJob($state, $profile, 'server-domain-remove', [])];
        }
    }
    if ($method === 'GET' && $r('/previews')) {
        return [200, ['data' => ['server_domain' => ($s['server_domain'] ?? '') ?: null, 'previews' => previewRows($s)]]];
    }
    if ($r('/previews/([a-z][a-z0-9]{2,31})(/keep)?')) {
        $name = $p(1);
        if (! isset($s['apps'][$name])) {
            throw new DemoHttpError(404, "Preview '{$name}' not found");
        }
        if (empty($s['apps'][$name]['info']['preview_of'])) {
            throw new DemoHttpError(422, "'{$name}' is not a preview: an app is deleted with DELETE /api/apps/{$name}");
        }
        if ($method === 'PUT' && $p(2) === '/keep') {
            $s['apps'][$name]['info']['preview_keep'] = (bool) ($body['keep'] ?? false);
            foreach (previewRows($s) as $row) {
                if ($row['name'] === $name) {
                    return [200, ['data' => $row]];
                }
            }
        }
        if ($method === 'DELETE' && $p(2) === null) {
            return [202, dispatchJob($state, $profile, 'preview-delete', ['app' => $name])];
        }
    }

    if ($method === 'GET' && $r('/run-commands')) {
        return [200, ['data' => [
            'commands' => ['composer', 'npm', 'npx', 'yarn', 'pnpm', 'php', 'node', 'git', 'ls', 'll', 'cat', 'head', 'tail', 'grep', 'find', 'du', 'df', 'mkdir', 'cp', 'mv', 'rm', 'touch', 'chmod', 'tar', 'zip', 'unzip', 'wc'],
            'notes' => [
                'Runs as the app user inside the app home, non-interactive, 10 minute timeout.',
                'Editors, pagers, shells and REPLs (nano, vim, less, bash, tinker) are refused.',
                'Shell metacharacters (; | & > < `) and ".." path traversal are refused.',
            ],
        ]]];
    }

    // Databases
    if ($method === 'GET' && $r('/dbs/engines')) {
        return [200, ['data' => enginesView($s)]];
    }
    // `cipi db uninstall <name> --plan --json`, then --switch or --remove as a job (API 1.62+ / Cipi 5.34.0+)
    if ($r('/dbs/engines/(mariadb|mysql|pgsql)/uninstall')) {
        $plan = engineUninstallPlan($s, (string) $p(1));
        if ($method === 'GET') {
            return [200, ['data' => $plan]];
        }
        if ($method === 'POST') {
            $action = (string) ($body['action'] ?? '');
            if (! in_array($action, ['remove', 'switch'], true)) {
                throw new DemoHttpError(422, "'action' is remove or switch");
            }
            if ($action === 'switch' && $plan['switch'] === null) {
                throw new DemoHttpError(422, 'PostgreSQL has nothing to be replaced with: remove it');
            }

            return [202, dispatchJob($state, $profile, 'db-uninstall', ['engine' => $plan['engine'], 'action' => $action, 'force' => ! empty($body['force']), 'no_dump' => ! empty($body['no_dump'])])];
        }
    }
    if ($method === 'POST' && $r('/dbs/engines/install')) {
        $engine = (string) ($body['engine'] ?? '');

        return [202, dispatchJob($state, $profile, 'db-install', ['engine' => $engine])];
    }
    if ($method === 'GET' && $r('/dbs')) {
        if (! enginesView($s)['local']) {
            // Installed without a database server (CIPI_DEMO_NO_DB): an API before 1.67 made it a 503.
            return $profile === 'staging' ? [503, ['error' => 'No database engines installed. Run: cipi db install mariadb']] : [200, ['data' => []]];
        }
        $engine = $query['engine'] ?? null;
        $dbs = array_values(array_filter($s['dbs'], fn ($d) => $engine === null || $d['engine'] === $engine));

        return [200, ['data' => array_map(fn (array $db) => demoDbRow($db, $s), $dbs)]];
    }

    // A dump sent from the browser in pieces (API 1.39+): its limits, its start, each chunk in order, its end.
    if ($method === 'GET' && $r('/dbs/uploads/limits')) {
        return [200, ['data' => ['max_size' => DEMO_UPLOAD_MAX, 'chunk_size' => DEMO_UPLOAD_CHUNK, 'extensions' => ['sql', 'sql.gz']]]];
    }
    if ($method === 'POST' && $r('/dbs/uploads')) {
        $filename = (string) ($body['filename'] ?? '');
        $size = (int) ($body['size'] ?? 0);
        if (! preg_match('/\.sql(\.gz)?$/i', $filename)) {
            throw new DemoHttpError(422, 'Only .sql and .sql.gz files can be restored.');
        }
        if ($size < 1 || $size > DEMO_UPLOAD_MAX) {
            throw new DemoHttpError(422, 'The dump is larger than this server accepts.');
        }
        $id = demoUuid();
        $s['uploads'][$id] = ['filename' => basename($filename), 'size' => $size, 'received' => 0, 'next' => 0];

        return [201, ['data' => ['upload_id' => $id, 'size' => $size, 'chunk_size' => DEMO_UPLOAD_CHUNK, 'chunks' => (int) ceil($size / DEMO_UPLOAD_CHUNK), 'max_size' => DEMO_UPLOAD_MAX]]];
    }
    if ($method === 'POST' && $r('/dbs/uploads/([0-9a-f-]{36})/chunks')) {
        $id = $p(1);
        if (! isset($s['uploads'][$id])) {
            throw new DemoHttpError(404, 'Upload not found');
        }
        $index = (int) ($_POST['index'] ?? -1);
        $upload = $s['uploads'][$id];
        if ($index !== $upload['next']) {
            throw new DemoHttpError(409, "Chunk {$index} is out of order: the next one is {$upload['next']}");
        }
        // The demo counts the bytes and keeps none of them.
        $upload['received'] = min($upload['size'], $upload['received'] + (int) ($_FILES['chunk']['size'] ?? 0));
        $upload['next']++;
        $s['uploads'][$id] = $upload;

        return [200, ['data' => ['upload_id' => $id, 'received' => $upload['received'], 'size' => $upload['size'], 'next' => $upload['next'], 'complete' => $upload['received'] >= $upload['size']]]];
    }
    if ($method === 'DELETE' && $r('/dbs/uploads/([0-9a-f-]{36})')) {
        unset($s['uploads'][$p(1)]);

        return [200, ['data' => ['deleted' => true]]];
    }

    // The dump of a finished backup, downloaded (API 1.64+): a link, then the file at it. On staging the panel's
    // token does not name dbs-download, as every token made before it.
    if ($method === 'GET' && $r('/dbs/dumps/limits')) {
        return [200, ['data' => ['allowed' => $profile !== 'staging', 'ability' => 'dbs-download', 'max_size' => 1073741824, 'link_minutes' => 5]]];
    }
    if ($method === 'POST' && $r('/dbs/([a-z0-9_]+)/dumps/([0-9a-f-]{36})/link')) {
        if ($profile === 'staging') {
            throw new DemoHttpError(403, 'This token cannot download database dumps. Full access does not cover it: the token has to name the ability dbs-download — cipi api token create --name=<name> --full-access --abilities=dbs-download');
        }
        $file = basename((string) (jobView($state, $p(2))['result']['file'] ?? ''));
        if ($file === '') {
            throw new DemoHttpError(404, 'Backup not found');
        }

        return [201, ['data' => ['url' => "http://demo.invalid/api/dbs/{$p(1)}/dumps/{$p(2)}?expires=".(time() + 300).'&token=1&signature=demo', 'filename' => $file, 'size' => strlen(demoDump($p(1))), 'expires_at' => gmdate('c', time() + 300)]]];
    }
    if ($method === 'GET' && $r('/dbs/([a-z0-9_]+)/dumps/([0-9a-f-]{36})')) {
        if (($query['signature'] ?? '') !== 'demo' || (int) ($query['expires'] ?? 0) < time()) {
            throw new DemoHttpError(403, 'This link is not valid any more. Ask for a new one.');
        }
        $dump = demoDump($p(1));
        header('Content-Type: application/gzip');
        header('Content-Length: '.strlen($dump));
        echo $dump;
        exit;
    }

    // A database shown as an app's (cipi db link): a label kept with the database, nothing written to the app.
    if ($r('/dbs/([a-z0-9_]+)/link') && in_array($method, ['POST', 'DELETE'], true)) {
        $engine = $body['engine'] ?? ($query['engine'] ?? null);
        foreach ($s['dbs'] as $i => $db) {
            if ($db['name'] !== $p(1) || ($engine !== null && $engine !== '' && $db['engine'] !== $engine)) {
                continue;
            }
            if ($method === 'DELETE') {
                unset($s['dbs'][$i]['app']);
            } else {
                $app = (string) ($body['app'] ?? '');
                if (! isset($s['apps'][$app])) {
                    throw new DemoHttpError(404, "App '{$app}' not found");
                }
                if (isset($s['apps'][$db['name']])) {
                    throw new DemoHttpError(422, "'{$db['name']}' is the database of the app of the same name: it cannot be linked to another");
                }
                $s['dbs'][$i]['app'] = $app;
            }

            return [200, ['data' => demoDbRow($s['dbs'][$i], $s)]];
        }
        throw new DemoHttpError(404, "Database '{$p(1)}' not found");
    }
    if ($method === 'POST' && $r('/dbs')) {
        $name = (string) ($body['name'] ?? '');
        if (! preg_match('/^[a-z][a-z0-9]{2,31}$/', $name)) {
            throw new DemoHttpError(422, 'Invalid database name');
        }
        foreach ($s['dbs'] as $db) {
            if ($db['name'] === $name) {
                throw new DemoHttpError(409, "Database '{$name}' already exists");
            }
        }

        $app = (string) ($body['app'] ?? '');
        if ($app !== '' && ! isset($s['apps'][$app])) {
            throw new DemoHttpError(404, "App '{$app}' not found");
        }

        return [202, dispatchJob($state, $profile, 'db-create', ['name' => $name, 'engine' => $body['engine'] ?? $s['engines']['default'], 'app' => $app !== '' ? $app : null])];
    }
    if ($method === 'POST' && $r('/dbs/([a-z0-9_]+)/(backup|restore|password)')) {
        $params = ['name' => $p(1), 'engine' => $body['engine'] ?? null];
        if ($p(2) === 'restore' && isset($body['upload_id'])) {
            $id = (string) $body['upload_id'];
            $upload = $s['uploads'][$id] ?? null;
            if ($upload === null) {
                throw new DemoHttpError(404, 'Upload not found');
            }
            if ($upload['received'] < $upload['size']) {
                throw new DemoHttpError(409, 'The upload is not complete yet.');
            }
            // The restore takes the upload with it: it is deleted when the job ends, whatever the outcome.
            unset($s['uploads'][$id]);
            $params['file'] = '/var/lib/cipi/uploads/'.$id.'/'.$upload['filename'];
            $params['uploaded'] = true;
        } elseif ($p(2) === 'restore') {
            $file = (string) ($body['file'] ?? '');
            if (! preg_match('#^[/\w.\-]+\.sql\.gz$#', $file)) {
                throw new DemoHttpError(422, 'Invalid backup file path. Must be a .sql.gz file with safe characters.');
            }
            $params['file'] = $file;
        }

        return [202, dispatchJob($state, $profile, 'db-'.$p(2), $params)];
    }

    // PHP
    if ($method === 'GET' && $r('/php')) {
        return [200, ['data' => $s['php']]];
    }
    if ($method === 'POST' && $r('/php/install')) {
        $version = (string) ($body['version'] ?? '');
        if (! in_array($version, $s['php']['installable'], true)) {
            throw new DemoHttpError(422, "PHP {$version} is not installable. Allowed: ".implode(', ', $s['php']['installable']));
        }

        return [202, dispatchJob($state, $profile, 'php-install', ['version' => $version])];
    }
    // The server's PHP settings: `cipi ini list --json`, set and unset as jobs (API 1.63+ / Cipi 5.35.0+)
    if ($method === 'GET' && $r('/php/ini')) {
        return [200, ['data' => demoIniView($s, null)]];
    }
    if ($method === 'GET' && $r('/php/ini/keys')) {
        return [200, ['data' => ['keys' => array_map(fn ($row) => array_intersect_key($row, array_flip(['key', 'type', 'description'])), demoIniView($s, null)['settings'])]]];
    }
    if ($method === 'PUT' && $r('/php/ini')) {
        return [202, dispatchJob($state, $profile, 'php-ini-set', ['settings' => demoIniSettings($body['settings'] ?? null)])];
    }
    if ($method === 'DELETE' && $r('/php/ini')) {
        return [202, dispatchJob($state, $profile, 'php-ini-unset', ['keys' => demoIniKeys($body['keys'] ?? $query['keys'] ?? null)])];
    }

    // The commands that give access to the server (API 1.65 / Cipi 6.1.0): on for fra1, off for nyc1; staging runs an older Cipi.
    // CIPI_DEMO_ACCESS=kept|off|on: the same for every server.
    $access = getenv('CIPI_DEMO_ACCESS') ?: ($s['access_commands'] ?? null);
    if ($access !== null && $method === 'GET' && $r('/access-commands')) {
        return [200, ['data' => ['supported' => true, 'enabled' => $access !== 'off', 'chosen' => $access !== 'kept', 'change' => 'sudo cipi api access-commands on|off']]];
    }
    if ($access === 'off' && (($method === 'POST' && $r('/(ssh/keys|zt/mesh|sync/trust|sync/push)')) || ($method === 'GET' && $r('/backups/key')) || ($method !== 'GET' && $r('/backups/destinations(/(?!test$)[a-z0-9-]+)?')))) {
        return [403, ['message' => 'This gives access to the server, and the panel may not do it here.', 'error' => 'This gives access to the server, and the panel may not do it here.', 'code' => 'access_commands_off', 'command' => 'sudo cipi …']];
    }

    // Node runtimes
    if ($method === 'GET' && $r('/node')) {
        return [200, ['data' => $s['node']]];
    }

    // SSH keys
    if ($method === 'GET' && $r('/ssh/keys')) {
        return [200, ['data' => $s['ssh_keys']]];
    }
    if ($method === 'POST' && $r('/ssh/keys')) {
        $key = trim((string) ($body['key'] ?? ''));
        if (! preg_match('/^(ssh-(?:ed25519|rsa)|ecdsa-sha2-nistp256)\s+([A-Za-z0-9+\/=]{20,})(?:\s+(.+))?$/', $key, $km)) {
            throw new DemoHttpError(422, 'Invalid public key');
        }
        $id = count($s['ssh_keys']) + 1;
        $s['ssh_keys'][] = [
            'id' => $id, 'type' => $km[1], 'comment' => $km[3] ?? 'key-'.$id,
            'fingerprint' => 'SHA256:'.substr(base64_encode(hash('sha256', $km[2], true)), 0, 43), 'current_session' => false,
        ];

        return [200, ['data' => ['output' => "SSH key #{$id} added for user cipi"]]];
    }
    if ($method === 'DELETE' && $r('/ssh/keys/(\d+)')) {
        $id = (int) $p(1);
        $keys = array_values(array_filter($s['ssh_keys'], fn ($k) => $k['id'] !== $id));
        if (count($keys) === count($s['ssh_keys'])) {
            throw new DemoHttpError(422, "No key #{$id}");
        }
        foreach ($keys as $i => &$k) {
            $k['id'] = $i + 1;
        }
        $s['ssh_keys'] = $keys;

        return [200, ['data' => ['output' => "SSH key #{$id} removed"]]];
    }

    // Services
    if ($method === 'GET' && $r('/services')) {
        return [200, ['data' => $s['services']]];
    }
    if ($method === 'POST' && $r('/services/([a-z0-9.-]+)/restart')) {
        return [202, dispatchJob($state, $profile, 'service-restart', ['service' => $p(1)])];
    }

    // Valkey per app (cipi/api 1.47, Cipi 5.17.0). No password is ever in an answer.
    if ($method === 'GET' && $r('/valkey')) {
        return [200, ['data' => valkeyView($s)]];
    }
    if ($method === 'POST' && $r('/valkey/isolate')) {
        $all = ! empty($body['all']);
        $app = (string) ($body['app'] ?? '');
        if (($app === '') === ! $all) {
            throw new DemoHttpError(422, 'Give either app (one app) or all: true (every app on the shared instance)');
        }
        if (! $all && (($s['valkey'][$app] ?? 'shared') === 'own' || ! isset($s['apps'][$app]))) {
            throw new DemoHttpError(isset($s['apps'][$app]) ? 422 : 404, isset($s['apps'][$app]) ? "'{$app}' has its own Valkey instance already" : "App '{$app}' not found");
        }

        return [202, dispatchJob($state, $profile, 'valkey-isolate', ['app' => $all ? null : $app, 'all' => $all])];
    }
    if ($method === 'POST' && $r('/valkey/share')) {
        $app = (string) ($body['app'] ?? '');
        if (($s['valkey'][$app] ?? null) !== 'own') {
            throw new DemoHttpError(422, "'{$app}' has no instance of its own to leave");
        }

        return [202, dispatchJob($state, $profile, 'valkey-share', ['app' => $app])];
    }
    if ($method === 'POST' && $r('/valkey/flush-shared')) {
        if (valkeyView($s)['shared'] !== []) {
            throw new DemoHttpError(409, 'The shared Valkey is still in use by: '.implode(' ', valkeyView($s)['shared']).' — give them their own instance first');
        }

        return [200, ['data' => valkeyView($s) + ['flushed' => true]]];
    }
    if ($method === 'POST' && $r('/valkey/([a-z][a-z0-9]{2,31})/restart')) {
        if (($s['valkey'][$p(1)] ?? null) !== 'own') {
            throw new DemoHttpError(422, "'{$p(1)}' has no Valkey instance of its own");
        }

        return [200, ['data' => valkeyView($s)]];
    }
    if ($method === 'POST' && $r('/frankenphp/upgrade')) {
        return [202, dispatchJob($state, $profile, 'frankenphp-upgrade', ['app' => $body['app'] ?? null])];
    }

    // The audit trail: the API's own and the server's ledger
    require_once __DIR__.'/audit.php';
    if (($answer = demoAuditRoute($method, $route, $query, $s, $profile)) !== null) {
        if ($answer[0] >= 400) {
            throw new DemoHttpError($answer[0], (string) ($answer[1]['error'] ?? 'Error'));
        }

        return $answer;
    }

    // AWS and Lambda for the apps of a server
    require_once __DIR__.'/aws.php';
    if (($answer = demoAwsRoute($method, $route, $body, $s, $state, $profile)) !== null) {
        if ($answer[0] >= 400) {
            throw new DemoHttpError($answer[0], (string) ($answer[1]['error'] ?? 'Error'));
        }

        return $answer;
    }

    // Notifications: channels, triggers, how they are written (not on the staging profile)
    require_once __DIR__.'/notifications.php';
    if (($answer = demoNotificationsRoute($method, $route, $body, $s, $profile)) !== null) {
        if ($answer[0] >= 400) {
            throw new DemoHttpError($answer[0], (string) ($answer[1]['error'] ?? 'Error'));
        }

        return $answer;
    }

    // SMTP
    if ($r('/smtp(/enable|/disable|/test)?')) {
        return smtpRoute($method, $p(1), $body, $s);
    }

    // Healthchecks (server-wide)
    if ($method === 'GET' && $r('/health')) {
        $checks = [];
        foreach ($s['apps'] as $name => $a) {
            $h = $a['health'] ?? [];
            if (! empty($h['enabled'])) {
                $checks[] = ['app' => $name, 'url' => $h['url'], 'expect' => $h['expect'], 'state' => $h['state'], 'failcount' => $h['failcount']];
            }
        }

        return [200, ['data' => $checks]];
    }

    // Search, packages, monitor, Zero Trust
    if ($method === 'GET' && $r('/search')) {
        return [200, ['data' => $s['search']]];
    }
    if ($method === 'GET' && $r('/packages')) {
        return [200, ['data' => $s['packages']]];
    }
    if (in_array($method, ['POST', 'DELETE'], true) && $r('/packages/([^/]+)')) {
        $id = rawurldecode($p(1));
        $entry = null;
        foreach ($s['packages'] as $pkg) {
            if ($pkg['id'] === $id) {
                $entry = $pkg;
            }
        }
        if ($entry === null) {
            throw new DemoHttpError(404, "'{$id}' is not in this server's package catalog (cipi package list)");
        }
        if ($method === 'POST' && $entry['installed']) {
            throw new DemoHttpError(409, "{$id} is already installed");
        }
        if ($method === 'DELETE' && ! $entry['installed'] && ! $entry['partial'] && empty($entry['outdated'])) {
            throw new DemoHttpError(409, "{$id} is not installed");
        }

        return [202, dispatchJob($state, $profile, $method === 'POST' ? 'package-install' : 'package-remove', ['package' => $id])];
    }
    if ($method === 'GET' && $r('/monitor')) {
        return [200, ['data' => $s['monitor']]];
    }
    if ($method === 'GET' && $r('/zt')) {
        return [200, ['data' => $s['zt']]];
    }
    // The mesh network of Zero Trust (Cipi 5.18): join, leave, locks, Tailscale SSH
    if ($r('/zt/mesh(/lock|/ssh)?')) {
        return ztMeshRoute($method, $p(1), $body, $s);
    }

    // Transfers between servers (`cipi sync`): key, check, trust, push
    if ($r('/sync/(key|check|trust|push)')) {
        return syncRoute($method, $p(1), $body, $s, $state, $profile);
    }

    // Backups: the status, the setup on the server, destinations — S3 buckets
    // and SFTP servers on a par — the encryption key and the retention (Cipi 5.19)
    if ($r('/backups(/_demo|/runs|/destinations|/destinations/test|/destinations/[a-z0-9_-]+(?:/key)?|/config|/key|/key/rotate|/prune|/profiles|/profiles/[a-z0-9-]+(?:/enable|/disable)?)?')) {
        return backupsRoute($method, $p(1), $body, $s, $state, $profile);
    }
    // How the server updates Cipi (Cipi 5.18): signature check and delay
    if ($r('/self-update/policy')) {
        return selfUpdateRoute($method, $body, $s);
    }

    // Disk usage (API 1.33+): `cipi disk --json` and `cipi disk db --json`
    if ($method === 'GET' && $r('/disk/dbs')) {
        return [200, ['data' => $s['disk_dbs'] ?? []]];
    }
    if ($method === 'GET' && $r('/disk')) {
        return [200, ['data' => $s['disk'] ?? []]];
    }

    // Firewall (API 1.44 / Cipi 5.14.0): UFW, fail2ban, CrowdSec
    if ($r('/firewall(/rules|/blocks|/attempts|/bans|/crowdsec/enable|/crowdsec/disable|/crowdsec/allowlist|/real-ip|/real-ip/refresh|/http2|/http3)?')) {
        return firewallRoute($method, $p(1), $body, $s, $state, $profile);
    }

    // IP whitelist
    if ($r('/ip-whitelist(/allow-all)?')) {
        return ipWhitelistRoute($method, $p(1), $body, $s);
    }

    // Metrics: the last minute, the history, uptime, events, the collector's settings
    if ($r('/metrics(/series|/uptime|/events|/settings|/heartbeat|/heartbeat/test)?')) {
        return metricsRoute($method, $p(1), $body, $query, $s);
    }

    throw new DemoHttpError(404, "No demo route for {$method} /api{$route}");
}

function appRoute(string $method, string $sub, string $name, array $body, array $query, string $rawBody, array &$s, array &$state, string $profile): array
{
    $a = &$s['apps'][$name];
    $info = &$a['info'];
    $isNode = ! empty($info['node']);
    $isCustom = ! empty($info['custom']);
    $isLaravel = ! $isNode && ! $isCustom;
    $job = function (string $type, array $params = []) use (&$state, $profile, $name): array {
        return [202, dispatchJob($state, $profile, $type, ['app' => $name] + $params)];
    };
    $laravelOnly = function () use ($isLaravel, $isNode) {
        if (! $isLaravel) {
            throw new DemoHttpError(422, $isNode ? 'Not available for Node apps' : 'Not available for custom apps');
        }
    };

    switch (true) {
        case $sub === '' && $method === 'GET':
            return [200, ['data' => publicApp($info, true)]];
        case $sub === '' && $method === 'PUT':
            $changes = array_intersect_key($body, array_flip(['php', 'branch', 'repository', 'domain', 'env', 'node', 'node_version', 'build', 'start', 'output', 'health_path', 'public']));
            if ($changes === []) {
                throw new DemoHttpError(422, 'Nothing to change');
            }
            if (isset($changes['env']) && ! preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', (string) $changes['env'])) {
                throw new DemoHttpError(422, 'env must be 1-32 lowercase letters, digits, - or _, starting with a letter or digit');
            }

            return $job('app-edit', ['changes' => $changes]);
        case $sub === '' && $method === 'DELETE':
            return $job('app-delete');
        case in_array($sub, ['/suspend', '/unsuspend'], true) && $method === 'POST':
            $want = $sub === '/suspend';
            if ((bool) $info['suspended'] === $want) {
                throw new DemoHttpError(409, $want ? "App '{$name}' is already suspended" : "App '{$name}' is not suspended");
            }

            return $job('app'.str_replace('/', '-', $sub));
        case $sub === '/fix-permissions' && $method === 'POST':
            return $job('app-fix-permissions');
        case $sub === '/webhook/recreate' && $method === 'POST':
            return $job('app-webhook-recreate', ['rotate' => (bool) ($body['rotate_secret'] ?? false)]);
        // The Git webhook of an app, of any type: who answers a push, whether it deploys, its secret
        case $sub === '/webhook' && $method === 'GET':
            return [200, ['data' => webhookView($s, $name)]];
        case $sub === '/webhook/auto' && $method === 'PUT':
            if (empty($info['repository'])) {
                throw new DemoHttpError(422, "'{$name}' has no webhook: no repository");
            }
            $info['webhook_auto'] = (bool) ($body['auto'] ?? true);

            return [200, ['data' => webhookView($s, $name), 'message' => $info['webhook_auto'] ? 'Automatic deploys on: a push deploys.' : 'Automatic deploys off: a push is ignored.']];
        case $sub === '/webhook/rotate' && $method === 'POST':
            if (empty($info['repository']) || ! empty($info['public_repository'])) {
                throw new DemoHttpError(422, "'{$name}' has no webhook");
            }
            $info['webhook_token'] = bin2hex(random_bytes(20));

            return [200, ['data' => webhookView($s, $name), 'registered' => true, 'message' => 'New secret saved and registered on the Git provider.']];
        // Previews of a branch: an app of its own under the server's domain
        case $sub === '/previews' && $method === 'GET':
            return [200, ['data' => ['server_domain' => ($s['server_domain'] ?? '') ?: null, 'previews' => previewRows($s, $name)]]];
        case $sub === '/previews' && $method === 'POST':
            $branch = trim((string) ($body['branch'] ?? ''));
            if (($s['server_domain'] ?? '') === '') {
                throw new DemoHttpError(422, 'Previews need the server\'s domain: a wildcard record that points here');
            }
            if ($isCustom && ! $isNode || empty($info['repository'])) {
                throw new DemoHttpError(422, "'{$name}' is a custom app: a preview is another release of a repository, and a custom app has none");
            }
            if (! preg_match('#^[A-Za-z0-9][A-Za-z0-9._/-]{0,190}$#', $branch) || $branch === ($info['branch'] ?? '')) {
                throw new DemoHttpError(422, $branch === ($info['branch'] ?? '') ? "'{$branch}' is the branch '{$name}' itself deploys: a preview is of another branch" : 'Invalid branch name');
            }
            foreach (previewRows($s, $name) as $row) {
                if ($row['branch'] === $branch) {
                    throw new DemoHttpError(422, "'{$name}' already has a preview of '{$branch}': {$row['name']}");
                }
            }

            return $job('preview-create', ['branch' => $branch, 'keep' => (bool) ($body['keep'] ?? false), 'db' => (string) ($body['db'] ?? 'empty')]);
        case $sub === '/run-commands' && $method === 'GET':
            $type = $isNode ? 'node' : (in_array($info['framework'] ?? null, ['symfony', 'wordpress'], true) ? $info['framework'] : ($isCustom ? 'custom' : 'laravel'));

            return [200, ['data' => ['app' => $name, 'type' => $type, 'commands' => ['composer', 'npm', 'php', 'node', 'wp', 'git', 'ls', 'du'], 'suggested' => match ($type) {
                'node' => ['npm ci', 'npm run build', 'npm ls --depth=0', 'node --version', 'du -sh .'],
                'symfony' => ['php bin/console about', 'php bin/console cache:clear', 'php bin/console doctrine:migrations:status', 'php bin/console messenger:stats', 'php bin/console debug:router', 'composer install --no-dev --no-interaction'],
                'wordpress' => ['wp core version', 'wp plugin list', 'wp theme list', 'wp cache flush', 'wp cron event list', 'wp option get siteurl'],
                'custom' => ['ls -al', 'du -sh .', 'git status', 'composer install --no-dev --no-interaction', 'php -v'],
                default => ['composer install --no-dev --no-interaction', 'composer dump-autoload --optimize', 'npm ci', 'npm run build', 'ls -al', 'du -sh .'],
            }]]];

        // Logs
        case $sub === '/logs' && $method === 'GET':
            return [200, ['data' => appLogs($name, $info, $query, $a['audit'] ?? [])]];

        // Basic auth
        case $sub === '/basicauth' && $method === 'GET':
            return [200, ['data' => $a['basic_auth']]];
        case $sub === '/basicauth/enable' && $method === 'POST':
            $user = (string) ($body['user'] ?? 'admin');
            $password = (string) ($body['password'] ?? '');
            $generated = $password === '' ? randomSecret(22) : null;
            $a['basic_auth'] = ['enabled' => true, 'users' => [$user]];
            $info['basic_auth'] = true;

            return [200, ['data' => array_filter(['app' => $name, 'enabled' => true, 'user' => $user, 'users' => [$user], 'password' => $generated])]];
        case $sub === '/basicauth/disable' && $method === 'POST':
            if (empty($a['basic_auth']['enabled'])) {
                throw new DemoHttpError(409, 'Basic auth is not enabled');
            }
            $a['basic_auth'] = ['enabled' => false, 'users' => []];
            $info['basic_auth'] = false;

            return [200, ['data' => ['app' => $name, 'enabled' => false]]];

        // .env
        case $sub === '/env' && $method === 'GET':
            $laravelOnly();

            return [200, ['data' => ['app' => $name, 'vars' => $a['env']]]];
        case $sub === '/env' && $method === 'PUT':
            $laravelOnly();
            foreach ((array) ($body['set'] ?? []) as $k => $v) {
                if (! preg_match('/^[A-Z][A-Z0-9_]*$/', (string) $k)) {
                    throw new DemoHttpError(422, "Invalid key: {$k}");
                }
                $a['env'][$k] = (string) $v;
            }
            foreach ((array) ($body['unset'] ?? []) as $k) {
                unset($a['env'][$k]);
            }
            unset($a['env_raw']); // the file is the list again

            return [200, ['data' => ['app' => $name, 'vars' => $a['env']]]];

        // The .env as text (API 1.49.1 / Cipi 5.19.2): kept as written.
        case $sub === '/env/raw' && $method === 'GET':
            $laravelOnly();
            require_once dirname(__DIR__, 3).'/src/Support/EnvText.php';
            $rows = [];
            foreach ($a['env'] as $k => $v) {
                $rows[] = ['key' => (string) $k, 'value' => (string) $v];
            }

            return [200, ['data' => ['app' => $name, 'text' => $a['env_raw'] ?? \CipiGui\Support\EnvText::dump($rows)."\n"]]];
        case $sub === '/env/raw' && $method === 'PUT':
            $laravelOnly();
            require_once dirname(__DIR__, 3).'/src/Support/EnvText.php';
            $text = $body['text'] ?? null;
            if (! is_string($text) || $text === '') {
                throw new DemoHttpError(422, 'text is required: the whole .env, as a string');
            }
            if (strlen($text) > 65536) {
                throw new DemoHttpError(422, 'The text is too long (64 KB at most)');
            }
            $a['env_raw'] = $text;
            $a['env'] = \CipiGui\Support\EnvText::parse($text)['vars'];

            return [200, ['data' => ['app' => $name, 'text' => $text]]];

        // auth.json
        case $sub === '/auth' && $method === 'GET':
            if (($a['auth'] ?? null) === null) {
                throw new DemoHttpError(404, "auth.json not found for '{$name}'");
            }

            return [200, ['data' => ['app' => $name, 'content' => $a['auth']]]];
        case $sub === '/auth' && $method === 'POST':
            if (($a['auth'] ?? null) !== null && empty($body['force'])) {
                throw new DemoHttpError(409, 'auth.json already exists');
            }
            $a['auth'] = ['http-basic' => (object) []];

            return [201, ['data' => ['app' => $name, 'content' => $a['auth']]]];
        case $sub === '/auth' && $method === 'PUT':
            $decoded = json_decode($rawBody, true);
            if (! is_array($decoded)) {
                throw new DemoHttpError(422, 'Body must be a JSON object');
            }
            $a['auth'] = $decoded;

            return [200, ['data' => ['app' => $name, 'content' => $a['auth']]]];
        case $sub === '/auth' && $method === 'DELETE':
            $a['auth'] = null;

            return [200, ['data' => ['app' => $name, 'deleted' => true]]];

        // Artisan + run
        case $sub === '/artisan' && $method === 'POST':
            $laravelOnly();
            $command = trim((string) ($body['command'] ?? ''));
            if ($command === '' || preg_match('/^(tinker|serve|pail)\b/', $command)) {
                throw new DemoHttpError(422, 'Interactive or long-running Artisan commands are not allowed');
            }

            return $job('app-artisan', ['command' => $command]);
        case $sub === '/run' && $method === 'POST':
            $command = trim((string) ($body['command'] ?? ''));
            if ($command === '' || preg_match('/[;&|`<>]|\.\./', $command)) {
                throw new DemoHttpError(422, 'Command refused: shell metacharacters and path traversal are not allowed');
            }
            if (preg_match('/^(nano|vim?|less|more|bash|sh|zsh|top|htop)\b/', $command)) {
                throw new DemoHttpError(422, 'Command refused: interactive programs are not allowed');
            }

            return $job('app-run', ['command' => $command]);

        // Deploy config
        case $sub === '/deploy-config' && $method === 'GET':
        case $sub === '/deploy-config' && $method === 'PUT':
            // A Node app has deploy options too: the releases kept, the snapshot, the two clocks.
            if ($isNode) {
                $nodeKeys = ['keep_releases' => 5, 'predeploy_snapshot' => false, 'build_timeout' => 1800, 'step_timeout' => 300];
                $a['deploy_config'] = array_intersect_key(($a['deploy_config'] ?? []) + $nodeKeys, $nodeKeys);
                if ($method === 'PUT') {
                    if (array_diff_key(array_filter($body, fn ($v) => $v !== null), $nodeKeys) !== []) {
                        return [422, ['error' => "'{$name}' is a Node app: its recipe has no artisan hooks."]];
                    }
                    $a['deploy_config'] = array_merge($a['deploy_config'], array_intersect_key($body, $nodeKeys));
                }

                return [200, ['data' => ['app' => $name, 'runtime' => 'node'] + $a['deploy_config']]];
            }
            $laravelOnly();
            $a['deploy_config'] += ['build_timeout' => 1800, 'step_timeout' => 300];
            if ($method === 'PUT') {
                $a['deploy_config'] = array_merge($a['deploy_config'], array_intersect_key($body, $a['deploy_config']));
            }

            return [200, ['data' => $a['deploy_config'] + ['app' => $name]]];

        // Aliases
        case $sub === '/aliases' && $method === 'GET':
            return [200, ['data' => array_values($info['aliases'])]];
        case (bool) preg_match('#^/aliases/([^/]+)$#', $sub, $am) && $method === 'POST':
            if (in_array($am[1], $info['aliases'], true)) {
                throw new DemoHttpError(409, "Alias '{$am[1]}' already exists");
            }

            return $job('alias-create', ['alias' => $am[1]]);
        case (bool) preg_match('#^/aliases/([^/]+)$#', $sub, $am) && $method === 'DELETE':
            return $job('alias-delete', ['alias' => $am[1]]);

        // WWW
        case $sub === '/www' && $method === 'GET':
            return [200, ['data' => wwwStatus($name, $info)]];
        case in_array($sub, ['/www/add', '/www/force-to-root', '/www/force-from-root', '/www/clear'], true) && $method === 'POST':
            return $job('www-'.substr($sub, 5));

        // Redirects
        case $sub === '/redirects' && $method === 'GET':
            return [200, ['data' => redirectsView($name, $info)]];
        case $sub === '/redirect' && $method === 'PUT':
            $to = (string) ($body['to'] ?? '');
            if (! preg_match('#^https?://#', $to)) {
                throw new DemoHttpError(422, 'to must be an absolute http(s) URL');
            }
            if (str_contains($to, '//'.$info['domain'])) {
                throw new DemoHttpError(422, "Refused: {$to} is served by this app (redirect loop)");
            }
            $info['redirect'] = ['enabled' => true, 'to' => $to, 'code' => (int) ($body['code'] ?? 301), 'keep_path' => (bool) ($body['keep_path'] ?? true)];

            return [200, ['data' => redirectsView($name, $info)]];
        case in_array($sub, ['/redirect/enable', '/redirect/disable'], true) && $method === 'POST':
            if ($info['redirect'] === null) {
                throw new DemoHttpError(422, 'No saved redirect — set one first');
            }
            $info['redirect']['enabled'] = $sub === '/redirect/enable';

            return [200, ['data' => redirectsView($name, $info)]];
        case $sub === '/redirect' && $method === 'DELETE':
            $info['redirect'] = null;

            return [200, ['data' => redirectsView($name, $info)]];
        case $sub === '/redirects' && $method === 'POST':
            $from = (string) ($body['from'] ?? '');
            if (! str_starts_with($from, '/')) {
                throw new DemoHttpError(422, 'from must start with /');
            }
            $rule = ['from' => $from, 'to' => (string) ($body['to'] ?? ''), 'code' => (int) ($body['code'] ?? 301), 'keep_path' => (bool) ($body['keep_path'] ?? true)];
            $info['redirects'] = array_values(array_filter($info['redirects'], fn ($x) => $x['from'] !== $from));
            $info['redirects'][] = $rule;

            return [200, ['data' => redirectsView($name, $info)]];
        case $sub === '/redirects' && $method === 'DELETE':
            $from = (string) ($body['from'] ?? '');
            $info['redirects'] = array_values(array_filter($info['redirects'], fn ($x) => $x['from'] !== $from));

            return [200, ['data' => redirectsView($name, $info)]];

        // Proxies
        case $sub === '/proxies' && $method === 'GET':
            return [200, ['data' => ['app' => $name, 'proxies' => $info['proxies']]]];
        case $sub === '/proxies' && $method === 'POST':
            $upstream = (string) ($body['upstream'] ?? '');
            if (preg_match('#127\.0\.0\.1:(22|80|443|3306|5432|6379|7700)\b#', $upstream, $pm)) {
                throw new DemoHttpError(422, "Refused: port {$pm[1]} is used by Cipi (loopback guard)");
            }
            $prefix = (string) ($body['prefix'] ?? '');
            $info['proxies'] = array_values(array_filter($info['proxies'], fn ($x) => $x['prefix'] !== $prefix));
            $info['proxies'][] = [
                'prefix' => $prefix, 'upstream' => $upstream,
                'strip_prefix' => (bool) ($body['strip_prefix'] ?? false), 'preserve_host' => (bool) ($body['preserve_host'] ?? false),
                'timeout' => (int) ($body['timeout'] ?? 60), 'buffering' => (bool) ($body['buffering'] ?? true),
            ];

            return [200, ['data' => ['app' => $name, 'proxies' => $info['proxies']]]];
        case $sub === '/proxies' && $method === 'DELETE':
            $prefix = (string) ($body['prefix'] ?? '');
            $info['proxies'] = array_values(array_filter($info['proxies'], fn ($x) => $x['prefix'] !== $prefix));

            return [200, ['data' => ['app' => $name, 'proxies' => $info['proxies']]]];

        // The nginx page cache of an app (cipi/api 1.47, Cipi 5.17.0).
        case $sub === '/cache' && $method === 'GET':
            return [200, ['data' => pageCacheView($name, $info, $s)]];
        case $sub === '/cache' && $method === 'PUT':
            if ($isNode) {
                throw new DemoHttpError(422, "'{$name}' is a Node app: its pages come from its own server, and the page cache is written for PHP apps");
            }
            $cache = ($info['page_cache'] ?? []) + ['enabled' => false, 'ttl' => '10m', 'size' => '256m', 'clear_on_deploy' => true, 'files' => 0, 'storage' => 'disk'];
            if (! empty($body['enabled'])) {
                if (isset($body['storage']) && $body['storage'] !== '') {
                    if (! in_array($body['storage'], ['disk', 'memory'], true)) {
                        throw new DemoHttpError(422, 'storage: disk or memory');
                    }
                    if ($body['storage'] === 'memory' && demoMemoryCommitted($s, $name, 'page') + demoTmpfsMb((string) ($body['size'] ?? $cache['size'])) > DEMO_RAM_MB / 4) {
                        throw new DemoHttpError(422, 'In memory, the caches of this server would take more than the 25% ('.(DEMO_RAM_MB / 4).' MB) of its '.DEMO_RAM_MB.' MB of RAM Cipi lets them have. Give it less or keep it on disk');
                    }
                    if ($body['storage'] !== $cache['storage']) {
                        // A new place: what was cached stays behind.
                        $cache['files'] = 0;
                        $cache['since'] = time();
                    }
                    $cache['storage'] = (string) $body['storage'];
                }
                foreach (['ttl' => '/^[1-9][0-9]{0,6}(s|m|h|d)$/', 'size' => '/^[1-9][0-9]{0,5}(m|g)$/'] as $key => $pattern) {
                    if (isset($body[$key]) && $body[$key] !== '') {
                        if (preg_match($pattern, (string) $body[$key]) !== 1) {
                            throw new DemoHttpError(422, "{$key}: not a value the page cache takes");
                        }
                        $cache[$key] = (string) $body[$key];
                    }
                }
                if (array_key_exists('clear_on_deploy', $body) && $body['clear_on_deploy'] !== null) {
                    $cache['clear_on_deploy'] = (bool) $body['clear_on_deploy'];
                }
                if (is_array($body['exclude'] ?? null)) {
                    $cache['exclude'] = pageCacheExclude($body['exclude']);
                }
                if (! $cache['enabled']) {
                    // Just turned on: nothing is kept yet.
                    $cache['files'] = 0;
                    $cache['since'] = time();
                }
                $cache['enabled'] = true;
            } else {
                if (array_filter(array_intersect_key($body, array_flip(['ttl', 'size', 'storage', 'clear_on_deploy', 'exclude'])), fn ($v) => $v !== null && $v !== '') !== []) {
                    throw new DemoHttpError(422, 'ttl, size, storage, clear_on_deploy and exclude apply when enabled is true (the list alone: PUT /apps/{name}/cache/exclude)');
                }
                $cache['enabled'] = false;
                $cache['files'] = 0;
            }
            $info['page_cache'] = $cache;

            return [200, ['data' => pageCacheView($name, $info, $s)]];
        // The app's own paths that are never cached: the whole list, cache on or off.
        case $sub === '/cache/exclude' && $method === 'PUT':
            if ($isNode) {
                throw new DemoHttpError(422, "'{$name}' is a Node app: its pages come from its own server, and the page cache is written for PHP apps");
            }
            if (! is_array($body['exclude'] ?? null)) {
                throw new DemoHttpError(422, 'The exclude field must be present.');
            }
            $info['page_cache'] = ['exclude' => pageCacheExclude($body['exclude'])] + ($info['page_cache'] ?? []);

            return [200, ['data' => pageCacheView($name, $info, $s)]];
        // The cookies of its own that keep a request out of the cache: the whole list, cache on or off (API 1.63+ / Cipi 5.35.0+).
        case $sub === '/cache/cookies' && $method === 'PUT':
            if ($isNode) {
                throw new DemoHttpError(422, "'{$name}' is a Node app: its pages come from its own server, and the page cache is written for PHP apps");
            }
            if (! is_array($body['cookies'] ?? null)) {
                throw new DemoHttpError(422, 'The cookies field must be present.');
            }
            $info['page_cache'] = ['cookies' => pageCacheCookies($body['cookies'])] + ($info['page_cache'] ?? []);

            return [200, ['data' => pageCacheView($name, $info, $s)]];
        // The app's PHP settings: `cipi ini list --app=<app> --json`, set and unset as jobs (API 1.63+ / Cipi 5.35.0+).
        case $sub === '/ini' && $method === 'GET':
            if ($isNode) {
                throw new DemoHttpError(422, "'{$name}' is a Node app: it has no PHP settings");
            }

            return [200, ['data' => demoIniView($s, $name)]];
        case $sub === '/ini' && $method === 'PUT':
            if ($isNode) {
                throw new DemoHttpError(422, "'{$name}' is a Node app: it has no PHP settings");
            }

            return $job('app-ini-set', ['settings' => demoIniSettings($body['settings'] ?? null)]);
        case $sub === '/ini' && $method === 'DELETE':
            return $job('app-ini-unset', ['keys' => demoIniKeys($body['keys'] ?? $query['keys'] ?? null)]);
        case $sub === '/cache/clear' && $method === 'POST':
            $cleared = (int) (pageCacheView($name, $info, $s)['files'] ?? 0);
            if (isset($info['page_cache'])) {
                $info['page_cache']['files'] = 0;
                $info['page_cache']['since'] = time();
            }

            return [200, ['data' => pageCacheView($name, $info, $s) + ['cleared' => $cleared]]];
        case $sub === '/cache/purge' && $method === 'POST':
            $paths = is_array($body['paths'] ?? null) ? array_values($body['paths']) : [];
            if ($paths === [] || count($paths) > 500) {
                throw new DemoHttpError(422, 'paths: from 1 to 500 pages');
            }
            foreach ($paths as $p) {
                if (! is_string($p) || ! preg_match('#^(https?://[A-Za-z0-9.-]{1,253}(:[0-9]{1,5})?)?/[A-Za-z0-9._~%:@!,;=+/-]{0,2047}\*?$#', $p)) {
                    throw new DemoHttpError(422, 'paths: a page is a path (/blog/post/), a prefix (/blog/*) or a URL on a domain of the app');
                }
            }
            $view = pageCacheView($name, $info, $s);
            $on = (bool) ($view['enabled'] ?? false);
            // About two files a page (http and https, a ?utm variant), never more than there are.
            $purged = $on ? min((int) ($view['files'] ?? 0), 2 * count($paths)) : 0;
            if ($on && isset($info['page_cache'])) {
                $info['page_cache']['files'] = max(0, (int) ($view['files'] ?? 0) - $purged);
            }

            return [200, ['data' => ['app' => $name, 'enabled' => $on, 'purged' => $purged, 'targets' => $paths]]];

        // The WordPress object cache of an app (cipi/api 1.50, Cipi 5.20.0). The demo's
        // custom apps run WordPress; its drop-in is there once the cache has been on a while.
        case $sub === '/cache/object' && $method === 'GET':
            return [200, ['data' => objectCacheView($s, $name, $info)]];
        case $sub === '/cache/object' && $method === 'PUT':
            if (empty($info['custom']) || $isNode) {
                throw new DemoHttpError(422, $isNode ? "'{$name}' is a Node app — the object cache is for WordPress" : "'{$name}' is a Laravel app: its cache, sessions and queues are on Valkey through its .env already — its own instance: sudo cipi valkey isolate {$name}");
            }
            $oc = ($info['object_cache'] ?? []) + ['enabled' => false, 'memory' => '64mb', 'since' => time()];
            if (! empty($body['enabled'])) {
                $memory = isset($body['memory']) && $body['memory'] !== '' ? strtolower((string) $body['memory']) : $oc['memory'];
                if (preg_match('/^([1-9][0-9]{0,4})(mb|gb)$/', $memory, $mm) !== 1 || ((int) $mm[1] * ($mm[2] === 'gb' ? 1024 : 1)) < 16 || ((int) $mm[1] * ($mm[2] === 'gb' ? 1024 : 1)) > 8192) {
                    throw new DemoHttpError(422, 'Invalid --memory — megabytes or gigabytes, 16mb to 8gb (64mb, 256mb, 1gb)');
                }
                if (demoMemoryCommitted($s, $name, 'object') + (int) $mm[1] * ($mm[2] === 'gb' ? 1024 : 1) > DEMO_RAM_MB / 4) {
                    throw new DemoHttpError(422, 'In memory, the caches of this server would take more than the 25% ('.(DEMO_RAM_MB / 4).' MB) of its '.DEMO_RAM_MB.' MB of RAM Cipi lets them have. Give it less or keep it on disk');
                }
                if (! $oc['enabled']) {
                    $oc['since'] = time();
                }
                $oc['enabled'] = true;
                $oc['memory'] = $memory;
            } else {
                if (isset($body['memory']) && $body['memory'] !== '') {
                    throw new DemoHttpError(422, 'memory applies when enabled is true');
                }
                $oc['enabled'] = false;
            }
            $info['object_cache'] = $oc;

            return [200, ['data' => objectCacheView($s, $name, $info)]];
        case $sub === '/cache/object/flush' && $method === 'POST':
            $view = objectCacheView($s, $name, $info);
            if (! empty($info['object_cache']['enabled'])) {
                $info['object_cache']['since'] = time();
            }

            return [200, ['data' => objectCacheView($s, $name, $info) + ['flushed' => (int) ($view['keys'] ?? 0)]]];

        // The PHP of an Octane app (cipi/api 1.47, Cipi 5.17.0).
        case $sub === '/octane' && $method === 'GET':
            if (empty($info['octane'])) {
                throw new DemoHttpError(422, "App '{$name}' does not run on Octane");
            }

            return [200, ['data' => octaneView($name, $info)]];
        case $sub === '/octane/php' && $method === 'PUT':
            if (empty($info['octane'])) {
                throw new DemoHttpError(422, "App '{$name}' does not run on Octane");
            }
            if (preg_match('/^[0-9]\.[0-9]$/', (string) ($body['php'] ?? '')) !== 1) {
                throw new DemoHttpError(422, 'The php field format is invalid.');
            }

            return $job('octane-php', ['php' => (string) $body['php']]);
        case $sub === '/octane/restart' && $method === 'POST':
            if (empty($info['octane'])) {
                throw new DemoHttpError(422, "App '{$name}' does not run on Octane");
            }

            return $job('octane-restart');

        // An app's own nginx directives (cipi/api 1.44). The real server tests them with
        // nginx -t and takes a subset of the language from the API; here a few words stand in.
        case $sub === '/nginx' && $method === 'GET':
            return [200, ['data' => nginxView($name, $info)]];
        case $sub === '/nginx' && $method === 'PUT':
            $config = str_replace(["\r\n", "\r"], "\n", (string) ($body['config'] ?? ''));
            $reasons = [];
            foreach (explode("\n", $config) as $i => $line) {
                if (preg_match('/^\s*(access_log\s+\/|error_log|include|listen|server_name|\w+_pass)\b/', $line, $m)) {
                    $reasons[] = 'line '.($i + 1).': `'.trim(preg_replace('/\s.*$/', '', trim($m[1]))).'` is not allowed from the API';
                } elseif (preg_match('/^\s*boom\b/', $line)) {
                    $reasons[] = 'line '.($i + 1).': unknown directive "boom"';
                }
            }
            if ($reasons !== []) {
                $first = str_contains($reasons[0], 'unknown directive') ? 'nginx refused the directives — nothing changed' : 'Not accepted from the API — the whole nginx language is for \'cipi nginx edit '.$name.'\' at the server';

                return [422, ['error' => $first, 'reasons' => array_merge([$first], $reasons)]];
            }
            $info['nginx'] = trim($config) === '' ? '' : rtrim($config, "\n")."\n";

            return [200, ['data' => nginxView($name, $info)]];
        case $sub === '/nginx' && $method === 'DELETE':
            $info['nginx'] = '';

            return [200, ['data' => nginxView($name, $info)]];

        // Node
        case $sub === '/node' && $method === 'GET':
            return [200, ['data' => array_filter([
                'app' => $name, 'node' => $isNode, 'mode' => $info['node_mode'], 'framework' => $info['framework'],
                'version' => $info['node_version'], 'build' => $info['build'], 'start' => $info['start'],
                'health_path' => $info['health_path'], 'output' => $info['output'],
            ], fn ($v) => $v !== null)]];
        case $sub === '/node/restart' && $method === 'POST':
            if (($info['node_mode'] ?? null) !== 'ssr') {
                throw new DemoHttpError(409, 'Only SSR Node apps run a process to restart');
            }

            return $job('node-restart');

        // Deploy
        case in_array($sub, ['/deploy', '/deploy/rollback', '/deploy/unlock'], true) && $method === 'POST':
            // `cipi deploy <app> -v|-vv|-vvv` (API 1.62+ / Cipi 5.34.0+): 0 to 3, nothing else
            $verbose = $body['verbose'] ?? 0;
            if (! is_int($verbose) || $verbose < 0 || $verbose > 3) {
                throw new DemoHttpError(422, "'verbose' is 0, 1, 2 or 3");
            }

            return $job(str_replace('/', '-', 'app'.$sub), ['verbose' => $verbose]);
        // `cipi app deploy-key <app> --json`, and a new key (API 1.62+ / Cipi 5.34.0+)
        case $sub === '/deploy-key' && $method === 'GET':
            return [200, ['data' => deployKeyView($s, $name)]];
        case $sub === '/deploy-key/regenerate' && $method === 'POST':
            $key = deployKeyView($s, $name);
            $manual = ! empty($body['manual']);
            // The demo's token cannot manage the deploy keys of one repository: the way on is `manual`.
            if (! $manual && $key['needed'] && $name === 'docs') {
                return [422, ['error' => "GitHub did not take the new key: GitHub deploy key failed (HTTP 404): 'example-org/docs' is not visible to the saved token — a fine-grained token must list the repository under 'Repository access' with 'Administration: Read and write'", 'forge_refused' => true, 'hint' => 'manual']];
            }
            $previous = $key['fingerprint'];
            $info['deploy_key_seed'] = bin2hex(random_bytes(8));
            $info['deploy_key_manual'] = $manual;
            $key = deployKeyView($s, $name);

            return [200, ['data' => $key + ['regenerated' => true, 'manual' => $manual, 'forge_error' => null, 'previous_fingerprint' => $previous,
                'previous_removed' => $key['registered'], 'repository_access' => $key['registered'] ? 'ok' : null, 'repository_error' => null]]];
        case $sub === '/deploy/audit' && $method === 'GET':
            $days = max(1, min(3650, (int) ($query['days'] ?? 90)));
            $since = time() - $days * 86400;
            $records = array_values(array_filter($a['audit'] ?? [], fn ($x) => strtotime($x['ts']) >= $since));

            return [200, ['data' => ['app' => $name, 'records' => $records]]];
        // `cipi deploy <app> --status --json` (API 1.37+ / Cipi 5.8.4+)
        case $sub === '/deploy/status' && $method === 'GET':
            return [200, ['data' => deployStatusView($state, $profile, $name, $a, max(0, min(500, (int) ($query['tail'] ?? 0))))]];

        // cipi.yml (API 1.35+): `cipi yml plan --json`, apply, auto on/off; `env` since 1.36
        case $sub === '/yml' && $method === 'GET':
            return [200, ['data' => ymlView($name, $a['yml'] ?? null, (string) ($info['env'] ?? 'production'))]];
        case $sub === '/yml/apply' && $method === 'POST':
            return $job('app-yml-apply');
        case in_array($sub, ['/yml/auto/enable', '/yml/auto/disable'], true) && $method === 'POST':
            $on = $sub === '/yml/auto/enable';
            if (isset($a['yml'])) {
                $a['yml']['auto'] = $on;
            } elseif ($on) {
                $a['yml'] = ['file' => null, 'auto' => true];
            }

            return [200, ['data' => ['app' => $name, 'auto' => $on, 'sudoers' => $on, 'file' => $a['yml']['file'] ?? null]]];

        // SSL
        case $sub === '/ssl' && $method === 'POST':
            // An app served with a certificate of its own keeps it unless that is what is asked.
            if (isset($a['custom_cert']) && ($body['replace_custom'] ?? false) !== true) {
                throw new DemoHttpError(409, "App '{$name}' is served with a certificate of your own. Send replace_custom: true to put Let's Encrypt's in its place, or remove yours first (DELETE /api/apps/{$name}/ssl/custom).");
            }

            return $job('ssl-install', ($body['replace_custom'] ?? false) === true ? ['replace_custom' => true] : []);
        // A certificate of the operator's own: `cipi ssl custom` — read, installed and removed at once, the key kept nowhere
        case $sub === '/ssl/custom' && $method === 'GET':
            return [200, ['data' => customCertView($name, $a['custom_cert'] ?? null)]];
        case $sub === '/ssl/custom' && $method === 'PUT':
            $certificate = (string) ($body['certificate'] ?? '');
            $key = (string) ($body['private_key'] ?? '');
            if (! str_contains($certificate, '-----BEGIN CERTIFICATE-----')) {
                throw new DemoHttpError(422, "'certificate' is not a PEM certificate (\"-----BEGIN CERTIFICATE-----\"). A .der, .p12 or .pfx is converted with openssl first");
            }
            if (! str_contains($key, 'PRIVATE KEY-----')) {
                throw new DemoHttpError(422, "'private_key' is not a PEM private key (\"-----BEGIN PRIVATE KEY-----\")");
            }
            $chain = substr_count($certificate.(string) ($body['chain'] ?? ''), '-----BEGIN CERTIFICATE-----');
            $a['custom_cert'] = [
                'names' => array_values(array_merge([$info['domain']], $info['aliases'] ?? [])),
                'issuer' => 'CN=Demo Certificate Authority,O=Demo',
                'from' => time(),
                'until' => time() + 90 * 86400,
                'chain' => $chain,
                'fingerprint' => strtoupper(implode(':', str_split(hash('sha256', $certificate), 2))),
            ];
            $info['force_https'] = true;

            return [200, [
                'data' => customCertView($name, $a['custom_cert']),
                'notes' => $chain < 2 ? ['The certificate came without its chain: some clients will not trust it'] : [],
                'message' => 'Certificate installed. Nothing renews it: install the next one the same way before it expires.',
            ]];
        case $sub === '/ssl/custom' && $method === 'DELETE':
            if (! isset($a['custom_cert'])) {
                throw new DemoHttpError(404, "App '{$name}' has no certificate of its own");
            }
            unset($a['custom_cert']);

            return [200, ['data' => customCertView($name, null), 'notes' => [], 'message' => 'Certificate removed']];
        case $sub === '/ssl/force' && $method === 'POST':
            return $job('ssl-force');

        // Health
        case $sub === '/health' && $method === 'GET':
            return [200, ['data' => $a['health']]];
        case $sub === '/health' && $method === 'PUT':
            $a['health'] = [
                'enabled' => true, 'url' => (string) ($body['url'] ?? 'https://'.$info['domain'].'/up'),
                'expect' => (int) ($body['expect'] ?? 200), 'state' => null, 'failcount' => 0,
            ];

            return [200, ['data' => $a['health']]];
        case $sub === '/health' && $method === 'DELETE':
            $a['health'] = ['enabled' => false, 'url' => null, 'expect' => null, 'state' => null, 'failcount' => 0];

            return [200, ['data' => $a['health']]];
        case $sub === '/health/check' && $method === 'POST':
            if (empty($a['health']['enabled'])) {
                throw new DemoHttpError(422, "No healthcheck configured for '{$name}'");
            }
            $failing = ($a['health']['state'] ?? null) === 'fail';
            $got = $failing ? '502' : (string) $a['health']['expect'];
            $a['health']['state'] = $failing ? 'fail' : 'ok';

            return [200, ['data' => ['app' => $name, 'url' => $a['health']['url'], 'expect' => $a['health']['expect'], 'got' => $got, 'ok' => ! $failing]]];

        // Search
        case in_array($sub, ['/search/enable', '/search/disable'], true) && $method === 'POST':
            $laravelOnly();
            if ($sub === '/search/enable') {
                if (empty($s['search']['installed'])) {
                    throw new DemoHttpError(422, 'Meilisearch is not installed on this server (cipi search install)');
                }
                $s['search']['apps'][$name] = ['prefix' => $name.'_', 'key' => 'scoped'];
                $a['env']['SCOUT_DRIVER'] = 'meilisearch';
            } else {
                unset($s['search']['apps'][$name]);
                $a['env']['SCOUT_DRIVER'] = 'database';
            }

            return [200, ['data' => ['app' => $name, 'enabled' => $sub === '/search/enable']]];
    }

    if ($method === 'GET' && $sub === '/status') {
        return [200, ['data' => demoAppStatus($name, $a, $s)]];
    }
    if ($method === 'GET' && $sub === '/sbom') {
        return [200, demoAppSbom($name, $a, (string) ($query['format'] ?? 'summary'), ! empty($query['dev']))];
    }
    if ($method === 'GET' && $sub === '/metrics') {
        return [200, ['data' => demoSeries($name, array_filter(explode(',', (string) ($query['metrics'] ?? ''))), (string) ($query['range'] ?? '24h'), $a)]];
    }
    if ($sub === '/disable-functions') {
        $a['disable_functions'] ??= [];
        if ($method === 'POST') {
            $names = array_values(array_filter(array_map('strval', (array) ($body['functions'] ?? [])), fn ($f) => preg_match('/^[a-z_][a-z0-9_]*$/', $f) === 1));
            if ($names === []) {
                throw new DemoHttpError(422, 'Name at least one PHP function to disable.');
            }

            return $job('app-disable-functions', ['functions' => $names]);
        }
        if ($method === 'GET') {
            return [200, ['data' => ['app' => $name, 'functions' => $a['disable_functions'], 'suggested' => ['exec', 'passthru', 'shell_exec', 'system', 'proc_open', 'popen']]]];
        }
    }

    throw new DemoHttpError(404, "No demo route for {$method} /api/apps/{$name}{$sub}");
}

function smtpRoute(string $method, string $action, array $body, array &$s): array
{
    if ($action === '' && $method === 'GET') {
        return [200, ['data' => $s['smtp']]];
    }
    if ($action === '' && $method === 'PUT') {
        foreach (['host', 'user', 'from', 'to'] as $required) {
            if (empty($body[$required])) {
                throw new DemoHttpError(422, "The {$required} field is required.");
            }
        }
        if (empty($s['smtp']['configured']) && empty($body['password'])) {
            throw new DemoHttpError(422, 'password is required when configuring SMTP for the first time');
        }
        $s['smtp'] = [
            'configured' => true, 'enabled' => (bool) ($body['enabled'] ?? true), 'host' => $body['host'],
            'port' => (string) ($body['port'] ?? 587), 'user' => $body['user'], 'from' => $body['from'],
            'to' => $body['to'], 'tls' => (bool) ($body['tls'] ?? true),
        ];

        return [200, ['data' => $s['smtp'], 'message' => 'SMTP saved'.(! empty($body['test']) ? ' — test email sent to '.$body['to'] : '')]];
    }
    if ($action === '' && $method === 'DELETE') {
        $s['smtp'] = ['configured' => false, 'enabled' => false, 'host' => null, 'port' => null, 'user' => null, 'from' => null, 'to' => null, 'tls' => null];

        return [200, ['data' => $s['smtp']]];
    }
    if ($method === 'POST' && empty($s['smtp']['configured'])) {
        throw new DemoHttpError(422, 'SMTP is not configured');
    }
    if ($action === '/enable' || $action === '/disable') {
        $s['smtp']['enabled'] = $action === '/enable';
    }

    return [200, ['data' => $s['smtp'], 'message' => $action === '/test' ? 'Test email sent to '.$s['smtp']['to'] : 'OK']];
}

// ── Firewall (API 1.44 / Cipi 5.14.0) ────────────────────────────────────

function demoFirewall(): array
{
    $rule = fn (string $action, string $port, string $proto, string $from, string $family, string $kind, bool $protected = false, string $managed = '', string $comment = '') => [
        'action' => $action, 'port' => $port, 'proto' => $proto, 'from' => $from, 'to' => 'any', 'direction' => 'in', 'interface' => '', 'app' => '',
        'comment' => $comment, 'family' => $family, 'log' => false, 'kind' => $kind, 'managed_by' => $managed, 'protected' => $protected,
        'removable' => in_array($kind, ['port', 'block'], true) && $managed === '' && ! $protected,
    ];

    return [
        'ufw' => ['installed' => true, 'active' => true, 'default_incoming' => 'deny', 'default_outgoing' => 'allow', 'rules' => [
            $rule('deny', 'any', 'any', '185.220.101.47', 'v4', 'block'),
            $rule('allow', '22', 'tcp', 'any', 'both', 'port', true),
            $rule('allow', '80', 'tcp', 'any', 'both', 'port', true),
            $rule('allow', '443', 'tcp', 'any', 'both', 'port', true),
            $rule('allow', '9100', 'tcp', '203.0.113.5', 'v4', 'port', false, 'metrics', 'cipi metrics'),
            $rule('allow', '5432', 'tcp', '10.10.0.0/16', 'v4', 'port'),
        ]],
        'protected_ports' => [22, 80, 443],
        'zero_trust' => ['lock_http' => false, 'lock_ssh' => false, 'by' => ['http' => [], 'ssh' => []]],
        'fail2ban' => ['installed' => true, 'running' => true, 'attempts' => 3, 'attempts_default' => 3, 'attempts_custom' => null, 'attempts_pending' => false,
            'findtime' => 3600, 'bantime' => 86400, 'jails' => [
                ['jail' => 'recidive', 'banned' => [], 'count' => 0, 'total' => 2, 'failed' => 0],
                ['jail' => 'sshd', 'banned' => ['193.32.162.38', '218.92.0.112'], 'count' => 2, 'total' => 41, 'failed' => 3],
            ]],
        'crowdsec' => ['installed' => false, 'running' => false, 'bouncer' => 'not installed', 'mode' => '', 'rescue' => 'stopped', 'rescue_port' => null,
            'allowlist' => [], 'decisions' => [], 'ram_available_mb' => 2810, 'ram_required_mb' => 512, 'enable_blockers' => []],
        'real_ip' => ['enabled' => false, 'provider' => null, 'header' => null, 'kept_by' => null, 'ranges' => 0,
            'refreshed_at' => null, 'nightly_refresh' => false, 'can_disable' => false, 'bans_active' => true],
        // HTTP/2 and HTTP/3: off, as a server is installed.
        'protocols' => [
            'nginx' => ['version' => '1.31.9', 'security' => 'patched', 'floor' => '1.31.9', 'autoupdate' => true],
            'http2' => ['enabled' => false, 'available' => true, 'reason' => null, 'elsewhere' => []],
            'http3' => ['enabled' => false, 'available' => true, 'reason' => null, 'elsewhere' => [], 'https_vhosts' => 0, 'vhosts' => 0, 'without' => [], 'udp' => 'closed', 'held_by' => []],
        ],
    ];
}

/**
 * HTTP/3 as the server keeps it: every app answers it while it is on, and
 * 443/udp is its own rule — open unless a Zero Trust lock holds 80/443, which
 * closes it with them. Run after demoFirewallZeroTrust(), which says who holds.
 */
function demoFirewallProtocols(array &$fw, array $s): void
{
    $fw['protocols'] ??= demoFirewall()['protocols'];
    $h3 = &$fw['protocols']['http3'];
    $held = array_values((array) ($fw['zero_trust']['by']['http'] ?? []));
    $apps = count(array_filter((array) ($s['apps'] ?? []), 'is_array'));
    $h3['https_vhosts'] = $apps;
    $h3['vhosts'] = $h3['enabled'] ? $apps : 0;
    $h3['held_by'] = $held;
    $h3['udp'] = $h3['enabled'] && $held === [] ? 'open' : 'closed';

    $rules = array_values(array_filter((array) ($fw['ufw']['rules'] ?? []), fn ($r) => ($r['managed_by'] ?? '') !== 'http3'));
    if ($h3['udp'] === 'open') {
        $at = count($rules);
        foreach ($rules as $i => $r) {
            if (($r['port'] ?? '') === '443' && ($r['proto'] ?? '') === 'tcp') {
                $at = $i + 1;
            }
        }
        array_splice($rules, $at, 0, [[
            'action' => 'allow', 'port' => '443', 'proto' => 'udp', 'from' => 'any', 'to' => 'any', 'direction' => 'in', 'interface' => '', 'app' => '',
            'comment' => 'cipi-http3', 'family' => 'both', 'log' => false, 'kind' => 'port', 'managed_by' => 'http3', 'protected' => true, 'removable' => false,
        ]]);
    }
    $fw['ufw']['rules'] = $rules;
}

/**
 * `POST|DELETE /zt/mesh`, `POST|DELETE /zt/mesh/lock`, `PUT /zt/mesh/ssh`: the
 * mesh network as the server would change it. The demo panel reaches its
 * servers on their public address, so closing 80/443 is refused the way the
 * CLI refuses it (fra1's API is on the tunnel: there it goes); SSH is closed
 * once somebody has signed in over the mesh — which, on a server that has
 * just joined, nobody has.
 */
function ztMeshRoute(string $method, string $action, array $body, array &$s): array
{
    $zt = &$s['zt'];
    if (! is_array($zt['details'] ?? null)) {
        throw new DemoHttpError(503, 'The mesh network from the panel needs Cipi 5.18.0+ — this server runs Cipi 5.15.2');
    }
    $mesh = is_array($zt['details']['mesh'] ?? null) ? $zt['details']['mesh'] : ['enabled' => false, 'provider' => null];
    $on = ! empty($mesh['enabled']);
    $labels = ['tailscale' => 'Tailscale', 'netbird' => 'NetBird'];
    $save = function (array $mesh, string $message) use (&$zt): array {
        if (! empty($mesh['enabled'])) {
            $label = $mesh['label'];
            $seen = $mesh['ssh']['seen'] ?? null;
            $via = $mesh['panel']['via'] ?? 'public';
            $mesh['panel'] = ['via' => $via, 'from' => '203.0.113.10', 'client' => null, 'blocked' => [
                'lock_ssh' => ! empty($mesh['ssh']['provider_ssh'])
                    ? "{$label} SSH answers on the mesh address and its sessions are not in sshd's log: lock from a session over the network, at the server's shell (cipi zt {$mesh['provider']} lock ssh)."
                    : ($seen === null ? "Nobody has signed in over SSH through {$label} yet. Do it once from a device of the network (ssh cipi@{$mesh['ip']}): that login is the proof that it works, and then the port can be closed." : null),
                'lock_http' => in_array($via, ['mesh', 'local', 'tunnel'], true) ? null
                    : "The panel reaches this server's API on its public address (from 203.0.113.10): with 80/443 closed it could not reach it any more, not even to unlock. Have the panel call the API over {$label} (the API's DNS record on {$mesh['ip']}) or through the Cloudflare tunnel, or lock at the server's shell (cipi zt {$mesh['provider']} lock http).",
                'disable' => $via === 'mesh' ? "The panel reaches this server over {$label}: leaving the network would cut it off. Do it at the server's shell (cipi zt {$mesh['provider']} disable)." : null,
            ]];
        }
        $zt['details']['mesh'] = $mesh;
        $zt['mesh'] = ! empty($mesh['enabled']) ? $mesh['provider'] : null;
        $zt['mesh_state'] = ! empty($mesh['enabled']) ? 'connected' : null;
        $zt['mesh_ip'] = ! empty($mesh['enabled']) ? $mesh['ip'] : null;

        return [200, ['data' => $zt, 'message' => $message]];
    };

    if ($action === '' && $method === 'POST') {
        $provider = (string) ($body['provider'] ?? '');
        if (! isset($labels[$provider])) {
            throw new DemoHttpError(422, "'provider' is tailscale or netbird");
        }
        if ($on) {
            throw new DemoHttpError(422, "This server is on {$mesh['label']} already: one mesh network at a time (cipi zt {$mesh['provider']} disable first)");
        }
        $key = (string) ($body['key'] ?? '');
        if ($key === '') {
            throw new DemoHttpError(422, "{$labels[$provider]} is not installed on this server: give a key to join with");
        }
        if (! preg_match('/^[A-Za-z0-9._~:?&=%+\/-]{8,512}$/', $key)) {
            throw new DemoHttpError(422, 'That does not look like a key (8 to 512 characters, no spaces, no quotes)');
        }
        $name = (string) ($body['hostname'] ?? '') ?: (string) ($s['status']['system']['hostname'] ?? 'server');
        $tags = array_values(array_filter((array) ($body['tags'] ?? [])));
        $tailscale = $provider === 'tailscale';
        $ip = $tailscale ? '100.90.14.22' : '100.76.3.41';

        return $save([
            'enabled' => true, 'provider' => $provider, 'label' => $labels[$provider], 'installed' => true, 'installed_by_cipi' => true,
            'running' => true, 'connected' => true, 'state' => $tailscale ? 'Running' : 'Connected', 'online' => true,
            'interface' => $tailscale ? 'tailscale0' : 'wt0', 'interface_up' => true, 'ip' => $ip, 'ip6' => null, 'name' => $name,
            'fqdn' => $tailscale ? $name.'.tail1234.ts.net' : $name.'.netbird.cloud', 'network' => $tailscale ? 'example.org' : null,
            'control_url' => ($body['control_url'] ?? '') ?: null, 'version' => $tailscale ? '1.80.2' : '0.36.5', 'tags' => $tailscale ? $tags : [],
            // An untagged Tailscale machine has a node key that expires: lock ssh will ask for that to be settled.
            'key_expiry' => $tailscale && $tags === [] ? gmdate('Y-m-d\TH:i:s\Z', time() + 180 * 86400) : null,
            'key_expires_in_days' => $tailscale && $tags === [] ? 180 : null,
            'peers' => ['total' => 4, 'online' => 3],
            'ssh' => ['provider_ssh' => $tailscale && ! empty($body['ssh']), 'ports' => [22], 'command' => 'ssh cipi@'.$ip, 'seen' => null],
            'lock' => ['ssh' => false, 'http' => false], 'direct' => ['port' => $tailscale ? 41641 : 51820, 'open' => ! empty($body['direct'])],
            'accept_dns' => ! empty($body['accept_dns']), 'accept_routes' => ! empty($body['accept_routes']),
            'firewall_active' => true, 'http01_apps' => [], 'enabled_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'warnings' => $tailscale && $tags === [] ? ['The node key expires in 180 days: disable key expiry for this machine, or join with a tagged key'] : [],
        ], "Installing {$labels[$provider]}...\n{$labels[$provider]}: {$name} is on the network as {$ip}\nNothing was closed: SSH and 80/443 answer as before.");
    }

    if (! $on) {
        throw new DemoHttpError(422, 'This server is on no mesh network');
    }
    $label = (string) $mesh['label'];
    $blocked = (array) ($mesh['panel']['blocked'] ?? []);

    if ($action === '' && $method === 'DELETE') {
        if (! empty($blocked['disable'])) {
            throw new DemoHttpError(422, (string) $blocked['disable']);
        }

        return $save(['enabled' => false, 'provider' => null, 'active' => null], "Reopening what the locks closed...\n{$label} removed: this server left the network.");
    }
    if ($action === '/lock') {
        $port = (string) ($body['port'] ?? '');
        if (! in_array($port, ['ssh', 'http'], true)) {
            throw new DemoHttpError(422, "'port' is ssh or http");
        }
        if ($method === 'POST') {
            if (! empty($blocked['lock_'.$port])) {
                throw new DemoHttpError(422, (string) $blocked['lock_'.$port]);
            }
            if ($port === 'ssh' && ! empty($mesh['key_expiry'])) {
                throw new DemoHttpError(422, 'The node key of this machine expires on '.substr((string) $mesh['key_expiry'], 0, 10).": that day the server leaves the network, and with port 22 closed the provider's console is the only way in. Disable key expiry for the machine, or join again with a tagged key.");
            }
            $mesh['lock'][$port] = true;

            return $save($mesh, $port === 'ssh' ? "SSH is closed to the world: port 22 answers on {$label} only." : "80/443 are closed to the world: they answer on {$label} only.");
        }
        if ($method === 'DELETE') {
            $mesh['lock'][$port] = false;

            return $save($mesh, $port === 'ssh' ? 'SSH is open to the world again.' : '80/443 are open to the world again.');
        }
    }
    if ($action === '/ssh' && $method === 'PUT') {
        if ($mesh['provider'] !== 'tailscale') {
            throw new DemoHttpError(422, "NetBird's own SSH server is not turned on by Cipi: SSH over NetBird is OpenSSH, with the server's keys");
        }
        $mesh['ssh']['provider_ssh'] = ! empty($body['enabled']);

        return $save($mesh, 'Tailscale SSH is '.($mesh['ssh']['provider_ssh'] ? 'on' : 'off').'.');
    }

    throw new DemoHttpError(405, 'Method not allowed');
}

/**
 * The firewall as Zero Trust leaves it: who holds a lock (`zero_trust.by`),
 * and the rules a lock replaces — the mesh interface let through, the SSH
 * port and 80/443 no longer open to everyone while a lock holds them.
 */
function demoFirewallZeroTrust(array &$fw, array $zt): void
{
    $d = is_array($zt['details'] ?? null) ? $zt['details'] : [];
    $cf = ! empty($d['enabled']) && is_array($d['lock'] ?? null) ? $d['lock'] : [];
    $mesh = is_array($d['mesh'] ?? null) && ! empty($d['mesh']['enabled']) ? $d['mesh'] : null;
    $by = ['http' => [], 'ssh' => []];
    foreach (['http', 'ssh'] as $port) {
        if (! empty($cf[$port])) {
            $by[$port][] = 'cloudflare';
        }
        if ($mesh !== null && ! empty($mesh['lock'][$port])) {
            $by[$port][] = (string) $mesh['provider'];
        }
    }
    $fw['zero_trust'] = ['lock_http' => $by['http'] !== [], 'lock_ssh' => $by['ssh'] !== [], 'by' => $by];

    $rule = fn (string $port, string $from, string $family, string $comment, string $interface = '') => [
        'action' => 'allow', 'port' => $port, 'proto' => $port === 'any' ? 'any' : 'tcp', 'from' => $from, 'to' => 'any', 'direction' => 'in', 'interface' => $interface, 'app' => '',
        'comment' => $comment, 'family' => $family, 'log' => false, 'kind' => $port === 'any' ? 'other' : 'port', 'managed_by' => $comment === '' ? '' : 'zero-trust',
        'protected' => $comment === '', 'removable' => false,
    ];
    // What the server is reached on, as the locks leave it — ahead of the other allows, after the blocks.
    $reach = [];
    if ($mesh !== null) {
        $reach[] = $rule('any', 'any', 'both', 'cipi-zt-mesh', (string) ($mesh['interface'] ?? ''));
    }
    if ($by['ssh'] === []) {
        $reach[] = $rule('22', 'any', 'both', '');
    }
    if ($by['http'] === []) {
        $reach[] = $rule('80', 'any', 'both', '');
        $reach[] = $rule('443', 'any', 'both', '');
    } elseif (in_array('cloudflare', $by['http'], true) && ($cf['http_mode'] ?? '') !== 'dark' && count($by['http']) === 1) {
        $reach[] = $rule('80,443', 'Cloudflare (22 ranges)', 'both', 'cipi-zt-cf');
    }
    $rules = (array) ($fw['ufw']['rules'] ?? []);
    $blocks = array_values(array_filter($rules, fn ($r) => ($r['kind'] ?? '') === 'block'));
    $others = array_values(array_filter($rules, fn ($r) => ($r['kind'] ?? '') !== 'block' && ($r['managed_by'] ?? '') !== 'zero-trust' && empty($r['protected'])));
    $fw['ufw']['rules'] = array_merge($blocks, $reach, $others);
}

/**
 * `GET /sync/key`, `POST /sync/check`, `POST|DELETE /sync/trust`, `POST /sync/push`:
 * the apps of one server sent to another (`cipi sync`). The demo servers reach
 * each other on the addresses of their fixtures; any other host does not answer.
 */
function syncRoute(string $method, string $action, array $body, array &$s, array &$state, string $profile): array
{
    $s['sync'] ??= ['trusted' => []];
    $hostRe = '/^[A-Za-z0-9]([A-Za-z0-9.:-]{0,252}[A-Za-z0-9])?$/';
    $target = function () use ($body, $hostRe): array {
        $host = trim((string) ($body['host'] ?? ''));
        $port = (int) ($body['port'] ?? 22);
        if (! preg_match($hostRe, $host)) {
            throw new DemoHttpError(422, 'host must be an IP address or a hostname');
        }
        if ($port < 1 || $port > 65535) {
            throw new DemoHttpError(422, 'port must be between 1 and 65535');
        }

        return [$host, $port];
    };
    $keyOf = function () use ($body): array {
        $key = preg_replace('/\s+/', ' ', trim((string) ($body['key'] ?? '')));
        if (! preg_match('#^(ssh-ed25519|ssh-rsa|ecdsa-sha2-nistp(256|384|521)) [A-Za-z0-9+/=]{40,} ?[\w@.:+-]{0,128}$#', $key)) {
            throw new DemoHttpError(422, 'That is not one SSH public key (type, key, comment — on one line)');
        }
        [$type, $blob] = explode(' ', $key);

        return ['key' => $key, 'type' => $type, 'blob' => $blob, 'comment' => explode(' ', $key, 3)[2] ?? '',
            'fingerprint' => 'SHA256:'.rtrim(base64_encode(hash('sha256', (string) base64_decode($blob), true)), '=')];
    };

    if ($action === 'key' && $method === 'GET') {
        return [200, ['data' => syncDemoKey($s, $profile)]];
    }
    if ($action === 'check' && $method === 'POST') {
        [$host, $port] = $target();
        $base = ['ok' => false, 'host' => $host, 'port' => $port, 'user' => 'cipi', 'cipi' => null, 'auto_passphrase' => false, 'reason' => null, 'message' => ''];
        $peer = syncDemoPeer($state, $host);
        if ($peer === $profile) {
            throw new DemoHttpError(422, 'That address is this server');
        }
        if ($peer === null || $port !== 22) {
            return [200, ['data' => ['reason' => 'unreachable', 'message' => "No SSH answer from {$host}:{$port}"] + $base]];
        }
        $mine = explode(' ', syncDemoKey($s, $profile)['key'])[1];
        $trusted = array_column($state['servers'][$peer]['sync']['trusted'] ?? [], 'blob');
        if (! in_array($mine, $trusted, true)) {
            return [200, ['data' => ['reason' => 'not-trusted', 'message' => "{$host} does not accept this server's key"] + $base]];
        }

        return [200, ['data' => ['ok' => true, 'cipi' => '5.18.0', 'auto_passphrase' => true] + $base]];
    }
    if ($action === 'trust' && in_array($method, ['POST', 'DELETE'], true)) {
        $key = $keyOf();
        $at = array_search($key['blob'], array_column($s['sync']['trusted'], 'blob'), true);
        $changed = $method === 'POST' ? $at === false : $at !== false;
        if ($method === 'POST' && $at === false) {
            $s['sync']['trusted'][] = $key;
        } elseif ($method === 'DELETE' && $at !== false) {
            array_splice($s['sync']['trusted'], (int) $at, 1);
        }
        unset($key['blob']);

        return [200, ['data' => $key + ['changed' => $changed],
            'message' => $method === 'POST' ? 'The key is trusted: its server can push apps here.' : 'The key is no longer trusted here.']];
    }
    if ($action === 'push' && $method === 'POST') {
        [$host, $port] = $target();
        $apps = array_values(array_map('strval', is_array($body['apps'] ?? null) ? $body['apps'] : []));
        foreach ($apps as $app) {
            if (! isset($s['apps'][$app])) {
                throw new DemoHttpError(422, "App '{$app}' is not on this server");
            }
        }

        return [202, dispatchJob($state, $profile, 'sync-push', [
            'host' => $host, 'port' => $port, 'user' => 'cipi', 'apps' => $apps,
            'with_db' => ! empty($body['with_db']), 'with_storage' => ! empty($body['with_storage']),
        ])];
    }

    throw new DemoHttpError(405, "Method {$method} not allowed on /api/sync/{$action}");
}

/** A demo server's sync key: the same at every call, different on every server. */
function syncDemoKey(array $s, string $profile): array
{
    $raw = hash('sha256', 'cipi-demo-sync-'.$profile, true);
    $blob = base64_encode("\0\0\0\x0bssh-ed25519\0\0\0\x20".$raw);
    $comment = 'cipi@'.($s['status']['system']['hostname'] ?? $profile);

    return ['key' => "ssh-ed25519 {$blob} {$comment}", 'type' => 'ssh-ed25519', 'comment' => $comment,
        'fingerprint' => 'SHA256:'.rtrim(base64_encode(hash('sha256', (string) base64_decode($blob), true)), '=')];
}

/** The demo server that answers on this address, if one does. */
function syncDemoPeer(array $state, string $host): ?string
{
    foreach ($state['servers'] as $name => $server) {
        $system = $server['status']['system'] ?? [];
        if (in_array($host, array_filter([$system['ip'] ?? null, $system['ipv6'] ?? null, $system['hostname'] ?? null, $server['zt']['mesh_ip'] ?? null]), true)) {
            return (string) $name;
        }
    }

    return null;
}

/** A finished transfer: the apps of the source are on the target too. [ok, output, result] */
function syncPushJob(array &$state, string $profile, array $p): array
{
    $source = &$state['servers'][$profile];
    $peer = syncDemoPeer($state, (string) $p['host']);
    $names = $p['apps'] !== [] ? $p['apps'] : array_keys($source['apps']);
    $out = ['→ Exporting '.count($names).' app(s)'.($p['with_db'] ? ', with databases' : '').($p['with_storage'] ? ', with storage' : '').'…',
        '→ Encrypting the archive (AES-256, one-time passphrase)…'];
    $mine = explode(' ', syncDemoKey($source, $profile)['key'])[1];
    if ($peer === null || ! in_array($mine, array_column($state['servers'][$peer]['sync']['trusted'] ?? [], 'blob'), true)) {
        return [false, implode("\n", $out)."\n✗ {$p['host']} does not accept this server's key — nothing was sent", null];
    }

    $target = &$state['servers'][$peer];
    $out[] = "→ Sending it to cipi@{$p['host']}:{$p['port']}…";
    $out[] = '→ Importing on the target…';
    $created = $updated = [];
    foreach ($names as $name) {
        if (! isset($source['apps'][$name])) {
            continue;
        }
        if (! empty($source['apps'][$name]['info']['node'])) {
            $out[] = "  skipped  {$name} (a Node app: sync does not handle Node apps yet)";

            continue;
        }
        isset($target['apps'][$name]) ? $updated[] = $name : $created[] = $name;
        $target['apps'][$name] = $source['apps'][$name];
        if ($p['with_db']) {
            foreach ($source['dbs'] ?? [] as $db) {
                if (($db['name'] ?? '') === $name && ! in_array($name, array_column($target['dbs'] ?? [], 'name'), true)) {
                    $target['dbs'][] = $db;
                }
            }
        }
        $out[] = '  '.(in_array($name, $created, true) ? 'created' : 'updated')."  {$name}";
    }
    $out[] = '→ Archive removed from both servers';
    $out[] = '✓ '.count($created).' created, '.count($updated).' updated on '.$p['host'];

    return [true, implode("\n", $out), ['host' => $p['host'], 'created' => $created, 'updated' => $updated]];
}

/**
 * `GET /backups`, `GET /backups/runs`, `POST /backups/destinations/test` and the
 * SFTP destinations (`POST /backups/destinations`, `PUT|DELETE
 * /backups/destinations/{name}`, `GET …/{name}/key`) — what `cipi backup status
 * --json` and `cipi backup sftp …` answer. One nightly profile to the default
 * bucket; no S3 destination can be added here, as on a real panel.
 */
function backupsRoute(string $method, string $sub, array $body, array &$s, array &$state, string $profile): array
{
    // The staging server has no backups yet: the setup card, then S3 buckets and SFTP servers.
    $s['backup_demo'] ??= $profile === 'staging' ? [
        'configured' => false, 'destinations' => [['name' => 'local', 'type' => 'local', 'path' => '/var/backups/cipi', 'default' => false]],
        'keys' => [], 'encryption_key' => 'tG4nW8xQ2mZ6pR0vB5cY9kL3hS7dF1jA4eU8iO2oP6qX0wE3rT7yN5uM9bV1zC4a', 'profile_to' => null, 'configured_at' => time(),
    ] : [
        'configured' => true,
        'destinations' => [
            ['name' => 'local', 'type' => 'local', 'path' => '/var/backups/cipi', 'default' => false],
            ['name' => 's3', 'type' => 's3', 'bucket' => 'acme-backups', 'region' => 'fsn1', 'endpoint' => 'https://fsn1.your-objectstorage.com', 'default' => false],
        ],
        'keys' => [],
        'encryption_key' => 'q8Vd2kLx0Rf7Tn3Yb6Wm1Pz9Hs4Gc5Ja8Ue2Io7Kl0Mn3Bv6Cx9Zq1Wd4Ef7Rt2Yu',
        'profile_to' => ['local', 's3'], 'configured_at' => null,
    ];
    // The demo's own reset (dev/screenshots.py): backups as the server starts, not set up on staging.
    if ($sub === '/_demo' && $method === 'DELETE') {
        unset($s['backup_demo']);

        return [200, ['data' => ['reset' => true]]];
    }
    $b = &$s['backup_demo'];
    $apps = array_keys($s['apps']);
    $dbs = array_map(fn ($a) => ['engine' => 'mariadb', 'name' => $a], array_values(array_filter($apps, fn ($a) => empty($s['apps'][$a]['info']['node']))));
    // Cipi 6 servers keep the buckets of Cipi Storage in a profile: every profile has a `buckets` list there.
    $six = $profile !== 'staging';
    $profiles = $b['profile_to'] === null ? [] : [[
        'name' => 'nightly', 'enabled' => true, 'scope' => 'all', 'apps' => ['*'], 'databases' => ['*'], 'every' => '1d', 'cron' => '0 2 * * *', 'interval_seconds' => 86400,
        'destinations' => $b['profile_to'], 'retention' => ['keep' => 0, 'days' => 14, 'weeks' => 0], 'encrypt' => ($b['configured_at'] ?? null) === null, 'running' => false,
        'last' => ($b['configured_at'] ?? null) === null ? ['status' => 'ok', 'epoch' => time() - 6 * 3600, 'detail' => 'ok'] : ['status' => null, 'epoch' => null, 'detail' => null],
    ] + ($six ? ['buckets' => []] : [])];
    // Profiles made or changed from the panel: kept over the generated ones.
    foreach ($b['profiles'] ?? [] as $name => $made) {
        $at = array_search($name, array_column($profiles, 'name'), true);
        if ($made === null) {
            if ($at !== false) { array_splice($profiles, $at, 1); }
        } elseif ($at !== false) {
            $profiles[$at] = $made + $profiles[$at];
        } else {
            $profiles[] = $made;
        }
    }
    $globs = fn (array $list, string $name) => (bool) array_filter($list, fn ($g) => fnmatch((string) $g, $name));
    foreach ($profiles as &$pr) {
        $sc = $pr['scope'] ?? 'all';
        $pr['covers'] = [
            'apps' => in_array($sc, ['all', 'files'], true) ? array_values(array_filter($apps, fn ($a) => $globs((array) ($pr['apps'] ?? []), $a))) : [],
            'databases' => in_array($sc, ['all', 'db'], true) ? array_values(array_filter($dbs, fn ($d) => $globs((array) ($pr['databases'] ?? []), $d['name']))) : [],
        ];
    }
    unset($pr);
    $dests = array_map(function ($d) use ($profiles) {
        $d['profiles'] = array_values(array_map(fn ($p) => $p['name'], array_filter($profiles, fn ($p) => in_array($d['name'], $p['destinations'], true))));

        return $d;
    }, $b['destinations']);
    $find = function (string $name) use (&$b): ?int {
        foreach ($b['destinations'] as $i => $d) {
            if ($d['name'] === $name) {
                return $i;
            }
        }

        return null;
    };
    $key = fn (string $name) => $b['keys'][$name] ??= 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI'.substr(hash('sha256', $name), 0, 43).' cipi-backup-'.$name.'@'.($s['status']['system']['hostname'] ?? $profile);

    if ($sub === '' && $method === 'GET' && ! $b['configured']) {
        return [200, ['data' => ['configured' => false, 'host' => (string) ($s['status']['system']['hostname'] ?? $profile), 'config_file' => '/etc/cipi/backup.json']]];
    }
    if ($sub === '' && $method === 'GET') {
        return [200, ['data' => ['configured' => true, 'host' => (string) ($s['status']['system']['hostname'] ?? $profile), 'config_file' => '/etc/cipi/backup.json', 'local_dir' => '/var/backups/cipi', 'encryption_key' => true,
            'destinations' => $dests, 'profiles' => $profiles, 'apps' => $apps, 'databases' => $dbs, 'uncovered' => ['apps' => [], 'databases' => []]]]];
    }
    if ($sub === '/runs' && $method === 'GET') {
        $runs = [];
        for ($i = 0; $i < 5; $i++) {
            $runs[] = ['run' => gmdate('Y-m-d_020000', time() - $i * 86400), 'destinations' => ['s3']];
        }

        return [200, ['data' => ['profiles' => ['nightly' => $runs], 'errors' => []]]];
    }
    if ($sub === '/destinations/test' && $method === 'POST') {
        $names = isset($body['name']) ? [(string) $body['name']] : array_column(array_filter($b['destinations'], fn ($d) => $d['type'] !== 'local'), 'name');
        $out = [];
        foreach ($names as $n) {
            $i = $find($n);
            if ($i === null) {
                throw new DemoHttpError(404, "No such destination: {$n}");
            }
            $d = $b['destinations'][$i];
            $out[] = $d['type'] === 'sftp' ? "  {$n}  sftp://{$d['user']}@{$d['host']}:{$d['port']}/{$d['path']}  OK — a file written and removed" : "  {$n}  s3://{$d['bucket']}  OK";
        }

        return [200, ['data' => ['ok' => true, 'output' => implode("\n", $out)]]];
    }
    // An S3 bucket's fields, as the server checks them; the secret is only checked, never kept.
    $s3 = function (array $in, bool $isNew): array {
        $f = [];
        foreach (['bucket', 'region', 'endpoint'] as $k) {
            if (isset($in[$k]) && $in[$k] !== '') {
                $f[$k] = (string) $in[$k];
            }
        }
        if ($isNew && (($in['key'] ?? '') === '' || ($in['secret'] ?? '') === '')) {
            throw new DemoHttpError(422, 'An S3 destination needs bucket, key and secret');
        }
        if (isset($f['bucket']) && preg_match('/^[a-z0-9][a-z0-9._-]{1,62}$/', $f['bucket']) !== 1) {
            throw new DemoHttpError(422, "Invalid bucket name '{$f['bucket']}'");
        }
        if (($f['bucket'] ?? '') === 'nope') {
            throw new DemoHttpError(422, "S3 connection failed — nothing saved:\n  An error occurred (InvalidAccessKeyId): The AWS Access Key Id you provided does not exist in our records.");
        }
        if (($f['endpoint'] ?? '') === 'none') {
            $f['endpoint'] = null;
        }

        return $f;
    };
    if ($sub === '/config' && $method === 'PUT') {
        // On the server: the local folder and the nightly profile, kept there.
        if (! $b['configured']) {
            $b['configured'] = true;
            $b['profile_to'] = ['local'];
        }

        return backupsRoute('GET', '', [], $s, $state, $profile);
    }
    // A new destination: the profiles sent there too (`profiles`, Cipi 5.19.1).
    $use = function (string $name) use (&$b, $body): void {
        if ($b['profile_to'] !== null && in_array('nightly', (array) ($body['profiles'] ?? []), true) && ! in_array($name, $b['profile_to'], true)) {
            $b['profile_to'][] = $name;
        }
    };
    if ($sub === '/key' && $method === 'GET') {
        return [200, ['data' => ['key' => $b['encryption_key']]]];
    }
    if ($sub === '/key/rotate' && $method === 'POST') {
        $b['encryption_key'] = substr(str_replace(['+', '/', '='], ['k', 'Q', ''], base64_encode(random_bytes(48))), 0, 64);

        return [200, ['data' => ['rotated' => true, 'message' => 'Backup encryption key rotated']]];
    }
    if ($sub === '/prune' && $method === 'POST') {
        return [202, dispatchJob($state, $profile, 'backup-prune', ['dry_run' => ! empty($body['dry_run'])])];
    }
    if ($sub === '/destinations' && $method === 'POST' && ($body['type'] ?? '') === 's3') {
        $name = (string) ($body['name'] ?? '');
        if (preg_match('/^[a-z][a-z0-9-]{1,31}$/', $name) !== 1 || $name === 'local' || $find($name) !== null) {
            throw new DemoHttpError(422, "Destination '{$name}' already exists or is not a name");
        }
        $d = ['name' => $name, 'type' => 's3', 'bucket' => '', 'region' => 'eu-central-1', 'endpoint' => null, 'default' => false];
        $d = array_merge($d, $s3($body, true));
        $b['destinations'][] = $d;
        $use($name);

        return [201, ['data' => array_intersect_key($d, array_flip(['name', 'type', 'bucket', 'region', 'endpoint']))]];
    }
    if ($sub === '/destinations' && $method === 'POST') {
        if (($body['type'] ?? '') !== 'sftp') {
            throw new DemoHttpError(422, 'type is sftp or s3');
        }
        $name = (string) ($body['name'] ?? '');
        if (preg_match('/^[a-z][a-z0-9-]{1,31}$/', $name) !== 1 || in_array($name, ['local', 's3'], true) || $find($name) !== null) {
            throw new DemoHttpError(422, "Destination '{$name}' already exists or is not a name");
        }
        $use($name);
        $d = ['name' => $name, 'type' => 'sftp', 'host' => (string) ($body['host'] ?? ''), 'port' => (int) ($body['port'] ?? 22), 'user' => (string) ($body['user'] ?? ''), 'path' => (string) ($body['path'] ?? ''), 'default' => false];
        $b['destinations'][] = $d;

        return [201, ['data' => $d + ['public_key' => $key($name)]]];
    }
    if (preg_match('#^/destinations/([a-z0-9_-]+)(/key)?$#', $sub, $dm) === 1) {
        $i = $find($dm[1]);
        if ($i !== null && $b['destinations'][$i]['type'] === 's3' && in_array($method, ['PUT', 'DELETE'], true) && ($dm[2] ?? '') === '') {
            if ($method === 'DELETE') {
                if ($b['profile_to'] !== null && in_array($dm[1], $b['profile_to'], true)) {
                    throw new DemoHttpError(422, "Destination '{$dm[1]}' is still used by: nightly");
                }
                array_splice($b['destinations'], $i, 1);

                return [200, ['data' => ['name' => $dm[1], 'removed' => true]]];
            }
            $b['destinations'][$i] = array_merge($b['destinations'][$i], $s3($body, false));

            return [200, ['data' => array_intersect_key($b['destinations'][$i], array_flip(['name', 'type', 'bucket', 'region', 'endpoint']))]];
        }
        if ($i === null || $b['destinations'][$i]['type'] !== 'sftp') {
            throw new DemoHttpError(404, "No SFTP destination '{$dm[1]}'");
        }
        if (($dm[2] ?? '') === '/key' && $method === 'GET') {
            return [200, ['data' => ['name' => $dm[1], 'public_key' => $key($dm[1])]]];
        }
        if ($method === 'PUT') {
            foreach (['host', 'user', 'path'] as $k) {
                if (isset($body[$k])) {
                    $b['destinations'][$i][$k] = (string) $body[$k];
                }
            }
            if (isset($body['port'])) {
                $b['destinations'][$i]['port'] = (int) $body['port'];
            }
            if (! empty($body['new_key'])) {
                unset($b['keys'][$dm[1]]);
                $b['keys'][$dm[1]] = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI'.substr(hash('sha256', $dm[1].microtime()), 0, 43).' cipi-backup-'.$dm[1].'@fra1-production';
            }

            return [200, ['data' => $b['destinations'][$i] + ['public_key' => $key($dm[1])]]];
        }
        if ($method === 'DELETE') {
            array_splice($b['destinations'], $i, 1);
            unset($b['keys'][$dm[1]]);

            return [200, ['data' => ['name' => $dm[1], 'removed' => true]]];
        }
    }

    // Profiles: what `cipi backup profile create|edit|delete|enable|disable` would do, with the API's checks.
    if (preg_match('#^/profiles(?:/([a-z0-9-]+)(/enable|/disable)?)?$#', $sub, $pm)) {
        $name = $pm[1] ?? (string) ($body['name'] ?? '');
        $exists = in_array($name, array_column($profiles, 'name'), true);
        if (! empty($pm[2]) && $method === 'POST') {
            if (! $exists) { throw new DemoHttpError(404, "No profile '{$name}'"); }
            $b['profiles'][$name] = ['enabled' => $pm[2] === '/enable'] + ($b['profiles'][$name] ?? []);

            return [200, ['data' => ['name' => $name, 'enabled' => $pm[2] === '/enable']]];
        }
        if ($method === 'DELETE') {
            if (! $exists) { throw new DemoHttpError(404, "No profile '{$name}'"); }
            $b['profiles'][$name] = null;

            return [200, ['data' => ['deleted' => $name]]];
        }
        $errors = [];
        $scopes = $six ? ['all', 'files', 'db', 'storage'] : ['all', 'files', 'db'];
        if (isset($body['scope']) && ! in_array($body['scope'], $scopes, true)) {
            $errors['scope'] = ['scope must be one of: '.implode(', ', $scopes)];
        }
        if (array_key_exists('buckets', $body)) {
            if (! $six) {
                $errors['buckets'] = ['buckets (of Cipi Storage) needs Cipi 6.0.0+ on the server (cipi self-update)'];
            } else {
                foreach ((array) $body['buckets'] as $g) {
                    if (! is_string($g) || ! preg_match('/^[a-z0-9.*-]{1,63}$/', $g)) { $errors['buckets'] = ["Invalid entry '".(is_string($g) ? $g : '?')."' in buckets"]; }
                }
            }
        }
        if ($errors !== []) {
            return [422, ['message' => 'The given data was invalid.', 'errors' => $errors]];
        }
        $fields = array_intersect_key($body, array_flip(['scope', 'apps', 'databases', 'exclude_databases', 'exclude_tables', 'exclude_paths', 'buckets', 'destinations', 'encrypt', 'cron']));
        if (isset($body['every'])) {
            $fields['every'] = $body['every'];
            $fields['interval_seconds'] = ['30m' => 1800, '1h' => 3600, '6h' => 21600, '12h' => 43200, '1d' => 86400, '7d' => 604800][$body['every']] ?? 86400;
        }
        if (isset($body['keep']) || isset($body['keep_days']) || isset($body['keep_weeks'])) {
            $fields['retention'] = ['keep' => (int) ($body['keep'] ?? 0), 'days' => (int) ($body['keep_days'] ?? 0), 'weeks' => (int) ($body['keep_weeks'] ?? 0)];
        }
        $scope = $fields['scope'] ?? ($exists ? ($profiles[array_search($name, array_column($profiles, 'name'), true)]['scope'] ?? 'all') : 'all');
        $keep = $fields['buckets'] ?? ($exists ? (array) ($profiles[array_search($name, array_column($profiles, 'name'), true)]['buckets'] ?? []) : []);
        if ($scope === 'storage' && $keep === []) {
            return [422, ['message' => "--scope=storage needs the buckets to keep: --buckets=media (or '*' for every one)"]];
        }
        if ($method === 'POST') {
            if ($exists) { return [422, ['message' => "A profile '{$name}' exists already"]]; }
            $b['profiles'][$name] = ['name' => $name, 'enabled' => true, 'scope' => 'all', 'apps' => ['*'], 'databases' => ['*'], 'running' => false, 'last' => ['status' => null, 'epoch' => null, 'detail' => null]]
                + ($six ? ['buckets' => []] : []) + $fields;
            $b['profiles'][$name] = $fields + $b['profiles'][$name];

            return [201, ['data' => ['name' => $name]]];
        }
        if ($method === 'PUT') {
            if (! $exists) { throw new DemoHttpError(404, "No profile '{$name}'"); }
            $b['profiles'][$name] = $fields + ($b['profiles'][$name] ?? []);

            return [200, ['data' => ['name' => $name]]];
        }
    }
    throw new DemoHttpError(404, "No demo route for {$method} /api/backups{$sub}");
}

/**
 * `GET|PUT /self-update/policy` — `cipi self-update policy --json`. The demo
 * ships one signer; turning the check on the first time takes its fingerprint.
 */
function selfUpdateRoute(string $method, array $body, array &$s): array
{
    // Cipi releases are not signed yet: no release ships a signer (signed_releases false).
    $shipped = [];
    $s['selfupdate_demo'] ??= ['verify' => false, 'delay_hours' => 0, 'signers' => [],
        'pending' => null, 'held' => null, 'installed_sha' => 'a3f1c2e9b8d74f0e6c5b4a39281706f5e4d3c2b1'];
    $u = &$s['selfupdate_demo'];
    if ($method === 'PUT') {
        if (array_key_exists('delay_hours', $body)) {
            $h = $body['delay_hours'];
            if (! is_int($h) || $h < 0 || $h > 168) {
                throw new DemoHttpError(422, 'delay_hours is 0 to 168');
            }
            $u['delay_hours'] = $h;
            $u['pending'] = $h > 0 ? ['sha' => '5e0d7c1a9b2f48e3a6d0c9b8a7f6e5d4c3b2a190', 'version' => '5.18.1', 'first_seen' => time() - 3 * 3600] : null;
        }
        if (array_key_exists('verify', $body)) {
            if ($body['verify'] === true && $shipped === [] && $u['signers'] === []) {
                throw new DemoHttpError(422, 'Signed releases are not available yet: Cipi releases are not signed at the moment — nothing changed');
            }
            if ($body['verify'] === true && $u['signers'] === []) {
                if (($body['fingerprint'] ?? '') !== ($shipped[0]['fingerprint'] ?? '')) {
                    throw new DemoHttpError(422, 'Say which key you checked: the fingerprint published at https://cipi.sh/docs/self-update#signers — nothing changed');
                }
                $u['signers'] = $shipped;
            }
            $u['verify'] = (bool) $body['verify'];
        }
    } elseif ($method !== 'GET') {
        throw new DemoHttpError(405, 'GET or PUT');
    }

    return [200, ['data' => [
        'verify' => $u['verify'], 'delay_hours' => $u['delay_hours'], 'delay_default_hours' => 12,
        'signers_file' => '/etc/cipi/release-signers', 'signers' => $u['signers'], 'signers_ready' => $u['signers'] !== [],
        'shipped_signers' => $shipped, 'signed_releases' => $shipped !== [] || $u['signers'] !== [], 'version' => $s['status']['version'] ?? '5.18.0', 'installed_sha' => $u['installed_sha'],
        'pending' => $u['pending'], 'held' => $u['pending'] ? ['reason' => 'delay: v5.18.1 (5e0d7c1a9b2f) first seen 3 hours ago; installed in 9 hours (delay 12h)', 'at' => time() - 3 * 3600] : null,
    ]]];
}

function firewallRoute(string $method, string $action, array $body, array &$s, array &$state, string $profile): array
{
    $s['firewall'] ??= demoFirewall();
    $fw = &$s['firewall'];
    demoFirewallZeroTrust($fw, (array) ($s['zt'] ?? []));
    demoFirewallProtocols($fw, $s);
    $addr = function (string $v): bool {
        [$ip, $mask] = array_pad(explode('/', $v, 2), 2, null);

        return filter_var($ip, FILTER_VALIDATE_IP) !== false && ($mask === null || ctype_digit($mask));
    };
    $port = function ($v): ?string {
        return preg_match('/^(\d{1,5})(?::(\d{1,5}))?$/', (string) $v, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 65535 ? (string) $v : null;
    };
    $done = function (string $message) use (&$fw): array {
        $out = $fw;
        if (($GLOBALS['profile'] ?? null) !== 'staging' && isset($out['real_ip'])) {
            $out['real_ip']['sources'] = demoRealIpSources();   // as the server's status has it (Cipi 6)
        }

        return [200, ['data' => $out, 'message' => $message]];
    };

    if ($action === '' && $method === 'GET') {
        $fw['real_ip'] ??= demoFirewall()['real_ip'];
        // Cipi 6: every source nginx can be told it is behind (not on the older staging server).
        $out = $fw;
        if (($GLOBALS['profile'] ?? null) !== 'staging') {
            $out['real_ip']['sources'] = demoRealIpSources();
        }

        return [200, ['data' => $out]];
    }
    if ($action === '/real-ip' || $action === '/real-ip/refresh') {
        $fw['real_ip'] ??= demoFirewall()['real_ip'];
        if ($method === 'DELETE') {
            if (! $fw['real_ip']['can_disable']) {
                throw new DemoHttpError(422, 'real-ip is already off');
            }
            $fw['real_ip'] = array_merge(demoFirewall()['real_ip'], ['bans_active' => $fw['real_ip']['bans_active']]);

            return $done('real-ip is off — nginx sees the address of each connection');
        }
        $was = $fw['real_ip']['enabled'];
        $fw['real_ip'] = array_merge($fw['real_ip'], ['enabled' => true, 'provider' => 'cloudflare', 'header' => 'CF-Connecting-IP',
            'kept_by' => 'real-ip', 'ranges' => 22, 'refreshed_at' => gmdate('Y-m-d\TH:i:s\Z'), 'nightly_refresh' => true, 'can_disable' => true]);

        return $done($was ? "Already on — Cloudflare's ranges refreshed (22 ranges)" : "nginx now takes the visitor's address from Cloudflare (22 ranges, refreshed every night)");
    }
    if ($action === '/http2' || $action === '/http3') {
        $which = ltrim($action, '/');
        $label = $which === 'http3' ? 'HTTP/3' : 'HTTP/2';
        $on = match ($method) {
            'PUT' => true,
            'DELETE' => false,
            default => throw new DemoHttpError(405, 'PUT turns it on, DELETE turns it off'),
        };
        $was = $fw['protocols'][$which]['enabled'];
        $fw['protocols'][$which]['enabled'] = $on;
        demoFirewallProtocols($fw, $s);
        if ($which === 'http2') {
            return $done($on ? ($was ? 'HTTP/2 is already on' : 'HTTP/2 is on — every HTTPS vhost of this server answers it') : ($was ? 'HTTP/2 is off — HTTP/1.1 over TLS, as Cipi installs it' : 'HTTP/2 is already off'));
        }
        $n = $fw['protocols']['http3']['vhosts'];

        return $done($on
            ? ($was ? "HTTP/3 was already on — vhosts and firewall checked ({$n} app vhost(s) answer it)" : "HTTP/3 is on — {$n} app vhost(s) answer it on 443/udp")
            : ($was ? 'HTTP/3 is off — 443/udp is closed, the apps answer over TCP' : 'HTTP/3 is already off'));
    }
    if ($action === '/rules' && $method === 'POST') {
        $p = $port($body['port'] ?? '') ?? throw new DemoHttpError(422, 'A port (1-65535) or a range such as 8000:8100.');
        $from = trim((string) ($body['from'] ?? '')) ?: 'any';
        $proto = in_array($body['proto'] ?? 'tcp', ['tcp', 'udp'], true) ? ($body['proto'] ?? 'tcp') : 'tcp';
        if ($from !== 'any' && ! $addr($from)) {
            throw new DemoHttpError(422, 'An IPv4/IPv6 address or a CIDR range.');
        }
        $fw['ufw']['rules'][] = ['action' => 'allow', 'port' => $p, 'proto' => $proto, 'from' => $from, 'to' => 'any', 'direction' => 'in', 'interface' => '', 'app' => '', 'comment' => '',
            'family' => $from === 'any' ? 'both' : (str_contains($from, ':') ? 'v6' : 'v4'), 'log' => false, 'kind' => 'port', 'managed_by' => '',
            'protected' => $from === 'any' && in_array((int) $p, $fw['protected_ports'], true), 'removable' => ! ($from === 'any' && in_array((int) $p, $fw['protected_ports'], true))];

        return $done("Allowed {$p}/{$proto}".($from !== 'any' ? " from {$from}" : ''));
    }
    if ($action === '/rules' && $method === 'DELETE') {
        $p = (string) ($body['port'] ?? '');
        $from = trim((string) ($body['from'] ?? '')) ?: 'any';
        $proto = (string) ($body['proto'] ?? 'tcp');
        $act = (string) ($body['action'] ?? 'allow');
        if ($from === 'any' && $act === 'allow' && in_array((int) $p, $fw['protected_ports'], true)) {
            throw new DemoHttpError(422, "Port {$p} is how this server is reached (SSH, HTTP, HTTPS): it is not closed from here");
        }
        $before = count($fw['ufw']['rules']);
        $fw['ufw']['rules'] = array_values(array_filter($fw['ufw']['rules'], fn ($r) => ! ($r['kind'] === 'port' && $r['port'] === $p && $r['from'] === $from && $r['proto'] === $proto && $r['action'] === $act)));
        if (count($fw['ufw']['rules']) === $before) {
            throw new DemoHttpError(422, "No such rule: {$act} {$p}/{$proto}");
        }

        return $done("Removed: {$act} {$p}/{$proto}");
    }
    if ($action === '/blocks') {
        $a = trim((string) ($body['address'] ?? ''));
        if (! $addr($a)) {
            throw new DemoHttpError(422, 'An IPv4/IPv6 address or a CIDR range.');
        }
        if ($method === 'POST') {
            if ($a === ($s['ip_whitelist']['client_ip'] ?? '')) {
                throw new DemoHttpError(422, "{$a} takes in {$a}, the address this request comes from: blocking it would cut this server off from you.");
            }
            array_unshift($fw['ufw']['rules'], ['action' => 'deny', 'port' => 'any', 'proto' => 'any', 'from' => $a, 'to' => 'any', 'direction' => 'in', 'interface' => '', 'app' => '', 'comment' => '',
                'family' => str_contains($a, ':') ? 'v6' : 'v4', 'log' => false, 'kind' => 'block', 'managed_by' => '', 'protected' => false, 'removable' => true]);

            return $done("Blocked {$a}: no port of this server answers it");
        }
        $fw['ufw']['rules'] = array_values(array_filter($fw['ufw']['rules'], fn ($r) => ! ($r['kind'] === 'block' && $r['from'] === $a)));

        return $done("Unblocked {$a}");
    }
    if ($action === '/attempts' && $method === 'PUT') {
        $n = $body['attempts'] ?? null;
        if ($n !== null && (! is_int($n) || $n < 1 || $n > 100)) {
            throw new DemoHttpError(422, 'From 1 to 100.');
        }
        $fw['fail2ban']['attempts'] = $n ?? 3;
        $fw['fail2ban']['attempts_custom'] = $n;

        return $done($n === null ? 'Back to the default: 3 failed SSH logins ban the address' : "{$n} failed SSH login(s) now ban the address");
    }
    if ($action === '/bans' && $method === 'DELETE') {
        $ip = trim((string) ($body['ip'] ?? ''));
        $found = false;
        foreach ($fw['fail2ban']['jails'] as &$jail) {
            if (in_array($ip, $jail['banned'], true)) {
                $jail['banned'] = array_values(array_diff($jail['banned'], [$ip]));
                $jail['count'] = count($jail['banned']);
                $found = true;
            }
        }
        unset($jail);
        $decisions = array_values(array_filter($fw['crowdsec']['decisions'], fn ($d) => $d['ip'] !== $ip));
        $found = $found || count($decisions) !== count($fw['crowdsec']['decisions']);
        $fw['crowdsec']['decisions'] = $decisions;
        if (! $found) {
            throw new DemoHttpError(422, "{$ip} is not currently banned");
        }

        return $done("IP {$ip} unbanned");
    }
    if ($action === '/crowdsec/allowlist') {
        $a = trim((string) ($body['address'] ?? ''));
        if (! $addr($a)) {
            throw new DemoHttpError(422, 'An IPv4/IPv6 address or a CIDR range.');
        }
        $list = $fw['crowdsec']['allowlist'];
        $fw['crowdsec']['allowlist'] = $method === 'POST' ? array_values(array_unique([...$list, $a])) : array_values(array_diff($list, [$a]));

        return $done($method === 'POST' ? "Allowed {$a} (never banned by CrowdSec)" : "Removed {$a} from the extra allowlist");
    }
    if ($action === '/crowdsec/enable' && $method === 'POST') {
        return [202, dispatchJob($state, $profile, 'crowdsec-enable', ['allow' => $s['ip_whitelist']['client_ip'] ?? ''])];
    }
    if ($action === '/crowdsec/disable' && $method === 'POST') {
        if (! $fw['crowdsec']['installed']) {
            throw new DemoHttpError(409, 'CrowdSec is not installed');
        }

        return [202, dispatchJob($state, $profile, 'crowdsec-disable', [])];
    }

    throw new DemoHttpError(405, 'Method not allowed');
}

function ipWhitelistRoute(string $method, string $action, array $body, array &$s): array
{
    $wl = &$s['ip_whitelist'];
    $valid = fn (string $ip) => filter_var(explode('/', $ip)[0], FILTER_VALIDATE_IP) !== false;

    if ($action === '/allow-all' && $method === 'POST') {
        $wl['allow_all'] = true;
        $wl['entries'] = ['*'];
    } elseif ($method === 'PUT') {
        $entries = array_values(array_filter(array_map('trim', (array) ($body['entries'] ?? []))));
        if (($body['ensure_client_ip'] ?? true) && ! in_array($wl['client_ip'], $entries, true)) {
            $entries[] = $wl['client_ip'];
        }
        $wl['entries'] = $entries;
        $wl['allow_all'] = in_array('*', $entries, true);
    } elseif ($method === 'POST') {
        $ip = trim((string) ($body['ip'] ?? ''));
        if (! $valid($ip)) {
            throw new DemoHttpError(422, "Invalid IP or CIDR: {$ip}");
        }
        $entries = array_values(array_filter($wl['entries'], fn ($e) => $e !== '*'));
        if ($wl['allow_all'] && ! in_array($wl['client_ip'], $entries, true)) {
            $entries[] = $wl['client_ip'];
        }
        if (! in_array($ip, $entries, true)) {
            $entries[] = $ip;
        }
        $wl['entries'] = $entries;
        $wl['allow_all'] = false;
    } elseif ($method === 'DELETE') {
        $ip = trim((string) ($body['ip'] ?? ''));
        if ($ip === $wl['client_ip']) {
            throw new DemoHttpError(422, "Refused: removing {$ip} would lock this client out of the API");
        }
        $wl['entries'] = array_values(array_filter($wl['entries'], fn ($e) => $e !== $ip));
        if ($wl['entries'] === []) {
            $wl['entries'] = ['*'];
            $wl['allow_all'] = true;
        }
    }

    return [200, ['data' => $wl]];
}

// ── Jobs ─────────────────────────────────────────────────────────────────

function dispatchJob(array &$state, string $profile, string $type, array $params): array
{
    $id = sprintf('%s-%s-4%s-%s-%s', bin2hex(random_bytes(4)), bin2hex(random_bytes(2)), substr(bin2hex(random_bytes(2)), 1), bin2hex(random_bytes(2)), bin2hex(random_bytes(6)));
    $state['jobs'][$id] = [
        'id' => $id, 'profile' => $profile, 'type' => $type, 'params' => $params,
        'created' => microtime(true), 'finished' => false, 'status' => 'pending',
        'result' => null, 'output' => null, 'exit_code' => null,
    ];
    // Keep the job table small.
    if (count($state['jobs']) > 60) {
        $state['jobs'] = array_slice($state['jobs'], -60, null, true);
    }

    return ['job_id' => $id, 'status' => 'pending'];
}

/** The dump of a demo database: the same bytes every time, a table and a few rows. */
function demoDump(string $name): string
{
    $rows = implode(",\n", array_map(fn (int $i) => "({$i}, 'demo {$i}')", range(1, 200)));

    return (string) gzencode("-- Cipi demo: {$name}\nCREATE TABLE items (id INT PRIMARY KEY, name VARCHAR(60));\nINSERT INTO items VALUES\n{$rows};\n", 6);
}

function jobView(array &$state, string $id): array
{
    if (! isset($state['jobs'][$id])) {
        throw new DemoHttpError(404, 'Job not found');
    }
    $job = &$state['jobs'][$id];
    $age = microtime(true) - $job['created'];

    if (! $job['finished']) {
        if ($age < JOB_PENDING_SECONDS) {
            $job['status'] = 'pending';
        } elseif ($age < JOB_PENDING_SECONDS + JOB_RUNNING_SECONDS + (str_contains($job['type'], 'install') ? 2.5 : 0)) {
            $job['status'] = 'running';
        } else {
            [$ok, $output, $result] = $job['type'] === 'sync-push'
                ? syncPushJob($state, $job['profile'], $job['params'])
                : runJob($state['servers'][$job['profile']], $job['type'], $job['params']);
            $job['finished'] = true;
            $job['status'] = $ok ? 'completed' : 'failed';
            $job['exit_code'] = $ok ? 0 : 1;
            $job['output'] = $output;
            $job['result'] = $result;
        }
    }

    $created = gmdate('Y-m-d\TH:i:s.000000\Z', (int) $job['created']);
    // A running job says what its command has printed so far (cipi/api 1.44).
    $live = $job['status'] === 'running' ? liveOutput($job['type'], $age - JOB_PENDING_SECONDS) : null;

    return [
        'id' => $job['id'], 'type' => $job['type'], 'status' => $job['status'],
        'result' => $job['result'], 'output' => $job['output'] ?? $live, 'exit_code' => $job['exit_code'],
        'created_at' => $created, 'updated_at' => gmdate('Y-m-d\TH:i:s.000000\Z'),
    ];
}

/** The first lines a command of this type prints, one more every 0.4 s. */
function liveOutput(string $type, float $seconds): string
{
    $steps = match (true) {
        $type === 'sync-push' => ['→ Exporting the apps…', '→ Encrypting the archive (AES-256)…', '→ Sending it over SSH…', '→ Importing on the target…'],
        $type === 'app-deploy' => ['→ Deploying…', 'task deploy:info', 'task deploy:lock', 'task deploy:release', 'task deploy:update_code', 'task deploy:vendors', 'task artisan:migrate', 'task deploy:symlink'],
        str_contains($type, 'install') => ['→ Reading package lists…', '→ Downloading…', '→ Unpacking…', '→ Setting up…'],
        default => ['→ Running…'],
    };

    return implode("\n", array_slice($steps, 0, max(1, (int) floor($seconds / 0.4) + 1)));
}

/** Apply a finished job to the server state and return [ok, cli output, parsed result]. */
function runJob(array &$s, string $type, array $p): array
{
    $app = $p['app'] ?? null;
    $a = $app !== null && isset($s['apps'][$app]) ? $s['apps'][$app] : null;
    $domain = $a['info']['domain'] ?? '';
    $ts = gmdate('Y-m-d H:i:s');

    if (str_starts_with($type, 'marketplace-')) {
        require_once __DIR__.'/marketplace.php';

        return demoMarketJob($type, $p, $s);
    }
    if (str_starts_with($type, 'six:')) {
        require_once __DIR__.'/six.php';

        return demoSixJob($s, substr($type, 4), $p);
    }

    switch ($type) {
        case 'app-create':
            $s['apps'][$app] = $p['record'];
            $info = $p['record']['info'];
            if (! empty($info['engine'])) {
                $s['dbs'][] = ['engine' => $info['engine'], 'name' => $app, 'user' => $app, 'size' => '0.02 MB'];
            }
            $sshPass = randomSecret(16);
            $dbPass = randomSecret(24);
            $key = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI'.substr(base64_encode(random_bytes(32)), 0, 43)." cipi-{$app}";
            ['url' => $hook, 'token' => $token] = webhookView($s, $app);
            $kind = ! empty($info['node']) ? 'node' : (! empty($info['custom']) ? 'custom' : 'laravel');
            $runtime = match (true) {
                $kind === 'node' => 'Node '.$info['node_version'].' — '.$info['node_mode'].($info['framework'] ? ' ('.$info['framework'].')' : ''),
                ! empty($info['octane']) => 'Octane (frankenphp) :'.$info['octane_port'],
                default => 'PHP-FPM',
            };
            $out = [
                "→ Creating app '{$app}'...",
                '→ Linux user + home...', "  ✓ {$app} (/home/{$app})",
            ];
            if ($kind === 'laravel') {
                $out[] = '→ Database...';
                $out[] = "  ✓ {$app} on ".engineLabel($info['engine'] ?? 'mariadb');
            }
            $build = $kind === 'node' ? ($info['build'] ?? null) : ($p['record']['deploy_config']['node_build'] ?: null);
            $access = ! empty($info['repository']) ? repositoryAccess($app, (string) $info['repository'], (string) ($info['branch'] ?? 'main')) : null;
            $out = array_merge($out, [
                '→ PHP-FPM pool...', '  ✓ php'.($info['php'] ?? '8.5').'-fpm',
                '→ Deploy key...', '  ✓ ed25519',
            ], $access ? repositoryAccessLines($app, $access) : [], [
                '→ Nginx vhost...', "  ✓ Nginx → {$info['domain']}",
                '→ Queue worker...', $kind === 'laravel' ? '  ✓ Worker (default)' : '  – not needed',
                '', '━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━',
                "  APP CREATED: {$app}",
                '━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━',
                "  Domain:     {$info['domain']}",
                "  IP:         {$s['status']['system']['ip']}",
                '  PHP:        '.($info['php'] ?? '8.5'),
                "  Runtime:    {$runtime}",
            ], $build !== null ? ["  Build:      {$build}".($kind === 'laravel' ? '  (every deploy, before the release goes live)' : '')] : [], [
                "  Home:       /home/{$app}",
                '',
                "  SSH         {$app} / {$sshPass}",
            ]);
            if ($kind === 'laravel') {
                $out[] = "  Database    {$app} / {$dbPass}  (".engineLabel($info['engine'] ?? 'mariadb').')';
            }
            if (! empty($info['repository'])) {
                $out[] = '';
                $out[] = '  '.match ($access['status'] ?? null) {
                    'ok' => "Repository  reachable ✓ (branch {$access['branch']})",
                    'nobranch' => "Repository  reachable, but it has no branch '{$access['branch']}' — cipi app edit {$app} --branch=<name>",
                    default => "Repository  not readable with the deploy key — the first deploy fails until it is; check with: cipi git check {$app}",
                };
                $out[] = '  Deploy Key  add it to the repository before the first deploy — the deploy fails without it';
                $out[] = "  {$key}";
                $out[] = '';
                if ($hook !== null) {
                    $out[] = "  Webhook     {$hook}  (push events)";
                    $out[] = "  Token       {$token}";
                }
                $out[] = '';
                $out[] = "  Next: cipi deploy {$app}";
                $out[] = "        cipi ssl install {$app}";
            }

            return [true, implode("\n", $out), array_filter([
                'app' => $app, 'domain' => $info['domain'], 'php' => $info['php'] ?? null, 'home' => "/home/{$app}",
                'ssh' => ['user' => $app, 'password' => $sshPass],
                'database' => $kind === 'laravel' ? ['user' => $app, 'password' => $dbPass] : null,
                'deploy_key' => ! empty($info['repository']) ? $key : null,
                'webhook' => $hook,
                'webhook_token' => $token,
                'build' => $build,
                'repository_access' => $access,
            ], fn ($v) => $v !== null)];

        case 'app-edit':
            $lines = [];
            $changes = [];
            foreach ($p['changes'] as $k => $v) {
                if ($k === 'node') {
                    $s['apps'][$app]['info']['node_mode'] = $v;
                } elseif ($k === 'node_version' && $v === 'default') {
                    $s['apps'][$app]['info']['node_version'] = null;
                } elseif ($k === 'public') {
                    // A public repository that is not ours: read over https, no webhook.
                    $s['apps'][$app]['info']['public_repository'] = (bool) $v;
                    $v = $v ? 'yes' : 'no';
                } else {
                    $s['apps'][$app]['info'][$k] = $v;
                }
                $lines[] = "  ✓ {$k} → {$v}";
                $changes[$k] = (string) $v;
            }
            if (isset($p['changes']['repository'])) {
                $lines[] = '  ✓ Repository updated';
                $lines[] = '  ✓ Deploy key + webhook recreated';
            }
            $editedInfo = $s['apps'][$app]['info'];
            $access = (isset($p['changes']['repository']) || isset($p['changes']['branch'])) && ! empty($editedInfo['repository'])
                ? repositoryAccess($app, (string) $editedInfo['repository'], (string) ($editedInfo['branch'] ?: 'main'))
                : null;
            if ($access) {
                $lines = array_merge($lines, repositoryAccessLines($app, $access));
            }

            return [true, "→ Editing app '{$app}'...\n".implode("\n", $lines)."\n\n✓ App '{$app}' updated", ['changes' => $changes] + ($access ? ['repository_access' => $access] : [])];

        case 'app-delete':
            unset($s['apps'][$app]);
            $s['dbs'] = array_values(array_filter($s['dbs'], fn ($d) => $d['name'] !== $app));

            return [true, "→ Deleting app '{$app}'...\n  ✓ Supervisor programs removed\n  ✓ Nginx vhost removed\n  ✓ PHP-FPM pool removed\n  ✓ Database dropped\n  ✓ Home /home/{$app} removed\n\n✓ App '{$app}' deleted", ['app' => $app, 'deleted' => true]];

        case 'app-suspend':
        case 'app-unsuspend':
            $suspend = $type === 'app-suspend';
            $s['apps'][$app]['info']['suspended'] = $suspend;

            return [true, $suspend
                ? "→ Suspending '{$app}'...\n  ✓ Maintenance vhost (HTTP 503) for {$domain}\n  ✓ Workers stopped\n\n✓ App '{$app}' suspended"
                : "→ Unsuspending '{$app}'...\n  ✓ Vhost restored for {$domain}\n  ✓ Workers started\n\n✓ App '{$app}' is back online",
                ['app' => $app, 'suspended' => $suspend]];

        case 'app-fix-permissions':
            return [true, "→ Restoring the permission model for '{$app}'...\n  ✓ Ownership {$app}:{$app}\n  ✓ /home/{$app} 750\n  ✓ /home/{$app}/.ssh 700\n  ✓ shared/.env 640\n  ✓ Log ACLs (www-data r)\n\n✓ Permissions fixed", ['app' => $app, 'fixed' => true]];

        case 'app-webhook-recreate':
            $token = bin2hex(random_bytes(20));

            return [true, "→ Recreating webhook on GitHub...\n  ✓ Old hook removed\n  ✓ Hook #".random_int(400000000, 499999999)." created (push)\n".($p['rotate'] ? "  ✓ CIPI_WEBHOOK_TOKEN rotated\n" : '')."WEBHOOK_URL: https://{$domain}/cipi/webhook\nWEBHOOK_TOKEN: {$token}\nWEBHOOK_ROTATED: ".($p['rotate'] ? 'true' : 'false')."\n\n✓ Webhook recreated",
                ['webhook_url' => "https://{$domain}/cipi/webhook", 'webhook_token' => $token, 'rotated' => (bool) $p['rotate'], 'recreated' => true]];

        case 'app-deploy':
            if (empty($a['info']['repository'])) {
                return [false, "[ERROR] App '{$app}' has no Git repository — upload via SFTP or set one with cipi app edit", ['error' => "App '{$app}' has no Git repository"]];
            }
            $audit = $s['apps'][$app]['audit'] ?? [];
            $release = (int) ($audit !== [] ? end($audit)['release'] : 0) + 1;
            $commit = bin2hex(random_bytes(20));
            $s['apps'][$app]['audit'][] = auditRecord($s['apps'][$app]['audit'], $app, 'published', (string) $release, $commit);
            $isNode = ! empty($a['info']['node']);
            $steps = $isNode
                ? ['deploy:info', 'deploy:setup', 'deploy:lock', 'deploy:release', 'deploy:update_code', 'node:install', 'node:build', 'deploy:symlink', $a['info']['node_mode'] === 'ssr' ? 'node:switch (blue → green)' : 'deploy:publish_static', 'deploy:unlock', 'deploy:cleanup']
                : ['deploy:info', 'deploy:setup', 'deploy:lock', 'deploy:release', 'deploy:update_code', 'deploy:shared', 'deploy:writable', 'deploy:vendors', 'artisan:storage:link', 'artisan:optimize', 'artisan:migrate', 'npm:build', 'deploy:symlink', 'artisan:queue:restart', 'deploy:unlock', 'deploy:cleanup'];
            $out = ["→ Deploying '{$app}' ({$a['info']['branch']})...", "task deploy:info\n[{$app}] info deploying {$a['info']['branch']} (release {$release})"];
            $verbose = (int) ($p['verbose'] ?? 0);
            foreach (array_slice($steps, 1) as $step) {
                $out[] = "task {$step}";
                if ($verbose >= 1 && $step === 'deploy:update_code') {
                    // -v: the commands Deployer runs; -vv: what they print
                    $out[] = "[{$app}] run git remote update 2>&1";
                    if ($verbose >= 2) {
                        $out[] = "[{$app}] Fetching origin";
                    }
                    $out[] = "[{$app}] run git archive {$a['info']['branch']} | tar -x -f - -C /home/{$app}/releases/{$release} 2>&1";
                }
                if ($step === 'deploy:vendors') {
                    $out[] = "[{$app}] run composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader";
                    $out[] = "[{$app}] Installing dependencies from lock file\n[{$app}] Package operations: 0 installs, 3 updates, 0 removals\n[{$app}] Generating optimized autoload files";
                } elseif ($step === 'artisan:migrate') {
                    $out[] = "[{$app}]   INFO  Nothing to migrate.";
                } elseif ($step === 'npm:build' || $step === 'node:build') {
                    $out[] = "[{$app}] vite v7.1.4 building for production...\n[{$app}] ✓ 412 modules transformed.\n[{$app}] ✓ built in 6.18s";
                }
            }
            $out[] = "[{$app}] info successfully deployed!";
            $out[] = '';
            $out[] = "✓ '{$app}' deployed successfully (release {$release}, ".substr($commit, 0, 7).')';

            return [true, implode("\n", $out), ['app' => $app, 'deployed' => true]];

        case 'app-deploy-rollback':
            $records = $s['apps'][$app]['audit'] ?? [];
            $release = max(1, (int) ($records !== [] ? end($records)['release'] : 2) - 1);
            $s['apps'][$app]['audit'][] = auditRecord($records, $app, 'rollback', (string) $release, bin2hex(random_bytes(20)));

            return [true, "→ Rolling back '{$app}'...\ntask rollback\n[{$app}] info rolled back to release {$release}\n\n✓ Rollback completed for '{$app}'", ['app' => $app, 'rolled_back' => true]];

        case 'app-deploy-unlock':
            return [true, "→ Unlocking '{$app}'...\ntask deploy:unlock\n\n✓ Deploy unlocked for '{$app}'", ['app' => $app, 'unlocked' => true]];

        case 'app-artisan':
            $cmd = $p['command'];
            $output = match (true) {
                str_starts_with($cmd, 'migrate:status') => "  Migration name .............................................. Batch / Status\n  0001_01_01_000000_create_users_table ................................ [1] Ran\n  0001_01_01_000001_create_cache_table ................................ [1] Ran\n  0001_01_01_000002_create_jobs_table ................................. [1] Ran\n  2026_09_02_101500_create_orders_table ............................... [2] Ran\n  2026_10_01_083000_add_tax_rounding_to_orders ........................ [3] Ran",
                str_starts_with($cmd, 'migrate') => "\n   INFO  Running migrations.\n\n  2026_10_06_141200_create_coupons_table ........................ 18.42ms DONE\n",
                str_starts_with($cmd, 'optimize:clear') => "\n   INFO  Clearing cached bootstrap files.\n\n  config ............................................................ 1.12ms DONE\n  cache ............................................................. 3.40ms DONE\n  compiled .......................................................... 0.61ms DONE\n  events ............................................................ 0.48ms DONE\n  routes ............................................................ 0.52ms DONE\n  views ............................................................. 4.88ms DONE",
                str_starts_with($cmd, 'optimize') => "\n   INFO  Caching framework bootstrap, configuration, and metadata.\n\n  config ............................................................ 9.81ms DONE\n  events ............................................................ 1.02ms DONE\n  routes ........................................................... 14.37ms DONE\n  views ............................................................ 96.20ms DONE",
                str_starts_with($cmd, 'cache:clear') => "\n   INFO  Application cache cleared successfully.",
                str_starts_with($cmd, 'queue:') => "\n   INFO  Broadcasting queue restart signal.",
                str_starts_with($cmd, 'about') => "  Environment ...............................................................\n  Application Name ................................................ ".ucfirst($app)."\n  Laravel Version ................................................. 13.35.0\n  PHP Version ...................................................... 8.5.10\n  Environment ................................................. production\n  Debug Mode ......................................................... OFF\n  Maintenance Mode ................................................... OFF",
                default => "\n   INFO  Command finished.",
            };

            return [true, "\$ php artisan {$cmd}\n{$output}", ['command' => $cmd, 'exit_code' => 0]];

        case 'app-run':
            $cmd = $p['command'];
            $output = match (true) {
                str_starts_with($cmd, 'composer') => "Installing dependencies from lock file\nVerifying lock file contents can be installed on current platform.\nNothing to install, update or remove\nGenerating optimized autoload files\n> Illuminate\\Foundation\\ComposerScripts::postAutoloadDump\n> @php artisan package:discover --ansi\n\n   INFO  Discovering packages.\n\n  laravel/octane ......................................................... DONE\n  laravel/scout .......................................................... DONE\n  livewire/livewire ...................................................... DONE\n\n94 packages you are using are looking for funding.",
                str_starts_with($cmd, 'npm') || str_starts_with($cmd, 'pnpm') || str_starts_with($cmd, 'yarn') => "\nadded 418 packages, and audited 419 packages in 9s\n\n142 packages are looking for funding\n  run `npm fund` for details\n\nfound 0 vulnerabilities",
                str_starts_with($cmd, 'git') => "On branch {$a['info']['branch']}\nYour branch is up to date with 'origin/{$a['info']['branch']}'.\n\nnothing to commit, working tree clean",
                str_starts_with($cmd, 'du') || str_starts_with($cmd, 'df') => "1.4G\t/home/{$app}/current\n612M\t/home/{$app}/shared\n88M\t/home/{$app}/logs",
                default => "total 24\ndrwxr-x--- 6 {$app} {$app} 4096 Oct  7 09:12 .\ndrwxr-xr-x 9 root    root    4096 Sep 18 14:02 ..\nlrwxrwxrwx 1 {$app} {$app}   24 Oct  7 09:12 current -> /home/{$app}/releases/133\ndrwxr-x--- 2 {$app} {$app} 4096 Oct  6 22:00 logs\ndrwxr-x--- 7 {$app} {$app} 4096 Oct  7 09:12 releases\ndrwxr-x--- 4 {$app} {$app} 4096 Mar  5  2026 shared",
            };

            return [true, "\$ {$cmd}\n{$output}", ['command' => $cmd, 'exit_code' => 0]];

        case 'alias-create':
            $s['apps'][$app]['info']['aliases'][] = $p['alias'];

            return [true, "→ Adding alias {$p['alias']} to '{$app}'...\n  ✓ Nginx vhost updated\n  ✓ nginx -t OK, reloaded\n\nTip: run SSL install again to cover the new hostname", ['app' => $app, 'alias' => $p['alias'], 'added' => true]];

        case 'alias-delete':
            $s['apps'][$app]['info']['aliases'] = array_values(array_diff($s['apps'][$app]['info']['aliases'], [$p['alias']]));

            return [true, "→ Removing alias {$p['alias']} from '{$app}'...\n  ✓ Nginx vhost updated\n  ✓ nginx -t OK, reloaded", ['app' => $app, 'alias' => $p['alias'], 'removed' => true]];

        case 'www-add':
            $www = wwwStatus($app, $s['apps'][$app]['info']);
            $counterpart = $domain === $www['apex'] ? $www['www'] : $www['apex'];
            if (! in_array($counterpart, $s['apps'][$app]['info']['aliases'], true)) {
                $s['apps'][$app]['info']['aliases'][] = $counterpart;
            }

            return [true, "→ Adding {$counterpart} as alias...\n  ✓ Nginx vhost updated", ['app' => $app, 'alias' => $counterpart]];

        case 'www-force-to-root':
        case 'www-force-from-root':
        case 'www-clear':
            $mode = $type === 'www-clear' ? null : substr($type, 10);
            $s['apps'][$app]['info']['www_redirect'] = $mode;

            return [true, $mode ? "→ Canonical host for '{$app}'...\n  ✓ 301 ".($mode === 'to-root' ? 'www → apex' : 'apex → www')."\n  ✓ nginx -t OK, reloaded" : "→ Clearing www redirect...\n  ✓ Both hosts served directly", ['app' => $app, 'redirect' => $mode]];

        case 'app-yml-apply':
            return ymlApply($s['apps'][$app], $app);

        case 'ssl-install':
            $hosts = array_merge([$domain], $a['info']['aliases']);
            $s['apps'][$app]['info']['force_https'] = true;
            if ($p['replace_custom'] ?? false) {
                unset($s['apps'][$app]['custom_cert']);   // Let's Encrypt's is issued: the one of the operator's own goes
            }

            return [true, "→ Requesting Let's Encrypt certificate...\nSaving debug log to /var/log/letsencrypt/letsencrypt.log\nRequesting a certificate for ".implode(' and ', $hosts)."\n\nSuccessfully received certificate.\nCertificate is saved at: /etc/letsencrypt/live/{$domain}/fullchain.pem\nThis certificate expires on ".gmdate('Y-m-d', time() + 90 * 86400).".\n  ✓ HTTP → HTTPS redirect enabled\n\n✓ SSL installed for {$domain}", ['domain' => $domain, 'installed' => true, 'force_https' => true]];

        case 'ssl-force':
            $s['apps'][$app]['info']['force_https'] = true;

            return [true, "→ Re-applying HTTPS redirect...\n  ✓ HTTP → HTTPS redirect enabled for {$domain}", ['domain' => $domain, 'force_https' => true]];

        case 'node-restart':
            $port = random_int(3100, 3199);

            return [true, "→ Restarting '{$app}' (blue/green)...\n  ✓ green started on 127.0.0.1:{$port}\n  ✓ health {$a['info']['health_path']} → 200 in 1.8s\n  ✓ nginx upstream switched\n  ✓ blue stopped\n\n✓ '{$app}' restarted", ['app' => $app, 'restarted' => true]];

        case 'db-create':
            $name = $p['name'];
            $engine = $p['engine'] ?: 'mariadb';
            $pass = randomSecret(24);
            $s['dbs'][] = array_filter(['engine' => $engine, 'name' => $name, 'user' => $name, 'size' => '0.02 MB', 'app' => $p['app'] ?? null]);
            $url = ($engine === 'pgsql' ? 'postgresql' : 'mysql')."://{$name}:{$pass}@127.0.0.1:".($engine === 'pgsql' ? 5432 : 3306)."/{$name}";

            return [true, "→ Creating database '{$name}' on ".engineLabel($engine)."...\n\n  Engine: {$engine}  Database: {$name}  User: {$name}  Password: {$pass}\n  URL: {$url}\n\n✓ Database created", ['engine' => $engine, 'database' => $name, 'user' => $name, 'password' => $pass, 'url' => $url]];

        case 'db-backup':
            $engine = ($p['engine'] ?? null) ?: 'mariadb';
            $file = "/var/log/cipi/backups/{$engine}_{$p['name']}_".gmdate('Ymd_His').'.sql.gz';
            $s['backups'][$p['name']] = $file;

            return [true, "→ Backing up '{$p['name']}' ({$engine})...\n✓ Saved: {$file} (4.0K)", ['file' => $file]];

        case 'db-restore':
            $from = empty($p['uploaded']) ? $p['file'] : 'the uploaded dump '.basename($p['file']);
            $gone = empty($p['uploaded']) ? '' : "  ✓ Uploaded dump deleted\n";

            return [true, "→ Restoring '{$p['name']}' from {$from}...\n  ✓ Pre-restore snapshot saved\n  ✓ Import finished\n{$gone}\n✓ Database '{$p['name']}' restored successfully", ['database' => $p['name'], 'restored' => true]];

        case 'db-password':
            $pass = randomSecret(24);
            $engine = $p['engine'] ?: 'mariadb';

            return [true, "→ Regenerating password...\nNew password for '{$p['name']}' ({$engine}): {$pass}\n  ✓ Apps using this database: update DB_PASSWORD in their .env", ['engine' => $engine, 'user' => $p['name'], 'password' => $pass]];

        case 'db-uninstall':
            $plan = engineUninstallPlan($s, $p['engine'] === 'pgsql' ? 'pgsql' : 'mariadb');
            $label = $plan['label'];
            if ($p['action'] === 'switch') {
                if (! $plan['switch']['possible']) {
                    return [false, "[ERROR] {$plan['switch']['label']} in place of {$label} runs only on a server with no databases on port 3306", ['error' => 'runs only on a server with no databases on port 3306']];
                }
                foreach ($s['engines']['engines'] as &$engine) {
                    if ($engine['engine'] === 'mariadb') {
                        $engine['server'] = $plan['switch']['to'];
                    }
                }
                unset($engine);

                return [true, "→ Removing {$label}...\n→ Installing {$plan['switch']['label']}...\n  ✓ Service enabled\n\n✓ {$plan['switch']['label']} runs in place of {$label}",
                    ['engine' => 'mariadb', 'action' => 'switched', 'from' => $plan['server'], 'server' => $plan['switch']['to'], 'installed' => true]];
            }
            if ($plan['apps_local'] !== [] && ! $p['force']) {
                return [false, '[ERROR] '.count($plan['apps_local'])." app(s) still read the database on this server: ".implode(' ', $plan['apps_local'])."\n[INFO] Nothing changed", ['error' => 'apps still read the database on this server']];
            }
            $ts = gmdate('YmdHis');
            $dumps = $p['no_dump'] || $plan['databases'] === [] ? null : "/var/backups/cipi-db-uninstall/{$plan['server']}-{$ts}";
            $kept = ($plan['engine'] === 'pgsql' ? '/var/lib/postgresql' : '/var/lib/mysql').".{$plan['server']}-removed-{$ts}";
            $out = ["→ Removing {$label} from this server..."];
            foreach ($dumps !== null ? $plan['databases'] : [] as $db) {
                $out[] = "  ✓ Dump: {$dumps}/{$db}.sql.gz";
            }
            $out[] = "  ✓ Service stopped\n  ✓ Server packages removed (the clients stay)\n  ✓ Data directory kept: {$kept}";
            foreach ($s['engines']['engines'] as &$engine) {
                if ($engine['engine'] === $plan['engine']) {
                    $engine['status'] = 'not_installed';
                    $engine['port'] = null;
                    $engine['default'] = false;
                }
            }
            unset($engine);
            $s['dbs'] = array_values(array_filter($s['dbs'], fn ($d) => $d['engine'] !== $plan['engine']));
            $s['engines']['default'] = $plan['remove']['default_after'];
            foreach ($s['engines']['engines'] as &$engine) {
                $engine['default'] = $engine['engine'] === $plan['remove']['default_after'];
            }
            unset($engine);
            $out[] = "\n✓ {$label} removed".($plan['remove']['default_after'] === null ? ' — no database server on this machine' : '');

            return [true, implode("\n", $out), ['engine' => $plan['engine'], 'action' => 'removed', 'server' => $plan['server'], 'installed' => false, 'databases' => $plan['databases'],
                'dumps' => $dumps, 'data_kept' => $kept, 'apps_local' => $plan['apps_local'], 'apps_elsewhere' => $plan['apps_elsewhere'],
                'default' => $plan['remove']['default_after'], 'engines' => $plan['remove']['engines_after']]];

        case 'db-install':
            foreach ($s['engines']['engines'] as &$engine) {
                if ($engine['engine'] === $p['engine']) {
                    $engine['status'] = 'running';
                    $engine['port'] = $p['engine'] === 'pgsql' ? 5432 : 3306;
                }
            }
            unset($engine);
            if (($s['engines']['default'] ?? null) === null) {
                // The first database server back on a machine that had none is its default.
                $s['engines']['default'] = $p['engine'];
            }
            $label = engineLabel($p['engine']);

            return [true, "→ Installing {$label}...\n  ✓ apt packages\n  ✓ Hardened config\n  ✓ Service enabled\n\n✓ {$label} installed", ['engine' => $p['engine'], 'installed' => true]];

        case 'package-install':
        case 'package-remove':
            $install = $type === 'package-install';
            $apt = [];
            foreach ($s['packages'] as &$pkg) {
                if ($pkg['id'] === $p['package']) {
                    $upstream = ($pkg['source'] ?? 'ubuntu') === 'upstream';
                    $apt = $install ? ($upstream ? $pkg['packages'] : ($pkg['missing'] ?: $pkg['packages'])) : $pkg['packages'];
                    $pkg['installed'] = $install;
                    $pkg['partial'] = false;
                    $pkg['missing'] = $install ? [] : ($upstream ? $pkg['binaries'] : $pkg['packages']);
                    if ($upstream) {
                        $pkg['installed_version'] = $install ? $pkg['version'] : null;
                        $pkg['outdated'] = false;
                        $version = $pkg['version'];
                    }
                }
            }
            unset($pkg);
            $list = implode(' ', $apt);

            if (isset($version)) {
                return $install
                    ? [true, "→ Downloading {$p['package']} {$version}...\n[INFO] SHA-256 matches the pin\n\n✓ {$p['package']} {$version} installed", ['package' => $p['package'], 'version' => $version, 'installed' => true]]
                    : [true, "→ Removing {$p['package']}\n\n✓ {$p['package']} removed", ['package' => $p['package'], 'removed' => true, 'apt' => []]];
            }

            return $install
                ? [true, "→ Installing {$p['package']}: {$list}\n  ✓ apt packages\n\n✓ {$p['package']} installed", ['package' => $p['package'], 'installed' => true]]
                : [true, "→ Removing {$p['package']}: {$list}\n  ✓ Nothing else needs them\n\n✓ {$p['package']} removed", ['package' => $p['package'], 'installed' => false]];

        case 'php-ini-set':
        case 'app-ini-set':
            // As `cipi ini set` and the API's parser: what was written, what was raised with it, which PHP-FPM restarted.
            $own = $type === 'app-ini-set';
            $where = $own ? "app '{$app}'" : 'server-wide, FPM + CLI';
            $lines = [];
            $raised = [];
            foreach ($p['settings'] as $key => $value) {
                if ($own) {
                    $s['apps'][$app]['info']['ini'][$key] = $value;
                } else {
                    $s['php_ini'][$key] = $value;
                }
                $lines[] = "  ✓ {$key} = {$value}  ({$where})";
            }
            // An upload size takes the body and the memory with it when they would cap it.
            if (isset($p['settings']['upload_max_filesize'])) {
                $upload = $p['settings']['upload_max_filesize'];
                $now = array_column(demoIniView($s, $own ? $app : null)['settings'], 'value', 'key');
                foreach (['post_max_size', 'memory_limit'] as $with) {
                    $has = demoIniBytes((string) ($now[$with] ?? ''));
                    if ($has !== -1 && $has < demoIniBytes($upload)) {
                        if ($own) {
                            $s['apps'][$app]['info']['ini'][$with] = $upload;
                        } else {
                            $s['php_ini'][$with] = $upload;
                        }
                        $raised[$with] = $upload;
                        $lines[] = "  [INFO] {$with} was {$now[$with]}, below upload_max_filesize={$upload} — raising it to {$upload} as well";
                    }
                }
            }
            $versions = $own ? [(string) ($s['apps'][$app]['info']['php'] ?? '')] : array_values(array_column((array) $s['php']['versions'], 'version'));
            foreach ($versions as $version) {
                $lines[] = "  ✓ php{$version}-fpm restarted";
            }

            return [true, implode("\n", $lines), ['scope' => $own ? 'app' : 'server'] + ($own ? ['app' => $app] : []) + ['settings' => $p['settings'], 'raised' => $raised, 'restarted' => $versions]];

        case 'php-ini-unset':
        case 'app-ini-unset':
            $own = $type === 'app-ini-unset';
            $lines = [];
            foreach ($p['keys'] as $key) {
                if ($own) {
                    unset($s['apps'][$app]['info']['ini'][$key]);
                    $lines[] = "  ✓ {$key} removed for '{$app}' — it follows the server's value again";
                } else {
                    unset($s['php_ini'][$key]);
                    $lines[] = "  ✓ {$key} removed server-wide — PHP's own default again";
                }
            }
            $versions = $own ? [(string) ($s['apps'][$app]['info']['php'] ?? '')] : array_values(array_column((array) $s['php']['versions'], 'version'));
            foreach ($versions as $version) {
                $lines[] = "  ✓ php{$version}-fpm restarted";
            }

            return [true, implode("\n", $lines), ['scope' => $own ? 'app' : 'server'] + ($own ? ['app' => $app] : []) + ['unset' => array_values($p['keys']), 'restarted' => $versions]];

        case 'app-disable-functions':
            $have = (array) ($s['apps'][$app]['disable_functions'] ?? []);
            $s['apps'][$app]['disable_functions'] = array_values(array_unique(array_merge($have, (array) $p['functions'])));
            $version = (string) ($s['apps'][$app]['info']['php'] ?? '');

            return [true, "  ✓ disable_functions of '{$app}': ".implode(', ', $s['apps'][$app]['disable_functions'])."\n  ✓ php{$version}-fpm restarted",
                ['app' => $app, 'functions' => $s['apps'][$app]['disable_functions'], 'restarted' => [$version]]];

        case 'php-install':
            $v = $p['version'];
            foreach ($s['php']['versions'] as $row) {
                if ($row['version'] === $v) {
                    return [false, "[ERROR] PHP {$v} is already installed", ['error' => "PHP {$v} is already installed"]];
                }
            }
            $s['php']['versions'][] = ['version' => $v, 'status' => 'running', 'apps' => 0, 'default' => false];
            usort($s['php']['versions'], fn ($x, $y) => version_compare($x['version'], $y['version']));
            $s['services'][] = ['name' => "php{$v}-fpm", 'status' => 'running', 'since' => $ts];

            return [true, "→ Installing PHP {$v}...\n  ✓ php{$v}-fpm php{$v}-cli + 24 extensions\n  ✓ OPcache + JIT tuned\n  ✓ FPM pool template\n\n✓ PHP {$v} installed", ['version' => $v, 'installed' => true]];

        case 'crowdsec-enable':
            $s['firewall'] ??= demoFirewall();
            $s['firewall']['crowdsec'] = array_merge($s['firewall']['crowdsec'], [
                'installed' => true, 'running' => true, 'bouncer' => 'running', 'mode' => 'nftables', 'rescue' => 'listening', 'rescue_port' => 48213,
                'allowlist' => array_values(array_unique(array_merge($s['firewall']['crowdsec']['allowlist'], array_filter([$p['allow'] ?? ''])))),
                'decisions' => [['ip' => '45.148.10.92', 'scope' => 'Ip', 'type' => 'ban', 'reason' => 'crowdsecurity/http-probing', 'origin' => 'crowdsec', 'duration' => '3h59m']],
            ]);

            return [true, "→ Installing CrowdSec...\n→ Registering firewall bouncer (cscli bouncers add)...\n→ Starting rescue TLS listener (allowlist only, not a login)...\n→ Allowlists (localhost, private nets, Let's Encrypt, GitHub/GitLab/Bitbucket webhooks)...\n[INFO] Allowed ".($p['allow'] ?? '')." (never banned by CrowdSec)\n✓ CrowdSec enabled (engine + nftables bouncer)", null];

        case 'crowdsec-disable':
            $s['firewall'] ??= demoFirewall();
            $s['firewall']['crowdsec'] = array_merge($s['firewall']['crowdsec'], ['installed' => false, 'running' => false, 'bouncer' => 'not installed', 'mode' => '', 'rescue' => 'stopped', 'rescue_port' => null, 'decisions' => []]);

            return [true, "→ Stopping rescue listener...\n→ Flushing CrowdSec firewall chains (before purge)...\n→ Removing CrowdSec packages...\n✓ CrowdSec removed — firewall is back to fail2ban only", null];

        case 'octane-php':
            $from = $s['apps'][$app]['info']['php'];
            $s['apps'][$app]['info']['php'] = $p['php'];
            $s['apps'][$app]['info']['octane_php'] = $p['php'].'.'.(['8.3' => '28', '8.4' => '15', '8.5' => '4', '8.6' => '0'][$p['php']] ?? '0');
            $build = '1.14.0-php'.$s['apps'][$app]['info']['octane_php'].'-'.substr(sha1($p['php']), 0, 8);

            return [true, "→ FrankenPHP 1.14.0 with PHP {$s['apps'][$app]['info']['octane_php']}: on this server\n→ Restarting {$app}-octane...\n  ✓ answering on its port\n→ Composer, artisan, cron and workers: PHP {$from} → {$p['php']}\n✓ '{$app}' is on PHP {$p['php']}: Octane on {$build}, Composer, artisan, cron and workers on /usr/bin/php{$p['php']}", ['app' => $app, 'php' => $p['php'], 'build' => $build, 'changed' => true]];

        case 'octane-restart':
            return [true, "→ Restarting {$app}-octane...\n✓ {$app}-octane restarted and answering", ['app' => $app, 'restarted' => true]];

        case 'frankenphp-upgrade':
            return [true, "→ Checking FrankenPHP's releases...\n✓ '{$app}' is up to date (".(octaneView((string) $app, $s['apps'][$app]['info'] ?? [])['build'] ?? 'its build').')', ['apps' => [(string) $app => ['result' => 'up-to-date']], 'rolled_back' => []]];

        case 'valkey-isolate':
            $targets = ! empty($p['all']) ? valkeyView($s)['shared'] : [(string) $p['app']];
            $moved = [];
            $lines = [];
            foreach ($targets as $i => $target) {
                $s['valkey'][$target] = 'own';
                $port = 6400 + count(array_keys($s['valkey'], 'own', true));
                $keys = 180 + (crc32($target) % 900);
                $moved[] = ['app' => $target, 'uses' => 'own', 'port' => $port, 'keys_copied' => $keys];
                $lines[] = "✓ {$target}: own Valkey on 127.0.0.1:{$port} — {$keys} key(s) copied";
            }
            $none = valkeyView($s)['shared'] === [];

            return [true, implode("\n", $lines).($none ? "\n[INFO] No app uses the shared instance any more. It still holds the old keys, and every app has seen its password:\n    cipi valkey flush-shared" : ''), ['moved' => $moved, 'left' => [], 'shared_can_be_flushed' => $none]];

        case 'valkey-share':
            $s['valkey'][$app] = 'shared';

            return [true, "✓ {$app}: back on the shared Valkey (127.0.0.1:6379)", ['moved' => [['app' => $app, 'uses' => 'shared', 'port' => 6379, 'keys_copied' => null]], 'left' => [], 'shared_can_be_flushed' => false]];

        case 'service-restart':
            foreach ($s['services'] as &$svc) {
                if ($svc['name'] === $p['service']) {
                    $svc['since'] = $ts;
                }
            }
            unset($svc);

            return [true, "→ Restarting {$p['service']}...\n  ✓ {$p['service']} active (running)", ['service' => $p['service'], 'restarted' => true]];

        case 'aws-install':
            $s['aws'] = ['installed' => true, 'guard' => true, 'installed_at' => time()] + ($s['aws'] ?? []);

            return [true, "→ Role of the instance: cipi-server\n  ✓ may create users under /cipi/ with the boundary cipi-app-boundary\n→ Instance metadata: reachable by root only\n  ✓ firewall rule written\n✓ AWS is set up on this server", ['installed' => true]];

        case 'serverless-setup':
            $s['aws'] = ['sls' => true, 'sls_at' => time(), 'nat' => $p['nat']] + ($s['aws'] ?? []);

            return [true, "→ Subnet of the functions: 172.31.201.0/26\n  ✓ in place\n→ Security groups\n  ✓ the functions reach this server, and nothing else does\n→ Way out: ".($p['nat'] === 'gateway' ? 'a NAT gateway' : 'through this server')."\n→ Proxy for offloaded routes\n  ✓ running\n✓ Lambda is set up on this server", ['setup' => true, 'nat' => $p['nat']]];

        case 'server-domain-set':
            $s['server_domain'] = $p['domain'];
            $s['server_domain_cert'] = (bool) $p['ssl'];

            return [true, "→ Server domain: *.{$p['domain']}\n  ✓ DNS: webhooks.{$p['domain']} reaches this server\n  ✓ DNS: *.{$p['domain']} is a wildcard\n✓ Saved\n→ Webhook endpoint (webhooks.{$p['domain']})...\n✓ Webhook endpoint ready — ".count($s['apps'])." app(s)\n".($p['ssl'] ? "✓ Certificate installed for webhooks.{$p['domain']}\n" : "No certificate requested\n"),
                ['domain' => $p['domain'], 'webhooks' => "https://webhooks.{$p['domain']}/<app>", 'certificate' => (bool) $p['ssl']]];

        case 'server-domain-remove':
            $s['server_domain'] = '';

            return [true, '✓ Server domain removed', null];

        case 'preview-create':
            $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($p['branch'])), '-');
            $rand = substr(bin2hex(random_bytes(4)), 0, 5);
            $pname = substr($app, 0, 12).substr(str_replace('-', '', $slug), 0, 10).$rand;
            $host = "{$app}-{$slug}-{$rand}.{$s['server_domain']}";
            $record = $a;
            $record['info'] = array_merge($a['info'], ['app' => $pname, 'domain' => $host, 'branch' => $p['branch'], 'env' => 'preview', 'aliases' => [], 'preview_of' => $app, 'preview_keep' => (bool) $p['keep'], 'created_at' => gmdate('Y-m-d H:i:s'), 'webhook_token' => bin2hex(random_bytes(20))]);
            $record['audit'] = [];
            $s['apps'][$pname] = $record;

            return [true, "→ Preview of '{$p['branch']}' for {$app}...\n  ✓ App {$pname} created\n  ✓ Database {$pname}\n  ✓ Certificate for {$host}\n  ✓ Deployed\n\n  PREVIEW_NAME: {$pname}\n  PREVIEW_URL: https://{$host}", ['preview' => $pname, 'url' => "https://{$host}"]];

        case 'preview-delete':
            unset($s['apps'][$app]);

            return [true, "✓ Preview '{$app}' deleted", ['app' => $app, 'deleted' => true]];

        case 'backup-prune':
            $dry = ! empty($p['dry_run']);
            $old = gmdate('Y-m-d_020000', time() - 15 * 86400);

            return [true, ($dry ? "Dry run — nothing is deleted\n" : '')."→ Profile nightly: keep 14 days\n  ".($dry ? 'would delete' : '✓ deleted')." {$old} on s3\n  kept 14 runs", ['dry_run' => $dry]];
    }

    return [true, "✓ {$type} done", null];
}

/**
 * What `cipi deploy <app> --status --json` answers: running while a deploy or
 * rollback job of the app is in flight (Deployer first, then the post-deploy
 * steps), idle otherwise, with the last run from the ledger. The demo has no
 * webhook, so a running deploy was always started by the panel.
 */
function deployStatusView(array $state, string $profile, string $app, array $a, int $tail): array
{
    $audit = $a['audit'] ?? [];
    $branch = $a['info']['branch'] ?? 'main';
    $tz = date('P');
    $iso = fn (int $t): string => date('Y-m-d\TH:i:s', $t).str_replace(':', '', $tz);

    $running = null;
    foreach ($state['jobs'] ?? [] as $job) {
        if ($job['profile'] === $profile && ! $job['finished'] && ($job['params']['app'] ?? null) === $app
            && in_array($job['type'], ['app-deploy', 'app-deploy-rollback'], true)
            && microtime(true) - $job['created'] < JOB_PENDING_SECONDS + JOB_RUNNING_SECONDS) {
            $running = $job;
        }
    }

    $last = null;
    $lastRelease = null;
    if ($audit !== []) {
        $record = end($audit);
        $release = (string) ($record['release'] ?? '?');
        $event = $record['event'] ?? 'published';
        $seed = abs(crc32($app.$release.$event));
        $seconds = match ($event) { 'failed' => 18 + $seed % 40, 'rollback' => 2 + $seed % 5, default => 34 + $seed % 80 }; // as appLogs() writes it
        $finished = strtotime((string) ($record['ts'] ?? 'now')) ?: time();
        $lastRelease = $release;
        $last = [
            'result' => $event === 'failed' ? 'failed' : 'ok',
            'kind' => $event === 'rollback' ? 'rollback' : 'deploy',
            'release' => $release, 'duration' => $seconds, 'exit' => $event === 'failed' ? 1 : 0,
            'trigger' => match ($record['origin'] ?? 'panel') { 'webhook' => 'webhook', 'cli' => 'cli', default => 'panel' },
            'branch' => $branch, 'from_release' => ctype_digit($release) && (int) $release > 1 ? (string) ((int) $release - 1) : null,
            'started_at' => $iso($finished - $seconds), 'finished_at' => $iso($finished),
        ];
    }

    $lines = $tail > 0 ? array_slice(deployLogLines($app, $a['info'], $audit), -$tail) : [];
    if ($running === null) {
        return ['app' => $app, 'state' => 'idle', 'running' => false, 'phase' => null, 'queued' => false, 'locked' => false,
            'current' => null, 'last' => $last, 'log' => "/home/{$app}/logs/deploy.log"] + ($tail > 0 ? ['tail' => $lines] : []);
    }

    $elapsed = (int) floor(microtime(true) - $running['created']);
    $postDeploy = $elapsed >= JOB_PENDING_SECONDS + JOB_RUNNING_SECONDS * 0.7;
    $t = '['.date('Y-m-d H:i:s').']';
    $trigger = $running['type'] === 'app-deploy-rollback' ? 'rollback' : 'panel';
    $live = ["{$t} ===== deploy start  app={$app} trigger={$trigger} branch={$branch} from-release=".($lastRelease ?? 'none').' =====', "{$t} task deploy:info", "{$t} task deploy:lock", "{$t} task deploy:release", "{$t} task deploy:update_code"];
    if ($postDeploy) {
        $live[] = "{$t} task deploy:symlink";
        $live[] = "{$t} [{$app}] info successfully deployed!";
        $live[] = "{$t} → Post-deploy steps (cipi.yml)...";
    }

    return ['app' => $app, 'state' => 'running', 'running' => true, 'phase' => $postDeploy ? 'post-deploy' : 'deploy', 'queued' => false, 'locked' => true,
        'current' => ['trigger' => $trigger, 'branch' => $branch, 'from_release' => $lastRelease, 'started_at' => $iso((int) $running['created']), 'elapsed' => $elapsed, 'pids' => [random_int(20000, 29999)]],
        'last' => $last, 'log' => "/home/{$app}/logs/deploy.log"] + ($tail > 0 ? ['tail' => array_slice($live, -$tail)] : []);
}

function auditRecord(array $records, string $app, string $event, string $release, string $commit): array
{
    $last = $records !== [] ? end($records) : null;

    return [
        'ts' => gmdate('Y-m-d\TH:i:s\Z'), 'app' => $app, 'event' => $event, 'release' => $release, 'commit' => $commit,
        'origin' => 'panel', 'trigger' => 'manual', 'operator' => 'admin@cipi.local', 'ip' => '203.0.113.10',
        'claimed' => ['by' => 'cipi-gui'], 'seq' => ($last['seq'] ?? 0) + 1,
        'prev_sha256' => $last ? hash('sha256', json_encode($last)) : str_repeat('0', 64),
    ];
}

function createApp(array &$s, array &$state, string $profile, array $body): array
{
    $user = (string) ($body['user'] ?? '');
    $domain = strtolower(trim((string) ($body['domain'] ?? '')));
    if (! preg_match('/^[a-z][a-z0-9]{2,31}$/', $user)) {
        throw new DemoHttpError(422, 'user must be 3-32 lowercase letters/digits, starting with a letter');
    }
    if (isset($s['apps'][$user])) {
        throw new DemoHttpError(409, "App '{$user}' already exists");
    }
    if (! preg_match('/^(\*\.)?([a-z0-9-]+\.)+[a-z]{2,}$/', $domain)) {
        throw new DemoHttpError(422, 'Invalid domain');
    }
    $node = $body['node'] ?? null;
    $custom = ! empty($body['custom']);
    if (! $custom && empty($body['repository'])) {
        throw new DemoHttpError(422, 'repository is required for Laravel and Node apps');
    }
    $php = $node ? null : (string) ($body['php'] ?? $s['php']['default']);
    if ($php !== null && ! in_array($php, array_column($s['php']['versions'], 'version'), true)) {
        throw new DemoHttpError(422, "PHP {$php} is not installed on this server");
    }

    $nodeBuild = trim((string) ($body['node_build'] ?? ''));
    if ($nodeBuild !== '') {
        if ($node || $custom) {
            throw new DemoHttpError(422, "'node_build' is for Laravel apps (Node apps take 'build'; custom apps have no build step)");
        }
        if ($err = nodeBuildError($nodeBuild)) {
            throw new DemoHttpError(422, $err);
        }
    }

    // Environment label (API 1.36+): production unless given, same rule as the CLI.
    $env = trim((string) ($body['env'] ?? 'production'));
    if (! preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', $env)) {
        throw new DemoHttpError(422, 'env must be 1-32 lowercase letters, digits, - or _, starting with a letter or digit');
    }

    $framework = $body['framework'] ?? null;
    $info = [
        'app' => $user, 'domain' => $domain, 'php' => $php, 'branch' => $body['branch'] ?? 'main', 'env' => $env,
        'repository' => $body['repository'] ?? null, 'aliases' => [], 'suspended' => false, 'basic_auth' => false,
        'custom' => $custom, 'engine' => (! $node && ! $custom) ? ($body['engine'] ?? $s['engines']['default']) : null,
        'db_at' => ! empty($body['sqlite']) ? 'sqlite' : (! empty($body['db_host']) ? 'external' : null),
        'www_redirect' => null, 'force_https' => false,
        'octane' => ! empty($body['octane']) ? 'frankenphp' : null, 'octane_port' => ! empty($body['octane']) ? 8100 + count($s['apps']) : null,
        'node' => (bool) $node, 'node_mode' => $node ?: null,
        'node_version' => $node ? ($body['node_version'] ?? defaultNode($s)) : null,
        'framework' => $framework, 'build' => $node ? ($body['build'] ?? 'npm run build') : null,
        // Same presets as `cipi app create --node --framework=…` (lib/node.sh).
        'start' => $node === 'ssr' ? ($body['start'] ?? match ($framework) {
            'next' => 'npx next start -H 127.0.0.1',
            'nuxt' => 'node .output/server/index.mjs',
            'sveltekit' => 'node build',
            'astro' => 'node ./dist/server/entry.mjs',
            default => 'npm run start',
        }) : null,
        'output' => in_array($node, ['spa', 'static'], true) ? ($body['output'] ?? 'dist') : null,
        'health_path' => $node === 'ssr' ? ($body['health_path'] ?? '/') : null,
        'docroot' => $custom ? ($body['docroot'] ?? '') : null,
        'redirect' => null, 'redirects' => [], 'proxies' => [], 'created_at' => gmdate('Y-m-d'),
    ];
    $record = [
        'info' => $info,
        'env' => (! $node && ! $custom) ? [
            'APP_NAME' => ucfirst($user), 'APP_ENV' => 'production', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_DEBUG' => 'false', 'APP_URL' => 'https://'.$domain, 'LOG_CHANNEL' => 'single',
            'DB_CONNECTION' => $info['engine'] === 'pgsql' ? 'pgsql' : 'mariadb', 'DB_DATABASE' => $user, 'DB_USERNAME' => $user,
            'DB_PASSWORD' => randomSecret(24), 'QUEUE_CONNECTION' => 'redis', 'CIPI_WEBHOOK_TOKEN' => bin2hex(random_bytes(20)),
        ] : null,
        'auth' => null,
        'deploy_config' => ['keep_releases' => 5, 'migrate' => true, 'optimize' => true, 'storage_link' => true, 'queue_restart' => true, 'horizon_terminate' => false, 'predeploy_snapshot' => false, 'node_build' => $nodeBuild, 'extra_artisan' => []],
        'audit' => [],
        'basic_auth' => ['enabled' => false, 'users' => []],
        'health' => ['enabled' => false, 'url' => null, 'expect' => null, 'state' => null, 'failcount' => 0],
    ];
    return [202, dispatchJob($state, $profile, 'app-create', ['app' => $user, 'record' => $record])];
}

// ── Views ────────────────────────────────────────────────────────────────

/**
 * App payload as the real API builds it: the list is a fixed projection without
 * `custom`; show returns the apps.json record (custom, docroot, …) plus live flags.
 */
/** `cipi server domain status --json`. */
function serverDomainView(array $s): array
{
    $base = (string) ($s['server_domain'] ?? '');
    if ($base === '') {
        return ['configured' => false, 'domain' => null, 'wildcard' => null, 'webhooks' => null, 'api_suggestion' => null, 'api_domain' => null, 'preview_pattern' => null, 'previews' => []];
    }

    return [
        'configured' => true, 'domain' => $base, 'wildcard' => '*.'.$base,
        'webhooks' => ['host' => 'webhooks.'.$base, 'url' => "https://webhooks.{$base}/<app>", 'certificate' => (bool) ($s['server_domain_cert'] ?? true), 'https' => (bool) ($s['server_domain_cert'] ?? true),
            'apps' => array_keys(array_filter($s['apps'], fn ($a) => ! empty($a['info']['repository']) && empty($a['info']['public_repository'])))],
        'api_suggestion' => 'api.'.$base, 'api_domain' => null, 'preview_pattern' => "<app>-<branch>-<random>.{$base}",
        'previews' => array_map(fn ($r) => array_intersect_key($r, array_flip(['name', 'app', 'branch', 'domain'])), previewRows($s)),
    ];
}

/** `cipi preview list [app] --json`. */
function previewRows(array $s, ?string $of = null): array
{
    $rows = [];
    foreach ($s['apps'] as $name => $a) {
        $info = $a['info'];
        if (empty($info['preview_of']) || ($of !== null && $info['preview_of'] !== $of)) {
            continue;
        }
        $rows[] = ['name' => $name, 'app' => $info['preview_of'], 'branch' => $info['branch'] ?? '', 'domain' => $info['domain'] ?? '', 'url' => 'https://'.($info['domain'] ?? ''),
            'php' => $info['php'] ?? null, 'created_at' => $info['created_at'] ?? null, 'keep' => (bool) ($info['preview_keep'] ?? false), 'auto' => (bool) ($info['webhook_auto'] ?? true),
            'webhook' => true, 'database' => empty($info['engine']) ? null : $name];
    }

    return $rows;
}

/** `cipi app webhook show <app> --json`: with a server domain Cipi answers there; without, a Laravel app needs its agent. */
function webhookView(array &$s, string $name): array
{
    $info = &$s['apps'][$name]['info'];
    $base = (string) ($s['server_domain'] ?? '');
    $laravel = empty($info['node']) && empty($info['custom']);
    $public = ! empty($info['public_repository']);
    if (empty($info['repository']) || $public) {
        return ['app' => $name, 'available' => false, 'reason' => $public ? 'A public repository that is not yours has no webhook' : 'No repository', 'mode' => 'none', 'url' => null, 'token' => null,
            'branch' => $info['branch'] ?? null, 'auto' => true, 'agent' => false, 'ready' => false, 'needs' => null, 'server_domain' => $base ?: null, 'provider' => null, 'registered' => false,
            'hook_id' => null, 'registered_url' => null, 'in_sync' => true, 'public' => $public];
    }
    // A custom PHP app has nothing of its own that answers a push: the server's domain, or no webhook.
    if (! empty($info['custom']) && empty($info['node']) && empty($info['framework']) && $base === '') {
        return ['app' => $name, 'available' => false, 'reason' => "a custom PHP app has its webhook on the server's domain, and this server has none (cipi server domain set *.example.com)", 'mode' => 'none',
            'url' => null, 'token' => null, 'branch' => $info['branch'] ?? null, 'auto' => true, 'agent' => false, 'ready' => false, 'needs' => null, 'server_domain' => null, 'provider' => null,
            'registered' => false, 'hook_id' => null, 'registered_url' => null, 'in_sync' => true, 'public' => false, 'can_enable' => false];
    }
    $info['webhook_token'] ??= bin2hex(random_bytes(20));
    $mode = $base !== '' ? 'server' : ($laravel ? 'agent' : 'app');
    $url = $mode === 'server' ? "https://webhooks.{$base}/{$name}" : 'https://'.($info['domain'] ?? '').'/cipi/webhook';

    return ['app' => $name, 'available' => true, 'reason' => null, 'mode' => $mode, 'url' => $url, 'token' => $info['webhook_token'], 'branch' => $info['branch'] ?? 'main',
        'auto' => (bool) ($info['webhook_auto'] ?? true), 'agent' => $mode === 'agent', 'ready' => true, 'needs' => null, 'server_domain' => $base ?: null, 'provider' => 'github',
        'registered' => true, 'hook_id' => '412345678', 'registered_url' => $url, 'in_sync' => true, 'public' => false, 'can_enable' => false];
}

/** `cipi db engines --json`: with `local` — false when the machine has no database server (Cipi 5.34.0+). */
function enginesView(array $s): array
{
    $installed = fn (array $e): bool => in_array($e['status'] ?? '', ['installed', 'running'], true);
    $data = $s['engines'];
    // CIPI_DEMO_NO_DB=fra1,staging: servers installed without a database server.
    if (in_array($GLOBALS['profile'] ?? '', explode(',', (string) getenv('CIPI_DEMO_NO_DB')), true)) {
        $data['engines'] = array_map(fn (array $e): array => ['status' => 'not_installed'] + $e, $data['engines']);
    }
    $data['engines'] = array_map(function (array $e) use ($installed): array {
        if ($e['engine'] === 'mariadb') {
            $e['server'] ??= 'mariadb';
        }

        return $e + ['label' => match (true) { $e['engine'] === 'pgsql' => 'PostgreSQL', ($e['server'] ?? '') === 'mysql' => 'MySQL', default => 'MariaDB' }];
    }, $data['engines']);
    $data['local'] = array_filter($data['engines'], $installed) !== [];
    // An app on SQLite or on a database elsewhere (Cipi 6.3.0+): staging is an older one.
    if (($GLOBALS['profile'] ?? '') !== 'staging') {
        $data['apps_elsewhere'] = true;
    }

    return $data;
}

/** `cipi db uninstall <name> --plan --json`: what replacing or removing a database server would do. */
function engineUninstallPlan(array $s, string $name): array
{
    $engine = $name === 'pgsql' ? 'pgsql' : 'mariadb';
    $view = enginesView($s);
    $row = null;
    $other = null;
    foreach ($view['engines'] as $e) {
        $ready = in_array($e['status'] ?? '', ['installed', 'running'], true);
        if ($e['engine'] === $engine && $ready) {
            $row = $e;
        } elseif ($e['engine'] !== $engine && $ready) {
            $other = $e['engine'];
        }
    }
    if ($row === null) {
        throw new DemoHttpError(422, ($engine === 'pgsql' ? 'PostgreSQL' : 'MariaDB').' is not installed on this server');
    }
    $server = $engine === 'pgsql' ? 'pgsql' : ($row['server'] ?? 'mariadb');
    if ($engine === 'mariadb' && $name !== $server) {
        throw new DemoHttpError(422, "Port 3306 runs {$row['label']} on this server: cipi db uninstall {$server}");
    }
    $databases = array_values(array_map(fn ($d) => $d['name'], array_filter($s['dbs'], fn ($d) => $d['engine'] === $engine)));
    $apps = [];
    foreach ($s['apps'] as $appName => $record) {
        $info = $record['info'] ?? [];
        $apps[] = ['app' => (string) $appName, 'database' => ! empty($info['node']) || ! empty($info['custom']) || empty($info['engine']) ? 'sqlite' : (($info['engine'] ?? '') === $engine ? 'local' : 'elsewhere')];
    }
    $local = array_values(array_map(fn ($a) => $a['app'], array_filter($apps, fn ($a) => $a['database'] === 'local')));
    $default = ($view['default'] ?? null) === $engine;

    return [
        'engine' => $engine, 'server' => $server, 'label' => $row['label'], 'default' => $default, 'answers' => true,
        'databases' => $databases, 'registry' => $databases, 'apps' => $apps, 'apps_local' => $local,
        'apps_elsewhere' => array_values(array_map(fn ($a) => $a['app'], array_filter($apps, fn ($a) => $a['database'] !== 'local'))),
        'switch' => $engine === 'pgsql' ? null : ['to' => $server === 'mysql' ? 'mariadb' : 'mysql', 'label' => $server === 'mysql' ? 'MariaDB' : 'MySQL', 'possible' => $databases === [] && $local === []],
        'remove' => ['needs_force' => $local !== [], 'default_after' => ! $default ? ($view['default'] ?? null) : $other, 'engines_after' => $other !== null ? [$other] : []],
    ];
}

/** `cipi app deploy-key <app> --json`: the key the app reads its repository with, and whether the forge has it. */
function deployKeyView(array &$s, string $name): array
{
    $info = &$s['apps'][$name]['info'];
    $repository = (string) ($info['repository'] ?? '');
    $public = ! empty($info['public_repository']);
    $needed = $repository !== '' && ! $public;
    $github = str_contains($repository, 'github.com');
    $seed = hash('sha256', $name.($info['deploy_key_seed'] ?? ''), true);
    $registered = $needed && $github && empty($info['deploy_key_manual']);

    return [
        'app' => $name,
        'public_key' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI'.substr(base64_encode($seed), 0, 43)." {$name}@cipi",
        'type' => 'ed25519', 'fingerprint' => 'SHA256:'.rtrim(base64_encode(hash('sha256', $seed, true)), '='),
        'repository' => $repository !== '' ? $repository : null, 'branch' => $info['branch'] ?? null, 'public_repository' => $public, 'needed' => $needed,
        'provider' => $github ? 'github' : null, 'provider_label' => $github ? 'GitHub' : null, 'token' => $github, 'registered' => $registered,
        'key_id' => $registered ? '100'.(crc32($name) % 900 + 100) : null, 'title' => "cipi:{$name}",
        'where' => ! $needed ? [] : [$github ? 'GitHub: repository → Settings → Deploy keys → Add deploy key' : 'Your Git server: add it to the repository as a read-only deploy key'],
    ];
}

function publicApp(array $info, bool $show): array
{
    $keys = ['app', 'domain', 'php', 'branch', 'env', 'repository', 'aliases', 'engine', 'octane', 'octane_port', 'node', 'node_mode', 'node_version', 'framework', 'www_redirect', 'redirect', 'redirects', 'proxies', 'force_https', 'suspended', 'basic_auth', 'created_at'];
    if ($show) {
        $keys = array_merge($keys, ['custom', 'docroot', 'horizon']);
    }
    $out = [];
    foreach ($keys as $key) {
        $out[$key] = $info[$key] ?? null;
    }
    $out['user'] = $out['app']; // the Linux user of an app is named after it
    $out['preview_of'] = $info['preview_of'] ?? null;
    $out['public_repository'] = ! empty($info['public_repository']);
    $out['webhook_auto'] = (bool) ($info['webhook_auto'] ?? true);
    $out['db_at'] = $info['db_at'] ?? null;
    $out['marketplace'] = $info['marketplace'] ?? null;
    $out['php'] ??= '';
    $out['branch'] ??= '';
    $out['env'] ??= 'production';
    $out['repository'] ??= '';
    if ($show && empty($info['custom'])) {
        unset($out['custom'], $out['docroot']);
    }

    return $out;
}

/**
 * The paths an app keeps out of its cache, as the server keeps them — or the
 * 422 it answers to what is not one.
 *
 * @return list<string>
 */
function pageCacheExclude(array $paths): array
{
    if (count($paths) > 50) {
        throw new DemoHttpError(422, 'exclude: 50 paths at most — one with a * covers many (/shop/*)');
    }
    $out = [];
    foreach ($paths as $path) {
        if (! is_string($path) || preg_match('#^/?[A-Za-z0-9._~%/*-]{1,127}$#', $path) !== 1) {
            throw new DemoHttpError(422, 'exclude: a path is letters, digits, . _ ~ % - / and * for anything (/cart*, /feed, /shop/*/reviews), 128 characters at most');
        }
        $path = (string) preg_replace('/\*{2,}/', '*', '/'.ltrim($path, '/'));
        if ($path === '/*') {
            throw new DemoHttpError(422, 'exclude: /* is every page — turn the cache off instead');
        }
        if (! in_array($path, $out, true)) {
            $out[] = $path;
        }
    }

    return $out;
}

/** The cookies of its own an app keeps out of its cache, with `cipi cache`'s rule: a name, or the start of one with a * at its end. */
function pageCacheCookies(array $names): array
{
    if (count($names) > 20) {
        throw new DemoHttpError(422, 'cookies: 20 names at most — one with a * covers many (pll_*)');
    }
    $out = [];
    foreach ($names as $name) {
        if (! is_string($name) || preg_match('/^[A-Za-z0-9_-]{1,64}\*?$/', $name) !== 1) {
            throw new DemoHttpError(422, 'cookies: a name is letters, digits, _ and -, 64 characters at most, with a * at its end for every name that starts so (pll_*)');
        }
        if (! in_array(strtolower($name), array_map('strtolower', $out), true)) {
            $out[] = $name;
        }
    }

    return $out;
}

/** The settings `cipi ini` writes: key => [type, description, PHP's own default]. */
function demoIniCatalog(): array
{
    return [
        'memory_limit' => ['size', 'Memory a single request may allocate', '128M'],
        'upload_max_filesize' => ['size', 'Largest accepted uploaded file', '2M'],
        'post_max_size' => ['size', 'Largest POST body (must be >= upload_max_filesize)', '8M'],
        'max_execution_time' => ['int', 'Seconds a request may run', '30'],
        'max_input_time' => ['int', 'Seconds spent parsing request input', '60'],
        'max_input_vars' => ['int', 'Maximum input variables per request', '1000'],
        'max_file_uploads' => ['int', 'Maximum files in a single upload', '20'],
        'default_socket_timeout' => ['int', 'Default timeout for socket streams', '60'],
        'date.timezone' => ['tz', 'Default timezone', 'UTC'],
        'display_errors' => ['flag', 'Print errors in the response (keep Off in production)', 'Off'],
        'log_errors' => ['flag', 'Write errors to the error log', 'On'],
        'output_buffering' => ['int', 'Output buffer size in bytes (0 = off)', '4096'],
        'zlib.output_compression' => ['flag', 'gzip output from PHP itself', 'Off'],
        'session.gc_maxlifetime' => ['int', 'Session lifetime in seconds', '1440'],
        'realpath_cache_size' => ['size', 'Realpath cache size', '4096K'],
        'realpath_cache_ttl' => ['int', 'Realpath cache lifetime in seconds', '120'],
        'expose_php' => ['flag', 'Advertise PHP in the X-Powered-By header', 'On'],
        'opcache.enable' => ['flag', 'Enable OPcache', 'On'],
        'opcache.enable_cli' => ['flag', 'Enable OPcache for the CLI SAPI', 'Off'],
        'opcache.memory_consumption' => ['int', 'OPcache memory in megabytes', '128'],
        'opcache.interned_strings_buffer' => ['int', 'OPcache interned strings buffer in megabytes', '8'],
        'opcache.max_accelerated_files' => ['int', 'Maximum files OPcache keeps', '10000'],
        'opcache.validate_timestamps' => ['flag', 'Re-check files for changes (Off in production)', 'On'],
        'opcache.revalidate_freq' => ['int', 'Seconds between timestamp checks', '2'],
        'opcache.jit' => ['jit', 'JIT mode (off, tracing, function, or a 4-digit spec)', 'disable'],
        'opcache.jit_buffer_size' => ['size', 'JIT buffer size', '64M'],
    ];
}

/** What `cipi ini list [--app=<app>] --json` answers: each setting with its value and who set it. */
function demoIniView(array $s, ?string $app): array
{
    $server = (array) ($s['php_ini'] ?? []);
    $info = $app !== null ? (array) ($s['apps'][$app]['info'] ?? []) : [];
    $own = (array) ($info['ini'] ?? []);
    $settings = [];
    foreach (demoIniCatalog() as $key => [$type, $description, $default]) {
        [$value, $source] = match (true) {
            isset($server[$key]) => [$server[$key], 'server'],
            isset(DEMO_INI_CIPI[$key]) => [DEMO_INI_CIPI[$key], 'cipi'],
            default => [$default, 'default'],
        };
        $row = ['key' => $key, 'type' => $type, 'description' => $description];
        $settings[] = $app === null
            ? $row + ['value' => $value, 'source' => $source, 'set' => isset($server[$key])]
            : $row + ['value' => $own[$key] ?? $value, 'source' => isset($own[$key]) ? 'app' : $source, 'set' => isset($own[$key]), 'server_value' => $value];
    }
    $versions = array_values(array_column((array) ($s['php']['versions'] ?? []), 'version'));

    return [
        'scope' => $app === null ? 'server' : 'app', 'app' => $app,
        'php' => $app === null ? (string) ($s['php']['default'] ?? end($versions)) : (string) ($info['php'] ?? ''),
        'versions' => $versions, 'fpm' => $app === null || empty($info['octane']), 'settings' => $settings,
    ];
}

/** key => value pairs as `cipi ini set` takes them: a setting of the catalog, a value of its type. */
function demoIniSettings(mixed $settings): array
{
    if (! is_array($settings) || $settings === []) {
        throw new DemoHttpError(422, 'settings: an object of setting => value, one at least');
    }
    $catalog = demoIniCatalog();
    $out = [];
    foreach ($settings as $key => $value) {
        if (! is_string($key) || ! isset($catalog[$key])) {
            throw new DemoHttpError(422, "settings: '".(is_string($key) ? $key : '?')."' is not a setting Cipi writes (GET /php/ini/keys)");
        }
        $value = is_scalar($value) ? trim((string) $value) : '';
        $ok = match ($catalog[$key][0]) {
            'size' => preg_match('/^(-1|[0-9]+[KkMmGg]?)$/', $value) === 1,
            'int' => preg_match('/^-?[0-9]+$/', $value) === 1,
            'flag' => in_array(strtolower($value), ['on', 'off', '1', '0', 'true', 'false', 'yes', 'no'], true),
            'tz' => in_array($value, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true),
            default => preg_match('/^(off|on|disable|tracing|function|[0-9]{4})$/i', $value) === 1,
        };
        if (! $ok) {
            throw new DemoHttpError(422, "settings: '{$value}' is not a value {$key} takes");
        }
        $out[$key] = $catalog[$key][0] === 'flag' ? (in_array(strtolower($value), ['on', '1', 'true', 'yes'], true) ? 'On' : 'Off') : $value;
    }

    return $out;
}

/** The names `cipi ini unset` takes: settings of the catalog. */
function demoIniKeys(mixed $keys): array
{
    $keys = is_string($keys) ? [$keys] : $keys;
    if (! is_array($keys) || $keys === []) {
        throw new DemoHttpError(422, 'keys: a list of settings, one at least');
    }
    foreach ($keys as $key) {
        if (! is_string($key) || ! isset(demoIniCatalog()[$key])) {
            throw new DemoHttpError(422, 'keys: not a setting Cipi writes (GET /php/ini/keys)');
        }
    }

    return array_values(array_unique($keys));
}

/** A php.ini size in bytes; -1 is no limit. */
function demoIniBytes(string $size): int
{
    if ($size === '-1' || preg_match('/^([0-9]+)([KkMmGg]?)$/', $size, $m) !== 1) {
        return -1;
    }

    return (int) $m[1] * ['' => 1, 'k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower($m[2])];
}

/** `cipi nginx real-ip sources --json`. */
function demoRealIpSources(): array
{
    return [
        ['id' => 'cloudflare', 'kind' => 'cdn', 'header' => 'CF-Connecting-IP', 'label' => 'Cloudflare (proxy or tunnel)'],
        ['id' => 'proxy', 'kind' => 'proxy', 'header' => 'X-Forwarded-For', 'label' => 'A proxy or load balancer of your own'],
        ['id' => 'tunnel', 'kind' => 'tunnel', 'header' => 'X-Forwarded-For', 'label' => "A tunnel's agent on this server (ngrok, Tailscale Funnel, frp)"],
        ['id' => 'fastly', 'kind' => 'cdn', 'header' => 'Fastly-Client-IP', 'label' => 'Fastly'],
        ['id' => 'bunny', 'kind' => 'cdn', 'header' => 'X-Real-IP', 'label' => 'bunny.net'],
        ['id' => 'cloudfront', 'kind' => 'cdn', 'header' => 'X-Forwarded-For', 'label' => 'Amazon CloudFront'],
        ['id' => 'url', 'kind' => 'cdn', 'header' => 'X-Forwarded-For', 'label' => 'Addresses from a list of your own (a URL)'],
        ['id' => 'proxy-protocol', 'kind' => 'proxy', 'header' => 'proxy_protocol', 'label' => 'PROXY protocol (a tunnel or balancer that forwards TCP)'],
    ];
}

/** What `cipi cache <app> status --json` answers; the pages on disk grow with the minutes since the cache was emptied. */
function pageCacheView(string $name, array $info, array $s = []): array
{
    $cache = ($info['page_cache'] ?? []) + ['enabled' => false, 'ttl' => '10m', 'size' => '256m', 'clear_on_deploy' => true, 'exclude' => [], 'files' => 0, 'since' => time() - 5400, 'storage' => 'disk'];
    $node = ! empty($info['node']);
    $files = $cache['enabled'] ? min(1800, (int) $cache['files'] + (int) ((time() - (int) $cache['since']) / 20)) : 0;
    $seconds = (int) $cache['ttl'] * ['s' => 1, 'm' => 60, 'h' => 3600, 'd' => 86400][substr((string) $cache['ttl'], -1)];

    return [
        'app' => $name, 'supported' => ! $node, 'kind' => $node ? null : (! empty($info['octane']) ? 'proxy' : 'fastcgi'),
        'enabled' => (bool) $cache['enabled'], 'active' => $cache['enabled'] && empty($info['suspended']),
        'ttl' => $cache['ttl'], 'ttl_seconds' => $seconds, 'size' => $cache['size'], 'clear_on_deploy' => (bool) $cache['clear_on_deploy'],
        'exclude' => array_values((array) $cache['exclude']), 'exclude_max' => 50,
        'cookies' => array_values((array) ($cache['cookies'] ?? [])), 'cookies_max' => 20,
        'storage' => (string) $cache['storage'], 'in_memory' => $cache['enabled'] && $cache['storage'] === 'memory',
        'memory' => ['tmpfs_mb' => demoTmpfsMb((string) $cache['size']), 'ram_mb' => DEMO_RAM_MB, 'share_percent' => 25, 'limit_mb' => DEMO_RAM_MB / 4, 'others_mb' => demoMemoryCommitted($s, $name, 'page')],
        'files' => $files, 'bytes' => $files * 41800, 'path' => "/var/cache/nginx/cipi/{$name}",
        'suspended' => ! empty($info['suspended']), 'clear_command' => "sudo /usr/local/bin/cipi-cache-clear {$name}",
    ] + (($GLOBALS['profile'] ?? null) === 'staging' ? [] : [
        // Cipi 6: the app's own tracking parameters, and warming after a purge or a deploy.
        'params' => array_values((array) ($cache['params'] ?? ($name === 'shop' ? ['ref', 'mc_eid'] : []))), 'params_max' => 20,
        'warm' => (bool) ($cache['warm'] ?? $name === 'shop'), 'warm_max' => (int) ($cache['warm_max'] ?? 30),
    ]);
}

/** The tmpfs a page cache of this size takes in memory: the size and a quarter more, 32 MB at least. */
function demoTmpfsMb(string $size): int
{
    $mb = preg_match('/^([1-9][0-9]{0,5})(m|g)$/', $size, $m) === 1 ? (int) $m[1] * ($m[2] === 'g' ? 1024 : 1) : 0;

    return $mb === 0 ? 0 : $mb + max(intdiv($mb, 4), 32);
}

/** MB the caches of the other apps keep in memory (and this app's of the other kind). */
function demoMemoryCommitted(array $s, string $skip, string $kind): int
{
    $total = 0;
    foreach ((array) ($s['apps'] ?? []) as $name => $a) {
        $info = (array) ($a['info'] ?? []);
        $pc = (array) ($info['page_cache'] ?? []);
        $oc = (array) ($info['object_cache'] ?? []);
        if (! empty($pc['enabled']) && ($pc['storage'] ?? 'disk') === 'memory' && ! ($name === $skip && $kind === 'page')) {
            $total += demoTmpfsMb((string) ($pc['size'] ?? '256m'));
        }
        if (! empty($oc['enabled']) && ! ($name === $skip && $kind === 'object')) {
            $total += (int) ($oc['memory'] ?? 64) * (str_ends_with((string) ($oc['memory'] ?? ''), 'gb') ? 1024 : 1);
        }
    }

    return $total;
}

/** What `cipi cache <app> object status --json` answers: no password, ever. */
function objectCacheView(array $s, string $name, array $info): array
{
    $custom = ! empty($info['custom']) && empty($info['node']);
    $oc = ($info['object_cache'] ?? []) + ['enabled' => false, 'memory' => '64mb', 'since' => time()];
    $on = $custom && ! empty($oc['enabled']);
    $age = max(0, time() - (int) $oc['since']);
    $keys = $on ? min(4800, 120 + intdiv($age, 3)) : null;
    $hits = $on ? 40 * $age + 900 : null;
    $misses = $on ? 3 * $age + 400 : null;
    // The drop-in: WordPress has it once the cache has been on for a minute (someone pressed Enable).
    $dropin = $on && $age > 60 ? 'redis-cache' : 'none';
    $memMb = (int) $oc['memory'] * (str_ends_with((string) $oc['memory'], 'gb') ? 1024 : 1);

    return [
        'app' => $name, 'supported' => $custom, 'wordpress' => $custom, 'enabled' => $on,
        'memory' => (string) $oc['memory'], 'memory_mb' => $memMb,
        'ready' => $on && $dropin === 'redis-cache',
        'config' => ['path' => $custom ? "/home/{$name}/htdocs/".(! empty($info['docroot']) ? trim((string) $info['docroot'], '/').'/' : '').'wp-config.php' : null, 'state' => $on ? 'on' : 'none', 'conflict' => null],
        'dropin' => $dropin, 'plugin' => 'redis-cache',
        'instance' => $on ? 'running' : null, 'port' => $on ? 6410 : null,
        'used_memory' => $on ? sprintf('%.2fM', $keys * 0.0021) : null, 'used_bytes' => $on ? (int) ($keys * 2200) : null,
        'keys' => $keys, 'hits' => $hits, 'misses' => $misses, 'evicted' => $on ? 0 : null,
        'hit_ratio' => $on && ($hits + $misses) > 0 ? round($hits * 100 / ($hits + $misses), 1) : null,
        'ram' => ['ram_mb' => DEMO_RAM_MB, 'share_percent' => 25, 'limit_mb' => DEMO_RAM_MB / 4, 'others_mb' => demoMemoryCommitted($s, $name, 'object')],
        'flush_command' => "sudo cipi cache {$name} object flush",
    ];
}

/** What `cipi frankenphp php <app> --json` answers. An app whose build carries a newer PHP than the rest shows the mismatch. */
function octaneView(string $name, array $info): array
{
    $php = (string) ($info['php'] ?? '8.5');
    $octanePhp = (string) ($info['octane_php'] ?? '8.6.0');
    $minor = implode('.', array_slice(explode('.', $octanePhp), 0, 2));
    $mismatch = $minor !== $php;

    return [
        'app' => $name, 'php' => $php, 'octane_php' => $octanePhp,
        'build' => '1.14.0-php'.$octanePhp.'-'.substr(sha1($minor), 0, 8), 'frankenphp' => '1.14.0',
        'state' => $mismatch ? 'mismatch' : 'ok', 'restart_pending' => false,
        'available_php' => array_values(array_unique([$php, $minor])),
        'fix' => $mismatch ? ['command' => "cipi frankenphp php {$name} {$php}", 'why' => "a FrankenPHP build with PHP {$php} is on this server"] : null,
    ];
}

/** What `cipi valkey list --json` answers, with the API's `shared` and `isolated`. Laravel apps only. */
function valkeyView(array $s): array
{
    $apps = [];
    $own = 0;
    foreach ($s['apps'] as $name => $a) {
        if (! empty($a['info']['node']) || ! empty($a['info']['custom'])) {
            continue;
        }
        $uses = $s['valkey'][$name] ?? 'shared';
        $own += $uses === 'own' ? 1 : 0;
        $apps[] = [
            'app' => $name, 'uses' => $uses,
            'port' => $uses === 'own' ? 6400 + $own : null, 'instance' => $uses === 'own' ? 'running' : null,
            'memory' => $uses === 'own' ? number_format(1.2 + (crc32($name) % 900) / 100, 2).'M' : null,
            'keys' => $uses === 'own' ? 180 + (crc32($name) % 900) : null,
        ];
    }

    return [
        'shared_port' => 6379, 'apps' => $apps,
        'shared' => array_values(array_map(fn ($a) => $a['app'], array_filter($apps, fn ($a) => $a['uses'] === 'shared'))),
        'isolated' => $own,
    ];
}

function nginxView(string $name, array $info): array
{
    $config = (string) ($info['nginx'] ?? '');

    return ['app' => $name, 'config' => $config, 'bytes' => strlen($config), 'max_bytes' => 32768, 'active' => $config !== '' && empty($info['suspended']), 'suspended' => ! empty($info['suspended'])];
}

function wwwStatus(string $name, array $info): array
{
    $domain = $info['domain'];
    $apex = preg_replace('/^www\./', '', $domain);

    return ['app' => $name, 'primary' => $domain, 'apex' => $apex, 'www' => 'www.'.$apex, 'redirect' => $info['www_redirect']];
}

function redirectsView(string $name, array $info): array
{
    return ['app' => $name, 'redirect' => $info['redirect'], 'redirects' => $info['redirects']];
}

/**
 * `cipi yml plan <app> --json`; a release without the file has only the auto flag.
 * `env` (API 1.36+) is the app's environment label: the server reads cipi-<env>.yml
 * first and falls back to cipi.yml.
 */
/**
 * `cipi ssl custom <app> --json`, as the API answers it: what the certificate
 * is, never the certificate or its key.
 *
 * @param  array{names: list<string>, issuer: string, from: int, until: int, chain: int, fingerprint: string}|null  $cert
 */
function customCertView(string $name, ?array $cert): array
{
    if ($cert === null) {
        return ['app' => $name, 'installed' => false, 'active' => false, 'names' => [], 'subject' => null, 'issuer' => null, 'self_signed' => false,
            'not_before' => null, 'not_after' => null, 'expires_at' => null, 'days_left' => null, 'chain_length' => 0, 'fingerprint_sha256' => null];
    }

    return [
        'app' => $name, 'installed' => true, 'active' => true, 'names' => $cert['names'], 'subject' => 'CN='.($cert['names'][0] ?? $name), 'issuer' => $cert['issuer'], 'self_signed' => false,
        'not_before' => gmdate('M j H:i:s Y', $cert['from']).' GMT', 'not_after' => gmdate('M j H:i:s Y', $cert['until']).' GMT', 'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $cert['until']),
        'days_left' => (int) ceil(($cert['until'] - time()) / 86400), 'chain_length' => $cert['chain'], 'fingerprint_sha256' => $cert['fingerprint'],
    ];
}

function ymlView(string $name, ?array $yml, string $env = 'production'): array
{
    $file = $yml['file'] ?? null;
    $valid = $file === null ? null : (bool) ($yml['valid'] ?? true);
    $changes = array_map(fn ($c) => ['kind' => $c['kind'], 'summary' => $c['summary']], $file !== null && $valid ? $yml['changes'] : []);
    $blockers = $file !== null && $valid ? $yml['blockers'] : [];

    return [
        'app' => $name, 'env' => $env, 'file' => $file, 'auto' => (bool) ($yml['auto'] ?? false), 'valid' => $valid,
        'in_sync' => $valid ? $changes === [] && $blockers === [] : null,
        'errors' => $file !== null ? $yml['errors'] : [], 'warnings' => $file !== null ? $yml['warnings'] : [],
        'changes' => $changes, 'blockers' => $blockers, 'notes' => $file !== null && $valid ? $yml['notes'] : [],
    ];
}

/** `cipi yml apply <app> --yes`: [ok, output, result] like the API job; applied changes leave the plan. */
function ymlApply(array &$a, string $app): array
{
    $yml = $a['yml'] ?? null;
    $result = fn (string $outcome, array $extra = []): array => array_merge(
        ['app' => $app, 'outcome' => $outcome, 'applied' => 0, 'failed' => 0, 'failures' => [], 'blockers' => [], 'errors' => []],
        $extra,
    );

    if (($yml['file'] ?? null) === null) {
        return [false, "[ERROR] No cipi.yml found for '{$app}'.\n  Looked in: /home/{$app}/current/cipi.yml, current/cipi.yaml, htdocs/cipi.yml, shared/cipi.yml", $result('no-file', ['errors' => ["No cipi.yml found for '{$app}'"]])];
    }
    if (! $yml['valid']) {
        return [false, "→ Validating {$yml['file']}...\n".implode("\n", array_map(fn ($e) => "  ✗ {$e}", $yml['errors']))."\n[ERROR] cipi.yml is not valid — nothing was applied", $result('invalid', ['errors' => $yml['errors']])];
    }
    if ($yml['blockers'] !== []) {
        return [false, "Blocking:\n".implode("\n", array_map(fn ($b) => "  ✗ {$b}", $yml['blockers']))."\n[ERROR] Nothing was applied — resolve the blocking items above first.", $result('blocked', ['blockers' => $yml['blockers']])];
    }
    if ($yml['changes'] === []) {
        return [true, '✓ Nothing to do — the server already matches cipi.yml', $result('unchanged')];
    }

    $lines = ["→ Applying {$yml['file']} to '{$app}'..."];
    $failures = [];
    $kept = [];
    foreach ($yml['changes'] as $change) {
        if (! empty($change['fails'])) {
            $failures[] = $change['summary'];
            $kept[] = $change;
            $lines[] = "[ERROR]   failed: {$change['summary']}";
        } else {
            $lines[] = "  ✓ {$change['summary']}";
        }
    }
    $applied = count($yml['changes']) - count($failures);
    $a['yml']['changes'] = $kept;
    $lines[] = '';

    if ($failures === []) {
        $lines[] = "✓ Applied {$applied} change(s) from cipi.yml";

        return [true, implode("\n", $lines), $result('applied', ['applied' => $applied])];
    }

    // The demo lets a failed change through on the next apply.
    foreach ($a['yml']['changes'] as &$change) {
        unset($change['fails']);
    }
    unset($change);
    $lines[] = '[ERROR] Applied '.$applied.' change(s), '.count($failures).' failed';

    return [false, implode("\n", $lines), $result('partial', ['applied' => $applied, 'failed' => count($failures), 'failures' => $failures])];
}

function appLogs(string $name, array $info, array $query, array $audit = []): array
{
    $type = $query['type'] ?? 'all';
    $page = max(1, (int) ($query['page'] ?? 1));
    $perPage = max(1, min(1000, (int) ($query['per_page'] ?? 50)));
    $isLaravel = empty($info['node']) && empty($info['custom']);
    $isSsr = ($info['node_mode'] ?? null) === 'ssr';
    $available = match (true) {
        $isLaravel => ['nginx', 'php', 'laravel', 'worker', 'deploy'],
        ! empty($info['node']) => $isSsr ? ['nginx', 'worker', 'deploy'] : ['nginx', 'deploy'],
        default => ['nginx', 'php'],
    };

    $sources = [
        'nginx' => ["/home/{$name}/logs/nginx-access.log", 'nginxLine', 1840],
        'php' => ["/home/{$name}/logs/php-fpm-error.log", 'phpLine', 46],
        'laravel' => ["/home/{$name}/shared/storage/logs/laravel.log", 'laravelLine', 312],
        'worker' => $isSsr ? ["/home/{$name}/logs/node-ssr.log", 'nodeLine', 640] : ["/home/{$name}/logs/worker-default.log", 'workerLine', 2210],
        'deploy' => ["/home/{$name}/logs/deploy.log", 'deployLine', 388],
    ];

    // The deploy log follows the ledger: one block per record, closed by the
    // banner Cipi 5.6 writes ("===== deploy OK  app=x release=N duration=54s exit=0").
    if ($audit !== []) {
        $deployLog = deployLogLines($name, $info, $audit);
        $sources['deploy'] = ["/home/{$name}/logs/deploy.log", fn (string $n, array $i, int $index): string => $deployLog[count($deployLog) - 1 - $index], count($deployLog)];
    }

    $files = [];
    foreach ($sources as $kind => [$file, $gen, $total]) {
        if (! in_array($kind, $available, true) || ($type !== 'all' && $type !== $kind)) {
            continue;
        }
        $n = $type === 'all' ? min($perPage, 12) : $perPage;
        $pages = (int) ceil($total / $n);
        $lines = [];
        $offset = ($page - 1) * $n;
        for ($i = $n - 1; $i >= 0; $i--) {
            $index = $offset + $i;
            if ($index >= $total) {
                continue;
            }
            $lines[] = $gen($name, $info, $index);
        }
        $files[] = ['path' => $file, 'total_lines' => $total, 'page' => $page, 'per_page' => $n, 'total_pages' => $pages, 'lines' => $lines];
    }

    return ['app' => $name, 'type' => $type, 'page' => $page, 'per_page' => $perPage, 'available_types' => $available, 'app_log' => $isLaravel ? 'laravel' : null, 'files' => $files, 'warnings' => []];
}

function seededPick(array $items, int $seed): mixed
{
    return $items[abs(crc32((string) $seed)) % count($items)];
}

function nginxLine(string $app, array $info, int $i): string
{
    $paths = ['/', '/products/espresso-machine', '/cart', '/api/v1/cart/items', '/checkout', '/build/assets/app-4f2c1b.js', '/collections/sale', '/up', '/account/orders', '/search?q=grinder', '/favicon.ico', '/livewire/update'];
    $ips = ['203.0.113.51', '198.51.100.23', '192.0.2.144', '203.0.113.9', '198.51.100.201', '192.0.2.77'];
    $agents = ['Mozilla/5.0 (Macintosh; Intel Mac OS X 15_6) AppleWebKit/605.1.15 Version/26.0 Safari/605.1.15', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/141.0.0.0 Safari/537.36', 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_0 like Mac OS X) Mobile/15E148', 'Cipi-Healthcheck/1.0'];
    $path = seededPick($paths, $i);
    $status = $path === '/checkout' && $i % 23 === 0 ? 502 : ($path === '/favicon.ico' ? 304 : ($i % 31 === 0 ? 404 : 200));
    $time = gmdate('d/M/Y:H:i:s', time() - $i * 7).' +0000';
    $method = str_starts_with($path, '/api') || $path === '/livewire/update' ? 'POST' : 'GET';

    return seededPick($ips, $i * 3).' - - ['.$time.'] "'.$method.' '.$path.' HTTP/2.0" '.$status.' '.(1200 + ($i * 937) % 48000).' "https://'.$info['domain'].'/" "'.seededPick($agents, $i * 7).'"';
}

function phpLine(string $app, array $info, int $i): string
{
    $msgs = ['NOTICE: [pool '.$app.'] child '.(41000 + $i).' started', 'WARNING: [pool '.$app.'] server reached pm.max_children setting (12), consider raising it', 'NOTICE: [pool '.$app.'] child '.(40990 + $i).' exited with code 0 after 3600.012s'];

    return '['.gmdate('d-M-Y H:i:s', time() - $i * 1800).'] '.seededPick($msgs, $i);
}

function laravelLine(string $app, array $info, int $i): string
{
    $at = '['.gmdate('Y-m-d H:i:s', time() - $i * 600).'] production.';
    $entries = [
        'INFO: Order #'.(48210 - $i).' paid {"amount":"129.00","currency":"EUR","gateway":"stripe"}',
        'INFO: Scout index products synced {"documents":1834,"ms":412}',
        'WARNING: Slow query (1240 ms) {"sql":"select * from `orders` where `status` = ? order by `created_at` desc"}',
        'ERROR: cURL error 28: Operation timed out after 10001 milliseconds (see https://curl.haxx.se/libcurl/c/libcurl-errors.html) for https://api.shipping.example.net/v2/rates {"exception":"[object] (GuzzleHttp\\\\Exception\\\\ConnectException(code: 0))"}',
        'INFO: Newsletter queued {"recipients":312}',
        'INFO: User logged in {"user_id":'.(900 + $i % 80).'}',
    ];

    return $at.seededPick($entries, $i);
}

function workerLine(string $app, array $info, int $i): string
{
    $jobs = ['App\\Jobs\\SendOrderConfirmation', 'App\\Jobs\\SyncInventory', 'Laravel\\Scout\\Jobs\\MakeSearchable', 'App\\Jobs\\GenerateInvoicePdf', 'Illuminate\\Notifications\\SendQueuedNotifications'];
    $time = gmdate('Y-m-d H:i:s', time() - $i * 45);
    $job = seededPick($jobs, $i);

    return $i % 2 === 0 ? "  {$time} {$job} ............ ".(40 + ($i * 37) % 900).'ms DONE' : "  {$time} {$job} ............ RUNNING";
}

/**
 * The whole deploy log of an app, oldest line first, from its audit ledger: the
 * start banner, Deployer's tasks and the end banner with how long it took. A
 * failed deploy's banner names the release that stayed current, as on a real
 * server; a rollback's the release it went back to.
 *
 * @return list<string>
 */
function deployLogLines(string $app, array $info, array $audit): array
{
    $lines = [];
    $current = null;
    $branch = $info['branch'] ?? 'main';
    $isNode = ! empty($info['node']);

    foreach ($audit as $record) {
        $event = $record['event'] ?? 'published';
        $release = (string) ($record['release'] ?? '?');
        $at = strtotime((string) ($record['ts'] ?? 'now')) ?: time();
        $seed = abs(crc32($app.$release.$event));
        $seconds = match ($event) {
            'failed' => 18 + $seed % 40,
            'rollback' => 2 + $seed % 5,
            default => 34 + $seed % 80,
        };
        $t = fn (int $offset): string => '['.gmdate('Y-m-d H:i:s', $at - $seconds + $offset).']';
        $trigger = match ($record['origin'] ?? 'webhook') { 'webhook' => 'webhook', 'cli' => 'cli', default => 'panel' };

        if ($event === 'rollback') {
            $lines[] = "{$t(0)} ===== deploy start  app={$app} trigger=rollback branch={$branch} from-release=".($current ?? '?').' =====';
            $lines[] = "{$t(1)} task rollback";
            $lines[] = "{$t($seconds)} [{$app}] info rolled back to release {$release}";
            $lines[] = "{$t($seconds)} ===== deploy ROLLBACK OK  app={$app} release={$release} duration={$seconds}s exit=0 =====";
            $lines[] = '';
            $current = $release;

            continue;
        }

        $lines[] = "{$t(0)} ===== deploy start  app={$app} trigger={$trigger} branch={$branch} from-release=".($current ?? 'none').' =====';
        $lines[] = "{$t(1)} task deploy:info";
        $lines[] = "{$t(1)} [{$app}] info deploying {$branch} (release {$release})";
        $steps = $isNode
            ? ['deploy:setup', 'deploy:lock', 'deploy:release', 'deploy:update_code', 'node:install', 'node:build', 'deploy:symlink', 'deploy:unlock', 'deploy:cleanup']
            : ['deploy:setup', 'deploy:lock', 'deploy:release', 'deploy:update_code', 'deploy:shared', 'deploy:writable', 'deploy:vendors', 'artisan:storage:link', 'artisan:optimize', 'artisan:migrate', 'deploy:symlink', 'artisan:queue:restart', 'deploy:unlock', 'deploy:cleanup'];
        $failAt = $event === 'failed' ? ($isNode ? 'node:build' : 'deploy:vendors') : null;
        $n = count($steps);
        foreach ($steps as $i => $step) {
            $offset = (int) round($seconds * ($i + 1) / ($n + 1));
            $lines[] = "{$t($offset)} task {$step}";
            if ($step === $failAt) {
                $lines[] = $isNode
                    ? "{$t($offset)} [{$app}] error Command failed with exit code 1: npm run build"
                    : "{$t($offset)} [{$app}] error Your requirements could not be resolved to an installable set of packages.";
                $lines[] = "{$t($seconds)} task deploy:failed";
                $lines[] = "{$t($seconds)} task deploy:unlock";

                break;
            }
        }

        if ($event === 'failed') {
            $lines[] = "{$t($seconds)} ===== deploy FAILED  app={$app} release=".($current ?? '?')." duration={$seconds}s exit=1 =====";
        } else {
            $lines[] = "{$t($seconds)} [{$app}] info successfully deployed!";
            $lines[] = "{$t($seconds)} ===== deploy OK  app={$app} release={$release} duration={$seconds}s exit=0 =====";
            $current = $release;
        }
        $lines[] = '';
    }

    return $lines;
}

function deployLine(string $app, array $info, int $i): string
{
    $steps = ['task deploy:info', 'task deploy:setup', 'task deploy:lock', 'task deploy:release', 'task deploy:update_code', 'task deploy:shared', 'task deploy:vendors', 'task artisan:migrate', 'task deploy:symlink', 'task deploy:unlock', "[{$app}] info successfully deployed!"];

    return '['.gmdate('Y-m-d H:i:s', time() - 3 * 3600 - $i * 4).'] '.$steps[$i % count($steps)];
}

function nodeLine(string $app, array $info, int $i): string
{
    $lines = ['▲ Next.js 16.0.1', '- Local: http://127.0.0.1:3104', '✓ Ready in 1.2s', 'GET /dashboard 200 in 84ms', 'GET /api/health 200 in 3ms', 'POST /api/projects 201 in 142ms'];

    return gmdate('Y-m-d\TH:i:s\Z', time() - $i * 20).' '.seededPick($lines, $i);
}

// ── Helpers ──────────────────────────────────────────────────────────────

/** Same rule as CipiValidationService::nodeBuildError() in cipi/api 1.34. */
function nodeBuildError(string $command): ?string
{
    if (strlen($command) > 200) {
        return 'Invalid build command. At most 200 characters';
    }
    if (preg_match('/[|<>`]|\$\(/', $command)) {
        return 'Invalid build command. Pipes, redirects, backticks and $( ) are not allowed';
    }
    if (! preg_match('/^[a-zA-Z0-9_.\/= :&;\'"-]+$/', $command)) {
        return 'Invalid build command. Use npm/npx/yarn/pnpm/bun/node and safe characters only';
    }
    if (! preg_match('/^(npm|npx|yarn|pnpm|bun|node)( |$)/', $command)) {
        return 'Invalid build command. It must start with npm, npx, yarn, pnpm, bun or node';
    }

    return null;
}

/**
 * The deploy key check of Cipi 5.6.0 (git ls-remote as the app user), faked:
 * a repository path with "private" in it is refused, a branch outside the usual
 * names is missing, everything else is reachable.
 *
 * @return array{status: string, branch?: string, error?: string, hint?: string}
 */
function repositoryAccess(string $app, string $repository, string $branch): array
{
    if (str_contains(strtolower($repository), 'private')) {
        $host = preg_match('/^(?:ssh:\/\/)?(?:[^@\/]+@)?([^:\/]+)/', $repository, $m) ? strtolower($m[1]) : '';
        $provider = match (true) {
            str_contains($host, 'github') => 'github',
            str_contains($host, 'gitlab') => 'gitlab',
            str_contains($host, 'bitbucket') => 'bitbucket',
            default => null,
        };

        return [
            'status' => 'denied',
            'error' => 'ERROR: Repository not found.',
            'hint' => $provider ? "cipi git {$provider}-token <token> && cipi git refresh {$app}" : "cipi deploy {$app} --trust-host=<host[:port]>",
        ];
    }
    if (! in_array($branch, ['main', 'master', 'develop', 'staging', 'production'], true)) {
        return ['status' => 'nobranch', 'branch' => $branch, 'hint' => "cipi app edit {$app} --branch=<name>"];
    }

    return ['status' => 'ok', 'branch' => $branch];
}

/** @return list<string> CLI lines of git_verify_repo_access for a non-interactive run. */
function repositoryAccessLines(string $app, array $access): array
{
    return match ($access['status']) {
        'ok' => ['→ Repository access...', "  ✓ Repository reachable — branch '{$access['branch']}' found"],
        'nobranch' => [
            '→ Repository access...',
            "  ! Repository reachable, but it has no branch '{$access['branch']}'",
            "  Pick an existing one: cipi app edit {$app} --branch=<name>",
        ],
        default => [
            '→ Repository access...',
            '  ! Cannot read the repository with the deploy key: '.$access['error'],
            str_starts_with($access['hint'], 'cipi git ') ? '  Save a token and Cipi adds the deploy key for you:' : '  Add the deploy key to the repository (cipi deploy '.$app.' --key shows it)',
            '    '.$access['hint'],
            "  Check again at any time: cipi git check {$app}",
        ],
    };
}

function engineLabel(?string $engine): string
{
    return $engine === 'pgsql' ? 'PostgreSQL' : 'MariaDB';
}

function defaultNode(array $s): string
{
    foreach ($s['node'] as $runtime) {
        if (! empty($runtime['default'])) {
            return $runtime['major'];
        }
    }

    return '24';
}

function randomSecret(int $length): string
{
    $alphabet = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }

    return $out;
}

function loadState(string $path): array
{
    if (is_file($path)) {
        $state = json_decode((string) file_get_contents($path), true);
        if (is_array($state) && isset($state['servers'])) {
            return $state;
        }
    }

    @mkdir(dirname($path), 0775, true);

    return ['servers' => require __DIR__.'/fixtures.php', 'jobs' => []];
}

/** A database as `GET /dbs` lists it: with the app it belongs to — its own, one it was linked to — and how. */
function demoDbRow(array $db, array $s): array
{
    $own = isset($s['apps'][$db['name']]);
    $linked = ! $own && isset($db['app']) && isset($s['apps'][$db['app']]);

    return [
        'engine' => $db['engine'], 'name' => $db['name'], 'user' => $db['user'] ?? $db['name'], 'size' => $db['size'] ?? null,
        'app' => $own ? $db['name'] : ($linked ? $db['app'] : null),
        'link' => $own ? 'own' : ($linked ? 'linked' : null),
    ];
}

function demoUuid(): string
{
    $hex = bin2hex(random_bytes(16));

    return sprintf('%s-%s-4%s-a%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 13, 3), substr($hex, 17, 3), substr($hex, 20, 12));
}

function saveState(string $path, array $state): void
{
    file_put_contents($path.'.tmp', json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    rename($path.'.tmp', $path);
}

function respond(int $code, array $payload): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    header('X-Cipi-Demo: '.API_VERSION);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

final class DemoHttpError extends RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}

/** The CAs of a private network the demo servers trust: the staging server has the company's. */
function demoTrustedCas(string $profile): array
{
    if ($profile !== 'staging') {
        return [];
    }

    return ['example-root-ca-2026' => [
        'name' => 'example-root-ca-2026', 'subject' => 'CN=Example Root CA 2026,O=Example Corp', 'issuer' => 'CN=Example Root CA 2026,O=Example Corp',
        'expires' => '2036-12-12', 'sha256' => '3A:1F:7C:92:0B:44:D1:5E:88:C3:21:9A:6F:0D:BE:47:12:E5:93:A8:7B:2C:64:F0:D9:31:5B:8E:A2:C7:06:4D', 'ca' => true, 'self_signed' => true,
    ]];
}

/** Where certificates come from on the demo servers: the staging server asks its company's ACME CA. */
function demoAcme(string $profile): array
{
    if ($profile !== 'staging') {
        return ['ca' => 'letsencrypt', 'server' => null, 'eab' => false, 'eab_kid' => null, 'set_at' => null, 'reachable' => null, 'error' => null, 'certificates' => []];
    }

    return ['ca' => 'custom', 'server' => 'https://ca.internal.example.com:9000/acme/acme/directory', 'eab' => false, 'eab_kid' => null,
        'set_at' => '2026-12-15T09:00:00Z', 'reachable' => true, 'error' => null, 'certificates' => ['shopstg.example.net', 'panel.staging.example.net']];
}

// ── Metrics (cipi metrics): invented, steady figures for the demo ────────────

/** A number in [0, 1) that is always the same for the same words: the demo's figures do not jump at every read. */
function demoNoise(string ...$parts): float
{
    return (hexdec(substr(md5(implode('|', $parts)), 0, 7)) % 100000) / 100000;
}

/** How busy the hour is, 0.25 at night to 1 in the afternoon. */
function demoDayCurve(int $ts): float
{
    $hour = ($ts % 86400) / 3600;

    return 0.25 + 0.75 * max(0.0, sin(($hour - 6) / 24 * 2 * M_PI)) ** 0.8;
}

/** One figure of a metric at a minute, for the server (subject "host") or an app. */
function demoMetricAt(string $subject, string $metric, int $ts, array $app = []): ?float
{
    $slot = intdiv($ts, 300);
    $n = demoNoise($subject, $metric, (string) $slot);
    $day = demoDayCurve($ts);
    $weight = 0.4 + demoNoise($subject, 'weight') * 1.6;    // how big the app is
    $info = $app['info'] ?? [];
    $isNode = ! empty($info['node']);

    if ($subject === 'host') {
        return match ($metric) {
            'cpu' => round(8 + 30 * $day + 9 * $n, 1),
            'mem' => round(57 + 6 * $day + 2 * $n, 1),
            'mem_used_mb' => round(4600 + 500 * $day + 160 * $n),
            'load1' => round(0.25 + 1.2 * $day + 0.35 * $n, 2),
            'disk' => 43.0,
            'net_rx' => round(40000 + 900000 * $day * (0.6 + 0.8 * $n)),
            'net_tx' => round(90000 + 2400000 * $day * (0.6 + 0.8 * $n)),
            'swap' => 3.0,
            default => null,
        };
    }

    $req = round((6 + 220 * $day * (0.7 + 0.6 * $n)) * $weight);
    $slow = demoNoise($subject, 'slow', (string) intdiv($ts, 3600)) > 0.96;
    $hasHealth = ! empty($app['health']['enabled']);

    return match ($metric) {
        'req' => $req,
        'http_5xx' => demoNoise($subject, '5xx', (string) $slot) > 0.93 ? (float) (1 + (int) (3 * $n)) : 0.0,
        'http_ms' => $hasHealth ? round((70 + 60 * $day + 40 * $n) * ($slow ? 3.2 : 1)) : null,
        'http_ok' => $hasHealth ? 1.0 : null,
        'cpu' => round((2 + 22 * $day * (0.6 + 0.8 * $n)) * min(1.6, $weight), 1),
        'mem_mb' => round((150 + 70 * $day + 25 * $n) * (0.7 + 0.4 * $weight)),
        'fpm_procs' => $isNode || ! empty($info['octane']) ? null : (float) max(2, round(2 + 6 * $day * $weight * (0.6 + 0.6 * $n))),
        'fpm_max' => $isNode || ! empty($info['octane']) ? null : 12.0,
        'fpm_saturated' => $isNode || ! empty($info['octane']) ? null : (demoNoise($subject, 'sat', (string) $slot) > 0.985 ? 1.0 : 0.0),
        'workers_up' => $isNode || ! empty($info['custom']) ? null : 2.0,
        'workers_total' => $isNode || ! empty($info['custom']) ? null : 2.0,
        default => null,
    };
}

/** ~240 points of [ts, avg, max] per metric, as `cipi metrics series` gives them. */
function demoSeries(string $subject, array $metrics, string $range, array $app = []): array
{
    $seconds = ['1h' => 3600, '6h' => 21600, '24h' => 86400, '7d' => 604800, '30d' => 2592000][$range] ?? 86400;
    $step = max(60, (int) (ceil($seconds / 240 / 60) * 60));
    $to = intdiv(time(), $step) * $step;
    $from = $to - $seconds;
    $series = [];
    foreach ($metrics as $metric) {
        $points = [];
        for ($t = $from; $t <= $to; $t += $step) {
            $v = demoMetricAt($subject, $metric, $t, $app);
            if ($v === null) {
                continue;
            }
            // The peak of the points a rollup stands for: a little over their average.
            $peak = $step > 60 ? round($v * (1.08 + 0.25 * demoNoise($subject, $metric, 'peak', (string) $t)), 2) : $v;
            $points[] = [$t, $v, $peak];
        }
        $series[$metric] = $points;
    }

    return ['subject' => $subject, 'range' => $range, 'step' => $step, 'from' => $from, 'to' => $to, 'series' => $series];
}

/** The days of the last month an app answered its healthcheck, in percent; a day or two below 100. */
function demoUptimeDays(string $app): array
{
    $today = intdiv(time(), 86400);
    $days = [];
    for ($i = 29; $i >= 0; $i--) {
        $day = $today - $i;
        $n = demoNoise($app, 'uptime', (string) $day);
        $days[] = [$day * 86400, $n > 0.95 ? round(97.5 + 2 * demoNoise($app, 'dip', (string) $day), 2) : ($n > 0.88 ? 99.93 : 100.0)];
    }

    return $days;
}

function demoMetricsEvents(array $s, ?string $app): array
{
    $now = intdiv(time(), 60) * 60;
    $events = [];
    foreach ($s['apps'] as $name => $a) {
        if ($app !== null && $app !== $name) {
            continue;
        }
        foreach (array_slice($a['audit'] ?? [], 0, 4) as $record) {
            $ts = strtotime((string) ($record['ts'] ?? '')) ?: 0;
            if ($ts > 0) {
                $failed = ($record['event'] ?? '') === 'failed';
                $events[] = ['ts' => $ts, 'source' => 'deploy', 'subject' => $name, 'status' => $failed ? 'crit' : 'ok',
                    'summary' => 'deploy — release '.($record['release'] ?? '?').($failed ? ' failed' : ' is live')];
            }
        }
        if (! empty($a['health']['enabled']) && demoNoise($name, 'incident') > 0.5) {
            $at = $now - 3600 * (5 + (int) (40 * demoNoise($name, 'incident-at')));
            $events[] = ['ts' => $at, 'source' => 'health', 'subject' => $name, 'status' => 'crit', 'summary' => 'down — HTTP 502 from '.($a['health']['url'] ?? '')];
            $events[] = ['ts' => $at + 240, 'source' => 'health', 'subject' => $name, 'status' => 'ok', 'summary' => 'back up — after 4 min'];
        }
    }
    if ($app === null) {
        $events[] = ['ts' => $now - 3600 * 9, 'source' => 'monitor', 'subject' => 'disk', 'status' => 'warn', 'summary' => '/ at 81%: above the 80% threshold'];
        $events[] = ['ts' => $now - 3600 * 7, 'source' => 'monitor', 'subject' => 'disk', 'status' => 'ok', 'summary' => '/ back to 43% after the log rotation'];
    }
    usort($events, fn ($x, $y) => $y['ts'] <=> $x['ts']);

    return $events;
}

function metricsRoute(string $method, string $sub, array $body, array $query, array &$s): array
{
    $s['metrics'] ??= [
        'enabled' => true, 'probe' => true,
        'retention' => ['raw_days' => 7, 'rollup_days' => 30, 'resolution_minutes' => 15, 'events_days' => 90],
        'heartbeat' => ['enabled' => false, 'every' => 1],
        'openmetrics' => ['enabled' => false],
    ];
    $m = &$s['metrics'];
    $now = intdiv(time(), 60) * 60;
    $appName = isset($query['app']) && is_string($query['app']) && isset($s['apps'][$query['app']]) ? $query['app'] : null;

    if ($method === 'GET' && $sub === '') {
        $apps = [];
        foreach ($s['apps'] as $name => $a) {
            $health = ! empty($a['health']['enabled']) ? ['url' => $a['health']['url'], 'expect' => (int) ($a['health']['expect'] ?? 200)] : null;
            $values = [];
            foreach (['cpu', 'mem_mb', 'req', 'http_5xx', 'http_ms', 'http_ok', 'fpm_procs', 'fpm_max', 'workers_up', 'workers_total'] as $metric) {
                $v = demoMetricAt($name, $metric, $now, $a);
                if ($v !== null) {
                    $values[$metric] = $v;
                }
            }
            if ($health !== null) {
                $values['http_code'] = $health['expect'];
            }
            $days = array_column(demoUptimeDays($name), 1);
            $spark = [];
            for ($t = $now - 3540; $t <= $now; $t += 60) {
                $spark[] = demoMetricAt($name, 'req', $t, $a);
            }
            $apps[] = [
                'app' => $name,
                'suspended' => ! empty($a['info']['suspended']),
                'health' => $health,
                'values' => $values,
                'uptime' => $health ? ['24h' => end($days), '7d' => round(array_sum(array_slice($days, -7)) / 7, 2), '30d' => round(array_sum($days) / count($days), 2)] : [],
                'spark' => ['req' => $spark],
            ];
        }
        $host = [];
        foreach (['cpu', 'mem', 'mem_used_mb', 'load1', 'disk', 'net_rx', 'net_tx', 'swap'] as $metric) {
            $host[$metric] = demoMetricAt('host', $metric, $now);
        }

        return [200, ['data' => [
            'collector' => ['enabled' => (bool) $m['enabled'], 'sqlite' => true, 'last_run' => $m['enabled'] ? $now : $now - 7200],
            'host' => ['ts' => $now, 'values' => $host],
            'apps' => $apps,
        ]]];
    }
    if ($method === 'GET' && $sub === '/series') {
        return [200, ['data' => demoSeries('host', array_filter(explode(',', (string) ($query['metrics'] ?? ''))), (string) ($query['range'] ?? '24h'))]];
    }
    if ($method === 'GET' && $sub === '/events') {
        return [200, ['data' => ['events' => array_slice(demoMetricsEvents($s, $appName), 0, max(1, min(500, (int) ($query['limit'] ?? 100))))]]];
    }
    if ($method === 'GET' && $sub === '/uptime') {
        $one = function (string $name) use ($s): array {
            $days = demoUptimeDays($name);
            $pcts = array_column($days, 1);
            $uptime = round(array_sum($pcts) / count($pcts), 3);
            $down = (int) round((100 - $uptime) / 100 * 30 * 1440);

            return ['app' => $name, 'days' => $days, 'uptime' => $uptime, 'checks' => 30 * 1440, 'down_minutes' => $down,
                'avg_ms' => demoMetricAt($name, 'http_ms', intdiv(time(), 300) * 300, $s['apps'][$name]), 'incidents' => $down > 0 ? max(1, intdiv($down, 12)) : 0,
                'events' => array_values(array_filter(demoMetricsEvents($s, $name), fn ($e) => $e['source'] === 'health'))];
        };
        if ($appName !== null) {
            return [200, ['data' => empty($s['apps'][$appName]['health']['enabled']) ? [] : $one($appName)]];
        }
        $rows = [];
        foreach ($s['apps'] as $name => $a) {
            if (! empty($a['health']['enabled'])) {
                $rows[] = array_diff_key($one($name), ['events' => true]);
            }
        }

        return [200, ['data' => ['apps' => $rows]]];
    }
    if ($sub === '/settings') {
        if ($method !== 'GET') {
            foreach (['enabled', 'probe'] as $flag) {
                if (array_key_exists($flag, $body)) {
                    $m[$flag] = (bool) $body[$flag];
                }
            }
            foreach (['raw_days' => [1, 90], 'rollup_days' => [1, 400], 'resolution_minutes' => [5, 60], 'events_days' => [7, 730]] as $key => [$min, $max]) {
                if (isset($body[$key])) {
                    $m['retention'][$key] = max($min, min($max, (int) $body[$key]));
                }
            }
        }

        return [200, ['data' => $m + ['database' => ['bytes' => 18874368, 'samples' => 10080, 'rollups' => 2880, 'events' => 214]]]];
    }
    if ($sub === '/heartbeat') {
        if ($method === 'DELETE') {
            $m['heartbeat'] = ['enabled' => false, 'every' => 1];
        } else {
            $url = (string) ($body['url'] ?? '');
            if (! preg_match('#^https://[^/\s]+#', $url, $hm)) {
                throw new DemoHttpError(422, 'The heartbeat URL must be an https:// address.');
            }
            $m['heartbeat'] = ['enabled' => true, 'every' => max(1, min(60, (int) ($body['every'] ?? 1))), 'url_host' => parse_url($url, PHP_URL_HOST), 'last_ok' => true, 'last_code' => 200];
        }

        return [200, ['data' => $m['heartbeat']]];
    }
    if ($method === 'POST' && $sub === '/heartbeat/test') {
        return [200, ['data' => ['code' => 200, 'host' => $m['heartbeat']['url_host'] ?? '', 'ok' => true]]];
    }

    throw new DemoHttpError(404, "No demo route for {$method} /api/metrics{$sub}");
}

// ── App → Health and SBOM (cipi app status, cipi app sbom) ───────────────────

/** How the app is doing inside: scheduler, processes, databases, Valkey, what its .env gets wrong. */
function demoAppStatus(string $name, array $a, array $s): array
{
    $info = $a['info'];
    $isNode = ! empty($info['node']);
    $isCustom = ! empty($info['custom']);
    $isLaravel = ! $isNode && ! $isCustom;
    $now = time();
    $checks = [];
    if ($isLaravel && ($a['env']['APP_DEBUG'] ?? 'false') === 'true') {
        $checks[] = ['check' => 'app_debug', 'level' => 'crit', 'message' => 'APP_DEBUG=true in production: errors show the code, the queries and the environment to every visitor.'];
    }
    if ($isLaravel && ($a['env']['LOG_LEVEL'] ?? '') === 'debug') {
        $checks[] = ['check' => 'log_level', 'level' => 'warn', 'message' => 'LOG_LEVEL=debug: the log grows by megabytes a day.'];
    }
    if ($isLaravel && ($a['env']['SESSION_DRIVER'] ?? '') === 'file') {
        $checks[] = ['check' => 'session_driver', 'level' => 'info', 'message' => 'SESSION_DRIVER=file: sessions are lost at every deploy. Valkey keeps them.'];
    }
    $processes = [];
    if ($isLaravel) {
        $processes[] = ['name' => "{$name}-worker-default:{$name}-worker-default_00", 'role' => 'queue worker', 'state' => 'RUNNING'];
        $processes[] = ['name' => "{$name}-worker-default:{$name}-worker-default_01", 'role' => 'queue worker', 'state' => 'RUNNING'];
        if (! empty($info['octane'])) {
            $processes[] = ['name' => "{$name}-octane", 'role' => 'octane', 'state' => 'RUNNING'];
        }
    } elseif ($isNode && ($info['node_mode'] ?? '') === 'ssr') {
        $processes[] = ['name' => "{$name}-node", 'role' => 'node server', 'state' => 'RUNNING'];
    }
    $databases = [];
    if ($isLaravel) {
        $databases[] = ['name' => $name, 'engine' => $info['engine'] ?? 'mariadb', 'bytes' => (int) (48e6 + 9e8 * demoNoise($name, 'db')), 'tables' => 24 + (int) (60 * demoNoise($name, 'tables'))];
    }
    foreach ((array) ($info['databases'] ?? []) as $db) {
        $databases[] = ['name' => $db['name'] ?? '', 'engine' => $db['engine'] ?? 'mariadb', 'bytes' => (int) (2e7 + 2e8 * demoNoise((string) ($db['name'] ?? ''), 'db')), 'tables' => 12];
    }

    return [
        'app' => $name,
        'checked_at' => gmdate('c', $now),
        'summary' => ['crit' => count(array_filter($checks, fn ($c) => $c['level'] === 'crit')), 'warn' => count(array_filter($checks, fn ($c) => $c['level'] === 'warn'))],
        'checks' => $checks,
        'scheduler' => $isLaravel
            ? ['state' => 'ok', 'enabled' => true, 'last_run' => gmdate('c', $now - 23), 'age_seconds' => 23, 'last_exit' => 0]
            : ['state' => 'n/a', 'enabled' => false],
        'processes' => $processes,
        'databases' => $databases,
        'valkey' => $isLaravel ? [
            'reachable' => true, 'target' => (($s['valkey'][$name] ?? 'shared') === 'own') ? 'own' : 'shared', 'port' => (($s['valkey'][$name] ?? 'shared') === 'own') ? 6381 : 6379,
            'used_memory' => (int) (6e6 + 4e7 * demoNoise($name, 'valkey')), 'maxmemory' => 268435456, 'keys' => 900 + (int) (9000 * demoNoise($name, 'keys')),
        ] : null,
    ];
}

/** What the release is made of, as `cipi app sbom` reads it from the lock files: a summary, or a CycloneDX / SPDX document. */
function demoAppSbom(string $name, array $a, string $format, bool $dev): array
{
    $info = $a['info'];
    $isNode = ! empty($info['node']);
    $composer = [
        ['laravel/framework', 'v13.2.0', 'MIT'], ['laravel/octane', 'v2.9.1', 'MIT'], ['laravel/horizon', 'v5.33.0', 'MIT'], ['laravel/scout', 'v10.15.2', 'MIT'],
        ['livewire/livewire', 'v3.6.4', 'MIT'], ['filament/filament', 'v4.1.3', 'MIT'], ['spatie/laravel-permission', '6.21.0', 'MIT'], ['spatie/laravel-medialibrary', '11.13.0', 'MIT'],
        ['guzzlehttp/guzzle', '7.10.0', 'MIT'], ['monolog/monolog', '3.9.0', 'MIT'], ['nesbot/carbon', '3.10.1', 'MIT'], ['symfony/http-foundation', 'v7.3.4', 'MIT'],
        ['league/flysystem', '3.30.0', 'MIT'], ['meilisearch/meilisearch-php', 'v1.15.0', 'MIT'], ['cipi/agent', '2.4.0', 'MIT'], ['ramsey/uuid', '4.9.0', 'MIT'],
    ];
    $composerDev = [['phpunit/phpunit', '12.3.8', 'BSD-3-Clause'], ['laravel/pint', 'v1.24.0', 'MIT'], ['fakerphp/faker', 'v1.24.1', 'MIT'], ['mockery/mockery', '1.6.12', 'BSD-3-Clause']];
    $npm = [['vite', '7.1.5', 'MIT'], ['tailwindcss', '4.1.13', 'MIT'], ['alpinejs', '3.15.0', 'MIT'], ['axios', '1.12.2', 'MIT'], ['laravel-vite-plugin', '2.0.1', 'MIT']];
    if ($isNode) {
        $composer = $composerDev = [];
        $npm = [['next', '15.5.3', 'MIT'], ['react', '19.1.1', 'MIT'], ['react-dom', '19.1.1', 'MIT'], ['tailwindcss', '4.1.13', 'MIT'], ['zod', '4.1.8', 'MIT'], ['typescript', '5.9.2', 'Apache-2.0']];
    }
    $components = [];
    foreach ($composer as [$n, $v, $l]) {
        [$group, $pkg] = explode('/', $n);
        $components[] = ['ecosystem' => 'composer', 'group' => $group, 'name' => $pkg, 'version' => $v, 'licenses' => [$l], 'purl' => "pkg:composer/{$n}@{$v}", 'dev' => false];
    }
    if ($dev) {
        foreach ($composerDev as [$n, $v, $l]) {
            [$group, $pkg] = explode('/', $n);
            $components[] = ['ecosystem' => 'composer', 'group' => $group, 'name' => $pkg, 'version' => $v, 'licenses' => [$l], 'purl' => "pkg:composer/{$n}@{$v}", 'dev' => true];
        }
    }
    foreach ($npm as [$n, $v, $l]) {
        $components[] = ['ecosystem' => 'npm', 'group' => '', 'name' => $n, 'version' => $v, 'licenses' => [$l], 'purl' => "pkg:npm/{$n}@{$v}", 'dev' => false];
    }
    $release = (string) (($a['audit'][0]['release'] ?? null) ?: '1');
    $commit = (string) ($a['audit'][0]['commit'] ?? '');
    $counts = [];
    foreach ($components as $c) {
        $counts[$c['ecosystem']] = ($counts[$c['ecosystem']] ?? 0) + 1;
    }

    if ($format === 'cyclonedx') {
        return ['bomFormat' => 'CycloneDX', 'specVersion' => '1.6', 'version' => 1,
            'metadata' => ['timestamp' => gmdate('c'), 'component' => ['type' => 'application', 'name' => $name, 'version' => $release]],
            'components' => array_map(fn ($c) => ['type' => 'library', 'name' => ($c['group'] !== '' ? $c['group'].'/' : '').$c['name'], 'version' => $c['version'], 'purl' => $c['purl'],
                'licenses' => array_map(fn ($l) => ['license' => ['id' => $l]], $c['licenses'])], $components)];
    }
    if ($format === 'spdx') {
        return ['spdxVersion' => 'SPDX-2.3', 'dataLicense' => 'CC0-1.0', 'SPDXID' => 'SPDXRef-DOCUMENT', 'name' => "{$name}-{$release}",
            'creationInfo' => ['created' => gmdate('c'), 'creators' => ['Tool: cipi']],
            'packages' => array_map(fn ($c, $i) => ['SPDXID' => 'SPDXRef-Package-'.$i, 'name' => ($c['group'] !== '' ? $c['group'].'/' : '').$c['name'], 'versionInfo' => $c['version'],
                'licenseConcluded' => implode(' OR ', $c['licenses']), 'downloadLocation' => 'NOASSERTION'], $components, array_keys($components))];
    }

    return ['data' => [
        'app' => $name, 'release' => $release, 'commit' => $commit, 'generated_at' => gmdate('c'),
        'sources' => array_values(array_filter([$composer ? 'composer.lock' : null, 'package-lock.json'])),
        'total' => count($components), 'counts' => $counts, 'components' => $components, 'warnings' => [],
    ]];
}

