<?php

namespace CipiGui\Screens;

use Cipi\Connectors\Connector;
use Cipi\Connectors\ConnectorException;
use Cipi\Connectors\Connectors;
use Cipi\Connectors\Field;
use CipiGui\Models\CipiConnectorAccount;
use CipiGui\Services\Access;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use CipiGui\Screens\Attributes\Locked;

/**
 * Integrations (admins; a card of Settings before 4.15.0): the accounts of each
 * provider, with where to make the credentials and the permissions they need. Each account is
 * checked against the provider before it is saved; the credentials are kept
 * encrypted and never sent back to the page — a secret left empty keeps the
 * stored one. A connector with an account shows in the sidebar.
 */
class ConnectorAccounts extends Screen
{
    /** all, or a key of Connectors::CATEGORIES: the Integrations page shows one group at a time. */
    #[Locked]
    public string $category = 'all';

    /** The connector whose dialog is open. */
    #[Locked]
    public ?string $managing = null;

    /** uuid of the account in the form; 'new' for a new one */
    #[Locked]
    public ?string $editing = null;

    public string $accountName = '';

    /** @var array<string, mixed> */
    public array $credentials = [];

    public function mount(string $category = 'all'): void
    {
        $this->category = $category;
    }

    public function hydrate(): void
    {
        abort_unless(Access::isAdmin(Auth::user()), 403);
    }

    public function definition(): ?Connector
    {
        return $this->managing !== null ? Connectors::find($this->managing) : null;
    }

    public function open(string $key): void
    {
        abort_unless(Access::isAdmin(Auth::user()) && Connectors::find($key) !== null, 404);

        $this->managing = $key;
        $none = CipiConnectorAccount::query()->where('connector', $key)->doesntExist();
        $this->editing = $none ? 'new' : null;
        $this->fillForm(null);
    }

    public function close(): void
    {
        $this->reset('managing', 'editing', 'accountName', 'credentials');
        $this->resetValidation();
    }

    public function edit(?string $uuid = null): void
    {
        $account = $uuid !== null ? $this->account($uuid) : null;
        $this->editing = $account->uuid ?? 'new';
        $this->fillForm($account);
    }

    public function cancel(): void
    {
        $this->editing = null;
        $this->resetValidation();
    }

    private function account(string $uuid): ?CipiConnectorAccount
    {
        return CipiConnectorAccount::query()->where('connector', $this->managing)->where('uuid', $uuid)->first();
    }

    private function fillForm(?CipiConnectorAccount $account): void
    {
        $this->accountName = $account->name ?? '';
        $this->credentials = [];

        foreach ($this->definition()?->fields() ?? [] as $field) {
            $stored = $account?->credential($field->name);
            $default = $field->defaultFor([]);
            $this->credentials[$field->name] = $field->secret
                ? ''
                : (is_scalar($stored) ? (string) $stored : (is_scalar($default) ? (string) $default : ($field->type === 'checkbox' ? false : '')));
        }

        $this->resetValidation();
    }

    public function save(): void
    {
        $definition = $this->definition() ?? abort(404);
        $account = $this->editing !== null && $this->editing !== 'new' ? $this->account($this->editing) : null;
        $fields = $definition->fields();

        $this->validate([
            'accountName' => ['required', 'string', 'max:80', Rule::unique('cipi_connector_accounts', 'name')->where('connector', $definition->key())->ignore($account?->id)],
            ...collect($fields)->mapWithKeys(fn (Field $field) => ['credentials.'.$field->name => $field->validation(keepsStoredSecret: $account !== null)])->all(),
        ], [], [
            'accountName' => 'name',
            ...collect($fields)->mapWithKeys(fn (Field $field) => ['credentials.'.$field->name => mb_strtolower($field->label)])->all(),
        ]);

        $credentials = $account->credentials ?? [];
        foreach ($fields as $field) {
            $value = $field->cast($this->credentials[$field->name] ?? null);
            if ($field->secret && $value === null && $account !== null) {
                continue;
            }
            $credentials[$field->name] = $value;
        }

        try {
            $status = $definition->verify($definition->client($credentials));
        } catch (ConnectorException $e) {
            $this->addError('credentials', 'The provider refused these credentials: '.$e->getMessage());

            return;
        } catch (\Throwable $e) {
            report($e);
            $this->addError('credentials', 'The panel could not make sense of the answer: '.$e->getMessage());

            return;
        }

        $account ??= new CipiConnectorAccount(['connector' => $definition->key()]);
        $account->fill(['name' => trim($this->accountName), 'credentials' => $credentials, 'status' => mb_substr($status, 0, 250), 'checked_at' => now()])->save();
        $account->forget();

        Log::info('cipi-gui.infrastructure', ['user' => Auth::id(), 'connector' => $definition->key(), 'account' => $account->uuid, 'action' => 'account-saved']);

        $this->editing = null;
        $this->credentials = array_map(fn ($v) => '', $this->credentials);
        $this->dispatch('connectors-changed');
        $this->dispatch('notify', type: 'success', message: 'Account saved: '.$status);
    }

    public function test(string $uuid): void
    {
        $account = $this->account($uuid) ?? abort(404);

        try {
            $status = $account->definition()->verify($account->client());
            $this->dispatch('notify', type: 'success', message: $status);
        } catch (\Throwable $e) {
            $status = $e instanceof ConnectorException ? $e->getMessage() : 'The panel could not make sense of the answer: '.$e->getMessage();
            $this->dispatch('notify', type: 'error', message: $status);
        }

        $account->forceFill(['status' => mb_substr($status, 0, 250), 'checked_at' => now()])->save();
    }

    public function remove(string $uuid): void
    {
        $account = $this->account($uuid);
        $account?->delete();

        if ($account !== null) {
            Log::info('cipi-gui.infrastructure', ['user' => Auth::id(), 'connector' => $account->connector, 'account' => $account->uuid, 'action' => 'account-removed']);
            $this->dispatch('connectors-changed');
            $this->dispatch('notify', type: 'success', message: 'Account removed from the panel. Its credentials still work at the provider until you revoke them there.');
        }

        if (CipiConnectorAccount::query()->where('connector', $this->managing)->doesntExist()) {
            $this->editing = 'new';
            $this->fillForm(null);
        }
    }

    public function render(): ScreenView
    {
        $counts = CipiConnectorAccount::query()->selectRaw('connector, count(*) as n')->groupBy('connector')->pluck('n', 'connector')->all();

        $groups = Connectors::grouped();
        if (isset($groups[$this->category])) {
            $groups = [$this->category => $groups[$this->category]];
        }
        $shown = [];
        foreach ($groups as $category => $entries) {
            $rows = [];
            foreach ($entries as $entry) {
                $connector = $entry['connector'];
                $rows[] = [
                    'key' => $connector->key(),
                    'label' => $connector->label(),
                    'icon' => $connector->icon(),
                    'count' => (int) ($counts[$connector->key()] ?? 0),
                    'blurb' => (string) ($entry['blurb'] ?? $connector->description()),
                ];
            }
            $shown[] = ['category' => (string) $category, 'label' => (string) (Connectors::CATEGORIES[$category] ?? $category), 'entries' => $rows];
        }

        // The connector whose dialog is open, as the page draws it: what to type, never what is stored.
        $definition = $this->definition();
        $open = null;
        $accounts = [];
        if ($definition !== null) {
            $fields = [];
            foreach ($definition->fields() as $field) {
                $options = [];
                foreach (is_array($field->options) ? $field->options : [] as $value => $label) {
                    $options[] = ['value' => (string) $value, 'label' => (string) $label];
                }
                $fields[] = [
                    'name' => $field->name,
                    'label' => $field->label,
                    'type' => $field->type,
                    'secret' => (bool) $field->secret,
                    'required' => (bool) $field->required,
                    'placeholder' => $field->placeholder,
                    'help' => $field->help,
                    'options' => $options,
                ];
            }
            $open = [
                'key' => $definition->key(),
                'label' => $definition->label(),
                'short' => $definition->short(),
                'description' => $definition->description(),
                'instructions' => array_values(array_map('strval', $definition->instructions())),
                'docs' => $definition->docs(),
                'fields' => $fields,
                'url' => route('cipi-gui.infrastructure', ['connector' => $definition->key()]),
            ];
            foreach (CipiConnectorAccount::query()->where('connector', $this->managing)->orderBy('name')->get() as $account) {
                // Its name and how its last check went. The credentials stay encrypted, here.
                $accounts[] = [
                    'uuid' => (string) $account->uuid,
                    'name' => (string) $account->name,
                    'status' => (string) ($account->status ?: ''),
                    'checked' => $account->checked_at?->diffForHumans(),
                    'url' => route('cipi-gui.infrastructure', ['connector' => $definition->key(), 'account' => $account->uuid]),
                ];
            }
        }

        return $this->view('connector-accounts', [
            'title' => count($shown) === 1 ? $shown[0]['label'] : 'All integrations',
            'groups' => $shown,
            'definition' => $open,
            'accounts' => $accounts,
        ]);
    }
}
