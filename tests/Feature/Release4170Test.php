<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Livewire\Apps;
use CipiGui\Livewire\Nav;
use CipiGui\Models\CipiServer;
use CipiGui\Services\Access;
use CipiGui\Support\Theme;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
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

    private function row(CipiServer $server, string $app): string
    {
        return 'wire:key="app-'.$server->id.'-'.$app.'"';
    }

    #[Test]
    public function the_version_is_4_17_0(): void
    {
        $this->assertTrue(version_compare(Theme::VERSION, '4.17.0', '>='));
    }

    #[Test]
    public function the_previews_of_a_branch_are_rows_of_their_app(): void
    {
        $page = Livewire::test(Apps::class)->call('loadApps');

        // An app, then its previews by branch; the shop of another server has none of them.
        $rows = collect($page->viewData('visibleApps'));
        $this->assertSame(['blog', 'shop', 'shopfx7asfy', 'shopfixcart', 'shop', 'zeta'], $rows->pluck('app')->all());
        $this->assertSame([false, false, true, true, false, false], $rows->pluck('nested')->all());
        $this->assertSame([false, true, false, false, false, false], $rows->pluck('has_nested')->all());
        $this->assertSame([false, false, false, true, false, false], $rows->pluck('nested_last')->all());
        $this->assertSame($this->staging->id, $rows[4]['server_id']);

        $page->assertSeeHtml('data-app-nested="shop"')
            ->assertSeeHtml('class="row-link row-link-branch"')
            ->assertSeeHtml('<span class="tree-elbow" aria-hidden="true"></span>')
            ->assertSee('feature/x')->assertSee('fix/cart')
            ->assertSee('shop-feature-x-7asfy.example.com')
            ->assertSeeHtml('data-app-preview-of="shop"')
            // Each is still an app with its page.
            ->assertSeeHtml('href="'.route('cipi-gui.apps.show', ['name' => 'shopfx7asfy', 'server' => $this->production->id]).'"');
    }

    #[Test]
    public function apps_are_what_is_counted(): void
    {
        $page = Livewire::test(Apps::class)->call('loadApps')
            ->assertSee('4 of 4 apps')->assertSee('on 2 servers')
            ->assertSeeHtml('data-apps-previews')->assertSee('2 previews of a branch');

        $this->assertSame(4, $page->viewData('visibleCount'));
        $this->assertSame(2, $page->viewData('visiblePreviews'));

        $types = collect($page->viewData('typeOptions'))->pluck('count', 'value')->all();
        $this->assertSame(['all' => 4, 'laravel' => 2, 'laravel-rust' => 0, 'laravel-go' => 0, 'symfony' => 0, 'wordpress' => 2, 'node' => 0, 'custom' => 0], $types);
        $this->assertSame([4, 2, 2], collect($page->viewData('serverOptions'))->pluck('count')->all());

        // One server: its apps, and the previews under them.
        $page->call('setScope', $this->production->id)
            ->assertSee('2 of 2 apps')->assertSee('2 previews of a branch')
            ->call('setScope', $this->staging->id)
            ->assertSee('2 of 2 apps')->assertDontSeeHtml('data-apps-previews');
    }

    #[Test]
    public function a_preview_whose_app_is_not_in_the_list_is_a_row_of_its_own(): void
    {
        // The server no longer has the app.
        Livewire::test(Apps::class)->call('loadApps')
            ->assertSeeHtml($this->row($this->staging, 'zeta'))
            ->assertSeeHtml('data-app-preview-of="gone"')
            ->assertDontSeeHtml('data-app-nested="gone"');

        // The user may see the preview, and not the app it is of.
        $this->actingAs($member = $this->member());
        Access::replaceGrants($member->id, [], [$this->production->id => ['shopfx7asfy' => ['view']]]);

        Livewire::test(Apps::class)->call('loadApps')
            ->assertSeeHtml($this->row($this->production, 'shopfx7asfy'))
            ->assertDontSeeHtml($this->row($this->production, 'shop'))
            ->assertSeeHtml('data-app-preview-of="shop"')
            ->assertDontSeeHtml('data-app-nested="shop"')
            ->assertSee('1 of 1 apps')
            ->assertDontSeeHtml('data-apps-previews');
    }

    #[Test]
    public function a_search_finds_a_preview_under_its_app_and_an_app_with_its_previews(): void
    {
        $page = Livewire::test(Apps::class)->call('loadApps');

        // By its branch: the preview, under its app — which the search did not name.
        $page->set('search', 'feature/x')
            ->assertSeeHtml($this->row($this->production, 'shop'))
            ->assertSeeHtml($this->row($this->production, 'shopfx7asfy'))
            ->assertDontSeeHtml($this->row($this->production, 'shopfixcart'))
            ->assertDontSeeHtml($this->row($this->staging, 'shop'))
            ->assertSee('1 of 4 apps')->assertSee('1 preview of a branch');

        // The app: its previews come with it.
        $page->set('search', 'shop.example.com')
            ->assertSeeHtml($this->row($this->production, 'shopfx7asfy'))
            ->assertSeeHtml($this->row($this->production, 'shopfixcart'))
            ->assertDontSeeHtml($this->row($this->staging, 'shop'))
            ->assertSee('1 of 4 apps')->assertSee('2 previews of a branch');

        $page->set('search', 'blog')
            ->assertSeeHtml($this->row($this->production, 'blog'))
            ->assertDontSeeHtml($this->row($this->production, 'shop'))
            ->assertDontSeeHtml('data-apps-previews');
    }

    #[Test]
    public function a_type_is_the_apps_and_its_previews_follow_it(): void
    {
        $page = Livewire::test(Apps::class)->call('loadApps');

        $page->call('setKindFilter', 'wordpress')
            ->assertSeeHtml($this->row($this->production, 'blog'))
            ->assertSeeHtml($this->row($this->staging, 'zeta'))
            ->assertDontSeeHtml($this->row($this->production, 'shop'))
            ->assertDontSeeHtml($this->row($this->production, 'shopfx7asfy'))
            ->assertSee('2 of 4 apps');

        $page->call('setKindFilter', 'laravel')
            ->assertSeeHtml($this->row($this->production, 'shop'))
            ->assertSeeHtml($this->row($this->production, 'shopfx7asfy'))
            ->assertSeeHtml($this->row($this->staging, 'shop'))
            ->assertDontSeeHtml($this->row($this->production, 'blog'))
            ->assertSee('2 of 4 apps')->assertSee('2 previews of a branch');
    }

    #[Test]
    public function the_sidebar_has_one_entry_for_connections_and_integrations(): void
    {
        $connections = 'href="'.route('cipi-gui.servers').'" wire:key="nav-'.route('cipi-gui.servers').'" class="nav-link active"';

        Livewire::test(Nav::class)
            ->assertSeeInOrder(['Panel', 'Connections', 'Team', 'Settings'])
            ->assertDontSee('Integrations')
            ->assertDontSeeHtml('href="'.route('cipi-gui.integrations').'"')
            ->assertDontSeeHtml($connections)
            // The Integrations page is under it: the entry is the current one there too.
            ->set('routeName', 'cipi-gui.integrations')
            ->dispatch('servers-changed')
            ->assertSeeHtml($connections)
            ->set('routeName', 'cipi-gui.servers')
            ->dispatch('servers-changed')
            ->assertSeeHtml($connections)
            ->set('routeName', 'cipi-gui.team')
            ->dispatch('servers-changed')
            ->assertDontSeeHtml($connections);

        // The page itself: reached from the section column of Connections, and it says where it is.
        $this->get(route('cipi-gui.integrations'))->assertOk()
            ->assertSee($connections, false)
            ->assertSee('<p class="nav-section">Connections</p>', false)
            ->assertSee('data-section-link="servers"', false)
            ->assertSee('<a href="'.route('cipi-gui.servers').'">Connections</a>', false);

        $this->get(route('cipi-gui.servers'))->assertOk()
            ->assertSee($connections, false)
            ->assertSee('href="'.route('cipi-gui.integrations').'"', false)
            ->assertSee('data-section-link="all"', false);
    }
}
