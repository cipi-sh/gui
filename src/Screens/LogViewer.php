<?php

namespace CipiGui\Screens;

use CipiGui\Screens\Concerns\InteractsWithCipiServer;
use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;
use CipiGui\Screens\Attributes\On;

class LogViewer extends Screen
{
    use InteractsWithCipiServer;

    /**
     * The logs of each type of app, its own first — what the tabs show until
     * the server says which ones this app has (and all they show on a server
     * that does not say).
     *
     * @var array<string, list<string>>
     */
    private const LOG_TYPES = [
        'laravel' => ['all', 'laravel', 'nginx', 'php', 'worker', 'deploy'],
        'symfony' => ['all', 'symfony', 'nginx', 'php', 'worker', 'deploy'],
        'wordpress' => ['all', 'wordpress', 'nginx', 'php', 'deploy'],
        'node' => ['all', 'node', 'nginx', 'deploy'],
        'laravel-rust' => ['all', 'rust', 'nginx', 'worker', 'deploy'],
        'laravel-go' => ['all', 'go', 'nginx', 'worker', 'deploy'],
        'custom' => ['all', 'nginx', 'php', 'deploy'],
    ];

    /** The log that is the app's own, by type of app: the framework's, or the process's. */
    private const OWN_LOG = ['laravel' => 'laravel', 'symfony' => 'symfony', 'wordpress' => 'wordpress', 'node' => 'node', 'laravel-rust' => 'rust', 'laravel-go' => 'go'];

    /** What a person reads on each tab. */
    public const LOG_LABELS = [
        'all' => 'All', 'app' => 'App', 'nginx' => 'Nginx', 'php' => 'PHP-FPM', 'worker' => 'Workers', 'deploy' => 'Deploy',
        'laravel' => 'Laravel', 'symfony' => 'Symfony', 'wordpress' => 'WordPress', 'node' => 'Node', 'rust' => 'Rust', 'go' => 'Go',
    ];

    private const LARAVEL_LOG_PATH = '/shared/storage/logs/';

    /** The app whose logs are read, given by the page around the viewer. Locked: never set by the browser (4.2.0). */
    #[Locked]
    public string $appName;

    public string $logType = 'all';

    public bool $isCustomApp = false;

    /** laravel | wordpress | symfony | laravel-rust | node | custom — given by the page around the viewer. */
    #[Locked]
    public string $appType = 'laravel';

    /** The log the server says is the app's own (its framework's, or its process's); null until it says. */
    #[Locked]
    public ?string $ownLog = null;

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

    public function mount(string $app, ?int $serverId = null, bool $isCustomApp = false, ?string $appType = null): void
    {
        $this->appName = $app;
        $this->serverId = $serverId ?? session('cipi_gui_server_id');
        $this->isCustomApp = filter_var($isCustomApp, FILTER_VALIDATE_BOOLEAN);
        // A page that does not say the type: what it could always say — custom, or Laravel.
        $this->appType = is_string($appType) && isset(self::LOG_TYPES[$appType]) ? $appType : ($this->isCustomApp ? 'custom' : 'laravel');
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
        $own = $this->ownLogType();

        return match ($type) {
            'php' => 'No PHP-FPM log for this app yet: PHP writes php-fpm-error.log at the first error a request raises.'.match ($own) {
                'laravel' => ' A Laravel app logs its own errors under Laravel.',
                'symfony' => ' A Symfony app logs its own errors under Symfony.',
                'wordpress' => ' WordPress logs its own under WordPress, once its debug log is on.',
                default => '',
            },
            'laravel' => 'No Laravel log for this app yet: Laravel writes storage/logs/laravel.log at its first entry.',
            'symfony' => 'No Symfony log for this app yet: Symfony writes var/log/prod.log at its first entry — when Monolog writes to a file. An app that logs to stderr has its lines under PHP-FPM.',
            'wordpress' => 'No WordPress log for this app yet: WordPress writes one only when it is asked to. In the app\'s .env set WP_DEBUG=true and WP_DEBUG_LOG=/home/'.$this->appName.'/logs/wordpress.log (Environment); errors are under PHP-FPM meanwhile.',
            'node' => 'No Node log for this app yet: it is what the app\'s process prints, written from its first start.',
            'rust' => 'No log for this app yet: it is what the app\'s process prints and what it writes under storage/logs, from its first start.',
            'go' => 'No log for this app yet: it is what the app\'s process prints and what it writes under storage/logs, from its first start.',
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
        $this->availableTypes = array_values(array_filter((array) ($data['available_types'] ?? []), fn ($t) => is_string($t) && isset(self::LOG_LABELS[$t])));
        $own = $data['app_log'] ?? null;
        $this->ownLog = is_string($own) && isset(self::LOG_LABELS[$own]) ? $own : null;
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
        // The server lists the logs this app has, its own first: Laravel's for a Laravel app,
        // Symfony's for a Symfony one, WordPress's, a Node process's.
        if ($this->availableTypes !== []) {
            return array_values(array_unique(array_merge(['all'], $this->availableTypes, [$this->logType])));
        }

        return self::LOG_TYPES[$this->appType] ?? self::LOG_TYPES['laravel'];
    }

    /** The log that is the app's own: what the server said, else what the type of app implies. */
    public function ownLogType(): ?string
    {
        return $this->ownLog ?? (self::OWN_LOG[$this->appType] ?? null);
    }

    public function logLabel(string $type): string
    {
        return self::LOG_LABELS[$type] ?? ucfirst($type);
    }

    public function render(): ScreenView
    {
        return $this->view('log-viewer', [
            'types' => array_map(fn (string $type) => ['value' => $type, 'label' => $this->logLabel($type)], $this->logTypeOptions()),
            'own' => $this->ownLogType(),
            'label' => $this->logType === 'all' ? 'all logs' : $this->logLabel($this->logType),
        ]);
    }
}
