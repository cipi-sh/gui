import { Link, usePage } from '@inertiajs/react';
import { Boxes, Plus, RefreshCw, Server as ServerIcon } from 'lucide-react';

import { Copyable, Dot, Empty, Meter, PageHeader, Spinner, Stat } from '@/components/page';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useInit, useScreen } from '@/hooks/use-screen';
import AppLayout from '@/layouts/app-layout';
import { number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { ScreenPayload, SharedProps } from '@/types';

type ServerRow = {
    id: number;
    name: string;
    host: string;
    ip: string | null;
    machine_name: string | null;
    disk: { used: string; total: string; percent: number | null };
};

type State = { serverStatuses: Record<string, { status?: any; error?: string | null }>; loaded: boolean; checkedAt: string | null };

type Data = {
    servers: ServerRow[];
    hasServers: boolean;
    isAdmin: boolean;
    appsOnly: boolean;
    summary: { online: number; apps: number; services: number; services_up: number; versions: string[] };
};

function ServerCard({ server, entry, loaded, open }: { server: ServerRow; entry: State['serverStatuses'][string] | undefined; loaded: boolean; open: (target: string) => void }) {
    const { panel } = usePage<SharedProps>().props;
    const base = `/${panel.prefix}`.replace(/\/+$/, '');
    const status = entry?.status ?? null;
    const error = entry?.error ?? null;
    const cpu = status?.resources?.cpu?.usage_percent != null ? Math.round(Number(status.resources.cpu.usage_percent)) : null;
    const mem = status?.resources?.memory ?? {};
    const memPercent = mem.usage_percent != null ? Math.round(Number(mem.usage_percent)) : null;
    const services: Record<string, string> = status?.services && typeof status.services === 'object' ? status.services : {};
    const down = Object.entries(services).filter(([, state]) => state !== 'running');
    const ip = server.ip || status?.system?.ip || null;
    const php = Array.isArray(status?.php) ? status.php.map((p: any) => p?.version).filter(Boolean).join(' · ') : '';
    const uptime = typeof status?.system?.uptime === 'string' ? status.system.uptime.split(',')[0] : '';

    return (
        <div className="border bg-card p-5 transition-colors hover:border-foreground/30">
            <div className="mb-4 flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <div className="flex items-center gap-2">
                        <Dot tone={!loaded ? 'idle' : error ? 'bad' : down.length ? 'warn' : 'ok'} />
                        <h2 className="truncate text-lg font-semibold">{server.name}</h2>
                        {server.machine_name && (
                            <Badge variant="brand" className="font-mono" title={t("The machine's own name (hostname): what a notification calls this server")}>
                                {server.machine_name}
                            </Badge>
                        )}
                    </div>
                    <p className="mt-0.5 flex items-center gap-1 truncate text-xs text-muted-foreground">
                        <span className="truncate">{server.host}</span>
                        {ip && (
                            <>
                                <span>·</span>
                                <Copyable value={ip} label={t('Copy IP')} className="font-mono" />
                            </>
                        )}
                    </p>
                </div>
                {!loaded ? (
                    <Badge variant="muted">
                        <Spinner className="size-3" /> {t('Checking')}
                    </Badge>
                ) : error ? (
                    <Badge variant="high">{t('Unreachable')}</Badge>
                ) : down.length ? (
                    <Badge variant="medium">{t(':count down', { count: down.length })}</Badge>
                ) : (
                    <Badge variant="success">{t('Healthy')}</Badge>
                )}
            </div>

            {!loaded ? (
                <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    {[t('CPU'), t('Memory'), t('Disk'), t('Apps')].map((label) => (
                        <div key={label}>
                            <p className="text-xs text-muted-foreground uppercase">{label}</p>
                            <div className="mt-1 h-6 w-12 animate-pulse bg-muted" />
                        </div>
                    ))}
                </div>
            ) : error ? (
                <>
                    <Alert variant="destructive">
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                    <div className="mt-4">
                        <Button asChild variant="outline" size="sm">
                            <Link href={`${base}/servers`}>{t('Check connection')}</Link>
                        </Button>
                    </div>
                </>
            ) : (
                <>
                    <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                        <div>
                            <div className="mb-1.5 flex items-baseline justify-between text-xs">
                                <span className="text-muted-foreground uppercase">{t('CPU')}</span>
                                <span className="font-semibold tabular-nums">{cpu ?? '—'}%</span>
                            </div>
                            <Meter percent={cpu} />
                        </div>
                        <div>
                            <div className="mb-1.5 flex items-baseline justify-between text-xs">
                                <span className="text-muted-foreground uppercase">{t('Memory')}</span>
                                <span className="font-semibold tabular-nums">{memPercent ?? '—'}%</span>
                            </div>
                            <Meter percent={memPercent} />
                            {mem.used_mb != null && mem.total_mb != null && (
                                <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                                    {number(mem.used_mb / 1024, 1)} / {number(mem.total_mb / 1024, 1)} GB
                                </p>
                            )}
                        </div>
                        <div>
                            <div className="mb-1.5 flex items-baseline justify-between text-xs">
                                <span className="text-muted-foreground uppercase">{t('Disk')}</span>
                                <span className="font-semibold tabular-nums">{server.disk.percent ?? '—'}%</span>
                            </div>
                            <Meter percent={server.disk.percent} />
                            {server.disk.used !== '' && server.disk.total !== '' && (
                                <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                                    {server.disk.used} / {server.disk.total}
                                </p>
                            )}
                        </div>
                        <div>
                            <div className="mb-1.5 flex items-baseline justify-between text-xs">
                                <span className="text-muted-foreground uppercase">{t('Apps')}</span>
                                <span className="font-semibold tabular-nums">{status?.apps ?? 0}</span>
                            </div>
                            {php && <p className="text-xs text-muted-foreground">PHP {php}</p>}
                        </div>
                    </div>

                    {Object.keys(services).length > 0 && (
                        <div className="mt-4 flex flex-wrap gap-1.5">
                            {Object.entries(services).map(([service, state]) => (
                                <Badge key={service} variant={state === 'running' ? 'muted' : 'high'} title={`${service}: ${state}`}>
                                    <Dot tone={state === 'running' ? 'ok' : 'bad'} className="size-1.5" />
                                    {service}
                                </Badge>
                            ))}
                        </div>
                    )}

                    <div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                        <p className="text-xs text-muted-foreground">
                            {[status?.system?.os, status?.system?.cipi ? `Cipi ${status.system.cipi}` : '', uptime].filter(Boolean).join(' · ')}
                        </p>
                        <div className="flex gap-2">
                            <Button variant="outline" size="sm" onClick={() => open('apps')}>
                                <Boxes /> {t('Apps')}
                            </Button>
                            <Button variant="outline" size="sm" onClick={() => open('server')}>
                                <ServerIcon /> {t('Manage')}
                            </Button>
                        </div>
                    </div>
                </>
            )}
        </div>
    );
}

export default function Dashboard({ screen }: { screen: ScreenPayload<State, Data> }) {
    const { panel } = usePage<SharedProps>().props;
    const base = `/${panel.prefix}`.replace(/\/+$/, '');
    const s = useScreen<State, Data>(screen);
    const { servers, summary, hasServers, isAdmin, appsOnly } = s.data;
    const { loaded, checkedAt, serverStatuses } = s.state;

    // The servers are asked how they are after the page is there: none of them holds it up.
    useInit(() => {
        if (hasServers) {
            void s.call('loadStatuses');
        }
    });

    const offline = servers.length - summary.online;
    const latest = summary.versions.length ? summary.versions[summary.versions.length - 1] : '—';

    return (
        <AppLayout title={t('Dashboard')}>
            <PageHeader
                title={t('Dashboard')}
                subtitle={hasServers ? t('Live status of every connected Cipi server.') : t('Connect your first Cipi server to get started.')}
                actions={
                    hasServers && (
                        <>
                            {checkedAt && <span className="text-xs text-muted-foreground">{t('Updated :time', { time: checkedAt })}</span>}
                            <Button variant="outline" onClick={() => s.call('refresh')} disabled={s.busy}>
                                <RefreshCw className={cn(s.busy && 'animate-spin')} />
                                {t('Refresh')}
                            </Button>
                        </>
                    )
                }
            />

            {!hasServers ? (
                <div className="border bg-card">
                    {isAdmin ? (
                        <Empty
                            icon="servers"
                            title={t('No servers connected yet')}
                            actions={
                                <>
                                    <Button asChild>
                                        <Link href={`${base}/servers`}>
                                            <Plus /> {t('Connect a server')}
                                        </Link>
                                    </Button>
                                    <Button asChild variant="outline">
                                        <a href="https://cipi.sh/docs/gui#gui-requirements" target="_blank" rel="noopener">
                                            {t('Read the setup guide')}
                                        </a>
                                    </Button>
                                </>
                            }
                        >
                            {t('The panel manages your servers through the Cipi REST API. Enable it on a server with cipi api, create a token, then add the connection here.')}
                        </Empty>
                    ) : appsOnly ? (
                        <Empty
                            icon="apps"
                            title={t('Your access is on single apps')}
                            actions={
                                <Button asChild>
                                    <Link href={`${base}/apps`}>
                                        <Boxes /> {t('Open Apps')}
                                    </Link>
                                </Button>
                            }
                        >
                            {t('The servers themselves are not part of it, so there is nothing to show here. Your apps are under Apps.')}
                        </Empty>
                    ) : (
                        <Empty icon="lock" title={t('No access yet')}>
                            {t('An admin of this panel has not given you a server or an app yet.')}
                        </Empty>
                    )}
                </div>
            ) : (
                <>
                    <div className="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
                        <Stat
                            label={t('Servers online')}
                            loading={!loaded}
                            value={
                                <>
                                    {summary.online}
                                    <span className="text-lg text-muted-foreground"> / {servers.length}</span>
                                </>
                            }
                            meta={offline > 0 ? t(':count unreachable', { count: offline }) : t('All reachable')}
                            tone={offline > 0 ? 'danger' : undefined}
                        />
                        <Stat
                            label={t('Apps')}
                            loading={!loaded}
                            value={summary.apps}
                            meta={
                                <Link href={`${base}/apps`} className="text-signal underline-offset-4 hover:underline">
                                    {tn(summary.online, 'across :count server', 'across :count servers')}
                                </Link>
                            }
                        />
                        <Stat
                            label={t('Services running')}
                            loading={!loaded}
                            value={
                                <>
                                    {summary.services_up}
                                    <span className="text-lg text-muted-foreground"> / {summary.services}</span>
                                </>
                            }
                            meta={summary.services_up < summary.services ? t('Some services are down') : t('nginx, databases, workers, fail2ban')}
                            tone={summary.services_up < summary.services ? 'danger' : undefined}
                        />
                        <Stat
                            label={t('Cipi version')}
                            loading={!loaded}
                            value={latest}
                            meta={summary.versions.length > 1 ? t('Mixed: :versions', { versions: summary.versions.join(', ') }) : t('Same on every server')}
                        />
                    </div>

                    <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
                        {servers.map((server) => (
                            <ServerCard
                                key={server.id}
                                server={server}
                                entry={serverStatuses?.[String(server.id)]}
                                loaded={loaded}
                                open={(target) => void s.call('open', server.id, target)}
                            />
                        ))}
                    </div>
                </>
            )}
        </AppLayout>
    );
}
