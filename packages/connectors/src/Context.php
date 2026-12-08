<?php

namespace Cipi\Connectors;

use Closure;

/**
 * What the connectors ask of the program that hosts them, and nothing more:
 * the servers it manages (DNS records may point at one by name), the
 * connectors it has accounts of (its menu), and the API clients of the
 * accounts of one connector (Cloudflare, for "Publish DNS on Cloudflare").
 *
 * cipi/gui answers from its database (CipiServer, CipiConnectorAccount);
 * Cipi Desktop's connector host answers from what the app sends it. A host
 * that sets nothing gets no servers and no accounts.
 */
final class Context
{
    /** @var (Closure(): array<string, string>)|null name => ip of every server */
    private static ?Closure $servers = null;

    /** @var (Closure(): list<string>)|null keys of the connectors with an account */
    private static ?Closure $connected = null;

    /** @var (Closure(string): list<object>)|null connector key => one API client per account */
    private static ?Closure $clients = null;

    /**
     * @param  (Closure(): array<string, string>)|null  $servers
     * @param  (Closure(): list<string>)|null  $connected
     * @param  (Closure(string): list<object>)|null  $clients
     */
    public static function use(?Closure $servers = null, ?Closure $connected = null, ?Closure $clients = null): void
    {
        self::$servers = $servers;
        self::$connected = $connected;
        self::$clients = $clients;
        ServerTargets::flush();
        DnsPublisher::flush();
    }

    /** @return array<string, string> name => ip */
    public static function servers(): array
    {
        if (self::$servers === null) {
            return [];
        }

        $servers = [];
        foreach ((self::$servers)() as $name => $ip) {
            if (is_string($ip) && $ip !== '') {
                $servers[(string) $name] = $ip;
            }
        }

        return $servers;
    }

    /** @return list<string> */
    public static function connected(): array
    {
        return self::$connected === null ? [] : array_values(array_map('strval', (self::$connected)()));
    }

    /** @return list<object> */
    public static function clients(string $connector): array
    {
        return self::$clients === null ? [] : array_values((self::$clients)($connector));
    }
}
