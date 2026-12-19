import { RefreshCw } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';

import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Secret, SecretList } from '@/components/secret';
import { Terminal } from '@/components/terminal';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import type { Screen } from '@/hooks/use-screen';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';

type S = Screen<Record<string, any>, Record<string, any>>;

/**
 * A section of Cipi 6 on an app's page: drawn when the server knows the
 * feature, and otherwise the reason in its place — an older Cipi, a token
 * without the ability, or a read that failed. Never a page that looks empty.
 */
export function SixGate({ s, section, feature, children }: { s: S; section: string; feature: string; children: ReactNode }) {
    const state = s.state.six?.[`@${section}`];
    const why = s.state.sixErrors?.[`@${section}`];
    const again = (
        <Button variant="outline" size="sm" onClick={() => void s.call('setTab', section)} disabled={s.isBusy('setTab')}>
            <RefreshCw /> {t('Check again')}
        </Button>
    );

    if (state === undefined) {
        return (
            <div aria-busy="true" className="grid gap-4">
                <Skeleton className="h-28" />
                <Skeleton className="h-64" />
            </div>
        );
    }
    if (state === 'unsupported') {
        return (
            <Notice type="warn" title={t(':feature is not available on this server', { feature: t(feature) })} actions={again}>
                <p>{tx('It came with Cipi 6: update the server — `sudo cipi self-update && sudo cipi api update` — and, if its token was made from a list of abilities, give it the new ones (Connections → Edit or rotate token).')}</p>
                {why && (
                    <p>
                        {t('The server answered:')} <span className="font-mono text-[0.85em] break-words">{tServer(why)}</span>
                    </p>
                )}
            </Notice>
        );
    }
    if (state === 'error') {
        return (
            <Notice type="danger" title={t(':feature could not be read', { feature: t(feature) })} actions={again}>
                <span className="break-words">{tServer(why ?? '')}</span>
            </Notice>
        );
    }

    return (
        <>
            {children}
            <SixOnce s={s} />
        </>
    );
}

/** Why one card of a section could not be read, in its place. */
export function SlotError({ s, slot }: { s: S; slot: string }) {
    const why = s.state.sixErrors?.[slot];

    return why ? <Notice type="warn">{tServer(why)}</Notice> : null;
}

const ONCE_TITLES: Record<string, string> = {
    'mailer.domain.add': 'The domain was added',
    'mailer.domain.rotate': 'A new DKIM key',
    'mailer.user.add': 'The user was added',
    'mailer.user.password': 'A new password',
    'storage.key.create': 'The key was created',
    'wp.login': 'A link that signs in',
    'docker.env': "The service's variables",
};

/**
 * An answer that holds a secret made at that moment — a password, a key, a
 * link that signs in: shown once, here, and gone from the screen when this
 * is closed. The panel keeps it nowhere.
 */
export function SixOnce({ s, children }: { s: S; children?: (data: any, op: string) => ReactNode }) {
    const once = s.state.sixOnce;
    if (!once) {
        return null;
    }
    const data = once.data ?? {};
    const rows = Object.entries(data).filter(([, value]) => typeof value === 'string' || typeof value === 'number');
    const close = () => void s.call('opOnceClose');

    return (
        <Modal title={t(ONCE_TITLES[once.op] ?? 'Shown once')} subtitle={t('Copy what you need now: it is not shown again, and the panel does not keep it.')} size="lg" persistent onClose={close}>
            <ModalBody className="grid gap-4">
                {children?.(data, once.op) ?? (
                    <SecretList>
                        {rows.map(([name, value]) => (
                            <Secret key={name} label={t(name.replace(/_/g, ' '))} value={String(value)} masked={/password|secret|token/i.test(name)} />
                        ))}
                    </SecretList>
                )}
            </ModalBody>
            <ModalFooter>
                <Button onClick={close}>{t('I have copied it')}</Button>
            </ModalFooter>
        </Modal>
    );
}

/** What a command said when it ran: its own words, to read and to close. */
export function SixSaid({ s }: { s: S }) {
    const said = s.state.sixSaid;

    return said ? (
        <div className="grid gap-2">
            <Terminal lines={String(said.text)} title="cipi" maxHeight="14rem" />
            <div>
                <Button variant="outline" size="sm" onClick={() => void s.call('opSaidClose')}>
                    {t('Close')}
                </Button>
            </div>
        </div>
    ) : null;
}

/**
 * A copy of what the server said, to edit before it is sent back: `dirty`
 * while it differs, and taken again from the server whenever the server's
 * answer changes (a job ended, the tab was read again).
 */
export function useDraft<T>(source: T): { draft: T; set: (next: T | ((now: T) => T)) => void; dirty: boolean; reset: () => void } {
    const key = useMemo(() => JSON.stringify(source), [source]);
    const [draft, setDraft] = useState<T>(source);
    const seen = useRef(key);
    useEffect(() => {
        if (seen.current !== key) {
            seen.current = key;
            setDraft(source);
        }
    }, [key, source]);

    return { draft, set: setDraft, dirty: JSON.stringify(draft) !== key, reset: () => setDraft(source) };
}

/** Changes not sent yet: how many things differ, and the two ways out — on one line that stays in sight. */
export function SaveBar({ count, onDiscard, onSave, busy, label, children }: { count?: number; onDiscard: () => void; onSave: () => void; busy?: boolean; label?: string; children?: ReactNode }) {
    return (
        <div role="status" className="sticky bottom-4 z-20 flex flex-wrap items-center justify-between gap-3 border border-warning/40 bg-card px-4 py-3 shadow-lg">
            <span className="text-sm">
                <span className="font-medium text-warning">{count === undefined ? t('Changes not applied yet') : tn(count, ':count change not applied yet', ':count changes not applied yet')}</span>
                {children && <span className="text-muted-foreground"> — {children}</span>}
            </span>
            <span className="flex gap-2">
                <Button variant="outline" onClick={onDiscard} disabled={busy}>
                    {t('Discard')}
                </Button>
                <Button onClick={onSave} disabled={busy}>
                    {label ?? t('Apply')}
                </Button>
            </span>
        </div>
    );
}
