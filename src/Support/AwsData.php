<?php

namespace CipiGui\Support;

/**
 * An app's database on RDS, its cache on ElastiCache and its jobs on SQS
 * (`cipi aws database|cache|queues`): what the panel's forms send, checked
 * as the server would check it, and how an instance is named in words.
 * Pure functions — App → AWS and Server → AWS use them, the tests too.
 */
final class AwsData
{
    public const DB_CLASS = 'db.t4g.micro';

    public const CACHE_CLASS = 'cache.t4g.micro';

    /**
     * What the database form sends, or the errors by field — what the server
     * would refuse. An app that already has an instance keeps it: its kind,
     * class and size are not sent.
     *
     * @return array{dedicated?: bool, class?: string, storage?: int, copy?: bool, replace?: bool, force?: bool}|array{errors: array<string, string>}
     */
    public static function dbOptions(bool $given, bool $dedicated, string $class, string $storage, string $copy, bool $force): array
    {
        $errors = [];
        $out = [];
        if (! $given) {
            $class = strtolower(trim($class));
            $storage = trim($storage);
            if (! preg_match('/^db\.[a-z0-9]+\.[a-z0-9]+$/', $class) || strlen($class) > 40) {
                $errors['awsDbClass'] = 'An RDS instance class: db.t4g.micro, db.t4g.small, db.m7g.large';
            }
            if (! preg_match('/^[0-9]{1,4}$/', $storage) || (int) $storage < 20 || (int) $storage > 6000) {
                $errors['awsDbStorage'] = 'In GB, 20 to 6000 — it grows by itself up to five times as much';
            }
            $out = ['dedicated' => $dedicated, 'class' => $class, 'storage' => (int) $storage];
        }
        if (! in_array($copy, ['copy', 'replace', 'none'], true)) {
            $errors['awsDbCopy'] = 'Copy the database, copy it over what RDS holds, or do not copy';
        }
        if ($errors !== []) {
            return ['errors' => $errors];
        }
        $out += match ($copy) {
            'none' => ['copy' => false],
            'replace' => ['copy' => true, 'replace' => true],
            default => ['copy' => true],
        };
        if ($force && $copy !== 'none') {
            $out['force'] = true;
        }

        return $out;
    }

    /**
     * What the cache form sends, or the errors by field.
     *
     * @return array{dedicated?: bool, class?: string, sessions?: bool}|array{errors: array<string, string>}
     */
    public static function cacheOptions(bool $given, bool $dedicated, string $class, ?bool $sessions): array
    {
        $out = [];
        if (! $given) {
            $class = strtolower(trim($class));
            if (! preg_match('/^cache\.[a-z0-9]+\.[a-z0-9]+$/', $class) || strlen($class) > 40) {
                return ['errors' => ['awsCacheClass' => 'An ElastiCache node type: cache.t4g.micro, cache.t4g.small']];
            }
            $out = ['dedicated' => $dedicated, 'class' => $class];
        }
        if ($sessions !== null) {
            $out['sessions'] = $sessions;
        }

        return $out;
    }

    /**
     * "default, pdf" into queue names, once each, in order — or why not.
     *
     * @return list<string>|string
     */
    public static function queueList(string $text): array|string
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', strtolower(trim($text)), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $q) {
            if (! preg_match('/^[a-z0-9][a-z0-9_-]{0,35}$/', $q)) {
                return "Not a queue name: {$q} — lower case letters, digits, - and _, 36 at most";
            }
            $out[$q] = true;
        }
        if ($out === []) {
            return 'At least one queue: the first is the default one (default)';
        }
        if (count($out) > 10) {
            return 'At most 10 queues.';
        }

        return array_keys($out);
    }

    /** An RDS or ElastiCache engine and version, in words: MariaDB 11.4, Valkey 8.0. */
    public static function engineLabel(?string $engine, ?string $version): string
    {
        $name = match ((string) $engine) {
            'mariadb' => 'MariaDB',
            'mysql' => 'MySQL',
            'postgres', 'pgsql', 'postgresql' => 'PostgreSQL',
            'valkey' => 'Valkey',
            'redis' => 'Redis',
            '' => '',
            default => (string) $engine,
        };

        return trim($name.' '.(string) $version);
    }
}
