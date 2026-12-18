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
        $page = TestableScreen::open(Apps::class)->call('loadApps')
            ->assertSee('data-filter-menu="server"')
            ->assertSee('data-filter-menu="type"')
            ->assertDontSee('class="segmented"')
            ->assertSeeInOrder(['All types', 'Laravel', 'Laravel Rust', 'Symfony', 'WordPress', 'Node', 'Custom PHP']);

        foreach (['all', 'laravel', 'laravel-rust', 'symfony', 'wordpress', 'node', 'custom'] as $type) {
            $page->assertSee('data-filter-option="'.$type.'"')->assertSee('wire:click="setKindFilter(\''.$type.'\')"');
        }

        // One app of each: a WordPress or a Symfony is no longer counted with the custom ones, a Laravel Rust with the Node ones.
        $counts = collect($page->viewData('typeOptions'))->pluck('count', 'value')->all();
        $this->assertSame(['all' => 6, 'laravel' => 1, 'laravel-rust' => 1, 'laravel-go' => 0, 'symfony' => 1, 'wordpress' => 1, 'node' => 1, 'custom' => 1], $counts);

        $servers = collect($page->viewData('serverOptions'));
        $this->assertSame([0, $this->production->id, $this->staging->id], $servers->pluck('value')->all());
        $this->assertSame([6, 4, 2], $servers->pluck('count')->all());
        $this->assertSame('staging.example.com', $servers->last()['hint']);
    }

    #[Test]
    public function a_type_shows_the_apps_made_as_it_and_no_other(): void
    {
        $only = fn (string $type, string $name) => TestableScreen::open(Apps::class)->call('loadApps')->call('setKindFilter', $type)
            ->assertSet('kindFilter', $type)
            ->assertSee($name.'.example.com')
            ->assertSee('1 of 6 apps');

        $only('custom', 'legacy')->assertDontSee('blog.example.com')->assertDontSee('api.example.com');
        $only('wordpress', 'blog')->assertDontSee('legacy.example.com');
        $only('symfony', 'api')->assertDontSee('blog.example.com');
        $only('node', 'front')->assertDontSee('fast.example.com');
        $only('laravel-rust', 'fast')->assertDontSee('front.example.com');
        $only('laravel', 'shop')->assertDontSee('fast.example.com');
    }

    #[Test]
    public function the_type_is_kept_in_the_url_and_an_unknown_one_is_no_filter(): void
    {
        TestableScreen::query(['type' => 'symfony'])->test(Apps::class)->call('loadApps')
            ->assertSet('kindFilter', 'symfony')
            ->assertSee('api.example.com')->assertDontSee('shop.example.com')
            ->assertSee('aria-label="Type: Symfony"')
            ->call('setKindFilter', 'drupal')
            ->assertSet('kindFilter', 'all')
            ->assertSee('shop.example.com');

        // A type nothing was made as says so, by its name.
        TestableScreen::open(Apps::class)->call('loadApps')->call('setScope', $this->staging->id)->call('setKindFilter', 'wordpress')
            ->assertSee('in WordPress apps')->assertSee('on staging');
    }

    #[Test]
    public function a_menu_of_many_servers_can_be_searched_and_a_short_one_has_no_field(): void
    {
        TestableScreen::open(Apps::class)->call('loadApps')
            ->assertDontSee('placeholder="Find a server…"')
            ->assertDontSee('placeholder="Find a type…"');

        foreach (range(3, 9) as $n) {
            $this->server(['name' => 'edge-'.$n, 'url' => 'https://edge-'.$n.'.example.com']);
        }
        \CipiGui\Support\Panel::flush();

        TestableScreen::open(Apps::class)->call('loadApps')
            ->assertSee('placeholder="Find a server…"')
            ->assertSee('data-search="edge-9 edge-9.example.com"')
            ->assertSee('Nothing by that name.')
            ->assertDontSee('placeholder="Find a type…"');
    }

    #[Test]
    public function the_databases_filters_are_menus_too(): void
    {
        TestableScreen::open(Databases::class)->call('loadDatabases')
            ->assertSee('data-filter-menu="server"')
            ->assertSee('data-filter-menu="engine"')
            ->assertSee('data-filter-option="pgsql"')
            ->assertDontSee('class="segmented"')
            ->call('setEngineFilter', 'pgsql')
            ->assertSee('aria-label="Engine: PostgreSQL"')
            ->assertSee('legacy')
            ->assertDontSee('wire:key="db-'.$this->production->id.'-mariadb-shop"');
    }

    #[Test]
    public function integrations_is_a_page_of_its_own_under_connections(): void
    {
        $this->cloudflare();

        // Since 4.17.0 the sidebar has one entry for both — Connections — and Integrations is reached from its section column.
        TestableScreen::open(Nav::class)
            ->assertSeeInOrder(['Infrastructure', 'Cloudflare', 'Panel', 'Connections', 'Team', 'Settings'])
            ->assertDontSee('href="'.route('cipi-gui.integrations').'"');

        $this->get(route('cipi-gui.integrations'))->assertOk()
            ->assertSee('data-integrations="all"', false)
            ->assertSee('data-connectors', false)
            ->assertSeeInOrder(['Clouds and servers', 'Domains and DNS', 'Object storage', 'Email', 'Monitoring and errors', 'Security'])
            ->assertSee('Hetzner')->assertSee('Postmark')->assertSee('Aikido');

        $this->get(route('cipi-gui.settings'))->assertOk()
            ->assertDontSee('data-connectors', false)
            ->assertSee('data-settings-integrations', false)
            ->assertSee('href="'.route('cipi-gui.integrations').'"', false);
    }

    #[Test]
    public function a_group_of_integrations_is_the_same_page_shorter(): void
    {
        $this->get(route('cipi-gui.integrations', ['category' => 'email']))->assertOk()
            ->assertSee('data-integrations="email"', false)
            ->assertSee('Postmark')->assertSee('Mailgun')->assertSee('Resend')
            ->assertDontSee('Hetzner')->assertDontSee('Aikido')->assertDontSee('Porkbun');

        TestableScreen::open(ConnectorAccounts::class, ['category' => 'security'])
            ->assertSee('Aikido')->assertSee('Hackly')->assertDontSee('Postmark');

        // A group that does not exist is the whole list, not an empty page.
        TestableScreen::query(['category' => 'crm'])->test(Integrations::class)
            ->assertSet('category', 'all');
        $this->get(route('cipi-gui.integrations', ['category' => 'crm']))->assertOk()->assertSee('data-integrations="all"', false)->assertSee('Hetzner');
    }

    #[Test]
    public function connections_and_integrations_share_a_section_column(): void
    {
        $this->cloudflare();

        $nav = ConnectionsNav::for(ConnectionsNav::SERVERS);
        $this->assertSame(['Connections', 'Integrations'], array_keys($nav['sections']));
        $this->assertSame(['all', 'cloud', 'dns', 'storage', 'email', 'monitoring', 'security'], array_keys($nav['sections']['Integrations']));
        $this->assertSame(2, $nav['counts']['servers']);
        $this->assertSame(1, $nav['counts']['all']);
        $this->assertSame(1, $nav['counts']['dns']);
        $this->assertSame(1, $nav['counts']['storage'], 'Cloudflare is also where R2 is');
        $this->assertSame(0, $nav['counts']['email']);

        TestableScreen::open(Servers::class)
            ->assertSee('class="section-layout"')
            ->assertSee('<p class="nav-section">Integrations</p>')
            ->assertSee('data-section-link="servers"')
            ->assertSee('href="'.route('cipi-gui.integrations', ['category' => 'dns']).'"')
            ->assertSee('href="'.route('cipi-gui.dashboard').'" class="section-nav-back"');

        $this->get(route('cipi-gui.integrations', ['category' => 'dns']))->assertOk()
            ->assertSee('<p class="nav-section">Connections</p>', false)
            ->assertSee('href="'.route('cipi-gui.servers').'"', false)
            ->assertSee('data-section-link="dns"', false);
    }

    #[Test]
    public function a_section_column_entry_with_a_page_is_a_link_and_the_others_still_pick_a_tab(): void
    {
        $html = view('cipi-gui::partials.section-nav', [
            'sections' => ['Here' => ['one' => 'One', 'two' => 'Two']],
            'activeTab' => 'two', 'counts' => [], 'links' => ['one' => 'https://panel.test/one'],
            'backHref' => 'https://panel.test', 'backLabel' => 'Back', 'ariaLabel' => 'Here',
        ])->render();

        $this->assertStringContainsString('href="https://panel.test/one"', $html);
        $this->assertStringContainsString('data-section-link="one"', $html);
        $this->assertStringContainsString("wire:click=\"setTab('two')\"", $html);
        $this->assertStringNotContainsString("setTab('one')", $html);
    }

    #[Test]
    public function an_integration_page_has_a_section_column_for_its_lists_and_a_menu_for_its_accounts(): void
    {
        $this->cloudflare();

        TestableScreen::open(Infrastructure::class, ['connector' => 'cloudflare'])
            ->assertSee('class="section-layout"')
            ->assertSee('href="'.route('cipi-gui.integrations').'" class="section-nav-back"')
            ->assertSee("wire:click=\"setTab('workers')\"")
            ->assertDontSee('class="tabs"')
            ->assertDontSee('data-filter-menu="account"')
            ->assertSee('href="'.route('cipi-gui.integrations', ['category' => 'dns']).'"')
            ->call('setTab', 'workers')
            ->assertSet('tab', 'workers')
            ->call('setTab', 'records') // a list opened from a row is not an entry of the column
            ->assertSet('tab', 'workers');

        $second = $this->cloudflare('Agency clients');

        TestableScreen::open(Infrastructure::class, ['connector' => 'cloudflare'])
            ->assertSee('data-filter-menu="account"')
            ->assertSee('data-filter-option="'.$second->uuid.'"')
            ->assertSee('aria-label="Account: Acme"')
            ->call('useAccount', $second->uuid)
            ->assertSet('account', $second->uuid)
            ->assertSee('aria-label="Account: Agency clients"');
    }

    #[Test]
    public function integrations_are_for_admins_only(): void
    {
        $this->actingAs($this->member());

        $this->get(route('cipi-gui.integrations'))->assertForbidden();
        TestableScreen::open(Nav::class)->assertDontSee('Integrations');
        $this->get(route('cipi-gui.settings'))->assertOk()->assertDontSee('data-settings-integrations', false);
    }

    #[Test]
    public function tables_fit_their_room_and_the_menus_stay_on_the_screen(): void
    {
        TestableScreen::open(Apps::class)->call('loadApps')
            ->assertSee('class="table-fit" data-apps-table')
            ->assertSee('data-app-compact')
            ->assertSee('class="badge badge-neutral badge-clip" title="Only the apps on staging"')
            ->assertSee('<th class="at-xl">Database</th>');

        TestableScreen::open(Databases::class)->call('loadDatabases')
            ->assertSee('class="table-stack" data-databases-table')
            ->assertSee('data-db-compact');

        TestableScreen::open(Servers::class)->assertSee('data-servers-table');

        // The layout places the menus; the stylesheet has the widths a table answers to.
        $this->get(route('cipi-gui.apps'))->assertOk()->assertSee("const MENUS = '.dropdown-menu, .filter-menu-panel, .server-switch-menu'", false);

        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/cipi-gui.css');
        // By width until the table is measured; under the narrowest width, by width alone.
        foreach (['69.99rem' => 'at-xl', '57.99rem' => 'at-lg', '45.99rem' => 'at-md'] as $width => $class) {
            $this->assertStringContainsString('@container tbl (max-width: '.$width.') { .table-scroll:not(.measured) .'.$class.' { display: none !important; }', $css);
        }
        $this->assertMatchesRegularExpression('/@container tbl \(max-width: 33\.99rem\) \{\s*:is\(\.at-xl, \.at-lg, \.at-md, \.at-sm\) \{ display: none !important; \}/', $css);
        $this->assertStringContainsString('container: tbl / inline-size', $css);
        // …and what a width cannot know — how wide these columns are, with these values — is measured in the browser.
        $this->assertStringContainsString('.table-scroll:is(.drop-1, .drop-2, .drop-3, .drop-4) .at-xl { display: none !important; }', $css);
        $this->get(route('cipi-gui.apps'))->assertSee("const DROPS = ['drop-1', 'drop-2', 'drop-3', 'drop-4'];", false)
            ->assertSee('class="cipi-gui-sidebar hidden lg:flex"', false);
        $this->assertStringContainsString('table.table-stack > thead { display: none; }', $css);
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
