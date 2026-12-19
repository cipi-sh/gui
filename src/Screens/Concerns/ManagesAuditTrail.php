<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;

/**
 * Server → Audit trail (API 1.57+, ability audit-view): what was changed, read
 * or refused through this panel, the API and MCP — the token, its address,
 * who was signed in to the panel and from where (the panel sends both; the
 * API records them as claimed), the app, the job — newest first, and its hash
 * chain.
 *
 * API 1.58+ with Cipi 5.30.0+: the server's own ledger next to it — every
 * change made through cipi over SSH, by cron or by a timer, with the user who
 * logged in, the SSH key and address of the session, the command. Source: both
 * (the default), the panel and the API, or the server.
 *
 * On the server the same records reach /var/log/cipi/audit.log, root's, and
 * `cipi compliance` matches them.
 */
trait ManagesAuditTrail
{
    /** {data: [records], meta: {page, per_page, total, days}} */
    #[Locked]
    public array $auditTrail = [];

    /** {records, first_seq, last_seq, chain, broken_at, reason}; null until asked. */
    #[Locked]
    public ?array $auditChain = null;

    public int $auditDays = 7;

    public string $auditApp = '';

    /** '' | api.request | api.read | mcp.call | auth.denied | cli.action */
    public string $auditEvent = '';

    /** all | api | server (API 1.58+; an older one lists its own records whatever this says) */
    public string $auditSource = 'all';

    /** Who opened this page: recorded by the API, shown only on request. */
    public bool $auditShowReads = false;

    public int $auditPage = 1;

    /**
     * The Audit trail tab as its page draws it: each record in the words of
     * its row, the chains as verdicts, the pages.
     *
     * @return array<string, mixed>
     */
    protected function tabViewAudit(): array
    {
        $meta = is_array($this->auditTrail['meta'] ?? null) ? $this->auditTrail['meta'] : [];
        $total = (int) ($meta['total'] ?? 0);
        $perPage = max(1, (int) ($meta['per_page'] ?? 50));
        $serverSide = is_array($meta['sources']['server'] ?? null) ? $meta['sources']['server'] : null;
        $tones = ['badge-accent' => 'brand', 'badge-green' => 'success', 'badge-red' => 'high', 'badge-amber' => 'medium', 'badge-blue' => 'low', 'badge-neutral' => 'muted', 'badge-gray' => 'muted'];

        $rows = [];
        foreach (array_filter((array) ($this->auditTrail['data'] ?? []), 'is_array') as $i => $r) {
            $server = ($r['source'] ?? 'api') === 'server';
            [$label, $class] = $server ? $this->auditOriginBadge($r['origin'] ?? null) : $this->auditEventBadge($r['event'] ?? null);
            $when = \CipiGui\Support\Clock::local($r['ts'] ?? null);
            $status = (int) ($r['status'] ?? 0);
            $actorIp = (string) ($r['actor_ip'] ?? '');
            $seenIp = (string) ($r['ip'] ?? '');
            $rows[] = [
                'key' => ($server ? 's' : 'a').'-'.($r['seq'] ?? $i),
                'server' => $server,
                'seq' => ($server ? 'S' : '').($r['seq'] ?? ''),
                'when' => $when ? $when->format('Y-m-d H:i:s') : (string) ($r['ts'] ?? ''),
                'ts' => (string) ($r['ts'] ?? ''),
                'who' => $server
                    ? (($r['operator'] ?? '') !== '' ? (string) $r['operator'] : ((($r['sudo_user'] ?? '') !== '') ? (string) $r['sudo_user'] : 'root'))
                    : (string) ($r['token']['name'] ?? '—'),
                'whoNote' => $server
                    ? (! empty($r['key']) ? 'key '.$r['key'] : (string) ($r['key_fp'] ?? ''))
                    : (string) ($r['actor'] ?? ''),
                'whoTitle' => $server ? (string) ($r['key_fp'] ?? '') : '',
                'from' => $server ? ($seenIp !== '' ? $seenIp : '—') : ($actorIp !== '' && $actorIp !== $seenIp ? $actorIp : $seenIp),
                'via' => ! $server && $actorIp !== '' && $actorIp !== $seenIp ? $seenIp : '',
                'event' => (string) $label,
                'tone' => $tones[(string) $class] ?? 'muted',
                'what' => $server ? (string) ($r['action'] ?? '') : (! empty($r['tool']) ? (string) $r['tool'] : trim(($r['method'] ?? '').' '.($r['path'] ?? ''))),
                'command' => $server ? (string) ($r['command'] ?? '') : '',
                'app' => ! $server ? (string) ($r['app'] ?? '') : '',
                'status' => $server ? null : $status,
            ];
        }

        $chains = null;
        if ($this->auditChain !== null) {
            $chains = [['name' => 'The panel and the API', 'command' => 'sudo cipi compliance'] + $this->auditChainView($this->auditChain)];
            if (is_array($this->auditChain['server'] ?? null)) {
                $chains[] = ['name' => 'The server', 'command' => 'sudo cipi audit verify'] + $this->auditChainView($this->auditChain['server']);
            }
        }

        return ['audit' => [
            'rows' => $rows,
            'days' => (int) ($meta['days'] ?? $this->auditDays),
            'total' => $total,
            'pages' => (int) ceil($total / $perPage),
            'truncated' => ! empty($meta['truncated']) ? (string) $meta['truncated'] : null,
            'chains' => $chains,
            'serverMissing' => $serverSide !== null && ($serverSide['available'] ?? true) === false && ! empty($serverSide['reason'])
                ? (string) $serverSide['reason']
                : ($this->auditTrail !== [] && ! is_array($meta['sources'] ?? null) && $this->auditSource !== 'api' ? '' : null),
        ]];
    }

    /**
     * @param  array<string, mixed>  $chain
     * @return array{chain: string, records: int, first: string, last: string, brokenAt: string, reason: string}
     */
    private function auditChainView(array $chain): array
    {
        return [
            'chain' => (string) ($chain['chain'] ?? ''),
            'records' => (int) ($chain['records'] ?? 0),
            'first' => (string) ($chain['first_seq'] ?? '?'),
            'last' => (string) ($chain['last_seq'] ?? '?'),
            'brokenAt' => (string) ($chain['broken_at'] ?? '?'),
            'reason' => (string) ($chain['reason'] ?? ''),
        ];
    }

    public function loadAuditTrail(): void
    {
        $this->validate([
            'auditDays' => 'integer|min:1|max:3650',
            'auditApp' => ['nullable', 'regex:/^([a-z][a-z0-9]{2,31})?$/'],
            'auditEvent' => 'nullable|in:api.request,api.read,mcp.call,auth.denied,cli.action',
            'auditSource' => 'required|in:all,api,server',
        ]);
        $this->auditTrail = $this->client()->auditLog([
            'days' => $this->auditDays,
            'app' => $this->auditApp,
            'event' => $this->auditEvent,
            'source' => $this->auditSource,
            'include_audit_reads' => $this->auditShowReads ? 1 : 0,
            'page' => $this->auditPage,
            'per_page' => 50,
        ]);
    }

    public function filterAuditTrail(): void
    {
        $this->auditPage = 1;
        $this->guard('audit', fn () => $this->loadAuditTrail());
    }

    public function auditTrailPage(int $page): void
    {
        $this->auditPage = max(1, $page);
        $this->guard('audit', fn () => $this->loadAuditTrail());
    }

    public function verifyAuditTrail(): void
    {
        try {
            $this->auditChain = $this->client()->auditLogVerify();
        } catch (CipiApiException $e) {
            $this->auditChain = ['chain' => 'error', 'reason' => $this->apiReason($e)];
        }
    }

    /** [label, badge class] of a record's event. */
    public function auditEventBadge(?string $event): array
    {
        return match ($event) {
            'api.request' => ['change', 'badge-accent'],
            'api.read' => ['secret read', 'badge-amber'],
            'mcp.call' => ['MCP', 'badge-neutral'],
            'auth.denied' => ['refused', 'badge-red'],
            'cli.action' => ['on the server', 'badge-accent'],
            default => [(string) $event, 'badge-neutral'],
        };
    }

    /** [label, badge class] of where a change made on the server came from. */
    public function auditOriginBadge(?string $origin): array
    {
        return match ($origin) {
            'ssh' => ['SSH', 'badge-amber'],
            'api' => ['panel / API', 'badge-neutral'],
            'cron' => ['cron', 'badge-neutral'],
            'systemd' => ['timer', 'badge-neutral'],
            'console' => ['console', 'badge-amber'],
            default => [$origin ? (string) $origin : 'server', 'badge-neutral'],
        };
    }
}
