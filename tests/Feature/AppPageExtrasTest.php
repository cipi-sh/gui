<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\AppDetail;
use CipiGui\Screens\ServerManage;
use CipiGui\Models\CipiServer;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * 4.6.0, what was added to the app and server pages after the firewall:
 * the .env as text, a running job's output in its overlay, the title of a
 * deploy's commit, which of queue:restart and horizon:terminate applies, and
 * the server's IPv6 address.
 */
class AppPageExtrasTest extends TestCase
{
    private CipiServer $server;

    /** @var array<string, mixed> GET /api/apps/shop */
    private array $shop = ['app' => 'shop', 'domain' => 'shop.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'aliases' => [], 'repository' => 'git@github.com:acme/shop.git', 'branch' => 'main', 'horizon' => null];

    /** @var array<string, string> the .env on the server */
    private array $env = ['APP_NAME' => 'Shop', 'APP_ENV' => 'production', 'DB_PASSWORD' => 's3cret'];

    /** The .env as text (GET|PUT …/env/raw); null: a server without it (404). */
    private ?string $rawEnv = null;

    /** @var array<string, mixed> GET /api/jobs/job-1, next to id and type */
    private array $job = ['status' => 'running', 'exit_code' => null, 'output' => null, 'result' => null];

    /** Whether the server answers a deploy with its own error (500), as API 1.63.0 did to every Cipi 6 job. */
    private bool $deployFails = false;

    /** @var array<string, mixed> GET …/deploy/status */
    private array $deployStatus = [];

    /** @var list<array<string, mixed>> */
    private array $audit = [];

    /** @var array<string, mixed> system of GET /api/status */
    private array $system = ['hostname' => 'fra1', 'cipi' => '5.14.0', 'ip' => '203.0.113.24', 'ipv6' => '2001:db8:24::1'];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $path === '/api/apps/shop' && $request->method() === 'GET' => Http::response(['data' => $this->shop]),
                $path === '/api/apps/shop/env' && $request->method() === 'GET' => Http::response(['data' => ['app' => 'shop', 'vars' => $this->env]]),
                $path === '/api/apps/shop/env/raw' && $this->rawEnv === null => Http::response(['message' => 'Not Found'], 404),
                $path === '/api/apps/shop/env/raw' && $request->method() === 'GET' => Http::response(['data' => ['app' => 'shop', 'text' => $this->rawEnv]]),
                $path === '/api/apps/shop/env/raw' => Http::response(['data' => ['app' => 'shop', 'text' => $this->rawEnv = (string) ($request->data()['text'] ?? '')]]),
                $path === '/api/apps/shop/env' => Http::response(['data' => ['app' => 'shop', 'vars' => $this->env = $this->applied($request->data())]]),
                $path === '/api/apps/shop/deploy' && $request->method() === 'POST' && $this->deployFails => Http::response(['message' => 'Server Error'], 500),
                $path === '/api/apps/shop/deploy' && $request->method() === 'POST' => Http::response(['job_id' => 'job-1', 'status' => 'pending'], 202),
                $path === '/api/apps/shop/deploy/status' => Http::response(['data' => $this->deployStatus]),
                $path === '/api/apps/shop/deploy/audit' => Http::response(['data' => ['app' => 'shop', 'records' => $this->audit]]),
                $path === '/api/apps/shop/deploy-config' => Http::response(['data' => ['migrate' => true, 'optimize' => true, 'storage_link' => true, 'queue_restart' => true, 'horizon_terminate' => true, 'keep_releases' => 5]]),
                str_starts_with((string) $path, '/api/jobs/') => Http::response(['data' => ['id' => 'job-1', 'type' => 'app-deploy'] + $this->job]),
                $path === '/api/status' => Http::response(['data' => ['system' => $this->system, 'resources' => [], 'services' => ['nginx' => 'running'], 'apps' => 1]]),
                $path === '/api/php' => Http::response(['data' => ['default' => '8.5', 'versions' => [['version' => '8.5']]]]),
                default => Http::response(['data' => []]),
            };
        });

        $this->server = $this->server(['ip' => '203.0.113.24']);
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    /**
     * What the server's .env holds after a PUT with set, unset and order.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, string>
     */
    private function applied(array $body): array
    {
        $vars = array_diff_key(array_replace($this->env, (array) ($body['set'] ?? [])), array_flip((array) ($body['unset'] ?? [])));
        if (is_array($body['order'] ?? null)) {
            $vars = array_replace(array_intersect_key(array_flip($body['order']), $vars), $vars);
        }

        return array_map('strval', $vars);
    }

    /** @return array<string, mixed>|null the body of the PUT that saved the .env */
    private function envSaved(): ?array
    {
        $sent = Http::recorded(fn (Request $r) => $r->method() !== 'GET' && parse_url($r->url(), PHP_URL_PATH) === '/api/apps/shop/env');

        return $sent->isEmpty() ? null : $sent->last()[0]->data();
    }

    private function envTab(): \CipiGui\Screens\Testing\TestableScreen
    {
        return TestableScreen::query(['tab' => 'env'])->test(AppDetail::class, ['name' => 'shop'])->assertSet('envLoaded', true);
    }

    #[Test]
    public function a_pasted_block_is_split_into_the_list_and_saved_with_it(): void
    {
        $page = $this->envTab()
            ->assertPageSays('openEnvText')
            ->call('openEnvText', 'paste')
            ->assertSet('envTextMode', 'paste')
            ->assertSet('envText', '')
            ->assertSet('envTextMode', 'paste')
            ->set('envText', "# from the README\nexport APP_NAME=\"My shop\"\n\nMAIL_MAILER=smtp   # the relay\nMAIL_PASSWORD='p@ss #1'\n")
            ->call('applyEnvText')
            ->assertHasNoErrors()
            ->assertSet('envTextMode', null);

        // The rows: known keys in place with the new value, new ones at the end, nothing removed.
        $this->assertSame([
            ['key' => 'APP_NAME', 'value' => 'My shop'],
            ['key' => 'APP_ENV', 'value' => 'production'],
            ['key' => 'DB_PASSWORD', 'value' => 's3cret'],
            ['key' => 'MAIL_MAILER', 'value' => 'smtp'],
            ['key' => 'MAIL_PASSWORD', 'value' => 'p@ss #1'],
        ], $page->get('envRows'));
        $this->assertNull($this->envSaved(), 'nothing reaches the server before Save');

        $page->call('saveEnv');
        $saved = $this->envSaved();
        $this->assertSame(['APP_NAME' => 'My shop', 'MAIL_MAILER' => 'smtp', 'MAIL_PASSWORD' => 'p@ss #1'], $saved['set'] ?? null);
        $this->assertSame([], $saved['unset'] ?? []);
    }

    #[Test]
    public function the_file_edited_as_text_is_shown_and_saved_as_it_is(): void
    {
        $this->rawEnv = "APP_NAME=Shop\n\n# Mail\nMAIL_MAILER=ses      # aligned\nMAIL_FROM_NAME=\"\${APP_NAME}\"\n";
        $typed = "APP_NAME=Shop\n\n# Mail\nMAIL_MAILER=ses      # aligned\nMAIL_FROM_ADDRESS=\"noreply@example.com\"   \nMAIL_FROM_NAME=\"\${APP_NAME}\"\n";

        $page = $this->envTab()
            ->call('openEnvText', 'edit')
            ->assertSet('envTextMode', 'edit')
            ->assertSet('envTextRaw', true)
            ->assertSet('envText', $this->rawEnv)
            ->assertPageSays('saveEnvText')
            ->call('saveEnvText')
            ->assertSet('envTextMode', 'edit'); // nothing changed: nothing sent

        $this->assertTrue(Http::recorded(fn (Request $r) => $r->method() === 'PUT' && str_ends_with((string) parse_url($r->url(), PHP_URL_PATH), '/env/raw'))->isEmpty());

        $page->set('envText', $typed)
            ->call('saveEnvText')
            ->assertHasNoErrors()
            ->assertSet('envTextMode', null)
            ->assertSet('envTextRaw', false);

        $sent = Http::recorded(fn (Request $r) => $r->method() === 'PUT' && parse_url($r->url(), PHP_URL_PATH) === '/api/apps/shop/env/raw');
        $this->assertCount(1, $sent);
        $this->assertSame($typed, $sent->first()[0]->data()['text'], 'byte for byte: no quotes added, no blanks trimmed, the comments and the blank line kept');
        $this->assertNull($this->envSaved(), 'not through set/unset');
    }

    #[Test]
    public function the_file_is_not_opened_over_unsaved_changes_in_the_list(): void
    {
        $this->rawEnv = "APP_NAME=Shop\n";

        $this->envTab()
            ->set('envRows.0.value', 'Other')
            ->call('openEnvText', 'edit')
            ->assertSet('envTextMode', null)
            ->assertDispatched('notify');
    }

    #[Test]
    public function the_list_edited_as_text_replaces_it_a_line_taken_out_removes_the_key(): void
    {
        // A server that cannot give the file as text ($rawEnv null: 404): the list as text.
        $page = $this->envTab()
            ->call('openEnvText', 'edit')
            ->assertSet('envTextMode', 'edit')
            ->assertSet('envText', "APP_NAME=Shop\nAPP_ENV=production\nDB_PASSWORD=s3cret")
            ->assertSet('envTextMode', 'edit')
            // The rows are hidden while the text is what is being edited.
            ->assertDontSee('wire:model="envNewKey"')
            ->set('envText', "APP_ENV=staging\nAPP_NAME=Shop\nQUEUE_CONNECTION=redis\n")
            ->call('applyEnvText')
            ->assertHasNoErrors()
            ->assertSet('envTextMode', null)
            ->assertPageSays('envNewKey');

        $this->assertSame(['APP_ENV', 'APP_NAME', 'QUEUE_CONNECTION'], array_column($page->get('envRows'), 'key'));

        $page->call('saveEnv');
        $saved = $this->envSaved();
        $this->assertSame(['APP_ENV' => 'staging', 'QUEUE_CONNECTION' => 'redis'], $saved['set'] ?? null);
        $this->assertSame(['DB_PASSWORD'], $saved['unset'] ?? null);
    }

    #[Test]
    public function text_that_is_not_an_env_is_refused_and_nothing_changes(): void
    {
        $page = $this->envTab()
            ->call('openEnvText', 'paste')
            ->set('envText', "APP_NAME=ok\nthis is not a variable\nBAD=\"never closed\n")
            ->call('applyEnvText')
            ->assertHasErrors(['envText'])
            ->assertSet('envTextMode', 'paste')
            ->assertSee('Line 2: expected KEY=value.');

        $this->assertSame(['APP_NAME', 'APP_ENV', 'DB_PASSWORD'], array_column($page->get('envRows'), 'key'));

        $page->set('envText', '')->call('applyEnvText')->assertHasErrors(['envText']);
        $page->call('closeEnvText')->assertSet('envTextMode', null)->assertSet('envText', '');
        // A mode the page does not have opens nothing.
        $page->call('openEnvText', 'raw')->assertSet('envTextMode', null);
    }

    #[Test]
    public function the_red_line_above_the_page_goes_once_the_server_takes_work_again(): void
    {
        $this->deployFails = true;
        $page = TestableScreen::open(AppDetail::class, ['name' => 'shop'])
            ->call('deploy')
            ->assertSet('showJobOverlay', false)
            ->assertSet('error', fn (?string $e) => str_contains((string) $e, 'Panel API error (HTTP 500)'));

        // 5.0.0 kept it there until the page was opened again, whatever came after.
        $this->deployFails = false;
        $page->call('deploy')
            ->assertSet('showJobOverlay', true)
            ->assertSet('error', null);
    }

    #[Test]
    public function the_overlay_of_a_running_job_follows_its_output(): void
    {
        $page = TestableScreen::open(AppDetail::class, ['name' => 'shop'])
            ->call('deploy')
            ->assertSet('showJobOverlay', true)
            ->assertData('job.live_lines', [])
            ->assertPageSays("t('Waiting for the server…')");

        // cipi/api 1.44: a running job says what its command has printed so far.
        $this->job['output'] = "\e[0;36m→\e[0m Deploying shop…\ntask deploy:vendors\n";
        $page->call('pollJob')
            ->assertSet('jobRunning', true)
            ->assertSet('activeJobOutput', "→ Deploying shop…\ntask deploy:vendors")
            ->assertData('job.live_lines', ['→ Deploying shop…', 'task deploy:vendors']);

        // Finished: the whole output, no longer "live".
        $this->job = ['status' => 'completed', 'exit_code' => 0, 'output' => "→ Deploying shop…\ntask deploy:vendors\ntask deploy:symlink\n✓ Deployed", 'result' => null];
        $page->call('pollJob')
            ->assertSet('jobRunning', false)
            ->assertData('job.live_lines', [])
            ->assertSet('activeJobOutput', fn (?string $o) => str_contains((string) $o, 'task deploy:symlink'));
    }

    #[Test]
    public function the_copy_buttons_of_a_job_copy_what_it_printed_last(): void
    {
        // The report (4.x): Copy and MD in the summary of a finished job did nothing after its output had been
        // followed live. The terminal copies the lines it shows, and each stage is a terminal of its own: the
        // lines it is given are the job's — live while it runs, its whole output once it has ended.
        $page = TestableScreen::open(AppDetail::class, ['name' => 'shop'])
            ->call('deploy')
            ->assertSet('activeJobOutput', null)
            ->assertData('job.live_lines', []);

        $this->job['output'] = "→ Deploying shop…\n";
        $page->call('pollJob')->assertData('job.live_lines', ['→ Deploying shop…']);

        $this->job['output'] = "→ Deploying shop…\ntask deploy:vendors\n";
        $page->call('pollJob')->assertData('job.live_lines', ['→ Deploying shop…', 'task deploy:vendors']);

        $this->job = ['status' => 'completed', 'exit_code' => 0, 'output' => "→ Deploying shop…\ntask deploy:vendors\n  It's \"live\" & <done>\n✓ Deployed", 'result' => null];
        $page->call('pollJob')
            ->assertSet('jobRunning', false)
            ->assertData('job.live_lines', [])
            // As it was printed: the page writes it as text, nothing of it is markup.
            ->assertSet('activeJobOutput', "→ Deploying shop…\ntask deploy:vendors\n  It's \"live\" & <done>\n✓ Deployed")
            ->assertPageSays(['<Terminal key="live" lines={live}', '<Terminal key="output" lines={output}', "t('Copy as a Markdown code block')"]);
    }

    #[Test]
    public function the_clock_of_a_job_reads_its_end_from_the_page(): void
    {
        // On Livewire 3 the clock of a finished job kept counting: its end was Alpine state, set once. Here the
        // start and the end are the screen's, and the clock stops when the end is there.
        $page = TestableScreen::open(AppDetail::class, ['name' => 'shop'])
            ->call('deploy')
            ->assertSet('activeJobStartedAt', fn ($v) => is_int($v) && $v > 1_700_000_000_000)
            ->assertSet('activeJobFinishedAt', null);

        $this->job = ['status' => 'completed', 'exit_code' => 0, 'output' => '✓ Deployed', 'result' => null];
        $page->call('pollJob')
            ->assertSet('activeJobFinishedAt', fn ($v) => is_int($v) && $v >= $page->get('activeJobStartedAt'))
            ->assertPageSays(['function Elapsed({ start, end }', 'if (end) {']);
    }

    #[Test]
    public function a_deploy_on_an_older_api_is_followed_through_its_log(): void
    {
        // Before 1.44 a running job has no output; the page already reads the last lines of deploy.log.
        $this->deployStatus = [
            'app' => 'shop', 'state' => 'running', 'running' => true, 'phase' => 'deploy', 'queued' => false, 'locked' => true,
            'current' => ['trigger' => 'cli', 'branch' => 'main', 'from_release' => '62', 'started_at' => '2026-11-25T18:32:49+0100', 'elapsed' => 20, 'pids' => [4242]],
            'last' => null,
            'log' => '/home/shop/logs/deploy.log',
            'tail' => ['[2026-11-25 18:32:50] task deploy:update_code', '[2026-11-25 18:33:10] task deploy:vendors'],
        ];

        TestableScreen::open(AppDetail::class, ['name' => 'shop'])
            ->call('deploy')
            ->call('pollJob')
            ->call('pollDeployStatus')
            ->assertSet('jobRunning', true)
            ->assertSet('activeJobOutput', null)
            ->assertData('job.live_lines', ['[2026-11-25 18:32:50] task deploy:update_code', '[2026-11-25 18:33:10] task deploy:vendors']);
    }

    #[Test]
    public function the_deploys_show_the_title_of_their_commit(): void
    {
        $this->audit = [
            ['seq' => 1, 'ts' => '2026-11-20T08:00:00Z', 'event' => 'published', 'release' => '28', 'commit' => '9d1f3a5c7e2b4d6f8a0c1e3b5d7f9a2c4e6b8d0f', 'subject' => 'Fix checkout <b>tax</b> rounding', 'origin' => 'webhook', 'trigger' => 'push', 'operator' => '', 'ip' => '', 'claimed' => []],
            // A server before Cipi 5.14.0, or a commit its clone no longer has: no subject.
            ['seq' => 2, 'ts' => '2026-11-21T08:00:00Z', 'event' => 'published', 'release' => '29', 'commit' => 'a71d0c94e2f35b8c61d7e0a9b3f4c2d1e8a7b6c5', 'origin' => 'webhook', 'trigger' => 'push', 'operator' => '', 'ip' => '', 'claimed' => []],
        ];

        // As text: React writes it, and a subject is never markup. The deploy without one has none.
        TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'deploy')
            ->assertSee('9d1f3a5')
            ->assertListed('tab.rows', ['subject' => 'Fix checkout <b>tax</b> rounding'])
            ->assertListed('tab.rows', ['subject' => null])
            ->assertPageSays('{row.subject}');
    }

    #[Test]
    public function the_deploy_pipeline_says_which_worker_hook_applies(): void
    {
        TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'deploy')
            ->assertSet('app.horizon', false)
            ->assertData('tab.runs_horizon', false)
            ->assertPageSays('This app does not run Horizon')
            ->assertPageSays('Skipped: no Horizon here');

        $this->shop['horizon'] = 'true';
        TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'deploy')
            ->assertSet('app.horizon', true)
            ->assertData('tab.runs_horizon', true)
            ->assertPageSays('Restart Horizon');

        // A server that does not say: neither claim.
        unset($this->shop['horizon']);
        TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'deploy')
            ->assertData('tab.runs_horizon', null)
            ->assertPageSays('can both stay on');
    }

    #[Test]
    public function the_server_page_shows_its_ipv6_address_when_it_has_one(): void
    {
        TestableScreen::open(ServerManage::class, ['serverId' => $this->server->id])->call('init')
            ->assertPageSays('Public IPv6')
            ->assertSet('status.system.ipv6', '2001:db8:24::1');

        // An API before 1.44, a server without IPv6, or something that is not an address: no row.
        foreach ([null, '', 'fe80::1%eth0; id', '203.0.113.24'] as $value) {
            $this->system['ipv6'] = $value;
            TestableScreen::open(ServerManage::class, ['serverId' => $this->server->id])->call('init')
                ->assertSet('status.system.ipv6', null);
        }
    }
}
