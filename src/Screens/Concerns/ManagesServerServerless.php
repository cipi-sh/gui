<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;
use CipiGui\Support\PublicId;

/**
 * Server → Lambda: what the server set up so that its Laravel apps can run on
 * AWS Lambda too (`cipi serverless`, on a server set up for AWS) — the
 * functions' private subnet, the NAT, the proxy that sends offloaded routes
 * to Lambda, the ports open to the functions, the apps on Lambda — and the
 * set-up itself, as a job.
 *
 * Nothing here removes it: that is the server's shell (`sudo cipi serverless
 * uninstall`), once no app is on Lambda.
 */
trait ManagesServerServerless
{
    /** @var array<string, mixed>|null what the server said */
    #[Locked]
    public ?array $slsServer = null;

    /** Why the section cannot be shown: an older server, a token without the ability, AWS not set up. */
    #[Locked]
    public ?string $slsUnavailable = null;

    /** AWS itself is not set up (409): the section points at Server → AWS. */
    #[Locked]
    public bool $slsAwsMissing = false;

    /** instance (default: the server is the functions' way out) or gateway (a NAT gateway, billed by AWS). */
    public string $slsNat = 'instance';

    public function loadServerless(): void
    {
        $this->slsUnavailable = null;
        $this->slsAwsMissing = false;
        try {
            $this->slsServer = $this->client()->serverless();
            if (in_array($this->slsServer['nat'] ?? null, ['instance', 'gateway'], true)) {
                $this->slsNat = (string) $this->slsServer['nat'];
            }
        } catch (CipiApiException $e) {
            $this->slsServer = null;
            $this->slsAwsMissing = $e->getStatusCode() === 409;
            $this->slsUnavailable = $this->slsReason($e);
        }
    }

    /** Subnet, security groups, NAT, proxy, bucket: a job. Run again, it puts back what is missing. */
    public function setupServerless(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }
        $this->resetErrorBag('slsNat');
        if (! in_array($this->slsNat, ['instance', 'gateway'], true)) {
            $this->addError('slsNat', 'The way out of the functions: this server, or a NAT gateway.');

            return;
        }
        $nat = $this->slsNat;
        $this->startJob('Set up Lambda', fn (CipiApiClient $api) => $api->serverlessSetup($nat));
    }

    /**
     * What the Lambda tab draws besides the server's answer: when it was set
     * up, and where AWS itself is set up.
     *
     * @return array<string, mixed>
     */
    protected function tabViewServerless(): array
    {
        return ['sls' => [
            'setupAgo' => \CipiGui\Support\Clock::local(($this->slsServer ?? [])['setup_at'] ?? null)?->diffForHumans(),
            'awsUrl' => route('cipi-gui.server-manage', ['serverId' => PublicId::server($this->serverId), 'tab' => 'aws']),
        ]];
    }

    protected function slsReason(CipiApiException $e): string
    {
        return match (true) {
            $e->getStatusCode() === 403 => 'The panel\'s token cannot use Lambda on this server: it needs the serverless-view and serverless-manage abilities — create it again from Connections.',
            $e->getStatusCode() === 409 => self::versionless(self::plainCliText($e->getMessage())),
            in_array($e->getStatusCode(), [404, 405, 501], true) => 'Lambda for apps needs an up-to-date Cipi on this server: sudo cipi self-update && sudo cipi api update.',
            default => self::versionless(self::plainCliText($e->getMessage())),
        };
    }
}
