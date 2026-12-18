<?php

namespace CipiGui\Tests;

use CipiGui\CipiGuiServiceProvider;
use CipiGui\Models\CipiServer;
use CipiGui\Tests\Fixtures\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\ServiceProvider as InertiaServiceProvider;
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
