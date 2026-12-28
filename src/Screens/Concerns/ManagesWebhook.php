<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;

/**
 * App → Deploy → Git webhook, for every type of app: where a push goes, who
 * answers it — the app's own cipi/agent, or Cipi on the server's domain —
 * whether it deploys by itself, and its secret.
 *
 * The secret is asked of the server only when somebody asks to see it, and
 * is kept off the page otherwise: what the browser holds of this card is
 * what it shows.
 */
trait ManagesWebhook
{
    /** @var array<string, mixed>|null what the server said, without the secret */
    #[Locked]
    public ?array $webhook = null;

    public bool $webhookLoaded = false;

    /** Why the card has nothing to show: an older server, a token without the ability. */
    #[Locked]
    public ?string $webhookUnavailable = null;

    /** The secret, once asked for. */
    #[Locked]
    public ?string $webhookSecret = null;

    /** What the server said after a new secret: whether the Git provider has it. */
    #[Locked]
    public ?string $webhookNotice = null;

    public function loadWebhook(): void
    {
        $this->webhookLoaded = false;
        $this->webhookUnavailable = null;
        $this->webhookSecret = null;

        if (! $this->allowed('edit')) {
            return;
        }

        try {
            $data = $this->client()->showWebhook($this->appName);
            if (! array_key_exists('available', $data)) {
                // An answer that says nothing: not a server that has no webhook for the app.
                $this->webhook = null;
                $this->webhookUnavailable = 'Managing the webhook from here needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).';

                return;
            }
            $this->syncWebhook($data);
        } catch (CipiApiException $e) {
            $this->webhook = null;
            $this->webhookUnavailable = $this->webhookUnavailableReason($e);
        } finally {
            $this->webhookLoaded = true;
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function syncWebhook(array $data): void
    {
        unset($data['token']);
        $this->webhook = $data;
    }

    protected function webhookUnavailableReason(CipiApiException $e): string
    {
        return match (true) {
            $e->getStatusCode() === 403 => 'The panel\'s token cannot read the webhook: it needs the apps-edit ability — create a new one from Connections.',
            in_array($e->getStatusCode(), [404, 405, 501, 503], true) => 'Managing the webhook from here needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).',
            default => self::versionless(self::plainCliText($e->getMessage())),
        };
    }

    /** The secret is read when it is asked for, and forgotten when it is hidden. */
    public function toggleWebhookSecret(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        if ($this->webhookSecret !== null) {
            $this->webhookSecret = null;

            return;
        }

        try {
            $data = $this->client()->showWebhook($this->appName);
            $token = $data['token'] ?? null;
            $this->webhookSecret = is_string($token) && $token !== '' ? $token : null;
            $this->syncWebhook($data);
            if ($this->webhookSecret === null) {
                $this->dispatch('notify', type: 'info', message: 'This app has no webhook secret.');
            }
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    /** A push deploys by itself (the default), or is ignored. */
    public function setWebhookAuto(bool $on): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        try {
            $this->syncWebhook($this->client()->setWebhookAuto($this->appName, $on));
            $this->patchApp(['webhook_auto' => $on]);
            $this->dispatch('notify', type: 'success', message: $on
                ? 'Automatic deploys on — a push to the branch deploys.'
                : 'Automatic deploys off — a push is ignored; deploy from here when you want to.');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    /** A new secret: the old one stops working at once. */
    public function rotateWebhookSecret(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->webhookNotice = null;
        try {
            $answer = $this->client()->rotateWebhook($this->appName);
            $token = $answer['data']['token'] ?? null;
            $this->syncWebhook($answer['data']);
            // A secret nobody registered for us has to be pasted into the provider: show it.
            $this->webhookSecret = ! $answer['registered'] && is_string($token) && $token !== '' ? $token : null;
            if ($answer['registered']) {
                $this->dispatch('notify', type: 'success', message: 'New secret saved and registered on the Git provider.');
            } else {
                $this->webhookNotice = 'The secret changed on the server. The Git provider still has the old one, so pushes are refused until you set the new secret in the repository\'s webhook.';
            }
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                $this->webhookNotice = self::plainCliText($e->getMessage());

                return;
            }
            $this->handleApiError($e);
        }
    }

    /**
     * A custom PHP app has nothing of its own that answers a push: Cipi does,
     * on the server's domain, and this server has none.
     */
    public function webhookNeedsServerDomain(): bool
    {
        $hook = $this->webhook ?? [];

        return $this->webhookLoaded && ! $this->webhookUnavailable && ! ($hook['available'] ?? false) && ! ($hook['public'] ?? false)
            && ($hook['server_domain'] ?? null) === null
            && ! empty($this->app['custom']) && empty($this->app['node']) && empty($this->app['framework']) && ! empty($this->app['repository']);
    }

    /**
     * Who answers a push, in a sentence.
     *
     * @return array{title: string, text: string}|null
     */
    public function webhookMode(): ?array
    {
        $hook = $this->webhook ?? [];

        return match ($hook['mode'] ?? null) {
            'agent' => [
                'title' => 'Answered by the app',
                'text' => 'The cipi/agent package in the app answers on the app\'s own domain. It comes first wherever it is installed.',
            ],
            'server' => [
                'title' => 'Answered by Cipi',
                'text' => 'Cipi answers on the server\'s domain: nothing to install in the app.',
            ],
            'app' => [
                'title' => 'Answered by Cipi',
                'text' => 'Cipi answers on the app\'s own domain: nothing to install in the app.',
            ],
            default => null,
        };
    }
}
