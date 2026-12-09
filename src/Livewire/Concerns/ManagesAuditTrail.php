<?php

namespace CipiGui\Livewire\Concerns;

use CipiGui\Services\CipiApiException;
use Livewire\Attributes\Locked;

/**
 * Server → Audit trail (API 1.57+, ability audit-view): what was changed, read
 * or refused through this panel, the API and MCP — the token, its address,
 * who was signed in to the panel (the panel sends it; the API records it as
 * claimed), the app, the job — newest first, and its hash chain.
 *
 * On the server the same records reach /var/log/cipi/audit.log, root's, and
 * `cipi compliance` matches the two.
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

    /** '' | api.request | api.read | mcp.call | auth.denied */
    public string $auditEvent = '';

    public int $auditPage = 1;

    public function loadAuditTrail(): void
    {
        $this->validate([
            'auditDays' => 'integer|min:1|max:3650',
            'auditApp' => ['nullable', 'regex:/^([a-z][a-z0-9]{2,31})?$/'],
            'auditEvent' => 'nullable|in:api.request,api.read,mcp.call,auth.denied',
        ]);
        $this->auditTrail = $this->client()->auditLog([
            'days' => $this->auditDays,
            'app' => $this->auditApp,
            'event' => $this->auditEvent,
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
            default => [(string) $event, 'badge-neutral'],
        };
    }
}
