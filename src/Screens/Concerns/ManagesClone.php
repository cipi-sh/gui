<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Support\AppEnv;
use CipiGui\Screens\Attributes\Locked;

/**
 * Actions → Clone app: a copy of the app as an app of its own on another
 * domain — a staging copy, a demo (`cipi app clone`, a job).
 *
 * A Laravel app gets the .env without its secrets, Octane, Reverb, search and
 * the shared directories, and a copy of its database. A custom app gets its
 * files and, for each of its databases, one of its own whose user signs in
 * with the source's password; the copied files that name the database are
 * pointed at the clone's. Node, Laravel Rust, Laravel Go, WordPress and
 * Symfony apps are releases of a repository: their copy is a preview.
 *
 * Cloning creates an app on the server: for who manages it.
 */
trait ManagesClone
{
    public bool $showCloneModal = false;

    public string $cloneDomain = '';

    public string $cloneName = '';

    public string $cloneEnv = 'staging';

    public string $cloneBranch = '';

    public bool $cloneWithDb = true;

    /** What the server refused, in its words. */
    #[Locked]
    public ?string $cloneRefused = null;

    /** A Laravel or a custom app — not a preview — on a server the user manages. */
    public function canCloneApp(): bool
    {
        $app = $this->app ?? [];

        return in_array($this->appType($app), ['laravel', 'custom'], true)
            && $this->appPreviewOf($app) === null
            && Access::canManageServer($this->panelUser(), (int) ($this->serverId ?? 0));
    }

    public function openClone(): void
    {
        if (! $this->canCloneApp()) {
            $this->denied();

            return;
        }
        $this->resetErrorBag();
        $this->cloneRefused = null;
        $this->cloneDomain = '';
        $this->cloneName = '';
        $this->cloneEnv = 'staging';
        $this->cloneBranch = '';
        $this->cloneWithDb = true;
        $this->showCloneModal = true;
    }

    public function closeClone(): void
    {
        $this->showCloneModal = false;
    }

    public function cloneApp(): void
    {
        if (! $this->canCloneApp()) {
            $this->denied();

            return;
        }

        $this->cloneRefused = null;
        $isCustom = $this->appType($this->app ?? []) === 'custom';
        foreach (['cloneDomain', 'cloneName', 'cloneEnv', 'cloneBranch'] as $field) {
            $this->{$field} = trim($this->{$field});
        }
        $this->cloneDomain = strtolower($this->cloneDomain);
        $reserved = implode(',', (array) config('cipi-gui.reserved_usernames', []));

        $rules = [
            'cloneDomain' => ['required', 'string', 'max:255', 'regex:/^(\*\.)?([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i'],
            'cloneName' => ['nullable', 'regex:/^[a-z][a-z0-9]{2,31}$/', 'not_in:'.$reserved],
            'cloneEnv' => ['nullable', 'string', 'max:'.AppEnv::MAX_LENGTH, AppEnv::rule()],
        ];
        if (! $isCustom) {
            $rules['cloneBranch'] = ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', 'not_regex:/\.\./'];
        }
        $this->validate($rules, [
            'cloneDomain.required' => 'Enter the domain the copy answers on.',
            'cloneDomain.regex' => 'Enter a hostname such as staging.example.com.',
            'cloneName.regex' => '3 to 32 lowercase letters and digits, starting with a letter.',
            'cloneName.not_in' => 'This name is reserved on Cipi servers.',
            'cloneEnv.regex' => AppEnv::message(),
            'cloneBranch.regex' => 'A branch name: letters, digits, dots, dashes, underscores and slashes.',
            'cloneBranch.not_regex' => 'A branch name has no "..".',
        ]);
        if ($this->cloneDomain === strtolower((string) ($this->app['domain'] ?? ''))) {
            $this->addError('cloneDomain', 'That is this app\'s own domain: the copy needs one of its own.');

            return;
        }

        $payload = array_filter([
            'domain' => $this->cloneDomain,
            'name' => $this->cloneName,
            'env' => $this->cloneEnv,
            'branch' => $isCustom ? '' : $this->cloneBranch,
        ], fn ($v) => $v !== '');
        $payload['with_db'] = $this->cloneWithDb;

        try {
            $this->dispatchJob($this->client()->cloneApp($this->appName, $payload), 'Clone '.$this->appName.' → '.$this->cloneDomain);
            $this->showCloneModal = false;
        } catch (CipiApiException $e) {
            if (in_array($e->getStatusCode(), [409, 422], true)) {
                $this->cloneRefused = self::versionless(self::plainCliText($e->getMessage()));

                return;
            }
            if (in_array($e->getStatusCode(), [404, 405, 501, 503], true) && $isCustom) {
                $this->cloneRefused = 'Cloning a custom app needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).';

                return;
            }
            $this->handleApiError($e);
        }
    }
}
