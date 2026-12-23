<?php

namespace CipiGui\Services;

use Exception;

class CipiApiException extends Exception
{
    public function __construct(
        string $message,
        protected int $statusCode = 500,
        protected ?array $details = null,
        ?Exception $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getDetails(): ?array
    {
        return $this->details;
    }

    /** The Git forge refused a new deploy key, and nothing changed (cipi/api 1.62+). */
    public function forgeRefused(): bool
    {
        return ($this->details['forge_refused'] ?? false) === true;
    }

    /** The server does not let the panel run this one: it is done at its shell (`cipi api access-commands` is off). */
    public function accessOff(): bool
    {
        return ($this->details['access_off'] ?? false) === true;
    }

    public static function fromResponse(int $status, ?array $body = null): self
    {
        $message = $body['error']
            ?? $body['message']
            ?? "API request failed with status {$status}";

        $details = null;
        if (isset($body['errors']) && is_array($body['errors'])) {
            $details = $body['errors'];
        }
        // A refused change says why line by line (nginx directives, cipi/api 1.44).
        if (isset($body['reasons']) && is_array($body['reasons'])) {
            $details = ($details ?? []) + ['reasons' => array_values(array_filter($body['reasons'], 'is_string'))];
        }
        // A new deploy key the Git forge did not take (cipi/api 1.62): the way on is `manual`.
        if (is_bool($body['forge_refused'] ?? null)) {
            $details = ($details ?? []) + ['forge_refused' => $body['forge_refused']];
        }
        // A command that gives access to the server, off for the panel there (cipi/api 1.65).
        if ($status === 403 && ($body['code'] ?? null) === 'access_commands_off') {
            $details = ($details ?? []) + ['access_off' => true];
        }

        return new self($message, $status, $details);
    }
}
