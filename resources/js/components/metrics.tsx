import { Link } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import type { ReactNode } from 'react';

import { Check, Detail, Details, Hint, NativeSelect } from '@/components/details';
import { Field } from '@/components/field';
import { MetricsChart, SERIES, Spark } from '@/components/metrics-chart';
import { Notice } from '@/components/notice';
import { Dot, Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useInit, usePoll, type Screen } from '@/hooks/use-screen';
import { bind } from '@/lib/bind';
import { number } from '@/lib/format';
import { t, tServer } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Kpi = { label: string; value: string; small?: string; sub?: string; bar?: { width: number; level: string }; spark?: { area: string; line: string; color?: string } | null };
type UptimeRow = { label: string | null; url: string | null; bars: { title: string; tone: string }[]; pct: string; tone: string };
type EventRow = { time: string; tone: string; what: string; subject: string | null; summary: string };

const TONE_BG: Record<string, string> = { ok: 'bg-success', warn: 'bg-warning', bad: 'bg-danger', none: 'bg-border', deploy: 'bg-[var(--series-2)]' };
const TONE_TEXT: Record<string, string> = { ok: 'text-success', warn: 'text-warning', bad: 'text-danger', none: 'text-muted-foreground' };

function Kpis({ kpis }: { kpis: Kpi[] }) {
    return (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
            {kpis.map((kpi) => (
                <div key={kpi.label} className={cn('relative flex min-h-24 flex-col overflow-hidden border border-border bg-card p-3', kpi.spark && 'pb-9')}>
                    <span className="text-xs text-muted-foreground">{t(kpi.label)}</span>
                    <span className="mt-0.5 text-xl font-semibold tabular-nums">
                        {kpi.value}
                        {kpi.small && <small className="ml-0.5 text-xs font-normal text-muted-foreground">{kpi.small}</small>}
                    </span>
                    {kpi.bar && (
                        <div className="mt-2 h-1.5 bg-muted">
                            <span className={cn('block h-full', kpi.bar.level === 'bad' ? 'bg-danger' : kpi.bar.level === 'warn' ? 'bg-warning' : 'bg-[var(--series-1)]')} style={{ width: `${kpi.bar.width}%` }} />
                        </div>
                    )}
                    {kpi.sub && <span className="relative z-10 mt-0.5 truncate text-xs text-muted-foreground" title={kpi.sub}>{tServer(kpi.sub)}</span>}
                    <Spark spark={kpi.spark} className="pointer-events-none absolute right-0 bottom-0 left-0 h-7 w-full opacity-80" />
                </div>
            ))}
        </div>
    );
}

function Uptime({ row }: { row: UptimeRow }) {
    return (
        <div className={cn('grid items-center gap-3 py-1.5', row.label !== null ? 'grid-cols-[8rem_minmax(0,1fr)_4.5rem]' : 'grid-cols-[minmax(0,1fr)_4.5rem]')}>
            {row.label !== null && row.url && (
                <Link href={row.url} className="truncate font-mono text-[0.82rem] hover:underline">
                    {row.label}
                </Link>
            )}
            <div role="img" aria-label={t('Uptime per day, last 30 days')} className="flex h-6 gap-0.5">
                {row.bars.map((bar, i) => (
                    <span key={i} title={bar.title} className={cn('h-full flex-1', TONE_BG[bar.tone] ?? TONE_BG.none)} />
                ))}
            </div>
            <span className={cn('text-right text-sm font-medium tabular-nums', TONE_TEXT[row.tone] ?? TONE_TEXT.none)}>{row.pct}</span>
        </div>
    );
}

function Events({ events }: { events: EventRow[] }) {
    if (events.length === 0) {
        return <p className="text-sm text-muted-foreground">{t('Nothing in this range.')}</p>;
    }

    return (
        <div className="grid gap-2">
            {events.map((event, i) => (
                <div key={i} className="grid grid-cols-[6.5rem_0.75rem_minmax(0,1fr)] items-baseline gap-2 text-sm">
                    <span className="text-xs whitespace-nowrap text-muted-foreground tabular-nums">{event.time}</span>
                    <span className={cn('inline-block size-2 self-center', TONE_BG[event.tone] ?? TONE_BG.none)} />
                    <div className="min-w-0">
                        <b className="font-medium">{tServer(event.what)}</b>
                        {event.subject !== null && <span className="ml-1 font-mono text-xs">{event.subject}</span>} <span className="text-muted-foreground">— {tServer(event.summary)}</span>
                    </div>
                </div>
            ))}
        </div>
    );
}

function ChartCard({ chart }: { chart: any }) {
    const config = chart.chart;
    const legend = (config.series ?? []).length > 1 || config.threshold;

    return (
        <div className="border border-border bg-card">
            <div className="flex items-start justify-between gap-3 px-4 pt-3">
                <div className="min-w-0">
                    <div className="text-sm font-semibold">{t(chart.title)}</div>
                    <div className="truncate text-xs text-muted-foreground">{tServer(chart.hint)}</div>
                </div>
                {chart.last !== null && <span className="text-sm font-medium tabular-nums">{chart.last}</span>}
            </div>
            {legend && (
                <div className="flex flex-wrap gap-x-4 gap-y-1 px-4 pt-2 text-xs text-muted-foreground">
                    {config.series.map((line: any) => (
                        <span key={line.name} className="inline-flex items-center gap-1.5">
                            <span className="inline-block size-2" style={{ background: SERIES[line.color] ?? SERIES.accent }} />
                            {t(line.name)}
                        </span>
                    ))}
                    {config.threshold && (
                        <span className="inline-flex items-center gap-1.5">
                            <span className="inline-block h-0.5 w-3 bg-warning" />
                            {tServer(config.threshold.label)}
                        </span>
                    )}
                </div>
            )}
            <div className="px-1 pt-2 pb-2">
                <MetricsChart config={config} title={chart.title} />
            </div>
        </div>
    );
}

/** Collector settings of the server's Metrics tab: retention, probe, heartbeat, OpenMetrics. */
function Settings({ s }: { s: Screen<any, any> }) {
    const st = s.state;
    const b = bind(s);
    const can = Boolean(s.data.canManage);
    const settings = st.settings ?? {};
    const db = settings.database ?? {};
    const hb = settings.heartbeat ?? {};
    const om = settings.openmetrics ?? {};
    const enabled = settings.enabled ?? true;
    const num = (name: string) => ({ value: String(st[name] ?? ''), onChange: (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => s.set(name, Number(e.target.value)) });

    return (
        <Section
            title={t('Collection & retention')}
            description={`${t('SQLite on the server, :mb MB · :samples minutes, :rollups rollups, :events events.', {
                mb: (Number(db.bytes ?? 0) / 1048576).toFixed(1),
                samples: number(Number(db.samples ?? 0)),
                rollups: number(Number(db.rollups ?? 0)),
                events: number(Number(db.events ?? 0)),
            })} ${t('It records; alerts stay with the monitor and the healthchecks.')}`}
            actions={
                <>
                    <Badge variant={enabled ? 'success' : 'muted'}>{enabled ? t('Collecting') : t('Off')}</Badge>
                    {can && (
                        <Button variant="outline" size="sm" disabled={s.isBusy('toggleCollector')} onClick={() => void s.call('toggleCollector')}>
                            {enabled ? t('Turn off') : t('Turn on')}
                        </Button>
                    )}
                </>
            }
        >
            <form
                className="grid gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('saveRetention');
                }}
            >
                <fieldset disabled={!can} className="grid items-start gap-3 sm:grid-cols-4">
                    <Field label={t('Minutes, days')} htmlFor="m-raw" error={s.error('rawDays')}>
                        <Input id="m-raw" type="number" min={1} max={90} {...num('rawDays')} />
                    </Field>
                    <Field label={t('Rollup every')} htmlFor="m-res">
                        <NativeSelect id="m-res" {...num('resolutionMinutes')}>
                            {[5, 10, 15, 30, 60].map((m) => (
                                <option key={m} value={m}>
                                    {m} min
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('Rollups, days')} htmlFor="m-roll" error={s.error('rollupDays')}>
                        <Input id="m-roll" type="number" min={1} max={400} {...num('rollupDays')} />
                    </Field>
                    <Field label={t('Events, days')} htmlFor="m-ev" error={s.error('eventsDays')}>
                        <Input id="m-ev" type="number" min={7} max={730} {...num('eventsDays')} />
                    </Field>
                </fieldset>
                <Hint>
                    {t('Every minute is kept for the first period, then an average and a peak per rollup until the second. A shorter retention removes older data at the next hourly prune. Defaults: 7 days, 15 minutes, 30 days, 90 days.')}
                </Hint>
                <div className="flex flex-wrap items-center gap-4">
                    {can && (
                        <Button type="submit" disabled={s.isBusy('saveRetention')}>
                            {t('Save retention')}
                        </Button>
                    )}
                    <Check checked={Boolean(settings.probe ?? true)} disabled={!can} onCheckedChange={() => void s.call('toggleProbe')} className="items-center">
                        {t("Probe each app's healthcheck URL every minute")}
                    </Check>
                </div>
            </form>

            <form
                className="mt-5 grid gap-3 border-t border-border pt-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('saveHeartbeat');
                }}
            >
                <fieldset disabled={!can} className="grid items-start gap-3 sm:grid-cols-[minmax(0,1fr)_8rem]">
                    <Field label={t('Heartbeat URL')} htmlFor="m-hb" error={s.error('heartbeatUrl')}>
                        <Input id="m-hb" type="url" {...b.text('heartbeatUrl')} placeholder="https://hc-ping.com/…" autoComplete="off" />
                    </Field>
                    <Field label={t('Every')} htmlFor="m-hb-every">
                        <NativeSelect id="m-hb-every" {...num('heartbeatEvery')}>
                            {[1, 2, 5, 10, 15, 30, 60].map((m) => (
                                <option key={m} value={m}>
                                    {m} min
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </fieldset>
                <Hint>
                    {hb.enabled ? (
                        <>
                            <Badge variant={hb.last_ok === false ? 'destructive' : 'success'} className="mr-1">
                                {hb.last_ok === false ? t('last call HTTP :code', { code: hb.last_code ?? '?' }) : hb.last_ok === true ? t('On · last call ok') : t('On')}
                            </Badge>
                            {t('Called every :n min →', { n: Number(hb.every ?? 1) })} <span className="font-mono">{hb.url_host ?? '?'}</span>
                            {t(': when the calls stop, it alerts you — the one outage a server cannot report itself.')}
                        </>
                    ) : (
                        t('Off. A URL called every few minutes — healthchecks.io, Uptime Kuma (push), Better Stack — alerts you when the calls stop: the one outage a server cannot report itself.')
                    )}
                </Hint>
                {st.heartbeatTest && (
                    <Hint>
                        {t('Test:')} HTTP {st.heartbeatTest.code ?? '?'} ← {st.heartbeatTest.host ?? ''}
                        {st.heartbeatTest.error ? ` — ${st.heartbeatTest.error}` : ''}
                    </Hint>
                )}
                {can && (
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" variant="outline" disabled={s.isBusy('saveHeartbeat')}>
                            {hb.enabled ? t('Change') : t('Set heartbeat')}
                        </Button>
                        {hb.enabled && (
                            <>
                                <Button type="button" variant="outline" disabled={s.isBusy('testHeartbeat')} onClick={() => void s.call('testHeartbeat')}>
                                    {t('Test')}
                                </Button>
                                <Button type="button" variant="ghost" onClick={() => void s.call('removeHeartbeat')}>
                                    {t('Turn off')}
                                </Button>
                            </>
                        )}
                    </div>
                )}
            </form>

            <div className="mt-5 border-t border-border pt-5">
                <p className="text-sm font-medium">OpenMetrics</p>
                <Hint className="mt-1">
                    {om.enabled ? (
                        <>
                            <Badge variant="success" className="mr-1">
                                {t('On')}
                            </Badge>
                            {t('Port :port, from', { port: om.port ?? 9273 })} <span className="font-mono">{(om.allow ?? []).join(', ')}</span>.
                        </>
                    ) : (
                        <>
                            {t('Off. For an existing Prometheus, on the server:')} <code>sudo cipi metrics openmetrics on --allow=&lt;IP&gt;</code> — {t('a port and firewall rules, so not from the panel.')}
                        </>
                    )}
                </Hint>
            </div>
        </Section>
    );
}

function Block({ title, hint, children }: { title: string; hint?: ReactNode; children: ReactNode }) {
    return (
        <Section title={title} description={hint}>
            {children}
        </Section>
    );
}

/**
 * The Metrics tab of a server or of one app: the last minute, the history as
 * charts, uptime and events. A screen of its own, mounted in the page: it
 * loads after the page is shown and reads again while it is in front.
 */
export function Metrics({ s }: { s: Screen<any, any> }) {
    const st = s.state;
    const d = s.data;
    const page = d.page;
    const forApp = st.app !== null && st.app !== undefined;

    useInit(() => void s.call('init'));
    // Every 30 s (2 min for 7 and 30 days), and only while the tab is on screen.
    usePoll(() => void s.call('poll'), Number(d.poll ?? 30) * 1000, Boolean(st.live) && Boolean(st.loaded) && !st.unsupported);

    if (!st.loaded) {
        return (
            <div aria-busy="true" className="grid gap-4">
                <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                    {[0, 1, 2, 3, 4, 5].map((i) => (
                        <Skeleton key={i} className="h-24" />
                    ))}
                </div>
                <div className="grid gap-4 lg:grid-cols-2">
                    <Skeleton className="h-64" />
                    <Skeleton className="h-64" />
                </div>
                <p className="text-sm text-muted-foreground">{t('Loading metrics from the server…')}</p>
            </div>
        );
    }
    if (st.unsupported || !page) {
        return (
            <Notice
                type="warn"
                title={t('Metrics are not available on this server')}
                actions={
                    <Button variant="outline" size="sm" onClick={() => void s.call('refresh')}>
                        <RefreshCw /> {t('Check again')}
                    </Button>
                }
            >
                {t('The history needs an up-to-date Cipi on the server, with a token that has the metrics-view ability (and metrics-manage to change the retention). On the server: sudo cipi self-update && sudo cipi api update, then recreate the token from')}{' '}
                <Link href={d.serversUrl} className="underline underline-offset-2">
                    {t('Connections')}
                </Link>
                .
                {st.unsupportedReason !== '' && (
                    <p className="mt-1">
                        {t('The server answered:')} <span className="font-mono">{st.unsupportedReason}</span>
                    </p>
                )}
            </Notice>
        );
    }

    const reading = s.isBusy('refresh') || s.isBusy('setRange') || s.isBusy('poll');

    return (
        <div className="grid gap-4">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 className="text-base font-semibold">{forApp ? t('Metrics — :app', { app: st.app }) : t('Metrics')}</h2>
                    <p className="text-xs text-muted-foreground">
                        {page.last ? t('Collected every minute · last :time', { time: page.last }) : t('The collector has not written a minute yet — it runs every minute.')} · {t('read :time', { time: page.read })}
                    </p>
                </div>
                {/* The filters, in one row above the charts. */}
                <div className="flex flex-wrap items-center gap-2">
                    <div role="tablist" aria-label={t('Range')} className="flex border border-border">
                        {(d.ranges ?? []).map((range: any) => (
                            <button
                                key={range.value}
                                type="button"
                                role="tab"
                                aria-selected={st.range === range.value}
                                className={cn('px-3 py-1.5 text-sm', st.range === range.value ? 'bg-primary font-medium text-primary-foreground' : 'text-muted-foreground hover:bg-muted')}
                                onClick={() => void s.call('setRange', range.value)}
                            >
                                {range.label}
                            </button>
                        ))}
                    </div>
                    <Button
                        variant="outline"
                        size="sm"
                        title={st.live ? t('Reading every :n s while this tab is visible — click to pause', { n: d.poll }) : t('Paused — click to read every :n s', { n: d.poll })}
                        onClick={() => void s.call('toggleLive')}
                    >
                        <Dot tone={st.live ? 'ok' : 'idle'} /> {st.live ? t('Live') : t('Paused')}
                    </Button>
                    <Button variant="outline" size="icon" aria-label={t('Refresh')} disabled={reading} onClick={() => void s.call('refresh')}>
                        <RefreshCw className={cn(reading && 'animate-spin')} />
                    </Button>
                </div>
            </div>

            {st.error && <Notice type="danger">{tServer(st.error)}</Notice>}
            {!page.sqlite ? (
                <Notice type="danger" title={t('sqlite3 is missing on the server')}>
                    {t('Nothing is collected until it is installed:')} <code className="font-mono">apt-get install -y sqlite3</code>.
                </Notice>
            ) : !page.enabled ? (
                <Notice type="warn" title={t('The collector is off')}>
                    {t('The history is kept, nothing new is recorded.')} {d.canManage ? t('Turn it on below, or on the server:') : t('On the server:')} <code className="font-mono">sudo cipi metrics enable</code>.
                </Notice>
            ) : page.staleMinutes !== null ? (
                <Notice type="warn" title={t('No new minute for :n minutes', { n: page.staleMinutes })}>
                    {t('Is cron running on the server?')} <code className="font-mono">systemctl status cron</code>, <code className="font-mono">cat /etc/cron.d/cipi-metrics</code>.
                </Notice>
            ) : null}

            <Kpis kpis={page.kpis} />

            <div className="grid gap-4 lg:grid-cols-2">
                {(d.charts ?? []).map((chart: any) => (
                    <ChartCard key={`${chart.key}-${st.version}`} chart={chart} />
                ))}
            </div>

            {!forApp ? (
                <>
                    <Section className="[&>div:last-child]:p-0" title={t('Apps')} description={t("Latest minute · requests and 5xx from each app's access log · the last hour of requests.")}>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('App')}</TableHead>
                                    <TableHead>{t('Health')}</TableHead>
                                    <TableHead className="hidden text-right md:table-cell">CPU</TableHead>
                                    <TableHead className="hidden text-right md:table-cell">{t('Memory')}</TableHead>
                                    <TableHead className="text-right">{t('Req/min')}</TableHead>
                                    <TableHead className="text-right">5xx</TableHead>
                                    <TableHead className="hidden text-right lg:table-cell">{t('Uptime 24h')}</TableHead>
                                    <TableHead className="hidden text-right xl:table-cell">30d</TableHead>
                                    <TableHead className="hidden w-28 xl:table-cell">{t('Last hour')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {(page.apps ?? []).length === 0 && (
                                    <TableRow>
                                        <TableCell colSpan={9} className="text-center text-muted-foreground">
                                            {t('No apps on this server.')}
                                        </TableCell>
                                    </TableRow>
                                )}
                                {(page.apps ?? []).map((row: any) => (
                                    <TableRow key={row.app}>
                                        <TableCell>
                                            <Link href={row.url} className="font-medium hover:underline">
                                                {row.app}
                                            </Link>
                                            {row.suspended && (
                                                <Badge variant="medium" className="ml-2">
                                                    {t('suspended')}
                                                </Badge>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {row.health === null ? (
                                                <span className="text-xs text-muted-foreground">{t('no check')}</span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1.5 text-sm tabular-nums">
                                                    <Dot tone={row.health.tone} /> {row.health.text}
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="hidden text-right tabular-nums md:table-cell">{row.cpu}</TableCell>
                                        <TableCell className="hidden text-right tabular-nums md:table-cell">{row.mem}</TableCell>
                                        <TableCell className="text-right tabular-nums">{row.req}</TableCell>
                                        <TableCell className={cn('text-right tabular-nums', row.has_errors && 'font-medium text-danger')}>{row.errors}</TableCell>
                                        <TableCell className={cn('hidden text-right tabular-nums lg:table-cell', TONE_TEXT[row.uptime24.tone])}>{row.uptime24.text}</TableCell>
                                        <TableCell className={cn('hidden text-right tabular-nums xl:table-cell', TONE_TEXT[row.uptime30.tone])}>{row.uptime30.text}</TableCell>
                                        <TableCell className="hidden xl:table-cell">
                                            <Spark spark={row.spark} className="h-6 w-24" />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Section>

                    <div className="grid items-start gap-4 lg:grid-cols-2">
                        <Block title={t('Uptime — 30 days')} hint={t('Healthcheck URL probed every minute; one bar per day.')}>
                            {(page.uptime ?? []).length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t("No app has a healthcheck yet. Set one from an app's overview (or sudo cipi health set <app>): it is probed every minute and its uptime is kept here.")}
                                </p>
                            ) : (
                                page.uptime.map((row: UptimeRow) => <Uptime key={row.label ?? 'app'} row={row} />)
                            )}
                        </Block>
                        <Block title={t('Events')} hint={t('Monitor checks changing state, healthcheck incidents, releases, heartbeat.')}>
                            <Events events={page.events ?? []} />
                        </Block>
                    </div>

                    <Settings s={s} />
                </>
            ) : (
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <Block title={t('Uptime — 30 days')} hint={tServer(page.uptimeHint)}>
                        {page.uptime ? (
                            <>
                                <Uptime row={page.uptime.row} />
                                <Details className="mt-3">
                                    <Detail label={t('Down')}>{t(':min min over :checks checks', { min: page.uptime.down, checks: number(page.uptime.checks) })}</Detail>
                                    <Detail label={t('Average response')}>{page.uptime.avg}</Detail>
                                    <Detail label={t('Incidents')}>{page.uptime.incidents}</Detail>
                                </Details>
                                {(page.uptime.events ?? []).length > 0 && (
                                    <>
                                        <h3 className="mt-4 mb-2 text-sm font-semibold">{t('Incidents')}</h3>
                                        <Events events={page.uptime.events} />
                                    </>
                                )}
                            </>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {t('Turn on the healthcheck in Overview: the URL is then probed every minute, and its uptime, response time and incidents are kept here for 30 days.')}
                            </p>
                        )}
                    </Block>
                    <Block title={t('Events')} hint={t('Releases put live, healthcheck incidents.')}>
                        <Events events={page.events ?? []} />
                    </Block>
                </div>
            )}
        </div>
    );
}
