<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\CipiApiClient;
use CipiGui\Support\AwsData;
use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;

/**
 * App → AWS: the app's mail through Amazon SES and its files on an S3 bucket
 * of its own (`cipi aws`, on a server that runs on EC2) — for Laravel,
 * Symfony and WordPress apps. The server gives the app an IAM user of its
 * own and writes its key where the app reads it; the panel never sees the
 * secret.
 *
 * On a server that knows them, the app's database on RDS (Laravel, Symfony,
 * WordPress), its cache on ElastiCache for Valkey and its jobs on SQS
 * (Laravel, Symfony): on an instance the server's apps share, or one of the
 * app's own. The database keeps the server's engine, so moving it is a copy.
 *
 * Who may view the app sees the state, the DKIM records and what the code
 * still needs; who may edit it turns each one on and off, copies existing
 * files and rotates the key — each a job. Nothing here deletes an identity,
 * a bucket, a database, a cache, queues or an instance: that is the
 * server's shell.
 */
trait ManagesAppAws
{
    /** What the server said: {app, target, region, user, key_id, mail, storage}. */
    #[Locked]
    public ?array $appAws = null;

    public bool $appAwsLoaded = false;

    /** Why nothing is shown: AWS not set up, not on EC2, an older server, a token without the ability. */
    #[Locked]
    public ?string $appAwsUnavailable = null;

    /** AWS is not set up on the server (409): the section points at Server → AWS. */
    #[Locked]
    public bool $appAwsNotSetUp = false;

    /** {ok, checks: [{status, item, hint}]}; null until checked. */
    #[Locked]
    public ?array $appAwsDoctor = null;

    public ?string $appAwsDoctorError = null;

    public string $awsMailDomain = '';

    public bool $awsMailForce = false;

    /** Comma- or space-separated: avatars/, media/ — empty: all private. */
    public string $awsPublic = '';

    public bool $awsStorageForce = false;

    public string $awsSyncFrom = '';

    public string $awsSyncTo = '';

    /** RDS: an instance of the app's own instead of the server's shared one. */
    public bool $awsDbDedicated = false;

    public string $awsDbClass = AwsData::DB_CLASS;

    /** GB, 20 to 6000 — for an instance created now. */
    public string $awsDbStorage = '20';

    /** copy: the server's database copied; replace: copied over what RDS holds; none: not copied. */
    public string $awsDbCopy = 'copy';

    /** A Symfony or WordPress app has no maintenance mode: copying it is asked for. */
    public bool $awsDbForce = false;

    public bool $awsCacheDedicated = false;

    public string $awsCacheClass = AwsData::CACHE_CLASS;

    /** Laravel sessions on ElastiCache too. */
    public bool $awsCacheSessions = false;

    /** Comma- or space-separated, the first is the default queue. */
    public string $awsQueueNames = 'default';

    public function loadAppAws(): void
    {
        $this->appAwsUnavailable = null;
        $this->appAwsNotSetUp = false;
        try {
            $data = $this->client()->appAws($this->appName);
            $this->appAws = $data;
            $mail = is_array($data['mail'] ?? null) ? $data['mail'] : null;
            $storage = is_array($data['storage'] ?? null) ? $data['storage'] : null;
            if ($mail && $this->awsMailDomain === '') {
                $this->awsMailDomain = (string) ($mail['domain'] ?? '');
            }
            if ($storage) {
                $this->awsPublic = implode(', ', array_map('strval', (array) ($storage['public'] ?? [])));
            }
            // What the app has on RDS, ElastiCache and SQS: an instance already given keeps its kind.
            if (is_array($data['database'] ?? null)) {
                $this->awsDbDedicated = ($data['database']['shared'] ?? null) === false;
                $this->awsDbClass = (string) ($data['database']['class'] ?? $this->awsDbClass);
            }
            if (is_array($data['cache'] ?? null)) {
                $this->awsCacheDedicated = ($data['cache']['shared'] ?? null) === false;
                $this->awsCacheClass = (string) ($data['cache']['class'] ?? $this->awsCacheClass);
                $this->awsCacheSessions = (bool) ($data['cache']['sessions'] ?? false);
            }
            if (is_array($data['queues'] ?? null) && ! empty($data['queues']['names'])) {
                $this->awsQueueNames = implode(', ', array_map('strval', (array) $data['queues']['names']));
            }
        } catch (CipiApiException $e) {
            $this->appAws = null;
            $this->appAwsNotSetUp = $e->getStatusCode() === 409;
            $this->appAwsUnavailable = $this->appAwsReason($e);
        } finally {
            $this->appAwsLoaded = true;
        }
    }

    public function checkAppAws(): void
    {
        $this->appAwsDoctorError = null;
        try {
            $this->appAwsDoctor = $this->client()->appAwsDoctor($this->appName);
        } catch (CipiApiException $e) {
            $this->appAwsDoctor = null;
            $this->appAwsDoctorError = $this->appAwsReason($e);
        }
    }

    public function awsMailOn(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->resetErrorBag('awsMailDomain');
        $domain = strtolower(trim($this->awsMailDomain));
        if (! self::awsDomainOk($domain)) {
            $this->addError('awsMailDomain', 'The domain the app sends from: example.com');

            return;
        }
        $force = $this->awsMailForce;
        if ($this->startJob('Mail through SES', fn (CipiApiClient $api) => $api->appAwsMailOn($this->appName, $domain, $force))) {
            $this->awsMailForce = false;
        }
    }

    public function awsMailOff(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->startJob('Mail back to its earlier settings', fn (CipiApiClient $api) => $api->appAwsMailOff($this->appName));
    }

    public function awsStorageOn(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->resetErrorBag('awsPublic');
        $prefixes = self::awsPrefixes($this->awsPublic);
        if (is_string($prefixes)) {
            $this->addError('awsPublic', $prefixes);

            return;
        }
        $force = $this->awsStorageForce;
        $label = ($this->appAws['storage']['attached'] ?? false) ? 'Public prefixes of the bucket' : 'Files on S3';
        if ($this->startJob($label, fn (CipiApiClient $api) => $api->appAwsStorageOn($this->appName, $prefixes, $force))) {
            $this->awsStorageForce = false;
        }
    }

    public function awsStorageOff(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->startJob('Files back on the server\'s disk', fn (CipiApiClient $api) => $api->appAwsStorageOff($this->appName));
    }

    public function awsSync(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->resetErrorBag(['awsSyncFrom', 'awsSyncTo']);
        $from = trim($this->awsSyncFrom);
        $to = trim($this->awsSyncTo);
        if ($from !== '' && (! preg_match('#^[A-Za-z0-9._-][A-Za-z0-9._/-]{0,254}$#', $from) || str_contains($from, '..'))) {
            $this->addError('awsSyncFrom', 'A folder inside the app\'s ~/shared, without .. (storage/app/public)');

            return;
        }
        if ($from === '' && ($this->appAws['target'] ?? '') !== 'wp-config') {
            $this->addError('awsSyncFrom', 'The folder to copy, inside the app\'s ~/shared (storage/app/public)');

            return;
        }
        if ($to !== '' && ! self::awsPrefixOk($to)) {
            $this->addError('awsSyncTo', 'A prefix of the bucket: relative, lower case, ending with / (media/)');

            return;
        }
        $this->startJob('Copy files to the bucket', fn (CipiApiClient $api) => $api->appAwsSync($this->appName, $from !== '' ? $from : null, $to !== '' ? $to : null));
    }

    public function awsRotateKey(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->startJob('Rotate the AWS key', fn (CipiApiClient $api) => $api->appAwsRotateKey($this->appName));
    }

    public function awsDatabaseOn(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->resetErrorBag(['awsDbClass', 'awsDbStorage', 'awsDbCopy']);
        $given = is_array($this->appAws['database'] ?? null);
        $options = AwsData::dbOptions($given, $this->awsDbDedicated, $this->awsDbClass, $this->awsDbStorage, $this->awsDbCopy,
            $this->awsDbForce && ($this->appAws['target'] ?? '') !== 'laravel');
        if (isset($options['errors'])) {
            foreach ($options['errors'] as $field => $message) {
                $this->addError($field, $message);
            }

            return;
        }
        if ($this->startJob('Database on RDS', fn (CipiApiClient $api) => $api->appAwsDatabaseOn($this->appName, $options))) {
            $this->awsDbForce = false;
            $this->awsDbCopy = 'copy';
        }
    }

    public function awsDatabaseOff(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->startJob('Database back on the server', fn (CipiApiClient $api) => $api->appAwsDatabaseOff($this->appName));
    }

    public function awsCacheOn(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->resetErrorBag('awsCacheClass');
        $given = is_array($this->appAws['cache'] ?? null);
        $options = AwsData::cacheOptions($given, $this->awsCacheDedicated, $this->awsCacheClass,
            ($this->appAws['target'] ?? '') === 'laravel' ? $this->awsCacheSessions : null);
        if (isset($options['errors'])) {
            foreach ($options['errors'] as $field => $message) {
                $this->addError($field, $message);
            }

            return;
        }
        $this->startJob('Cache on ElastiCache', fn (CipiApiClient $api) => $api->appAwsCacheOn($this->appName, $options));
    }

    public function awsCacheOff(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->startJob('Cache back on the server', fn (CipiApiClient $api) => $api->appAwsCacheOff($this->appName));
    }

    public function awsQueuesOn(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->resetErrorBag('awsQueueNames');
        $names = AwsData::queueList($this->awsQueueNames);
        if (is_string($names)) {
            $this->addError('awsQueueNames', $names);

            return;
        }
        $this->startJob('Jobs on SQS', fn (CipiApiClient $api) => $api->appAwsQueuesOn($this->appName, $names));
    }

    public function awsQueuesOff(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->startJob('Jobs back on the app\'s queue', fn (CipiApiClient $api) => $api->appAwsQueuesOff($this->appName));
    }

    /** How the app is wired, in words. */
    public function awsTargetLabel(?string $target): string
    {
        return match ($target) {
            'laravel' => 'Laravel — .env',
            'symfony' => 'Symfony — .env',
            'wp-dotenv' => 'WordPress (Bedrock) — .env',
            'wp-config' => 'WordPress — wp-config.php',
            default => 'not a Laravel, Symfony or WordPress app',
        };
    }

    public static function awsDomainOk(string $domain): bool
    {
        return preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain) === 1;
    }

    public static function awsPrefixOk(string $prefix): bool
    {
        return preg_match('#^[a-z0-9][a-z0-9._/-]{0,126}/$#', $prefix) === 1 && ! str_contains($prefix, '..') && ! str_contains($prefix, '//');
    }

    /**
     * "avatars/, media/" into prefixes, once each, in order — or why not.
     *
     * @return list<string>|string
     */
    public static function awsPrefixes(string $text): array|string
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $p) {
            if ($p === 'none') {
                continue;
            }
            if (! self::awsPrefixOk($p)) {
                return "Not a prefix of the bucket: {$p} — relative, lower case, ending with / (avatars/, media/public/)";
            }
            $out[$p] = true;
        }
        if (count($out) > 10) {
            return 'At most 10 public prefixes.';
        }

        return array_keys($out);
    }

    protected function appAwsReason(CipiApiException $e): string
    {
        return match (true) {
            $e->getStatusCode() === 403 => 'The panel\'s token cannot use AWS on this server: it needs the aws-view and aws-manage abilities — create it again from Connections.',
            $e->getStatusCode() === 409 => self::versionless(self::plainCliText($e->getMessage())),
            // No route: an API from before AWS. A 503 is the server's own answer — an older Cipi says so, and versionless() words it.
            in_array($e->getStatusCode(), [404, 405, 501], true) => 'SES and S3 for apps need an up-to-date Cipi on this server: sudo cipi self-update && sudo cipi api update.',
            default => self::versionless(self::plainCliText($e->getMessage())),
        };
    }
}
