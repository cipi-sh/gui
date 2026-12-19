<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\Firewall;
use CipiGui\Screens\ServerManage;
use CipiGui\Models\CipiServer;
use CipiGui\Services\Access;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * The Rust toolchain of Laravel Rust apps (the Node tab of a server) and the
 * names held under another app's wildcard (the Firewall tab) — API 1.52.
 */
class RustAndWildcardsTest extends TestCase
{
    private CipiServer $server;

    /** @var array<string, array{0: array<string, mixed>, 1: int}> "METHOD path" => [body, status] */
    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $job = ['job_id' => '11111111-2222-4333-8444-555555555555', 'status' => 'pending'];
        $this->answers = [
            'GET /api/node' => [['data' => [['major' => '24', 'version' => '24.1.0', 'default' => true, 'apps' => ['fast']]]], 200],
            'GET /api/rust' => [['data' => [
                'installed' => true, 'version' => '1.99.0', 'cargo' => '1.99.0', 'channel' => 'stable', 'min_version' => '1.99', 'meets_minimum' => true,
                'apps' => [['app' => 'fast', 'queue' => true, 'scheduler' => false, 'ssr' => true, 'reverb' => false, 'toolchain' => '1.99.0']],
                'toolchains' => [['name' => '1.99.0', 'apps' => ['fast']], ['name' => 'nightly-2026-11-30', 'apps' => []]],
                'toolchains_max' => 6,
            ]], 200],
            'POST /api/rust/update' => [$job, 202],
            'POST /api/rust/prune' => [$job, 202],
            'POST /api/apps/fast/rust/clean' => [$job, 202],
            'GET /api/nginx/wildcards' => [['data' => ['active' => true, 'file' => '/etc/nginx/sites-available/~cipi-wildcard-guard', 'names' => [
                ['name' => 'crm.example.com', 'wildcard' => '*.example.com', 'app' => 'crm', 'wildcard_app' => 'shop', 'https' => true, 'http3' => false, 'sockets' => ['tcp4', 'tcp6']],
            ]]], 200],
            'POST /api/nginx/wildcards/sync' => [['data' => ['active' => false, 'file' => null, 'names' => []]], 200],
            // The Firewall tab reads the firewall first: a server with UFW on and nothing else.
            'GET /api/firewall' => [['data' => [
                'ufw' => ['installed' => true, 'active' => true, 'default_incoming' => 'deny', 'default_outgoing' => 'allow', 'rules' => [
                    ['action' => 'allow', 'port' => '443', 'proto' => 'tcp', 'from' => 'any', 'to' => 'any', 'direction' => 'in', 'interface' => '', 'app' => '', 'comment' => '',
                        'family' => 'both', 'log' => false, 'kind' => 'port', 'managed_by' => '', 'protected' => true, 'removable' => false],
                ]],
                'protected_ports' => [22, 80, 443],
                'zero_trust' => ['lock_http' => false, 'lock_ssh' => false],
                'fail2ban' => ['installed' => true, 'running' => true, 'attempts' => 3, 'attempts_default' => 3, 'attempts_custom' => null, 'attempts_pending' => false,
                    'findtime' => 3600, 'bantime' => 86400, 'jails' => []],
                'crowdsec' => ['installed' => false, 'running' => false, 'bouncer' => 'not installed', 'mode' => '', 'rescue' => 'stopped', 'rescue_port' => null,
                    'allowlist' => [], 'decisions' => [], 'ram_available_mb' => 2048, 'ram_required_mb' => 512, 'enable_blockers' => []],
            ]], 200],
        ];

        Http::fake(function (Request $request) {
            $key = $request->method().' '.parse_url($request->url(), PHP_URL_PATH);
            [$body, $status] = $this->answers[$key] ?? [['data' => []], 200];

            return Http::response($body, $status);
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    private function sent(string $method, string $path): bool
    {
        return ! Http::recorded(fn (Request $r) => $r->method() === $method && parse_url($r->url(), PHP_URL_PATH) === $path)->isEmpty();
    }

    private function nodeTab()
    {
        return TestableScreen::query(['tab' => 'node'])->test(ServerManage::class, ['serverId' => $this->server->id])->call('init');
    }

    #[Test]
    public function the_node_tab_shows_the_rust_toolchain_and_its_apps(): void
    {
        $this->nodeTab()
            ->assertSet('rustStatus.version', '1.99.0')
            ->assertPageSays(["t('Rust toolchain')", '<span className="font-medium">Rust {rust.version ?? \'—\'}</span>'])
            ->assertSee('nightly-2026-11-30')
            ->assertPageSays('Inertia SSR')
            ->assertPageSays('Queue worker')
            ->assertPageSays('Remove unused')
            ->assertPageSays('Clean build cache');
    }

    #[Test]
    public function rust_is_updated_pruned_and_a_cache_removed_as_jobs(): void
    {
        $page = $this->nodeTab();

        $page->call('rustAction', 'update');
        $this->assertTrue($this->sent('POST', '/api/rust/update'));

        $page->call('dismissJob')->call('rustAction', 'prune');
        $this->assertTrue($this->sent('POST', '/api/rust/prune'));

        $page->call('dismissJob')->call('cleanRust', 'fast');
        $this->assertTrue($this->sent('POST', '/api/apps/fast/rust/clean'));
    }

    #[Test]
    public function nothing_but_the_three_actions_and_a_listed_app_reaches_the_server(): void
    {
        $page = $this->nodeTab();

        $page->call('rustAction', 'remove');
        $this->assertFalse($this->sent('POST', '/api/rust/remove'));

        $page->call('cleanRust', 'shop');
        $this->assertFalse($this->sent('POST', '/api/apps/shop/rust/clean'), 'not a Laravel Rust app the server listed');

        $page->call('cleanRust', '../x');
        $this->assertTrue(Http::recorded(fn (Request $r) => str_contains($r->url(), 'rust/clean'))->isEmpty());
    }

    #[Test]
    public function a_viewer_sees_the_toolchain_and_changes_nothing(): void
    {
        $member = $this->member();
        Access::replaceGrants((int) $member->getKey(), [$this->server->id => Access::VIEW], []);
        $this->actingAs($member);

        $page = $this->nodeTab()->assertSet('rustStatus.version', '1.99.0')->assertData('canManage', false);
        $page->call('rustAction', 'update')->call('cleanRust', 'fast');

        $this->assertFalse($this->sent('POST', '/api/rust/update'));
        $this->assertFalse($this->sent('POST', '/api/apps/fast/rust/clean'));
    }

    #[Test]
    public function a_server_that_does_not_report_rust_has_no_card(): void
    {
        $this->answers['GET /api/rust'] = [['message' => 'Not Found'], 404];

        $this->nodeTab()->assertPageSays('Install a Node major')->assertDontSee('data-rust-toolchain');
    }

    #[Test]
    public function rust_not_installed_is_said_and_can_be_installed(): void
    {
        $this->answers['GET /api/rust'] = [['data' => ['installed' => false, 'version' => null, 'apps' => [], 'toolchains' => []]], 200];
        $this->answers['POST /api/rust/install'] = [['job_id' => '11111111-2222-4333-8444-555555555555', 'status' => 'pending'], 202];

        $page = $this->nodeTab()->assertPageSays('Not installed. It comes with the first Laravel Rust app.')->assertPageSays('Install Rust');
        $page->call('rustAction', 'install');

        $this->assertTrue($this->sent('POST', '/api/rust/install'));
    }

    #[Test]
    public function the_firewall_tab_lists_the_names_held_under_a_wildcard(): void
    {
        TestableScreen::open(Firewall::class, ['serverId' => $this->server->id])->call('init')
            ->assertListed('wildcards', ['name' => 'crm.example.com', 'app' => 'crm', 'wildcard' => '*.example.com', 'wildcard_app' => 'shop'])
            ->assertPageSays(["t('app :name', { name: name.wildcard_app })", 'Install its certificate']);
    }

    #[Test]
    public function the_guard_is_written_again_on_request_and_the_report_follows(): void
    {
        TestableScreen::open(Firewall::class, ['serverId' => $this->server->id])->call('init')
            ->call('syncWildcards')
            ->assertData('wildcards', [])
            ->assertPageSays('{held.length === 0 ? (');

        $this->assertTrue($this->sent('POST', '/api/nginx/wildcards/sync'));
    }

    #[Test]
    public function a_viewer_reads_the_report_and_cannot_write_the_guard(): void
    {
        $member = $this->member();
        Access::replaceGrants((int) $member->getKey(), [$this->server->id => Access::VIEW], []);
        $this->actingAs($member);

        TestableScreen::open(Firewall::class, ['serverId' => $this->server->id])->call('init')
            ->assertListed('wildcards', ['name' => 'crm.example.com'])
            ->assertData('canManage', false)
            ->call('syncWildcards');

        $this->assertFalse($this->sent('POST', '/api/nginx/wildcards/sync'));
    }

    #[Test]
    public function a_server_that_does_not_report_wildcards_has_no_card(): void
    {
        $this->answers['GET /api/nginx/wildcards'] = [['message' => 'Not Found'], 404];

        TestableScreen::open(Firewall::class, ['serverId' => $this->server->id])->call('init')
            ->assertSet('loaded', true)
            ->assertData('wildcards', null)
            ->assertPageSays('{d.wildcards !== null && <Wildcards');
    }
}
