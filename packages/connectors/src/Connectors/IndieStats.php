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
 * IndieStats, self-hosted web analytics, through its API (v1): the sites, a
 * new one with the code its pages need, their visitors against the period
 * before, who is there now, pages, sources and the other breakdowns, goals.
 * https://indiestats.web.ap.it
 */
final class IndieStats extends Connector
{
    private const RANGES = [
        'today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days',
        '3m' => 'Last 3 months', '6m' => 'Last 6 months', '1y' => 'Last year',
    ];

    private const DIMENSIONS = [
        'pages' => 'Pages', 'page_titles' => 'Page titles', 'sources' => 'Sources', 'search_terms' => 'Search terms', 'outbound_links' => 'Links out',
        'utm_sources' => 'UTM sources', 'utm_mediums' => 'UTM mediums', 'utm_campaigns' => 'UTM campaigns',
        'countries' => 'Countries', 'languages' => 'Languages', 'devices' => 'Devices', 'browsers' => 'Browsers', 'operating_systems' => 'Operating systems',
        'networks' => 'Networks', 'visitor_types' => 'People and bots',
    ];

    public function key(): string
    {
        return 'indiestats';
    }

    public function label(): string
    {
        return 'IndieStats';
    }

    public function description(): string
    {
        return __('Your own web analytics (indiestats.web.ap.it): sites, a new one with the code for its pages, visitors against the period before, pages, sources, countries, goals.');
    }

    public function icon(): string
    {
        return 'chart-bar';
    }

    public function category(): string
    {
        return 'monitoring';
    }

    public function docs(): string
    {
        return 'https://indiestats.web.ap.it/docs/rest-api/';
    }

    public function fields(): array
    {
        return [
            Field::text('url', __('Address of IndieStats'))->required()->placeholder('https://stats.example.com')->help(__('The one you open in the browser; the API is under /api/v1.')),
            Field::password('token', __('API token'))->required(),
        ];
    }

    public function instructions(): array
    {
        return [
            __('IndieStats → Settings → API tokens → New token.'),
            __('To read statistics it needs stats:read; to add and delete sites and goals, sites:write too.'),
            __('The token acts as the person it belongs to. Only an administrator adds and deletes sites.'),
        ];
    }

    public function client(array $credentials): ApiClient
    {
        $url = self::instanceUrl($credentials['url'] ?? '');

        if ($url === '') {
            throw new ConnectorException(__('The address of IndieStats is missing.'));
        }

        return new ApiClient($url.'/api/v1', ['Authorization' => 'Bearer '.self::string($credentials, 'token')]);
    }

    public function verify(object $api): string
    {
        /** @var ApiClient $api */
        $name = (string) data_get($api->get('/me'), 'data.user.name', '');

        // Another program at that address can answer 200 too.
        if ($name === '') {
            throw new ConnectorException(__('What answers at this address is not IndieStats with its API: check the address, and that IndieStats is up to date.'));
        }

        $sites = (int) data_get($api->get('/sites', ['per_page' => 1]), 'meta.total', 0);

        return 'ok · '.$name.' · '.trans_choice(':count site|:count sites', $sites);
    }

    public function sections(): array
    {
        return [
            $this->sites(),
            $this->breakdown(),
            $this->goals(),
        ];
    }

    private static function site(string $key, string $rest = ''): string
    {
        return '/sites/'.rawurlencode($key).$rest;
    }

    /** @param  array<string, mixed>  $scope */
    private static function range(array $scope): string
    {
        return isset(self::RANGES[$scope['range'] ?? '']) ? (string) $scope['range'] : '7d';
    }

    private static function rangeFilter(): Field
    {
        return Field::select('range', __('Period'), self::RANGES)->default('7d');
    }

    /**
     * The code a site pastes in its pages.
     *
     * @param  array<mixed>  $site
     */
    private static function snippet(array $site, ?string $message = null): Outcome
    {
        return Outcome::show(
            (string) ($site['name'] ?? ''),
            '<!-- '.__('In every page, before </body>').' -->'."\n".data_get($site, 'tracking.snippet', ''),
            $message,
        );
    }

    /**
     * The figures of a period, each with the one before it.
     *
     * @param  array<mixed>  $answer
     */
    private static function figures(array $answer): string
    {
        $figures = [
            'visitors' => __('Visitors'),
            'pageviews' => __('Pageviews'),
            'pages_per_visitor' => __('Pages per visitor'),
            'avg_duration_seconds' => __('Average time, seconds'),
            'outbound_clicks' => __('Clicks on links out'),
        ];
        $lines = [data_get($answer, 'meta.from', '').' – '.data_get($answer, 'meta.to', '').' ('.data_get($answer, 'meta.timezone', 'UTC').')', ''];

        foreach ($figures as $key => $label) {
            $now = data_get($answer, 'data.totals.'.$key);
            $before = data_get($answer, 'data.previous.totals.'.$key);
            $lines[] = $label.': '.($now ?? '—').($before !== null ? '  ('.__('before: :value', ['value' => $before]).')' : '');
        }

        return implode("\n", $lines);
    }

    private function sites(): Section
    {
        $scope = fn (array $row) => ['site' => (string) $row['key'], 'site_name' => (string) ($row['name'] ?? '')];

        return Section::make('sites', __('Sites'))
            ->icon('globe')
            ->id('key')
            ->list(fn (ApiClient $api) => array_values(array_filter($api->all(
                '/sites',
                ['per_page' => 100],
                fn (array $answer) => array_values(self::items($answer['data'] ?? null)),
                fn (array $answer, int $page) => $page < (int) data_get($answer, 'meta.last_page', 1) ? ['per_page' => 100, 'page' => $page + 1] : null,
            ), 'is_array')))
            ->columns([
                Column::make('name', __('Site'))->link('links.dashboard'),
                Column::make('allowed_domains', __('Domains'))->mono(),
                Column::make('created_at', __('Added'))->date(),
            ])
            ->create(__('New site'), [
                Field::text('name', __('Name'))->required()->placeholder('Shop')->rules(['max:255']),
                Field::textarea('domains', __('Domains'))->required()->placeholder("shop.example.com\nwww.shop.example.com")->help(__('One per line: visits from any other are not counted.')),
            ], fn (ApiClient $api, array $row, array $data) => self::snippet(
                self::items($api->post('/sites', ['name' => $data['name'], 'allowed_domains' => self::lines($data['domains'])])['data'] ?? null),
                __('Site added.'),
            ))
            ->actions([
                Action::make('visitors', __('Visitors'))->icon('chart-bar')
                    ->fields([Field::select('range', __('Period'), self::RANGES)->default('7d')->required()])
                    ->run(fn (ApiClient $api, array $row, array $data) => Outcome::show(
                        (string) $row['name'],
                        self::figures($api->get(self::site($row['key'], '/summary'), ['range' => self::range($data)])),
                    )),
                Action::make('now', __('Now'))->icon('signal')
                    ->run(function (ApiClient $api, array $row) {
                        $now = self::items($api->get(self::site($row['key'], '/realtime'))['data'] ?? null);

                        return Outcome::show((string) $row['name'], implode("\n", [
                            __('Visitors on the site: :count', ['count' => (int) ($now['active_visitors'] ?? 0)]),
                            __('Pageviews in the last 5 minutes: :count', ['count' => (int) ($now['pageviews_last_5m'] ?? 0)]),
                            '',
                            ...array_map(
                                fn ($hit) => trim(str_pad(($hit['seconds_ago'] ?? '').'s', 6).($hit['path'] ?? '').'  '.($hit['country'] ?? '')),
                                array_filter(self::items($now['recent'] ?? null), 'is_array'),
                            ),
                        ]));
                    }),
                Action::make('breakdown', __('Pages, sources…'))->icon('list')->opens('breakdown', $scope),
                Action::make('goals', __('Goals'))->icon('check-circle')->opens('goals', $scope),
                Action::make('snippet', __('Code for its pages'))->icon('code')->run(fn (ApiClient $api, array $row) => self::snippet($row)),
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the site? All its statistics go with it, and its visits are no longer counted.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Site deleted.'), fn () => $api->delete(self::site($row['key'])))),
            ]);
    }

    private function breakdown(): Section
    {
        return Section::make('breakdown', __('Pages, sources…'))
            ->icon('list')
            ->childOf('sites', 'site_name')
            ->description(__('The first 100, the most seen first.'))
            ->filters([Field::select('dimension', __('Show'), self::DIMENSIONS)->default('pages'), self::rangeFilter()])
            ->id('value')
            ->list(function (ApiClient $api, array $scope) {
                $dimension = isset(self::DIMENSIONS[$scope['dimension'] ?? '']) ? (string) $scope['dimension'] : 'pages';

                return array_values(array_filter(
                    self::items($api->get(self::site((string) $scope['site'], '/breakdowns/'.$dimension), ['range' => self::range($scope), 'per_page' => 100])['data'] ?? null),
                    'is_array',
                ));
            })
            ->columns([
                Column::make('value', __('What'))->using(fn ($row) => ($row['label'] ?? null) ?: ($row['value'] ?? ''))->link('value'),
                Column::make('visitors', __('Visitors')),
                Column::make('pageviews', __('Pageviews')),
            ]);
    }

    private function goals(): Section
    {
        return Section::make('goals', __('Goals'))
            ->icon('check-circle')
            ->childOf('sites', 'site_name')
            ->description(__('A goal follows one of the events the site\'s pages send.'))
            ->filters([self::rangeFilter()])
            ->list(fn (ApiClient $api, array $scope) => array_values(array_filter(
                self::items($api->get(self::site((string) $scope['site'], '/goals'), ['range' => self::range($scope)])['data'] ?? null),
                'is_array',
            )))
            ->columns([
                Column::make('label', __('Goal')),
                Column::make('event_name', __('Event'))->mono(),
                Column::make('conversions', __('Times reached')),
                Column::make('visitors', __('Visitors')),
            ])
            ->create(__('New goal'), [
                Field::text('label', __('Goal'))->required()->placeholder(__('Order placed'))->rules(['max:255']),
                Field::text('event_name', __('Event'))->required()->placeholder('order')->rules(['max:128'])->help(__('The name the page sends it with.')),
            ], fn (ApiClient $api, array $row, array $data, array $scope) => tap(__('Goal added.'), fn () => $api->post(self::site((string) $scope['site'], '/goals'), ['label' => $data['label'], 'event_name' => $data['event_name']])))
            ->actions([
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the goal? The events recorded under its name go with it.'))
                    ->run(fn (ApiClient $api, array $row, array $data, array $scope) => tap(__('Goal deleted.'), fn () => $api->delete(self::site((string) $scope['site'], '/goals/'.$row['id'])))),
            ]);
    }
}
