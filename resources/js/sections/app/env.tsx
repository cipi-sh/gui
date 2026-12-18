import { Code, Eye, EyeOff, GripVertical, Plus, RefreshCw, Search, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Hint } from '@/components/details';
import { Field } from '@/components/field';
import { Section } from '@/components/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { t, tn } from '@/lib/i18n';
import { cn } from '@/lib/utils';

import type { AppScreen, SectionProps } from './types';

const APPLIES: Record<string, string> = {
    wordpress: 'read by wp-config.php at every request: a change applies at once.',
    symfony: 'changes apply on the next deploy or cache:clear.',
    node: 'read when the app is built and when its process starts: deploy, or restart it, to apply a change.',
    'laravel-rust': 'read when the app starts: deploy, or restart it, to apply a change.',
    'laravel-go': 'read when the app starts: deploy, or restart it, to apply a change.',
};

/** The .env as text: the file itself, as the server has it, or the list as KEY=value lines. */
function EnvText({ s }: { s: AppScreen }) {
    const st = s.state;
    const area = useRef<HTMLTextAreaElement>(null);
    const file = st.envTextMode === 'edit' && st.envTextRaw;
    const edit = st.envTextMode === 'edit';
    const text = String(st.envText ?? '');
    useEffect(() => area.current?.focus(), []);

    return (
        <form
            className="mb-4 grid gap-3 border border-border bg-muted/30 p-4"
            onSubmit={(e) => {
                e.preventDefault();
                void s.call(file ? 'saveEnvText' : 'applyEnvText');
            }}
        >
            <Field
                label={file ? t('The .env file') : edit ? t('The list as text') : t('Paste variables')}
                htmlFor="env-text"
                error={s.error('envText')}
                hint={
                    file
                        ? t('The file as it is on the server — comments, blank lines and spaces included. Save writes exactly what is here: nothing is quoted, trimmed or moved, so a value with spaces goes in double quotes.')
                        : edit
                          ? t('One KEY=value per line, every value in clear. What you apply replaces the list: a line you take out removes that key, a new line adds one, the order of the lines becomes the order of the file. Comments are not shown here and stay in the file with their keys.')
                          : t('One KEY=value per line — quotes, export, comments and blank lines are understood. Keys already in the list take the new value, new ones are added at the end, nothing is removed.')
                }
            >
                <Textarea
                    id="env-text"
                    ref={area}
                    wrap={file ? 'off' : undefined}
                    rows={file ? Math.min(30, Math.max(8, text.split('\n').length + 1)) : edit ? Math.min(24, Math.max(8, (st.envRows ?? []).length + 2)) : 8}
                    className="font-mono text-xs"
                    value={text}
                    onChange={(e) => s.set('envText', e.target.value)}
                    spellCheck={false}
                    autoComplete="off"
                    autoCapitalize="none"
                    placeholder={file ? undefined : 'APP_NAME="My app"\nMAIL_MAILER=smtp\nMAIL_HOST=smtp.example.com'}
                />
            </Field>
            <div className="flex gap-2">
                <Button type="submit" disabled={s.isBusy(file ? 'saveEnvText' : 'applyEnvText')}>
                    {file ? t('Save .env') : edit ? t('Apply to the list') : t('Add to the list')}
                </Button>
                <Button type="button" variant="outline" onClick={() => void s.call('closeEnvText')}>
                    {t('Cancel')}
                </Button>
            </div>
        </form>
    );
}

/**
 * One variable: its key, its value — hidden when it is a secret — and the
 * handle that moves it. Drag a row by its handle (or focus the handle and use
 * the arrow keys) to reorder the file; comments above a key move with it.
 */
function Row({
    s,
    index,
    row,
    secret,
    state,
    canDrag,
    drag,
    previous,
    next,
}: {
    s: AppScreen;
    index: number;
    row: { key: string; value: string };
    secret: boolean;
    state: 'new' | 'changed' | null;
    canDrag: boolean;
    drag: { from: number | null; over: number | null; start: (i: number) => void; enter: (i: number) => void; drop: (key: string) => void; end: () => void };
    previous: string | null;
    next: string | null;
}) {
    const [reveal, setReveal] = useState(!secret);
    const [armed, setArmed] = useState(false);
    const move = (target: string | null) => {
        if (target !== null) {
            void s.call('moveEnvKey', row.key, target).then(() => requestAnimationFrame(() => document.querySelector<HTMLElement>(`[data-env-grip="${CSS.escape(row.key)}"]`)?.focus()));
        }
    };

    return (
        <div
            draggable={armed}
            onDragStart={(e) => {
                drag.start(index);
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', row.key);
            }}
            onDragOver={(e) => {
                if (drag.from !== null) {
                    e.preventDefault();
                    drag.enter(index);
                    e.dataTransfer.dropEffect = 'move';
                }
            }}
            onDrop={(e) => {
                e.preventDefault();
                drag.drop(row.key);
            }}
            onDragEnd={() => {
                drag.end();
                setArmed(false);
            }}
            className={cn(
                '-ml-2.5 grid grid-cols-[1.25rem_minmax(0,1fr)_2.25rem] items-center gap-x-2 gap-y-1 border-l-2 border-transparent py-1.5 pl-2 sm:grid-cols-[1.25rem_minmax(0,2fr)_minmax(0,3fr)_2.25rem] sm:py-1',
                state === 'new' && 'border-l-signal',
                state === 'changed' && 'border-l-warning',
                drag.from === index && 'opacity-40',
                drag.over === index && drag.from !== null && drag.from !== index && (drag.from < index ? 'shadow-[0_2px_0_0_var(--color-signal)]' : 'shadow-[0_-2px_0_0_var(--color-signal)]'),
            )}
        >
            {/* A span, not a <button>: Firefox starts no drag from inside a button. */}
            <span
                role="button"
                data-env-grip={row.key}
                aria-label={t('Move :key — drag, or use the arrow keys', { key: row.key })}
                title={t('Drag to reorder · ↑/↓ with the keyboard')}
                tabIndex={canDrag ? 0 : -1}
                aria-disabled={!canDrag}
                className={cn('row-span-2 flex cursor-grab items-center justify-center self-stretch text-muted-foreground hover:text-foreground sm:row-span-1', !canDrag && 'cursor-not-allowed opacity-30')}
                onPointerDown={() => canDrag && setArmed(true)}
                onPointerUp={() => setArmed(false)}
                onKeyDown={(e) => {
                    if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        move(previous);
                    } else if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        move(next);
                    }
                }}
            >
                <GripVertical className="size-4" />
            </span>
            <Input value={row.key} readOnly tabIndex={-1} aria-label={t('Key')} className="col-start-2 bg-muted/40 font-mono text-xs" />
            <div className="relative col-start-2 sm:col-start-3">
                <Input
                    type={reveal ? 'text' : 'password'}
                    value={row.value ?? ''}
                    onChange={(e) => s.set(`envRows.${index}.value`, e.target.value, true)}
                    autoComplete="off"
                    aria-label={t('Value of :key', { key: row.key })}
                    className={cn('font-mono text-xs', secret && 'pr-9')}
                />
                {secret && (
                    <button type="button" className="absolute top-1/2 right-2 -translate-y-1/2 text-muted-foreground hover:text-foreground" onClick={() => setReveal(!reveal)} aria-label={reveal ? t('Hide value') : t('Show value')}>
                        {reveal ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                    </button>
                )}
            </div>
            <Button variant="ghost" size="icon" className="col-start-3 row-span-2 row-start-1 text-muted-foreground hover:text-danger sm:col-start-4 sm:row-span-1" aria-label={t('Remove :key', { key: row.key })} onClick={() => void s.call('removeEnvKey', row.key)}>
                <Trash2 />
            </Button>
        </div>
    );
}

export function Environment({ s }: SectionProps) {
    const st = s.state;
    const d = s.data;
    const view = d.tab;
    const [filter, setFilter] = useState('');
    const [from, setFrom] = useState<number | null>(null);
    const [over, setOver] = useState<number | null>(null);
    const rows: { key: string; value: string }[] = st.envRows ?? [];
    const original: Record<string, string> = st.envOriginal ?? {};
    const sensitive = new Set<string>(view.sensitive ?? []);
    const textFile = st.envTextMode === 'edit' && st.envTextRaw;
    const drag = {
        from,
        over,
        start: (i: number) => setFrom(i),
        enter: (i: number) => setOver(i),
        end: () => {
            setFrom(null);
            setOver(null);
        },
        drop: (target: string) => {
            const key = from !== null ? rows[from]?.key : null;
            setFrom(null);
            setOver(null);
            if (key && key !== target) {
                void s.call('moveEnvKey', key, target);
            }
        },
    };

    return (
        <Section
            title={t('Environment')}
            description={
                <>
                    <code className="font-mono">shared/.env</code> — {t(APPLIES[d.appType] ?? 'changes apply on the next deploy or config:cache.')}
                </>
            }
            actions={
                st.envLoaded && (
                    <>
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input type="search" className="h-8 w-44 pl-8" value={filter} onChange={(e) => setFilter(e.target.value)} placeholder={t('Filter keys…')} aria-label={t('Filter variables')} />
                        </div>
                        <Button variant="outline" size="sm" title={t('Paste a block of KEY=value lines: they are split into the list')} onClick={() => void s.call('openEnvText', 'paste')}>
                            <Plus /> {t('Paste variables')}
                        </Button>
                        <Button variant="outline" size="sm" title={t('The whole .env as text, as it is: comments, blank lines and spaces')} onClick={() => void s.call('openEnvText', 'edit')}>
                            <Code /> {t('Edit as text')}
                        </Button>
                        <Button variant="outline" size="icon" className="size-8" aria-label={t('Reload')} disabled={s.isBusy('loadEnv')} onClick={() => void s.call('loadEnv')}>
                            <RefreshCw />
                        </Button>
                    </>
                )
            }
        >
            {st.envUnsupported ? (
                <Hint className="text-sm">{t('.env editing needs an up-to-date Cipi on the server (sudo cipi self-update && sudo cipi api update) and the apps-env ability.')}</Hint>
            ) : !st.envLoaded ? (
                <Skeleton className="h-48 w-full" />
            ) : (
                <>
                    {st.envTextMode && <EnvText key={String(st.envTextMode) + String(Boolean(st.envTextRaw))} s={s} />}
                    {st.envTextMode !== 'edit' && (
                        <>
                            <div>
                                {rows.length === 0 && <p className="py-2 text-sm text-muted-foreground">{t('The file is empty.')}</p>}
                                {rows.map((row, index) =>
                                    filter !== '' && !row.key.toLowerCase().includes(filter.toLowerCase()) ? null : (
                                        <Row
                                            // Keyed by its position too: a row that changes place is drawn again.
                                            key={`${index}-${row.key}`}
                                            s={s}
                                            index={index}
                                            row={row}
                                            secret={sensitive.has(row.key)}
                                            state={!(row.key in original) ? 'new' : original[row.key] !== row.value ? 'changed' : null}
                                            canDrag={filter === ''}
                                            drag={drag}
                                            previous={index > 0 ? rows[index - 1].key : null}
                                            next={index < rows.length - 1 ? rows[index + 1].key : null}
                                        />
                                    ),
                                )}
                            </div>
                            <form
                                className="mt-3 grid grid-cols-[1.25rem_minmax(0,1fr)] items-center gap-2 border-t border-border pt-3 sm:grid-cols-[1.25rem_minmax(0,2fr)_minmax(0,3fr)_auto]"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    void s.call('addEnvRow');
                                }}
                            >
                                <span aria-hidden="true" className="row-span-3 sm:row-span-1" />
                                <Input className="font-mono text-xs" value={st.envNewKey ?? ''} onChange={(e) => s.set('envNewKey', e.target.value)} placeholder="NEW_KEY" autoComplete="off" aria-label={t('New key')} />
                                <Input className="font-mono text-xs" value={st.envNewValue ?? ''} onChange={(e) => s.set('envNewValue', e.target.value)} placeholder="value" autoComplete="off" aria-label={t('New value')} />
                                <Button type="submit" variant="outline">
                                    <Plus /> {t('Add')}
                                </Button>
                            </form>
                            {s.error('envNewKey') && <p className="mt-1 pl-9 text-xs text-destructive">{s.error('envNewKey')}</p>}
                        </>
                    )}

                    {!textFile && (
                        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                            <p className={cn('text-sm', view.changes ? 'font-medium text-warning' : 'text-muted-foreground')}>
                                {view.changes
                                    ? `${tn(view.changes, ':count unsaved change', ':count unsaved changes')}${view.order_changed ? ` · ${t('new order')}` : ''}`
                                    : `${tn(rows.length, ':count variable', ':count variables')} · ${t('drag ⠿ to reorder · sensitive values are hidden')}`}
                            </p>
                            <div className="flex gap-2">
                                {view.changes > 0 && (
                                    <Button variant="ghost" onClick={() => void s.call('resetEnv')}>
                                        {t('Discard')}
                                    </Button>
                                )}
                                <Button disabled={s.isBusy('saveEnv')} onClick={() => void s.call('saveEnv')}>
                                    {t('Save .env')}
                                </Button>
                            </div>
                        </div>
                    )}
                </>
            )}
        </Section>
    );
}
