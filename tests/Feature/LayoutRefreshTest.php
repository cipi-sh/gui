<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\Header;
use CipiGui\Screens\Nav;
use CipiGui\Screens\Servers;
use CipiGui\Screens\Settings;
use CipiGui\Support\Panel;
use CipiGui\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * The header (server switcher, user menu) and the sidebar are components of
 * the layout: they re-render on the events the pages dispatch after a change,
 * instead of waiting for a page reload.
 */
class LayoutRefreshTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            '*/api/status' => Http::response(['data' => ['system' => ['hostname' => 'fra1', 'cipi' => '5.8.2']]]),
            '*' => Http::response(['data' => []]),
        ]);
    }

    #[Test]
    public function adding_a_connection_tells_the_layout_and_the_switcher_lists_the_new_server(): void
    {
        Panel::set(Panel::FLEET_VIEW, '0');
        $prod = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $prod->id]);

        $header = TestableScreen::open(Header::class)
            ->assertSee('class="server-switch"')
            ->assertSee('production')->assertDontSee('staging');

        TestableScreen::open(Servers::class)
            ->call('openAdd')
            ->set('name', 'staging')->set('url', 'https://staging.example.com')->set('ip', '203.0.113.5')->set('token', 'demo-token-1234567890')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('servers-changed');

        $header->dispatch('servers-changed')->assertSee('production')->assertSee('staging');
    }

    #[Test]
    public function editing_disabling_and_removing_a_connection_tell_the_layout(): void
    {
        $this->server();
        $staging = $this->server(['name' => 'staging', 'url' => 'https://staging.example.com']);
        $this->actingAs($this->admin());

        TestableScreen::open(Servers::class)->call('openEdit', $staging->id)->set('name', 'stg')->call('save')->assertHasNoErrors()->assertDispatched('servers-changed');
        $this->assertSame('stg', $staging->fresh()->name);

        TestableScreen::open(Servers::class)->call('toggleActive', $staging->id)->assertDispatched('servers-changed');
        $this->assertFalse($staging->fresh()->is_active);

        TestableScreen::open(Servers::class)->call('confirmDelete', $staging->id)->call('deleteServer')->assertDispatched('servers-changed');
        $this->assertNull($staging->fresh());
    }

    #[Test]
    public function a_connection_test_tells_the_layout_only_when_the_servers_state_changed(): void
    {
        $server = $this->server(['last_error' => 'Connection failed: timeout']);
        $this->actingAs($this->admin());

        // Red dot → green dot.
        TestableScreen::open(Servers::class)->call('testConnection', $server->id)->assertDispatched('servers-changed');
        $this->assertNull($server->fresh()->last_error);

        // Green dot stays green: nothing to tell.
        TestableScreen::open(Servers::class)->call('testConnection', $server->id)->assertNotDispatched('servers-changed');
    }

    #[Test]
    public function the_sidebar_follows_the_servers_in_fleet_view(): void
    {
        $prod = $this->server();
        $this->actingAs($this->admin());

        $nav = TestableScreen::open(Nav::class)
            ->assertSee('Fleet')->assertSee('production')
            ->assertSee('href="'.route('cipi-gui.server-manage', ['serverId' => $prod->id]).'"');

        $staging = $this->server(['name' => 'staging', 'url' => 'https://staging.example.com']);
        $nav->dispatch('servers-changed')
            ->assertSee('staging')
            ->assertSee('href="'.route('cipi-gui.server-manage', ['serverId' => $staging->id]).'"');

        $staging->delete();
        $nav->dispatch('servers-changed')->assertDontSee('staging');
    }

    #[Test]
    public function the_active_link_is_the_page_the_nav_was_rendered_on_even_after_an_update(): void
    {
        $prod = $this->server();
        $this->actingAs($this->admin());

        // In a Livewire update request() is /livewire/update: the page is kept from mount().
        TestableScreen::open(Nav::class)->assertDontSee('aria-current="page"')
            ->set('routeName', 'cipi-gui.apps.show')
            ->dispatch('servers-changed')
            ->assertSee('aria-current="page"');

        $this->get('/server/'.$prod->id)->assertOk()->assertSee('aria-current="page"');

        TestableScreen::open(Nav::class, ['mobile' => true])->assertSee('x-on:click="mobileNavOpen = false"');
        TestableScreen::open(Nav::class)->assertDontSee('x-on:click="mobileNavOpen = false"');
    }

    #[Test]
    public function saving_the_profile_tells_the_header_which_shows_the_new_name(): void
    {
        $this->server();
        $this->actingAs($this->admin());

        $header = TestableScreen::open(Header::class)->assertSee('Admin')->assertSee('<span class="avatar">A</span>');

        TestableScreen::open(Settings::class)->set('name', 'Andrea Pollastri')->call('saveProfile')->assertHasNoErrors()->assertDispatched('profile-changed');

        $header->dispatch('profile-changed')->assertSee('Andrea Pollastri')->assertSee('<span class="avatar">AP</span>');
    }
}
