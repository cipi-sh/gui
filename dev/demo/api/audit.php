<?php

/**
 * Demo: the audit trail of a server — what the API recorded and what the
 * server's own ledger holds (`sudo cipi` over SSH, cron, timers). Invented.
 */
function demoAuditRecords(array $s): array
{
    $apps = array_keys($s['apps'] ?? []);
    $app = $apps[0] ?? 'shop';
    $now = time();
    $seed = [
        ['api', 'api.request', 'POST', "/api/apps/{$app}/deploy", 202, $app, 'alice@example.com', '198.51.100.24'],
        ['server', 'ssh', 'app.env.edit', "cipi app env {$app} --set MAIL_MAILER=smtp MAIL_PASSWORD=***", null, $app, 'andrea', '203.0.113.77'],
        ['api', 'api.read', 'GET', "/api/apps/{$app}/env", 200, $app, 'alice@example.com', '198.51.100.24'],
        ['api', 'mcp.call', 'tool', 'app_deploy', 200, $app, 'mcp · claude', ''],
        ['api', 'auth.denied', 'DELETE', "/api/apps/{$app}", 403, $app, 'bob@example.com', '198.51.100.91'],
        ['server', 'cron', 'backup.run', 'cipi backup run nightly', null, '', 'root', ''],
        ['api', 'api.request', 'PUT', '/api/firewall/rules', 200, '', 'alice@example.com', '198.51.100.24'],
        ['server', 'systemd', 'self-update', 'cipi self-update', null, '', 'root', ''],
        ['api', 'api.request', 'POST', '/api/notifications/channels/ops/test', 200, '', 'alice@example.com', '198.51.100.24'],
        ['server', 'ssh', 'ssh.key.add', 'cipi ssh add --name=laptop-2026', null, '', 'andrea', '203.0.113.77'],
        ['api', 'api.read', 'GET', '/api/backups/key', 200, '', 'alice@example.com', '198.51.100.24'],
        ['api', 'api.request', 'POST', "/api/apps/{$app}/rollback", 202, $app, 'carol@example.com', '198.51.100.40'],
    ];
    $out = [];
    for ($i = 0; $i < 132; $i++) {
        [$source, $event, $a, $b, $status, $onApp, $who, $ip] = $seed[$i % count($seed)];
        $ts = gmdate('c', $now - $i * 5400 - ($i % 7) * 311);
        $seq = 4200 - $i;
        $out[] = $source === 'server'
            ? ['source' => 'server', 'seq' => $seq, 'ts' => $ts, 'origin' => $event, 'action' => $a, 'command' => $b, 'operator' => $who, 'sudo_user' => $who, 'key' => $who === 'root' ? '' : 'laptop-2026', 'key_fp' => $who === 'root' ? '' : 'SHA256:mF1v8Yt3x0uN6sQ2pZr9kL4wH7cJ5eB1aD3gK8', 'ip' => $ip, 'app' => $onApp]
            : ['source' => 'api', 'seq' => $seq, 'ts' => $ts, 'event' => $event, 'method' => $event === 'mcp.call' ? '' : $a, 'path' => $event === 'mcp.call' ? '' : $b, 'tool' => $event === 'mcp.call' ? $b : null, 'status' => $status, 'app' => $onApp, 'token' => ['name' => $event === 'mcp.call' ? 'mcp-agent' : 'panel'], 'actor' => $who, 'actor_ip' => $ip, 'ip' => '203.0.113.10'];
    }

    return $out;
}

/** @return array{0: int, 1: array}|null */
function demoAuditRoute(string $method, string $route, array $query, array $s, string $profile): ?array
{
    if ($method !== 'GET' || ! in_array($route, ['/audit-log', '/audit-log/verify'], true)) {
        return null;
    }
    if ($profile === 'staging') {
        return [404, ['error' => 'Not found']];
    }
    if ($route === '/audit-log/verify') {
        return [200, ['data' => ['chain' => 'ok', 'records' => 4200, 'first_seq' => 1, 'last_seq' => 4200, 'server' => $profile === 'fra1' ? ['chain' => 'ok', 'records' => 1873, 'first_seq' => 1, 'last_seq' => 1873] : ['chain' => 'unavailable', 'reason' => 'the server keeps no ledger yet: update Cipi on it']]]];
    }
    $rows = demoAuditRecords($s);
    $days = max(1, (int) ($query['days'] ?? 30));
    $since = time() - $days * 86400;
    $source = (string) ($query['source'] ?? 'all');
    $event = (string) ($query['event'] ?? '');
    $app = (string) ($query['app'] ?? '');
    $rows = array_values(array_filter($rows, function ($r) use ($since, $source, $event, $app, $profile) {
        if (strtotime($r['ts']) < $since) {
            return false;
        }
        if ($profile !== 'fra1' && $r['source'] === 'server') {
            return false; // the clients server: an API that does not read the server's ledger
        }
        if ($source !== 'all' && $r['source'] !== $source) {
            return false;
        }
        if ($event !== '' && ($r['source'] === 'server' ? 'cli.action' : $r['event']) !== $event) {
            return false;
        }

        return $app === '' || ($r['app'] ?? '') === $app;
    }));
    $per = max(1, min(200, (int) ($query['per_page'] ?? 50)));
    $page = max(1, (int) ($query['page'] ?? 1));
    $meta = ['total' => count($rows), 'per_page' => $per, 'page' => $page, 'days' => $days];
    if ($profile === 'fra1') {
        $meta['sources'] = ['api' => ['available' => true], 'server' => ['available' => true]];
    }

    return [200, ['data' => array_slice($rows, ($page - 1) * $per, $per), 'meta' => $meta]];
}
