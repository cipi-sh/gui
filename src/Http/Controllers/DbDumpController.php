<?php

namespace CipiGui\Http\Controllers;

use CipiGui\Models\CipiServer;
use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Support\DumpLinks;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The dump of a finished backup on its way from a server to the browser
 * (cipi-sh/cipi#642, API 1.64+ / Cipi ≥ 6.0.5), from the Download button of
 * the job's dialog.
 *
 * The browser never sees the server's own link: that one needs no sign-in,
 * and the server may accept this panel's address alone. It gets one of the
 * panel's, kept in the session of who pressed the button (DumpLinks), and the
 * dump passes through here a piece at a time: nothing of it is written on the
 * panel but what nginx holds for a slow connection.
 */
class DbDumpController
{
    public function __invoke(Request $request, string $id): Response
    {
        $dump = DumpLinks::find($id);
        abort_if($dump === null, 410, 'This download has expired. Back up the database again, or press Download again.');

        $server = CipiServer::where('is_active', true)->find($dump['server']);
        abort_if(! $server || ! Access::canManageServer($request->user(), $server->id), 403, 'Your access does not include the databases of this server.');

        try {
            $source = CipiApiClient::for($server)->openDbDump($dump['path']);
        } catch (CipiApiException $e) {
            abort($e->getStatusCode() === 403 ? 410 : 502, $e->getMessage());
        }

        return response()->stream(function () use ($source) {
            while (! $source->eof()) {
                echo $source->read(1048576);
                flush();
                if (connection_aborted()) {
                    break;
                }
            }
            $source->close();
        }, 200, [
            'Content-Type' => 'application/gzip',
            // Cut short — a server that restarts, the 300 seconds of a request — it is a download that failed, not a shorter dump.
            'Content-Length' => (string) $dump['size'],
            'Content-Disposition' => 'attachment; filename="'.$dump['filename'].'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
