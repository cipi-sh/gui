<?php

/**
 * Demo: what Cipi 6 added, as its API answers — Shield and the WAF first.
 * Invented data in the shapes `cipi … --json` prints. The staging profile
 * knows none of it (an older server).
 *
 * A change is a job (type "six:<operation>"): its effect is applied when the
 * job ends, by demoSixJob().
 */
function demoSixShieldSeed(string $app): array
{
    $base = ['rate' => [], 'ip' => [], 'block' => [], 'bots' => ['lists' => [], 'custom' => []],
        'waf' => ['mode' => 'off', 'paranoia' => 1, 'threshold' => 5, 'preset' => '', 'body_limit' => 131072, 'upload_limit' => 33554432, 'oversize' => 'pass', 'exclusions' => [], 'skip' => []]];

    return match ($app) {
        'shop' => [
            'rate' => [['path' => '/login', 'rate' => '10r/m', 'method' => 'POST', 'burst' => 5], ['path' => '/register', 'rate' => '10r/m', 'method' => 'POST', 'burst' => 5], ['path' => '/api/*', 'rate' => '20r/s', 'method' => 'ANY', 'burst' => 40]],
            'ip' => [['type' => 'allow', 'path' => '/admin/*', 'ips' => ['203.0.113.0/24', '198.51.100.7'], 'except' => ['/admin/health']], ['type' => 'deny', 'path' => '/*', 'ips' => ['185.220.101.0/24']]],
            'block' => ['/.env', '/.git/*', '/vendor/*'],
            'bots' => ['lists' => ['scanners', 'ai'], 'custom' => ['SemrushBot']],
            'waf' => ['mode' => 'block', 'paranoia' => 2, 'exclusions' => [['rule' => 942100, 'path' => '/admin/pages/*', 'param' => 'content']], 'skip' => ['/webhooks/stripe']] + $base['waf'],
        ],
        'blog' => ['bots' => ['lists' => ['scanners'], 'custom' => []], 'waf' => ['mode' => 'detect', 'preset' => 'wordpress'] + $base['waf']] + $base,
        default => $base,
    };
}

/** The events of an app's WAF, newest first: the same ones at every read of the hour. */
function demoSixWafEvents(string $app, array $settings): array
{
    if (($settings['waf']['mode'] ?? 'off') === 'off') {
        return [];
    }
    $blocks = $settings['waf']['mode'] === 'block';
    $kinds = [
        ['942100', 'SQL Injection Attack Detected via libinjection', 'GET', "/products?id=1%27%20OR%20%271%27=%271", 'Matched Data: 1\' OR \'1\'=\'1 found within ARGS:id'],
        ['941100', 'XSS Attack Detected via libinjection', 'POST', '/contact', 'Matched Data: <script>alert(1)</script> found within ARGS:message'],
        ['930120', 'OS File Access Attempt', 'GET', '/download?file=../../../../etc/passwd', 'Matched Data: etc/passwd found within ARGS:file'],
        ['913100', 'Found User-Agent associated with security scanner', 'GET', '/wp-login.php', 'Matched Data: nikto found within REQUEST_HEADERS:User-Agent'],
        ['932100', 'Remote Command Execution: Unix Command Injection', 'POST', '/api/import', 'Matched Data: ;cat /etc/passwd found within ARGS:source'],
        ['920350', 'Host header is a numeric IP address', 'GET', '/', 'Matched Data: 203.0.113.24 found within REQUEST_HEADERS:Host'],
    ];
    $ips = ['185.220.101.47', '45.155.205.233', '193.32.162.38', '218.92.0.112', '2a0b:f4c2::17', '103.251.167.20'];
    $out = [];
    $now = intdiv(time(), 600) * 600;
    for ($i = 0; $i < 180; $i++) {
        $k = $kinds[($i * 7 + crc32($app)) % count($kinds)];
        $flag = $i % 9 === 4;
        $score = $flag ? 3 : 5 + ($i % 4) * 5;
        $out[] = [
            'time' => gmdate('Y-m-d\TH:i:s\Z', $now - $i * 1300 - ($i % 5) * 71),
            'action' => $flag ? 'flagged' : ($blocks ? 'blocked' : 'would-block'),
            'ip' => $ips[($i * 5 + 1) % count($ips)],
            'method' => $k[2], 'uri' => $k[3], 'status' => $flag || ! $blocks ? 200 : 403, 'score' => $score,
            'rules' => array_merge([['id' => (int) $k[0], 'msg' => $k[1], 'data' => $k[4]]], $flag ? [] : [['id' => 949110, 'msg' => "Inbound Anomaly Score Exceeded (Total Score: {$score})", 'data' => '']]),
        ];
    }

    return $out;
}

function demoSixShieldStatus(array $s, string $app, string $profile): array
{
    $settings = $s['six']['shield'][$app] ?? demoSixShieldSeed($app);
    $engine = $s['six']['waf'] ?? demoSixWafSeed($profile);
    $since = time() - 86400;
    $counts = ['blocked' => 0, 'would_block' => 0, 'flagged' => 0];
    foreach ($engine['installed'] ? demoSixWafEvents($app, $settings) : [] as $e) {
        if (strtotime($e['time']) >= $since) {
            $counts[str_replace('-', '_', $e['action'])]++;
        }
    }
    $rules = count($settings['rate']) + count($settings['ip']) + count($settings['block']) + count($settings['bots']['lists']) + count($settings['bots']['custom']);

    return [
        'app' => $app, 'domain' => $s['apps'][$app]['info']['domain'] ?? '',
        'active' => $rules > 0 || ($settings['waf']['mode'] !== 'off' && $engine['installed']),
        'rate' => $settings['rate'], 'ip' => $settings['ip'], 'block' => $settings['block'], 'bots' => $settings['bots'],
        'waf' => $settings['waf'] + ['installed' => $engine['installed'], 'running' => $engine['installed'] && $engine['running'], 'failure' => $engine['failure'], 'last_24h' => $counts, 'always_skipped' => ['/.well-known/acme-challenge/', '/cipi/']],
        'bot_lists' => ['ai', 'seo', 'scanners', 'empty'],
        'limits' => ['rate' => 40, 'ip' => 40, 'block' => 100, 'bots' => 50, 'skip' => 40, 'exclusions' => 100],
    ];
}

function demoSixWafSeed(string $profile): array
{
    return ['installed' => $profile === 'fra1', 'running' => true, 'failure' => 'open', 'started' => time() - 86400 * 9];
}

function demoSixWafStatus(array $s, string $profile): array
{
    $engine = $s['six']['waf'] ?? demoSixWafSeed($profile);
    $on = [];
    $live = [];
    foreach (array_keys($s['apps']) as $app) {
        $mode = ($s['six']['shield'][$app] ?? demoSixShieldSeed($app))['waf']['mode'];
        if ($mode !== 'off') {
            $on[] = $app;
            $live[$app] = ['mode' => $mode, 'requests' => 18000 + crc32($app) % 90000, 'blocked' => $mode === 'block' ? 40 + crc32($app) % 300 : 0, 'avg_ms' => round(0.6 + (crc32($app) % 14) / 10, 1)];
        }
    }
    $up = $engine['installed'] && $engine['running'];

    return [
        'installed' => $engine['installed'], 'running' => $up, 'failure' => $engine['failure'], 'socket' => '/run/cipi-waf/waf.sock',
        'version' => $up ? '1.0.0' : null, 'coraza' => $up ? '3.3.3' : null, 'crs' => $up ? '4.14.0' : null, 'started' => $up ? gmdate('c', $engine['started']) : null,
        'upgrade' => $engine['installed'] && ! empty($engine['upgrade']), 'apps_on' => $on, 'apps' => $up ? $live : [],
    ];
}

/** @return array{0: int, 1: array}|null */
function demoSixRoute(string $method, string $route, array $body, array $query, array &$s, array &$state, string $profile): ?array
{
    $m = [];
    $is = function (string $verb, string $pattern) use ($method, $route, &$m): bool {
        return $method === $verb && preg_match('#^'.$pattern.'$#', $route, $m) === 1;
    };
    $six = '(shield|waf|secscan|balancers|optimizer|traffic|analytics|swap|wordpress|docker|mailer|storage|encryption|logs/forward)';
    if (preg_match('#^/'.$six.'(/|$)#', $route) !== 1 && preg_match('#^/apps/[a-z0-9]+/(shield|waf|secscan|optimizer|traffic|analytics|wordpress)(/|$)#', $route) !== 1
        && preg_match('#^/(dbs/pitr|dbs/slowlog|dbs/[a-z0-9_]+/pitr|ssh/port|firewall/real-ip/)#', $route) !== 1 && preg_match('#^/apps/[a-z0-9]+/cache/(params|warm)$#', $route) !== 1) {
        return null;
    }
    if ($profile === 'staging') {
        return [404, ['error' => 'Not found']];
    }
    $s['six']['profile'] = $profile;
    // By reference: the job is written to the state this request saves (an arrow function would queue it in a copy).
    $job = function (string $op, array $params = []) use (&$state, $profile): array {
        return [202, dispatchJob($state, $profile, 'six:'.$op, $params)];
    };
    $app = null;
    if (preg_match('#^/apps/([a-z0-9]+)/#', $route, $a) === 1) {
        $app = $a[1];
        if (! isset($s['apps'][$app])) {
            return [404, ['error' => "App '{$app}' not found"]];
        }
    }

    // ── Shield and the WAF ──
    if ($is('GET', '/shield')) {
        $rows = [];
        foreach (array_keys($s['apps']) as $name) {
            $st = demoSixShieldStatus($s, $name, $profile);
            $rows[] = ['app' => $name, 'domain' => $st['domain'], 'active' => $st['active'], 'rate' => count($st['rate']), 'ip' => count($st['ip']), 'block' => count($st['block']),
                'bots' => count($st['bots']['lists']) + count($st['bots']['custom']), 'waf' => $st['waf']['mode'], 'last_24h' => $st['waf']['last_24h']];
        }
        $w = demoSixWafStatus($s, $profile);

        return [200, ['data' => ['waf' => ['installed' => $w['installed'], 'running' => $w['running'], 'failure' => $w['failure']], 'apps' => $rows]]];
    }
    if ($is('GET', '/apps/[a-z0-9]+/shield')) {
        return [200, ['data' => demoSixShieldStatus($s, $app, $profile)]];
    }
    if ($is('PUT', '/apps/[a-z0-9]+/shield')) {
        $rules = is_array($body['rules'] ?? null) ? $body['rules'] : json_decode((string) ($body['rules'] ?? ''), true);
        if (! is_array($rules)) {
            return [422, ['error' => 'rules must be a JSON object: {rate, ip, block, bots, waf}']];
        }
        foreach ((array) ($rules['rate'] ?? []) as $r) {
            if (preg_match('#^[1-9][0-9]{0,4}r/[sm]$#', (string) ($r['rate'] ?? '')) !== 1) {
                return [422, ['error' => 'The rate is requests per second or per minute from one address: 10r/m, 5r/s']];
            }
        }

        return $job('shield.apply', ['app' => $app, 'rules' => $rules]);
    }
    if ($is('POST', '/apps/[a-z0-9]+/shield/harden')) {
        return $job('shield.harden', ['app' => $app]);
    }
    if ($is('DELETE', '/apps/[a-z0-9]+/shield')) {
        return $job('shield.off', ['app' => $app]);
    }
    if ($is('GET', '/apps/[a-z0-9]+/waf/events')) {
        $events = demoSixWafEvents($app, $s['six']['shield'][$app] ?? demoSixShieldSeed($app));
        $action = (string) ($query['action'] ?? '');
        $path = rtrim((string) ($query['path'] ?? ''), '*');
        $events = array_values(array_filter($events, fn ($e) => ($action === '' || $e['action'] === $action) && ($path === '' || str_starts_with($e['uri'], $path))));

        return [200, ['data' => ['app' => $app, 'events' => array_slice($events, 0, max(1, min(1000, (int) ($query['limit'] ?? 30))))]]];
    }
    if ($is('GET', '/apps/[a-z0-9]+/waf/top')) {
        $range = (string) ($query['range'] ?? '24h');
        $secs = ['1h' => 3600, '6h' => 21600, '24h' => 86400, '7d' => 604800, '30d' => 2592000][$range] ?? 86400;
        $events = array_filter(demoSixWafEvents($app, $s['six']['shield'][$app] ?? demoSixShieldSeed($app)), fn ($e) => strtotime($e['time']) >= time() - $secs);
        $count = function (array $keys) {
            $c = array_count_values($keys);
            arsort($c);

            return array_slice($c, 0, 10, true);
        };
        $rules = [];
        $hours = [];
        foreach ($events as $e) {
            foreach ($e['rules'] as $rule) {
                $rules[$rule['id']] ??= ['id' => $rule['id'], 'msg' => $rule['msg'], 'count' => 0];
                $rules[$rule['id']]['count']++;
            }
            $h = substr($e['time'], 0, 13).':00:00Z';
            $hours[$h] ??= ['hour' => $h, 'blocked' => 0, 'other' => 0];
            $hours[$h][$e['action'] === 'blocked' ? 'blocked' : 'other']++;
        }
        usort($rules, fn ($a, $b) => $b['count'] <=> $a['count']);
        ksort($hours);
        $by = fn (string $action) => count(array_filter($events, fn ($e) => $e['action'] === $action));
        $ips = [];
        foreach ($count(array_column($events, 'ip')) as $ip => $n) {
            $ips[] = ['ip' => (string) $ip, 'count' => $n];
        }
        $paths = [];
        foreach ($count(array_map(fn ($e) => explode('?', $e['uri'])[0], $events)) as $path => $n) {
            $paths[] = ['path' => (string) $path, 'count' => $n];
        }

        return [200, ['data' => ['app' => $app, 'range' => $range, 'total' => count($events), 'blocked' => $by('blocked'), 'would_block' => $by('would-block'), 'flagged' => $by('flagged'),
            'rules' => array_slice($rules, 0, 10), 'ips' => $ips, 'paths' => $paths, 'hours' => array_values($hours)]]];
    }
    if ($is('POST', '/apps/[a-z0-9]+/waf/test')) {
        $settings = $s['six']['shield'][$app] ?? demoSixShieldSeed($app);
        if ($settings['waf']['mode'] === 'off') {
            return [422, ['error' => "The WAF is off for '{$app}': cipi shield {$app} waf detect"]];
        }
        $target = (string) ($body['path'] ?? '').' '.(string) ($body['data'] ?? '').' '.(string) ($body['agent'] ?? '');
        $rules = [];
        if (preg_match("/('|%27)\s*(or|and)\s|union\s+select/i", $target)) {
            $rules[] = ['id' => 942100, 'msg' => 'SQL Injection Attack Detected via libinjection', 'data' => 'Matched Data: found within ARGS'];
        }
        if (preg_match('/<script|onerror\s*=|javascript:/i', $target)) {
            $rules[] = ['id' => 941100, 'msg' => 'XSS Attack Detected via libinjection', 'data' => 'Matched Data: <script found within ARGS'];
        }
        if (preg_match('#\.\./|/etc/passwd#', $target)) {
            $rules[] = ['id' => 930120, 'msg' => 'OS File Access Attempt', 'data' => 'Matched Data: etc/passwd found within ARGS'];
        }
        if (preg_match('/nikto|sqlmap|nmap/i', $target)) {
            $rules[] = ['id' => 913100, 'msg' => 'Found User-Agent associated with security scanner', 'data' => 'Matched Data: found within REQUEST_HEADERS:User-Agent'];
        }
        $score = count($rules) * 5;
        $would = $score >= $settings['waf']['threshold'];

        return [200, ['data' => ['mode' => $settings['waf']['mode'], 'score' => $score, 'threshold' => $settings['waf']['threshold'], 'would_block' => $would, 'blocked' => $would && $settings['waf']['mode'] === 'block',
            'rules' => $rules, 'oversized' => false, 'ms' => round(0.8 + count($rules) * 0.4, 1)]]];
    }
    if ($is('GET', '/waf')) {
        return [200, ['data' => demoSixWafStatus($s, $profile)]];
    }
    if ($is('POST', '/waf/(install|upgrade|restart)')) {
        return $job('waf.'.$m[1]);
    }
    if ($is('PUT', '/waf/failure')) {
        if (! in_array($body['mode'] ?? null, ['open', 'closed'], true)) {
            return [422, ['error' => 'mode is open or closed']];
        }

        return $job('waf.failure', ['mode' => $body['mode']]);
    }

    return [404, ['error' => "No demo route for {$method} /api{$route}"]];
}

/** A finished job of Cipi 6: its effect on the server, and what the command printed. @return array{0: bool, 1: string, 2: mixed} */
function demoSixJob(array &$s, string $op, array $p): array
{
    $profile = (string) ($s['six']['profile'] ?? 'fra1');
    $app = (string) ($p['app'] ?? '');
    switch ($op) {
        case 'shield.apply':
            $now = $s['six']['shield'][$app] ?? demoSixShieldSeed($app);
            foreach (['rate', 'ip', 'block', 'bots'] as $part) {
                if (array_key_exists($part, $p['rules'])) {
                    $now[$part] = $p['rules'][$part];
                }
            }
            if (is_array($p['rules']['waf'] ?? null)) {
                $now['waf'] = array_intersect_key($p['rules']['waf'], $now['waf']) + $now['waf'];
            }
            $s['six']['shield'][$app] = $now;

            return [true, "→ Shield of '{$app}'\n  ✓ nginx -t\n  ✓ nginx reloaded\n✓ Applied", ['app' => $app]];
        case 'shield.harden':
            $now = $s['six']['shield'][$app] ?? demoSixShieldSeed($app);
            $did = [];
            foreach ([['/login', '10r/m', 'POST'], ['/register', '10r/m', 'POST'], ['/forgot-password', '5r/m', 'POST']] as [$path, $rate, $method]) {
                if (! in_array($path, array_column($now['rate'], 'path'), true)) {
                    $now['rate'][] = ['path' => $path, 'rate' => $rate, 'method' => $method, 'burst' => 5];
                    $did[] = "rate limit: {$rate} on {$method} {$path}";
                }
            }
            if (! in_array('scanners', $now['bots']['lists'], true)) {
                $now['bots']['lists'][] = 'scanners';
                $did[] = 'user agents of scanners refused';
            }
            if (($s['six']['waf'] ?? demoSixWafSeed($profile))['installed'] && $now['waf']['mode'] === 'off') {
                $now['waf']['mode'] = 'detect';
                $did[] = 'WAF: detecting only';
            }
            $s['six']['shield'][$app] = $now;

            return [true, $did === [] ? "'{$app}' already has this start" : "→ Shield of '{$app}'\n  ✓ ".implode("\n  ✓ ", $did)."\n✓ Applied", ['app' => $app, 'did' => $did]];
        case 'shield.off':
            $s['six']['shield'][$app] = ['rate' => [], 'ip' => [], 'block' => [], 'bots' => ['lists' => [], 'custom' => []], 'waf' => ['mode' => 'off'] + (($s['six']['shield'][$app] ?? demoSixShieldSeed($app))['waf'])];

            return [true, "✓ Shield of '{$app}' is off — its WAF exclusions are kept", ['app' => $app]];
        case 'waf.install':
            $s['six']['waf'] = ['installed' => true, 'running' => true, 'failure' => 'open', 'started' => time()];

            return [true, "→ Building cipi-waf (Coraza 3.3.3, Core Rule Set 4.14.0)\n  ✓ built\n→ cipi-waf.service\n  ✓ active (running)\n✓ The WAF engine is installed — turn it on app by app: cipi shield <app> waf detect", ['installed' => true]];
        case 'waf.upgrade':
        case 'waf.restart':
            $s['six']['waf'] = ['started' => time(), 'upgrade' => false, 'running' => true] + ($s['six']['waf'] ?? demoSixWafSeed($profile));

            return [true, $op === 'waf.upgrade' ? "→ Building cipi-waf from the new source\n  ✓ built\n  ✓ restarted\n✓ Up to date" : "✓ cipi-waf restarted", null];
        case 'waf.failure':
            $s['six']['waf'] = ['failure' => $p['mode']] + ($s['six']['waf'] ?? demoSixWafSeed($profile));

            return [true, $p['mode'] === 'closed' ? "✓ If the engine stops, nginx refuses the requests it would have checked (503)" : "✓ If the engine stops, requests pass unchecked", ['failure' => $p['mode']]];
    }

    return [true, '✓ Done', null];
}
