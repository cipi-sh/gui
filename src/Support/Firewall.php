<?php

namespace CipiGui\Support;

/**
 * What the Firewall tab shows and checks (4.6.0, API 1.44 / Cipi 5.14.0):
 * the rules of `GET /api/firewall` in words, the bans of fail2ban and CrowdSec
 * in one list, and the form values the API would refuse, refused first.
 * No framework: tests/standalone.php runs it.
 */
final class Firewall
{
    /** A server whose firewall status reports the rescue choice (Cipi 5.32.0+). */
    public static function knowsRescueChoice(?array $firewall): bool
    {
        return is_array($firewall['crowdsec'] ?? null) && array_key_exists('rescue_off', $firewall['crowdsec']) && array_key_exists('recovery', $firewall['crowdsec']);
    }

    /**
     * The ways back after a CrowdSec ban other than the rescue, as the server
     * finds them: [{kind: mesh|cloudflare-ssh|allowlist, detail}].
     *
     * @return list<array{kind: string, detail: string}>
     */
    public static function recovery(?array $firewall): array
    {
        $out = [];
        foreach ((array) ($firewall['crowdsec']['recovery'] ?? []) as $r) {
            if (is_array($r) && in_array($r['kind'] ?? null, ['mesh', 'cloudflare-ssh', 'allowlist'], true)) {
                $out[] = ['kind' => (string) $r['kind'], 'detail' => (string) ($r['detail'] ?? '')];
            }
        }

        return $out;
    }

    /** A port (1–65535) or a range (8000:8100), without leading zeros; null when it is neither. */
    public static function normalizePort(string $port): ?string
    {
        if (! preg_match('/^\s*(\d{1,5})(?::(\d{1,5}))?\s*$/', $port, $m)) {
            return null;
        }
        $lo = (int) $m[1];
        if ($lo < 1 || $lo > 65535) {
            return null;
        }
        if (! isset($m[2]) || $m[2] === '') {
            return (string) $lo;
        }
        $hi = (int) $m[2];

        return $hi > $lo && $hi <= 65535 ? $lo.':'.$hi : null;
    }

    /** An IPv4/IPv6 address, or a CIDR range of one. */
    public static function isAddress(string $value): bool
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > 49) {
            return false;
        }
        if (! str_contains($value, '/')) {
            return filter_var($value, FILTER_VALIDATE_IP) !== false;
        }
        [$ip, $mask] = explode('/', $value, 2);
        if (! ctype_digit($mask)) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return (int) $mask <= 32;
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false && (int) $mask <= 128;
    }

    /** Wider than IPv4 /8 or IPv6 /16: the API refuses to block it. */
    public static function tooWide(string $value): bool
    {
        if (! str_contains($value, '/')) {
            return false;
        }
        $mask = (int) substr($value, strpos($value, '/') + 1);

        return str_contains($value, ':') ? $mask < 16 : $mask < 8;
    }

    /** "8080/tcp", "80,443/tcp", "3000", "Every port". */
    public static function portLabel(array $rule): string
    {
        $port = (string) ($rule['port'] ?? 'any');
        $proto = (string) ($rule['proto'] ?? 'any');
        if ($port === 'any') {
            return $proto === 'any' ? 'Every port' : 'Every '.strtoupper($proto).' port';
        }

        return $proto === 'any' ? $port : $port.'/'.$proto;
    }

    public static function fromLabel(array $rule): string
    {
        $from = (string) ($rule['from'] ?? 'any');

        return $from === 'any' ? 'Anywhere' : $from;
    }

    public static function familyLabel(?string $family): string
    {
        return match ($family) {
            'v4' => 'IPv4',
            'v6' => 'IPv6',
            default => 'IPv4 + IPv6',
        };
    }

    /** The Cipi feature that owns a rule (its comment), in words. */
    public static function managedLabel(?string $managedBy): ?string
    {
        return match ($managedBy) {
            'zero-trust' => 'Zero Trust',
            'http3' => 'HTTP/3',
            'metrics' => 'Metrics',
            'crowdsec' => 'CrowdSec rescue',
            'cipi' => 'Cipi',
            default => null,
        };
    }

    /**
     * HTTP/2 and HTTP/3 of `GET /api/firewall` (`protocols`), as the card
     * shows them. Each is one setting for the whole server, off until turned
     * on. Null when the server says nothing of them.
     *
     *  - `blocked`: why neither can be turned on now — an nginx below its
     *    security floor, or one the server's nightly update does not reach;
     *    the server refuses both, so the card does not offer them;
     *  - `can_enable`: off, this nginx can do it, and nothing above stops it.
     *    For HTTP/3 also: QUIC is not already set up by hand (`elsewhere`),
     *    which the server refuses rather than write over;
     *  - `port` (HTTP/3): `open`, `held` (a Zero Trust lock keeps 443/udp
     *    closed with 80/443: `holders`), `unfiltered` (no firewall is active
     *    on the server) or `closed` — on, and nothing lets it in;
     *  - `unattended`: one of the two is on while nginx's nightly update is
     *    off — its next security fixes wait for someone to install them.
     *
     * @return array{blocked: ?string, nginx: ?string, unattended: bool, http2: array, http3: array}|null
     */
    public static function protocols(array $firewall): ?array
    {
        $p = $firewall['protocols'] ?? null;
        if (! is_array($p)) {
            return null;
        }
        $nginx = is_array($p['nginx'] ?? null) ? $p['nginx'] : [];
        $version = is_string($nginx['version'] ?? null) && $nginx['version'] !== '' ? $nginx['version'] : null;
        $floor = is_string($nginx['floor'] ?? null) && $nginx['floor'] !== '' ? $nginx['floor'] : null;
        $blocked = match ($nginx['security'] ?? null) {
            'vulnerable' => 'nginx'.($version ? ' '.$version : '').' lacks the latest security fixes'.($floor ? ' ('.$floor.' has them)' : '').': with HTTP/2 or HTTP/3 on, what it lacks could be reached.',
            'distro' => 'nginx'.($version ? ' '.$version : '').' is the build of Ubuntu\'s archive, which the server\'s nightly update does not reach.',
            default => null,
        };
        $strings = static fn ($v): array => array_values(array_filter(is_array($v) ? $v : [], static fn ($x) => is_string($x) && $x !== ''));
        $one = static function (mixed $raw) use ($blocked, $strings): array {
            $raw = is_array($raw) ? $raw : [];
            $enabled = ! empty($raw['enabled']);
            $available = ! empty($raw['available']);

            return [
                'enabled' => $enabled,
                'available' => $available,
                'reason' => is_string($raw['reason'] ?? null) && $raw['reason'] !== '' ? $raw['reason'] : null,
                'elsewhere' => $strings($raw['elsewhere'] ?? []),
                'can_enable' => ! $enabled && $available && $blocked === null,
            ];
        };
        $h2 = $one($p['http2'] ?? null);
        $h3 = $one($p['http3'] ?? null);
        $raw3 = is_array($p['http3'] ?? null) ? $p['http3'] : [];
        $holders = array_values(array_filter(
            array_map(static fn ($h) => is_string($h) ? strtolower($h) : '', is_array($raw3['held_by'] ?? null) ? $raw3['held_by'] : []),
            static fn (string $h) => in_array($h, ['cloudflare', 'tailscale', 'netbird'], true),
        ));
        $h3['can_enable'] = $h3['can_enable'] && $h3['elsewhere'] === [];
        $h3['https_vhosts'] = max(0, (int) ($raw3['https_vhosts'] ?? 0));
        $h3['vhosts'] = max(0, (int) ($raw3['vhosts'] ?? 0));
        $h3['without'] = $strings($raw3['without'] ?? []);
        $h3['holders'] = array_map(static fn (string $h): string => match ($h) {
            'tailscale' => 'Tailscale',
            'netbird' => 'NetBird',
            default => 'Cloudflare',
        }, $holders);
        $h3['port'] = match (true) {
            ($raw3['udp'] ?? null) === 'open' => 'open',
            ($raw3['udp'] ?? null) === 'no-firewall' => 'unfiltered',
            $holders !== [] => 'held',
            default => 'closed',
        };

        return [
            'blocked' => $blocked,
            'nginx' => $version,
            'unattended' => ($nginx['autoupdate'] ?? null) === false && ($h2['enabled'] || $h3['enabled']),
            'http2' => $h2,
            'http3' => $h3,
        ];
    }

    /**
     * The Zero Trust locks of `GET /api/firewall`, in words: what is kept
     * closed, by whom, and the commands that reopen it on the server. A lock
     * is Cloudflare's (`cipi zt lock`) or the mesh network's (`cipi zt
     * tailscale|netbird lock`); a server that does not say who holds a lock
     * has Cloudflare's. `mesh` says whether a mesh network holds one of them:
     * those are also reopened from the Zero Trust tab. Null when nothing is
     * locked.
     *
     * @return array{text: string, commands: list<string>, mesh: bool}|null
     */
    public static function zeroTrustLocks(array $zeroTrust): ?array
    {
        $by = is_array($zeroTrust['by'] ?? null) ? $zeroTrust['by'] : [];
        $holders = static function (string $what) use ($zeroTrust, $by): array {
            if (empty($zeroTrust['lock_'.$what])) {
                return [];
            }
            $named = array_values(array_unique(array_filter(
                array_map(static fn ($h) => is_string($h) ? strtolower($h) : '', is_array($by[$what] ?? null) ? $by[$what] : []),
                static fn (string $h) => in_array($h, ['cloudflare', 'tailscale', 'netbird'], true),
            )));

            return $named !== [] ? $named : ['cloudflare'];
        };
        $http = $holders('http');
        $ssh = $holders('ssh');
        if ($http === [] && $ssh === []) {
            return null;
        }
        $name = static fn (string $h): string => match ($h) {
            'tailscale' => 'the Tailscale network',
            'netbird' => 'the NetBird network',
            default => 'Cloudflare',
        };
        $parts = [];
        $commands = [];
        if ($http !== []) {
            $parts[] = '80/443 to '.implode(' and ', array_map($name, $http));
            foreach ($http as $h) {
                $commands[] = $h === 'cloudflare' ? 'sudo cipi zt unlock http' : 'sudo cipi zt '.$h.' unlock http';
            }
        }
        if ($ssh !== []) {
            $mesh = array_values(array_filter($ssh, static fn (string $h) => $h !== 'cloudflare'));
            $parts[] = $mesh !== [] && count($mesh) === count($ssh)
                ? 'SSH to '.implode(' and ', array_map($name, $mesh))
                : 'SSH closed';
            foreach ($ssh as $h) {
                $commands[] = $h === 'cloudflare' ? 'sudo cipi zt ssh unlock' : 'sudo cipi zt '.$h.' unlock ssh';
            }
        }

        return [
            'text' => 'Zero Trust keeps '.implode(' and ', $parts).': opening '.($http !== [] ? 'them' : 'it').' to everyone from here is refused.',
            'commands' => $commands,
            'mesh' => array_diff(array_merge($http, $ssh), ['cloudflare']) !== [],
        ];
    }

    /**
     * The mesh network of `GET /api/zt` (`details.mesh`), in the words the
     * Zero Trust tab shows. Null when the server says nothing of a mesh.
     *
     * @return array{on: bool, label: string, badge: string, tone: string, key: ?string, ssh: string}|null
     */
    public static function mesh(mixed $mesh): ?array
    {
        if (! is_array($mesh)) {
            return null;
        }
        $on = ! empty($mesh['enabled']) && is_string($mesh['provider'] ?? null) && $mesh['provider'] !== '';
        $label = match ($mesh['provider'] ?? null) {
            'tailscale' => 'Tailscale',
            'netbird' => 'NetBird',
            default => is_string($mesh['label'] ?? null) && $mesh['label'] !== '' ? $mesh['label'] : 'Mesh',
        };
        if (! $on) {
            return ['on' => false, 'label' => $label, 'badge' => 'Off', 'tone' => 'gray', 'key' => null, 'ssh' => ''];
        }
        $connected = ! empty($mesh['connected']);
        $warnings = is_array($mesh['warnings'] ?? null) ? $mesh['warnings'] : [];
        $key = null;
        if (($mesh['provider'] ?? null) === 'tailscale') {
            $expiry = is_string($mesh['key_expiry'] ?? null) ? substr($mesh['key_expiry'], 0, 10) : null;
            $days = is_numeric($mesh['key_expires_in_days'] ?? null) ? (int) $mesh['key_expires_in_days'] : null;
            $key = $expiry === null ? 'Does not expire'
                : ($days !== null && $days <= 0 ? 'Expired on '.$expiry
                    : 'Expires on '.$expiry.($days !== null ? ' — in '.$days.' '.($days === 1 ? 'day' : 'days') : ''));
        }
        $ssh = is_array($mesh['ssh'] ?? null) && ! empty($mesh['ssh']['provider_ssh'])
            ? ($label === 'Tailscale' ? "Tailscale SSH — the tailnet's policy signs people in" : $label."'s own SSH server answers in place of OpenSSH")
            : "OpenSSH, with the server's keys";

        return [
            'on' => true,
            'label' => $label,
            'badge' => $label.' '.($connected ? 'connected' : 'disconnected'),
            'tone' => $connected ? ($warnings === [] ? 'green' : 'amber') : 'red',
            'key' => $key,
            'ssh' => $ssh,
        ];
    }

    /** Seconds the way `cipi firewall attempts` prints them: 1d, 6h, 30m, 45s. */
    public static function duration(mixed $seconds): string
    {
        if (! is_numeric($seconds) || (int) $seconds <= 0) {
            return '—';
        }
        $s = (int) $seconds;

        return match (true) {
            $s % 86400 === 0 => ($s / 86400).'d',
            $s % 3600 === 0 => ($s / 3600).'h',
            $s % 60 === 0 => ($s / 60).'m',
            default => $s.'s',
        };
    }

    /**
     * Every banned address — each fail2ban jail and CrowdSec's decisions — in
     * one list. An address banned in several places is one row with every
     * place named; one unban lifts all of them.
     *
     * @return list<array{ip: string, by: list<string>, reason: string, duration: string}>
     */
    public static function bans(array $firewall): array
    {
        $rows = [];
        // A server whose API lifts one ban at a time (cipi/api 1.59, Cipi 5.31) gives each jail its
        // `bans`; an older one does not, and would take `from` for nothing and lift every ban.
        $one = self::liftsOneBan($firewall);
        foreach ((array) ($firewall['fail2ban']['jails'] ?? []) as $jail) {
            if (! is_array($jail)) {
                continue;
            }
            $name = (string) ($jail['jail'] ?? '');
            $times = [];
            foreach ((array) ($jail['bans'] ?? []) as $b) {
                if (is_array($b) && is_string($b['ip'] ?? null)) {
                    $times[$b['ip']] = $b;
                }
            }
            foreach ((array) ($jail['banned'] ?? []) as $ip) {
                if (! is_string($ip) || $ip === '') {
                    continue;
                }
                $rows[$ip] ??= ['ip' => $ip, 'by' => [], 'reason' => '', 'duration' => '', 'sources' => []];
                $rows[$ip]['by'][] = 'fail2ban · '.$name;
                $t = $times[$ip] ?? [];
                $rows[$ip]['sources'][] = [
                    'from' => $name,
                    'label' => self::jailLabel($name),
                    'left' => self::banLeft($t['left'] ?? null, (bool) ($t['permanent'] ?? false)),
                    'repeat' => (bool) ($jail['repeat_offenders'] ?? ($name === 'recidive')),
                    'liftable' => $one && preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $name) === 1,
                ];
            }
        }
        foreach ((array) ($firewall['crowdsec']['decisions'] ?? []) as $d) {
            $ip = is_array($d) ? (string) ($d['ip'] ?? '') : '';
            if ($ip === '') {
                continue;
            }
            $rows[$ip] ??= ['ip' => $ip, 'by' => [], 'reason' => '', 'duration' => '', 'sources' => []];
            $rows[$ip]['by'][] = 'CrowdSec';
            $rows[$ip]['reason'] = (string) ($d['reason'] ?? '');
            $rows[$ip]['duration'] = (string) ($d['duration'] ?? '');
            $rows[$ip]['sources'][] = ['from' => 'crowdsec', 'label' => 'CrowdSec', 'left' => (string) ($d['duration'] ?? '') !== '' ? $d['duration'].' left' : '', 'repeat' => false, 'liftable' => $one];
        }

        return array_values($rows);
    }

    /** The server lifts one ban at a time: each jail comes with its `bans` (cipi/api 1.59+). */
    public static function liftsOneBan(array $firewall): bool
    {
        foreach ((array) ($firewall['fail2ban']['jails'] ?? []) as $jail) {
            if (is_array($jail) && array_key_exists('bans', $jail)) {
                return true;
            }
        }

        return false;
    }

    /** What a jail Cipi sets up is for. */
    public static function jailLabel(string $jail): string
    {
        return match ($jail) {
            'sshd' => 'sshd · failed SSH logins',
            'recidive' => 'recidive · repeat offenders',
            default => $jail,
        };
    }

    /** 6d 23h left, for good, or nothing when the server does not say. */
    public static function banLeft(mixed $left, bool $permanent = false): string
    {
        if ($permanent) {
            return 'for good';
        }
        if (! is_numeric($left)) {
            return '';
        }
        $s = max(0, (int) $left);
        [$d, $h, $m] = [intdiv($s, 86400), intdiv($s % 86400, 3600), intdiv($s % 3600, 60)];

        return match (true) {
            $d > 0 => $d.'d'.($h > 0 ? ' '.$h.'h' : '').' left',
            $h > 0 => $h.'h'.($m > 0 ? ' '.$m.'m' : '').' left',
            $m > 0 => $m.'m left',
            default => $s.'s left',
        };
    }

    /**
     * The rules in ufw's order, and apart from them the blocked addresses
     * (what `cipi firewall block` made).
     *
     * @return array{rules: list<array>, blocks: list<array>}
     */
    public static function sections(array $firewall): array
    {
        $rules = array_values(array_filter((array) ($firewall['ufw']['rules'] ?? []), 'is_array'));

        return [
            'rules' => array_values(array_filter($rules, fn ($r) => ($r['kind'] ?? '') !== 'block')),
            'blocks' => array_values(array_filter($rules, fn ($r) => ($r['kind'] ?? '') === 'block')),
        ];
    }
}
