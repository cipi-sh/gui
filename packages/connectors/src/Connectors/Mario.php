<?php

namespace Cipi\Connectors\Connectors;

use Cipi\Connectors\Action;
use Cipi\Connectors\ApiClient;
use Cipi\Connectors\Column;
use Cipi\Connectors\Connector;
use Cipi\Connectors\ConnectorException;
use Cipi\Connectors\Field;
use Cipi\Connectors\Outcome;
use Cipi\Connectors\S3\S3Sections;
use Cipi\Connectors\Section;
use Cipi\Connectors\ServerTargets;

/**
 * Mario, a self-hosted MariaDB server with a panel, through its API: databases
 * with their size, a database and its user for an app in one go, the addresses
 * each database accepts (a server of the panel by its name), the users of
 * MariaDB, copies to verify and put back, and the work in the background.
 * https://mario.web.ap.it
 */
final class Mario extends Connector
{
    private const SCOPES = ['full' => 'Full (rows and tables)', 'write' => 'Read, add, change and delete rows', 'append' => 'Read and add rows', 'read' => 'Read only'];

    private const TASK = ['pending' => 'zinc', 'running' => 'blue', 'completed' => 'green', 'failed' => 'red', 'cancelled' => 'zinc'];

    private const MB = 1024 ** 2;

    /** The authorities Debian and Ubuntu trust: they check the certificate Mario normally has. */
    private const AUTHORITIES = '/etc/ssl/certs/ca-certificates.crt';

    public function key(): string
    {
        return 'mario';
    }

    public function label(): string
    {
        return 'Mario';
    }

    public function description(): string
    {
        return __('Your own MariaDB server (mario.web.ap.it): databases with their size, a database and its user for an app in one go, the addresses let in, copies to verify and put back.');
    }

    public function icon(): string
    {
        return 'circle-stack';
    }

    public function category(): string
    {
        return 'cloud';
    }

    public function docs(): string
    {
        return 'https://mario.web.ap.it';
    }

    public function fields(): array
    {
        return [
            Field::text('url', __('Panel address'))->required()->placeholder('https://db.example.com')->help(__('Where the Mario panel answers; the API is under /api.')),
            Field::password('token', __('API token'))->required(),
        ];
    }

    public function instructions(): array
    {
        return [
            __('Mario panel → Settings → API tokens → a new token, or on its server: sudo mario token you@example.com.'),
            __('The token does what its owner may do. Creating and deleting databases, and their size limit, need an administrator of the panel.'),
            __('A token can be limited: read only, some databases, some addresses, until a date. If you limit the addresses, include the one these requests come from.'),
        ];
    }

    public function client(array $credentials): ApiClient
    {
        $url = self::instanceUrl($credentials['url'] ?? '');

        if ($url === '') {
            throw new ConnectorException(__('The address of the Mario panel is missing.'));
        }

        return new ApiClient($url.'/api', ['Authorization' => 'Bearer '.self::string($credentials, 'token')], 60);
    }

    public function verify(object $api): string
    {
        /** @var ApiClient $api */
        $databases = $api->get('/databases')['data'] ?? null;

        // Another program at that address can answer 200 too.
        if (! is_array($databases) || ! array_is_list($databases)) {
            throw new ConnectorException(__('What answers at this address is not a Mario panel: check the address.'));
        }

        return 'ok · '.trans_choice(':count database|:count databases', count($databases));
    }

    public function sections(): array
    {
        return [
            $this->databases(),
            $this->users(),
            $this->copies(),
            $this->tasks(),
        ];
    }

    /** Where a copy, a restore or a deletion Mario runs in the background stands. */
    public function poll(object $api, string $token): Outcome
    {
        if (! ctype_digit($token)) {
            throw new ConnectorException(__('That is not a task of Mario.'));
        }

        /** @var ApiClient $api */
        return self::outcome(self::items($api->get('/tasks/'.$token)['data'] ?? null), __('Mario has finished.'));
    }

    /**
     * What a call Mario may go on with leaves: the task to ask about again, or
     * the message when it is already done.
     *
     * @param  array<mixed>  $task
     */
    private static function outcome(array $task, string $done): Outcome
    {
        $message = (string) ($task['message'] ?? '');

        return match ((string) ($task['status'] ?? 'completed')) {
            'completed' => Outcome::done($message !== '' ? 'Mario: '.$message : $done),
            'failed' => throw new ConnectorException(__('Mario could not finish it: :message', ['message' => $message !== '' ? $message : __('no details')])),
            'cancelled' => Outcome::done(__('It was stopped before the end.')),
            default => Outcome::pending(__('Mario is working on it'), (string) ($task['id'] ?? ''), self::progress($task) ?: null),
        };
    }

    /** @param  array<mixed>  $task */
    private static function progress(array $task): string
    {
        return implode(' · ', array_filter([
            isset($task['percent']) && ($task['status'] ?? '') === 'running' ? $task['percent'].'%' : '',
            (string) (($task['message'] ?? '') ?: ($task['step'] ?? '')),
        ], fn (string $part) => $part !== ''));
    }

    /**
     * @param  array<string, scalar>  $query
     * @return list<array<string, mixed>>
     */
    private static function data(ApiClient $api, string $path, array $query = []): array
    {
        return array_values(array_filter(self::items($api->get($path, $query)['data'] ?? null), 'is_array'));
    }

    private static function database(string $name, string $rest = ''): string
    {
        return '/databases/'.rawurlencode($name).$rest;
    }

    private static function user(string $name, string $rest = ''): string
    {
        return '/db-users/'.rawurlencode($name).$rest;
    }

    /** @return array<string, string> */
    private static function databaseOptions(ApiClient $api): array
    {
        $names = array_map(fn ($d) => (string) ($d['name'] ?? ''), self::data($api, '/databases'));

        return array_combine($names, $names) ?: [];
    }

    /**
     * An address as Mario takes it: a server of the panel by its name, which
     * stays as the note, or an address or a network as typed.
     *
     * @return array{network: string, note?: string}
     */
    private static function network(string $typed): array
    {
        foreach (ServerTargets::servers() as $name => $ip) {
            if (strcasecmp((string) $name, $typed) === 0) {
                return ['network' => $ip, 'note' => (string) $name];
            }
        }

        return ['network' => $typed];
    }

    /**
     * The addresses of a database, without their notes.
     *
     * @return list<string>
     */
    private static function addresses(mixed $networks): array
    {
        return array_values(array_filter(array_map(fn ($n) => is_array($n) ? (string) ($n['network'] ?? '') : (string) $n, self::items($networks))));
    }

    /**
     * What an app needs to connect, as its .env.
     *
     * @param  array<mixed>  $env
     */
    private static function env(string $title, array $env, string $message, string $note = ''): Outcome
    {
        $lines = array_map(fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : (string) $v, array_filter($env, fn ($v) => is_scalar($v) && $v !== ''));

        return Outcome::show($title, S3Sections::env($lines)."\n\n# ".__('The password is shown once.').($note === '' ? '' : "\n# ".$note), $message);
    }

    /**
     * The login of a user Mario has just made, or given a new password. Here
     * it says only whether the user must come over TLS: without an authority
     * to check, Laravel connects in the clear and is refused.
     *
     * @param  array<mixed>  $login
     */
    private static function login(string $title, array $login, string $message): Outcome
    {
        $tls = (bool) ($login['tls'] ?? false);

        return self::env($title, [
            'DB_CONNECTION' => 'mariadb',
            'DB_HOST' => $login['host'] ?? '',
            'DB_PORT' => $login['port'] ?? '',
            'DB_DATABASE' => $login['database'] ?? '',
            'DB_USERNAME' => $login['username'] ?? '',
            'DB_PASSWORD' => $login['password'] ?? '',
            'MYSQL_ATTR_SSL_CA' => $tls ? self::AUTHORITIES : '',
        ], $message, $tls ? __('If Mario signs its own certificate, use the mario-ca.pem of its Connect tab instead.') : '');
    }

    private function databases(): Section
    {
        $address = fn (string $label) => Field::suggest('address', $label, fn () => ServerTargets::options());

        return Section::make('databases', __('Databases'))
            ->icon('circle-stack')
            ->id('name')
            ->list(fn (ApiClient $api) => self::data($api, '/databases'))
            ->columns([
                Column::make('name', __('Database'))->mono(),
                Column::make('kind', __('Kind'))->badge(['mirror' => 'blue', '*' => 'zinc']),
                Column::make('size', __('Size'))->using(fn ($row) => S3Sections::size((int) ($row['size'] ?? 0))
                    .(($row['size_limit'] ?? null) ? ' / '.S3Sections::size((int) $row['size_limit']) : '')
                    // Over its limit rows can be read and deleted, not added.
                    .(($row['over_limit'] ?? false) ? ' · '.__('full') : '')),
                Column::make('tables', __('Tables')),
                Column::make('access', __('Open to'))->using(fn ($row) => match ($row['access'] ?? '') {
                    'none' => __('its own server only'),
                    'any' => __('any address'),
                    default => implode(', ', self::addresses($row['networks'] ?? null)),
                }),
            ])
            ->toolbar([
                Action::make('provision', __('Database and user for an app'))->icon('rocket')->primary()
                    ->fields([
                        Field::text('name', __('Name'))->required()->placeholder('shop')->rules(['regex:/^[a-z0-9][a-z0-9_-]{0,62}$/'])->help(__('The database\'s, and its user\'s.')),
                        $address(__('Server of the app'))->help(__('A server of the panel by name, or any address: the only one let in. Empty: Mario\'s own server only.')),
                        Field::select('scope', __('What the user may do'), self::SCOPES)->default('full')->help(__('Migrations change tables: they need Full.')),
                        Field::number('max_mb', __('Most space, MB'))->rules(['min:1'])->help(__('Empty: no limit.')),
                        Field::checkbox('require_tls', __('Refuse connections that are not encrypted')),
                        Field::checkbox('backups', __('Copies on the usual schedule'))->default(true),
                    ])
                    ->run(function (ApiClient $api, array $row, array $data) {
                        $made = self::items($api->post('/databases/provision', [
                            'name' => $data['name'],
                            'access' => ($data['address'] ?? null) ? 'list' : 'none',
                            'networks' => ($data['address'] ?? null) ? [self::network((string) $data['address'])] : [],
                            'user' => ['scope' => $data['scope'] ?? 'full', 'require_tls' => (bool) ($data['require_tls'] ?? false)],
                            'backups' => (bool) ($data['backups'] ?? true),
                            ...(($data['max_mb'] ?? null) ? ['size_limit' => (int) $data['max_mb'] * self::MB] : []),
                        ])['data'] ?? null);

                        return self::env(__('.env of the app'), self::items($made['env'] ?? null), __('Database and user created.'));
                    }),
            ])
            ->actions([
                Action::make('who', __('Who gets in'))->icon('eye')
                    ->run(function (ApiClient $api, array $row) {
                        $access = self::items($api->get(self::database($row['name'], '/access'))['data'] ?? null);
                        $users = self::items($access['users'] ?? null);

                        return Outcome::show($row['name'], implode("\n", [
                            '# '.__('From'),
                            ...match ($access['access'] ?? '') {
                                'none' => [__('its own server only')],
                                'any' => [__('any address')],
                                default => array_map(fn ($n) => is_array($n) ? trim(($n['network'] ?? '').'  '.($n['note'] ?? '')) : (string) $n, self::items($access['networks'] ?? null)),
                            },
                            '',
                            '# '.__('Users'),
                            ...($users === [] ? [__('none')] : array_map(fn ($name, $scope) => $name.'  '.(is_scalar($scope) ? $scope : ''), array_keys($users), $users)),
                        ]));
                    }),
                Action::make('allow', __('Let a server in'))->icon('globe')
                    ->fields([$address(__('Server'))->required()->help(__('A server of the panel by name, or an address or a network, such as 203.0.113.0/24.'))])
                    ->run(function (ApiClient $api, array $row, array $data) {
                        $now = self::items($api->get(self::database($row['name'], '/access'))['data'] ?? null);
                        $new = self::network((string) $data['address']);

                        if (($now['access'] ?? '') === 'any') {
                            return __('The database already accepts any address.');
                        }

                        // The call sets the whole list: what is there stays in it, with its notes.
                        $kept = ($now['access'] ?? '') === 'list' ? array_values(self::items($now['networks'] ?? null)) : [];

                        if (in_array($new['network'], self::addresses($kept), true)) {
                            return __(':address is already let in.', ['address' => $new['network']]);
                        }

                        $api->put(self::database($row['name'], '/access'), ['access' => 'list', 'networks' => [...$kept, $new]]);

                        return __(':address is let in.', ['address' => $new['network']]);
                    }),
                Action::make('addresses', __('Addresses'))->icon('shield-check')
                    ->fields([
                        Field::select('access', __('Open to'), ['none' => __('Its own server only'), 'list' => __('The addresses below'), 'any' => __('Any address')])->default(fn ($row) => $row['access'] ?? 'none')->required(),
                        Field::textarea('networks', __('Addresses'))->default(fn ($row) => implode("\n", self::addresses($row['networks'] ?? null)))->placeholder("203.0.113.7\n2001:db8::/48")->help(__('One per line. This is the whole list: what you take away no longer gets in.')),
                    ])
                    ->run(function (ApiClient $api, array $row, array $data) {
                        $notes = [];
                        foreach (self::items($row['networks'] ?? null) as $n) {
                            if (is_array($n) && ($n['note'] ?? null)) {
                                $notes[(string) ($n['network'] ?? '')] = (string) $n['note'];
                            }
                        }

                        $networks = $data['access'] === 'list'
                            ? array_map(fn (string $typed) => self::network($typed) + (isset($notes[$typed]) ? ['note' => $notes[$typed]] : []), self::lines($data['networks'] ?? ''))
                            : [];

                        if ($data['access'] === 'list' && $networks === []) {
                            throw new ConnectorException(__('List at least one address, or open the database to its own server only.'));
                        }

                        $api->put(self::database($row['name'], '/access'), ['access' => $data['access'], 'networks' => $networks]);

                        return __('Addresses saved.');
                    }),
                Action::make('copy', __('Make a copy'))->icon('archive-box')
                    ->fields([
                        Field::text('note', __('Note'))->placeholder(__('Before the update')),
                        Field::number('keep_days', __('Keep it for (days)'))->rules(['min:1'])->help(__('Empty: until somebody deletes it.')),
                        Field::checkbox('verify', __('Prove it can be put back'))->help(__('Mario restores it in a throwaway database.')),
                    ])
                    ->run(fn (ApiClient $api, array $row, array $data) => self::outcome(
                        self::items($api->post(self::database($row['name'], '/backups'), array_filter($data))['task'] ?? null),
                        __('Copy started: see Tasks.'),
                    )),
                Action::make('copies', __('Copies'))->icon('clock')->opens('copies', fn (array $row) => ['database' => (string) $row['name']]),
                Action::make('limit', __('Size limit'))->icon('adjustments-horizontal')
                    ->fields([
                        Field::number('max_mb', __('Most space, MB'))->rules(['min:1'])->default(fn ($row) => ($row['size_limit'] ?? null) ? (int) ceil($row['size_limit'] / self::MB) : null)
                            ->help(__('Empty: no limit. Over it, rows can be read and deleted, not added.')),
                    ])
                    ->run(fn (ApiClient $api, array $row, array $data) => tap(__('Size limit saved.'), fn () => $api->patch(self::database($row['name']), ['size_limit' => ($data['max_mb'] ?? null) ? (int) $data['max_mb'] * self::MB : null]))),
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the database? Apps using it stop working. Mario makes a last copy first, and deletes nothing if that fails.'))
                    ->run(fn (ApiClient $api, array $row) => self::outcome(self::items($api->delete(self::database($row['name'], '?backup=1'))['task'] ?? null), __('Database deleted.'))),
            ]);
    }

    private function users(): Section
    {
        return Section::make('users', __('Users'))
            ->icon('user')
            ->id('name')
            ->description(__('The users of MariaDB, the ones apps connect with.'))
            ->list(fn (ApiClient $api) => self::data($api, '/db-users'))
            ->columns([
                Column::make('name', __('User'))->mono(),
                Column::make('databases', __('Databases'))->using(function ($row) {
                    $databases = self::items($row['databases'] ?? null);

                    return ($row['all_databases'] ?? null)
                        ? __('all of them').' ('.$row['all_databases'].')'
                        : implode(', ', array_map(fn ($name, $scope) => $name.' ('.(is_scalar($scope) ? $scope : '').')', array_keys($databases), $databases));
                }),
                Column::make('require_tls', __('TLS only'))->bool(),
                Column::make('locked', __('Status'))->using(fn ($row) => ($row['locked'] ?? false) ? 'locked' : 'open')->badge(['open' => 'green', 'locked' => 'red']),
                Column::make('password_changed_at', __('Password set'))->date(),
            ])
            ->create(__('New user'), [
                Field::text('name', __('Name'))->required()->placeholder('shop_app')->rules(['regex:/^[A-Za-z0-9][A-Za-z0-9_.-]{0,31}$/']),
                Field::select('database', __('Database'), fn (ApiClient $api) => self::databaseOptions($api))->required(),
                Field::select('scope', __('What it may do there'), self::SCOPES)->default('full'),
                Field::checkbox('require_tls', __('Refuse connections that are not encrypted')),
            ], function (ApiClient $api, array $row, array $data) {
                $answer = $api->post('/db-users', [
                    'name' => $data['name'],
                    'databases' => (object) [$data['database'] => $data['scope'] ?? 'full'],
                    'require_tls' => (bool) ($data['require_tls'] ?? false),
                ]);

                return self::login(__('User :name', ['name' => $data['name']]), ['database' => $data['database'], ...self::items($answer['connection'] ?? null)], __('User created.'));
            })
            ->actions([
                Action::make('grant', __('Databases'))->icon('circle-stack')->when(fn ($row) => ! ($row['all_databases'] ?? null))
                    ->fields([
                        Field::select('database', __('Database'), fn (ApiClient $api) => self::databaseOptions($api))->required(),
                        Field::select('scope', __('What it may do there'), self::SCOPES + ['none' => 'Nothing: close it'])->default('full'),
                    ])
                    ->run(function (ApiClient $api, array $row, array $data) {
                        // The call gives exactly the databases it names: the ones the user has now go with it.
                        $databases = self::items(data_get($api->get(self::user($row['name'])), 'data.databases'));
                        unset($databases[$data['database']]);

                        if ($data['scope'] !== 'none') {
                            $databases[$data['database']] = $data['scope'];
                        }

                        $api->put(self::user($row['name'], '/grants'), ['databases' => (object) $databases]);

                        return $data['scope'] === 'none'
                            ? __(':database is closed to :user.', ['database' => $data['database'], 'user' => $row['name']])
                            : __(':database is open to :user.', ['database' => $data['database'], 'user' => $row['name']]);
                    }),
                Action::make('password', __('New password'))->icon('key')->confirm(__('Make a new password? Apps using the old one lose access at once.'))
                    ->run(fn (ApiClient $api, array $row) => self::login(__('User :name', ['name' => $row['name']]), self::items($api->post(self::user($row['name'], '/password'))['connection'] ?? null), __('Password changed.'))),
                Action::make('lock', __('Lock'))->icon('lock-closed')->when(fn ($row) => ! ($row['locked'] ?? false))->confirm(__('Lock the user? Apps using it can no longer connect.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('User locked.'), fn () => $api->patch(self::user($row['name']), ['locked' => true]))),
                Action::make('unlock', __('Unlock'))->icon('lock-open')->when(fn ($row) => (bool) ($row['locked'] ?? false))
                    ->run(fn (ApiClient $api, array $row) => tap(__('User unlocked.'), fn () => $api->patch(self::user($row['name']), ['locked' => false]))),
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the user? Its connections are closed and apps using it lose access at once. The databases stay.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('User deleted.'), fn () => $api->delete(self::user($row['name'])))),
            ]);
    }

    private function copies(): Section
    {
        return Section::make('copies', __('Copies'))
            ->icon('archive-box')
            ->childOf('databases', 'database')
            ->description(__('The last 100 copies of the database.'))
            ->list(fn (ApiClient $api, array $scope) => self::data($api, self::database((string) $scope['database'], '/backups'), ['per' => 100]))
            ->columns([
                Column::make('created_at', __('Made'))->date(),
                Column::make('kind', __('Kind'))->badge(['manual' => 'blue', 'safety' => 'yellow', '*' => 'zinc']),
                Column::make('size', __('Size'))->using(fn ($row) => S3Sections::size((int) ($row['size'] ?? 0))),
                Column::make('verified', __('Can be put back'))->badge(['true' => 'green', 'false' => 'red'])
                    // Empty until somebody, or the schedule, has it proved.
                    ->using(fn ($row) => ($row['verify_error'] ?? null) ? false : (($row['verified_at'] ?? null) ? true : null)),
                Column::make('note', __('Note')),
                Column::make('where', __('Where'))->using(fn ($row) => implode(', ', array_filter([
                    ($row['local'] ?? false) ? __('this server') : '',
                    (string) data_get($row, 'remote.connection', ''),
                ]))),
                Column::make('expires_at', __('Kept until'))->using(fn ($row) => ($row['pinned'] ?? false) || ! ($row['expires_at'] ?? null) ? __('somebody deletes it') : substr((string) $row['expires_at'], 0, 10)),
            ])
            ->actions([
                Action::make('verify', __('Prove it can be put back'))->icon('shield-check')
                    ->run(fn (ApiClient $api, array $row) => self::outcome(self::items($api->post('/backups/'.$row['id'].'/verify')['task'] ?? null), __('Started: see Tasks.'))),
                Action::make('keep', __('Keep it'))->icon('lock-closed')->when(fn ($row) => ! ($row['pinned'] ?? false))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Kept until somebody deletes it.'), fn () => $api->patch('/backups/'.$row['id'], ['pinned' => true]))),
                Action::make('unkeep', __('Let it expire'))->icon('lock-open')->when(fn ($row) => (bool) ($row['pinned'] ?? false))
                    ->run(fn (ApiClient $api, array $row) => tap(__('It expires as its schedule says.'), fn () => $api->patch('/backups/'.$row['id'], ['pinned' => false]))),
                Action::make('restore', __('Put it back'))->icon('arrow-uturn-left')->danger(__('Put this copy back? It takes the place of what the database holds now. Mario makes a safety copy of that first.'))
                    ->run(fn (ApiClient $api, array $row, array $data, array $scope) => self::outcome(
                        self::items($api->post(self::database((string) $scope['database'], '/restore'), ['backup_id' => (int) $row['id']])['task'] ?? null),
                        __('Started: see Tasks.'),
                    )),
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the copy, here and where it was sent?'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Copy deleted.'), fn () => $api->delete('/backups/'.$row['id']))),
            ]);
    }

    private function tasks(): Section
    {
        $open = fn ($row) => in_array($row['status'] ?? '', ['pending', 'running'], true);

        return Section::make('tasks', __('Tasks'))
            ->icon('activity')
            ->description(__('The last 100 pieces of work in the background, the newest first.'))
            ->filters([Field::select('status', __('Status'), ['' => __('All'), 'pending' => __('Waiting'), 'running' => __('Running'), 'completed' => __('Completed'), 'failed' => __('Failed'), 'cancelled' => __('Stopped')])->default('')])
            ->list(fn (ApiClient $api, array $scope) => self::data($api, '/tasks', array_filter(['status' => (string) ($scope['status'] ?? ''), 'per' => 100])))
            ->columns([
                Column::make('kind', __('Work')),
                Column::make('database', __('Database'))->mono(),
                Column::make('status', __('Status'))->badge(self::TASK),
                Column::make('message', __('How it goes'))->using(fn ($row) => self::progress($row)),
                Column::make('created_at', __('Started'))->date(),
            ])
            ->actions([
                Action::make('log', __('Log'))->icon('document-text')
                    ->run(fn (ApiClient $api, array $row) => Outcome::show(
                        trim(($row['kind'] ?? '').' '.($row['database'] ?? '')),
                        implode("\n", array_map('strval', array_filter(self::items(data_get($api->get('/tasks/'.$row['id']), 'data.log')), 'is_scalar'))) ?: __('Nothing written yet.'),
                    )),
                Action::make('cancel', __('Stop'))->icon('stop')->when($open)->confirm(__('Stop it before the end?'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Stopped.'), fn () => $api->post('/tasks/'.$row['id'].'/cancel'))),
            ]);
    }
}
