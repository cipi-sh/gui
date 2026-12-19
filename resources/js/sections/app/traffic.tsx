import { Bot, Clock, FileWarning, HardDriveDownload, Route, Share2, Signal, Timer, TriangleAlert, Users } from 'lucide-react';

import { MetricsChart } from '@/components/metrics-chart';
import { Notice } from '@/components/notice';
import { Cards, Empty, Section } from '@/components/page';
import { Segmented } from '@/components/segmented';
import { SixGate, SlotError, Tile, Title } from '@/components/six';
import { AnswerBar, TopList } from '@/components/top-list';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ago, bytes, dateTime, number } from '@/lib/format';
import { t } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import type { SectionProps } from './types';

const RANGES = [
    { value: '1h', label: '1 hour' },
    { value: '6h', label: '6 hours' },
    { value: '24h', label: '24 hours' },
    { value: '7d', label: '7 days' },
    { value: '30d', label: '30 days' },
];
const ms = (n: number | null | undefined) => (n === null || n === undefined ? '—' : n >= 1000 ? `${(n / 1000).toFixed(n >= 10000 ? 0 : 1)} s` : `${n} ms`);

/** How long requests took: the share under each mark, and the paths and requests that took longest. */
function Timing({ data }: { data: Record<string, any> }) {
    const timing = data.timing;
    if (!timing) {
        return (
            <Section title={<Title Icon={Timer}>{t('How long requests took')}</Title>}>
                <Notice type="info">{data.timing_enabled ? t('No line of this window says how long it took yet: the time is written from the moment it was turned on.') : tx('nginx’s usual log line does not say. It is added — for every app of the server at once — from the server’s **Traffic** section.')}</Notice>
            </Section>
        );
    }
    const marks = [
        { name: t('Half under'), value: timing.p50_ms },
        { name: t('95% under'), value: timing.p95_ms },
        { name: t('99% under'), value: timing.p99_ms },
        { name: t('The slowest'), value: timing.max_ms },
    ];

    return (
        <>
            <Section title={<Title Icon={Timer}>{t('How long requests took')}</Title>} description={timing.app_avg_ms !== null ? t('From nginx’s side; of that, the app took :avg on average (95% under :p95).', { avg: ms(timing.app_avg_ms), p95: ms(timing.app_p95_ms) }) : t('From nginx’s side: what a visitor waited, less the network.')}>
                <dl className="grid grid-cols-2 gap-4 @2xl:grid-cols-4">
                    {marks.map((mark) => (
                        <div key={mark.name}>
                            <dt className="text-xs text-muted-foreground">{mark.name}</dt>
                            <dd className={cn('text-xl font-semibold tracking-tight num', mark.value >= 1000 && 'text-warning')}>{ms(mark.value)}</dd>
                        </div>
                    ))}
                </dl>
            </Section>
            <Cards cols={2}>
                <Section flush title={<Title Icon={Clock}>{t('Slowest paths')}</Title>} description={t('On average, with the slowest time each had.')}>
                    {(timing.slow_paths ?? []).length === 0 ? (
                        <p className="p-5 text-sm text-muted-foreground">{t('None asked often enough to tell.')}</p>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Path')}</TableHead>
                                    <TableHead className="hidden text-right @xl:table-cell">{t('Slowest')}</TableHead>
                                    <TableHead className="hidden text-right @2xl:table-cell">{t('Requests')}</TableHead>
                                    <TableHead className="text-right">{t('Average')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {timing.slow_paths.map((row: Record<string, any>) => (
                                    <TableRow key={row.path}>
                                        <TableCell className="max-w-0 font-mono text-[0.8125rem]">
                                            <span className="block truncate" title={row.path}>
                                                {row.path}
                                            </span>
                                        </TableCell>
                                        <TableCell className="hidden text-right text-sm num @xl:table-cell">{ms(row.max_ms)}</TableCell>
                                        <TableCell className="hidden text-right text-sm text-muted-foreground num @2xl:table-cell">{number(row.hits)}</TableCell>
                                        <TableCell className={cn('text-right text-sm num', row.avg_ms >= 1000 && 'text-warning')}>{ms(row.avg_ms)}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </Section>
                <Section flush title={<Title Icon={TriangleAlert}>{t('Slowest requests')}</Title>} description={t('One by one, the longest of the window.')}>
                    {(timing.slowest ?? []).length === 0 ? (
                        <p className="p-5 text-sm text-muted-foreground">{t('None.')}</p>
                    ) : (
                        <ul className="divide-y">
                            {timing.slowest.map((row: Record<string, any>, i: number) => (
                                <li key={i} className="grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 px-5 py-2.5 text-sm">
                                    <span className="flex min-w-0 items-center gap-2">
                                        <Badge variant="muted" className="font-mono">
                                            {row.method}
                                        </Badge>
                                        <span className="truncate font-mono text-[0.8125rem]" title={row.path}>
                                            {row.path}
                                        </span>
                                    </span>
                                    <span className={cn('text-right font-medium num', row.ms >= 1000 && 'text-warning')}>{ms(row.ms)}</span>
                                    <span className="text-xs text-muted-foreground" title={dateTime(row.at)}>
                                        {ago(row.at)}
                                    </span>
                                    <span className={cn('text-right font-mono text-xs', String(row.status).startsWith('5') ? 'text-danger' : 'text-muted-foreground')}>{row.status}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>
            </Cards>
        </>
    );
}

function TrafficBody(props: SectionProps) {
    const { s } = props;
    const st = s.state;
    const data = st.six.traffic;
    const busy = s.isBusy('trafficShow');
    const points = (key: string, scale = 1) => (data.timeline ?? []).map((point: Record<string, any>) => [Math.floor(Date.parse(point.t) / 1000), (point[key] ?? 0) / scale] as [number, number]);
    const notFound = Number(data.codes?.['404'] ?? 0);

    return (
        <div className="grid gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex max-w-full min-w-0 flex-wrap items-center gap-2">
                    <Segmented className="min-w-0" label={t('Window')} options={RANGES} value={st.trafficRange ?? data.range ?? '24h'} onChange={(range) => void s.call('trafficShow', range)} />
                    {busy && <span className="text-sm text-muted-foreground">{t('Reading…')}</span>}
                </div>
                <p className="text-xs text-muted-foreground">{t('From the access log, as it is now — not kept: for months, see Analytics.')}</p>
            </div>
            <SlotError s={s} slot="traffic" />
            {data.truncated && <Notice type="warn">{t('The window has more lines than are read at once: :n were read, the oldest are left out.', { n: number(data.lines_read) })}</Notice>}
            {!data.requests ? (
                <div className="border bg-card">
                    <Empty icon="activity" title={t('No request in this window')}>
                        {t('Nothing in the app’s access log for this time. A longer window may have some.')}
                    </Empty>
                </div>
            ) : (
                <>
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-3 2xl:grid-cols-6">
                        <Tile label={t('Requests')} value={number(data.requests)}>
                            {t(':n a minute on average', { n: number(Math.round(data.requests / Math.max(1, ((data.timeline?.length ?? 1) * (data.bucket_seconds ?? 60)) / 60))) })}
                        </Tile>
                        <Tile label={t('Addresses')} value={number(data.visitors)}>
                            {t('different clients')}
                        </Tile>
                        <Tile label={t('Bandwidth')} value={bytes(data.bytes)}>
                            {t('sent to clients')}
                        </Tile>
                        <Tile label={t('Failed')} value={number(data.statuses?.['5xx'] ?? 0)} tone={(data.statuses?.['5xx'] ?? 0) > 0 ? 'danger' : undefined}>
                            {t('answers 5xx')}
                        </Tile>
                        <Tile label={t('Not found')} value={number(notFound)}>
                            {t('answers 404')}
                        </Tile>
                        <Tile label={t('Bots')} value={`${data.bots?.share ?? 0}%`}>
                            {t(':n requests', { n: number(data.bots?.hits ?? 0) })}
                        </Tile>
                    </div>
                    <Cards cols={2}>
                        <Section title={<Title Icon={Route}>{t('Requests')}</Title>} description={t('And of them the ones that failed (5xx).')}>
                            <MetricsChart
                                title={t('Requests')}
                                config={{
                                    unit: '',
                                    whole: true,
                                    step: data.bucket_seconds,
                                    legend: true,
                                    series: [
                                        { name: t('All'), color: 'accent', kind: 'area', points: points('hits') },
                                        { name: '5xx', color: 'danger', kind: 'line', points: points('errors') },
                                    ],
                                }}
                            />
                        </Section>
                        <Section title={<Title Icon={HardDriveDownload}>{t('Bandwidth')}</Title>} description={t('What was sent, each :step.', { step: tStep(data.bucket_seconds) })}>
                            <MetricsChart title={t('Bandwidth')} config={{ unit: 'mb', step: data.bucket_seconds, series: [{ name: t('Sent'), color: 'info', kind: 'area', points: points('bytes', 1048576) }] }} />
                        </Section>
                    </Cards>
                    <Section title={<Title Icon={Signal}>{t('Answers')}</Title>} description={Object.keys(data.methods ?? {}).length > 0 ? Object.entries(data.methods as Record<string, number>).map(([method, count]) => `${method} ${number(count)}`).join(' · ') : undefined}>
                        <AnswerBar classes={data.statuses ?? {}} codes={Object.entries((data.codes ?? {}) as Record<string, number>).map(([code, count]) => ({ code, count }))} />
                    </Section>
                    <Timing data={data} />
                    <Cards cols={2}>
                        <TopList title={t('Most asked')} Icon={Route} mono rows={(data.top_paths ?? []).map((row: any) => ({ key: row.path, count: row.hits, note: bytes(row.bytes) }))} total={data.requests} empty={t('Nothing yet.')} />
                        <TopList title={t('Heaviest')} Icon={HardDriveDownload} mono description={t('By what they sent in all.')} rows={(data.top_bytes ?? []).map((row: any) => ({ key: row.path, count: row.bytes, note: t(':n requests', { n: number(row.hits) }) }))} total={data.bytes} format={bytes} empty={t('Nothing yet.')} />
                        <TopList title={t('Not found')} Icon={FileWarning} mono description={t('Asked and not there: a broken link, or someone looking for what is not here.')} rows={(data.top_404 ?? []).map((row: any) => ({ key: row.path, count: row.hits }))} total={notFound} empty={t('No 404 in this window.')} />
                        <TopList title={t('Failed')} Icon={TriangleAlert} mono description={t('Answered 5xx: the app’s log says why.')} rows={(data.top_5xx ?? []).map((row: any) => ({ key: row.path, count: row.hits }))} total={data.statuses?.['5xx'] ?? 0} empty={t('Nothing failed in this window.')} />
                        <TopList title={t('Addresses')} Icon={Users} mono rows={(data.top_ips ?? []).map((row: any) => ({ key: row.ip, count: row.hits, note: bytes(row.bytes) }))} total={data.requests} empty={t('Nothing yet.')} />
                        <TopList title={t('Where they come from')} Icon={Share2} rows={(data.top_referrers ?? []).map((row: any) => ({ key: row.host, count: row.hits }))} total={data.requests} empty={t('No other site sent visitors here.')} />
                    </Cards>
                    <TopList title={t('User agents')} Icon={Bot} mono rows={(data.top_agents ?? []).map((row: any) => ({ key: row.agent, count: row.hits }))} total={data.requests} empty={t('Nothing yet.')} />
                </>
            )}
            <p className="text-xs leading-relaxed text-muted-foreground">
                {[data.first_at && t('From :from to :to', { from: dateTime(data.first_at), to: dateTime(data.last_at) }), t(':n lines read', { n: number(data.lines_read ?? 0) }), data.unparsed ? t(':n not understood', { n: number(data.unparsed) }) : null]
                    .filter(Boolean)
                    .join(' · ')}
            </p>
        </div>
    );
}

const tStep = (seconds: number) => (seconds >= 86400 ? t('day') : seconds >= 3600 ? (seconds === 3600 ? t('hour') : t(':n hours', { n: seconds / 3600 })) : seconds === 60 ? t('minute') : t(':n minutes', { n: seconds / 60 }));

/** App → Traffic: what the access log says right now — requests, answers, the slow, the missing, the failing. */
export function Traffic(props: SectionProps) {
    return (
        <SixGate s={props.s} section="traffic" feature="Traffic">
            {props.s.state.six?.traffic && <TrafficBody {...props} />}
        </SixGate>
    );
}
