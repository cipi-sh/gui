<?php

/**
 * The marketplace of Cipi 6.3.0 (API 1.67+): the catalogue is the output of
 * `cipi marketplace list --json`; an installation makes an app like
 * `cipi app create`, with the address and the login of its administrator.
 *
 * @return array{0: int, 1: array}|null
 */
function demoMarketRoute(string $method, string $route, array $body, array $s, array &$state, string $profile): ?array
{
    if (preg_match('#^/marketplace(?:/([a-z0-9]+)(/install)?)?$#', $route, $m) !== 1 && preg_match('#^/apps/([a-z0-9]+)/marketplace/(password|update)$#', $route, $of) !== 1) {
        return null;
    }
    if ($profile === 'staging') {
        return [503, ['error' => 'The marketplace needs Cipi 6.3.0']];   // an older Cipi
    }
    $apps = json_decode((string) file_get_contents(__DIR__.'/marketplace.json'), true)['apps'];
    if (isset($of[2])) {
        $id = $s['apps'][$of[1]]['info']['marketplace']['id'] ?? null;
        $entry = current(array_filter($apps, fn ($a) => $a['id'] === $id));

        return $entry === false ? [422, ['error' => "'{$of[1]}' was not installed from the marketplace"]]
            : [202, dispatchJob($state, $profile, 'marketplace-'.$of[2], ['app' => $of[1], 'entry' => $entry])];
    }
    if (! isset($m[1])) {
        return [200, ['data' => ['apps' => $apps]]];
    }
    $entry = current(array_filter($apps, fn ($a) => $a['id'] === $m[1]));
    if ($entry === false) {
        return [422, ['error' => "Not in the marketplace: '{$m[1]}'"]];
    }
    if (! isset($m[2])) {
        return [200, ['data' => ['apps' => [$entry]]]];
    }

    $made = createApp($s, $state, $profile, ['custom' => true, 'php' => $s['php']['default'], 'repository' => $entry['kind'] === 'app' ? $entry['source'] : ''] + $body + ['user' => $entry['default_user']]);
    $job = &$state['jobs'][$made[1]['job_id']];
    $login = match ($entry['login']) {
        'email' => $body['admin_email'] ?? 'admin@'.strtolower($body['domain']),
        'user' => $body['admin_user'] ?? 'admin',
        default => null,
    };
    $job['type'] = 'marketplace-install';
    $job['params']['entry'] = $entry;
    $job['params']['record']['info']['marketplace'] = ['id' => $entry['id'], 'login' => $login];

    return $made;
}

/** @return array{0: bool, 1: string, 2: array} */
function demoMarketJob(string $type, array $p, array &$s): array
{
    $app = $p['app'];
    $entry = $p['entry'];
    if (isset($p['record'])) {
        $s['apps'][$app] = $p['record'];
    }
    $info = $s['apps'][$app]['info'];
    if ($type === 'marketplace-update') {
        return [true, "✓ {$entry['name']} is the current version", []];
    }
    $secret = randomSecret(20);
    $login = array_filter([
        'address' => (! empty($info['force_https']) ? 'https://' : 'http://').$info['domain'].(isset($info['marketplace']['login']) ? '/login' : ''),
        'username' => $info['marketplace']['login'],
        'password' => in_array($entry['login'], ['email', 'user', 'password'], true) ? $secret : null,
        'api_key' => $entry['login'] === 'key' ? $secret : null,
    ]);
    $lines = array_filter(["  Address:    {$login['address']}", isset($login['username']) ? "  Username:   {$login['username']}" : null,
        isset($login['password']) ? "  Password:   {$secret}" : null, isset($login['api_key']) ? "  API key:    {$secret}" : null]);
    if ($type === 'marketplace-password') {
        return [true, "✓ Password changed\n\n".implode("\n", $lines), $login];
    }

    return [true, implode("\n", ["→ Creating '{$app}' (custom)...", "  ✓ {$app} (/home/{$app})", "→ {$entry['name']}...", '', "  {$entry['name']} IS INSTALLED: {$app}", ...$lines]),
        ['app' => $app, 'domain' => $info['domain'], 'php' => $info['php'], 'home' => "/home/{$app}", 'ssh' => ['user' => $app, 'password' => randomSecret(16)],
            'marketplace' => ['name' => $entry['name']] + $login]];
}
