<?php

namespace Cipi\Connectors\Host;

use Cipi\Connectors\Action;
use Cipi\Connectors\Column;
use Cipi\Connectors\Connector;
use Cipi\Connectors\ConnectorException;
use Cipi\Connectors\Connectors;
use Cipi\Connectors\Context;
use Cipi\Connectors\Field;
use Cipi\Connectors\Outcome;
use Cipi\Connectors\Section;
use Closure;

/**
 * The connectors for a program that is not Laravel: Cipi Desktop starts
 * bin/cipi-connectors and talks to it one JSON object a line, on standard
 * input and output. Every request carries the credentials it needs; the host
 * keeps none of them on disk.
 *
 * Requests: {"id": 1, "method": "...", "params": {...}}
 * Answers:  {"id": 1, "result": ...} or {"id": 1, "error": {"message": "...", "kind": "connector"|"request"|"unexpected"}}
 *
 * Methods:
 *  - catalog                          every connector: what it is, its group, the fields of an account
 *  - context  {servers, accounts}     the app's servers (name => ip) and its accounts (connector => list of credentials)
 *  - verify   {connector, credentials}
 *  - sections {connector}             the tabs of its page, as data
 *  - list     {connector, credentials, section, context}
 *  - options  {connector, credentials, section, action, toolbar, field, context}
 *  - run      {connector, credentials, section, action, toolbar, row, input, context}
 *  - poll     {connector, credentials, token}
 *
 * The answers mirror what cipi/gui's Infrastructure page does with the same
 * definitions, so a connector behaves the same in the panel and on the Mac.
 */
final class Host
{
    /**
     * @param  (Closure(Connector, array<string, mixed>): object)|null  $clientUsing  tests stand in for the provider here
     */
    public function __construct(private ?Closure $clientUsing = null) {}

    public function handle(array $request): array
    {
        $id = $request['id'] ?? null;
        $method = is_string($request['method'] ?? null) ? $request['method'] : '';
        $params = is_array($request['params'] ?? null) ? $request['params'] : [];

        try {
            $result = match ($method) {
                'catalog' => $this->catalog(),
                'context' => $this->context($params),
                'verify' => $this->verify($params),
                'sections' => $this->sections($params),
                'list' => $this->list($params),
                'options' => $this->options($params),
                'run' => $this->run($params),
                'poll' => $this->poll($params),
                default => throw new RequestException('Unknown method "'.$method.'".'),
            };

            return ['id' => $id, 'result' => $result];
        } catch (ConnectorException $e) {
            return ['id' => $id, 'error' => ['message' => $e->getMessage(), 'kind' => 'connector']];
        } catch (RequestException $e) {
            return ['id' => $id, 'error' => ['message' => $e->getMessage(), 'kind' => 'request']];
        } catch (\Throwable $e) {
            return ['id' => $id, 'error' => ['message' => self::unexpected($e), 'kind' => 'unexpected']];
        }
    }

    /** @return list<array<string, mixed>> */
    private function catalog(): array
    {
        return array_values(array_map(fn (Connector $c) => [
            'key' => $c->key(),
            'label' => $c->label(),
            'short' => $c->short(),
            'description' => $c->description(),
            'icon' => $c->icon(),
            'category' => $c->category(),
            'also_in' => (object) $c->alsoIn(),
            'docs' => $c->docs(),
            'guide' => $c->guide(),
            'instructions' => $c->instructions(),
            'fields' => array_map(fn (Field $f) => self::field($f), $c->fields()),
        ], Connectors::all()));
    }

    /** @return array{servers: int, accounts: int} */
    private function context(array $params): array
    {
        $servers = is_array($params['servers'] ?? null) ? $params['servers'] : [];
        $accounts = is_array($params['accounts'] ?? null) ? $params['accounts'] : [];
        $count = 0;
        foreach ($accounts as $list) {
            $count += is_array($list) ? count($list) : 0;
        }

        Context::use(
            servers: fn (): array => $servers,
            connected: fn (): array => array_keys(array_filter($accounts, fn ($list) => is_array($list) && $list !== [])),
            clients: function (string $connector) use ($accounts): array {
                $definition = Connectors::find($connector);
                if ($definition === null) {
                    return [];
                }
                $clients = [];
                foreach ((array) ($accounts[$connector] ?? []) as $credentials) {
                    if (is_array($credentials)) {
                        $clients[] = $definition->client($credentials);
                    }
                }

                return $clients;
            },
        );

        return ['servers' => count($servers), 'accounts' => $count];
    }

    private function verify(array $params): string
    {
        [$connector, $api] = $this->client($params);

        return $connector->verify($api);
    }

    /** @return list<array<string, mixed>> */
    private function sections(array $params): array
    {
        return array_map(fn (Section $s) => self::section($s), $this->connector($params)->sections());
    }

    /** @return array<string, mixed> */
    private function list(array $params): array
    {
        [$connector, $api] = $this->client($params);
        $section = $this->sectionOf($connector, $params);
        if ($section->list === null) {
            return ['kind' => $section->kind, 'rows' => []];
        }

        $answer = ($section->list)($api, self::scope($params));

        if ($section->kind === 'info') {
            return ['kind' => 'info', 'info' => $answer];
        }

        $rows = [];
        foreach (array_values(array_filter(is_array($answer) ? $answer : [], 'is_array')) as $row) {
            $cells = [];
            foreach ($section->columns as $column) {
                $cells[$column->name] = ['text' => $column->text($row), 'color' => $column->color($row), 'href' => $column->href($row)];
            }
            $rows[] = [
                'id' => $section->rowId($row),
                'cells' => $cells,
                'actions' => array_values(array_map(fn (Action $a) => $a->key, array_filter($section->actions, fn (Action $a) => $a->appliesTo($row)))),
                'row' => $row,
            ];
        }

        return ['kind' => $section->kind, 'rows' => $rows];
    }

    /** @return array<string, string> */
    private function options(array $params): array
    {
        $connector = $this->connector($params);
        $section = $this->sectionOf($connector, $params);
        $action = $this->actionOf($section, $params);
        $field = null;
        foreach ([...$action->fields, ...($action->key === 'filters' ? $section->filters : [])] as $f) {
            if ($f->name === ($params['field'] ?? null)) {
                $field = $f;
            }
        }
        if ($field === null || ! $field->options instanceof Closure) {
            return $field !== null && is_array($field->options) ? array_map('strval', $field->options) : [];
        }

        $api = $field->type === 'suggest' ? null : $this->client($params)[1];
        $options = ($field->options)($api, self::scope($params));

        return is_array($options) ? array_map('strval', $options) : [];
    }

    /** @return array<string, mixed> */
    private function run(array $params): array
    {
        [$connector, $api] = $this->client($params);
        $section = $this->sectionOf($connector, $params);
        $action = $this->actionOf($section, $params);
        $row = is_array($params['row'] ?? null) ? $params['row'] : [];

        if (! ($params['toolbar'] ?? false) && ! $action->appliesTo($row)) {
            throw new RequestException('This action does not apply to that row.');
        }

        if ($action->opens !== null && $action->scope !== null) {
            return ['opens' => $action->opens, 'scope' => array_map('strval', ($action->scope)($row))];
        }
        if ($action->run === null) {
            throw new RequestException('This action runs nothing.');
        }

        $input = is_array($params['input'] ?? null) ? $params['input'] : [];
        $data = [];
        $missing = [];
        foreach ($action->fields as $field) {
            $value = $field->cast($input[$field->name] ?? $field->defaultFor($row));
            if ($field->required && ($value === null || $value === '' || $value === [])) {
                $missing[] = $field->label;
            }
            $data[$field->name] = $value;
        }
        if ($missing !== []) {
            throw new RequestException('Required: '.implode(', ', $missing).'.');
        }

        return self::outcome(Outcome::from(($action->run)($api, $row, $data, self::scope($params))));
    }

    /** @return array<string, mixed> */
    private function poll(array $params): array
    {
        [$connector, $api] = $this->client($params);

        return self::outcome($connector->poll($api, (string) ($params['token'] ?? '')));
    }

    private function connector(array $params): Connector
    {
        $key = (string) ($params['connector'] ?? '');

        return Connectors::find($key) ?? throw new RequestException('Unknown connector "'.$key.'".');
    }

    /** @return array{0: Connector, 1: object} */
    private function client(array $params): array
    {
        $connector = $this->connector($params);
        $credentials = is_array($params['credentials'] ?? null) ? $params['credentials'] : [];

        return [$connector, $this->clientUsing !== null ? ($this->clientUsing)($connector, $credentials) : $connector->client($credentials)];
    }

    private function sectionOf(Connector $connector, array $params): Section
    {
        $key = (string) ($params['section'] ?? '');
        if ($key === '') {
            return $connector->sections()[0] ?? throw new RequestException('This connector has no sections.');
        }

        return $connector->section($key) ?? throw new RequestException('Unknown section "'.$key.'".');
    }

    private function actionOf(Section $section, array $params): Action
    {
        $key = (string) ($params['action'] ?? '');
        if ($key === 'filters') {
            return Action::make('filters', 'Filters')->fields($section->filters);
        }
        $action = ($params['toolbar'] ?? false) ? $section->toolbarAction($key) : $section->action($key);

        return $action ?? throw new RequestException('Unknown action "'.$key.'".');
    }

    /** @return array<string, mixed> */
    private static function scope(array $params): array
    {
        return is_array($params['context'] ?? null) ? $params['context'] : [];
    }

    /** @return array<string, mixed> */
    public static function section(Section $s): array
    {
        return [
            'key' => $s->key,
            'label' => $s->label,
            'icon' => $s->icon,
            'kind' => $s->kind,
            'description' => $s->description,
            'group' => $s->group,
            'parent' => $s->parent,
            'parent_label' => $s->parentLabel,
            'columns' => array_map(fn (Column $c) => ['name' => $c->name, 'label' => $c->label, 'format' => $c->format], $s->columns),
            'actions' => array_map(fn (Action $a) => self::action($a), $s->actions),
            'toolbar' => array_map(fn (Action $a) => self::action($a), $s->toolbar),
            'filters' => array_map(fn (Field $f) => self::field($f), $s->filters),
        ];
    }

    /** @return array<string, mixed> */
    public static function action(Action $a): array
    {
        return [
            'key' => $a->key,
            'label' => $a->label,
            'icon' => $a->icon,
            'confirm' => $a->confirm,
            'danger' => $a->danger,
            'primary' => $a->primary,
            'opens' => $a->opens,
            'fields' => array_map(fn (Field $f) => self::field($f), $a->fields),
        ];
    }

    /** @return array<string, mixed> */
    public static function field(Field $f): array
    {
        return [
            'name' => $f->name,
            'label' => $f->label,
            'type' => $f->type,
            'required' => $f->required,
            'secret' => $f->secret,
            'default' => $f->default instanceof Closure ? null : $f->default,
            'help' => $f->help,
            'placeholder' => $f->placeholder,
            // Options a closure makes are asked for with "options".
            'options' => is_array($f->options) ? (object) array_map('strval', $f->options) : null,
            'dynamic_options' => $f->options instanceof Closure,
        ];
    }

    /** @return array<string, mixed> */
    public static function outcome(Outcome $o): array
    {
        return ['message' => $o->message, 'title' => $o->title, 'data' => $o->data, 'poll' => $o->poll];
    }

    private static function unexpected(\Throwable $e): string
    {
        return 'Unexpected error ('.class_basename($e).'): '.$e->getMessage();
    }
}
