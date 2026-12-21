<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\AppDetail;
use CipiGui\Models\CipiServer;
use CipiGui\Support\Theme;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * 4.12.0 (cipi/api 1.50, Cipi 5.20.0): the Cache tab of an app — the page
 * cache on disk or in memory, the WordPress object cache of a custom app, the
 * Valkey of a Laravel app from its own page.
 */
class Release4120Test extends TestCase
{
    private CipiServer $server;

    /** The page cache the server holds for shop (a server that says where its pages are). */
    private array $cache = ['enabled' => true, 'ttl' => '10m', 'size' => '256m', 'clear_on_deploy' => true, 'exclude' => [], 'files' => 40, 'storage' => 'disk', 'in_memory' => false,
        'memory' => ['tmpfs_mb' => 320, 'ram_mb' => 4096, 'share_percent' => 25, 'limit_mb' => 1024, 'others_mb' => 64]];

    /** The object cache of blog, a WordPress. */
    private array $object = ['enabled' => false, 'memory' => '64mb', 'dropin' => 'none', 'state' => 'none'];

    /** app => own|shared */
    private array $valkey = ['shop' => 'shared'];

    /** @var (\Closure(Request): mixed)|null answers a write instead of taking it */
    private ?\Closure $refuse = null;

    /** A server older than the page cache in memory: its status has no storage. */
    private bool $old = false;

    protected function setUp(): void
    {
        parent::setUp();

        $app = fn (string $name, array $extra = []) => $extra + ['app' => $name, 'domain' => $name.'.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'aliases' => [], 'repository' => 'git@github.com:acme/'.$name.'.git', 'branch' => 'main'];

        Http::fake(function (Request $request) use ($app) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $method = $request->method();
            if ($method !== 'GET' && $this->refuse) {
                return ($this->refuse)($request);
            }

            return match (true) {
                in_array($path, ['/api/apps/shop/cache', '/api/apps/blog/cache'], true) && $method === 'GET' => Http::response(['data' => $this->cacheView()]),
                $path === '/api/apps/shop/cache' && $method === 'PUT' => $this->putCache($request),
                $path === '/api/apps/blog/cache/object' && $method === 'GET' => Http::response(['data' => $this->objectView()]),
                $path === '/api/apps/blog/cache/object' && $method === 'PUT' => $this->putObject($request),
                $path === '/api/apps/blog/cache/object/flush' => Http::response(['data' => $this->objectView() + ['flushed' => 812]]),
                $path === '/api/valkey' => Http::response(['data' => $this->valkeyView()]),
                $path === '/api/valkey/isolate', $path === '/api/valkey/share' => Http::response(['job_id' => 'job-1', 'status' => 'pending'], 202),
                $path === '/api/valkey/shop/restart' => Http::response(['data' => $this->valkeyView()]),
                $path === '/api/status' => Http::response(['data' => ['system' => ['hostname' => 'vmi12334', 'cipi' => '5.20.0', 'ip' => '203.0.113.24'], 'resources' => [], 'services' => ['nginx' => 'running'], 'apps' => 2]]),
                $path === '/api/apps/shop' => Http::response(['data' => $app('shop')]),
                $path === '/api/apps/blog' => Http::response(['data' => $app('blog', ['custom' => true, 'type' => 'custom', 'repository' => null, 'branch' => null])]),
                $path === '/api/php' => Http::response(['data' => ['default' => '8.5', 'installable' => ['8.5'], 'versions' => [['version' => '8.5']]]]),
                default => Http::response(['data' => []]),
            };
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    /** @return array<string, mixed> */
    private function cacheView(): array
    {
        $view = ['app' => 'shop', 'supported' => true, 'kind' => 'fastcgi', 'active' => $this->cache['enabled'], 'ttl_seconds' => 600, 'bytes' => $this->cache['files'] * 40000, 'path' => '/var/cache/nginx/cipi/shop', 'suspended' => false, 'clear_command' => 'sudo /usr/local/bin/cipi-cache-clear shop'] + $this->cache;

        return $this->old ? array_diff_key($view, array_flip(['storage', 'in_memory', 'memory'])) : $view;
    }

    private function putCache(Request $request): mixed
    {
        $data = $request->data();
        $this->cache = array_intersect_key($data, array_flip(['enabled', 'ttl', 'size', 'clear_on_deploy', 'storage'])) + $this->cache;
        $this->cache['in_memory'] = ($this->cache['storage'] ?? 'disk') === 'memory';

        return Http::response(['data' => $this->cacheView()]);
    }

    /** @return array<string, mixed> */
    private function objectView(): array
    {
        $on = $this->object['enabled'];

        return ['app' => 'blog', 'supported' => true, 'wordpress' => true, 'enabled' => $on, 'memory' => $this->object['memory'], 'memory_mb' => (int) $this->object['memory'],
            'ready' => $on && $this->object['dropin'] === 'redis-cache',
            'config' => ['path' => '/home/blog/htdocs/wp-config.php', 'state' => $on ? 'on' : $this->object['state'], 'conflict' => null],
            'dropin' => $this->object['dropin'], 'plugin' => 'redis-cache', 'instance' => $on ? 'running' : null, 'port' => $on ? 6402 : null,
            'used_memory' => $on ? '3.21M' : null, 'used_bytes' => $on ? 3366000 : null, 'keys' => $on ? 812 : null, 'hits' => $on ? 947 : null, 'misses' => $on ? 53 : null, 'evicted' => $on ? 0 : null,
            'hit_ratio' => $on ? 94.7 : null, 'ram' => ['ram_mb' => 4096, 'share_percent' => 25, 'limit_mb' => 1024, 'others_mb' => 0], 'flush_command' => 'sudo cipi cache blog object flush'];
    }

    private function putObject(Request $request): mixed
    {
        $data = $request->data();
        $this->object['enabled'] = (bool) $data['enabled'];
        if (isset($data['memory'])) {
            $this->object['memory'] = (string) $data['memory'];
        }

        return Http::response(['data' => $this->objectView()]);
    }

    /** @return array<string, mixed> */
    private function valkeyView(): array
    {
        $apps = [];
        foreach ($this->valkey as $name => $uses) {
            $apps[] = ['app' => $name, 'uses' => $uses, 'port' => $uses === 'own' ? 6401 : null, 'instance' => $uses === 'own' ? 'running' : null, 'memory' => $uses === 'own' ? '2.31M' : null, 'keys' => $uses === 'own' ? 412 : null];
        }

        return ['shared_port' => 6379, 'apps' => $apps, 'shared' => array_keys($this->valkey, 'shared', true), 'isolated' => count(array_keys($this->valkey, 'own', true))];
    }

    private function sent(string $method, string $path): ?Request
    {
        return Http::recorded(fn (Request $r) => $r->method() === $method && parse_url($r->url(), PHP_URL_PATH) === $path)
            ->map(fn (array $pair) => $pair[0])->last();
    }

    #[Test]
    public function the_version_is_4_12_for_api_1_50(): void
    {
        $this->assertTrue(version_compare(Theme::VERSION, '4.12.0', '>='));
        $this->assertTrue(version_compare(Theme::API, '1.50', '>='));
    }

    // ── The page cache in memory ─────────────────────────────────────

    #[Test]
    public function the_page_cache_goes_in_memory_and_back_on_disk(): void
    {
        $page = TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'cache')
            ->assertSet('cacheStorage', 'disk')
            ->assertListed('tab.storages', ['value' => 'disk', 'label' => 'On disk'])
            ->assertListed('tab.storages', ['value' => 'memory', 'label' => 'In memory'])
            ->assertPageSays('Keep the pages');

        $page->set('cacheStorage', 'memory')
            ->assertPageSays('A tmpfs of its own on the same folder')
            ->assertSet('pageCache.memory.limit_mb', 1024)
            ->assertPageSays("t('Every cache in memory may take :limit MB together")
            ->call('savePageCache')
            ->assertSet('pageCache.storage', 'memory')
            ->assertSet('pageCacheRefused', null)
            ->assertDispatched('notify');
        $this->assertSame('memory', $this->sent('PUT', '/api/apps/shop/cache')->data()['storage']);

        $page->set('cacheStorage', 'disk')->call('savePageCache')->assertSet('pageCache.storage', 'disk');
        $this->assertSame('disk', $this->sent('PUT', '/api/apps/shop/cache')->data()['storage']);
    }

    #[Test]
    public function memory_the_server_cannot_give_is_refused_and_shown(): void
    {
        $page = TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'cache');
        $this->refuse = fn () => Http::response(['error' => 'In memory, the caches of this server would take 1300 MB of its 4096 MB of RAM — more than the 25% (1024 MB) Cipi lets them have.'], 422);
        $page->set('cacheStorage', 'memory')->call('savePageCache')
            ->assertSet('pageCacheRefused', fn ($v) => ! empty($v))
            ->assertSee('more than the 25%')
            ->assertSet('pageCache.storage', 'disk');
    }

    #[Test]
    public function an_older_server_is_never_sent_the_storage(): void
    {
        $this->old = true;
        TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'cache')
            ->assertDontSee('data-page-cache-storage')
            ->call('savePageCache');
        $this->assertArrayNotHasKey('storage', $this->sent('PUT', '/api/apps/shop/cache')->data());
    }

    // ── The WordPress object cache ───────────────────────────────────

    #[Test]
    public function a_wordpress_turns_its_object_cache_on_empties_it_and_turns_it_off(): void
    {
        $page = TestableScreen::open(AppDetail::class, ['name' => 'blog'])->call('setTab', 'cache')
            ->assertSet('objectCacheLoaded', true)
            // A WordPress (a custom PHP app) has the object cache; a Laravel app its Valkey.
            ->assertData('head.kind', 'custom')
            ->assertPageSays(["{head.kind === 'custom' ? <ObjectCache s={s} ask={ask} /> : head.is_laravel ? <AppValkey", 'Object cache · WordPress', 'Turn the object cache on']);

        $page->set('objectCacheMemory', '128MB')->call('saveObjectCache')
            ->assertSet('objectCache.enabled', true)
            ->assertDispatched('notify')
            ->assertData('tab.oc.state', 'plugin')
            ->assertPageSays(["{view.state === 'plugin' && (", 'Enable Object Cache'])
            ->assertSee('94.7%')
            ->assertDontSee('WP_REDIS_PASSWORD');
        $this->assertSame(['enabled' => true, 'memory' => '128mb'], $this->sent('PUT', '/api/apps/blog/cache/object')->data());

        $page->call('flushObjectCache')->assertDispatched('notify');
        $this->assertNotNull($this->sent('POST', '/api/apps/blog/cache/object/flush'));

        $this->object['dropin'] = 'redis-cache';
        $page->call('loadObjectCache')->assertSee('On — WordPress uses it')->assertData('tab.oc.state', fn (string $state) => $state !== 'plugin');

        $page->call('disableObjectCache')->assertSet('objectCache.enabled', false);
        $this->assertSame(['enabled' => false], $this->sent('PUT', '/api/apps/blog/cache/object')->data());
    }

    #[Test]
    public function a_memory_that_is_not_one_never_leaves_and_a_refusal_is_shown(): void
    {
        $page = TestableScreen::open(AppDetail::class, ['name' => 'blog'])->call('setTab', 'cache');
        $page->set('objectCacheMemory', 'lots')->call('saveObjectCache')->assertHasErrors('objectCacheMemory');
        $page->set('objectCacheMemory', '9gb')->call('saveObjectCache')->assertHasErrors('objectCacheMemory');
        $this->assertNull($this->sent('PUT', '/api/apps/blog/cache/object'));

        $this->refuse = fn () => Http::response(['error' => "/home/blog/htdocs/wp-config.php defines WP_REDIS_HOST itself — it would win over Cipi's lines."], 422);
        $page->set('objectCacheMemory', '64mb')->call('saveObjectCache')
            ->assertSet('objectCacheRefused', fn ($v) => ! empty($v))
            ->assertSee('defines WP_REDIS_HOST itself')
            ->assertSet('objectCache.enabled', false);
    }

    // ── The Valkey of a Laravel app, from its page ───────────────────

    #[Test]
    public function a_laravel_app_gets_a_valkey_of_its_own_from_its_page(): void
    {
        $page = TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'cache')
            ->assertSet('appValkeyLoaded', true)
            ->assertData('head.is_laravel', true)
            ->assertSet('appValkey.uses', 'shared')
            ->assertPageSays('Give it a Valkey of its own');

        $page->call('isolateAppValkey')->assertSet('showJobOverlay', true);
        $this->assertSame(['app' => 'shop'], $this->sent('POST', '/api/valkey/isolate')->data());

        $this->valkey['shop'] = 'own';
        $page = TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'cache')
            ->assertPageSays(['Its own', "127.0.0.1:{vk.port ?? '—'}"])
            ->assertSet('appValkey.uses', 'own')->assertSet('appValkey.port', 6401)
            ->call('restartAppValkey')
            ->assertDispatched('notify');
        $this->assertNotNull($this->sent('POST', '/api/valkey/shop/restart'));

        $page->call('shareAppValkey')->assertSet('showJobOverlay', true);
        $this->assertSame(['app' => 'shop'], $this->sent('POST', '/api/valkey/share')->data());
    }
}
