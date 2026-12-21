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
use Cipi\Connectors\ServerTargets;
use Cipi\Connectors\WebdockClient;

/**
 * Webdock (Denmark), with an API key: servers — a new one can install Cipi
 * as it starts, through a script of the account — their shell users and
 * snapshots, SSH keys, the account's scripts and its events.
 * https://docs.webdock.io/en/api-reference
 *
 * Webdock goes on with a new server, a snapshot, a restore after its answer:
 * the panel follows the event of its X-Callback-ID (poll()).
 */
final class Webdock extends Connector
{
    /** Ubuntu 24.04 with no web server: the image Cipi installs on. */
    public const CIPI_IMAGE = 'webdock-ubuntu-noble-cloud';

    /** What the script that installs Cipi is called in the account, with the key's name after. */
    public const SCRIPT = 'Cipi install';

    private const STATUS = ['running' => 'green', 'stopped' => 'zinc', 'error' => 'red', 'suspended' => 'red', '*' => 'yellow'];

    public function key(): string
    {
        return 'webdock';
    }

    public function label(): string
    {
        return 'Webdock';
    }

    public function description(): string
    {
        return __('Servers — a new one can install Cipi as it starts — their shell users and snapshots, SSH keys, scripts and events.');
    }

    public function icon(): string
    {
        return 'server';
    }

    public function docs(): string
    {
        return 'https://docs.webdock.io/en/articles/1115865-api-quick-start-guide';
    }

    public function fields(): array
    {
        return [
            Field::password('token', __('API key'))->required(),
        ];
    }

    public function instructions(): array
    {
        return [
            __('webdock.io → Account → the "API & Integrations" card: create an API key from its menu, with a label. Webdock shows it once.'),
            __('Permissions: servers, snapshots, scripts, shell users, public keys and events, read and write, for every tab here; read only, for a page to look at.'),
            __('For Cipi, a server of the image "Ubuntu Noble" (webdock-ubuntu-noble-cloud): Ubuntu 24.04 with no web server. A Perfect Server Stack (LAMP, LEMP) already has one, and Cipi installs its own.'),
        ];
    }

    public function client(array $credentials): WebdockClient
    {
        return new WebdockClient('https://api.webdock.io/v1', [
            'Authorization' => 'Bearer '.self::string($credentials, 'token'),
            'X-Application' => 'cipi-gui',
        ]);
    }

    public function verify(object $api): string
    {
        /** @var ApiClient $api */
        $answer = $api->get('/account/accountInformation');
        // An array of one, or the account itself: both have been seen.
        $account = array_is_list($answer) ? (array) ($answer[0] ?? []) : $answer;
        $who = trim((string) ($account['companyName'] ?? '')) ?: trim((string) ($account['userName'] ?? ''));

        return 'ok · '.implode(' · ', array_filter([
            $who,
            (string) ($account['userEmail'] ?? ''),
            isset($account['accountBalance']) ? __('balance :b', ['b' => trim($account['accountBalance'].' '.($account['accountBalanceCurrency'] ?? ''))]) : '',
        ]));
    }

    public function sections(): array
    {
        return [
            $this->servers(),
            $this->shellUsers(),
            $this->snapshots(),
            $this->keys(),
            $this->scripts(),
            $this->events(),
        ];
    }

    /** Where Webdock's work for a callback stands: still going, done, or its error. */
    public function poll(object $api, string $token): Outcome
    {
        /** @var ApiClient $api */
        $event = self::event($api, $token);
        $status = (string) ($event['status'] ?? '');
        $message = trim((string) ($event['message'] ?? ''));

        return match ($status) {
            'finished' => Outcome::done($message !== '' ? __('Webdock: :message', ['message' => $message]) : __('Webdock has finished.')),
            'error' => throw new ConnectorException(__('Webdock could not finish it: :message', ['message' => $message !== '' ? $message : __('no details')])),
            default => Outcome::pending(self::working($event), $token, $message !== '' ? $message : null),
        };
    }

    /**
     * The event of a callback. Its id comes back from the page: a callback id
     * is letters, digits and dashes, nothing else is sent on.
     *
     * @return array<string, mixed>
     */
    private static function event(ApiClient $api, string $token): array
    {
        if (! preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $token)) {
            throw new ConnectorException(__('That is not a Webdock callback.'));
        }

        $answer = $api->get('/events', ['callbackId' => $token]);

        return (array) (array_is_list($answer) ? ($answer[0] ?? []) : $answer);
    }

    /** @param  array<string, mixed>  $event */
    private static function working(array $event): string
    {
        $action = trim((string) ($event['action'] ?? ''));
        $server = trim((string) ($event['serverSlug'] ?? ''));

        return $action !== ''
            ? __('Webdock is working on it: :action:server', ['action' => $action, 'server' => $server !== '' ? ' · '.$server : ''])
            : __('Webdock is working on it');
    }

    /**
     * What an action that Webdock goes on with returns: the callback to follow
     * when the answer had one, else the message.
     */
    private static function followed(ApiClient $api, string $title, string $message, mixed $data = null): Outcome
    {
        $callback = $api instanceof WebdockClient ? $api->callback : null;

        return $callback !== null ? Outcome::pending($title, $callback, $data) : ($data !== null ? Outcome::show($title, $data, $message) : Outcome::done($message));
    }

    /** @return list<array<string, mixed>> */
    private static function rows(mixed $answer): array
    {
        return array_values(array_filter(is_array($answer) && array_is_list($answer) ? $answer : [], 'is_array'));
    }

    /** @return array<string, string> slug => a line to choose it by */
    private static function profiles(ApiClient $api): array
    {
        $out = [];
        foreach (self::rows($api->get('/profiles')) as $p) {
            $price = data_get($p, 'price.displayPrice') ?: (isset($p['price']['amount']) ? number_format(((int) $p['price']['amount']) / 100, 2).' '.($p['price']['currency'] ?? '') : '');
            $out[(string) ($p['slug'] ?? '')] = implode(' · ', array_filter([
                (string) ($p['name'] ?? $p['slug'] ?? ''),
                data_get($p, 'cpu.threads') !== null ? __(':n vCPU', ['n' => data_get($p, 'cpu.threads')]) : '',
                isset($p['ram']) ? round(((int) $p['ram']) / 1024, 1).' GB' : '',
                isset($p['disk']) ? __(':n GB disk', ['n' => round(((int) $p['disk']) / 1024)]) : '',
                $price !== '' ? __(':price/mo', ['price' => trim((string) $price)]) : '',
            ]));
        }

        return $out;
    }

    /** @return array<string, string> */
    private static function images(ApiClient $api): array
    {
        $out = [];
        foreach (self::rows($api->get('/images')) as $i) {
            $stack = trim(implode(' ', array_filter([(string) ($i['webServer'] ?? ''), ($i['phpVersion'] ?? null) ? 'PHP '.$i['phpVersion'] : ''])));
            $out[(string) ($i['slug'] ?? '')] = (string) ($i['name'] ?? $i['slug'] ?? '').($stack !== '' ? ' · '.$stack : '');
        }

        return $out;
    }

    /** @return array<string, string> id => name */
    private static function publicKeys(ApiClient $api): array
    {
        $out = [];
        foreach (self::rows($api->get('/account/publicKeys')) as $k) {
            $out[(string) ($k['id'] ?? '')] = (string) ($k['name'] ?? $k['id'] ?? '');
        }

        return $out;
    }

    /**
     * A public key as Cipi's installer takes it: one OpenSSH line, nothing a
     * shell would read as more than text.
     */
    public static function publicKey(string $key): string
    {
        $key = trim($key);

        if (! preg_match('#^(ssh-(ed25519|rsa|dss)|ecdsa-sha2-nistp(256|384|521)|sk-(ssh-ed25519|ecdsa-sha2-nistp256)@openssh\.com) [A-Za-z0-9+/]+={0,3}( [A-Za-z0-9@._+:,-]*)?$#', $key)) {
            throw new ConnectorException(__('That is not one OpenSSH public key line (ssh-ed25519 AAAA… comment).'));
        }

        return $key;
    }

    /**
     * The account script that installs Cipi on a new server with this key:
     * Ubuntu brought up to date first, as the docs ask, then the installer,
     * unattended. Webdock runs it as root once the server is up.
     */
    public static function installScript(string $key): string
    {
        $key = self::publicKey($key);

        return <<<SH
            #!/bin/bash
            # Cipi (https://cipi.sh) on a new Webdock server: Ubuntu brought up to date, then the installer,
            # unattended, with this key for the cipi user. Its log: /var/log/cipi-install.log.
            # Written by the Cipi panel; Webdock runs it as root once the server is up.
            export DEBIAN_FRONTEND=noninteractive
            {
              apt-get update
              apt-get -y -o Dpkg::Options::=--force-confdef -o Dpkg::Options::=--force-confold full-upgrade
              wget -O - https://cipi.sh/setup.sh | SSH_PUBKEY='{$key}' bash
            } > /var/log/cipi-install.log 2>&1

            SH;
    }

    /** The id of the account's script that installs Cipi with this key: the same one again, or a new one. */
    private static function scriptFor(ApiClient $api, string $keyId): string
    {
        $key = null;
        foreach (self::rows($api->get('/account/publicKeys')) as $k) {
            if ((string) ($k['id'] ?? '') === $keyId) {
                $key = $k;
            }
        }

        if ($key === null) {
            throw new ConnectorException(__('That key is not in the Webdock account any more.'));
        }

        $content = self::installScript((string) ($key['key'] ?? ''));
        $name = mb_substr(self::SCRIPT.' · '.($key['name'] ?? $keyId), 0, 100);

        foreach (self::rows($api->get('/account/scripts')) as $script) {
            if (($script['content'] ?? null) === $content && isset($script['id'])) {
                return (string) $script['id'];
            }
        }

        $made = $api->post('/account/scripts', ['name' => $name, 'filename' => 'cipi-install.sh', 'content' => $content]);

        return (string) ($made['id'] ?? throw new ConnectorException(__('Webdock did not say which script it made.')));
    }

    private function servers(): Section
    {
        return Section::make('servers', __('Servers'))
            ->icon('server')
            ->description(__('Cipi needs a KVM server: on a legacy LXD one of Webdock (kind: container), its installer stops.'))
            ->id('slug')
            ->list(fn (ApiClient $api) => self::rows($api->get('/servers', ['status' => 'all'])))
            ->columns([
                Column::make('name', __('Name')),
                Column::make('status', __('Status'))->badge(self::STATUS),
                Column::make('ipv4', __('IPv4'))->mono()->using(fn ($row) => ServerTargets::label($row['ipv4'] ?? null)),
                // Cipi tunes swap and the kernel: a legacy LXD server of Webdock is a container, and the installer stops there.
                // Fourth, so a narrow page still shows it under the name.
                Column::make('virtualization', __('Kind'))->badge(['kvm' => 'green', 'container' => 'yellow', '*' => 'zinc']),
                Column::make('profile', __('Profile'))->using(fn ($row) => (string) (data_get($row, 'profileData.name') ?? $row['profile'] ?? '')),
                Column::make('location', __('Location')),
                Column::make('image', __('Image'))->using(fn ($row) => (string) (data_get($row, 'imageData.name') ?? $row['image'] ?? '')),
                Column::make('date', __('Created'))->date(),
            ])
            ->create(__('New server'), [
                Field::text('name', __('Name'))->required()->placeholder('web-1')->rules(['max:64']),
                Field::select('locationId', __('Location'), fn (ApiClient $api) => collect(self::rows($api->get('/locations')))
                    ->mapWithKeys(fn ($l) => [(string) ($l['id'] ?? '') => trim(($l['name'] ?? $l['id'] ?? '').' · '.trim(($l['city'] ?? '').', '.($l['country'] ?? ''), ', '), ' ·')])->all())->required(),
                Field::select('profileSlug', __('Profile'), fn (ApiClient $api) => self::profiles($api))->required()
                    ->help(__('Not every profile is offered in every location: Webdock says so if it is not.')),
                Field::select('imageSlug', __('Image'), fn (ApiClient $api) => self::images($api))->required()->default(self::CIPI_IMAGE)
                    ->help(__('Ubuntu Noble for Cipi: no web server. A Perfect Server Stack already has one.')),
                Field::checkbox('cipi', __('Install Cipi as it starts'))->default(true),
                Field::select('key', __('Key of the cipi user'), fn (ApiClient $api) => self::publicKeys($api))
                    ->help(__('Needed to install Cipi: a public key of the Webdock account (SSH keys tab), the one you will log in with as cipi.')),
            ], function (ApiClient $api, array $row, array $data) {
                $script = null;
                if ($data['cipi']) {
                    $image = collect(self::rows($api->get('/images')))->firstWhere('slug', $data['imageSlug']);
                    $named = strtolower(($image['slug'] ?? '').' '.($image['name'] ?? ''));
                    if ($image === null || ($image['webServer'] ?? null) !== null || ! preg_match('/noble|resolute|24\.04|26\.04/', $named)) {
                        throw new ConnectorException(__('Cipi installs on a clean Ubuntu 24.04 or 26.04: choose Ubuntu Noble, not an image with a web server.'));
                    }
                    if (($data['key'] ?? null) === null || $data['key'] === '') {
                        throw new ConnectorException(__('Choose the key of the cipi user: Cipi\'s installer needs one to install unattended.'));
                    }
                    $script = self::scriptFor($api, (string) $data['key']);
                }

                $server = $api->post('/servers', array_filter([
                    'name' => $data['name'],
                    'locationId' => $data['locationId'],
                    'profileSlug' => $data['profileSlug'],
                    'imageSlug' => $data['imageSlug'],
                    'userScriptId' => $script !== null ? (ctype_digit($script) ? (int) $script : $script) : null,
                ], fn ($v) => $v !== null));

                $ip = (string) ($server['ipv4'] ?? '');
                $next = $script !== null
                    ? __("Webdock is creating :name. Once it is up, it runs the script that installs Cipi (about ten minutes; its log: /var/log/cipi-install.log).\n\nThen log in with that key: ssh cipi@:ip\nand add it to the panel: Servers → Add server, with the API (sudo cipi api <domain>) and a token.", ['name' => $data['name'], 'ip' => $ip !== '' ? $ip : __('<its address>')])
                    : null;

                return self::followed($api, __('Webdock is creating :name', ['name' => $data['name']]), __('Server :name is being created.', ['name' => $data['name']]), $next);
            })
            ->actions([
                Action::make('start', __('Start'))->icon('play')->when(fn ($row) => ($row['status'] ?? '') === 'stopped')
                    ->run(function (ApiClient $api, array $row) {
                        $api->post('/servers/'.rawurlencode((string) $row['slug']).'/actions/start');

                        return self::followed($api, __('Starting :name', ['name' => $row['name'] ?? '']), __('Starting.'));
                    }),
                Action::make('reboot', __('Reboot'))->icon('arrow-path')->confirm(__('Reboot the server?'))->when(fn ($row) => ($row['status'] ?? '') === 'running')
                    ->run(function (ApiClient $api, array $row) {
                        $api->post('/servers/'.rawurlencode((string) $row['slug']).'/actions/reboot');

                        return self::followed($api, __('Rebooting :name', ['name' => $row['name'] ?? '']), __('Rebooting.'));
                    }),
                Action::make('stop', __('Stop'))->icon('stop')->confirm(__('Stop the server? Webdock still bills it while it is stopped.'))->when(fn ($row) => ($row['status'] ?? '') === 'running')
                    ->run(function (ApiClient $api, array $row) {
                        $api->post('/servers/'.rawurlencode((string) $row['slug']).'/actions/stop');

                        return self::followed($api, __('Stopping :name', ['name' => $row['name'] ?? '']), __('Stopping.'));
                    }),
                Action::make('snapshot', __('Take a snapshot'))->icon('camera')
                    ->fields([Field::text('name', __('Name'))->required()->rules(['max:64'])->default(fn ($row) => ($row['slug'] ?? 'server').'-'.date('Ymd-His'))])
                    ->run(function (ApiClient $api, array $row, array $data) {
                        $api->post('/servers/'.rawurlencode((string) $row['slug']).'/actions/snapshot', ['name' => $data['name']]);

                        return self::followed($api, __('Webdock is taking the snapshot :name', ['name' => $data['name']]), __('Snapshot started.'));
                    }),
                Action::make('users', __('Shell users'))->icon('user')->opens('shell-users', fn ($row) => ['server' => (string) $row['slug'], 'server_name' => (string) ($row['name'] ?? $row['slug'])]),
                Action::make('resize', __('Change profile'))->icon('arrows-pointing-out')
                    ->fields([Field::select('profileSlug', __('New profile'), fn (ApiClient $api) => self::profiles($api))->required()->default(fn ($row) => $row['profile'] ?? null)])
                    ->confirm(__('Webdock restarts the server to change its profile, and bills the difference. Go ahead?'))
                    ->run(function (ApiClient $api, array $row, array $data) {
                        $slug = rawurlencode((string) $row['slug']);
                        // What Webdock would say first: a warning (a smaller disk than the data, say) stops here.
                        $dry = $api->post('/servers/'.$slug.'/actions/resize/dryrun', ['profileSlug' => $data['profileSlug']]);
                        $warnings = array_filter(array_map(fn ($w) => trim((string) ($w['message'] ?? '')), self::rows($dry['warnings'] ?? [])));
                        if ($warnings !== []) {
                            throw new ConnectorException(__('Webdock warns: :warnings', ['warnings' => implode(' ', $warnings)]));
                        }
                        $total = data_get($dry, 'chargeSummary.total.total');
                        $charge = is_array($total) && isset($total['amount']) ? number_format(((int) $total['amount']) / 100, 2).' '.($total['currency'] ?? '') : null;
                        $api->post('/servers/'.$slug.'/actions/resize', ['profileSlug' => $data['profileSlug']]);

                        return self::followed($api, __('Webdock is changing the profile of :name', ['name' => $row['name'] ?? '']), __('Changing the profile.'), $charge !== null ? __('Charged now: :charge', ['charge' => $charge]) : null);
                    }),
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the server and everything on it? Webdock stops billing it.'))
                    ->run(function (ApiClient $api, array $row) {
                        $api->delete('/servers/'.rawurlencode((string) $row['slug']));

                        return self::followed($api, __('Webdock is deleting :name', ['name' => $row['name'] ?? '']), __('Server deleted.'));
                    }),
            ]);
    }

    private function shellUsers(): Section
    {
        return Section::make('shell-users', __('Shell users'))
            ->childOf('servers', 'server_name')
            ->description(__('On a server with Cipi at its default SSH level (high), only the cipi user logs in over SSH: a user made here does not.'))
            ->list(fn (ApiClient $api, array $scope) => self::rows($api->get('/servers/'.rawurlencode((string) $scope['server']).'/shellUsers')))
            ->columns([
                Column::make('username', __('User'))->mono(),
                Column::make('group', __('Group')),
                Column::make('shell', __('Shell'))->mono(),
                Column::make('publicKeys', __('Keys'))->using(fn ($row) => (string) count((array) ($row['publicKeys'] ?? []))),
                Column::make('created', __('Created'))->date(),
            ])
            ->create(__('New user'), [
                Field::text('username', __('User'))->required()->rules(['regex:/^[a-z_][a-z0-9_-]{0,31}$/']),
                Field::select('group', __('Group'), ['sudo' => __('sudo (administrator)'), 'users' => 'users'])->required()->default('sudo'),
                Field::text('shell', __('Shell'))->required()->default('/bin/bash'),
                Field::multiselect('publicKeys', __('SSH keys'), fn (ApiClient $api) => self::publicKeys($api)),
                Field::password('password', __('Password'))->help(__('Empty: the panel makes one and shows it once.')),
            ], function (ApiClient $api, array $row, array $data, array $scope) {
                $password = (string) ($data['password'] ?? '');
                $made = $password === '';
                if ($made) {
                    $password = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
                }
                $api->post('/servers/'.rawurlencode((string) $scope['server']).'/shellUsers', [
                    'username' => $data['username'],
                    'password' => $password,
                    'group' => $data['group'],
                    'shell' => $data['shell'],
                    'publicKeys' => array_map('intval', (array) ($data['publicKeys'] ?? [])),
                ]);
                $title = __('Webdock is adding :user', ['user' => $data['username']]);

                return self::followed($api, $title, __('User added.'), $made ? __("The password of :user, shown only now:\n:password", ['user' => $data['username'], 'password' => $password]) : null);
            })
            ->actions([
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete this user and its home folder?'))
                    ->run(function (ApiClient $api, array $row, array $data, array $scope) {
                        $api->delete('/servers/'.rawurlencode((string) $scope['server']).'/shellUsers/'.rawurlencode((string) $row['id']));

                        return self::followed($api, __('Webdock is deleting :user', ['user' => $row['username'] ?? '']), __('User deleted.'));
                    }),
            ]);
    }

    private function snapshots(): Section
    {
        return Section::make('snapshots', __('Snapshots'))
            ->icon('camera')
            ->list(fn (ApiClient $api) => self::rows($api->get('/servers/snapshots')))
            ->columns([
                Column::make('name', __('Name')),
                Column::make('serverSlug', __('Server'))->mono(),
                Column::make('type', __('Kind'))->badge(['user' => 'blue', 'daily' => 'zinc', 'weekly' => 'zinc', 'monthly' => 'zinc', 'archived' => 'yellow']),
                Column::make('completed', __('Status'))->badge(['ready' => 'green', '*' => 'yellow'])->using(fn ($row) => ! empty($row['completed']) ? __('ready') : __('in progress')),
                Column::make('date', __('Taken'))->date(),
            ])
            ->actions([
                Action::make('restore', __('Restore'))->icon('arrow-uturn-left')->danger(__('Bring the server back to this snapshot? What changed on it since is lost.'))
                    ->when(fn ($row) => ! empty($row['completed']) && ($row['serverSlug'] ?? null) !== null)
                    ->run(function (ApiClient $api, array $row) {
                        $api->post('/servers/'.rawurlencode((string) $row['serverSlug']).'/snapshots/restore', ['snapshotId' => (int) $row['id']]);

                        return self::followed($api, __('Webdock is restoring :server', ['server' => $row['serverSlug']]), __('Restoring.'));
                    }),
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the snapshot?'))
                    ->when(fn ($row) => ! empty($row['deletable']) && ($row['serverSlug'] ?? null) !== null)
                    ->run(function (ApiClient $api, array $row) {
                        $api->delete('/servers/'.rawurlencode((string) $row['serverSlug']).'/snapshots/'.rawurlencode((string) $row['id']));

                        return self::followed($api, __('Webdock is deleting the snapshot'), __('Snapshot deleted.'));
                    }),
            ]);
    }

    private function keys(): Section
    {
        return Section::make('ssh-keys', __('SSH keys'))
            ->icon('key')
            ->list(fn (ApiClient $api) => self::rows($api->get('/account/publicKeys')))
            ->columns([
                Column::make('name', __('Name')),
                Column::make('key', __('Key'))->mono()->using(fn ($row) => mb_strimwidth((string) ($row['key'] ?? ''), 0, 48, '…')),
                Column::make('created', __('Added'))->date(),
            ])
            ->create(__('Add a key'), [
                Field::text('name', __('Name'))->required(),
                Field::textarea('publicKey', __('Public key'))->required()->help(__('ssh-ed25519 AAAA… or ssh-rsa AAAA…')),
            ], fn (ApiClient $api, array $row, array $data) => tap(__('Key added.'), fn () => $api->post('/account/publicKeys', ['name' => $data['name'], 'publicKey' => self::publicKey((string) $data['publicKey'])])))
            ->actions([
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete this key from Webdock? Servers and users keep the copy they have.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Key deleted.'), fn () => $api->delete('/account/publicKeys/'.rawurlencode((string) $row['id'])))),
            ]);
    }

    private function scripts(): Section
    {
        return Section::make('scripts', __('Scripts'))
            ->icon('command-line')
            ->description(__('The scripts of the account. The panel writes one per key, "Cipi install · <key>", to install Cipi on a new server.'))
            ->list(fn (ApiClient $api) => self::rows($api->get('/account/scripts')))
            ->columns([
                Column::make('name', __('Name')),
                Column::make('filename', __('File'))->mono(),
                Column::make('content', __('Lines'))->using(fn ($row) => (string) count(preg_split('/\R/', rtrim((string) ($row['content'] ?? ''))) ?: [])),
            ])
            ->actions([
                Action::make('view', __('Show'))->icon('eye')
                    ->run(fn (ApiClient $api, array $row) => Outcome::show((string) ($row['name'] ?? __('Script')), (string) ($row['content'] ?? ''))),
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete this script from the account? Servers that ran it keep what it did.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Script deleted.'), fn () => $api->delete('/account/scripts/'.rawurlencode((string) $row['id'])))),
            ]);
    }

    private function events(): Section
    {
        return Section::make('events', __('Events'))
            ->icon('clock')
            ->list(fn (ApiClient $api) => self::rows($api->get('/events', ['per_page' => 50])))
            ->columns([
                Column::make('startTime', __('Started'))->date(),
                Column::make('serverSlug', __('Server'))->mono(),
                Column::make('action', __('Action')),
                Column::make('status', __('Status'))->badge(['finished' => 'green', 'error' => 'red', 'working' => 'yellow', 'waiting' => 'zinc']),
                Column::make('message', __('Message')),
            ]);
    }
}
