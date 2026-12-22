<?php

namespace CipiGui\Support;

use Illuminate\Support\Str;

/**
 * The dumps the signed-in user may download right now: what the server's link
 * is, kept in the session under an id that goes to the browser in its place.
 * An id is good for that session alone, and as long as the server's link is.
 */
class DumpLinks
{
    private const SESSION = 'cipi_gui_db_dumps';

    /** How many are kept: the last ones. */
    private const KEPT = 5;

    /** The names cipi db backup gives: nothing else goes in a header, or in a file's name. */
    private const FILE_RE = '/^(mariadb|pgsql)_[a-z0-9_]{1,80}\.sql\.gz$/D';

    /**
     * Keep what the server answered (POST /dbs/{name}/dumps/{job}/link); null
     * when it is not a link to that dump. Of the server's url only the query
     * is taken: the panel asks the server it knows, at the route it knows,
     * and never an address a server gives it.
     *
     * @param  array<string, mixed>  $link
     */
    public static function keep(int $serverId, string $database, string $jobId, array $link): ?string
    {
        $query = is_string($link['url'] ?? null) ? parse_url($link['url'], PHP_URL_QUERY) : null;
        $file = $link['filename'] ?? null;
        $size = (int) ($link['size'] ?? 0);
        $expires = is_string($link['expires_at'] ?? null) ? strtotime($link['expires_at']) : false;
        if (! is_string($query) || $query === '' || ! is_string($file) || preg_match(self::FILE_RE, $file) !== 1 || $size < 1 || $expires === false) {
            return null;
        }

        $id = (string) Str::uuid();
        session([self::SESSION => array_slice(self::alive() + [$id => [
            'server' => $serverId,
            'path' => '/dbs/'.rawurlencode($database).'/dumps/'.rawurlencode($jobId).'?'.$query,
            'filename' => $file,
            'size' => $size,
            'expires' => $expires,
        ]], -self::KEPT, null, true)]);

        return $id;
    }

    /** @return array{server: int, path: string, filename: string, size: int, expires: int}|null */
    public static function find(string $id): ?array
    {
        return self::alive()[$id] ?? null;
    }

    /** @return array<string, array{server: int, path: string, filename: string, size: int, expires: int}> */
    private static function alive(): array
    {
        return array_filter((array) session(self::SESSION, []), fn ($dump) => is_array($dump) && ($dump['expires'] ?? 0) > time());
    }
}
