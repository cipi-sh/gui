<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;

/**
 * Server → AWS: SES mail and S3 storage for the apps of a server that runs on
 * EC2 (`cipi aws`) — and, on a server that knows them, their databases on
 * RDS, caches on ElastiCache and jobs on SQS. What the server knows — EC2 or
 * not, set up or not, the account, the role, whether only root may use it,
 * the RDS and ElastiCache instances and the apps on each — the IAM policies
 * the account owner creates once (a third one when apps go on Lambda: Server
 * → Lambda; a fourth for RDS, ElastiCache and SQS), and the set-up itself,
 * as a job.
 *
 * Nothing here deletes: an instance, and removing AWS from the server, are
 * the server's shell (`sudo cipi aws instances destroy`, `sudo cipi aws
 * uninstall`). No credential is ever typed into the panel — the server uses
 * the role attached to its instance.
 */
trait ManagesServerAws
{
    /** @var array<string, mixed>|null what the server said */
    #[Locked]
    public ?array $awsServer = null;

    /** Why the section cannot be shown: an older server, a token without the ability. */
    #[Locked]
    public ?string $awsUnavailable = null;

    /** The IAM policies, read when asked for: two, three on a server that knows Lambda, four on one that knows RDS, ElastiCache and SQS. */
    #[Locked]
    public ?array $awsPolicy = null;

    #[Locked]
    public ?string $awsPolicyError = null;

    public function loadAws(): void
    {
        $this->awsUnavailable = null;
        try {
            $this->awsServer = $this->client()->aws();
        } catch (CipiApiException $e) {
            $this->awsServer = null;
            $this->awsUnavailable = $this->awsReason($e);
        }
    }

    /** The policies to paste in the AWS console, with this server's account filled in. */
    public function loadAwsPolicy(): void
    {
        $this->awsPolicyError = null;
        try {
            $this->awsPolicy = $this->client()->awsPolicy();
        } catch (CipiApiException $e) {
            $this->awsPolicy = null;
            $this->awsPolicyError = $this->awsReason($e);
        }
    }

    /** The role checked, the AWS CLI installed, the metadata guard on: a job. */
    public function installAws(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }
        $this->startJob('Set up AWS', fn (CipiApiClient $api) => $api->awsInstall());
    }

    /** A policy document, indented, for a code block. */
    public function awsPolicyJson(mixed $doc): string
    {
        return (string) json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    protected function awsReason(CipiApiException $e): string
    {
        return match (true) {
            $e->getStatusCode() === 403 => 'The panel\'s token cannot read AWS on this server: it needs the aws-view and aws-manage abilities — create it again from Connections.',
            $e->getStatusCode() === 409 => self::versionless(self::plainCliText($e->getMessage())),
            // No route: an API from before AWS. A 503 is the server's own answer — an older Cipi says so, and versionless() words it.
            in_array($e->getStatusCode(), [404, 405, 501], true) => 'SES and S3 for apps need an up-to-date Cipi on this server: sudo cipi self-update && sudo cipi api update.',
            default => self::versionless(self::plainCliText($e->getMessage())),
        };
    }
}
