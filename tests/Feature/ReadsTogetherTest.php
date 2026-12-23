<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\AppDetail;
use CipiGui\Screens\ServerManage;
use CipiGui\Screens\Testing\TestableScreen;
use CipiGui\Services\CipiApiClient;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;

/**
 * 5.1.0 — a section of a page reads several answers of the server, each a
 * `sudo cipi …` there: they are asked at once, so the section waits for the
 * slowest of them and not for their sum. The reads of a Cipi 6 section are
 * known from its table; any other section's are kept the first time it is
 * read (paths only) and asked together from the second. Each answer is still
 * asked once, and taken by the read that needs it.
 */
class ReadsTogetherTest extends TestCase
{
    private \CipiGui\Models\CipiServer $server;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $path === '/api/status' => Http::response(['data' => ['system' => ['hostname' => 'fra1', 'cipi' => '6.0.1'], 'resources' => [], 'services' => [], 'apps' => 1]]),
                $path === '/api/disk' => Http::response(['data' => ['disk' => ['mount' => '/', 'size_gb' => 100, 'used_gb' => 40, 'free_gb' => 60, 'used_percent' => 40], 'apps' => [], 'apps_total_gb' => 0, 'apps_percent' => 0, 'other_gb' => 40, 'other_percent' => 40]]),
                $path === '/api/disk/dbs' => Http::response(['data' => []]),
                $path === '/api/ssh/keys' => Http::response(['data' => []]),
                $path === '/api/ssh/port' => Http::response(['data' => ['port' => 22]]),
                $path === '/api/mailer' => Http::response(['data' => ['installed' => false, 'enabled' => false]]),
                $path === '/api/mailer/check' => Http::response(['data' => ['ip' => '203.0.113.10', 'server' => [], 'domains' => [], 'ready' => true]]),
                $path === '/api/apps/shop' => Http::response(['data' => ['app' => 'shop', 'domain' => 'shop.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'aliases' => [], 'repository' => 'git@github.com:acme/shop.git', 'branch' => 'main']]),
                default => Http::response(['data' => []]),
            };
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    /** How many times the panel asked the server for this path. */
    private function asked(string $path): int
    {
        return Http::recorded(fn (Request $r) => parse_url($r->url(), PHP_URL_PATH) === $path)->count();
    }

    #[Test]
    public function the_disk_asks_its_two_measures_at_once_and_each_once(): void
    {
        TestableScreen::query(['tab' => 'disk'])->test(ServerManage::class, ['serverId' => $this->server->id])
            ->call('init')
            ->assertSet('loaded.disk', true)
            ->assertSet('disk.disk.size_gb', 100);

        $this->assertSame(1, $this->asked('/api/disk'));
        $this->assertSame(1, $this->asked('/api/disk/dbs'));
    }

    #[Test]
    public function a_section_read_once_is_asked_together_the_next_time(): void
    {
        $page = TestableScreen::query(['tab' => 'ssh'])->test(ServerManage::class, ['serverId' => $this->server->id])->call('init')->assertSet('loaded.ssh', true);

        // Kept: the paths the section read (its keys, and the SSH port card of Cipi 6), not what they answered.
        $key = 'cipi-gui:reads:'.sha1(ServerManage::class.'|'.$this->server->id.'|ssh');
        $kept = Cache::get($key);
        $this->assertSame(['/ssh/keys', '/access-commands', '/ssh/port'], array_column($kept, 0));
        $this->assertStringNotContainsString('"port"', json_encode($kept));

        // The next time, each is asked once still — at once, and taken by its read.
        $page->call('refresh')->assertSet('loaded.ssh', true)->assertSet('six.sshport.port', 22);
        $this->assertSame(2, $this->asked('/api/ssh/keys'));
        $this->assertSame(2, $this->asked('/api/ssh/port'));
    }

    #[Test]
    public function the_mailer_section_does_not_wait_for_the_check_the_page_asks_it_after(): void
    {
        $page = TestableScreen::query(['tab' => 'mailer'])->test(ServerManage::class, ['serverId' => $this->server->id])
            ->call('init')
            ->assertSet('loaded.mailer', true)
            ->assertSet('six.mailer.installed', false);
        // 6.0.0 read it with the section: seconds (two minutes, before Cipi 6.0.1, on a server whose provider drops port 25).
        $this->assertSame(0, $this->asked('/api/mailer/check'));
        $this->assertStringContainsString("void s.load('opRead', 'mailCheck', 'mailer.check');", (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/sections/server/mailer.tsx'));

        $page->call('opRead', 'mailCheck', 'mailer.check')->assertSet('six.mailCheck.ready', true);
        $this->assertSame(1, $this->asked('/api/mailer/check'));
    }

    #[Test]
    public function a_cipi_6_section_of_an_app_asks_its_reads_at_once(): void
    {
        TestableScreen::query(['tab' => 'scanner'])->test(AppDetail::class, ['name' => 'shop'])
            ->assertSet('activeTab', 'scanner')
            ->assertSet('six.@scanner', 'ok');

        foreach (['/api/apps/shop/secscan', '/api/apps/shop/secscan/issues', '/api/apps/shop/secscan/reports', '/api/secscan/tools'] as $path) {
            $this->assertSame(1, $this->asked($path), $path);
        }
    }

    #[Test]
    public function what_is_asked_ahead_stays_until_the_block_that_holds_it_ends(): void
    {
        $client = new CipiApiClient($this->server);
        CipiApiClient::held(function () use ($client) {
            $client->prefetch(['/disk', '/disk/dbs']);
            // A loader inside asks its own and forgets them: the section's stay.
            $client->prefetch(['/status', '/disk']);
            CipiApiClient::forgetPrefetched();
            $client->diskUsage();
            $client->diskDatabases();
        });
        $this->assertSame(1, $this->asked('/api/disk'), 'asked ahead once, not again by the inner block');
        $this->assertSame(1, $this->asked('/api/disk/dbs'));

        // The block is over: nothing asked ahead is served to a later read.
        $client->diskUsage();
        $this->assertSame(2, $this->asked('/api/disk'));

        $this->assertSame([['/a', [], 60], ['/b', ['x' => 1], null]], CipiApiClient::recorded(function () use ($client) {
            try {
                (fn () => $this->get('/a', [], 60))->call($client);
                (fn () => $this->get('/b', ['x' => 1]))->call($client);
                (fn () => $this->get('/a', [], 60))->call($client);
            } catch (\Throwable) {
            }
        }), 'the GETs of a block, in order, once each');
    }
}
