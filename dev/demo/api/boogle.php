<?php

/**
 * A stand-in for a Boogle instance (errors and uptime), so the page of an
 * integration can be seen and tried in the demo: the admin API the panel's
 * Boogle connector calls — projects, exceptions, groups — answered from a
 * file. Invented data; nothing here is Boogle's own code.
 *
 *   http://127.0.0.1:8787/boogle        as the "Boogle address" of an account, any token
 */

declare(strict_types=1);

function boogleFixtures(): array
{
    $ago = fn (int $minutes) => gmdate('Y-m-d\TH:i:s\Z', time() - $minutes * 60);
    $projects = [
        ['id' => 1, 'title' => 'shop', 'url' => 'https://shop.example.com', 'uptime_enabled' => true, 'uptime_url' => null, 'group_id' => 1, 'total_exceptions' => 14, 'last_error_at' => $ago(42)],
        ['id' => 2, 'title' => 'blog', 'url' => 'https://blog.example.com', 'uptime_enabled' => true, 'uptime_url' => null, 'group_id' => 1, 'total_exceptions' => 3, 'last_error_at' => $ago(60 * 26)],
        ['id' => 3, 'title' => 'shopapi', 'url' => 'https://api.shop.example.com', 'uptime_enabled' => true, 'uptime_url' => 'https://api.shop.example.com/up', 'group_id' => 1, 'total_exceptions' => 27, 'last_error_at' => $ago(7)],
        ['id' => 4, 'title' => 'bakery', 'url' => 'https://bakery.example.org', 'uptime_enabled' => false, 'uptime_url' => null, 'group_id' => 2, 'total_exceptions' => 0, 'last_error_at' => null],
        ['id' => 5, 'title' => 'crm', 'url' => 'https://crm.example.net', 'uptime_enabled' => true, 'uptime_url' => null, 'group_id' => 2, 'total_exceptions' => 5, 'last_error_at' => $ago(60 * 24 * 4)],
        ['id' => 6, 'title' => 'internal tools', 'url' => null, 'uptime_enabled' => false, 'uptime_url' => null, 'group_id' => null, 'total_exceptions' => 1, 'last_error_at' => $ago(60 * 24 * 19)],
    ];
    foreach ($projects as $i => $project) {
        $projects[$i]['key'] = 'bgl_'.substr(hash('sha256', 'key'.$project['id']), 0, 24);
        $projects[$i]['api_token'] = substr(hash('sha256', 'token'.$project['id']), 0, 40);
    }
    $classes = [
        ['Illuminate\\Database\\QueryException', 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction', 'app/Actions/PlaceOrder.php', 88],
        ['Symfony\\Component\\HttpKernel\\Exception\\NotFoundHttpException', 'The route products/old-catalogue could not be found.', 'vendor/laravel/framework/src/Illuminate/Routing/AbstractRouteCollection.php', 44],
        ['TypeError', 'App\\Services\\Pricing::discount(): Argument #1 ($cart) must be of type App\\Models\\Cart, null given', 'app/Services/Pricing.php', 31],
        ['GuzzleHttp\\Exception\\ConnectException', 'cURL error 28: Operation timed out after 10002 milliseconds with 0 bytes received for https://payments.example.com/v2/intents', 'app/Payments/Gateway.php', 120],
        ['ErrorException', 'Undefined array key "utm_source"', 'app/Http/Middleware/TrackCampaign.php', 27],
        ['Illuminate\\Validation\\ValidationException', 'The given data was invalid.', 'app/Http/Controllers/CheckoutController.php', 63],
    ];
    $statuses = ['OPEN', 'OPEN', 'READ', 'OPEN', 'FIXED', 'DONE', 'OPEN', 'READ', 'OPEN', 'DONE'];
    $exceptions = [];
    foreach ([[3, 7], [1, 42], [3, 95], [1, 180], [2, 60 * 26], [3, 60 * 30], [1, 60 * 49], [5, 60 * 24 * 4], [3, 60 * 24 * 5], [6, 60 * 24 * 19]] as $i => [$projectId, $minutes]) {
        [$class, $error, $file, $line] = $classes[$i % count($classes)];
        $exceptions[] = [
            'id' => $i + 1, 'project_id' => $projectId, 'issue_code' => 'APP-'.(1040 + $i), 'class' => $class, 'exception' => $class, 'error' => $error,
            'file' => $file, 'line' => $line, 'status' => $statuses[$i], 'created_at' => $ago($minutes),
            'full_url' => 'https://shop.example.com/checkout', 'method' => $i % 2 ? 'POST' : 'GET', 'host' => 'shop.example.com', 'executor' => 'web', 'user' => null, 'http' => 500,
        ];
    }

    return [
        'projects' => $projects,
        'exceptions' => $exceptions,
        'groups' => [
            ['id' => 1, 'title' => 'Shop', 'issue_prefix' => 'APP', 'description' => 'The shop, its blog and its API'],
            ['id' => 2, 'title' => 'Clients', 'issue_prefix' => 'CLI', 'description' => 'Sites kept for clients'],
        ],
        'next' => 100,
    ];
}

function boogleRespond(int $code, array $payload): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/** A page as Laravel's paginator answers it: everything on the first. */
function booglePage(array $rows): array
{
    return ['data' => array_values($rows), 'total' => count($rows), 'current_page' => 1, 'next_page_url' => null];
}

function boogleHandle(string $method, string $path, array $body, array $query, string $statePath): never
{
    if (! preg_match('/^Bearer\s+\S+$/i', $_SERVER['HTTP_AUTHORIZATION'] ?? '')) {
        boogleRespond(401, ['message' => 'Unauthenticated.']);
    }
    $file = dirname($statePath).'/boogle.json';
    $lock = fopen($file.'.lock', 'c');
    flock($lock, LOCK_EX);
    $b = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    $b = is_array($b) && isset($b['projects']) ? $b : boogleFixtures();
    $save = function () use (&$b, $file): void {
        file_put_contents($file.'.tmp', json_encode($b, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        rename($file.'.tmp', $file);
    };
    $groupOf = function (?int $id) use (&$b): ?array {
        foreach ($b['groups'] as $group) {
            if ($group['id'] === $id) {
                return ['id' => $group['id'], 'title' => $group['title']];
            }
        }

        return null;
    };
    $project = fn (array $p) => $p + ['group' => $groupOf($p['group_id'] ?? null)];
    $titleOf = function (int $id) use (&$b): string {
        foreach ($b['projects'] as $p) {
            if ($p['id'] === $id) {
                return $p['title'];
            }
        }

        return '';
    };
    $exception = fn (array $e) => $e + ['project' => ['id' => $e['project_id'], 'title' => $titleOf($e['project_id'])]];
    $route = (string) preg_replace('#^/api/admin#', '', $path);
    $m = [];
    $is = function (string $verb, string $pattern) use ($method, $route, &$m): bool {
        return $method === $verb && preg_match('#^'.$pattern.'$#', $route, $m) === 1;
    };

    if ($is('GET', '/projects')) {
        boogleRespond(200, booglePage(array_map($project, $b['projects'])));
    }
    if ($is('POST', '/projects')) {
        $title = trim((string) ($body['title'] ?? ''));
        if ($title === '') {
            boogleRespond(422, ['message' => 'The title field is required.']);
        }
        $id = $b['next']++;
        $new = [
            'id' => $id, 'title' => $title, 'url' => $body['url'] ?? null, 'uptime_enabled' => (bool) ($body['uptime_enabled'] ?? false), 'uptime_url' => $body['uptime_url'] ?? null,
            'group_id' => isset($body['group_id']) && $body['group_id'] !== '' ? (int) $body['group_id'] : null, 'total_exceptions' => 0, 'last_error_at' => null,
            'key' => 'bgl_'.substr(hash('sha256', 'key'.$id), 0, 24), 'api_token' => substr(hash('sha256', 'token'.$id), 0, 40),
        ];
        $b['projects'][] = $new;
        $save();
        boogleRespond(201, $project($new));
    }
    if (preg_match('#^/projects/(\d+)$#', $route, $m) === 1) {
        foreach ($b['projects'] as $i => $p) {
            if ($p['id'] !== (int) $m[1]) {
                continue;
            }
            if ($method === 'GET') {
                boogleRespond(200, $project($p));
            }
            if ($method === 'PATCH' || $method === 'PUT') {
                foreach (['title', 'url', 'uptime_url'] as $key) {
                    if (array_key_exists($key, $body)) {
                        $b['projects'][$i][$key] = $body[$key] === '' ? null : $body[$key];
                    }
                }
                if (array_key_exists('uptime_enabled', $body)) {
                    $b['projects'][$i]['uptime_enabled'] = (bool) $body['uptime_enabled'];
                }
                if (array_key_exists('group_id', $body)) {
                    $b['projects'][$i]['group_id'] = $body['group_id'] === null || $body['group_id'] === '' ? null : (int) $body['group_id'];
                }
                $save();
                boogleRespond(200, $project($b['projects'][$i]));
            }
            if ($method === 'DELETE') {
                array_splice($b['projects'], $i, 1);
                $b['exceptions'] = array_values(array_filter($b['exceptions'], fn ($e) => $e['project_id'] !== (int) $m[1]));
                $save();
                boogleRespond(200, ['deleted' => true]);
            }
        }
        boogleRespond(404, ['message' => 'Project not found.']);
    }
    $status = strtoupper((string) ($query['status'] ?? ''));
    $matching = fn (array $rows) => array_values(array_filter($rows, fn ($e) => $status === '' || $e['status'] === $status));
    if ($is('GET', '/exceptions')) {
        boogleRespond(200, booglePage(array_map($exception, $matching($b['exceptions']))));
    }
    if ($is('GET', '/projects/(\d+)/exceptions')) {
        boogleRespond(200, booglePage(array_map($exception, $matching(array_filter($b['exceptions'], fn ($e) => $e['project_id'] === (int) $m[1])))));
    }
    if (preg_match('#^/projects/(\d+)/exceptions/(\d+)(/status)?$#', $route, $m) === 1) {
        foreach ($b['exceptions'] as $i => $e) {
            if ($e['id'] !== (int) $m[2] || $e['project_id'] !== (int) $m[1]) {
                continue;
            }
            if ($method === 'GET' && empty($m[3])) {
                boogleRespond(200, $exception($e));
            }
            if ($method === 'PATCH' && ! empty($m[3])) {
                $to = strtoupper((string) ($body['status'] ?? ''));
                if (! in_array($to, ['OPEN', 'READ', 'FIXED', 'DONE'], true)) {
                    boogleRespond(422, ['message' => 'The selected status is invalid.']);
                }
                $b['exceptions'][$i]['status'] = $to;
                $save();
                boogleRespond(200, $exception($b['exceptions'][$i]));
            }
        }
        boogleRespond(404, ['message' => 'Exception not found.']);
    }
    if ($is('GET', '/groups')) {
        boogleRespond(200, booglePage(array_map(fn ($g) => $g + ['projects_count' => count(array_filter($b['projects'], fn ($p) => ($p['group_id'] ?? null) === $g['id']))], $b['groups'])));
    }
    if ($is('POST', '/groups')) {
        $title = trim((string) ($body['title'] ?? ''));
        if ($title === '') {
            boogleRespond(422, ['message' => 'The title field is required.']);
        }
        $new = ['id' => $b['next']++, 'title' => $title, 'issue_prefix' => $body['issue_prefix'] ?? null, 'description' => $body['description'] ?? null];
        $b['groups'][] = $new;
        $save();
        boogleRespond(201, $new);
    }
    if ($is('DELETE', '/groups/(\d+)')) {
        $b['groups'] = array_values(array_filter($b['groups'], fn ($g) => $g['id'] !== (int) $m[1]));
        foreach ($b['projects'] as $i => $p) {
            if (($p['group_id'] ?? null) === (int) $m[1]) {
                $b['projects'][$i]['group_id'] = null;
            }
        }
        $save();
        boogleRespond(200, ['deleted' => true]);
    }

    boogleRespond(404, ['message' => 'Not found.']);
}
