import { ExternalLink, Plus, RefreshCw, X, type LucideIcon } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';

import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Secret, SecretList } from '@/components/secret';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import type { Screen } from '@/hooks/use-screen';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

type S = Screen<Record<string, any>, Record<string, any>>;

/**
 * A section of Cipi 6 on an app's page: drawn when the server knows the
 * feature, and otherwise the reason in its place — an older Cipi, a token
 * without the ability, or a read that failed. Never a page that looks empty.
 */
export function SixGate({ s, section, feature, children }: { s: S; section: string; feature: string; children: ReactNode }) {
    const state = s.state.six?.[`@${section}`];
    const why = sixError(s, `@${section}`);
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

/**
 * Why a slot could not be read — only ever a string. An empty list from the
 * server arrives as [] and not {}: `[]['keys']` would be the array's own
 * method, and a card would show an empty warning.
 */
export function sixError(s: S, slot: string): string | null {
    const errors = s.state.sixErrors;
    if (!errors || Array.isArray(errors) || !Object.prototype.hasOwnProperty.call(errors, slot)) {
        return null;
    }
    const why = errors[slot];

    return typeof why === 'string' && why !== '' ? why : null;
}

/** Why one card of a section could not be read, in its place. */
export function SlotError({ s, slot }: { s: S; slot: string }) {
    const why = sixError(s, slot);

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
                {children?.(data, once.op) ??
                    (once.op === 'wp.login' && typeof data.url === 'string' ? (
                        // A link that signs in is used, not copied: one button, and it is gone.
                        <div className="grid gap-3">
                            <p className="text-sm">{t('Signed in as :user. The link works once, within :n seconds.', { user: String(data.user ?? ''), n: Number(data.expires_in ?? 60) })}</p>
                            <div>
                                <Button asChild>
                                    <a href={data.url} target="_blank" rel="noopener noreferrer" onClick={close}>
                                        <ExternalLink /> {t('Open wp-admin')}
                                    </a>
                                </Button>
                            </div>
                        </div>
                    ) : once.op === 'docker.env' ? (
                        // A service's environment: the lines for the app's .env first, then each variable.
                        <div className="grid gap-4">
                            {Array.isArray(data.app_env) && data.app_env.length > 0 && <Terminal title={t('For the app’s .env')} lines={(data.app_env as string[]).join('\n')} />}
                            <SecretList>
                                {Object.entries((data.env ?? {}) as Record<string, string>).map(([name, value]) => (
                                    <Secret key={name} label={name} value={String(value)} masked={/PASS|SECRET|TOKEN|KEY/i.test(name)} />
                                ))}
                            </SecretList>
                        </div>
                    ) : Array.isArray(data.records) || (data.user && typeof data.user === 'object') ? (
                        // A mail domain: the records to put in its DNS, and the user made with it.
                        <div className="grid gap-4">
                            {Array.isArray(data.records) && <DnsRecords records={data.records} />}
                            {data.user && typeof data.user === 'object' && (
                                <SecretList>
                                    {Object.entries(data.user as Record<string, unknown>)
                                        .filter(([, value]) => typeof value === 'string' || typeof value === 'number')
                                        .map(([name, value]) => (
                                            <Secret key={name} label={t(name.replace(/_/g, ' '))} value={String(value)} masked={/password|secret|token/i.test(name)} />
                                        ))}
                                </SecretList>
                            )}
                        </div>
                    ) : null) ?? (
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

/** The DNS records a mail domain needs, each with what the server found: copy them to the domain's DNS. */
export function DnsRecords({ records }: { records: { id: string; status: string; title: string; record: { name: string; type: string; value: string } | null; detail?: string | null }[] }) {
    return (
        <ul className="divide-y border">
            {records.map((r) => (
                <li key={r.id} className="grid gap-1.5 px-3 py-2.5">
                    <span className="flex flex-wrap items-center gap-2 text-sm">
                        <Badge variant={r.status === 'ok' ? 'success' : r.status === 'warn' ? 'medium' : r.status === 'fail' ? 'high' : 'muted'}>{r.status === 'ok' ? t('in place') : r.status === 'warn' ? t('to look at') : r.status === 'fail' ? t('missing') : r.status}</Badge>
                        <span className="font-medium">{r.title}</span>
                        {r.detail && <span className="text-xs text-muted-foreground">{r.detail}</span>}
                    </span>
                    {r.record && (
                        <span className="grid gap-0.5 font-mono text-xs [overflow-wrap:anywhere]">
                            <span>
                                <span className="text-muted-foreground">{r.record.type}</span> {r.record.name}
                            </span>
                            <span className="text-muted-foreground">{r.record.value}</span>
                        </span>
                    )}
                </li>
            ))}
        </ul>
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

/** A card's title with the sign of what it is about before it. */
export function Title({ Icon, children }: { Icon: LucideIcon; children: ReactNode }) {
    return (
        // On the first line of the title when it takes two (a narrow card): the icon belongs to its first words.
        <span className="flex items-start gap-2">
            <Icon className="mt-[calc((1lh-1rem)/2)] size-4 shrink-0 text-muted-foreground" />
            <span className="min-w-0">{children}</span>
        </span>
    );
}

/** What was typed as a list: values apart by commas or spaces. */
export const splitList = (text: string) =>
    text
        .split(/[\s,]+/)
        .map((part) => part.trim())
        .filter(Boolean);

/** One figure, with what it counts under it: the tiles at the top of a section. */
export function Tile({ label, value, tone, children }: { label: string; value: ReactNode; tone?: 'danger' | 'warning' | 'success'; children?: ReactNode }) {
    return (
        <div className="border bg-card p-4">
            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{label}</p>
            <p className={cn('mt-1 text-2xl font-bold tracking-tight num', tone === 'danger' && 'text-danger', tone === 'warning' && 'text-warning', tone === 'success' && 'text-signal')}>{value}</p>
            {children && <p className="mt-0.5 text-xs leading-relaxed text-muted-foreground">{children}</p>}
        </div>
    );
}

/** A list of short values with a way to take each away: paths, addresses, user agents. */
export function Chips({ items, onRemove, mono = true, empty }: { items: string[]; onRemove?: (item: string) => void; mono?: boolean; empty: string }) {
    if (items.length === 0) {
        return <p className="text-sm text-muted-foreground">{empty}</p>;
    }

    return (
        <ul className="flex flex-wrap gap-1.5">
            {items.map((item) => (
                <li key={item} className="max-w-full">
                    <Badge variant="muted" className={cn('max-w-full gap-1 py-1', mono && 'font-mono')}>
                        <span className="truncate">{item}</span>
                        {onRemove && (
                            <button type="button" className="-mr-1 hover:text-danger" aria-label={t('Remove :name', { name: item })} onClick={() => onRemove(item)}>
                                <X className="size-3" />
                            </button>
                        )}
                    </Badge>
                </li>
            ))}
        </ul>
    );
}

/** A field and its Add button on one line: what is typed joins the list above, one value or several. */
export function AddLine({ id, placeholder, label, onAdd, disabled }: { id: string; placeholder: string; label: string; onAdd: (values: string[]) => void; disabled?: boolean }) {
    const [text, setText] = useState('');
    const add = () => {
        const values = splitList(text);
        if (values.length > 0) {
            onAdd(values);
            setText('');
        }
    };

    return (
        <div className="flex gap-2">
            <Input
                id={id}
                className="font-mono"
                autoComplete="off"
                spellCheck={false}
                aria-label={label}
                placeholder={placeholder}
                value={text}
                disabled={disabled}
                onChange={(e) => setText(e.target.value)}
                onKeyDown={(e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        add();
                    }
                }}
            />
            <Button type="button" variant="outline" className="shrink-0" onClick={add} disabled={disabled || text.trim() === ''}>
                <Plus /> {t('Add')}
            </Button>
        </div>
    );
}
