<?php

/**
 * Demo: the notifications API of a Cipi server — channels, what each one
 * receives, the triggers, and how notifications are written. Invented data.
 * The staging profile has none of it (an older server, email only).
 */
function demoTriggerCatalog(): array
{
    $catalog = [
        'Deploy' => ['deploy_start' => 'Deploy started', 'deploy_success' => 'Deploy finished', 'deploy_fail' => 'Deploy failed', 'deploy_rollback' => 'Rolled back'],
        'Backup' => ['backup_success' => 'Backup finished', 'backup_fail' => 'Backup failed', 'backup_prune' => 'Old backups pruned', 'backup_restore' => 'Backup restored'],
        'Health' => ['health_down' => 'Health check down', 'health_up' => 'Health check back up', 'ssl_expiring' => 'Certificate expiring', 'ssl_renew_fail' => 'Certificate renewal failed'],
        'Monitor' => ['disk_high' => 'Disk filling up', 'memory_high' => 'Memory high', 'load_high' => 'Load high', 'service_down' => 'Service stopped', 'worker_down' => 'Worker stopped'],
        'Security' => ['ssh_login' => 'SSH login', 'sudo_use' => 'sudo used', 'malware_found' => 'Malware found', 'fail2ban_ban' => 'Address banned', 'firewall_change' => 'Firewall changed'],
        'Server' => ['cron_fail' => 'Cron job failed', 'reboot_required' => 'Reboot required', 'update_installed' => 'Updates installed', 'self_update' => 'Cipi updated'],
    ];
    $out = [];
    foreach ($catalog as $category => $triggers) {
        foreach ($triggers as $id => $label) {
            $out[] = ['id' => $id, 'label' => $label, 'category' => $category];
        }
    }

    return $out;
}

function demoNotificationsSeed(string $profile): array
{
    return [
        'channels' => [
            ['id' => 'smtp', 'type' => 'smtp', 'enabled' => true, 'host' => 'smtp.postmarkapp.com', 'port' => 587, 'user' => 'postmark-server-token', 'from' => 'cipi@example.com', 'to' => 'ops@example.com', 'tls' => true, 'events' => ['all']],
            ['id' => 'ops', 'type' => 'slack', 'enabled' => true, 'url' => 'https://hooks.slack.com/services/T0…/B0…/••••', 'events' => ['deploy', 'backup']],
            ['id' => 'oncall', 'type' => 'telegram', 'enabled' => true, 'chat_id' => '-1001234567890', 'token_set' => true, 'events' => ['urgent']],
            ['id' => 'audit', 'type' => 'webhook', 'enabled' => false, 'url' => 'https://hooks.example.com/cipi', 'secret_set' => true, 'events' => ['security']],
        ],
        'off' => ['deploy_start', 'backup_prune', 'update_installed'],
        'settings' => ['timezone' => $profile === 'fra1' ? 'Europe/Rome' : null, 'server_name' => null],
    ];
}

function demoNotificationsStatus(array $n, string $profile): array
{
    $catalog = demoTriggerCatalog();
    $categories = [];
    foreach ($catalog as $t) {
        $id = strtolower($t['category']);
        $categories[$id] ??= ['id' => $id, 'label' => $t['category'], 'triggers' => 0];
        $categories[$id]['triggers']++;
    }
    $zone = $n['settings']['timezone'] ?? null;
    $hostname = $profile.'-prod';
    $now = new DateTime('now', new DateTimeZone($zone ?: 'UTC'));

    return [
        'channels' => $n['channels'],
        'categories' => array_values($categories),
        'triggers' => ['enabled' => count($catalog) - count($n['off']), 'total' => count($catalog)],
        'settings' => [
            'timezone' => $zone,
            'server_timezone' => 'UTC',
            'server_name' => $n['settings']['server_name'] ?? null,
            'hostname' => $hostname,
            'now' => $now->format('Y-m-d H:i:s T'),
        ],
    ];
}

function demoNotificationTriggers(array $n): array
{
    $triggers = array_map(fn ($t) => $t + ['enabled' => ! in_array($t['id'], $n['off'], true)], demoTriggerCatalog());

    return ['triggers' => $triggers, 'enabled' => count(array_filter($triggers, fn ($t) => $t['enabled'])), 'total' => count($triggers)];
}

/** What a channel keeps of a request: its fields, with every secret as "set", never as its value. */
function demoChannelFrom(array $body, ?array $was): array
{
    $ch = $was ?? ['enabled' => true];
    foreach (['type', 'host', 'port', 'user', 'from', 'to', 'tls', 'chat_id', 'region', 'priority', 'access_key'] as $k) {
        if (array_key_exists($k, $body) && $body[$k] !== '' && $body[$k] !== null) {
            $ch[$k] = $body[$k];
        }
    }
    if (! empty($body['url'])) {
        $ch['url'] = preg_replace('#^(https?://[^/]+/).{12,}$#', '$1…', (string) $body['url']);
    }
    foreach (['password', 'api_key', 'secret_key', 'token', 'secret'] as $k) {
        if (! empty($body[$k])) {
            $ch[$k.'_set'] = true;
        }
    }
    if (! empty($body['clear_secret'])) {
        unset($ch['secret_set']);
    }
    if (array_key_exists('enabled', $body)) {
        $ch['enabled'] = (bool) $body['enabled'];
    }
    if (array_key_exists('events', $body)) {
        $ch['events'] = is_array($body['events']) && $body['events'] !== [] ? array_values($body['events']) : ['all'];
    }

    return $ch;
}

/** @return array{0: int, 1: array}|null */
function demoNotificationsRoute(string $method, string $route, array $body, array &$s, string $profile): ?array
{
    if (! str_starts_with($route, '/notifications')) {
        return null;
    }
    if ($profile === 'staging') {
        return [404, ['error' => 'Not found']];
    }
    $s['notifications'] ??= demoNotificationsSeed($profile);
    $n = &$s['notifications'];
    $find = function (string $id) use (&$n): ?int {
        foreach ($n['channels'] as $i => $ch) {
            if ($ch['id'] === $id) {
                return $i;
            }
        }

        return null;
    };

    if ($route === '/notifications' && $method === 'GET') {
        return [200, ['data' => demoNotificationsStatus($n, $profile)]];
    }
    if ($route === '/notifications/settings') {
        if ($method === 'PUT') {
            foreach (['timezone', 'server_name'] as $k) {
                if (array_key_exists($k, $body)) {
                    $n['settings'][$k] = $body[$k] === '' ? null : $body[$k];
                }
            }
        }

        return [200, ['data' => demoNotificationsStatus($n, $profile)['settings']]];
    }
    if ($route === '/notifications/triggers') {
        if ($method === 'PUT') {
            foreach ((array) ($body['triggers'] ?? $body) as $id => $on) {
                if (! is_string($id)) {
                    continue;
                }
                $n['off'] = array_values(array_diff($n['off'], [$id]));
                if (! $on) {
                    $n['off'][] = $id;
                }
            }
            foreach ((array) ($body['enable'] ?? []) as $id) {
                $n['off'] = array_values(array_diff($n['off'], [$id]));
            }
            foreach ((array) ($body['disable'] ?? []) as $id) {
                $n['off'] = array_values(array_unique([...$n['off'], $id]));
            }
        }

        return [200, ['data' => demoNotificationTriggers($n)]];
    }
    if ($route === '/notifications/triggers/reset' && $method === 'POST') {
        $n['off'] = [];

        return [200, ['data' => demoNotificationTriggers($n)]];
    }
    if ($route === '/notifications/channels' && $method === 'POST') {
        $type = (string) ($body['type'] ?? '');
        $id = $type === 'smtp' ? 'smtp' : (string) ($body['id'] ?? '');
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,30}$/', $id) !== 1) {
            return [422, ['error' => 'The channel id must be lowercase letters, digits and dashes', 'errors' => ['id' => ['Lowercase letters, digits and dashes.']]]];
        }
        if ($find($id) !== null) {
            return [409, ['error' => "A channel named '{$id}' already exists"]];
        }
        $n['channels'][] = ['id' => $id] + demoChannelFrom($body, null);

        return [201, ['data' => end($n['channels']), 'message' => "Channel '{$id}' added"]];
    }
    if (preg_match('#^/notifications/channels/([a-z0-9-]+|all)(/enable|/disable|/test)?$#', $route, $m) === 1) {
        [$id, $action] = [$m[1], $m[2] ?? ''];
        if ($action === '/test' && $method === 'POST') {
            if ($id === 'all') {
                $on = count(array_filter($n['channels'], fn ($ch) => ! empty($ch['enabled'])));

                return [200, ['data' => ['ok' => true, 'message' => "Test sent to {$on} channel".($on === 1 ? '' : 's')]]];
            }
            $i = $find($id);
            if ($i === null) {
                return [404, ['error' => "No channel named '{$id}'"]];
            }
            if (empty($n['channels'][$i]['enabled'])) {
                return [422, ['error' => 'The channel is paused: turn it on to test it']];
            }

            return [200, ['data' => ['ok' => true, 'message' => 'Test sent']]];
        }
        $i = $find($id);
        if ($i === null) {
            return [404, ['error' => "No channel named '{$id}'"]];
        }
        if ($action !== '' && $method === 'POST') {
            $n['channels'][$i]['enabled'] = $action === '/enable';

            return [200, ['data' => $n['channels'][$i]]];
        }
        if ($method === 'PUT') {
            $n['channels'][$i] = ['id' => $id] + demoChannelFrom($body, $n['channels'][$i]);

            return [200, ['data' => $n['channels'][$i], 'message' => "Channel '{$id}' saved"]];
        }
        if ($method === 'DELETE') {
            array_splice($n['channels'], $i, 1);

            return [200, ['data' => ['removed' => $id]]];
        }
    }

    return [404, ['error' => 'Not found']];
}
