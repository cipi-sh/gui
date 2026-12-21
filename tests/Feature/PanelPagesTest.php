<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\Apps;
use CipiGui\Screens\Databases;
use CipiGui\Screens\ServerManage;
use CipiGui\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

class PanelPagesTest extends TestCase
{
    #[Test]
    public function guests_are_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->propsOf($this->get('/login'), 'auth/login');
        $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    #[Test]
    public function the_dashboard_renders_and_defers_server_calls(): void
    {
        Http::fake();
        $this->server();

        $this->actingAs($this->admin())->get('/')->assertOk()->assertSee('Dashboard')->assertSee('production');

        Http::assertNothingSent();
    }

    #[Test]
    public function pages_render_against_the_api(): void
    {
        Http::fake([
            '*/api/apps' => Http::response(['data' => [
                ['app' => 'shop', 'domain' => 'shop.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'aliases' => []],
                ['app' => 'blog', 'domain' => 'blog.example.com', 'php' => '8.4', 'engine' => null, 'node' => false, 'aliases' => []],
            ]]),
            '*/api/dbs/engines' => Http::response(['data' => ['default' => 'mariadb', 'engines' => [['engine' => 'mariadb', 'status' => 'running', 'port' => 3306, 'default' => true]]]]),
            '*/api/dbs' => Http::response(['data' => [['engine' => 'mariadb', 'name' => 'shop', 'user' => 'shop', 'size' => '1 MB']]]),
            '*/api/status' => Http::response(['data' => ['system' => ['hostname' => 'fra1'], 'resources' => [], 'services' => ['nginx' => 'running'], 'apps' => 2]]),
            '*/api/disk/dbs' => Http::response(['data' => [
                ['engine' => 'mariadb', 'databases' => [['name' => 'shop', 'size_mb' => 842.2]], 'on_disk_mb' => 1200.5, 'memory_mb' => null, 'note' => null],
                ['engine' => 'valkey', 'databases' => [['name' => 'db0', 'size_mb' => null, 'keys' => 1204]], 'on_disk_mb' => 3.0, 'memory_mb' => 12.3, 'note' => null],
            ]]),
            '*/api/disk' => Http::response(['data' => [
                'disk' => ['mount' => '/', 'size_gb' => 154.0, 'used_gb' => 61.2, 'free_gb' => 92.8, 'used_percent' => 40],
                'apps' => [
                    ['app' => 'shop', 'files_gb' => 12.4, 'database_gb' => 0.82, 'total_gb' => 13.22, 'percent' => 8.6, 'files_kb' => 13002342, 'database_kb' => 859832, 'total_kb' => 13862174, 'limit_gb' => 20, 'limit_percent' => 66, 'over_limit' => false],
                    ['app' => 'blog', 'files_gb' => 2.25, 'database_gb' => 0.09, 'total_gb' => 2.34, 'percent' => 1.5, 'files_kb' => 2359296, 'database_kb' => 94372, 'total_kb' => 2453668, 'limit_gb' => 2, 'limit_percent' => 117, 'over_limit' => true],
                ],
                'apps_total_gb' => 15.56, 'apps_percent' => 10.1, 'other_gb' => 45.64, 'other_percent' => 29.6,
            ]]),
            '*' => Http::response(['data' => []]),
        ]);
        $this->server();
        $this->actingAs($this->admin());

        // Apps, Databases and the Server page are sent before the servers are asked (4.2.0): the page asks after.
        $this->assertTrue($this->screenOf($this->get('/apps'), 'apps')['state']['loading']);
        TestableScreen::open(Apps::class)->call('loadApps')->assertListed('rows', ['domain' => 'shop.example.com'])->assertListed('rows', ['kind_label' => 'Custom PHP']);
        $this->assertTrue($this->screenOf($this->get('/databases'), 'databases')['state']['loading']);
        TestableScreen::open(Databases::class)->call('loadDatabases')->assertListed('rows', ['name' => 'shop', 'engine_label' => 'MariaDB']);
        $this->assertSame([], array_filter((array) $this->screenOf($this->get('/server'), 'server-manage')['state']['loaded']), 'nothing is read before init()');
        TestableScreen::open(ServerManage::class)->call('init')->assertSee('fra1')->assertSet('loaded.overview', true);
        TestableScreen::query(['tab' => 'disk'])->test(ServerManage::class)->call('init')
            ->assertSet('loaded.disk', true)
            ->assertPageSays('Everything else')
            ->assertSee('13.22')->assertSee('Valkey');
        $this->assertStringContainsString('cipi api token create', json_encode($this->screenOf($this->get('/servers'), 'servers')['data']));
        $this->assertArrayHasKey('fleetView', $this->screenOf($this->get('/settings'), 'settings')['state']);
        $this->assertArrayHasKey('invites', $this->screenOf($this->get('/team'), 'team')['data']);
    }

    #[Test]
    public function the_disk_tab_degrades_when_the_server_cannot_measure(): void
    {
        Http::fake([
            '*/api/status' => Http::response(['data' => ['system' => ['hostname' => 'fra1'], 'resources' => [], 'services' => [], 'apps' => 0]]),
            '*/api/disk' => Http::response(['error' => 'sudo: a terminal is required to read the password'], 503),
            '*' => Http::response(['data' => []]),
        ]);
        $this->server();

        $this->actingAs($this->admin());
        TestableScreen::query(['tab' => 'disk'])->test(ServerManage::class)->call('init')
            ->assertPageSays('Not available on this server')->assertPageSays('cipi self-update')->assertDontSee('5.5.2')->assertDontSee('Everything else');
    }

    #[Test]
    public function the_header_switcher_changes_the_current_server(): void
    {
        $first = $this->server();
        $second = $this->server(['name' => 'staging', 'url' => 'https://staging.example.com']);

        $this->actingAs($this->admin())
            ->from('/apps/shop?server='.$first->id)
            ->post('/servers/switch', ['server_id' => $second->id])
            ->assertRedirect('/apps?server='.$second->publicId())
            ->assertSessionHas('cipi_gui_server_id', $second->id);

        // The fleet-wide list stays fleet-wide; a list narrowed to the old server follows the switch.
        $this->from('/apps?type=node')->post('/servers/switch', ['server_id' => $first->id])->assertRedirect('/apps?type=node');
        $this->from('/apps?server='.$first->id.'&q=shop')->post('/servers/switch', ['server_id' => $second->id])->assertRedirect('/apps?server='.$second->publicId().'&q=shop');
    }
}
