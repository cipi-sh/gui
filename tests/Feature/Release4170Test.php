<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\Apps;
use CipiGui\Screens\Nav;
use CipiGui\Models\CipiServer;
use CipiGui\Services\Access;
use CipiGui\Support\Theme;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * 4.17.0: in the list of apps the previews of a branch are rows of the app
 * they are of, not apps of their own; and the sidebar has one entry for what
 * the panel is connected to — Connections — from which Integrations is reached.
 */
class Release4170Test extends TestCase
{
    private CipiServer $production;

    private CipiServer $staging;

    protected function setUp(): void
    {
        parent::setUp();

        $app = fn (string $name, array $extra = []) => $extra + ['app' => $name, 'domain' => $name.'.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'custom' => false, 'aliases' => [],
            'repository' => 'git@github.com:acme/'.$name.'.git', 'branch' => 'main'];
        $preview = fn (string $name, string $of, string $branch, array $extra = []) => $app($name, $extra + ['repository' => 'git@github.com:acme/'.$of.'.git', 'branch' => $branch, 'env' => 'preview', 'preview_of' => $of]);

        Http::fake(function (Request $request) use ($app, $preview) {
            $host = parse_url($request->url(), PHP_URL_HOST);
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $path === '/api/apps' && $request->method() === 'GET' => Http::response(['data' => $host === 'staging.example.com'
                    ? [
                        // Another shop, with no previews; and a preview whose app this server no longer has.
                        $app('shop', ['domain' => 'shop.staging.example.com']),
                        $preview('zeta', 'gone', 'wip', ['custom' => true, 'framework' => 'wordpress']),
                    ]
                    : [
                        $app('shop'),
                        $preview('shopfx7asfy', 'shop', 'feature/x', ['domain' => 'shop-feature-x-7asfy.example.com']),
                        $preview('shopfixcart', 'shop', 'fix/cart', ['domain' => 'shop-fix-cart-k2p9q.example.com']),
                        $app('blog', ['custom' => true, 'framework' => 'wordpress']),
                    ]]),
                default => Http::response(['data' => []]),
            };
        });

        $this->production = $this->server();
        $this->staging = $this->server(['name' => 'staging', 'url' => 'https://staging.example.com']);
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->production->id]);
    }

    /** A row of the list: an app of a server (its UUID). @return array{server_id: string, app: string} */
    private function row(CipiServer $server, string $app): array
    {
        return ['server_id' => $server->publicId(), 'app' => $app];
    }

    /** What the line under the list counts: apps shown of the apps there, and the previews of a branch under them. */
    private function counted(TestableScreen $page, int $shown, int $of, int $previews): TestableScreen
    {
        return $page->assertData('visibleCount', $shown)->assertData('scopedCount', $of)->assertData('visiblePreviews', $previews);
    }

    #[Test]
    public function the_version_is_4_17_0(): void
    {
        $this->assertTrue(version_compare(Theme::VERSION, '4.17.0', '>='));
    }

    #[Test]
    public function the_previews_of_a_branch_are_rows_of_their_app(): void
    {
        $page = TestableScreen::open(Apps::class)->call('loadApps');

        // An app, then its previews by branch; the shop of another server has none of them.
        $rows = collect($page->viewData('rows'));
        $this->assertSame(['blog', 'shop', 'shopfx7asfy', 'shopfixcart', 'shop', 'zeta'], $rows->pluck('app')->all());
        $this->assertSame([false, false, true, true, false, false], $rows->pluck('nested')->all());
        $this->assertSame([false, true, false, false, false, false], $rows->pluck('has_nested')->all());
        $this->assertSame([false, false, false, true, false, false], $rows->pluck('nested_last')->all());
        $this->assertSame($this->staging->publicId(), $rows[4]['server_id']);

        $page->assertListed('rows', ['app' => 'shopfx7asfy', 'preview_of' => 'shop', 'branch' => 'feature/x', 'domain' => 'shop-feature-x-7asfy.example.com'])
            ->assertListed('rows', ['app' => 'shopfixcart', 'preview_of' => 'shop', 'branch' => 'fix/cart'])
            // Each is still an app with its page; the page draws it under its app, by its branch.
            ->assertListed('rows', ['app' => 'shopfx7asfy', 'url' => route('cipi-gui.apps.show', ['name' => 'shopfx7asfy', 'server' => $this->production->publicId()])])
            ->assertPageSays(["row.nested && 'ml-5", "t(':app: the preview of a branch of :of"]);
    }

    #[Test]
    public function apps_are_what_is_counted(): void
    {
        $page = $this->counted(TestableScreen::open(Apps::class)->call('loadApps'), 4, 4, 2)
            ->assertData('servers', fn (array $servers) => count($servers) === 2)
            ->assertPageSays(["t(':visible of :total apps'", "t('on :count servers'", "':count previews of a branch'"]);

        $this->assertSame(4, $page->viewData('visibleCount'));
        $this->assertSame(2, $page->viewData('visiblePreviews'));

        $types = collect($page->viewData('typeOptions'))->pluck('count', 'value')->all();
        $this->assertSame(['all' => 4, 'laravel' => 2, 'laravel-rust' => 0, 'laravel-go' => 0, 'symfony' => 0, 'wordpress' => 2, 'node' => 0, 'custom' => 0], $types);
        $this->assertSame([4, 2, 2], collect($page->viewData('serverOptions'))->pluck('count')->all());

        // One server: its apps, and the previews under them.
        $this->counted($page->call('setScope', $this->production->id), 2, 2, 2);
        $this->counted($page->call('setScope', $this->staging->id), 2, 2, 0);
    }

    #[Test]
    public function a_preview_whose_app_is_not_in_the_list_is_a_row_of_its_own(): void
    {
        // The server no longer has the app.
        TestableScreen::open(Apps::class)->call('loadApps')
            ->assertListed('rows', $this->row($this->staging, 'zeta') + ['preview_of' => 'gone', 'nested' => false]);

        // The user may see the preview, and not the app it is of.
        $this->actingAs($member = $this->member());
        Access::replaceGrants($member->id, [], [$this->production->id => ['shopfx7asfy' => ['view']]]);

        $this->counted(TestableScreen::open(Apps::class)->call('loadApps'), 1, 1, 0)
            ->assertListed('rows', $this->row($this->production, 'shopfx7asfy') + ['preview_of' => 'shop', 'nested' => false])
            ->assertNotListed('rows', $this->row($this->production, 'shop'));
    }

    #[Test]
    public function a_search_finds_a_preview_under_its_app_and_an_app_with_its_previews(): void
    {
        $page = TestableScreen::open(Apps::class)->call('loadApps');

        // By its branch: the preview, under its app — which the search did not name.
        $this->counted($page->set('search', 'feature/x'), 1, 4, 1)
            ->assertListed('rows', $this->row($this->production, 'shop'))
            ->assertListed('rows', $this->row($this->production, 'shopfx7asfy'))
            ->assertNotListed('rows', $this->row($this->production, 'shopfixcart'))
            ->assertNotListed('rows', $this->row($this->staging, 'shop'));

        // The app: its previews come with it.
        $this->counted($page->set('search', 'shop.example.com'), 1, 4, 2)
            ->assertListed('rows', $this->row($this->production, 'shopfx7asfy'))
            ->assertListed('rows', $this->row($this->production, 'shopfixcart'))
            ->assertNotListed('rows', $this->row($this->staging, 'shop'));

        $this->counted($page->set('search', 'blog'), 1, 4, 0)
            ->assertListed('rows', $this->row($this->production, 'blog'))
            ->assertNotListed('rows', $this->row($this->production, 'shop'));
    }

    #[Test]
    public function a_type_is_the_apps_and_its_previews_follow_it(): void
    {
        $page = TestableScreen::open(Apps::class)->call('loadApps');

        $this->counted($page->call('setKindFilter', 'wordpress'), 2, 4, 0)
            ->assertListed('rows', $this->row($this->production, 'blog'))
            ->assertListed('rows', $this->row($this->staging, 'zeta'))
            ->assertNotListed('rows', $this->row($this->production, 'shop'))
            ->assertNotListed('rows', $this->row($this->production, 'shopfx7asfy'));

        $this->counted($page->call('setKindFilter', 'laravel'), 2, 4, 2)
            ->assertListed('rows', $this->row($this->production, 'shop'))
            ->assertListed('rows', $this->row($this->production, 'shopfx7asfy'))
            ->assertListed('rows', $this->row($this->staging, 'shop'))
            ->assertNotListed('rows', $this->row($this->production, 'blog'));
    }

    #[Test]
    public function the_sidebar_has_one_entry_for_connections_and_integrations(): void
    {
        $connections = ['href' => route('cipi-gui.servers'), 'label' => 'Connections'];

        TestableScreen::open(Nav::class)
            ->assertSeeInOrder(['Panel', 'Connections', 'Team', 'Settings'])
            ->assertDontSee('Integrations')
            ->assertNotListed('links', ['href' => route('cipi-gui.integrations')])
            ->assertListed('links', $connections + ['active' => false])
            // The Integrations page is under it: the entry is the current one there too.
            ->set('routeName', 'cipi-gui.integrations')
            ->dispatch('servers-changed')
            ->assertListed('links', $connections + ['active' => true])
            ->set('routeName', 'cipi-gui.servers')
            ->dispatch('servers-changed')
            ->assertListed('links', $connections + ['active' => true])
            ->set('routeName', 'cipi-gui.team')
            ->dispatch('servers-changed')
            ->assertListed('links', $connections + ['active' => false]);

        // The page itself: reached from the section column of Connections, and it says where it is.
        $props = $this->propsOf($this->get(route('cipi-gui.integrations')), 'integrations');
        $this->assertContains($connections + ['active' => true], array_map(fn (array $l) => ['href' => $l['href'] ?? null, 'label' => $l['label'] ?? null, 'active' => $l['active'] ?? null], $props['layout']['nav']['data']['links']));
        $this->assertSame(['servers' => 'Servers'], $props['screen']['data']['sectionNav']['sections']['Connections']);
        $this->assertSame(route('cipi-gui.servers'), $props['screen']['data']['sectionNav']['links']['servers']);

        $props = $this->propsOf($this->get(route('cipi-gui.servers')), 'servers');
        $this->assertContains($connections + ['active' => true], array_map(fn (array $l) => ['href' => $l['href'] ?? null, 'label' => $l['label'] ?? null, 'active' => $l['active'] ?? null], $props['layout']['nav']['data']['links']));
        $this->assertSame(route('cipi-gui.integrations'), $props['screen']['data']['sectionNav']['links']['all']);
    }
}
