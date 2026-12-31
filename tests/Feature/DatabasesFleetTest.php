<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\Databases;
use CipiGui\Models\CipiServer;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

class DatabasesFleetTest extends TestCase
{
    private CipiServer $prod;

    private CipiServer $staging;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $host = parse_url($request->url(), PHP_URL_HOST);
            $path = parse_url($request->url(), PHP_URL_PATH);
            $staging = $host === 'staging.example.com';

            return match (true) {
                $path === '/api/dbs/shop/backup' && $request->method() === 'POST' => Http::response(['job_id' => 'job-1', 'status' => 'pending'], 202),
                $path === '/api/dbs' && $request->method() === 'POST' => Http::response(['job_id' => 'job-2', 'status' => 'pending'], 202),
                $path === '/api/dbs' => Http::response(['data' => $staging
                    ? [['engine' => 'pgsql', 'name' => 'apistg', 'user' => 'apistg', 'size' => '12 MB']]
                    : [['engine' => 'mariadb', 'name' => 'shop', 'user' => 'shop', 'size' => '842 MB'], ['engine' => 'mariadb', 'name' => 'blog', 'user' => 'blog', 'size' => '96 MB']],
                ]),
                $path === '/api/dbs/engines' => Http::response(['data' => ['default' => $staging ? 'pgsql' : 'mariadb', 'engines' => [
                    ['engine' => $staging ? 'pgsql' : 'mariadb', 'status' => 'running', 'port' => $staging ? 5432 : 3306, 'default' => true],
                ]]]),
                default => Http::response(['data' => []]),
            };
        });

        $this->prod = $this->server();
        $this->staging = $this->server(['name' => 'staging', 'url' => 'https://staging.example.com']);
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->prod->id]);
    }

    #[Test]
    public function databases_of_every_server_are_listed_with_engine_cards_across_servers(): void
    {
        TestableScreen::open(Databases::class)->call('loadDatabases')
            ->assertSee('shop')->assertSee('apistg')
            ->assertSeeInOrder(['All servers', 'production', 'staging'])
            ->assertSee('MariaDB')->assertSee('PostgreSQL')
            // 3 of 3 databases, on 2 servers: the rows shown and the databases there.
            ->assertData('rows', fn (array $rows) => count($rows) === 3)->assertData('scopedCount', 3)->assertData('servers', fn (array $s) => count($s) === 2)
            ->assertPageSays("t(':visible of :total databases', { visible: d.rows.length, total: d.scopedCount })")
            ->call('setScope', $this->staging->id)
            ->assertListed('rows', ['name' => 'apistg'])->assertNotListed('rows', ['size' => '842 MB'])
            // One server: its engines by port.
            ->assertListed('engineCards', ['engine' => 'pgsql', 'port' => 5432])
            ->assertPageSays('d.scopeId !== \'0\' && card.port ? ` · ${t(\'port :port\', { port: card.port })}`');
    }

    #[Test]
    public function the_create_dialog_takes_the_engines_of_the_chosen_server(): void
    {
        TestableScreen::open(Databases::class)->call('loadDatabases')->call('openCreate')
            ->assertSet('createServerId', $this->prod->id)->assertSet('dbEngine', 'mariadb')
            ->set('createServerId', $this->staging->id)
            ->assertSet('dbEngine', 'pgsql')
            ->set('dbName', 'reports')
            ->call('createDatabase')->assertHasNoErrors()
            ->assertSet('jobLabel', 'Create database reports on staging');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://staging.example.com/api/dbs' && $r['engine'] === 'pgsql');
    }

    #[Test]
    public function row_actions_go_to_the_rows_server(): void
    {
        TestableScreen::open(Databases::class)->call('loadDatabases')
            ->call('backup', 'shop', 'mariadb', $this->prod->id)
            ->assertSet('jobLabel', 'Back up shop on production');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://vps.example.com/api/dbs/shop/backup');
    }

    /** A third server, installed without a database server: `/dbs` answers what its API answers. */
    private function serverWithoutDatabases(\Closure $dbs): CipiServer
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function (Request $request) use ($dbs) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            $bare = parse_url($request->url(), PHP_URL_HOST) === 'bare.example.com';

            return match (true) {
                $path === '/api/dbs' && $bare => $dbs(),
                $path === '/api/dbs' => Http::response(['data' => [['engine' => 'mariadb', 'name' => 'shop', 'user' => 'shop', 'size' => '842 MB']]]),
                $path === '/api/dbs/engines' && $bare => Http::response(['data' => ['default' => 'mariadb', 'local' => false, 'engines' => [['engine' => 'mariadb', 'status' => 'not_installed', 'port' => 3306, 'default' => true]]]]),
                $path === '/api/dbs/engines' => Http::response(['data' => ['default' => 'mariadb', 'local' => true, 'engines' => [['engine' => 'mariadb', 'status' => 'running', 'port' => 3306, 'default' => true]]]]),
                default => Http::response(['data' => []]),
            };
        });

        return $this->server(['name' => 'bare', 'url' => 'https://bare.example.com']);
    }

    #[Test]
    public function a_server_without_a_database_server_is_explained_and_is_not_an_error(): void
    {
        // Before cipi/api 1.67 its list is a 503: the page said that the server did not answer.
        $bare = $this->serverWithoutDatabases(fn () => Http::response(['error' => 'No database engines installed. Run: cipi db install mariadb'], 503));

        TestableScreen::open(Databases::class)->call('loadDatabases')
            ->assertData('serverErrors', [])->assertData('scopeFailed', false)
            ->assertData('noLocal', fn (array $s) => array_column($s, 'name') === ['bare'])
            ->assertData('nothingLocal', false)->assertData('canCreate', true)
            ->call('setScope', $bare->id)
            ->assertData('serverErrors', [])->assertData('scopeFailed', false)->assertData('nothingLocal', true)
            ->assertPageSays(['It was set up without one, or it was removed', 'd.canCreate && !d.nothingLocal && (']);
    }

    #[Test]
    public function a_database_is_not_created_where_there_is_no_database_server(): void
    {
        $bare = $this->serverWithoutDatabases(fn () => Http::response(['data' => []]));

        TestableScreen::open(Databases::class)->call('loadDatabases')->call('setScope', $bare->id)
            ->call('openCreate')
            ->assertData('createServers', fn (array $s) => ! in_array('bare', array_column($s, 'name'), true))
            ->assertNotSet('createServerId', $bare->id)
            // Asked for all the same: refused here, and nothing is sent.
            ->set('createServerId', $bare->id)->assertNotSet('createServerId', $bare->id);

        // The page opened on that server alone, whose engines are read by the dialog.
        TestableScreen::open(Databases::class)->set('scopeServerId', $bare->id)->call('openCreate')
            ->set('dbName', 'reports')->call('createDatabase')->assertHasErrors('dbName');
        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST');
    }

    #[Test]
    public function a_server_that_does_not_answer_is_still_an_error(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(fn (Request $request) => parse_url($request->url(), PHP_URL_HOST) === 'staging.example.com' ? Http::response(['error' => 'MariaDB does not answer'], 503) : Http::response(['data' => []]));

        TestableScreen::open(Databases::class)->call('loadDatabases')->assertData('serverErrors', fn (array $e) => array_column($e, 'name') === ['staging']);
    }
}
