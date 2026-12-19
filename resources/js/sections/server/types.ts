import type { useConfirm } from '@/components/confirm';
import type { Screen } from '@/hooks/use-screen';

/** The server's screen as its sections read it: a large state — what the server answered, tab by tab — read by name. */
export type ServerScreen = Screen<Record<string, any>, Record<string, any>>;
export type Ask = ReturnType<typeof useConfirm>['ask'];
export type SectionProps = { s: ServerScreen; ask: Ask };

/** The address of an app of this server's page. */
export function appUrl(s: ServerScreen, app: string): string {
    return String(s.data.urls?.app ?? '').replace('__APP__', encodeURIComponent(app));
}

/** A state the server reports — of a service, a pool, a check — as one of the panel's tones. */
export function stateTone(state: string | null | undefined): 'success' | 'medium' | 'destructive' | 'muted' {
    switch ((state ?? '').toLowerCase()) {
        case 'ok':
        case 'running':
        case 'active':
            return 'success';
        case 'warn':
        case 'warning':
            return 'medium';
        case 'crit':
        case 'critical':
        case 'fail':
        case 'failed':
        case 'stopped':
        case 'inactive':
            return 'destructive';
        default:
            return 'muted';
    }
}
