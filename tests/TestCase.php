<?php

namespace CipiGui\Tests;

use CipiGui\CipiGuiServiceProvider;
use CipiGui\Models\CipiServer;
use CipiGui\Tests\Fixtures\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Inertia\Testing\AssertableInertia as Assert;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [InertiaServiceProvider::class, CipiGuiServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('session.driver', 'array');
        // assertInertia() checks the page a response names is one of the panel's.
        $app['config']->set('inertia.testing.ensure_pages_exist', true);
        // Where inertia-laravel 3 looks (pages.*) and where 2 does (testing.page_*).
        $pages = [realpath(__DIR__.'/../resources/js/pages')];
        $app['config']->set('inertia.pages.paths', $pages);
        $app['config']->set('inertia.pages.extensions', ['tsx']);
        $app['config']->set('inertia.testing.page_paths', $pages);
        $app['config']->set('inertia.testing.page_extensions', ['tsx']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
    }

    protected function setUp(): void
    {
        parent::setUp();

        \CipiGui\Support\Panel::flush();
        \CipiGui\Services\Access::flush();
        \CipiGui\Support\PublicId::forget();
    }

    /**
     * The screen an Inertia page of the panel was given — its state, data and
     * children — after checking the response is that page.
     *
     * @return array{page: string, state: array<string, mixed>, data: array<string, mixed>}
     */
    protected function screenOf(TestResponse $response, string $page): array
    {
        return $this->propsOf($response, $page)['screen'];
    }

    /**
     * Everything an Inertia page of the panel was given: its screen, and what
     * every page shares — the panel, the account, the layout's nav and header.
     *
     * @return array<string, mixed>
     */
    protected function propsOf(TestResponse $response, string $page): array
    {
        $response->assertOk()->assertInertia(fn (Assert $inertia) => $inertia->component($page));
        $props = $response->viewData('page')['props'];
        foreach ($props as $key => $value) {
            $props[$key] = $value instanceof \Closure ? $value() : $value;
        }

        return json_decode(json_encode($props, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }

    protected function admin(array $attributes = []): User
    {
        return User::create($attributes + [
            'name' => 'Admin',
            'email' => 'admin@cipi.local',
            'password' => 'secret-password',
            'role' => 'admin',
        ]);
    }

    /** A non-admin account; give it access with Access::replaceGrants(). */
    protected function member(array $attributes = []): User
    {
        return User::create($attributes + [
            'name' => 'Mario',
            'email' => 'mario@cipi.local',
            'password' => 'secret-password',
            'role' => 'user',
        ]);
    }

    protected function server(array $attributes = []): CipiServer
    {
        return CipiServer::create($attributes + [
            'name' => 'production',
            'url' => 'https://vps.example.com',
            'token' => 'demo-token-1234567890',
            'is_active' => true,
        ]);
    }
}
