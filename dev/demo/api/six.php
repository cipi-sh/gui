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

// ── The Security Scanner ─────────────────────────────────────────

function demoSixScanSeed(string $app): array
{
    $on = in_array($app, ['shop', 'blog', 'shopapi'], true);

    return ['enabled' => $on, 'since' => $on ? gmdate('c', time() - 86400 * 40) : null, 'profile' => $app === 'shop' ? 'deep' : 'standard', 'schedule' => 'weekly',
        'at' => '03:30', 'day' => 'mon', 'notify' => 'issues', 'min_severity' => 'low', 'errors' => 'on', 'marks' => []];
}

/** The register of an app: the same issues at every read, with what the person marked. */
function demoSixScanIssues(string $app, array $scan): array
{
    if (! $scan['enabled']) {
        return [];
    }
    $prefix = strtoupper(substr($app, 0, 4));
    $day = fn (int $d) => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * $d);
    $rows = [
        ['high', 'dependencies', 'composer', 'laravel/framework 11.9.2 has a known vulnerability (CVE-2024-52301)', 'composer.lock: laravel/framework 11.9.2 — fixed in 11.31.0', 'composer update laravel/framework, then deploy', 'https://github.com/advisories/GHSA-gv7v-rgg6-548h', 31],
        ['high', 'exposure', 'builtin', 'A backup of the database answers on the web', 'GET /backup.sql → 200, 48 MB, application/sql', 'Delete the file from the release, and block the path: Shield → Blocked paths', 'https://owasp.org/Top10/A05_2021-Security_Misconfiguration/', 12],
        ['medium', 'headers', 'builtin', 'No Content-Security-Policy', 'GET / answers without the header', 'Add the header in the app, or with the Optimizer', 'https://developer.mozilla.org/docs/Web/HTTP/CSP', 31],
        ['medium', 'laravel', 'builtin', 'APP_DEBUG is true in production', '.env: APP_DEBUG=true', 'Set APP_DEBUG=false in the app’s Environment and deploy', 'https://laravel.com/docs/configuration#debug-mode', 9],
        ['low', 'tls', 'testssl', 'TLS 1.0 and 1.1 are offered', 'testssl: TLS 1 offered (deprecated), TLS 1.1 offered (deprecated)', 'The server’s nginx should offer 1.2 and 1.3 only', 'https://datatracker.ietf.org/doc/html/rfc8996', 31],
        ['low', 'protection', 'builtin', 'The login form has no rate limit', 'POST /login: 30 requests in 10 s, none refused', 'Shield → Rate limits: 10 a minute on POST /login', '', 20],
        ['low', 'headers', 'builtin', 'The cookie laravel_session has no SameSite attribute', 'Set-Cookie: laravel_session=…; path=/; httponly', 'SESSION_SAME_SITE=lax in the app’s Environment', 'https://developer.mozilla.org/docs/Web/HTTP/Cookies#samesitesamesite-value', 31],
        ['low', 'exposure', 'nuclei', 'The server’s software is in a header', 'X-Powered-By: PHP/8.5.1', 'expose_php = Off — App → PHP', '', 31],
        ['high', 'errors', 'logs', 'SQLSTATE[HY000] [2002] Connection refused', 'storage/logs/laravel.log · app/Jobs/SyncStock.php:42 · 318 times since yesterday', 'The database was not reachable: check Server → Databases', '', 2],
    ];
    $out = [];
    foreach ($rows as $i => [$sev, $cat, $source, $title, $evidence, $remedy, $ref, $age]) {
        $code = $prefix.'-'.($i + 1);
        $mark = $scan['marks'][$code] ?? null;
        $status = $mark['status'] ?? ($i === 6 ? 'ack' : ($i === 7 || $i === 1 ? 'fixed' : 'open'));
        $out[] = ['code' => $code, 'key' => md5($app.$title), 'status' => $status, 'first_seen' => $day($age), 'last_seen' => $day($status === 'fixed' ? 6 : 0), 'seen' => max(1, intdiv($age, 7)), 'reopened' => 0,
            'note' => (string) ($mark['note'] ?? ($i === 6 ? 'Known: the session cookie is first-party only.' : '')), 'check' => $cat.'.'.$i, 'category' => $cat, 'title' => $title, 'severity' => $sev,
            'evidence' => $evidence, 'remedy' => $remedy, 'ref' => $ref, 'source' => $source, 'last_report' => gmdate('Ymd', time() - 86400).'-033000'] + ($cat === 'errors' ? ['count' => 318] : []);
    }

    return $out;
}

function demoSixScanCounts(array $issues): array
{
    $c = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
    foreach ($issues as $it) {
        if (in_array($it['status'], ['open', 'ack'], true) && $it['category'] !== 'errors') {
            $c[$it['severity']]++;
        }
    }

    return $c;
}

function demoSixScanReports(string $app, array $scan): array
{
    if (! $scan['enabled']) {
        return [];
    }
    $out = [];
    foreach ([[1, 53, 'D', 'schedule'], [8, 28, 'F', 'schedule'], [12, 28, 'F', 'manual'], [15, 36, 'E', 'schedule'], [22, 61, 'D', 'schedule']] as [$d, $score, $grade, $trigger]) {
        $t = strtotime(gmdate('Y-m-d 03:30:00', time() - 86400 * $d));
        $out[] = ['id' => gmdate('Ymd-His', $t), 'started_at' => gmdate('c', $t), 'finished_at' => gmdate('c', $t + 214), 'duration_s' => 214.3, 'profile' => $scan['profile'], 'trigger' => $trigger,
            'score' => $score, 'grade' => $grade, 'summary' => ['critical' => 0, 'high' => $d === 1 ? 1 : 2, 'medium' => 2, 'low' => 3, 'failed' => $d === 1 ? 6 : 7, 'passed' => 41, 'skipped' => 3, 'new' => $d === 12 ? 2 : 0, 'reopened' => 0, 'fixed' => $d === 1 ? 1 : 0, 'open' => 7, 'requests' => 612]];
    }

    return $out;
}

function demoSixScanStatus(array $s, string $app): array
{
    $scan = $s['six']['scan'][$app] ?? demoSixScanSeed($app);
    $issues = demoSixScanIssues($app, $scan);
    $counts = demoSixScanCounts($issues);
    $reports = demoSixScanReports($app, $scan);
    $by = ['open' => 0, 'ack' => 0, 'fixed' => 0, 'false_positive' => 0];
    foreach ($issues as $it) {
        $by[$it['status']]++;
    }
    $info = $s['apps'][$app]['info'] ?? [];
    $score = max(0, 100 - 50 * $counts['critical'] - 25 * $counts['high'] - 8 * $counts['medium'] - 2 * $counts['low']);
    $grade = $score >= 90 ? 'A' : ($score >= 80 ? 'B' : ($score >= 65 ? 'C' : ($score >= 50 ? 'D' : ($score >= 30 ? 'E' : 'F'))));

    return ['app' => $app, 'kind' => ! empty($info['node']) ? 'node' : (($info['framework'] ?? '') === 'wordpress' ? 'wordpress' : (! empty($info['custom']) ? 'custom' : 'laravel')), 'domain' => $info['domain'] ?? '',
        'enabled' => $scan['enabled'], 'since' => $scan['since'], 'profile' => $scan['profile'], 'schedule' => $scan['schedule'], 'at' => $scan['at'], 'day' => $scan['day'], 'notify' => $scan['notify'],
        'min_severity' => $scan['min_severity'], 'errors' => $scan['errors'], 'next' => $scan['enabled'] && $scan['schedule'] !== 'off' ? gmdate('Y-m-d', strtotime('next monday')).' '.$scan['at'] : null,
        'cron' => $scan['enabled'] ? '30 3 * * 1' : null,
        'last' => $reports === [] ? null : ['id' => $reports[0]['id'], 'at' => $reports[0]['finished_at'], 'score' => $score, 'grade' => $grade, 'profile' => $scan['profile']],
        'counts' => $counts, 'open' => array_sum($counts), 'errors_open' => count(array_filter($issues, fn ($it) => $it['category'] === 'errors' && in_array($it['status'], ['open', 'ack'], true))), 'by_status' => $by];
}

function demoSixScanTools(array $s): array
{
    $installed = $s['six']['scanTools'] ?? ['nuclei' => true, 'testssl' => true, 'trivy' => true];
    $rows = [];
    foreach ([['nuclei', 'nuclei', null, 'standard', null], ['testssl', 'testssl.sh', 'testssl.sh', 'standard', null], ['trivy', 'trivy', null, 'standard', null], ['nikto', 'nikto', 'nikto', 'deep', null],
        ['semgrep', 'semgrep', null, 'deep', null], ['wpscan', 'wpscan', null, 'standard', 'wordpress'], ['zap', 'zap.sh', null, 'pentest', null]] as [$id, $cmd, $pkg, $least, $only]) {
        $rows[] = ['id' => $id, 'command' => $cmd, 'package' => $pkg, 'profile' => $least, 'only' => $only, 'installed' => ! empty($installed[$id]), 'path' => ! empty($installed[$id]) ? '/usr/local/bin/'.$cmd : null];
    }

    return ['engines' => $rows, 'nuclei_templates' => ! empty($installed['nuclei']), 'wpscan_token' => ! empty($s['six']['wpscanToken']), 'profiles' => ['quick', 'standard', 'deep', 'pentest']];
}

function demoSixScanReport(array $s, string $app, string $id): ?array
{
    $scan = $s['six']['scan'][$app] ?? demoSixScanSeed($app);
    $row = null;
    foreach (demoSixScanReports($app, $scan) as $r) {
        if ($r['id'] === $id || $id === 'latest') {
            $row = $r;
            break;
        }
    }
    if ($row === null) {
        return null;
    }
    $checks = [];
    foreach (demoSixScanIssues($app, $scan) as $it) {
        if ($it['category'] !== 'errors') {
            $checks[] = ['id' => $it['check'], 'key' => $it['key'], 'category' => $it['category'], 'title' => $it['title'], 'severity' => $it['severity'], 'status' => $it['status'] === 'fixed' ? 'pass' : 'fail',
                'evidence' => $it['evidence'], 'remedy' => $it['remedy'], 'ref' => $it['ref'], 'source' => $it['source'], 'issue' => $it['code'], 'issue_status' => $it['status'], 'new' => false];
        }
    }
    foreach ([['tls', 'The certificate is valid and matches the domain'], ['headers', 'Strict-Transport-Security is set'], ['exposure', '/.env does not answer'], ['exposure', '/.git/ does not answer'],
        ['laravel', 'APP_KEY is set'], ['files', 'No file of the release is writable by the web'], ['protection', 'HTTP redirects to HTTPS']] as $i => [$cat, $title]) {
        $checks[] = ['id' => $cat.'.ok'.$i, 'key' => md5($title), 'category' => $cat, 'title' => $title, 'severity' => 'low', 'status' => 'pass', 'evidence' => '', 'remedy' => '', 'ref' => '', 'source' => 'builtin', 'issue' => null, 'issue_status' => null, 'new' => false];
    }
    $checks[] = ['id' => 'wp.debug', 'key' => md5('wp'), 'category' => 'wordpress', 'title' => 'WordPress checks', 'severity' => 'low', 'status' => 'skip', 'evidence' => 'Not a WordPress app', 'remedy' => '', 'ref' => '', 'source' => 'builtin', 'issue' => null, 'issue_status' => null, 'new' => false];

    return ['schema' => 1, 'app' => $app, 'kind' => 'laravel', 'kind_label' => 'Laravel', 'domain' => $s['apps'][$app]['info']['domain'] ?? ''] + $row + [
        'engines' => [['id' => 'builtin', 'label' => "Cipi's own checks — Laravel", 'package' => null, 'ran' => true, 'findings' => 5, 'seconds' => 14.2, 'note' => '612 requests to 127.0.0.1'],
            ['id' => 'nuclei', 'label' => 'Nuclei', 'package' => null, 'ran' => true, 'findings' => 1, 'seconds' => 96.0, 'note' => '4,812 templates'],
            ['id' => 'testssl', 'label' => 'testssl.sh', 'package' => 'testssl.sh', 'ran' => true, 'findings' => 1, 'seconds' => 71.4, 'note' => ''],
            ['id' => 'trivy', 'label' => 'Trivy', 'package' => null, 'ran' => true, 'findings' => 1, 'seconds' => 8.9, 'note' => 'composer.lock, package-lock.json']],
        'checks' => $checks, 'new' => [], 'reopened' => [], 'fixed' => [], 'notes' => ['The scanner asks the app through 127.0.0.1: what a visitor’s network adds — a CDN, a proxy — is not in this report.'],
        'disclaimer' => 'An automated scan finds what its checks look for. It is not a penetration test by a person, and a clean report is not a proof of security.'];
}

// ── The Optimizer ────────────────────────────────────────────────

function demoSixOptSeed(string $app): array
{
    if ($app !== 'shop') {
        return ['enabled' => false, 'version' => 0, 'source' => null, 'versions' => [], 'tm' => [], 'missing' => []];
    }
    $source = [
        'enabled' => true,
        'rules' => [
            ['id' => 'site', 'match' => '/*', 'note' => 'Every page', 'set' => ['html.lang' => 'it', 'og:site_name' => 'Shop', 'header.X-Frame-Options' => 'SAMEORIGIN'],
                'rules' => [
                    ['id' => 'home', 'match' => '/', 'set' => ['title' => 'Shop — scarpe fatte a mano', 'meta.description' => 'Scarpe fatte a mano in Italia, spedite in 48 ore.'], 'canonical' => 'https://shop.example.com/'],
                    ['id' => 'products', 'match' => '/products/*', 'not' => '/products/*/reviews', 'select' => 'img.product', 'attr' => ['loading' => 'lazy', 'decoding' => 'async']],
                    ['id' => 'old-brand', 'match' => '/*', 'replace' => [['text' => 'ACME Shoes', 'with' => 'Shop'], ['text' => 'acme shoes', 'with' => 'Shop', 'case' => false]]],
                ]],
            ['id' => 'checkout-noindex', 'match' => ['/cart', '/checkout/*'], 'set' => ['meta.robots' => 'noindex, nofollow'], 'enabled' => false],
        ],
        'redirects' => [['from' => '/negozio', 'to' => '/products'], ['from' => '/old-blog/*', 'to' => 'https://blog.example.com/*', 'status' => 308], ['from' => '/promo', 'to' => '/products?sale=1', 'status' => 302]],
        'translations' => ['source' => 'it', 'languages' => ['en', 'de'], 'skip' => ['/admin/*', '/api/*'], 'collect' => true],
        'performance' => ['lazy_images' => true, 'eager_images' => 2, 'defer_scripts' => true, 'defer_keep' => ['gtm.js'], 'preconnect' => true, 'images' => ['webp']],
    ];

    return ['enabled' => true, 'version' => 7, 'source' => $source, 'applied' => $source, 'applied_at' => gmdate('c', time() - 86400 * 3),
        'versions' => [7 => time() - 86400 * 3, 6 => time() - 86400 * 9, 5 => time() - 86400 * 20],
        'tm' => ['en' => ['Aggiungi al carrello' => 'Add to cart', 'Spedizione gratuita' => 'Free shipping', 'Scarpe fatte a mano' => 'Handmade shoes', 'Il tuo carrello' => 'Your cart'],
            'de' => ['Aggiungi al carrello' => 'In den Warenkorb', 'Spedizione gratuita' => 'Kostenloser Versand']],
        'missing' => ['en' => ['Resi entro 30 giorni', 'Guida alle taglie'], 'de' => ['Scarpe fatte a mano', 'Il tuo carrello', 'Resi entro 30 giorni', 'Guida alle taglie']]];
}

function demoSixOptSummary(?array $source, array $opt): ?array
{
    if ($source === null) {
        return null;
    }
    $count = function (array $rules) use (&$count): int {
        $n = 0;
        foreach ($rules as $r) {
            $n += 1 + $count($r['rules'] ?? []);
        }

        return $n;
    };

    return ['rules' => $count($source['rules'] ?? []), 'redirects' => count($source['redirects'] ?? []), 'languages' => $source['translations']['languages'] ?? [],
        'translations' => array_map('count', $opt['tm'] ?? []), 'performance' => array_keys(array_filter($source['performance'] ?? [])), 'images' => $source['performance']['images'] ?? [], 'needs_engine' => true];
}

function demoSixOptStatus(array $s, string $app): array
{
    $opt = $s['six']['opt'][$app] ?? demoSixOptSeed($app);

    return ['app' => $app, 'enabled' => $opt['enabled'], 'engine' => ($s['six']['optEngine'] ?? (($s['six']['profile'] ?? 'fra1') === 'fra1')), 'applied_at' => $opt['applied_at'] ?? null, 'version' => $opt['version'],
        'summary' => demoSixOptSummary($opt['applied'] ?? null, $opt), 'file' => "/home/{$app}/optimizer.json", 'has_file' => $opt['source'] !== null, 'source' => $opt['source'],
        'languages' => $opt['applied']['translations']['languages'] ?? []];
}

/** What is wrong with a set of rules, the way the compiler says it — or null. */
function demoSixOptRefusal(array $source): ?string
{
    $seen = [];
    $walk = function (array $rules) use (&$walk, &$seen): ?string {
        foreach ($rules as $r) {
            $id = (string) ($r['id'] ?? '');
            if ($id !== '' && preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $id) !== 1) {
                return "rule '{$id}': an id is lower-case letters, digits, - and _ (64 at most)";
            }
            if ($id !== '' && isset($seen[$id])) {
                return "two rules are called '{$id}'";
            }
            $seen[$id] = true;
            $does = array_intersect(array_keys($r), ['set', 'canonical', 'headers', 'select', 'replace', 'head', 'rules']);
            if ($does === []) {
                return "rule '{$id}' does nothing: give it set, canonical, headers, select, replace, head — or rules of its own";
            }
            if (isset($r['select']) && array_intersect(array_keys($r), ['attr', 'remove', 'text', 'html', 'before', 'after', 'prepend', 'append', 'add_class', 'remove_class']) === []) {
                return "rule '{$id}': select names elements — say what to do with them: attr, text, html, remove, before, after, prepend, append, add_class, remove_class";
            }
            if (($bad = $walk($r['rules'] ?? [])) !== null) {
                return $bad;
            }
        }

        return null;
    };
    foreach ($source['redirects'] ?? [] as $i => $rd) {
        if (! str_starts_with((string) ($rd['from'] ?? ''), '/')) {
            return 'redirect '.($i + 1).': from is a path, or a folder with /* at its end — /old, /old-blog/*';
        }
    }

    return $walk($source['rules'] ?? []);
}

// ── Analytics ────────────────────────────────────────────────────

function demoSixAnState(array $s, string $app): array
{
    $seed = ['shop' => ['enabled' => true, 'since' => 420], 'console' => ['enabled' => true, 'since' => 19], 'bakery' => ['enabled' => true, 'since' => 160]][$app] ?? ['enabled' => false, 'since' => null];
    $base = ['retention_months' => 24, 'ip_days' => 30, 'returning_days' => 90, 'anonymize' => false];
    $st = $s['six']['an'][$app] ?? ($seed + $base + ['first' => $seed['since'] === null ? null : time() - $seed['since'] * 86400]);
    $st['since_at'] = $st['first'] === null ? null : gmdate('c', (int) $st['first']);

    return $st;
}

/** [from, to] as days, the way `cipi analytics show` reads a range. */
function demoSixAnRange(array $q): ?array
{
    $today = strtotime(gmdate('Y-m-d'));
    if (! empty($q['from']) || ! empty($q['to'])) {
        $a = strtotime((string) ($q['from'] ?? gmdate('Y-m-d')));
        $b = strtotime((string) ($q['to'] ?? gmdate('Y-m-d')));

        return $a && $b ? [min($a, $b), max($a, $b)] : null;
    }

    return match ($q['range'] ?? '30d') {
        'today' => [$today, $today], 'yesterday' => [$today - 86400, $today - 86400], '24h' => [$today - 86400, $today],
        '7d' => [$today - 6 * 86400, $today], '30d' => [$today - 29 * 86400, $today], '90d' => [$today - 89 * 86400, $today],
        '12m' => [strtotime('-12 months', $today) + 86400, $today], '24m' => [strtotime('-24 months', $today) + 86400, $today], default => null,
    };
}

/** An invented day of an app: the same day always gives the same numbers. */
function demoSixAnDay(string $app, int $day, int $scale): array
{
    mt_srand(crc32($app.gmdate('Y-m-d', $day)));
    $dow = (int) gmdate('N', $day);
    $grow = 1 + max(0, 420 - (int) ((time() - $day) / 86400)) / 900;
    $v = (int) ($scale * ($dow >= 6 ? 0.72 : 1) * $grow * (0.85 + mt_rand(0, 30) / 100));
    $pages = (int) ($v * (2.6 + mt_rand(0, 8) / 10));
    $req = (int) ($pages * 4.1);
    $new = (int) ($v * (0.55 + mt_rand(0, 10) / 100));

    return ['requests' => $req, 'bytes' => $req * 31000, 'pages' => $pages, 'visitors' => $v, 'new_visitors' => $new, 'returning_visitors' => $v - $new,
        'errors' => (int) ($req * (mt_rand(0, 6) / 10000)) + (mt_rand(0, 40) === 7 ? 180 : 0), 'not_found_or_refused' => (int) ($req * 0.018), 'bots' => (int) ($req * 0.22), 'ms' => 90 + mt_rand(0, 60)];
}

function demoSixAnShow(array $s, string $app, array $q): array
{
    $st = demoSixAnState($s, $app);
    if (($r = demoSixAnRange($q)) === null) {
        return [422, ['error' => '--range is one of: today, yesterday, 24h, 7d, 30d, 90d, 12m, 24m — or --from=YYYY-MM-DD --to=YYYY-MM-DD']];
    }
    [$a, $b] = $r;
    $span = (int) (($b - $a) / 86400) + 1;
    if ($span > 760) {
        return [422, ['error' => 'a period is two years at most']];
    }
    $head = ['from' => gmdate('Y-m-d', $a), 'to' => gmdate('Y-m-d', $b), 'days' => $span];
    // Never on, or on for less than the first read (every five minutes): no database yet.
    if ($st['first'] === null || $st['first'] > time() - 300) {
        return [200, ['data' => $head + ['collected_at' => null, 'totals' => null, 'empty' => true]]];
    }
    $scale = ['shop' => 1400, 'console' => 90, 'bakery' => 260][$app] ?? 120;
    $first = strtotime(gmdate('Y-m-d', (int) $st['first']));
    $today = strtotime(gmdate('Y-m-d'));
    $sum = function (int $from, int $to) use ($app, $scale, $first, $today): array {
        $t = ['requests' => 0, 'bytes' => 0, 's2xx' => 0, 's3xx' => 0, 's4xx' => 0, 's5xx' => 0, 'bots' => 0, 'pages' => 0, 'visitors' => 0, 'new_visitors' => 0, 'returning_visitors' => 0, 'avg_ms' => null, 'days_with_data' => 0];
        $ms = 0;
        for ($d = max($from, $first); $d <= min($to, $today); $d += 86400) {
            $x = demoSixAnDay($app, $d, $scale);
            $t['requests'] += $x['requests'];
            $t['bytes'] += $x['bytes'];
            $t['s5xx'] += $x['errors'];
            $t['s4xx'] += $x['not_found_or_refused'];
            $t['s3xx'] += (int) ($x['requests'] * 0.07);
            $t['bots'] += $x['bots'];
            $t['pages'] += $x['pages'];
            $t['visitors'] += $x['visitors'];
            $t['new_visitors'] += $x['new_visitors'];
            $ms += $x['ms'];
            $t['days_with_data']++;
        }
        $t['s2xx'] = $t['requests'] - $t['s3xx'] - $t['s4xx'] - $t['s5xx'];
        // Days overlap in their visitors: a period counts fewer than the sum of its days.
        $t['visitors'] = (int) ($t['visitors'] / max(1, $t['days_with_data'] ** 0.18));
        $t['new_visitors'] = min($t['new_visitors'], (int) ($t['visitors'] * 0.62));
        $t['returning_visitors'] = $t['visitors'] - $t['new_visitors'];
        $t['avg_ms'] = $t['days_with_data'] > 0 ? (int) ($ms / $t['days_with_data']) : null;

        return $t;
    };
    $totals = $sum($a, $b);
    $prev = $sum($a - $span * 86400, $a - 86400);
    $tl = [];
    if ($span <= 3) {
        $now = (int) (time() / 3600);
        for ($h = (int) ($a / 3600); $h <= min((int) ($b / 3600) + 23, $now); $h++) {
            $d = demoSixAnDay($app, $h * 3600 - ($h * 3600) % 86400, $scale);
            $hour = $h % 24;
            $shape = [0.25, 0.18, 0.14, 0.12, 0.12, 0.16, 0.3, 0.55, 0.85, 1.05, 1.15, 1.2, 1.15, 1.1, 1.15, 1.2, 1.25, 1.3, 1.4, 1.55, 1.6, 1.4, 1.0, 0.55][$hour] / 24;
            $alive = $h * 3600 >= $first;
            $f = fn ($k) => $alive ? (int) round($d[$k] * $shape) : 0;
            $tl[] = ['t' => gmdate('Y-m-d\TH:00:00\Z', $h * 3600), 'requests' => $f('requests'), 'bytes' => $f('bytes'), 'errors' => $hour === 14 ? $f('errors') * 6 : (int) ($f('errors') / 3), 'not_found_or_refused' => $f('not_found_or_refused'), 'bots' => $f('bots'), 'visitors' => (int) ($f('visitors') * 1.6)];
        }
    } else {
        for ($d = $a; $d <= min($b, $today); $d += 86400) {
            $x = $d >= $first ? demoSixAnDay($app, $d, $scale) : array_fill_keys(['requests', 'bytes', 'errors', 'not_found_or_refused', 'bots', 'visitors', 'new_visitors', 'returning_visitors'], 0);
            $tl[] = ['t' => gmdate('Y-m-d', $d)] + array_intersect_key($x, array_flip(['requests', 'bytes', 'errors', 'not_found_or_refused', 'bots', 'visitors', 'new_visitors', 'returning_visitors']));
        }
    }
    $top = function (array $rows, int $n) use ($totals): array {
        $out = [];
        foreach ($rows as $key => $share) {
            $req = (int) round($totals['requests'] * $share);
            if ($req > 0) {
                $out[] = ['key' => (string) $key, 'requests' => $req, 'bytes' => $req * 29000];
            }
        }

        return array_slice($out, 0, $n);
    };
    $n = max(1, min(100, (int) ($q['top'] ?? 10)));
    $geo = ($s['six']['anGeo'] ?? (($s['six']['profile'] ?? 'fra1') === 'fra1'));
    $data = $head + ['empty' => false, 'collected_at' => gmdate('c', time() - 240), 'started_at' => $st['since_at'], 'geo' => $geo,
        'settings' => array_intersect_key($st, array_flip(['retention_months', 'ip_days', 'returning_days', 'anonymize'])),
        'totals' => $totals,
        'previous' => $prev['days_with_data'] > 0 ? ['from' => gmdate('Y-m-d', $a - $span * 86400), 'to' => gmdate('Y-m-d', $a - 86400)] + array_intersect_key($prev, array_flip(['requests', 'bytes', 'visitors', 'pages', 's5xx'])) : null,
        'first_day' => gmdate('Y-m-d', $first), 'last_day' => gmdate('Y-m-d'), 'step' => $span <= 3 ? 'hour' : 'day', 'timeline' => $tl,
        'statuses' => $top(['200' => 0.81, '304' => 0.052, '301' => 0.018, '404' => 0.015, '302' => 0.006, '403' => 0.0024, '429' => 0.0012, '500' => 0.0004, '502' => 0.0001], 60),
        'countries' => $geo ? $top(['IT' => 0.52, 'DE' => 0.11, 'US' => 0.09, 'FR' => 0.06, 'CH' => 0.045, 'ES' => 0.04, 'GB' => 0.03, 'NL' => 0.022, 'AT' => 0.018, 'PL' => 0.012, 'BE' => 0.009, 'SE' => 0.006, '--' => 0.004], 250) : [],
        'paths' => $top(['/' => 0.18, '/products' => 0.12, '/products/derby-nero' => 0.06, '/products/mocassino-cuoio' => 0.045, '/cart' => 0.04, '/checkout/shipping' => 0.022, '/products?sale=1' => 0.02, '/about' => 0.012, '/blog/come-scegliere-la-taglia-giusta-di-una-scarpa-fatta-a-mano' => 0.009, '/contact' => 0.006, '/en/products' => 0.005], $n),
        'referrers' => $top(['google.com' => 0.31, 'instagram.com' => 0.07, 'facebook.com' => 0.04, 'bing.com' => 0.022, 'newsletter.web.ap.it' => 0.015, 'duckduckgo.com' => 0.009, 'pinterest.com' => 0.006, 'chatgpt.com' => 0.004], $n),
        'ips' => $top([($st['anonymize'] ? '93.44.120.0/24' : '93.44.120.17') => 0.011, '151.38.4.0/24' => 0.008, '2a01:e0a:2c4::/48' => 0.006, '79.12.200.4' => 0.005, '185.199.108.153' => 0.004, '5.90.41.77' => 0.003], $n),
        'browsers' => $top(['Chrome' => 0.46, 'Safari' => 0.31, 'Firefox' => 0.06, 'Edge' => 0.05, 'Samsung Internet' => 0.03, 'Other' => 0.01], $n),
        'systems' => $top(['iOS' => 0.33, 'Android' => 0.27, 'Windows' => 0.2, 'macOS' => 0.13, 'Linux' => 0.02], $n),
        'devices' => $top(['Phone' => 0.58, 'Desktop' => 0.37, 'Tablet' => 0.05], $n),
        'size_bytes' => 48_200_000, 'known_visitors' => (int) ($totals['visitors'] * 1.8)];

    return [200, ['data' => $data]];
}

// ── Traffic (nginx's access log, a short window) ─────────────────

function demoSixTraffic(array $s, string $app, string $range, int $n): array
{
    $secs = ['1h' => 3600, '6h' => 21600, '24h' => 86400, '7d' => 604800, '30d' => 2592000][$range] ?? 86400;
    $bucket = ['1h' => 60, '6h' => 300, '24h' => 900, '7d' => 3600, '30d' => 21600][$range] ?? 900;
    $scale = ['shop' => 9.5, 'shopapi' => 14, 'console' => 0.6, 'docs' => 2.2, 'launch' => 1.1, 'blog' => 1.8, 'bakery' => 1.6, 'dentalcare' => 0.7, 'crm' => 0.9, 'portfolio' => 0.3][$app] ?? 1;
    $timed = $s['six']['trTiming'] ?? (($s['six']['profile'] ?? 'fra1') !== 'nyc1');
    $until = time();
    $since = $until - $secs;
    $points = [];
    $req = $bytes = $err = 0;
    for ($t = $since - $since % $bucket; $t <= $until; $t += $bucket) {
        mt_srand(crc32($app.$t));
        $h = (int) gmdate('G', $t);
        $shape = [0.25, 0.18, 0.14, 0.12, 0.12, 0.16, 0.3, 0.55, 0.85, 1.05, 1.15, 1.2, 1.15, 1.1, 1.15, 1.2, 1.25, 1.3, 1.4, 1.55, 1.6, 1.4, 1.0, 0.55][$h];
        $hits = (int) ($scale * $bucket / 60 * 11 * $shape * (0.8 + mt_rand(0, 40) / 100));
        $bad = mt_rand(0, 60) === 3 ? (int) ($hits * 0.04) : (mt_rand(0, 4) === 0 ? 1 : 0);
        $points[] = ['t' => gmdate('Y-m-d\TH:i:s\Z', $t), 'hits' => $hits, 'bytes' => $hits * 28500, 'errors' => $bad];
        $req += $hits;
        $bytes += $hits * 28500;
        $err += $bad;
    }
    $share = fn (array $rows, string $key, bool $withBytes = false) => array_slice(array_map(fn ($k, $f) => [$key => $k, 'hits' => (int) round($req * $f)] + ($withBytes ? ['bytes' => (int) round($bytes * $f * 1.1)] : []), array_keys($rows), $rows), 0, $n);
    $c404 = (int) ($req * 0.012);
    $c3 = (int) ($req * 0.07);

    return ['app' => $app, 'range' => $range, 'timing_enabled' => $timed, 'requests' => $req, 'bytes' => $bytes, 'visitors' => (int) ($req / 9.4),
        'statuses' => ['2xx' => $req - $c3 - $c404 - $err - 40, '3xx' => $c3, '4xx' => $c404 + 40, '5xx' => $err],
        'codes' => ['200' => $req - $c3 - $c404 - $err - 40, '301' => (int) ($c3 * 0.2), '302' => (int) ($c3 * 0.1), '304' => $c3 - (int) ($c3 * 0.3), '403' => 28, '404' => $c404, '429' => 12, '500' => (int) ($err * 0.8), '502' => $err - (int) ($err * 0.8)],
        'methods' => ['GET' => (int) ($req * 0.91), 'POST' => (int) ($req * 0.075), 'HEAD' => (int) ($req * 0.01), 'OPTIONS' => (int) ($req * 0.005)],
        'bots' => ['hits' => (int) ($req * 0.23), 'share' => 23.0],
        'top_paths' => $share(['/' => 0.17, '/products' => 0.11, '/build/assets/app-4f1c2a.js' => 0.09, '/build/assets/app-9be01d.css' => 0.088, '/products/derby-nero' => 0.05, '/api/cart' => 0.045, '/livewire/update' => 0.03, '/img/derby.webp' => 0.028, '/cart' => 0.025, '/up' => 0.02], 'path', true),
        'top_bytes' => array_slice([['path' => '/img/hero-autunno.jpg', 'bytes' => (int) ($bytes * 0.21), 'hits' => (int) ($req * 0.012)], ['path' => '/build/assets/app-4f1c2a.js', 'bytes' => (int) ($bytes * 0.14), 'hits' => (int) ($req * 0.09)], ['path' => '/video/laboratorio.mp4', 'bytes' => (int) ($bytes * 0.12), 'hits' => (int) ($req * 0.001)], ['path' => '/img/derby.webp', 'bytes' => (int) ($bytes * 0.06), 'hits' => (int) ($req * 0.028)], ['path' => '/catalogo-2026.pdf', 'bytes' => (int) ($bytes * 0.04), 'hits' => (int) ($req * 0.0008)]], 0, $n),
        'top_404' => $share(['/wp-login.php' => 0.004, '/.env' => 0.002, '/xmlrpc.php' => 0.0015, '/products/stivale-camoscio' => 0.0012, '/favicon.png' => 0.0009, '/old-blog/scarpe-estate' => 0.0004], 'path'),
        'top_5xx' => $err > 0 ? array_slice([['path' => '/api/cart', 'hits' => (int) ceil($err * 0.6)], ['path' => '/checkout/payment', 'hits' => (int) ceil($err * 0.3)], ['path' => '/livewire/update', 'hits' => max(0, $err - (int) ceil($err * 0.6) - (int) ceil($err * 0.3))]], 0, $n) : [],
        'top_ips' => $share(['66.249.66.1' => 0.06, '93.44.120.17' => 0.012, '151.38.4.91' => 0.009, '2a01:e0a:2c4:9f0::12' => 0.007, '185.191.171.6' => 0.006, '79.12.200.4' => 0.004], 'ip', true),
        'top_agents' => $share(['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1' => 0.21, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36' => 0.16, 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' => 0.06, 'Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)' => 0.03, 'curl/8.5.0' => 0.004], 'agent'),
        'top_referrers' => $share(['www.google.com' => 0.08, 'l.instagram.com' => 0.02, 'shop.example.com' => 0.015, 'www.bing.com' => 0.006], 'host'),
        'timeline' => $points, 'bucket_seconds' => $bucket,
        'timing' => $timed ? ['timed' => $req, 'avg_ms' => 84, 'p50_ms' => 41, 'p95_ms' => 312, 'p99_ms' => 940, 'max_ms' => 4810, 'app_avg_ms' => 71, 'app_p95_ms' => 288,
            'slow_paths' => array_slice([['path' => '/checkout/payment', 'avg_ms' => 1240, 'max_ms' => 4810, 'hits' => 61], ['path' => '/api/search', 'avg_ms' => 612, 'max_ms' => 2210, 'hits' => 340], ['path' => '/products', 'avg_ms' => 288, 'max_ms' => 1504, 'hits' => (int) ($req * 0.11)], ['path' => '/livewire/update', 'avg_ms' => 196, 'max_ms' => 980, 'hits' => 410], ['path' => '/', 'avg_ms' => 92, 'max_ms' => 640, 'hits' => (int) ($req * 0.17)]], 0, $n),
            'slowest' => array_slice([['at' => gmdate('Y-m-d\TH:i:s\Z', $until - 1500), 'method' => 'POST', 'path' => '/checkout/payment', 'status' => 200, 'ms' => 4810], ['at' => gmdate('Y-m-d\TH:i:s\Z', $until - 5200), 'method' => 'GET', 'path' => '/api/search?q=stivali+camoscio+marrone+donna+tacco+basso', 'status' => 200, 'ms' => 2210], ['at' => gmdate('Y-m-d\TH:i:s\Z', $until - 820), 'method' => 'POST', 'path' => '/api/cart', 'status' => 502, 'ms' => 1990], ['at' => gmdate('Y-m-d\TH:i:s\Z', $until - 9100), 'method' => 'GET', 'path' => '/products', 'status' => 200, 'ms' => 1504]], 0, $n)] : null,
        'first_at' => gmdate('Y-m-d\TH:i:s\Z', $since + 4), 'last_at' => gmdate('Y-m-d\TH:i:s\Z', $until - 2), 'lines_read' => $req, 'unparsed' => 3, 'truncated' => false];
}

// ── WordPress ────────────────────────────────────────────────────

function demoSixWpSeed(): array
{
    return ['version' => '6.7.1', 'core_update' => ['version' => '6.7.2', 'type' => 'minor'],
        'plugins' => [
            ['name' => 'woocommerce', 'status' => 'active', 'version' => '9.4.2', 'update' => 'available', 'update_version' => '9.5.1'],
            ['name' => 'wordpress-seo', 'status' => 'active', 'version' => '23.9', 'update' => 'available', 'update_version' => '24.0'],
            ['name' => 'contact-form-7', 'status' => 'active', 'version' => '6.0.1', 'update' => 'none', 'update_version' => ''],
            ['name' => 'redis-cache', 'status' => 'active', 'version' => '2.5.4', 'update' => 'none', 'update_version' => ''],
            ['name' => 'classic-editor', 'status' => 'inactive', 'version' => '1.6.5', 'update' => 'available', 'update_version' => '1.6.7'],
            ['name' => 'akismet', 'status' => 'inactive', 'version' => '5.3.5', 'update' => 'none', 'update_version' => ''],
        ],
        'themes' => [
            ['name' => 'twentytwentyfive', 'status' => 'active', 'version' => '1.0', 'update' => 'none', 'update_version' => ''],
            ['name' => 'twentytwentyfour', 'status' => 'inactive', 'version' => '1.2', 'update' => 'available', 'update_version' => '1.3'],
        ],
        'snapshots' => [
            ['id' => '20261212-031502', 'what' => 'plugins', 'reason' => 'before update', 'at' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 7), 'version' => '6.7.1', 'paths' => ['wp-content/plugins'], 'db_bytes' => 18_400_000, 'files_bytes' => 61_200_000],
            ['id' => '20261128-031455', 'what' => 'core', 'reason' => 'before update', 'at' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 21), 'version' => '6.7.0', 'paths' => ['wp-admin', 'wp-includes', '*.php'], 'db_bytes' => 18_100_000, 'files_bytes' => 24_800_000],
        ]];
}

function demoSixWpStatus(array $s, string $app): array
{
    $wp = $s['six']['wp'][$app] ?? demoSixWpSeed();
    $avail = fn ($rows) => count(array_filter($rows, fn ($r) => $r['update'] === 'available'));

    return ['app' => $app, 'domain' => $s['apps'][$app]['info']['domain'] ?? "{$app}.example.com", 'wordpress' => true, 'wp_cli' => true, 'version' => $wp['version'], 'managed' => 'files',
        'site_url' => 'https://'.($s['apps'][$app]['info']['domain'] ?? "{$app}.example.com"), 'core_update' => $wp['core_update'], 'plugins' => $wp['plugins'], 'themes' => $wp['themes'],
        'updates' => ($wp['core_update'] ? 1 : 0) + $avail($wp['plugins']) + $avail($wp['themes']), 'can_update' => true, 'snapshots' => count($wp['snapshots'])];
}

// ── Docker services (presets only, from the panel) ───────────────

function demoSixDockerPresets(): array
{
    return [
        ['name' => 'mailpit', 'image' => 'axllent/mailpit:latest', 'ports' => [8025, 1025], 'volume' => '/data', 'description' => 'Mail catcher: every mail the app sends lands in a web inbox instead of being delivered'],
        ['name' => 'gotenberg', 'image' => 'gotenberg/gotenberg:8', 'ports' => [3000], 'volume' => null, 'description' => 'PDF engine: HTML, Markdown and office documents to PDF, over HTTP'],
        ['name' => 'rabbitmq', 'image' => 'rabbitmq:management', 'ports' => [5672, 15672], 'volume' => '/var/lib/rabbitmq', 'description' => 'Message broker, with its management page'],
        ['name' => 'mongodb', 'image' => 'mongo:latest', 'ports' => [27017], 'volume' => '/data/db', 'description' => 'Document database'],
    ];
}

function demoSixDocker(array $s, string $profile): array
{
    return $s['six']['docker'] ?? ['installed' => $profile === 'fra1', 'services' => $profile === 'fra1' ? [
        'pdf' => ['preset' => 'gotenberg', 'image' => 'gotenberg/gotenberg:8', 'ports' => [[3000, 41001]], 'volume' => null, 'memory' => '512m', 'cpus' => '1', 'app' => 'shop', 'status' => 'running', 'env' => [], 'hints' => ['GOTENBERG_URL=http://127.0.0.1:41001'], 'created_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 20)],
        'mail' => ['preset' => 'mailpit', 'image' => 'axllent/mailpit:latest', 'ports' => [[8025, 41002], [1025, 41003]], 'volume' => '/var/lib/cipi/docker/mail/data', 'memory' => '256m', 'cpus' => '0.5', 'app' => 'console', 'status' => 'running', 'env' => ['MP_MAX_MESSAGES' => '5000'], 'hints' => ['MAIL_MAILER=smtp', 'MAIL_HOST=127.0.0.1', 'MAIL_PORT=41003', 'MAIL_ENCRYPTION=null'], 'created_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 9)],
        'queue' => ['preset' => 'rabbitmq', 'image' => 'rabbitmq:management', 'ports' => [[5672, 41004], [15672, 41005]], 'volume' => '/var/lib/cipi/docker/queue/data', 'memory' => '1g', 'cpus' => '1', 'app' => null, 'status' => 'exited', 'env' => ['RABBITMQ_DEFAULT_USER' => 'cipi', 'RABBITMQ_DEFAULT_PASS' => 'b7Qe2s9XkLm4Pz1R'], 'hints' => ['RABBITMQ_HOST=127.0.0.1', 'RABBITMQ_PORT=41004', 'RABBITMQ_USER=cipi', 'RABBITMQ_PASSWORD=b7Qe2s9XkLm4Pz1R'], 'created_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 3)],
        'umami' => ['kind' => 'project', 'preset' => null, 'image' => null, 'source' => ['type' => 'git', 'url' => 'https://github.com/acme/analytics-stack.git', 'branch' => 'main', 'file' => 'deploy/compose.yml'],
            'containers' => [['service' => 'db', 'image' => 'postgres:16-alpine', 'build' => false, 'status' => 'running'], ['service' => 'umami', 'image' => 'ghcr.io/umami-software/umami:postgresql-latest', 'build' => false, 'status' => 'running']],
            'ports' => [[3000, 41006, 'umami']], 'volume' => null, 'memory' => '512m', 'cpus' => '1', 'app' => 'shop', 'status' => 'running', 'env' => ['APP_SECRET' => 'c2f8a1d47e9b30f6', 'DB_PASSWORD' => 'Hq7vT2mZp9Lc4Rx8'], 'hints' => [],
            'created_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 6), 'updated_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600 * 5)],
        'worker' => ['kind' => 'image', 'preset' => null, 'image' => 'ghcr.io/acme/pdf-worker:2.3.1', 'ports' => [[9000, 41007]], 'volume' => '/var/lib/cipi/docker/worker/data', 'memory' => '1g', 'cpus' => '2', 'app' => 'shop', 'status' => 'running', 'env' => ['QUEUE' => 'pdf'], 'hints' => [], 'command' => 'worker --queue=pdf', 'created_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 2)],
    ] : [], 'registries' => $profile === 'fra1' ? ['ghcr.io'] : []];
}

/** The plan of a compose file, as the core reads and checks it — here only by its look: enough for the panel's flows. */
function demoSixDockerPlan(string $compose, array $env): array
{
    $errors = [];
    $services = [];
    $cur = null;
    $section = '';
    foreach (preg_split('/\R/', $compose) as $line) {
        if (preg_match('/^([a-z_]+):\s*$/', $line, $mm) === 1) {
            $section = $mm[1];
            $cur = null;

            continue;
        }
        if ($section !== 'services') {
            continue;
        }
        if (preg_match('/^  ([A-Za-z0-9_.-]+):\s*$/', $line, $mm) === 1) {
            $cur = $mm[1];
            $services[$cur] = ['service' => $cur, 'image' => null, 'build' => false, 'ports' => []];

            continue;
        }
        if ($cur === null) {
            continue;
        }
        $t = trim($line);
        if (preg_match('/^image:\s*["\']?([^"\'\s]+)/', $t, $mm) === 1) {
            $services[$cur]['image'] = $mm[1];
        } elseif (preg_match('/^build:/', $t) === 1) {
            $services[$cur]['build'] = true;
        } elseif (preg_match('/^privileged:\s*true/', $t) === 1) {
            $errors[] = "{$cur}: privileged — never";
        } elseif (preg_match('/^network_mode:\s*["\']?host/', $t) === 1) {
            $errors[] = "{$cur}: network_mode host — the project's own networks only";
        } elseif (preg_match('/^(cap_add|devices|pid):/', $t, $mm) === 1) {
            $errors[] = "{$cur}: {$mm[1]} — not taken";
        } elseif (preg_match('/^-\s*["\']?(\/[^:"\']*):/', $t, $mm) === 1) {
            $errors[] = "{$cur}: {$mm[1]} — a folder of the server: a project mounts its own folders (./data) or its volumes";
        } elseif (preg_match('/^ports:\s*\[(.*)\]/', $t, $mm) === 1) {
            foreach (explode(',', $mm[1]) as $one) {
                if (preg_match('/(\d+)(\/udp)?["\']?\s*$/', trim($one), $pp) === 1) {
                    $services[$cur]['ports'][] = ['container' => (int) $pp[1], 'protocol' => isset($pp[2]) && $pp[2] !== '' ? 'udp' : 'tcp'];
                }
            }
        } elseif (preg_match('/^-\s*["\']?(?:[0-9.]+:)?(?:\d+:)?(\d+)(\/udp)?["\']?\s*$/', $t, $mm) === 1 && str_contains($line, '      - ')) {
            $services[$cur]['ports'][] = ['container' => (int) $mm[1], 'protocol' => isset($mm[2]) && $mm[2] !== '' ? 'udp' : 'tcp'];
        }
    }
    if (preg_match_all('/\$\{([A-Z_][A-Z0-9_]*):\?[^}]*\}/', $compose, $need) > 0) {
        foreach (array_unique($need[1]) as $var) {
            if (($env[$var] ?? '') === '') {
                $errors[] = "required variable {$var} is missing a value";
            }
        }
    }
    if ($services === []) {
        $errors[] = 'no service in the file';
    }
    ksort($services);

    return $errors === [] ? ['ok' => true, 'containers' => array_values($services)] : ['ok' => false, 'errors' => $errors];
}

function demoSixDockerService(string $name, array $sv, bool $secrets): array
{
    $mask = fn ($v) => $secrets ? $v : '•••';

    $kind = $sv['kind'] ?? ($sv['preset'] ? 'preset' : 'image');
    $out = ['name' => $name, 'kind' => $kind, 'status' => $sv['status'], 'image' => $sv['image'], 'preset' => $sv['preset'], 'app' => $sv['app'],
        'ports' => array_map(fn ($p) => ['container' => $p[0], 'host' => $p[1], 'address' => "127.0.0.1:{$p[1]}"] + (isset($p[2]) ? ['service' => $p[2], 'protocol' => 'tcp'] : []), $sv['ports']), 'volume' => $sv['volume'], 'memory' => $sv['memory'], 'cpus' => $sv['cpus'], 'command' => $sv['command'] ?? null,
        'env' => array_map($mask, $sv['env']), 'created_at' => $sv['created_at'],
        'app_env' => array_map(fn ($h) => $secrets || ! preg_match('/PASS|SECRET|URI/', $h) ? $h : preg_replace('/=.*/', '=•••', $h), $sv['hints'])];
    if ($kind === 'project') {
        $out += ['source' => $sv['source'], 'folder' => "/var/lib/cipi/docker/{$name}/project", 'updated_at' => $sv['updated_at'] ?? null,
            'containers' => array_map(fn ($c) => $c + ['status' => $sv['status'] === 'running' ? 'running' : 'exited'], $sv['containers'])];
    }

    return $out;
}

// ── Balancers ────────────────────────────────────────────────────

function demoSixBalancerOptions(string $mode): array
{
    $all = ['timeout' => [60, 600], 'connect_timeout' => [5, 5], 'max_fails' => [3, 3], 'fail_timeout' => [10, 10], 'body' => ['64m', null], 'buffering' => ['on', null], 'websocket' => ['on', null], 'retries' => [3, null], 'keepalive' => [32, null], 'verify' => ['off', null], 'expose' => ['off', null], 'host' => ['', null], 'sticky_cookie' => ['cipi_lb', null], 'sticky_ttl' => [86400, null]];
    $out = [];
    foreach ($all as $k => [$h, $t]) {
        if ($mode === 'http' || $t !== null) {
            $out[$k] = $mode === 'http' ? $h : $t;
        }
    }

    return $out;
}

function demoSixBalancers(array $s, string $profile): array
{
    if (isset($s['six']['balancers'])) {
        return $s['six']['balancers'];
    }
    if ($profile !== 'fra1') {
        return [];
    }
    $b = fn ($id, $addr, $label, $w = 1, $backup = false) => ['id' => $id, 'address' => $addr, 'port' => 80, 'label' => $label, 'weight' => $w, 'backup' => $backup, 'drain' => false, 'max_conns' => 0];

    return [
        'shoplb' => ['mode' => 'http', 'domain' => 'www.shop-example.com', 'aliases' => ['shop-example.com'], 'scheme' => 'http', 'method' => 'least-conn',
            'backends' => [$b(1, '10.0.0.11', 'web1'), $b(2, '10.0.0.12', 'web2'), $b(3, '10.0.0.13', 'web3', 2), $b(4, '10.0.0.20', 'spare', 1, true)], 'next_id' => 5,
            'health' => ['path' => '/up', 'expect' => '200-399', 'interval' => 10, 'rise' => 2, 'fall' => 3, 'timeout' => 3], 'canary' => null, 'routes' => [['path' => '/api/*', 'backends' => [1, 2]]],
            'options' => demoSixBalancerOptions('http'), 'maintenance' => false, 'force_https' => true, 'tls' => true, 'created_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 33)],
        'dblb' => ['mode' => 'tcp', 'port' => 3307, 'method' => 'least-conn', 'proxy_protocol' => false, 'allow' => ['10.0.0.0/24'],
            'backends' => [['id' => 1, 'address' => '10.0.1.21', 'port' => 3306, 'label' => 'db-a', 'weight' => 1, 'backup' => false, 'drain' => false, 'max_conns' => 0], ['id' => 2, 'address' => '10.0.1.22', 'port' => 3306, 'label' => 'db-b', 'weight' => 1, 'backup' => true, 'drain' => false, 'max_conns' => 0]], 'next_id' => 3,
            'health' => ['path' => '', 'expect' => '200-399', 'interval' => 10, 'rise' => 2, 'fall' => 3, 'timeout' => 3], 'canary' => null, 'routes' => [], 'options' => demoSixBalancerOptions('tcp'), 'maintenance' => false, 'tls' => false, 'created_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 12)],
    ];
}

function demoSixBalancerShow(string $name, array $e): array
{
    $states = ['shoplb' => [1 => ['up', 200, 38], 2 => ['up', 200, 41], 3 => ['down', 502, 3000], 4 => ['up', 200, 52]], 'dblb' => [1 => ['up', null, 2], 2 => ['up', null, 3]]][$name] ?? [];
    $backs = [];
    foreach ($e['backends'] as $b) {
        $st = $states[$b['id']] ?? ['up', 200, 40];
        $state = $b['drain'] ? 'drained' : ($e['health'] === null ? 'unchecked' : $st[0]);
        $backs[] = $b + ['state' => $state, 'serving' => ! $b['drain'] && ($e['health'] === null || $st[0] !== 'down'), 'code' => $e['health'] === null ? null : $st[1], 'ms' => $e['health'] === null ? null : $st[2],
            'checked_at' => $e['health'] === null ? null : gmdate('Y-m-d\TH:i:s\Z', time() - 7), 'changed_at' => gmdate('Y-m-d\TH:i:s\Z', time() - ($st[0] === 'down' ? 640 : 86400 * 3))];
    }
    $tls = ! empty($e['tls']);

    return array_merge(['name' => $name], $e, ['tls' => $tls, 'failsafe' => false, 'server_ip' => '203.0.113.24', 'url' => $e['mode'] === 'http' ? ($tls ? 'https://' : 'http://').$e['domain'] : null, 'backends' => $backs,
        'trust_command' => $e['mode'] === 'http' ? 'cipi nginx real-ip proxy 203.0.113.24' : (! empty($e['proxy_protocol']) ? 'cipi nginx real-ip proxy-protocol 203.0.113.24' : null)]);
}

// ── Cipi Mailer ──────────────────────────────────────────────────

function demoSixMailer(array $s, string $profile): array
{
    if (isset($s['six']['mailer'])) {
        return $s['six']['mailer'];
    }
    if ($profile !== 'fra1') {
        return ['installed' => false];
    }
    $t = fn ($d) => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * $d);

    return ['installed' => true, 'enabled' => true, 'hostname' => 'mail.shop-example.com', 'port' => 587, 'implicit' => 465, 'access' => [], 'relay' => null, 'tls' => true, 'since' => $t(21),
        'domains' => ['shop-example.com' => ['selector' => 'cipi2026', 'limit' => 2000, 'sent' => 412, 'created_at' => $t(21), 'dmarc' => true], 'example.org' => ['selector' => 'cipi2026', 'limit' => 300, 'sent' => 37, 'created_at' => $t(8), 'dmarc' => false]],
        'users' => ['orders@shop-example.com' => ['limit' => 0, 'sent' => 398, 'created_at' => $t(21)], 'news@shop-example.com' => ['limit' => 500, 'sent' => 14, 'created_at' => $t(20)], 'hello@example.org' => ['limit' => 0, 'sent' => 37, 'created_at' => $t(8)]],
        'queue' => [['id' => '4XkQ2v1Zb', 'queue' => 'deferred', 'at' => time() - 1800, 'size' => 18234, 'from' => 'orders@shop-example.com', 'to' => ['mario.rossi@libero.it'], 'reason' => 'host mx.libero.it said: 421 4.7.0 Try again later']]];
}

function demoSixMailerServerChecks(string $profile, array $m): array
{
    return $profile === 'fra1' ? [
        ['id' => 'port25', 'status' => 'ok', 'title' => 'Port 25 out', 'detail' => 'gmail-smtp-in.l.google.com answers on 25', 'fix' => null],
        ['id' => 'hostname', 'status' => 'ok', 'title' => 'Its name', 'detail' => ($m['hostname'] ?? 'mail.shop-example.com').' → 203.0.113.24', 'fix' => null],
        ['id' => 'ptr', 'status' => 'ok', 'title' => 'Reverse DNS', 'detail' => '203.0.113.24 → '.($m['hostname'] ?? 'mail.shop-example.com'), 'fix' => null],
        ['id' => 'tls', 'status' => ! empty($m['tls']) ? 'ok' : 'warn', 'title' => 'Certificate', 'detail' => ! empty($m['tls']) ? "Let's Encrypt, valid 71 more days" : 'self-signed: clients that check refuse it', 'fix' => ! empty($m['tls']) ? null : 'cipi mailer tls'],
        ['id' => 'blocklist', 'status' => 'ok', 'title' => 'Blocklists', 'detail' => 'not listed on Spamhaus, Barracuda, SpamCop', 'fix' => null],
    ] : [
        ['id' => 'port25', 'status' => 'fail', 'title' => 'Port 25 out', 'detail' => 'no mail server answers on 25: the provider blocks it', 'fix' => 'Ask the provider to open it, or send through a relay: cipi mailer relay'],
        ['id' => 'hostname', 'status' => 'skip', 'title' => 'Its name', 'detail' => 'no name yet: cipi mailer install --hostname=mail.example.com', 'fix' => null],
        ['id' => 'ptr', 'status' => 'warn', 'title' => 'Reverse DNS', 'detail' => '198.51.100.42 → 42.100.51.198.example-cloud.net, not the mail name', 'fix' => "Set it in the provider's panel, for this server's address"],
        ['id' => 'blocklist', 'status' => 'ok', 'title' => 'Blocklists', 'detail' => 'not listed', 'fix' => null],
    ];
}

function demoSixMailerRecords(string $d, array $dom): array
{
    return [
        ['id' => 'spf', 'status' => 'ok', 'title' => 'SPF', 'record' => ['name' => $d, 'type' => 'TXT', 'value' => 'v=spf1 a:mail.shop-example.com ~all'], 'detail' => 'this server may send for it'],
        ['id' => 'dkim', 'status' => 'ok', 'title' => 'DKIM', 'record' => ['name' => "{$dom['selector']}._domainkey.{$d}", 'type' => 'TXT', 'value' => 'v=DKIM1; k=rsa; p=MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAx7Qz…IDAQAB'], 'detail' => 'the key in DNS is the one that signs'],
        ['id' => 'dmarc', 'status' => ! empty($dom['dmarc']) ? 'ok' : 'warn', 'title' => 'DMARC', 'record' => ['name' => "_dmarc.{$d}", 'type' => 'TXT', 'value' => "v=DMARC1; p=quarantine; rua=mailto:dmarc@{$d}"], 'detail' => ! empty($dom['dmarc']) ? 'p=quarantine' : 'none: Gmail and Yahoo ask for one from bulk senders'],
        ['id' => 'mx', 'status' => 'ok', 'title' => 'MX', 'record' => null, 'detail' => 'replies and bounces go to aspmx.l.google.com'],
    ];
}

// ── Cipi Storage (Garage) ────────────────────────────────────────

function demoSixStorage(array $s, string $profile): array
{
    if (isset($s['six']['storage'])) {
        return $s['six']['storage'];
    }
    if ($profile !== 'fra1') {
        return ['installed' => false];
    }

    return ['installed' => true, 'endpoint' => 's3.shop-example.com', 'since' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 15),
        'buckets' => [
            'media' => ['id' => 'b1e9', 'objects' => 18342, 'bytes' => 23_400_000_000, 'quota' => ['bytes' => 53_687_091_200, 'objects' => null], 'public' => true, 'domain' => 'media.shop-example.com', 'apps' => ['shop' => 'read-write', 'console' => 'read'],
                'keys' => ['uploads' => 'write'], 'lifecycle' => ['expire_days' => null, 'expire_prefix' => '', 'abort_days' => 7], 'cors' => ['https://www.shop-example.com', 'https://shop-example.com']],
            'exports' => ['id' => 'c2f0', 'objects' => 412, 'bytes' => 1_900_000_000, 'quota' => ['bytes' => null, 'objects' => null], 'public' => false, 'domain' => null, 'apps' => ['console' => 'read-write'],
                'keys' => [], 'lifecycle' => ['expire_days' => 30, 'expire_prefix' => 'tmp/', 'abort_days' => 2], 'cors' => []],
        ],
        'keys' => ['uploads' => 'GK3f9a2c71d0be44e1a6b2c3d4', 'partner-acme' => 'GK8812ee90aa0c4f6d98a1b0f2']];
}

/** A quota as `cipi storage` reads one: 50G, 500M, 2T — or none. */
function demoSixQuota(mixed $q): ?int
{
    if ($q === null || $q === '' || $q === 'none') {
        return null;
    }
    if (preg_match('/^([0-9]+)([MGT]?)$/i', (string) $q, $m) !== 1) {
        return null;
    }

    return (int) $m[1] * ['' => 1073741824, 'M' => 1048576, 'G' => 1073741824, 'T' => 1099511627776][strtoupper($m[2])];
}

function demoSixBucketJson(string $name, array $b, array $st): array
{
    $keys = [];
    foreach ($b['keys'] as $k => $scope) {
        $keys[] = ['id' => $st['keys'][$k] ?? 'GK?', 'name' => $k, 'scope' => $scope];
    }
    foreach ($b['apps'] as $app => $scope) {
        $keys[] = ['id' => 'GKapp'.substr(md5($app), 0, 18), 'name' => "app-{$app}", 'scope' => $scope];
    }

    return ['name' => $name, 'id' => $b['id'], 'objects' => $b['objects'], 'bytes' => $b['bytes'], 'unfinished_uploads' => 0, 'quota' => $b['quota'], 'public' => $b['public'], 'domain' => $b['domain'],
        'keys' => $keys, 'apps' => array_keys($b['apps']), 'lifecycle' => $b['lifecycle'], 'cors' => $b['cors']];
}

/** @return array{0: int, 1: array}|null */
function demoSixRoute(string $method, string $route, array $body, array $query, array &$s, array &$state, string $profile): ?array
{
    $m = [];
    $is = function (string $verb, string $pattern) use ($method, $route, &$m): bool {
        return $method === $verb && preg_match('#^'.$pattern.'$#', $route, $m) === 1;
    };
    $six = '(six|shield|waf|secscan|balancers|optimizer|traffic|analytics|swap|wordpress|docker|mailer|storage|encryption|logs/forward)';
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

    // ── The Security Scanner ──
    if ($is('GET', '/secscan')) {
        return [200, ['data' => ['apps' => array_map(fn ($name) => demoSixScanStatus($s, $name), array_keys($s['apps'])), 'tools' => demoSixScanTools($s)]]];
    }
    if ($is('GET', '/secscan/tools')) {
        return [200, ['data' => demoSixScanTools($s)]];
    }
    if ($is('POST', '/secscan/tools/(install|update)')) {
        return $job('secscan.tools.'.$m[1], ['engines' => $body['engines'] ?? 'standard']);
    }
    if ($is('DELETE', '/six/_demo')) {
        // Only in the demo: every Cipi 6 state of this server as seeded, so a smoke test starts alike.
        $s['six'] = ['profile' => $profile];

        return [200, ['data' => ['reset' => true]]];
    }
    if ($is('DELETE', '/secscan/tools/_demo')) {
        unset($s['six']['scanTools']);   // only in the demo: as seeded

        return [200, ['data' => ['reset' => true]]];
    }
    if ($is('PUT', '/secscan/wpscan-token')) {
        if (preg_match('/^[A-Za-z0-9_-]{16,128}$/', (string) ($body['token'] ?? '')) !== 1) {
            return [422, ['error' => 'token is a token']];
        }
        $s['six']['wpscanToken'] = true;

        return [200, ['data' => ['output' => '✓ The WPScan token is saved — its vulnerability database is read at the next scan']]];
    }
    if ($is('DELETE', '/secscan/wpscan-token')) {
        $s['six']['wpscanToken'] = false;

        return [200, ['data' => ['output' => '✓ The WPScan token is removed']]];
    }
    if ($app !== null && preg_match('#^/apps/[a-z0-9]+/secscan(/.*)?$#', $route, $mm) === 1) {
        $sub = $mm[1] ?? '';
        $scan = $s['six']['scan'][$app] ?? demoSixScanSeed($app);
        if ($method === 'GET' && $sub === '') {
            return [200, ['data' => demoSixScanStatus($s, $app)]];
        }
        if ($method === 'POST' && $sub === '') {
            return $job('secscan.on', ['app' => $app, 'settings' => array_intersect_key($body, array_flip(['profile', 'schedule', 'at', 'day', 'notify', 'min_severity', 'errors']))]);
        }
        if ($method === 'PUT' && $sub === '') {
            $settings = is_array($body['settings'] ?? null) ? $body['settings'] : [];
            if (isset($settings['profile']) && ! in_array($settings['profile'], ['quick', 'standard', 'deep'], true)) {
                return [422, ['error' => 'A scan that runs by itself is quick, standard or deep: pentest is started by hand']];
            }
            $s['six']['scan'][$app] = array_intersect_key($settings, array_flip(['profile', 'schedule', 'at', 'day', 'notify', 'min_severity', 'errors'])) + $scan;

            return [200, ['data' => ['output' => "✓ Scanner settings of '{$app}' saved"]]];
        }
        if ($method === 'DELETE' && $sub === '') {
            return $job('secscan.off', ['app' => $app, 'purge' => ! empty($query['purge'])]);
        }
        if ($method === 'POST' && $sub === '/scan') {
            if (($body['profile'] ?? '') === 'pentest' && empty($body['pentest_confirmed'])) {
                return [422, ['error' => 'The pentest profile submits forms and changes data: it needs pentest_confirmed']];
            }

            return $job('secscan.scan', ['app' => $app, 'profile' => $body['profile'] ?? $scan['profile']]);
        }
        if ($method === 'GET' && $sub === '/issues') {
            $issues = demoSixScanIssues($app, $scan);
            $status = (string) ($query['status'] ?? 'active');
            $rows = array_values(array_filter($issues, fn ($it) => ($status === 'all' || ($status === 'active' ? in_array($it['status'], ['open', 'ack'], true) : $it['status'] === $status))
                && (empty($query['severity']) || $it['severity'] === $query['severity']) && (empty($query['category']) || $it['category'] === $query['category'])));
            $by = ['open' => 0, 'ack' => 0, 'fixed' => 0, 'false_positive' => 0];
            foreach ($issues as $it) {
                $by[$it['status']]++;
            }
            $st = demoSixScanStatus($s, $app);

            return [200, ['data' => ['last' => $st['last'], 'counts' => $st['counts'], 'errors_open' => $st['errors_open'], 'by_status' => $by, 'issues' => $rows]]];
        }
        if ($method === 'PUT' && preg_match('#^/issues/([A-Z][A-Z0-9]{1,31}-[0-9]{1,6})$#', $sub, $im) === 1) {
            $to = ['ack' => 'ack', 'fixed' => 'fixed', 'false-positive' => 'false_positive', 'reopen' => 'open'][$body['status'] ?? ''] ?? null;
            if ($to === null) {
                return [422, ['error' => 'status is ack, fixed, false-positive or reopen']];
            }
            $scan['marks'][$im[1]] = ['status' => $to, 'note' => (string) ($body['note'] ?? '')];
            $s['six']['scan'][$app] = $scan;

            return [200, ['data' => ['output' => "✓ {$im[1]}: {$to}"]]];
        }
        if ($method === 'GET' && $sub === '/reports') {
            return [200, ['data' => demoSixScanReports($app, $scan)]];
        }
        if ($method === 'GET' && ($sub === '/report' || preg_match('#^/reports/([0-9A-Za-z._-]+)$#', $sub, $rm) === 1)) {
            $report = demoSixScanReport($s, $app, $sub === '/report' ? 'latest' : $rm[1]);

            return $report === null ? [404, ['error' => 'No such report']] : [200, ['data' => $report]];
        }
        if ($method === 'GET' && preg_match('#^/reports/([0-9A-Za-z._-]+)/page$#', $sub, $rm) === 1) {
            $report = demoSixScanReport($s, $app, $rm[1]);
            if ($report === null) {
                return [404, ['error' => 'No such report']];
            }
            $rows = '';
            foreach ($report['checks'] as $c) {
                $rows .= '<tr><td>'.htmlspecialchars($c['status']).'</td><td>'.htmlspecialchars($c['severity']).'</td><td><strong>'.htmlspecialchars($c['title']).'</strong><br><small>'.htmlspecialchars($c['evidence']).'</small></td><td>'.htmlspecialchars($c['remedy']).'</td></tr>';
            }
            $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Security report — '.htmlspecialchars($app).' — '.htmlspecialchars($report['id']).'</title><style>body{font:14px/1.5 system-ui,sans-serif;margin:2rem;color:#14201a}h1{font-size:1.4rem}table{border-collapse:collapse;width:100%}td,th{border-bottom:1px solid #d5dad6;padding:.4rem .6rem;text-align:left;vertical-align:top}small{color:#5b675f}</style></head><body>'
                .'<h1>Security report — '.htmlspecialchars($report['domain']).'</h1><p>'.htmlspecialchars($report['finished_at']).' · profile '.htmlspecialchars($report['profile']).' · score '.$report['score'].' ('.$report['grade'].')</p>'
                .'<table><thead><tr><th>Result</th><th>Severity</th><th>Check</th><th>What to do</th></tr></thead><tbody>'.$rows.'</tbody></table><p><small>'.htmlspecialchars($report['disclaimer']).'</small></p></body></html>';

            return [200, ['data' => ['output' => ($query['format'] ?? 'text') === 'html' ? $html : strip_tags(str_replace(['</tr>', '</p>', '</h1>'], "\n", $html))]]];
        }
        if ($method === 'GET' && $sub === '/errors') {
            return [200, ['data' => ['app' => $app, 'errors' => array_values(array_filter(demoSixScanIssues($app, $scan), fn ($it) => $it['category'] === 'errors'))]]];
        }
    }

    // ── The page cache: tracking parameters and warming ──
    if ($app !== null && preg_match('#^/apps/[a-z0-9]+/cache/(params|warm)$#', $route, $mm) === 1) {
        if ($mm[1] === 'params' && $method === 'PUT') {
            $params = is_array($body['params'] ?? null) ? $body['params'] : preg_split('/[\s,]+/', (string) ($body['params'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            foreach ($params as $p) {
                if (preg_match('/^[A-Za-z0-9_.-]{1,64}$/', (string) $p) !== 1) {
                    return [422, ['error' => "'{$p}' is not a parameter name: letters, digits, _ . and -"]];
                }
            }
            if (count($params) > 20) {
                return [422, ['error' => '20 parameters at most']];
            }

            return $job('cache.params', ['app' => $app, 'params' => array_values(array_unique($params))]);
        }
        if ($mm[1] === 'warm' && $method === 'PUT') {
            return $job('cache.warm', ['app' => $app, 'enabled' => filter_var($body['enabled'] ?? false, FILTER_VALIDATE_BOOL), 'max' => (int) ($body['max'] ?? 30)]);
        }
        if ($mm[1] === 'warm' && $method === 'POST') {
            return $job('cache.warm.now', ['app' => $app]);
        }
    }

    // ── WordPress ──
    if ($app !== null && $method === 'DELETE' && preg_match('#^/apps/[a-z0-9]+/wordpress/_demo$#', $route) === 1) {
        unset($s['six']['wp'][$app]);   // only in the demo: as seeded

        return [200, ['data' => ['reset' => true]]];
    }
    if ($app !== null && preg_match('#^/apps/[a-z0-9]+/wordpress(/[a-z-]+)?$#', $route, $mm) === 1) {
        if ($app !== 'blog') {
            return [422, ['error' => "'{$app}' does not run WordPress (no wp-load.php where it is served from)"]];
        }
        $sub = $mm[1] ?? '';
        $wp = $s['six']['wp'][$app] ?? demoSixWpSeed();

        return match (true) {
            $method === 'GET' && $sub === '' => [200, ['data' => demoSixWpStatus($s, $app)]],
            $method === 'GET' && $sub === '/snapshots' => [200, ['data' => $wp['snapshots']]],
            $method === 'POST' && $sub === '/update' => $job('wp.update', ['app' => $app, 'what' => $body['what'] ?? 'all', 'only' => $body['only'] ?? null, 'no_snapshot' => ! empty($body['no_snapshot'])]),
            $method === 'POST' && $sub === '/update-db' => $job('wp.update.db', ['app' => $app]),
            $method === 'POST' && $sub === '/rollback' => $job('wp.rollback', ['app' => $app, 'snapshot' => $body['snapshot'] ?? null]),
            $method === 'POST' && $sub === '/login' => [200, ['data' => ['app' => $app, 'user' => (string) ($body['user'] ?? 'admin'), 'url' => 'https://blog.example.com/wp-login.php?cipi-login='.bin2hex(random_bytes(16)), 'expires_in' => 60, 'once' => true]]],
            default => [404, ['error' => 'No such WordPress route']],
        };
    }
    if ($is('GET', '/wordpress')) {
        $st = demoSixWpStatus($s, 'blog');

        return [200, ['data' => ['wp_cli' => true, 'apps' => isset($s['apps']['blog']) ? [array_intersect_key($st, array_flip(['app', 'domain', 'version', 'managed', 'updates', 'core_update', 'can_update', 'snapshots']))] : []]]];
    }

    // ── The visitor's real address, from every kind of source ──
    if ($method === 'PUT' && preg_match('#^/firewall/real-ip/(proxy|tunnel|cdn|url|proxy-protocol)$#', $route, $mm) === 1) {
        if (! empty($s['firewall']['real_ip']['enabled'])) {
            return [422, ['error' => "nginx takes the visitor's address from ".($s['firewall']['real_ip']['provider'] ?? 'a source').' now — one source for the server: cipi nginx real-ip off first']];
        }
        $p = ['source' => $mm[1] === 'cdn' ? (string) ($body['cdn'] ?? '') : $mm[1]];
        if ($mm[1] === 'cdn' && ! in_array($p['source'], ['fastly', 'bunny', 'cloudfront'], true)) {
            return [422, ['error' => 'cdn is one of: fastly, bunny, cloudfront']];
        }
        if (in_array($mm[1], ['proxy', 'proxy-protocol'], true)) {
            $list = is_array($body['addresses'] ?? null) ? $body['addresses'] : preg_split('/[\s,]+/', (string) ($body['addresses'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            foreach ($list as $a) {
                if (filter_var(explode('/', (string) $a)[0], FILTER_VALIDATE_IP) === false) {
                    return [422, ['error' => "'{$a}' is not an address or a network"]];
                }
            }
            if ($list === []) {
                return [422, ['error' => 'addresses: the proxy’s addresses, at least one']];
            }
            $p['addresses'] = array_values($list);
        }
        if ($mm[1] === 'url' && ! str_starts_with((string) ($body['url'] ?? ''), 'https://')) {
            return [422, ['error' => 'url is an https:// address']];
        }

        return $job('realip.set', $p + ['header' => $body['header'] ?? null, 'url' => $body['url'] ?? null, 'port' => $body['port'] ?? null]);
    }

    // ── The SSH port: moved in two steps, never in one ──
    if ($is('GET', '/ssh/port')) {
        $sp = $s['six']['sshport'] ?? ['port' => 22, 'pending' => null, 'changed_at' => null];
        $ports = $sp['pending'] ? [$sp['pending']['previous'], $sp['pending']['port']] : [$sp['port']];

        return [200, ['data' => ['port' => $sp['pending']['previous'] ?? $sp['port'], 'ports' => $ports, 'default' => ($sp['pending']['previous'] ?? $sp['port']) === 22, 'pending' => $sp['pending'], 'socket_activated' => true, 'firewall_open' => true, 'changed_at' => $sp['changed_at']]]];
    }
    if ($is('PUT', '/ssh/port')) {
        $port = (int) ($body['port'] ?? 0);
        if ($port !== 22 && ($port < 1024 || $port > 65535)) {
            return [422, ['error' => 'A port is 22, or 1024 to 65535']];
        }
        if (in_array($port, [80, 443, 3306, 5432, 6379, 8443], true)) {
            return [422, ['error' => "{$port} is used by another service"]];
        }

        return $job('sshport.move', ['port' => $port]);
    }
    if ($is('POST', '/ssh/port/(confirm|revert)')) {
        if (empty($s['six']['sshport']['pending'])) {
            return [422, ['error' => 'No change of port waits: nothing to '.$m[1]]];
        }

        return $job('sshport.'.$m[1]);
    }

    // ── Swap ──
    if ($is('GET', '/swap')) {
        $sw = $s['six']['swap'] ?? ['enabled' => true, 'size_mb' => 2048, 'swappiness' => 10];

        return [200, ['data' => ['file' => '/swapfile', 'exists' => $sw['size_mb'] > 0, 'enabled' => $sw['enabled'], 'size_mb' => $sw['size_mb'], 'total_mb' => $sw['enabled'] ? $sw['size_mb'] : 0, 'used_mb' => $sw['enabled'] ? 148 : 0, 'swappiness' => $sw['swappiness'], 'ram_mb' => DEMO_RAM_MB, 'other_swaps' => []]]];
    }
    if ($is('PUT', '/swap/size')) {
        if (preg_match('/^([1-9][0-9]{0,5})(m|g|M|G)$/', (string) ($body['size'] ?? ''), $mm) !== 1) {
            return [422, ['error' => 'size is like 2G or 512M']];
        }

        return $job('swap.resize', ['size_mb' => (int) $mm[1] * (strtolower($mm[2]) === 'g' ? 1024 : 1)]);
    }
    if ($is('PUT', '/swap')) {
        return $job('swap.state', ['enabled' => filter_var($body['enabled'] ?? false, FILTER_VALIDATE_BOOL)]);
    }
    if ($is('PUT', '/swap/swappiness')) {
        $v = (int) ($body['value'] ?? -1);

        return $v < 0 || $v > 100 ? [422, ['error' => 'swappiness is 0 to 100']] : $job('swap.swappiness', ['value' => $v]);
    }

    // ── Log forwarding (where they go is the shell's) ──
    if ($is('GET', '/logs/forward')) {
        $on = $profile === 'fra1';

        return [200, ['data' => ['enabled' => $on, 'host' => $on ? 'logs.example.net' : null, 'port' => $on ? 6514 : null, 'protocol' => $on ? 'tcp' : null, 'tls' => $on, 'apps' => 'all',
            'following' => $on ? array_merge(['/var/log/auth.log', '/var/log/syslog', '/var/log/nginx/access.log', '/var/log/nginx/error.log'], array_map(fn ($a) => "/home/{$a}/logs/*.log", array_keys($s['apps']))) : [],
            'system' => true, 'since' => $on ? gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 12) : null, 'rsyslog_running' => true, 'configured' => $on]]];
    }
    if ($is('POST', '/logs/forward/test')) {
        return $profile === 'fra1' ? [200, ['data' => ['output' => '✓ A test line was sent to logs.example.net:6514 (tcp, TLS): look for "cipi log forwarding test" there']]] : [422, ['error' => 'Log forwarding is off: cipi logs forward syslog <host> first']];
    }

    // ── Point-in-time recovery (MariaDB/MySQL) and the slow query log ──
    if ($is('GET', '/dbs/pitr')) {
        $pt = $s['six']['pitr'] ?? ['enabled' => $profile === 'fra1', 'days' => 7];
        $dbs = [];
        foreach (['shop' => 'shop', 'blog' => 'blog', 'analytics' => null] as $db => $app) {
            $dbs[] = ['name' => $db, 'app' => $app, 'exists' => true, 'bases' => $pt['enabled'] ? 7 : 0, 'bytes' => $pt['enabled'] ? 412_000_000 : 0, 'last_base_at' => $pt['enabled'] ? gmdate('Y-m-d\TH:i:s\Z', strtotime('today 03:10')) : null,
                'from' => $pt['enabled'] ? gmdate('Y-m-d\TH:i:s\Z', strtotime('today 03:10') - 86400 * 6) : null, 'to' => $pt['enabled'] ? time() : null];
        }

        return [200, ['data' => ['enabled' => $pt['enabled'], 'installed' => true, 'flavor' => 'mariadb', 'days' => $pt['days'], 'since' => $pt['enabled'] ? gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 30) : null, 'log_bin' => $pt['enabled'], 'binlog_format' => $pt['enabled'] ? 'ROW' : null,
            'restart_needed' => false, 'cron' => $pt['enabled'], 'binlogs' => ['count' => $pt['enabled'] ? 41 : 0, 'bytes' => $pt['enabled'] ? 1_840_000_000 : 0], 'bases_bytes' => $pt['enabled'] ? 1_236_000_000 : 0, 'databases' => $dbs]]];
    }
    if ($is('POST', '/dbs/pitr')) {
        return $job('pitr.on', ['days' => (int) ($body['days'] ?? 7)]);
    }
    if ($is('DELETE', '/dbs/pitr')) {
        return $job('pitr.off');
    }
    if ($is('POST', '/dbs/pitr/base')) {
        return $job('pitr.base', ['database' => $body['database'] ?? null]);
    }
    if ($is('POST', '/dbs/([a-z0-9_]+)/pitr/recover')) {
        if (empty($body['to']) && empty($body['ago'])) {
            return [422, ['error' => 'to or ago: the moment to recover it at']];
        }

        return $job('pitr.recover', ['db' => $m[1], 'to' => $body['to'] ?? null, 'ago' => $body['ago'] ?? null, 'as' => $body['as'] ?? null]);
    }
    if ($is('GET', '/dbs/slowlog')) {
        $sl = $s['six']['slowlog'] ?? ['enabled' => $profile === 'fra1', 'seconds' => 1, 'no_index' => false];

        return [200, ['data' => ['enabled' => $sl['enabled'], 'seconds' => $sl['seconds'], 'not_using_indexes' => $sl['no_index'], 'file' => '/var/log/mysql/cipi-slow.log', 'size_bytes' => $sl['enabled'] ? 3_400_000 : 0, 'server' => 'mariadb', 'running' => $sl['enabled']]]];
    }
    if ($is('PUT', '/dbs/slowlog')) {
        return $job('slowlog.on', ['seconds' => (float) ($body['seconds'] ?? 1), 'no_index' => ! empty($body['no_index'])]);
    }
    if ($is('DELETE', '/dbs/slowlog')) {
        return $job('slowlog.off');
    }
    if ($is('POST', '/dbs/slowlog/clear')) {
        return $job('slowlog.clear');
    }
    if ($is('GET', '/dbs/slowlog/digest')) {
        $on = $s['six']['slowlog']['enabled'] ?? ($profile === 'fra1');
        $top = [
            ['fingerprint' => 'a1', 'query' => 'SELECT * FROM `orders` WHERE `customer_id` = ? ORDER BY `created_at` DESC', 'database' => 'shop', 'app' => 'shop', 'count' => 214, 'seconds' => 611.2, 'avg_seconds' => 2.86, 'max_seconds' => 9.1, 'rows_examined_avg' => 184000, 'rows_sent_avg' => 20, 'hint' => 'reads 184000 rows to send 20: an index on (customer_id, created_at)'],
            ['fingerprint' => 'b2', 'query' => 'SELECT COUNT(*) FROM `wp_posts` WHERE `post_status` = ? AND `post_type` = ?', 'database' => 'blog', 'app' => 'blog', 'count' => 96, 'seconds' => 140.4, 'avg_seconds' => 1.46, 'max_seconds' => 3.2, 'rows_examined_avg' => 52000, 'rows_sent_avg' => 1, 'hint' => null],
            ['fingerprint' => 'c3', 'query' => 'UPDATE `sessions` SET `last_activity` = ? WHERE `id` = ?', 'database' => 'shop', 'app' => 'shop', 'count' => 41, 'seconds' => 52.0, 'avg_seconds' => 1.27, 'max_seconds' => 4.8, 'rows_examined_avg' => 1, 'rows_sent_avg' => 0, 'hint' => 'waited for a lock: another statement held the row'],
        ];
        $top = $on ? array_values(array_filter($top, fn ($r) => empty($query['db']) || $r['database'] === $query['db'])) : [];

        return [200, ['data' => ['range' => $query['range'] ?? '24h', 'app' => $query['app'] ?? null, 'queries' => array_sum(array_column($top, 'count')), 'seconds' => array_sum(array_column($top, 'seconds')), 'shapes' => count($top),
            'databases' => $on ? [['database' => 'shop', 'app' => 'shop', 'queries' => 255, 'seconds' => 663.2], ['database' => 'blog', 'app' => 'blog', 'queries' => 96, 'seconds' => 140.4]] : [], 'top' => $top,
            'from' => $on ? gmdate('Y-m-d\TH:i:s\Z', time() - 86400) : null, 'to' => $on ? gmdate('Y-m-d\TH:i:s\Z') : null]]];
    }

    // ── Docker ──
    if (preg_match('#^/docker(/|$)#', $route) === 1) {
        $dk = demoSixDocker($s, $profile);
        if ($is('GET', '/docker')) {
            $rows = [];
            foreach ($dk['services'] as $n => $sv) {
                $rows[] = demoSixDockerService($n, $sv, false);
            }

            return [200, ['data' => ['installed' => $dk['installed'], 'version' => $dk['installed'] ? 'Docker version 27.4.1, build b9d17ea' : null, 'services' => $rows, 'registries' => $dk['registries'] ?? []]]];
        }
        if ($is('GET', '/docker/presets')) {
            return [200, ['data' => demoSixDockerPresets()]];
        }
        if ($is('POST', '/docker/install')) {
            return $job('docker.install');
        }
        if (! $dk['installed']) {
            return [422, ['error' => 'Docker is not installed: cipi docker install']];
        }
        if ($is('POST', '/docker/services')) {
            $name = (string) ($body['name'] ?? '');
            if (preg_match('/^[a-z][a-z0-9-]{1,30}$/', $name) !== 1) {
                return [422, ['error' => 'A name is lower-case letters, digits and -, starting with a letter']];
            }
            if (isset($dk['services'][$name])) {
                return [422, ['error' => "A service called '{$name}' already exists"]];
            }
            $from = array_values(array_filter(['preset', 'image', 'git', 'staged'], fn ($k) => ! empty($body[$k])));
            if (count($from) !== 1) {
                return [422, ['error' => 'one of preset, image, git, staged — and one only']];
            }
            $common = ['name' => $name, 'memory' => $body['memory'] ?? null, 'cpus' => $body['cpus'] ?? null, 'app' => $body['app'] ?? null, 'env' => is_array($body['env'] ?? null) ? $body['env'] : []];
            if ($from[0] === 'preset') {
                if (! in_array($body['preset'], ['mailpit', 'gotenberg', 'rabbitmq', 'mongodb'], true)) {
                    return [422, ['error' => 'preset is one of: mailpit, gotenberg, rabbitmq, mongodb']];
                }

                return $job('docker.add', $common + ['kind' => 'preset', 'preset' => $body['preset'], 'tag' => $body['tag'] ?? null]);
            }
            if ($from[0] === 'image') {
                if (preg_match('#^(?!.*(//|\.\.))([a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:\d{1,5})?/)?[a-z0-9]([a-z0-9._/-]{0,198}[a-z0-9])?(:[A-Za-z0-9_][A-Za-z0-9._-]{0,127})?(@sha256:[a-f0-9]{64})?$#', (string) $body['image']) !== 1) {
                    return [422, ['error' => 'image is an image: vendor/name:tag, ghcr.io/org/name:tag']];
                }
                if (preg_match('/^\d{1,5}(,\d{1,5}){0,7}$/', (string) ($body['port'] ?? '')) !== 1) {
                    return [422, ['error' => 'port is the ports it listens on in its container: 8080, or 8080,8443']];
                }
                if (! empty($body['volume']) && preg_match('#^/(?!.*\.\.)[A-Za-z0-9._/-]{1,200}$#', (string) $body['volume']) !== 1) {
                    return [422, ['error' => 'volume is a folder of the container: /data']];
                }

                return $job('docker.add', $common + ['kind' => 'image', 'image' => $body['image'], 'port' => (string) $body['port'], 'volume' => $body['volume'] ?? null, 'command' => $body['command'] ?? null]);
            }
            if ($from[0] === 'git') {
                if (preg_match('#^(?!.*\.\.)(https://[A-Za-z0-9.-]{1,253}(:\d{1,5})?/|git@[A-Za-z0-9.-]{1,253}:|ssh://git@[A-Za-z0-9.-]{1,253}(:\d{1,5})?/)[A-Za-z0-9._~/-]{1,300}$#', (string) $body['git']) !== 1) {
                    return [422, ['error' => 'git is a repository: https://github.com/org/repo.git, or git@github.com:org/repo.git']];
                }

                return $job('docker.add', $common + ['kind' => 'git', 'git' => $body['git'], 'branch' => $body['branch'] ?? null, 'path' => $body['path'] ?? null]);
            }
            if (! isset($dk['staged'][$name])) {
                return $job('docker.add', $common + ['kind' => 'staged', 'missing' => true]);
            }

            return $job('docker.add', $common + ['kind' => 'staged']);
        }
        if (preg_match('#^/docker/staged/([a-z][a-z0-9-]*)$#', $route, $mm) === 1 && $method === 'PUT') {
            $compose = (string) ($body['compose'] ?? '');
            if (trim($compose) === '' || strlen($compose) > 262144) {
                return [422, ['error' => 'compose is a file\'s text, 256 KB at most']];
            }
            if (isset($dk['services'][$mm[1]])) {
                return [422, ['error' => "There is a service '{$mm[1]}' already — cipi docker show {$mm[1]}"]];
            }
            $plan = demoSixDockerPlan($compose, is_array($body['env'] ?? null) ? $body['env'] : []);
            if ($plan['ok']) {
                $dk['staged'][$mm[1]] = $plan['containers'];
                $s['six']['docker'] = $dk;
            }

            return [200, ['data' => $plan]];
        }
        if (preg_match('#^/docker/keys/([a-z][a-z0-9-]*)$#', $route, $mm) === 1 && $method === 'POST') {
            return [200, ['data' => ['name' => $mm[1], 'public_key' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI'.substr(base64_encode(hash('sha256', 'cipi-docker-'.$mm[1], true)), 0, 43).' cipi-docker-'.$mm[1].'@'.$profile]]];
        }
        if (preg_match('#^/docker/registries/([a-z0-9][a-z0-9.:-]*)$#', $route, $mm) === 1) {
            if ($method === 'PUT') {
                if (trim((string) ($body['username'] ?? '')) === '' || (string) ($body['password'] ?? '') === '') {
                    return [422, ['error' => 'username and password are required']];
                }
                $dk['registries'] = array_values(array_unique(array_merge($dk['registries'] ?? [], [$mm[1]])));
                sort($dk['registries']);
                $s['six']['docker'] = $dk;

                return [200, ['data' => ['output' => "✓ Signed in to {$mm[1]} as {$body['username']}: its private images can be added (--image={$mm[1]}/…, or in a project's compose file)"]]];
            }
            if ($method === 'DELETE') {
                $dk['registries'] = array_values(array_diff($dk['registries'] ?? [], [$mm[1]]));
                $s['six']['docker'] = $dk;

                return [200, ['data' => ['output' => "✓ Signed out of {$mm[1]}: its credentials are gone from this server"]]];
            }
        }
        if (preg_match('#^/docker/services/([a-z][a-z0-9-]*)(/[a-z]+)?$#', $route, $mm) === 1) {
            $name = $mm[1];
            $sub = $mm[2] ?? '';
            if (! isset($dk['services'][$name])) {
                return [404, ['error' => "No service called '{$name}'"]];
            }
            if ($method === 'GET' && $sub === '') {
                return [200, ['data' => demoSixDockerService($name, $dk['services'][$name], false)]];
            }
            if ($method === 'GET' && $sub === '/env') {
                return [200, ['data' => demoSixDockerService($name, $dk['services'][$name], true)]];
            }
            if ($method === 'GET' && $sub === '/logs') {
                $lines = [];
                $sv = $dk['services'][$name];
                $containers = ($sv['kind'] ?? '') === 'project' ? array_column($sv['containers'], 'service') : [null];
                if (! empty($query['container'])) {
                    $containers = [(string) $query['container']];
                }
                for ($i = 12; $i >= 1; $i--) {
                    $c = $containers[$i % count($containers)];
                    $lines[] = ($c !== null ? str_pad("{$c}-1", 10).'| ' : '').gmdate('Y-m-d\TH:i:s\Z', time() - $i * 97).' '.($sv['preset'] === 'gotenberg' ? '{"level":"info","msg":"request to /forms/chromium/convert/html handled","latency":"'.(400 + $i * 13).'ms"}' : ($c === 'db' ? 'LOG:  checkpoint complete: wrote '.(12 + $i).' buffers' : 'INFO  '.($c ?? $name).' ready to accept connections'));
                }

                return [200, ['data' => ['output' => implode("\n", $lines)]]];
            }
            if ($method === 'POST' && in_array($sub, ['/start', '/stop', '/restart', '/pull'], true)) {
                return $job('docker.'.substr($sub, 1), ['name' => $name]);
            }
            if ($method === 'DELETE' && $sub === '') {
                return $job('docker.remove', ['name' => $name, 'purge' => ! empty($body['purge'])]);
            }
        }
    }

    // ── Balancers ──
    if (preg_match('#^/balancers(/|$)#', $route) === 1) {
        $all = demoSixBalancers($s, $profile);
        if ($is('GET', '/balancers')) {
            $rows = [];
            foreach ($all as $n => $e) {
                $j = demoSixBalancerShow($n, $e);
                $rows[] = ['name' => $n, 'mode' => $e['mode'], 'domain' => $e['domain'] ?? null, 'port' => $e['port'] ?? null, 'url' => $j['url'], 'method' => $e['method'], 'tls' => $j['tls'], 'maintenance' => $e['maintenance'], 'failsafe' => false,
                    'health' => $e['health'] !== null, 'canary' => $e['canary'] !== null, 'backends' => count($e['backends']), 'serving' => count(array_filter($j['backends'], fn ($b) => $b['serving'])),
                    'down' => count(array_filter($j['backends'], fn ($b) => $b['state'] === 'down')), 'drained' => count(array_filter($j['backends'], fn ($b) => $b['state'] === 'drained'))];
            }

            return [200, ['data' => ['balancers' => $rows]]];
        }
        if ($is('POST', '/balancers')) {
            $name = (string) ($body['name'] ?? '');
            if (preg_match('/^[a-z][a-z0-9]{2,31}$/', $name) !== 1) {
                return [422, ['error' => "a balancer's name is 3 to 32 lower-case letters and digits, a letter first"]];
            }
            if (isset($all[$name])) {
                return [422, ['error' => "A balancer called '{$name}' already exists"]];
            }
            $backs = is_array($body['backends'] ?? null) ? $body['backends'] : preg_split('/[\s,]+/', (string) ($body['backends'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            if ($backs === []) {
                return [422, ['error' => 'a balancer needs a backend: --backends=10.0.0.11,10.0.0.12']];
            }
            $tcp = ! empty($body['tcp']);
            if (! $tcp && empty($body['domain'])) {
                return [422, ['error' => 'Which domain does it answer? --domain=shop.example.com  (a TCP balancer: --tcp --port=…)']];
            }
            if ($tcp && ((int) ($body['port'] ?? 0) < 1024)) {
                return [422, ['error' => 'Which port does it listen on? --port=3307  (1024 to 65535)']];
            }

            return $job('balancer.create', ['name' => $name, 'tcp' => $tcp, 'domain' => $body['domain'] ?? null, 'port' => (int) ($body['port'] ?? 0), 'backends' => $backs, 'method' => $body['method'] ?? 'round-robin', 'health' => $body['health'] ?? null, 'health_tcp' => ! empty($body['health_tcp']), 'scheme' => $body['scheme'] ?? 'http']);
        }
        if (preg_match('#^/balancers/([a-z][a-z0-9]{2,31})(/.*)?$#', $route, $mm) === 1) {
            $name = $mm[1];
            $sub = $mm[2] ?? '';
            if (! isset($all[$name])) {
                return [404, ['error' => "No balancer called '{$name}'"]];
            }
            $e = $all[$name];
            if ($method === 'GET' && $sub === '') {
                return [200, ['data' => demoSixBalancerShow($name, $e)]];
            }
            if ($method === 'PUT' && $sub === '') {
                $cfg = is_array($body['config'] ?? null) ? $body['config'] : json_decode((string) ($body['config'] ?? ''), true);
                if (! is_array($cfg)) {
                    return [422, ['error' => 'config is an object']];
                }
                foreach ($cfg['backends'] ?? [] as $b) {
                    if (filter_var((string) ($b['address'] ?? ''), FILTER_VALIDATE_IP) === false && preg_match('/^[a-z0-9.-]+$/', (string) ($b['address'] ?? '')) !== 1) {
                        return [422, ['error' => "'".($b['address'] ?? '')."' is not an address"]];
                    }
                }
                if (isset($cfg['backends']) && count(array_filter($cfg['backends'], fn ($b) => empty($b['backup']))) === 0) {
                    return [422, ['error' => 'every backend is a backup: one has to take the traffic']];
                }

                return $job('balancer.apply', ['name' => $name, 'config' => $cfg]);
            }
            if ($method === 'GET' && $sub === '/stats') {
                if ($e['mode'] !== 'http') {
                    return [422, ['error' => "'{$name}' forwards TCP: nginx keeps no request log of it"]];
                }
                $rows = [];
                $total = 18420;
                foreach ($e['backends'] as $i => $b) {
                    $share = [0.31, 0.33, 0.27, 0.09][$i] ?? 0.05;
                    $n = (int) ($total * $share);
                    $rows[] = ['address' => "{$b['address']}:{$b['port']}", 'requests' => $n, 'share' => round($share * 100, 1), 's2xx' => (int) ($n * 0.93), 's3xx' => (int) ($n * 0.05), 's4xx' => (int) ($n * 0.018), 's5xx' => $i === 2 ? 212 : (int) ($n * 0.001), 'avg_ms' => [84, 79, 211, 96][$i] ?? 90];
                }

                return [200, ['data' => ['requests' => $total, 'retried' => 198, 'backends' => $rows]]];
            }
            if ($method === 'POST' && preg_match('#^/backends/(\d+)/(drain|undrain)$#', $sub, $bm) === 1) {
                return $job('balancer.'.$bm[2], ['name' => $name, 'backend' => (int) $bm[1]]);
            }
            if ($method === 'PUT' && $sub === '/maintenance') {
                return $job('balancer.maintenance', ['name' => $name, 'enabled' => filter_var($body['enabled'] ?? false, FILTER_VALIDATE_BOOL)]);
            }
            if ($method === 'PUT' && $sub === '/domain') {
                $d = strtolower((string) ($body['domain'] ?? ''));
                if (($e['mode'] ?? 'http') !== 'http') {
                    return [422, ['error' => "'{$name}' forwards TCP: it has a port, not a domain"]];
                }
                if (preg_match('/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?\.[a-z]{2,}$/', $d) !== 1) {
                    return [422, ['error' => 'domain is a domain']];
                }

                return $job('balancer.domain', ['name' => $name, 'domain' => $d]);
            }
            if ($method === 'POST' && $sub === '/ssl') {
                return $job('balancer.ssl', ['name' => $name, 'force_https' => ! empty($body['force_https'])]);
            }
            if ($method === 'POST' && $sub === '/check') {
                return $job('balancer.check', ['name' => $name]);
            }
            if ($method === 'DELETE' && $sub === '') {
                return $job('balancer.delete', ['name' => $name]);
            }
        }
    }

    // ── Cipi Mailer ──
    if (preg_match('#^/mailer(/|$)#', $route) === 1) {
        $ml = demoSixMailer($s, $profile);
        $save = function (array $ml) use (&$s): void {
            $s['six']['mailer'] = $ml;
        };
        if ($is('GET', '/mailer')) {
            return [200, ['data' => ! $ml['installed'] ? ['installed' => false, 'enabled' => false, 'running' => false, 'hostname' => null, 'ip' => $profile === 'fra1' ? '203.0.113.24' : '198.51.100.42', 'port' => null, 'implicit' => null, 'access' => [], 'relay' => null, 'domains' => 0, 'users' => 0, 'queue' => 0, 'sent_today' => 0, 'since' => null]
                : ['installed' => true, 'enabled' => $ml['enabled'], 'running' => $ml['enabled'], 'hostname' => $ml['hostname'], 'ip' => '203.0.113.24', 'port' => $ml['port'], 'implicit' => $ml['implicit'], 'access' => $ml['access'], 'relay' => $ml['relay'],
                    'domains' => count($ml['domains']), 'users' => count($ml['users']), 'queue' => count($ml['queue']), 'sent_today' => array_sum(array_column($ml['domains'], 'sent')), 'since' => $ml['since']]]];
        }
        if ($is('GET', '/mailer/check')) {
            $doms = [];
            foreach ($ml['domains'] ?? [] as $d => $dom) {
                if (empty($query['domain']) || $query['domain'] === $d) {
                    $doms[$d] = demoSixMailerRecords($d, $dom);
                }
            }
            $server = demoSixMailerServerChecks($profile, $ml);

            return [200, ['data' => ['ip' => $profile === 'fra1' ? '203.0.113.24' : '198.51.100.42', 'hostname' => $ml['hostname'] ?? null, 'server' => $server, 'domains' => (object) $doms, 'ready' => ! in_array('fail', array_column($server, 'status'), true)]]];
        }
        if ($is('POST', '/mailer/install')) {
            if (preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', (string) ($body['hostname'] ?? '')) !== 1) {
                return [422, ['error' => 'hostname is the name the server sends as: mail.example.com']];
            }

            return $job('mailer.install', ['hostname' => $body['hostname'], 'port' => (int) ($body['port'] ?? 587), 'implicit' => $body['implicit'] ?? null]);
        }
        if (! $ml['installed']) {
            return [422, ['error' => 'Cipi Mailer is not installed: cipi mailer install --hostname=mail.example.com']];
        }
        $out = fn (string $text) => [200, ['data' => ['output' => $text]]];
        if ($is('PUT', '/mailer/port')) {
            $ml['port'] = (int) ($body['port'] ?? 587);
            $ml['implicit'] = isset($body['implicit']) && $body['implicit'] !== '' ? (int) $body['implicit'] : null;
            $save($ml);

            return $out("✓ Sign-in on port {$ml['port']} (STARTTLS)".($ml['implicit'] ? " and {$ml['implicit']} (TLS)" : '').' — the firewall follows');
        }
        if ($is('PUT', '/mailer/access')) {
            $list = is_array($body['addresses'] ?? null) ? $body['addresses'] : preg_split('/[\s,]+/', (string) ($body['addresses'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            $ml['access'] = array_values($list);
            $save($ml);

            return $out('✓ The sending ports answer '.implode(', ', $list).' only');
        }
        if ($is('DELETE', '/mailer/access')) {
            $ml['access'] = [];
            $save($ml);

            return $out('✓ The sending ports answer everyone (a password is still needed)');
        }
        if ($is('PUT', '/mailer/enabled')) {
            $ml['enabled'] = filter_var($body['enabled'] ?? false, FILTER_VALIDATE_BOOL);
            $save($ml);

            return $out($ml['enabled'] ? '✓ Cipi Mailer is on' : '✓ Cipi Mailer is off: nothing is accepted; what is queued waits');
        }
        if ($is('POST', '/mailer/tls')) {
            return $job('mailer.tls');
        }
        if ($is('GET', '/mailer/domains')) {
            $rows = [];
            foreach ($ml['domains'] as $d => $dom) {
                $rows[] = ['domain' => $d, 'selector' => $dom['selector'], 'limit' => $dom['limit'], 'sent_today' => $dom['sent'], 'created_at' => $dom['created_at'], 'users' => array_values(array_filter(array_keys($ml['users']), fn ($u) => str_ends_with($u, '@'.$d)))];
            }

            return [200, ['data' => ['domains' => $rows]]];
        }
        if ($is('POST', '/mailer/domains')) {
            $d = strtolower((string) ($body['domain'] ?? ''));
            if (preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $d) !== 1) {
                return [422, ['error' => "'{$d}' is not a domain"]];
            }
            if (isset($ml['domains'][$d])) {
                return [422, ['error' => "{$d} is there already"]];
            }
            $ml['domains'][$d] = ['selector' => (string) ($body['selector'] ?? 'cipi'.gmdate('Y')), 'limit' => (int) ($body['limit'] ?? 500), 'sent' => 0, 'created_at' => gmdate('Y-m-d\TH:i:s\Z'), 'dmarc' => false];
            $user = "noreply@{$d}";
            $ml['users'][$user] = ['limit' => 0, 'sent' => 0, 'created_at' => gmdate('Y-m-d\TH:i:s\Z')];
            $save($ml);

            return [200, ['data' => ['domain' => $d, 'selector' => $ml['domains'][$d]['selector'], 'limit' => $ml['domains'][$d]['limit'], 'records' => demoSixMailerRecords($d, $ml['domains'][$d]),
                'user' => ['user' => $user, 'password' => substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(24))), 0, 24), 'host' => $ml['hostname'], 'port' => $ml['port'], 'implicit' => $ml['implicit']]]]];
        }
        if (preg_match('#^/mailer/domains/([a-z0-9.-]+)(/limit|/rotate)?$#', $route, $mm) === 1) {
            $d = $mm[1];
            if (! isset($ml['domains'][$d])) {
                return [404, ['error' => "No domain '{$d}' — cipi mailer domain list"]];
            }
            $sub = $mm[2] ?? '';
            if ($method === 'GET' && $sub === '') {
                return [200, ['data' => ['domain' => $d, 'selector' => $ml['domains'][$d]['selector'], 'limit' => $ml['domains'][$d]['limit'], 'users' => array_values(array_filter(array_keys($ml['users']), fn ($u) => str_ends_with($u, '@'.$d))), 'records' => demoSixMailerRecords($d, $ml['domains'][$d])]]];
            }
            if ($method === 'PUT' && $sub === '/limit') {
                $ml['domains'][$d]['limit'] = (int) ($body['limit'] ?? 0);
                $save($ml);

                return $out("✓ {$d}: ".($ml['domains'][$d]['limit'] ?: 'no').' messages a day at most');
            }
            if ($method === 'POST' && $sub === '/rotate') {
                $old = $ml['domains'][$d]['selector'];
                $ml['domains'][$d]['selector'] = 'cipi'.gmdate('ymd');
                $save($ml);

                return [200, ['data' => ['domain' => $d, 'selector' => $ml['domains'][$d]['selector'], 'previous_selector' => $old, 'records' => demoSixMailerRecords($d, $ml['domains'][$d])]]];
            }
            if ($method === 'DELETE' && $sub === '') {
                unset($ml['domains'][$d]);
                foreach (array_keys($ml['users']) as $u) {
                    if (str_ends_with($u, '@'.$d)) {
                        unset($ml['users'][$u]);
                    }
                }
                $save($ml);

                return $out("✓ {$d} and its users are removed: its DKIM key is deleted");
            }
        }
        if ($is('GET', '/mailer/users')) {
            $rows = [];
            foreach ($ml['users'] as $u => $x) {
                $rows[] = ['user' => $u, 'domain' => explode('@', $u)[1], 'limit' => $x['limit'], 'sent_today' => $x['sent'], 'created_at' => $x['created_at']];
            }

            return [200, ['data' => ['users' => $rows]]];
        }
        if ($is('POST', '/mailer/users')) {
            $u = strtolower((string) ($body['user'] ?? ''));
            if (! str_contains($u, '@') || ! isset($ml['domains'][explode('@', $u)[1]])) {
                return [422, ['error' => 'A user is an address of one of the domains: orders@'.array_key_first($ml['domains'])]];
            }
            if (isset($ml['users'][$u])) {
                return [422, ['error' => "{$u} is there already"]];
            }
            $ml['users'][$u] = ['limit' => (int) ($body['limit'] ?? 0), 'sent' => 0, 'created_at' => gmdate('Y-m-d\TH:i:s\Z')];
            $save($ml);

            return [200, ['data' => ['user' => $u, 'password' => substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(24))), 0, 24), 'host' => $ml['hostname'], 'port' => $ml['port'], 'implicit' => $ml['implicit']]]];
        }
        if (preg_match('#^/mailer/users/([^/]+)(/password)?$#', $route, $mm) === 1) {
            $u = urldecode($mm[1]);
            if (! isset($ml['users'][$u])) {
                return [404, ['error' => "No user '{$u}'"]];
            }
            if ($method === 'POST' && ($mm[2] ?? '') === '/password') {
                return [200, ['data' => ['user' => $u, 'password' => substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(24))), 0, 24), 'host' => $ml['hostname'], 'port' => $ml['port'], 'implicit' => $ml['implicit']]]];
            }
            if ($method === 'DELETE') {
                unset($ml['users'][$u]);
                $save($ml);

                return $out("✓ {$u} is removed: it can no longer sign in");
            }
        }
        if ($is('PUT', '/mailer/relay')) {
            if (empty($body['host']) || empty($body['password'])) {
                return [422, ['error' => 'host and password: the relay, and its password on standard input']];
            }
            $ml['relay'] = ['host' => (string) $body['host'], 'port' => (int) ($body['port'] ?? 587), 'user' => (string) ($body['user'] ?? '')];
            $save($ml);

            return $out("✓ Mail leaves through {$ml['relay']['host']}:{$ml['relay']['port']} — its password is kept by Postfix, readable by root only");
        }
        if ($is('DELETE', '/mailer/relay')) {
            $ml['relay'] = null;
            $save($ml);

            return $out("✓ Mail leaves from this server again, to the recipients' port 25");
        }
        if ($is('POST', '/mailer/test')) {
            $to = (string) ($body['to'] ?? '');
            if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
                return [422, ['error' => "'{$to}' is not an address"]];
            }

            return $out("✓ Sent to {$to} from ".($body['from'] ?? array_key_first($ml['users'])).' — queue id 7HqP3s2Xw: look for it in the log below');
        }
        if ($is('GET', '/mailer/queue')) {
            return [200, ['data' => ['count' => count($ml['queue']), 'messages' => array_map(fn ($q) => ['at' => $q['at']] + $q, $ml['queue'])]]];
        }
        if ($is('POST', '/mailer/queue/flush')) {
            return $out('✓ Every message waiting is tried again now');
        }
        if ($method === 'DELETE' && preg_match('#^/mailer/queue(/([A-Za-z0-9]+))?$#', $route, $mm) === 1) {
            $ml['queue'] = isset($mm[2]) ? array_values(array_filter($ml['queue'], fn ($q) => $q['id'] !== $mm[2])) : [];
            $save($ml);

            return $out(isset($mm[2]) ? "✓ {$mm[2]} is deleted" : '✓ The queue is empty');
        }
        if ($is('GET', '/mailer/log')) {
            $rows = [];
            $users = array_keys($ml['users']);
            for ($i = 0; $i < 24; $i++) {
                $u = $users[$i % max(1, count($users))] ?? 'orders@shop-example.com';
                $status = $i === 5 ? 'deferred' : ($i === 11 ? 'bounced' : 'sent');
                $rows[] = ['at' => time() - $i * 1300, 'id' => strtoupper(substr(md5((string) $i), 0, 10)), 'from' => $u, 'user' => $u, 'domain' => explode('@', $u)[1], 'to' => ['anna.bianchi@gmail.com', 'info@studio-verdi.it', 'luca@outlook.com', 'mario.rossi@libero.it'][$i % 4],
                    'status' => $status, 'dsn' => $status === 'sent' ? '2.0.0' : ($status === 'deferred' ? '4.7.0' : '5.1.1'), 'relay' => ['gmail-smtp-in.l.google.com[142.250.27.26]:25', 'mx.studio-verdi.it[93.62.1.4]:25', 'outlook-com.olc.protection.outlook.com[52.101.68.3]:25', 'mx.libero.it[213.209.1.129]:25'][$i % 4],
                    'detail' => $status === 'sent' ? '250 2.0.0 OK' : ($status === 'deferred' ? '421 4.7.0 Try again later' : '550 5.1.1 The email account that you tried to reach does not exist')];
            }
            if (! empty($query['domain'])) {
                $rows = array_values(array_filter($rows, fn ($r) => $r['domain'] === $query['domain']));
            }
            $totals = ['sent' => 0, 'deferred' => 0, 'bounced' => 0, 'other' => 0];
            foreach ($rows as $r) {
                $totals[$r['status']]++;
            }

            return [200, ['data' => ['hours' => (int) ($query['hours'] ?? 24), 'totals' => $totals, 'domains' => (object) [], 'deliveries' => array_slice($rows, 0, (int) ($query['lines'] ?? 50))]]];
        }
    }

    // ── Cipi Storage ──
    if (preg_match('#^/storage(/|$)#', $route) === 1) {
        $st = demoSixStorage($s, $profile);
        $keep = function (array $st) use (&$s): void {
            $s['six']['storage'] = $st;
        };
        $said = fn (string $text) => [200, ['data' => ['output' => $text]]];
        if ($is('GET', '/storage')) {
            if (! $st['installed']) {
                return [200, ['data' => ['installed' => false, 'running' => false, 'health' => null, 'engine' => 'garage', 'version' => 'v2.1.0', 's3_endpoint' => '127.0.0.1:3900', 'region' => 'garage', 'endpoint' => null, 'data' => null, 'since' => null, 'buckets' => [], 'totals' => ['buckets' => 0, 'objects' => 0, 'bytes' => 0]]]];
            }
            $bk = [];
            foreach ($st['buckets'] as $n => $b) {
                $bk[] = demoSixBucketJson($n, $b, $st);
            }

            return [200, ['data' => ['installed' => true, 'running' => true, 'health' => 'healthy', 'engine' => 'garage', 'version' => 'v2.1.0', 's3_endpoint' => '127.0.0.1:3900', 'region' => 'garage', 'endpoint' => $st['endpoint'], 'data' => '/var/lib/cipi/storage', 'since' => $st['since'],
                'buckets' => $bk, 'totals' => ['buckets' => count($bk), 'objects' => array_sum(array_column($bk, 'objects')), 'bytes' => array_sum(array_column($bk, 'bytes'))]]]];
        }
        if ($is('POST', '/storage/install')) {
            return $job('storage.install');
        }
        if (! $st['installed']) {
            return [422, ['error' => 'Cipi Storage is not installed: cipi storage install']];
        }
        if ($is('GET', '/storage/buckets')) {
            $bk = [];
            foreach ($st['buckets'] as $n => $b) {
                $bk[] = demoSixBucketJson($n, $b, $st);
            }

            return [200, ['data' => ['buckets' => $bk, 'totals' => ['buckets' => count($bk), 'objects' => array_sum(array_column($bk, 'objects')), 'bytes' => array_sum(array_column($bk, 'bytes'))]]]];
        }
        if ($is('POST', '/storage/buckets')) {
            $n = (string) ($body['name'] ?? '');
            if (preg_match('/^[a-z0-9][a-z0-9-]{2,62}$/', $n) !== 1) {
                return [422, ['error' => "A bucket's name: 3 to 63 lower-case letters, digits and -"]];
            }
            if (isset($st['buckets'][$n])) {
                return [422, ['error' => "There is a bucket named '{$n}' already"]];
            }
            $st['buckets'][$n] = ['id' => substr(md5($n), 0, 4), 'objects' => 0, 'bytes' => 0, 'quota' => ['bytes' => demoSixQuota($body['quota'] ?? null), 'objects' => null], 'public' => false, 'domain' => null, 'apps' => [], 'keys' => [], 'lifecycle' => ['expire_days' => null, 'expire_prefix' => '', 'abort_days' => null], 'cors' => []];
            $keep($st);

            return $said("✓ Bucket '{$n}' is made — no key reaches it until allowed");
        }
        if ($is('GET', '/storage/keys')) {
            $rows = [];
            foreach ($st['keys'] as $k => $id) {
                $bks = [];
                foreach ($st['buckets'] as $n => $b) {
                    if (isset($b['keys'][$k])) {
                        $bks[] = ['name' => $n, 'scope' => $b['keys'][$k]];
                    }
                }
                $rows[] = ['id' => $id, 'name' => $k, 'buckets' => $bks];
            }

            return [200, ['data' => ['keys' => $rows]]];
        }
        if ($is('POST', '/storage/keys')) {
            $k = (string) ($body['name'] ?? '');
            if (preg_match('/^[a-z0-9][a-z0-9._-]{1,62}$/', $k) !== 1) {
                return [422, ['error' => "A key's name: lower-case letters, digits, . _ - — cipi storage key create uploads"]];
            }
            if (isset($st['keys'][$k])) {
                return [422, ['error' => "There is a key named '{$k}' already"]];
            }
            $id = 'GK'.bin2hex(random_bytes(12));
            $st['keys'][$k] = $id;
            $keep($st);

            return [200, ['data' => ['id' => $id, 'name' => $k, 'secret' => bin2hex(random_bytes(32))]]];
        }
        if ($method === 'DELETE' && preg_match('#^/storage/keys/([a-z0-9._-]+)$#', $route, $mm) === 1) {
            unset($st['keys'][$mm[1]]);
            foreach ($st['buckets'] as &$b) {
                unset($b['keys'][$mm[1]]);
            }
            unset($b);
            $keep($st);

            return $said("✓ Key '{$mm[1]}' is deleted: whatever used it is refused from now on");
        }
        if ($is('PUT', '/storage/endpoint')) {
            return $job('storage.endpoint', ['domain' => (string) ($body['domain'] ?? '')]);
        }
        if ($is('DELETE', '/storage/endpoint')) {
            $st['endpoint'] = null;
            $keep($st);

            return $said('✓ S3 answers on this server only (127.0.0.1:3900)');
        }
        if (preg_match('#^/storage/buckets/([a-z0-9-]+)(/[a-z]+(?:/[a-z0-9._-]+)?)?$#', $route, $mm) === 1) {
            $n = $mm[1];
            $sub = $mm[2] ?? '';
            if (! isset($st['buckets'][$n])) {
                return [404, ['error' => "No bucket '{$n}'"]];
            }
            $b = &$st['buckets'][$n];
            if ($method === 'GET' && $sub === '') {
                return [200, ['data' => demoSixBucketJson($n, $b, $st)]];
            }
            if ($method === 'DELETE' && $sub === '') {
                if ($b['objects'] > 0) {
                    return [422, ['error' => "'{$n}' is not empty: {$b['objects']} objects — empty it first (with any S3 client), then delete it"]];
                }
                unset($st['buckets'][$n]);
                $keep($st);

                return $said("✓ Bucket '{$n}' is deleted");
            }
            if ($method === 'PUT' && $sub === '/quota') {
                $b['quota'] = ['bytes' => demoSixQuota($body['quota'] ?? null), 'objects' => isset($body['max_objects']) && $body['max_objects'] !== '' ? (int) $body['max_objects'] : null];
                $keep($st);

                return $said("✓ {$n}: ".($b['quota']['bytes'] ? round($b['quota']['bytes'] / 1073741824).' GB at most' : 'no size limit'));
            }
            if (preg_match('#^/keys/([a-z0-9._-]+)$#', $sub, $km) === 1) {
                if (! isset($st['keys'][$km[1]])) {
                    return [404, ['error' => "No key '{$km[1]}'"]];
                }
                if ($method === 'PUT') {
                    $b['keys'][$km[1]] = (string) ($body['scope'] ?? 'read-write');
                    $keep($st);

                    return $said("✓ '{$km[1]}' may {$b['keys'][$km[1]]} '{$n}'");
                }
                unset($b['keys'][$km[1]]);
                $keep($st);

                return $said("✓ '{$km[1]}' no longer reaches '{$n}'");
            }
            if (preg_match('#^/apps/([a-z0-9]+)$#', $sub, $am) === 1) {
                if (! isset($s['apps'][$am[1]])) {
                    return [404, ['error' => "App '{$am[1]}' not found"]];
                }
                if ($method === 'PUT') {
                    $b['apps'][$am[1]] = (string) ($body['scope'] ?? 'read-write');
                    $keep($st);

                    return $said("✓ '{$am[1]}' reaches '{$n}' (".$b['apps'][$am[1]].')'.(empty($body['no_env']) ? " — its .env has AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, AWS_BUCKET={$n}, AWS_ENDPOINT=http://127.0.0.1:3900, AWS_USE_PATH_STYLE_ENDPOINT=true" : ''));
                }
                unset($b['apps'][$am[1]]);
                $keep($st);

                return $said("✓ '{$am[1]}' no longer reaches '{$n}'");
            }
            if ($sub === '/lifecycle') {
                $b['lifecycle'] = $method === 'PUT' ? ['expire_days' => isset($body['expire_days']) && $body['expire_days'] !== '' ? (int) $body['expire_days'] : null, 'expire_prefix' => (string) ($body['prefix'] ?? ''), 'abort_days' => isset($body['abort_days']) && $body['abort_days'] !== '' ? (int) $body['abort_days'] : null] : ['expire_days' => null, 'expire_prefix' => '', 'abort_days' => null];
                $keep($st);

                return $said($method === 'PUT' ? "✓ {$n}: its lifecycle is set" : "✓ {$n}: nothing expires");
            }
            if ($sub === '/cors') {
                $b['cors'] = $method === 'PUT' ? array_values(is_array($body['origins'] ?? null) ? $body['origins'] : preg_split('/[\s,]+/', (string) ($body['origins'] ?? ''), -1, PREG_SPLIT_NO_EMPTY)) : [];
                $keep($st);

                return $said($b['cors'] ? "✓ {$n}: browsers of ".implode(', ', $b['cors']).' may read and upload' : "✓ {$n}: no browser may reach it from another site");
            }
            if ($sub === '/public') {
                if ($method === 'PUT') {
                    return $job('storage.public', ['bucket' => $n, 'domain' => (string) ($body['domain'] ?? '')]);
                }
                $b['public'] = false;
                $b['domain'] = null;
                $keep($st);

                return $said("✓ {$n} is private again: only keys reach it");
            }
        }
    }

    // ── Encryption at rest (read only from the panel) ──
    if ($is('GET', '/encryption')) {
        $on = $profile === 'fra1';

        return [200, ['data' => $on ? ['enabled' => true, 'backing' => '/var/lib/cipi-crypt.img', 'device' => '/dev/mapper/cipi-crypt', 'key' => 'keyfile', 'cipher' => 'aes-xts-plain64', 'groups' => ['apps', 'databases', 'logs'],
            'unlocked' => true, 'paths' => 9, 'mounted_paths' => 9, 'plain_copies' => 0, 'size_bytes' => 42_949_672_960, 'used_bytes' => 17_394_617_344, 'cpu_aes' => true, 'created_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 40), 'apps' => array_keys($s['apps'])]
            : ['enabled' => false, 'backing' => null, 'device' => null, 'key' => null, 'cipher' => null, 'groups' => [], 'unlocked' => false, 'paths' => 0, 'mounted_paths' => 0, 'plain_copies' => 0, 'size_bytes' => 0, 'used_bytes' => 0, 'cpu_aes' => true, 'created_at' => null, 'apps' => []]]];
    }

    // ── Traffic ──
    if ($is('GET', '/traffic/timing')) {
        return [200, ['data' => ['enabled' => $s['six']['trTiming'] ?? ($profile !== 'nyc1'), 'vhosts' => count($s['apps'])]]];
    }
    if ($is('PUT', '/traffic/timing')) {
        return $job('traffic.timing.set', ['enabled' => filter_var($body['enabled'] ?? false, FILTER_VALIDATE_BOOL)]);
    }
    if ($is('GET', '/traffic')) {
        $range = (string) ($query['range'] ?? '24h');
        $rows = [];
        foreach (array_keys($s['apps']) as $name) {
            $j = demoSixTraffic($s, $name, $range, 1);
            $rows[] = ['app' => $name, 'requests' => $j['requests'], 'bytes' => $j['bytes'], 'visitors' => $j['visitors'], 'errors' => $j['statuses']['5xx'], 'not_found' => $j['codes']['404'], 'bots' => $j['bots']['share'], 'p95_ms' => $j['timing']['p95_ms'] ?? null];
        }

        return [200, ['data' => ['range' => $range, 'timing_enabled' => $s['six']['trTiming'] ?? ($profile !== 'nyc1'), 'apps' => $rows]]];
    }
    if ($app !== null && $method === 'GET' && preg_match('#^/apps/[a-z0-9]+/traffic$#', $route) === 1) {
        $range = (string) ($query['range'] ?? '24h');
        if (! in_array($range, ['1h', '6h', '24h', '7d', '30d'], true)) {
            return [422, ['error' => 'range is one of: 1h, 6h, 24h, 7d, 30d']];
        }

        return [200, ['data' => demoSixTraffic($s, $app, $range, max(1, min(100, (int) ($query['top'] ?? 10))))]];
    }

    // ── Analytics ──
    if ($is('GET', '/analytics')) {
        $rows = [];
        foreach (array_keys($s['apps']) as $name) {
            $st = demoSixAnState($s, $name);
            $rows[] = ['app' => $name, 'enabled' => $st['enabled'], 'since' => $st['since_at']] + array_intersect_key($st, array_flip(['retention_months', 'ip_days', 'returning_days', 'anonymize'])) + ['size_bytes' => $st['first'] === null ? 0 : 48_200_000];
        }

        return [200, ['data' => ['geo' => $s['six']['anGeo'] ?? ($profile === 'fra1'), 'apps' => $rows]]];
    }
    if ($is('GET', '/analytics/geo')) {
        $have = $s['six']['anGeo'] ?? ($profile === 'fra1');

        return [200, ['data' => ['installed' => $have, 'ranges' => $have ? 671204 : 0, 'built_at' => $have ? gmdate('c', time() - 86400 * 11) : null, 'source' => 'DB-IP (IP to Country Lite, CC BY 4.0)']]];
    }
    if ($is('POST', '/analytics/geo/update')) {
        return $job('analytics.geo.update');
    }
    if ($app !== null && $method === 'DELETE' && preg_match('#^/apps/[a-z0-9]+/analytics/_demo$#', $route) === 1) {
        unset($s['six']['an'][$app]);   // only in the demo: as seeded, so the smoke tests start alike

        return [200, ['data' => ['reset' => true]]];
    }
    if ($app !== null && preg_match('#^/apps/[a-z0-9]+/analytics(/purge)?$#', $route, $mm) === 1) {
        $purge = isset($mm[1]);
        if ($method === 'GET' && ! $purge) {
            return demoSixAnShow($s, $app, $query);
        }
        if ($method === 'POST' && ! $purge) {
            return $job('analytics.on', ['app' => $app] + array_intersect_key($body, array_flip(['retention', 'ip_days', 'returning_days', 'anonymize'])));
        }
        if ($method === 'PUT' && ! $purge) {
            $st = demoSixAnState($s, $app);
            $set = is_array($body['settings'] ?? null) ? $body['settings'] : [];
            foreach (['retention' => 'retention_months', 'ip_days' => 'ip_days', 'returning_days' => 'returning_days', 'anonymize' => 'anonymize'] as $in => $key) {
                if (array_key_exists($in, $set)) {
                    $st[$key] = $key === 'anonymize' ? filter_var($set[$in], FILTER_VALIDATE_BOOL) : (int) $set[$in];
                }
            }
            unset($st['since_at']);
            $s['six']['an'][$app] = $st;

            return [200, ['data' => ['output' => "✓ Analytics of '{$app}': {$st['retention_months']} months kept, client addresses ".($st['ip_days'] === 0 ? 'never kept' : "kept {$st['ip_days']} days").($st['anonymize'] ? ', cut to their network' : '')]]];
        }
        if ($method === 'DELETE' && ! $purge) {
            return $job('analytics.off', ['app' => $app, 'purge' => ! empty($body['purge'])]);
        }
        if ($method === 'POST' && $purge) {
            return $job('analytics.purge', ['app' => $app, 'before' => $body['before'] ?? null]);
        }
    }

    // ── The Optimizer ──
    if ($is('GET', '/optimizer')) {
        $rows = [];
        foreach (array_keys($s['apps']) as $name) {
            $st = demoSixOptStatus($s, $name);
            $rows[] = ['app' => $name, 'enabled' => $st['enabled'], 'applied_at' => $st['applied_at'], 'version' => $st['version'], 'summary' => $st['summary']];
        }

        return [200, ['data' => ['engine' => $s['six']['optEngine'] ?? ($profile === 'fra1'), 'apps' => $rows]]];
    }
    if ($is('GET', '/optimizer/engine')) {
        $ready = $s['six']['optEngine'] ?? ($profile === 'fra1');

        return [200, ['data' => ['installed' => $ready, 'version' => $ready ? '0.8.9' : null]]];
    }
    if ($is('POST', '/optimizer/engine/install')) {
        return $job('optimizer.engine.install');
    }
    if ($app !== null && preg_match('#^/apps/[a-z0-9]+/optimizer(/.*)?$#', $route, $mm) === 1) {
        $sub = $mm[1] ?? '';
        $opt = $s['six']['opt'][$app] ?? demoSixOptSeed($app);
        $json = fn ($v) => is_array($v) ? $v : json_decode((string) $v, true);
        if ($method === 'DELETE' && $sub === '/_demo') {
            // Only in the demo: the app's Optimizer as it was seeded, so the smoke tests start alike.
            unset($s['six']['opt'][$app]);

            return [200, ['data' => ['reset' => true]]];
        }
        if ($method === 'GET' && $sub === '') {
            return [200, ['data' => demoSixOptStatus($s, $app)]];
        }
        if ($method === 'PUT' && $sub === '') {
            return $job('optimizer.state', ['app' => $app, 'enabled' => ! empty($body['enabled'])]);
        }
        if ($method === 'GET' && $sub === '/rules') {
            return isset($opt['applied']) ? [200, ['data' => $opt['applied']]] : [422, ['error' => "Nothing has been applied for '{$app}' yet"]];
        }
        if ($method === 'PUT' && $sub === '/rules') {
            $source = isset($body['rules']) ? $json($body['rules']) : $opt['source'];
            if (! is_array($source)) {
                return [422, ['error' => 'the rules are an object: {"rules": […]}']];
            }
            if (($bad = demoSixOptRefusal($source)) !== null) {
                return [422, ['error' => $bad]];
            }

            return $job('optimizer.apply', ['app' => $app, 'source' => $source]);
        }
        if ($method === 'POST' && $sub === '/init') {
            if ($opt['source'] === null) {
                $opt['source'] = ['enabled' => true, 'rules' => [['id' => 'site', 'match' => '/*', 'note' => 'Every page: start here', 'set' => ['header.X-Content-Type-Options' => 'nosniff']]]];
                $s['six']['opt'][$app] = $opt;
            }

            return [200, ['data' => ['output' => "✓ /home/{$app}/optimizer.json written — edit it, then apply"]]];
        }
        if ($method === 'POST' && $sub === '/preview') {
            $source = isset($body['rules']) ? $json($body['rules']) : ($opt['applied'] ?? $opt['source']);
            if (is_array($source) && ($bad = demoSixOptRefusal($source)) !== null) {
                return [422, ['error' => $bad]];
            }
            $path = (string) ($body['path'] ?? '/');
            $title = $source['rules'][0]['rules'][0]['set']['title'] ?? ($source['rules'][0]['set']['title'] ?? null);
            $before = "<!doctype html>\n<html lang=\"en\">\n<head>\n<title>ACME Shoes</title>\n</head>\n<body>\n<h1>ACME Shoes</h1>\n<img class=\"product\" src=\"/img/derby.jpg\">\n</body>\n</html>";
            $after = "<!doctype html>\n<html lang=\"it\">\n<head>\n<title>".($title ?? 'Shop')."</title>\n<meta name=\"description\" content=\"Scarpe fatte a mano in Italia, spedite in 48 ore.\">\n<link rel=\"canonical\" href=\"https://shop.example.com{$path}\">\n</head>\n<body>\n<h1>Shop</h1>\n<img class=\"product\" src=\"/img/derby.jpg\" loading=\"lazy\" decoding=\"async\">\n</body>\n</html>";
            $diff = "--- the app's page\n+++ what a visitor gets\n@@ -1,10 +1,12 @@\n <!doctype html>\n-<html lang=\"en\">\n+<html lang=\"it\">\n <head>\n-<title>ACME Shoes</title>\n+<title>".($title ?? 'Shop')."</title>\n+<meta name=\"description\" content=\"Scarpe fatte a mano in Italia, spedite in 48 ore.\">\n+<link rel=\"canonical\" href=\"https://shop.example.com{$path}\">\n </head>\n <body>\n-<h1>ACME Shoes</h1>\n-<img class=\"product\" src=\"/img/derby.jpg\">\n+<h1>Shop</h1>\n+<img class=\"product\" src=\"/img/derby.jpg\" loading=\"lazy\" decoding=\"async\">\n </body>\n </html>";

            return [200, ['data' => ['app' => $app, 'path' => $path, 'draft' => isset($body['rules']), 'changed' => true, 'before_bytes' => strlen($before), 'after_bytes' => strlen($after), 'added' => 6, 'removed' => 4, 'diff' => $diff, 'before' => $before, 'after' => $after]]];
        }
        if ($method === 'GET' && $sub === '/versions') {
            $rows = [];
            foreach ($opt['versions'] as $v => $t) {
                $rows[] = ['version' => (int) $v, 'applied_at' => gmdate('c', $t), 'summary' => ['rules' => 5 - (7 - (int) $v), 'redirects' => 3]];
            }

            return [200, ['data' => ['current' => $opt['version'], 'versions' => $rows]]];
        }
        if ($method === 'POST' && $sub === '/rollback') {
            return $job('optimizer.rollback', ['app' => $app, 'version' => $body['version'] ?? null]);
        }
        if (preg_match('#^/tm/([a-z]{2}(-[a-z]{2})?)$#', $sub, $lm) === 1) {
            $lang = $lm[1];
            if ($method === 'PUT') {
                $entries = $json($body['entries'] ?? null);
                if (! is_array($entries)) {
                    return [422, ['error' => 'entries is an object: {"text": "translation"}']];
                }
                foreach ($entries as $k => $v) {
                    if ($v === null) {
                        unset($opt['tm'][$lang][$k]);
                    } else {
                        $opt['tm'][$lang][$k] = (string) $v;
                        $opt['missing'][$lang] = array_values(array_diff($opt['missing'][$lang] ?? [], [$k]));
                    }
                }
                $s['six']['opt'][$app] = $opt;

                return [200, ['data' => ['output' => '✓ '.count($entries)." text(s) of {$lang} saved — they are served at the next apply"]]];
            }

            return [200, ['data' => ['language' => $lang, 'file' => "/home/{$app}/optimizer/tm/{$lang}.json", 'count' => count($opt['tm'][$lang] ?? []), 'translations' => (object) ($opt['tm'][$lang] ?? [])]]];
        }
        if ($sub === '/missing') {
            if ($method === 'DELETE') {
                $opt['missing'] = [];
                $s['six']['opt'][$app] = $opt;

                return [200, ['data' => ['app' => $app, 'count' => 0, 'missing' => []]]];
            }
            $rows = [];
            foreach ($opt['missing'] as $lang => $texts) {
                if (empty($query['lang']) || $query['lang'] === $lang) {
                    foreach ($texts as $text) {
                        $rows[] = ['lang' => $lang, 'text' => $text];
                    }
                }
            }

            return [200, ['data' => ['app' => $app, 'count' => count($rows), 'missing' => $rows]]];
        }
        if ($method === 'POST' && $sub === '/images') {
            return $job('optimizer.images', ['app' => $app, 'formats' => $body['formats'] ?? 'webp']);
        }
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
        case 'secscan.on':
            $s['six']['scan'][$app] = ['enabled' => true, 'since' => gmdate('c')] + (array) ($p['settings'] ?? []) + ($s['six']['scan'][$app] ?? demoSixScanSeed($app));

            return [true, "→ The Security Scanner for '{$app}'\n  ✓ engines: nuclei, testssl.sh, trivy\n  ✓ scheduled\n✓ On — the first scan: cipi secscan {$app} scan", ['app' => $app, 'enabled' => true]];
        case 'secscan.off':
            $s['six']['scan'][$app] = ['enabled' => false, 'marks' => []] + ($s['six']['scan'][$app] ?? demoSixScanSeed($app));

            return [true, "✓ The Security Scanner is off for '{$app}'".(! empty($p['purge']) ? ' — its reports and its register are deleted' : ' — its reports are kept'), ['app' => $app, 'enabled' => false]];
        case 'secscan.scan':
            return [true, "→ Scanning '{$app}' ({$p['profile']})\n  ✓ Cipi's own checks: 48 checks, 5 failed\n  ✓ nuclei: 1 finding\n  ✓ testssl.sh: 1 finding\n  ✓ trivy: 1 finding\n✓ Score 61 (D) — 0 new, 0 reopened, 0 fixed", ['app' => $app, 'score' => 61, 'grade' => 'D']];
        case 'secscan.tools.install':
            $s['six']['scanTools'] = ['nuclei' => true, 'testssl' => true, 'trivy' => true, 'wpscan' => true] + (($p['engines'] ?? '') === 'all' ? ['nikto' => true, 'semgrep' => true, 'zap' => true] : []) + ($s['six']['scanTools'] ?? []);

            return [true, "→ Installing the engines (".($p['engines'] ?? 'standard').")\n  ✓ nuclei\n  ✓ testssl.sh\n  ✓ trivy\n  ✓ wpscan\n✓ Installed", null];
        case 'secscan.tools.update':
            return [true, "→ Nuclei's templates\n  ✓ up to date\n→ WPScan's database\n  ✓ up to date", null];
        case 'realip.set':
            $src = $p['source'];
            $headers = ['tunnel' => 'X-Forwarded-For', 'proxy' => 'X-Forwarded-For', 'fastly' => 'Fastly-Client-IP', 'bunny' => 'X-Real-IP', 'cloudfront' => 'X-Forwarded-For', 'url' => 'X-Forwarded-For', 'proxy-protocol' => 'proxy_protocol'];
            $addresses = match ($src) {
                'tunnel' => ['127.0.0.1', '::1'],
                'fastly' => ['23.235.32.0/20', '43.249.72.0/22', '103.244.50.0/24', '103.245.222.0/23', '104.156.80.0/20', '146.75.0.0/17', '151.101.0.0/16', '157.52.64.0/18'],
                'bunny' => array_map(fn ($i) => "185.93.{$i}.0/24", range(1, 31)),
                'cloudfront' => array_map(fn ($i) => "13.{$i}.0.0/16", range(32, 120)),
                'url' => ['198.51.100.0/24', '203.0.113.10'],
                default => $p['addresses'] ?? [],
            };
            $s['firewall']['real_ip'] = ['enabled' => true, 'provider' => $src, 'header' => $src === 'proxy-protocol' ? 'proxy_protocol' : ($p['header'] ?: $headers[$src]), 'kept_by' => 'real-ip', 'ranges' => count($addresses),
                'refreshed_at' => gmdate('Y-m-d\TH:i:s\Z'), 'nightly_refresh' => in_array($src, ['fastly', 'bunny', 'cloudfront', 'url'], true), 'can_disable' => true, 'bans_active' => true,
                'addresses' => count($addresses) <= 50 ? $addresses : null, 'url' => $p['url'] ?? null, 'port' => $src === 'proxy-protocol' ? (int) ($p['port'] ?: 8443) : null];

            return [true, "→ nginx's real_ip for {$src}\n  ✓ ".count($addresses)." addresses believed\n  ✓ nginx -t\n  ✓ nginx reloaded\n✓ nginx takes the visitor's address from {$src} now", null];
        case 'sshport.move':
            $prev = $s['six']['sshport']['port'] ?? 22;
            $s['six']['sshport'] = ['port' => $prev, 'pending' => ['port' => $p['port'], 'previous' => $prev, 'until' => gmdate('Y-m-d\TH:i:s\Z', time() + 1800)], 'changed_at' => null];

            return [true, "→ SSH on port {$p['port']} as well as {$prev}\n  ✓ sshd: ports {$prev} and {$p['port']}\n  ✓ firewall: {$p['port']}/tcp open\n  ✓ fail2ban: watches both\n✓ Sign in again through port {$p['port']}, then confirm — or it goes back to {$prev} by itself in 30 minutes", null];
        case 'sshport.confirm':
            $sp = $s['six']['sshport'];
            $s['six']['sshport'] = ['port' => $sp['pending']['port'], 'pending' => null, 'changed_at' => gmdate('Y-m-d\TH:i:s\Z')];

            return [true, "✓ SSH answers on port {$sp['pending']['port']} only — {$sp['pending']['previous']} is closed", null];
        case 'sshport.revert':
            $sp = $s['six']['sshport'];
            $s['six']['sshport'] = ['port' => $sp['pending']['previous'], 'pending' => null, 'changed_at' => $sp['changed_at'] ?? null];

            return [true, "✓ Back to port {$sp['pending']['previous']} only", null];
        case 'swap.resize':
            $s['six']['swap'] = ['enabled' => true, 'swappiness' => $s['six']['swap']['swappiness'] ?? 10, 'size_mb' => $p['size_mb']];

            return [true, "✓ Swap is {$p['size_mb']} MB", null];
        case 'swap.state':
            $s['six']['swap'] = ['enabled' => $p['enabled']] + ($s['six']['swap'] ?? ['size_mb' => 2048, 'swappiness' => 10]);

            return [true, $p['enabled'] ? '✓ Swap is on' : '✓ Swap is off — the file is kept', null];
        case 'swap.swappiness':
            $s['six']['swap'] = ['swappiness' => $p['value']] + ($s['six']['swap'] ?? ['enabled' => true, 'size_mb' => 2048]);

            return [true, "✓ Swappiness {$p['value']} — kept across reboots", null];
        case 'pitr.on':
            $s['six']['pitr'] = ['enabled' => true, 'days' => $p['days']];

            return [true, "→ Point-in-time recovery\n  ✓ binary log on (ROW), kept {$p['days']} days\n  ✓ MariaDB restarted\n  ✓ a base of every database\n✓ On: every database can be recovered at any second from now", null];
        case 'pitr.off':
            $s['six']['pitr'] = ['enabled' => false, 'days' => 7];

            return [true, '✓ Off — the bases and the binary logs are kept until they are older than the days kept', null];
        case 'pitr.base':
            return [true, '✓ A base of '.($p['database'] ?: 'every database').' — it is the start of a recovery from now', null];
        case 'pitr.recover':
            $new = $p['as'] ?: $p['db'].'_'.gmdate('md_Hi');

            return [true, "→ {$p['db']} as it was at ".($p['to'] ?? $p['ago'].' ago')."\n  ✓ base of ".gmdate('Y-m-d', strtotime('today'))." 03:10\n  ✓ 4 binary logs replayed, 18233 statements\n✓ Recovered into {$new} — the database in use was not touched\nDatabase: {$new}", null];
        case 'slowlog.on':
            $s['six']['slowlog'] = ['enabled' => true, 'seconds' => $p['seconds'], 'no_index' => $p['no_index']];

            return [true, "✓ The slow query log is on: queries over {$p['seconds']} s".($p['no_index'] ? ', and every query that uses no index' : ''), null];
        case 'slowlog.off':
            $s['six']['slowlog'] = ['enabled' => false, 'seconds' => $s['six']['slowlog']['seconds'] ?? 1, 'no_index' => false];

            return [true, '✓ The slow query log is off — what it has is kept', null];
        case 'slowlog.clear':
            return [true, '✓ The slow query log is empty', null];
        case 'docker.install':
            $s['six']['docker'] = ['installed' => true, 'services' => demoSixDocker($s, $s['six']['profile'] ?? 'fra1')['services']];

            return [true, "→ Docker Engine\n  ✓ docker-ce 27.4.1\n  ✓ its ports bound to 127.0.0.1 only\n  ✓ logs rotated (10 MB × 3)\n✓ Docker is installed", null];
        case 'docker.add':
            $dk = demoSixDocker($s, $s['six']['profile'] ?? 'fra1');
            $port = 41010 + count($dk['services']) * 2;
            $when = gmdate('Y-m-d\TH:i:s\Z');
            if (($p['kind'] ?? 'preset') === 'image') {
                $ports = array_map(fn ($c, $i) => [(int) $c, $port + $i], explode(',', $p['port']), array_keys(explode(',', $p['port'])));
                $dk['services'][$p['name']] = ['kind' => 'image', 'preset' => null, 'image' => str_contains($p['image'], ':') || str_contains($p['image'], '@') ? $p['image'] : $p['image'].':latest', 'ports' => $ports,
                    'volume' => $p['volume'] ? "/var/lib/cipi/docker/{$p['name']}/data" : null, 'memory' => $p['memory'] ?: '512m', 'cpus' => $p['cpus'] ?: '1', 'app' => $p['app'] ?: null, 'status' => 'running',
                    'env' => $p['env'], 'hints' => [], 'command' => $p['command'] ?: null, 'created_at' => $when];
                $s['six']['docker'] = $dk;

                return [true, "→ Starting '{$p['name']}' ({$dk['services'][$p['name']]['image']})...\n  ✓ image pulled\n✓ '{$p['name']}' is running: ".implode(', ', array_map(fn ($x) => "127.0.0.1:{$x[1]} (its {$x[0]})", $ports)).' — reachable from this server only', null];
            }
            if (in_array($p['kind'] ?? '', ['git', 'staged'], true)) {
                if (! empty($p['missing'])) {
                    return [false, "✗ No compose file was sent for '{$p['name']}': cipi docker stage {$p['name']} < compose.yml", null];
                }
                $containers = $p['kind'] === 'git'
                    ? [['service' => 'app', 'image' => null, 'build' => true], ['service' => 'redis', 'image' => 'redis:7-alpine', 'build' => false]]
                    : array_map(fn ($c) => ['service' => $c['service'], 'image' => $c['image'], 'build' => $c['build']], $dk['staged'][$p['name']]);
                $ports = [];
                foreach ($p['kind'] === 'git' ? [['service' => 'app', 'ports' => [['container' => 8080]]]] : $dk['staged'][$p['name']] as $c) {
                    foreach ($c['ports'] as $cp) {
                        $ports[] = [$cp['container'], $port + count($ports), $c['service']];
                    }
                }
                $source = $p['kind'] === 'git' ? ['type' => 'git', 'url' => $p['git'], 'file' => ($p['path'] ? rtrim($p['path'], '/').'/' : '').'compose.yml'] + ($p['branch'] ? ['branch' => $p['branch']] : []) : ['type' => 'compose', 'file' => 'compose.yml'];
                unset($dk['staged'][$p['name']]);
                $dk['services'][$p['name']] = ['kind' => 'project', 'preset' => null, 'image' => null, 'source' => $source, 'containers' => $containers, 'ports' => $ports, 'volume' => null,
                    'memory' => $p['memory'] ?: '512m', 'cpus' => $p['cpus'] ?: '1', 'app' => $p['app'] ?: null, 'status' => 'running', 'env' => $p['env'], 'hints' => [], 'created_at' => $when, 'updated_at' => null];
                $s['six']['docker'] = $dk;
                $list = implode(', ', array_column($containers, 'service'));

                return [true, ($p['kind'] === 'git' ? "→ Reading {$p['git']}".($p['branch'] ? " ({$p['branch']})" : '')."...\n" : '')."→ Checking {$source['file']}...\n→ Starting '{$p['name']}': ".implode(', ', array_map(fn ($c) => $c['service'].' ('.($c['build'] ? 'built here' : $c['image']).')', $containers))."...\n✓ '{$p['name']}' is running: {$list}".($ports ? ' — '.implode(', ', array_map(fn ($x) => "{$x[2]} 127.0.0.1:{$x[1]} → {$x[0]}", $ports)).', reachable from this server only' : ''), null];
            }
            $preset = array_values(array_filter(demoSixDockerPresets(), fn ($x) => $x['name'] === $p['preset']))[0];
            $ports = array_map(fn ($c, $i) => [$c, $port + $i], $preset['ports'], array_keys($preset['ports']));
            $secret = bin2hex(random_bytes(8));
            $env = match ($p['preset']) { 'rabbitmq' => ['RABBITMQ_DEFAULT_USER' => 'cipi', 'RABBITMQ_DEFAULT_PASS' => $secret], 'mongodb' => ['MONGO_INITDB_ROOT_USERNAME' => 'cipi', 'MONGO_INITDB_ROOT_PASSWORD' => $secret], default => [] };
            $hints = match ($p['preset']) {
                'mailpit' => ['MAIL_MAILER=smtp', 'MAIL_HOST=127.0.0.1', 'MAIL_PORT='.$ports[1][1], 'MAIL_ENCRYPTION=null'],
                'gotenberg' => ['GOTENBERG_URL=http://127.0.0.1:'.$ports[0][1]],
                'rabbitmq' => ['RABBITMQ_HOST=127.0.0.1', 'RABBITMQ_PORT='.$ports[0][1], 'RABBITMQ_USER=cipi', 'RABBITMQ_PASSWORD='.$secret],
                default => ['MONGODB_URI=mongodb://cipi:'.$secret.'@127.0.0.1:'.$ports[0][1]],
            };
            $dk['services'][$p['name']] = ['kind' => 'preset', 'preset' => $p['preset'], 'image' => $p['tag'] ? explode(':', $preset['image'])[0].':'.$p['tag'] : $preset['image'], 'ports' => $ports, 'volume' => $preset['volume'] ? "/var/lib/cipi/docker/{$p['name']}/data" : null,
                'memory' => $p['memory'] ?: '512m', 'cpus' => $p['cpus'] ?: '1', 'app' => $p['app'] ?: null, 'status' => 'running', 'env' => $env + ($p['env'] ?? []), 'hints' => $hints, 'created_at' => $when];
            $s['six']['docker'] = $dk;

            return [true, "→ {$p['name']} ({$p['preset']})\n  ✓ image pulled\n  ✓ started\n✓ '{$p['name']}' is running: ".implode(', ', array_map(fn ($x) => "127.0.0.1:{$x[1]}", $ports)).' — reachable from this server only', null];
        case 'docker.start':
        case 'docker.stop':
        case 'docker.restart':
        case 'docker.pull':
            $dk = demoSixDocker($s, $s['six']['profile'] ?? 'fra1');
            $dk['services'][$p['name']]['status'] = $op === 'docker.stop' ? 'exited' : 'running';
            if ($op === 'docker.pull' && ($dk['services'][$p['name']]['kind'] ?? '') === 'project') {
                $dk['services'][$p['name']]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z');
                $s['six']['docker'] = $dk;
                $src = $dk['services'][$p['name']]['source'];

                return [true, ($src['type'] === 'git' ? "→ Reading {$src['url']} again...\n" : '')."→ Checking {$src['file']}...\n→ Pulling and building...\n✓ '{$p['name']}' runs ".($src['type'] === 'git' ? 'the repository as it is now, ' : '').'its images as they are now', null];
            }
            $s['six']['docker'] = $dk;

            return [true, '✓ '.$p['name'].': '.['docker.start' => 'started', 'docker.stop' => 'stopped', 'docker.restart' => 'restarted', 'docker.pull' => 'its image pulled again, and restarted'][$op], null];
        case 'docker.remove':
            $dk = demoSixDocker($s, $s['six']['profile'] ?? 'fra1');
            unset($dk['services'][$p['name']]);
            $s['six']['docker'] = $dk;

            return [true, "✓ '{$p['name']}' is removed".($p['purge'] ? ' — its data too' : ' — its data is kept in /var/lib/cipi/docker/'.$p['name']), null];
        case 'balancer.create':
            $all = demoSixBalancers($s, $profile);
            $backs = [];
            foreach (array_values($p['backends']) as $i => $hp) {
                [$addr, $port] = array_pad(explode(':', (string) $hp, 2), 2, null);
                $backs[] = ['id' => $i + 1, 'address' => $addr, 'port' => (int) ($port ?: ($p['tcp'] ? 3306 : 80)), 'label' => '', 'weight' => 1, 'backup' => false, 'drain' => false, 'max_conns' => 0];
            }
            $health = ($p['health'] || $p['health_tcp']) ? ['path' => $p['tcp'] ? '' : ($p['health'] ?: '/'), 'expect' => '200-399', 'interval' => 10, 'rise' => 2, 'fall' => 3, 'timeout' => 3] : null;
            $all[$p['name']] = ($p['tcp'] ? ['mode' => 'tcp', 'port' => $p['port'], 'proxy_protocol' => false, 'allow' => []] : ['mode' => 'http', 'domain' => strtolower((string) $p['domain']), 'aliases' => [], 'scheme' => $p['scheme'], 'force_https' => false, 'tls' => false])
                + ['method' => $p['method'], 'backends' => $backs, 'next_id' => count($backs) + 1, 'health' => $health, 'canary' => null, 'routes' => [], 'options' => demoSixBalancerOptions($p['tcp'] ? 'tcp' : 'http'), 'maintenance' => false, 'created_at' => gmdate('Y-m-d\TH:i:s\Z')];
            $s['six']['balancers'] = $all;

            return [true, "→ Balancer '{$p['name']}'\n  ✓ nginx -t\n  ✓ nginx reloaded\n✓ Balancer '{$p['name']}' is up: ".($p['tcp'] ? "port {$p['port']}" : "http://{$p['domain']}").' → '.implode(', ', array_map(fn ($b) => "{$b['address']}:{$b['port']}", $backs)), null];
        case 'balancer.apply':
            $all = demoSixBalancers($s, $profile);
            $e = array_merge($all[$p['name']], array_intersect_key($p['config'], array_flip(['aliases', 'scheme', 'method', 'backends', 'health', 'canary', 'routes', 'options', 'maintenance', 'force_https', 'allow', 'proxy_protocol'])));
            $next = $e['next_id'];
            foreach ($e['backends'] as &$b) {
                $b += ['label' => '', 'weight' => 1, 'backup' => false, 'drain' => false, 'max_conns' => 0, 'port' => $e['mode'] === 'tcp' ? 3306 : 80];
                if (empty($b['id'])) {
                    $b['id'] = $next++;
                }
            }
            unset($b);
            $e['next_id'] = $next;
            $all[$p['name']] = $e;
            $s['six']['balancers'] = $all;

            return [true, "→ Balancer '{$p['name']}'\n  ✓ checked\n  ✓ nginx -t\n  ✓ nginx reloaded\n✓ Applied", null];
        case 'balancer.drain':
        case 'balancer.undrain':
            $all = demoSixBalancers($s, $profile);
            foreach ($all[$p['name']]['backends'] as &$b) {
                if ($b['id'] === $p['backend']) {
                    $b['drain'] = $op === 'balancer.drain';
                }
            }
            unset($b);
            $s['six']['balancers'] = $all;

            return [true, $op === 'balancer.drain' ? "✓ #{$p['backend']} gets no new request: the ones it has end, then it is free for maintenance" : "✓ #{$p['backend']} takes requests again", null];
        case 'balancer.maintenance':
            $all = demoSixBalancers($s, $profile);
            $all[$p['name']]['maintenance'] = $p['enabled'];
            $s['six']['balancers'] = $all;

            return [true, $p['enabled'] ? '✓ Every request gets the maintenance page (503)' : '✓ The backends answer again', null];
        case 'balancer.domain':
            $all = demoSixBalancers($s, $profile);
            $all[$p['name']]['domain'] = $p['domain'];
            $all[$p['name']]['tls'] = false;
            $s['six']['balancers'] = $all;

            return [true, "✓ Balancer '{$p['name']}' answers {$p['domain']} — its certificate: cipi balancer ssl {$p['name']}", null];
        case 'balancer.ssl':
            $all = demoSixBalancers($s, $profile);
            $all[$p['name']]['tls'] = true;
            $all[$p['name']]['force_https'] = $p['force_https'];
            $s['six']['balancers'] = $all;

            return [true, "→ Let's Encrypt for {$all[$p['name']]['domain']}\n  ✓ certificate\n✓ https://{$all[$p['name']]['domain']} is served by the balancer '{$p['name']}'", null];
        case 'balancer.check':
            return [true, "→ Health of the backends\n  ✓ #1 200 in 38 ms\n  ✓ #2 200 in 41 ms\n  ✗ #3 502 in 3000 ms — out until it passes 2 checks\n  ✓ #4 200 in 52 ms", null];
        case 'balancer.delete':
            $all = demoSixBalancers($s, $profile);
            unset($all[$p['name']]);
            $s['six']['balancers'] = $all;

            return [true, "✓ Balancer '{$p['name']}' is deleted", null];
        case 'mailer.install':
            $s['six']['mailer'] = ['installed' => true, 'enabled' => true, 'hostname' => $p['hostname'], 'port' => $p['port'], 'implicit' => $p['implicit'] ? (int) $p['implicit'] : null, 'access' => [], 'relay' => null, 'tls' => false, 'since' => gmdate('Y-m-d\TH:i:s\Z'), 'domains' => [], 'users' => [], 'queue' => []];

            return [true, "→ Cipi Mailer\n  ✓ Postfix, OpenDKIM, a limiter\n  ✓ sign-in on {$p['port']} (STARTTLS)\n  ✓ firewall: {$p['port']}/tcp open\n  ✓ fail2ban watches the sign-ins\n✓ Installed as {$p['hostname']} — add a domain next", null];
        case 'mailer.tls':
            $m = $s['six']['mailer'] ?? demoSixMailer($s, $profile);
            $m['tls'] = true;
            $s['six']['mailer'] = $m;

            return [true, "→ Let's Encrypt for {$m['hostname']}\n  ✓ certificate\n  ✓ Postfix reloaded\n✓ The sending ports present a certificate clients trust", null];
        case 'storage.install':
            $s['six']['storage'] = ['installed' => true, 'endpoint' => null, 'since' => gmdate('Y-m-d\TH:i:s\Z'), 'buckets' => [], 'keys' => []];

            return [true, "→ Cipi Storage\n  ✓ Garage v2.1.0 (its checksum checked)\n  ✓ S3 on 127.0.0.1:3900\n  ✓ backed up with the server's backups\n✓ Installed — make a bucket next", null];
        case 'storage.endpoint':
            $st = demoSixStorage($s, $profile);
            $st['endpoint'] = $p['domain'];
            $s['six']['storage'] = $st;

            return [true, "→ https://{$p['domain']}\n  ✓ certificate\n  ✓ nginx in front of S3\n✓ S3 answers on https://{$p['domain']} — with a key", null];
        case 'storage.public':
            $st = demoSixStorage($s, $profile);
            $st['buckets'][$p['bucket']]['public'] = true;
            $st['buckets'][$p['bucket']]['domain'] = $p['domain'];
            $s['six']['storage'] = $st;

            return [true, "→ {$p['bucket']} on https://{$p['domain']}\n  ✓ certificate\n✓ Everyone can read {$p['bucket']} at https://{$p['domain']}/<object> — writing still needs a key", null];
        case 'cache.params':
            $s['apps'][$app]['info']['page_cache']['params'] = $p['params'];

            return [true, $p['params'] === [] ? "✓ '{$app}' has no tracking parameters of its own: the usual ones (utm_*, fbclid, gclid…) still apply" : "✓ Tracking parameters of '{$app}': ".implode(' ', $p['params'])."\n  ✓ nginx -t\n  ✓ nginx reloaded", null];
        case 'cache.warm':
            $s['apps'][$app]['info']['page_cache']['warm'] = $p['enabled'];
            $s['apps'][$app]['info']['page_cache']['warm_max'] = max(1, min(200, $p['max']));

            return [true, $p['enabled'] ? "✓ After a purge or a deploy, the home page and up to {$p['max']} pages of the sitemap are asked for again" : '✓ Warming is off', null];
        case 'cache.warm.now':
            return [true, "→ Warming '{$app}'\n  ✓ sitemap.xml: 64 pages, 30 asked for\n  ✓ 30 pages cached in 4.2 s\n✓ Warm", null];
        case 'wp.update':
            $wp = $s['six']['wp'][$app] ?? demoSixWpSeed();
            $what = (string) ($p['what'] ?? 'all');
            $only = array_filter(is_array($p['only'] ?? null) ? $p['only'] : explode(',', (string) ($p['only'] ?? '')));
            $snap = null;
            if (empty($p['no_snapshot'])) {
                $snap = gmdate('Ymd-His');
                array_unshift($wp['snapshots'], ['id' => $snap, 'what' => $what, 'reason' => 'before update', 'at' => gmdate('Y-m-d\TH:i:s\Z'), 'version' => $wp['version'], 'paths' => $what === 'core' ? ['wp-admin', 'wp-includes', '*.php'] : ['wp-content/'.($what === 'all' ? '' : $what)], 'db_bytes' => 18_500_000, 'files_bytes' => 52_000_000]);
                $wp['snapshots'] = array_slice($wp['snapshots'], 0, 5);
            }
            $done = [];
            if (in_array($what, ['core', 'all'], true) && $wp['core_update']) {
                $done[] = "core {$wp['version']} → {$wp['core_update']['version']}";
                $wp['version'] = $wp['core_update']['version'];
                $wp['core_update'] = null;
            }
            foreach (['plugins', 'themes'] as $kind) {
                if (! in_array($what, [$kind, 'all'], true)) {
                    continue;
                }
                foreach ($wp[$kind] as &$row) {
                    if ($row['update'] === 'available' && ($only === [] || in_array($row['name'], $only, true))) {
                        $done[] = "{$row['name']} {$row['version']} → {$row['update_version']}";
                        $row['version'] = $row['update_version'];
                        $row['update'] = 'none';
                        $row['update_version'] = '';
                    }
                }
                unset($row);
            }
            $s['six']['wp'][$app] = $wp;

            return [true, "→ WordPress of '{$app}'\n".($snap ? "  ✓ snapshot {$snap} (database and files)\n" : '').implode('', array_map(fn ($l) => "  ✓ {$l}\n", $done ?: ['nothing to update']))."  ✓ the site answers (200)\n✓ Updated", ['ok' => true, 'snapshot' => $snap]];
        case 'wp.update.db':
            return [true, "✓ WordPress database is up to date", null];
        case 'wp.rollback':
            $wp = $s['six']['wp'][$app] ?? demoSixWpSeed();
            $id = $p['snapshot'] ?? ($wp['snapshots'][0]['id'] ?? null);
            foreach ($wp['snapshots'] as $snap) {
                if ($snap['id'] === $id) {
                    $wp['version'] = $snap['version'];
                }
            }
            $s['six']['wp'][$app] = $wp;

            return [true, "→ Back to snapshot {$id}\n  ✓ database\n  ✓ files\n  ✓ the site answers (200)\n✓ Restored", ['restored' => $id]];
        case 'traffic.timing.set':
            $s['six']['trTiming'] = ! empty($p['enabled']);

            return [true, $s['six']['trTiming'] ? "→ The time of each request, in every app's log\n  ✓ 10 sites\n  ✓ nginx -t\n  ✓ nginx reloaded\n✓ Timing is on: the new lines say how long each request took" : "✓ Timing is off", null];
        case 'analytics.on':
            $st = demoSixAnState($s, $app);
            unset($st['since_at']);
            $st['enabled'] = true;
            $st['first'] ??= time();
            foreach (['retention' => 'retention_months', 'ip_days' => 'ip_days', 'returning_days' => 'returning_days'] as $in => $key) {
                if (isset($p[$in]) && $p[$in] !== '') {
                    $st[$key] = (int) $p[$in];
                }
            }
            $st['anonymize'] = ! empty($p['anonymize']);
            $s['six']['an'][$app] = $st;

            return [true, "→ Analytics of '{$app}'\n  ✓ counted from nginx's access log, every 5 minutes\n  ✓ {$st['retention_months']} months kept\n✓ Analytics is on", ['enabled' => true]];
        case 'analytics.off':
            $st = demoSixAnState($s, $app);
            unset($st['since_at']);
            $st['enabled'] = false;
            if (! empty($p['purge'])) {
                $st['first'] = null;
            }
            $s['six']['an'][$app] = $st;

            return [true, "✓ Analytics is off for '{$app}'".(! empty($p['purge']) ? ' — what it had counted is deleted' : ' — what it counted is kept: cipi analytics '.$app.' purge'), ['enabled' => false]];
        case 'analytics.purge':
            $st = demoSixAnState($s, $app);
            unset($st['since_at']);
            if (empty($p['before'])) {
                $st['first'] = $st['enabled'] ? time() : null;
            } else {
                $st['first'] = max((int) $st['first'], (int) strtotime((string) $p['before']));
            }
            $s['six']['an'][$app] = $st;

            return [true, empty($p['before']) ? "✓ Everything counted for '{$app}' is deleted" : "✓ What '{$app}' counted before {$p['before']} is deleted", null];
        case 'analytics.geo.update':
            $s['six']['anGeo'] = true;

            return [true, "→ DB-IP IP to Country Lite (CC BY 4.0)\n  ✓ downloaded\n  ✓ 671204 ranges\n✓ Countries are told from now on", null];
        case 'optimizer.apply':
            $opt = $s['six']['opt'][$app] ?? demoSixOptSeed($app);
            $opt['version']++;
            $opt['source'] = $opt['applied'] = $p['source'];
            $opt['enabled'] = ($p['source']['enabled'] ?? true) !== false;
            $opt['applied_at'] = gmdate('c');
            $opt['versions'] = [$opt['version'] => time()] + $opt['versions'];
            $s['six']['opt'][$app] = $opt;
            $sum = demoSixOptSummary($opt['applied'], $opt);

            return [true, "→ Optimizer of '{$app}'\n  ✓ {$sum['rules']} rules, {$sum['redirects']} redirects\n  ✓ nginx -t\n  ✓ nginx reloaded\n✓ Applied — version {$opt['version']}", ['app' => $app, 'version' => $opt['version'], 'applied' => true]];
        case 'optimizer.state':
            $opt = $s['six']['opt'][$app] ?? demoSixOptSeed($app);
            $opt['enabled'] = ! empty($p['enabled']);
            $s['six']['opt'][$app] = $opt;

            return [true, $opt['enabled'] ? "✓ Optimizer is on for '{$app}'" : "✓ Optimizer is off for '{$app}': its pages are the app's own again. The rules stay in /home/{$app}/optimizer.json.", ['enabled' => $opt['enabled']]];
        case 'optimizer.rollback':
            $opt = $s['six']['opt'][$app] ?? demoSixOptSeed($app);
            $to = (int) ($p['version'] ?? ($opt['version'] - 1));
            $opt['version'] = $to;
            $opt['applied_at'] = gmdate('c');
            $s['six']['opt'][$app] = $opt;

            return [true, "✓ Back to version {$to}", ['version' => $to]];
        case 'optimizer.images':
            return [true, "→ Images of '{$app}' ({$p['formats']})\n✓ 412 images looked at, 388 smaller copies kept ({$p['formats']}) — 18240 KB less to send", null];
        case 'optimizer.engine.install':
            $s['six']['optEngine'] = true;

            return [true, "→ nginx's njs module\n  ✓ installed\n  ✓ nginx -t\n✓ The Optimizer's engine is ready", ['installed' => true]];
    }

    return [true, '✓ Done', null];
}
