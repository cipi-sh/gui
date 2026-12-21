<?php

namespace CipiGui\Screens;

use Cipi\Connectors\Action;
use Cipi\Connectors\Connector;
use Cipi\Connectors\ConnectorException;
use Cipi\Connectors\Connectors;
use Cipi\Connectors\Field;
use Cipi\Connectors\Outcome;
use Cipi\Connectors\Section;
use CipiGui\Models\CipiConnectorAccount;
use CipiGui\Services\Access;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use CipiGui\Screens\Attributes\Computed;
use CipiGui\Screens\Attributes\Locked;
use CipiGui\Screens\Attributes\Url;

/**
 * The page of one integration (Cloudflare, DigitalOcean, AWS…): its accounts in
 * a menu, a section per list the connector describes — in the section column,
 * under the groups a large connector has (4.15.0; two rows of tabs before) —
 * the actions on each row and on the list. What is read from a provider is
 * kept for a couple of minutes; anything done from here clears it. Admins
 * only; the accounts are added on the Integrations page. A connector describes, this
 * page renders and runs — the same split as in Studio.
 *
 * @property-read array{rows: array<mixed>, error: string|null} $listing
 */
class Infrastructure extends Screen
{
    /** How long a list read from a provider stays fresh, in seconds. */
    private const FRESH = 120;

    #[Locked]
    public string $connector = '';

    /** uuid of the account open now */
    #[Url]
    public ?string $account = null;

    /** key of the section open now */
    #[Url]
    public ?string $tab = null;

    /** @var array<string, string> what a child list needs from its parent row (a zone's id) */
    #[Url]
    public array $scope = [];

    /** @var array<string, mixed> */
    public array $filters = [];

    public string $search = '';

    // Which form is open, on which row, and what an action answered: this screen's own, shown by the page.
    /** key of the action whose form is open */
    #[Locked]
    public ?string $formAction = null;

    /** id of the row it runs on; null for a list action */
    #[Locked]
    public ?string $formRow = null;

    /** @var array<string, mixed> */
    public array $form = [];

    #[Locked]
    public ?string $resultTitle = null;

    #[Locked]
    public ?string $resultText = null;

    #[Locked]
    public ?string $resultPoll = null;

    public function mount(string $connector): void
    {
        abort_unless(Access::isAdmin(Auth::user()) && Connectors::find($connector) !== null, 404);

        $this->connector = $connector;

        if ($this->currentAccount() === null) {
            $this->account = $this->accounts()->first()?->uuid;
        }

        $section = $this->section();
        if ($section->isChild() && $this->scope === []) {
            $this->tab = $section->parent;
        }
        $this->tab = $this->section()->key;
        $this->filters = $this->defaultFilters($this->section());
    }

    /** An account removed, or a role taken away, closes the page at the next click. */
    public function hydrate(): void
    {
        abort_unless(Access::isAdmin(Auth::user()), 403);
        // The address can say anything: a scope is names and ids, nothing else.
        $this->scope = array_map('strval', array_filter($this->scope, 'is_scalar'));
    }

    #[Computed]
    public function definition(): Connector
    {
        return Connectors::make($this->connector);
    }

    /** @return Collection<int, CipiConnectorAccount> */
    #[Computed]
    public function accounts(): Collection
    {
        return CipiConnectorAccount::query()->where('connector', $this->connector)->orderBy('name')->get();
    }

    public function currentAccount(): ?CipiConnectorAccount
    {
        return $this->accounts()->firstWhere('uuid', $this->account);
    }

    public function section(): Section
    {
        $sections = $this->definition()->sections();

        return ($this->tab !== null ? $this->definition()->section($this->tab) : null) ?? $sections[0];
    }

    /** @return array<string, mixed> */
    protected function context(): array
    {
        return [...$this->filters, ...$this->scope];
    }

    /** @return array<string, mixed> */
    protected function defaultFilters(Section $section): array
    {
        $filters = [];
        foreach ($section->filters as $field) {
            $filters[$field->name] = $field->defaultFor([]) ?? '';
        }

        return $filters;
    }

    /**
     * The open list as the provider has it, or why it could not be read.
     *
     * @return array{rows: array<mixed>, error: string|null}
     */
    #[Computed]
    public function listing(): array
    {
        $account = $this->currentAccount();
        $section = $this->section();

        if ($account === null || $section->list === null) {
            return ['rows' => [], 'error' => null];
        }

        try {
            $sealed = Cache::remember(
                $account->cacheKey('rows', $section->key, (string) json_encode($this->context())),
                self::FRESH,
                fn () => encrypt(($section->list)($account->client(), $this->context())),
            );
            $rows = decrypt($sealed);

            return ['rows' => is_array($rows) ? $rows : [], 'error' => null];
        } catch (ConnectorException $e) {
            return ['rows' => [], 'error' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['rows' => [], 'error' => $this->unexpected($e)];
        }
    }

    /** @return list<array<string, mixed>> the rows that match the search box */
    protected function visibleRows(Section $section): array
    {
        $rows = array_values(array_filter($this->listing['rows'], 'is_array'));
        $search = mb_strtolower(trim($this->search));

        if ($search === '' || $section->kind !== 'table') {
            return $rows;
        }

        return array_values(array_filter($rows, function (array $row) use ($section, $search) {
            foreach ($section->columns as $column) {
                if (str_contains(mb_strtolower($column->text($row)), $search)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** @return array<string, mixed>|null */
    protected function row(string $id): ?array
    {
        $section = $this->section();
        foreach ($this->listing['rows'] as $row) {
            if (is_array($row) && $section->rowId($row) === $id) {
                return $row;
            }
        }

        return null;
    }

    /**
     * The action and the row it runs on (empty for a list action); null when
     * the row is gone since the page was drawn.
     *
     * @return array{0: Action, 1: array<string, mixed>}|null
     */
    protected function locate(string $key, ?string $id): ?array
    {
        $section = $this->section();

        if ($id === null) {
            return [$section->toolbarAction($key) ?? abort(404), []];
        }

        $action = $section->action($key) ?? abort(404);
        $row = $this->row($id);

        if ($row === null || ! $action->appliesTo($row)) {
            $this->dispatch('notify', type: 'warning', message: 'That is no longer in the list. Refreshed.');
            $this->refresh();

            return null;
        }

        return [$action, $row];
    }

    protected function unexpected(\Throwable $e): string
    {
        report($e);

        return 'The panel could not make sense of the answer: '.$e->getMessage();
    }

    /** @return list<Action> the actions that apply to a row */
    protected function rowActions(Section $section, array $row): array
    {
        return array_values(array_filter($section->actions, fn (Action $action) => $action->appliesTo($row)));
    }

    /** @return list<Section> the tabs: every list not opened from another one */
    protected function tabSections(): array
    {
        return array_values(array_filter($this->definition()->sections(), fn (Section $s) => ! $s->isChild()));
    }

    public function select(string $tab): void
    {
        $section = $this->definition()->section($tab);
        if ($section === null || $section->isChild()) {
            return;
        }

        $this->tab = $tab;
        $this->scope = [];
        $this->search = '';
        $this->filters = $this->defaultFilters($section);
        unset($this->listing);
    }

    /** The section column (partials/section-nav) picks a list by its key. */
    public function setTab(string $tab): void
    {
        $this->select($tab);
    }

    public function back(): void
    {
        $this->select((string) $this->section()->parent);
    }

    public function useAccount(string $uuid): void
    {
        if ($this->accounts()->firstWhere('uuid', $uuid) === null) {
            return;
        }

        $this->account = $uuid;
        // A zone or an app of one account means nothing on another.
        if ($this->section()->isChild()) {
            $this->back();
        }
        unset($this->listing);
    }

    public function updatedFilters(): void
    {
        unset($this->listing);
    }

    public function refresh(): void
    {
        $this->currentAccount()?->forget();
        unset($this->listing);
    }

    /** A click on an action: open its form, or a child list, or run it. */
    public function start(string $key, ?string $id = null): void
    {
        if (($located = $this->locate($key, $id)) === null) {
            return;
        }

        [$action, $row] = $located;

        if ($action->opens !== null && $action->scope !== null) {
            $this->tab = $action->opens;
            $this->scope = array_map('strval', ($action->scope)($row));
            $this->search = '';
            $this->filters = $this->defaultFilters($this->section());
            unset($this->listing);

            return;
        }

        if (! $action->hasForm()) {
            $this->execute($action, $row, []);

            return;
        }

        $this->formAction = $key;
        $this->formRow = $id;
        $this->form = [];

        foreach ($action->fields as $field) {
            $default = $field->defaultFor($row);
            $this->form[$field->name] = match ($field->type) {
                'multiselect' => array_map('strval', (array) $default),
                'checkbox' => (bool) $default,
                default => is_scalar($default) ? (string) $default : '',
            };
        }

        $this->resetValidation();
    }

    public function closeForm(): void
    {
        $this->reset('formAction', 'formRow', 'form');
        $this->resetValidation();
    }

    public function submit(): void
    {
        if ($this->formAction === null) {
            return;
        }

        if (($located = $this->locate($this->formAction, $this->formRow)) === null) {
            $this->closeForm();

            return;
        }

        [$action, $row] = $located;

        $this->validate(
            collect($action->fields)->mapWithKeys(fn (Field $field) => ['form.'.$field->name => $field->validation()])->all(),
            [],
            collect($action->fields)->mapWithKeys(fn (Field $field) => ['form.'.$field->name => mb_strtolower($field->label)])->all(),
        );

        $data = [];
        foreach ($action->fields as $field) {
            $data[$field->name] = $field->cast($this->form[$field->name] ?? null);
        }

        if ($this->execute($action, $row, $data)) {
            $this->closeForm();
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $data
     */
    private function execute(Action $action, array $row, array $data): bool
    {
        $account = $this->currentAccount();
        if ($account === null || $action->run === null) {
            return false;
        }

        $section = $this->section();

        Log::info('cipi-gui.infrastructure', [
            'user' => Auth::id(),
            'connector' => $this->connector,
            'account' => $account->uuid,
            'section' => $section->key,
            'action' => $action->key,
            'row' => $row === [] ? null : $section->rowId($row),
        ]);

        try {
            $outcome = Outcome::from(($action->run)($account->client(), $row, $data, $this->context()));
        } catch (ConnectorException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());

            return false;
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $this->unexpected($e));

            return false;
        } finally {
            $account->forget();
            unset($this->listing);
        }

        $this->present($outcome);

        return true;
    }

    private function present(Outcome $outcome): void
    {
        if ($outcome->message !== null) {
            $this->dispatch('notify', type: 'success', message: $outcome->message);
        }

        if ($outcome->data === null && $outcome->poll === null) {
            return;
        }

        $this->resultTitle = $outcome->title ?? 'Result';
        $this->resultText = match (true) {
            $outcome->data === null => '',
            is_string($outcome->data) => $outcome->data,
            is_scalar($outcome->data) => (string) $outcome->data,
            default => (string) json_encode($outcome->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
        $this->resultPoll = $outcome->poll;
    }

    public function closeResult(): void
    {
        $this->reset('resultTitle', 'resultText', 'resultPoll');
    }

    /** Ask again about work the provider runs in the background. */
    public function poll(): void
    {
        $account = $this->currentAccount();
        if ($account === null || $this->resultPoll === null) {
            return;
        }

        try {
            $outcome = $this->definition()->poll($account->client(), $this->resultPoll);
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e instanceof ConnectorException ? $e->getMessage() : $this->unexpected($e));

            return;
        }

        if ($outcome->poll === null) {
            $account->forget();
            unset($this->listing);

            // Done with nothing to read: the dialog that said it was still going closes, the toast says how it ended.
            if ($outcome->data === null) {
                $this->closeResult();
            }
        }

        $this->present($outcome);
    }

    /**
     * The choices of a select (or the suggestions of a field) in the open
     * form, from the provider when they come from there.
     *
     * @return array{options: array<array-key, string>, error: string|null}
     */
    protected function options(Field $field): array
    {
        if (is_array($field->options)) {
            return ['options' => $field->options, 'error' => null];
        }

        $account = $this->currentAccount();
        if ($field->options === null || $account === null) {
            return ['options' => [], 'error' => null];
        }

        // A server of the panel as a DNS target: read here, never cached with the provider's answers.
        if ($field->type === 'suggest') {
            try {
                $options = ($field->options)(null, $this->context());

                return ['options' => is_array($options) ? array_map('strval', $options) : [], 'error' => null];
            } catch (\Throwable $e) {
                return ['options' => [], 'error' => null];
            }
        }

        try {
            $sealed = Cache::remember(
                $account->cacheKey('options', $this->section()->key, (string) $this->formAction, $field->name, (string) json_encode($this->context())),
                self::FRESH * 5,
                fn () => encrypt(($field->options)($account->client(), $this->context())),
            );
            $options = decrypt($sealed);

            return ['options' => is_array($options) ? array_map('strval', $options) : [], 'error' => null];
        } catch (ConnectorException $e) {
            return ['options' => [], 'error' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['options' => [], 'error' => $this->unexpected($e)];
        }
    }

    /** A list of choices as the page takes it. @return list<array{value: string, label: string}> */
    private static function choices(array $options): array
    {
        $out = [];
        foreach ($options as $value => $label) {
            $out[] = ['value' => (string) $value, 'label' => is_scalar($label) ? (string) $label : (string) $value];
        }

        return $out;
    }

    /** An action as a button: its name, and what to ask before it runs when it has no form of its own. */
    private static function button(Action $action): array
    {
        return [
            'key' => $action->key,
            'label' => $action->label,
            'icon' => $action->icon,
            'danger' => (bool) $action->danger,
            'primary' => (bool) $action->primary,
            'confirm' => ! $action->hasForm() ? $action->confirm : null,
        ];
    }

    /** A field of a filter or of a form, with its choices read where they come from. */
    private function fieldView(Field $field): array
    {
        $choosing = in_array($field->type, ['select', 'multiselect', 'suggest'], true);
        $options = $choosing ? $this->options($field) : ['options' => [], 'error' => null];

        return [
            'name' => $field->name,
            'label' => $field->label,
            'type' => $field->type,
            'required' => (bool) $field->required,
            'placeholder' => $field->placeholder,
            'help' => $field->help,
            'options' => self::choices($options['options']),
            'optionsError' => $options['error'],
        ];
    }

    public function render(): ScreenView
    {
        $definition = $this->definition();
        $section = $this->section();
        $formAction = null;

        if ($this->formAction !== null) {
            $formAction = $this->formRow === null ? $section->toolbarAction($this->formAction) : $section->action($this->formAction);
        }

        $tabs = $this->tabSections();
        $isTab = in_array($section->key, array_map(fn (Section $s) => $s->key, $tabs), true);
        $current = $this->currentAccount();

        // The section column: the lists under the groups of a large connector, or under its name.
        $grouped = [];
        foreach ($tabs as $t) {
            $grouped[$t->group ?? $definition->short()][$t->key] = $t->label;
        }
        $accountOptions = $this->accounts()->map(fn (CipiConnectorAccount $a) => [
            'value' => $a->uuid, 'label' => $a->name, 'hint' => $a->status ?: null,
            'dot' => $a->isHealthy() ? 'dot-green' : ($a->status ? 'dot-red' : ''),
        ])->all();

        $error = $current !== null ? $this->listing['error'] : null;
        $parent = ! $isTab && $section->parent !== null ? $definition->section($section->parent) : null;

        // What the open list holds, as the page draws it: texts, links and the actions of each row. A row as the
        // provider answered it stays here — it is found again by its id when an action runs on it.
        $columns = [];
        $rows = [];
        $info = [];
        if ($current !== null && $error === null && $section->kind === 'info') {
            foreach ($this->listing['rows'] as $title => $values) {
                $lines = [];
                foreach (is_array($values) ? $values : [] as $label => $value) {
                    $lines[] = [
                        'label' => is_int($label) ? '' : (string) $label,
                        'value' => match (true) {
                            is_bool($value) => $value ? 'yes' : 'no',
                            $value === null => '—',
                            is_scalar($value) => (string) $value,
                            default => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        },
                    ];
                }
                $info[] = ['title' => (string) $title, 'lines' => is_array($values) ? $lines : null, 'text' => is_array($values) ? null : (is_scalar($values) ? (string) $values : '')];
            }
        } elseif ($current !== null && $error === null) {
            foreach ($section->columns as $column) {
                $columns[] = ['label' => $column->label, 'format' => $column->format];
            }
            foreach ($this->visibleRows($section) as $row) {
                $cells = [];
                foreach ($section->columns as $column) {
                    $text = $column->text($row);
                    $value = $column->value($row);
                    $cells[] = [
                        'text' => Str::limit($text, 160),
                        'href' => $text !== '' ? $column->href($row) : null,
                        'tone' => match ($column->format) {
                            'badge' => $column->color($row),
                            'bool' => $value ? 'green' : 'gray',
                            default => null,
                        },
                        'title' => $column->format === 'date' && is_scalar($value) ? (string) $value : null,
                        'long' => mb_strlen($text) > 40,
                    ];
                }
                $actions = $this->rowActions($section, $row);
                $rows[] = [
                    'id' => $section->rowId($row),
                    'cells' => $cells,
                    'opens' => array_values(array_map(self::button(...), array_filter($actions, fn (Action $a) => $a->opens !== null))),
                    'menu' => array_values(array_map(self::button(...), array_filter($actions, fn (Action $a) => $a->opens === null))),
                ];
            }
            // A column with a sentence in it wraps on every row: a short line left whole would hold the column at its
            // width, and push the last columns out of the card.
            foreach (array_keys($columns) as $i) {
                if (array_filter($rows, fn (array $r) => $r['cells'][$i]['long'] ?? false) !== []) {
                    foreach ($rows as &$r) {
                        $r['cells'][$i]['long'] = true;
                    }
                    unset($r);
                }
            }
        }

        $filters = [];
        foreach ($current !== null ? $section->filters : [] as $filter) {
            $filters[] = $this->fieldView($filter);
        }

        return $this->view('infrastructure', [
            'definition' => [
                'key' => $definition->key(),
                'label' => $definition->label(),
                'short' => $definition->short(),
                'description' => $definition->description(),
            ],
            'urls' => [
                'integrations' => route('cipi-gui.integrations'),
                'accounts' => route('cipi-gui.integrations', ['category' => $definition->category()]),
            ],
            'current' => $current !== null ? ['uuid' => (string) $current->uuid, 'name' => (string) $current->name] : null,
            'hasAccounts' => $this->accounts()->isNotEmpty(),
            'accountOptions' => $accountOptions,
            'section' => [
                'key' => $section->key,
                'label' => $section->label,
                'icon' => $section->icon,
                'description' => $section->description,
                'kind' => $section->kind,
                'within' => $parent !== null ? (string) ($this->scope[$section->parentLabel] ?? '') : null,
                'parent' => $parent?->label,
            ],
            'filters' => $filters,
            'toolbar' => array_map(self::button(...), $current !== null ? $section->toolbar : []),
            'columns' => $columns,
            'rows' => $rows,
            'info' => $info,
            'searching' => trim($this->search) !== '',
            'error' => $error,
            'formOpen' => $formAction === null ? null : [
                'label' => $formAction->label,
                'confirm' => $formAction->confirm,
                'danger' => (bool) $formAction->danger,
                'fields' => array_map($this->fieldView(...), $formAction->fields),
            ],
            'sectionNav' => [
                'sections' => $grouped,
                'activeTab' => $isTab ? $section->key : (string) $section->parent,
                'counts' => [],
                'backHref' => route('cipi-gui.integrations'),
                'backLabel' => 'Integrations',
                'ariaLabel' => $definition->label().' sections',
            ],
        ])->title($definition->label());
    }
}
