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
 * Newsletter, self-hosted email campaigns, through its API (v1): campaigns
 * and their messages with the report of each and the sending to pause,
 * subscribers with their tags, segments, automations, the last 30 days.
 * Messages are written and sent in Newsletter. https://newsletter.web.ap.it
 */
final class Newsletter extends Connector
{
    private const SUBSCRIBER = ['pending' => 'yellow', 'confirmed' => 'green', 'unsubscribed' => 'zinc', 'bounced' => 'red'];

    private const MESSAGE = ['draft' => 'zinc', 'ready' => 'yellow', 'sending' => 'blue', 'paused' => 'yellow', 'sent' => 'green'];

    public function key(): string
    {
        return 'newsletter';
    }

    public function label(): string
    {
        return 'Newsletter';
    }

    public function description(): string
    {
        return __('Your own email campaigns (newsletter.web.ap.it): messages with their reports, a sending to pause, subscribers and tags, segments, automations.');
    }

    public function icon(): string
    {
        return 'mail';
    }

    public function category(): string
    {
        return 'email';
    }

    public function docs(): string
    {
        return 'https://newsletter.web.ap.it/docs/rest-api/';
    }

    public function fields(): array
    {
        return [
            Field::text('url', __('Address of Newsletter'))->required()->placeholder('https://newsletter.example.com')->help(__('The one you open in the browser; the API is under /api/v1.')),
            Field::password('token', __('API token'))->required(),
        ];
    }

    public function instructions(): array
    {
        return [
            __('Newsletter → Developers → API tokens → a new token with the API ability: one for MCP only is refused here.'),
            __('The token acts as the person it belongs to: what their role does not allow is refused here too.'),
        ];
    }

    public function client(array $credentials): ApiClient
    {
        $url = self::instanceUrl($credentials['url'] ?? '');

        if ($url === '') {
            throw new ConnectorException(__('The address of Newsletter is missing.'));
        }

        return new ApiClient($url.'/api/v1', ['Authorization' => 'Bearer '.self::string($credentials, 'token')], 60);
    }

    public function verify(object $api): string
    {
        /** @var ApiClient $api */
        $name = (string) data_get($api->get('/user'), 'name', '');

        try {
            $campaigns = $api->get('/campaigns')['data'] ?? null;
        } catch (ConnectorException $e) {
            // A role without campaigns still has the rest; at any other refusal this is not Newsletter.
            if ($e->getCode() !== 403) {
                throw $e;
            }

            $campaigns = [];
        }

        // Another program at that address can answer 200 too.
        if ($name === '' || ! is_array($campaigns)) {
            throw new ConnectorException(__('What answers at this address is not Newsletter with its API: check the address, and that Newsletter is up to date.'));
        }

        return 'ok · '.$name.' · '.trans_choice(':count campaign|:count campaigns', count($campaigns));
    }

    public function sections(): array
    {
        return [
            $this->campaigns(),
            $this->messages(),
            $this->subscribers(),
            $this->tags(),
            $this->segments(),
            $this->automations(),
            $this->overview(),
        ];
    }

    /**
     * @param  array<string, scalar>  $query
     * @return list<array<string, mixed>>
     */
    private static function data(ApiClient $api, string $path, array $query = []): array
    {
        return array_values(array_filter(self::items($api->get($path, $query)['data'] ?? null), 'is_array'));
    }

    /** @param  array<string, mixed>  $scope */
    private static function message(array $scope, mixed $id, string $rest): string
    {
        return '/campaigns/'.rawurlencode((string) $scope['campaign']).'/messages/'.rawurlencode((string) $id).$rest;
    }

    /** @return array<string, string> */
    private static function tagOptions(ApiClient $api): array
    {
        $out = [];

        foreach (self::data($api, '/tags') as $tag) {
            $out[(string) $tag['id']] = (string) ($tag['name'] ?? '');
        }

        return $out;
    }

    /** A rate as Newsletter gives it, already a percentage; none while nothing was sent. */
    private static function rate(mixed $value): string
    {
        return is_numeric($value) ? $value.'%' : '—';
    }

    private function campaigns(): Section
    {
        return Section::make('campaigns', __('Campaigns'))
            ->icon('mail')
            ->list(fn (ApiClient $api) => self::data($api, '/campaigns'))
            ->columns([
                Column::make('name', __('Campaign')),
                Column::make('description', __('Description')),
                Column::make('created_at', __('Created'))->date(),
            ])
            ->create(__('New campaign'), [
                Field::text('name', __('Name'))->required()->rules(['max:255']),
                Field::text('description', __('Description')),
            ], fn (ApiClient $api, array $row, array $data) => tap(__('Campaign created: write its messages in Newsletter.'), fn () => $api->post('/campaigns', array_filter($data))))
            ->actions([
                Action::make('messages', __('Messages'))->icon('list')->opens('messages', fn (array $row) => ['campaign' => (string) $row['id'], 'campaign_name' => (string) ($row['name'] ?? '')]),
            ]);
    }

    private function messages(): Section
    {
        $is = fn (string ...$status) => fn ($row) => in_array($row['status'] ?? '', $status, true);

        return Section::make('messages', __('Messages'))
            ->icon('mail')
            ->childOf('campaigns', 'campaign_name')
            ->list(fn (ApiClient $api, array $scope) => self::data($api, '/campaigns/'.rawurlencode((string) $scope['campaign']).'/messages'))
            ->columns([
                Column::make('subject', __('Subject')),
                Column::make('status', __('Status'))->badge(self::MESSAGE),
                Column::make('is_automated', __('By an automation'))->bool(),
                Column::make('scheduled_at', __('Scheduled'))->using(fn ($row) => ($row['scheduled_at'] ?? null) ? substr(str_replace('T', ' ', (string) $row['scheduled_at']), 0, 16) : ''),
                Column::make('sent_at', __('Sent'))->date(),
            ])
            ->actions([
                Action::make('report', __('Report'))->icon('chart-bar')->when(fn ($row) => $is('sending', 'paused', 'sent')($row) || ($row['is_automated'] ?? false))
                    ->run(function (ApiClient $api, array $row, array $data, array $scope) {
                        $report = $api->get(self::message($scope, $row['id'], '/report'));
                        $s = self::items($report['summary'] ?? null);

                        return Outcome::show((string) ($row['subject'] ?? ''), implode("\n", [
                            __('Sent: :sent of :all, :failed failed', ['sent' => $s['sent'] ?? 0, 'all' => $s['recipients'] ?? 0, 'failed' => $s['failed'] ?? 0]),
                            __('Delivered: :count', ['count' => $s['delivered'] ?? 0]),
                            __('Opened: :count (:rate)', ['count' => $s['unique_opens'] ?? 0, 'rate' => self::rate($s['open_rate'] ?? null)]),
                            __('Clicked: :count (:rate)', ['count' => $s['unique_clicks'] ?? 0, 'rate' => self::rate($s['click_rate'] ?? null)]),
                            __('Bounced: :count (:rate)', ['count' => $s['bounces'] ?? 0, 'rate' => self::rate($s['bounce_rate'] ?? null)]),
                            __('Unsubscribed: :count (:rate)', ['count' => $s['unsubscribes'] ?? 0, 'rate' => self::rate($s['unsubscribe_rate'] ?? null)]),
                            __('Reported as spam: :count', ['count' => $s['complaints'] ?? 0]),
                            ...array_map(fn ($link) => ($link['unique'] ?? 0).'  '.($link['url'] ?? ''), array_filter(self::items($report['links'] ?? null), 'is_array')),
                        ]));
                    }),
                Action::make('checklist', __('Ready to go?'))->icon('list')->when($is('draft', 'ready'))
                    ->run(function (ApiClient $api, array $row, array $data, array $scope) {
                        $answer = $api->get(self::message($scope, $row['id'], '/checklist'));

                        return Outcome::show((string) ($row['subject'] ?? ''), implode("\n", [
                            ($answer['blocked'] ?? false) ? __('Newsletter does not send it as it is.') : __('Nothing stops it from being sent.'),
                            '',
                            ...array_map(
                                fn ($item) => '['.($item['level'] ?? '').'] '.($item['title'] ?? '').(($item['detail'] ?? '') ? ' '.$item['detail'] : ''),
                                array_filter(self::items($answer['items'] ?? null), 'is_array'),
                            ),
                        ]));
                    }),
                Action::make('pause', __('Pause the sending'))->icon('pause')->when($is('sending'))
                    ->run(fn (ApiClient $api, array $row, array $data, array $scope) => trans_choice(
                        'Paused: :count email still to go.|Paused: :count emails still to go.',
                        (int) ($api->post(self::message($scope, $row['id'], '/pause'))['pending'] ?? 0),
                    )),
                Action::make('resume', __('Go on sending'))->icon('play')->when($is('paused'))->confirm(__('Go on sending? The emails still to go leave now.'))
                    ->run(fn (ApiClient $api, array $row, array $data, array $scope) => tap(__('It is being sent again.'), fn () => $api->post(self::message($scope, $row['id'], '/resume')))),
            ]);
    }

    private function subscribers(): Section
    {
        return Section::make('subscribers', __('Subscribers'))
            ->icon('user')
            // The API has no pages: without a filter it would answer with everybody at once.
            ->description(__('Type part of an address or a name, or choose a tag or a status. Newsletter answers with every match at once, so nothing is listed before.'))
            ->filters([
                Field::text('q', __('Address or name')),
                Field::select('status', __('Status'), ['pending' => __('Waiting to confirm'), 'confirmed' => __('Confirmed'), 'unsubscribed' => __('Unsubscribed'), 'bounced' => __('Bounced')]),
                Field::select('tag_id', __('Tag'), fn (ApiClient $api) => self::tagOptions($api)),
            ])
            ->list(function (ApiClient $api, array $scope) {
                $query = array_filter(array_map(fn (string $k) => trim((string) ($scope[$k] ?? '')), ['q' => 'q', 'status' => 'status', 'tag_id' => 'tag_id']), fn (string $v) => $v !== '');

                return $query === [] ? [] : self::data($api, '/subscribers', $query);
            })
            ->columns([
                Column::make('email', __('Address'))->mono(),
                Column::make('name', __('Name')),
                Column::make('status', __('Status'))->badge(self::SUBSCRIBER),
                Column::make('tags', __('Tags'))->using(fn ($row) => implode(', ', array_column(array_filter(self::items($row['tags'] ?? null), 'is_array'), 'name'))),
                Column::make('confirmed_at', __('Confirmed'))->date(),
            ])
            ->toolbar([
                Action::make('blocked', __('Is it blocked?'))->icon('eye')
                    ->fields([Field::text('email', __('Address'))->required()->rules(['email'])])
                    ->run(fn (ApiClient $api, array $row, array $data) => ($api->get('/suppression', ['email' => $data['email']])['suppressed'] ?? false)
                        ? __(':email is on the suppression list: Newsletter does not write to it.', ['email' => $data['email']])
                        : __(':email is not on the suppression list.', ['email' => $data['email']])),
            ])
            ->create(__('New subscriber'), [
                Field::text('email', __('Address'))->required()->rules(['email', 'max:255']),
                Field::text('name', __('Name'))->rules(['max:255']),
                Field::select('status', __('Status'), ['pending' => __('Waiting to confirm'), 'confirmed' => __('Confirmed')])->required()->default('pending')
                    ->help(__('Confirmed only with the consent of the person: Newsletter records it. No email goes out to ask for it.')),
                Field::multiselect('tag_ids', __('Tags'), fn (ApiClient $api) => self::tagOptions($api)),
            ], fn (ApiClient $api, array $row, array $data) => tap(__('Subscriber added.'), fn () => $api->post('/subscribers', array_filter($data))))
            ->actions([
                Action::make('tags', __('Tags'))->icon('pencil')
                    ->fields([
                        Field::multiselect('tag_ids', __('Tags'), fn (ApiClient $api) => self::tagOptions($api))
                            ->default(fn ($row) => array_values(array_column(array_filter(self::items($row['tags'] ?? null), 'is_array'), 'id'))),
                    ])
                    ->run(fn (ApiClient $api, array $row, array $data) => tap(__('Tags saved.'), fn () => $api->patch('/subscribers/'.$row['id'], ['tag_ids' => array_values((array) ($data['tag_ids'] ?? []))]))),
                Action::make('block', __('Unsubscribe and block'))->icon('stop')->when(fn ($row) => ($row['status'] ?? '') !== 'unsubscribed')
                    ->danger(__('Unsubscribe the person and block the address? Newsletter no longer writes to it, and it cannot be added again from here.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Unsubscribed, and on the suppression list.'), fn () => $api->post('/suppression', ['email' => $row['email'], 'reason' => 'manual']))),
                Action::make('erase', __('Erase their data'))->icon('eye-off')
                    ->danger(__('Erase everything about this person? The numbers of past messages stay, tied to nobody, and the address goes on the suppression list.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Erased.'), fn () => $api->post('/subscribers/'.$row['id'].'/erase', ['email' => $row['email']]))),
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the subscriber? The address is not blocked: it can be added again.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Subscriber deleted.'), fn () => $api->delete('/subscribers/'.$row['id']))),
            ]);
    }

    private function tags(): Section
    {
        return Section::make('tags', __('Tags'))
            ->icon('list-bullet')
            ->list(fn (ApiClient $api) => self::data($api, '/tags'))
            ->columns([
                Column::make('name', __('Tag')),
                Column::make('subscribers_count', __('Subscribers')),
                Column::make('messages_count', __('Messages')),
                Column::make('is_public', __('Public'))->bool(),
                Column::make('is_testing', __('For tests'))->bool(),
            ])
            ->create(__('New tag'), [
                Field::text('name', __('Name'))->required()->rules(['max:255']),
                Field::checkbox('is_public', __('People may choose it themselves')),
                Field::checkbox('is_testing', __('For tests'))->help(__('Messages sent only to test tags are left out of the reports.')),
            ], fn (ApiClient $api, array $row, array $data) => tap(__('Tag created.'), fn () => $api->post('/tags', ['name' => $data['name'], 'is_public' => (bool) ($data['is_public'] ?? false), 'is_testing' => (bool) ($data['is_testing'] ?? false)])))
            ->actions([
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the tag? The subscribers that have it stay, without it.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Tag deleted.'), fn () => $api->delete('/tags/'.$row['id']))),
            ]);
    }

    private function segments(): Section
    {
        return Section::make('segments', __('Segments'))
            ->icon('adjustments-horizontal')
            ->description(__('Subscribers picked by rules, which are written in Newsletter.'))
            ->list(fn (ApiClient $api) => self::data($api, '/segments'))
            ->columns([
                Column::make('name', __('Segment')),
                Column::make('description', __('Description')),
                Column::make('subscribers_count', __('Subscribers')),
                Column::make('updated_at', __('Changed'))->date(),
            ]);
    }

    private function automations(): Section
    {
        return Section::make('automations', __('Automations'))
            ->icon('bolt')
            ->list(fn (ApiClient $api) => self::data($api, '/automations'))
            ->columns([
                Column::make('name', __('Automation')),
                Column::make('status', __('Status'))->badge(['active' => 'green', 'paused' => 'yellow', '*' => 'zinc']),
                Column::make('trigger', __('Starts when'))->using(fn ($row) => match ($row['trigger'] ?? '') {
                    'subscribed' => __('somebody subscribes'),
                    'tag_added' => __('a tag is added'),
                    'event' => __('the event :event arrives', ['event' => $row['trigger_event'] ?? '']),
                    'inactive' => __('somebody stops reading'),
                    default => (string) ($row['trigger'] ?? ''),
                }),
                Column::make('people.inside', __('People in it')),
                Column::make('people.finished', __('Finished')),
                Column::make('activated_at', __('Activated'))->date(),
            ])
            ->actions([
                Action::make('activate', __('Activate'))->icon('play')->when(fn ($row) => ($row['status'] ?? '') !== 'active')->confirm(__('Activate it? From now on it writes to people by itself.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Automation activated.'), fn () => $api->post('/automations/'.$row['id'].'/activate'))),
                Action::make('pause', __('Pause'))->icon('pause')->when(fn ($row) => ($row['status'] ?? '') === 'active')
                    ->run(fn (ApiClient $api, array $row) => tap(__('Automation paused.'), fn () => $api->post('/automations/'.$row['id'].'/pause'))),
            ]);
    }

    private function overview(): Section
    {
        return Section::info('overview', __('Last 30 days'), function (ApiClient $api) {
            $report = $api->get('/reports/overview', ['days' => 30]);
            $kpi = fn (string $key) => data_get($report, 'kpis.'.$key.'.value');
            $cohorts = self::items($report['cohorts'] ?? null);

            return [
                __('Sent') => [__('Messages') => $kpi('messages_sent'), __('Emails') => $kpi('emails_sent')],
                __('How people answered') => [
                    __('Opened') => self::rate($kpi('open_rate')),
                    __('Clicked') => self::rate($kpi('click_rate')),
                    __('Bounced') => self::rate($kpi('bounce_rate')),
                    __('Unsubscribed') => self::rate($kpi('unsubscribe_rate')),
                ],
                __('Subscribers') => [
                    __('New') => $kpi('new_subscribers'),
                    __('Gone') => $kpi('unsubscribes'),
                    __('Active') => $cohorts['active'] ?? null,
                    __('Inactive') => $cohorts['inactive'] ?? null,
                ],
            ];
        })->icon('chart-bar');
    }
}
