<?php

namespace Cipi\Connectors\Connectors;

use Cipi\Connectors\Action;
use Cipi\Connectors\ApiClient;
use Cipi\Connectors\Column;
use Cipi\Connectors\Connector;
use Cipi\Connectors\DnsPublisher;
use Cipi\Connectors\Field;
use Cipi\Connectors\Outcome;
use Cipi\Connectors\S3\S3Sections;
use Cipi\Connectors\Section;

/**
 * Brevo, once Sendinblue, with an API key: sending domains with their DKIM,
 * Brevo code and DMARC records published on Cloudflare, and the .env of a
 * Laravel app; senders; the log of the last days; the addresses it no longer
 * sends to. Its API makes no key: the SMTP key of an app is made at Brevo.
 * https://developers.brevo.com/reference
 */
final class Brevo extends Connector
{
    /** The events of the log, by the name the API filters with. */
    private const EVENTS = ['delivered', 'bounces', 'hardBounces', 'softBounces', 'deferred', 'blocked', 'invalid', 'spam', 'error', 'opened', 'clicks', 'unsubscribed', 'requests'];

    public function key(): string
    {
        return 'brevo';
    }

    public function label(): string
    {
        return 'Brevo';
    }

    public function description(): string
    {
        return __('Domains with their DKIM and Brevo code published on Cloudflare and the SMTP .env of each app; senders, the log of the last days and the blocked addresses.');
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
        return 'https://developers.brevo.com/docs/getting-started';
    }

    public function fields(): array
    {
        return [
            Field::password('api_key', __('API key'))->required()->placeholder('xkeysib-…')
                ->help(__('An API key, not an SMTP key (xsmtpsib-…), which only sends.')),
        ];
    }

    public function instructions(): array
    {
        return [
            __('app.brevo.com → your name → SMTP & API → API keys → Generate a new API key. It is shown once.'),
            __('If the account accepts only authorised IP addresses (Security → Authorised IPs), add the address of the panel\'s server.'),
        ];
    }

    public function client(array $credentials): ApiClient
    {
        return new ApiClient('https://api.brevo.com/v3', ['api-key' => self::string($credentials, 'api_key')]);
    }

    public function verify(object $api): string
    {
        /** @var ApiClient $api */
        $account = $api->get('/account');
        $plans = array_filter((array) ($account['plan'] ?? []), fn ($p) => is_array($p) && ($p['type'] ?? 'sms') !== 'sms');

        return implode(' · ', array_filter(['ok', (string) ($account['companyName'] ?? $account['email'] ?? ''), (string) (reset($plans)['type'] ?? '')], fn ($part) => $part !== ''));
    }

    public function sections(): array
    {
        return [
            $this->domains(),
            $this->senders(),
            $this->log(),
            $this->blocked(),
        ];
    }

    /**
     * What a domain asks of its DNS, with full names (Brevo gives them relative):
     * its code, the DKIM (one TXT, or two CNAMEs) and a DMARC policy.
     *
     * @param  array<string, mixed>  $answer  GET or POST /senders/domains
     * @return list<array<string, string>>
     */
    public static function records(string $domain, array $answer): array
    {
        $records = [];

        foreach ((array) ($answer['dns_records'] ?? []) as $r) {
            if (is_array($r) && ($r['type'] ?? '') !== '' && ($r['value'] ?? '') !== '') {
                $records[] = ['type' => strtoupper((string) $r['type']), 'name' => DnsPublisher::fqdn((string) ($r['host_name'] ?? ''), $domain), 'content' => (string) $r['value']];
            }
        }

        return $records;
    }

    private function domains(): Section
    {
        $path = fn (array $row) => '/senders/domains/'.rawurlencode((string) $row['domain_name']);
        $records = fn (ApiClient $api, array $row) => [(string) $row['domain_name'], self::records((string) $row['domain_name'], $api->get($path($row)))];

        return Section::make('domains', __('Domains'))
            ->icon('globe')
            ->id('domain_name')
            ->list(fn (ApiClient $api) => array_values(array_filter((array) ($api->get('/senders/domains')['domains'] ?? []), 'is_array')))
            ->columns([
                Column::make('domain_name', __('Domain'))->mono(),
                Column::make('authenticated', __('Authenticated'))->bool(),
                Column::make('verified', __('Verified'))->bool(),
                Column::make('provider', __('DNS at')),
                Column::make('creator.creationDate', __('Added'))->date(),
            ])
            ->create(__('New domain'), [
                Field::text('name', __('Domain'))->required()->placeholder('example.com'),
            ], function (ApiClient $api, array $row, array $data) {
                $name = strtolower(trim((string) $data['name']));
                $domain = $api->post('/senders/domains', ['name' => $name]);

                return Outcome::show(__('DNS for :domain', ['domain' => $name]), DnsPublisher::text(self::records($name, $domain)), __('Domain added: publish its records, then authenticate it.'));
            })
            ->toolbar([
                Action::make('stats', __('Last 30 days'))->icon('chart-bar')
                    ->run(function (ApiClient $api) {
                        $stats = $api->get('/smtp/statistics/aggregatedReport', ['days' => 30]);

                        return Outcome::show(__('Transactional email, last 30 days'), array_intersect_key($stats, array_flip(['requests', 'delivered', 'hardBounces', 'softBounces', 'blocked', 'invalid', 'spamReports', 'opens', 'uniqueOpens', 'clicks', 'uniqueClicks', 'unsubscribed'])));
                    }),
            ])
            ->actions([
                Action::make('dns', __('DNS records'))->icon('globe')
                    ->run(function (ApiClient $api, array $row) use ($records) {
                        [$domain, $list] = $records($api, $row);

                        return Outcome::show(__('DNS for :domain', ['domain' => $domain]), DnsPublisher::text($list));
                    }),
                DnsPublisher::action(fn (ApiClient $api, array $row) => $records($api, $row)),
                Action::make('authenticate', __('Authenticate'))->icon('check-circle')->when(fn ($row) => ! ($row['authenticated'] ?? false))
                    // No body: Brevo takes none here.
                    ->run(fn (ApiClient $api, array $row) => (string) ($api->send('PUT', $path($row).'/authenticate')['message'] ?? __(':domain is authenticated.', ['domain' => $row['domain_name']]))),
                Action::make('env', __('.env of an app'))->icon('code')
                    ->run(function (ApiClient $api, array $row) {
                        $relay = (array) ($api->get('/account')['relay'] ?? []);
                        $note = __('MAIL_PASSWORD is an SMTP key, one for each app: app.brevo.com → SMTP & API → SMTP → Generate a new SMTP key. Brevo has no API to make one.');

                        if (! ($relay['enabled'] ?? false)) {
                            $note .= "\n# ".__('Transactional email is not active on this account yet: ask Brevo to turn it on.');
                        }

                        return Outcome::show(__('.env for :domain', ['domain' => $row['domain_name']]), S3Sections::env([
                            'MAIL_MAILER' => 'smtp',
                            'MAIL_HOST' => (string) (data_get($relay, 'data.relay') ?: 'smtp-relay.brevo.com'),
                            'MAIL_PORT' => (string) (data_get($relay, 'data.port') ?: 587),
                            'MAIL_USERNAME' => (string) data_get($relay, 'data.userName', ''),
                            'MAIL_PASSWORD' => '',
                            'MAIL_FROM_ADDRESS' => 'hello@'.$row['domain_name'],
                        ])."\n\n# ".$note);
                    }),
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the domain? Mail from it is no longer signed with its DKIM.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Domain deleted.'), fn () => $api->delete($path($row)))),
            ]);
    }

    private function senders(): Section
    {
        return Section::make('senders', __('Senders'))
            ->icon('user')
            ->list(fn (ApiClient $api) => array_values(array_filter((array) ($api->get('/senders')['senders'] ?? []), 'is_array')))
            ->columns([
                Column::make('email', __('Address'))->mono(),
                Column::make('name', __('Name')),
                Column::make('active', __('Active'))->bool(),
            ])
            ->create(__('New sender'), [
                Field::text('email', __('Address'))->required()->rules(['email']),
                Field::text('name', __('Name'))->required(),
            ], fn (ApiClient $api, array $row, array $data) => tap(__('Sender added. If it is not active, Brevo mailed a code to the address: enter it with Confirm.'), fn () => $api->post('/senders', ['name' => $data['name'], 'email' => strtolower(trim((string) $data['email']))])))
            ->actions([
                Action::make('confirm', __('Confirm'))->icon('check-circle')->when(fn ($row) => ! ($row['active'] ?? false))
                    ->fields([Field::text('otp', __('Code'))->required()->placeholder('123456')->rules(['digits:6'])->help(__('The six digits Brevo mailed to the address.'))])
                    ->run(fn (ApiClient $api, array $row, array $data) => tap(__(':address can send.', ['address' => $row['email']]), fn () => $api->put('/senders/'.$row['id'].'/validate', ['otp' => (int) $data['otp']]))),
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the sender? Mail from this address is refused, unless its domain is authenticated.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Sender deleted.'), fn () => $api->delete('/senders/'.$row['id']))),
            ]);
    }

    private function log(): Section
    {
        return Section::make('log', __('Log'))
            ->icon('list')
            ->description(__('The last 500 events of seven days.'))
            ->id(fn (array $row) => md5(($row['messageId'] ?? '').($row['event'] ?? '').($row['date'] ?? '').($row['email'] ?? '')))
            ->filters([Field::select('event', __('Event'), ['' => __('Every event'), ...array_combine(self::EVENTS, self::EVENTS)])->default('')])
            ->list(fn (ApiClient $api, array $scope) => array_values(array_filter((array) ($api->get('/smtp/statistics/events', array_filter([
                'days' => 7,
                'limit' => 500,
                'sort' => 'desc',
                'event' => in_array($scope['event'] ?? '', self::EVENTS, true) ? $scope['event'] : null,
            ]))['events'] ?? []), 'is_array')))
            ->columns([
                Column::make('email', __('To'))->mono(),
                Column::make('event', __('Event'))->badge(['delivered' => 'green', 'opened' => 'green', 'clicks' => 'green', 'requests' => 'zinc', 'deferred' => 'yellow', 'softBounces' => 'yellow', 'unsubscribed' => 'yellow', 'hardBounces' => 'red', 'bounces' => 'red', 'blocked' => 'red', 'invalid' => 'red', 'spam' => 'red', 'error' => 'red', '*' => 'zinc']),
                Column::make('date', __('When'))->date(),
                Column::make('subject', __('Subject')),
                Column::make('from', __('From'))->mono(),
            ])
            ->actions([
                Action::make('details', __('Details'))->icon('info')
                    ->run(fn (ApiClient $api, array $row) => Outcome::show((string) ($row['email'] ?? ''), array_filter(array_intersect_key($row, array_flip(['event', 'date', 'reason', 'subject', 'from', 'messageId', 'tag', 'link', 'ip'])), fn ($v) => $v !== null && $v !== ''))),
            ]);
    }

    private function blocked(): Section
    {
        return Section::make('blocked', __('Blocked'))
            ->icon('x-circle')
            ->description(__('Addresses Brevo no longer sends transactional email to.'))
            ->id('email')
            ->list(fn (ApiClient $api) => $api->all(
                '/smtp/blockedContacts',
                ['limit' => 100, 'offset' => 0],
                fn (array $answer) => array_values(array_filter((array) ($answer['contacts'] ?? []), 'is_array')),
                fn (array $answer, int $page) => $page * 100 < (int) ($answer['count'] ?? 0) ? ['limit' => 100, 'offset' => $page * 100] : null,
            ))
            ->columns([
                Column::make('email', __('Address'))->mono(),
                Column::make('reason.code', __('Why'))->badge(['hardBounce' => 'red', 'contactFlaggedAsSpam' => 'red', 'adminBlocked' => 'yellow', '*' => 'zinc']),
                Column::make('senderEmail', __('From'))->mono(),
                Column::make('blockedAt', __('Since'))->date(),
            ])
            ->actions([
                Action::make('unblock', __('Send to it again'))->icon('arrow-uturn-left')->confirm(__('Remove the address from the list? Brevo sends to it again, even if the person unsubscribed.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__(':address can receive again.', ['address' => $row['email']]), fn () => $api->delete('/smtp/blockedContacts/'.rawurlencode((string) $row['email'])))),
            ]);
    }
}
