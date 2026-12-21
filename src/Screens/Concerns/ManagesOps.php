<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Screens\Attributes\Locked;
use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Support\Ops;

/**
 * Cipi 6 on a screen: what the server answered, slot by slot, and the one
 * action its pages call — an operation of {@see Ops} by its id.
 *
 * The page names an operation and gives its inputs; the screen decides
 * whether it may run: the id is in the table, the person has the level it
 * asks for on this server, and — on an app's page — it is about that app
 * and no other, whatever name the page sends. The API then checks every
 * value against its own table. A job goes to the job overlay; an answer
 * that holds a secret made at that moment (a password, a key) is shown
 * once and kept nowhere.
 */
trait ManagesOps
{
    /** What the server last answered, by slot: a page reads `six.<slot>`. */
    #[Locked]
    public array $six = [];

    /** Why a slot could not be read, in a line. */
    #[Locked]
    public array $sixErrors = [];

    /** An answer with a secret made at that moment: {op, data} — until the person closes it. */
    #[Locked]
    public ?array $sixOnce = null;

    /** The last thing a write answered in words (a command's output): {op, text}. */
    #[Locked]
    public ?array $sixSaid = null;

    /** The app the operations of this screen are about; null on a server's page. */
    protected function opsApp(): ?string
    {
        return null;
    }

    /** Read the tab again after a change: each screen knows how. */
    abstract protected function opsReload(): void;

    /**
     * Read several answers into their slots: slot => [operation, inputs].
     * The first one decides whether the section is supported at all (its
     * error is thrown, for the tab's guard); the others only leave a line
     * in sixErrors — a card that could not be read, not a page that failed.
     *
     * @param  array<string, array{0: string, 1?: array<string, mixed>}>  $reads
     */
    protected function opsRead(array $reads): void
    {
        CipiApiClient::held(function () use ($reads) {
            // Every read of the section asked at once: the section waits for the slowest, not for their sum.
            if (count($reads) > 1) {
                $this->client()->prefetchOps(array_values(array_map(
                    fn (array $read) => [$read[0], $this->opInput($read[0], $read[1] ?? [])],
                    array_filter($reads, fn ($read) => is_array($read) && is_string($read[0] ?? null)),
                )));
            }
            $first = true;
            foreach ($reads as $slot => $read) {
                [$id, $input] = [$read[0], $read[1] ?? []];
                unset($this->sixErrors[$slot]);
                try {
                    $this->six[$slot] = $this->opAnswer($id, $input);
                } catch (CipiApiException $e) {
                    unset($this->six[$slot]);
                    if ($first) {
                        throw $e;
                    }
                    $this->sixErrors[$slot] = $this->friendlyApiError($e);
                }
                $first = false;
            }
        });
    }

    /**
     * Read a section's slots where a server that does not know the feature
     * is not a page that failed: `six['@<section>']` says 'ok', 'unsupported'
     * (an older Cipi, or a token without the ability) or 'error', and
     * sixErrors keeps why.
     *
     * @param  array<string, array{0: string, 1?: array<string, mixed>}>  $reads
     */
    protected function opsSection(string $section, array $reads): void
    {
        unset($this->sixErrors['@'.$section]);
        try {
            $this->opsRead($reads);
            $this->six['@'.$section] = 'ok';
        } catch (CipiApiException $e) {
            $this->six['@'.$section] = in_array($e->getStatusCode(), [403, 404, 405, 501, 503], true) ? 'unsupported' : 'error';
            $status = $e->getStatusCode();
            $this->sixErrors['@'.$section] = $this->friendlyApiError($e).($status > 0 ? ' (HTTP '.$status.')' : '');
        }
    }

    /**
     * From a list of every app of the server, the row of this screen's app
     * only — with the list's own top-level facts named in $keep. The other
     * apps never leave the panel: the list is read here, not by the page.
     *
     * @param  list<string>  $keep
     */
    protected function opsOwnRow(string $slot, string $listOp, array $keep = []): void
    {
        unset($this->sixErrors[$slot]);
        try {
            $answer = $this->client()->op($listOp, []);
            $data = is_array($answer['data'] ?? null) ? $answer['data'] : $answer;
            $row = null;
            foreach ((array) ($data['apps'] ?? []) as $candidate) {
                if (is_array($candidate) && ($candidate['app'] ?? null) === $this->opsApp()) {
                    $row = $candidate;
                    break;
                }
            }
            $this->six[$slot] = ['row' => $row] + array_intersect_key($data, array_flip($keep));
        } catch (CipiApiException $e) {
            unset($this->six[$slot]);
            $this->sixErrors[$slot] = $this->friendlyApiError($e);
        }
    }

    /** The `data` of a read, with the app of this screen as its name. */
    private function opAnswer(string $id, array $input): mixed
    {
        $op = Ops::get($id);
        if ($op === null || $op['method'] !== 'GET') {
            throw new CipiApiException("'{$id}' is not something to read", 0);
        }
        $answer = $this->client()->op($id, $this->opInput($id, $input));

        return $answer['data'] ?? $answer;
    }

    /** The inputs as they are sent: on an app's page the app is this one. */
    private function opInput(string $id, array $input): array
    {
        $input = array_filter($input, fn ($v) => is_scalar($v) || is_array($v) || $v === null);
        if ($this->opsApp() !== null && Ops::ofApp($id)) {
            $input['name'] = $this->opsApp();
        }

        return $input;
    }

    /** May this screen run it at all: an operation of the table, and one the person may ask for here. */
    private function opAllowed(string $id): ?array
    {
        $op = Ops::get($id);

        return $op !== null && $this->opsMay($id, $op) ? $op : null;
    }

    /**
     * What the person needs for an operation. On a server's page: the level
     * the operation asks for, on this server. An app's page answers for
     * itself ({@see \CipiGui\Screens\AppDetail::opsMay()}): an ability on
     * that app, and nothing that is about another one.
     *
     * @param  array{method: string, path: string, level: string, job: bool, in: list<string>, what: string, secret: ?string}  $op
     */
    protected function opsMay(string $id, array $op): bool
    {
        return $this->serverAllowed($op['level'] === 'manage' ? Access::MANAGE : Access::VIEW, $this->opsServerId());
    }

    /** The server this screen is about. */
    protected function opsServerId(): int
    {
        return (int) ($this->serverId ?? 0);
    }

    /**
     * A page reads something again, or with other filters: into a slot.
     *
     * @param  array<string, mixed>  $input
     */
    public function opRead(string $slot, string $id, array $input = []): void
    {
        if (preg_match('/^[a-z][A-Za-z0-9]{0,30}$/', $slot) !== 1 || ($op = $this->opAllowed($id)) === null || $op['method'] !== 'GET') {
            return;
        }
        unset($this->sixErrors[$slot]);
        try {
            $answer = $this->client()->op($id, $this->opInput($id, $input));
            if (in_array($id, Ops::ONCE, true)) {
                $this->sixOnce = ['op' => $id, 'data' => $answer['data'] ?? $answer, 'input' => array_intersect_key($input, array_flip(Ops::pathInputs($id)))];

                return;
            }
            $this->six[$slot] = $answer['data'] ?? $answer;
        } catch (CipiApiException $e) {
            $this->sixErrors[$slot] = $this->friendlyApiError($e);
        }
    }

    /**
     * A page runs an operation: a change, a test, a preview.
     *
     * @param  array<string, mixed>  $input
     */
    public function op(string $id, array $input = [], string $slot = ''): void
    {
        if (($op = $this->opAllowed($id)) === null) {
            return;
        }
        if ($op['method'] === 'GET') {
            $this->opRead($slot !== '' ? $slot : 'last', $id, $input);

            return;
        }
        $this->sixSaid = null;
        $send = $this->opInput($id, $input);

        if ($op['job']) {
            $this->startJob(Ops::label($id), fn (CipiApiClient $api) => $api->op($id, $send));

            return;
        }
        try {
            $answer = $this->client()->op($id, $send);
        } catch (CipiApiException $e) {
            $this->handleApiError($e);

            return;
        }
        $this->error = null;
        $data = $answer['data'] ?? $answer;
        if (in_array($id, Ops::ONCE, true)) {
            // A password, a key's secret, a link that signs in: in the answer that made it, once.
            $this->sixOnce = ['op' => $id, 'data' => $data, 'input' => array_intersect_key($input, array_flip(Ops::pathInputs($id)))];
        } elseif ($slot !== '' && preg_match('/^[a-z][A-Za-z0-9]{0,30}$/', $slot) === 1) {
            // A test, a preview: its answer is what the page asked for.
            $this->six[$slot] = $data;

            return;
        } elseif (is_array($data) && is_string($data['output'] ?? null) && trim($data['output']) !== '') {
            $this->sixSaid = ['op' => $id, 'text' => trim($data['output'])];
        }
        $this->dispatch('notify', type: 'success', message: Ops::label($id).' — done.');
        $this->opsReload();
    }

    /** The secret has been read: it is gone from the screen too. */
    public function opOnceClose(): void
    {
        $this->sixOnce = null;
    }

    public function opSaidClose(): void
    {
        $this->sixSaid = null;
    }
}
