<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\AppDetail;
use CipiGui\Screens\Databases;
use CipiGui\Screens\ServerManage;
use CipiGui\Models\CipiServer;
use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Support\Theme;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * 4.27.0 (Cipi 5.34.0, cipi/api 1.62): the deploy key of an app — shown, and
 * regenerated also when the Git forge refuses the new one; how verbose a
 * deploy is; and a database server replaced, or taken off the machine.
 */
class Release4270Test extends TestCase
{
    private CipiServer $server;

    /** @var array<string, mixed> GET /api/apps/shop/deploy-key */
    private array $key = [
        'app' => 'shop', 'public_key' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOldKeyOldKeyOldKey shop@cipi', 'type' => 'ed25519', 'fingerprint' => 'SHA256:oldOLDoldOLD',
        'repository' => 'git@github.com:acme/shop.git', 'branch' => 'main', 'public_repository' => false, 'needed' => true,
        'provider' => 'github', 'provider_label' => 'GitHub', 'token' => true, 'registered' => true, 'key_id' => '100', 'title' => 'cipi:shop',
        'where' => ['GitHub: repository → Settings → Deploy keys → Add deploy key'],
    ];

    /** What the forge does with a new key: `ok`, or `refuse`. */
    private string $forge = 'ok';

    /** The deploy-key routes exist (cipi/api 1.62+). */
    private bool $current = true;

    /** @var array<string, mixed> GET /api/dbs/engines */
    private array $engines = [
        'default' => 'mariadb', 'local' => true,
        'engines' => [
            ['engine' => 'mariadb', 'status' => 'installed', 'port' => 3306, 'default' => true, 'server' => 'mariadb', 'label' => 'MariaDB'],
            ['engine' => 'pgsql', 'status' => 'not_installed', 'port' => null, 'default' => false, 'label' => 'PostgreSQL'],
        ],
    ];

    /** @var array<string, mixed> GET /api/dbs/engines/mariadb/uninstall */
    private array $plan = [
        'engine' => 'mariadb', 'server' => 'mariadb', 'label' => 'MariaDB', 'default' => true, 'answers' => true,
        'databases' => ['shop', 'wpdb'], 'registry' => ['shop'],
        'apps' => [['app' => 'shop', 'database' => 'local'], ['app' => 'ext', 'database' => 'prod.abc.rds.amazonaws.com'], ['app' => 'lite', 'database' => 'sqlite']],
        'apps_local' => ['shop'], 'apps_elsewhere' => ['ext', 'lite'],
        'switch' => ['to' => 'mysql', 'label' => 'MySQL', 'possible' => false],
        'remove' => ['needs_force' => true, 'default_after' => null, 'engines_after' => []],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $method = $request->method();
            $missing = Http::response(['message' => 'The route could not be found.'], 404);

            return match (true) {
                $path === '/api/apps/shop' && $method === 'GET' => Http::response(['data' => ['app' => 'shop', 'domain' => 'shop.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'custom' => false, 'aliases' => [],
                    'repository' => 'git@github.com:acme/shop.git', 'branch' => 'main', 'webhook_auto' => true, 'public_repository' => false]]),

                $path === '/api/apps/shop/deploy-key' && $method === 'GET' => $this->current ? Http::response(['data' => $this->key]) : $missing,
                $path === '/api/apps/shop/deploy-key/regenerate' && $method === 'POST' => match (true) {
                    ! $this->current => $missing,
                    $this->forge === 'running' => Http::response(['error' => "A deploy of 'shop' is running: a new key now would break it", 'forge_refused' => false], 422),
                    $this->forge === 'refuse' && ! ($request->data()['manual'] ?? false) => Http::response([
                        'error' => "GitHub did not take the new key: GitHub deploy key failed (HTTP 404): 'acme/shop' is not visible to the saved token",
                        'forge_refused' => true, 'hint' => 'manual',
                    ], 422),
                    default => Http::response(['data' => $this->regenerated((bool) ($request->data()['manual'] ?? false))]),
                },

                in_array($path, ['/api/apps/shop/deploy', '/api/apps/shop/deploy/rollback'], true) && $method === 'POST' => Http::response(['job_id' => 'job-deploy', 'status' => 'pending'], 202),

                $path === '/api/dbs/engines' && $method === 'GET' => Http::response(['data' => $this->engines]),
                $path === '/api/dbs/engines/'.$this->plan['server'].'/uninstall' && $method === 'GET' => Http::response(['data' => $this->plan]),
                str_starts_with($path, '/api/dbs/engines/') && str_ends_with($path, '/uninstall') && $method === 'GET' => $missing,
                str_starts_with($path, '/api/dbs/engines/') && str_ends_with($path, '/uninstall') && $method === 'POST' => Http::response(['job_id' => 'job-uninstall', 'status' => 'pending'], 202),
                $path === '/api/jobs/job-uninstall' => Http::response(['data' => ['id' => 'job-uninstall', 'type' => 'db-uninstall', 'status' => 'completed', 'exit_code' => 0, 'output' => '✓ MariaDB removed',
                    'result' => ['engine' => 'mariadb', 'action' => 'removed', 'server' => 'mariadb', 'installed' => false, 'databases' => ['shop', 'wpdb'],
                        'dumps' => '/var/backups/cipi-db-uninstall/mariadb-20261217120000', 'data_kept' => '/var/lib/mysql.mariadb-removed-20261217120000',
                        'apps_local' => ['shop'], 'apps_elsewhere' => ['ext'], 'default' => null, 'engines' => []]]]),
                $path === '/api/dbs' && $method === 'GET' => Http::response(['data' => []]),
                default => Http::response(['data' => []]),
            };
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    /**
     * POST /api/apps/shop/deploy-key/regenerate, as the server answers it: the
     * key on the forge, or — by hand — made without asking it.
     *
     * @return array<string, mixed>
     */
    private function regenerated(bool $manual): array
    {
        $previous = $this->key['fingerprint'];
        $this->key = [
            'public_key' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAINewKeyNewKeyNewKey shop@cipi', 'fingerprint' => 'SHA256:newNEWnewNEW',
            'registered' => ! $manual, 'key_id' => $manual ? null : '101',
        ] + $this->key;

        return $this->key + [
            'regenerated' => true, 'manual' => $manual, 'forge_error' => null, 'previous_fingerprint' => $previous, 'previous_removed' => ! $manual,
            'repository_access' => $manual ? null : 'ok', 'repository_error' => null,
        ];
    }

    private function deployTab(): \CipiGui\Screens\Testing\TestableScreen
    {
        return TestableScreen::query(['tab' => 'deploy'])->test(AppDetail::class, ['name' => 'shop']);
    }

    private function enginesTab(): \CipiGui\Screens\Testing\TestableScreen
    {
        return TestableScreen::query(['tab' => 'engines'])->test(ServerManage::class, ['serverId' => $this->server->id])->call('init');
    }

    /** @return list<array<string, mixed>> the bodies of the requests of this method to this path, in order */
    private function sent(string $method, string $path): array
    {
        return Http::recorded(fn (Request $r) => $r->method() === $method && parse_url($r->url(), PHP_URL_PATH) === $path)
            ->map(fn (array $pair) => $pair[0]->data())->values()->all();
    }

    #[Test]
    public function the_version_is_4_27_0(): void
    {
        $this->assertTrue(version_compare(Theme::VERSION, '4.27.0', '>='));
    }

    // ── The deploy key ────────────────────────────────────────────────

    #[Test]
    public function the_deploy_tab_shows_the_key_its_fingerprint_and_that_cipi_put_it_on_the_forge(): void
    {
        $this->deployTab()
            ->assertSet('deployKey.registered', true)
            ->assertSee('ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOldKeyOldKeyOldKey shop@cipi')
            ->assertSee('SHA256:oldOLDoldOLD')
            ->assertSee('ed25519')
            ->assertSee('git@github.com:acme/shop.git')
            ->assertData('tab.key_forge', 'GitHub')
            ->assertPageSays(["t('Added to the repository on :forge by Cipi'", 'Copy the deploy key', '{canDeploy && !st.deployKeyRefused && ('])
            ->assertData('tab.key_confirm', fn (string $c) => str_contains($c, 'If GitHub refuses, nothing changes.'));
    }

    #[Test]
    public function a_repository_on_hub_is_read_with_a_token_and_the_key_goes_nowhere(): void
    {
        $this->key = ['repository' => 'https://hub.example.com/git/acme/shop.git', 'provider' => 'hub', 'provider_label' => 'Hub', 'needed' => false, 'reads_with' => 'token',
            'registered' => false, 'key_id' => null, 'where' => []] + $this->key;

        $this->deployTab()
            ->assertSet('deployKey.reads_with', 'token')
            ->assertData('tab.key_forge', 'Hub')
            ->assertPageSays(["dk.reads_with === 'token' ? (", "read over https with a deploy token of the app's own. This key is not used there."])
            ->assertData('tab.key_confirm', fn (string $c) => str_contains($c, 'reads its repository without a key, so deploys go on as they are'));
    }

    #[Test]
    public function a_key_cipi_did_not_put_there_says_where_to_add_it_and_what_a_new_one_costs(): void
    {
        $this->key = ['registered' => false, 'token' => false, 'key_id' => null] + $this->key;

        $this->deployTab()
            ->assertSet('deployKey.registered', false)->assertSet('deployKey.token', false)
            ->assertPageSays("t(': the server has no token for :forge'")
            ->assertSee('GitHub: repository → Settings → Deploy keys → Add deploy key')
            ->assertData('tab.key_confirm', fn (string $c) => str_contains($c, 'deploys of shop fail until you add the new key there yourself'));
    }

    #[Test]
    public function a_new_key_the_forge_takes_is_shown_with_what_became_of_the_old_one(): void
    {
        $this->deployTab()
            ->call('regenerateDeployKey')
            ->assertDispatched('notify', type: 'success')
            ->assertSet('deployKeyChanged.registered', true)
            ->assertSee('SHA256:newNEWnewNEW')
            ->assertPageSays('The old key was taken off the repository.')
            ->assertPageSays('The server reads the repository with the new one.');

        $this->assertSame([['manual' => false]], $this->sent('POST', '/api/apps/shop/deploy-key/regenerate'));
    }

    #[Test]
    public function a_forge_that_refuses_changes_nothing_and_the_key_can_be_made_by_hand(): void
    {
        $this->forge = 'refuse';
        $page = $this->deployTab()
            ->call('regenerateDeployKey')
            ->assertSet('deployKeyRefused', fn ($v) => ! empty($v))
            ->assertPageSays("t(':forge did not take the new key — nothing changed'")
            ->assertSee("'acme/shop' is not visible to the saved token")
            ->assertPageSays('Make it anyway — I add it to the repository by hand')
            // Nothing changed: the key is the one it was.
            ->assertSee('SHA256:oldOLDoldOLD')
            ->assertSet('deployKeyChanged', null);

        $page->call('regenerateDeployKey', true)
            ->assertSet('deployKeyRefused', null)
            ->assertSet('deployKeyChanged.registered', false)
            ->assertSet('deployKey.registered', false)
            ->assertSee('ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAINewKeyNewKeyNewKey shop@cipi')
            ->assertPageSays("t('Deploys of :app fail until the key below is on the repository, as a read-only deploy key.'")
            ->assertSee('GitHub: repository → Settings → Deploy keys → Add deploy key')
            // The key to take off the repository afterwards.
            ->assertSet('deployKeyChanged.previous', 'SHA256:oldOLDoldOLD')
            ->assertDispatched('notify', type: 'info');

        $this->assertSame([['manual' => false], ['manual' => true]], $this->sent('POST', '/api/apps/shop/deploy-key/regenerate'));
    }

    #[Test]
    public function another_refusal_of_the_server_is_shown_in_its_words_without_the_way_by_hand(): void
    {
        $this->forge = 'running';

        $this->deployTab()
            ->call('regenerateDeployKey')
            ->assertSet('deployKeyError', fn ($v) => ! empty($v))
            ->assertSee("A deploy of 'shop' is running")
            ->assertDontSee('data-deploy-key-refused')
            ->assertDontSee('data-deploy-key-manual');
    }

    #[Test]
    public function a_new_key_needs_the_deploy_ability(): void
    {
        $mario = $this->member();
        Access::replaceGrants($mario->id, [], [$this->server->id => ['shop' => ['view']]]);
        $this->actingAs($mario);

        $this->deployTab()
            ->assertSee('SHA256:oldOLDoldOLD')
            ->assertDontSee('data-deploy-key-regenerate')
            ->call('regenerateDeployKey')
            ->call('regenerateDeployKey', true);

        $this->assertSame([], $this->sent('POST', '/api/apps/shop/deploy-key/regenerate'));
    }

    #[Test]
    public function a_server_without_the_route_says_what_to_update_and_offers_no_verbosity(): void
    {
        $this->current = false;

        $this->deployTab()
            ->assertSet('deployKeyUnavailable', fn (?string $v) => str_contains((string) $v, 'needs an up-to-date Cipi on this server'))
            ->assertSet('deployVerbosityKnown', false)
            // What such a server would not read is not sent to it.
            ->set('deployVerbose', 3)
            ->call('deploy');

        $this->assertSame([[]], $this->sent('POST', '/api/apps/shop/deploy'));
    }

    // ── How verbose a deploy is ───────────────────────────────────────

    #[Test]
    public function a_deploy_and_a_rollback_take_the_verbosity_chosen(): void
    {
        $page = $this->deployTab()
            ->assertSet('deployVerbosityKnown', true)
            ->assertListed('tab.verbosity', ['value' => 2, 'option' => '-vv'])
            ->assertPageSays('To find where a deploy waits')
            ->call('deploy');
        $this->assertSame([[]], $this->sent('POST', '/api/apps/shop/deploy'));

        $page->call('dismissJob')->set('deployVerbose', 2)->call('deploy')->assertSet('jobLabel', 'Deploy shop -vv');
        $this->assertSame([[], ['verbose' => 2]], $this->sent('POST', '/api/apps/shop/deploy'));

        $page->set('deployVerbose', 3)->call('rollback')->assertSet('jobLabel', 'Roll back shop -vvv');
        $this->assertSame([['verbose' => 3]], $this->sent('POST', '/api/apps/shop/deploy/rollback'));

        // Never anything else than 0 to 3.
        $page->set('deployVerbose', 9)->call('deploy');
        $this->assertSame(['verbose' => 3], $this->sent('POST', '/api/apps/shop/deploy')[2]);
    }

    // ── A database server replaced, or removed ────────────────────────

    #[Test]
    public function an_installed_engine_can_be_uninstalled_and_one_that_is_not_cannot(): void
    {
        $this->enginesTab()
            // The page offers it for an installed server, and only where the server says it can (its `local` key).
            ->assertPageSays("const canUninstall = ready && d.canManage && replaceable && ['mariadb', 'pgsql'].includes(key);")
            ->assertData('tab.replaceable', true)
            ->assertListed('enginesData.engines', ['engine' => 'mariadb', 'status' => 'installed'])
            ->assertListed('enginesData.engines', ['engine' => 'pgsql', 'status' => 'not_installed'])
            ->assertSet('enginesData.local', true);
    }

    #[Test]
    public function a_server_that_does_not_say_whether_it_has_a_database_server_offers_no_uninstall(): void
    {
        unset($this->engines['local']);

        $this->enginesTab()
            ->assertDontSee('data-engine-uninstall=')
            ->assertDontSee('data-no-local-db')
            ->assertPageSays('sudo cipi db switch mysql');
    }

    #[Test]
    public function the_plan_says_what_a_removal_does_and_why_it_cannot_be_replaced(): void
    {
        $this->enginesTab()
            ->call('openUninstall', 'mariadb')
            ->assertSet('uninstallEngine', 'mariadb')
            ->assertData('tab.uninstall.label', 'MariaDB')
            ->assertData('tab.uninstall.canSwitch', false)
            ->assertData('tab.uninstall.switch', 'MySQL')
            ->assertPageSays(["t('Uninstall :engine'", "t('Replace it with :engine'", 'the data is not converted'])
            ->assertData('tab.uninstall.databases', fn (array $d) => count($d) === 2)
            ->assertData('tab.uninstall.local', fn (array $l) => count($l) === 1)
            // Nothing else to choose: the removal is shown at once.
            ->assertSet('uninstallAction', 'remove')
            ->assertSee('wpdb')
            ->assertPageSays('A last dump of each is kept on the server')
            ->assertPageSays('the data directory is moved aside, not deleted')
            ->assertPageSays('No last dump')
            ->assertPageSays('One app still reads this server')
            ->assertPageSays('Remove it although this app still reads it')
            ->assertData('tab.uninstall.elsewhere', ['ext', 'lite'])
            ->assertSee('No database server is left on this machine');

        $this->assertSame([], $this->sent('POST', '/api/dbs/engines/mariadb/uninstall'));
    }

    #[Test]
    public function a_removal_is_not_sent_without_its_confirmations(): void
    {
        $page = $this->enginesTab()->call('openUninstall', 'mariadb');

        $page->call('uninstallEngineNow')->assertHasErrors(['uninstallForce', 'uninstallConfirmation']);
        $page->set('uninstallForce', true)->call('uninstallEngineNow')->assertHasErrors('uninstallConfirmation')->assertHasNoErrors('uninstallForce');
        $page->set('uninstallForce', false)->set('uninstallConfirmation', 'mariadb')->call('uninstallEngineNow')->assertHasErrors('uninstallForce');
        // It cannot be replaced here, whatever is asked.
        $page->set('uninstallAction', 'switch')->call('uninstallEngineNow')->assertHasErrors('uninstallAction');

        $this->assertSame([], $this->sent('POST', '/api/dbs/engines/mariadb/uninstall'));
    }

    #[Test]
    public function a_confirmed_removal_runs_as_a_job_and_says_where_the_dumps_and_the_data_are(): void
    {
        $this->enginesTab()
            ->call('openUninstall', 'mariadb')
            ->set('uninstallForce', true)
            ->set('uninstallNoDump', true)
            ->set('uninstallConfirmation', 'mariadb')
            ->call('uninstallEngineNow')
            ->assertHasNoErrors()
            ->assertSet('uninstallEngine', null)
            ->assertSet('jobLabel', 'Remove MariaDB')
            ->assertSet('jobRunning', true)
            ->call('pollJob')
            ->assertSet('activeJobStatus', 'completed')
            ->assertData('job.engine_gone.action', 'removed')
            ->assertData('job.engine_gone.label', 'MariaDB')
            ->assertPageSays("t(':label was removed from this server'")
            ->assertSee('/var/backups/cipi-db-uninstall/mariadb-20261217120000')
            ->assertSee('/var/lib/mysql.mariadb-removed-20261217120000')
            ->assertPageSays('none — no database server on this machine');

        $this->assertSame([['action' => 'remove', 'force' => true, 'no_dump' => true]], $this->sent('POST', '/api/dbs/engines/mariadb/uninstall'));
    }

    #[Test]
    public function a_server_with_no_databases_on_the_port_can_be_replaced_and_mysql_is_asked_for_by_its_name(): void
    {
        $this->engines['engines'][0] = ['server' => 'mysql', 'label' => 'MySQL'] + $this->engines['engines'][0];
        $this->plan = ['server' => 'mysql', 'label' => 'MySQL', 'databases' => [], 'apps' => [], 'apps_local' => [], 'apps_elsewhere' => [],
            'switch' => ['to' => 'mariadb', 'label' => 'MariaDB', 'possible' => true], 'remove' => ['needs_force' => false, 'default_after' => null, 'engines_after' => []]] + $this->plan;

        $this->enginesTab()
            ->call('openUninstall', 'mariadb')
            ->assertSet('uninstallEngine', 'mysql')
            ->assertData('tab.uninstall.canSwitch', true)
            ->assertSet('uninstallAction', '')
            ->assertPageSays('Choose one')
            ->call('uninstallEngineNow')
            ->assertHasErrors('uninstallAction')
            ->set('uninstallAction', 'switch')
            ->call('uninstallEngineNow')
            ->assertHasNoErrors()
            ->assertSet('jobLabel', 'Replace MySQL with MariaDB');

        // A replacement takes neither `force` nor `no_dump`.
        $this->assertSame([['action' => 'switch']], $this->sent('POST', '/api/dbs/engines/mysql/uninstall'));
    }

    #[Test]
    public function a_server_that_does_not_answer_is_removed_only_without_a_dump(): void
    {
        $this->plan = ['answers' => false, 'databases' => [], 'apps_local' => [], 'remove' => ['needs_force' => false, 'default_after' => 'pgsql', 'engines_after' => ['pgsql']]] + $this->plan;

        $this->enginesTab()
            ->call('openUninstall', 'mariadb')
            ->assertData('tab.uninstall.answers', false)
            ->assertSee('PostgreSQL becomes the default engine')
            ->set('uninstallConfirmation', 'mariadb')
            ->call('uninstallEngineNow')
            ->assertHasErrors('uninstallNoDump')
            ->set('uninstallNoDump', true)
            ->call('uninstallEngineNow')
            ->assertHasNoErrors();

        $this->assertSame([['action' => 'remove', 'force' => false, 'no_dump' => true]], $this->sent('POST', '/api/dbs/engines/mariadb/uninstall'));
    }

    #[Test]
    public function uninstalling_needs_manage_on_the_server(): void
    {
        $mario = $this->member();
        Access::replaceGrants($mario->id, [$this->server->id => Access::VIEW], []);
        $this->actingAs($mario);

        $this->enginesTab()
            ->assertDontSee('data-engine-uninstall=')
            ->call('openUninstall', 'mariadb')
            ->assertSet('uninstallEngine', null);

        $this->assertSame([], $this->sent('GET', '/api/dbs/engines/mariadb/uninstall'));
    }

    #[Test]
    public function a_machine_with_no_database_server_says_so(): void
    {
        $this->engines = ['default' => null, 'local' => false, 'engines' => [
            ['engine' => 'mariadb', 'status' => 'not_installed', 'port' => null, 'default' => false, 'label' => 'MariaDB'],
            ['engine' => 'pgsql', 'status' => 'not_installed', 'port' => null, 'default' => false, 'label' => 'PostgreSQL'],
        ]];

        $this->enginesTab()
            ->assertSet('enginesData.local', false)
            ->assertNotListed('enginesData.engines', ['status' => 'installed'])
            ->assertPageSays('No database server on this machine')
            ->assertPageSays('read their database elsewhere');

        TestableScreen::open(Databases::class)->call('loadDatabases')
            ->assertData('nothingLocal', true)
            ->assertPageSays('No database server on this machine')
            ->assertPageSays('Server → Databases')
            ->assertPageSays('No database server here');
    }

    // ── The API client ────────────────────────────────────────────────

    #[Test]
    public function the_client_sends_what_the_api_reads_and_keeps_the_forge_refusal(): void
    {
        $api = CipiApiClient::for($this->server);

        $this->assertSame('SHA256:oldOLDoldOLD', $api->deployKey('shop')['fingerprint']);
        $this->assertTrue($api->listDatabaseEngines()['local']);
        $this->assertSame(['shop'], $api->dbEngineUninstallPlan('mariadb')['apps_local']);

        $api->uninstallDbEngine('pgsql', 'remove', true, false);
        $this->assertSame([['action' => 'remove', 'force' => true, 'no_dump' => false]], $this->sent('POST', '/api/dbs/engines/pgsql/uninstall'));

        $api->deployRollback('shop', 1);
        $api->deploy('shop', 7);
        $this->assertSame([['verbose' => 1]], $this->sent('POST', '/api/apps/shop/deploy/rollback'));
        $this->assertSame([['verbose' => 3]], $this->sent('POST', '/api/apps/shop/deploy'));

        $this->forge = 'refuse';
        try {
            $api->regenerateDeployKey('shop');
            $this->fail('The forge refused: an exception.');
        } catch (CipiApiException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertTrue($e->forgeRefused());
            $this->assertStringContainsString('GitHub did not take the new key', $e->getMessage());
        }

        $this->forge = 'running';
        try {
            $api->regenerateDeployKey('shop');
            $this->fail('A deploy is running: an exception.');
        } catch (CipiApiException $e) {
            $this->assertFalse($e->forgeRefused());
        }
    }
}
