<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Models\CipiServer;
use CipiGui\Screens\Databases;
use CipiGui\Screens\Testing\TestableScreen;
use CipiGui\Services\Access;
use CipiGui\Support\DumpLinks;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;

/**
 * The dump of a finished backup, downloaded from the dialog that says where it
 * is (cipi-sh/cipi#642) — API 1.64+ / Cipi ≥ 6.0.5, and a token that names
 * the dbs-download ability.
 */
class DbDumpTest extends TestCase
{
    private const JOB = '01a29fd5-c948-711a-995f-72088baf6ee7';

    private const FILE = 'mariadb_shop_20261222_101112.sql.gz';

    private CipiServer $server;

    /** What GET /dbs/dumps/limits answers. */
    private mixed $limits;

    /** What POST /dbs/shop/dumps/<job>/link answers. */
    private mixed $link;

    private string $dump;

    private int $dumpStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dump = random_bytes(2500000);
        $this->limits = Http::response(['data' => ['allowed' => true, 'ability' => 'dbs-download', 'max_size' => 1073741824, 'link_minutes' => 5]]);
        $this->link = Http::response(['data' => $this->linkData()], 201);

        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $path === '/api/dbs/dumps/limits' => $this->limits,
                $request->method() === 'POST' && str_ends_with($path, '/link') => $this->link,
                $request->method() === 'POST' => Http::response(['job_id' => self::JOB, 'status' => 'pending'], 202),
                $path === '/api/jobs/'.self::JOB => Http::response(['data' => ['id' => self::JOB, 'type' => 'db-backup', 'status' => 'completed', 'exit_code' => 0, 'output' => '✓ Saved: /var/log/cipi/backups/'.self::FILE.' (2.4M)', 'result' => ['file' => '/var/log/cipi/backups/'.self::FILE]]]),
                $path === '/api/dbs/shop/dumps/'.self::JOB => $this->dumpStatus === 200
                    ? Http::response($this->dump, 200, ['Content-Type' => 'application/gzip'])
                    : Http::response(['error' => 'This link is not valid any more. Ask for a new one.'], $this->dumpStatus),
                $path === '/api/dbs' => Http::response(['data' => [['engine' => 'mariadb', 'name' => 'shop', 'user' => 'shop', 'size' => '1 MB']]]),
                default => Http::response(['data' => []]),
            };
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    /** @return array<string, mixed> */
    private function linkData(array $over = []): array
    {
        return $over + [
            'url' => 'https://elsewhere.example/api/dbs/shop/dumps/'.self::JOB.'?expires=1&token=2&signature=abc',
            'filename' => self::FILE,
            'size' => strlen($this->dump),
            'expires_at' => now()->addMinutes(5)->toIso8601String(),
        ];
    }

    private function backedUp(): TestableScreen
    {
        return TestableScreen::open(Databases::class)->call('loadDatabases')->call('backup', 'shop', 'mariadb', $this->server->id)->call('pollJob')->assertSet('activeJobStatus', 'completed');
    }

    /** The address the browser was sent to. */
    private function address(TestableScreen $page): string
    {
        $events = array_values(array_filter($page->answer()['events'] ?? [], fn (array $event) => $event['name'] === 'save-file'));
        $this->assertCount(1, $events);

        return $events[0]['params']['url'];
    }

    #[Test]
    public function a_finished_backup_is_downloaded_through_the_panel(): void
    {
        $page = $this->backedUp()
            ->assertData('job.backup_download', ['allowed' => true, 'minutes' => 5])
            ->assertPageSays('downloadBackup')
            ->call('downloadBackup')->assertHasNoErrors();

        $url = $this->address($page);
        $this->assertMatchesRegularExpression('#^/databases/dumps/[0-9a-f-]{36}$#', $url, 'the panel’s own address, not the server’s link');
        $this->assertStringNotContainsString('signature', json_encode($page->answer()));

        $response = $this->get($url)->assertOk()
            ->assertHeader('Content-Type', 'application/gzip')
            ->assertHeader('Content-Length', (string) strlen($this->dump))
            ->assertHeader('Content-Disposition', 'attachment; filename="'.self::FILE.'"');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(md5($this->dump), md5($response->streamedContent()));

        // The server the panel knows, at the route it knows, whatever address the answer had.
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === $this->server->api_url.'/dbs/shop/dumps/'.self::JOB.'?expires=1&token=2&signature=abc');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'elsewhere.example'));
    }

    #[Test]
    public function a_token_without_the_permission_is_told_what_it_lacks_and_gets_nothing(): void
    {
        $this->limits = Http::response(['data' => ['allowed' => false, 'ability' => 'dbs-download', 'max_size' => 1073741824, 'link_minutes' => 5]]);

        $page = $this->backedUp()
            ->assertData('job.backup_download', ['allowed' => false, 'minutes' => 5])
            ->assertPageSays('--full-access --abilities=dbs-download')
            ->call('downloadBackup');

        $page->assertNotDispatched('save-file');
        Http::assertNotSent(fn (Request $r) => str_ends_with((string) parse_url($r->url(), PHP_URL_PATH), '/link'));
    }

    #[Test]
    public function an_older_server_keeps_the_dialog_it_had(): void
    {
        foreach ([Http::response(['message' => 'Not found'], 404), Http::response(['error' => 'Downloading a database dump needs Cipi 6.0.5+ — this server runs Cipi 6.0.4.'], 503), Http::response(['data' => ['engine' => 'mariadb']])] as $answer) {
            $this->limits = $answer;
            $this->backedUp()
                ->assertData('job.backup_file', '/var/log/cipi/backups/'.self::FILE)
                ->assertData('job.backup_download', null)
                ->assertSet('error', null)
                ->call('downloadBackup')->assertNotDispatched('save-file');
        }
    }

    #[Test]
    public function what_the_server_refuses_is_said_in_the_dialog(): void
    {
        $page = $this->backedUp();

        $this->link = Http::response(['error' => 'The dump is 3.2 GB, over the limit of 1 GB for a download (db_download.max_mb).'], 422);
        $page->call('downloadBackup')->assertHasErrors('backupDownload')->assertNotDispatched('save-file');
        $this->assertStringContainsString('3.2 GB, over the limit of 1 GB', json_encode($page->errors()));

        // The token changed since the backup: how to have the ability, not "the full ability list".
        $this->link = Http::response(['error' => 'This token cannot download database dumps. Full access does not cover it: the token has to name the ability dbs-download — cipi api token create --name=<name> --full-access --abilities=dbs-download'], 403);
        $page->call('downloadBackup')->assertHasErrors('backupDownload');
        $this->assertStringContainsString('has to name the ability dbs-download', json_encode($page->errors()));

        // An answer that is not a link to a dump: nothing of it reaches a header or an address.
        foreach ([[], $this->linkData(['filename' => "x.sql.gz\r\nSet-Cookie: a=b"]), $this->linkData(['filename' => '../shop.sql.gz']), $this->linkData(['url' => 'https://x/']), $this->linkData(['size' => 0]), $this->linkData(['expires_at' => 'soon'])] as $data) {
            $this->link = Http::response(['data' => $data], 201);
            $page->call('downloadBackup')->assertHasErrors('backupDownload')->assertNotDispatched('save-file');
        }

        $this->link = Http::response(['data' => $this->linkData()], 201);
        $page->call('downloadBackup')->assertHasNoErrors()->assertDispatched('save-file');
    }

    #[Test]
    public function an_address_is_good_for_its_session_and_as_long_as_the_servers_link(): void
    {
        $url = $this->address($this->backedUp()->call('downloadBackup'));

        $this->travel(4)->minutes();
        $this->get($url)->assertOk();
        // time() is what counts it, and travel() moves now(): the session's own copy is aged instead.
        session(['cipi_gui_db_dumps' => array_map(fn (array $dump) => ['expires' => time() - 1] + $dump, session('cipi_gui_db_dumps'))]);
        $this->get($url)->assertStatus(410);
        $this->travelBack();

        $url = $this->address($this->backedUp()->call('downloadBackup'));
        session()->forget('cipi_gui_db_dumps'); // another browser
        $this->get($url)->assertStatus(410);
        $this->get('/databases/dumps/not-an-id')->assertNotFound();
    }

    #[Test]
    public function only_who_manages_the_server_downloads_and_it_is_asked_again_at_the_address(): void
    {
        $member = $this->member();
        Access::replaceGrants($member->id, [$this->server->id => 'manage'], []);
        $this->actingAs($member);
        $page = $this->backedUp()->call('downloadBackup');
        $url = $this->address($page);
        $this->get($url)->assertOk();

        Access::replaceGrants($member->id, [$this->server->id => 'view'], []);
        Access::flush();
        $this->get($url)->assertForbidden();
        $page->call('downloadBackup')->assertNotDispatched('save-file');

        auth()->logout();
        $this->get($url)->assertRedirect();
    }

    #[Test]
    public function a_link_the_server_no_longer_takes_is_an_error_not_a_file(): void
    {
        $url = $this->address($this->backedUp()->call('downloadBackup'));
        $this->dumpStatus = 403;
        $this->get($url)->assertStatus(410);
        $this->dumpStatus = 404;
        $this->get($url)->assertStatus(502);
        $this->dumpStatus = 302;
        $this->get($url)->assertStatus(502);
    }

    #[Test]
    public function the_backup_it_offers_is_not_the_pages_to_change(): void
    {
        $page = $this->backedUp();
        try {
            $page->set('backupDownload', ['job' => '00000000-0000-0000-0000-000000000000', 'database' => 'other', 'allowed' => true, 'minutes' => 5])->call('downloadBackup');
        } catch (\Throwable) {
            // Refused outright: as good.
        }
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/dbs/other/'));

        // Another job in the dialog: the last backup's dump is not offered under it.
        $page = $this->backedUp()->call('dismissJob');
        $page->assertData('job.backup_download', null);
    }

    #[Test]
    public function the_session_keeps_the_last_five(): void
    {
        $ids = array_map(fn () => DumpLinks::keep($this->server->id, 'shop', self::JOB, $this->linkData()), range(1, 7));
        $this->assertCount(5, session('cipi_gui_db_dumps'));
        $this->assertNull(DumpLinks::find($ids[1]));
        $this->assertSame(self::FILE, DumpLinks::find($ids[6])['filename']);
    }
}
