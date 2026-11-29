<?php

namespace CipiGui\Livewire;

use CipiGui\Livewire\Concerns\InteractsWithCipiServer;
use CipiGui\Services\CipiApiException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class LogViewer extends Component
{
    use InteractsWithCipiServer;

    /** @var list<string> */
    private const LOG_TYPES = ['all', 'nginx', 'php', 'worker', 'deploy', 'laravel'];

    private const LARAVEL_LOG_PATH = '/shared/storage/logs/';

    /** The app whose logs are read, given by the page around the viewer. Locked: never set by the browser (4.2.0). */
    #[Locked]
    public string $appName;

    public string $logType = 'all';

    public bool $isCustomApp = false;

    public int $page = 1;

    public int $perPage = 100;

    /** @var array<int, array> */
    public array $files = [];

    /** @var array<int, string> */
    public array $availableTypes = [];

    /** @var array<int, string> */
    public array $warnings = [];

    public ?string $hint = null;

    public bool $loading = true;

    public bool $autoRefresh = false;

    public function mount(string $app, ?int $serverId = null, bool $isCustomApp = false): void
    {
        $this->appName = $app;
        $this->serverId = $serverId ?? session('cipi_gui_server_id');
        $this->isCustomApp = filter_var($isCustomApp, FILTER_VALIDATE_BOOLEAN);
        $this->logType = 'all';
        // Nothing is read here: the tab is sent at once ("Loading logs…") and
        // wire:init in the view calls loadLogs() — a read is a `sudo cipi …`
        // on the server, and the whole app page waited for it (4.2.0).
    }

    public function updatedLogType(): void
    {
        $this->page = 1;
        $this->loadLogs();
    }

    public function updatedAutoRefresh(): void
    {
        if ($this->autoRefresh) {
            $this->page = 1;
        }
    }

    public function nextPage(): void
    {
        $this->page++;
        $this->loadLogs();
    }

    public function prevPage(): void
    {
        if ($this->page > 1) {
            $this->page--;
            $this->loadLogs();
        }
    }

    public function refresh(): void
    {
        $this->loadLogs();
    }

    public function polledRefresh(): void
    {
        if ($this->autoRefresh) {
            $this->loadLogs();
        }
    }

    /** A job of the app finished on the page around this viewer (a deploy, a command): its log has new lines. */
    #[On('app-job-finished')]
    public function reloadAfterJob(): void
    {
        $this->loadLogs();
    }

    public function loadLogs(): void
    {
        $this->loading = true;
        $this->error = null;
        $this->hint = null;

        // The viewer reads with the panel's token: the `logs` ability on this app,
        // on this server, is asked of Access at every read — the page around the
        // viewer checking it once, when it rendered the tab, is not enough.
        if (! $this->appAllowed('logs', (int) ($this->serverId ?? 0), $this->appName)) {
            $this->files = [];
            $this->availableTypes = [];
            $this->warnings = [];
            $this->autoRefresh = false;
            $this->loading = false;

            return;
        }

        try {
            $data = $this->fetchLogs($this->logType);
            $this->applyLogPayload($data);

            if ($this->files === [] && $this->logType === 'laravel') {
                $fallback = $this->fetchLogs('all');
                $laravelFiles = $this->filterFilesForType($fallback['files'] ?? [], 'laravel');
                if ($laravelFiles !== []) {
                    $this->applyLogPayload(array_merge($fallback, ['files' => $laravelFiles]));
                    $this->hint = 'Loaded Laravel logs from the combined app log snapshot.';
                }
            }

            // No file at all. When the server could not answer, its warnings say
            // so (and what to run); otherwise it answered that the app has no
            // log of this kind yet — which is not a server to update.
            if ($this->files === [] && $this->warnings === []) {
                $this->hint = $this->noFileHint($this->logType);
            }
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
            $this->files = [];
        } finally {
            $this->loading = false;
        }
    }

    /** What it means that the app has no log file of a kind: when each one appears. */
    protected function noFileHint(string $type): string
    {
        return match ($type) {
            'php' => 'No PHP-FPM log for this app yet: PHP writes php-fpm-error.log at the first error a request raises. A Laravel app logs its own errors under Laravel.',
            'laravel' => 'No Laravel log for this app yet: Laravel writes storage/logs/laravel.log at its first entry.',
            'worker' => 'No worker log for this app: it has no worker, or none has written yet.',
            'deploy' => 'No deploy log for this app yet: it is written at the first deploy.',
            'nginx' => 'No Nginx log for this app yet.',
            default => 'No log file for this app yet.',
        };
    }

    /** @return array<string, mixed> */
    protected function fetchLogs(string $type): array
    {
        return $this->client()->appLogs($this->appName, [
            'type' => $type,
            'page' => $this->page,
            'per_page' => $this->perPage,
        ]);
    }

    /** @param  array<string, mixed>  $data */
    protected function applyLogPayload(array $data): void
    {
        $this->availableTypes = $data['available_types'] ?? [];
        $this->warnings = $data['warnings'] ?? [];
        $this->files = $this->normalizeFiles($this->filterFilesForType($data['files'] ?? [], $this->logType));
    }

    /** @param  array<int, array<string, mixed>>  $files */
    protected function filterFilesForType(array $files, string $type): array
    {
        if ($type !== 'laravel') {
            return $files;
        }

        return array_values(array_filter(
            $files,
            fn (array $file) => str_contains((string) ($file['path'] ?? ''), self::LARAVEL_LOG_PATH),
        ));
    }

    /** @param  array<int, array<string, mixed>>  $files */
    protected function normalizeFiles(array $files): array
    {
        $normalized = [];

        foreach ($files as $file) {
            $lines = $file['lines'] ?? [];
            if (! is_array($lines)) {
                $lines = [];
            }

            $lines = array_values(array_filter($lines, fn ($line) => is_string($line) && $line !== ''));

            // A file with no lines is kept: it exists and is empty (laravel.log
            // since its last rotation, the PHP error log before its first
            // error), or this page is older than its first line. Dropping it
            // made an empty laravel.log read as a server that sent nothing.
            if (! is_string($file['path'] ?? null) || $file['path'] === '') {
                continue;
            }

            $file['lines'] = $lines;
            $file['empty'] = $lines === [] && (int) ($file['total_lines'] ?? 0) === 0;
            $normalized[] = $file;
        }

        return $normalized;
    }

    /** @return list<string> */
    public function logTypeOptions(): array
    {
        // The API lists the types that exist for this app (no php/laravel for Node apps).
        if ($this->availableTypes !== []) {
            return array_values(array_unique(array_merge(['all'], $this->availableTypes, [$this->logType])));
        }

        return self::LOG_TYPES;
    }

    public function render()
    {
        return view('cipi-gui::livewire.log-viewer');
    }
}
