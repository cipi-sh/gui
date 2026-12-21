<?php

namespace CipiGui\Support;

use CipiGui\Models\CipiServer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * What a page calls a server or an account: its UUID (5.2.0), never the number
 * it has in the database — that stays the key every table joins on, and the
 * screens keep it in their signed state.
 *
 * Both directions take either: a UUID, or the number an older page, a
 * bookmark or a link written before 5.2.0 still sends. Who may open what is
 * decided where it was before, on the number this gives back.
 */
final class PublicId
{
    /** @var array<string, bool> */
    private static array $hasColumn = [];

    /** @var array<int, string> */
    private static array $serverUuids = [];

    /** The UUID of a server (its model, or its number); null when there is no such server. */
    public static function server(CipiServer|int|string|null $server): ?string
    {
        if ($server === null || $server === '' || $server === 0) {
            return null;
        }
        if (is_string($server) && Str::isUuid($server)) {
            return strtolower($server);
        }
        if (! $server instanceof CipiServer) {
            $id = (int) $server;
            if (isset(self::$serverUuids[$id])) {
                return self::$serverUuids[$id];
            }
            $server = CipiServer::query()->find($id);
            if ($server === null) {
                return null;
            }
        }

        return self::$serverUuids[(int) $server->getKey()] = self::ensure($server) ?? (string) $server->getKey();
    }

    /** The number of a server named by its UUID — or by its number, from before 5.2.0. Null when there is none. */
    public static function serverId(mixed $ref): ?int
    {
        return self::idOf(CipiServer::class, $ref);
    }

    /** The UUID of an account (its model, or its number). */
    public static function user(mixed $user): ?string
    {
        if ($user === null || $user === '' || $user === 0) {
            return null;
        }
        if (is_string($user) && Str::isUuid($user)) {
            return strtolower($user);
        }
        if (! $user instanceof Model) {
            $user = self::userModel()::query()->find((int) $user);
            if ($user === null) {
                return null;
            }
        }

        return self::ensure($user) ?? (string) $user->getKey();
    }

    /** The number of an account named by its UUID — or by its number. */
    public static function userId(mixed $ref): ?int
    {
        return self::idOf(self::userModel(), $ref);
    }

    /** A model being made: its UUID, when its table has the column (php artisan migrate may not have run yet). */
    public static function assign(Model $model): void
    {
        if (self::hasColumn($model) && empty($model->getAttribute('uuid'))) {
            $model->setAttribute('uuid', (string) Str::uuid());
        }
    }

    /** Forget what this request learned (a test that migrates again). */
    public static function forget(): void
    {
        self::$hasColumn = [];
        self::$serverUuids = [];
    }

    /** @return class-string<Model> */
    public static function userModel(): string
    {
        return config('auth.providers.users.model', 'App\\Models\\User');
    }

    /** @param  class-string<Model>  $class */
    private static function idOf(string $class, mixed $ref): ?int
    {
        if (is_int($ref) || (is_string($ref) && ctype_digit($ref))) {
            $id = (int) $ref;

            return $id > 0 ? $id : null;
        }
        if (! is_string($ref) || ! Str::isUuid($ref)) {
            return null;
        }
        $model = new $class;
        if (! self::hasColumn($model)) {
            return null;
        }
        $id = $class::query()->where('uuid', strtolower($ref))->value($model->getKeyName());

        return $id === null ? null : (int) $id;
    }

    /** A row from before the column, or made around the model: given its UUID now. */
    private static function ensure(Model $model): ?string
    {
        if (! self::hasColumn($model)) {
            return null;
        }
        $uuid = $model->getAttribute('uuid');
        if (is_string($uuid) && $uuid !== '') {
            return $uuid;
        }
        $uuid = (string) Str::uuid();
        $model->newQuery()->whereKey($model->getKey())->whereNull('uuid')->update(['uuid' => $uuid]);
        $model->setAttribute('uuid', $model->newQuery()->whereKey($model->getKey())->value('uuid') ?? $uuid);
        $model->syncOriginalAttribute('uuid');

        return (string) $model->getAttribute('uuid');
    }

    private static function hasColumn(Model $model): bool
    {
        $table = $model->getTable();

        return self::$hasColumn[$table] ??= (function () use ($model, $table) {
            try {
                return Schema::connection($model->getConnectionName())->hasColumn($table, 'uuid');
            } catch (\Throwable) {
                return false;
            }
        })();
    }
}
