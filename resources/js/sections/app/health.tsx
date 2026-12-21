import { CircleX, Clock, Cpu, Database, Heart, Info, RefreshCw, TriangleAlert, Zap } from 'lucide-react';
import type { ReactNode } from 'react';

import { Detail, Details, Hint } from '@/components/details';
import { Notice } from '@/components/notice';
import { PhpIni } from '@/components/php-ini';
import { Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { ago, number } from '@/lib/format';
import { t, tn, tServer } from '@/lib/i18n';

import type { SectionProps } from './types';

export function Php({ s, ask }: SectionProps) {
    return <PhpIni s={s} view={s.data.tab.ini} ask={ask} />;
}

function Card({ icon, title, children }: { icon: ReactNode; title: string; children: ReactNode }) {
    return (
        <div className="border border-border">
            <h3 className="flex items-center gap-2 border-b border-border px-4 py-2.5 text-sm font-semibold [&_svg]:size-4">
                {icon} {title}
            </h3>
            <div className="p-4">{children}</div>
        </div>
    );
}

/** How the app is doing inside (cipi app status): what the HTTP check cannot see. */
export function Health({ s }: SectionProps) {
    const st = s.state;
    const status = s.data.tab.status;
    const sched = status?.scheduler;
    const valkey = status?.valkey;

    return (
        <Section
            title={
                <span className="flex items-center gap-2">
                    <Heart className="size-4" /> {t('Health')}
                </span>
            }
            description={t('What the HTTP check cannot see: the scheduler, the processes beside the app, the size of its data, what is wrong in its .env. Measured now, on the server.')}
            actions={
                <Button variant="outline" size="sm" disabled={s.isBusy('loadAppStatus')} onClick={() => void s.call('loadAppStatus')}>
                    <RefreshCw /> {t('Check again')}
                </Button>
            }
        >
            {!st.appStatusLoaded ? (
                <Skeleton className="h-48 w-full" />
            ) : st.appStatusUnavailable ? (
                <Notice type="info">{tServer(st.appStatusUnavailable)}</Notice>
            ) : status ? (
                <div className="grid gap-4">
                    {/* What is wrong first: nothing to read further when the list is empty. */}
                    <div className="border border-border">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-2.5">
                            <h3 className="flex flex-wrap items-center gap-2 text-sm font-semibold">
                                {t('Checks')}
                                {status.crit > 0 && <Badge variant="destructive">{tn(status.crit, ':count to fix', ':count to fix')}</Badge>}
                                {status.warn > 0 && <Badge variant="medium">{tn(status.warn, ':count to look at', ':count to look at')}</Badge>}
                                {status.crit === 0 && status.warn === 0 && <Badge variant="success">{t('All good')}</Badge>}
                            </h3>
                            {status.checked_at && <p className="text-xs text-muted-foreground">{t('Checked :when', { when: ago(status.checked_at) })}</p>}
                        </div>
                        {status.checks.length === 0 ? (
                            <p className="p-4 text-sm text-muted-foreground">{t('Nothing found in the .env or the setup of this app.')}</p>
                        ) : (
                            <ul className="divide-y divide-border">
                                {status.checks.map((check: any, i: number) => (
                                    <li key={`${check.check}-${i}`} className="flex items-start gap-2.5 px-4 py-2.5 text-sm">
                                        {check.level === 'crit' ? (
                                            <CircleX className="mt-0.5 size-4 shrink-0 text-danger" />
                                        ) : check.level === 'warn' ? (
                                            <TriangleAlert className="mt-0.5 size-4 shrink-0 text-warning" />
                                        ) : (
                                            <Info className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                        )}
                                        <span>{tServer(check.message)}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <div className="grid items-start gap-4 lg:grid-cols-2">
                        <Card icon={<Clock />} title={t('Scheduler')}>
                            <Details>
                                <Detail label={t('State')}>
                                    <Badge variant={sched.tone}>{t(sched.label)}</Badge>
                                </Detail>
                                {sched.state !== 'n/a' && sched.enabled && (
                                    <>
                                        <Detail label={t('Last run')}>
                                            {sched.last_run ? (
                                                <>
                                                    {sched.age} <span className="text-xs text-muted-foreground">· {sched.last_run}</span>
                                                </>
                                            ) : (
                                                <span className="text-muted-foreground">{t('None recorded yet')}</span>
                                            )}
                                        </Detail>
                                        {sched.last_exit !== null && <Detail label={t('Exit code')}>{sched.last_exit}</Detail>}
                                    </>
                                )}
                            </Details>
                            {sched.state === 'late' && <Hint className="mt-3">{t('It runs every minute: no run for longer than that means cron is not calling it, or a run never ends.')}</Hint>}
                            {sched.state === 'failing' && <Hint className="mt-3">{t("The last schedule:run ended with an error: the app's log says which task.")}</Hint>}
                        </Card>

                        <Card icon={<Cpu />} title={t('Processes')}>
                            {status.processes.length === 0 ? (
                                <p className="text-sm text-muted-foreground">{t('No process runs beside this app: no queue worker, Horizon, Reverb or server of its own.')}</p>
                            ) : (
                                <ul className="divide-y divide-border">
                                    {status.processes.map((proc: any, i: number) => (
                                        <li key={`${proc.name}-${i}`} className="flex items-center justify-between gap-3 py-1.5 text-sm first:pt-0 last:pb-0">
                                            <span className="min-w-0 truncate font-mono text-[0.8125rem]" title={proc.name}>{proc.name}</span>
                                            <span className="flex shrink-0 items-center gap-3">
                                                <span className="text-xs whitespace-nowrap text-muted-foreground">{proc.role}</span>
                                                <Badge variant={proc.tone}>{proc.state}</Badge>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>

                        <Card icon={<Database />} title={t('Databases')}>
                            {status.databases.length === 0 ? (
                                <p className="text-sm text-muted-foreground">{t('No database belongs to this app.')}</p>
                            ) : (
                                <ul className="divide-y divide-border">
                                    {status.databases.map((db: any, i: number) => (
                                        <li key={`${db.name}-${i}`} className="flex items-center justify-between gap-3 py-1.5 text-sm first:pt-0 last:pb-0">
                                            <span className="min-w-0 truncate font-mono text-[0.8125rem]">{db.name}</span>
                                            <span className="flex items-center gap-3 text-xs text-muted-foreground">
                                                <span>{db.engine}</span>
                                                <span className="text-sm text-foreground num">{db.size}</span>
                                                {db.tables !== null && <span>{tn(db.tables, ':count table', ':count tables')}</span>}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>

                        <Card icon={<Zap />} title="Valkey">
                            {!valkey ? (
                                <p className="text-sm text-muted-foreground">{t("This app does not use the server's Valkey.")}</p>
                            ) : !valkey.reachable ? (
                                <p className="text-sm text-danger">{t('The Valkey on port :port does not answer.', { port: valkey.port })}</p>
                            ) : (
                                <Details>
                                    <Detail label={t('Instance')}>
                                        {valkey.own ? t('Its own') : t('Shared')} <span className="text-xs text-muted-foreground">· {t('port :port', { port: valkey.port })}</span>
                                    </Detail>
                                    <Detail label={t('Memory')}>
                                        {valkey.used}
                                        {valkey.max && <span className="text-xs text-muted-foreground"> {t('of :size', { size: valkey.max })}</span>}
                                    </Detail>
                                    <Detail label={t('Keys')}>{valkey.keys !== null ? number(valkey.keys) : '—'}</Detail>
                                </Details>
                            )}
                        </Card>
                    </div>
                </div>
            ) : null}
        </Section>
    );
}
