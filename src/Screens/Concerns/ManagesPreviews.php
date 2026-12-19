<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;

/**
 * App → Previews: a branch of the app's repository on a URL of its own —
 * `<app>-<branch>-<random>.<the server's domain>` — with its own database and
 * certificate, deployed at every push to the branch and removed when the
 * branch is deleted from the repository.
 *
 * A preview is an app like any other, made like the one it comes from: it is
 * created and deleted by who may create apps on the server (its Manage level).
 */
trait ManagesPreviews
{
    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $previews = [];

    public bool $previewsLoaded = false;

    /** Why nothing is shown: an older server, a token without the ability. */
    #[Locked]
    public ?string $previewsUnavailable = null;

    /** The server's domain previews are made under; null when the server has none. */
    #[Locked]
    public ?string $previewsDomain = null;

    public string $previewBranch = '';

    /** empty | copy | none */
    public string $previewDb = 'empty';

    public bool $previewKeep = false;

    /** What the server refused, in its words. */
    #[Locked]
    public ?string $previewRefused = null;

    public function loadPreviews(): void
    {
        $this->previewsLoaded = false;
        $this->previewsUnavailable = null;

        try {
            $data = $this->client()->listPreviews($this->appName);
            $this->previews = array_values(array_filter((array) ($data['previews'] ?? []), fn ($p) => is_array($p) && is_string($p['name'] ?? null) && $p['name'] !== ''));
            $domain = $data['server_domain'] ?? null;
            $this->previewsDomain = is_string($domain) && $domain !== '' ? $domain : null;
        } catch (CipiApiException $e) {
            $this->previews = [];
            $this->previewsUnavailable = match (true) {
                $e->getStatusCode() === 403 => 'The panel\'s token cannot list previews: create a new one from Connections.',
                in_array($e->getStatusCode(), [404, 405, 501, 503], true) => 'Previews need an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).',
                default => self::versionless(self::plainCliText($e->getMessage())),
            };
        } finally {
            $this->previewsLoaded = true;
        }
    }

    /** Creating a preview creates an app on the server: for who manages it. */
    public function canManagePreviews(): bool
    {
        return Access::canManageServer($this->panelUser(), (int) ($this->serverId ?? 0));
    }

    /** A Laravel app always has its database: "none" is for the other types. */
    public function previewDbModes(): array
    {
        $modes = ['empty' => 'A new, empty database', 'copy' => 'A copy of this app\'s database'];
        if ($this->appType($this->app ?? []) !== 'laravel') {
            $modes['none'] = 'No database';
        }

        return $modes;
    }

    public function createPreview(): void
    {
        if (! $this->canManagePreviews()) {
            $this->denied();

            return;
        }

        $this->previewRefused = null;
        $this->previewBranch = trim($this->previewBranch);
        $this->validate([
            'previewBranch' => ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', 'not_regex:/\.\./'],
            'previewDb' => ['required', 'in:'.implode(',', array_keys($this->previewDbModes()))],
        ], [
            'previewBranch.required' => 'Enter the branch to preview.',
            'previewBranch.regex' => 'A branch name: letters, digits, dots, dashes, underscores and slashes.',
            'previewBranch.not_regex' => 'A branch name has no "..".',
        ]);
        if ($this->previewBranch === (string) ($this->app['branch'] ?? '')) {
            $this->addError('previewBranch', 'That is the branch this app itself deploys: a preview is of another branch.');

            return;
        }

        $branch = $this->previewBranch;
        try {
            $this->dispatchJob($this->client()->createPreview($this->appName, $branch, $this->previewDb, $this->previewKeep), 'Preview of '.$branch);
            $this->previewBranch = '';
            $this->previewKeep = false;
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                $this->previewRefused = self::versionless(self::plainCliText($e->getMessage()));

                return;
            }
            $this->handleApiError($e);
        }
    }

    public function deletePreview(string $name): void
    {
        if (! $this->canManagePreviews()) {
            $this->denied();

            return;
        }
        // Only a preview of this app, as the server listed it: the name is not taken from the browser.
        if (! in_array($name, array_column($this->previews, 'name'), true)) {
            return;
        }

        $this->startJob('Delete preview '.$name, fn (CipiApiClient $api) => $api->deletePreview($name));
    }

    /** Kept, or removed, when its branch is deleted from the repository. */
    public function togglePreviewKeep(string $name): void
    {
        if (! $this->canManagePreviews()) {
            $this->denied();

            return;
        }
        foreach ($this->previews as $i => $preview) {
            if (($preview['name'] ?? null) !== $name) {
                continue;
            }
            $keep = ! ($preview['keep'] ?? false);
            try {
                $this->client()->keepPreview($name, $keep);
                $this->previews[$i]['keep'] = $keep;
                $this->dispatch('notify', type: 'success', message: $keep
                    ? 'This preview stays when its branch is deleted.'
                    : 'This preview is removed when its branch is deleted.');
            } catch (CipiApiException $e) {
                $this->handleApiError($e);
            }

            return;
        }
    }
}
