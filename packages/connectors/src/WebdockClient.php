<?php

namespace Cipi\Connectors;

use Illuminate\Http\Client\Response;

/**
 * Webdock's API answers work that goes on after the answer (a new server, a
 * snapshot, a restore) with an X-Callback-ID: its event, which
 * /events?callbackId= says the state of. The client keeps the last one.
 */
class WebdockClient extends ApiClient
{
    /** The X-Callback-ID of the last answer, when it had one. */
    public ?string $callback = null;

    protected function response(string $method, string $path, array $options): Response
    {
        $this->callback = null;
        $response = parent::response($method, $path, $options);
        $id = trim((string) $response->header('X-Callback-ID'));
        $this->callback = $id !== '' ? $id : null;

        return $response;
    }
}
