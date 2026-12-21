<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;

/**
 * App → Lambda: a Laravel app on AWS Lambda too, with Bref (`cipi serverless`,
 * on a server set up for AWS and for Lambda). Offload sends a few URL
 * prefixes to the function — nginx keeps the rest; primary puts the whole
 * app behind CloudFront and API Gateway, with this server as the fallback
 * the DNS can go back to.
 *
 * Who may view the app sees the state, what the app still needs and a
 * serverless.yml for plain Bref; who may read its logs reads the function's;
 * who may deploy deploys on Lambda and syncs the environment; who may edit
 * turns Lambda on and off, changes its settings and moves the DNS (cutover,
 * failback) — each a job, after a confirm. Never here: artisan on Lambda and
 * removing Lambda from the server — the server's shell.
 */
trait ManagesAppServerless
{
    /** What the server said (status --json); never a secret. */
    #[Locked]
    public ?array $appSls = null;

    public bool $appSlsLoaded = false;

    /** Why nothing is shown: AWS or Lambda not set up, an older server, a token without the ability. */
    #[Locked]
    public ?string $appSlsUnavailable = null;

    /** AWS or Lambda is not set up on the server (409): the section points at Server → Lambda. */
    #[Locked]
    public bool $appSlsNotSetUp = false;

    /** {ok, checks: [{status, item, hint}]}; null until checked. */
    #[Locked]
    public ?array $appSlsDoctor = null;

    public ?string $appSlsDoctorError = null;

    /** {function, since, lines}; null until read. */
    #[Locked]
    public ?array $appSlsLogs = null;

    public ?string $appSlsLogsError = null;

    /** {filename, yaml}; null until asked for. */
    #[Locked]
    public ?array $appSlsEject = null;

    public ?string $appSlsEjectError = null;

    // The settings form: the current ones once read, the defaults otherwise.
    public string $slsMode = 'offload';

    /** Comma- or space-separated: /pdf/, /exports/ */
    public string $slsRoutes = '';

    public string $slsMemory = '1024';

    public string $slsTimeout = '30';

    public string $slsConcurrency = '10';

    /** Comma- or space-separated, of public/: build, favicon.ico — empty: what the server finds. */
    public string $slsAssets = '';

    /** Comma- or space-separated: /exports/ — what stays on this server in primary mode. */
    public string $slsRoutesVps = '';

    /** A hostname of this server CloudFront reaches it at — empty: the instance's public name. */
    public string $slsOrigin = '';

    public bool $slsDeployForce = false;

    public string $slsLogSince = '1h';

    public string $slsLogFunction = 'web';

    public function loadAppServerless(): void
    {
        $this->appSlsUnavailable = null;
        $this->appSlsNotSetUp = false;
        try {
            $data = $this->client()->appServerless($this->appName);
            $this->appSls = $data;
            if (! empty($data['enabled'])) {
                $this->slsFormFrom($data);
            }
        } catch (CipiApiException $e) {
            $this->appSls = null;
            $this->appSlsNotSetUp = $e->getStatusCode() === 409;
            $this->appSlsUnavailable = $this->appSlsReason($e);
        } finally {
            $this->appSlsLoaded = true;
        }
    }

    public function checkAppServerless(): void
    {
        $this->appSlsDoctorError = null;
        try {
            $primary = $this->slsMode === 'primary' || ($this->appSls['mode'] ?? null) === 'primary';
            $this->appSlsDoctor = $this->client()->appServerlessDoctor($this->appName, $primary);
        } catch (CipiApiException $e) {
            $this->appSlsDoctor = null;
            $this->appSlsDoctorError = $this->appSlsReason($e);
        }
    }

    public function readServerlessLogs(): void
    {
        if (! $this->allowed('logs')) {
            return;
        }
        $this->appSlsLogsError = null;
        $since = self::slsSinceOk($this->slsLogSince) ? $this->slsLogSince : '1h';
        $function = in_array($this->slsLogFunction, ['web', 'artisan'], true) ? $this->slsLogFunction : 'web';
        try {
            $this->appSlsLogs = $this->client()->appServerlessLogs($this->appName, $since, $function);
        } catch (CipiApiException $e) {
            $this->appSlsLogs = null;
            $this->appSlsLogsError = $this->appSlsReason($e);
        }
    }

    public function ejectServerless(): void
    {
        $this->appSlsEjectError = null;
        try {
            $this->appSlsEject = $this->client()->appServerlessEject($this->appName);
        } catch (CipiApiException $e) {
            $this->appSlsEject = null;
            $this->appSlsEjectError = $this->appSlsReason($e);
        }
    }

    /** Primary answers within 28 seconds: the field follows the mode. */
    public function updatedSlsMode(string $mode): void
    {
        if ($mode === 'primary' && (int) $this->slsTimeout > 28) {
            $this->slsTimeout = '28';
        }
    }

    /** Turn Lambda on, or save its settings: the same job, what is given replaces what was set. */
    public function enableServerless(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->resetErrorBag(['slsMode', 'slsRoutes', 'slsMemory', 'slsTimeout', 'slsConcurrency', 'slsAssets', 'slsRoutesVps', 'slsOrigin']);
        $settings = self::slsSettings($this->slsMode, $this->slsRoutes, $this->slsMemory, $this->slsTimeout, $this->slsConcurrency, $this->slsAssets, $this->slsRoutesVps, $this->slsOrigin);
        if (isset($settings['errors'])) {
            foreach ($settings['errors'] as $field => $message) {
                $this->addError($field, $message);
            }

            return;
        }
        $label = ! empty($this->appSls['enabled']) ? 'Lambda settings' : 'Lambda on ('.$settings['mode'].')';
        $this->startJob($label, fn (CipiApiClient $api) => $api->appServerlessEnable($this->appName, $settings));
    }

    public function disableServerless(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->startJob('Lambda off', fn (CipiApiClient $api) => $api->appServerlessDisable($this->appName));
    }

    public function deployServerless(): void
    {
        if (! $this->allowed('deploy')) {
            return;
        }
        $force = $this->slsDeployForce;
        if ($this->startJob('Deploy on Lambda', fn (CipiApiClient $api) => $api->appServerlessDeploy($this->appName, $force))) {
            $this->slsDeployForce = false;
        }
    }

    public function syncServerlessEnv(): void
    {
        if (! $this->allowed('deploy')) {
            return;
        }
        $this->startJob('Environment to Lambda', fn (CipiApiClient $api) => $api->appServerlessEnvSync($this->appName));
    }

    public function cutoverServerless(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->startJob('Cutover to CloudFront', fn (CipiApiClient $api) => $api->appServerlessCutover($this->appName));
    }

    public function failbackServerless(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->startJob('Failback to this server', fn (CipiApiClient $api) => $api->appServerlessFailback($this->appName));
    }

    /**
     * The form, checked as the server checks it, into what the API takes — or the errors by field.
     *
     * @return array<string, mixed>
     */
    public static function slsSettings(string $mode, string $routes, string $memory, string $timeout, string $concurrency, string $assets, string $routesVps, string $origin): array
    {
        $errors = [];
        if (! in_array($mode, ['offload', 'primary'], true)) {
            return ['errors' => ['slsMode' => 'Offload (some routes) or primary (the whole app).']];
        }
        $out = ['mode' => $mode];
        foreach ([['slsMemory', $memory, 128, 10240, 'Memory is 128 to 10240 MB.'], ['slsConcurrency', $concurrency, 1, 1000, 'Concurrency is 1 to 1000.']] as [$field, $value, $min, $max, $message]) {
            if (! preg_match('/^[0-9]{1,5}$/', trim($value)) || (int) $value < $min || (int) $value > $max) {
                $errors[$field] = $message;
            }
        }
        $maxTimeout = $mode === 'primary' ? 28 : 900;
        if (! preg_match('/^[0-9]{1,3}$/', trim($timeout)) || (int) $timeout < 1 || (int) $timeout > $maxTimeout) {
            $errors['slsTimeout'] = $mode === 'primary' ? 'At most 28 seconds in primary mode: API Gateway answers within 30.' : 'The timeout is 1 to 900 seconds.';
        }
        $out['memory'] = (int) $memory;
        $out['timeout'] = (int) $timeout;
        $out['concurrency'] = (int) $concurrency;

        if ($mode === 'offload') {
            $list = self::slsPrefixes($routes, 10);
            if (is_string($list)) {
                $errors['slsRoutes'] = $list;
            } elseif ($list === []) {
                $errors['slsRoutes'] = 'The prefixes to send to Lambda: /pdf/, /exports/';
            } else {
                $out['routes'] = $list;
            }
        } else {
            $a = [];
            foreach (preg_split('/[\s,]+/', trim($assets), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $p) {
                if (! preg_match('#^[A-Za-z0-9][A-Za-z0-9._-]*(/[A-Za-z0-9][A-Za-z0-9._-]*)*$#', $p) || str_contains($p, '..')) {
                    $errors['slsAssets'] = "Not a file or folder of public/: {$p} (build, favicon.ico, css/filament)";
                    break;
                }
                $a[$p] = true;
            }
            if (count($a) > 20) {
                $errors['slsAssets'] = 'At most 20 files or folders.';
            }
            if ($a !== []) {
                $out['assets'] = array_keys($a);
            }
            $vps = self::slsPrefixes($routesVps, 4);
            if (is_string($vps)) {
                $errors['slsRoutesVps'] = $vps;
            } elseif (array_filter($vps, fn ($p) => str_starts_with($p, '/.well-known/'))) {
                $errors['slsRoutesVps'] = '/.well-known/acme-challenge/ goes to this server already.';
            } else {
                // Always sent: emptied in the form means none any more.
                $out['routes_vps'] = $vps;
            }
            $o = strtolower(trim($origin));
            if ($o !== '') {
                if (preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $o) !== 1) {
                    $errors['slsOrigin'] = 'A hostname of this server, with the app\'s certificate: origin.example.com';
                } else {
                    $out['origin'] = $o;
                }
            }
        }

        return $errors === [] ? $out : ['errors' => $errors];
    }

    public static function slsPrefixOk(string $p): bool
    {
        return $p !== '/' && preg_match('#^/[A-Za-z0-9._~+@:,=/-]*/$#', $p) === 1 && ! str_contains($p, '..') && ! str_contains($p, '//') && ! str_contains($p, '%');
    }

    /**
     * "/pdf/, /exports/" into prefixes, once each, in order — or why not.
     *
     * @return list<string>|string
     */
    public static function slsPrefixes(string $text, int $max): array|string
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $p) {
            if (! self::slsPrefixOk($p)) {
                return "Not a prefix: {$p} — it starts and ends with / (/pdf/, /api/reports/), and is not / alone";
            }
            $out[$p] = true;
        }
        if (count($out) > $max) {
            return "At most {$max} prefixes.";
        }

        return array_keys($out);
    }

    public static function slsSinceOk(string $since): bool
    {
        return preg_match('/^[0-9]{1,4}[smhdw]$/', $since) === 1;
    }

    /** The form, from what is set. */
    protected function slsFormFrom(array $data): void
    {
        $this->slsMode = in_array($data['mode'] ?? null, ['offload', 'primary'], true) ? (string) $data['mode'] : 'offload';
        $this->slsRoutes = implode(', ', array_map('strval', (array) ($data['routes'] ?? [])));
        foreach (['memory' => 'slsMemory', 'timeout' => 'slsTimeout', 'concurrency' => 'slsConcurrency'] as $k => $prop) {
            if (isset($data[$k]) && is_numeric($data[$k])) {
                $this->{$prop} = (string) (int) $data[$k];
            }
        }
        $p = is_array($data['primary'] ?? null) ? $data['primary'] : [];
        $this->slsAssets = implode(', ', array_map('strval', (array) ($p['assets'] ?? [])));
        $this->slsRoutesVps = implode(', ', array_map('strval', (array) ($p['routes_vps'] ?? [])));
        $this->slsOrigin = (string) ($p['origin'] ?? '');
    }

    protected function appSlsReason(CipiApiException $e): string
    {
        return match (true) {
            $e->getStatusCode() === 403 => 'The panel\'s token cannot use Lambda on this server: it needs the serverless-view and serverless-manage abilities — create it again from Connections.',
            $e->getStatusCode() === 409 => self::versionless(self::plainCliText($e->getMessage())),
            in_array($e->getStatusCode(), [404, 405, 501], true) => 'Lambda for apps needs an up-to-date Cipi on this server: sudo cipi self-update && sudo cipi api update.',
            default => self::versionless(self::plainCliText($e->getMessage())),
        };
    }
}
