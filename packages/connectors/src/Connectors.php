<?php

namespace Cipi\Connectors;

use Cipi\Connectors\Connectors\Aikido;
use Cipi\Connectors\Connectors\Aws;
use Cipi\Connectors\Connectors\Azure;
use Cipi\Connectors\Connectors\Backblaze;
use Cipi\Connectors\Connectors\BetterStack;
use Cipi\Connectors\Connectors\Boogle;
use Cipi\Connectors\Connectors\Brevo;
use Cipi\Connectors\Connectors\Cloudflare;
use Cipi\Connectors\Connectors\Contabo;
use Cipi\Connectors\Connectors\Datadog;
use Cipi\Connectors\Connectors\DigitalOcean;
use Cipi\Connectors\Connectors\Gandi;
use Cipi\Connectors\Connectors\GoogleCloud;
use Cipi\Connectors\Connectors\Hackly;
use Cipi\Connectors\Connectors\Hetzner;
use Cipi\Connectors\Connectors\Hub;
use Cipi\Connectors\Connectors\IndieStats;
use Cipi\Connectors\Connectors\Johnny;
use Cipi\Connectors\Connectors\Linode;
use Cipi\Connectors\Connectors\Mailgun;
use Cipi\Connectors\Connectors\Mario;
use Cipi\Connectors\Connectors\Namecheap;
use Cipi\Connectors\Connectors\Newsletter;
use Cipi\Connectors\Connectors\OhDear;
use Cipi\Connectors\Connectors\Ovh;
use Cipi\Connectors\Connectors\Porkbun;
use Cipi\Connectors\Connectors\Postmark;
use Cipi\Connectors\Connectors\Resend;
use Cipi\Connectors\Connectors\Scaleway;
use Cipi\Connectors\Connectors\Sentry;
use Cipi\Connectors\Connectors\UpCloud;
use Cipi\Connectors\Connectors\Vultr;
use Cipi\Connectors\Connectors\Wasabi;
use Cipi\Connectors\Connectors\Webdock;
use RuntimeException;

/**
 * Every provider the panel drives, in the order of the Integrations page and
 * of the sidebar. A connector shows in the sidebar once it has an account;
 * both are for admins only.
 */
final class Connectors
{
    /** @var array<string, class-string<Connector>> */
    public const ALL = [
        'cloudflare' => Cloudflare::class,
        'digitalocean' => DigitalOcean::class,
        'hetzner' => Hetzner::class,
        'aws' => Aws::class,
        'gcp' => GoogleCloud::class,
        'azure' => Azure::class,
        'ovh' => Ovh::class,
        'vultr' => Vultr::class,
        'linode' => Linode::class,
        'scaleway' => Scaleway::class,
        'contabo' => Contabo::class,
        'upcloud' => UpCloud::class,
        'webdock' => Webdock::class,
        'mario' => Mario::class,
        'porkbun' => Porkbun::class,
        'gandi' => Gandi::class,
        'namecheap' => Namecheap::class,
        'johnny' => Johnny::class,
        'backblaze' => Backblaze::class,
        'wasabi' => Wasabi::class,
        'postmark' => Postmark::class,
        'mailgun' => Mailgun::class,
        'resend' => Resend::class,
        'brevo' => Brevo::class,
        'newsletter' => Newsletter::class,
        'boogle' => Boogle::class,
        'ohdear' => OhDear::class,
        'betterstack' => BetterStack::class,
        'sentry' => Sentry::class,
        'datadog' => Datadog::class,
        'indiestats' => IndieStats::class,
        'aikido' => Aikido::class,
        'hackly' => Hackly::class,
        'hub' => Hub::class,
    ];

    /** The groups of the Integrations page, in order. */
    public const CATEGORIES = [
        'cloud' => 'Clouds and servers',
        'dns' => 'Domains and DNS',
        'storage' => 'Object storage',
        'email' => 'Email',
        'monitoring' => 'Monitoring and errors',
        'security' => 'Security',
        'code' => 'Code',
    ];

    /** @return array<string, Connector> */
    public static function all(): array
    {
        return array_map(fn (string $class) => app($class), self::ALL);
    }

    public static function find(string $key): ?Connector
    {
        return isset(self::ALL[$key]) ? app(self::ALL[$key]) : null;
    }

    public static function make(string $key): Connector
    {
        return self::find($key) ?? throw new RuntimeException("Unknown connector [{$key}].");
    }

    /**
     * The Integrations page, group by group: each connector where it belongs,
     * and again, with what it does there, in the groups it also covers.
     *
     * @return array<string, list<array{connector: Connector, blurb: string|null}>>
     */
    public static function grouped(): array
    {
        $groups = array_fill_keys(array_keys(self::CATEGORIES), []);

        foreach (self::all() as $connector) {
            $groups[$connector->category()][] = ['connector' => $connector, 'blurb' => null];
        }

        foreach (self::all() as $connector) {
            foreach ($connector->alsoIn() as $category => $blurb) {
                if (isset($groups[$category]) && $category !== $connector->category()) {
                    $groups[$category][] = ['connector' => $connector, 'blurb' => $blurb];
                }
            }
        }

        return array_filter($groups);
    }

    /**
     * The connectors with at least one account: the sidebar's Infrastructure.
     *
     * @return list<Connector>
     */
    public static function connected(): array
    {
        try {
            $keys = Context::connected();
        } catch (\Throwable) {
            // Before the migration ran (a panel just updated): no connector yet.
            return [];
        }

        return array_values(array_filter(self::all(), fn (Connector $c) => in_array($c->key(), $keys, true)));
    }
}
