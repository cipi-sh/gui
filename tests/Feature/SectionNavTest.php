<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\AppDetail;
use CipiGui\Screens\ServerManage;
use CipiGui\Support\Sections;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * 4.14.0: a server's and an app's sections in a grouped column (a drawer
 * where it has no room), not a row of tabs that scrolls sideways.
 */
class SectionNavTest extends TestCase
{
    /** GET /api/apps/shop: a Laravel app on Octane, the one with every section. */
    private array $shop = ['app' => 'shop', 'user' => 'shop', 'domain' => 'shop.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'octane' => 'frankenphp', 'aliases' => ['www.shop.example.com'], 'redirects' => [], 'proxies' => [], 'repository' => 'git@github.com:acme/shop.git', 'branch' => 'main', 'env' => 'production'];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $path === '/api/apps/shop' && $request->method() === 'GET' => Http::response(['data' => $this->shop]),
                $path === '/api/php' => Http::response(['data' => ['default' => '8.5', 'versions' => [['version' => '8.5']]]]),
                default => Http::response(['data' => []]),
            };
        });

        $this->actingAs($this->admin());
    }

    #[Test]
    public function tabs_are_grouped_in_each_groups_order_and_one_in_no_group_goes_under_more(): void
    {
        $this->assertSame(
            ['A' => ['b' => 'B', 'a' => 'A'], 'More' => ['z' => 'Z']],
            Sections::group(['a' => 'A', 'b' => 'B', 'z' => 'Z'], ['A' => ['b', 'a', 'missing'], 'Empty' => ['gone']]),
        );
        $this->assertSame(['A' => ['a' => 'A']], Sections::group(['a' => 'A'], ['A' => ['a']]), 'no "More" when every tab has a group');
    }

    #[Test]
    public function every_tab_of_a_server_and_of_an_app_is_in_exactly_one_group(): void
    {
        $server = array_merge(...array_values(ServerManage::TAB_GROUPS));
        $this->assertEqualsCanonicalizing(array_keys(ServerManage::TABS), $server);
        $this->assertSame(count($server), count(array_unique($server)));

        $this->server();
        $app = array_merge(...array_values(AppDetail::TAB_GROUPS));
        $tabs = TestableScreen::open(AppDetail::class, ['name' => 'shop'])->instance()->tabs();
        // Every tab of the app is in a group; the groups have no other tab than the WordPress one (Cipi 6),
        // which a WordPress or a custom PHP app has and this Laravel app does not.
        $this->assertSame([], array_values(array_diff(array_keys($tabs), $app)));
        $this->assertSame(['wordpress'], array_values(array_diff($app, array_keys($tabs))));
        $this->assertSame(count($app), count(array_unique($app)));
    }

    #[Test]
    public function the_server_page_has_the_column_and_the_drawer_with_a_way_back(): void
    {
        $server = $this->server();
        session(['cipi_gui_server_id' => $server->id]);

        TestableScreen::query(['tab' => 'firewall'])->test(ServerManage::class, ['serverId' => $server->id])
            ->assertData('sectionNav.ariaLabel', 'Server sections')
            ->assertData('sectionNav.sections', fn (array $groups) => isset($groups['Security']['firewall']))
            ->assertData('sectionNav.activeTab', 'firewall')
            ->assertData('sectionNav.backHref', route('cipi-gui.dashboard'))
            ->assertPageSays(['setTab', 'SectionNav'])
            ->call('setTab', 'zt')
            ->assertSet('activeTab', 'zt');
    }

    #[Test]
    public function without_a_server_there_is_no_column_so_the_sidebar_keeps_its_labels(): void
    {
        TestableScreen::open(ServerManage::class)
            ->assertPageSays('No server selected')
            ->assertDontSee('section-nav');
    }

    #[Test]
    public function the_app_page_groups_its_sections_and_keeps_the_domain_count(): void
    {
        $server = $this->server();
        session(['cipi_gui_server_id' => $server->id]);

        TestableScreen::open(AppDetail::class, ['name' => 'shop'])
            ->assertData('sectionNav.ariaLabel', 'App sections')
            ->assertPageSays(['Tools', 'setTab'])
            ->assertData('sectionNav.counts.domains', 2)
            ->assertData('sectionNav.backHref', route('cipi-gui.apps', ['server' => $server->publicId()]));
    }
}
