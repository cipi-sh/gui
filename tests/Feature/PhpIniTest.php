<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\AppDetail;
use CipiGui\Screens\Concerns\ManagesPhpIni;
use CipiGui\Screens\ServerManage;
use CipiGui\Models\CipiServer;
use CipiGui\Services\Access;
use CipiGui\Support\PageCache;
use CipiGui\Support\Theme;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * The PHP settings (php.ini) of a server and of each app, and the cookies of
 * its own that keep a request out of an app's page cache (cipi/api 1.63,
 * Cipi 5.35.0).
 */
class PhpIniTest extends TestCase
{
    private CipiServer $server;

    /** What the server has written server-wide, and for shop. */
    private array $serverIni = ['memory_limit' => '256M'];

    private array $appIni = [];

    private array $cache = ['enabled' => true, 'ttl' => '10m', 'size' => '256m', 'clear_on_deploy' => true, 'exclude' => [], 'cookies' => [], 'cookies_max' => 20, 'files' => 0];

    /** @var (\Closure(Request): mixed)|null answers a write instead of taking it */
    private ?\Closure $refuse = null;

    /** How the server answers GET …/ini: null as it should, or a status. */
    private ?int $iniStatus = null;

    private bool $fpm = true;

    private const CATALOG = [
        'memory_limit' => ['size', 'Memory a single request may allocate', '128M'],
        'upload_max_filesize' => ['size', 'Largest accepted uploaded file', '2M'],
        'post_max_size' => ['size', 'Largest POST body (must be >= upload_max_filesize)', '8M'],
        'max_execution_time' => ['int', 'Seconds a request may run', '30'],
        'max_input_vars' => ['int', 'Maximum input variables per request', '1000'],
        'date.timezone' => ['tz', 'Default timezone', 'UTC'],
        'display_errors' => ['flag', 'Print errors in the response (keep Off in production)', 'Off'],
        'opcache.enable' => ['flag', 'Enable OPcache', 'On'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $method = $request->method();
            if ($method !== 'GET' && $this->refuse) {
                return ($this->refuse)($request);
            }

            return match (true) {
                in_array($path, ['/api/php/ini', '/api/apps/shop/ini'], true) && $method === 'GET' => $this->iniStatus !== null
                    ? Http::response(['error' => 'The PHP settings needs Cipi 5.35.0+'], $this->iniStatus)
                    : Http::response(['data' => $this->iniView($path === '/api/php/ini' ? null : 'shop')]),
                in_array($path, ['/api/php/ini', '/api/apps/shop/ini'], true) => Http::response(['job_id' => 'job-ini', 'status' => 'pending'], 202),
                $path === '/api/jobs/job-ini' => Http::response(['data' => ['id' => 'job-ini', 'type' => 'app-ini-set', 'status' => 'completed', 'exit_code' => 0, 'output' => '✓ done', 'result' => ['settings' => []]]]),
                $path === '/api/apps/shop/cache' && $method === 'GET' => Http::response(['data' => $this->cacheView()]),
                $path === '/api/apps/shop/cache/cookies' => $this->putCookies($request),
                $path === '/api/apps/shop' => Http::response(['data' => ['app' => 'shop', 'domain' => 'shop.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'aliases' => [], 'repository' => 'git@github.com:acme/shop.git', 'branch' => 'main']]),
                $path === '/api/apps/spa' => Http::response(['data' => ['app' => 'spa', 'domain' => 'spa.example.com', 'node' => true, 'runtime' => 'node', 'node_mode' => 'static', 'aliases' => []]]),
                $path === '/api/apps/rusty' => Http::response(['data' => ['app' => 'rusty', 'domain' => 'rusty.example.com', 'php' => '8.5', 'node' => false, 'framework' => 'laravel-rust', 'aliases' => []]]),
                $path === '/api/apps/blog' => Http::response(['data' => ['app' => 'blog', 'domain' => 'blog.example.com', 'php' => '8.5', 'node' => false, 'custom' => true, 'framework' => 'wordpress', 'aliases' => []]]),
                $path === '/api/php' => Http::response(['data' => ['default' => '8.5', 'installable' => ['8.4', '8.5'], 'versions' => [['version' => '8.4', 'status' => 'running', 'apps' => 1], ['version' => '8.5', 'status' => 'running', 'apps' => 2]]]]),
                $path === '/api/status' => Http::response(['data' => ['system' => ['hostname' => 'vmi12334', 'cipi' => '5.35.0', 'ip' => '203.0.113.24'], 'resources' => [], 'services' => ['nginx' => 'running'], 'apps' => 2]]),
                default => Http::response(['data' => []]),
            };
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    /** The answer of `cipi ini list [--app=<app>] --json`, from what is written at each scope. */
    private function iniView(?string $app): array
    {
        $settings = [];
        foreach (self::CATALOG as $key => [$type, $description, $default]) {
            $serverValue = $this->serverIni[$key] ?? $default;
            $serverSource = isset($this->serverIni[$key]) ? 'server' : 'default';
            if ($app === null) {
                $settings[] = ['key' => $key, 'type' => $type, 'description' => $description, 'value' => $serverValue, 'source' => $serverSource, 'set' => isset($this->serverIni[$key])];
            } else {
                $own = isset($this->appIni[$key]);
                $settings[] = ['key' => $key, 'type' => $type, 'description' => $description, 'value' => $own ? $this->appIni[$key] : $serverValue,
                    'source' => $own ? 'app' : $serverSource, 'set' => $own, 'server_value' => $serverValue];
            }
        }

        return ['scope' => $app === null ? 'server' : 'app', 'app' => $app, 'php' => '8.5', 'versions' => ['8.4', '8.5'], 'fpm' => $this->fpm, 'settings' => $settings];
    }

    private function cacheView(): array
    {
        return ['app' => 'shop', 'supported' => true, 'kind' => 'fastcgi', 'active' => $this->cache['enabled'], 'ttl_seconds' => 600, 'bytes' => 0, 'path' => '/var/cache/nginx/cipi/shop', 'suspended' => false, 'clear_command' => 'sudo /usr/local/bin/cipi-cache-clear shop'] + $this->cache;
    }

    private function putCookies(Request $request): mixed
    {
        $this->cache = ['cookies' => array_values($request->data()['cookies'])] + $this->cache;

        return Http::response(['data' => $this->cacheView()]);
    }

    private function sent(string $method, string $path): ?Request
    {
        return Http::recorded(fn (Request $r) => $r->method() === $method && parse_url($r->url(), PHP_URL_PATH) === $path)
            ->map(fn (array $pair) => $pair[0])->last();
    }

    // ── The server ───────────────────────────────────────────────────

    #[Test]
    public function the_servers_php_tab_shows_the_settings_and_where_each_comes_from(): void
    {
        $page = TestableScreen::open(ServerManage::class)->call('setTab', 'php')
            ->assertSet('phpIni.scope', 'server')
            ->assertPageSays('PHP settings')
            ->assertSee('upload_max_filesize')
            ->assertSee('Largest accepted uploaded file')
            ->assertListed('tab.ini.groups.common', ['key' => 'date.timezone', 'field' => 'date__timezone'])
            ->assertData('tab.ini.own', 1)          // memory_limit, of the eight
            ->assertData('tab.ini.versions', ['8.4', '8.5'])
            ->assertPageSays(["t(':count set here'", "t('Written for PHP :versions.'"])
            ->assertSet('phpIniForm.memory_limit', '256M')
            ->assertSet('phpIniForm.upload_max_filesize', '2M')
            ->assertSet('phpIniForm.date__timezone', 'UTC')     // a dot in a name is __ in the form
            ->assertSet('phpIniError', null);

        // Set here: it can be taken back. PHP's default: nothing to take back.
        $page->assertListed('tab.ini.groups.common', ['key' => 'memory_limit', 'set' => true])
            ->assertListed('tab.ini.groups.common', ['key' => 'upload_max_filesize', 'set' => false])
            ->assertPageSays('{setting.set && (');
        // The settings every site changes come first; the rest is folded under them.
        $page->assertListed('tab.ini.groups.common', ['key' => 'upload_max_filesize'])
            ->assertListed('tab.ini.groups.more', ['key' => 'display_errors'])
            ->assertNotListed('tab.ini.groups.common', ['key' => 'display_errors'])
            ->assertPageSays('<details open={view.more_own > 0');
    }

    #[Test]
    public function saving_sends_only_what_changed_as_one_job(): void
    {
        $page = TestableScreen::open(ServerManage::class)->call('setTab', 'php')
            ->set('phpIniForm.upload_max_filesize', ' 64M ')
            ->set('phpIniForm.max_input_vars', '5000')
            ->set('phpIniForm.date__timezone', 'Europe/Rome')
            ->set('phpIniForm.display_errors', 'On')
            ->call('savePhpIni')
            ->assertHasNoErrors()
            ->assertSet('showJobOverlay', true);

        $sent = $this->sent('PUT', '/api/php/ini');
        $this->assertNotNull($sent);
        $this->assertSame(['settings' => ['upload_max_filesize' => '64M', 'max_input_vars' => '5000', 'date.timezone' => 'Europe/Rome', 'display_errors' => 'On']], $sent->data());
    }

    #[Test]
    public function nothing_changed_sends_nothing_and_a_value_that_is_not_one_never_leaves_the_panel(): void
    {
        $page = TestableScreen::open(ServerManage::class)->call('setTab', 'php');

        $page->call('savePhpIni')->assertDispatched('notify')->assertSet('showJobOverlay', false);
        // Emptied: left as it is — a value is taken back with its own button.
        $page->set('phpIniForm.memory_limit', '')->call('savePhpIni')->assertSet('showJobOverlay', false);
        $this->assertNull($this->sent('PUT', '/api/php/ini'));

        foreach ([['upload_max_filesize', 'lots'], ['upload_max_filesize', '64 M'], ['upload_max_filesize', '64M; rm -rf /'], ['max_input_vars', '5k'], ['max_input_vars', '$(id)'],
                  ['date__timezone', 'Europe/Rome; id'], ['display_errors', 'maybe'], ['memory_limit', str_repeat('1', 70)]] as [$field, $value]) {
            $page->call('loadPhpIni')->set('phpIniForm.'.$field, $value)->call('savePhpIni')->assertHasErrors('phpIniForm');
        }
        $this->assertNull($this->sent('PUT', '/api/php/ini'));

        // -1 is a size (no limit), and a plain number of bytes is one too.
        $page->call('loadPhpIni')->set('phpIniForm.memory_limit', '-1')->set('phpIniForm.upload_max_filesize', '1048576')->call('savePhpIni')->assertHasNoErrors();
        $this->assertSame(['settings' => ['memory_limit' => '-1', 'upload_max_filesize' => '1048576']], $this->sent('PUT', '/api/php/ini')->data());
    }

    #[Test]
    public function a_value_set_here_is_taken_back_with_its_button_and_only_such_a_value(): void
    {
        $page = TestableScreen::open(ServerManage::class)->call('setTab', 'php');

        $page->call('unsetPhpIni', 'upload_max_filesize');   // PHP's default: nothing to take back
        $page->call('unsetPhpIni', 'open_basedir');          // not a setting of the list
        $this->assertNull($this->sent('DELETE', '/api/php/ini'));

        $page->call('unsetPhpIni', 'memory_limit')->assertSet('showJobOverlay', true);
        $sent = $this->sent('DELETE', '/api/php/ini');
        $this->assertNotNull($sent);
        parse_str((string) parse_url($sent->url(), PHP_URL_QUERY), $query);
        $this->assertSame(['keys' => ['memory_limit']], $query);
    }

    #[Test]
    public function when_the_job_ends_the_settings_are_read_again(): void
    {
        $page = TestableScreen::open(ServerManage::class)->call('setTab', 'php')
            ->set('phpIniForm.upload_max_filesize', '64M')->call('savePhpIni');

        // What the job wrote on the server.
        $this->serverIni += ['upload_max_filesize' => '64M', 'post_max_size' => '64M'];
        $page->call('pollJob')
            ->assertSet('phpIniForm.upload_max_filesize', '64M')
            ->assertSet('phpIniForm.post_max_size', '64M')       // raised with it, by the server
            ->assertData('tab.ini.own', 3)
            ->assertListed('tab.ini.groups.common', ['key' => 'post_max_size', 'set' => true]);
    }

    #[Test]
    public function without_manage_on_the_server_the_settings_are_read_only(): void
    {
        $member = $this->member();
        Access::replaceGrants((int) $member->getKey(), [$this->server->id => Access::VIEW], []);
        $this->actingAs($member);

        TestableScreen::open(ServerManage::class)->call('setTab', 'php')
            ->assertSee('upload_max_filesize')
            ->assertSee('256M')
            ->assertDontSee('data-php-ini-save')
            ->assertDontSee('data-php-ini-unset')
            ->assertPageSays('Changing them needs Manage access to this server.')
            ->set('phpIniForm.upload_max_filesize', '64M')->call('savePhpIni')
            ->call('unsetPhpIni', 'memory_limit');

        $this->assertNull($this->sent('PUT', '/api/php/ini'));
        $this->assertNull($this->sent('DELETE', '/api/php/ini'));
    }

    #[Test]
    public function an_older_server_says_so_in_the_card_and_the_rest_of_the_tab_is_there(): void
    {
        $this->iniStatus = 404;
        TestableScreen::open(ServerManage::class)->call('setTab', 'php')
            ->assertPageSays('Installed PHP versions')
            ->assertSet('phpIniError', fn ($v) => ! empty($v))
            ->assertSee('The PHP settings need an up-to-date Cipi on this server')
            ->assertDontSee('data-php-ini-save');

        $this->iniStatus = 403;
        TestableScreen::open(ServerManage::class)->call('setTab', 'php')->assertSee('lacks the php-view ability');
    }

    // ── An app ───────────────────────────────────────────────────────

    #[Test]
    public function an_app_has_a_php_tab_with_its_values_and_the_servers(): void
    {
        $this->appIni = ['upload_max_filesize' => '512M'];
        $page = TestableScreen::open(AppDetail::class, ['name' => 'shop']);
        $this->assertArrayHasKey('php', $page->instance()->tabs());

        $page->call('setTab', 'php')
            ->assertSet('phpIni.scope', 'app')
            ->assertData('tab.ini.own', 1)
            ->assertPageSays("t(':count of its own'")
            ->assertSet('phpIniForm.upload_max_filesize', '512M')
            ->assertSet('phpIniForm.memory_limit', '256M')            // the server's, which it follows
            ->assertSet('phpIni.scope', 'app')
            ->assertListed('tab.ini.groups.common', ['key' => 'upload_max_filesize', 'set' => true])
            ->assertListed('tab.ini.groups.common', ['key' => 'memory_limit', 'set' => false, 'source' => 'server'])   // set for the server, not here
            ->assertData('tab.ini.fpm', true);

        $page->set('phpIniForm.memory_limit', '512M')->call('savePhpIni')->assertHasNoErrors()->assertSet('showJobOverlay', true);
        $this->assertSame(['settings' => ['memory_limit' => '512M']], $this->sent('PUT', '/api/apps/shop/ini')->data());
        $this->assertNull($this->sent('PUT', '/api/php/ini'));   // the server's are not touched

        $page->call('dismissJob')->call('unsetPhpIni', 'upload_max_filesize');
        parse_str((string) parse_url($this->sent('DELETE', '/api/apps/shop/ini')->url(), PHP_URL_QUERY), $query);
        $this->assertSame(['keys' => ['upload_max_filesize']], $query);
    }

    #[Test]
    public function an_app_php_fpm_does_not_serve_is_told_so_and_a_node_app_has_no_php_tab(): void
    {
        $this->fpm = false;
        TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'php')
            ->assertData('tab.ini.fpm', false)
            ->assertPageSays(['{!forServer && !view.fpm && (', 'This app is not served by PHP-FPM']);

        // No PHP tab for an app PHP does not run; a custom PHP app (WordPress) has it.
        $this->assertArrayNotHasKey('php', TestableScreen::open(AppDetail::class, ['name' => 'spa'])->instance()->tabs());
        $this->assertArrayNotHasKey('php', TestableScreen::open(AppDetail::class, ['name' => 'rusty'])->instance()->tabs());
        $this->assertArrayHasKey('php', TestableScreen::open(AppDetail::class, ['name' => 'blog'])->instance()->tabs());
    }

    #[Test]
    public function without_edit_on_the_app_its_settings_are_read_only(): void
    {
        $member = $this->member();
        Access::replaceGrants((int) $member->getKey(), [], [$this->server->id => ['shop' => ['view', 'deploy']]]);
        $this->actingAs($member);
        $this->appIni = ['upload_max_filesize' => '512M'];

        TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'php')
            ->assertSee('512M')
            ->assertDontSee('data-php-ini-save')
            ->assertDontSee('data-php-ini-unset')
            ->assertPageSays('Changing them needs the Edit ability on this app.')
            ->set('phpIniForm.memory_limit', '1G')->call('savePhpIni')
            ->call('unsetPhpIni', 'upload_max_filesize');

        $this->assertNull($this->sent('PUT', '/api/apps/shop/ini'));
        $this->assertNull($this->sent('DELETE', '/api/apps/shop/ini'));
    }

    #[Test]
    public function a_value_is_checked_by_its_type(): void
    {
        $ok = fn (string $type, string $value) => ManagesPhpIni::phpIniValueError('x', $type, $value) === null;
        $this->assertTrue($ok('size', '64M') && $ok('size', '512k') && $ok('size', '2G') && $ok('size', '-1') && $ok('size', '1048576'));
        $this->assertFalse($ok('size', '64MB') || $ok('size', '-2') || $ok('size', '') || $ok('size', '1 G'));
        $this->assertTrue($ok('int', '300') && $ok('int', '-1') && $ok('int', '0'));
        $this->assertFalse($ok('int', '3.5') || $ok('int', '5k'));
        $this->assertTrue($ok('flag', 'On') && $ok('flag', 'off') && $ok('flag', '1'));
        $this->assertFalse($ok('flag', 'maybe'));
        $this->assertTrue($ok('tz', 'Europe/Rome') && $ok('tz', 'UTC') && $ok('tz', 'America/Argentina/Buenos_Aires'));
        $this->assertFalse($ok('tz', 'Europe/Rome;id') || $ok('tz', '../etc'));
        $this->assertTrue($ok('jit', 'tracing') && $ok('jit', '1255') && $ok('jit', 'off'));
        $this->assertFalse($ok('jit', 'fast'));
        $this->assertSame('date__timezone', ManagesPhpIni::phpIniField('date.timezone'));
    }

    #[Test]
    public function the_release_is_written_down(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertTrue(version_compare(Theme::VERSION, '4.28.0', '>='));
        $this->assertStringContainsString('## [4.28.0]', (string) file_get_contents($root.'/CHANGELOG.md'));
        $this->assertStringContainsString('PUT/DELETE /api/php/ini', (string) file_get_contents($root.'/README.md'));
        // The demo API answers what the panel asks.
        $demo = (string) file_get_contents($root.'/dev/demo/api/index.php');
        foreach (["\$r('/php/ini')", "\$sub === '/ini' && \$method === 'PUT'", "\$sub === '/cache/cookies' && \$method === 'PUT'", "case 'app-ini-unset':"] as $needle) {
            $this->assertStringContainsString($needle, $demo);
        }
        // An app's PHP tab is in a group of the section column.
        $this->assertContains('php', AppDetail::TAB_GROUPS['Configuration']);
    }

    // ── The page cache: an app's own cookies ─────────────────────────

    #[Test]
    public function the_cookies_that_skip_an_apps_cache_are_saved_on_their_own(): void
    {
        $page = TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'cache')
            ->assertData('tab.has_cookies', true)
            ->assertPageSays('Cookies that skip the cache')
            ->assertSet('cacheCookies', '');

        // One per line, or with commas; a name given twice is one.
        $page->set('cacheCookies', "wmc_current_currency\npll_*, wmc_current_currency")->call('saveCacheCookies')
            ->assertHasNoErrors()
            ->assertSet('cacheCookies', "wmc_current_currency\npll_*")
            ->assertSet('pageCache.cookies', ['wmc_current_currency', 'pll_*'])
            ->assertSet('cacheCookiesRefused', null)
            ->assertDispatched('notify');
        $this->assertSame(['cookies' => ['wmc_current_currency', 'pll_*']], $this->sent('PUT', '/api/apps/shop/cache/cookies')->data());

        // What is not a name never leaves the panel: * alone is every cookie.
        foreach (['*', 'a;b', 'na.me', 'x=1', '*a', str_repeat('x', 65), implode("\n", array_map(fn ($i) => "c{$i}", range(1, 21)))] as $bad) {
            $page->set('cacheCookies', $bad)->call('saveCacheCookies')->assertHasErrors('cacheCookies');
        }
        $this->assertSame(['cookies' => ['wmc_current_currency', 'pll_*']], $this->sent('PUT', '/api/apps/shop/cache/cookies')->data());

        // The server's refusal, in its words; the list on the server stays.
        $this->refuse = fn () => Http::response(['error' => 'nginx refused the configuration — nothing changed'], 422);
        $page->set('cacheCookies', 'currency')->call('saveCacheCookies')
            ->assertSet('cacheCookiesRefused', 'nginx refused the configuration — nothing changed')
            ->assertPageSays('refused={st.cacheCookiesRefused}')
            ->assertSet('pageCache.cookies', ['wmc_current_currency', 'pll_*']);

        // An empty form is no cookie of its own.
        $this->refuse = null;
        $page->set('cacheCookies', " \n")->call('saveCacheCookies')->assertSet('pageCache.cookies', [])->assertSet('cacheCookies', '');
        $this->assertSame(['cookies' => []], $this->sent('PUT', '/api/apps/shop/cache/cookies')->data());
    }

    #[Test]
    public function a_server_that_does_not_say_the_cookies_has_no_card_for_them(): void
    {
        unset($this->cache['cookies'], $this->cache['cookies_max']);
        TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'cache')
            ->assertData('tab.has_exclude', true)
            ->assertData('tab.has_cookies', false);
    }

    #[Test]
    public function the_cookies_are_read_only_without_edit_on_the_app(): void
    {
        $member = $this->member();
        Access::replaceGrants((int) $member->getKey(), [], [$this->server->id => ['shop' => ['view', 'deploy']]]);
        $this->actingAs($member);
        $this->cache = ['cookies' => ['wmc_current_currency']] + $this->cache;

        TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'cache')
            ->assertData('tab.has_cookies', true)
            ->assertData('tab.cookies', ['wmc_current_currency'])
            ->assertSet('can.edit', false)
            ->assertPageSays('{st.can?.edit ? (')
            ->set('cacheCookies', 'x')->call('saveCacheCookies');

        $this->assertNull($this->sent('PUT', '/api/apps/shop/cache/cookies'));
        $this->assertSame(['wmc_current_currency'], PageCache::cookies(['cookies' => ['wmc_current_currency', 'bad name', 7]]));
    }
}
