import { ArrowDown, ArrowRight, ArrowUp, CornerDownRight, Eye, FileCode2, Gauge, Languages, ListTree, MoreHorizontal, Pencil, Plus, Signpost, Trash2, Undo2, Wand2 } from 'lucide-react';
import { useState } from 'react';

import { Check, NativeSelect } from '@/components/details';
import { Field, FieldActions, Fields, FormActions, Optional } from '@/components/field';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Cards, Empty, Section, TableActions } from '@/components/page';
import { AddLine, Chips, SaveBar, SixGate, SixSaid, SlotError, Tile, Title, splitList, useDraft } from '@/components/six';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { ago, bytes } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import { RuleEditor, type Rule } from './optimizer-rule';
import type { SectionProps } from './types';

type Redirect = { from: string; to: string; status?: number };
type Source = { enabled?: boolean; rules?: Rule[]; redirects?: Redirect[]; translations?: Record<string, any>; performance?: Record<string, any> };
type Draft = { draft: Source; set: (next: Source | ((now: Source) => Source)) => void };

/** The rule at a path of indices, and the list it is in. */
const listAt = (rules: Rule[], path: number[]): Rule[] => path.reduce((list, index) => list[index]?.rules ?? [], rules);
/** A copy of the rules with the list at a path replaced. */
const withList = (rules: Rule[], path: number[], make: (list: Rule[]) => Rule[]): Rule[] => {
    if (path.length === 0) {
        return make(rules);
    }
    const [head, ...rest] = path;

    return rules.map((rule, i) => {
        if (i !== head) {
            return rule;
        }
        const inside = withList(rule.rules ?? [], rest, make);
        const { rules: _old, ...own } = rule;
        void _old;

        return inside.length > 0 ? { ...own, rules: inside } : own;
    });
};
const ids = (rules: Rule[]): string[] => rules.flatMap((rule) => [...(rule.id ? [rule.id] : []), ...ids(rule.rules ?? [])]);
const count = (rules: Rule[]): number => rules.reduce((n, rule) => n + 1 + count(rule.rules ?? []), 0);

/** What a rule does, in a few words each: read in the list without opening it. */
function does(rule: Rule): string[] {
    const out: string[] = [];
    const set = Object.keys(rule.set ?? {});
    if (set.length > 0) {
        out.push(set.length <= 2 ? set.join(', ') : tn(set.length, ':count tag', ':count tags'));
    }
    if (rule.canonical) {
        out.push(t('canonical'));
    }
    if (Object.keys(rule.headers ?? {}).length > 0) {
        out.push(tn(Object.keys(rule.headers).length, ':count header', ':count headers'));
    }
    if (rule.head) {
        out.push(t('HTML in the head'));
    }
    const replaces = rule.replace === undefined ? 0 : Array.isArray(rule.replace) ? rule.replace.length : 1;
    if (replaces > 0) {
        out.push(tn(replaces, ':count replacement', ':count replacements'));
    }
    if (rule.select) {
        out.push(`${rule.select} → ${['attr', 'text', 'html', 'before', 'after', 'prepend', 'append', 'add_class', 'remove_class', 'remove'].filter((key) => key in rule).join(', ')}`);
    }

    return out;
}

/** The rules as a tree: a rule, what it matches and does, and under it the rules that inherit what it matches. */
function RuleTree({ rules, path, depth, can, onEdit, onAdd, change }: { rules: Rule[]; path: number[]; depth: number; can: boolean; onEdit: (path: number[]) => void; onAdd: (path: number[]) => void; change: (path: number[], make: (list: Rule[]) => Rule[]) => void }) {
    return (
        <ul className={cn('grid', depth > 0 && 'ml-3 border-l pl-3 @xl:ml-5 @xl:pl-4')}>
            {rules.map((rule, i) => {
                const here = [...path, i];
                const off = rule.enabled === false;
                const matches = rule.match === undefined ? ['/*'] : Array.isArray(rule.match) ? rule.match : [rule.match];
                const nots = rule.not === undefined ? [] : Array.isArray(rule.not) ? rule.not : [rule.not];
                const what = does(rule);
                const move = (delta: number) =>
                    change(path, (list) => {
                        const next = [...list];
                        const [moved] = next.splice(i, 1);
                        next.splice(i + delta, 0, moved);

                        return next;
                    });
                const name = rule.id ?? t('rule :n', { n: i + 1 });
                // The same five things as buttons where there is room, and as a menu where there is not.
                const acts = [
                    { key: 'edit', Icon: Pencil, label: t('Edit :id', { id: name }), short: t('Edit'), run: () => onEdit(here) },
                    { key: 'inside', Icon: Plus, label: t('Add a rule inside :id', { id: name }), short: t('Add a rule inside it'), disabled: depth >= 5, run: () => onAdd(here) },
                    { key: 'up', Icon: ArrowUp, label: t('Move :id up', { id: name }), short: t('Move up'), disabled: i === 0, run: () => move(-1) },
                    { key: 'down', Icon: ArrowDown, label: t('Move :id down', { id: name }), short: t('Move down'), disabled: i === rules.length - 1, run: () => move(1) },
                    { key: 'remove', Icon: Trash2, label: t('Remove :id', { id: name }), short: t('Remove'), danger: true, run: () => change(path, (list) => list.filter((_, j) => j !== i)) },
                ];

                return (
                    <li key={`${rule.id ?? 'rule'}-${i}`} className="border-b py-3 last:border-b-0">
                        <div className="flex items-start gap-3">
                            <Checkbox
                                className="mt-1"
                                disabled={!can}
                                checked={!off}
                                aria-label={t('Rule :id is on', { id: name })}
                                onCheckedChange={(on) =>
                                    change(path, (list) =>
                                        list.map((r, j) => {
                                            if (j !== i) {
                                                return r;
                                            }
                                            const { enabled: _was, ...own } = r;
                                            void _was;

                                            return on === true ? own : { ...own, enabled: false };
                                        }),
                                    )
                                }
                            />
                            <div className={cn('grid min-w-0 flex-1 gap-1', off && 'opacity-55')}>
                                <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm leading-6">
                                    {depth > 0 && <CornerDownRight className="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />}
                                    <span className="font-mono font-medium [overflow-wrap:anywhere]">{name}</span>
                                    {matches.map((glob) => (
                                        <Badge key={glob} variant="muted" className="font-mono">
                                            {glob}
                                        </Badge>
                                    ))}
                                    {nots.map((glob) => (
                                        <Badge key={glob} variant="muted" className="font-mono line-through" title={t('But not :path', { path: glob })}>
                                            {glob}
                                        </Badge>
                                    ))}
                                    {off && <Badge variant="medium">{t('off')}</Badge>}
                                </p>
                                {rule.note && <p className="text-xs text-muted-foreground">{rule.note}</p>}
                                <p className="text-xs leading-relaxed text-muted-foreground [overflow-wrap:anywhere]">{what.length > 0 ? what.join(' · ') : (rule.rules ?? []).length > 0 ? t('Only says which pages the rules inside it are about') : t('Does nothing yet')}</p>
                            </div>
                            {can && (
                                <>
                                    <div className="-mt-1 -mr-2 hidden shrink-0 items-center @xl:flex">
                                        {acts.map((act) => (
                                            <Button key={act.key} variant="ghost" size="icon-sm" className={act.danger ? 'text-danger' : undefined} aria-label={act.label} title={act.label} disabled={act.disabled} onClick={act.run}>
                                                <act.Icon />
                                            </Button>
                                        ))}
                                    </div>
                                    <div className="-mt-1 -mr-2 shrink-0 @xl:hidden">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button variant="ghost" size="icon-sm" aria-label={t('Actions for :name', { name })}>
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                {acts.map((act) => (
                                                    <span key={act.key} className="contents">
                                                        {act.danger && <DropdownMenuSeparator />}
                                                        <DropdownMenuItem variant={act.danger ? 'destructive' : 'default'} disabled={act.disabled} onSelect={act.run}>
                                                            <act.Icon /> {act.short}
                                                        </DropdownMenuItem>
                                                    </span>
                                                ))}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </div>
                                </>
                            )}
                        </div>
                        {(rule.rules ?? []).length > 0 && (
                            <div className="mt-2">
                                <RuleTree rules={rule.rules ?? []} path={here} depth={depth + 1} can={can} onEdit={onEdit} onAdd={onAdd} change={change} />
                            </div>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

function Rules({ draft, set, can }: Draft & { can: boolean }) {
    const rules = draft.rules ?? [];
    // The rule being edited: where it is, or the list a new one goes into.
    const [editing, setEditing] = useState<{ path: number[]; adding: boolean } | null>(null);
    const [whole, setWhole] = useState<string | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const change = (path: number[], make: (list: Rule[]) => Rule[]) => set((now) => ({ ...now, rules: withList(now.rules ?? [], path, make) }));
    const current = editing && !editing.adding ? listAt(rules, editing.path.slice(0, -1))[editing.path[editing.path.length - 1]] : null;

    return (
        <Section
            title={<Title Icon={ListTree}>{t('Page rules')}</Title>}
            description={t('What nginx changes in the pages the app makes, before a visitor gets them: the head, the headers, a text, an element. A rule says which pages; the rules inside it are about some of those, and so on.')}
            actions={
                <>
                    <Button variant="outline" onClick={() => setWhole(JSON.stringify(draft, null, 2))}>
                        <FileCode2 /> JSON
                    </Button>
                    {can && (
                        <Button onClick={() => setEditing({ path: [], adding: true })}>
                            <Plus /> {t('New rule')}
                        </Button>
                    )}
                </>
            }
        >
            {rules.length === 0 ? (
                <p className="text-sm text-muted-foreground">{t('No rule yet: the pages are the app’s own.')}</p>
            ) : (
                <div className="-my-3">
                    <RuleTree rules={rules} path={[]} depth={0} can={can} change={change} onEdit={(path) => setEditing({ path, adding: false })} onAdd={(path) => setEditing({ path, adding: true })} />
                </div>
            )}
            {editing && (
                <RuleEditor
                    rule={current ?? {}}
                    taken={ids(rules).filter((id) => id !== current?.id)}
                    onClose={() => setEditing(null)}
                    onSave={(rule) => {
                        if (editing.adding) {
                            change(editing.path, (list) => [...list, rule]);
                        } else {
                            const index = editing.path[editing.path.length - 1];
                            change(editing.path.slice(0, -1), (list) => list.map((r, j) => (j === index ? rule : r)));
                        }
                        setEditing(null);
                    }}
                />
            )}
            {whole !== null && (
                <Modal title="optimizer.json" subtitle={t('Everything on this page as the one file it is, in the app’s home: rules, redirects, translations, performance.')} size="xl" persistent onClose={() => setWhole(null)}>
                    <ModalBody className="grid gap-3">
                        {problem && <Notice type="danger">{problem}</Notice>}
                        <Textarea rows={22} className="font-mono text-xs leading-relaxed" spellCheck={false} readOnly={!can} aria-label="optimizer.json" value={whole} onChange={(e) => setWhole(e.target.value)} />
                    </ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => setWhole(null)}>
                            {can ? t('Cancel') : t('Close')}
                        </Button>
                        {can && (
                            <Button
                                onClick={() => {
                                    try {
                                        const parsed = JSON.parse(whole);
                                        if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
                                            throw new Error(t('The file is an object: { "rules": [ … ] }'));
                                        }
                                        set(parsed);
                                        setProblem(null);
                                        setWhole(null);
                                    } catch (e) {
                                        setProblem(e instanceof Error ? e.message : String(e));
                                    }
                                }}
                            >
                                {t('Use this')}
                            </Button>
                        )}
                    </ModalFooter>
                </Modal>
            )}
        </Section>
    );
}

function Redirects({ draft, set, can }: Draft & { can: boolean }) {
    const redirects = draft.redirects ?? [];
    const [from, setFrom] = useState('');
    const [to, setTo] = useState('');
    const [status, setStatus] = useState('301');
    const add = () => {
        if (!from.startsWith('/') || to === '') {
            return;
        }
        set((now) => ({ ...now, redirects: [...(now.redirects ?? []).filter((r) => r.from !== from), { from, to, ...(status !== '301' ? { status: Number(status) } : {}) }] }));
        setFrom('');
        setTo('');
    };

    return (
        <Section flush title={<Title Icon={Signpost}>{t('Redirects')}</Title>} description={tx('Answered by nginx before the app is asked. A folder with `/*` at its end takes everything under it, and a `*` in the target stands for the rest.')} actions={<Badge variant="muted">{redirects.length}</Badge>}>
            {redirects.length > 0 && (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('From')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">{t('To')}</TableHead>
                            <TableHead className="hidden @2xl:table-cell">{t('Status')}</TableHead>
                            {can && <TableHead className="text-right">{t('Actions')}</TableHead>}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {redirects.map((redirect) => (
                            <TableRow key={redirect.from}>
                                <TableCell className="font-mono text-[0.8125rem] whitespace-normal [overflow-wrap:anywhere]">
                                    <span className="font-medium">{redirect.from}</span>
                                    <span className="mt-0.5 flex items-start gap-1 text-xs text-muted-foreground @xl:hidden">
                                        <ArrowRight className="mt-0.5 size-3 shrink-0" /> {redirect.to}
                                    </span>
                                </TableCell>
                                <TableCell className="hidden font-mono text-[0.8125rem] whitespace-normal [overflow-wrap:anywhere] @xl:table-cell">{redirect.to}</TableCell>
                                <TableCell className="hidden text-sm num @2xl:table-cell">{redirect.status ?? 301}</TableCell>
                                {can && (
                                    <TableCell>
                                        <TableActions>
                                            <Button variant="ghost" size="sm" className="text-danger" onClick={() => set((now) => ({ ...now, redirects: (now.redirects ?? []).filter((r) => r.from !== redirect.from) }))}>
                                                {t('Remove')}
                                            </Button>
                                        </TableActions>
                                    </TableCell>
                                )}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
            {redirects.length === 0 && <p className="px-5 pt-4 text-sm text-muted-foreground">{t('No redirect.')}</p>}
            {can && (
                <div className={cn('p-5', redirects.length > 0 && 'border-t')}>
                    <Fields cols="@xl:grid-cols-2 @3xl:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_12rem_auto]">
                        <Field label={t('From')} htmlFor="redirect-from">
                            <Input id="redirect-from" className="font-mono" placeholder="/old-blog/*" autoComplete="off" spellCheck={false} value={from} onChange={(e) => setFrom(e.target.value)} />
                        </Field>
                        <Field label={t('To')} htmlFor="redirect-to">
                            <Input id="redirect-to" className="font-mono" placeholder="https://blog.example.com/*" autoComplete="off" spellCheck={false} value={to} onChange={(e) => setTo(e.target.value)} />
                        </Field>
                        <Field label={t('Status')} htmlFor="redirect-status">
                            <NativeSelect id="redirect-status" value={status} onChange={(e) => setStatus(e.target.value)}>
                                <option value="301">{t('301 — for good')}</option>
                                <option value="302">{t('302 — for now')}</option>
                                <option value="307">{t('307 — for now, same method')}</option>
                                <option value="308">{t('308 — for good, same method')}</option>
                            </NativeSelect>
                        </Field>
                        <FieldActions>
                            <Button type="button" variant="outline" onClick={add} disabled={!from.startsWith('/') || to === ''}>
                                <Plus /> {t('Add')}
                            </Button>
                        </FieldActions>
                    </Fields>
                </div>
            )}
        </Section>
    );
}

function Performance({ s, draft, set, can }: SectionProps & Draft & { can: boolean }) {
    const perf = draft.performance ?? {};
    const change = (patch: Record<string, any>) =>
        set((now) => {
            const next = Object.fromEntries(Object.entries({ ...(now.performance ?? {}), ...patch }).filter(([, value]) => value !== false && value !== undefined && value !== '' && !(Array.isArray(value) && value.length === 0)));
            const { performance: _was, ...rest } = now;
            void _was;

            return Object.keys(next).length > 0 ? { ...rest, performance: next } : rest;
        });
    const images: string[] = perf.images ?? [];
    const toggle = (format: string, on: boolean) => change({ images: on ? [...new Set([...images, format])] : images.filter((f) => f !== format) });
    const Row = ({ name, title, children, extra }: { name: string; title: string; children: React.ReactNode; extra?: React.ReactNode }) => (
        <div className="grid gap-2">
            <Check disabled={!can} checked={Boolean(perf[name])} onCheckedChange={(on) => change({ [name]: on === true })}>
                <span className="block font-medium">{title}</span>
                <span className="block text-xs leading-relaxed text-muted-foreground">{children}</span>
            </Check>
            {perf[name] && extra && <div className="ml-6">{extra}</div>}
        </div>
    );

    return (
        <Section title={<Title Icon={Gauge}>{t('Performance')}</Title>} description={t('What a browser is told so the page shows sooner — written into the page, without touching the app.')}>
            <div className="grid gap-4">
                <Row
                    name="lazy_images"
                    title={t('Load images when they come into view')}
                    extra={
                        <Field label={t('The first images of a page, loaded at once')} htmlFor="perf-eager" className="max-w-xs">
                            <Input id="perf-eager" type="number" min={0} max={20} disabled={!can} value={perf.eager_images ?? 1} onChange={(e) => change({ eager_images: Number(e.target.value) })} />
                        </Field>
                    }
                >
                    {tx('`loading="lazy"` on the images after the first ones.')}
                </Row>
                <Row
                    name="defer_scripts"
                    title={t('Run scripts after the page is read')}
                    extra={
                        <div className="grid gap-2">
                            <p className="text-xs text-muted-foreground">{t('Scripts left as they are, by a part of their address:')}</p>
                            <Chips items={perf.defer_keep ?? []} empty={t('None: every script is deferred.')} onRemove={can ? (item) => change({ defer_keep: (perf.defer_keep ?? []).filter((k: string) => k !== item) }) : undefined} />
                            {can && <AddLine id="perf-keep" label={t('A part of a script’s address')} placeholder="gtm.js" onAdd={(values) => change({ defer_keep: [...new Set([...(perf.defer_keep ?? []), ...values])] })} />}
                        </div>
                    }
                >
                    {tx('`defer` on the scripts of the page: they no longer hold up what is read.')}
                </Row>
                <Row name="preconnect" title={t('Connect early to the other hosts the page uses')}>
                    {tx('A `preconnect` for the fonts, the CDN, the analytics a page asks for.')}
                </Row>
                <div className="grid gap-2">
                    <p className="text-sm font-medium">
                        {t('Smaller images for the browsers that take them')} <span className="font-normal text-muted-foreground">— {t('the .jpg and .png stay; nginx serves the copy beside them')}</span>
                    </p>
                    <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
                        {['webp', 'avif'].map((format) => (
                            <Check key={format} className="items-center" disabled={!can} checked={images.includes(format)} onCheckedChange={(on) => toggle(format, on === true)}>
                                <span className="font-mono">.{format}</span>
                            </Check>
                        ))}
                        {can && images.length > 0 && (
                            <Button variant="outline" size="sm" disabled={Boolean(s.state.jobRunning)} onClick={() => void s.call('op', 'optimizer.images', { formats: images.join(',') })}>
                                <Wand2 /> {t('Make the copies now')}
                            </Button>
                        )}
                    </div>
                </div>
                <Field
                    label={
                        <>
                            {t('Critical CSS')} <Optional />
                        </>
                    }
                    htmlFor="perf-critical"
                    hint={t('A file of the app, from its current release: what the first screen needs, written into the page so it shows before the stylesheets arrive.')}
                >
                    <Input id="perf-critical" className="font-mono" disabled={!can} placeholder="resources/css/critical.css" value={perf.critical_css ?? ''} onChange={(e) => change({ critical_css: e.target.value })} />
                </Field>
            </div>
        </Section>
    );
}

function Translations({ s, ask, draft, set, can }: SectionProps & Draft & { can: boolean }) {
    const st = s.state;
    const tr = draft.translations ?? null;
    const languages: string[] = tr?.languages ?? [];
    const counts: Record<string, number> = st.six.optimizer?.summary?.translations ?? {};
    const [lang, setLang] = useState<string | null>(null);
    const [text, setText] = useState('');
    const [translation, setTranslation] = useState('');
    const memory: Record<string, string> = st.six.tm?.language === lang ? (st.six.tm?.translations ?? {}) : {};
    const missing: { lang: string; text: string }[] = (st.six.missing?.missing ?? []).filter((row: any) => row.lang === lang);
    const change = (patch: Record<string, any> | null) =>
        set((now) => {
            const { translations: _was, ...rest } = now;
            void _was;
            if (patch === null) {
                return rest;
            }
            const next = { source: 'en', languages: [], ...(now.translations ?? {}), ...patch };

            return { ...rest, translations: Object.fromEntries(Object.entries(next).filter(([key, value]) => value !== undefined && !(key === 'skip' && Array.isArray(value) && value.length === 0))) };
        });
    const open = (code: string) => {
        setLang(code);
        // The texts visitors met are only kept while the applied rules collect them.
        const collects = Boolean(st.six.optimizer?.enabled && st.six.optimizer?.source?.translations?.collect);
        void s.call('opRead', 'tm', 'optimizer.tm', { lang: code }).then(() => (collects ? s.call('opRead', 'missing', 'optimizer.missing', { lang: code }) : undefined));
    };
    const save = (entries: Record<string, string | null>) => void s.call('op', 'optimizer.tm.set', { lang, entries: JSON.stringify(entries) }).then(() => lang && open(lang));

    return (
        <Section
            title={<Title Icon={Languages}>{t('Translations')}</Title>}
            description={tx('The site in other languages without the app knowing: `/en/…`, `/de/…` are the same pages with their texts replaced from a memory you fill. A text with no translation stays as the app wrote it.')}
            actions={tr ? <Badge variant="success">{tn(languages.length, ':count language', ':count languages')}</Badge> : <Badge variant="muted">{t('Off')}</Badge>}
        >
            {!tr ? (
                <div className="grid gap-3">
                    <p className="text-sm text-muted-foreground">{t('Not used: the site has the one language it is written in.')}</p>
                    {can && (
                        <div>
                            <Button variant="outline" onClick={() => change({ source: 'en', languages: [] })}>
                                <Plus /> {t('Translate the site')}
                            </Button>
                        </div>
                    )}
                </div>
            ) : (
                <div className="grid gap-4">
                    <Field label={t('Written in')} htmlFor="tr-source" hint={t('The language of the app: its pages stay where they are.')}>
                        <Input id="tr-source" className="max-w-40 font-mono" disabled={!can} placeholder="it" value={tr.source ?? ''} onChange={(e) => change({ source: e.target.value.toLowerCase() })} />
                    </Field>
                    <div className="grid gap-2">
                        <p className="text-sm leading-[1.2] font-medium">{t('Also served in')}</p>
                        {languages.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('No language yet.')}</p>
                        ) : (
                            <ul className="divide-y border">
                                {languages.map((code) => (
                                    <li key={code} className="flex min-h-11 items-center justify-between gap-3 px-3 py-1 text-sm">
                                        <span className="min-w-0">
                                            <span className="font-mono font-medium">/{code}/</span>{' '}
                                            {typeof counts[code] === 'number' && <span className="text-muted-foreground">· {tn(counts[code], ':count text', ':count texts')}</span>}
                                        </span>
                                        <span className="-mr-2.5 flex shrink-0 items-center">
                                            <Button variant="ghost" size="sm" onClick={() => open(code)}>
                                                {t('Texts')}
                                            </Button>
                                            {can && (
                                                <Button variant="ghost" size="sm" className="text-danger" aria-label={t('Remove :name', { name: code })} onClick={() => change({ languages: languages.filter((l) => l !== code) })}>
                                                    {t('Remove')}
                                                </Button>
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {can && <AddLine id="tr-lang" label={t('A language')} placeholder="en  de  pt-br" onAdd={(values) => change({ languages: [...new Set([...languages, ...values.map((v) => v.toLowerCase())])] })} />}
                    </div>
                    <div className="grid gap-2.5">
                        <Check disabled={!can} checked={tr.alternates !== false} onCheckedChange={(on) => change({ alternates: on === true ? undefined : false })}>
                            {tx('Tell search engines about each language (`hreflang` in the head)')}
                        </Check>
                        <Check disabled={!can} checked={tr.collect === true} onCheckedChange={(on) => change({ collect: on === true ? true : undefined })}>
                            {t('Collect the texts that have no translation yet, as visitors meet them')}
                        </Check>
                    </div>
                    <Field
                        label={
                            <>
                                {t('Paths that are not translated')} <Optional />
                            </>
                        }
                        htmlFor="tr-skip"
                    >
                        <Input id="tr-skip" className="font-mono" disabled={!can} placeholder="/admin/*, /api/*" value={(tr.skip ?? []).join(', ')} onChange={(e) => change({ skip: splitList(e.target.value) })} />
                    </Field>
                    {can && (
                        <div>
                            <Button variant="outline" size="sm" className="text-danger" onClick={() => change(null)}>
                                {t('Stop translating')}
                            </Button>
                        </div>
                    )}
                </div>
            )}
            {lang && (
                <Modal title={t('The texts of /:lang/', { lang })} subtitle={t('A text of the site as the app writes it, and what a visitor of this language reads. Served at the next apply.')} size="xl" onClose={() => setLang(null)}>
                    <ModalBody className="grid gap-5">
                        <SlotError s={s} slot="tm" />
                        {can && (
                            <Fields cols="@2xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
                                <Field label={t('Text of the site')} htmlFor="tm-text">
                                    <Input id="tm-text" value={text} onChange={(e) => setText(e.target.value)} />
                                </Field>
                                <Field label={t('In /:lang/', { lang })} htmlFor="tm-translation">
                                    <Input id="tm-translation" value={translation} onChange={(e) => setTranslation(e.target.value)} />
                                </Field>
                                <FieldActions>
                                    <Button
                                        variant="outline"
                                        disabled={text.trim() === '' || translation.trim() === '' || s.isBusy('op')}
                                        onClick={() => {
                                            save({ [text.trim()]: translation.trim() });
                                            setText('');
                                            setTranslation('');
                                        }}
                                    >
                                        <Plus /> {t('Add')}
                                    </Button>
                                </FieldActions>
                            </Fields>
                        )}
                        {missing.length > 0 && (
                            <div>
                                <div className="mb-2 flex items-center justify-between gap-3">
                                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                        {t('Met by visitors, not translated yet')} · {missing.length}
                                    </p>
                                    {can && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="-my-1.5 -mr-2.5"
                                            disabled={s.isBusy('op')}
                                            onClick={() =>
                                                ask({
                                                    title: t('Empty the list?'),
                                                    body: t('The texts met by visitors without a translation, in every language. A text met again is listed again.'),
                                                    confirm: t('Empty it'),
                                                    run: () => void s.call('op', 'optimizer.missing.clear').then(() => (lang ? s.call('opRead', 'missing', 'optimizer.missing', { lang }) : undefined)),
                                                })
                                            }
                                        >
                                            {t('Empty the list')}
                                        </Button>
                                    )}
                                </div>
                                <ul className="flex flex-wrap gap-1.5">
                                    {missing.map((row) => (
                                        <li key={row.text}>
                                            <button type="button" className="border px-2 py-1 text-left text-sm hover:bg-muted/60" disabled={!can} onClick={() => setText(row.text)}>
                                                {row.text}
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        <div>
                            <p className="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                {t('Translated')} · {Object.keys(memory).length}
                            </p>
                            {Object.keys(memory).length === 0 ? (
                                <p className="text-sm text-muted-foreground">{t('Nothing yet.')}</p>
                            ) : (
                                <ul className="divide-y border">
                                    {Object.entries(memory).map(([source, target]) => (
                                        <li key={source} className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 px-3 py-2 text-sm @2xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
                                            <span className="[overflow-wrap:anywhere] text-muted-foreground">{source}</span>
                                            <span className="col-start-1 font-medium [overflow-wrap:anywhere] @2xl:col-start-2">{target}</span>
                                            {can && (
                                                <Button variant="ghost" size="sm" className="col-start-2 row-span-2 row-start-1 -mr-2.5 text-danger @2xl:col-start-3 @2xl:row-span-1" onClick={() => save({ [source]: null })}>
                                                    {t('Remove')}
                                                </Button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </ModalBody>
                    <ModalFooter>
                        <Button onClick={() => setLang(null)}>{t('Done')}</Button>
                    </ModalFooter>
                </Modal>
            )}
        </Section>
    );
}

/** A page as the app makes it and as a visitor would get it, with the rules on this page — applied or not yet. */
function Preview({ s, draft, dirty }: SectionProps & { draft: Source; dirty: boolean }) {
    const result = s.state.six.optPreview;
    const [path, setPath] = useState('/');

    return (
        <Section title={<Title Icon={Eye}>{t('Try a page')}</Title>} description={dirty ? t('With the rules as they are on this page, not applied yet: nothing changes for visitors.') : t('As the app makes it, and as a visitor gets it.')}>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('op', 'optimizer.preview', { path, ...(dirty ? { rules: JSON.stringify(draft) } : {}) }, 'optPreview');
                }}
            >
                <Field label={t('Path')} htmlFor="opt-preview-path">
                    <div className="flex gap-2">
                        <Input id="opt-preview-path" className="font-mono" autoComplete="off" spellCheck={false} value={path} onChange={(e) => setPath(e.target.value)} />
                        <Button type="submit" variant="outline" className="shrink-0" disabled={!path.startsWith('/') || s.isBusy('op')}>
                            <Eye /> {t('Try it')}
                        </Button>
                    </div>
                </Field>
                <SlotError s={s} slot="optPreview" />
                {result && (
                    <div className="grid gap-3" aria-live="polite">
                        <p className="flex flex-wrap items-center gap-2 text-sm">
                            <Badge variant={result.changed ? 'success' : 'muted'}>{result.changed ? t('The rules change it') : t('Nothing changes')}</Badge>
                            <span className="text-muted-foreground">
                                {tn(result.added, ':count line added', ':count lines added')} · {tn(result.removed, ':count line removed', ':count lines removed')} · {bytes(result.before_bytes)} → {bytes(result.after_bytes)}
                            </span>
                        </p>
                        {result.diff ? <Terminal lines={String(result.diff)} title={result.path} maxHeight="20rem" /> : null}
                    </div>
                )}
            </form>
        </Section>
    );
}

function Versions({ s, ask, can }: SectionProps & { can: boolean }) {
    const data = s.state.six.versions ?? { current: 0, versions: [] };
    const versions: { version: number; applied_at: string; summary?: Record<string, number> }[] = data.versions ?? [];

    return (
        <Section flush title={<Title Icon={Undo2}>{t('What was applied')}</Title>} description={t('Every apply is kept: a version to go back to.')}>
            <SlotError s={s} slot="versions" />
            {versions.length === 0 ? (
                <p className="p-5 text-sm text-muted-foreground">{t('Nothing has been applied yet.')}</p>
            ) : (
                <ul className="divide-y">
                    {versions.map((version) => (
                        <li key={version.version} className="flex min-h-12 items-center justify-between gap-3 px-5 py-1.5 text-sm">
                            <span className="min-w-0">
                                <span className="font-mono font-medium">v{version.version}</span> <span className="text-muted-foreground">· {ago(version.applied_at)}</span>
                                {version.summary && <span className="block text-xs text-muted-foreground">{`${tn(version.summary.rules ?? 0, ':count rule', ':count rules')}, ${tn(version.summary.redirects ?? 0, ':count redirect', ':count redirects')}`}</span>}
                            </span>
                            {version.version === data.current ? (
                                <Badge variant="success">{t('live')}</Badge>
                            ) : (
                                can && (
                                    <Button variant="ghost" size="sm" className="-mr-3" disabled={Boolean(s.state.jobRunning)} onClick={() => ask({ title: t('Go back to version :n?', { n: version.version }), body: t('The pages are served with the rules of that version; the file in the app’s home is written back to it.'), confirm: t('Go back'), run: () => void s.call('op', 'optimizer.rollback', { version: String(version.version) }) })}>
                                        {t('Go back')}
                                    </Button>
                                )
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

function OptimizerBody(props: SectionProps) {
    const { s, ask } = props;
    const st = s.state;
    const live = st.six.optimizer;
    const can = Boolean(st.can?.edit);
    const source: Source = live.source ?? { enabled: true, rules: [] };
    const { draft, set, dirty, reset } = useDraft<Source>(source);
    const summary = live.summary;

    if (!live.has_file && !dirty) {
        return (
            <div className="border bg-card">
                <Empty
                    icon="bolt"
                    title={t('The Optimizer is not used by this app yet')}
                    actions={
                        can && (
                            <Button onClick={() => void s.call('op', 'optimizer.init')} disabled={s.isBusy('op')}>
                                <Wand2 /> {t('Start with a first rule')}
                            </Button>
                        )
                    }
                >
                    {tx('What nginx sends is the app’s page, changed by rules you write: titles and descriptions, headers, a text, an element, redirects, other languages, faster loading. The rules live in one file in the app’s home — `optimizer.json` — and the app itself is never touched.')}
                </Empty>
            </div>
        );
    }

    return (
        <div className="grid gap-4">
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <Tile label={t('State')} value={live.enabled ? t('On') : t('Off')} tone={live.enabled ? 'success' : undefined}>
                    {live.applied_at ? t('Version :n, applied :when', { n: live.version, when: ago(live.applied_at) }) : t('Nothing applied yet')}
                </Tile>
                <Tile label={t('Page rules')} value={count(draft.rules ?? [])}>
                    {t('Head, headers, texts and elements, by page')}
                </Tile>
                <Tile label={t('Redirects')} value={(draft.redirects ?? []).length}>
                    {t('Answered before the app is asked')}
                </Tile>
                <Tile label={t('Languages')} value={(draft.translations?.languages ?? []).length}>
                    {(summary?.languages ?? []).length > 0 ? (summary.languages as string[]).map((l) => `/${l}/`).join(' ') : t('The site’s own only')}
                </Tile>
            </div>
            <SixSaid s={s} />
            {!live.engine && (
                <Notice type="warn" title={t('The engine is not installed on this server')}>
                    {tx('Redirects and headers work without it. Changing the pages themselves — the head, a text, an element, translations, performance — needs nginx’s scripting module: it is installed once, from the server’s **Optimizer** section.')}
                </Notice>
            )}
            <Rules draft={draft} set={set} can={can} />
            <Redirects draft={draft} set={set} can={can} />
            <Cards cols={2}>
                <Translations {...props} draft={draft} set={set} can={can} />
                <Performance {...props} draft={draft} set={set} can={can} />
            </Cards>
            <Cards cols="lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <Preview {...props} draft={draft} dirty={dirty} />
                <Versions {...props} can={can} />
            </Cards>
            {can && !dirty && live.applied_at && (
                <FormActions>
                    <Button variant="outline" disabled={Boolean(st.jobRunning)} onClick={() => ask({ title: live.enabled ? t('Turn the Optimizer off for this app?') : t('Turn the Optimizer on for this app?'), body: live.enabled ? t('Its pages are the app’s own again. The rules stay in the file.') : t('The rules of the last apply are served again.'), confirm: live.enabled ? t('Turn off') : t('Turn on'), run: () => void s.call('op', 'optimizer.state', { enabled: !live.enabled }) })}>
                        {live.enabled ? t('Turn the Optimizer off') : t('Turn the Optimizer on')}
                    </Button>
                </FormActions>
            )}
            {dirty && can && (
                <SaveBar onDiscard={reset} onSave={() => void s.call('op', 'optimizer.apply', { rules: JSON.stringify(draft) })} busy={Boolean(st.jobRunning)} label={t('Apply to the app')}>
                    {t('The rules are checked and compiled first: one that is refused changes nothing. Try a page before.')}
                </SaveBar>
            )}
        </div>
    );
}

/** App → Optimizer: what nginx changes in the app's pages — rules inside rules, redirects, translations, performance. */
export function Optimizer(props: SectionProps) {
    return (
        <SixGate s={props.s} section="optimizer" feature="The Optimizer">
            {props.s.state.six?.optimizer && <OptimizerBody {...props} />}
        </SixGate>
    );
}
