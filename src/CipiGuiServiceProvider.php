<?php

namespace CipiGui;

use CipiGui\Console\Commands\GuiVersion;
use CipiGui\Console\Commands\RefreshTheme;
use CipiGui\Console\Commands\SeedGuiUser;
use CipiGui\Http\Controllers\SiteIconController;
use CipiGui\Http\Middleware\EnsureAdmin;
use CipiGui\Http\Middleware\EnsureTwoFactorVerified;
use CipiGui\Http\Middleware\HandleInertia;
use CipiGui\Http\Middleware\PreventSearchIndexing;
use CipiGui\Http\Middleware\SetLocale;
use CipiGui\Services\CipiApiException;
use CipiGui\Support\PublicId;
use CipiGui\Support\Theme;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class CipiGuiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cipi-gui.php', 'cipi-gui');
    }

    public function boot(): void
    {
        // A guest goes to the panel's login. Laravel's own default (route('login'), which the panel has not)
        // is set when the HTTP kernel is made: before the providers boot in a request, after them under a
        // test's kernel — so the panel's is set now and again after the kernel, whichever comes last.
        $guests = function ($request) {
            if ($request->expectsJson()) {
                return null;
            }

            return route('cipi-gui.login');
        };
        Authenticate::redirectUsing($guests);
        $this->app->afterResolving(HttpKernel::class, fn () => Authenticate::redirectUsing($guests));

        // The invite page and its form (4.18.1), per address.
        RateLimiter::for('cipi-gui-invite', fn ($request) => Limit::perMinute(max(1, (int) config('cipi-gui.throttle.invite_per_minute', 20)))->by($request->ip()));

        // An account gets its UUID as it is made, whatever makes it — the panel, SSO, an invite, the host app (5.2.0).
        $userModel = config('auth.providers.users.model');
        if (is_string($userModel) && class_exists($userModel)) {
            Event::listen('eloquent.creating: '.$userModel, fn ($user) => PublicId::assign($user));
        }

        $this->useConnectorsContext();
        $this->purgePublishedViews();
        $this->clearViewCacheIfThemeUpdated();
        $this->registerExceptionHandlers();
        $this->registerRoutes();
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'cipi-gui');
        // The panel's catalogs (resources/lang/<code>.json) translate __() too — errors of the sign-in, the connectors' labels —
        // as they translate the pages. A catalog of the host app's own lang/ comes after them, and wins.
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');

        if ($this->app->runningInConsole()) {
            $this->commands([
                SeedGuiUser::class,
                RefreshTheme::class,
                GuiVersion::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/cipi-gui.php' => config_path('cipi-gui.php'),
            ], 'cipi-gui-config');
        }

        Route::aliasMiddleware('cipi-gui.2fa', EnsureTwoFactorVerified::class);
        Route::aliasMiddleware('cipi-gui.admin', EnsureAdmin::class);
        Route::aliasMiddleware('cipi-gui.noindex', PreventSearchIndexing::class);
    }

    private function registerRoutes(): void
    {
        $prefix = config('cipi-gui.route_prefix', '');

        Route::group([
            'prefix' => $prefix,
            // The language before the pages are made, then what every page is given.
            'middleware' => ['web', 'cipi-gui.noindex', SetLocale::class, HandleInertia::class],
        ], function () {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        // Outside `web`: a list asks for hundreds of icons, none needs the session (nor may
        // rewrite it under a request of the page's); the signature from the apps list is the check.
        Route::group([
            'prefix' => $prefix,
            'middleware' => ['signed:relative', 'cipi-gui.noindex'],
        ], function () {
            Route::get('/site-icon', SiteIconController::class)->name('cipi-gui.site-icon');
        });
    }

    /** Published views always override the package and block theme updates. */
    private function purgePublishedViews(): void
    {
        $dir = resource_path('views/vendor/cipi-gui');

        if (is_dir($dir)) {
            File::deleteDirectory($dir);
        }
    }

    private function clearViewCacheIfThemeUpdated(): void
    {
        $hash = Theme::fingerprint();
        $key = 'cipi-gui.theme-css-hash';

        if ($hash === 'missing' || Cache::get($key) === $hash) {
            return;
        }

        try {
            Artisan::call('view:clear');
        } catch (\Throwable) {
            // Host may not be fully bootstrapped yet.
        }

        Cache::forever($key, $hash);
    }

    private function registerExceptionHandlers(): void
    {
        $this->app->booted(function () {
            $handler = $this->app->make(\Illuminate\Contracts\Debug\ExceptionHandler::class);

            if (method_exists($handler, 'renderable')) {
                $handler->renderable(function (CipiApiException $e, $request) {
                    if ($request->expectsJson()) {
                        return response()->json([
                            'error' => $e->getMessage(),
                            'status' => $e->getStatusCode(),
                            'details' => $e->getDetails(),
                        ], $e->getStatusCode() >= 400 ? $e->getStatusCode() : 500);
                    }

                    return null;
                });
            }
        });
    }

    /**
     * What the connectors (cipi/connectors) read from the panel: its servers,
     * the connectors it has accounts of, and the clients of those accounts.
     */
    private function useConnectorsContext(): void
    {
        \Cipi\Connectors\Context::use(
            servers: fn (): array => \CipiGui\Models\CipiServer::query()->orderBy('name')->get(['name', 'ip'])
                ->mapWithKeys(fn ($server) => [(string) $server->name => (string) $server->ip])->all(),
            connected: fn (): array => \CipiGui\Models\CipiConnectorAccount::query()->distinct()->pluck('connector')->all(),
            clients: fn (string $connector): array => \CipiGui\Models\CipiConnectorAccount::query()->where('connector', $connector)->orderBy('name')->get()
                ->map(fn ($account) => $account->client())->all(),
        );
    }
}
