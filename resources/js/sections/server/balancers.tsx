import { Activity, ArrowLeft, Construction, Gauge, HeartPulse, Lock, Network, Plus, Route, Scale, SlidersHorizontal, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

import { Choices } from '@/components/choices';
import { Check, Detail, Details, NativeSelect } from '@/components/details';
import { Field, FieldActions, Fields } from '@/components/field';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Cards, Section } from '@/components/page';
import { RowActions } from '@/components/row-actions';
import { AddLine, Chips, SaveBar, SixGate, SixSaid, SlotError, Tile, Title, splitList, useDraft } from '@/components/six';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ago, number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import type { SectionProps } from './types';

type Backend = { id?: number; address: string; port: number; label: string; weight: number; backup: boolean; drain: boolean; max_conns: number };
type Config = { aliases?: string[]; scheme?: string; method: string; backends: Backend[]; health: Record<string, any> | null; canary: { backend: number; percent: number } | null; routes: { path: string; backends: number[] }[]; options: Record<string, any>; allow?: string[]; proxy_protocol?: boolean; force_https?: boolean };

const METHODS: Record<string, [string, string][]> = {
    http: [
        ['round-robin', 'In turn, by weight'],
        ['least-conn', 'To the one with fewest requests open'],
        ['ip-hash', 'The same visitor to the same backend, by address'],
        ['uri-hash', 'The same page to the same backend — for caches'],
        ['random', 'At random, of two the less busy'],
        ['sticky', 'The same visitor to the same backend, by a cookie'],
    ],
    tcp: [
        ['round-robin', 'In turn, by weight'],
        ['least-conn', 'To the one with fewest connections open'],
        ['ip-hash', 'The same client to the same backend'],
        ['random', 'At random, of two the less busy'],
    ],
};
const NO_BACKUP = ['ip-hash', 'uri-hash', 'random'];
const STATE_TONE: Record<string, 'success' | 'high' | 'medium' | 'muted'> = { up: 'success', down: 'high', drained: 'medium', unchecked: 'muted', unknown: 'muted' };

/** The part of a balancer that can be changed, out of what `balancer show` answers. */
function configOf(b: Record<string, any>): Config {
    return {
        ...(b.mode === 'http' ? { aliases: b.aliases ?? [], scheme: b.scheme ?? 'http', force_https: Boolean(b.force_https) } : { allow: b.allow ?? [], proxy_protocol: Boolean(b.proxy_protocol) }),
        method: b.method,
        backends: (b.backends ?? []).map((x: Record<string, any>) => ({ id: x.id, address: x.address, port: x.port, label: x.label ?? '', weight: x.weight ?? 1, backup: Boolean(x.backup), drain: Boolean(x.drain), max_conns: x.max_conns ?? 0 })),
        health: b.health ?? null,
        canary: b.canary ?? null,
        routes: b.routes ?? [],
        options: b.options ?? {},
    };
}

function NewBalancer({ s, onClose }: SectionProps & { onClose: () => void }) {
    const [mode, setMode] = useState('http');
    const [name, setName] = useState('');
    const [domain, setDomain] = useState('');
    const [port, setPort] = useState('3307');
    const [backends, setBackends] = useState<string[]>([]);
    const [method, setMethod] = useState('round-robin');
    const [health, setHealth] = useState(true);
    const [path, setPath] = useState('/');
    const valid = /^[a-z][a-z0-9]{2,31}$/.test(name) && backends.length > 0 && (mode === 'http' ? /^[a-z0-9.-]+\.[a-z]{2,}$/i.test(domain) : Number(port) >= 1024);

    return (
        <Modal title={t('New balancer')} subtitle={t('nginx on this server spreads requests over other servers — Cipi servers or any other: one domain over several, or a TCP port over several databases.')} size="lg" onClose={onClose}>
            <ModalBody className="grid gap-4">
                <Choices
                    label={t('What it balances')}
                    cols="@xl:grid-cols-2"
                    value={mode}
                    onChange={(m) => {
                        setMode(m);
                        setMethod('round-robin');
                    }}
                    options={[
                        { value: 'http', title: t('A website (HTTP)'), text: t('A domain, with a certificate, health checks on a path, a canary, routes by path.') },
                        { value: 'tcp', title: t('A TCP port'), text: t('MySQL, PostgreSQL, Redis, any protocol: a port of this server to the same port of several.') },
                    ]}
                />
                <Fields cols="@xl:grid-cols-2">
                    <Field label={t('Name')} htmlFor="lb-name" hint={t('3 to 32 lower-case letters and digits.')}>
                        <Input id="lb-name" className="font-mono" placeholder={mode === 'http' ? 'shoplb' : 'dblb'} autoComplete="off" spellCheck={false} value={name} onChange={(e) => setName(e.target.value)} />
                    </Field>
                    {mode === 'http' ? (
                        <Field label={t('Domain')} htmlFor="lb-domain" hint={t('Point its DNS to this server.')}>
                            <Input id="lb-domain" className="font-mono" placeholder="www.example.com" autoComplete="off" spellCheck={false} value={domain} onChange={(e) => setDomain(e.target.value.toLowerCase())} />
                        </Field>
                    ) : (
                        <Field label={t('Port it listens on')} htmlFor="lb-port" hint={t('1024 to 65535, free on this server.')}>
                            <Input id="lb-port" type="number" min={1024} max={65535} value={port} onChange={(e) => setPort(e.target.value)} />
                        </Field>
                    )}
                </Fields>
                <div className="grid gap-2">
                    <p className="text-sm leading-[1.2] font-medium">{t('Backends')}</p>
                    <Chips items={backends} empty={t('None yet.')} onRemove={(item) => setBackends((now) => now.filter((x) => x !== item))} />
                    <AddLine id="lb-backend" label={t('A backend')} placeholder={mode === 'http' ? '10.0.0.11  10.0.0.12:8080' : '10.0.1.21:3306'} onAdd={(values) => setBackends((now) => [...new Set([...now, ...values])])} />
                    <p className="text-xs text-muted-foreground">{mode === 'http' ? t('An address, with :port if not 80.') : t('An address and its port.')}</p>
                </div>
                <Field label={t('How requests are shared')} htmlFor="lb-method">
                    <NativeSelect id="lb-method" value={method} onChange={(e) => setMethod(e.target.value)}>
                        {METHODS[mode].map(([value, label]) => (
                            <option key={value} value={value}>
                                {`${value} — ${t(label)}`}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Check checked={health} onCheckedChange={(on) => setHealth(on === true)}>
                    <span className="block font-medium">{t('Check the backends, and take out the ones that fail')}</span>
                    <span className="block text-xs leading-relaxed text-muted-foreground">{mode === 'http' ? t('A request to a path every 10 seconds; out after 3 failures, back after 2 successes.') : t('A connection every 10 seconds; out after 3 failures, back after 2.')}</span>
                </Check>
                {health && mode === 'http' && (
                    <Field label={t('Path it asks')} htmlFor="lb-health">
                        <Input id="lb-health" className="max-w-xs font-mono" value={path} onChange={(e) => setPath(e.target.value)} />
                    </Field>
                )}
            </ModalBody>
            <ModalFooter>
                <Button variant="outline" onClick={onClose}>
                    {t('Cancel')}
                </Button>
                <Button
                    disabled={!valid}
                    onClick={() => {
                        onClose();
                        void s.call('op', 'balancer.create', {
                            name,
                            backends,
                            method,
                            ...(mode === 'http' ? { domain, ...(health ? { health: path || '/' } : {}) } : { tcp: true, port: Number(port), ...(health ? { health_tcp: true } : {}) }),
                        });
                    }}
                >
                    <Plus /> {t('Create')}
                </Button>
            </ModalFooter>
        </Modal>
    );
}

/** Another domain for a balancer: its other names stay, and its certificate is got again for the new one. */
function DomainDialog({ s, name, now, onClose }: SectionProps & { name: string; now: string; onClose: () => void }) {
    const [domain, setDomain] = useState(now);
    const valid = /^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?\.[a-z]{2,}$/.test(domain) && domain !== now;

    return (
        <Modal title={t('Change the domain of :name', { name })} subtitle={t('Its other domains stay. Point the new one’s DNS to this server first, then get its certificate.')} onClose={onClose}>
            <form
                className="flex min-h-0 flex-1 flex-col"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!valid) return;
                    onClose();
                    void s.call('op', 'balancer.domain', { balancer: name, domain });
                }}
            >
                <ModalBody>
                    <Field label={t('Domain')} htmlFor="lb-new-domain">
                        <Input id="lb-new-domain" className="font-mono" autoFocus autoComplete="off" spellCheck={false} value={domain} onChange={(e) => setDomain(e.target.value.trim().toLowerCase())} />
                    </Field>
                </ModalBody>
                <ModalFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        {t('Cancel')}
                    </Button>
                    <Button type="submit" disabled={!valid}>
                        {t('Change')}
                    </Button>
                </ModalFooter>
            </form>
        </Modal>
    );
}

function Backends({ s, ask, b, draft, set, can }: SectionProps & { b: Record<string, any>; draft: Config; set: (fn: (now: Config) => Config) => void; can: boolean }) {
    const live: Record<number, Record<string, any>> = Object.fromEntries((b.backends ?? []).map((x: Record<string, any>) => [x.id, x]));
    const busy = Boolean(s.state.jobRunning);
    const change = (i: number, patch: Partial<Backend>) => set((now) => ({ ...now, backends: now.backends.map((x, j) => (j === i ? { ...x, ...patch } : x)) }));

    return (
        <Section flush title={<Title Icon={Network}>{t('Backends')}</Title>} description={b.health ? t('Checked every :n s: :path. A backend that fails is out until it passes again.', { n: b.health.interval, path: b.health.path || t('a connection') }) : t('Not checked: nginx leaves alone for a while a backend that fails requests.')}>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('Backend')}</TableHead>
                        <TableHead className="hidden @2xl:table-cell">{t('Weight')}</TableHead>
                        <TableHead className="hidden @3xl:table-cell">{t('Last check')}</TableHead>
                        <TableHead className="hidden @xl:table-cell">{t('State')}</TableHead>
                        {can && <TableHead className="text-right">{t('Actions')}</TableHead>}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {draft.backends.map((x, i) => {
                        const now = x.id ? live[x.id] : undefined;
                        const state = now?.state ?? 'new';

                        return (
                            <TableRow key={x.id ?? `new-${i}`}>
                                <TableCell className="align-top">
                                    <span className="flex items-center gap-2 leading-5">
                                        <span className="text-xs text-muted-foreground num">#{x.id ?? '—'}</span>
                                        <span className="font-mono text-[0.8125rem] font-medium">{`${x.address}:${x.port}`}</span>
                                        {x.backup && <Badge variant="muted">{t('backup')}</Badge>}
                                        {draft.canary?.backend === x.id && <Badge variant="medium">{t('canary :p%', { p: draft.canary?.percent ?? 0 })}</Badge>}
                                    </span>
                                    {x.label && <span className="block text-xs text-muted-foreground">{x.label}</span>}
                                    <span className="mt-1 block @xl:hidden">
                                        <Badge variant={STATE_TONE[state] ?? 'muted'}>{state === 'new' ? t('not applied') : state}</Badge>
                                    </span>
                                </TableCell>
                                <TableCell className="hidden align-top @2xl:table-cell">
                                    {can ? <Input type="number" min={1} max={100} aria-label={t('Weight of :b', { b: x.address })} className="-my-1.5 h-8 w-20" value={x.weight} onChange={(e) => change(i, { weight: Math.max(1, Math.min(100, Number(e.target.value) || 1)) })} /> : <span className="text-sm num">{x.weight}</span>}
                                </TableCell>
                                <TableCell className="hidden align-top text-sm leading-5 @3xl:table-cell">
                                    {now?.checked_at ? (
                                        <>
                                            {now.code ?? '—'} · {now.ms === null ? '—' : `${now.ms} ms`}
                                            <span className="block text-xs text-muted-foreground">{ago(now.checked_at)}</span>
                                        </>
                                    ) : (
                                        <span className="text-muted-foreground">—</span>
                                    )}
                                </TableCell>
                                <TableCell className="hidden align-top @xl:table-cell">
                                    <Badge variant={STATE_TONE[state] ?? 'muted'}>{state === 'new' ? t('not applied') : state}</Badge>
                                </TableCell>
                                {can && (
                                    <TableCell className="align-top">
                                        <div className="-mt-1.5">
                                            <RowActions
                                                name={`${x.address}:${x.port}`}
                                                from="md"
                                                actions={[
                                                    ...(x.id && now
                                                        ? [{ key: 'drain', label: x.drain ? t('Undrain') : t('Drain'), disabled: busy, run: () => (x.drain ? void s.call('op', 'balancer.undrain', { balancer: b.name, backend: x.id }) : ask({ title: t('Drain #:id?', { id: x.id }), body: t('It gets no new request; the ones it has end. Then it can be updated or restarted without anyone noticing.'), confirm: t('Drain'), run: () => void s.call('op', 'balancer.drain', { balancer: b.name, backend: x.id }) })) }]
                                                        : []),
                                                    { key: 'backup', label: x.backup ? t('Not backup') : t('Backup'), disabled: !x.backup && NO_BACKUP.includes(draft.method), title: NO_BACKUP.includes(draft.method) ? t('nginx has no backup with this method') : undefined, run: () => change(i, { backup: !x.backup }) },
                                                    { key: 'remove', label: t('Remove'), icon: Trash2, danger: true, disabled: draft.backends.length <= 1, run: () => set((now) => ({ ...now, backends: now.backends.filter((_, j) => j !== i), canary: now.canary?.backend === x.id ? null : now.canary, routes: now.routes.map((r) => ({ ...r, backends: r.backends.filter((id) => id !== x.id) })).filter((r) => r.backends.length > 0) })) },
                                                ]}
                                            />
                                        </div>
                                    </TableCell>
                                )}
                            </TableRow>
                        );
                    })}
                </TableBody>
            </Table>
            {can && (
                <div className="border-t px-5 py-4">
                    <AddLine
                        id="lb-add-backend"
                        label={t('Add a backend')}
                        placeholder={b.mode === 'http' ? '10.0.0.14  10.0.0.15:8080' : '10.0.1.23:3306'}
                        onAdd={(values) =>
                            set((now) => ({
                                ...now,
                                backends: [
                                    ...now.backends,
                                    ...values
                                        .map((v) => {
                                            const [address, port] = v.split(':');
                                            return { address, port: Number(port) || (b.mode === 'http' ? 80 : now.backends[0]?.port ?? 80), label: '', weight: 1, backup: false, drain: false, max_conns: 0 };
                                        })
                                        .filter((n) => !now.backends.some((x) => x.address === n.address && x.port === n.port)),
                                ],
                            }))
                        }
                    />
                </div>
            )}
        </Section>
    );
}

function Sharing({ b, draft, set, can }: { b: Record<string, any>; draft: Config; set: (fn: (now: Config) => Config) => void; can: boolean }) {
    const ids = draft.backends.filter((x) => x.id && !x.backup).map((x) => x.id as number);
    const h = draft.health;

    return (
        <Cards cols={2}>
            <Section title={<Title Icon={Scale}>{t('How requests are shared')}</Title>}>
                <div className="grid gap-4">
                    <Field label={t('Method')} htmlFor="lb-method-edit">
                        <NativeSelect id="lb-method-edit" disabled={!can} value={draft.method} onChange={(e) => set((now) => ({ ...now, method: e.target.value }))}>
                            {METHODS[b.mode].map(([value, label]) => (
                                <option key={value} value={value} disabled={NO_BACKUP.includes(value) && draft.backends.some((x) => x.backup)}>
                                    {`${value} — ${t(label)}`}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    {b.mode === 'http' && (
                        <div className="grid gap-2">
                            <Check disabled={!can || ids.length < 2} checked={draft.canary !== null} onCheckedChange={(on) => set((now) => ({ ...now, canary: on === true ? { backend: ids[ids.length - 1], percent: 10 } : null }))}>
                                <span className="block font-medium">{t('A canary')}</span>
                                <span className="block text-xs leading-relaxed text-muted-foreground">{t('A share of the visitors to one backend — a new release there first — and everyone else to the others.')}</span>
                            </Check>
                            {draft.canary && (
                                <Fields cols="ml-6 grid-cols-2">
                                    <Field label={t('Backend')} htmlFor="lb-canary">
                                        <NativeSelect id="lb-canary" disabled={!can} value={String(draft.canary.backend)} onChange={(e) => set((now) => ({ ...now, canary: { ...(now.canary as { backend: number; percent: number }), backend: Number(e.target.value) } }))}>
                                            {ids.map((id) => (
                                                <option key={id} value={id}>
                                                    #{id} {draft.backends.find((x) => x.id === id)?.address}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </Field>
                                    <Field label={t('Share')} htmlFor="lb-canary-p">
                                        <div className="flex items-center gap-2">
                                            <Input id="lb-canary-p" type="number" min={0} max={100} disabled={!can} value={draft.canary.percent} onChange={(e) => set((now) => ({ ...now, canary: { ...(now.canary as { backend: number; percent: number }), percent: Math.max(0, Math.min(100, Number(e.target.value) || 0)) } }))} />
                                            <span className="text-sm text-muted-foreground">%</span>
                                        </div>
                                    </Field>
                                </Fields>
                            )}
                        </div>
                    )}
                </div>
            </Section>
            <Section title={<Title Icon={HeartPulse}>{t('Health checks')}</Title>} actions={<Badge variant={h ? 'success' : 'muted'}>{h ? t('On') : t('Off')}</Badge>}>
                <div className="grid gap-4">
                    <Check disabled={!can} checked={h !== null} onCheckedChange={(on) => set((now) => ({ ...now, health: on === true ? { path: b.mode === 'http' ? '/' : '', expect: '200-399', interval: 10, rise: 2, fall: 3, timeout: 3 } : null }))}>
                        {b.mode === 'http' ? t('Ask each backend a path, and take out the ones that fail') : t('Connect to each backend, and take out the ones that do not answer')}
                    </Check>
                    {h && (
                        <Fields cols={b.mode === 'http' ? 'grid-cols-2 @2xl:grid-cols-4' : 'grid-cols-3'}>
                            {b.mode === 'http' && (
                                <Field label={t('Path')} htmlFor="lb-h-path" className="col-span-2">
                                    <Input id="lb-h-path" className="font-mono" disabled={!can} value={h.path} onChange={(e) => set((now) => ({ ...now, health: { ...now.health, path: e.target.value } }))} />
                                </Field>
                            )}
                            {[
                                ['interval', 'Every (s)'],
                                ['fall', 'Out after'],
                                ['rise', 'Back after'],
                            ].map(([key, label]) => (
                                <Field key={key} label={t(label)} htmlFor={`lb-h-${key}`}>
                                    <Input id={`lb-h-${key}`} type="number" min={1} disabled={!can} value={h[key]} onChange={(e) => set((now) => ({ ...now, health: { ...now.health, [key]: Number(e.target.value) || 1 } }))} />
                                </Field>
                            ))}
                            {b.mode === 'http' && (
                                <Field label={t('Good answers')} htmlFor="lb-h-expect">
                                    <Input id="lb-h-expect" className="font-mono" disabled={!can} value={h.expect} onChange={(e) => set((now) => ({ ...now, health: { ...now.health, expect: e.target.value } }))} />
                                </Field>
                            )}
                        </Fields>
                    )}
                </div>
            </Section>
        </Cards>
    );
}

function Routes({ draft, set, can }: { draft: Config; set: (fn: (now: Config) => Config) => void; can: boolean }) {
    const [path, setPath] = useState('');
    const ids = draft.backends.filter((x) => x.id).map((x) => x.id as number);

    return (
        <Section flush title={<Title Icon={Route}>{t('Routes')}</Title>} description={t('A part of the site to some backends only — an API to the servers that run it. The rest goes to all.')}>
            {draft.routes.length === 0 ? (
                <p className="px-5 pt-4 text-sm text-muted-foreground">{t('None: every path goes to every backend.')}</p>
            ) : (
                <ul className="divide-y">
                    {draft.routes.map((r, i) => (
                        <li key={r.path} className="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-4 px-5 py-3">
                            <span className="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2 leading-8">
                            <span className="min-w-32 font-mono text-[0.8125rem] font-medium [overflow-wrap:anywhere]">{r.path}</span>
                            <span className="flex flex-wrap gap-x-4 gap-y-1">
                                {ids.map((id) => (
                                    <label key={id} className="flex items-center gap-1.5 text-sm">
                                        <Checkbox disabled={!can} checked={r.backends.includes(id)} onCheckedChange={(on) => set((now) => ({ ...now, routes: now.routes.map((x, j) => (j === i ? { ...x, backends: on === true ? [...x.backends, id] : x.backends.filter((y) => y !== id) } : x)).filter((x) => x.backends.length > 0) }))} />#{id}
                                    </label>
                                ))}
                            </span>
                            </span>
                            {can && (
                                <Button variant="ghost" size="sm" className="-mr-2.5 text-danger" onClick={() => set((now) => ({ ...now, routes: now.routes.filter((_, j) => j !== i) }))}>
                                    {t('Remove')}
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {can && (
                <form
                    className="p-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const p = path.trim();
                        if (p.startsWith('/') && p !== '/' && !draft.routes.some((r) => r.path === p) && ids.length > 0) {
                            set((now) => ({ ...now, routes: [...now.routes, { path: p, backends: [ids[0]] }] }));
                            setPath('');
                        }
                    }}
                >
                    <Fields cols="@xl:grid-cols-[minmax(0,1fr)_auto]">
                        <Field label={t('A path')} htmlFor="lb-route" hint={tx('A folder with `/*`: `/api/*`. Then tick its backends.')}>
                            <Input id="lb-route" className="font-mono" placeholder="/api/*" value={path} onChange={(e) => setPath(e.target.value)} />
                        </Field>
                        <FieldActions>
                            <Button type="submit" variant="outline">
                                <Plus /> {t('Add')}
                            </Button>
                        </FieldActions>
                    </Fields>
                </form>
            )}
        </Section>
    );
}

const OPTION_LABELS: Record<string, [string, string]> = {
    timeout: ['Timeout (s)', 'How long a backend may take to answer'],
    connect_timeout: ['Connect timeout (s)', 'How long to wait for a connection'],
    max_fails: ['Failures before a pause', 'Requests a backend may fail before nginx leaves it alone'],
    fail_timeout: ['Pause (s)', 'How long it is left alone'],
    body: ['Largest upload', 'A request body larger is refused (413)'],
    retries: ['Retries', 'Other backends tried when one fails (GET and HEAD only)'],
    keepalive: ['Connections kept open', 'Per worker, to the backends'],
    sticky_cookie: ['Sticky cookie', 'Its name, for the sticky method'],
    sticky_ttl: ['Sticky for (s)', 'How long a visitor stays on a backend'],
    host: ['Host sent', 'Empty: the visitor’s'],
};
const OPTION_SWITCHES: Record<string, string> = { buffering: 'Buffer the answers', websocket: 'Pass WebSockets', verify: 'Verify the backends’ certificates (https)', expose: 'Say which backend answered (X-Upstream header)' };

function Options({ b, draft, set, can }: { b: Record<string, any>; draft: Config; set: (fn: (now: Config) => Config) => void; can: boolean }) {
    const o = draft.options;
    const put = (key: string, value: any) => set((now) => ({ ...now, options: { ...now.options, [key]: value } }));
    const fields = Object.keys(OPTION_LABELS).filter((k) => k in o && (k.startsWith('sticky') ? draft.method === 'sticky' : true));

    return (
        <Section title={<Title Icon={SlidersHorizontal}>{t('Options')}</Title>} description={t('nginx’s defaults suit most sites: change one when a page takes long, or uploads are large.')}>
            <div className="grid gap-4">
                <Fields cols="grid-cols-2 @2xl:grid-cols-3 @[54rem]:grid-cols-4">
                    {fields.map((key) => (
                        <Field key={key} label={t(OPTION_LABELS[key][0])} htmlFor={`lb-o-${key}`} hint={t(OPTION_LABELS[key][1])}>
                            <Input id={`lb-o-${key}`} className={typeof o[key] === 'number' ? '' : 'font-mono'} disabled={!can} type={typeof o[key] === 'number' ? 'number' : 'text'} value={o[key]} onChange={(e) => put(key, typeof o[key] === 'number' ? Number(e.target.value) : e.target.value)} />
                        </Field>
                    ))}
                </Fields>
                {b.mode === 'http' && (
                    <div className="grid gap-2.5 @2xl:grid-cols-2">
                        {Object.entries(OPTION_SWITCHES)
                            .filter(([key]) => key in o && (key !== 'verify' || draft.scheme === 'https'))
                            .map(([key, label]) => (
                                <Check key={key} disabled={!can} checked={o[key] === 'on'} onCheckedChange={(on) => put(key, on === true ? 'on' : 'off')}>
                                    {t(label)}
                                </Check>
                            ))}
                    </div>
                )}
            </div>
        </Section>
    );
}

function Stats({ s, b }: SectionProps & { b: Record<string, any> }) {
    const st = s.state.six.balancerStats;
    if (b.mode !== 'http') {
        return null;
    }

    return (
        <Section flush title={<Title Icon={Activity}>{t('What each backend answered')}</Title>} description={st ? t('The last :n requests of its log; :r were tried on a second backend.', { n: number(st.requests), r: number(st.retried) }) : undefined}>
            <SlotError s={s} slot="balancerStats" />
            {st && (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Backend')}</TableHead>
                            <TableHead className="hidden text-right @xl:table-cell">{t('Average')}</TableHead>
                            <TableHead className="hidden text-right @2xl:table-cell">{t('5xx')}</TableHead>
                            <TableHead className="text-right">{t('Share')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {(st.backends ?? []).map((row: Record<string, any>) => (
                            <TableRow key={row.address}>
                                <TableCell className="font-mono text-[0.8125rem]">{row.address}</TableCell>
                                <TableCell className={cn('hidden text-right text-sm num @xl:table-cell', row.avg_ms >= 200 && 'text-warning')}>{row.avg_ms} ms</TableCell>
                                <TableCell className={cn('hidden text-right text-sm num @2xl:table-cell', row.s5xx > 0 && 'text-danger')}>{number(row.s5xx)}</TableCell>
                                <TableCell>
                                    <span className="flex items-center justify-end gap-3">
                                        <span className="hidden h-1.5 w-24 bg-muted @xl:block" aria-hidden="true">
                                            <span className="block h-full bg-[var(--series-1)]" style={{ width: `${row.share}%` }} />
                                        </span>
                                        <span className="text-sm num">{row.share}%</span>
                                    </span>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
        </Section>
    );
}

/** One balancer: its backends live, and everything that can be changed, applied together. */
function BalancerView(props: SectionProps & { name: string; onBack: () => void }) {
    const { s, ask, name, onBack } = props;
    const b = s.state.six.balancer;
    const can = Boolean(s.data.canManage);
    const busy = Boolean(s.state.jobRunning);
    const source = useMemo(() => (b && b.name === name ? configOf(b) : null), [b, name]);
    const { draft, set, dirty, reset } = useDraft<Config | null>(source);
    const [forceHttps, setForceHttps] = useState(true);
    const [changing, setChanging] = useState(false);

    if (!b || b.name !== name || !draft) {
        return <SlotError s={s} slot="balancer" />;
    }
    const setC = (fn: (now: Config) => Config) => set((now) => (now ? fn(now) : now));
    const changed = source ? (Object.keys(draft) as (keyof Config)[]).filter((k) => JSON.stringify(draft[k]) !== JSON.stringify(source[k])) : [];

    return (
        <div className="grid gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Button variant="ghost" className="-ml-3" onClick={onBack}>
                    <ArrowLeft /> {t('All balancers')}
                </Button>
                {can && (
                    <span className="flex flex-wrap gap-2">
                        <Button variant="outline" disabled={busy} onClick={() => void s.call('op', 'balancer.check', { balancer: name })}>
                            <HeartPulse /> {t('Check now')}
                        </Button>
                        {b.mode === 'http' && (
                            <Button variant="outline" disabled={busy} onClick={() => ask({ title: b.maintenance ? t('End the maintenance?') : t('Put :name in maintenance?', { name }), body: b.maintenance ? t('The backends answer again.') : t('Every visitor gets a page saying the site will be back soon (503), and search engines are told to come back later.'), confirm: b.maintenance ? t('End it') : t('Start it'), run: () => void s.call('op', 'balancer.maintenance', { balancer: name, enabled: !b.maintenance }) })}>
                                <Construction /> {b.maintenance ? t('End maintenance') : t('Maintenance')}
                            </Button>
                        )}
                        <Button variant="outline" className="text-danger" disabled={busy} onClick={() => ask({ title: t('Delete the balancer :name?', { name }), body: b.mode === 'http' ? t(':domain stops answering here. The backends are not touched.', { domain: b.domain }) : t('Port :port stops answering here. The backends are not touched.', { port: b.port }), confirm: t('Delete'), danger: true, run: () => { onBack(); void s.call('op', 'balancer.delete', { balancer: name }); } })}>
                            <Trash2 /> {t('Delete')}
                        </Button>
                    </span>
                )}
            </div>
            <SixSaid s={s} />
            {changing && <DomainDialog {...props} name={name} now={b.domain} onClose={() => setChanging(false)} />}
            {b.maintenance && <Notice type="warn" title={t('In maintenance')}>{t('Every request gets the maintenance page (503).')}</Notice>}
            {b.failsafe && <Notice type="danger">{t('Every backend fails its check: none is taken out, so the site keeps answering what it can. Is the check’s path right?')}</Notice>}
            <Section title={<Title Icon={Scale}>{name}</Title>} description={b.mode === 'http' ? t('Answers :url and sends the requests over :scheme.', { url: b.url, scheme: b.scheme }) : t('Listens on port :port (TCP)', { port: b.port })} actions={<Badge variant="muted">{b.mode === 'http' ? 'HTTP' : 'TCP'}</Badge>}>
                <Details>
                    {b.mode === 'http' ? (
                        <>
                            <Detail label={t('Domain')} mono>
                                <span className="flex flex-wrap items-center gap-x-3">
                                    <span className="[overflow-wrap:anywhere]">{[b.domain, ...(draft.aliases ?? [])].join('  ')}</span>
                                    {can && (
                                        <Button size="sm" variant="ghost" className="-my-1.5 font-sans" disabled={busy || dirty} title={dirty ? t('Apply or discard the changes first') : undefined} onClick={() => setChanging(true)}>
                                            {t('Change')}
                                        </Button>
                                    )}
                                </span>
                            </Detail>
                            <Detail label={t('Certificate')}>
                                {b.tls ? (
                                    <span className="inline-flex items-center gap-1.5">
                                        <Lock className="size-3.5 text-signal" /> {t('Let’s Encrypt')}
                                        {b.force_https ? ` · ${t('http sent to https')}` : ''}
                                    </span>
                                ) : can ? (
                                    <span className="flex flex-wrap items-center gap-3">
                                        <Button size="sm" variant="outline" className="-my-1" disabled={busy} onClick={() => void s.call('op', 'balancer.ssl', { balancer: name, force_https: forceHttps })}>
                                            <Lock /> {t('Get one')}
                                        </Button>
                                        <Check className="items-center" checked={forceHttps} onCheckedChange={(on) => setForceHttps(on === true)}>
                                            {t('and send http to https')}
                                        </Check>
                                    </span>
                                ) : (
                                    t('none')
                                )}
                            </Detail>
                        </>
                    ) : (
                        <>
                            <Detail label={t('Open to')}>{(draft.allow ?? []).length === 0 ? t('everyone') : (draft.allow as string[]).join(', ')}</Detail>
                            <Detail label={t('PROXY protocol')}>{draft.proxy_protocol ? t('on: the backends learn the client’s address') : t('off')}</Detail>
                        </>
                    )}
                    <Detail label={t('Created')}>{b.created_at ? ago(b.created_at) : '—'}</Detail>
                </Details>
                {b.trust_command && <p className="mt-4 text-xs leading-relaxed text-muted-foreground">{t('On every backend, so that it sees the visitor’s address and not this server’s:')}</p>}
                {b.trust_command && <Terminal title={t('on each backend')} lines={`sudo ${b.trust_command}`} />}
            </Section>
            <Backends {...props} b={b} draft={draft} set={setC} can={can} />
            <Sharing b={b} draft={draft} set={setC} can={can} />
            {b.mode === 'http' && <Routes draft={draft} set={setC} can={can} />}
            {b.mode === 'tcp' && can && (
                <Section title={<Title Icon={Lock}>{t('Who may connect')}</Title>} description={t('Addresses or networks allowed to the port; none: everyone the firewall lets in.')}>
                    <div className="grid gap-3">
                        <Chips items={draft.allow ?? []} empty={t('Everyone.')} onRemove={(item) => setC((now) => ({ ...now, allow: (now.allow ?? []).filter((x) => x !== item) }))} />
                        <AddLine id="lb-allow" label={t('An address or network')} placeholder="10.0.0.0/24" onAdd={(values) => setC((now) => ({ ...now, allow: [...new Set([...(now.allow ?? []), ...values])] }))} />
                        <Check checked={Boolean(draft.proxy_protocol)} onCheckedChange={(on) => setC((now) => ({ ...now, proxy_protocol: on === true }))}>
                            {t('Hand the client’s address to the backends with the PROXY protocol')}
                        </Check>
                    </div>
                </Section>
            )}
            {b.mode === 'http' && can && (
                <Section title={<Title Icon={Network}>{t('Other domains')}</Title>} description={t('The same site under other names: shop.example.com beside www.shop.example.com.')}>
                    <div className="grid gap-3">
                        <Chips items={draft.aliases ?? []} empty={t('None.')} onRemove={(item) => setC((now) => ({ ...now, aliases: (now.aliases ?? []).filter((x) => x !== item) }))} />
                        <AddLine id="lb-alias" label={t('A domain')} placeholder="example.com" onAdd={(values) => setC((now) => ({ ...now, aliases: [...new Set([...(now.aliases ?? []), ...splitList(values.join(' ')).map((v) => v.toLowerCase())])] }))} />
                    </div>
                </Section>
            )}
            <Options b={b} draft={draft} set={setC} can={can} />
            <Stats {...props} b={b} />
            {dirty && can && (
                <SaveBar count={changed.length} onDiscard={reset} busy={busy} label={t('Apply')} onSave={() => void s.call('op', 'balancer.apply', { balancer: name, config: JSON.stringify(Object.fromEntries(changed.map((k) => [k, draft[k]]))) })}>
                    {t('Checked before nginx is reloaded: one that is refused changes nothing.')}
                </SaveBar>
            )}
        </div>
    );
}

/** Server → Balancers: nginx spreading a domain or a TCP port over other servers, with health checks, a canary and routes. */
export function ServerBalancers(props: SectionProps) {
    const { s } = props;
    const six = s.state.six ?? {};
    const rows: Record<string, any>[] = six.balancers?.balancers ?? [];
    const can = Boolean(s.data.canManage);
    const [open, setOpen] = useState<string | null>(null);
    const [creating, setCreating] = useState(false);
    const row = rows.find((r) => r.name === open);
    const rowKey = JSON.stringify(row ?? null);

    // Read the balancer again whenever the list says it changed (after an apply, a drain, a check).
    useEffect(() => {
        if (open && row) {
            void s.call('opRead', 'balancer', 'balancer.show', { balancer: open }).then(() => (row.mode === 'http' ? s.call('opRead', 'balancerStats', 'balancer.stats', { balancer: open, lines: 20000 }) : undefined));
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, rowKey]);

    return (
        <SixGate s={s} section="balancers" feature="Balancers">
            {six.balancers &&
                (open && row ? (
                    <BalancerView {...props} name={open} onBack={() => setOpen(null)} />
                ) : (
                    <div className="grid gap-4">
                        <div className="grid grid-cols-2 gap-4 lg:grid-cols-3">
                            <Tile label={t('Balancers')} value={rows.length}>
                                {t(':h HTTP, :t TCP', { h: rows.filter((r) => r.mode === 'http').length, t: rows.filter((r) => r.mode === 'tcp').length })}
                            </Tile>
                            <Tile label={t('Backends serving')} value={`${rows.reduce((n, r) => n + r.serving, 0)}/${rows.reduce((n, r) => n + r.backends, 0)}`}>
                                {t('every balancer')}
                            </Tile>
                            <Tile label={t('Down')} value={rows.reduce((n, r) => n + r.down, 0)} tone={rows.some((r) => r.down > 0) ? 'danger' : undefined}>
                                {t('failing their check')}
                            </Tile>
                        </div>
                        <SixSaid s={s} />
                        <Section
                            flush
                            title={<Title Icon={Gauge}>{t('Balancers')}</Title>}
                            description={t('This server in front of others — Cipi servers with the same app, or any other: one domain over several, a TCP port over several databases.')}
                            actions={
                                can && (
                                    <Button onClick={() => setCreating(true)} disabled={Boolean(s.state.jobRunning)}>
                                        <Plus /> {t('New balancer')}
                                    </Button>
                                )
                            }
                        >
                            {rows.length === 0 ? (
                                <p className="p-5 text-sm text-muted-foreground">{t('None on this server.')}</p>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('Balancer')}</TableHead>
                                            <TableHead className="hidden @2xl:table-cell">{t('Method')}</TableHead>
                                            <TableHead className="hidden @xl:table-cell">{t('Backends')}</TableHead>
                                            <TableHead className="text-right">{t('State')}</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rows.map((r) => (
                                            <TableRow key={r.name}>
                                                <TableCell className="align-top whitespace-normal">
                                                    <button type="button" className="font-medium hover:underline" onClick={() => setOpen(r.name)}>
                                                        {r.name}
                                                    </button>
                                                    <span className="block font-mono text-xs text-muted-foreground [overflow-wrap:anywhere]">{r.mode === 'http' ? r.url : t('TCP port :p', { p: r.port })}</span>
                                                </TableCell>
                                                <TableCell className="hidden align-top text-sm leading-5 @2xl:table-cell">
                                                    {r.method}
                                                    <span className="block text-xs text-muted-foreground">{[r.health ? t('checked') : t('not checked'), r.canary ? t('canary') : null].filter(Boolean).join(' · ')}</span>
                                                </TableCell>
                                                <TableCell className="hidden align-top text-sm leading-5 @xl:table-cell">
                                                    {t(':s of :n serving', { s: r.serving, n: r.backends })}
                                                    {(r.down > 0 || r.drained > 0) && <span className="block text-xs text-muted-foreground">{[r.down > 0 ? tn(r.down, ':count down', ':count down') : null, r.drained > 0 ? tn(r.drained, ':count drained', ':count drained') : null].filter(Boolean).join(' · ')}</span>}
                                                </TableCell>
                                                <TableCell className="text-right align-top">
                                                    <Badge variant={r.maintenance ? 'medium' : r.down > 0 ? 'high' : 'success'}>{r.maintenance ? t('maintenance') : r.down > 0 ? t('degraded') : t('serving')}</Badge>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </Section>
                        {creating && <NewBalancer {...props} onClose={() => setCreating(false)} />}
                    </div>
                ))}
        </SixGate>
    );
}
