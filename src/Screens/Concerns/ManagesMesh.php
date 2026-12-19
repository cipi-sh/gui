<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Screens\Attributes\Locked;
use CipiGui\Services\Access;
use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Support\Mesh;

/**
 * The mesh network of Zero Trust — Tailscale or NetBird — from the server's
 * Zero Trust tab: join a network, leave it, close and reopen the SSH port and
 * 80/443 to the world, Tailscale SSH on and off.
 *
 * Changing needs `manage` on the server and a token with `zt-manage`. What
 * must not happen from a browser — closing SSH before anyone has signed in
 * over the mesh, closing the way this panel reaches the server — is refused
 * by the server whatever is sent from here: the page greys the button out
 * and shows the server's reason, and an action that goes anyway gets the
 * same refusal back.
 *
 * The key of a join is sent once and then forgotten: it is cleared from the
 * form as soon as the server has answered, whatever it answered.
 *
 * Expects the host component to have `$zt` (what `GET /api/zt` answered) and
 * the server helpers of {@see InteractsWithCipiServer}.
 */
trait ManagesMesh
{
    public string $meshProvider = 'tailscale';

    public string $meshKey = '';

    public string $meshHostname = '';

    public string $meshControlUrl = '';

    public string $meshTags = '';

    public bool $meshDirect = false;

    public bool $meshAcceptDns = false;

    public bool $meshAcceptRoutes = false;

    public bool $meshSsh = false;

    /** What the server said after the last change, shown in the card until the next one. */
    #[Locked]
    public ?string $meshMessage = null;

    /**
     * The Zero Trust tab as its page draws it: the tunnel, the mesh network
     * and what the panel may do with it, the hostnames. Plain data, in words.
     *
     * @return array<string, mixed>
     */
    protected function tabViewZt(): array
    {
        $zt = $this->zt;
        $ztd = is_array($zt['details'] ?? null) ? $zt['details'] : null;
        $list = fn ($v) => is_array($v) && $v !== [] ? implode(', ', array_map('strval', $v)) : null;
        $on = fn ($v) => in_array($v, ['true', true, '1', 1], true);
        if ($ztd === null) {
            // An older server: the few lines `cipi zt status` prints.
            return ['zt' => [
                'legacy' => true,
                'enabled' => ! empty($zt['enabled']),
                'facts' => [
                    ['cloudflared', (string) ($zt['cloudflared'] ?? '—')],
                    ['Tunnel', (string) ($zt['tunnel'] ?? '—')],
                    ['Real IP header', (string) ($zt['real_ip'] ?? '—')],
                    ['HTTP lock', $on($zt['lock_http'] ?? null) ? 'On — only Cloudflare reaches 80/443' : 'Off'],
                    ['SSH lock', $on($zt['lock_ssh'] ?? null) ? 'On' : 'Off'],
                    ['SSH hostname', (string) ($zt['ssh_hostname'] ?? '—')],
                ],
                'raw' => ! empty($zt['raw']) ? explode("\n", (string) $zt['raw']) : null,
            ]];
        }

        $access = function ($a) use ($list) {
            if (! is_array($a) || empty($a['enabled'])) {
                return null;
            }
            $who = ($a['allow'] ?? []) === ['none'] ? 'service tokens only' : ($list($a['allow'] ?? []) ?? 'anyone signed in');

            return ($list($a['paths'] ?? []) ? 'on '.$list($a['paths']) : 'the whole site').' · '.$who;
        };
        $tun = is_array($ztd['tunnel'] ?? null) ? $ztd['tunnel'] : [];
        $status = (string) ($tun['status'] ?? '');
        $lock = is_array($ztd['lock'] ?? null) ? $ztd['lock'] : [];
        $enabled = ! empty($ztd['enabled']);
        $connectors = [];
        foreach (array_filter((array) ($tun['connectors'] ?? []), 'is_array') as $cn) {
            $connectors[] = ['ips' => $list($cn['origin_ips'] ?? []) ?? '?', 'conns' => (int) ($cn['conns'] ?? 0), 'here' => ! empty($cn['this_server'])];
        }

        $hostnames = [];
        if ($enabled) {
            foreach (array_filter((array) ($ztd['hostnames'] ?? []), 'is_array') as $h) {
                $hostnames[] = [
                    'name' => (string) ($h['app'] ?? ''),
                    'note' => ! empty($h['preview']) ? 'preview of '.($h['preview']['parent'] ?? '') : '',
                    'domains' => $list($h['domains'] ?? []) ?? '—',
                    'access' => $access($h['access'] ?? null) ?? 'public',
                    'more' => '',
                    'tokens' => $list($h['service_tokens'] ?? []) ?? '—',
                    'after' => ! empty($h['purge_on_deploy']) ? "purges Cloudflare's cache" : '—',
                ];
            }
            foreach (['gui' => 'Panel', 'api' => 'API'] as $k => $label) {
                if (is_array($ztd[$k] ?? null) && ! empty($ztd[$k]['on_tunnel'])) {
                    $hostnames[] = ['name' => $label, 'note' => '', 'domains' => (string) ($ztd[$k]['domain'] ?? ''), 'access' => $access($ztd[$k]['access'] ?? null) ?? 'public', 'more' => '', 'tokens' => $list($ztd[$k]['service_tokens'] ?? []) ?? '—', 'after' => ''];
                }
            }
            foreach (array_filter((array) ($ztd['tcp'] ?? []), 'is_array') as $t) {
                $hostnames[] = ['name' => (string) ($t['service'] ?? 'tcp'), 'note' => '127.0.0.1:'.($t['port'] ?? ''), 'domains' => (string) ($t['hostname'] ?? ''), 'access' => $list($t['allow'] ?? []) ?? 'anyone signed in', 'more' => '', 'tokens' => '', 'after' => ''];
            }
            if (is_array($ztd['ssh'] ?? null)) {
                $certs = ! empty($ztd['ssh']['certificates']['enabled'])
                    ? 'short-lived certificates: '.collect((array) ($ztd['ssh']['certificates']['users'] ?? []))->map(fn ($p, $u) => $u.' ← '.implode(', ', (array) $p))->implode('; ')
                    : '';
                $hostnames[] = ['name' => 'SSH', 'note' => '', 'domains' => (string) ($ztd['ssh']['hostname'] ?? ''), 'access' => $access($ztd['ssh']['access'] ?? null) ?? '—', 'more' => $certs, 'tokens' => '', 'after' => ''];
            }
        }

        $mesh = is_array($ztd['mesh'] ?? null) ? $ztd['mesh'] : null;
        $view = \CipiGui\Support\Firewall::mesh($mesh);
        $meshData = null;
        if ($view !== null) {
            $meshLock = is_array($mesh['lock'] ?? null) ? $mesh['lock'] : [];
            $peers = is_array($mesh['peers'] ?? null) ? $mesh['peers'] : [];
            $ssh = is_array($mesh['ssh'] ?? null) ? $mesh['ssh'] : [];
            $meshData = [
                'on' => (bool) $view['on'],
                'label' => (string) $view['label'],
                'badge' => (string) $view['badge'],
                'tone' => (string) $view['tone'],
                'key' => $view['key'],
                'sshText' => (string) $view['ssh'],
                'warnings' => array_values(array_filter((array) ($mesh['warnings'] ?? []), 'is_string')),
                'provider' => is_string($mesh['provider'] ?? null) ? $mesh['provider'] : 'tailscale',
                'network' => (string) ($mesh['network'] ?? ''),
                'controlUrl' => (string) ($mesh['control_url'] ?? ''),
                'ip' => (string) ($mesh['ip'] ?? ''),
                'fqdn' => (string) ($mesh['fqdn'] ?? ''),
                'state' => (string) ($mesh['state'] ?? '—'),
                'online' => (int) ($peers['online'] ?? 0),
                'total' => (int) ($peers['total'] ?? 0),
                'command' => is_string($ssh['command'] ?? null) ? $ssh['command'] : null,
                'seen' => \CipiGui\Support\Mesh::seen($mesh),
                'providerSsh' => ! empty($ssh['provider_ssh']),
                'lockSsh' => ! empty($meshLock['ssh']),
                'lockHttp' => ! empty($meshLock['http']),
                'route' => \CipiGui\Support\Mesh::route($mesh),
                'blocked' => \CipiGui\Support\Mesh::blocked($mesh),
            ];
        }
        $providers = [];
        foreach (\CipiGui\Support\Mesh::PROVIDERS as $id => $name) {
            $providers[] = ['id' => $id, 'name' => $name, 'keyName' => \CipiGui\Support\Mesh::keyName($id)];
        }

        return ['zt' => [
            'legacy' => false,
            'enabled' => $enabled,
            'state' => ! $enabled ? 'Disabled' : (empty($tun['running']) ? 'cloudflared stopped' : ($status !== '' ? 'Tunnel '.$status : 'Running')),
            'tone' => ! $enabled ? 'muted' : (empty($tun['running']) ? 'high' : ($status === '' || $status === 'healthy' ? 'success' : 'medium')),
            'tunnel' => (string) ($tun['name'] ?? $tun['id'] ?? '—'),
            'replica' => ! empty($tun['replica']) ? (string) ($tun['replica_from'] ?? 'another server') : null,
            'connectors' => $connectors,
            'token' => ! empty($ztd['token']),
            'realIp' => ! empty($ztd['real_ip']),
            'http' => ! empty($lock['http']) ? (($lock['http_mode'] ?? '') === 'dark' ? 'Closed — every site comes through the tunnel' : "Cloudflare's addresses only") : 'Open',
            'ssh' => ! empty($lock['ssh']) ? 'Closed — SSH through the tunnel only' : 'Open',
            'cfLockSsh' => ! empty($lock['ssh']),
            'cfLockHttp' => ! empty($lock['http']),
            'mesh' => $meshData,
            'providers' => $providers,
            'hostnames' => $hostnames,
            'missing' => array_values(array_filter((array) ($ztd['missing'] ?? []), 'is_string')),
        ]];
    }

    public function joinMesh(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->resetErrorBag();
        $form = [
            'provider' => $this->meshProvider,
            'key' => $this->meshKey,
            'hostname' => $this->meshHostname,
            'control_url' => $this->meshControlUrl,
            'tags' => $this->meshTags,
            'direct' => $this->meshDirect,
            'accept_dns' => $this->meshAcceptDns,
            'accept_routes' => $this->meshAcceptRoutes,
            'ssh' => $this->meshSsh,
        ];
        foreach (Mesh::joinErrors($form) as $field => $message) {
            $this->addError('mesh'.str_replace(' ', '', ucwords(str_replace('_', ' ', $field))), $message);
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $label = Mesh::label($this->meshProvider);
        try {
            $done = $this->meshChange(fn (CipiApiClient $api) => $api->ztMeshJoin(Mesh::joinPayload($form), $this->meshBrowserIp()), 'This server is on the '.$label.' network.');
        } finally {
            // Sent once: the key does not stay in the page, whatever the server answered.
            $this->meshKey = '';
        }
        if ($done) {
            $this->reset(['meshHostname', 'meshControlUrl', 'meshTags', 'meshDirect', 'meshAcceptDns', 'meshAcceptRoutes', 'meshSsh']);
        }
    }

    public function leaveMesh(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->meshChange(fn (CipiApiClient $api) => $api->ztMeshLeave($this->meshBrowserIp()), 'This server left the network: what its locks closed is open again.');
    }

    public function lockMesh(string $port): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || ! $this->meshPort($port)) {
            return;
        }

        $this->meshChange(
            fn (CipiApiClient $api) => $api->ztMeshLock($port, $this->meshBrowserIp()),
            $port === 'ssh' ? 'SSH is closed to the world: it answers on the network only.' : '80/443 are closed to the world: the sites, the panel and the API answer on the network only.',
        );
    }

    public function unlockMesh(string $port): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId) || ! $this->meshPort($port)) {
            return;
        }

        $this->meshChange(
            fn (CipiApiClient $api) => $api->ztMeshUnlock($port, $this->meshBrowserIp()),
            $port === 'ssh' ? 'SSH is open to the world again.' : '80/443 are open to the world again.',
        );
    }

    public function setMeshSsh(bool $enabled): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }

        $this->meshChange(
            fn (CipiApiClient $api) => $api->ztMeshSsh($enabled, $this->meshBrowserIp()),
            $enabled ? 'Tailscale SSH is on: the tailnet\'s policy says who signs in.' : 'Tailscale SSH is off: SSH over the network is OpenSSH, with the server\'s keys.',
        );
    }

    /**
     * The address of the person at the panel, as the panel saw it. The server
     * uses it only when the panel runs on that very server: 80/443 are not
     * closed under a page that is being looked at on the public address.
     */
    protected function meshBrowserIp(): ?string
    {
        $ip = (string) request()->ip();

        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null;
    }

    /** Zero Trust as the server has it now, for this panel and this browser. */
    protected function loadZt(): array
    {
        return $this->client()->ztStatus($this->meshBrowserIp());
    }

    protected function meshPort(string $port): bool
    {
        if (in_array($port, ['ssh', 'http'], true)) {
            return true;
        }
        $this->dispatch('notify', type: 'error', message: 'SSH, or 80/443.');

        return false;
    }

    /**
     * A change; the server answers with Zero Trust after it, and what it did.
     *
     * @param  callable(CipiApiClient): array{data: ?array, message: string}  $call
     */
    protected function meshChange(callable $call, string $success): bool
    {
        try {
            $result = $call($this->client());
            // The change went through; when the read after it did not, ask again.
            $this->zt = is_array($result['data'] ?? null) ? $result['data'] : $this->loadZt();
            $this->meshMessage = trim((string) ($result['message'] ?? '')) !== '' ? self::versionless(self::plainCliText((string) $result['message'])) : null;
            $this->error = null;
            $this->dispatch('notify', type: 'success', message: $success);

            return true;
        } catch (CipiApiException $e) {
            $this->meshMessage = null;
            $this->error = match (true) {
                in_array($e->getStatusCode(), [404, 405], true) => 'Managing the mesh from the panel needs an update of Cipi on this server (sudo cipi self-update && sudo cipi api update).',
                $e->getStatusCode() === 403 && str_contains(strtolower($e->getMessage()), 'ability') => 'The token of this connection is missing the zt-manage ability: create it again with the command on Connections, on the server.',
                default => $this->friendlyApiError($e),
            };
            $this->dispatch('notify', type: 'error', message: $this->error);
            // A refusal may come with a server that changed meanwhile: show what it has now.
            try {
                $this->zt = $this->loadZt();
            } catch (CipiApiException) {
                // The first error is the one to show.
            }

            return false;
        }
    }
}
