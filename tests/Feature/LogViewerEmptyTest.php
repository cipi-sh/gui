<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\LogViewer;
use CipiGui\Models\CipiServer;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * An app with an empty log, or with no log of a kind yet, is not a server
 * to update (4.13.1): an empty laravel.log was dropped and read as "Laravel
 * logs were not returned by the server API", and an app that never had a
 * PHP error was told to run cipi self-update.
 */
class LogViewerEmptyTest extends TestCase
{
    /** @var array<string, array<string, mixed>> GET /api/apps/shop/logs, by type */
    private array $answers = [];

    private CipiServer $server;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return match (true) {
                $path === '/api/apps/shop/logs' => Http::response(['data' => $this->answers[$query['type'] ?? 'all'] ?? ['available_types' => ['nginx', 'php', 'laravel'], 'files' => []]]),
                default => Http::response(['data' => []]),
            };
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    private function viewer(string $type)
    {
        return TestableScreen::open(LogViewer::class, ['app' => 'shop', 'serverId' => $this->server->id])
            ->set('logType', $type)
            ->call('loadLogs');
    }

    #[Test]
    public function an_empty_laravel_log_is_shown_as_empty_and_not_as_a_server_that_sent_nothing(): void
    {
        $this->answers['laravel'] = ['available_types' => ['nginx', 'php', 'laravel'], 'files' => [
            ['path' => '/home/shop/shared/storage/logs/laravel.log', 'total_lines' => 0, 'page' => 1, 'per_page' => 100, 'total_pages' => 1, 'lines' => []],
        ]];

        $this->viewer('laravel')
            ->assertSet('hint', null)
            ->assertSee('/home/shop/shared/storage/logs/laravel.log')
            ->assertPageSays('Empty — nothing has been written to it since it was created or last rotated.')
            ->assertSee('empty')
            ->assertDontSee('not returned by the server API')
            ->assertDontSee('self-update');
    }

    #[Test]
    public function no_php_log_yet_says_when_php_writes_it_and_not_to_update_the_server(): void
    {
        $this->answers['php'] = ['available_types' => ['nginx', 'php', 'laravel'], 'files' => []];

        $this->viewer('php')
            ->assertSet('hint', 'No PHP-FPM log for this app yet: PHP writes php-fpm-error.log at the first error a request raises. A Laravel app logs its own errors under Laravel.')
            ->assertDontSee('self-update');
    }

    #[Test]
    public function no_laravel_log_yet_says_when_laravel_writes_it(): void
    {
        $this->answers['laravel'] = ['available_types' => ['nginx', 'php', 'laravel'], 'files' => []];
        $this->answers['all'] = ['available_types' => ['nginx', 'php', 'laravel'], 'files' => [
            ['path' => '/home/shop/logs/nginx-access.log', 'total_lines' => 1, 'page' => 1, 'per_page' => 100, 'total_pages' => 1, 'lines' => ['GET / 200']],
        ]];

        $this->viewer('laravel')
            ->assertSet('hint', 'No Laravel log for this app yet: Laravel writes storage/logs/laravel.log at its first entry.')
            ->assertSet('files', []);
    }

    #[Test]
    public function a_server_that_did_not_answer_still_shows_its_own_warning_and_no_hint_over_it(): void
    {
        $warning = 'No log output returned. On the server run: sudo cipi self-update && sudo cipi api update, then test: sudo -u www-data sudo /usr/local/bin/cipi app logs read shop --type=php --page=1 --per-page=20';
        $this->answers['php'] = ['available_types' => ['nginx', 'php', 'laravel'], 'files' => [], 'warnings' => [$warning]];

        $this->viewer('php')
            ->assertSet('hint', null)
            ->assertSet('warnings', [$warning])
            ->assertSee('sudo cipi self-update');
    }

    #[Test]
    public function a_page_older_than_a_file_keeps_the_file_and_says_there_is_nothing_older(): void
    {
        $this->answers['all'] = ['available_types' => ['nginx', 'php', 'laravel'], 'files' => [
            ['path' => '/home/shop/logs/nginx-access.log', 'total_lines' => 30, 'page' => 2, 'per_page' => 100, 'total_pages' => 1, 'lines' => []],
        ]];

        $this->viewer('all')
            ->assertSet('hint', null)
            ->assertSee('/home/shop/logs/nginx-access.log')
            ->assertPageSays(['No older lines in this file.', "t(':lines lines · page :page/:pages'"])
            ->assertSet('files.0.total_lines', 30);
    }
}
