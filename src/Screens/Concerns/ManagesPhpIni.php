<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;

/**
 * The PHP settings (php.ini) of a server, or of one app: memory and upload
 * limits, timeouts, error display, sessions, OPcache.
 *
 * The server's are written for every PHP installed, FPM and CLI; an app's go
 * in its PHP-FPM pool, and an app without a value of its own follows the
 * server's. What can be written is the server's own catalog: the panel shows
 * the settings it is given and sends back the ones that changed. Writing
 * restarts PHP-FPM, so it is a job.
 *
 * The component says whose settings these are (phpIniApp) and whether the
 * person may change them (phpIniMayWrite).
 */
trait ManagesPhpIni
{
    /** As the server answers: scope, app, php, versions, fpm, settings. */
    public ?array $phpIni = null;

    public ?string $phpIniError = null;

    /**
     * What the form holds, by field name — a setting's name with its dots
     * written `__` (wire:model reads a dot as a nested key).
     *
     * @var array<string, string>
     */
    public array $phpIniForm = [];

    /** The settings almost every site changes sooner or later: shown first. */
    public const PHP_INI_COMMON = [
        'upload_max_filesize', 'post_max_size', 'memory_limit', 'max_execution_time',
        'max_input_time', 'max_input_vars', 'max_file_uploads', 'date.timezone',
    ];

    /** The app's name, or null for the server's settings. */
    abstract protected function phpIniApp(): ?string;

    abstract protected function phpIniMayWrite(): bool;

    public static function phpIniField(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    public function loadPhpIni(): void
    {
        try {
            $data = $this->client()->phpIni($this->phpIniApp());
            $data['settings'] = array_values(array_filter((array) ($data['settings'] ?? []), fn ($s) => is_array($s) && is_string($s['key'] ?? null)
                && preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)*$/', $s['key']) === 1));
            $this->phpIni = $data;
            $this->phpIniError = null;
            $this->phpIniForm = [];
            foreach ($data['settings'] as $setting) {
                $this->phpIniForm[self::phpIniField($setting['key'])] = (string) ($setting['value'] ?? '');
            }
        } catch (CipiApiException $e) {
            // An older server, or a token without the ability: said in the card.
            $this->phpIni = null;
            $this->phpIniError = match (true) {
                $e->getStatusCode() === 403 => $this->phpIniApp() === null
                    ? 'The panel\'s token lacks the php-view ability: create a new one from Connections.'
                    : 'The panel\'s token lacks the apps-view ability: create a new one from Connections.',
                in_array($e->getStatusCode(), [404, 405, 501], true) => 'The PHP settings need an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).',
                default => $e->getMessage(),
            };
        }
    }

    /**
     * The settings in two groups: the ones almost every site changes, and
     * the rest.
     *
     * @return array{common: list<array<string, mixed>>, more: list<array<string, mixed>>}
     */
    public function phpIniGroups(): array
    {
        $common = [];
        $more = [];
        foreach ((array) ($this->phpIni['settings'] ?? []) as $setting) {
            if (in_array($setting['key'], self::PHP_INI_COMMON, true)) {
                $common[array_search($setting['key'], self::PHP_INI_COMMON, true)] = $setting;
            } else {
                $more[] = $setting;
            }
        }
        ksort($common);

        return ['common' => array_values($common), 'more' => $more];
    }

    /** What is wrong with a value typed for a setting of this type, or null. */
    public static function phpIniValueError(string $key, string $type, string $value): ?string
    {
        $ok = match ($type) {
            'size' => preg_match('/^(-1|[0-9]+[KkMmGg]?)$/', $value) === 1,
            'int' => preg_match('/^-?[0-9]+$/', $value) === 1,
            'flag' => in_array(strtolower($value), ['on', 'off', '1', '0', 'true', 'false', 'yes', 'no'], true),
            'tz' => preg_match('#^[A-Za-z]+(/[A-Za-z0-9_+-]+)*$#', $value) === 1,
            'jit' => preg_match('/^(off|on|disable|tracing|function|[0-9]{4})$/i', $value) === 1,
            default => preg_match('#^[A-Za-z0-9_+./:-]{1,64}$#', $value) === 1,
        };
        if ($ok && strlen($value) <= 64) {
            return null;
        }

        return $key.': '.match ($type) {
            'size' => 'a size such as 512K, 64M or 2G, a number of bytes, or -1 for no limit.',
            'int' => 'a whole number.',
            'flag' => 'On or Off.',
            'tz' => 'a timezone such as Europe/Rome or UTC.',
            'jit' => 'off, tracing, function, or four digits.',
            default => 'one word.',
        };
    }

    /** Send what changed in the form: one job, one restart of PHP-FPM. */
    /**
     * The PHP settings as their page reads them: the settings in their two
     * groups, each with the name of its field, and what the heading says.
     *
     * @return array<string, mixed>|null null before the server answered
     */
    public function phpIniView(): ?array
    {
        if ($this->phpIni === null) {
            return null;
        }

        $groups = [];
        $moreOwn = 0;
        foreach ($this->phpIniGroups() as $group => $settings) {
            $groups[$group] = [];
            foreach ($settings as $setting) {
                $own = ! empty($setting['set']);
                if ($group === 'more' && $own) {
                    $moreOwn++;
                }
                $groups[$group][] = [
                    'key' => (string) $setting['key'],
                    'field' => self::phpIniField((string) $setting['key']),
                    'type' => (string) ($setting['type'] ?? ''),
                    'value' => (string) ($setting['value'] ?? ''),
                    'description' => (string) ($setting['description'] ?? ''),
                    'source' => (string) ($setting['source'] ?? 'unset'),
                    'server_value' => (string) ($setting['server_value'] ?? ''),
                    'set' => $own,
                ];
            }
        }

        return [
            'app' => $this->phpIniApp(),
            'write' => $this->phpIniMayWrite(),
            'groups' => $groups,
            'own' => count(array_filter((array) ($this->phpIni['settings'] ?? []), fn ($s) => ! empty($s['set']))),
            'more_own' => $moreOwn,
            'fpm' => (bool) ($this->phpIni['fpm'] ?? true),
            'versions' => array_values(array_filter((array) ($this->phpIni['versions'] ?? []), 'is_string')),
            'php' => (string) ($this->phpIni['php'] ?? ''),
        ];
    }

    public function savePhpIni(): void
    {
        if (! $this->phpIniMayWrite() || $this->phpIni === null) {
            return;
        }
        $this->resetErrorBag('phpIniForm');

        $changed = [];
        foreach ((array) $this->phpIni['settings'] as $setting) {
            $key = $setting['key'];
            $typed = trim((string) ($this->phpIniForm[self::phpIniField($key)] ?? ''));
            // Emptied: left as it is. A value is taken back with its own button.
            if ($typed === '' || $typed === (string) ($setting['value'] ?? '')) {
                continue;
            }
            if ($error = self::phpIniValueError($key, (string) ($setting['type'] ?? ''), $typed)) {
                $this->addError('phpIniForm', $error);

                return;
            }
            $changed[$key] = $typed;
        }
        if ($changed === []) {
            $this->dispatch('notify', type: 'info', message: 'Nothing changed: the values are the ones PHP has now.');

            return;
        }

        $app = $this->phpIniApp();
        $this->startJob(
            $app === null ? 'Set PHP settings' : "Set PHP settings of {$app}",
            fn (CipiApiClient $api) => $api->setPhpIni($app, $changed),
        );
    }

    /** Take one value back: an app follows the server again, the server PHP's default. */
    public function unsetPhpIni(string $key): void
    {
        if (! $this->phpIniMayWrite() || $this->phpIni === null) {
            return;
        }
        $known = array_column((array) $this->phpIni['settings'], 'set', 'key');
        if (! ($known[$key] ?? false)) {
            return;
        }

        $app = $this->phpIniApp();
        $this->startJob(
            $app === null ? "Take {$key} back" : "Take {$key} back for {$app}",
            fn (CipiApiClient $api) => $api->unsetPhpIni($app, [$key]),
        );
    }
}
