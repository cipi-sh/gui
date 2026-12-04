<?php

use CipiGui\Http\Controllers\AssetsController;
use CipiGui\Http\Controllers\Auth\InviteController;
use CipiGui\Http\Controllers\Auth\LoginController;
use CipiGui\Http\Controllers\Auth\PasskeyController;
use CipiGui\Http\Controllers\Auth\SsoController;
use CipiGui\Http\Controllers\Auth\TwoFactorController;
use CipiGui\Http\Controllers\DbUploadController;
use CipiGui\Http\Controllers\ServerSwitchController;
use CipiGui\Livewire\AppDetail;
use CipiGui\Livewire\Apps;
use CipiGui\Livewire\Dashboard;
use CipiGui\Livewire\Databases;
use CipiGui\Livewire\Infrastructure;
use CipiGui\Livewire\Integrations;
use CipiGui\Livewire\ServerManage;
use CipiGui\Livewire\Settings;
use CipiGui\Livewire\Servers;
use CipiGui\Livewire\Team;
use Illuminate\Support\Facades\Route;

Route::get('/robots.txt', function () {
    $content = implode("\n", [
        'User-agent: *',
        'Disallow: /',
        '',
    ]);

    return response($content, 200, [
        'Content-Type' => 'text/plain; charset=UTF-8',
    ]);
})->name('cipi-gui.robots');

Route::get('/favicon.svg', [AssetsController::class, 'favicon'])->name('cipi-gui.assets.favicon');
Route::redirect('/favicon.ico', '/favicon.svg', 301);

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('cipi-gui.login');
    Route::post('/login', [LoginController::class, 'login'])->name('cipi-gui.login.submit');
    // The invite token is 48 random characters; the limit is a second wall, not the first.
    Route::get('/invite/{token}', [InviteController::class, 'show'])->middleware('throttle:cipi-gui-invite')->name('cipi-gui.invite');
    Route::post('/invite/{token}', [InviteController::class, 'accept'])->middleware('throttle:cipi-gui-invite')->name('cipi-gui.invite.accept');
    // Single sign-on (OIDC); both 404 unless cipi-gui.sso is configured.
    Route::get('/auth/sso', [SsoController::class, 'redirect'])->name('cipi-gui.sso.redirect');
    Route::get('/auth/sso/callback', [SsoController::class, 'callback'])->name('cipi-gui.sso.callback');
    // Passkeys (4.8.0): sign in with one alone — the device and its face, finger or PIN.
    Route::post('/passkeys/login/options', [PasskeyController::class, 'loginOptions'])->middleware('throttle:30,1')->name('cipi-gui.passkeys.login.options');
    Route::post('/passkeys/login', [PasskeyController::class, 'login'])->middleware('throttle:10,1')->name('cipi-gui.passkeys.login');
});

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('cipi-gui.logout');

Route::middleware(['auth'])->group(function () {
    Route::get('/2fa', [TwoFactorController::class, 'show'])->name('cipi-gui.2fa');
    Route::post('/2fa', [TwoFactorController::class, 'verify'])->name('cipi-gui.2fa.verify');
    // Required by an admin for every account (Team, 4.6.0): set up before anything else.
    Route::get('/2fa/setup', [TwoFactorController::class, 'setup'])->name('cipi-gui.2fa.setup');
    Route::post('/2fa/setup', [TwoFactorController::class, 'enable'])->name('cipi-gui.2fa.enable');
    // A passkey as the second step, and adding one (Settings, or the 2FA setup).
    Route::post('/2fa/passkey/options', [PasskeyController::class, 'secondStepOptions'])->middleware('throttle:30,1')->name('cipi-gui.2fa.passkey.options');
    Route::post('/2fa/passkey', [PasskeyController::class, 'secondStep'])->middleware('throttle:10,1')->name('cipi-gui.2fa.passkey');
    Route::post('/passkeys/register/options', [PasskeyController::class, 'registerOptions'])->middleware('throttle:30,1')->name('cipi-gui.passkeys.register.options');
    Route::post('/passkeys/register', [PasskeyController::class, 'register'])->middleware('throttle:10,1')->name('cipi-gui.passkeys.register');
});

Route::middleware(['auth', 'cipi-gui.2fa'])->group(function () {
    Route::get('/', Dashboard::class)->name('cipi-gui.dashboard');
    Route::middleware('cipi-gui.admin')->group(function () {
        Route::get('/servers', Servers::class)->name('cipi-gui.servers');
        Route::get('/team', Team::class)->name('cipi-gui.team');
        // Integrations (4.15.0): every provider the panel can drive, and their accounts — a card of Settings before.
        Route::get('/integrations', Integrations::class)->name('cipi-gui.integrations');
        // The page of one of them (4.8.0): Cloudflare, DigitalOcean, AWS…
        Route::get('/infrastructure/{connector}', Infrastructure::class)->name('cipi-gui.infrastructure')
            ->where('connector', '[a-z0-9-]+');
    });
    Route::post('/servers/switch', ServerSwitchController::class)->name('cipi-gui.servers.switch');
    Route::get('/server/{serverId?}', ServerManage::class)->name('cipi-gui.server-manage')
        ->whereNumber('serverId');
    Route::get('/apps', Apps::class)->name('cipi-gui.apps');
    Route::get('/apps/{name}', AppDetail::class)->name('cipi-gui.apps.show');
    Route::get('/databases', Databases::class)->name('cipi-gui.databases');
    // A dump from the browser to a server, in chunks (Restore dialog; API 1.39+ / Cipi ≥ 5.9.0).
    Route::post('/databases/uploads', [DbUploadController::class, 'start'])->name('cipi-gui.db-uploads.start');
    Route::post('/databases/uploads/{id}/chunks', [DbUploadController::class, 'chunk'])->name('cipi-gui.db-uploads.chunk')->whereUuid('id');
    Route::delete('/databases/uploads/{id}', [DbUploadController::class, 'cancel'])->name('cipi-gui.db-uploads.cancel')->whereUuid('id');
    Route::get('/settings', Settings::class)->name('cipi-gui.settings');
});
