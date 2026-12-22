import { Link } from '@inertiajs/react';
import { ArrowRight, CircleCheck } from 'lucide-react';

import { Detail, Details } from '@/components/details';
import { Notice } from '@/components/notice';
import { ServerCommand } from '@/components/on-the-server';
import { Cards, Copyable, Dot, Meter, Section, TableActions } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { t, tn } from '@/lib/i18n';

import { appUrl, stateTone, type SectionProps } from './types';

/** A resource in use: its name, how full, the bar, and what the figure is of. */
function Gauge({ label, percent, children }: { label: string; percent: number; children?: React.ReactNode }) {
    return (
        <div>
            <div className="mb-1.5 flex items-baseline justify-between text-sm">
                <span>{label}</span>
                <span className="num font-medium">{percent}%</span>
            </div>
            <Meter percent={percent} />
            {/* The line under the bar is kept, empty, so three gauges are three equal rows. */}
            <p className="mt-1.5 min-h-4 text-xs text-muted-foreground">{children}</p>
        </div>
    );
}

export function Overview({ s, ask }: SectionProps) {
    const st = s.state;
    const d = s.data;
    const sys = st.status?.system ?? {};
    const res = st.status?.resources ?? {};
    const disk = res.disk ?? {};
    const mem = res.memory ?? {};
    const cpu = Math.round(Number(res.cpu?.usage_percent ?? 0));
    const checks: any[] = Array.isArray(st.monitor?.checks) ? st.monitor.checks : [];
    const alerts = checks.filter((check) => ['warn', 'crit', 'fail'].includes(check.state));
    const failing: any[] = (st.healthChecks ?? []).filter((check: any) => check.state === 'fail');
    const ip = sys.ip ?? d.server.ip;
    const ipv6 = typeof sys.ipv6 === 'string' && sys.ipv6.includes(':') ? sys.ipv6 : null;
    const reported = Object.entries(st.status?.services ?? {}).map(([name, status]) => ({ name, status, since: null }));
    const services: any[] = ((st.services ?? []).length > 0 ? st.services : reported).slice(0, 9);
    const php: any[] = Array.isArray(st.status?.php) ? st.status.php : [];
    const go = (tab: string) => void s.load('setTab', tab);

    return (
        <div className="grid gap-4">
            {/* On because it was before the update, not because somebody wants it: asked until somebody says. */}
            {d.canManage && st.accessCommands?.supported && st.accessCommands.enabled && !st.accessCommands.chosen && (
                <Notice
                    type="warn"
                    title={t('This panel may give access to this server')}
                    actions={
                        <Button variant="outline" size="sm" onClick={() => go('ip')}>
                            {t('What it may do')}
                        </Button>
                    }
                >
                    <p>{t('It can add SSH keys, send apps elsewhere, join a mesh network and change where backups go — so whoever takes over the panel, or its token, can too. Turn that off at the shell of the server, unless you use it from here:')}</p>
                    <div>
                        <ServerCommand command="sudo cipi api access-commands off" />
                    </div>
                </Notice>
            )}
            <Cards cols={3}>
                <Section title={t('System')}>
                    <Details>
                        <Detail label={t('Name here')}>{d.server.name}</Detail>
                        <Detail label={t('Hostname')}>{sys.hostname ? <Copyable value={sys.hostname} label={t('Copy hostname')} className="font-mono text-[0.8125rem]" /> : '—'}</Detail>
                        <Detail label={t('OS')}>{sys.os ?? '—'}</Detail>
                        <Detail label="Cipi">{sys.cipi ?? '—'}</Detail>
                        <Detail label={t('Public IP')}>{ip ? <Copyable value={ip} label={t('Copy IP')} className="font-mono text-[0.8125rem]" /> : '—'}</Detail>
                        {/* For the AAAA record of a domain: every vhost listens on IPv6 too. */}
                        {ipv6 && (
                            <Detail label={t('Public IPv6')}>
                                <Copyable value={ipv6} label={t('Copy IPv6')} className="font-mono text-[0.8125rem]" />
                            </Detail>
                        )}
                        <Detail label={t('Uptime')}>{sys.uptime ? String(sys.uptime).replace(/^up\s+/, '') : '—'}</Detail>
                        <Detail label={t('Apps')}>
                            <Link href={d.urls.apps} className="text-signal underline-offset-2 hover:underline">
                                {st.status?.apps ?? 0}
                            </Link>
                        </Detail>
                    </Details>
                </Section>

                <Section title={t('Resources')}>
                    <div className="grid gap-4">
                        <Gauge label="CPU" percent={cpu} />
                        <Gauge label={t('Memory')} percent={Math.round(Number(mem.usage_percent ?? 0))}>
                            {mem.used_mb != null && mem.total_mb != null && `${Number(mem.used_mb).toLocaleString('en')} / ${Number(mem.total_mb).toLocaleString('en')} MB`}
                        </Gauge>
                        <Gauge label={t('Disk /')} percent={Math.round(Number(disk.usage_percent ?? 0))}>
                            {disk.used ?? '?'} / {disk.total ?? '?'} —{' '}
                            <button type="button" className="text-signal underline-offset-2 hover:underline" onClick={() => go('disk')}>
                                {t('per-app usage')} →
                            </button>
                        </Gauge>
                    </div>
                </Section>

                <Section title={t('Attention')}>
                    {alerts.length === 0 && failing.length === 0 ? (
                        <p className="flex items-start gap-2 text-sm text-muted-foreground">
                            <CircleCheck className="mt-0.5 size-4 shrink-0 text-signal" /> {t('No monitor alerts or failing healthchecks.')}
                        </p>
                    ) : (
                        <ul className="divide-y text-sm">
                            {alerts.map((check) => (
                                <li key={`m-${check.check}`} className="flex items-center justify-between gap-3 py-2 first:pt-0 last:pb-0">
                                    <span className="min-w-0 truncate">
                                        {t('monitor')} · {check.check}
                                    </span>
                                    <Badge variant={stateTone(check.state)}>{check.state}</Badge>
                                </li>
                            ))}
                            {failing.map((check) => (
                                <li key={`h-${check.app}`} className="flex items-center justify-between gap-3 py-2 first:pt-0 last:pb-0">
                                    <Link href={appUrl(s, check.app)} className="min-w-0 truncate text-signal underline-offset-2 hover:underline">
                                        {t('health')} · {check.app}
                                    </Link>
                                    <Badge variant="destructive">{tn(Number(check.failcount ?? 0), ':count fail', ':count fails')}</Badge>
                                </li>
                            ))}
                        </ul>
                    )}
                    <div className="mt-4 flex flex-wrap gap-2 border-t pt-4">
                        <Button variant="outline" size="sm" onClick={() => go('monitor')}>
                            {t('Monitor')}
                        </Button>
                        <Button variant="outline" size="sm" onClick={() => go('health')}>
                            {t('Healthchecks')}
                        </Button>
                    </div>
                </Section>
            </Cards>

            <Cards cols="aside">
                <Section
                    title={t('Services')}
                    flush
                    actions={
                        <Button variant="ghost" onClick={() => go('services')}>
                            {t('All services')} <ArrowRight />
                        </Button>
                    }
                >
                    <ul className="divide-y">
                        {services.map((service) => (
                            <li key={service.name} className="flex min-h-12 items-center gap-3 px-5 py-1.5 text-sm">
                                <Dot tone={service.status === 'running' ? 'ok' : service.status === 'not_installed' ? 'idle' : 'bad'} />
                                <span className="min-w-0 flex-1 truncate font-mono text-[0.8125rem]">{service.name}</span>
                                <span className="hidden text-xs text-muted-foreground sm:inline">
                                    {service.status ?? ''}
                                    {service.since ? ` · ${t('since :when', { when: service.since })}` : ''}
                                </span>
                                {d.canManage && (
                                    <TableActions>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            disabled={service.status === 'not_installed'}
                                            onClick={() => ask({ title: t('Restart :name?', { name: service.name }), confirm: t('Restart'), run: () => void s.call('restartService', service.name) })}
                                        >
                                            {t('Restart')}
                                        </Button>
                                    </TableActions>
                                )}
                            </li>
                        ))}
                    </ul>
                </Section>

                <Section
                    title="PHP-FPM"
                    flush
                    actions={
                        <Button variant="ghost" onClick={() => go('php')}>
                            {t('Manage')} <ArrowRight />
                        </Button>
                    }
                >
                    <ul className="divide-y">
                        {php.length === 0 ? (
                            <li className="px-5 py-3 text-sm text-muted-foreground">{t('No PHP information.')}</li>
                        ) : (
                            php.map((row) => (
                                <li key={row.version} className="flex min-h-12 items-center justify-between gap-3 px-5 py-1.5 text-sm">
                                    <span className="font-medium">PHP {row.version ?? '?'}</span>
                                    <span className="text-xs text-muted-foreground">
                                        {tn(Number(row.pools ?? 0), ':count pool', ':count pools')} · {row.status ?? ''}
                                    </span>
                                </li>
                            ))
                        )}
                    </ul>
                </Section>
            </Cards>
        </div>
    );
}
