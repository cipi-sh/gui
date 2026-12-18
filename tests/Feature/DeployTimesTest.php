<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\AppDetail;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

class DeployTimesTest extends TestCase
{
    /** @var list<string> */
    private array $deployLog = [];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return match (true) {
                $path === '/api/apps/shop' => Http::response(['data' => [
                    'app' => 'shop', 'domain' => 'shop.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'aliases' => [],
                    'repository' => 'git@github.com:acme/shop.git', 'branch' => 'main',
                ]]),
                $path === '/api/apps/shop/deploy/audit' => Http::response(['data' => ['app' => 'shop', 'records' => [
                    ['seq' => 1, 'ts' => '2026-10-20T08:00:00Z', 'event' => 'published', 'release' => '28', 'origin' => 'webhook'],
                    ['seq' => 2, 'ts' => '2026-10-24T08:55:55Z', 'event' => 'published', 'release' => '29', 'origin' => 'panel'],
                    ['seq' => 3, 'ts' => '2026-10-25T10:00:40Z', 'event' => 'failed', 'release' => '30', 'origin' => 'panel'],
                    ['seq' => 4, 'ts' => '2026-10-26T09:00:00Z', 'event' => 'published', 'release' => '31', 'origin' => 'webhook'],
                ]]]),
                $path === '/api/apps/shop/logs' && ($query['type'] ?? '') === 'deploy' => Http::response(['data' => [
                    'available_types' => ['deploy'], 'files' => [['path' => '/home/shop/logs/deploy.log', 'lines' => $this->deployLog]], 'warnings' => [],
                ]]),
                default => Http::response(['data' => []]),
            };
        });

        $server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $server->id]);
    }

    #[Test]
    public function the_deploy_tab_shows_how_long_each_deploy_took(): void
    {
        $this->deployLog = [
            '[2026-10-24 08:54:00] ===== deploy start  app=shop trigger=panel branch=main from-release=28 =====',
            '[2026-10-24 08:55:55] ===== deploy OK  app=shop release=29 duration=54s exit=0 =====',
            '[2026-10-25 10:00:40] ===== deploy FAILED  app=shop release=29 duration=40s exit=1 =====',
            '[2026-10-26 09:01:16] ===== deploy OK  app=shop release=31 duration=76s exit=0 =====',
        ];

        $page = TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'deploy')
            ->assertSet('auditTook', [0 => 76, 1 => 40, 2 => 54])
            ->assertSee('Took')
            ->assertSeeInOrder(['31', '1m'."\u{00A0}".'16s', '30', '40s', '29', '54s', '28'])
            ->assertSee('tabular-nums text-xs text-subtle at-md" data-label="Took">—') // release 28: no banner left in the log
            // Where the Took column has no room (.below-md): after the date, in the cell that stays.
            ->assertSeeInOrder([
                '2026-10-26 09:00', '<span class="below-md tabular-nums" data-audit-took> · took 1m'."\u{00A0}".'16s</span>',
                '2026-10-25 10:00', '<span class="below-md tabular-nums" data-audit-took> · took 40s</span>',
                '2026-10-24 08:55', '<span class="below-md tabular-nums" data-audit-took> · took 54s</span>',
                '2026-10-20 08:00',
            ])
            ->assertSee('Last deploy took')->assertSee('1m'."\u{00A0}".'16s')
            ->assertSee('1m'."\u{00A0}".'5s')->assertSee('on average over 2 deploys');

        // Release 28 has no time: nothing is said for it, there either.
        $this->assertSame(3, substr_count($page->html(), 'data-audit-took'));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/api/apps/shop/logs?') && str_contains($r->url(), 'per_page=1000'));
    }

    #[Test]
    public function a_log_without_banners_says_timing_needs_a_newer_cipi(): void
    {
        $this->deployLog = ['[2026-10-24 08:54:01] task deploy:info'];

        TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'deploy')
            ->assertSet('auditTook', [])
            ->assertSee('No timing yet')->assertSee('from the next deploy');
    }
}
