<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Screens\Attributes\Locked;
use CipiGui\Services\CipiApiException;

/**
 * May the panel give access to this server? `cipi api access-commands` on the
 * server says: off, an SSH key of the cipi user, a transfer, a mesh network, a
 * backup destination and the backup key are done at its shell — and the page
 * shows the command to run there where the form was.
 *
 * Asked once for the page, with the first of the sections it is about, and
 * again by Refresh. The lock is the server's: a page that does not know (an
 * older API, a token without the ability) shows its forms as before, and what
 * the server refuses it refuses with its own words.
 */
trait ReadsAccessCommands
{
    /** The sections with something the switch closes; the overview says when nobody has chosen. */
    private const ACCESS_TABS = ['overview', 'ssh', 'zt', 'ip', 'backups', 'sync', 'updates'];

    /** @var array{supported: bool, enabled: bool, chosen: bool}|null null: not asked yet */
    #[Locked]
    public ?array $accessCommands = null;

    protected function loadAccessCommands(string $tab): void
    {
        if ($this->accessCommands !== null || ! in_array($tab, self::ACCESS_TABS, true)) {
            return;
        }

        try {
            $said = $this->client()->accessCommands();
        } catch (CipiApiException) {
            $said = [];
        }
        $supported = ($said['supported'] ?? false) === true && is_bool($said['enabled'] ?? null);
        $this->accessCommands = [
            'supported' => $supported,
            'enabled' => ! $supported || $said['enabled'],
            'chosen' => ! $supported || ($said['chosen'] ?? true) === true,
        ];
    }
}
