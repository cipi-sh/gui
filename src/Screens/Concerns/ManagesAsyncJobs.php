<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Services\JobOutputParser;
use CipiGui\Screens\Attributes\Locked;

trait ManagesAsyncJobs
{
    /** How many lines of a running job's output the overlay keeps on screen. */
    public const JOB_LIVE_LINES = 200;

    /**
     * The job this component started and polls. Locked, like $jobRunning: the
     * panel reads a job with its own token, and a job's output can hold
     * one-time credentials — with the id writable, a request could make the
     * page fetch any job of the server whose id it knew (4.2.0).
     */
    #[Locked]
    public ?string $activeJobId = null;

    public ?string $activeJobType = null;

    public ?string $activeJobStatus = null;

    public ?string $activeJobOutput = null;

    public ?array $activeJobResult = null;

    public ?int $activeJobStartedAt = null;

    public ?int $activeJobFinishedAt = null;

    #[Locked]
    public bool $jobRunning = false;

    public bool $showJobOverlay = false;

    public string $jobLabel = '';

    public ?string $activeJobError = null;

    public bool $showDeployHints = false;

    /** @var array<int, string> */
    public array $deployHints = [];

    /**
     * Send an async request and open the job overlay.
     *
     * @param  callable(CipiApiClient): array  $request
     */
    protected function startJob(string $label, callable $request): bool
    {
        try {
            $this->dispatchJob($request($this->client()), $label);
            // The red line above the page says what the server answered last:
            // once it takes work again, an error from before is no longer so.
            $this->error = null;

            return true;
        } catch (CipiApiException $e) {
            $this->handleApiError($e);

            return false;
        }
    }

    protected function dispatchJob(array $response, string $label): void
    {
        if (! isset($response['job_id'])) {
            return;
        }

        $this->activeJobId = $response['job_id'];
        $this->activeJobType = null;
        $this->activeJobStatus = $response['status'] ?? 'pending';
        $this->activeJobOutput = null;
        $this->activeJobResult = null;
        $this->activeJobError = null;
        $this->activeJobStartedAt = (int) floor(microtime(true) * 1000);
        $this->activeJobFinishedAt = null;
        $this->showDeployHints = false;
        $this->deployHints = [];
        $this->jobRunning = true;
        $this->showJobOverlay = true;
        $this->jobLabel = $label;
    }

    public function pollJob(): void
    {
        if (! $this->activeJobId || ! $this->jobRunning) {
            return;
        }

        try {
            $data = $this->client()->getJob($this->activeJobId);
            $this->activeJobStatus = $data['status'] ?? 'pending';
            $this->activeJobType = $data['type'] ?? $this->activeJobType;

            if (in_array($this->activeJobStatus, ['completed', 'failed'], true)) {
                $this->jobRunning = false;
                $this->activeJobFinishedAt = (int) floor(microtime(true) * 1000);
                $rawOutput = $data['output'] ?? null;
                $parser = app(JobOutputParser::class);
                $this->activeJobOutput = $rawOutput ? $parser->cleanOutput($rawOutput) : null;
                $this->activeJobResult = is_array($data['result'] ?? null) ? $data['result'] : null;

                if ($this->activeJobStatus === 'completed') {
                    $this->dispatch('notify', type: 'success', message: "{$this->jobLabel} completed.");
                    $this->onJobCompleted($data);
                } elseif ($this->jobDeployPublished()) {
                    // The release went live and the command failed afterwards: the
                    // post-deploy steps, or Cipi before 5.8.1 exiting 1 by mistake.
                    $exitCode = is_numeric($data['exit_code'] ?? null) ? (int) $data['exit_code'] : null;
                    $this->activeJobError = $parser->publishedDeployError($rawOutput ?? '', $exitCode);
                    $this->showDeployHints = true;
                    $this->deployHints = $parser->publishedDeployHints();
                    $this->dispatch('notify', type: 'info', message: $this->activeJobError);
                    $this->onJobFailed($data);
                } else {
                    $this->activeJobError = $parser->extractError($rawOutput ?? '', $this->activeJobResult);
                    $this->showDeployHints = $parser->isDeployFailure($rawOutput ?? '', $data['type'] ?? null);
                    $this->deployHints = $this->showDeployHints ? $parser->deployHints($rawOutput ?? '') : [];
                    $this->dispatch('notify', type: 'error', message: $this->activeJobError);
                    $this->onJobFailed($data);
                }

                $this->surfaceBackgroundJob();
            } elseif (is_string($data['output'] ?? null) && $data['output'] !== '') {
                // cipi/api 1.44+: a running job says what its command has printed
                // so far. The last lines are enough to follow it; the whole
                // output comes with the finished job.
                $lines = explode("\n", app(JobOutputParser::class)->cleanOutput($data['output']));
                $this->activeJobOutput = implode("\n", array_slice($lines, -self::JOB_LIVE_LINES));
            }
        } catch (\Throwable $e) {
            $this->jobRunning = false;
            $this->activeJobStatus = 'failed';
            $this->activeJobError = $e instanceof CipiApiException ? $this->friendlyApiError($e) : $e->getMessage();
            $this->surfaceBackgroundJob();
        }
    }

    /**
     * What a running job has printed so far, as lines — the terminal of the
     * overlay follows it. [] while there is nothing yet, or on a server whose
     * API (before 1.44) gives the output only with the finished job.
     *
     * @return list<string>
     */
    public function jobLiveLines(): array
    {
        if (! $this->jobRunning || ($this->activeJobOutput ?? '') === '') {
            return [];
        }

        return explode("\n", (string) $this->activeJobOutput);
    }

    /**
     * Close the overlay. A job still running is kept and polled on (the overlay
     * partial renders a poller while it is hidden), so the page reloads its
     * data when the job finishes; surfaceBackgroundJob() says when the overlay
     * comes back. A finished job is forgotten.
     */
    public function dismissJob(): void
    {
        if ($this->jobRunning) {
            $this->showJobOverlay = false;

            return;
        }

        $this->activeJobId = null;
        $this->activeJobType = null;
        $this->activeJobStatus = null;
        $this->activeJobOutput = null;
        $this->activeJobResult = null;
        $this->activeJobError = null;
        $this->activeJobStartedAt = null;
        $this->activeJobFinishedAt = null;
        $this->showDeployHints = false;
        $this->deployHints = [];
        $this->jobRunning = false;
        $this->showJobOverlay = false;
        $this->jobLabel = '';
    }

    /**
     * What the page's job overlay reads, beside the state: everything this
     * trait works out from the job — its secrets, the lines it printed, what
     * a deploy, a cipi.yml apply or an uninstall left behind. Sent with every
     * answer of a screen that runs jobs (ScreenRunner::answer()).
     *
     * @return array<string, mixed>
     */
    public function jobView(): array
    {
        if (! $this->showJobOverlay && ! $this->jobRunning) {
            return ['poll_ms' => (int) config('cipi-gui.job_poll_interval_ms', 1500)];
        }
        $done = in_array($this->activeJobStatus, ['completed', 'failed'], true);

        return [
            'poll_ms' => (int) config('cipi-gui.job_poll_interval_ms', 1500),
            'secrets' => $this->jobSecrets(),
            'backup_file' => $this->jobBackupFile(),
            'backup_download' => $done ? $this->jobBackupDownload() : null,
            'live_lines' => $this->jobLiveLines(),
            'published' => $this->jobDeployPublished(),
            'repository' => $done ? $this->jobRepositoryAccess() : null,
            'build' => $done ? $this->jobBuild() : null,
            'yml' => $done ? $this->jobYmlApply() : null,
            'engine_gone' => $this->activeJobStatus === 'completed' ? $this->jobEngineUninstall() : null,
            'app' => is_string($this->activeJobResult['app'] ?? null) ? $this->activeJobResult['app'] : null,
        ];
    }

    /**
     * One-time secrets returned by a finished job (app create, db create/password,
     * webhook rotation, basic auth) as label → value rows for the overlay.
     *
     * @return list<array{label: string, value: string, masked: bool}>
     */
    public function jobSecrets(): array
    {
        return app(JobOutputParser::class)->secrets($this->activeJobResult ?? []);
    }

    /** Where a finished database backup left its dump, on the server; null for every other job. */
    public function jobBackupFile(): ?string
    {
        return app(JobOutputParser::class)->backupFile($this->activeJobResult ?? []);
    }

    /**
     * Whether that dump can be downloaded from here, for the screen that makes
     * backups (Databases); null on every other, and on a server that has no download.
     *
     * @return array{allowed: bool, minutes: int}|null
     */
    protected function jobBackupDownload(): ?array
    {
        return null;
    }

    /**
     * Repository access check in a finished job's result (app create, app edit with
     * a new repository or branch — API 1.34+ / Cipi 5.6.0+); null when absent.
     *
     * @return array{status: string, branch: ?string, error: ?string, hint: ?string}|null
     */
    public function jobRepositoryAccess(): ?array
    {
        return app(JobOutputParser::class)->repositoryAccess($this->activeJobResult ?? []);
    }

    /** Build command in a finished app-create result (API 1.34+); null when absent. */
    public function jobBuild(): ?string
    {
        return app(JobOutputParser::class)->build($this->activeJobResult ?? []);
    }

    /**
     * Outcome of a finished cipi.yml apply (API 1.35+ / Cipi 5.6.4+); null for
     * every other job.
     *
     * @return array{outcome: string, applied: int, failed: int, failures: list<string>, blockers: list<string>, errors: list<string>}|null
     */
    public function jobYmlApply(): ?array
    {
        return app(JobOutputParser::class)->ymlApply($this->activeJobResult ?? []);
    }

    /**
     * What a finished uninstall of a database server did (API 1.62+ / Cipi
     * 5.34.0+): where the last dumps and the data directory are; null for
     * every other job.
     *
     * @return array{action: string, label: string, to: ?string, databases: list<string>, dumps: ?string, data_kept: ?string, apps_local: list<string>, default: ?string, local: bool}|null
     */
    public function jobEngineUninstall(): ?array
    {
        return app(JobOutputParser::class)->engineUninstall($this->activeJobResult ?? []);
    }

    /**
     * A failed `app-deploy` job whose output says the release went live: the
     * deploy itself worked and what ran after it did not — or the server runs
     * Cipi before 5.8.1, which exited 1 after every successful deploy. The
     * overlay shows it as a warning with its own hints, not as a failed deploy.
     */
    public function jobDeployPublished(): bool
    {
        return $this->activeJobStatus === 'failed'
            && $this->activeJobType === 'app-deploy'
            && app(JobOutputParser::class)->deployPublished($this->activeJobOutput ?? '');
    }

    /**
     * A job closed with "Run in background" has finished: the toast says so and
     * the page reloaded its data. The overlay comes back only when a toast
     * cannot carry the outcome — the job failed, or it returned one-time
     * credentials or the path of a backup.
     */
    protected function surfaceBackgroundJob(): void
    {
        if (! $this->showJobOverlay && ($this->activeJobStatus === 'failed' || $this->jobSecrets() !== [] || $this->jobBackupFile() !== null)) {
            $this->showJobOverlay = true;
        }
    }

    protected function onJobCompleted(array $data): void {}

    protected function onJobFailed(array $data): void {}
}
