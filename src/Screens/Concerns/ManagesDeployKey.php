<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;

/**
 * App → Deploy → Deploy key: the key the app reads its repository with — to
 * copy, with its fingerprint, whether Cipi put it on the Git forge or where
 * to add it by hand — and a new one.
 *
 * A new key goes on the forge first when the server has a token for it: a
 * forge that refuses changes nothing, and the way on is a key made without
 * asking it, added to the repository by hand. Deploys fail until it is there.
 *
 * The same answer says the server knows how verbose a deploy can be: the
 * choice next to the Deploy button is offered only then.
 */
trait ManagesDeployKey
{
    private const DEPLOY_KEY_NEEDS_UPDATE = 'Showing the deploy key here needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update). Until then: sudo cipi deploy <app> --key on the server.';

    /** How much Deployer says, as `cipi deploy` takes it: value → [option, what it shows]. */
    public const DEPLOY_VERBOSITY = [
        0 => ['Normal', 'the steps'],
        1 => ['-v', 'the commands it runs'],
        2 => ['-vv', 'the commands and their output'],
        3 => ['-vvv', 'everything'],
    ];

    /** @var array<string, mixed>|null what the server said about the key */
    #[Locked]
    public ?array $deployKey = null;

    public bool $deployKeyLoaded = false;

    /** Why the card has nothing to show: an older server, a token without the ability, an app without a key. */
    #[Locked]
    public ?string $deployKeyUnavailable = null;

    /** The forge's reason for not taking a new key: nothing changed, and the key can be made without it. */
    #[Locked]
    public ?string $deployKeyRefused = null;

    /** Another refusal of the server, in its words (a deploy is running…). */
    #[Locked]
    public ?string $deployKeyError = null;

    /**
     * What a new key left to do: the key the repository still has, and whether
     * somebody has to add the new one.
     *
     * @var array{manual: bool, registered: bool, previous: ?string, previous_removed: bool, access: ?string, error: ?string}|null
     */
    #[Locked]
    public ?array $deployKeyChanged = null;

    /** The server takes -v, -vv and -vvv on a deploy (Cipi 5.34.0+): it answered about the key. */
    #[Locked]
    public bool $deployVerbosityKnown = false;

    /** 0 normal, 1 -v, 2 -vv, 3 -vvv: for the next deploy or rollback started from the Deploy tab. */
    public int $deployVerbose = 0;

    public function loadDeployKey(): void
    {
        $this->deployKeyLoaded = false;
        $this->deployKeyUnavailable = null;

        try {
            $data = $this->client()->deployKey($this->appName);
            if (! array_key_exists('public_key', $data)) {
                // An answer that says nothing: not an app without a key.
                $this->deployKey = null;
                $this->deployKeyUnavailable = self::DEPLOY_KEY_NEEDS_UPDATE;

                return;
            }
            $this->deployKey = $data;
            $this->deployVerbosityKnown = true;
        } catch (CipiApiException $e) {
            $this->deployKey = null;
            // A refusal in the server's words is still an answer of a server that has the route.
            $this->deployVerbosityKnown = in_array($e->getStatusCode(), [403, 409, 422], true);
            $this->deployKeyUnavailable = match (true) {
                $e->getStatusCode() === 403 => 'The panel\'s token cannot read the deploy key: it needs the apps-view or the deploy-manage ability — create a new one from Connections.',
                in_array($e->getStatusCode(), [404, 405, 501], true), $e->getStatusCode() === 503 && ! isset($e->getDetails()['connection']) => self::DEPLOY_KEY_NEEDS_UPDATE,
                default => self::versionless(self::plainCliText($e->getMessage())),
            };
        } finally {
            $this->deployKeyLoaded = true;
        }
    }

    /**
     * A new key. $manual makes it without asking the forge: offered after the
     * forge refused, for a token that cannot manage the repository's deploy keys.
     */
    public function regenerateDeployKey(bool $manual = false): void
    {
        if (! $this->allowed('deploy')) {
            return;
        }

        $this->deployKeyError = null;
        $this->deployKeyChanged = null;

        try {
            $data = $this->client()->regenerateDeployKey($this->appName, $manual);
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422 && $e->forgeRefused() && ! $manual) {
                // The card's title says who refused: the reason is what follows.
                $reason = self::versionless(self::plainCliText($e->getMessage()));
                $this->deployKeyRefused = trim((string) preg_replace('/^.{0,40}? did not take the new key:\s*/u', '', $reason)) ?: $reason;

                return;
            }
            if (in_array($e->getStatusCode(), [409, 422], true)) {
                $this->deployKeyError = self::versionless(self::plainCliText($e->getMessage()));

                return;
            }
            $this->handleApiError($e);

            return;
        }

        $this->deployKeyRefused = null;
        if (! array_key_exists('public_key', $data)) {
            // The key changed and the answer does not show it: read it.
            $this->loadDeployKey();
            $data = $this->deployKey ?? [];
        } else {
            $this->deployKey = $data;
            $this->deployKeyUnavailable = null;
            $this->deployKeyLoaded = true;
        }

        $registered = (bool) ($data['registered'] ?? false);
        $previous = is_string($data['previous_fingerprint'] ?? null) && $data['previous_fingerprint'] !== '' ? $data['previous_fingerprint'] : null;
        $this->deployKeyChanged = [
            'manual' => (bool) ($data['manual'] ?? $manual),
            'registered' => $registered,
            'previous' => $previous,
            'previous_removed' => (bool) ($data['previous_removed'] ?? false),
            'access' => is_string($data['repository_access'] ?? null) ? $data['repository_access'] : null,
            'error' => is_string($data['repository_error'] ?? null) && $data['repository_error'] !== '' ? self::plainCliText($data['repository_error']) : null,
        ];

        $forge = $this->deployKeyForge();
        if ($registered) {
            $this->dispatch('notify', type: 'success', message: "New deploy key, added to the repository on {$forge} by Cipi.");
        } elseif (! ($data['needed'] ?? true)) {
            $this->dispatch('notify', type: 'success', message: 'New deploy key.');
        } else {
            $this->dispatch('notify', type: 'info', message: 'New deploy key made. Deploys fail until you add it to the repository.');
        }
    }

    /** Leave the forge's refusal: the key is the one it was. */
    public function dismissDeployKeyRefusal(): void
    {
        $this->deployKeyRefused = null;
    }

    /** "GitHub", "GitLab"… — "the Git forge" when the server does not say. */
    public function deployKeyForge(): string
    {
        $key = $this->deployKey ?? [];
        $label = $key['provider_label'] ?? null;
        if (is_string($label) && $label !== '') {
            return $label;
        }
        $provider = $key['provider'] ?? null;

        return is_string($provider) && $provider !== '' ? ucfirst($provider) : 'the Git forge';
    }

    /** Cipi can put a new key on the repository itself: a forge it knows, with a token saved on the server. */
    public function deployKeyGoesOnForge(): bool
    {
        $key = $this->deployKey ?? [];

        return ($key['token'] ?? false) === true && is_string($key['provider'] ?? null) && $key['provider'] !== '';
    }

    /** The question asked before a new key is made: what stops working, and until when. */
    public function deployKeyConfirm(): string
    {
        $app = $this->appName;
        if (! (($this->deployKey ?? [])['needed'] ?? true)) {
            return "Make a new deploy key for {$app}? The app reads its repository without a key, so deploys go on as they are.";
        }
        if ($this->deployKeyGoesOnForge()) {
            $forge = $this->deployKeyForge();

            return "Make a new deploy key for {$app}? Cipi adds the new key to the repository on {$forge} first and takes the old one off. If {$forge} refuses, nothing changes.";
        }

        return "Make a new deploy key for {$app}? Cipi cannot add it to the repository: deploys of {$app} fail until you add the new key there yourself.";
    }

    /** The verbosity to send with a deploy or a rollback: 0 on a server that does not take one. */
    protected function deployVerbosity(): int
    {
        return $this->deployVerbosityKnown ? max(0, min(3, $this->deployVerbose)) : 0;
    }

    /** " -vv" after the job's name, so the overlay and the toast say which deploy this was. */
    protected function deployVerbosityLabel(): string
    {
        $verbose = $this->deployVerbosity();

        return $verbose > 0 ? ' '.self::DEPLOY_VERBOSITY[$verbose][0] : '';
    }
}
