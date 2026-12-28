<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\AppDetail;
use CipiGui\Screens\LogViewer;
use CipiGui\Screens\ServerManage;
use CipiGui\Models\CipiServer;
use CipiGui\Support\Presets;
use CipiGui\Support\Theme;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * 4.16.0: each type of app has its commands, its log, its .env and its
 * deploy options; the server has a domain of its own, under which Cipi
 * answers every app's Git webhook and makes the previews of a branch.
 */
class Release4160Test extends TestCase
{
    private CipiServer $server;

    /** The server's domain, as GET /api/server/domain answers it; '' for a server without one. */
    private string $domain = 'example.com';

    /** @var array<string, array<string, mixed>> GET /api/apps/{name} */
    private array $apps = [
        'shop' => ['app' => 'shop', 'domain' => 'shop.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'aliases' => [],
            'repository' => 'git@github.com:acme/shop.git', 'branch' => 'main', 'webhook_auto' => true, 'public_repository' => false, 'preview_of' => null],
        'blog' => ['app' => 'blog', 'domain' => 'blog.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'custom' => true, 'framework' => 'wordpress', 'aliases' => [],
            'repository' => 'git@github.com:acme/blog.git', 'branch' => 'main'],
        'api' => ['app' => 'api', 'domain' => 'api.example.com', 'php' => '8.5', 'engine' => 'pgsql', 'node' => false, 'custom' => true, 'framework' => 'symfony', 'aliases' => [],
            'repository' => 'git@github.com:acme/api.git', 'branch' => 'main'],
        'docs' => ['app' => 'docs', 'domain' => 'docs.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'aliases' => [],
            'repository' => 'https://github.com/laravel/docs.git', 'branch' => 'main', 'public_repository' => true],
        'site' => ['app' => 'site', 'domain' => 'site.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'custom' => true, 'framework' => null, 'aliases' => [],
            'repository' => 'git@github.com:acme/site.git', 'branch' => 'main'],
        'shopfx7asfy' => ['app' => 'shopfx7asfy', 'domain' => 'shop-feature-x-7asfy.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'aliases' => [],
            'repository' => 'git@github.com:acme/shop.git', 'branch' => 'feature/x', 'env' => 'preview', 'preview_of' => 'shop'],
    ];

    /** @var array<string, mixed> the webhook of shop */
    private array $hook = [
        'app' => 'shop', 'available' => true, 'reason' => null, 'mode' => 'server', 'url' => 'https://webhooks.example.com/shop', 'token' => 's3cr3t-token',
        'branch' => 'main', 'auto' => true, 'agent' => false, 'ready' => true, 'needs' => null, 'server_domain' => 'example.com', 'provider' => 'github',
        'registered' => true, 'hook_id' => '41', 'registered_url' => 'https://webhooks.example.com/shop', 'in_sync' => true, 'public' => false,
    ];

    /** @var array<string, mixed> the webhook of site, a custom PHP app: none until it is turned on */
    private array $siteHook = [
        'app' => 'site', 'available' => false, 'reason' => 'it is not turned on for this app (cipi app webhook auto site on)', 'mode' => 'none', 'url' => null, 'token' => null,
        'branch' => 'main', 'auto' => true, 'agent' => false, 'ready' => true, 'needs' => null, 'server_domain' => 'example.com', 'provider' => 'github',
        'registered' => false, 'hook_id' => null, 'registered_url' => null, 'in_sync' => true, 'public' => false, 'can_enable' => true,
    ];

    /** @var list<array<string, mixed>> the previews of shop */
    private array $previews = [
        ['name' => 'shopfx7asfy', 'app' => 'shop', 'branch' => 'feature/x', 'domain' => 'shop-feature-x-7asfy.example.com', 'url' => 'https://shop-feature-x-7asfy.example.com',
            'php' => '8.5', 'created_at' => '2026-12-01 10:00:00', 'keep' => false, 'auto' => true, 'webhook' => true, 'database' => 'shopfx7asfy'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $method = $request->method();
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            foreach ($this->apps as $name => $app) {
                if ($path === "/api/apps/{$name}" && $method === 'GET') {
                    return Http::response(['data' => $app]);
                }
            }

            return match (true) {
                // The webhook of an app.
                $path === '/api/apps/shop/webhook' && $method === 'GET' => Http::response(['data' => $this->hook]),
                $path === '/api/apps/shop/webhook/auto' && $method === 'PUT' => Http::response(['data' => $this->hook = ['auto' => (bool) $request->data()['auto']] + $this->hook, 'message' => 'ok']),
                $path === '/api/apps/shop/webhook/rotate' && $method === 'POST' => Http::response(['data' => $this->hook = ['token' => 'new-s3cr3t', 'registered' => false] + $this->hook, 'registered' => false, 'message' => 'New secret saved.']),
                $path === '/api/apps/site/webhook' && $method === 'GET' => Http::response(['data' => $this->siteHook]),
                $path === '/api/apps/site/webhook/auto' && $method === 'PUT' => Http::response(['data' => $this->siteHook = ['available' => true, 'reason' => null, 'mode' => 'server',
                    'url' => 'https://webhooks.example.com/site', 'token' => 'site-s3cr3t', 'registered' => true, 'can_enable' => false] + $this->siteHook, 'message' => 'ok']),
                $path === '/api/apps/docs/webhook' && $method === 'GET' => Http::response(['data' => ['app' => 'docs', 'available' => false, 'reason' => 'A public repository that is not yours has no webhook', 'mode' => 'none', 'public' => true]]),
                // Previews of a branch.
                $path === '/api/apps/shop/previews' && $method === 'GET' => Http::response(['data' => ['server_domain' => $this->domain !== '' ? $this->domain : null, 'previews' => $this->previews]]),
                $path === '/api/apps/shop/previews' && $method === 'POST' => Http::response(['job_id' => 'job-preview', 'status' => 'pending'], 202),
                $path === '/api/previews/shopfx7asfy/keep' && $method === 'PUT' => Http::response(['data' => ['keep' => true] + $this->previews[0]]),
                $path === '/api/previews/shopfx7asfy' && $method === 'DELETE' => Http::response(['job_id' => 'job-delete', 'status' => 'pending'], 202),
                // The server's domain.
                $path === '/api/server/domain' && $method === 'GET' => Http::response(['data' => $this->domain === ''
                    ? ['configured' => false, 'domain' => null, 'wildcard' => null, 'webhooks' => null, 'api_suggestion' => null, 'api_domain' => null, 'preview_pattern' => null, 'previews' => []]
                    : ['configured' => true, 'domain' => $this->domain, 'wildcard' => '*.'.$this->domain,
                        'webhooks' => ['host' => 'webhooks.'.$this->domain, 'url' => "https://webhooks.{$this->domain}/<app>", 'certificate' => true, 'https' => true, 'apps' => ['shop', 'blog']],
                        'api_suggestion' => 'api.'.$this->domain, 'api_domain' => null, 'preview_pattern' => "<app>-<branch>-<random>.{$this->domain}",
                        'previews' => [['name' => 'shopfx7asfy', 'app' => 'shop', 'branch' => 'feature/x', 'domain' => 'shop-feature-x-7asfy.example.com']]]]),
                $path === '/api/server/domain' && $method === 'PUT' => Http::response(['job_id' => 'job-domain', 'status' => 'pending'], 202),
                // What each type of app has.
                $path === '/api/apps/blog/env' && $method === 'GET' => Http::response(['data' => ['vars' => ['WP_HOME' => 'https://blog.example.com', 'WP_DEBUG' => 'false']]]),
                in_array($path, ['/api/apps/blog/deploy-config', '/api/apps/api/deploy-config'], true) => Http::response(['data' => ($method === 'PUT' ? $request->data() : [])
                    + ['keep_releases' => 5, 'predeploy_snapshot' => false, 'build_timeout' => 1800, 'step_timeout' => 300, 'node_build' => null, 'migrate' => true]]),
                $path === '/api/apps/blog/logs' => Http::response(['data' => ['available_types' => ['wordpress', 'nginx', 'php', 'deploy'], 'app_log' => 'wordpress', 'files' => []]]),
                $path === '/api/run-commands' => Http::response(['data' => ['commands' => ['composer', 'npm', 'php', 'wp'], 'notes' => []]]),
                default => Http::response(['data' => []]),
            };
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    private function app(string $name, string $tab = 'overview'): \CipiGui\Screens\Testing\TestableScreen
    {
        return TestableScreen::query(['tab' => $tab])->test(AppDetail::class, ['name' => $name]);
    }

    /** @return array<string, mixed>|null the body of the last request of this method to this path */
    private function sent(string $method, string $path): ?array
    {
        $sent = Http::recorded(fn (Request $r) => $r->method() === $method && parse_url($r->url(), PHP_URL_PATH) === $path);

        return $sent->isEmpty() ? null : $sent->last()[0]->data();
    }

    #[Test]
    public function the_version_is_4_16_0(): void
    {
        $this->assertTrue(version_compare(Theme::VERSION, '4.16.0', '>='));
    }

    #[Test]
    public function a_wordpress_app_has_its_environment_its_commands_and_its_deploy_options(): void
    {
        $this->app('blog', 'env')
            ->assertSet('activeTab', 'env')
            ->assertSet('envLoaded', true)
            ->assertData('head.type', 'wordpress')
            ->assertSee('WP_HOME');

        $this->app('blog', 'run')
            ->assertData('tab.preset_kind', 'run-wordpress')
            ->assertSee('wp plugin list')
            ->assertDontSee('composer dump-autoload --optimize')   // Laravel's list
            ->call('useRunPreset', 'wp cache flush')
            ->assertSet('runCommand', 'wp cache flush');

        $this->app('blog', 'deploy')
            ->assertSet('deployConfigLoaded', true)
            // No artisan hooks outside Laravel: the page draws WordPress' recipe — the releases, the clocks, the asset build.
            ->assertData('head.type', 'wordpress')
            ->assertPageSays(["{type !== 'laravel' ? (", "type === 'wordpress' ? t('The build of the theme or the plugins, run in every release.')"])
            ->set('dcKeepReleases', '3')
            ->set('dcNodeBuild', 'npm ci && npm run build')
            ->call('saveDeployConfig')
            ->assertHasNoErrors();

        $this->assertSame(
            ['keep_releases' => 3, 'predeploy_snapshot' => false, 'node_build' => 'npm ci && npm run build', 'build_timeout' => 1800, 'step_timeout' => 300],
            $this->sent('PUT', '/api/apps/blog/deploy-config'),
        );
    }

    #[Test]
    public function a_symfony_app_is_offered_its_console_and_has_migrations_to_turn_off(): void
    {
        $this->app('api', 'run')
            ->assertData('tab.preset_kind', 'run-symfony')
            ->assertSee('php bin/console cache:clear')
            ->assertDontSee('wp plugin list');

        $this->app('api', 'deploy')
            ->assertData('head.type', 'symfony')
            ->assertSet('dcMigrate', fn ($v) => ! empty($v))
            ->assertPageSays(["type === 'symfony' ? t('Run Doctrine migrations')", "{...b.text('dcNodeBuild')}"])
            ->set('dcMigrate', false)
            ->call('saveDeployConfig')
            ->assertHasNoErrors();

        $saved = $this->sent('PUT', '/api/apps/api/deploy-config');
        $this->assertFalse($saved['migrate']);
        $this->assertArrayNotHasKey('optimize', $saved);
        $this->assertArrayNotHasKey('extra_artisan', $saved);
    }

    #[Test]
    public function each_type_of_app_has_a_list_of_commands_of_its_own(): void
    {
        $this->app('blog', 'run')
            ->call('editPresets', 'run-wordpress')->assertSet('presetEditing', 'run-wordpress')
            ->set('presetDraft', 'wp plugin update --all')->call('addPreset', 'run-wordpress')
            ->assertHasNoErrors()
            // Another type's list is not edited from this app's page.
            ->call('addPreset', 'run');

        $this->assertContains('wp plugin update --all', Presets::get('run-wordpress'));
        $this->assertSame(Presets::DEFAULTS[Presets::RUN], Presets::get(Presets::RUN));
        $this->assertFalse(Presets::isCustom(Presets::RUN));
    }

    #[Test]
    public function the_webhook_card_keeps_the_secret_off_the_page_until_it_is_asked_for(): void
    {
        $page = $this->app('shop', 'deploy')
            ->assertSet('webhook.mode', 'server')
            ->assertSee('https://webhooks.example.com/shop')
            ->assertPageSays(['Deploy automatically on push', "t('Pushes deploy automatically through the webhook.')"])
            ->assertSet('webhook.auto', true)
            ->assertDontSee('s3cr3t-token');

        $page->call('toggleWebhookSecret')->assertSee('s3cr3t-token')
            ->call('toggleWebhookSecret')->assertDontSee('s3cr3t-token');

        $page->call('setWebhookAuto', false)
            ->assertPageSays('A push is ignored')
            ->assertSet('webhook.auto', false);
        $this->assertSame(['auto' => false], $this->sent('PUT', '/api/apps/shop/webhook/auto'));

        // The provider was not told: the new secret is shown, to be pasted there.
        $page->call('rotateWebhookSecret')
            ->assertSet('webhookNotice', fn ($v) => ! empty($v))
            ->assertSee('new-s3cr3t');
    }

    #[Test]
    public function a_public_repository_that_is_not_ours_says_that_pushes_cannot_deploy_it(): void
    {
        $this->app('docs', 'deploy')
            ->assertSet('editPublic', true)
            ->assertSet('webhook.available', false)
            ->assertSet('webhook.public', true)
            ->assertSee('A public repository that is not yours has no webhook')
            ->assertPageSays(['!hook.available ? (', 'Deploy now']);
    }

    #[Test]
    public function a_custom_php_app_from_before_is_offered_its_webhook_on_the_servers_domain(): void
    {
        $this->app('site', 'deploy')
            ->assertSet('webhook.can_enable', true)
            ->assertData('tab.webhook_domain_url', null)
            ->assertPageSays(['hook.can_enable ? (', "s.call('setWebhookAuto', true)"])
            ->assertDontSee('/cipi/webhook')
            ->call('setWebhookAuto', true)
            ->assertSet('webhook.available', true)
            ->assertSee('https://webhooks.example.com/site')
            ->assertDontSee('site-s3cr3t');

        $this->assertSame(['auto' => true], $this->sent('PUT', '/api/apps/site/webhook/auto'));
    }

    #[Test]
    public function without_a_server_domain_a_custom_php_app_leads_to_where_it_is_set(): void
    {
        $this->siteHook = ['server_domain' => null, 'can_enable' => false, 'reason' => "a custom PHP app has its webhook on the server's domain, and this server has none (cipi server domain set *.example.com)"] + $this->siteHook;

        $this->app('site', 'deploy')
            ->assertSet('webhook.available', false)
            ->assertData('tab.webhook_domain_url', fn ($url) => is_string($url) && str_contains($url, 'domain'))
            ->assertPageSays(['that no app uses, Cipi answers it.', "t('Server → Domain')"]);

        // An app that says why by itself, or has a webhook, is not sent there.
        $this->app('docs', 'deploy')->assertData('tab.webhook_domain_url', null);
        $this->app('shop', 'deploy')->assertData('tab.webhook_domain_url', null);
    }

    #[Test]
    public function previews_are_listed_created_kept_and_deleted_from_the_app(): void
    {
        $page = $this->app('shop', 'previews')
            ->assertSet('activeTab', 'previews')
            ->assertSet('previewsDomain', fn ($d) => ! empty($d))
            ->assertListed('previews', ['name' => 'shopfx7asfy', 'branch' => 'feature/x'])
            ->assertSee('feature/x')
            ->assertSee('shop-feature-x-7asfy.example.com')
            ->assertPageSays('cipi-preview.yml');

        $page->set('previewBranch', 'main')->call('createPreview')->assertHasErrors('previewBranch');
        $page->set('previewBranch', 'feature/../x')->call('createPreview')->assertHasErrors('previewBranch');
        $this->assertNull($this->sent('POST', '/api/apps/shop/previews'));

        $page->set('previewBranch', 'feature/new-cart')->set('previewDb', 'copy')->call('createPreview')
            ->assertHasNoErrors()
            ->assertSet('showJobOverlay', true);
        $this->assertSame(['branch' => 'feature/new-cart', 'db' => 'copy'], $this->sent('POST', '/api/apps/shop/previews'));

        $page->call('togglePreviewKeep', 'shopfx7asfy');
        $this->assertSame(['keep' => true], $this->sent('PUT', '/api/previews/shopfx7asfy/keep'));

        // Only a preview the server listed for this app.
        $page->call('deletePreview', 'blog');
        Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');
        $page->call('deletePreview', 'shopfx7asfy');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && parse_url($r->url(), PHP_URL_PATH) === '/api/previews/shopfx7asfy');
    }

    #[Test]
    public function a_server_without_a_domain_says_where_previews_start(): void
    {
        $this->domain = '';
        $this->previews = [];

        $this->app('shop', 'previews')
            ->assertSet('previewsDomain', null)
            ->assertPageSays('st.previewsLoaded && !st.previewsDomain ? (');
    }

    #[Test]
    public function a_preview_says_whose_it_is_and_has_no_previews_of_its_own(): void
    {
        $this->app('shopfx7asfy')
            ->assertSet('app.preview_of', 'shop')
            ->assertData('tabs', fn (array $tabs) => ! array_key_exists('previews', $tabs));

        $this->app('shop')->assertData('tabs', fn (array $tabs) => array_key_exists('previews', $tabs));
    }

    #[Test]
    public function the_server_has_a_domain_section_and_sets_it_as_a_job(): void
    {
        $page = TestableScreen::query(['tab' => 'domain'])->test(ServerManage::class, ['serverId' => $this->server->id])->call('init')
            ->assertSet('serverDomain.configured', true)
            ->assertSee('*.example.com')
            ->assertPageSays('Certificate installed')
            ->assertSee('shop-feature-x-7asfy.example.com');

        $page->set('serverDomainInput', 'not a domain')->call('saveServerDomain')->assertHasErrors('serverDomainInput');
        $this->assertNull($this->sent('PUT', '/api/server/domain'));

        $page->set('serverDomainInput', 'Cipi.Example.com')->call('saveServerDomain')
            ->assertHasNoErrors()
            ->assertSet('showJobOverlay', true);
        $this->assertSame(['domain' => '*.cipi.example.com'], $this->sent('PUT', '/api/server/domain'));
    }

    #[Test]
    public function a_server_without_a_domain_shows_the_section_empty(): void
    {
        $this->domain = '';

        TestableScreen::query(['tab' => 'domain'])->test(ServerManage::class, ['serverId' => $this->server->id])->call('init')
            ->assertSet('serverDomain.configured', false)
            ->assertPageSays('Not set')
            ->assertPageSays('Set domain');
    }

    #[Test]
    public function the_log_tabs_are_the_logs_of_the_type_of_app(): void
    {
        $viewer = TestableScreen::open(LogViewer::class, ['app' => 'blog', 'serverId' => $this->server->id, 'isCustomApp' => true, 'appType' => 'wordpress'])
            ->assertSet('appType', 'wordpress')
            ->assertSee('WordPress')
            ->assertDontSee('Laravel')
            ->call('loadLogs')
            ->assertSet('ownLog', 'wordpress')
            ->assertSee('PHP-FPM')
            ->assertDontSee('Laravel');

        $viewer->set('logType', 'wordpress')
            ->assertSet('hint', fn ($hint) => is_string($hint) && str_contains($hint, 'WP_DEBUG_LOG=/home/blog/logs/wordpress.log'));
    }
}
