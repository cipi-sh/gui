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
