import { Link } from '@inertiajs/react';
import { BarChart3, Download, Globe2, Package, Route, Timer, Wand2 } from 'lucide-react';

import { Notice } from '@/components/notice';
import { Section } from '@/components/page';
import { Segmented } from '@/components/segmented';
import { SixGate, SixSaid, SlotError, Tile, Title } from '@/components/six';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ago, bytes, dateTime, number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import { appUrl, type SectionProps } from './types';

function AppLink({ s, app, tab, sub }: { s: SectionProps['s']; app: string; tab: string; sub?: React.ReactNode }) {
    return (
        <>
            <Link href={`${appUrl(s, app)}&tab=${tab}`} className="font-medium hover:underline">
                {app}
            </Link>
            {sub && <span className="block text-xs text-muted-foreground [overflow-wrap:anywhere]">{sub}</span>}
        </>
    );
}

// ── Traffic ──────────────────────────────────────────────────────

const RANGES = [
    { value: '1h', label: '1 hour' },
    { value: '6h', label: '6 hours' },
    { value: '24h', label: '24 hours' },
    { value: '7d', label: '7 days' },
    { value: '30d', label: '30 days' },
];

/** Server → Traffic: every app's requests from the access logs, side by side — and whether the logs say how long each took. */
export function ServerTraffic(props: SectionProps) {
    const { s, ask } = props;
    const six = s.state.six ?? {};
    const data = six.traffic;
    const rows: Record<string, any>[] = [...(data?.apps ?? [])].sort((a, b) => b.requests - a.requests);
    const timing = six.timing?.enabled ?? data?.timing_enabled;
    const can = Boolean(s.data.canManage);
    const busy = Boolean(s.state.jobRunning);
    const most = Math.max(1, ...rows.map((r) => r.requests));

    return (
        <SixGate s={s} section="traffic" feature="Traffic">
            {data && (
                <div className="grid gap-4">
                    <div className="flex max-w-full min-w-0 flex-wrap items-center gap-2">
                        <Segmented className="min-w-0" label={t('Window')} options={RANGES} value={data.range ?? '24h'} onChange={(range) => void s.call('opRead', 'traffic', 'traffic.list', { range })} />
                    </div>
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        <Tile label={t('Requests')} value={number(rows.reduce((n, r) => n + r.requests, 0))}>
                            {tn(rows.length, ':count app', ':count apps')}
                        </Tile>
                        <Tile label={t('Bandwidth')} value={bytes(rows.reduce((n, r) => n + r.bytes, 0))}>
                            {t('sent to clients')}
                        </Tile>
                        <Tile label={t('Failed')} value={number(rows.reduce((n, r) => n + (r.errors ?? 0), 0))} tone={rows.some((r) => r.errors > 0) ? 'danger' : undefined}>
                            {t('answers 5xx')}
                        </Tile>
                        <Tile label={t('Not found')} value={number(rows.reduce((n, r) => n + (r.not_found ?? 0), 0))}>
                            {t('answers 404')}
                        </Tile>
                    </div>
                    <SixSaid s={s} />
                    <Section flush title={<Title Icon={Route}>{t('Apps')}</Title>} description={t('From each app’s access log, as it is now. Open an app for its pages, addresses and slowest requests.')}>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('App')}</TableHead>
                                    <TableHead className="hidden text-right @2xl:table-cell">{t('Bandwidth')}</TableHead>
                                    <TableHead className="hidden text-right @xl:table-cell">{t('5xx')}</TableHead>
                                    <TableHead className="hidden text-right @3xl:table-cell">{t('404')}</TableHead>
                                    <TableHead className="hidden text-right @[54rem]:table-cell">{t('95% under')}</TableHead>
                                    <TableHead className="text-right">{t('Requests')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row) => (
                                    <TableRow key={row.app}>
                                        <TableCell className="align-top">
                                            <AppLink s={s} app={row.app} tab="traffic" sub={t(':n addresses · bots :b%', { n: number(row.visitors), b: row.bots })} />
                                        </TableCell>
                                        <TableCell className="hidden text-right align-top text-sm num @2xl:table-cell">{bytes(row.bytes)}</TableCell>
                                        <TableCell className={`hidden text-right align-top text-sm num @xl:table-cell ${row.errors > 0 ? 'text-danger' : ''}`}>{number(row.errors)}</TableCell>
                                        <TableCell className="hidden text-right align-top text-sm num @3xl:table-cell">{number(row.not_found)}</TableCell>
                                        <TableCell className="hidden text-right align-top text-sm num @[54rem]:table-cell">{row.p95_ms === null || row.p95_ms === undefined ? '—' : `${row.p95_ms} ms`}</TableCell>
                                        <TableCell className="align-top">
                                            <span className="flex items-center justify-end gap-3">
                                                <span className="hidden h-1.5 w-24 bg-muted @xl:block" aria-hidden="true">
                                                    <span className="block h-full bg-[var(--series-1)]" style={{ width: `${(row.requests / most) * 100}%` }} />
                                                </span>
                                                <span className="text-sm num">{number(row.requests)}</span>
                                            </span>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Section>
                    <Section title={<Title Icon={Timer}>{t('How long requests take')}</Title>} description={t('nginx’s usual log line does not say. With this on, every app’s log line ends with the time the request took and the app’s share of it: the Traffic of each app shows the slowest paths and requests.')} actions={<Badge variant={timing ? 'success' : 'muted'}>{timing ? t('In the logs') : t('Not in the logs')}</Badge>}>
                        <div className="flex flex-wrap items-center gap-3">
                            {can && (
                                <Button
                                    variant="outline"
                                    disabled={busy}
                                    onClick={() =>
                                        ask({
                                            title: timing ? t('Take the time out of the logs?') : t('Add the time to every app’s log?'),
                                            body: t('Every site’s nginx configuration is changed and nginx is reloaded. A tool of your own that reads the logs sees two more fields at the end of each line.'),
                                            confirm: timing ? t('Take it out') : t('Add it'),
                                            run: () => void s.call('op', 'traffic.timing.set', { enabled: !timing }),
                                        })
                                    }
                                >
                                    {timing ? t('Take it out') : t('Add it to the logs')}
                                </Button>
                            )}
                            <span className="text-xs text-muted-foreground">{tx('On the server: `sudo cipi traffic timing on`.')}</span>
                        </div>
                    </Section>
                </div>
            )}
        </SixGate>
    );
}

// ── Analytics ────────────────────────────────────────────────────

/** Server → Analytics: which apps count their visitors, how much each keeps — and the list that tells a country. */
export function ServerAnalytics(props: SectionProps) {
    const { s } = props;
    const six = s.state.six ?? {};
    const rows: Record<string, any>[] = six.analytics?.apps ?? [];
    const geo = six.geo;
    const can = Boolean(s.data.canManage);

    return (
        <SixGate s={s} section="analytics" feature="Analytics">
            {six.analytics && (
                <div className="grid gap-4">
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-3">
                        <Tile label={t('Apps counting')} value={rows.filter((r) => r.enabled).length}>
                            {t('of :n', { n: rows.length })}
                        </Tile>
                        <Tile label={t('On disk')} value={bytes(rows.reduce((n, r) => n + (r.size_bytes ?? 0), 0))}>
                            {t('every app’s counts')}
                        </Tile>
                        <Tile label={t('Countries')} value={geo?.installed ? t('Told') : t('Not told')} tone={geo?.installed ? undefined : 'warning'}>
                            {geo?.installed ? t(':n address ranges', { n: number(geo.ranges) }) : t('the list is not on this server')}
                        </Tile>
                    </div>
                    <SixSaid s={s} />
                    <Section flush title={<Title Icon={BarChart3}>{t('Apps')}</Title>} description={t('Turned on, and set, on each app’s page.')}>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('App')}</TableHead>
                                    <TableHead className="hidden @2xl:table-cell">{t('Kept')}</TableHead>
                                    <TableHead className="hidden text-right @xl:table-cell">{t('On disk')}</TableHead>
                                    <TableHead className="text-right">{t('State')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row) => (
                                    <TableRow key={row.app}>
                                        <TableCell className="align-top">
                                            <AppLink s={s} app={row.app} tab="analytics" sub={row.enabled && row.since ? t('since :when', { when: dateTime(row.since) }) : undefined} />
                                        </TableCell>
                                        <TableCell className="hidden align-top text-sm leading-5 @2xl:table-cell">
                                            {tn(row.retention_months ?? 24, ':count month', ':count months')}
                                            <span className="block text-xs text-muted-foreground">{row.ip_days === 0 ? t('no addresses') : t('addresses :n days', { n: row.ip_days })}{row.anonymize ? ` · ${t('cut to the network')}` : ''}</span>
                                        </TableCell>
                                        <TableCell className="hidden text-right align-top text-sm num @xl:table-cell">{row.size_bytes ? bytes(row.size_bytes) : '—'}</TableCell>
                                        <TableCell className="text-right align-top">
                                            <Badge variant={row.enabled ? 'success' : 'muted'}>{row.enabled ? t('on') : row.size_bytes ? t('off, kept') : t('off')}</Badge>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Section>
                    <Section title={<Title Icon={Globe2}>{t('Countries')}</Title>} description={t('An address is told its country by a list of address ranges kept on this server — nothing is asked of anyone while counting. DB-IP’s free list, under CC BY 4.0, updated once a month.')} actions={<Badge variant={geo?.installed ? 'success' : 'muted'}>{geo?.installed ? t('Installed') : t('Not installed')}</Badge>}>
                        <SlotError s={s} slot="geo" />
                        <div className="flex flex-wrap items-center gap-3">
                            {geo?.installed && <span className="text-sm">{t(':n ranges, built :when', { n: number(geo.ranges), when: geo.built_at ? ago(geo.built_at) : '—' })}</span>}
                            {can && (
                                <Button variant="outline" disabled={Boolean(s.state.jobRunning)} onClick={() => void s.call('op', 'analytics.geo.update')}>
                                    <Download /> {geo?.installed ? t('Update the list') : t('Download the list')}
                                </Button>
                            )}
                        </div>
                    </Section>
                </div>
            )}
        </SixGate>
    );
}

// ── Optimizer ────────────────────────────────────────────────────

/** Server → Optimizer: nginx's scripting module that changes pages, and every app's rules. */
export function ServerOptimizer(props: SectionProps) {
    const { s } = props;
    const six = s.state.six ?? {};
    const rows: Record<string, any>[] = six.optimizer?.apps ?? [];
    const engine = six.engine;
    const can = Boolean(s.data.canManage);

    return (
        <SixGate s={s} section="optimizer" feature="The Optimizer">
            {six.optimizer && (
                <div className="grid gap-4">
                    <SixSaid s={s} />
                    {!engine?.installed && (
                        <Notice
                            type="warn"
                            title={t('The engine is not installed')}
                            actions={
                                can && (
                                    <Button size="sm" disabled={Boolean(s.state.jobRunning)} onClick={() => void s.call('op', 'optimizer.engine.install')}>
                                        <Download /> {t('Install it')}
                                    </Button>
                                )
                            }
                        >
                            {t('Redirects and headers work without it. Changing the pages themselves — the head, a text, an element, translations, performance — needs nginx’s njs module, installed once for every app.')}
                        </Notice>
                    )}
                    <Section flush title={<Title Icon={Wand2}>{t('Apps')}</Title>} description={engine?.installed ? t('nginx’s njs module :v is installed: every app may change its pages. The rules are written on each app’s page.', { v: engine.version ?? '' }) : t('The rules are written on each app’s page.')}>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('App')}</TableHead>
                                    <TableHead className="hidden @xl:table-cell">{t('Rules')}</TableHead>
                                    <TableHead className="hidden @2xl:table-cell">{t('Applied')}</TableHead>
                                    <TableHead className="text-right">{t('State')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row) => (
                                    <TableRow key={row.app}>
                                        <TableCell className="align-top">
                                            <AppLink s={s} app={row.app} tab="optimizer" />
                                        </TableCell>
                                        <TableCell className="hidden align-top text-sm leading-5 @xl:table-cell">
                                            {row.summary ? (
                                                <>
                                                    {tn(row.summary.rules, ':count rule', ':count rules')}, {tn(row.summary.redirects, ':count redirect', ':count redirects')}
                                                    {(row.summary.languages ?? []).length > 0 && <span className="block text-xs text-muted-foreground">{(row.summary.languages as string[]).map((l) => `/${l}/`).join(' ')}</span>}
                                                </>
                                            ) : (
                                                <span className="text-muted-foreground">—</span>
                                            )}
                                        </TableCell>
                                        <TableCell className="hidden align-top text-sm leading-5 @2xl:table-cell">{row.applied_at ? t('v:n, :when', { n: row.version, when: ago(row.applied_at) }) : <span className="text-muted-foreground">—</span>}</TableCell>
                                        <TableCell className="text-right align-top">
                                            <Badge variant={row.enabled ? 'success' : 'muted'}>{row.enabled ? t('on') : row.summary ? t('off') : t('not used')}</Badge>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Section>
                </div>
            )}
        </SixGate>
    );
}

// ── WordPress ────────────────────────────────────────────────────

/** Server → WordPress: every WordPress of the server, its version and what waits. */
export function ServerWordpress(props: SectionProps) {
    const { s } = props;
    const six = s.state.six ?? {};
    const data = six.wordpress;
    const rows: Record<string, any>[] = data?.apps ?? [];

    return (
        <SixGate s={s} section="wordpress" feature="WordPress">
            {data && (
                <div className="grid gap-4">
                    {data.wp_cli === false && (
                        <Notice type="warn" title={t('WP-CLI is not installed on this server')}>
                            {tx('It reads and updates WordPress: install it from the **Packages** section, or `sudo cipi package install wp-cli`.')}
                        </Notice>
                    )}
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-3">
                        <Tile label={t('WordPress sites')} value={rows.length}>
                            {t('apps whose files are WordPress')}
                        </Tile>
                        <Tile label={t('Updates waiting')} value={rows.reduce((n, r) => n + (r.updates ?? 0), 0)} tone={rows.some((r) => r.updates > 0) ? 'warning' : undefined}>
                            {t('core, plugins and themes')}
                        </Tile>
                        <Tile label={t('Core behind')} value={rows.filter((r) => r.core_update).length}>
                            {t('a newer WordPress is out')}
                        </Tile>
                    </div>
                    <Section flush title={<Title Icon={Package}>{t('Sites')}</Title>} description={t('Updated, with a snapshot first, on each app’s page. A site whose code comes from a repository is updated by its deploy.')}>
                        {rows.length === 0 ? (
                            <p className="p-5 text-sm text-muted-foreground">{t('No app of this server runs WordPress.')}</p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('App')}</TableHead>
                                        <TableHead className="hidden @xl:table-cell">{t('Version')}</TableHead>
                                        <TableHead className="hidden @2xl:table-cell">{t('Updated by')}</TableHead>
                                        <TableHead className="text-right">{t('Waiting')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {rows.map((row) => (
                                        <TableRow key={row.app}>
                                            <TableCell className="align-top">
                                                <AppLink s={s} app={row.app} tab="wordpress" sub={row.domain} />
                                            </TableCell>
                                            <TableCell className="hidden align-top text-sm leading-5 num @xl:table-cell">
                                                {row.version ?? '—'}
                                                {row.core_update && <span className="block text-xs text-warning">{t(':v is out', { v: row.core_update.version })}</span>}
                                            </TableCell>
                                            <TableCell className="hidden align-top text-sm leading-5 @2xl:table-cell">{row.managed === 'git' ? t('its deploy') : t('Cipi, with a snapshot')}</TableCell>
                                            <TableCell className="text-right align-top">
                                                <Badge variant={row.updates > 0 ? 'medium' : 'success'}>{row.updates > 0 ? tn(row.updates, ':count update', ':count updates') : t('up to date')}</Badge>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </Section>
                </div>
            )}
        </SixGate>
    );
}
