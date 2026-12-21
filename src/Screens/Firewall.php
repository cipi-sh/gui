<?php

namespace CipiGui\Screens;

use CipiGui\Screens\Concerns\InteractsWithCipiServer;
use CipiGui\Screens\Concerns\ManagesAsyncJobs;
use CipiGui\Screens\Concerns\ManagesOps;
use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Support\Firewall as F;
use CipiGui\Screens\Attributes\Locked;
use CipiGui\Support\PublicId;

/**
 * Firewall (API 1.44+ / Cipi ≥ 5.14.0): the server's Firewall tab.
 *
 *  - UFW: the rules, opening a port (to everyone or to an address), removing
 *    what the panel or `cipi firewall allow` opened, blocking an address;
 *  - fail2ban: failed SSH logins before a ban, the banned addresses, unban;
 *  - CrowdSec: on/off (jobs), its allowlist, its decisions (unbanned with the
 *    same button as fail2ban's), and its rescue listener left off or turned on
 *    again (Cipi 5.32.0) — with the ways back after a ban the server finds;
 *  - the visitor's address behind Cloudflare (`cipi nginx real-ip`): on,
 *    Cloudflare's ranges fetched again, off — what fail2ban and CrowdSec ban;
 *  - HTTP/2 and HTTP/3 (`cipi nginx http2|http3`): each on or off for the
 *    whole server — HTTP/3 is a port of this firewall, 443/udp.
 *
 * Reading needs a level on the server; changing needs `manage`. What keeps the
 * server reachable — its SSH port, 80, 443, a Zero Trust lock, the panel's own
 * address — is refused by the API and the CLI whatever is sent from here; the
 * page does not offer it either. Every value an action takes is one the page
 * lists (the rules, the bans, the allowlist are locked), never one the request
 * made up.
 */
class Firewall extends Screen
{
    use InteractsWithCipiServer;
    use ManagesAsyncJobs;
    // Cipi 6: the real address behind a proxy, a tunnel, a CDN, a list of your own or the PROXY protocol.
    use ManagesOps;

    public bool $loaded = false;

    public bool $unsupported = false;

    public string $unsupportedReason = '';

    /** `GET /api/firewall`, as the server last answered. */
    #[Locked]
    public array $firewall = [];

    /**
     * `GET /api/nginx/wildcards`: the names under another app's wildcard that
     * the server holds until they have HTTPS of their own. Null on a server
     * that does not report them.
     */
    #[Locked]
    public ?array $wildcards = null;

    // ── forms ──
    public string $rulePort = '';

    public string $ruleFrom = '';

    public string $ruleProto = 'tcp';

    public string $blockAddress = '';

    public string $attempts = '';

    public string $allowAddress = '';

    /** Enable CrowdSec without the rescue listener (Cipi 5.32.0+). */
    public bool $csNoRescue = false;

    /** Without the rescue: the provider's console is the way back after a ban. */
    public bool $csConsoleAccess = false;

    public function mount(?int $serverId = null): void
    {
        $this->serverId = $serverId ?? (int) session('cipi_gui_server_id');
    }

    public function init(): void
    {
        $this->load();
    }

    public function canManage(): bool
    {
        return Access::canManageServer($this->panelUser(), (int) ($this->serverId ?? 0));
    }

    protected function mayRead(): bool
    {
        $id = (int) ($this->serverId ?? 0);

        return $id !== 0 && Access::canViewServer($this->panelUser(), $id);
    }

    public function load(): void
    {
        if (! $this->mayRead()) {
            $this->loaded = true;

            return;
        }

        // Its own request: a server (or a token) that does not answer it leaves the page as it was.
        try {
            $this->wildcards = $this->client()->nginxWildcards();
        } catch (CipiApiException) {
            $this->wildcards = null;
        }

        try {
            $this->sync($this->client()->firewall());
            $this->unsupported = false;
            $this->unsupportedReason = '';
            $this->error = null;
        } catch (CipiApiException $e) {
            if ($this->isUnsupported($e) || $e->getStatusCode() === 503) {
                $this->unsupported = true;
                $this->unsupportedReason = $this->friendlyApiError($e);
            } else {
                $this->error = $this->friendlyApiError($e);
            }
        } finally {
            $this->loaded = true;
        }
    }

    protected function sync(?array $firewall): void
    {
        if ($firewall === null) {
            // The change went through; the read after it did not: ask again.
            $firewall = $this->client()->firewall();
        }
        $this->firewall = $firewall;
        $this->attempts = isset($firewall['fail2ban']['attempts']) ? (string) $firewall['fail2ban']['attempts'] : '';
    }

    // ── UFW ───────────────────────────────────────────────────────────

    public function addRule(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->resetErrorBag();
        $port = F::normalizePort($this->rulePort);
        $from = trim($this->ruleFrom);
        if ($port === null) {
            $this->addError('rulePort', 'A port (1-65535) or a range such as 8000:8100.');
        }
        if ($from !== '' && ! F::isAddress($from)) {
            $this->addError('ruleFrom', 'An IPv4/IPv6 address or a CIDR range — or empty for everyone.');
        }
        if (! in_array($this->ruleProto, ['tcp', 'udp'], true)) {
            $this->addError('ruleProto', 'TCP or UDP.');
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $label = $port.'/'.$this->ruleProto.($from !== '' ? ' from '.$from : '');
        if ($this->change(fn (CipiApiClient $api) => $api->firewallAllow($port, $from !== '' ? $from : null, $this->ruleProto), 'Opened '.$label.'.')) {
            $this->reset(['rulePort', 'ruleFrom']);
            $this->ruleProto = 'tcp';
        }
    }

    /** A rule the page lists, by its place in the list; only one the server says may be removed. */
    public function removeRule(int $index): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $rule = $this->firewall['ufw']['rules'][$index] ?? null;
        if (! is_array($rule) || ! ($rule['removable'] ?? false) || ($rule['kind'] ?? '') !== 'port') {
            $this->dispatch('notify', type: 'error', message: 'This rule is not removed from the panel.');

            return;
        }

        $from = ($rule['from'] ?? 'any') === 'any' ? null : (string) $rule['from'];
        $this->change(
            fn (CipiApiClient $api) => $api->firewallRemove((string) $rule['port'], $from, (string) ($rule['proto'] ?? 'tcp'), (string) ($rule['action'] ?? 'allow')),
            'Removed '.F::portLabel($rule).($from ? ' from '.$from : '').'.',
        );
    }

    public function blockAddress(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->resetErrorBag();
        $address = trim($this->blockAddress);
        if (! F::isAddress($address)) {
            $this->addError('blockAddress', 'An IPv4/IPv6 address or a CIDR range.');

            return;
        }
        if (F::tooWide($address)) {
            $this->addError('blockAddress', 'Too wide a range: IPv4 /8 and IPv6 /16 at most.');

            return;
        }

        if ($this->change(fn (CipiApiClient $api) => $api->firewallBlock($address), 'Blocked '.$address.': no port of the server answers it.')) {
            $this->blockAddress = '';
        }
    }

    public function unblock(string $address): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $listed = array_column(F::sections($this->firewall)['blocks'], 'from');
        if (! in_array($address, $listed, true)) {
            return;
        }

        $this->change(fn (CipiApiClient $api) => $api->firewallUnblock($address), 'Unblocked '.$address.'.');
    }

    // ── fail2ban ──────────────────────────────────────────────────────

    public function saveAttempts(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->resetErrorBag();
        if (! preg_match('/^\d{1,3}$/', trim($this->attempts)) || (int) $this->attempts < 1 || (int) $this->attempts > 100) {
            $this->addError('attempts', 'From 1 to 100.');

            return;
        }

        $n = (int) $this->attempts;
        $this->change(fn (CipiApiClient $api) => $api->firewallAttempts($n), $n === 1
            ? 'One failed SSH login now bans the address — a mistyped password bans its owner too.'
            : $n.' failed SSH logins now ban the address.');
    }

    public function defaultAttempts(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->change(fn (CipiApiClient $api) => $api->firewallAttempts(null), 'Back to the default threshold.');
    }

    /**
     * Lift the bans of an address the page lists as banned — by fail2ban, CrowdSec or both: every
     * one, or with $from the one of a source the page lists for it (a jail such as recidive, or
     * crowdsec), on a server that lifts one ban at a time.
     */
    public function unban(string $ip, ?string $from = null): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        if (! in_array($ip, array_column(F::bans($this->firewall), 'ip'), true)) {
            return;
        }

        if ($from !== null) {
            $row = collect(F::bans($this->firewall))->firstWhere('ip', $ip);
            $source = collect((array) ($row['sources'] ?? []))->firstWhere('from', $from);
            if (! is_array($source) || ! ($source['liftable'] ?? false)) {
                return;
            }
            $this->change(fn (CipiApiClient $api) => $api->firewallUnban($ip, $from), 'The '.$source['label'].' ban of '.$ip.' lifted; its other bans stay.');

            return;
        }

        $this->change(fn (CipiApiClient $api) => $api->firewallUnban($ip), 'Every ban of '.$ip.' lifted.');
    }

    // ── The visitor's address behind Cloudflare ───────────────────────

    public function enableRealIp(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $was = (bool) ($this->firewall['real_ip']['enabled'] ?? false);
        $this->change(fn (CipiApiClient $api) => $api->firewallRealIpEnable(), $was
            ? 'Cloudflare\'s ranges fetched again.'
            : 'nginx now takes the visitor\'s address from Cloudflare.');
    }

    public function refreshRealIp(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->change(fn (CipiApiClient $api) => $api->firewallRealIpRefresh(), 'Cloudflare\'s ranges fetched again.');
    }

    /** Only what the server says may be turned off: on, and kept by this setting alone (not Zero Trust). */
    public function disableRealIp(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        if (! ($this->firewall['real_ip']['can_disable'] ?? false)) {
            $this->dispatch('notify', type: 'error', message: 'This is not turned off from the panel.');

            return;
        }

        $this->change(fn (CipiApiClient $api) => $api->firewallRealIpDisable(), 'nginx sees the address of each connection again.');
    }

    // ── HTTP/2 and HTTP/3 ─────────────────────────────────────────────

    /**
     * One of the two, on or off. On: only what the server says it can turn on
     * (this nginx can do it, and is not one the server would refuse). Off:
     * only what is on.
     */
    public function setProtocol(string $protocol, bool $on): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $state = F::protocols($this->firewall);
        if ($state === null || ! in_array($protocol, ['http2', 'http3'], true)) {
            return;
        }
        $label = $protocol === 'http3' ? 'HTTP/3' : 'HTTP/2';
        // HTTP/3 again while it is on: the server checks its vhosts and 443/udp once more.
        $again = $on && $protocol === 'http3' && $state['http3']['enabled'] && $state['blocked'] === null;
        if ($on && ! $again && ! $state[$protocol]['can_enable']) {
            $this->dispatch('notify', type: 'error', message: $state[$protocol]['enabled']
                ? $label.' is already on.'
                : $label.' cannot be turned on from here: '.($state[$protocol]['reason'] ?? $state['blocked'] ?? 'the card says why.'));

            return;
        }
        if (! $on && ! $state[$protocol]['enabled']) {
            return;
        }

        $this->change(fn (CipiApiClient $api) => $api->firewallProtocol($protocol, $on), match (true) {
            $protocol === 'http2' && $on => 'HTTP/2 is on for every HTTPS site of this server.',
            $protocol === 'http2' => 'HTTP/2 is off: HTTP/1.1 over TLS.',
            $on && $again => 'HTTP/3 checked again: its vhosts and 443/udp.',
            $on => 'HTTP/3 is on.',
            default => 'HTTP/3 is off: the apps answer over TCP.',
        });
    }

    // ── CrowdSec ──────────────────────────────────────────────────────

    public function enableCrowdsec(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        // A server that does not report the rescue choice is not sent one: it would start the listener all the same.
        $knows = F::knowsRescueChoice($this->firewall);
        $rescue = $knows && $this->csNoRescue ? false : null;
        $console = $rescue === false && $this->csConsoleAccess;
        $this->startJob($rescue === false ? 'Enable CrowdSec without the rescue' : 'Enable CrowdSec', fn (CipiApiClient $api) => $api->crowdsecEnable($rescue, $console));
    }

    /** The rescue listener off: no port, no token. The server refuses without another way back. */
    public function crowdsecRescueOff(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || ! F::knowsRescueChoice($this->firewall)) {
            return;
        }
        $console = $this->csConsoleAccess && F::recovery($this->firewall) === [];
        if ($this->change(fn (CipiApiClient $api) => $api->crowdsecRescue(false, $console), 'The rescue is off: no port, no token. The rescue link in earlier mails no longer works.')) {
            $this->csConsoleAccess = false;
        }
    }

    /** The rescue listener on again: the server mails its new link. */
    public function crowdsecRescueOn(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || ! F::knowsRescueChoice($this->firewall)) {
            return;
        }
        $this->change(fn (CipiApiClient $api) => $api->crowdsecRescue(true), 'The rescue is on: its new link went to the server\'s notification address.');
    }

    public function disableCrowdsec(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->startJob('Disable CrowdSec', fn (CipiApiClient $api) => $api->crowdsecDisable());
    }

    public function crowdsecAllow(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->resetErrorBag();
        $address = trim($this->allowAddress);
        if (! F::isAddress($address)) {
            $this->addError('allowAddress', 'An IPv4/IPv6 address or a CIDR range.');

            return;
        }

        if ($this->change(fn (CipiApiClient $api) => $api->crowdsecAllow($address), $address.' is never banned by CrowdSec.')) {
            $this->allowAddress = '';
        }
    }

    public function crowdsecUnallow(string $address): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        if (! in_array($address, (array) ($this->firewall['crowdsec']['allowlist'] ?? []), true)) {
            return;
        }

        $this->change(fn (CipiApiClient $api) => $api->crowdsecUnallow($address), $address.' removed from CrowdSec\'s allowlist.');
    }

    protected function onJobCompleted(array $data): void
    {
        $this->load();
    }

    protected function opsReload(): void
    {
        $this->load();
    }

    /** An enable that stopped halfway may have installed part of it: show what the server has now. */
    protected function onJobFailed(array $data): void
    {
        $this->load();
    }

    /**
     * A synchronous change; the API answers with the firewall after it.
     *
     * @param  callable(CipiApiClient): array{data: ?array, message: string}  $call
     */
    /** The guard written again from what nginx loads — after a vhost changed by hand. */
    public function syncWildcards(): void
    {
        if ($this->wildcards === null || ! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        try {
            $this->wildcards = $this->client()->nginxWildcardsSync();
            $this->dispatch('notify', type: 'success', message: 'The guard was written again from what nginx loads.');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    protected function change(callable $call, string $success): bool
    {
        try {
            $result = $call($this->client());
            $this->sync($result['data'] ?? null);
            $this->error = null;
            $this->dispatch('notify', type: 'success', message: $success);

            return true;
        } catch (CipiApiException $e) {
            $this->handleApiError($e);

            return false;
        }
    }

    public function render(): ScreenView
    {
        $firewall = $this->firewall;
        $ufw = (array) ($firewall['ufw'] ?? []);
        $f2b = (array) ($firewall['fail2ban'] ?? []);
        $cs = (array) ($firewall['crowdsec'] ?? []);
        $rip = is_array($firewall['real_ip'] ?? null) ? $firewall['real_ip'] : null;
        $sections = F::sections($firewall);
        $can = $this->canManage();

        // The rules as the page lists them: what each is, in words, and what may be done to it.
        $rules = [];
        foreach (array_values((array) ($ufw['rules'] ?? [])) as $i => $rule) {
            if (($rule['kind'] ?? '') === 'block') {
                continue;
            }
            $managed = F::managedLabel($rule['managed_by'] ?? null);
            $rules[] = [
                'index' => $i,
                'port' => F::portLabel($rule),
                'profile' => (string) ($rule['app'] ?? ''),
                'action' => ucfirst((string) ($rule['action'] ?? '?')),
                'allows' => ($rule['action'] ?? '') === 'allow',
                'out' => ($rule['direction'] ?? 'in') === 'out',
                'from' => F::fromLabel($rule),
                'interface' => (string) ($rule['interface'] ?? ''),
                'family' => F::familyLabel($rule['family'] ?? null),
                'comment' => (string) ($rule['comment'] ?? ''),
                'kept' => match (true) {
                    ($rule['managed_by'] ?? '') === 'http3' => 'http3',
                    ! empty($rule['protected']) => 'protected',
                    $managed !== null => 'managed',
                    $can && ! empty($rule['removable']) => 'removable',
                    ($rule['kind'] ?? '') === 'other' => 'other',
                    default => '',
                },
                'managed' => $managed,
            ];
        }
        $blocks = [];
        foreach ($sections['blocks'] as $rule) {
            $blocks[] = ['from' => (string) $rule['from'], 'family' => F::familyLabel($rule['family'] ?? null), 'removable' => ! empty($rule['removable'])];
        }
        $held = [];
        foreach ($this->wildcards !== null ? (array) ($this->wildcards['names'] ?? []) : [] as $name) {
            if (! is_array($name) || empty($name['name'])) {
                continue;
            }
            $families = array_values(array_map('strval', (array) ($name['sockets'] ?? [])));
            $held[] = [
                'name' => (string) $name['name'],
                'app' => (string) ($name['app'] ?? ''),
                'wildcard' => (string) ($name['wildcard'] ?? '—'),
                'wildcard_app' => (string) ($name['wildcard_app'] ?? ''),
                'on' => array_values(array_filter([! empty($name['https']) ? 'HTTPS' : null, ! empty($name['http3']) ? 'HTTP/3' : null])),
                'families' => $families,
                'oneFamily' => (in_array('tcp4', $families, true) xor in_array('tcp6', $families, true)) || (in_array('quic4', $families, true) xor in_array('quic6', $families, true)),
                'url' => ! empty($name['https']) && ! empty($name['app']) ? route('cipi-gui.apps.show', ['name' => $name['app'], 'server' => $this->serverId]) : null,
            ];
        }

        return $this->view('firewall', [
            'canManage' => $can,
            'empty' => $firewall === [],
            'ufw' => [
                'installed' => ! empty($ufw['installed']),
                'active' => ! empty($ufw['active']),
                'default' => (string) ($ufw['default_incoming'] ?? ''),
                'count' => count((array) ($ufw['rules'] ?? [])),
            ],
            'protected' => array_values(array_map('strval', (array) ($firewall['protected_ports'] ?? []))),
            'f2b' => [
                'installed' => ! empty($f2b['installed']),
                'running' => ! empty($f2b['running']),
                'attempts' => $f2b['attempts'] ?? null,
                'bantime' => F::duration($f2b['bantime'] ?? null),
                'findtime' => F::duration($f2b['findtime'] ?? null),
                'default' => $f2b['attempts_default'] ?? 3,
                'custom' => $f2b['attempts_custom'] ?? null,
                'pending' => ! empty($f2b['attempts_pending']),
            ],
            'cs' => [
                'installed' => ! empty($cs['installed']),
                'running' => ! empty($cs['running']),
                'bouncer' => (string) ($cs['bouncer'] ?? ''),
                'mode' => (string) ($cs['mode'] ?? ''),
                'decisions' => count((array) ($cs['decisions'] ?? [])),
                'rescue_off' => ! empty($cs['rescue_off']),
                'rescue' => (string) ($cs['rescue'] ?? ''),
                'rescue_port' => $cs['rescue_port'] ?? null,
                'console' => ! empty($cs['rescue_console_access']),
                'blockers' => array_values(array_map('strval', (array) ($cs['enable_blockers'] ?? []))),
                'ram_required' => $cs['ram_required_mb'] ?? 512,
                'ram_available' => $cs['ram_available_mb'] ?? '?',
                'allowlist' => array_values(array_map('strval', (array) ($cs['allowlist'] ?? []))),
                // The rescue listener may be left off (Cipi 5.32.0+), and these are the ways back after a ban the server finds.
                'knowsRescue' => F::knowsRescueChoice($firewall ?: null),
                'recovery' => array_values(array_map(fn ($way) => (string) ($way['detail'] ?? ''), F::recovery($firewall ?: null))),
            ],
            'ztLocks' => F::zeroTrustLocks((array) ($firewall['zero_trust'] ?? [])),
            'rules' => $rules,
            'noRules' => $sections['rules'] === [],
            'blocks' => $blocks,
            'bans' => F::bans($firewall),
            'rip' => $rip === null ? null : [
                'enabled' => ! empty($rip['enabled']),
                'header' => (string) ($rip['header'] ?? 'CF-Connecting-IP'),
                'ranges' => (int) ($rip['ranges'] ?? 0),
                'refreshed' => ! empty($rip['refreshed_at']) ? \CipiGui\Support\Clock::format($rip['refreshed_at']) : null,
                'nightly' => ! empty($rip['nightly_refresh']),
                'kept_by' => $rip['kept_by'] ?? null,
                'can_disable' => ! empty($rip['can_disable']),
                'bans_active' => ! empty($rip['bans_active']),
                // Cipi 6: which source, and what of it is believed; every source the server knows.
                'provider' => is_string($rip['provider'] ?? null) ? $rip['provider'] : null,
                'addresses' => is_array($rip['addresses'] ?? null) ? array_values(array_filter($rip['addresses'], 'is_string')) : null,
                'url' => is_string($rip['url'] ?? null) ? $rip['url'] : null,
                'port' => is_numeric($rip['port'] ?? null) ? (int) $rip['port'] : null,
                'sources' => array_values(array_filter((array) ($rip['sources'] ?? []), fn ($x) => is_array($x) && isset($x['id'], $x['label']))),
            ],
            'protocols' => F::protocols($firewall),
            'wildcards' => $this->wildcards === null ? null : $held,
            'urls' => ['servers' => route('cipi-gui.servers'), 'zt' => route('cipi-gui.server-manage', ['serverId' => PublicId::server($this->serverId), 'tab' => 'zt'])],
        ]);
    }
}
