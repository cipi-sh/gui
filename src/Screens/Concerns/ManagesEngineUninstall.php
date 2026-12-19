<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;

/**
 * Server → Databases → Uninstall…: a database server taken off the machine —
 * replaced by the other one on port 3306 (MariaDB ↔ MySQL, on a server with
 * no databases there: the data is not converted), or removed, for a server
 * whose apps read their database elsewhere (RDS…).
 *
 * Nothing is sent before the server said what it would do: its databases,
 * the apps that still read it, what the default engine becomes. A removal
 * keeps a last dump of every database and moves the data directory aside;
 * it is asked for by typing the server's name, and with apps that still
 * read it by ticking one more box.
 */
trait ManagesEngineUninstall
{
    private const ENGINE_UNINSTALL_NEEDS_UPDATE = 'Uninstalling a database server from here needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).';

    /** The server to uninstall, as the API takes it: mariadb, mysql or pgsql. */
    #[Locked]
    public ?string $uninstallEngine = null;

    /** @var array<string, mixed>|null what the server would do (GET …/uninstall) */
    #[Locked]
    public ?array $uninstallPlan = null;

    /** Why there is no plan: an older server, a token without the ability, a refusal. */
    #[Locked]
    public ?string $uninstallPlanError = null;

    /** `switch` (replace it with the other server on port 3306) or `remove`. */
    public string $uninstallAction = '';

    /** Remove it although apps still read it. */
    public bool $uninstallForce = false;

    /** Keep no last dump of its databases. */
    public bool $uninstallNoDump = false;

    /** The server's name, typed to confirm a removal. */
    public string $uninstallConfirmation = '';

    /** Open the dialog for an installed engine of GET /dbs/engines, and ask the server for its plan. */
    public function openUninstall(string $engine): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $name = $this->uninstallNameOf($engine);
        if ($name === null) {
            return;
        }

        $this->closeUninstall();
        $this->uninstallEngine = $name;

        try {
            $plan = $this->client()->dbEngineUninstallPlan($name);
            if (! is_array($plan['remove'] ?? null)) {
                // An answer that is not a plan: nothing is offered on it.
                $this->uninstallPlanError = self::ENGINE_UNINSTALL_NEEDS_UPDATE;

                return;
            }
            $this->uninstallPlan = $plan;
            // Where it cannot be replaced there is one thing to choose: it is shown at once.
            $this->uninstallAction = $this->uninstallCanSwitch() ? '' : 'remove';
        } catch (CipiApiException $e) {
            $this->uninstallPlanError = match (true) {
                $e->getStatusCode() === 403 => 'The panel\'s token cannot uninstall a database server: it needs the dbs-manage ability — create a new one from Connections.',
                in_array($e->getStatusCode(), [404, 405, 501], true), $e->getStatusCode() === 503 && ! isset($e->getDetails()['connection']) => self::ENGINE_UNINSTALL_NEEDS_UPDATE,
                default => self::versionless(self::plainCliText($e->getMessage())),
            };
        }
    }

    public function closeUninstall(): void
    {
        $this->uninstallEngine = null;
        $this->uninstallPlan = null;
        $this->uninstallPlanError = null;
        $this->uninstallAction = '';
        $this->uninstallForce = false;
        $this->uninstallNoDump = false;
        $this->uninstallConfirmation = '';
        $this->resetErrorBag(['uninstallAction', 'uninstallForce', 'uninstallNoDump', 'uninstallConfirmation']);
    }

    /** Replace or remove, as chosen: a job. What the server would refuse is said under its field first. */
    public function uninstallEngineNow(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }
        if ($this->uninstallEngine === null || $this->uninstallPlan === null) {
            return;
        }

        $this->resetErrorBag(['uninstallAction', 'uninstallForce', 'uninstallNoDump', 'uninstallConfirmation']);
        $engine = $this->uninstallEngine;
        $label = $this->uninstallLabel();

        if ($this->uninstallAction === 'switch') {
            if (! $this->uninstallCanSwitch()) {
                $this->addError('uninstallAction', "{$label} cannot be replaced here: this runs only on a server with no databases and no apps on its port.");

                return;
            }
            $to = $this->uninstallSwitchLabel();
            if ($this->startJob("Replace {$label} with {$to}", fn (CipiApiClient $api) => $api->uninstallDbEngine($engine, 'switch'))) {
                $this->closeUninstall();
            }

            return;
        }

        if ($this->uninstallAction !== 'remove') {
            $this->addError('uninstallAction', 'Choose what to do with it.');

            return;
        }

        $failed = false;
        if ($this->uninstallNeedsForce() && ! $this->uninstallForce) {
            $this->addError('uninstallForce', 'These apps stop working without it: tick the box to remove it all the same.');
            $failed = true;
        }
        if (! $this->uninstallAnswers() && ! $this->uninstallNoDump) {
            $this->addError('uninstallNoDump', "{$label} does not answer, so nothing can be dumped: tick the box to remove it without a last dump.");
            $failed = true;
        }
        if (trim($this->uninstallConfirmation) !== $engine) {
            $this->addError('uninstallConfirmation', "Type {$engine} to confirm.");
            $failed = true;
        }
        if ($failed) {
            return;
        }

        $force = $this->uninstallNeedsForce();
        $noDump = $this->uninstallNoDump;
        if ($this->startJob("Remove {$label}", fn (CipiApiClient $api) => $api->uninstallDbEngine($engine, 'remove', $force, $noDump))) {
            $this->closeUninstall();
        }
    }

    /**
     * The name the API takes for an engine of GET /dbs/engines: what runs on
     * port 3306 for `mariadb` (the server's `server`), `pgsql` for PostgreSQL.
     * Null for what is not installed there.
     */
    protected function uninstallNameOf(string $engine): ?string
    {
        foreach ((array) ($this->enginesData['engines'] ?? []) as $item) {
            if (! is_array($item) || ($item['engine'] ?? null) !== $engine || ! in_array($item['status'] ?? '', ['installed', 'running'], true)) {
                continue;
            }

            return match ($engine) {
                'mariadb' => ($item['server'] ?? 'mariadb') === 'mysql' ? 'mysql' : 'mariadb',
                'pgsql' => 'pgsql',
                default => null,
            };
        }

        return null;
    }

    /** "MariaDB", "MySQL", "PostgreSQL": the plan's own label, or the panel's. */
    public function uninstallLabel(): string
    {
        $label = $this->uninstallPlan['label'] ?? null;
        if (is_string($label) && $label !== '') {
            return $label;
        }

        return match ($this->uninstallEngine) {
            'mysql' => 'MySQL',
            'mariadb' => 'MariaDB',
            'pgsql' => 'PostgreSQL',
            default => 'the database server',
        };
    }

    /** What it can be replaced with ("MySQL", "MariaDB"); null for PostgreSQL. */
    public function uninstallSwitchLabel(): ?string
    {
        $switch = $this->uninstallPlan['switch'] ?? null;
        if (! is_array($switch)) {
            return null;
        }
        $label = $switch['label'] ?? null;
        if (is_string($label) && $label !== '') {
            return $label;
        }

        return ($switch['to'] ?? null) === 'mariadb' ? 'MariaDB' : 'MySQL';
    }

    public function uninstallCanSwitch(): bool
    {
        return is_array($this->uninstallPlan['switch'] ?? null) && ($this->uninstallPlan['switch']['possible'] ?? false) === true;
    }

    /** Apps whose .env still points at this server: a removal has to be forced. */
    public function uninstallNeedsForce(): bool
    {
        return (bool) ($this->uninstallPlan['remove']['needs_force'] ?? false) || $this->uninstallNames('apps_local') !== [];
    }

    /** The server answers, so its databases are known and can be dumped. */
    public function uninstallAnswers(): bool
    {
        return (bool) ($this->uninstallPlan['answers'] ?? true);
    }

    /**
     * A list of names of the plan: `databases`, `apps_local`, `apps_elsewhere`.
     *
     * @return list<string>
     */
    public function uninstallNames(string $key): array
    {
        return array_values(array_filter((array) ($this->uninstallPlan[$key] ?? []), fn ($name) => is_string($name) && $name !== ''));
    }

    /** The default engine once it is removed, as a sentence. */
    public function uninstallAfter(): string
    {
        $after = $this->uninstallPlan['remove']['default_after'] ?? null;
        if (! is_string($after) || $after === '') {
            return 'No database server is left on this machine: its apps read their database elsewhere (Amazon RDS, another host).';
        }
        $label = match ($after) {
            'pgsql' => 'PostgreSQL',
            'mariadb' => $this->mysqlServerOf($this->currentServer()?->id) === 'mysql' ? 'MySQL' : 'MariaDB',
            default => $after,
        };
        if (! ($this->uninstallPlan['default'] ?? false)) {
            return "{$label} stays the default engine for new apps and databases.";
        }

        return "{$label} becomes the default engine for new apps and databases.";
    }
}
