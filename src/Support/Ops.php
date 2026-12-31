<?php

namespace CipiGui\Support;

/**
 * What Cipi 6 added, as the panel asks a server's API for it: one table,
 * made from the API's own (CipiApi\Services\CipiOps — 179 operations).
 * GENERATED: do not edit by hand.
 *
 * An entry: [method, path, level, job, inputs, feature, secret?]
 *
 *   level   'view' or 'manage': what the person needs on the server
 *   job     true when the API answers 202 and the work carries on there
 *   inputs  the names the API takes; one that is in the path goes there,
 *           the others in the query (GET, DELETE) or in the body
 *   secret  the input that is a secret: sent once, never kept by a screen
 *
 * What is not in the API's table is not here either: nothing in the panel
 * reaches `cipi encryption` beyond its status, `cipi waf uninstall`,
 * `cipi ssh port <n> --now`, `cipi logs forward syslog|off`, a compose
 * file or folder of the server for a Docker project (the panel sends the
 * file: docker.stage), `cipi db pitr off --purge`, `cipi mailer uninstall`,
 * `cipi storage export|import|uninstall`, or a storage key's secret after
 * the answer that made it.
 */
final class Ops
{
    /** The answers that hold a secret made at that moment: shown once by the screen that asked, kept nowhere. */
    public const ONCE = ['mailer.domain.add', 'mailer.domain.rotate', 'mailer.user.add', 'mailer.user.password', 'storage.key.create', 'wp.login', 'docker.env'];

    /** @var array<string, array{0: string, 1: string, 2: string, 3: bool, 4: list<string>, 5: string, 6?: string}> */
    public const OPS = [
        'shield.list' => ['GET', '/shield', 'view', false, [], 'Shield'],
        'shield.show' => ['GET', '/apps/{name}/shield', 'view', false, ['name'], 'Shield'],
        'shield.apply' => ['PUT', '/apps/{name}/shield', 'manage', true, ['name', 'rules'], 'Shield'],
        'shield.harden' => ['POST', '/apps/{name}/shield/harden', 'manage', true, ['name'], 'Shield'],
        'shield.off' => ['DELETE', '/apps/{name}/shield', 'manage', true, ['name'], 'Shield'],
        'waf.events' => ['GET', '/apps/{name}/waf/events', 'view', false, ['name', 'limit', 'action', 'path'], 'The WAF'],
        'waf.top' => ['GET', '/apps/{name}/waf/top', 'view', false, ['name', 'range'], 'The WAF'],
        'waf.test' => ['POST', '/apps/{name}/waf/test', 'view', false, ['name', 'path', 'method', 'data', 'agent', 'ip'], 'The WAF'],
        'waf.status' => ['GET', '/waf', 'view', false, [], 'The WAF'],
        'waf.install' => ['POST', '/waf/install', 'manage', true, [], 'The WAF'],
        'waf.upgrade' => ['POST', '/waf/upgrade', 'manage', true, [], 'The WAF'],
        'waf.restart' => ['POST', '/waf/restart', 'manage', true, [], 'The WAF'],
        'waf.failure' => ['PUT', '/waf/failure', 'manage', true, ['mode'], 'The WAF'],
        'secscan.list' => ['GET', '/secscan', 'view', false, [], 'The Security Scanner'],
        'secscan.status' => ['GET', '/apps/{name}/secscan', 'view', false, ['name'], 'The Security Scanner'],
        'secscan.on' => ['POST', '/apps/{name}/secscan', 'manage', true, ['name', 'engines', 'errors', 'profile', 'schedule', 'at', 'day', 'notify', 'min_severity'], 'The Security Scanner'],
        'secscan.set' => ['PUT', '/apps/{name}/secscan', 'manage', false, ['name', 'settings'], 'The Security Scanner'],
        'secscan.off' => ['DELETE', '/apps/{name}/secscan', 'manage', true, ['name', 'purge'], 'The Security Scanner'],
        'secscan.scan' => ['POST', '/apps/{name}/secscan/scan', 'manage', true, ['name', 'profile', 'pentest_confirmed'], 'The Security Scanner'],
        'secscan.issues' => ['GET', '/apps/{name}/secscan/issues', 'view', false, ['name', 'status', 'severity', 'category'], 'The Security Scanner'],
        'secscan.issue' => ['PUT', '/apps/{name}/secscan/issues/{code}', 'manage', false, ['name', 'code', 'status', 'note'], 'The Security Scanner'],
        'secscan.reports' => ['GET', '/apps/{name}/secscan/reports', 'view', false, ['name'], 'The Security Scanner'],
        'secscan.report' => ['GET', '/apps/{name}/secscan/reports/{id}', 'view', false, ['name', 'id'], 'The Security Scanner'],
        'secscan.report.latest' => ['GET', '/apps/{name}/secscan/report', 'view', false, ['name'], 'The Security Scanner'],
        'secscan.report.page' => ['GET', '/apps/{name}/secscan/reports/{id}/page', 'view', false, ['name', 'id', 'format'], 'The Security Scanner'],
        'secscan.errors' => ['GET', '/apps/{name}/secscan/errors', 'view', false, ['name'], 'The Security Scanner'],
        'secscan.tools' => ['GET', '/secscan/tools', 'view', false, [], 'The Security Scanner'],
        'secscan.tools.install' => ['POST', '/secscan/tools/install', 'manage', true, ['engines'], 'The Security Scanner'],
        'secscan.tools.update' => ['POST', '/secscan/tools/update', 'manage', true, [], 'The Security Scanner'],
        'secscan.wpscan' => ['PUT', '/secscan/wpscan-token', 'manage', false, ['token'], 'The Security Scanner', 'token'],
        'secscan.wpscan.clear' => ['DELETE', '/secscan/wpscan-token', 'manage', false, [], 'The Security Scanner'],
        'balancer.list' => ['GET', '/balancers', 'view', false, [], 'The balancer'],
        'balancer.show' => ['GET', '/balancers/{balancer}', 'view', false, ['balancer'], 'The balancer'],
        'balancer.create' => ['POST', '/balancers', 'manage', true, ['name', 'tcp', 'domain', 'port', 'backends', 'aliases', 'scheme', 'method', 'health', 'health_tcp', 'proxy_protocol', 'allow'], 'The balancer'],
        'balancer.apply' => ['PUT', '/balancers/{balancer}', 'manage', true, ['balancer', 'config'], 'The balancer'],
        'balancer.drain' => ['POST', '/balancers/{balancer}/backends/{backend}/drain', 'manage', true, ['balancer', 'backend'], 'The balancer'],
        'balancer.undrain' => ['POST', '/balancers/{balancer}/backends/{backend}/undrain', 'manage', true, ['balancer', 'backend'], 'The balancer'],
        'balancer.maintenance' => ['PUT', '/balancers/{balancer}/maintenance', 'manage', true, ['balancer', 'enabled'], 'The balancer'],
        'balancer.domain' => ['PUT', '/balancers/{balancer}/domain', 'manage', true, ['balancer', 'domain', 'aliases'], 'The balancer'],
        'balancer.ssl' => ['POST', '/balancers/{balancer}/ssl', 'manage', true, ['balancer', 'force_https'], 'The balancer'],
        'balancer.stats' => ['GET', '/balancers/{balancer}/stats', 'view', false, ['balancer', 'lines'], 'The balancer'],
        'balancer.check' => ['POST', '/balancers/{balancer}/check', 'manage', true, ['balancer'], 'The balancer'],
        'balancer.delete' => ['DELETE', '/balancers/{balancer}', 'manage', true, ['balancer'], 'The balancer'],
        'optimizer.list' => ['GET', '/optimizer', 'view', false, [], 'The Optimizer'],
        'optimizer.engine' => ['GET', '/optimizer/engine', 'view', false, [], 'The Optimizer'],
        'optimizer.engine.install' => ['POST', '/optimizer/engine/install', 'manage', true, [], 'The Optimizer'],
        'optimizer.status' => ['GET', '/apps/{name}/optimizer', 'view', false, ['name'], 'The Optimizer'],
        'optimizer.show' => ['GET', '/apps/{name}/optimizer/rules', 'view', false, ['name'], 'The Optimizer'],
        'optimizer.init' => ['POST', '/apps/{name}/optimizer/init', 'manage', false, ['name'], 'The Optimizer'],
        'optimizer.apply' => ['PUT', '/apps/{name}/optimizer/rules', 'manage', true, ['name', 'rules'], 'The Optimizer'],
        'optimizer.state' => ['PUT', '/apps/{name}/optimizer', 'manage', true, ['name', 'enabled'], 'The Optimizer'],
        'optimizer.preview' => ['POST', '/apps/{name}/optimizer/preview', 'view', false, ['name', 'path', 'rules'], 'The Optimizer'],
        'optimizer.versions' => ['GET', '/apps/{name}/optimizer/versions', 'view', false, ['name'], 'The Optimizer'],
        'optimizer.rollback' => ['POST', '/apps/{name}/optimizer/rollback', 'manage', true, ['name', 'version'], 'The Optimizer'],
        'optimizer.tm' => ['GET', '/apps/{name}/optimizer/tm/{lang}', 'view', false, ['name', 'lang'], 'The Optimizer'],
        'optimizer.tm.set' => ['PUT', '/apps/{name}/optimizer/tm/{lang}', 'manage', false, ['name', 'lang', 'entries'], 'The Optimizer'],
        'optimizer.missing' => ['GET', '/apps/{name}/optimizer/missing', 'view', false, ['name', 'lang'], 'The Optimizer'],
        'optimizer.missing.clear' => ['DELETE', '/apps/{name}/optimizer/missing', 'manage', false, ['name'], 'The Optimizer'],
        'optimizer.images' => ['POST', '/apps/{name}/optimizer/images', 'manage', true, ['name', 'formats', 'quality'], 'The Optimizer'],
        'traffic.list' => ['GET', '/traffic', 'view', false, ['range'], 'Traffic'],
        'traffic.show' => ['GET', '/apps/{name}/traffic', 'view', false, ['name', 'range', 'top'], 'Traffic'],
        'traffic.timing' => ['GET', '/traffic/timing', 'view', false, [], 'Traffic'],
        'traffic.timing.set' => ['PUT', '/traffic/timing', 'manage', true, ['enabled'], 'Traffic'],
        'analytics.list' => ['GET', '/analytics', 'view', false, [], 'Analytics'],
        'analytics.show' => ['GET', '/apps/{name}/analytics', 'view', false, ['name', 'range', 'from', 'to', 'top'], 'Analytics'],
        'analytics.on' => ['POST', '/apps/{name}/analytics', 'manage', true, ['name', 'retention', 'ip_days', 'returning_days', 'anonymize'], 'Analytics'],
        'analytics.set' => ['PUT', '/apps/{name}/analytics', 'manage', false, ['name', 'settings'], 'Analytics'],
        'analytics.off' => ['DELETE', '/apps/{name}/analytics', 'manage', true, ['name', 'purge'], 'Analytics'],
        'analytics.purge' => ['POST', '/apps/{name}/analytics/purge', 'manage', true, ['name', 'before'], 'Analytics'],
        'analytics.geo' => ['GET', '/analytics/geo', 'view', false, [], 'Analytics'],
        'analytics.geo.update' => ['POST', '/analytics/geo/update', 'manage', true, [], 'Analytics'],
        'swap.show' => ['GET', '/swap', 'view', false, [], 'Swap'],
        'swap.resize' => ['PUT', '/swap/size', 'manage', true, ['size'], 'Swap'],
        'swap.state' => ['PUT', '/swap', 'manage', true, ['enabled'], 'Swap'],
        'swap.swappiness' => ['PUT', '/swap/swappiness', 'manage', true, ['value'], 'Swap'],
        'pitr.status' => ['GET', '/dbs/pitr', 'view', false, [], 'Point-in-time recovery'],
        'pitr.on' => ['POST', '/dbs/pitr', 'manage', true, ['days'], 'Point-in-time recovery'],
        'pitr.off' => ['DELETE', '/dbs/pitr', 'manage', true, ['restart'], 'Point-in-time recovery'],
        'pitr.base' => ['POST', '/dbs/pitr/base', 'manage', true, ['database'], 'Point-in-time recovery'],
        'pitr.points' => ['GET', '/dbs/{name}/pitr', 'view', false, ['name'], 'Point-in-time recovery'],
        'pitr.recover' => ['POST', '/dbs/{name}/pitr/recover', 'manage', true, ['name', 'to', 'ago', 'as', 'skip_refused'], 'Point-in-time recovery'],
        'slowlog.status' => ['GET', '/dbs/slowlog', 'view', false, [], 'The slow query log'],
        'slowlog.on' => ['PUT', '/dbs/slowlog', 'manage', true, ['seconds', 'no_index'], 'The slow query log'],
        'slowlog.off' => ['DELETE', '/dbs/slowlog', 'manage', true, [], 'The slow query log'],
        'slowlog.digest' => ['GET', '/dbs/slowlog/digest', 'view', false, ['app', 'db', 'range', 'top'], 'The slow query log'],
        'slowlog.clear' => ['POST', '/dbs/slowlog/clear', 'manage', true, [], 'The slow query log'],
        'wp.list' => ['GET', '/wordpress', 'view', false, [], 'WordPress'],
        'wp.status' => ['GET', '/apps/{name}/wordpress', 'view', false, ['name'], 'WordPress'],
        'wp.update' => ['POST', '/apps/{name}/wordpress/update', 'manage', true, ['name', 'what', 'only', 'no_snapshot'], 'WordPress'],
        'wp.update.db' => ['POST', '/apps/{name}/wordpress/update-db', 'manage', true, ['name'], 'WordPress'],
        'wp.snapshots' => ['GET', '/apps/{name}/wordpress/snapshots', 'view', false, ['name'], 'WordPress'],
        'wp.rollback' => ['POST', '/apps/{name}/wordpress/rollback', 'manage', true, ['name', 'snapshot'], 'WordPress'],
        'wp.login' => ['POST', '/apps/{name}/wordpress/login', 'manage', false, ['name', 'user'], 'WordPress'],
        'docker.list' => ['GET', '/docker', 'view', false, [], 'Docker services'],
        'docker.presets' => ['GET', '/docker/presets', 'view', false, [], 'Docker services'],
        'docker.install' => ['POST', '/docker/install', 'manage', true, [], 'Docker services'],
        'docker.add' => ['POST', '/docker/services', 'manage', true, ['name', 'preset', 'tag', 'image', 'port', 'volume', 'command', 'git', 'branch', 'path', 'staged', 'memory', 'cpus', 'app', 'env'], 'Docker services'],
        'docker.stage' => ['PUT', '/docker/staged/{service}', 'manage', false, ['service', 'compose', 'env'], 'Docker services', 'compose'],
        'docker.key' => ['POST', '/docker/keys/{service}', 'manage', false, ['service'], 'Docker services'],
        'docker.login' => ['PUT', '/docker/registries/{registry}', 'manage', false, ['registry', 'username', 'password'], 'Docker services', 'password'],
        'docker.logout' => ['DELETE', '/docker/registries/{registry}', 'manage', false, ['registry'], 'Docker services'],
        'docker.show' => ['GET', '/docker/services/{service}', 'view', false, ['service'], 'Docker services'],
        'docker.env' => ['GET', '/docker/services/{service}/env', 'manage', false, ['service'], 'Docker services'],
        'docker.start' => ['POST', '/docker/services/{service}/start', 'manage', true, ['service'], 'Docker services'],
        'docker.stop' => ['POST', '/docker/services/{service}/stop', 'manage', true, ['service'], 'Docker services'],
        'docker.restart' => ['POST', '/docker/services/{service}/restart', 'manage', true, ['service'], 'Docker services'],
        'docker.logs' => ['GET', '/docker/services/{service}/logs', 'view', false, ['service', 'lines', 'container'], 'Docker services'],
        'docker.pull' => ['POST', '/docker/services/{service}/pull', 'manage', true, ['service'], 'Docker services'],
        'docker.remove' => ['DELETE', '/docker/services/{service}', 'manage', true, ['service', 'purge'], 'Docker services'],
        'mailer.status' => ['GET', '/mailer', 'view', false, [], 'Cipi Mailer'],
        'mailer.check' => ['GET', '/mailer/check', 'view', false, ['domain'], 'Cipi Mailer'],
        'mailer.install' => ['POST', '/mailer/install', 'manage', true, ['hostname', 'port', 'implicit'], 'Cipi Mailer'],
        'mailer.port' => ['PUT', '/mailer/port', 'manage', false, ['port', 'implicit'], 'Cipi Mailer'],
        'mailer.access' => ['PUT', '/mailer/access', 'manage', false, ['addresses'], 'Cipi Mailer'],
        'mailer.access.open' => ['DELETE', '/mailer/access', 'manage', false, [], 'Cipi Mailer'],
        'mailer.power' => ['PUT', '/mailer/enabled', 'manage', false, ['enabled'], 'Cipi Mailer'],
        'mailer.tls' => ['POST', '/mailer/tls', 'manage', true, [], 'Cipi Mailer'],
        'mailer.domains' => ['GET', '/mailer/domains', 'view', false, [], 'Cipi Mailer'],
        'mailer.domain.add' => ['POST', '/mailer/domains', 'manage', false, ['domain', 'limit', 'selector'], 'Cipi Mailer'],
        'mailer.domain.show' => ['GET', '/mailer/domains/{domain}', 'view', false, ['domain'], 'Cipi Mailer'],
        'mailer.domain.limit' => ['PUT', '/mailer/domains/{domain}/limit', 'manage', false, ['domain', 'limit'], 'Cipi Mailer'],
        'mailer.domain.rotate' => ['POST', '/mailer/domains/{domain}/rotate', 'manage', false, ['domain'], 'Cipi Mailer'],
        'mailer.domain.remove' => ['DELETE', '/mailer/domains/{domain}', 'manage', false, ['domain'], 'Cipi Mailer'],
        'mailer.users' => ['GET', '/mailer/users', 'view', false, [], 'Cipi Mailer'],
        'mailer.user.add' => ['POST', '/mailer/users', 'manage', false, ['user', 'limit'], 'Cipi Mailer'],
        'mailer.user.password' => ['POST', '/mailer/users/{user}/password', 'manage', false, ['user'], 'Cipi Mailer'],
        'mailer.user.remove' => ['DELETE', '/mailer/users/{user}', 'manage', false, ['user'], 'Cipi Mailer'],
        'mailer.relay' => ['PUT', '/mailer/relay', 'manage', false, ['host', 'port', 'user', 'password'], 'Cipi Mailer', 'password'],
        'mailer.relay.off' => ['DELETE', '/mailer/relay', 'manage', false, [], 'Cipi Mailer'],
        'mailer.test' => ['POST', '/mailer/test', 'manage', false, ['from', 'to'], 'Cipi Mailer'],
        'mailer.queue' => ['GET', '/mailer/queue', 'view', false, [], 'Cipi Mailer'],
        'mailer.queue.flush' => ['POST', '/mailer/queue/flush', 'manage', false, [], 'Cipi Mailer'],
        'mailer.queue.delete' => ['DELETE', '/mailer/queue/{id}', 'manage', false, ['id'], 'Cipi Mailer'],
        'mailer.queue.clear' => ['DELETE', '/mailer/queue', 'manage', false, [], 'Cipi Mailer'],
        'mailer.log' => ['GET', '/mailer/log', 'view', false, ['lines', 'domain', 'hours'], 'Cipi Mailer'],
        'storage.status' => ['GET', '/storage', 'view', false, [], 'Cipi Storage'],
        'storage.install' => ['POST', '/storage/install', 'manage', true, [], 'Cipi Storage'],
        'storage.buckets' => ['GET', '/storage/buckets', 'view', false, [], 'Cipi Storage'],
        'storage.bucket.create' => ['POST', '/storage/buckets', 'manage', false, ['name', 'quota', 'max_objects'], 'Cipi Storage'],
        'storage.bucket.show' => ['GET', '/storage/buckets/{bucket}', 'view', false, ['bucket'], 'Cipi Storage'],
        'storage.bucket.quota' => ['PUT', '/storage/buckets/{bucket}/quota', 'manage', false, ['bucket', 'quota', 'max_objects'], 'Cipi Storage'],
        'storage.bucket.delete' => ['DELETE', '/storage/buckets/{bucket}', 'manage', false, ['bucket'], 'Cipi Storage'],
        'storage.keys' => ['GET', '/storage/keys', 'view', false, [], 'Cipi Storage'],
        'storage.key.create' => ['POST', '/storage/keys', 'manage', false, ['name'], 'Cipi Storage'],
        'storage.key.show' => ['GET', '/storage/keys/{key}', 'view', false, ['key'], 'Cipi Storage'],
        'storage.key.delete' => ['DELETE', '/storage/keys/{key}', 'manage', false, ['key'], 'Cipi Storage'],
        'storage.allow' => ['PUT', '/storage/buckets/{bucket}/keys/{key}', 'manage', false, ['bucket', 'key', 'scope'], 'Cipi Storage'],
        'storage.deny' => ['DELETE', '/storage/buckets/{bucket}/keys/{key}', 'manage', false, ['bucket', 'key'], 'Cipi Storage'],
        'storage.link' => ['PUT', '/storage/buckets/{bucket}/apps/{name}', 'manage', false, ['bucket', 'name', 'scope', 'no_env'], 'Cipi Storage'],
        'storage.unlink' => ['DELETE', '/storage/buckets/{bucket}/apps/{name}', 'manage', false, ['bucket', 'name'], 'Cipi Storage'],
        'storage.lifecycle' => ['PUT', '/storage/buckets/{bucket}/lifecycle', 'manage', false, ['bucket', 'expire_days', 'prefix', 'abort_days'], 'Cipi Storage'],
        'storage.lifecycle.off' => ['DELETE', '/storage/buckets/{bucket}/lifecycle', 'manage', false, ['bucket'], 'Cipi Storage'],
        'storage.cors' => ['PUT', '/storage/buckets/{bucket}/cors', 'manage', false, ['bucket', 'origins'], 'Cipi Storage'],
        'storage.cors.off' => ['DELETE', '/storage/buckets/{bucket}/cors', 'manage', false, ['bucket'], 'Cipi Storage'],
        'storage.public' => ['PUT', '/storage/buckets/{bucket}/public', 'manage', true, ['bucket', 'domain'], 'Cipi Storage'],
        'storage.public.off' => ['DELETE', '/storage/buckets/{bucket}/public', 'manage', false, ['bucket'], 'Cipi Storage'],
        'storage.endpoint' => ['PUT', '/storage/endpoint', 'manage', true, ['domain'], 'Cipi Storage'],
        'storage.endpoint.off' => ['DELETE', '/storage/endpoint', 'manage', false, [], 'Cipi Storage'],
        'encryption.status' => ['GET', '/encryption', 'view', false, [], 'Encryption at rest'],
        'sshport.show' => ['GET', '/ssh/port', 'view', false, [], 'The SSH port'],
        'sshport.move' => ['PUT', '/ssh/port', 'manage', true, ['port'], 'The SSH port'],
        'sshport.confirm' => ['POST', '/ssh/port/confirm', 'manage', true, [], 'The SSH port'],
        'sshport.revert' => ['POST', '/ssh/port/revert', 'manage', true, [], 'The SSH port'],
        'realip.sources' => ['GET', '/firewall/real-ip/sources', 'view', false, [], 'The visitor\'s address behind a proxy'],
        'realip.proxy' => ['PUT', '/firewall/real-ip/proxy', 'manage', true, ['addresses', 'header'], 'The visitor\'s address behind a proxy'],
        'realip.tunnel' => ['PUT', '/firewall/real-ip/tunnel', 'manage', true, ['header'], 'The visitor\'s address behind a proxy'],
        'realip.cdn' => ['PUT', '/firewall/real-ip/cdn', 'manage', true, ['cdn'], 'The visitor\'s address behind a proxy'],
        'realip.url' => ['PUT', '/firewall/real-ip/url', 'manage', true, ['url', 'header'], 'The visitor\'s address behind a proxy'],
        'realip.proxy_protocol' => ['PUT', '/firewall/real-ip/proxy-protocol', 'manage', true, ['addresses', 'port'], 'The visitor\'s address behind a proxy'],
        'logforward.status' => ['GET', '/logs/forward', 'view', false, [], 'Log forwarding'],
        'logforward.test' => ['POST', '/logs/forward/test', 'manage', false, [], 'Log forwarding'],
        'cache.params' => ['PUT', '/apps/{name}/cache/params', 'manage', true, ['name', 'params'], 'An app\'s own tracking parameters'],
        'cache.warm' => ['PUT', '/apps/{name}/cache/warm', 'manage', true, ['name', 'enabled', 'max'], 'Warming the page cache'],
        'cache.warm.now' => ['POST', '/apps/{name}/cache/warm', 'manage', true, ['name'], 'Warming the page cache'],
        'marketplace.list' => ['GET', '/marketplace', 'view', false, [], 'Marketplace'],
        'marketplace.show' => ['GET', '/marketplace/{id}', 'view', false, ['id'], 'Marketplace'],
        'marketplace.install' => ['POST', '/marketplace/{id}/install', 'manage', true, ['id', 'domain', 'user', 'admin_email', 'admin_user', 'php', 'engine', 'sqlite', 'db_host', 'db_port', 'db_name', 'db_user', 'db_password', 'imap_host', 'smtp_host', 'ssl'], 'Marketplace', 'db_password'],
        'marketplace.password' => ['POST', '/apps/{name}/marketplace/password', 'manage', true, ['name'], 'Marketplace'],
        'marketplace.update' => ['POST', '/apps/{name}/marketplace/update', 'manage', true, ['name'], 'Marketplace'],
    ];

    /** @return array{method: string, path: string, level: string, job: bool, in: list<string>, what: string, secret: ?string}|null */
    public static function get(string $id): ?array
    {
        $op = self::OPS[$id] ?? null;

        return $op === null ? null : ['method' => $op[0], 'path' => $op[1], 'level' => $op[2], 'job' => $op[3], 'in' => $op[4], 'what' => $op[5], 'secret' => $op[6] ?? null];
    }

    /** The inputs of an operation that are part of its path: {name}, {bucket}… */
    public static function pathInputs(string $id): array
    {
        preg_match_all('/\{([a-z_]+)\}/', self::OPS[$id][1] ?? '', $m);

        return $m[1];
    }

    /** Whether an operation is about one app: its path, or its input, names it. */
    public static function ofApp(string $id): bool
    {
        return str_starts_with(self::OPS[$id][1] ?? '', '/apps/{name}');
    }

    /** What a job of an operation is called while it runs: "Shield: apply". */
    public static function label(string $id): string
    {
        $op = self::OPS[$id] ?? null;
        $verb = trim(str_replace(['.', '_'], ' ', (string) substr(strstr($id, '.') ?: '', 1)));

        return $op === null ? $id : $op[5].($verb !== '' ? ': '.$verb : '');
    }
}
