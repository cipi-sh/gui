<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Livewire\Apps;
use CipiGui\Livewire\ServerManage;
use CipiGui\Models\CipiServer;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;

/**
 * Laravel Go apps: the create form makes one as it makes a Laravel Rust app,
 * with a main package of its own; the Node tab of a server shows its Go and
 * the Go each app runs on.
 */
class LaravelGoTest extends TestCase
{
    private CipiServer $server;

    /** @var array<int, array<string, mixed>> the engines the server reports */
    private array $engines = [['engine' => 'mariadb', 'status' => 'running', 'default' => true]];

    /** @var array<string, array{0: array<string, mixed>, 1: int}> "METHOD path" => [body, status] */
    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $job = ['job_id' => '11111111-2222-4333-8444-555555555555', 'status' => 'pending'];
        $this->answers = [
            'POST /api/apps' => [$job, 202],
            'GET /api/php' => [['data' => ['default' => '8.5', 'versions' => [['version' => '8.5']]]], 200],
            'GET /api/node' => [['data' => [['major' => '24', 'version' => '24.1.0', 'default' => true, 'apps' => ['gopher']]]], 200],
            'GET /api/go' => [['data' => [
                'installed' => true, 'version' => '1.27.2', 'channel' => 'stable', 'root' => '/opt/cipi/go', 'min_version' => '1.27', 'meets_minimum' => true,
                'apps' => [
                    ['app' => 'gopher', 'queue' => true, 'scheduler' => false, 'ssr' => true, 'ssr_port' => 13800, 'reverb' => false, 'main' => '.', 'built_with' => '1.27.2'],
                    ['app' => 'svc', 'queue' => false, 'scheduler' => false, 'ssr' => false, 'ssr_port' => null, 'reverb' => false, 'main' => './cmd/server', 'built_with' => '1.28.0'],
                    ['app' => 'fresh', 'queue' => true, 'scheduler' => true, 'ssr' => false, 'ssr_port' => null, 'reverb' => false, 'main' => '.', 'built_with' => null],
                ],
            ]], 200],
            'POST /api/go/update' => [$job, 202],
            'POST /api/go/install' => [$job, 202],
            'POST /api/apps/gopher/go/clean' => [$job, 202],
        ];

        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/api/dbs/engines') {
                return Http::response(['data' => ['default' => 'mariadb', 'engines' => $this->engines]]);
            }
            [$body, $status] = $this->answers[$request->method().' '.$path] ?? [['data' => []], 200];

            return Http::response($body, $status);
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    private function createForm(): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::test(Apps::class)
            ->call('openCreate')
            ->set('user', 'gopher')
            ->set('domain', 'gopher.example.com')
            ->set('repository', 'git@github.com:acme/gopher.git');
    }

    /** @return array<string, mixed>|null */
    private function createPayload(): ?array
    {
        $sent = Http::recorded(fn (Request $r) => $r->method() === 'POST' && parse_url($r->url(), PHP_URL_PATH) === '/api/apps');

        return $sent->isEmpty() ? null : $sent->first()[0]->data();
    }

    private function sent(string $method, string $path): bool
    {
        return ! Http::recorded(fn (Request $r) => $r->method() === $method && parse_url($r->url(), PHP_URL_PATH) === $path)->isEmpty();
    }

    private function nodeTab(): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::withQueryParams(['tab' => 'node'])->test(ServerManage::class, ['serverId' => $this->server->id])->call('init');
    }

    #[Test]
    public function the_create_form_makes_a_laravel_go_app(): void
    {
        $this->createForm()->call('setAppKind', 'go')
            ->assertSet('appKind', 'go')
            ->assertSeeHtml('data-create-go-beta')
            ->assertSeeHtml('data-create-go-main')
            ->assertSeeHtml('data-create-repo-required')
            ->assertDontSeeHtml('data-create-rust-beta')
            ->call('createApp')
            ->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertSame('laravel-go', $payload['framework']);
        $this->assertSame('git@github.com:acme/gopher.git', $payload['repository']);
        $this->assertArrayNotHasKey('php', $payload, 'a Laravel Go app has no PHP version');
        $this->assertArrayNotHasKey('go_main', $payload, 'the root of the repository is not said');
        $this->assertArrayNotHasKey('queue', $payload, 'on by default on the server: only off is said');
        $this->assertArrayNotHasKey('ssr', $payload);
    }

    #[Test]
    public function it_takes_a_main_package_inertia_ssr_and_what_is_turned_off(): void
    {
        $this->createForm()->call('setAppKind', 'go')
            ->set('goMain', ' ./cmd/server ')
            ->set('rustSsr', true)
            ->set('rustQueue', false)
            ->call('createApp')
            ->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertSame('./cmd/server', $payload['go_main']);
        $this->assertTrue($payload['ssr']);
        $this->assertFalse($payload['queue']);
        $this->assertArrayNotHasKey('scheduler', $payload);
    }

    #[Test]
    public function a_main_package_that_is_not_a_directory_of_the_repository_is_refused(): void
    {
        foreach (['cmd/server', '/etc', './cmd/../../etc', './cmd; rm -rf /'] as $bad) {
            $this->createForm()->call('setAppKind', 'go')->set('goMain', $bad)->call('createApp')->assertHasErrors(['goMain']);
        }

        $this->assertNull($this->createPayload());
    }

    #[Test]
    public function the_main_package_does_not_follow_to_another_type(): void
    {
        $this->createForm()->call('setAppKind', 'go')->set('goMain', './cmd/server')->set('rustSsr', true)
            ->call('setAppKind', 'rust')
            ->assertSet('goMain', '')
            ->assertSet('rustSsr', true)
            ->assertSeeHtml('data-create-rust-beta')
            ->assertDontSeeHtml('data-create-go-main')
            ->call('createApp')->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertSame('laravel-rust', $payload['framework']);
        $this->assertArrayNotHasKey('go_main', $payload);
    }

    #[Test]
    public function a_database_that_is_not_postgresql_says_the_deploy_adds_its_driver(): void
    {
        $this->createForm()->call('setAppKind', 'go')
            ->assertSeeHtml('data-create-go-driver')
            ->assertSee('mysql.Driver')
            ->assertDontSeeHtml('data-create-rust-driver');

        $this->engines[] = ['engine' => 'pgsql', 'status' => 'running', 'default' => false];
        $this->createForm()->call('setAppKind', 'go')
            ->assertSet('engine', 'pgsql')
            ->assertDontSeeHtml('data-create-go-driver');
    }

    #[Test]
    public function the_node_tab_shows_the_servers_go_and_the_go_each_app_runs_on(): void
    {
        $this->nodeTab()
            ->assertSeeHtml('data-go-toolchain')
            ->assertSee('Go 1.27.2')
            ->assertSeeHtml('data-go-built="1.27.2"')
            ->assertSeeHtml('data-go-built="1.28.0"')
            ->assertSee('its own')
            ->assertSeeHtml('data-go-built="none"')
            ->assertSee('not deployed yet')
            ->assertSee('Inertia SSR')
            ->assertSee('Clean build caches');
    }

    #[Test]
    public function go_is_updated_and_a_cache_removed_as_jobs_and_nothing_else_reaches_the_server(): void
    {
        $page = $this->nodeTab();

        $page->call('goAction', 'update');
        $this->assertTrue($this->sent('POST', '/api/go/update'));

        $page->call('dismissJob')->call('cleanGo', 'gopher');
        $this->assertTrue($this->sent('POST', '/api/apps/gopher/go/clean'));

        $page->call('dismissJob')->call('goAction', 'remove')->call('cleanGo', 'nosuchapp');
        $this->assertFalse($this->sent('POST', '/api/go/remove'));
        $this->assertFalse($this->sent('POST', '/api/apps/nosuchapp/go/clean'));
    }

    #[Test]
    public function a_server_that_does_not_report_go_has_no_card(): void
    {
        $this->answers['GET /api/go'] = [['message' => 'Not Found'], 404];
        $this->nodeTab()->assertDontSeeHtml('data-go-toolchain');

        // An answer that says nothing is not a server without Go either.
        $this->answers['GET /api/go'] = [['data' => []], 200];
        $this->nodeTab()->assertDontSeeHtml('data-go-toolchain');
    }

    #[Test]
    public function go_not_installed_is_said_and_can_be_installed(): void
    {
        $this->answers['GET /api/go'] = [['data' => ['installed' => false, 'version' => null, 'apps' => []]], 200];

        $this->nodeTab()
            ->assertSeeHtml('data-go-toolchain')
            ->assertSee('It comes with the first Laravel Go app')
            ->assertSee('Install Go')
            ->call('goAction', 'install');

        $this->assertTrue($this->sent('POST', '/api/go/install'));
    }
}
