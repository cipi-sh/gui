import { ArrowDownRight, ArrowUpRight, CalendarRange, Globe2, MonitorSmartphone, Route, Settings2, Share2, Signal, Users } from 'lucide-react';
import { useState } from 'react';

import { Check, NativeSelect } from '@/components/details';
import { Field, Fields, FormActions } from '@/components/field';
import { MetricsChart } from '@/components/metrics-chart';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Cards, Empty, Section } from '@/components/page';
import { Segmented } from '@/components/segmented';
import { SixGate, SixSaid, SlotError, Tile, Title } from '@/components/six';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ago, bytes, number } from '@/lib/format';
import { locale, t, tn } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import type { SectionProps } from './types';

type Row = { key: string; requests: number; bytes: number };
const RANGES = [
    { value: 'today', label: 'Today' },
    { value: 'yesterday', label: 'Yesterday' },
    { value: '7d', label: '7 days' },
    { value: '30d', label: '30 days' },
    { value: '90d', label: '90 days' },
    { value: '12m', label: '12 months' },
    { value: '24m', label: '24 months' },
];

/** How much a number moved since the period before, as a sign and a share. */
function Change({ now, before, better = 'up' }: { now: number; before: number | null | undefined; better?: 'up' | 'down' }) {
    if (before === null || before === undefined || before === 0) {
        return null;
    }
    const share = (now - before) / before;
    if (Math.abs(share) < 0.005) {
        return <span className="text-muted-foreground">{t('as before')}</span>;
    }
    const up = share > 0;
    const good = up === (better === 'up');
    const Arrow = up ? ArrowUpRight : ArrowDownRight;

    return (
        <span className={cn('inline-flex items-center gap-0.5 font-medium', good ? 'text-signal' : 'text-danger')} title={t('The period before: :n', { n: number(before) })}>
            <Arrow className="size-3.5" aria-hidden="true" />
            {`${up ? '+' : '−'}${Math.round(Math.abs(share) * 100)}%`}
        </span>
    );
}

/** A share as people read it: 52%, 4.5%, <0.1% — never 0.0% for something that happened. */
const pct = (n: number, all: number) => {
    const share = (n / all) * 100;

    return n === 0 ? '0%' : share < 0.1 ? '<0.1%' : `${share.toFixed(share >= 10 ? 0 : 1)}%`;
};

const countryName = (code: string) => {
    if (code === '--' || code === '') {
        return t('Not known');
    }
    try {
        return new Intl.DisplayNames([locale(), 'en'], { type: 'region' }).of(code.toUpperCase()) ?? code;
    } catch {
        return code;
    }
};
const flag = (code: string) => (/^[A-Z]{2}$/i.test(code) ? String.fromCodePoint(...[...code.toUpperCase()].map((c) => 0x1f1a5 + c.charCodeAt(0))) : '·');

/** The first ones of a kind — paths, countries, browsers — each with its share as a bar behind it. */
function TopList({ title, Icon, rows, total, render, mono, empty, description }: { title: string; Icon: typeof Globe2; rows: Row[]; total: number; render?: (key: string) => React.ReactNode; mono?: boolean; empty: string; description?: string }) {
    const most = Math.max(1, ...rows.map((row) => row.requests));

    return (
        <Section flush title={<Title Icon={Icon}>{title}</Title>} description={description}>
            {rows.length === 0 ? (
                <p className="p-5 text-sm text-muted-foreground">{empty}</p>
            ) : (
                <ol className="grid gap-px px-5 py-4">
                    {rows.map((row) => (
                        <li key={row.key} className="relative grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 px-2 py-1.5 text-sm">
                            <span aria-hidden="true" className="absolute inset-y-0 left-0 bg-muted" style={{ width: `${(row.requests / most) * 100}%` }} />
                            <span className={cn('relative min-w-0 truncate', mono && 'font-mono text-[0.8125rem]')} title={row.key}>
                                {render ? render(row.key) : row.key}
                            </span>
                            <span className="relative text-right num">
                                {number(row.requests)} <span className="inline-block w-10 text-xs text-muted-foreground">{total > 0 ? pct(row.requests, total) : ''}</span>
                            </span>
                        </li>
                    ))}
                </ol>
            )}
        </Section>
    );
}

/** The answers by class — 2xx to 5xx — as one bar, and the codes under it. */
function Statuses({ totals, codes }: { totals: Record<string, number>; codes: Row[] }) {
    const parts = [
        { key: 's2xx', name: '2xx', tone: 'bg-signal' },
        { key: 's3xx', name: '3xx', tone: 'bg-[var(--series-2)]' },
        { key: 's4xx', name: '4xx', tone: 'bg-warning' },
        { key: 's5xx', name: '5xx', tone: 'bg-danger' },
    ];
    const all = parts.reduce((n, part) => n + (totals[part.key] ?? 0), 0);

    return (
        <Section title={<Title Icon={Signal}>{t('Answers')}</Title>} description={t('What the app answered: all went well (2xx), sent elsewhere (3xx), refused or not found (4xx), failed (5xx).')}>
            <div className="grid gap-4">
                <div className="flex h-3 w-full gap-0.5 overflow-hidden" role="img" aria-label={parts.map((part) => `${part.name} ${number(totals[part.key] ?? 0)}`).join(', ')}>
                    {parts.map((part) => (totals[part.key] ?? 0) > 0 && <span key={part.key} className={cn(part.tone, 'min-w-0.5')} style={{ flexGrow: totals[part.key] }} />)}
                </div>
                <dl className="grid grid-cols-2 gap-x-6 gap-y-2 text-sm @xl:grid-cols-4">
                    {parts.map((part) => (
                        <div key={part.key} className="flex items-center gap-2">
                            <span aria-hidden="true" className={cn('size-2.5 shrink-0', part.tone)} />
                            <dt className="font-mono">{part.name}</dt>
                            <dd className="ml-auto text-right num @xl:ml-0">
                                {number(totals[part.key] ?? 0)} <span className="text-xs text-muted-foreground">{all > 0 ? pct(totals[part.key] ?? 0, all) : ''}</span>
                            </dd>
                        </div>
                    ))}
                </dl>
                {codes.length > 0 && (
                    <ul className="flex flex-wrap gap-1.5 border-t pt-4">
                        {codes.map((code) => (
                            <li key={code.key}>
                                <Badge variant={code.key.startsWith('5') ? 'high' : code.key.startsWith('4') ? 'medium' : 'muted'} className="gap-1.5 font-mono">
                                    {code.key} <span className="font-sans font-normal num opacity-80">{number(code.requests)}</span>
                                </Badge>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </Section>
    );
}

/** How long it is kept, and what of a visitor is kept: the same form turns it on and changes it. */
function Settings({ s, ask, row, on }: SectionProps & { row: Record<string, any> | null; on: boolean }) {
    const can = Boolean(s.state.can?.edit);
    const [form, setForm] = useState({ retention: String(row?.retention_months ?? 24), ip_days: String(row?.ip_days ?? 30), returning_days: String(row?.returning_days ?? 90), anonymize: Boolean(row?.anonymize) });
    const set = (patch: Partial<typeof form>) => setForm((now) => ({ ...now, ...patch }));
    const [turningOff, setTurningOff] = useState(false);
    const [purge, setPurge] = useState(false);
    const [before, setBefore] = useState('');
    const settings = { retention: Number(form.retention), ip_days: Number(form.ip_days), returning_days: Number(form.returning_days), anonymize: form.anonymize };

    return (
        <Section title={<Title Icon={Settings2}>{t('What is kept')}</Title>} description={t('Counted on this server from nginx’s own log: no script in the pages, no cookie, nothing sent to anyone. Kept in a database of its own, apart from the app’s.')} actions={<Badge variant={on ? 'success' : 'muted'}>{on ? t('On') : t('Off')}</Badge>}>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('op', on ? 'analytics.set' : 'analytics.on', on ? { settings } : settings);
                }}
            >
                <Fields cols="@xl:grid-cols-3">
                    <Field label={t('Months kept')} htmlFor="an-retention" hint={t('24 at most. Older days are deleted every night.')}>
                        <NativeSelect id="an-retention" disabled={!can} value={form.retention} onChange={(e) => set({ retention: e.target.value })}>
                            {[1, 3, 6, 12, 18, 24].map((m) => (
                                <option key={m} value={m}>
                                    {tn(m, ':count month', ':count months')}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('Client addresses kept')} htmlFor="an-ip" hint={t('Then only countries and counts remain. 0: never kept.')}>
                        <div className="flex items-center gap-2">
                            <Input id="an-ip" type="number" min={0} max={365} disabled={!can} value={form.ip_days} onChange={(e) => set({ ip_days: e.target.value })} />
                            <span className="text-sm text-muted-foreground">{t('days')}</span>
                        </div>
                    </Field>
                    <Field label={t('A visitor is returning for')} htmlFor="an-returning" hint={t('Seen again within these days: returning; later: new again.')}>
                        <div className="flex items-center gap-2">
                            <Input id="an-returning" type="number" min={1} max={365} disabled={!can} value={form.returning_days} onChange={(e) => set({ returning_days: e.target.value })} />
                            <span className="text-sm text-muted-foreground">{t('days')}</span>
                        </div>
                    </Field>
                </Fields>
                <Check disabled={!can} checked={form.anonymize} onCheckedChange={(v) => set({ anonymize: v === true })}>
                    <span className="block font-medium">{t('Cut addresses to their network')}</span>
                    <span className="block text-xs leading-relaxed text-muted-foreground">{tx('`93.44.120.17` is kept as `93.44.120.0/24`: a person can no longer be told apart from their neighbours. Visitors are still counted, from a hash that changes every day.')}</span>
                </Check>
                {can && (
                    <FormActions className="justify-between">
                        {on ? (
                            <span className="flex flex-wrap gap-2">
                                <Button type="button" variant="outline" disabled={Boolean(s.state.jobRunning)} onClick={() => setBefore(new Date(Date.now() - 365 * 86400000).toISOString().slice(0, 10))}>
                                    {t('Delete what is older…')}
                                </Button>
                                <Button type="button" variant="outline" className="text-danger" disabled={Boolean(s.state.jobRunning)} onClick={() => setTurningOff(true)}>
                                    {t('Turn analytics off')}
                                </Button>
                            </span>
                        ) : (
                            <span />
                        )}
                        <Button type="submit" disabled={s.isBusy('op') || Boolean(s.state.jobRunning)}>
                            {on ? t('Save') : t('Turn analytics on')}
                        </Button>
                    </FormActions>
                )}
            </form>
            {turningOff && (
                <Modal title={t('Turn analytics off?')} subtitle={t('Nothing is counted from now on.')} onClose={() => setTurningOff(false)}>
                    <ModalBody>
                        <Check checked={purge} onCheckedChange={(v) => setPurge(v === true)}>
                            <span className="block font-medium">{t('Delete what was counted too')}</span>
                            <span className="block text-xs leading-relaxed text-muted-foreground">{t('Otherwise it stays, to be read here, until it is turned on again or deleted.')}</span>
                        </Check>
                    </ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => setTurningOff(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={() => {
                                setTurningOff(false);
                                void s.call('op', 'analytics.off', { purge });
                            }}
                        >
                            {purge ? t('Turn off and delete') : t('Turn off')}
                        </Button>
                    </ModalFooter>
                </Modal>
            )}
            {before !== '' && (
                <Modal title={t('Delete the days before a date?')} subtitle={t('What was counted before it is deleted for good; the days after it stay.')} onClose={() => setBefore('')}>
                    <ModalBody>
                        <Field label={t('Delete the days before')} htmlFor="an-before">
                            <Input id="an-before" type="date" className="w-fit" max={new Date().toISOString().slice(0, 10)} value={before} onChange={(e) => setBefore(e.target.value)} />
                        </Field>
                    </ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => setBefore('')}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={!/^\d{4}-\d{2}-\d{2}$/.test(before)}
                            onClick={() =>
                                ask({
                                    title: t('Delete what was counted before :day?', { day: before }),
                                    body: t('It cannot be undone.'),
                                    confirm: t('Delete'),
                                    danger: true,
                                    run: () => {
                                        const day = before;
                                        setBefore('');
                                        void s.call('op', 'analytics.purge', { before: day });
                                    },
                                })
                            }
                        >
                            {t('Delete')}
                        </Button>
                    </ModalFooter>
                </Modal>
            )}
        </Section>
    );
}

/** The period shown: a range, or two days. */
function Period({ s, data }: SectionProps & { data: Record<string, any> | undefined }) {
    const period = s.state.analyticsPeriod ?? { range: '7d' };
    const [custom, setCustom] = useState(Boolean(period.from));
    const [from, setFrom] = useState<string>(period.from ?? data?.from ?? '');
    const [to, setTo] = useState<string>(period.to ?? data?.to ?? '');
    const busy = s.isBusy('analyticsShow');

    return (
        <div className="flex max-w-full min-w-0 flex-wrap items-center gap-2">
            <Segmented
                className="min-w-0"
                label={t('Period')}
                options={[...RANGES, { value: 'custom', label: 'Dates…' }]}
                value={custom ? 'custom' : (period.range ?? '7d')}
                onChange={(value) => {
                    if (value === 'custom') {
                        setFrom(data?.from ?? '');
                        setTo(data?.to ?? '');
                        setCustom(true);
                    } else {
                        setCustom(false);
                        void s.call('analyticsShow', value);
                    }
                }}
            />
            {custom && (
                <form
                    className="flex flex-wrap items-center gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void s.call('analyticsShow', '', from, to);
                    }}
                >
                    <Input id="an-from" type="date" aria-label={t('From')} className="w-fit" value={from} max={to || undefined} onChange={(e) => setFrom(e.target.value)} />
                    <span className="text-sm text-muted-foreground">→</span>
                    <Input id="an-to" type="date" aria-label={t('To')} className="w-fit" value={to} min={from || undefined} onChange={(e) => setTo(e.target.value)} />
                    <Button type="submit" variant="outline" disabled={!from || busy}>
                        <CalendarRange /> {t('Show')}
                    </Button>
                </form>
            )}
            {busy && <span className="text-sm text-muted-foreground">{t('Reading…')}</span>}
        </div>
    );
}

function AnalyticsBody(props: SectionProps) {
    const { s } = props;
    const st = s.state;
    const data = st.six.analytics;
    const state = st.six.analyticsState;
    const row = state?.row ?? null;
    const on = Boolean(row?.enabled);
    const tot = data?.totals;
    const prev = data?.previous;
    const can = Boolean(st.can?.edit);

    if (data?.empty && !on) {
        return (
            <div className="grid gap-4">
                <SixSaid s={s} />
                <div className="border bg-card">
                    <Empty icon="chart" title={t('Analytics is off for this app')}>
                        {t('Requests, visitors new and returning, countries, pages, where people come from, browsers and devices — counted on this server from nginx’s log, like Cloudflare does at its edge, without a script in the pages or a cookie. Up to 24 months, in periods you choose.')}
                    </Empty>
                </div>
                <Settings key={JSON.stringify(row)} {...props} row={row} on={false} />
            </div>
        );
    }
    const at = (point: Record<string, any>) => Math.floor(Date.parse(data.step === 'hour' ? point.t : `${point.t}T00:00:00Z`) / 1000);
    const series = (key: string) => (data.timeline ?? []).map((point: Record<string, any>) => [at(point), point[key] ?? 0] as [number, number]);
    const step = data.step === 'hour' ? 3600 : 86400;
    const long = (data.timeline ?? []).length > 120;

    return (
        <div className="grid gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Period {...props} data={data} />
                <p className="text-xs text-muted-foreground">
                    {data.from === data.to ? data.from : `${data.from} → ${data.to}`}
                    {data.collected_at && ` · ${t('read :when', { when: ago(data.collected_at) })}`}
                </p>
            </div>
            <SixSaid s={s} />
            <SlotError s={s} slot="analytics" />
            {!on && (
                <Notice type="warn" title={t('Analytics is off')}>
                    {t('Nothing is counted any more: what follows is what it had.')}
                </Notice>
            )}
            {data.empty || !tot ? (
                <div className="border bg-card">
                    <Empty icon="chart" title={t('Nothing counted in this period')}>
                        {data.first_day ? t('Counting started on :day.', { day: data.first_day }) : t('It starts from the moment analytics was turned on: the first numbers come within five minutes.')}
                    </Empty>
                </div>
            ) : (
                <>
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-3 2xl:grid-cols-6">
                        <Tile label={t('Visitors')} value={number(tot.visitors)}>
                            <Change now={tot.visitors} before={prev?.visitors} /> {prev ? '· ' : ''}{t(':new new, :ret returning', { new: number(tot.new_visitors), ret: number(tot.returning_visitors) })}
                        </Tile>
                        <Tile label={t('Pages seen')} value={number(tot.pages)}>
                            <Change now={tot.pages} before={prev?.pages} /> {t('by people, not bots')}
                        </Tile>
                        <Tile label={t('Requests')} value={number(tot.requests)}>
                            <Change now={tot.requests} before={prev?.requests} /> {t(':n from bots', { n: number(tot.bots) })}
                        </Tile>
                        <Tile label={t('Bandwidth')} value={bytes(tot.bytes)}>
                            <Change now={tot.bytes} before={prev?.bytes} /> {t('sent to clients')}
                        </Tile>
                        <Tile label={t('Failed')} value={number(tot.s5xx)} tone={tot.s5xx > 0 ? 'danger' : undefined}>
                            <Change now={tot.s5xx} before={prev?.s5xx} better="down" /> {t('answers 5xx')}
                        </Tile>
                        <Tile label={t('Pages took')} value={tot.avg_ms === null ? '—' : `${tot.avg_ms} ms`}>
                            {t('on average, to answer')}
                        </Tile>
                    </div>
                    {prev && <p className="-mt-1 text-xs text-muted-foreground">{t('Compared with the period before: :from → :to.', { from: prev.from, to: prev.to })}</p>}
                    <Cards cols={2}>
                        <Section title={<Title Icon={Users}>{t('Visitors')}</Title>} description={data.step === 'hour' ? t('Hour by hour.') : t('Day by day, new and returning.')}>
                            <MetricsChart
                                title={t('Visitors')}
                                config={{
                                    unit: '',
                                    whole: true,
                                    step,
                                    stacked: data.step !== 'hour',
                                    legend: data.step !== 'hour',
                                    barSize: long ? undefined : 10,
                                    series:
                                        data.step === 'hour'
                                            ? [{ name: t('Visitors'), color: 'accent', kind: 'bar', points: series('visitors') }]
                                            : [
                                                  { name: t('New'), color: 'accent', kind: long ? 'area' : 'bar', points: series('new_visitors') },
                                                  { name: t('Returning'), color: 'info', kind: long ? 'area' : 'bar', points: series('returning_visitors') },
                                              ],
                                }}
                            />
                        </Section>
                        <Section title={<Title Icon={Route}>{t('Requests')}</Title>} description={t('Everything asked of the app, and of it what bots asked and what was refused or failed.')}>
                            <MetricsChart
                                title={t('Requests')}
                                config={{
                                    unit: '',
                                    whole: true,
                                    step,
                                    legend: true,
                                    series: [
                                        { name: t('All'), color: 'accent', kind: 'area', points: series('requests') },
                                        { name: t('Bots'), color: 'info', kind: 'line', points: series('bots') },
                                        { name: '4xx', color: 'warn', kind: 'line', points: series('not_found_or_refused') },
                                        { name: '5xx', color: 'danger', kind: 'line', points: series('errors') },
                                    ],
                                }}
                            />
                        </Section>
                    </Cards>
                    <Statuses totals={tot} codes={data.statuses ?? []} />
                    <Cards cols={2}>
                        <TopList title={t('Pages')} Icon={Route} rows={data.paths ?? []} total={tot.requests} mono empty={t('Nothing yet.')} />
                        <TopList
                            title={t('Countries')}
                            Icon={Globe2}
                            rows={(data.countries ?? []).slice(0, 10)}
                            total={tot.requests}
                            empty={data.geo ? t('Nothing yet.') : t('Not told: the list of address ranges is not on this server. It is downloaded from the server’s Analytics section.')}
                            render={(code) => (
                                <span className="flex items-center gap-2">
                                    <span aria-hidden="true">{flag(code)}</span>
                                    {countryName(code)}
                                </span>
                            )}
                        />
                        <TopList title={t('Where they come from')} Icon={Share2} rows={data.referrers ?? []} total={tot.requests} empty={t('No other site sent visitors here.')} />
                        <TopList title={t('Client addresses')} Icon={Users} rows={data.ips ?? []} total={tot.requests} mono empty={data.settings?.ip_days === 0 ? t('Not kept: the settings say never.') : t('Nothing yet.')} description={data.settings?.ip_days ? t('Kept :n days, then only counted.', { n: data.settings.ip_days }) : undefined} />
                    </Cards>
                    <Cards cols={3}>
                        <TopList title={t('Browsers')} Icon={MonitorSmartphone} rows={data.browsers ?? []} total={tot.requests} empty={t('Nothing yet.')} />
                        <TopList title={t('Systems')} Icon={MonitorSmartphone} rows={data.systems ?? []} total={tot.requests} empty={t('Nothing yet.')} />
                        <TopList title={t('Devices')} Icon={MonitorSmartphone} rows={data.devices ?? []} total={tot.requests} empty={t('Nothing yet.')} />
                    </Cards>
                </>
            )}
            <Settings key={JSON.stringify(row)} {...props} row={row} on={on} />
            <p className="text-xs leading-relaxed text-muted-foreground">
                {[
                    data.first_day && t('Counted since :day', { day: data.first_day }),
                    typeof data.known_visitors === 'number' && tn(data.known_visitors, ':count visitor known', ':count visitors known'),
                    typeof data.size_bytes === 'number' && t(':size on disk', { size: bytes(data.size_bytes) }),
                    t('Days are days of UTC'),
                    state && state.geo && t('Countries: DB-IP, CC BY 4.0'),
                ]
                    .filter(Boolean)
                    .join(' · ')}
                {!can && on && ` ${t('Only who may edit this app changes what is kept.')}`}
            </p>
        </div>
    );
}

/** App → Analytics: who came, from where, to see what — counted on the server, kept up to 24 months, for a period you choose. */
export function Analytics(props: SectionProps) {
    return (
        <SixGate s={props.s} section="analytics" feature="Analytics">
            {props.s.state.six?.analytics && <AnalyticsBody {...props} />}
        </SixGate>
    );
}
