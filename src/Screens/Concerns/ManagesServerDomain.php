<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;

/**
 * Server → Domain: a wildcard record that points at the server —
 * `*.example.com`, or a level down, `*.cipi.example.com`. Under it Cipi
 * answers the Git webhook of every app (so the cipi/agent package is
 * optional), suggests a name for the API and makes the previews of a branch.
 *
 * Setting and removing are jobs: the DNS is checked, a certificate issued
 * and each app's webhook moved on its Git provider.
 */
trait ManagesServerDomain
{
    /** @var array<string, mixed>|null what the server said */
    #[Locked]
    public ?array $serverDomain = null;

    public string $serverDomainInput = '';

    /** Ask a certificate for the webhook host (Git providers call https). */
    public bool $serverDomainSsl = true;

    /** The server sits behind a proxy it cannot see through: skip the DNS check. */
    public bool $serverDomainSkipDns = false;

    #[Locked]
    public ?string $serverDomainRefused = null;

    public function loadServerDomain(): void
    {
        $this->serverDomainRefused = null;
        $this->serverDomain = $this->client()->serverDomain();
        if ($this->serverDomainInput === '') {
            $this->serverDomainInput = (string) ($this->serverDomain['wildcard'] ?? '');
        }
    }

    /** "*.Example.com" or "example.com" → "*.example.com"; null for what is not a domain. */
    public static function serverDomainWildcard(string $input): ?string
    {
        $domain = strtolower(trim($input));
        if (str_starts_with($domain, '*.')) {
            $domain = substr($domain, 2);
        }
        $domain = rtrim($domain, '.');
        if ($domain === '' || strlen($domain) > 253
            || ! preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*\.[a-z]{2,}$/', $domain)) {
            return null;
        }

        return '*.'.$domain;
    }

    public function saveServerDomain(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->resetErrorBag('serverDomainInput');
        $this->serverDomainRefused = null;
        $wildcard = self::serverDomainWildcard($this->serverDomainInput);
        if ($wildcard === null) {
            $this->addError('serverDomainInput', 'Enter a wildcard record that points at this server: *.example.com, or *.cipi.example.com.');

            return;
        }
        $this->serverDomainInput = $wildcard;

        try {
            $this->dispatchJob(
                $this->client()->setServerDomain($wildcard, $this->serverDomainSsl, $this->serverDomainSkipDns),
                'Server domain '.$wildcard,
            );
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                $this->serverDomainRefused = self::versionless(self::plainCliText($e->getMessage()));

                return;
            }
            $this->handleApiError($e);
        }
    }

    public function removeServerDomain(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->serverDomainRefused = null;
        try {
            $this->dispatchJob($this->client()->removeServerDomain(), 'Remove the server domain');
            $this->serverDomainInput = '';
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                $this->serverDomainRefused = self::versionless(self::plainCliText($e->getMessage()));

                return;
            }
            $this->handleApiError($e);
        }
    }

    /** Every app's webhook endpoint written again (a vhost changed by hand, an app that lost its own). */
    public function syncServerDomain(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        try {
            $this->serverDomain = $this->client()->syncServerDomain();
            $this->dispatch('notify', type: 'success', message: 'Webhook endpoints written again.');
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                $this->serverDomainRefused = self::versionless(self::plainCliText($e->getMessage()));

                return;
            }
            $this->handleApiError($e);
        }
    }
}
