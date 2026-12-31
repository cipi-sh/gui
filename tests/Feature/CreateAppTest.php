<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\Apps;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

class CreateAppTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $jobResult = [];

    /** @var array<int, array<string, mixed>> The engines the server reports: MariaDB alone unless a test says otherwise. */
    private array $engines = [['engine' => 'mariadb', 'status' => 'running', 'default' => true]];

    /** @var array<string, bool> What the server says of itself beside its engines: `local`, `apps_elsewhere`. */
    private array $enginesSay = [];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $path === '/api/apps' && $request->method() === 'POST' => Http::response(['job_id' => 'job-1', 'status' => 'pending'], 202),
                $path === '/api/apps' => Http::response(['data' => []]),
                $path === '/api/dbs/engines' => Http::response(['data' => ['default' => 'mariadb', 'engines' => $this->engines] + $this->enginesSay]),
                $path === '/api/php' => Http::response(['data' => ['default' => '8.5', 'versions' => [['version' => '8.5']]]]),
                str_starts_with($path, '/api/jobs/') => Http::response(['data' => [
                    'id' => 'job-1', 'type' => 'app-create', 'status' => 'completed', 'output' => '✓ App created', 'result' => $this->jobResult,
                ]]),
                default => Http::response(['data' => []]),
            };
        });

        $server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $server->id]);
    }

    private function createForm(): \CipiGui\Screens\Testing\TestableScreen
    {
        return TestableScreen::open(Apps::class)
            ->call('openCreate')
            ->set('user', 'shop')
            ->set('domain', 'shop.example.com')
            ->set('repository', 'git@github.com:acme/shop.git');
    }

    /** @return array<string, mixed>|null */
    private function createPayload(): ?array
    {
        $sent = Http::recorded(fn (Request $r) => $r->method() === 'POST' && parse_url($r->url(), PHP_URL_PATH) === '/api/apps');

        return $sent->isEmpty() ? null : $sent->first()[0]->data();
    }

    #[Test]
    public function a_laravel_app_sends_the_build_command_as_node_build(): void
    {
        $this->createForm()
            ->assertPageSays('Build command')
            ->assertData('buildPlaceholder', 'npm ci && npm run build')
            ->set('assetBuild', '  npm ci && npm run build  ')
            ->call('createApp')
            ->assertHasNoErrors()
            ->assertSet('showJobOverlay', true);

        $payload = $this->createPayload();
        $this->assertSame('npm ci && npm run build', $payload['node_build']);
        $this->assertFalse($payload['custom']);
    }

    #[Test]
    public function an_empty_build_command_is_not_sent(): void
    {
        $this->createForm()->call('createApp')->assertHasNoErrors();

        $this->assertArrayNotHasKey('node_build', $this->createPayload());
    }

    #[Test]
    public function the_environment_defaults_to_production_and_offers_the_usual_labels(): void
    {
        $this->createForm()
            ->assertSet('env', 'production')
            ->assertPageSays('Environment')
            ->assertPageSays('<datalist id="app-env-options">')
            ->assertData('envSuggestions', fn (array $s) => array_values(array_intersect(['staging', 'development', 'testing'], $s)) === ['staging', 'development', 'testing'])
            ->call('createApp')
            ->assertHasNoErrors();

        $this->assertSame('production', $this->createPayload()['env']);
    }

    #[Test]
    public function any_label_matching_the_rule_is_sent_as_env_and_kept_in_the_draft(): void
    {
        $form = $this->createForm()->set('env', ' qa-2 ');

        // A non-default environment counts as something typed: closing keeps the draft.
        $form->call('closeCreate')->assertSet('createDraft', true)->call('openCreate')->assertSet('env', ' qa-2 ');

        $form->call('createApp')->assertHasNoErrors();

        $this->assertSame('qa-2', $this->createPayload()['env']);

        // A Node app sends it too.
        $this->createForm()->call('setAppKind', 'node')->set('env', 'staging')->call('createApp')->assertHasNoErrors();

        $sent = Http::recorded(fn (Request $r) => $r->method() === 'POST' && parse_url($r->url(), PHP_URL_PATH) === '/api/apps');
        $this->assertSame('staging', $sent->last()[0]->data()['env']);
    }

    #[Test]
    public function the_environment_is_validated_like_the_api(): void
    {
        foreach (['Staging', 'pre prod', '-dev', 'a.b', str_repeat('a', 33), ''] as $bad) {
            $this->createForm()->set('env', $bad)->call('createApp')->assertHasErrors(['env']);
        }

        $this->createForm()->set('env', 'Staging')->call('createApp')
            ->assertSee('Use up to 32 lowercase letters, digits, - or _');

        $this->assertNull($this->createPayload());
    }

    #[Test]
    public function the_build_command_is_validated_like_the_cli(): void
    {
        $this->createForm()
            ->set('assetBuild', 'npm run build | tee build.log')
            ->call('createApp')
            ->assertHasErrors(['assetBuild'])
            ->assertSee('Pipes, redirects, backticks and $( ) are not allowed');

        $this->createForm()
            ->set('assetBuild', 'make assets')
            ->call('createApp')
            ->assertHasErrors(['assetBuild']);

        $this->assertNull($this->createPayload());
    }

    #[Test]
    public function only_laravel_apps_show_and_send_the_build_command(): void
    {
        $form = $this->createForm()->set('assetBuild', 'npm run build');

        $form->call('setAppKind', 'custom')->assertDontSee('app-asset-build');
        $form->call('setAppKind', 'node')->assertDontSee('app-asset-build');
        $form->call('setAppKind', 'laravel')->set('octane', true)->assertPageSays('app-asset-build');

        $form->call('setAppKind', 'custom')->call('createApp')->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertTrue($payload['custom']);
        $this->assertArrayNotHasKey('node_build', $payload);
    }

    #[Test]
    public function a_custom_app_can_be_created_with_a_database_of_its_own(): void
    {
        $form = $this->createForm()->call('setAppKind', 'custom')
            ->assertSet('appKind', 'custom')
            ->assertPageSays("text('dbName'")
            ->assertPageSays('New database')
            ->set('repository', '')
            ->set('dbName', 'WP-Blog')
            ->call('createApp')
            ->assertHasErrors(['dbName']);
        $this->assertNull($this->createPayload(), 'a name that is not a database name never reaches the server');

        $form->set('dbName', ' wpblog ')->call('createApp')->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertTrue($payload['custom']);
        $this->assertSame('wpblog', $payload['db'] ?? null);
        // One engine on the server: it is the one, without a list to choose from.
        $this->assertSame('mariadb', $payload['engine'] ?? null);
    }

    #[Test]
    public function a_wordpress_app_needs_a_repository_and_is_sent_as_its_framework(): void
    {
        $form = $this->createForm()->call('setAppKind', 'wordpress')
            ->assertPageSays('Bedrock')
            ->assertSet('appKind', 'wordpress')
            ->assertPageSays(["t('Required: every deploy is a release of this repository.", "t('No database')", "t('Plugins, themes and WordPress itself come from the repository"])
            ->set('repository', '')
            ->call('createApp')
            ->assertHasErrors(['repository']);
        $this->assertNull($this->createPayload(), 'a WordPress app without a repository never reaches the server: SFTP-only is a custom app');

        $form->set('repository', 'git@github.com:acme/blog.git')
            ->set('wordpressLayout', 'bedrock')
            ->set('assetBuild', ' npm ci && npm run build ')
            ->call('createApp')
            ->assertHasNoErrors()
            ->assertSet('showJobOverlay', true);

        $payload = $this->createPayload();
        $this->assertSame('wordpress', $payload['framework']);
        $this->assertSame('git@github.com:acme/blog.git', $payload['repository']);
        $this->assertSame('web', $payload['docroot']);
        $this->assertSame('npm ci && npm run build', $payload['node_build']);
        $this->assertSame('8.5', $payload['php']);
        // Its database is the server's to make, named like the app, on MySQL/MariaDB: nothing is said.
        foreach (['custom', 'db', 'no_db', 'engine', 'node', 'queue', 'scheduler'] as $absent) {
            $this->assertArrayNotHasKey($absent, $payload);
        }
    }

    #[Test]
    public function a_radicle_project_is_served_from_public_and_an_unknown_layout_is_refused(): void
    {
        $this->createForm()->call('setAppKind', 'wordpress')
            ->assertPageSays("error={s.error('wordpressLayout')}")
            ->assertPageSays('Radicle (roots.io)')
            ->set('repository', 'git@github.com:acme/radicle.git')
            ->set('wordpressLayout', 'radicle')
            ->assertPageSays('WordPress in public/wp')
            ->call('createApp')
            ->assertHasNoErrors();
        $payload = $this->createPayload();
        $this->assertSame('wordpress', $payload['framework']);
        $this->assertSame('public', $payload['docroot']);

        $this->createForm()->call('setAppKind', 'wordpress')
            ->set('repository', 'git@github.com:acme/blog.git')
            ->set('wordpressLayout', 'sage')
            ->call('createApp')
            ->assertHasErrors(['wordpressLayout']);
    }

    #[Test]
    public function a_wordpress_app_can_be_created_without_a_database_or_with_a_named_one(): void
    {
        $this->createForm()->call('setAppKind', 'wordpress')->set('dbName', 'ignored')->set('noDb', true)->call('createApp')->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertTrue($payload['no_db']);
        $this->assertArrayNotHasKey('db', $payload);
        $this->assertArrayNotHasKey('docroot', $payload, 'classic layout: the root of the repository');
    }

    #[Test]
    public function a_symfony_app_has_its_database_unless_told_not_to(): void
    {
        $form = $this->createForm()->call('setAppKind', 'symfony')
            ->assertPageSays('Document root')
            ->assertSet('appKind', 'symfony')
            ->assertPageSays(["text('dbName'", "t('No database')", "t('Messenger worker')"])
            ->set('dbName', 'Bad-Name')
            ->call('createApp')
            ->assertHasErrors(['dbName']);
        $this->assertNull($this->createPayload());

        $form->set('dbName', '')->call('createApp')->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertSame('symfony', $payload['framework']);
        $this->assertArrayNotHasKey('db', $payload, 'named like the app: the server default');
        $this->assertSame('mariadb', $payload['engine'], 'the engine of the database it gets');
        $this->assertArrayNotHasKey('docroot', $payload, 'public is the server default');
        foreach (['custom', 'no_db', 'worker', 'scheduler', 'ssr', 'queue'] as $absent) {
            $this->assertArrayNotHasKey($absent, $payload);
        }
    }

    #[Test]
    public function a_symfony_app_can_name_its_database_or_have_none(): void
    {
        $this->createForm()->call('setAppKind', 'symfony')->set('dbName', 'api')->call('createApp')->assertHasNoErrors();
        $this->assertSame('api', $this->createPayload()['db']);
    }

    #[Test]
    public function a_symfony_app_without_a_database_sends_no_engine(): void
    {
        $this->createForm()->call('setAppKind', 'symfony')->set('docroot', 'web')->set('noDb', true)->call('createApp')->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertSame('web', $payload['docroot']);
        $this->assertTrue($payload['no_db']);
        $this->assertArrayNotHasKey('db', $payload);
        $this->assertArrayNotHasKey('engine', $payload);
    }

    #[Test]
    public function a_symfony_app_can_be_created_with_its_messenger_worker_and_scheduler(): void
    {
        $this->createForm()->call('setAppKind', 'symfony')
            ->assertPageSays('Messenger worker')
            ->set('symfonyWorker', true)
            ->set('symfonyScheduler', true)
            ->call('createApp')
            ->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertTrue($payload['worker']);
        $this->assertTrue($payload['scheduler']);
    }

    #[Test]
    public function a_laravel_rust_app_can_have_inertia_server_side_rendering(): void
    {
        $this->createForm()->call('setAppKind', 'rust')
            ->assertPageSays("t('Inertia server-side rendering')")
            ->set('rustSsr', true)
            ->call('createApp')
            ->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertTrue($payload['ssr']);
        $this->assertArrayNotHasKey('worker', $payload, 'a Symfony option');
    }

    #[Test]
    public function the_options_of_one_type_do_not_follow_to_another(): void
    {
        $this->createForm()->call('setAppKind', 'symfony')->set('symfonyWorker', true)
            ->call('setAppKind', 'wordpress')->call('createApp')->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertSame('wordpress', $payload['framework']);
        $this->assertArrayNotHasKey('worker', $payload);
        $this->assertArrayNotHasKey('scheduler', $payload);
    }

    #[Test]
    public function a_laravel_rust_app_has_its_database_worker_and_scheduler_unless_turned_off(): void
    {
        $this->createForm()->call('setAppKind', 'rust')
            ->assertPageSays('Queue worker')
            ->assertPageSays('Health path')
            ->assertPageSays("t('Laravel for Rust is in beta and this app type is experimental.")
            ->call('createApp')
            ->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertSame('laravel-rust', $payload['framework']);
        $this->assertSame('mariadb', $payload['engine'], 'its database is on the engine chosen (the only one here)');
        foreach (['php', 'node', 'start', 'output', 'queue', 'scheduler', 'ssr', 'no_db', 'db', 'custom'] as $absent) {
            $this->assertArrayNotHasKey($absent, $payload);
        }
    }

    #[Test]
    public function the_branch_is_left_to_the_server_unless_one_is_typed(): void
    {
        // The report: "main", filled in by the form, for a repository whose only branch is 0.x
        // (laravel/rust) — the first deploy ended at "not a valid object name: main". An empty field
        // sends nothing: the server takes main when the repository has it, else its default branch.
        $this->createForm()
            ->assertSet('branch', '')
            ->assertPageSays('otherwise its default branch')
            ->call('createApp')
            ->assertHasNoErrors();
        $this->assertArrayNotHasKey('branch', $this->createPayload());
    }

    #[Test]
    public function a_branch_that_is_typed_is_the_branch(): void
    {
        $this->createForm()->call('setAppKind', 'rust')
            ->set('branch', ' 0.x ')
            ->call('createApp')
            ->assertHasNoErrors();
        $this->assertSame('0.x', $this->createPayload()['branch']);
    }

    #[Test]
    public function every_type_with_a_repository_leaves_an_empty_branch_out(): void
    {
        foreach (['wordpress', 'symfony', 'rust', 'node', 'custom'] as $n => $kind) {
            $this->createForm()->call('setAppKind', $kind)->call('createApp')->assertHasNoErrors();

            // One request per form: the last one sent is this type's.
            $sent = Http::recorded(fn (Request $r) => $r->method() === 'POST' && parse_url($r->url(), PHP_URL_PATH) === '/api/apps');
            $this->assertCount($n + 1, $sent, $kind);
            $payload = $sent->last()[0]->data();
            $this->assertSame('git@github.com:acme/shop.git', $payload['repository'], $kind);
            $this->assertArrayNotHasKey('branch', $payload, $kind);
        }
    }

    #[Test]
    public function a_laravel_rust_app_starts_from_postgresql_where_the_server_has_it(): void
    {
        // The database driver is compiled into the app, and Laravel's skeleton builds PostgreSQL's alone.
        $this->engines = [
            ['engine' => 'mariadb', 'status' => 'running', 'default' => true],
            ['engine' => 'pgsql', 'status' => 'running', 'default' => false],
        ];

        $form = $this->createForm()
            ->assertSet('engine', 'mariadb')
            ->call('setAppKind', 'rust')
            ->assertSet('engine', 'pgsql');

        // MariaDB is still a choice — and what the deploy does about its driver is said in the form.
        $form->set('engine', 'mariadb')
            ->assertSet('engine', 'mariadb')
            ->assertPageSays(["t(\"The database of this app will be :engine. Laravel's skeleton builds the PostgreSQL driver only, so the deploy adds database-mysql"])
            ->set('engine', 'pgsql')
            ->assertSet('engine', 'pgsql')
            ->call('createApp')
            ->assertHasNoErrors();

        $this->assertSame('pgsql', $this->createPayload()['engine']);
    }

    #[Test]
    public function the_engine_a_type_starts_from_does_not_follow_to_another(): void
    {
        $this->engines = [
            ['engine' => 'mariadb', 'status' => 'running', 'default' => true],
            ['engine' => 'pgsql', 'status' => 'running', 'default' => false],
        ];

        $this->createForm()
            ->call('setAppKind', 'rust')
            ->assertSet('engine', 'pgsql')
            ->call('setAppKind', 'symfony')
            ->assertSet('engine', 'mariadb')
            // A choice made within the other types stays when moving between them.
            ->set('engine', 'pgsql')
            ->call('setAppKind', 'laravel')
            ->assertSet('engine', 'pgsql');
    }

    #[Test]
    public function a_laravel_rust_app_on_a_server_without_postgresql_is_told_what_its_database_needs(): void
    {
        // Nothing to install and nothing to commit: the deploy gives the build the driver.
        $this->createForm()->call('setAppKind', 'rust')
            ->assertSet('engine', 'mariadb')
            // The first engine of the server is the app's: here MariaDB, and the note says what the deploy adds for it.
            ->assertData('engines', fn (array $e) => array_column($e, 'engine') === ['mariadb'])
            ->assertPageSays(['const rustEngine = st.noDb ?', "t(\"The database of this app will be :engine."])
            ->set('noDb', true)
            ->assertSet('noDb', true);
    }

    #[Test]
    public function a_laravel_rust_app_says_what_is_turned_off(): void
    {
        $this->createForm()->call('setAppKind', 'rust')
            ->set('noDb', true)
            ->set('rustQueue', false)
            ->set('rustScheduler', false)
            ->set('nodeHealthPath', '/healthz')
            ->set('nodeBuild', 'npm run build:ssr')
            ->call('createApp')
            ->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertTrue($payload['no_db']);
        $this->assertFalse($payload['queue']);
        $this->assertFalse($payload['scheduler']);
        $this->assertSame('/healthz', $payload['health_path']);
        $this->assertSame('npm run build:ssr', $payload['build']);
        $this->assertArrayNotHasKey('engine', $payload, 'no database: no engine to name');
    }

    #[Test]
    public function leaving_a_framework_type_forgets_what_only_it_takes(): void
    {
        $form = $this->createForm()->call('setAppKind', 'wordpress')->set('wordpressLayout', 'radicle')->set('noDb', true);

        $form->call('setAppKind', 'custom')->assertSet('wordpressLayout', 'classic')->assertSet('noDb', false);
    }

    #[Test]
    public function a_laravel_app_is_not_offered_a_second_database_and_none_is_sent_without_a_name(): void
    {
        $this->createForm()->assertDontSee('data-create-db')->set('dbName', 'extra')->call('createApp')->assertHasNoErrors();
        $this->assertArrayNotHasKey('db', $this->createPayload());
    }

    #[Test]
    public function a_custom_app_without_a_database_name_sends_neither_db_nor_engine(): void
    {
        $this->createForm()->call('setAppKind', 'custom')->call('createApp')->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertTrue($payload['custom']);
        $this->assertArrayNotHasKey('db', $payload);
        $this->assertArrayNotHasKey('engine', $payload);
    }

    #[Test]
    public function a_custom_app_always_sends_its_docroot_slash_for_htdocs(): void
    {
        // An older Cipi asks for the docroot when it is not given — with no
        // terminal to answer, and the create stopped ("read -r input").
        $this->createForm()->call('setAppKind', 'custom')->call('createApp')->assertHasNoErrors();
        $this->assertSame('/', $this->createPayload()['docroot'] ?? null);
    }

    #[Test]
    public function a_refused_repository_is_shown_with_the_fix_to_copy(): void
    {
        $this->jobResult = [
            'app' => 'shop',
            'ssh' => ['user' => 'shop', 'password' => 'ssh-pass'],
            'build' => 'npm ci && npm run build',
            'repository_access' => ['status' => 'denied', 'error' => 'ERROR: Repository not found.', 'hint' => 'cipi git github-token <token> && cipi git refresh shop'],
        ];

        $this->createForm()->call('createApp')->call('pollJob')
            ->assertSet('activeJobStatus', 'completed')
            ->assertPageSays('The deploy key cannot read the repository')
            ->assertPageSays('The first deploy will fail until this is fixed')
            ->assertSee('ERROR: Repository not found.')
            ->assertSee('cipi git github-token <token> && cipi git refresh shop')
            ->assertSet('activeJobResult.repository_access.status', 'denied')
            ->assertPageSays('Run on the server')
            ->assertPageSays("t('Shown once: copy these now')")
            ->assertSet('activeJobResult.repository_access.status', 'denied')
            ->assertSet('activeJobResult.build', 'npm ci && npm run build')
            ->assertPageSays('runs on every deploy, before the release goes live');
    }

    #[Test]
    public function a_reachable_repository_and_a_missing_branch_are_shown(): void
    {
        $this->jobResult = ['app' => 'shop', 'repository_access' => ['status' => 'ok', 'branch' => 'main']];

        $this->createForm()->call('createApp')->call('pollJob')
            ->assertSet('activeJobResult.repository_access', ['status' => 'ok', 'branch' => 'main'])
            ->assertPageSays("t('The deploy key reads the repository, on branch :branch.'")
            ->assertSet('activeJobResult.repository_access.status', 'ok');

        $this->jobResult = ['app' => 'shop', 'repository_access' => ['status' => 'nobranch', 'branch' => 'develop', 'hint' => 'cipi app edit shop --branch=<name>']];

        $this->createForm()->call('createApp')->call('pollJob')
            ->assertSet('activeJobResult.repository_access.status', 'nobranch')
            ->assertSet('activeJobResult.repository_access.branch', 'develop')
            ->assertPageSays("t('The repository has no branch :branch'")
            ->assertSee('cipi app edit shop --branch=<name>')
            ->assertSet('activeJobResult.repository_access.status', 'nobranch');
    }

    #[Test]
    public function older_servers_without_the_check_show_nothing_extra(): void
    {
        $this->jobResult = ['app' => 'shop', 'ssh' => ['user' => 'shop', 'password' => 'ssh-pass']];

        $this->createForm()->call('createApp')->call('pollJob')
            ->assertSet('activeJobStatus', 'completed')
            ->assertPageSays("t('Shown once: copy these now')")
            ->assertSet('activeJobResult.repository_access', null)
            ->assertSet('activeJobResult.build', null);
    }

    /** The server has no database server; `$new`: its Cipi makes apps on SQLite or on a database elsewhere. */
    private function withoutDatabaseServer(bool $new = true): void
    {
        $this->engines = [['engine' => 'mariadb', 'status' => 'not_installed', 'default' => true]];
        $this->enginesSay = ['local' => false] + ($new ? ['apps_elsewhere' => true] : []);
    }

    #[Test]
    public function without_a_database_server_a_laravel_app_is_created_on_sqlite(): void
    {
        $this->withoutDatabaseServer();
        $this->createForm()
            ->assertData('dbPlaces', ['sqlite', 'external'])->assertSet('dbWhere', 'sqlite')
            ->assertPageSays('This server has no database server of its own.')
            ->call('createApp')->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertTrue($payload['sqlite']);
        $this->assertArrayNotHasKey('engine', $payload);
        $this->assertArrayNotHasKey('db_host', $payload);
    }

    #[Test]
    public function without_a_database_server_a_wordpress_app_asks_for_the_one_elsewhere(): void
    {
        $this->withoutDatabaseServer();
        $form = $this->createForm()->call('setAppKind', 'wordpress')
            ->assertData('dbPlaces', ['external', 'none'])->assertSet('dbWhere', 'external')
            ->call('createApp')->assertHasErrors(['extHost', 'extPassword']);
        $this->assertNull($this->createPayload());

        $form->set('extHost', ' db.example.com:3307 ')->set('extName', 'blog')->set('extUser', 'blog')->set('extPassword', "s3 cr'et")->set('extCheck', false)
            ->call('createApp')->assertHasNoErrors()
            // Sent once: the draft that is kept for a refused name does not have it.
            ->assertSet('extPassword', '')->assertSet('extHost', 'db.example.com')->assertSet('createDraft', true);

        $payload = $this->createPayload();
        $this->assertSame(['mariadb', 'db.example.com', 3307, 'blog', 'blog', "s3 cr'et", false], [$payload['engine'], $payload['db_host'], $payload['db_port'], $payload['db_name'], $payload['db_user'], $payload['db_password'], $payload['db_check']]);
        $this->assertArrayNotHasKey('no_db', $payload);
        $this->assertArrayNotHasKey('db', $payload);
    }

    #[Test]
    public function an_app_can_have_its_database_elsewhere_on_a_server_that_has_one(): void
    {
        $this->enginesSay = ['local' => true, 'apps_elsewhere' => true];
        $this->createForm()
            ->assertData('dbPlaces', ['server', 'sqlite', 'external'])->assertSet('dbWhere', 'server')
            ->set('dbWhere', 'external')->set('extEngine', 'pgsql')->set('extHost', 'pg.example.com')->set('extPassword', 'x')->set('extSsl', true)
            ->call('createApp')->assertHasNoErrors();

        $payload = $this->createPayload();
        $this->assertSame(['pgsql', 'pg.example.com'], [$payload['engine'], $payload['db_host']]);
        // TLS is a setting of MySQL's driver only, and the attempt to connect is the default.
        foreach (['db_ssl', 'db_check', 'db_port', 'db_name', 'db_user', 'sqlite'] as $absent) {
            $this->assertArrayNotHasKey($absent, $payload);
        }
    }

    #[Test]
    public function the_place_of_the_database_follows_the_kind_of_app(): void
    {
        $this->withoutDatabaseServer();
        $this->createForm()->assertSet('dbWhere', 'sqlite')
            ->call('setAppKind', 'wordpress')->assertSet('dbWhere', 'external')
            ->call('setAppKind', 'symfony')->assertSet('dbWhere', 'external')->assertData('dbPlaces', ['sqlite', 'external', 'none'])
            ->set('dbWhere', 'none')->call('createApp')->assertHasNoErrors();
        $this->assertTrue($this->createPayload()['no_db']);

        $this->createForm()->call('setAppKind', 'custom')->assertData('dbPlaces', [])->assertSet('dbWhere', 'server');
    }

    #[Test]
    public function an_older_server_is_not_asked_for_a_database_elsewhere(): void
    {
        // Its API would drop the fields and make the app on a database of its own.
        $this->createForm()->assertData('dbPlaces', [])
            ->set('dbWhere', 'external')->set('extHost', 'db.example.com')->set('extPassword', 'x')
            ->call('createApp')->assertHasNoErrors();
        $payload = $this->createPayload();
        $this->assertSame('mariadb', $payload['engine']);
        $this->assertArrayNotHasKey('db_host', $payload);
        $this->assertArrayNotHasKey('db_password', $payload);
    }

    #[Test]
    public function an_older_server_without_a_database_server_says_to_update_first(): void
    {
        $this->withoutDatabaseServer(new: false);
        $this->createForm()->assertData('dbPlaces', [])->assertSet('noLocalServer', true)
            ->assertPageSays(['st.noLocalServer && d.dbPlaces.length === 0 && (', 'Update Cipi on the server first (6.3.0)']);
    }

    #[Test]
    public function a_wrong_address_is_said_in_the_form(): void
    {
        $this->withoutDatabaseServer();
        $this->createForm()->set('dbWhere', 'external')
            ->set('extHost', 'mysql://db.example.com')->set('extPort', '70000')->set('extName', 'a b')->set('extUser', "a'b")->set('extPassword', "a\nb")
            ->call('createApp')->assertHasErrors(['extHost', 'extPort', 'extName', 'extUser', 'extPassword']);
        $this->assertNull($this->createPayload());
    }

    #[Test]
    public function the_list_says_where_the_database_of_an_app_is(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(fn (Request $request) => Http::response(['data' => parse_url($request->url(), PHP_URL_PATH) === '/api/apps' ? [
            ['app' => 'one', 'domain' => 'one.example.com', 'engine' => 'mariadb', 'db_at' => 'sqlite'],
            ['app' => 'two', 'domain' => 'two.example.com', 'engine' => 'pgsql', 'db_at' => 'external'],
            ['app' => 'three', 'domain' => 'three.example.com', 'engine' => 'mariadb', 'db_at' => null],
        ] : []]));

        TestableScreen::open(Apps::class)->call('loadApps')
            ->assertListed('rows', ['app' => 'one', 'engine_label' => 'SQLite'])
            ->assertListed('rows', ['app' => 'two', 'engine_label' => 'PostgreSQL elsewhere'])
            ->assertListed('rows', ['app' => 'three', 'engine_label' => 'MariaDB']);
    }
}
