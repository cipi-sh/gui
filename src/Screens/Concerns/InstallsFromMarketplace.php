<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Screens\Attributes\Locked;
use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Support\Marketplace;

/**
 * New app → Marketplace (API 1.67+ / Cipi 6.3.0+): applications the server
 * installs ready to use. The catalogue is the server's, and it is closed: the
 * panel sends the id of an entry, never a repository or a package. Cipi makes
 * the administrator's password, and the result of the job shows it once.
 */
trait InstallsFromMarketplace
{
    /** @var list<array<string, mixed>> The catalogue of the create form's server, in its order. */
    #[Locked]
    public array $market = [];

    #[Locked]
    public bool $marketLoaded = false;

    /** Why there is no catalogue: an older server, a token without the ability. */
    #[Locked]
    public ?string $marketUnavailable = null;

    /** The entry chosen. */
    public string $marketId = '';

    public string $marketEmail = '';

    public string $marketLogin = '';

    public string $marketImap = '';

    public string $marketSmtp = '';

    public bool $marketSsl = false;

    public const MARKET_FIELDS = ['marketId', 'marketEmail', 'marketLogin', 'marketImap', 'marketSmtp', 'marketSsl'];

    protected function loadMarket(): void
    {
        $this->market = [];
        $this->marketUnavailable = null;

        try {
            $answer = $this->client()->op('marketplace.list');
            $apps = $answer['data']['apps'] ?? $answer['apps'] ?? null;
            foreach (is_array($apps) ? $apps : [] as $app) {
                if (is_array($app) && ($entry = Marketplace::entry($app)) !== null) {
                    $this->market[] = $entry;
                }
            }
        } catch (CipiApiException $e) {
            $this->marketUnavailable = match (true) {
                $e->getStatusCode() === 403 => 'The panel\'s token cannot read the marketplace: create a new one from Connections.',
                in_array($e->getStatusCode(), [404, 405, 501, 503], true) => 'The marketplace needs Cipi 6.3.0 on this server (sudo cipi self-update && sudo cipi api update).',
                default => $this->friendlyApiError($e),
            };
        }
        $this->marketLoaded = true;
        if ($this->marketEntryChosen() === null) {
            $this->marketId = '';
        }
    }

    /** @return array<string, mixed>|null */
    protected function marketEntryChosen(): ?array
    {
        foreach ($this->market as $entry) {
            if ($entry['id'] === $this->marketId) {
                return $entry;
            }
        }

        return null;
    }

    public function chooseFromMarket(string $id): void
    {
        $before = $this->marketEntryChosen();
        $this->marketId = $id;
        $entry = $this->marketEntryChosen();
        $this->resetErrorBag();
        if ($entry === null) {
            $this->marketId = '';

            return;
        }
        // The application's own name, until another is typed.
        if ($this->user === '' || $this->user === ($before['default_user'] ?? null)) {
            $this->user = $entry['default_user'];
        }
        $this->settleDbWhere();
    }

    /** Whether the application chosen runs on MySQL and MariaDB alone. */
    protected function marketOnMysql(): bool
    {
        return ($this->marketEntryChosen()['database'] ?? null) === 'mysql';
    }

    /**
     * Where the database of the application chosen can be. Empty: it needs none, or none is chosen yet.
     *
     * @return list<string>
     */
    protected function marketDbPlaces(): array
    {
        $database = $this->marketEntryChosen()['database'] ?? 'none';
        if ($database === 'none') {
            return [];
        }
        $here = ! $this->noLocalServer && ($database === 'any' || in_array('mariadb', array_column($this->availableEngines, 'engine'), true));

        return array_values(array_filter([$here ? 'server' : null, $database === 'any' ? 'sqlite' : null, 'external']));
    }

    protected function installFromMarket(): void
    {
        $entry = $this->marketEntryChosen();
        if ($entry === null) {
            $this->addError('marketId', 'Choose an application.');

            return;
        }
        if ($this->createServerId === 0 || ! $this->serverAllowed(Access::MANAGE, $this->createServerId)) {
            return;
        }
        foreach (['user', 'domain', 'marketEmail', 'marketLogin', 'marketImap', 'marketSmtp'] as $field) {
            $this->{$field} = trim($this->{$field});
        }
        $asks = fn (string $input): bool => in_array($input, $entry['asks'], true);
        $mail = 'regex:/^[A-Za-z0-9]([A-Za-z0-9.-]{0,251}[A-Za-z0-9])?(:[1-9][0-9]{0,4})?$/D';

        $rules = [
            'user' => ['required', 'regex:/^[a-z][a-z0-9]{2,31}$/', 'not_in:'.implode(',', (array) config('cipi-gui.reserved_usernames', []))],
            'domain' => ['required', 'string', 'max:255', 'regex:/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i'],
        ];
        if ($asks('admin_email')) {
            $rules['marketEmail'] = ['nullable', 'max:190', 'email'];
        }
        if ($asks('admin_user')) {
            $rules['marketLogin'] = ['nullable', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{2,39}$/D'];
        }
        if ($asks('imap_host')) {
            $rules['marketImap'] = ['required', $mail];
            $rules['marketSmtp'] = ['nullable', $mail];
        }
        $this->validate($rules + $this->dbElsewhereRules(), $this->dbElsewhereMessages() + [
            'user.regex' => 'Use 3–32 lowercase letters or digits, starting with a letter.',
            'user.not_in' => 'This name is reserved on Cipi servers.',
            'domain.regex' => 'Enter a hostname such as app.example.com.',
            'marketLogin.regex' => '3 to 40 letters, digits, dots, dashes or underscores.',
            'marketImap.required' => 'The server the mail is read from is required.',
            'marketImap.regex' => 'A host such as mail.example.com, or host:port.',
            'marketSmtp.regex' => 'A host such as mail.example.com, or host:port.',
        ]);

        $payload = ['id' => $entry['id'], 'domain' => strtolower($this->domain), 'user' => $this->user];
        foreach (['admin_email' => $this->marketEmail, 'admin_user' => $this->marketLogin, 'imap_host' => $this->marketImap, 'smtp_host' => $this->marketSmtp] as $input => $value) {
            if ($asks($input) && $value !== '') {
                $payload[$input] = $value;
            }
        }
        if ($this->marketSsl) {
            $payload['ssl'] = true;
        }
        if ($this->dbIsElsewhere()) {
            // The installation tries the connection by itself: there is nothing to turn off.
            $payload += array_diff_key($this->dbElsewherePayload(), ['db_check' => true]);
        } elseif ($entry['database'] === 'any' && $this->engine !== '') {
            $payload['engine'] = $this->engine;
        }

        if ($this->startJob("Install {$entry['name']}: {$this->user}".$this->jobServerSuffix(), fn (CipiApiClient $api) => $api->op('marketplace.install', $payload))) {
            $this->showCreateModal = false;
            $this->createDraft = true;
            $this->extPassword = '';
        }
    }
}
