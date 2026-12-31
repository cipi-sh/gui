<?php

namespace CipiGui\Tests\Feature;

use Cipi\Connectors\Connectors;
use Cipi\Connectors\DnsPublisher;
use Cipi\Connectors\ServerTargets;
use CipiGui\Screens\ConnectorAccounts;
use CipiGui\Screens\Infrastructure;
use CipiGui\Screens\Nav;
use CipiGui\Models\CipiConnectorAccount;
use CipiGui\Models\CipiServer;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * Connectors (4.8.0): the Integrations page keeps the accounts, the sidebar
 * shows a connector once it has one, its page lists and acts at the
 * provider. Cloudflare is the one driven here; the others share the code
 * (tests/standalone-infrastructure.php runs each one's lists and forms).
 */
class InfrastructureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ServerTargets::flush();
        DnsPublisher::flush();
    }

    /** Cloudflare's API, as far as these tests ask it. A later Http::fake() would come after these stubs: tests that need other answers do not call this. */
    private function fakeCloudflare(): void
    {
        Http::fake([
            'api.cloudflare.com/client/v4/zones/z1/dns_records*' => Http::response(['success' => true, 'result' => [
                ['id' => 'r1', 'type' => 'A', 'name' => 'shop.example.com', 'content' => '203.0.113.10', 'proxied' => true, 'ttl' => 1],
            ], 'result_info' => ['total_pages' => 1]]),
            'api.cloudflare.com/client/v4/zones*' => Http::response(['success' => true, 'result' => [
                ['id' => 'z1', 'name' => 'example.com', 'status' => 'active', 'paused' => false, 'plan' => ['name' => 'Free'], 'name_servers' => ['ada.ns.cloudflare.com'], 'account' => ['name' => 'Acme']],
            ], 'result_info' => ['total_pages' => 1, 'total_count' => 1]]),
            'api.cloudflare.com/client/v4/accounts*' => Http::response(['success' => true, 'result' => [['id' => 'a1', 'name' => 'Acme']], 'result_info' => ['total_pages' => 1]]),
        ]);
    }

    private function cloudflare(): CipiConnectorAccount
    {
        return CipiConnectorAccount::create(['connector' => 'cloudflare', 'name' => 'Acme', 'credentials' => ['token' => 'cf-secret-token'], 'status' => 'ok · Acme · 1 zone', 'checked_at' => now()]);
    }

    #[Test]
    public function the_integrations_page_lists_every_connector_for_an_admin(): void
    {
        $this->fakeCloudflare();
        $this->actingAs($this->admin());

        $this->assertArrayHasKey('connector-accounts', $this->screenOf($this->get(route('cipi-gui.integrations')), 'integrations')['children']);
        TestableScreen::open(ConnectorAccounts::class, ['category' => 'all'])
            ->assertSee('Cloudflare')->assertSee('DigitalOcean')->assertSee('Google Cloud')->assertSee('Microsoft Azure')->assertSee('OVHcloud');
    }

    #[Test]
    public function an_account_is_checked_with_the_provider_and_kept_encrypted(): void
    {
        $this->fakeCloudflare();
        $this->actingAs($this->admin());

        TestableScreen::open(ConnectorAccounts::class)
            ->call('open', 'cloudflare')
            ->assertSee('API Tokens')
            ->set('accountName', 'Acme')
            ->set('credentials.token', 'cf-secret-token')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('connectors-changed');

        $account = CipiConnectorAccount::query()->where('connector', 'cloudflare')->firstOrFail();
        $this->assertSame('cf-secret-token', $account->credential('token'));
        $this->assertStringStartsWith('ok', (string) $account->status);
        $this->assertStringNotContainsString('cf-secret-token', (string) DB::table('cipi_connector_accounts')->value('credentials'));
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer cf-secret-token'));
    }

    #[Test]
    public function a_secret_left_empty_keeps_the_stored_one(): void
    {
        $this->fakeCloudflare();
        $this->actingAs($this->admin());
        $account = $this->cloudflare();

        TestableScreen::open(ConnectorAccounts::class)
            ->call('open', 'cloudflare')
            ->call('edit', $account->uuid)
            ->assertSet('credentials.token', '')
            ->set('accountName', 'Acme EU')
            ->call('save')
            ->assertHasNoErrors();

        $account->refresh();
        $this->assertSame('Acme EU', $account->name);
        $this->assertSame('cf-secret-token', $account->credential('token'));
    }

    #[Test]
    public function refused_credentials_are_not_saved(): void
    {
        Http::fake(['api.cloudflare.com/*' => Http::response(['success' => false, 'errors' => [['code' => 1000, 'message' => 'Invalid API Token']]], 401)]);
        $this->actingAs($this->admin());

        TestableScreen::open(ConnectorAccounts::class)
            ->call('open', 'cloudflare')
            ->set('accountName', 'Acme')
            ->set('credentials.token', 'wrong')
            ->call('save')
            ->assertHasErrors('credentials');

        $this->assertSame(0, CipiConnectorAccount::query()->count());
    }

    #[Test]
    public function the_sidebar_shows_a_connector_once_it_has_an_account(): void
    {
        $this->fakeCloudflare();
        $this->actingAs($this->admin());

        TestableScreen::open(Nav::class)->assertDontSee('Infrastructure');
        $this->assertSame([], Connectors::connected());

        $this->cloudflare();

        TestableScreen::open(Nav::class)->assertSee('Infrastructure')->assertSee(route('cipi-gui.infrastructure', ['connector' => 'cloudflare']), false);
        $this->assertSame(['cloudflare'], array_map(fn ($c) => $c->key(), Connectors::connected()));
    }

    #[Test]
    public function the_page_lists_zones_and_their_records_naming_the_server_an_address_is(): void
    {
        $this->fakeCloudflare();
        $this->actingAs($this->admin());
        $this->server(['name' => 'mozart', 'ip' => '203.0.113.10']);
        $this->cloudflare();

        TestableScreen::open(Infrastructure::class, ['connector' => 'cloudflare'])
            ->assertSee('example.com')
            ->assertSee('ada.ns.cloudflare.com')
            ->call('start', 'records', 'z1')
            ->assertSet('tab', 'records')
            ->assertSee('shop.example.com')
            ->assertSee('203.0.113.10 → mozart');
    }

    #[Test]
    public function a_record_to_a_server_by_name_is_saved_as_its_address(): void
    {
        $this->fakeCloudflare();
        $this->actingAs($this->admin());
        $this->server(['name' => 'mozart', 'ip' => '203.0.113.10']);
        $this->cloudflare();

        TestableScreen::open(Infrastructure::class, ['connector' => 'cloudflare'])
            ->call('start', 'records', 'z1')
            ->call('start', 'create')
            ->assertSet('formAction', 'create')
            ->set('form.type', 'A')
            ->set('form.name', 'api')
            ->set('form.content', 'mozart')
            ->set('form.proxied', true)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('formAction', null);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/zones/z1/dns_records')
            && $r['content'] === '203.0.113.10' && $r['proxied'] === true && $r['name'] === 'api');
    }

    #[Test]
    public function a_server_is_no_target_for_a_cname(): void
    {
        $this->fakeCloudflare();
        $this->actingAs($this->admin());
        $this->server(['name' => 'mozart', 'ip' => '203.0.113.10']);
        $this->cloudflare();

        TestableScreen::open(Infrastructure::class, ['connector' => 'cloudflare'])
            ->call('start', 'records', 'z1')
            ->call('start', 'create')
            ->set('form.type', 'CNAME')
            ->set('form.name', 'www')
            ->set('form.content', 'mozart')
            ->call('submit')
            ->assertDispatched('notify', type: 'error')
            ->assertSet('formAction', 'create');

        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST');
    }

    #[Test]
    public function the_integrations_page_groups_the_connectors_by_what_they_do(): void
    {
        $this->fakeCloudflare();
        $this->actingAs($this->admin());

        $this->screenOf($this->get(route('cipi-gui.integrations')), 'integrations');
        TestableScreen::open(ConnectorAccounts::class, ['category' => 'all'])
            ->assertSeeInOrder(['Clouds and servers', 'Domains and DNS', 'Object storage', 'Email', 'Monitoring and errors', 'Security', 'Code'])
            ->assertSee('Johnny')->assertSee('Backblaze B2')->assertSee('Postmark')->assertSee('Oh Dear')->assertSee('Aikido')->assertSee('Hackly')->assertSee('Porkbun')->assertSee('hub.web.ap.it')->assertSee('mario.web.ap.it')->assertSee('indiestats.web.ap.it')->assertSee('newsletter.web.ap.it')
            ->assertSee('R2: buckets');
    }

    #[Test]
    public function brevo_shows_its_domains_and_the_smtp_env_of_an_app(): void
    {
        $this->actingAs($this->admin());
        Http::fake([
            'api.brevo.com/v3/account' => Http::response(['email' => 'ada@example.com', 'companyName' => 'Acme', 'plan' => [['type' => 'free', 'credits' => 300]],
                'relay' => ['enabled' => true, 'data' => ['userName' => '7a1b2c001@smtp-brevo.com', 'relay' => 'smtp-relay.brevo.com', 'port' => 587]]]),
            'api.brevo.com/v3/senders/domains/example.org/authenticate' => Http::response(['code' => 'invalid_parameter', 'message' => 'DNS records are missing'], 400),
            'api.brevo.com/v3/senders/domains' => Http::response(['domains' => [
                ['id' => '1', 'domain_name' => 'example.com', 'authenticated' => true, 'verified' => true, 'provider' => 'Cloudflare', 'creator' => ['creationDate' => '2026-03-27T16:22:24Z']],
                ['id' => '2', 'domain_name' => 'example.org', 'authenticated' => false, 'verified' => false, 'provider' => 'Other'],
            ]]),
        ]);

        TestableScreen::open(ConnectorAccounts::class)
            ->call('open', 'brevo')
            ->assertSee('Generate a new API key')
            ->set('accountName', 'Ours')
            ->set('credentials.api_key', 'xkeysib-test')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('ok · Acme · free', CipiConnectorAccount::query()->where('connector', 'brevo')->firstOrFail()->status);
        Http::assertSent(fn (Request $r) => $r->hasHeader('api-key', 'xkeysib-test') && $r->url() === 'https://api.brevo.com/v3/account');

        TestableScreen::open(Infrastructure::class, ['connector' => 'brevo'])
            ->assertSee('example.com')->assertSee('example.org')
            ->call('start', 'env', 'example.com')
            ->assertSee('MAIL_USERNAME=7a1b2c001@smtp-brevo.com')
            ->call('start', 'authenticate', 'example.org')
            ->assertDispatched('notify', type: 'error');
    }

    #[Test]
    public function hub_shows_its_repositories_and_a_repository_its_webhooks_and_deploy_tokens(): void
    {
        $this->actingAs($this->admin());
        $repository = fn (string $name, bool $manage) => ['full_name' => "acme/{$name}", 'project' => 'acme', 'name' => $name, 'description' => null, 'default_branch' => 'main', 'pushed_at' => null,
            'clone_url' => "https://hub.example.com/git/acme/{$name}.git", 'html_url' => "https://hub.example.com/acme/{$name}", 'role' => $manage ? 'owner' : 'reporter', 'can' => ['write' => $manage, 'manage' => $manage]];
        Http::fake([
            'hub.example.com/api/v1/user' => Http::response(['data' => ['name' => 'Ada', 'email' => 'ada@example.com']]),
            'hub.example.com/api/v1/repositories' => Http::response(['data' => [$repository('shop', true), $repository('docs', false)]]),
            'hub.example.com/api/v1/repositories/acme/shop/webhooks/3/ping' => Http::response(['data' => ['id' => 3, 'delivered' => false, 'status' => 404, 'error' => 'HTTP 404']]),
            'hub.example.com/api/v1/repositories/acme/shop/webhooks/3' => Http::response('', 204),
            'hub.example.com/api/v1/repositories/acme/shop/webhooks' => Http::response(['data' => [['id' => 3, 'url' => 'https://webhooks.example.com/shop', 'created_by' => 'Ada',
                'created_at' => now()->toIso8601ZuluString(), 'delivered' => true, 'delivered_at' => now()->toIso8601ZuluString(), 'status' => 200, 'error' => null]]]),
            'hub.example.com/api/v1/repositories/acme/shop/deploy-tokens' => fn (Request $r) => Http::response(['data' => $r->method() === 'GET' ? [] : ['id' => 9, 'name' => $r['name'], 'token' => 'hub_dep_once']], $r->method() === 'GET' ? 200 : 201),
        ]);

        TestableScreen::open(ConnectorAccounts::class)
            ->call('open', 'hub')
            ->assertSee('Access tokens')
            ->set('accountName', 'Ours')
            ->set('credentials.url', 'hub.example.com')
            ->set('credentials.token', 'hub_pat_test')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('ok · Ada · 2 repositories', CipiConnectorAccount::query()->where('connector', 'hub')->firstOrFail()->status);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer hub_pat_test'));

        $page = TestableScreen::open(Infrastructure::class, ['connector' => 'hub'])
            ->assertSee('acme/shop')->assertSee('acme/docs')
            ->call('start', 'webhooks', 'acme/shop')
            ->assertSet('tab', 'webhooks')
            ->assertSee('https://webhooks.example.com/shop')
            ->call('start', 'ping', '3')
            ->assertDispatched('notify', type: 'error');

        // Who does not manage the project is not taken to a list Hub would refuse.
        TestableScreen::open(Infrastructure::class, ['connector' => 'hub'])->call('start', 'webhooks', 'acme/docs')->assertSet('tab', 'repositories');

        TestableScreen::open(Infrastructure::class, ['connector' => 'hub'])
            ->call('start', 'deploy-tokens', 'acme/shop')
            ->call('start', 'create')
            ->set('form.name', 'cipi:shop')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSee('hub_dep_once');
    }

    #[Test]
    public function mario_makes_a_database_for_an_app_and_lets_its_server_in(): void
    {
        $this->actingAs($this->admin());
        CipiServer::create(['name' => 'mozart', 'ip' => '203.0.113.10', 'url' => 'https://mozart.example.com', 'token' => 'x']);
        $task = ['id' => 41, 'kind' => 'backup', 'database' => 'shop', 'status' => 'pending', 'step' => 'Dumping', 'message' => null, 'percent' => 0];
        Http::fake([
            'db.example.com/api/databases' => Http::response(['data' => [['name' => 'shop', 'kind' => 'database', 'size' => 2097152, 'size_limit' => null, 'over_limit' => false, 'tables' => 48, 'access' => 'none', 'networks' => []]]]),
            'db.example.com/api/databases/provision' => fn (Request $r) => Http::response(['data' => ['env' => ['DB_HOST' => 'db.example.com', 'DB_DATABASE' => $r['name'], 'DB_PASSWORD' => 'shown-this-once']]], 201),
            'db.example.com/api/databases/shop/access' => Http::response(['data' => ['access' => 'none', 'networks' => [], 'users' => []]]),
            'db.example.com/api/databases/shop/backups' => Http::response(['task' => $task], 202),
            'db.example.com/api/databases/shop?backup=1' => Http::response(['message' => 'This token only reads.'], 403),
            'db.example.com/api/tasks/41' => Http::response(['data' => ['status' => 'completed', 'message' => 'Copied, 2 MB'] + $task]),
        ]);

        TestableScreen::open(ConnectorAccounts::class)
            ->call('open', 'mario')
            ->assertSee('sudo mario token you@example.com')
            ->set('accountName', 'Ours')
            ->set('credentials.url', 'db.example.com')
            ->set('credentials.token', 'mario_test')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('ok · 1 database', CipiConnectorAccount::query()->where('connector', 'mario')->firstOrFail()->status);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer mario_test'));

        TestableScreen::open(Infrastructure::class, ['connector' => 'mario'])
            ->assertSee('shop')->assertSee('its own server only')
            ->call('start', 'provision')
            ->assertSee('mozart')
            ->set('form.name', 'Not a name')
            ->call('submit')
            ->assertHasErrors('form.name')
            ->set('form.name', 'cart')
            ->set('form.address', 'mozart')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSee('DB_PASSWORD=shown-this-once');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/provision') && $r['access'] === 'list' && $r['networks'] === [['network' => '203.0.113.10', 'note' => 'mozart']] && $r['user']['scope'] === 'full');

        TestableScreen::open(Infrastructure::class, ['connector' => 'mario'])
            ->call('start', 'allow', 'shop')
            ->set('form.address', 'mozart')
            ->call('submit')
            ->assertHasNoErrors();
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r['networks'] === [['network' => '203.0.113.10', 'note' => 'mozart']]);

        TestableScreen::open(Infrastructure::class, ['connector' => 'mario'])
            ->call('start', 'copy', 'shop')
            ->call('submit')
            ->assertSet('resultPoll', '41')
            ->call('poll')
            ->assertSet('resultPoll', null)
            ->assertDispatched('notify', type: 'success', message: 'Mario: Copied, 2 MB');
    }

    #[Test]
    public function indiestats_adds_a_site_with_its_code_and_newsletter_reads_a_report(): void
    {
        $this->actingAs($this->admin());
        $site = ['key' => 'k1', 'name' => 'Shop', 'allowed_domains' => ['example.com'], 'tracking' => ['snippet' => '<script async src="https://stats.example.com/i/k1.js"></script>'], 'links' => ['dashboard' => 'https://stats.example.com/sites/k1'], 'created_at' => null];
        Http::fake([
            'stats.example.com/api/v1/me' => Http::response(['data' => ['user' => ['name' => 'Ada'], 'token' => ['name' => 'cipi']]]),
            'stats.example.com/api/v1/sites/k1/breakdowns/*' => Http::response(['data' => [['value' => '/pricing', 'pageviews' => 20, 'visitors' => 10]]]),
            'stats.example.com/api/v1/sites*' => fn (Request $r) => Http::response(['data' => $r->method() === 'GET' ? [$site] : $site, 'meta' => ['last_page' => 1, 'total' => 1]], $r->method() === 'GET' ? 200 : 201),
            'newsletter.example.com/api/v1/user' => Http::response(['id' => 1, 'name' => 'Ada', 'email' => 'ada@example.com']),
            'newsletter.example.com/api/v1/campaigns' => Http::response(['data' => [['id' => 'c1', 'name' => 'Shop news', 'description' => null, 'created_at' => null]]]),
            'newsletter.example.com/api/v1/campaigns/c1/messages' => Http::response(['data' => [['id' => 'm1', 'subject' => 'The winter sale', 'status' => 'sent', 'is_automated' => false, 'scheduled_at' => null, 'sent_at' => null]]]),
            'newsletter.example.com/api/v1/campaigns/c1/messages/m1/report' => Http::response(['summary' => ['sent' => 100, 'recipients' => 100, 'unique_opens' => 40, 'open_rate' => 40.8], 'links' => []]),
            'newsletter.example.com/api/v1/tags' => Http::response(['data' => [['id' => 't1', 'name' => 'Customers']]]),
            'newsletter.example.com/api/v1/subscribers*' => Http::response(['data' => [['id' => 's1', 'email' => 'bob@example.org', 'name' => 'Bob', 'status' => 'confirmed', 'tags' => [], 'confirmed_at' => null]]]),
        ]);

        foreach (['indiestats' => ['stats.example.com', 'ok · Ada · 1 site'], 'newsletter' => ['newsletter.example.com', 'ok · Ada · 1 campaign']] as $connector => [$address, $status]) {
            TestableScreen::open(ConnectorAccounts::class)
                ->call('open', $connector)
                ->assertSee('API tokens')
                ->set('accountName', 'Ours')
                ->set('credentials.url', $address)
                ->set('credentials.token', 'token_test')
                ->call('save')
                ->assertHasNoErrors();
            $this->assertSame($status, CipiConnectorAccount::query()->where('connector', $connector)->firstOrFail()->status);
        }

        TestableScreen::open(Infrastructure::class, ['connector' => 'indiestats'])
            ->assertSee('Shop')
            ->call('start', 'create')
            ->set('form.name', 'Shop')
            ->set('form.domains', 'example.com')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('resultText', fn (?string $text) => str_contains((string) $text, $site['tracking']['snippet']));
        TestableScreen::open(Infrastructure::class, ['connector' => 'indiestats'])
            ->call('start', 'breakdown', 'k1')
            ->assertSet('tab', 'breakdown')
            ->assertSee('/pricing');

        TestableScreen::open(Infrastructure::class, ['connector' => 'newsletter'])
            ->assertSee('Shop news')
            ->call('start', 'messages', 'c1')
            ->assertSee('The winter sale')
            ->call('start', 'report', 'm1')
            ->assertSet('resultText', fn (?string $text) => str_contains((string) $text, 'Opened: 40 (40.8%)'));

        // Newsletter answers with every subscriber at once: nobody is asked for until there is a filter.
        $page = TestableScreen::open(Infrastructure::class, ['connector' => 'newsletter'])->call('setTab', 'subscribers')->assertDontSee('bob@example.org');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/subscribers'));
        $page->set('filters.q', 'bob')->assertSee('bob@example.org');
    }

    #[Test]
    public function a_mail_domain_publishes_its_records_on_the_cloudflare_zone(): void
    {
        $this->actingAs($this->admin());
        $this->cloudflare();
        CipiConnectorAccount::create(['connector' => 'mailgun', 'name' => 'Mail', 'credentials' => ['api_key' => 'key-1', 'region' => 'eu'], 'status' => 'ok', 'checked_at' => now()]);

        Http::fake([
            'api.eu.mailgun.net/v4/domains/mg.example.com' => Http::response(['domain' => ['name' => 'mg.example.com', 'state' => 'unverified'],
                'sending_dns_records' => [['record_type' => 'TXT', 'name' => 'mg.example.com', 'value' => 'v=spf1 include:mailgun.org ~all']],
                'receiving_dns_records' => [['record_type' => 'MX', 'value' => 'mxa.eu.mailgun.org', 'priority' => '10']]]),
            'api.eu.mailgun.net/v4/domains*' => Http::response(['total_count' => 1, 'items' => [['name' => 'mg.example.com', 'state' => 'unverified', 'type' => 'custom']]]),
            'api.cloudflare.com/client/v4/zones/z1/dns_records*' => fn (Request $r) => Http::response(['success' => true, 'result' => $r->method() === 'GET' ? [] : ['id' => 'n1']]),
            'api.cloudflare.com/client/v4/zones*' => function (Request $r) {
                parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $query);

                return Http::response(['success' => true, 'result' => ($query['name'] ?? '') === 'example.com' ? [['id' => 'z1', 'name' => 'example.com']] : []]);
            },
        ]);

        TestableScreen::open(Infrastructure::class, ['connector' => 'mailgun'])
            ->call('start', 'publish-dns', 'mg.example.com')
            ->assertDispatched('notify', type: 'success')
            ->assertSet('resultTitle', 'DNS of mg.example.com on Cloudflare');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/zones/z1/dns_records')
            && $r['type'] === 'MX' && $r['content'] === 'mxa.eu.mailgun.org' && $r['priority'] === 10);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['type'] === 'TXT' && $r['name'] === 'mg.example.com');
    }

    #[Test]
    public function connectors_are_for_admins_only(): void
    {
        $this->fakeCloudflare();
        $this->cloudflare();
        $this->actingAs($this->member());

        $this->get(route('cipi-gui.infrastructure', ['connector' => 'cloudflare']))->assertForbidden();
        $this->get(route('cipi-gui.integrations'))->assertForbidden();
        $this->get(route('cipi-gui.settings'))->assertOk()->assertDontSee('data-connectors', false)->assertDontSee('data-settings-integrations', false);
        TestableScreen::open(Nav::class)->assertDontSee('Infrastructure')->assertDontSee('Integrations');
    }

    #[Test]
    public function an_unknown_connector_is_not_found(): void
    {
        $this->fakeCloudflare();
        $this->actingAs($this->admin());

        $this->get('/infrastructure/nope')->assertNotFound();
    }

    #[Test]
    public function webdock_work_that_goes_on_is_followed_by_its_callback_until_it_ends(): void
    {
        Http::fake([
            'api.webdock.io/v1/servers/mozart/actions/snapshot' => Http::response(['id' => 9, 'name' => 'before-deploy', 'completed' => false], 202, ['X-Callback-ID' => 'cb-4711']),
            'api.webdock.io/v1/servers*' => Http::response([['slug' => 'mozart', 'name' => 'mozart', 'status' => 'running', 'ipv4' => '203.0.113.10', 'virtualization' => 'kvm']]),
            'api.webdock.io/v1/events*' => Http::sequence()
                ->push([['callbackId' => 'cb-4711', 'serverSlug' => 'mozart', 'action' => 'snapshot', 'status' => 'working', 'message' => '']])
                ->push([['callbackId' => 'cb-4711', 'serverSlug' => 'mozart', 'action' => 'snapshot', 'status' => 'finished', 'message' => 'Snapshot created']]),
        ]);
        $this->actingAs($this->admin());
        $this->server(['name' => 'mozart', 'ip' => '203.0.113.10']);
        CipiConnectorAccount::create(['connector' => 'webdock', 'name' => 'Example ApS', 'credentials' => ['token' => 'wd-secret-token'], 'status' => 'ok · Example ApS', 'checked_at' => now()]);

        TestableScreen::open(Infrastructure::class, ['connector' => 'webdock'])
            ->assertSee('203.0.113.10 → mozart')
            ->call('start', 'snapshot', 'mozart')
            ->set('form.name', 'before-deploy')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('resultPoll', 'cb-4711')
            ->assertSet('resultTitle', 'Webdock is taking the snapshot before-deploy')
            ->call('poll')
            ->assertSet('resultPoll', 'cb-4711')
            ->assertSet('resultTitle', 'Webdock is working on it: snapshot · mozart')
            ->call('poll')
            ->assertSet('resultPoll', null)
            ->assertSet('resultTitle', null)
            ->assertDispatched('notify', type: 'success', message: 'Webdock: Snapshot created');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/servers/mozart/actions/snapshot')
            && $r['name'] === 'before-deploy' && $r->header('Authorization') === ['Bearer wd-secret-token']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/events?callbackId=cb-4711'));
    }
}
