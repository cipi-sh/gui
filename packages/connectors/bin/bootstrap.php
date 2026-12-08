<?php

// The little of Laravel the connectors use, outside a Laravel application:
// a container for the Http and Cache facades, an encrypter for what Tokens
// caches, and the helpers of illuminate/foundation they call. Inside cipi/gui
// none of this runs: Laravel is already there.

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Facade;

$app = Container::getInstance();
Facade::setFacadeApplication($app);

$app->singleton('http', fn () => new Factory);
$app->singleton(Factory::class, fn () => $app->make('http'));
// Kept for the life of the process: OAuth tokens of a provider, OVH's clock.
$app->singleton('cache', fn () => new Repository(new ArrayStore));
$app->singleton('encrypter', fn () => new Encrypter(random_bytes(32), 'AES-256-CBC'));

if (! function_exists('app')) {
    function app(?string $abstract = null, array $parameters = []): mixed
    {
        return $abstract === null ? Container::getInstance() : Container::getInstance()->make($abstract, $parameters);
    }
}

if (! function_exists('__')) {
    /** English only, as cipi/gui: the key is the text, :name replaced. */
    function __(?string $key = null, array $replace = [], ?string $locale = null): ?string
    {
        if ($key === null) {
            return null;
        }
        foreach ($replace as $name => $value) {
            $key = str_replace([':'.$name, ':'.ucfirst((string) $name), ':'.strtoupper((string) $name)], [(string) $value, ucfirst((string) $value), strtoupper((string) $value)], $key);
        }

        return $key;
    }
}

if (! function_exists('now')) {
    function now($tz = null): Carbon
    {
        return Carbon::now($tz);
    }
}

if (! function_exists('encrypt')) {
    function encrypt(mixed $value, bool $serialize = true): string
    {
        return app('encrypter')->encrypt($value, $serialize);
    }
}

if (! function_exists('decrypt')) {
    function decrypt(string $value, bool $unserialize = true): mixed
    {
        return app('encrypter')->decrypt($value, $unserialize);
    }
}

if (! function_exists('report')) {
    function report(\Throwable $e): void {}
}
