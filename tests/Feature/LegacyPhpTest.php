<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\AppDetail;
use CipiGui\Screens\Apps;
use CipiGui\Screens\ServerManage;
use CipiGui\Models\CipiServer;
use CipiGui\Support\PhpVersions;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * Legacy PHP (7.4–8.2) on a server installed before Cipi 4.5.4: still there,
 * with apps on it. The panel shows it where it is, lets an app that runs on it
 * keep it, and offers it to no other — the API refuses that.
 */
class LegacyPhpTest extends TestCase
{
    /** @var array<string, mixed> Answer of GET /api/php: the `php` command of this server is still 8.2. */
    private array $php = [
        'default' => '8.2',
        'installable' => ['8.3', '8.4', '8.5', '8.6'],
        'versions' => [
            ['version' => '8.1', 'status' => 'running', 'apps' => 1, 'default' => false],
            ['version' => '8.2', 'status' => 'running', 'apps' => 0, 'default' => true],
            ['version' => '8.4', 'status' => 'running', 'apps' => 0, 'default' => false],
            ['version' => '8.5', 'status' => 'running', 'apps' => 2, 'default' => false],
        ],
    ];

    /** @var array<string, mixed> An app that was never moved off 8.1. */
    private array $old = ['app' => 'old', 'domain' => 'old.example.com', 'php' => '8.1', 'engine' => 'mariadb', 'node' => false, 'aliases' => [], 'repository' => 'git@github.com:acme/old.git', 'branch' => 'main'];

    private CipiServer $server;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $request->method() !== 'GET' => Http::response(['job_id' => 'job-1', 'status' => 'pending'], 202),
                $path === '/api/php' => Http::response(['data' => $this->php]),
                $path === '/api/apps/old' => Http::response(['data' => $this->old]),
                $path === '/api/dbs/engines' => Http::response(['data' => ['default' => 'mariadb', 'engines' => [['engine' => 'mariadb', 'status' => 'running', 'default' => true]]]]),
                default => Http::response(['data' => []]),
            };
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    /** @return array<string, mixed>|null */
    private function sent(string $method, string $path): ?array
    {
        $sent = Http::recorded(fn (Request $r) => $r->method() === $method && parse_url($r->url(), PHP_URL_PATH) === $path);

        return $sent->isEmpty() ? null : $sent->last()[0]->data();
    }

    #[Test]
    public function legacy_is_what_is_installed_and_older_than_everything_installable(): void
    {
        $this->assertSame(['8.1', '8.2'], PhpVersions::legacy($this->php));
        $this->assertSame(['8.4', '8.5'], PhpVersions::assignable($this->php));

        // A version newer than the list (a core that knows more than this API) is not legacy.
        $newer = ['installable' => ['8.3', '8.4', '8.5'], 'versions' => [['version' => '8.2'], ['version' => '8.6']]];
        $this->assertSame(['8.2'], PhpVersions::legacy($newer));
        $this->assertSame(['8.6'], PhpVersions::assignable($newer));

        // No list from the server: nothing is called legacy, everything installed is offered as before.
        $this->assertSame([], PhpVersions::legacy(['versions' => [['version' => '8.1'], ['version' => '8.5']]]));
        $this->assertSame(['8.1', '8.5'], PhpVersions::assignable(['versions' => [['version' => '8.1'], ['version' => '8.5']]]));
    }

    #[Test]
    public function the_server_page_lists_a_legacy_version_marks_it_and_does_not_offer_to_install_one(): void
    {
        TestableScreen::query(['tab' => 'php'])->test(ServerManage::class, ['serverId' => $this->server->id])->call('init')
            // 8.1 and 8.2 are marked; only the versions not installed and not legacy are offered to install.
            ->assertData('tab.legacy', ['8.1', '8.2'])
            ->assertData('tab.installable', ['8.3', '8.6'])
            ->assertPageSays(['{legacy.includes(String(row.version)) && (', "'PHP :versions: legacy, installed by an older Cipi."]);
    }

    #[Test]
    public function a_server_without_legacy_versions_says_nothing_about_them(): void
    {
        $this->php['versions'] = [['version' => '8.5', 'status' => 'running', 'apps' => 2, 'default' => true]];

        TestableScreen::query(['tab' => 'php'])->test(ServerManage::class, ['serverId' => $this->server->id])->call('init')
            ->assertData('tab.legacy', []);
    }

    #[Test]
    public function a_new_app_is_not_offered_a_legacy_version_even_when_it_is_the_servers_default(): void
    {
        $form = TestableScreen::open(Apps::class)->call('openCreate')
            ->assertSet('php', '8.5')
            ->assertData('phpVersions', ['8.4', '8.5'])
            ->assertSet('legacyPhpVersions', ['8.1', '8.2'])
            ->assertPageSays("'PHP :list are installed too, but legacy: not available to a new app.'");

        $form->set('user', 'shop')->set('domain', 'shop.example.com')->set('repository', 'git@github.com:acme/shop.git')
            ->call('createApp')
            ->assertHasNoErrors();

        $this->assertSame('8.5', $this->sent('POST', '/api/apps')['php']);
    }

    #[Test]
    public function an_app_on_a_legacy_version_keeps_it_while_something_else_is_edited(): void
    {
        $page = TestableScreen::open(AppDetail::class, ['name' => 'old'])
            ->assertSet('editPhp', '8.1')
            // Its own version is kept as a choice, marked legacy; the other legacy one is not offered.
            ->assertData('phpVersions', ['8.4', '8.5'])
            ->assertData('head.extra_php', ['8.1'])
            ->assertData('legacyPhpVersions', ['8.1', '8.2'])
            ->assertData('head.on_legacy_php', true)
            ->assertPageSays(["t('(legacy)')", "t('PHP :version is a legacy version."]);

        $page->set('editBranch', 'release')->call('saveApp')->assertHasNoErrors()->assertSet('showJobOverlay', true);

        $this->assertSame(['branch' => 'release'], $this->sent('PUT', '/api/apps/old'));
    }

    #[Test]
    public function it_can_be_moved_to_a_current_version_and_to_no_other_legacy_one(): void
    {
        $page = TestableScreen::open(AppDetail::class, ['name' => 'old']);

        $page->set('editPhp', '8.2')->call('saveApp')
            ->assertHasErrors(['editPhp'])
            ->assertSee('PHP 8.2 is a legacy version: an app cannot be moved to it. Pick: 8.4, 8.5.');
        $page->set('editPhp', '8.3')->call('saveApp')->assertHasErrors(['editPhp'])->assertSee('PHP 8.3 is not installed on this server');
        $this->assertNull($this->sent('PUT', '/api/apps/old'));

        $page->set('editPhp', '8.5')->call('saveApp')->assertHasNoErrors()->assertSet('showJobOverlay', true);
        $this->assertSame(['php' => '8.5'], $this->sent('PUT', '/api/apps/old'));
    }

    #[Test]
    public function an_app_on_a_current_version_is_not_offered_the_legacy_ones(): void
    {
        $this->old['php'] = '8.5';

        TestableScreen::open(AppDetail::class, ['name' => 'old'])
            ->assertSet('editPhp', '8.5')
            ->assertData('phpVersions', ['8.4', '8.5'])
            ->assertData('head.extra_php', [])
            ->assertData('head.on_legacy_php', false);
    }

    #[Test]
    public function a_server_that_sends_no_installable_list_is_shown_as_before(): void
    {
        unset($this->php['installable']);

        TestableScreen::open(AppDetail::class, ['name' => 'old'])
            ->assertData('phpVersions', ['8.1', '8.2', '8.4', '8.5'])
            ->assertData('legacyPhpVersions', [])
            ->assertData('head.on_legacy_php', false);
    }
}
