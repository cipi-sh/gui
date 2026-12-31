<?php

/**
 * Register the demo servers in the dev host (dev/host) and reset the admin user.
 *
 *   php dev/demo/seed.php [url-pattern] [--providers]
 *
 * --shots gives the admin what the screenshots of cipi.sh show (dev/screenshots.py):
 * two passkeys and two-factor sign-in, with the demo's authenticator secret.
 *
 * --providers also adds an account of each integration the demo answers for
 * (dev/demo/providers.php): Cloudflare, DigitalOcean, AWS, Webdock, Sentry, Oh Dear,
 * Aikido and Mailgun, with credentials that reach nothing.
 *
 * The URL pattern contains {profile}; it defaults to the bundled PHP server
 * (http://127.0.0.1:8787/{profile}). With Laravel Herd you can link the demo API
 * and use https://{profile}.cipi-demo.test instead — see dev/README.md.
 */

use CipiGui\Models\CipiServer;
use Illuminate\Contracts\Console\Kernel;

$host = dirname(__DIR__).'/host';

if (! is_file($host.'/vendor/autoload.php')) {
    fwrite(STDERR, "dev/host is missing — run ./dev/setup.sh first.\n");
    exit(1);
}

require $host.'/vendor/autoload.php';
$app = require $host.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$args = array_values(array_filter(array_slice($argv, 1), fn ($a) => ! str_starts_with($a, '--')));
$pattern = $args[0] ?? getenv('CIPI_DEMO_URL') ?: 'http://127.0.0.1:8787/{profile}';

$servers = [
    ['name' => 'production', 'profile' => 'fra1', 'ip' => '203.0.113.24'],
    ['name' => 'clients', 'profile' => 'nyc1', 'ip' => '198.51.100.42'],
    ['name' => 'staging', 'profile' => 'staging', 'ip' => '203.0.113.77'],
];

CipiServer::query()->delete();

foreach ($servers as $i => $server) {
    // Fixed ids keep demo links (/server/1, ?server=1) stable across re-seeds.
    CipiServer::forceCreate([
        'id' => $i + 1,
        'name' => $server['name'],
        'url' => str_replace('{profile}', $server['profile'], $pattern),
        'ip' => $server['ip'],
        'token' => 'demo|'.hash('sha256', 'cipi-demo-'.$server['profile']),
        'is_active' => true,
    ]);
    echo "  ✓ {$server['name']} → ".str_replace('{profile}', $server['profile'], $pattern)."\n";
}

$user = \App\Models\User::updateOrCreate(
    ['email' => 'admin@cipi.local'],
    ['name' => 'Alice Admin', 'password' => 'admin'],
);
$user->forceFill(['two_factor_secret' => null, 'two_factor_enabled' => false, 'two_factor_confirmed_at' => null])->save();
// …and no passkeys: the admin signs in with the password alone (--shots gives it two, and a second factor).
\CipiGui\Models\CipiPasskey::query()->where('user_id', $user->id)->delete();
if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'role')) {
    $user->forceFill(['role' => 'admin'])->save();
}

echo "  ✓ admin@cipi.local / admin\n";



if (in_array('--providers', $argv, true)) {
    // What dev/demo/providers.php answers for. The status is the line a check of the account writes.
    $accounts = [
        ['cloudflare', 'Example Agency', ['token' => 'demo-cloudflare-token'], 'ok · Example Agency · 3 zones'],
        ['digitalocean', 'Example Agency', ['token' => 'dop_v1_demo'], 'ok · ops@example.com · Example Agency'],
        ['aws', 'Frankfurt', ['access_key_id' => 'AKIADEMOEXAMPLE00000', 'secret_access_key' => 'demo', 'region' => 'eu-central-1'], 'ok · 123456789012 · cipi-panel'],
        ['webdock', 'Example ApS', ['token' => 'demo-webdock-token'], 'ok · Example ApS · ops@example.com · balance 48.20 EUR'],
        ['sentry', 'Example Agency', ['url' => 'https://sentry.io', 'organization' => 'example', 'token' => 'sntryu_demo'], 'ok · Example Agency · 3 projects'],
        ['ohdear', 'Example Agency', ['token' => 'demo-ohdear-token'], 'ok · Ops · Example Agency'],
        ['aikido', 'Example Agency', ['region' => 'eu', 'client_id' => 'demo', 'client_secret' => 'demo'], 'ok · Example Agency · 5 open'],
        ['mailgun', 'EU', ['region' => 'eu', 'api_key' => 'demo-mailgun-key'], 'ok · 2 domains · api.eu.mailgun.net'],
        ['brevo', 'Example Agency', ['api_key' => 'demo-brevo-key'], 'ok · Example Agency · free'],
        ['hub', 'Example Agency', ['url' => 'https://hub.example.com', 'token' => 'demo-hub-token'], 'ok · Alice Admin · 4 repositories'],
        ['mario', 'Example Agency', ['url' => 'https://db.example.com', 'token' => 'demo-mario-token'], 'ok · 3 databases'],
        ['indiestats', 'Example Agency', ['url' => 'https://stats.example.com', 'token' => 'demo-indiestats-token'], 'ok · Alice Admin · 2 sites'],
        ['newsletter', 'Example Agency', ['url' => 'https://newsletter.example.com', 'token' => 'demo-newsletter-token'], 'ok · Alice Admin · 2 campaigns'],
    ];
    foreach ($accounts as [$connector, $name, $credentials, $status]) {
        \CipiGui\Models\CipiConnectorAccount::query()->where('connector', $connector)->delete();
        \CipiGui\Models\CipiConnectorAccount::create(['connector' => $connector, 'name' => $name, 'credentials' => $credentials, 'status' => $status, 'checked_at' => now()]);
        echo "  ✓ {$connector}: {$name}\n";
    }
} else {
    // Without it, none of the accounts it adds: a demo seeded for the screenshots, then plainly, is plain again.
    $removed = \CipiGui\Models\CipiConnectorAccount::query()->whereIn('connector', ['cloudflare', 'digitalocean', 'aws', 'webdock', 'sentry', 'ohdear', 'aikido', 'mailgun', 'brevo', 'hub', 'mario', 'indiestats', 'newsletter'])
        ->whereIn('name', ['Example Agency', 'Frankfurt', 'EU', 'Example ApS'])->delete();
    if ($removed > 0) {
        echo "  ✓ the integrations' demo accounts removed ({$removed})\n";
    }
}

if (in_array('--shots', $argv, true)) {
    // What the screenshots of cipi.sh show of the admin (dev/screenshots.py): two passkeys, and a second factor —
    // a code from the demo's own authenticator secret, which the script computes to sign in.
    // Two passkeys of the admin, as the Settings page shows them: they sign in nowhere (no real key behind them).
    \CipiGui\Models\CipiPasskey::query()->where('user_id', $user->id)->delete();
    foreach ([['MacBook Pro', 86400 * 24, 180], ['iPhone', 86400 * 24 - 120, 7200]] as $i => [$name, $added, $used]) {
        $id = rtrim(strtr(base64_encode('demo-passkey-'.$i), '+/', '-_'), '=');
        \CipiGui\Models\CipiPasskey::query()->forceCreate([
            'user_id' => $user->id, 'name' => $name, 'credential_id' => $id, 'credential_hash' => hash('sha256', $id), 'public_key' => base64_encode('demo'),
            'alg' => -7, 'sign_count' => 0, 'aaguid' => null, 'transports' => ['internal', 'hybrid'], 'backed_up' => true,
            'created_at' => now()->subSeconds($added), 'updated_at' => now(), 'last_used_at' => now()->subSeconds($used),
        ]);
    }
    echo "  ✓ two passkeys (MacBook Pro, iPhone)\n";
    $user->forceFill(['two_factor_secret' => \Illuminate\Support\Facades\Crypt::encryptString('JBSWY3DPEHPK3PXP'), 'two_factor_enabled' => true, 'two_factor_confirmed_at' => now()])->save();
    echo "  ✓ two-factor on (authenticator secret JBSWY3DPEHPK3PXP)\n";

    // A team: an admin, a user who manages the clients' server, one with a few abilities on one app.
    $servers = \CipiGui\Models\CipiServer::query()->pluck('id', 'name');
    $team = [
        ['giulia@example.com', 'Giulia Bianchi', 'admin', true, [], []],
        ['marco@example.com', 'Marco Rossi', 'user', true, ['clients' => 'manage'], []],
        ['sara@example.com', 'Sara Conti', 'user', false, ['production' => 'view'], [['production', 'shop', ['view', 'deploy', 'logs']]]],
    ];
    foreach ($team as [$email, $name, $role, $twoFactor, $serverGrants, $appGrants]) {
        $member = \App\Models\User::updateOrCreate(['email' => $email], ['name' => $name, 'password' => \Illuminate\Support\Str::random(32)]);
        $member->forceFill(['role' => $role, 'two_factor_secret' => $twoFactor ? \Illuminate\Support\Facades\Crypt::encryptString('JBSWY3DPEHPK3PXP') : null, 'two_factor_enabled' => $twoFactor, 'two_factor_confirmed_at' => $twoFactor ? now() : null])->save();
        \CipiGui\Models\CipiServerGrant::query()->where('user_id', $member->id)->delete();
        \CipiGui\Models\CipiAppGrant::query()->where('user_id', $member->id)->delete();
        foreach ($serverGrants as $server => $level) {
            \CipiGui\Models\CipiServerGrant::create(['user_id' => $member->id, 'server_id' => $servers[$server], 'level' => $level]);
        }
        foreach ($appGrants as [$server, $app, $abilities]) {
            \CipiGui\Models\CipiAppGrant::create(['user_id' => $member->id, 'server_id' => $servers[$server], 'app' => $app, 'abilities' => $abilities]);
        }
    }
    echo "  ✓ team: Giulia (admin), Marco (manages clients), Sara (shop on production)\n";
    // A link sent and not used yet: the Pending invites card.
    \CipiGui\Models\CipiInvite::query()->whereNull('accepted_at')->delete();
    \CipiGui\Models\CipiInvite::create(['token' => \Illuminate\Support\Str::random(48), 'label' => 'Luca — Acme agency', 'role' => 'user',
        'server_grants' => [], 'app_grants' => [$servers['clients'] => ['bakery' => ['view', 'deploy', 'logs']]], 'created_by' => $user->id, 'expires_at' => now()->addDays(6)]);
    echo "  ✓ a pending invite (Luca — Acme agency)\n";
}
