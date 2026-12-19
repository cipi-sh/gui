import { Ban, Bot, FlaskConical, Gauge, Plus, ShieldCheck, ShieldOff, Sparkles, X } from 'lucide-react';
import { useState } from 'react';

import { Check, NativeSelect } from '@/components/details';
import { Field, FieldActions, Fields, FormActions, Optional } from '@/components/field';
import { MetricsChart } from '@/components/metrics-chart';
import { Notice } from '@/components/notice';
import { Cards, Section, TableActions } from '@/components/page';
import { Segmented } from '@/components/segmented';
import { SaveBar, SixGate, SlotError, useDraft } from '@/components/six';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { dateTime } from '@/lib/format';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import type { SectionProps } from './types';

type Rate = { path: string; rate: string; method: string; burst: number };
type IpRule = { type: 'allow' | 'deny'; path: string; ips: string[]; except?: string[] };
type Exclusion = { rule: number; path?: string; param?: string };
type Waf = { mode: 'off' | 'detect' | 'block'; paranoia: number; threshold: number; preset: string; body_limit: number; upload_limit: number; oversize: string; exclusions: Exclusion[]; skip: string[] };
type Rules = { rate: Rate[]; ip: IpRule[]; block: string[]; bots: { lists: string[]; custom: string[] }; waf: Waf };
type Draft = { draft: Rules; set: (next: Rules | ((now: Rules) => Rules)) => void };
type Event = { time: string; action: string; ip: string; method: string; uri: string; score?: number; rules: { id: number; msg: string; data?: string }[] };

const Title = ({ Icon, children }: { Icon: typeof ShieldCheck; children: React.ReactNode }) => (
    <span className="flex items-center gap-2">
        <Icon className="size-4 shrink-0 text-muted-foreground" />
        {children}
    </span>
);
const ACTION: Record<string, ['high' | 'medium' | 'muted', string]> = { blocked: ['high', 'blocked'], 'would-block': ['medium', 'would block'], flagged: ['muted', 'flagged'] };
const BOTS: Record<string, [string, string]> = {
    ai: ['AI crawlers', 'GPTBot, ClaudeBot, CCBot and the others that read sites to train models'],
    seo: ['SEO crawlers', 'Ahrefs, Semrush, MJ12 and the like — not the search engines'],
    scanners: ['Scanners', 'sqlmap, nikto, nuclei, wpscan: tools that look for holes'],
    empty: ['No user agent', 'Requests that say nothing about who sends them'],
};
const split = (text: string) =>
    text
        .split(/[\s,]+/)
        .map((part) => part.trim())
        .filter(Boolean);
/** Pick the settings of a WAF out of what the server says of it (its state is the server's, not ours to send back). */
const wafOf = (waf: any): Waf => ({
    mode: waf.mode ?? 'off',
    paranoia: Number(waf.paranoia ?? 1),
    threshold: Number(waf.threshold ?? 5),
    preset: waf.preset ?? '',
    body_limit: Number(waf.body_limit ?? 131072),
    upload_limit: Number(waf.upload_limit ?? 33554432),
    oversize: waf.oversize ?? 'pass',
    exclusions: waf.exclusions ?? [],
    skip: waf.skip ?? [],
});

/** One figure of the last day, with what it counts. */
function Tile({ label, value, tone, children }: { label: string; value: React.ReactNode; tone?: 'danger' | 'warning'; children: React.ReactNode }) {
    return (
        <div className="border bg-card p-4">
            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{label}</p>
            <p className={cn('mt-1 text-2xl font-bold tracking-tight num', tone === 'danger' && 'text-danger', tone === 'warning' && 'text-warning')}>{value}</p>
            <p className="mt-0.5 text-xs leading-relaxed text-muted-foreground">{children}</p>
        </div>
    );
}

/** A list of short values with a way to take each away: paths, addresses, user agents. */
function Chips({ items, onRemove, mono = true, empty }: { items: string[]; onRemove?: (item: string) => void; mono?: boolean; empty: string }) {
    if (items.length === 0) {
        return <p className="text-sm text-muted-foreground">{empty}</p>;
    }

    return (
        <ul className="flex flex-wrap gap-1.5">
            {items.map((item) => (
                <li key={item}>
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

/** A field and its Add button on one line: what is typed joins the list above when it is one or several values. */
function AddLine({ id, placeholder, label, onAdd, disabled }: { id: string; placeholder: string; label: string; onAdd: (values: string[]) => void; disabled?: boolean }) {
    const [text, setText] = useState('');
    const add = () => {
        const values = split(text);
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

function WafCard({ s, draft, set, can }: SectionProps & Draft & { can: boolean }) {
    const live = s.state.six.shield.waf;
    const waf = draft.waf;
    const change = (patch: Partial<Waf>) => set((now) => ({ ...now, waf: { ...now.waf, ...patch } }));
    const [rule, setRule] = useState('');
    const [path, setPath] = useState('');
    const [param, setParam] = useState('');
    const addExclusion = () => {
        if (!/^[1-9][0-9]{2,6}$/.test(rule)) {
            return;
        }
        const exclusion: Exclusion = { rule: Number(rule), ...(path.trim() !== '' ? { path: path.trim() } : {}), ...(param.trim() !== '' ? { param: param.trim() } : {}) };
        change({ exclusions: [...waf.exclusions.filter((e) => JSON.stringify(e) !== JSON.stringify(exclusion)), exclusion] });
        setRule('');
        setPath('');
        setParam('');
    };

    return (
        <Section
            title={<Title Icon={ShieldCheck}>{t('Web application firewall')}</Title>}
            description={t('Every request is read before the app sees it — the address, the headers, the body — and scored against the OWASP Core Rule Set: SQL injection, cross-site scripting, path traversal, command injection, scanners. Detect first, read what it would have stopped, then block.')}
            actions={
                <Badge variant={!live.installed ? 'muted' : !live.running ? 'high' : waf.mode === 'block' ? 'success' : waf.mode === 'detect' ? 'medium' : 'muted'}>
                    {!live.installed ? t('Engine not installed') : !live.running ? t('Engine stopped') : waf.mode === 'block' ? t('Blocking') : waf.mode === 'detect' ? t('Detecting only') : t('Off')}
                </Badge>
            }
        >
            <div className="grid gap-5">
                {!live.installed && (
                    <Notice type="info">
                        {tx('The engine is not on this server yet: it is installed once, from the server’s **Shield** section, and then turned on app by app. What is chosen here is kept, and starts with it.')}
                    </Notice>
                )}
                {live.installed && !live.running && <Notice type="danger">{live.failure === 'closed' ? t('The engine is not running, and this server refuses what it cannot check: the app answers 503 until it is restarted, from the server’s Shield section.') : t('The engine is not running: requests pass unchecked until it is restarted, from the server’s Shield section.')}</Notice>}

                <Field label={t('What it does with an attack')}>
                    <Segmented
                        label={t('What the WAF does')}
                        options={[
                            { value: 'off', label: 'Off' },
                            { value: 'detect', label: 'Detect only', title: t('Nothing is stopped: what would have been is written to the events') },
                            { value: 'block', label: 'Block', title: t('A request at or above the threshold gets a 403') },
                        ]}
                        value={waf.mode}
                        onChange={(mode) => can && change({ mode: mode as Waf['mode'] })}
                        className={cn('w-fit', !can && 'pointer-events-none opacity-70')}
                    />
                </Field>

                <Fields cols="sm:grid-cols-3">
                    <Field label={t('Paranoia')} htmlFor="waf-paranoia" hint={t('How much is looked at. 1 fits almost every site; each level up catches more and flags more that is innocent.')}>
                        <NativeSelect id="waf-paranoia" disabled={!can} value={String(waf.paranoia)} onChange={(e) => change({ paranoia: Number(e.target.value) })}>
                            {[1, 2, 3, 4].map((level) => (
                                <option key={level} value={level}>
                                    {level} {level === 1 ? `— ${t('recommended')}` : ''}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('Threshold')} htmlFor="waf-threshold" hint={t('The score a request is stopped at. A critical rule is worth 5: at 5, one is enough.')}>
                        <Input id="waf-threshold" type="number" min={1} max={100} disabled={!can} value={waf.threshold} onChange={(e) => change({ threshold: Number(e.target.value) })} />
                    </Field>
                    <Field label={t('Ready-made exclusions')} htmlFor="waf-preset" hint={t('For an app the rules are known to misread.')}>
                        <NativeSelect id="waf-preset" disabled={!can} value={waf.preset} onChange={(e) => change({ preset: e.target.value })}>
                            <option value="">{t('None')}</option>
                            <option value="wordpress">WordPress</option>
                        </NativeSelect>
                    </Field>
                </Fields>

                <div className="grid gap-2">
                    <p className="text-sm font-medium">
                        {t('Paths it does not read')} <span className="font-normal text-muted-foreground">— {t('a webhook with a signed body, an upload it would only slow down')}</span>
                    </p>
                    <Chips items={waf.skip} empty={t('It reads every path.')} onRemove={can ? (item) => change({ skip: waf.skip.filter((p) => p !== item) }) : undefined} />
                    <p className="text-xs text-muted-foreground">{tx('Never read, on every app: :paths.', { paths: <span className="font-mono">{(live.always_skipped ?? []).join(' ')}</span> })}</p>
                    {can && <AddLine id="waf-skip" label={t('A path the WAF does not read')} placeholder="/webhooks/stripe" onAdd={(values) => change({ skip: [...new Set([...waf.skip, ...values])] })} />}
                </div>

                <div className="grid gap-2">
                    <p className="text-sm font-medium">
                        {t('Rules turned off')} <span className="font-normal text-muted-foreground">— {t('one that fires on what is not an attack, where it does')}</span>
                    </p>
                    {waf.exclusions.length === 0 ? (
                        <p className="text-sm text-muted-foreground">{t('None of its own. An event below has a button for it.')}</p>
                    ) : (
                        <ul className="divide-y border">
                            {waf.exclusions.map((exclusion) => (
                                <li key={JSON.stringify(exclusion)} className="flex min-h-11 items-center justify-between gap-3 px-3 py-1 text-sm">
                                    <span className="min-w-0">
                                        <span className="font-mono font-medium">{exclusion.rule}</span>{' '}
                                        <span className="text-muted-foreground">
                                            {exclusion.path ? tx('under :path', { path: <span className="font-mono text-foreground">{exclusion.path}</span> }) : t('everywhere')}
                                            {exclusion.param && <> · {tx('field :param', { param: <span className="font-mono text-foreground">{exclusion.param}</span> })}</>}
                                        </span>
                                    </span>
                                    {can && (
                                        <Button variant="ghost" size="sm" className="-mr-2.5 text-danger" onClick={() => change({ exclusions: waf.exclusions.filter((e) => e !== exclusion) })}>
                                            {t('Remove')}
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {can && (
                        <Fields cols="grid-cols-2 sm:grid-cols-[7rem_minmax(0,1fr)_minmax(0,1fr)_auto]">
                            <Field label={t('Rule')} htmlFor="waf-ex-rule">
                                <Input id="waf-ex-rule" className="font-mono" inputMode="numeric" placeholder="942100" value={rule} onChange={(e) => setRule(e.target.value)} />
                            </Field>
                            <Field
                                label={
                                    <>
                                        {t('Under')} <Optional />
                                    </>
                                }
                                htmlFor="waf-ex-path"
                            >
                                <Input id="waf-ex-path" className="font-mono" placeholder="/admin/*" value={path} onChange={(e) => setPath(e.target.value)} />
                            </Field>
                            <Field
                                label={
                                    <>
                                        {t('Field')} <Optional />
                                    </>
                                }
                                htmlFor="waf-ex-param"
                            >
                                <Input id="waf-ex-param" className="font-mono" placeholder="content" value={param} onChange={(e) => setParam(e.target.value)} />
                            </Field>
                            <FieldActions>
                                <Button type="button" variant="outline" onClick={addExclusion} disabled={!/^[1-9][0-9]{2,6}$/.test(rule)}>
                                    <Plus /> {t('Add')}
                                </Button>
                            </FieldActions>
                        </Fields>
                    )}
                </div>
            </div>
        </Section>
    );
}

/** Ask the engine about a request without sending it to the app. */
function TestCard({ s }: SectionProps) {
    const live = s.state.six.shield.waf;
    const result = s.state.six.wafTest;
    const [path, setPath] = useState("/?id=1' OR '1'='1");
    const [method, setMethod] = useState('GET');
    const [data, setData] = useState('');
    const usable = live.installed && live.running && live.mode !== 'off';
    const verdict = !result ? null : result.blocked ? (['high', 'Blocked'] as const) : result.would_block ? (['medium', 'Would be blocked'] as const) : (['success', 'Passes'] as const);

    return (
        <Section title={<Title Icon={FlaskConical}>{t('Try a request')}</Title>} description={t('The engine reads it as it would a visitor’s. Nothing reaches the app.')}>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('op', 'waf.test', { path, method, ...(data !== '' ? { data } : {}) }, 'wafTest');
                }}
            >
                <Fields cols="grid-cols-[6.5rem_minmax(0,1fr)]">
                    <Field label={t('Method')} htmlFor="waf-test-method">
                        <NativeSelect id="waf-test-method" value={method} onChange={(e) => setMethod(e.target.value)}>
                            {['GET', 'POST', 'PUT', 'PATCH', 'DELETE'].map((m) => (
                                <option key={m}>{m}</option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('Path and query')} htmlFor="waf-test-path">
                        <Input id="waf-test-path" className="font-mono" autoComplete="off" spellCheck={false} value={path} onChange={(e) => setPath(e.target.value)} />
                    </Field>
                </Fields>
                {method !== 'GET' && (
                    <Field
                        label={
                            <>
                                {t('Body')} <Optional />
                            </>
                        }
                        htmlFor="waf-test-data"
                    >
                        <Input id="waf-test-data" className="font-mono" autoComplete="off" spellCheck={false} placeholder="name=a&message=<script>alert(1)</script>" value={data} onChange={(e) => setData(e.target.value)} />
                    </Field>
                )}
                <FormActions>
                    <Button type="submit" variant="outline" disabled={!usable || s.isBusy('op') || !path.startsWith('/')}>
                        <FlaskConical /> {t('Try it')}
                    </Button>
                </FormActions>
                {!usable && <p className="text-xs text-muted-foreground">{t('The WAF of this app has to be on — detecting is enough — and the engine running.')}</p>}
                <SlotError s={s} slot="wafTest" />
                {verdict && (
                    <div className="grid gap-2 border bg-muted/40 p-3 text-sm" aria-live="polite">
                        <p className="flex flex-wrap items-center gap-2">
                            <Badge variant={verdict[0]}>{t(verdict[1])}</Badge>
                            <span className="text-muted-foreground">
                                {t('score :score, threshold :threshold', { score: result.score, threshold: result.threshold })} · {result.ms} ms
                            </span>
                        </p>
                        {(result.rules ?? []).length === 0 ? (
                            <p className="text-muted-foreground">{t('No rule fired.')}</p>
                        ) : (
                            <ul className="grid gap-1.5">
                                {(result.rules as Event['rules']).map((fired) => (
                                    <li key={fired.id} className="text-xs leading-relaxed">
                                        <span className="font-mono font-medium">{fired.id}</span> {fired.msg}
                                        {fired.data ? <span className="block font-mono text-muted-foreground [overflow-wrap:anywhere]">{fired.data}</span> : null}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {result.would_block && !result.blocked && <p className="text-xs text-muted-foreground">{t('The WAF of this app only detects: the request would have passed.')}</p>}
                    </div>
                )}
            </form>
        </Section>
    );
}

function RateLimits({ draft, set, can, max }: Draft & { can: boolean; max: number }) {
    const [path, setPath] = useState('');
    const [count, setCount] = useState('10');
    const [per, setPer] = useState('m');
    const [method, setMethod] = useState('ANY');
    const [burst, setBurst] = useState('5');
    const full = draft.rate.length >= max;
    const add = () => {
        if (!path.startsWith('/') || !/^[1-9][0-9]{0,4}$/.test(count)) {
            return;
        }
        set((now) => ({ ...now, rate: [...now.rate.filter((r) => r.path !== path), { path, rate: `${count}r/${per}`, method, burst: Number(burst) || 0 }] }));
        setPath('');
    };

    return (
        <Section
            flush
            title={<Title Icon={Gauge}>{t('Rate limits')}</Title>}
            description={t('How many requests one address may send to a path. More than that gets a 429 — a login form that is being guessed at, an API that is being drained.')}
            actions={
                <Badge variant="muted" className="num">
                    {draft.rate.length} / {max}
                </Badge>
            }
        >
            {draft.rate.length > 0 && (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Path')}</TableHead>
                            <TableHead>{t('Limit')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">{t('Method')}</TableHead>
                            <TableHead className="hidden @2xl:table-cell" title={t('How many may arrive at once before the limit applies')}>
                                {t('Burst')}
                            </TableHead>
                            {can && <TableHead className="text-right">{t('Actions')}</TableHead>}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {draft.rate.map((rate) => {
                            const [n, unit] = rate.rate.split('r/');

                            return (
                                <TableRow key={rate.path}>
                                    <TableCell className="font-mono text-[0.8125rem] font-medium whitespace-normal [overflow-wrap:anywhere]">
                                        {rate.path}
                                        <span className="block font-sans text-xs font-normal text-muted-foreground @xl:hidden">{rate.method === 'ANY' ? t('every method') : rate.method}</span>
                                    </TableCell>
                                    <TableCell className="text-sm">{unit === 's' ? tn(Number(n), ':count a second', ':count a second') : tn(Number(n), ':count a minute', ':count a minute')}</TableCell>
                                    <TableCell className="hidden text-sm @xl:table-cell">{rate.method === 'ANY' ? <span className="text-muted-foreground">{t('every method')}</span> : <Badge variant="muted">{rate.method}</Badge>}</TableCell>
                                    <TableCell className="hidden text-sm num @2xl:table-cell">{rate.burst}</TableCell>
                                    {can && (
                                        <TableCell>
                                            <TableActions>
                                                <Button variant="ghost" size="sm" className="text-danger" onClick={() => set((now) => ({ ...now, rate: now.rate.filter((r) => r.path !== rate.path) }))}>
                                                    {t('Remove')}
                                                </Button>
                                            </TableActions>
                                        </TableCell>
                                    )}
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            )}
            {draft.rate.length === 0 && <p className="px-5 pt-4 text-sm text-muted-foreground">{t('No limit: every address may ask as often as it likes.')}</p>}
            {can && (
                <div className={cn('p-5', draft.rate.length > 0 && 'border-t')}>
                    <Fields cols="grid-cols-2 @2xl:grid-cols-[minmax(0,1fr)_5.5rem_8.5rem_8rem_5rem_auto]">
                        <Field label={t('Path')} htmlFor="rate-path" className="col-span-2 @2xl:col-span-1">
                            <Input id="rate-path" className="font-mono" autoComplete="off" spellCheck={false} placeholder="/login  ·  /api/*" value={path} onChange={(e) => setPath(e.target.value)} />
                        </Field>
                        <Field label={t('Requests')} htmlFor="rate-count">
                            <Input id="rate-count" type="number" min={1} max={99999} value={count} onChange={(e) => setCount(e.target.value)} />
                        </Field>
                        <Field label={t('Every')} htmlFor="rate-per">
                            <NativeSelect id="rate-per" value={per} onChange={(e) => setPer(e.target.value)}>
                                <option value="m">{t('minute')}</option>
                                <option value="s">{t('second')}</option>
                            </NativeSelect>
                        </Field>
                        <Field label={t('Method')} htmlFor="rate-method">
                            <NativeSelect id="rate-method" value={method} onChange={(e) => setMethod(e.target.value)}>
                                <option value="ANY">{t('Every')}</option>
                                {['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD'].map((m) => (
                                    <option key={m}>{m}</option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field label={t('Burst')} htmlFor="rate-burst">
                            <Input id="rate-burst" type="number" min={0} max={9999} value={burst} onChange={(e) => setBurst(e.target.value)} />
                        </Field>
                        <FieldActions className="col-span-2 @2xl:col-span-1">
                            <Button type="button" variant="outline" onClick={add} disabled={full || !path.startsWith('/')}>
                                <Plus /> {t('Add limit')}
                            </Button>
                        </FieldActions>
                    </Fields>
                </div>
            )}
        </Section>
    );
}

function IpRules({ draft, set, can, max }: Draft & { can: boolean; max: number }) {
    const [type, setType] = useState<'allow' | 'deny'>('deny');
    const [path, setPath] = useState('/*');
    const [ips, setIps] = useState('');
    const [except, setExcept] = useState('');
    const add = () => {
        const list = split(ips);
        if (list.length === 0 || !path.startsWith('/')) {
            return;
        }
        set((now) => {
            const same = now.ip.find((rule) => rule.type === type && rule.path === path);
            const rest = now.ip.filter((rule) => rule !== same);
            const rule: IpRule = type === 'allow' ? { type, path, ips: list, except: split(except) } : { type, path, ips: [...new Set([...(same?.ips ?? []), ...list])] };

            return { ...now, ip: [...rest, rule] };
        });
        setIps('');
        setExcept('');
    };

    return (
        <Section
            flush
            title={<Title Icon={Ban}>{t('IP rules')}</Title>}
            description={t('A part of the app only some addresses may open — an admin area for the office — or addresses that get nothing at all. Everyone else gets a 403.')}
            actions={
                <Badge variant="muted" className="num">
                    {draft.ip.length} / {max}
                </Badge>
            }
        >
            {draft.ip.length === 0 ? (
                <p className="px-5 pt-4 text-sm text-muted-foreground">{t('No rule: every address reaches every path.')}</p>
            ) : (
                <ul className="divide-y">
                    {draft.ip.map((rule) => (
                        <li key={`${rule.type}-${rule.path}`} className="flex items-start justify-between gap-3 px-5 py-3">
                            <div className="grid min-w-0 gap-1.5">
                                <p className="flex flex-wrap items-center gap-2 text-sm">
                                    <Badge variant={rule.type === 'allow' ? 'success' : 'high'}>{rule.type === 'allow' ? t('only') : t('refused')}</Badge>
                                    <span className="font-mono font-medium [overflow-wrap:anywhere]">{rule.path}</span>
                                    <span className="text-muted-foreground">{rule.type === 'allow' ? t('answers these addresses only') : t('does not answer these addresses')}</span>
                                </p>
                                <Chips
                                    items={rule.ips}
                                    empty="—"
                                    onRemove={can && rule.ips.length > 1 ? (ip) => set((now) => ({ ...now, ip: now.ip.map((r) => (r === rule ? { ...r, ips: r.ips.filter((x) => x !== ip) } : r)) })) : undefined}
                                />
                                {(rule.except ?? []).length > 0 && <p className="text-xs text-muted-foreground">{tx('Open to everyone all the same: :paths', { paths: <span className="font-mono">{(rule.except ?? []).join(' ')}</span> })}</p>}
                            </div>
                            {can && (
                                <Button variant="ghost" size="sm" className="-mr-3 shrink-0 text-danger" onClick={() => set((now) => ({ ...now, ip: now.ip.filter((r) => r !== rule) }))}>
                                    {t('Remove')}
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {can && (
                <div className={cn('grid gap-3 p-5', draft.ip.length > 0 && 'border-t')}>
                    <Fields cols="grid-cols-2 @2xl:grid-cols-[11rem_minmax(0,1fr)_minmax(0,2fr)_auto]">
                        <Field label={t('Rule')} htmlFor="ip-type">
                            <NativeSelect id="ip-type" value={type} onChange={(e) => setType(e.target.value as 'allow' | 'deny')}>
                                <option value="deny">{t('Refuse addresses')}</option>
                                <option value="allow">{t('Only these addresses')}</option>
                            </NativeSelect>
                        </Field>
                        <Field label={t('On')} htmlFor="ip-path">
                            <Input id="ip-path" className="font-mono" autoComplete="off" spellCheck={false} placeholder="/admin/*" value={path} onChange={(e) => setPath(e.target.value)} />
                        </Field>
                        <Field label={t('Addresses or networks')} htmlFor="ip-ips" className="col-span-2 @2xl:col-span-1">
                            <Input id="ip-ips" className="font-mono" autoComplete="off" spellCheck={false} placeholder="203.0.113.7, 198.51.100.0/24" value={ips} onChange={(e) => setIps(e.target.value)} />
                        </Field>
                        <FieldActions className="col-span-2 @2xl:col-span-1">
                            <Button type="button" variant="outline" onClick={add} disabled={draft.ip.length >= max || split(ips).length === 0}>
                                <Plus /> {t('Add rule')}
                            </Button>
                        </FieldActions>
                    </Fields>
                    {type === 'allow' && (
                        <Field
                            label={
                                <>
                                    {t('Open to everyone all the same')} <Optional />
                                </>
                            }
                            htmlFor="ip-except"
                            hint={path === '/*' ? t('The whole app: certificates keep renewing, but a Git webhook comes from your provider’s addresses — leave /cipi/* open for it.') : undefined}
                        >
                            <Input id="ip-except" className="font-mono" autoComplete="off" spellCheck={false} placeholder="/admin/health, /cipi/*" value={except} onChange={(e) => setExcept(e.target.value)} />
                        </Field>
                    )}
                </div>
            )}
        </Section>
    );
}

function Activity({ s, can, exclude }: SectionProps & { can: boolean; exclude: (rule: number, path: string) => void }) {
    const st = s.state;
    const top = st.six.wafTop ?? null;
    const events: Event[] = st.six.wafEvents?.events ?? [];
    const [range, setRange] = useState('24h');
    const [action, setAction] = useState('');
    const [shown, setShown] = useState(20);
    const hours: { hour: string; blocked: number; other: number }[] = top?.hours ?? [];
    const points = (key: 'blocked' | 'other') => hours.map((h) => [Math.floor(Date.parse(h.hour) / 1000), h[key]] as [number, number]);
    const lists: [string, { name: string; count: number }[]][] = top
        ? [
              ['Rules', (top.rules ?? []).map((r: any) => ({ name: `${r.id} ${r.msg}`, count: r.count }))],
              ['Addresses', (top.ips ?? []).map((r: any) => ({ name: r.ip, count: r.count }))],
              ['Paths', (top.paths ?? []).map((r: any) => ({ name: r.path, count: r.count }))],
          ]
        : [];

    return (
        <>
            <Section
                title={t('What it saw')}
                description={t('The requests the WAF scored: stopped, would have been stopped (detecting), or flagged below the threshold.')}
                actions={
                    <Segmented
                        label={t('Period')}
                        options={['1h', '24h', '7d', '30d'].map((value) => ({ value, label: value }))}
                        value={range}
                        onChange={(next) => {
                            setRange(next);
                            void s.call('opRead', 'wafTop', 'waf.top', { range: next });
                        }}
                    />
                }
            >
                <SlotError s={s} slot="wafTop" />
                {top && top.total === 0 ? (
                    <p className="text-sm text-muted-foreground">{t('Nothing in this period.')}</p>
                ) : (
                    top && (
                        <div className="grid gap-5">
                            <MetricsChart
                                title={t('Requests the WAF scored, hour by hour')}
                                config={{
                                    unit: '',
                                    whole: true,
                                    stacked: true,
                                    legend: true,
                                    barSize: 12,
                                    series: [
                                        { name: 'Blocked', color: 'danger', kind: 'bar', points: points('blocked') },
                                        { name: 'Not blocked', color: 'warn', kind: 'bar', points: points('other') },
                                    ],
                                }}
                            />
                            <div className="grid gap-x-8 gap-y-5 @3xl:grid-cols-3">
                                {lists.map(([name, rows]) => (
                                    <div key={name} className="min-w-0">
                                        <p className="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">{t(name)}</p>
                                        {/* Every row one height, whatever its face: the three lists read across. */}
                                        <ol className="grid text-sm">
                                            {rows.slice(0, 6).map((row) => (
                                                <li key={row.name} className="flex h-7 items-center justify-between gap-3">
                                                    <span className={cn('min-w-0 truncate', name !== 'Rules' && 'font-mono text-[0.8125rem]')} title={row.name}>
                                                        {row.name}
                                                    </span>
                                                    <span className="shrink-0 text-muted-foreground num">{row.count}</span>
                                                </li>
                                            ))}
                                        </ol>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )
                )}
            </Section>

            <Section
                flush
                title={t('Events')}
                description={t('The newest first, with the rules that fired. A rule that fires on what is not an attack can be turned off for that path.')}
                actions={
                    <Segmented
                        label={t('Which events')}
                        options={[
                            { value: '', label: 'All' },
                            { value: 'blocked', label: 'Blocked' },
                            { value: 'would-block', label: 'Would block' },
                            { value: 'flagged', label: 'Flagged' },
                        ]}
                        value={action}
                        onChange={(next) => {
                            setAction(next);
                            void s.call('opRead', 'wafEvents', 'waf.events', { limit: 50, ...(next !== '' ? { action: next } : {}) });
                        }}
                    />
                }
            >
                <SlotError s={s} slot="wafEvents" />
                {events.length === 0 ? (
                    <p className="p-5 text-sm text-muted-foreground">{t('No events.')}</p>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('When')}</TableHead>
                                <TableHead className="hidden @2xl:table-cell">{t('From')}</TableHead>
                                <TableHead>{t('Request')}</TableHead>
                                {can && <TableHead className="hidden text-right @xl:table-cell">{t('Actions')}</TableHead>}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {events.slice(0, shown).map((event, i) => {
                                const [tone, label] = ACTION[event.action] ?? ['muted', event.action];
                                const first = event.rules[0];
                                const path = event.uri.split('?')[0];

                                return (
                                    <TableRow key={`${event.time}-${i}`}>
                                        <TableCell className="align-top">
                                            <span className="block font-mono text-xs leading-5 whitespace-nowrap @max-xl:whitespace-normal" title={event.time}>
                                                {dateTime(event.time, undefined, true)}
                                            </span>
                                            <Badge variant={tone} className="mt-1">
                                                {t(label)}
                                            </Badge>
                                            <span className="mt-1 block font-mono text-xs text-muted-foreground @2xl:hidden">{event.ip}</span>
                                        </TableCell>
                                        <TableCell className="hidden align-top font-mono text-xs leading-5 @2xl:table-cell">{event.ip}</TableCell>
                                        <TableCell className="align-top whitespace-normal">
                                            <span className="block font-mono text-xs leading-5 [overflow-wrap:anywhere]">
                                                <span className="font-medium">{event.method}</span> {event.uri}
                                            </span>
                                            <ul className="mt-1 grid gap-0.5 text-xs text-muted-foreground">
                                                {event.rules.map((fired) => (
                                                    <li key={fired.id}>
                                                        <span className="font-mono text-foreground/80">{fired.id}</span> {fired.msg}
                                                    </li>
                                                ))}
                                            </ul>
                                        </TableCell>
                                        {can && (
                                            <TableCell className="hidden align-top @xl:table-cell">
                                                {first && (
                                                    <TableActions>
                                                        <Button variant="ghost" size="sm" title={t('Turn rule :rule off under :path', { rule: first.id, path })} onClick={() => exclude(first.id, path)}>
                                                            {t('Not an attack')}
                                                        </Button>
                                                    </TableActions>
                                                )}
                                            </TableCell>
                                        )}
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                )}
                {events.length > shown && (
                    <div className="border-t px-5 py-3">
                        <Button variant="outline" size="sm" onClick={() => setShown(shown + 30)}>
                            {t('Show older events')}
                        </Button>
                    </div>
                )}
            </Section>
        </>
    );
}

/** App → Shield: rate limits, IP rules, blocked paths, bots and the WAF of this app — edited here, applied at once. */
function ShieldBody({ s, ask }: SectionProps) {
    const st = s.state;
    const live = st.six.shield;
    const can = Boolean(st.can?.edit);
    const seesLogs = Boolean(st.can?.logs);
    const source: Rules = { rate: live.rate ?? [], ip: live.ip ?? [], block: live.block ?? [], bots: { lists: live.bots?.lists ?? [], custom: live.bots?.custom ?? [] }, waf: wafOf(live.waf ?? {}) };
    const { draft, set, dirty, reset } = useDraft<Rules>(source);
    const limits = live.limits ?? { rate: 40, ip: 40, block: 100, bots: 50 };
    const day = live.waf?.last_24h ?? { blocked: 0, would_block: 0, flagged: 0 };
    const nothing = !live.active && live.waf?.mode === 'off';
    // Only what was touched is sent: a part left out stays as the server has it.
    const changed = (['rate', 'ip', 'block', 'bots', 'waf'] as const).filter((part) => JSON.stringify(draft[part]) !== JSON.stringify(source[part]));
    const apply = () => void s.call('op', 'shield.apply', { rules: JSON.stringify(Object.fromEntries(changed.map((part) => [part, draft[part]]))) });
    const rules = draft.rate.length + draft.ip.length + draft.block.length + draft.bots.lists.length + draft.bots.custom.length;

    return (
        <div className="grid gap-4">
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <Tile label={t('Rules')} value={rules}>
                    {t('Rate limits, IP rules, blocked paths and bots that nginx applies before PHP runs')}
                </Tile>
                <Tile label={t('Blocked, 24h')} value={day.blocked} tone={day.blocked > 0 ? 'danger' : undefined}>
                    {t('Requests the WAF stopped with a 403')}
                </Tile>
                <Tile label={t('Would block, 24h')} value={day.would_block} tone={day.would_block > 0 ? 'warning' : undefined}>
                    {t('Seen while only detecting: blocking would have stopped them')}
                </Tile>
                <Tile label={t('Flagged, 24h')} value={day.flagged}>
                    {t('Below the threshold: let through, written down')}
                </Tile>
            </div>

            {nothing && can && (
                <Notice
                    type="info"
                    title={t('Nothing protects this app yet')}
                    actions={
                        <Button size="sm" disabled={Boolean(st.jobRunning)} onClick={() => ask({ title: t('Give this app a sensible start?'), body: t('Rate limits on its login forms, the user agents of scanners refused, and the WAF detecting only when the engine is installed. Every one of them can be changed afterwards.'), confirm: t('Harden'), run: () => void s.call('op', 'shield.harden') })}>
                            <Sparkles /> {t('Harden')}
                        </Button>
                    }
                >
                    {t('A sensible start in one step: rate limits on the login forms, scanners refused, and the WAF detecting only. Nothing a visitor would notice.')}
                </Notice>
            )}

            <Cards cols="lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <WafCard s={s} ask={ask} draft={draft} set={set} can={can} />
                <TestCard s={s} ask={ask} />
            </Cards>

            <RateLimits draft={draft} set={set} can={can} max={limits.rate} />
            <IpRules draft={draft} set={set} can={can} max={limits.ip} />

            <Cards cols={2}>
                <Section
                    title={<Title Icon={ShieldOff}>{t('Blocked paths')}</Title>}
                    description={t('Paths nobody should ask for: nginx answers 404 without running anything.')}
                    actions={
                        <Badge variant="muted" className="num">
                            {draft.block.length} / {limits.block}
                        </Badge>
                    }
                >
                    <div className="grid gap-3">
                        <Chips items={draft.block} empty={t('No path is blocked.')} onRemove={can ? (item) => set((now) => ({ ...now, block: now.block.filter((p) => p !== item) })) : undefined} />
                        {can && <AddLine id="block-path" label={t('A path to block')} placeholder="/.env  /.git/*  /backup.sql" onAdd={(values) => set((now) => ({ ...now, block: [...new Set([...now.block, ...values.filter((v) => v.startsWith('/'))])] }))} />}
                    </div>
                </Section>
                <Section
                    title={<Title Icon={Bot}>{t('Bots')}</Title>}
                    description={t('Refused by what they say they are — their user agent. A bot that lies about it is the WAF’s and the rate limits’ work.')}
                    actions={
                        <Badge variant="muted" className="num">
                            {draft.bots.lists.length + draft.bots.custom.length} / {limits.bots}
                        </Badge>
                    }
                >
                    <div className="grid gap-4">
                        <div className="grid gap-2.5">
                            {((live.bot_lists ?? Object.keys(BOTS)) as string[]).map((list) => (
                                <Check
                                    key={list}
                                    disabled={!can}
                                    checked={draft.bots.lists.includes(list)}
                                    onCheckedChange={(on) => set((now) => ({ ...now, bots: { ...now.bots, lists: on === true ? [...new Set([...now.bots.lists, list])] : now.bots.lists.filter((l) => l !== list) } }))}
                                >
                                    <span className="block font-medium">{t(BOTS[list]?.[0] ?? list)}</span>
                                    <span className="block text-xs leading-relaxed text-muted-foreground">{t(BOTS[list]?.[1] ?? '')}</span>
                                </Check>
                            ))}
                        </div>
                        <div className="grid gap-2">
                            <p className="text-sm font-medium">{t('Others, by a word of their user agent')}</p>
                            <Chips items={draft.bots.custom} empty={t('None.')} onRemove={can ? (item) => set((now) => ({ ...now, bots: { ...now.bots, custom: now.bots.custom.filter((b) => b !== item) } })) : undefined} />
                            {can && <AddLine id="bot-custom" label={t('A word of a user agent')} placeholder="SemrushBot" onAdd={(values) => set((now) => ({ ...now, bots: { ...now.bots, custom: [...new Set([...now.bots.custom, ...values])] } }))} />}
                        </div>
                    </div>
                </Section>
            </Cards>

            {seesLogs && live.waf?.installed && live.waf?.mode !== 'off' && (
                <Activity
                    s={s}
                    ask={ask}
                    can={can}
                    exclude={(rule, path) =>
                        set((now) => {
                            const exclusion = { rule, path };

                            return { ...now, waf: { ...now.waf, exclusions: [...now.waf.exclusions.filter((e) => JSON.stringify(e) !== JSON.stringify(exclusion)), exclusion] } };
                        })
                    }
                />
            )}

            {can && !nothing && !dirty && (
                <div>
                    <Button variant="outline" className="text-danger" disabled={Boolean(st.jobRunning)} onClick={() => ask({ title: t('Turn Shield off for this app?'), body: t('Its rate limits, IP rules, blocked paths and bots are removed and the WAF is turned off. The WAF’s exclusions are kept for the day it is turned on again.'), confirm: t('Turn Shield off'), danger: true, run: () => void s.call('op', 'shield.off') })}>
                        <ShieldOff /> {t('Turn Shield off')}
                    </Button>
                </div>
            )}

            {dirty && can && (
                <SaveBar count={changed.length} onDiscard={reset} onSave={apply} busy={Boolean(st.jobRunning)} label={t('Apply to the app')}>
                    {tServer('nginx is tested first: refused, nothing changes.')}
                </SaveBar>
            )}
        </div>
    );
}

export function Shield(props: SectionProps) {
    return (
        <SixGate s={props.s} section="shield" feature="Shield">
            {props.s.state.six?.shield && <ShieldBody {...props} />}
        </SixGate>
    );
}
