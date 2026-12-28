<?php

namespace Cipi\Connectors\Connectors;

use Cipi\Connectors\Action;
use Cipi\Connectors\ApiClient;
use Cipi\Connectors\Column;
use Cipi\Connectors\Connector;
use Cipi\Connectors\ConnectorException;
use Cipi\Connectors\Field;
use Cipi\Connectors\Outcome;
use Cipi\Connectors\Section;

/**
 * Hub, a self-hosted Git platform, through its API (v1): the repositories the
 * token reaches, with the address an app deploys from; their pipelines; the
 * webhooks a push calls, with the last answer and a test call; the deploy
 * tokens that read one repository and nothing else. https://hub.web.ap.it
 *
 * What an app needs is made by Cipi on the server (`cipi git hub-token`):
 * here is where it is seen, tried and taken away.
 */
final class Hub extends Connector
{
    private const RUN = ['queued' => 'zinc', 'pending' => 'zinc', 'running' => 'blue', 'passed' => 'green', 'failed' => 'red', 'canceled' => 'zinc', 'skipped' => 'zinc'];

    public function key(): string
    {
        return 'hub';
    }

    public function label(): string
    {
        return 'Hub';
    }

    public function description(): string
    {
        return __('Your own Git host (hub.web.ap.it): repositories and the address to deploy them from, pipelines, the webhooks a push calls with a test call, deploy tokens.');
    }

    public function icon(): string
    {
        return 'branch';
    }

    public function category(): string
    {
        return 'code';
    }

    public function docs(): string
    {
        return 'https://hub.web.ap.it/docs/api/';
    }

    public function fields(): array
    {
        return [
            Field::text('url', __('Address of Hub'))->required()->placeholder('https://hub.example.com')->help(__('The one you open in the browser; the API is under /api/v1.')),
            Field::password('token', __('Access token'))->required()->placeholder('hub_pat_…'),
        ];
    }

    public function instructions(): array
    {
        return [
            __('Hub → Settings → Access tokens → a new token with "Use the API too" ticked: one for Git only is refused here.'),
            __('The token acts as the person it belongs to and sees their projects. Webhooks and deploy tokens need an owner or a maintainer of the project.'),
            __('For apps to deploy from Hub, connect their server too, from its shell: sudo cipi git hub-url https://hub.example.com, then sudo cipi git hub-token with a token of its own.'),
        ];
    }

    public function client(array $credentials): ApiClient
    {
        $url = self::instanceUrl($credentials['url'] ?? '');

        if ($url === '') {
            throw new ConnectorException(__('The address of Hub is missing.'));
        }

        return new ApiClient($url.'/api/v1', ['Authorization' => 'Bearer '.self::string($credentials, 'token')]);
    }

    public function verify(object $api): string
    {
        /** @var ApiClient $api */
        $name = (string) data_get($api->get('/user'), 'data.name', '');

        // Another program at that address can answer 200 too.
        if ($name === '') {
            throw new ConnectorException(__('What answers at this address is not a Hub with its API: check the address, and that Hub is up to date.'));
        }

        $repositories = self::data($api, '/repositories');

        return 'ok · '.$name.' · '.trans_choice(':count repository|:count repositories', count($repositories));
    }

    public function sections(): array
    {
        return [
            $this->repositories(),
            $this->projects(),
            $this->pipelines(),
            $this->webhooks(),
            $this->deployTokens(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function data(ApiClient $api, string $path): array
    {
        return array_values(array_filter(self::items($api->get($path)['data'] ?? null), 'is_array'));
    }

    /** "project/repository" as a path of the API. */
    private static function path(string $repository, string $rest = ''): string
    {
        return '/repositories/'.implode('/', array_map('rawurlencode', explode('/', $repository, 2))).$rest;
    }

    /** @param  array<string, mixed>  $row */
    private static function manages(array $row): bool
    {
        return (bool) data_get($row, 'can.manage', false);
    }

    /** What to run on the server for an app that deploys from this repository. */
    private static function deployCommands(string $cloneUrl, string $branch): string
    {
        $hub = (string) preg_replace('#/git/[^/]+/[^/]+$#', '', $cloneUrl);

        return implode("\n", [
            $cloneUrl,
            '',
            '# '.__('A new app from this repository: paste the address in the panel, or, on the server:'),
            'sudo cipi app create --repository='.escapeshellarg($cloneUrl).($branch !== '' ? ' --branch='.escapeshellarg($branch) : ''),
            '',
            '# '.__('Once per server, before the first app: Cipi then makes the deploy token and the webhook by itself.'),
            'sudo cipi git hub-url '.escapeshellarg($hub),
            'sudo cipi git hub-token <token>',
        ]);
    }

    private function repositories(): Section
    {
        $scope = fn (array $row) => ['repository' => (string) $row['full_name']];

        return Section::make('repositories', __('Repositories'))
            ->icon('branch')
            ->id('full_name')
            ->list(fn (ApiClient $api) => self::data($api, '/repositories'))
            ->columns([
                // No description: with it the three lists of a row do not fit beside the section column.
                Column::make('full_name', __('Repository'))->link('html_url'),
                Column::make('default_branch', __('Branch'))->mono(),
                Column::make('role', __('Role'))->badge(['owner' => 'green', 'maintainer' => 'green', '*' => 'zinc']),
                Column::make('pushed_at', __('Last push'))->date(),
            ])
            ->actions([
                Action::make('deploy', __('Deploy with Cipi'))->icon('rocket')
                    ->run(fn (ApiClient $api, array $row) => Outcome::show((string) $row['full_name'], self::deployCommands((string) ($row['clone_url'] ?? ''), (string) ($row['default_branch'] ?? '')))),
                Action::make('pipelines', __('Pipelines'))->icon('activity')->opens('pipelines', $scope),
                // Hub answers 403 to anyone else: a list that cannot open is not offered.
                Action::make('webhooks', __('Webhooks'))->icon('bolt')->when(self::manages(...))->opens('webhooks', $scope),
                Action::make('deploy-tokens', __('Tokens'))->icon('key')->when(self::manages(...))->opens('deploy-tokens', $scope),
                Action::make('branches', __('Branches'))->icon('list')
                    ->run(fn (ApiClient $api, array $row) => Outcome::show((string) $row['full_name'], implode("\n", array_map(
                        fn (array $b) => substr((string) ($b['commit'] ?? ''), 0, 10).'  '.($b['name'] ?? '').(($b['default'] ?? false) ? '  ('.__('default').')' : ''),
                        self::data($api, self::path((string) $row['full_name'], '/branches')),
                    )) ?: __('Nothing pushed yet.'))),
            ]);
    }

    private function projects(): Section
    {
        return Section::make('projects', __('Projects'))
            ->icon('squares-2x2')
            ->id('slug')
            ->list(fn (ApiClient $api) => self::data($api, '/projects'))
            ->columns([
                Column::make('name', __('Project'))->link('html_url'),
                Column::make('description', __('Description')),
                Column::make('repositories_count', __('Repositories')),
                Column::make('role', __('Role'))->badge(['owner' => 'green', 'maintainer' => 'green', '*' => 'zinc']),
            ]);
    }

    private function pipelines(): Section
    {
        return Section::make('pipelines', __('Pipelines'))
            ->icon('activity')
            ->childOf('repositories', 'repository')
            ->description(__('The last 50 runs, the newest first.'))
            ->id('number')
            ->list(fn (ApiClient $api, array $scope) => self::data($api, self::path((string) $scope['repository'], '/pipelines')))
            ->columns([
                Column::make('number', __('Run'))->using(fn ($row) => '#'.($row['number'] ?? ''))->link('html_url'),
                Column::make('status', __('Status'))->badge(self::RUN),
                Column::make('ref', __('Branch or tag'))->mono(),
                Column::make('subject', __('Commit'))->using(fn ($row) => trim(substr((string) ($row['commit'] ?? ''), 0, 8).' '.($row['subject'] ?? ''))),
                Column::make('created_at', __('When'))->date(),
                Column::make('trigger', __('Started by')),
            ]);
    }

    private function webhooks(): Section
    {
        return Section::make('webhooks', __('Webhooks'))
            ->icon('bolt')
            ->childOf('repositories', 'repository')
            ->description(__('The addresses Hub calls at every push. The ones of your apps are made by Cipi.'))
            ->list(fn (ApiClient $api, array $scope) => self::data($api, self::path((string) $scope['repository'], '/webhooks')))
            ->columns([
                Column::make('url', __('Address'))->mono(),
                // Empty until the first call.
                Column::make('delivered', __('Last call answered'))->badge(['true' => 'green', 'false' => 'red']),
                Column::make('error', __('Why not')),
                Column::make('delivered_at', __('When'))->date(),
                Column::make('created_by', __('Added by')),
            ])
            ->create(__('New webhook'), [
                Field::text('url', __('Address'))->required()->placeholder('https://webhooks.example.com/shop')->rules(['url:https'])
                    ->help(__('For an app whose server has no token of Hub\'s: sudo cipi app webhook show <app> gives the address and the secret.')),
                Field::password('secret', __('Secret'))->required()->rules(['min:16'])->help(__('Signs every call. Hub never shows it again.')),
            ], fn (ApiClient $api, array $row, array $data, array $scope) => tap(__('Webhook added.'), fn () => $api->post(self::path((string) $scope['repository'], '/webhooks'), ['url' => $data['url'], 'secret' => $data['secret']])))
            ->actions([
                Action::make('ping', __('Test call'))->icon('play')
                    ->run(function (ApiClient $api, array $row, array $data, array $scope) {
                        $answer = self::items($api->post(self::path((string) $scope['repository'], '/webhooks/'.$row['id'].'/ping'))['data'] ?? null);

                        return ($answer['delivered'] ?? false) ? __('It answered.') : throw new ConnectorException(__('It did not answer as it should: :reason', ['reason' => ($answer['error'] ?? '') ?: 'HTTP '.($answer['status'] ?? '?')]));
                    }),
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the webhook? A push no longer calls this address, and the app behind it stops deploying by itself.'))
                    ->run(fn (ApiClient $api, array $row, array $data, array $scope) => tap(__('Webhook deleted.'), fn () => $api->delete(self::path((string) $scope['repository'], '/webhooks/'.$row['id'])))),
            ]);
    }

    private function deployTokens(): Section
    {
        return Section::make('deploy-tokens', __('Deploy tokens'))
            ->icon('key')
            ->childOf('repositories', 'repository')
            ->description(__('Each one reads this repository and nothing else. Cipi makes one per app, called cipi:<app>.'))
            ->list(fn (ApiClient $api, array $scope) => self::data($api, self::path((string) $scope['repository'], '/deploy-tokens')))
            ->columns([
                Column::make('name', __('Name'))->mono(),
                Column::make('created_by', __('Made by')),
                Column::make('created_at', __('Made'))->date(),
                Column::make('last_used_at', __('Last used'))->date(),
            ])
            ->create(__('New deploy token'), [
                Field::text('name', __('Name'))->required()->placeholder('cipi:shop')->rules(['max:60']),
            ], function (ApiClient $api, array $row, array $data, array $scope) {
                $token = (string) data_get($api->post(self::path((string) $scope['repository'], '/deploy-tokens'), ['name' => $data['name']]), 'data.token', '');

                return Outcome::show(
                    __('Deploy token :name', ['name' => $data['name']]),
                    $token."\n\n# ".__('Shown once. For an app on a server without a token of Hub\'s, on that server:')."\nsudo cipi git hub-deploy-token <app> ".$token,
                    __('Token made.'),
                );
            })
            ->actions([
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the deploy token? The app that uses it can no longer read the repository, and its next deploy fails.'))
                    ->run(fn (ApiClient $api, array $row, array $data, array $scope) => tap(__('Token deleted.'), fn () => $api->delete(self::path((string) $scope['repository'], '/deploy-tokens/'.$row['id'])))),
            ]);
    }
}
