<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\Apps;
use CipiGui\Screens\ConnectorAccounts;
use CipiGui\Screens\Databases;
use CipiGui\Screens\Infrastructure;
use CipiGui\Screens\Integrations;
use CipiGui\Screens\Nav;
use CipiGui\Screens\Servers;
use CipiGui\Models\CipiConnectorAccount;
use CipiGui\Models\CipiServer;
use CipiGui\Support\ConnectionsNav;
use CipiGui\Support\Theme;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * 4.15.0: the filters of a list are menus (any number of servers, every type
 * of app); Integrations is a page of its own under Connections, and the two
 * share a section column, as an integration's page has one for its lists; a
 * table gives up columns as its room shrinks and stacks on a phone.
 */
class Release4150Test extends TestCase
{
    private CipiServer $production;

    private CipiServer $staging;

    protected function setUp(): void
    {
        parent::setUp();

        $app = fn (string $name, array $extra = []) => $extra + ['app' => $name, 'domain' => $name.'.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'custom' => false, 'aliases' => []];

        Http::fake(function (Request $request) use ($app) {
            $host = parse_url($request->url(), PHP_URL_HOST);
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $staging = $host === 'staging.example.com';

            return match (true) {
                str_contains((string) $host, 'cloudflare.com') => $this->cloudflareAnswer($path),
                $path === '/api/apps' && $request->method() === 'GET' => Http::response(['data' => $staging
                    ? [$app('legacy', ['custom' => true]), $app('front', ['node' => true, 'node_mode' => 'server'])]
                    : [
                        $app('shop'),
                        $app('blog', ['custom' => true, 'framework' => 'wordpress']),
                        $app('api', ['custom' => true, 'framework' => 'symfony']),
                        $app('fast', ['node' => true, 'node_mode' => 'server', 'framework' => 'laravel-rust']),
                    ]]),
                $path === '/api/dbs' => Http::response(['data' => $staging
                    ? [['engine' => 'pgsql', 'name' => 'legacy', 'user' => 'legacy', 'size' => '12 MB']]
                    : [['engine' => 'mariadb', 'name' => 'shop', 'user' => 'shop', 'size' => '842 MB']]]),
                $path === '/api/dbs/engines' => Http::response(['data' => ['default' => $staging ? 'pgsql' : 'mariadb', 'engines' => [
                    ['engine' => $staging ? 'pgsql' : 'mariadb', 'status' => 'running', 'port' => $staging ? 5432 : 3306, 'default' => true],
                ]]]),
                default => Http::response(['data' => []]),
            };
        });

        $this->production = $this->server();
        $this->staging = $this->server(['name' => 'staging', 'url' => 'https://staging.example.com']);
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->production->id]);
    }

    private function cloudflareAnswer(string $path)
    {
        return match (true) {
            str_contains($path, '/accounts') => Http::response(['success' => true, 'result' => [['id' => 'a1', 'name' => 'Acme']], 'result_info' => ['total_pages' => 1]]),
            default => Http::response(['success' => true, 'result' => [
                ['id' => 'z1', 'name' => 'example.com', 'status' => 'active', 'paused' => false, 'plan' => ['name' => 'Free'], 'name_servers' => ['ada.ns.cloudflare.com'], 'account' => ['name' => 'Acme']],
            ], 'result_info' => ['total_pages' => 1, 'total_count' => 1]]),
        };
    }

    private function cloudflare(string $name = 'Acme'): CipiConnectorAccount
    {
        return CipiConnectorAccount::create(['connector' => 'cloudflare', 'name' => $name, 'credentials' => ['token' => 'cf-secret-token'], 'status' => 'ok · '.$name.' · 1 zone', 'checked_at' => now()]);
    }

    #[Test]
    public function the_version_is_4_15_0(): void
    {
        $this->assertTrue(version_compare(Theme::VERSION, '4.15.0', '>='));
    }

    #[Test]
    public function the_apps_filters_are_menus_and_every_type_has_its_own_entry_and_count(): void
    {
        // Two menus — the page draws them from the options it is given — and a type picked is setKindFilter.
        $page = TestableScreen::open(Apps::class)->call('loadApps')
            ->assertPageSays(['<FilterMenu name="Server"', '<FilterMenu name="Type"', "s.call('setKindFilter'"])
            ->assertSeeInOrder(['All types', 'Laravel', 'Laravel Rust', 'Symfony', 'WordPress', 'Node', 'Custom PHP']);

        foreach (['all', 'laravel', 'laravel-rust', 'symfony', 'wordpress', 'node', 'custom'] as $type) {
            $page->assertListed('typeOptions', ['value' => $type]);
        }

        // One app of each: a WordPress or a Symfony is no longer counted with the custom ones, a Laravel Rust with the Node ones.
        $counts = collect($page->viewData('typeOptions'))->pluck('count', 'value')->all();
        $this->assertSame(['all' => 6, 'laravel' => 1, 'laravel-rust' => 1, 'laravel-go' => 0, 'symfony' => 1, 'wordpress' => 1, 'node' => 1, 'custom' => 1], $counts);

        $servers = collect($page->viewData('serverOptions'));
        // Every server named by its UUID (5.2.0); every server at once by '0'.
        $this->assertSame(['0', $this->production->publicId(), $this->staging->publicId()], $servers->pluck('value')->all());
        $this->assertSame([6, 4, 2], $servers->pluck('count')->all());
        $this->assertSame('staging.example.com', $servers->last()['hint']);
    }

    #[Test]
    public function a_type_shows_the_apps_made_as_it_and_no_other(): void
    {
        $only = fn (string $type, string $name) => TestableScreen::open(Apps::class)->call('loadApps')->call('setKindFilter', $type)
            ->assertSet('kindFilter', $type)
            ->assertListed('rows', ['domain' => $name.'.example.com'])
            ->assertData('visibleCount', 1)->assertData('scopedCount', 6);

        $only('custom', 'legacy')->assertNotListed('rows', ['domain' => 'blog.example.com'])->assertNotListed('rows', ['domain' => 'api.example.com']);
        $only('wordpress', 'blog')->assertNotListed('rows', ['domain' => 'legacy.example.com']);
        $only('symfony', 'api')->assertNotListed('rows', ['domain' => 'blog.example.com']);
        $only('node', 'front')->assertNotListed('rows', ['domain' => 'fast.example.com']);
        $only('laravel-rust', 'fast')->assertNotListed('rows', ['domain' => 'front.example.com']);
        $only('laravel', 'shop')->assertNotListed('rows', ['domain' => 'fast.example.com']);
    }

    #[Test]
    public function the_type_is_kept_in_the_url_and_an_unknown_one_is_no_filter(): void
    {
        TestableScreen::query(['type' => 'symfony'])->test(Apps::class)->call('loadApps')
            ->assertSet('kindFilter', 'symfony')
            ->assertListed('rows', ['domain' => 'api.example.com'])->assertNotListed('rows', ['domain' => 'shop.example.com'])
            ->assertData('typeFilter', 'symfony')->assertData('typeLabel', 'Symfony')
            ->call('setKindFilter', 'drupal')
            ->assertSet('kindFilter', 'all')
            ->assertListed('rows', ['domain' => 'shop.example.com']);

        // A type nothing was made as says so, by its name.
        TestableScreen::open(Apps::class)->call('loadApps')->call('setScope', $this->staging->id)->call('setKindFilter', 'wordpress')
            ->assertData('rows', [])->assertData('typeLabel', 'WordPress')->assertData('scopeServer.name', 'staging')
            ->assertPageSays(["t('in :type apps'", "t('on :server'"]);
    }

    #[Test]
    public function a_menu_of_many_servers_can_be_searched_and_a_short_one_has_no_field(): void
    {
        // The menu has its field past FILTER_SEARCH_FROM (8) choices: a name and a host to find one by.
        TestableScreen::open(Apps::class)->call('loadApps')
            ->assertData('serverOptions', fn (array $o) => count($o) === 3)
            ->assertPageSays(['FILTER_SEARCH_FROM = 8', "t('Find a :what…'", "t('Nothing by that name.')"]);

        foreach (range(3, 9) as $n) {
            $this->server(['name' => 'edge-'.$n, 'url' => 'https://edge-'.$n.'.example.com']);
        }
        \CipiGui\Support\Panel::flush();

        TestableScreen::open(Apps::class)->call('loadApps')
            ->assertData('serverOptions', fn (array $o) => count($o) === 10)
            ->assertListed('serverOptions', ['label' => 'edge-9', 'hint' => 'edge-9.example.com'])
            ->assertData('typeOptions', fn (array $o) => count($o) <= 8);
    }

    #[Test]
    public function the_databases_filters_are_menus_too(): void
    {
        TestableScreen::open(Databases::class)->call('loadDatabases')
            ->assertPageSays(['<FilterMenu name="Server"', '<FilterMenu name="Engine"'])
            ->assertListed('engineOptions', ['value' => 'pgsql', 'label' => 'PostgreSQL'])
            ->call('setEngineFilter', 'pgsql')
            ->assertSet('engineFilter', 'pgsql')
            ->assertListed('rows', ['name' => 'legacy', 'engine' => 'pgsql'])
            ->assertNotListed('rows', ['server_id' => $this->production->id, 'engine' => 'mariadb', 'name' => 'shop']);
    }

    #[Test]
    public function integrations_is_a_page_of_its_own_under_connections(): void
    {
        $this->cloudflare();

        // Since 4.17.0 the sidebar has one entry for both — Connections — and Integrations is reached from its section column.
        TestableScreen::open(Nav::class)
            ->assertSeeInOrder(['Infrastructure', 'Cloudflare', 'Panel', 'Connections', 'Team', 'Settings'])
            ->assertNotListed('links', ['href' => route('cipi-gui.integrations')]);

        $screen = $this->screenOf($this->get(route('cipi-gui.integrations')), 'integrations');
        $this->assertSame('all', $screen['data']['category']);
        $this->assertSame(['Clouds and servers', 'Domains and DNS', 'Object storage', 'Email', 'Monitoring and errors', 'Security', 'Code'], array_values(array_slice($screen['data']['sectionNav']['sections']['Integrations'], 1)));
        $this->assertArrayHasKey('connector-accounts', $screen['children'], 'the page mounts the list of integrations');
        TestableScreen::open(ConnectorAccounts::class, ['category' => 'all'])->assertSee('Hetzner')->assertSee('Postmark')->assertSee('Aikido');

        $settings = $this->screenOf($this->get(route('cipi-gui.settings')), 'settings');
        $this->assertSame(route('cipi-gui.integrations'), $settings['data']['urls']['integrations']);
    }

    #[Test]
    public function a_group_of_integrations_is_the_same_page_shorter(): void
    {
        $this->assertSame('email', $this->screenOf($this->get(route('cipi-gui.integrations', ['category' => 'email'])), 'integrations')['data']['category']);
        TestableScreen::open(ConnectorAccounts::class, ['category' => 'email'])
            ->assertSee('Postmark')->assertSee('Mailgun')->assertSee('Resend')->assertSee('Brevo')
            ->assertDontSee('Hetzner')->assertDontSee('Aikido')->assertDontSee('Porkbun');

        TestableScreen::open(ConnectorAccounts::class, ['category' => 'security'])
            ->assertSee('Aikido')->assertSee('Hackly')->assertDontSee('Postmark');

        TestableScreen::open(ConnectorAccounts::class, ['category' => 'code'])
            ->assertSee('hub.web.ap.it')->assertDontSee('Aikido');

        // What a person hosts of their own is in the group of what it does.
        foreach (['cloud' => 'mario.web.ap.it', 'email' => 'newsletter.web.ap.it', 'monitoring' => 'indiestats.web.ap.it'] as $category => $own) {
            TestableScreen::open(ConnectorAccounts::class, ['category' => $category])->assertSee($own)->assertDontSee('hub.web.ap.it');
        }

        // A group that does not exist is the whole list, not an empty page.
        TestableScreen::query(['category' => 'crm'])->test(Integrations::class)
            ->assertSet('category', 'all');
        $this->assertSame('all', $this->screenOf($this->get(route('cipi-gui.integrations', ['category' => 'crm'])), 'integrations')['data']['category']);
    }

    #[Test]
    public function connections_and_integrations_share_a_section_column(): void
    {
        $this->cloudflare();

        $nav = ConnectionsNav::for(ConnectionsNav::SERVERS);
        $this->assertSame(['Connections', 'Integrations'], array_keys($nav['sections']));
        $this->assertSame(['all', 'cloud', 'dns', 'storage', 'email', 'monitoring', 'security', 'code'], array_keys($nav['sections']['Integrations']));
        $this->assertSame(2, $nav['counts']['servers']);
        $this->assertSame(1, $nav['counts']['all']);
        $this->assertSame(1, $nav['counts']['dns']);
        $this->assertSame(1, $nav['counts']['storage'], 'Cloudflare is also where R2 is');
        $this->assertSame(0, $nav['counts']['email']);

        TestableScreen::open(Servers::class)
            ->assertData('sectionNav.sections.Integrations.dns', 'Domains and DNS')
            ->assertData('sectionNav.activeTab', 'servers')
            ->assertData('sectionNav.links.dns', route('cipi-gui.integrations', ['category' => 'dns']))
            ->assertData('sectionNav.backHref', route('cipi-gui.dashboard'));

        $nav = $this->screenOf($this->get(route('cipi-gui.integrations', ['category' => 'dns'])), 'integrations')['data']['sectionNav'];
        $this->assertSame('dns', $nav['activeTab']);
        $this->assertSame(['servers' => 'Servers'], $nav['sections']['Connections']);
        $this->assertSame(route('cipi-gui.servers'), $nav['links']['servers']);
    }

    #[Test]
    public function a_section_column_entry_with_a_page_is_a_link_and_the_others_still_pick_a_tab(): void
    {
        // The column draws an entry with a link as a link (a page of its own), any other as a tab of the page.
        $source = \CipiGui\Screens\Testing\PageSource::of('servers');
        $this->assertStringContainsString('return links[tab] ? (', $source);
        $this->assertStringContainsString('data-section-link={tab}', $source);

        // Every list of Connections and Integrations has a page; the lists of a Cloudflare account are tabs of its page.
        TestableScreen::open(Servers::class)->assertData('sectionNav.links', fn (array $l) => array_keys($l) === ['servers', 'all', 'cloud', 'dns', 'storage', 'email', 'monitoring', 'security', 'code']);
        TestableScreen::open(Infrastructure::class, ['connector' => 'cloudflare'])->assertData('sectionNav', fn (array $n) => ! isset($n['links']));
    }

    #[Test]
    public function an_integration_page_has_a_section_column_for_its_lists_and_a_menu_for_its_accounts(): void
    {
        $this->cloudflare();

        TestableScreen::open(Infrastructure::class, ['connector' => 'cloudflare'])
            ->assertData('sectionNav.sections.Cloudflare', fn (array $l) => array_keys($l) === ['zones', 'workers', 'pages', 'r2', 'tunnels'])
            ->assertData('sectionNav.backHref', route('cipi-gui.integrations'))
            ->assertPageSays(['setTab', '{d.accountOptions.length > 1 && <FilterMenu name="Account"'])
            ->assertData('accountOptions', fn (array $o) => count($o) === 1)
            ->call('setTab', 'workers')
            ->assertSet('tab', 'workers')
            ->call('setTab', 'records') // a list opened from a row is not an entry of the column
            ->assertSet('tab', 'workers');

        $second = $this->cloudflare('Agency clients');

        TestableScreen::open(Infrastructure::class, ['connector' => 'cloudflare'])
            ->assertData('accountOptions', fn (array $o) => count($o) === 2)
            ->assertListed('accountOptions', ['value' => $second->uuid, 'label' => 'Agency clients'])
            ->assertData('current.name', 'Acme')
            ->call('useAccount', $second->uuid)
            ->assertSet('account', $second->uuid)
            ->assertData('current.name', 'Agency clients');
    }

    #[Test]
    public function integrations_are_for_admins_only(): void
    {
        $this->actingAs($this->member());

        $this->get(route('cipi-gui.integrations'))->assertForbidden();
        TestableScreen::open(Nav::class)->assertDontSee('Integrations');
        $this->assertArrayNotHasKey('integrations', $this->screenOf($this->get(route('cipi-gui.settings')), 'settings')['data']['urls'] ?? []);
    }

    #[Test]
    public function every_table_of_the_panel_says_how_it_answers_a_narrow_screen(): void
    {
        $views = dirname(__DIR__, 2).'/resources/views';
        $bare = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($views, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            preg_match_all('/<table\b[^>]*>/', file_get_contents($file->getPathname()), $tables);
            foreach ($tables[0] as $tag) {
                // Fits, stacks, or is one that scrolls on purpose (a matrix, a log).
                if (! preg_match('/table-(fit|stack)|data-table-scrolls/', $tag)) {
                    $bare[] = str_replace($views.'/', '', $file->getPathname()).': '.$tag;
                }
            }
        }

        $this->assertSame([], $bare, 'a table with neither .table-fit nor .table-stack is cut on a phone: give it one, or data-table-scrolls when scrolling is meant');
    }
}
