<?php

namespace CipiGui\Services;

class JobOutputParser
{
    /**
     * Deployer/Symfony append command usage as the last line on failure — not a real error.
     */
    private const DEPLOYER_USAGE_PATTERN = '/\n\s*deploy \[-p\|--parallel\].*$/s';

    /** The steps of a deploy that build the frontend: the ones Cipi gives 30 minutes, not Deployer's 5. */
    private const BUILD_STEPS = ['cipi:node_build', 'node:install', 'node:build'];

    /** Outcomes of `cipi yml apply` in an `app-yml-apply` job result. */
    public const YML_OUTCOMES = ['applied', 'unchanged', 'partial', 'blocked', 'invalid', 'no-file'];

    public function stripAnsi(string $text): string
    {
        return preg_replace('/\x1b\[[0-9;]*m/', '', $text) ?? $text;
    }

    public function cleanOutput(string $output): string
    {
        $text = $this->stripAnsi($output);
        $text = preg_replace(self::DEPLOYER_USAGE_PATTERN, '', $text) ?? $text;

        return rtrim($text);
    }

    /**
     * Extract a human-readable error from async job CLI output.
     */
    public function extractError(string $output, ?array $result = null): string
    {
        if (! empty($result['error']) && ! $this->isDeployerUsageLine($result['error'])) {
            return (string) $result['error'];
        }

        if ($yml = $this->ymlApplyError($result)) {
            return $yml;
        }

        $text = $this->cleanOutput($output);

        // A step stopped on the clock: "Deploy failed (exit 1)" says less than that.
        if ($timeout = $this->deployTimeout($text)) {
            return $this->deployTimeoutError($timeout);
        }

        // The API gave the job up (its own limit): the line it left says so.
        if (preg_match('/\[cipi-api\]\s*(Stopped after \d+ minutes[^\n]*)/', $text, $m)) {
            return trim($m[1]);
        }

        // A Laravel Rust app whose build has no driver for its database: the deploy stopped before the build.
        if ($driver = $this->missingDatabaseDriver($text)) {
            return $driver;
        }

        if (preg_match_all('/\[ERROR\]\s*(.+?)(?:\n|$)/', $text, $all)) {
            $errors = array_map('trim', $all[1]);
            // A Cipi that has not been updated reports every failed deploy as a stop of its own first: the error is the line after.
            if (count($errors) > 1 && preg_match('/^Stopped unexpectedly at deploy\.sh:\d+ in _deploy_run\(\)/', $errors[0])) {
                array_shift($errors);
            }

            return $errors[0];
        }

        if (preg_match('/Deploy failed \(exit \d+\)/', $text, $m)) {
            return $m[0];
        }

        if (preg_match('/In Client\.php line \d+:\s*\n\s*\n\s*(.+?)(?:\n\s*\n|$)/s', $text, $m)) {
            return 'Deployer: '.trim($m[1]);
        }

        if (preg_match('/The command ".+?" failed\.\s*\n\s*\n\s*Exit Code:.*?\n\s*\n\s*Host Name:.*?\n\s*\n\s*=+\s*\n\s*(.+?)(?:\n\s*\n|$)/s', $text, $m)) {
            return trim($m[1]);
        }

        if (preg_match('/(ssh: connect to host .+)$/m', $text, $m)) {
            return trim($m[1]);
        }

        if (preg_match('/(fatal: .+)$/m', $text, $m)) {
            return trim($m[1]);
        }

        if (preg_match('/(Could not read from remote repository\.)/', $text, $m)) {
            return $m[1];
        }

        if (preg_match('/(Permission denied \(publickey\)\.?)/', $text, $m)) {
            return $m[1];
        }

        if (preg_match('/(Composer[^\n]+failed[^\n]*)/i', $text, $m)) {
            return trim($m[1]);
        }

        $lines = array_values(array_filter(
            explode("\n", $text),
            fn ($line) => trim($line) !== '' && ! $this->isDeployerUsageLine($line) && ! $this->isNoiseLine($line),
        ));

        if ($lines !== []) {
            return trim(end($lines));
        }

        return 'Job failed. See CLI output for details.';
    }

    public function isDeployFailure(string $output, ?string $jobType = null): bool
    {
        if (in_array($jobType, ['app-deploy', 'app-deploy-rollback', 'app-deploy-unlock'], true)) {
            return true;
        }

        return str_contains($this->stripAnsi($output), 'dep deploy')
            || str_contains($this->stripAnsi($output), 'Deploy failed');
    }

    /**
     * A deploy that Deployer stopped on its clock ("The command "…" exceeded
     * the timeout of 300 seconds"): the step that was running and the seconds
     * it had. Null for every other failure.
     *
     * @return array{step: ?string, seconds: int, build: bool}|null
     */
    public function deployTimeout(string $output): ?array
    {
        $text = $this->stripAnsi($output);
        if (! preg_match('/exceeded the timeout of (\d+) seconds/', $text, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        // The last step announced before the error; deploy:failed comes after it.
        $step = null;
        if (preg_match_all('/^\s*(?:\[[^\]\n]*\]\s*)?(?:➤ Executing )?task ([A-Za-z0-9:_-]+)\s*$/mu', substr($text, 0, $m[0][1]), $steps)) {
            $step = end($steps[1]) ?: null;
        }

        return [
            'step' => $step,
            'seconds' => (int) $m[1][0],
            'build' => in_array($step, self::BUILD_STEPS, true),
        ];
    }

    /**
     * @param  array{step: ?string, seconds: int, build: bool}  $timeout
     */
    public function deployTimeoutError(array $timeout): string
    {
        $seconds = $timeout['seconds'];
        $ran = $seconds >= 60 && $seconds % 60 === 0
            ? ($seconds / 60).' minutes'
            : $seconds.' seconds';
        $what = $timeout['build']
            ? "The build ({$timeout['step']})"
            : ($timeout['step'] ? "The step {$timeout['step']}" : 'A step of the deploy');

        return "{$what} ran for {$ran}, the most it is given, and was stopped.";
    }

    /**
     * What to check after a failed deploy. With the job's output, a deploy
     * that ran out of time gets the hints for that — not the ones about the
     * Git repository, which have nothing to do with it.
     *
     * @return array<int, string>
     */
    /**
     * The line of a Laravel Rust deploy that stopped for want of a database driver
     * in the build, or null. Deployer wraps the message: whitespace is not counted.
     */
    private function missingDatabaseDriver(string $text): ?string
    {
        $flat = (string) preg_replace('/\s+/', ' ', $this->stripAnsi($text));
        if (! preg_match('/The database of this app is ([A-Za-z]+) \(DATABASE_URL[^)]*\) and the binary of this repository would have no driver for it/', $flat, $m)) {
            return null;
        }
        $feature = preg_match('/'.preg_quote($m[1], '/').' needs (database-[a-z]+)\./', $flat, $f) ? $f[1] : null;

        return 'This build has no driver for the app\'s database: '.$m[1].' needs '
            .($feature !== null ? 'the '.$feature.' feature of laravel-rust.' : 'its own feature of laravel-rust.');
    }

    public function deployHints(string $output = ''): array
    {
        $live = 'Nothing was published: the previous release is still live.';

        if ($timeout = $this->deployTimeout($output)) {
            if ($timeout['build'] && $timeout['seconds'] <= 300) {
                return [
                    'The frontend build is the long step of a deploy: an up-to-date Cipi gives it 30 minutes, not 5. Run sudo cipi self-update on the server, then deploy again.',
                    'On a server that is up to date, the deploy.php of this app was edited by hand and kept the old limit: the output names the command that writes it again.',
                    $live,
                ];
            }

            return [
                $timeout['build']
                    ? 'A build that needs this long is usually short of memory (the server swaps) or waiting for an answer nobody gives: the deploy log shows where it stopped.'
                    : 'Every step of a deploy has 5 minutes, the frontend build 30: the deploy log shows what this one was doing.',
                'Run it on the server to watch it: sudo cipi deploy <app>',
                $live,
            ];
        }

        $text = $this->stripAnsi($output);

        // The app's branch is not in the repository: git's three ways of saying it.
        if (preg_match("/fatal: not a valid object name: (\\S+)|fatal: couldn't find remote ref (?:refs\\/heads\\/)?(\\S+)|fatal: Remote branch (\\S+) not found/", $text, $m)) {
            $branch = (string) (($m[1] ?? '') ?: (($m[2] ?? '') ?: ($m[3] ?? '')));

            return [
                'The repository has no branch “'.$branch.'”. Choose one it has under Overview → Configuration — its default branch, for instance — then deploy again.',
                'An up-to-date Cipi names the branches the repository has, in the output below.',
                'Nothing was published.',
            ];
        }

        // The Git host does not know the app's deploy key.
        if (str_contains($text, 'Permission denied (publickey)')) {
            return [
                'The Git host refused this app\'s deploy key: add it to the repository as a read-only deploy key. It is shown by: sudo cipi deploy <app> --key',
                'A public repository needs no key when it is given by its https:// address: change it under Overview → Configuration.',
                'Nothing was published.',
            ];
        }

        // A Laravel Rust app: the driver of its database is compiled in, and this build has none for it.
        if ($this->missingDatabaseDriver($text) !== null || str_contains($text, 'uses an unsupported or disabled driver')) {
            return [
                'A Laravel Rust app has the driver of its database compiled in, and this build has none for the database the app was given. An up-to-date Cipi adds it to the build by itself: run sudo cipi self-update on the server, then deploy again.',
                'Where it cannot be added, the output below says why and what to change: the feature in the repository\'s Cargo.toml, a PostgreSQL database, or no DATABASE_URL.',
                'Nothing was published.',
            ];
        }

        if (str_contains($text, '[cipi-api] Stopped after')) {
            return [
                'The API closes a job that runs longer than it lets one run (the line above says after how long). Whether the deploy is still running on the server: sudo cipi deploy <app> --status',
                'If it left a lock behind: use Unlock deploy, then retry.',
            ];
        }

        return [
            'Verify the app has a Git repository configured (Laravel apps require one).',
            'Add the deploy key to your Git provider: sudo cipi deploy <app> --key',
            'Trust a custom Git host if needed: sudo cipi deploy <app> --trust-host=git.example.com',
            'Run manually on the server: sudo cipi deploy <app>',
            'If deploy is stuck: use Unlock deploy, then retry.',
        ];
    }

    /**
     * Whether a deploy's output says the release went live: Deployer's closing
     * line, or Cipi's own. A failed `app-deploy` job that carries one did not
     * fail to deploy — what ran afterwards (the post-deploy steps) did, or the
     * server runs Cipi before 5.8.1, which exited 1 after every successful deploy.
     */
    public function deployPublished(string $output): bool
    {
        $text = $this->stripAnsi($output);

        return str_contains($text, 'Successfully deployed!')
            || preg_match('/^\s*✓ Deploy completed/mu', $text) === 1;
    }

    /**
     * The error of a failed deploy whose release is live ({@see deployPublished}):
     * the first `[ERROR]` or `[WARN]` line printed after the release went live
     * (`Post-deploy: 1 of 2 failed`), or the exit code alone.
     */
    public function publishedDeployError(string $output, ?int $exitCode = null): string
    {
        $text = $this->cleanOutput($output);
        $marks = array_filter(
            [strpos($text, 'Successfully deployed!'), strpos($text, '✓ Deploy completed')],
            fn ($pos) => $pos !== false,
        );
        $after = $marks === [] ? $text : substr($text, min($marks));
        $how = $exitCode !== null ? "exited with code {$exitCode}" : 'exited with an error';

        if (preg_match('/\[(?:ERROR|WARN)\]\s*(.+?)(?:\n|$)/', $after, $m)) {
            return "The release is live, but cipi deploy {$how} afterwards: ".trim($m[1]);
        }

        return "The release is live, but cipi deploy {$how} afterwards without saying why. "
            .'Check the deploy log. Cipi before 5.8.1 exits 1 after every successful deploy: run sudo cipi self-update on the server.';
    }

    /**
     * What to check when a deploy published and the command still failed.
     *
     * @return array<int, string>
     */
    public function publishedDeployHints(): array
    {
        return [
            'The release is live: nothing was rolled back.',
            'Check the post-deploy steps of cipi.yml and the deploy log (App → Logs).',
            'Cipi before 5.8.1 exits 1 after every successful deploy started from the API: run sudo cipi self-update on the server.',
        ];
    }

    /**
     * Credentials and one-time values from a job result, in display order.
     *
     * @param  array<string, mixed>  $result
     * @return list<array{label: string, value: string, masked: bool}>
     */
    public function secrets(array $result): array
    {
        // An uninstalled database server names its engine too, and has nothing to keep.
        if ($this->engineUninstall($result) !== null) {
            return [];
        }

        $rows = [];
        $add = function (string $label, mixed $value, bool $masked = false) use (&$rows): void {
            if (is_scalar($value) && (string) $value !== '') {
                $rows[] = ['label' => $label, 'value' => (string) $value, 'masked' => $masked];
            }
        };

        // An application of the marketplace: how one signs in to it comes first.
        $market = is_array($result['marketplace'] ?? null) ? $result['marketplace'] : [];
        $add('Address', $market['address'] ?? null);
        $add('Administrator', $market['username'] ?? null);
        $add($market === [] || isset($market['username']) ? 'Administrator\'s password' : 'Password of the application', $market['password'] ?? null, true);
        $add('API key', $market['api_key'] ?? null, true);

        $ssh = is_array($result['ssh'] ?? null) ? $result['ssh'] : [];
        $add('SSH / SFTP user', $ssh['user'] ?? null);
        $add('SSH password', $ssh['password'] ?? null, true);

        $database = is_array($result['database'] ?? null) ? $result['database'] : [];
        $add('Database user', $database['user'] ?? null);
        $add('Database password', $database['password'] ?? null, true);

        if (! isset($result['ssh'])) {
            $add('Database', is_string($result['database'] ?? null) ? $result['database'] : null);
            $add('Engine', $result['engine'] ?? null);
            $add('Address', $result['address'] ?? null);
            $add('User', $result['user'] ?? $result['username'] ?? null);
            $add('Password', $result['password'] ?? null, true);
            $add('API key', $result['api_key'] ?? null, true);
            $add('Connection URL', $result['url'] ?? null, true);
        }

        $add('Deploy key', $result['deploy_key'] ?? null);
        $add('Webhook URL', $result['webhook'] ?? $result['webhook_url'] ?? null);
        $add('Webhook token', $result['webhook_token'] ?? null, true);

        return $rows;
    }

    /**
     * Where a finished `cipi db backup` left its dump, on the server; null for
     * every other job. Not a credential: the file stays there.
     *
     * @param  array<string, mixed>  $result
     */
    public function backupFile(array $result): ?string
    {
        $file = $result['file'] ?? null;

        return is_string($file) && trim($file) !== '' ? trim($file) : null;
    }

    /**
     * Whether the app's deploy key can read its repository, as checked by Cipi 5.6.0+
     * on app create and on app edit with a new repository or branch (API 1.34+).
     * Null when the result carries no check: older servers, apps without a repository.
     *
     * @param  array<string, mixed>  $result
     * @return array{status: 'ok'|'nobranch'|'denied', branch: ?string, error: ?string, hint: ?string}|null
     */
    public function repositoryAccess(array $result): ?array
    {
        $access = $result['repository_access'] ?? null;
        if (! is_array($access) || ! in_array($access['status'] ?? null, ['ok', 'nobranch', 'denied'], true)) {
            return null;
        }

        $text = fn (mixed $value): ?string => is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;

        return [
            'status' => $access['status'],
            'branch' => $text($access['branch'] ?? null),
            'error' => $text($access['error'] ?? null),
            'hint' => $text($access['hint'] ?? null),
        ];
    }

    /**
     * What a finished `cipi db uninstall` did (API 1.62+ / Cipi 5.34.0+): the
     * server replaced by the other one on its port, or removed — with where
     * the last dumps and the data directory are, the apps that read it, and
     * the default engine afterwards (null: no database server on the machine).
     * Null when the result is not one.
     *
     * @param  array<string, mixed>  $result
     * @return array{action: 'removed'|'switched', label: string, to: ?string, databases: list<string>, dumps: ?string, data_kept: ?string, apps_local: list<string>, default: ?string, local: bool}|null
     */
    public function engineUninstall(array $result): ?array
    {
        $action = $result['action'] ?? null;
        if (! in_array($action, ['removed', 'switched'], true) || ! is_string($result['engine'] ?? null)) {
            return null;
        }

        $text = fn (mixed $value): ?string => is_string($value) && trim($value) !== '' ? trim($value) : null;
        $names = fn (mixed $value): array => array_values(array_filter((array) $value, fn ($name) => is_string($name) && $name !== ''));
        $label = fn (?string $server): ?string => match ($server) {
            'mysql' => 'MySQL',
            'mariadb' => 'MariaDB',
            'pgsql' => 'PostgreSQL',
            default => $server,
        };

        // A removal names what was removed in `server`; a replacement what it was (`from`) and what runs now (`server`).
        $was = $action === 'switched' ? ($text($result['from'] ?? null) ?? $result['engine']) : ($text($result['server'] ?? null) ?? $result['engine']);

        return [
            'action' => $action,
            'label' => (string) $label($was),
            'to' => $action === 'switched' ? $label($text($result['server'] ?? null)) : null,
            'databases' => $names($result['databases'] ?? []),
            'dumps' => $text($result['dumps'] ?? null),
            'data_kept' => $text($result['data_kept'] ?? null),
            'apps_local' => $names($result['apps_local'] ?? []),
            'default' => $label($text($result['default'] ?? null)),
            'local' => $action === 'switched' || $names($result['engines'] ?? []) !== [] || $text($result['default'] ?? null) !== null,
        ];
    }

    /**
     * Build command reported by app create (API 1.34+): a Laravel app's asset
     * build or a Node app's build command.
     *
     * @param  array<string, mixed>  $result
     */
    public function build(array $result): ?string
    {
        $build = $result['build'] ?? null;

        return is_string($build) && trim($build) !== '' ? trim($build) : null;
    }

    /**
     * Result of a cipi.yml apply (job `app-yml-apply`, API 1.35+ / Cipi 5.6.4+).
     * `partial`, `blocked`, `invalid` and `no-file` end as failed jobs but still
     * carry the result. Null when the result is not one.
     *
     * @param  array<string, mixed>  $result
     * @return array{outcome: string, applied: int, failed: int, failures: list<string>, blockers: list<string>, errors: list<string>}|null
     */
    public function ymlApply(array $result): ?array
    {
        $outcome = $result['outcome'] ?? null;
        if (! in_array($outcome, self::YML_OUTCOMES, true)) {
            return null;
        }

        $lines = fn (mixed $list): array => is_array($list)
            ? array_values(array_map('strval', array_filter($list, fn ($l) => is_scalar($l) && trim((string) $l) !== '')))
            : [];

        return [
            'outcome' => $outcome,
            'applied' => is_numeric($result['applied'] ?? null) ? (int) $result['applied'] : 0,
            'failed' => is_numeric($result['failed'] ?? null) ? (int) $result['failed'] : 0,
            'failures' => $lines($result['failures'] ?? null),
            'blockers' => $lines($result['blockers'] ?? null),
            'errors' => $lines($result['errors'] ?? null),
        ];
    }

    /** One line for a cipi.yml apply that did not (fully) apply; null otherwise. */
    private function ymlApplyError(?array $result): ?string
    {
        $yml = $this->ymlApply($result ?? []);
        if ($yml === null) {
            return null;
        }

        $count = fn (int $n, string $word): string => $n.' '.$word.($n === 1 ? '' : 's');

        return match ($yml['outcome']) {
            'partial' => 'cipi.yml applied in part: '.$count($yml['failed'], 'change').' failed, '.$yml['applied'].' applied.',
            'blocked' => 'cipi.yml not applied: '.$count(count($yml['blockers']), 'blocker').' to resolve first.',
            'invalid' => 'cipi.yml is not valid — nothing was applied.',
            'no-file' => 'There is no cipi.yml in the current release.',
            default => null,
        };
    }

    private function isDeployerUsageLine(string $line): bool
    {
        return (bool) preg_match('/^deploy \[-p\|--parallel\]/', trim($line));
    }

    private function isNoiseLine(string $line): bool
    {
        $trimmed = trim($line);

        return in_array($trimmed, ['✔ Ok', '➤ Executing task deploy:failed', '==============='], true)
            || str_starts_with($trimmed, '➤ Executing task ');
    }
}
