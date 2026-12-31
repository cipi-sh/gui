<?php

/**
 * The providers of the panel's integrations, for the demo: Cloudflare, DigitalOcean, AWS, Webdock, Sentry,
 * Oh Dear, Aikido, Mailgun, Brevo, Hub, Mario, IndieStats and Newsletter answer here with invented data in the shapes of their APIs, so the Infrastructure pages
 * show what they show for real (and the screenshots of cipi.sh can be taken from them).
 *
 * Loaded by the demo host when CIPI_DEMO_PROVIDERS=1 (dev/demo.sh --providers): Http::fake() for those hosts
 * only — every other request, the demo servers' API included, goes out as it would. The accounts they
 * answer for are made by `php dev/demo/seed.php --providers`. Nothing here ever reaches a provider.
 *
 * The addresses are the demo servers' (production 203.0.113.24, clients 198.51.100.42, staging
 * 203.0.113.77): DNS records and machines that point at them are shown by the names of the panel's servers.
 */

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

return function (): void {
    $now = time();
    $iso = fn (int $ago) => gmdate('Y-m-d\TH:i:s\Z', $now - $ago);
    $json = fn (array $body, int $status = 200) => Http::response($body, $status);

    // ── Cloudflare ──
    $zones = [
        ['id' => 'z1', 'name' => 'example.com', 'status' => 'active', 'paused' => false, 'plan' => ['name' => 'Pro Website'], 'name_servers' => ['ada.ns.cloudflare.com', 'tom.ns.cloudflare.com'], 'account' => ['id' => 'a1', 'name' => 'Example Agency']],
        ['id' => 'z2', 'name' => 'example.org', 'status' => 'active', 'paused' => false, 'plan' => ['name' => 'Free Website'], 'name_servers' => ['ada.ns.cloudflare.com', 'tom.ns.cloudflare.com'], 'account' => ['id' => 'a1', 'name' => 'Example Agency']],
        ['id' => 'z3', 'name' => 'example.net', 'status' => 'pending', 'paused' => false, 'plan' => ['name' => 'Free Website'], 'name_servers' => ['ada.ns.cloudflare.com', 'tom.ns.cloudflare.com'], 'account' => ['id' => 'a1', 'name' => 'Example Agency']],
    ];
    $records = [
        ['id' => 'r1', 'type' => 'A', 'name' => 'example.com', 'content' => '203.0.113.24', 'proxied' => true, 'ttl' => 1, 'comment' => 'shop'],
        ['id' => 'r2', 'type' => 'CNAME', 'name' => 'www.example.com', 'content' => 'example.com', 'proxied' => true, 'ttl' => 1, 'comment' => null],
        ['id' => 'r3', 'type' => 'A', 'name' => 'api.example.com', 'content' => '203.0.113.24', 'proxied' => true, 'ttl' => 1, 'comment' => null],
        ['id' => 'r4', 'type' => 'A', 'name' => 'blog.example.com', 'content' => '203.0.113.24', 'proxied' => false, 'ttl' => 1, 'comment' => 'WordPress'],
        ['id' => 'r5', 'type' => 'A', 'name' => '*.clients.example.com', 'content' => '198.51.100.42', 'proxied' => false, 'ttl' => 300, 'comment' => 'client sites'],
        ['id' => 'r6', 'type' => 'A', 'name' => 'staging.example.com', 'content' => '203.0.113.77', 'proxied' => false, 'ttl' => 1, 'comment' => null],
        ['id' => 'r7', 'type' => 'AAAA', 'name' => 'example.com', 'content' => '2001:db8:24::1', 'proxied' => true, 'ttl' => 1, 'comment' => null],
        ['id' => 'r8', 'type' => 'MX', 'name' => 'example.com', 'content' => 'mx1.mail.example.net', 'proxied' => false, 'ttl' => 3600, 'priority' => 10, 'comment' => null],
        ['id' => 'r9', 'type' => 'TXT', 'name' => 'example.com', 'content' => '"v=spf1 include:mailgun.org ip4:203.0.113.24 ~all"', 'proxied' => false, 'ttl' => 1, 'comment' => null],
        ['id' => 'r10', 'type' => 'TXT', 'name' => '_dmarc.example.com', 'content' => '"v=DMARC1; p=quarantine; rua=mailto:dmarc@example.com"', 'proxied' => false, 'ttl' => 1, 'comment' => null],
    ];
    $cf = fn (array $result) => ['success' => true, 'errors' => [], 'result' => $result, 'result_info' => ['page' => 1, 'total_pages' => 1, 'count' => count($result)]];

    // ── Hub ──
    $hubRepository = fn (string $project, string $name, string $description, string $role, int $pushed) => [
        'full_name' => "{$project}/{$name}", 'project' => $project, 'name' => $name, 'description' => $description, 'default_branch' => 'main', 'pushed_at' => $iso($pushed),
        'clone_url' => "https://hub.example.com/git/{$project}/{$name}.git", 'html_url' => "https://hub.example.com/projects/{$project}/{$name}", 'role' => $role,
        'can' => ['write' => $role !== 'reporter', 'manage' => in_array($role, ['owner', 'maintainer'], true)],
    ];
    $hubRepositories = [
        $hubRepository('example', 'shop', 'The shop', 'owner', 7200),
        $hubRepository('example', 'intranet', 'Hours, holidays, invoices', 'owner', 86400 * 3),
        $hubRepository('example', 'landing', 'Campaign pages', 'owner', 86400 * 40),
        $hubRepository('partners', 'price-list', 'Shared by a partner', 'reporter', 86400 * 12),
    ];

    // ── DigitalOcean ──
    $droplet = fn (int $id, string $name, string $status, string $ip, string $size, string $region, string $image, int $days) => [
        'id' => $id, 'name' => $name, 'status' => $status, 'size_slug' => $size, 'region' => ['slug' => $region, 'name' => strtoupper($region)],
        'image' => ['distribution' => 'Ubuntu', 'name' => $image], 'created_at' => $iso($days * 86400), 'memory' => 4096, 'vcpus' => 2, 'disk' => 80,
        'networks' => ['v4' => [['type' => 'public', 'ip_address' => $ip], ['type' => 'private', 'ip_address' => '10.110.0.'.($id % 200)]]],
    ];
    $droplets = [
        $droplet(412300011, 'clients', 'active', '198.51.100.42', 's-2vcpu-4gb', 'nyc1', '24.04 (LTS) x64', 214),
        $droplet(412300012, 'agency-tools', 'active', '198.51.100.57', 's-1vcpu-2gb', 'nyc1', '24.04 (LTS) x64', 98),
        $droplet(412300013, 'clients-db-replica', 'active', '198.51.100.61', 's-2vcpu-4gb', 'nyc3', '24.04 (LTS) x64', 41),
        $droplet(412300014, 'old-wordpress', 'off', '198.51.100.88', 's-1vcpu-1gb', 'ams3', '22.04 (LTS) x64', 612),
    ];

    // ── Webdock (Denmark): the staging server lives there; a new one answers with its callback ──
    $day = fn (int $days) => gmdate('Y-m-d H:i:s', $now - $days * 86400);
    $wdServer = fn (string $slug, string $status, ?string $ip, string $profile, string $image, string $imageName, string $virt, int $days) => [
        'slug' => $slug, 'name' => $slug, 'date' => $day($days), 'location' => 'dk', 'image' => $image, 'profile' => $profile, 'ipv4' => $ip, 'ipv6' => null,
        'status' => $status, 'virtualization' => $virt, 'webServer' => $image === 'webdock-ubuntu-noble-cloud' ? 'None' : 'Nginx', 'aliases' => [],
        'imageData' => ['slug' => $image, 'name' => $imageName], 'profileData' => ['slug' => $profile, 'name' => ['webdockepyc-bit' => 'VPS Advanced', 'webdockepyc-pro' => 'VPS Pro', 'webdocknano4' => 'VPS Nano'][$profile] ?? $profile],
    ];
    $wdServers = [
        $wdServer('staging', 'running', '203.0.113.77', 'webdockepyc-bit', 'webdock-ubuntu-noble-cloud', 'Ubuntu Noble', 'kvm', 63),
        $wdServer('cipi-eu-2', 'provisioning', '203.0.113.81', 'webdockepyc-pro', 'webdock-ubuntu-noble-cloud', 'Ubuntu Noble', 'kvm', 0),
        $wdServer('mail-relay', 'running', '203.0.113.90', 'webdocknano4', 'webdock-ubuntu-noble-cloud', 'Ubuntu Noble', 'kvm', 141),
        $wdServer('legacy-shop', 'stopped', '203.0.113.95', 'webdocknano4', 'krellide:webdock-jammy-lemp', 'Ubuntu Jammy LEMP', 'container', 980),
    ];
    $wdProfile = fn (string $slug, string $name, int $threads, int $ramGb, int $diskGb, int $cents) => ['slug' => $slug, 'name' => $name, 'ram' => $ramGb * 1024, 'disk' => $diskGb * 1024, 'cpu' => ['cores' => $threads, 'threads' => $threads], 'price' => ['amount' => $cents, 'currency' => 'EUR'], 'network_bandwidth' => 1000, 'platform' => 'epyc_vps'];
    $wdKey = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIDemoKeyOfTheExampleAgencyLaptop0000000 ops@example.com';

    // ── AWS (EC2 in Frankfurt; the Query API answers XML) ──
    $instance = fn (string $id, string $name, string $state, ?string $public, string $private, string $type, string $zone) => '<item><instanceId>'.$id.'</instanceId><imageId>ami-0a5b9c1d2e3f40516</imageId>'
        .'<instanceState><code>'.($state === 'running' ? 16 : 80).'</code><name>'.$state.'</name></instanceState><privateIpAddress>'.$private.'</privateIpAddress>'
        .($public !== null ? '<ipAddress>'.$public.'</ipAddress>' : '').'<instanceType>'.$type.'</instanceType><launchTime>'.$iso(86400 * 30).'</launchTime>'
        .'<placement><availabilityZone>'.$zone.'</availabilityZone></placement><architecture>x86_64</architecture>'
        .'<tagSet><item><key>Name</key><value>'.$name.'</value></item></tagSet></item>';
    $ec2 = '<?xml version="1.0" encoding="UTF-8"?><DescribeInstancesResponse xmlns="http://ec2.amazonaws.com/doc/2016-11-15/"><requestId>8f1e2d3c-demo</requestId><reservationSet>'
        .'<item><reservationId>r-0a1b2c3d4e5f60718</reservationId><instancesSet>'
        .$instance('i-0f3a2b1c4d5e60718', 'staging', 'running', '203.0.113.77', '172.31.20.14', 't3.medium', 'eu-central-1a')
        .$instance('i-0a9b8c7d6e5f40312', 'reports-worker', 'running', '203.0.113.91', '172.31.24.52', 'c7i.large', 'eu-central-1b')
        .$instance('i-0c1d2e3f4a5b60927', 'bastion', 'stopped', null, '172.31.3.9', 't3.micro', 'eu-central-1a')
        .'</instancesSet></item></reservationSet></DescribeInstancesResponse>';
    $sts = '<GetCallerIdentityResponse xmlns="https://sts.amazonaws.com/doc/2011-06-15/"><GetCallerIdentityResult><Arn>arn:aws:iam::123456789012:user/cipi-panel</Arn><UserId>AIDADEMO</UserId><Account>123456789012</Account></GetCallerIdentityResult></GetCallerIdentityResponse>';

    // ── Sentry ──
    $issue = fn (int $id, string $short, string $title, string $culprit, string $level, int $count, int $users, int $ago, string $project) => [
        'id' => (string) $id, 'shortId' => $short, 'title' => $title, 'culprit' => $culprit, 'level' => $level, 'count' => (string) $count, 'userCount' => $users,
        'lastSeen' => $iso($ago), 'firstSeen' => $iso($ago + 86400 * 3), 'permalink' => 'https://example.sentry.io/issues/'.$id.'/', 'status' => 'unresolved',
        'project' => ['slug' => $project, 'name' => $project],
    ];
    $issues = [
        $issue(4821, 'SHOP-3K', 'Illuminate\Database\QueryException: SQLSTATE[40001]: Serialization failure: 1213 Deadlock found', 'App\Jobs\SyncStock::handle', 'error', 184, 0, 420, 'shop'),
        $issue(4819, 'SHOP-3J', 'Stripe\Exception\CardException: Your card was declined.', 'App\Http\Controllers\CheckoutController@pay', 'warning', 61, 52, 1800, 'shop'),
        $issue(4790, 'API-1Q', 'ErrorException: Undefined array key "currency"', 'App\Http\Resources\OrderResource::toArray', 'error', 23, 9, 7200, 'api'),
        $issue(4775, 'BILLING-8', 'Symfony\Component\HttpKernel\Exception\NotFoundHttpException: No route found for "GET /invoice/download"', 'App\Controller\InvoiceController', 'info', 12, 7, 86400, 'billing'),
        $issue(4702, 'API-1M', 'GuzzleHttp\Exception\ConnectException: cURL error 28: Operation timed out after 10001 milliseconds', 'App\Services\Shipping::rates', 'error', 9, 4, 3 * 86400, 'api'),
    ];

    // ── Oh Dear ──
    $check = fn (string $type, string $result) => ['type' => $type, 'enabled' => true, 'latest_run_result' => $result, 'label' => ucfirst(str_replace('_', ' ', $type))];
    $monitor = fn (int $id, string $url, string $overall, string $uptime, string $cert, string $links, int $ago) => [
        'id' => $id, 'url' => $url, 'label' => '', 'type' => 'http', 'summarized_check_result' => $overall, 'latest_run_date' => gmdate('Y-m-d H:i:s', $now - $ago),
        'checks' => [$check('uptime', $uptime), $check('certificate_health', $cert), $check('broken_links', $links), $check('performance', 'succeeded')],
    ];
    $monitors = [
        $monitor(101, 'https://shop.example.com', 'succeeded', 'succeeded', 'succeeded', 'succeeded', 60),
        $monitor(102, 'https://api.example.com', 'succeeded', 'succeeded', 'succeeded', 'succeeded', 60),
        $monitor(103, 'https://blog.example.com', 'warning', 'succeeded', 'succeeded', 'warning', 120),
        $monitor(104, 'https://bakery.example.org', 'failed', 'failed', 'succeeded', 'succeeded', 60),
        $monitor(105, 'https://billing.example.org', 'succeeded', 'succeeded', 'warning', 'succeeded', 180),
    ];

    // ── Aikido ──
    $group = fn (int $id, string $severity, string $title, string $type, array $where, int $minutes, int $ago) => [
        'id' => $id, 'severity' => $severity, 'severity_score' => ['critical' => 95, 'high' => 75, 'medium' => 50, 'low' => 20][$severity], 'title' => $title, 'type' => $type,
        'locations' => array_map(fn ($n) => ['type' => 'code_repository', 'name' => $n], $where), 'time_to_fix_minutes' => $minutes, 'first_detected_at' => $now - $ago, 'status' => 'open',
    ];
    $groups = [
        $group(9001, 'critical', 'Remote code execution in a dependency of the PDF renderer', 'open_source', ['example-agency/shop'], 15, 3 * 86400),
        $group(9002, 'high', 'An AWS access key committed to the repository', 'leaked_secret', ['example-agency/billing'], 30, 86400),
        $group(9003, 'high', 'SQL built from a request parameter', 'sast', ['example-agency/api'], 45, 6 * 86400),
        $group(9004, 'medium', 'Laravel 12.x: a framework patch release is out', 'open_source', ['example-agency/shop', 'example-agency/api'], 10, 9 * 86400),
        $group(9005, 'low', 'Missing Content-Security-Policy header', 'surface_monitoring', ['shop.example.com'], 20, 14 * 86400),
    ];

    // ── Mailgun (EU) ──
    $mgDomains = [
        ['name' => 'mg.example.com', 'state' => 'active', 'type' => 'custom', 'created_at' => gmdate('D, d M Y H:i:s', $now - 400 * 86400).' GMT'],
        ['name' => 'mg.example.org', 'state' => 'unverified', 'type' => 'custom', 'created_at' => gmdate('D, d M Y H:i:s', $now - 2 * 86400).' GMT'],
    ];
    $mgRecords = fn (string $d) => [
        'domain' => ['name' => $d, 'state' => $d === 'mg.example.com' ? 'active' : 'unverified'],
        'sending_dns_records' => [
            ['record_type' => 'TXT', 'name' => $d, 'value' => 'v=spf1 include:mailgun.org ~all', 'valid' => $d === 'mg.example.com' ? 'valid' : 'unknown'],
            ['record_type' => 'TXT', 'name' => 'pic._domainkey.'.$d, 'value' => 'k=rsa; p=MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAx3pIYtm3Zf8l0demoKey', 'valid' => $d === 'mg.example.com' ? 'valid' : 'unknown'],
            ['record_type' => 'CNAME', 'name' => 'email.'.$d, 'value' => 'eu.mailgun.org', 'valid' => 'valid'],
        ],
        'receiving_dns_records' => [
            ['record_type' => 'MX', 'value' => 'mxa.eu.mailgun.org', 'priority' => '10', 'valid' => 'unknown'],
            ['record_type' => 'MX', 'value' => 'mxb.eu.mailgun.org', 'priority' => '10', 'valid' => 'unknown'],
        ],
    ];

    // ── Brevo ──
    $brDomains = [
        ['id' => '67e57b40130375f045064c45', 'domain_name' => 'example.com', 'authenticated' => true, 'verified' => true, 'provider' => 'Cloudflare', 'creator' => ['creationDate' => $iso(300 * 86400)]],
        ['id' => '67f778570dd65f97c70910ed', 'domain_name' => 'example.org', 'authenticated' => false, 'verified' => false, 'provider' => 'Cloudflare', 'creator' => ['creationDate' => $iso(86400)]],
    ];
    $brRecords = fn (string $d) => ['domain' => $d, 'verified' => $d === 'example.com', 'authenticated' => $d === 'example.com', 'dns_records' => [
        'dkim_record' => ['type' => 'TXT', 'host_name' => 'mail._domainkey', 'value' => 'k=rsa;p=MIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQDdemoKey', 'status' => $d === 'example.com'],
        'brevo_code' => ['type' => 'TXT', 'host_name' => '@', 'value' => 'brevo-code:5f2d0c9a7e4b1836d0a9c4e7b2f51d68', 'status' => $d === 'example.com'],
        'dmarc_record' => ['type' => 'TXT', 'host_name' => '_dmarc', 'value' => 'v=DMARC1; p=none; rua=mailto:rua@dmarc.brevo.com', 'status' => $d === 'example.com'],
    ]];
    $brEvent = fn (int $ago, string $event, string $email, string $subject, string $reason = '') => ['date' => $iso($ago), 'event' => $event, 'email' => $email, 'subject' => $subject, 'reason' => $reason, 'from' => 'shop@example.com', 'messageId' => '<'.$ago.'@smtp-relay.mailin.fr>', 'tag' => ''];
    $brEvents = [
        $brEvent(340, 'delivered', 'mia@example.net', 'Your order #1048'), $brEvent(345, 'requests', 'mia@example.net', 'Your order #1048'),
        $brEvent(5200, 'opened', 'leo@example.net', 'Your order #1047'), $brEvent(7100, 'delivered', 'leo@example.net', 'Your order #1047'),
        $brEvent(9000, 'hardBounces', 'old.address@example.net', 'Your invoice', '550 5.1.1 user unknown'), $brEvent(15000, 'deferred', 'sam@example.net', 'Your order #1046', '451 4.7.1 try again later'),
    ];

    Http::fake([
        // Cloudflare: zones, their DNS records (a new one is taken), accounts.
        'api.cloudflare.com/client/v4/accounts*' => $json($cf([['id' => 'a1', 'name' => 'Example Agency']])),
        'api.cloudflare.com/client/v4/zones/*/dns_records*' => function (Request $r) use ($json, $cf, $records) {
            if ($r->method() !== 'GET') {
                return $json(['success' => true, 'errors' => [], 'result' => ['id' => 'r'.random_int(100, 999)] + (array) $r->data()]);
            }
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            $rows = array_values(array_filter($records, fn ($rec) => (! isset($q['name']) || $rec['name'] === $q['name']) && (! isset($q['type']) || $rec['type'] === $q['type'])));

            return $json($cf(str_contains($r->url(), '/zones/z1/') ? $rows : []));
        },
        'api.cloudflare.com/client/v4/zones*' => function (Request $r) use ($json, $cf, $zones) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return $json($cf(array_values(array_filter($zones, fn ($z) => ! isset($q['name']) || $z['name'] === $q['name']))));
        },
        'api.cloudflare.com/client/v4/user/tokens/verify' => $json($cf(['id' => 't1', 'status' => 'active'])),

        // DigitalOcean
        'api.digitalocean.com/v2/account' => $json(['account' => ['email' => 'ops@example.com', 'status' => 'active', 'droplet_limit' => 25, 'team' => ['name' => 'Example Agency']]]),
        'api.digitalocean.com/v2/customers/my/balance' => $json(['month_to_date_balance' => '0.00', 'account_balance' => '0.00', 'month_to_date_usage' => '58.40']),
        'api.digitalocean.com/v2/droplets*' => $json(['droplets' => $droplets, 'links' => [], 'meta' => ['total' => count($droplets)]]),

        // Webdock: servers, what a new one is made of, snapshots, keys, scripts, events; work that goes on has its callback.
        'api.webdock.io/v1/account/accountInformation' => $json([['companyName' => 'Example ApS', 'userName' => 'Ops', 'userEmail' => 'ops@example.com', 'accountBalance' => '48.20', 'accountBalanceCurrency' => 'EUR']]),
        'api.webdock.io/v1/account/publicKeys*' => fn (Request $r) => $r->method() === 'GET' ? $json([['id' => 7, 'name' => 'ops laptop', 'key' => $wdKey, 'created' => $day(120)]]) : $json(['id' => 8] + (array) $r->data()),
        'api.webdock.io/v1/account/scripts*' => fn (Request $r) => $r->method() === 'GET'
            ? $json([['id' => 42, 'name' => 'Cipi install · ops laptop', 'filename' => 'cipi-install.sh', 'slug' => 'cipi-install-ops-laptop', 'description' => '', 'content' => \Cipi\Connectors\Connectors\Webdock::installScript($wdKey)]])
            : $json(['id' => 43] + (array) $r->data()),
        'api.webdock.io/v1/locations' => $json([['id' => 'dk', 'name' => 'Denmark', 'city' => 'Nørre Aaby', 'country' => 'Denmark', 'description' => 'Webdock Datacenter DK DC1', 'icon' => '']]),
        'api.webdock.io/v1/profiles*' => $json([$wdProfile('webdocknano4', 'VPS Nano', 1, 2, 30, 215), $wdProfile('webdockepyc-bit', 'VPS Advanced', 2, 4, 60, 430), $wdProfile('webdockepyc-pro', 'VPS Pro', 4, 8, 120, 1960)]),
        'api.webdock.io/v1/images' => $json([
            ['slug' => 'webdock-ubuntu-noble-cloud', 'name' => 'Ubuntu Noble', 'webServer' => null, 'phpVersion' => null],
            ['slug' => 'webdock-ubuntu-jammy-cloud', 'name' => 'Ubuntu Jammy (cloud)', 'webServer' => null, 'phpVersion' => null],
            ['slug' => 'krellide:webdock-noble-lemp', 'name' => 'Ubuntu Noble LEMP', 'webServer' => 'Nginx', 'phpVersion' => '8.3'],
        ]),
        'api.webdock.io/v1/servers/snapshots' => $json([
            ['id' => 501, 'name' => 'before-php-8.5', 'date' => $day(2), 'type' => 'user', 'virtualization' => 'kvm', 'completed' => true, 'deletable' => true, 'serverSlug' => 'staging'],
            ['id' => 498, 'name' => 'daily', 'date' => $day(1), 'type' => 'daily', 'virtualization' => 'kvm', 'completed' => true, 'deletable' => false, 'serverSlug' => 'staging'],
            ['id' => 470, 'name' => 'weekly', 'date' => $day(5), 'type' => 'weekly', 'virtualization' => 'kvm', 'completed' => true, 'deletable' => false, 'serverSlug' => 'mail-relay'],
        ]),
        'api.webdock.io/v1/events*' => function (Request $r) use ($json, $iso) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            if (isset($q['callbackId'])) {
                return $json([['id' => 1, 'callbackId' => $q['callbackId'], 'serverSlug' => 'cipi-eu-2', 'action' => 'provision', 'status' => 'finished', 'message' => 'Server provisioned', 'startTime' => $iso(300)]]);
            }

            return $json([
                ['id' => 3, 'callbackId' => 'cb-3', 'serverSlug' => 'cipi-eu-2', 'eventType' => 'provision', 'action' => 'provision', 'status' => 'working', 'message' => 'Provisioning server', 'startTime' => $iso(90)],
                ['id' => 2, 'callbackId' => 'cb-2', 'serverSlug' => 'staging', 'eventType' => 'snapshot', 'action' => 'snapshot', 'status' => 'finished', 'message' => 'Snapshot before-php-8.5 created', 'startTime' => $iso(172800)],
                ['id' => 1, 'callbackId' => 'cb-1', 'serverSlug' => 'legacy-shop', 'eventType' => 'stop', 'action' => 'stop', 'status' => 'finished', 'message' => 'Server stopped', 'startTime' => $iso(864000)],
            ]);
        },
        'api.webdock.io/v1/servers*' => function (Request $r) use ($json, $wdServers) {
            if ($r->method() === 'GET') {
                return $json($wdServers);
            }

            // A new server, an action on one: Webdock goes on after its answer, with a callback to follow.
            return Http::response($r->method() === 'POST' && str_ends_with((string) parse_url($r->url(), PHP_URL_PATH), '/servers')
                ? ['slug' => 'web-3', 'name' => (string) ($r->data()['name'] ?? 'web-3'), 'ipv4' => '203.0.113.120', 'status' => 'provisioning', 'virtualization' => 'kvm']
                : [], 202, ['X-Callback-ID' => 'demo-'.substr(md5($r->url().microtime()), 0, 12)]);
        },

        // AWS: STS for who, EC2 for the machines.
        '*.amazonaws.com/*' => function (Request $r) use ($ec2, $sts) {
            $action = '';
            parse_str($r->body(), $form);
            $action = (string) ($form['Action'] ?? '');

            return Http::response(match ($action) {
                'GetCallerIdentity' => $sts,
                'DescribeInstances' => $ec2,
                default => '<'.$action.'Response><requestId>demo</requestId></'.$action.'Response>',
            }, 200, ['Content-Type' => 'text/xml']);
        },

        // Sentry
        'sentry.io/api/0/organizations/example/issues/*' => $json($issues),
        'sentry.io/api/0/organizations/example/projects/*' => $json([['slug' => 'shop', 'name' => 'shop', 'platform' => 'php-laravel'], ['slug' => 'api', 'name' => 'api', 'platform' => 'php-laravel'], ['slug' => 'billing', 'name' => 'billing', 'platform' => 'php-symfony']]),
        'sentry.io/api/0/organizations/example/releases/*' => $json([]),
        'sentry.io/api/0/organizations/example/*' => $json(['slug' => 'example', 'name' => 'Example Agency']),

        // Oh Dear
        'ohdear.app/api/me' => $json(['name' => 'Ops', 'email' => 'ops@example.com', 'teams' => [['id' => 1, 'name' => 'Example Agency']]]),
        'ohdear.app/api/monitors*' => $json(['data' => $monitors, 'links' => ['next' => null]]),
        'ohdear.app/api/status-pages*' => $json(['data' => [], 'links' => ['next' => null]]),

        // Aikido: the token, then the workspace and the issue groups.
        'app.aikido.dev/api/oauth/token' => $json(['access_token' => 'demo-token', 'token_type' => 'bearer', 'expires_in' => 3600]),
        'app.aikido.dev/api/public/v1/workspace' => $json(['id' => 1, 'name' => 'Example Agency']),
        'app.aikido.dev/api/public/v1/issues/counts' => $json(['issue_groups' => ['critical' => 1, 'high' => 2, 'medium' => 1, 'low' => 1, 'all' => 5]]),
        'app.aikido.dev/api/public/v1/open-issue-groups*' => function (Request $r) use ($json, $groups) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return $json(($q['filter_status'] ?? 'open') === 'open' && (int) ($q['page'] ?? 0) === 0 ? $groups : []);
        },

        // Mailgun
        'api.eu.mailgun.net/v4/domains/*' => fn (Request $r) => $json($mgRecords(rawurldecode(explode('/', (string) parse_url($r->url(), PHP_URL_PATH))[3] ?? ''))),
        'api.eu.mailgun.net/v4/domains*' => $json(['total_count' => count($mgDomains), 'items' => $mgDomains]),

        // Brevo
        'api.brevo.com/v3/account' => $json(['email' => 'admin@example.com', 'companyName' => 'Example Agency', 'plan' => [['type' => 'free', 'credits' => 300, 'creditsType' => 'sendLimit']],
            'relay' => ['enabled' => true, 'data' => ['userName' => '7a1b2c001@smtp-brevo.com', 'relay' => 'smtp-relay.brevo.com', 'port' => 587]]]),
        'api.brevo.com/v3/senders/domains/*' => fn (Request $r) => $json(str_ends_with($r->url(), '/authenticate') ? ['message' => 'Domain has been authenticated successfully.'] : $brRecords(rawurldecode(explode('/', (string) parse_url($r->url(), PHP_URL_PATH))[4] ?? ''))),
        'api.brevo.com/v3/senders/domains' => fn (Request $r) => $json($r->method() === 'POST' ? $brRecords((string) $r['name']) : ['domains' => $brDomains, 'count' => 2]),
        'api.brevo.com/v3/senders*' => $json(['senders' => [['id' => 1, 'name' => 'Shop', 'email' => 'shop@example.com', 'active' => true], ['id' => 2, 'name' => 'Billing', 'email' => 'billing@example.org', 'active' => false]]]),
        'api.brevo.com/v3/smtp/statistics/events*' => fn (Request $r) => $json(['events' => array_values(array_filter($brEvents, fn ($e) => in_array($r->data()['event'] ?? '', ['', $e['event']], true)))]),
        'api.brevo.com/v3/smtp/statistics/aggregatedReport*' => $json(['requests' => 1987, 'delivered' => 1954, 'hardBounces' => 9, 'softBounces' => 21, 'blocked' => 3, 'invalid' => 0, 'spamReports' => 0, 'opens' => 1302, 'uniqueOpens' => 981, 'clicks' => 410, 'uniqueClicks' => 366, 'unsubscribed' => 2]),
        'api.brevo.com/v3/smtp/blockedContacts*' => $json(['count' => 1, 'contacts' => [['email' => 'old.address@example.net', 'senderEmail' => 'shop@example.com', 'reason' => ['code' => 'hardBounce', 'message' => 'Hard bounce'], 'blockedAt' => $iso(9000)]]]),

        // Hub: a Git host of one's own, at the address its account was given
        'hub.example.com/api/v1/*' => function (Request $r) use ($json, $iso, $hubRepositories) {
            $path = substr((string) parse_url($r->url(), PHP_URL_PATH), strlen('/api/v1'));
            if (preg_match('#^/repositories/([^/]+)/([^/]+)/([a-z-]+)(?:/(\d+))?#', $path, $m)) {
                [, $project, $name, $list] = $m;
                $data = match ($list) {
                    'branches' => [['name' => 'main', 'commit' => sha1($name), 'default' => true], ['name' => 'develop', 'commit' => sha1($name.'d'), 'default' => false]],
                    'pipelines' => array_map(fn (array $run) => ['number' => $run[0], 'status' => $run[1], 'trigger' => $run[2], 'ref' => $run[3], 'ref_type' => 'branch', 'commit' => sha1($name.$run[0]), 'subject' => $run[4],
                        'created_at' => $iso($run[5]), 'finished_at' => $run[1] === 'running' ? null : $iso($run[5] - 160), 'html_url' => "https://hub.example.com/projects/{$project}/{$name}/pipelines/{$run[0]}"], [
                            [128, 'running', 'push', 'main', 'Checkout: one query less per line', 40], [127, 'passed', 'push', 'main', 'Invoices keep their number', 7200],
                            [126, 'failed', 'push', 'develop', 'Upgrade the payment client', 11000], [125, 'passed', 'manual', 'main', 'Orders: the export has the VAT', 90000],
                        ]),
                    'webhooks' => [
                        ['id' => 1, 'url' => "https://webhooks.example.com/{$name}", 'created_by' => 'Alice Admin', 'created_at' => $iso(864000), 'delivered' => true, 'delivered_at' => $iso(7200), 'status' => 200, 'error' => null],
                        ['id' => 2, 'url' => 'https://ci.example.net/hooks/build', 'created_by' => 'Alice Admin', 'created_at' => $iso(2592000), 'delivered' => false, 'delivered_at' => $iso(7200), 'status' => 502, 'error' => 'HTTP 502'],
                    ],
                    'deploy-tokens' => [['id' => 1, 'name' => "cipi:{$name}", 'created_by' => 'Alice Admin', 'created_at' => $iso(864000), 'last_used_at' => $iso(7200)]],
                    default => [],
                };
                if ($r->method() !== 'GET') {
                    return isset($m[4]) && $r->method() === 'DELETE' ? $json([], 204) : $json(['data' => ($data[0] ?? []) + ['token' => 'hub_dep_demo']], 201);
                }

                return $json(['data' => $data]);
            }

            return $json(['data' => match ($path) {
                '/user' => ['name' => 'Alice Admin', 'email' => 'admin@cipi.local'],
                '/projects' => [['slug' => 'example', 'name' => 'Example Agency', 'description' => 'Sites and shops', 'role' => 'owner', 'repositories_count' => 3, 'html_url' => 'https://hub.example.com/projects/example'],
                    ['slug' => 'partners', 'name' => 'Partners', 'description' => null, 'role' => 'reporter', 'repositories_count' => 1, 'html_url' => 'https://hub.example.com/projects/partners']],
                '/repositories' => $hubRepositories,
                default => [],
            }]);
        },

        // Mario: a MariaDB server of one's own, at the address its account was given
        'db.example.com/api/*' => function (Request $r) use ($json, $iso) {
            $path = substr((string) parse_url($r->url(), PHP_URL_PATH), strlen('/api'));
            $task = ['id' => 41, 'kind' => 'backup', 'database' => 'shop', 'status' => 'completed', 'step' => null, 'message' => 'Copied, 214 MB', 'percent' => 100, 'created_at' => $iso(3600), 'log' => ['Dumping 48 tables', 'Compressing', 'Copied, 214 MB']];
            $login = ['host' => 'db.example.com', 'port' => 3306, 'username' => 'shop', 'password' => 'demo-password', 'tls' => true, 'database' => 'shop'];
            if ($r->method() === 'DELETE') {
                return str_starts_with($path, '/databases/') ? $json(['task' => ['status' => 'running'] + $task], 202) : $json([], 204);
            }
            if ($r->method() !== 'GET') {
                return match (true) {
                    $path === '/databases/provision' => $json(['data' => ['connection' => $login, 'env' => ['DB_CONNECTION' => 'mariadb', 'DB_HOST' => 'db.example.com', 'DB_PORT' => 3306, 'DB_DATABASE' => $r['name'], 'DB_USERNAME' => $r['name'], 'DB_PASSWORD' => 'demo-password']]], 201),
                    (bool) preg_match('#/(backups|restore|verify)$#', $path) => $json(['task' => ['status' => 'running', 'message' => null, 'step' => 'Dumping', 'percent' => 12] + $task], 202),
                    default => $json(['data' => [], 'connection' => $login]),
                };
            }

            return $json(['data' => match (true) {
                $path === '/databases' => [
                    ['name' => 'shop', 'kind' => 'database', 'size' => 1288490188, 'size_limit' => 5368709120, 'over_limit' => false, 'tables' => 48, 'access' => 'list', 'networks' => [['network' => '203.0.113.24', 'note' => 'production']], 'created_at' => $iso(86400 * 200)],
                    ['name' => 'intranet', 'kind' => 'database', 'size' => 96468992, 'size_limit' => null, 'over_limit' => false, 'tables' => 31, 'access' => 'none', 'networks' => [], 'created_at' => $iso(86400 * 90)],
                    ['name' => 'shop-reports', 'kind' => 'mirror', 'size' => 1277493248, 'size_limit' => null, 'over_limit' => false, 'tables' => 48, 'access' => 'list', 'networks' => [['network' => '198.51.100.42', 'note' => 'clients']], 'created_at' => $iso(86400 * 30)],
                ],
                $path === '/db-users' => [
                    ['name' => 'shop', 'require_tls' => true, 'locked' => false, 'all_databases' => null, 'databases' => ['shop' => 'full'], 'password_changed_at' => $iso(86400 * 40)],
                    ['name' => 'reports', 'require_tls' => true, 'locked' => false, 'all_databases' => null, 'databases' => ['shop-reports' => 'read'], 'password_changed_at' => $iso(86400 * 30)],
                ],
                str_ends_with($path, '/access') => ['access' => 'list', 'networks' => [['network' => '203.0.113.24', 'note' => 'production']], 'users' => ['shop' => 'full'], 'panel_users' => []],
                str_ends_with($path, '/backups') => [
                    ['id' => 9, 'kind' => 'scheduled', 'size' => 224395264, 'local' => true, 'remote' => ['connection' => 'Backblaze'], 'note' => null, 'pinned' => false, 'verified_at' => $iso(3000), 'verify_error' => null, 'expires_at' => $iso(-86400 * 14), 'created_at' => $iso(3600)],
                    ['id' => 8, 'kind' => 'manual', 'size' => 223346688, 'local' => true, 'remote' => null, 'note' => 'Before 4.0', 'pinned' => true, 'verified_at' => null, 'verify_error' => null, 'expires_at' => null, 'created_at' => $iso(86400 * 6)],
                ],
                $path === '/tasks' => [$task, ['id' => 40, 'kind' => 'mirror', 'database' => 'shop-reports', 'message' => 'Filled again'] + $task],
                str_starts_with($path, '/tasks/') => $task,
                default => ['name' => 'shop', 'databases' => ['shop' => 'full']],
            }]);
        },

        // IndieStats: web analytics of one's own
        'stats.example.com/api/v1/*' => function (Request $r) use ($json, $iso) {
            $path = substr((string) parse_url($r->url(), PHP_URL_PATH), strlen('/api/v1'));
            $site = fn (string $key, string $name, array $domains, int $days) => ['key' => $key, 'name' => $name, 'allowed_domains' => $domains, 'created_at' => $iso($days * 86400),
                'tracking' => ['script_url' => "https://stats.example.com/i/{$key}.js", 'snippet' => "<script async src=\"https://stats.example.com/i/{$key}.js\"></script>"], 'links' => ['self' => "https://stats.example.com/api/v1/sites/{$key}", 'dashboard' => "https://stats.example.com/sites/{$key}"]];
            $sites = [$site('1f9e81d5-d8d4-4fe2-95bc-0d7c546d647b', 'Shop', ['example.com', 'www.example.com'], 200), $site('8c0c3c6e-52a1-4a9e-9d6b-2f1f3f1f7a10', 'Blog', ['blog.example.com'], 90)];
            if ($r->method() !== 'GET') {
                return $r->method() === 'DELETE' ? $json([], 204) : $json(['data' => $sites[0]], 201);
            }
            $count = fn (string $value, int $visitors, int $views, ?string $label = null) => ['value' => $value, 'pageviews' => $views, 'visitors' => $visitors] + ($label !== null ? ['label' => $label] : []);

            return $json(match (true) {
                $path === '/me' => ['data' => ['user' => ['name' => 'Alice Admin', 'email' => 'admin@cipi.local'], 'token' => ['name' => 'cipi', 'abilities' => ['stats:read', 'sites:write']]]],
                $path === '/sites' => ['data' => $sites, 'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 2]],
                str_ends_with($path, '/summary') => ['data' => ['totals' => ['visitors' => 4180, 'pageviews' => 15230, 'avg_duration_seconds' => 74, 'outbound_clicks' => 212, 'pages_per_visitor' => 3.6], 'previous' => ['totals' => ['visitors' => 3905, 'pageviews' => 14120, 'avg_duration_seconds' => 71, 'outbound_clicks' => 198, 'pages_per_visitor' => 3.6]]],
                    'meta' => ['range' => '7d', 'from' => substr($iso(86400 * 7), 0, 10), 'to' => substr($iso(0), 0, 10), 'timezone' => 'Europe/Rome']],
                str_ends_with($path, '/realtime') => ['data' => ['active_visitors' => 7, 'pageviews_last_5m' => 12, 'recent' => [['path' => '/checkout', 'country' => 'IT', 'seconds_ago' => 8], ['path' => '/', 'country' => 'DE', 'seconds_ago' => 21]]]],
                str_ends_with($path, '/goals') => ['data' => [['id' => 1, 'label' => 'Order placed', 'event_name' => 'order', 'conversions' => 96, 'visitors' => 91]]],
                str_ends_with($path, '/sources') => ['data' => [$count('google', 1710, 5120), $count('newsletter', 640, 2210), $count('direct', 580, 1990)]],
                str_ends_with($path, '/countries') => ['data' => [$count('IT', 2110, 8020, 'Italy'), $count('DE', 610, 2140, 'Germany')]],
                default => ['data' => [$count('/', 2380, 4410), $count('/products', 1620, 3890), $count('/checkout', 410, 620)]],
            });
        },

        // Newsletter: email campaigns of one's own
        'newsletter.example.com/api/v1/*' => function (Request $r) use ($json, $iso) {
            $path = substr((string) parse_url($r->url(), PHP_URL_PATH), strlen('/api/v1'));
            if ($r->method() !== 'GET') {
                return $r->method() === 'DELETE' ? $json([], 204) : $json(['data' => [], 'status' => 'paused', 'pending' => 1320]);
            }
            $message = fn (string $id, string $subject, string $status, ?int $sent) => ['id' => $id, 'subject' => $subject, 'status' => $status, 'is_automated' => false, 'scheduled_at' => null, 'sent_at' => $sent === null ? null : $iso($sent), 'created_at' => $iso(86400 * 20)];
            $tags = [['id' => 't1', 'name' => 'Customers', 'is_public' => true, 'is_testing' => false, 'subscribers_count' => 2140, 'messages_count' => 12], ['id' => 't2', 'name' => 'Team', 'is_public' => false, 'is_testing' => true, 'subscribers_count' => 4, 'messages_count' => 9]];

            return $json(match (true) {
                $path === '/user' => ['id' => 1, 'name' => 'Alice Admin', 'email' => 'admin@cipi.local'],
                $path === '/campaigns' => ['data' => [['id' => 'c1', 'name' => 'Shop news', 'description' => 'Once a month', 'created_at' => $iso(86400 * 200)], ['id' => 'c2', 'name' => 'Welcome', 'description' => null, 'created_at' => $iso(86400 * 150)]]],
                str_ends_with($path, '/messages') => ['data' => [$message('m3', 'New in January', 'draft', null), $message('m2', 'The winter sale', 'sending', null), $message('m1', 'New in December', 'sent', 86400 * 20)]],
                str_ends_with($path, '/report') => ['summary' => ['recipients' => 2136, 'sent' => 2136, 'failed' => 0, 'delivered' => 2118, 'unique_opens' => 940, 'open_rate' => 44.4, 'unique_clicks' => 212, 'click_rate' => 10, 'bounces' => 18, 'bounce_rate' => 0.8, 'unsubscribes' => 6, 'unsubscribe_rate' => 0.3, 'complaints' => 0], 'links' => [['url' => 'https://example.com/products', 'unique' => 180, 'total' => 241]]],
                str_ends_with($path, '/checklist') => ['blocked' => false, 'items' => [['key' => 'unsubscribe', 'level' => 'ok', 'title' => 'Unsubscribe link', 'detail' => 'The content has a link to leave.']]],
                $path === '/subscribers' => ['data' => [['id' => 's1', 'email' => 'ada@example.org', 'name' => 'Ada', 'status' => 'confirmed', 'confirmed_at' => $iso(86400 * 60), 'tags' => [$tags[0]]], ['id' => 's2', 'email' => 'bob@example.org', 'name' => null, 'status' => 'pending', 'confirmed_at' => null, 'tags' => []]]],
                $path === '/tags' => ['data' => $tags],
                $path === '/segments' => ['data' => [['id' => 'g1', 'name' => 'Not reading', 'description' => 'No open in 90 days', 'subscribers_count' => 310, 'updated_at' => $iso(86400 * 12)]]],
                $path === '/automations' => ['data' => [['id' => 'a1', 'name' => 'Welcome', 'status' => 'active', 'trigger' => 'subscribed', 'people' => ['entered' => 820, 'inside' => 14, 'finished' => 790, 'left' => 16], 'activated_at' => $iso(86400 * 150)]]],
                $path === '/reports/overview' => ['kpis' => array_map(fn ($v) => ['value' => $v, 'previous' => null], ['messages_sent' => 2, 'emails_sent' => 4260, 'open_rate' => 43.9, 'click_rate' => 9.8, 'bounce_rate' => 0.9, 'unsubscribe_rate' => 0.3, 'new_subscribers' => 74, 'unsubscribes' => 12]), 'cohorts' => ['active' => 1490, 'inactive' => 310]],
                default => ['suppressed' => false, 'total' => 21],
            });
        },
    ]);
};
