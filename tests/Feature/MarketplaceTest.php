<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\AppDetail;
use CipiGui\Screens\Apps;
use CipiGui\Screens\Testing\TestableScreen;
use CipiGui\Services\JobOutputParser;
use CipiGui\Support\Marketplace;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;

/** The marketplace of Cipi 6.3.0: in New app, and in the Overview of an app that came from it. */
class MarketplaceTest extends TestCase
{
    /** @var array<string, mixed> What the server says of itself beside its engines. */
    private array $enginesSay = ['local' => true, 'apps_elsewhere' => true];

    /** @var list<array<string, mixed>> */
    private array $engines = [['engine' => 'mariadb', 'status' => 'running', 'port' => 3306, 'default' => true], ['engine' => 'pgsql', 'status' => 'running', 'port' => 5432]];

    private int $marketStatus = 200;

    /** @var array<string, mixed>|null */
    private ?array $jobResult = null;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $path === '/api/marketplace' && $this->marketStatus !== 200 => Http::response(['error' => 'no'], $this->marketStatus),
                $path === '/api/marketplace' => Http::response(['data' => ['apps' => array_values($this->catalogue())]]),
                preg_match('#^/api/marketplace/([a-z]+)$#', $path, $m) === 1 => Http::response(['data' => ['apps' => [$this->catalogue()[$m[1]]]]]),
                $request->method() === 'POST' && str_contains($path, '/marketplace/') => Http::response(['job_id' => 'job-1', 'status' => 'pending'], 202),
                $path === '/api/apps' => Http::response(['data' => []]),
                $path === '/api/apps/desk' => Http::response(['data' => ['app' => 'desk', 'domain' => 'desk.example.com', 'user' => 'desk', 'php' => '8.6', 'custom' => true, 'marketplace' => ['id' => 'kimai', 'login' => 'ada']]]),
                $path === '/api/dbs/engines' => Http::response(['data' => ['default' => 'mariadb', 'engines' => $this->engines] + $this->enginesSay]),
                $path === '/api/php' => Http::response(['data' => ['default' => '8.6', 'versions' => [['version' => '8.6']]]]),
                str_starts_with($path, '/api/jobs/') => Http::response(['data' => ['id' => 'job-1', 'type' => 'marketplace-install', 'status' => 'completed', 'output' => '✓ Installed', 'result' => $this->jobResult]]),
                default => Http::response(['data' => []]),
            };
        });

        $server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $server->id]);
    }

    /** @return array<string, array<string, mixed>> */
    private function catalogue(): array
    {
        $entry = fn (string $id, string $name, string $database, string $login, array $asks, array $more = []): array => $more + [
            'id' => $id, 'name' => $name, 'tagline' => "What {$name} is", 'about' => "What {$name} is for.", 'kind' => 'files', 'php' => ['from' => '8.3', 'to' => null, 'version' => '8.6'],
            'database' => $database, 'login' => $login, 'asks' => $asks, 'default_user' => $id, 'needs' => [['id' => 'php:8.6', 'name' => 'PHP 8.6', 'why' => 'with FPM', 'installed' => true]],
            'updates' => 'cipi marketplace update <app>', 'source' => "https://github.com/acme/{$id}", 'site' => "https://{$id}.example.org", 'license' => 'MIT',
        ];

        return [
            'hackly' => $entry('hackly', 'Hackly', 'any', 'email', ['admin_email'], ['kind' => 'app', 'needs' => [['id' => 'pkg:sec-recon', 'name' => 'Nmap', 'why' => 'open ports', 'installed' => false]]]),
            'kimai' => $entry('kimai', 'Kimai', 'mysql', 'user', ['admin_user', 'admin_email']),
            'privatebin' => $entry('privatebin', 'PrivateBin', 'none', 'none', []),
            'roundcube' => $entry('roundcube', 'Roundcube', 'mysql', 'none', ['imap_host', 'smtp_host']),
        ];
    }

    private function form(string $id): TestableScreen
    {
        return TestableScreen::open(Apps::class)->call('openCreate')->call('setAppKind', 'marketplace')->call('chooseFromMarket', $id)->set('domain', 'New.example.com');
    }

    /** @return array<string, mixed>|null */
    private function sent(string $path): ?array
    {
        $sent = Http::recorded(fn (Request $r) => $r->method() === 'POST' && parse_url($r->url(), PHP_URL_PATH) === $path);

        return $sent->isEmpty() ? null : $sent->first()[0]->data();
    }

    #[Test]
    public function the_catalogue_is_asked_when_the_marketplace_is_chosen_and_kept_in_the_servers_order(): void
    {
        $form = TestableScreen::open(Apps::class)->call('openCreate')->assertSet('marketLoaded', false);
        $this->assertCount(0, Http::recorded(fn (Request $r) => str_contains($r->url(), '/api/marketplace')));

        $form->call('setAppKind', 'marketplace')->assertSet('marketLoaded', true)->assertSet('marketUnavailable', null);
        $this->assertSame(['hackly', 'kimai', 'privatebin', 'roundcube'], array_column($form->get('market'), 'id'));
        $this->assertSame([['name' => 'Nmap', 'why' => 'open ports', 'installed' => false]], $form->get('market')[0]['needs']);
    }

    #[Test]
    public function an_application_is_installed_with_its_name_and_a_domain(): void
    {
        $this->form('kimai')->assertSet('user', 'kimai')->assertData('dbPlaces', ['server', 'external'])->assertData('marketOnMysql', true)
            ->call('createApp')->assertHasNoErrors()->assertSet('showCreateModal', false)->assertSet('jobLabel', 'Install Kimai: kimai');

        $this->assertSame(['domain' => 'new.example.com', 'user' => 'kimai'], $this->sent('/api/marketplace/kimai/install'));
    }

    #[Test]
    public function the_form_starts_again_once_the_application_is_there(): void
    {
        $this->jobResult = ['app' => 'kimai', 'marketplace' => ['name' => 'Kimai', 'address' => 'https://new.example.com/en/login', 'username' => 'admin', 'password' => 'pw']];
        $form = $this->form('kimai')->set('marketLogin', 'ada')->call('createApp')->assertSet('marketId', 'kimai')->call('pollJob');
        $form->assertSet('activeJobStatus', 'completed')->assertSet('marketId', '')->assertSet('marketLogin', '')->assertSet('appKind', 'laravel');
    }

    #[Test]
    public function only_what_an_application_asks_is_sent(): void
    {
        $this->form('kimai')->set('user', 'hours')->set('marketLogin', 'ada')->set('marketEmail', 'ada@example.com')->set('marketImap', 'mail.example.com')->set('marketSsl', true)
            ->call('createApp')->assertHasNoErrors();
        $this->assertSame(['domain' => 'new.example.com', 'user' => 'hours', 'admin_email' => 'ada@example.com', 'admin_user' => 'ada', 'ssl' => true], $this->sent('/api/marketplace/kimai/install'));
    }

    #[Test]
    public function an_application_on_any_database_has_the_engine_of_the_form_and_can_be_on_sqlite(): void
    {
        $this->form('hackly')->assertData('dbPlaces', ['server', 'sqlite', 'external'])->set('engine', 'pgsql')->call('createApp')->assertHasNoErrors();
        $this->assertSame('pgsql', $this->sent('/api/marketplace/hackly/install')['engine']);
    }

    #[Test]
    public function a_server_without_mysql_offers_a_database_elsewhere_and_sends_its_password_once(): void
    {
        $this->engines = [['engine' => 'pgsql', 'status' => 'running', 'port' => 5432, 'default' => true]];
        $this->form('kimai')->assertData('dbPlaces', ['external'])->assertSet('dbWhere', 'external')
            ->call('createApp')->assertHasErrors(['extHost', 'extPassword'])
            ->set('extHost', 'db.example.com:3307')->set('extPassword', 'S3cret pw')
            ->call('createApp')->assertHasNoErrors()->assertSet('extPassword', '');
        $this->assertSame(['domain' => 'new.example.com', 'user' => 'kimai', 'engine' => 'mariadb', 'db_host' => 'db.example.com', 'db_password' => 'S3cret pw', 'db_port' => 3307], $this->sent('/api/marketplace/kimai/install'));

        // One that needs no database is not asked for one.
        $this->form('privatebin')->assertData('dbPlaces', []);
    }

    #[Test]
    public function on_a_server_without_a_database_server_sqlite_comes_first(): void
    {
        $this->engines = [];
        $this->enginesSay = ['local' => false, 'apps_elsewhere' => true];
        $this->form('hackly')->assertData('dbPlaces', ['sqlite', 'external'])->assertSet('dbWhere', 'sqlite')->call('createApp')->assertHasNoErrors();
        $sent = $this->sent('/api/marketplace/hackly/install');
        $this->assertTrue($sent['sqlite']);
        $this->assertArrayNotHasKey('engine', $sent);
    }

    #[Test]
    public function roundcube_needs_the_server_of_the_mail(): void
    {
        $this->form('roundcube')->call('createApp')->assertHasErrors(['marketImap'])
            ->set('marketImap', 'ssl://mail.example.com')->call('createApp')->assertHasErrors(['marketImap'])
            ->set('marketImap', 'mail.example.com')->set('marketSmtp', 'smtp.example.com:465')->call('createApp')->assertHasNoErrors();
        $this->assertSame(['domain' => 'new.example.com', 'user' => 'roundcube', 'imap_host' => 'mail.example.com', 'smtp_host' => 'smtp.example.com:465'], $this->sent('/api/marketplace/roundcube/install'));
    }

    #[Test]
    public function what_cannot_be_right_is_said_in_the_form(): void
    {
        $this->form('kimai')->set('user', 'My App')->set('domain', '*.example.com')->set('marketLogin', "a'b")->set('marketEmail', 'nope')
            ->call('createApp')->assertHasErrors(['user', 'domain', 'marketLogin', 'marketEmail']);
        $this->form('nothing')->assertSet('marketId', '')->call('createApp')->assertHasErrors(['marketId']);
        $this->assertCount(0, Http::recorded(fn (Request $r) => $r->method() === 'POST'));
    }

    #[Test]
    public function the_name_follows_the_application_until_one_is_typed(): void
    {
        $this->form('kimai')->call('chooseFromMarket', 'hackly')->assertSet('user', 'hackly')
            ->set('user', 'mine')->call('chooseFromMarket', 'kimai')->assertSet('user', 'mine')
            // What was chosen does not follow to another type of app.
            ->call('setAppKind', 'laravel')->assertSet('marketId', '');
    }

    #[Test]
    public function an_older_server_says_what_it_needs(): void
    {
        foreach ([404, 503] as $status) {
            $this->marketStatus = $status;
            $form = TestableScreen::open(Apps::class)->call('openCreate')->call('setAppKind', 'marketplace');
            $this->assertStringContainsString('needs Cipi 6.3.0', (string) $form->get('marketUnavailable'));
        }
        $this->marketStatus = 403;
        $this->assertStringContainsString("The panel's token", (string) TestableScreen::open(Apps::class)->call('openCreate')->call('setAppKind', 'marketplace')->get('marketUnavailable'));
    }

    #[Test]
    public function who_does_not_manage_the_server_installs_nothing(): void
    {
        $form = $this->form('kimai');
        $this->actingAs($this->member());
        $form->call('createApp');
        $this->assertNull($this->sent('/api/marketplace/kimai/install'));
    }

    #[Test]
    public function the_result_shows_how_to_sign_in_first(): void
    {
        $rows = fn (array $result): array => array_map(fn (array $row) => $row['label'].'='.$row['value'].($row['masked'] ? '*' : ''), (new JobOutputParser)->secrets($result));
        $app = ['app' => 'x', 'ssh' => ['user' => 'x', 'password' => 'sshpw']];

        $this->assertSame(['Address=https://a.test/login', 'Administrator=ada', "Administrator's password=pw*", 'SSH / SFTP user=x', 'SSH password=sshpw*'],
            $rows($app + ['marketplace' => ['name' => 'Kimai', 'address' => 'https://a.test/login', 'username' => 'ada', 'password' => 'pw']]));
        $this->assertSame(['Address=https://a.test', 'Password of the application=pw*'], array_slice($rows($app + ['marketplace' => ['name' => 'Jirafeau', 'address' => 'https://a.test', 'password' => 'pw']]), 0, 2));
        $this->assertSame(['Address=https://a.test', 'API key=k*'], array_slice($rows($app + ['marketplace' => ['name' => 'Shlink', 'address' => 'https://a.test', 'api_key' => 'k']]), 0, 2));
        $this->assertSame(['Address=https://a.test', 'User=ada', 'Password=pw*'], $rows(['address' => 'https://a.test', 'username' => 'ada', 'password' => 'pw']));
        $this->assertSame(['Address=https://a.test', 'API key=k*'], $rows(['address' => 'https://a.test', 'api_key' => 'k']));
    }

    #[Test]
    public function the_overview_of_an_app_says_where_it_came_from(): void
    {
        $page = TestableScreen::open(AppDetail::class, ['name' => 'desk'])->call('loadApp');
        $this->assertSame(['id' => 'kimai', 'login' => 'ada'], $page->get('app')['marketplace']);
        $page->call('loadMarketApp')->assertSet('marketAppLoaded', true);
        $this->assertSame(['Kimai', 'files', 'user'], [$page->get('marketApp')['name'], $page->get('marketApp')['kind'], $page->get('marketApp')['login']]);

        $page->call('op', 'marketplace.password', ['name' => 'another']);
        $this->assertNotNull($this->sent('/api/apps/desk/marketplace/password'));
        $this->assertNull($this->sent('/api/apps/another/marketplace/password'));
        // An app's page installs nothing on the server.
        $page->call('op', 'marketplace.install', ['id' => 'kimai', 'domain' => 'x.example.com']);
        $this->assertNull($this->sent('/api/marketplace/kimai/install'));
    }

    #[Test]
    public function an_entry_is_read_with_the_types_the_page_expects(): void
    {
        $this->assertNull(Marketplace::entry(['id' => '../x', 'name' => 'X']));
        $entry = Marketplace::entry(['id' => 'x', 'name' => 7, 'login' => 'magic', 'database' => null, 'asks' => ['admin_user', 'root_password'], 'needs' => ['a', ['name' => 'Nmap']], 'source' => 'javascript:alert(1)', 'site' => 'http://x.test']);
        $this->assertSame(['x', 'none', 'none', ['admin_user'], '', ''], [$entry['name'], $entry['login'], $entry['database'], $entry['asks'], $entry['source'], $entry['site']]);
        $this->assertSame([['name' => 'Nmap', 'why' => '', 'installed' => false]], $entry['needs']);
    }
}
