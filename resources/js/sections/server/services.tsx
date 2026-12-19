import { Link } from '@inertiajs/react';
import { Database, RefreshCw, ShieldCheck, Trash2 } from 'lucide-react';

import { Cards, Section, TableActions } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import { LogForwardCard, SwapCard, sixHas } from './six-cards';
import { appUrl, stateTone, type SectionProps } from './types';

const USES: Record<string, string> = { own: 'Its own', shared: 'Shared', external: 'Elsewhere', none: 'None' };

/** Valkey per app: who shares the server's instance, who has its own. */
function Valkey({ s, ask }: SectionProps) {
    const st = s.state;
    const can = s.data.canManage;
    const valkey = st.valkey;
    const apps: any[] = (valkey?.apps ?? []).filter((app: any) => app && typeof app === 'object');
    const shared: string[] = s.data.tab.valkeyShared ?? [];
    const own = apps.filter((app) => app.uses === 'own').length;
    const port = Number(valkey?.shared_port ?? 6379);
    const others = Math.max(0, shared.length - 1);

    return (
        <Section
            flush
            title={
                <span className="flex flex-wrap items-center gap-2">
                    <Database className="size-4 shrink-0 text-muted-foreground" />
                    {t('Valkey per app')}
                    {valkey != null && apps.length > 0 && <Badge variant={shared.length === 0 ? 'success' : 'medium'}>{shared.length === 0 ? t('Every app isolated') : t(':count on the shared instance', { count: shared.length })}</Badge>}
                </span>
            }
            description={t("Cache, sessions and queues of a Laravel app live in Valkey. On the server's shared instance every app holds the same password, so each one can read and write the others' keys. An app with an instance of its own — its port, its password, its memory limit — cannot.")}
            actions={
                can &&
                valkey != null &&
                (shared.length > 0 ? (
                    <Button
                        variant="outline"
                        onClick={() =>
                            ask({
                                title: t('Give :apps an instance of its own each?', { apps: shared.join(', ') }),
                                body: t('Each app goes into maintenance mode for the seconds its keys take to copy, and its workers restart.'),
                                confirm: t('Isolate'),
                                run: () => void s.call('isolateAllValkey'),
                            })
                        }
                    >
                        <ShieldCheck /> {shared.length === 1 ? t('Isolate :app', { app: shared[0] }) : t('Isolate all :count', { count: shared.length })}
                    </Button>
                ) : (
                    own > 0 &&
                    !st.valkeyFlushed && (
                        <Button
                            variant="outline"
                            onClick={() =>
                                ask({
                                    title: t('Delete every key in the shared Valkey (127.0.0.1::port) and change its password?', { port }),
                                    body: t('No app uses it any more: what it holds is their old cache, sessions and jobs.'),
                                    confirm: t('Empty it'),
                                    danger: true,
                                    run: () => void s.call('flushSharedValkey'),
                                })
                            }
                        >
                            <Trash2 /> {t('Empty the shared instance')}
                        </Button>
                    )
                ))
            }
        >
            {st.valkeyUnavailable ? (
                <p className="p-5 text-sm text-muted-foreground">{tServer(st.valkeyUnavailable)}</p>
            ) : apps.length === 0 ? (
                <p className="p-5 text-sm text-muted-foreground">{t('No Laravel app on this server.')}</p>
            ) : (
                <>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('App')}</TableHead>
                                <TableHead>{t('Uses')}</TableHead>
                                <TableHead className="hidden @2xl:table-cell">{t('Instance')}</TableHead>
                                <TableHead className="hidden text-right @3xl:table-cell">{t('Memory')}</TableHead>
                                <TableHead className="hidden text-right @3xl:table-cell">{t('Keys')}</TableHead>
                                {can && <TableHead className="text-right">{t('Actions')}</TableHead>}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {apps.map((row) => {
                                const uses = String(row.uses ?? 'none');
                                const app = String(row.app ?? '');

                                return (
                                    <TableRow key={app}>
                                        <TableCell>
                                            <Link href={appUrl(s, app)} className="font-mono text-[0.8125rem] font-medium hover:underline">
                                                {app}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant={uses === 'own' ? 'success' : uses === 'shared' ? 'medium' : 'muted'}>{t(USES[uses] ?? uses)}</Badge>
                                        </TableCell>
                                        <TableCell className="hidden @2xl:table-cell">
                                            {uses === 'own' && row.port ? (
                                                <span className="flex items-center gap-2 font-mono text-[0.8125rem]">
                                                    127.0.0.1:{Number(row.port)}
                                                    {row.instance !== 'running' && <Badge variant="destructive">{row.instance ?? 'stopped'}</Badge>}
                                                </span>
                                            ) : uses === 'shared' ? (
                                                <span>
                                                    <span className="font-mono text-[0.8125rem]">127.0.0.1:{port}</span> <span className="text-xs text-muted-foreground">· {tn(others, 'with :count other', 'with :count others')}</span>
                                                </span>
                                            ) : uses === 'external' ? (
                                                <span className="text-xs text-muted-foreground">{t('another host, or a REDIS_URL — as its .env says')}</span>
                                            ) : (
                                                <span className="text-muted-foreground">—</span>
                                            )}
                                        </TableCell>
                                        <TableCell className="hidden text-right num @3xl:table-cell">{row.memory ?? '—'}</TableCell>
                                        <TableCell className="hidden text-right num @3xl:table-cell">{row.keys != null ? Number(row.keys).toLocaleString('en') : '—'}</TableCell>
                                        {can && (
                                            <TableCell>
                                                <TableActions>
                                                    {uses === 'shared' && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                ask({
                                                                    title: t('Give :app its own Valkey instance?', { app }),
                                                                    body: t('It goes into maintenance mode for the seconds its keys take to copy, and its workers restart.'),
                                                                    confirm: t('Isolate'),
                                                                    run: () => void s.call('isolateValkey', app),
                                                                })
                                                            }
                                                        >
                                                            <ShieldCheck /> {t('Isolate')}
                                                        </Button>
                                                    )}
                                                    {uses === 'own' && (
                                                        <>
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={() =>
                                                                    ask({
                                                                        title: t('Move :app back to the shared Valkey and remove its instance?', { app }),
                                                                        body: t('Every other app on the shared instance can then read its cache, sessions and queues.'),
                                                                        confirm: t('Share again'),
                                                                        run: () => void s.call('shareValkey', app),
                                                                    })
                                                                }
                                                            >
                                                                {t('Share again')}
                                                            </Button>
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={() => ask({ title: t('Restart the Valkey of :app?', { app }), body: t('It saves on the way down and loads on the way up.'), confirm: t('Restart'), run: () => void s.call('restartValkey', app) })}
                                                            >
                                                                <RefreshCw /> {t('Restart')}
                                                            </Button>
                                                        </>
                                                    )}
                                                </TableActions>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                    <p className="border-t px-5 py-3 text-xs leading-relaxed text-muted-foreground">
                        {shared.length > 0
                            ? tx("**Isolate** copies the app's keys to a new instance with the app in maintenance mode for those seconds, points its `.env` at it and restarts its workers — nobody is signed out, no queued job is lost. New Laravel apps get their own instance from the start.")
                            : st.valkeyFlushed
                              ? tx('Shared instance emptied: its new password is on the server only — `sudo cipi credentials`.')
                              : own > 0
                                ? tx('No app uses the shared instance any more. It still holds their old keys, and every app has seen its password: **Empty the shared instance** deletes them and changes it. The new password stays on the server (`sudo cipi credentials`).')
                                : null}{' '}
                        {tx('No password travels through the panel. On the server: `sudo cipi valkey list`.')}
                    </p>
                </>
            )}
        </Section>
    );
}

export function Services({ s, ask }: SectionProps) {
    const st = s.state;
    const can = s.data.canManage;
    const services: any[] = st.services ?? [];

    return (
        <div className="grid gap-4">
            <Section flush title={t('Services')}>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Service')}</TableHead>
                            <TableHead>{t('State')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">{t('Since')}</TableHead>
                            {can && <TableHead className="text-right">{t('Actions')}</TableHead>}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {services.length === 0 ? (
                            <TableRow>
                                <TableCell colSpan={can ? 4 : 3} className="py-8 text-center text-sm text-muted-foreground">
                                    {t('No services returned.')}
                                </TableCell>
                            </TableRow>
                        ) : (
                            services.map((service) => {
                                const state = String(service.status ?? 'unknown');

                                return (
                                    <TableRow key={service.name}>
                                        <TableCell className="font-mono text-[0.8125rem] font-medium">{service.name}</TableCell>
                                        <TableCell>
                                            <Badge variant={stateTone(state)}>{state.replace(/_/g, ' ')}</Badge>
                                        </TableCell>
                                        <TableCell className="hidden text-sm text-muted-foreground @xl:table-cell">{service.since ?? '—'}</TableCell>
                                        {can && (
                                            <TableCell>
                                                <TableActions>
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        disabled={state === 'not_installed'}
                                                        onClick={() => ask({ title: t('Restart :name?', { name: service.name }), confirm: t('Restart'), run: () => void s.call('restartService', service.name) })}
                                                    >
                                                        <RefreshCw /> {t('Restart')}
                                                    </Button>
                                                </TableActions>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                );
                            })
                        )}
                    </TableBody>
                </Table>
            </Section>

            {(st.valkey != null || st.valkeyUnavailable) && <Valkey s={s} ask={ask} />}
            {(sixHas(s, 'swap') || sixHas(s, 'logforward')) && (
                <Cards cols={2}>
                    {sixHas(s, 'swap') && <SwapCard s={s} ask={ask} />}
                    {sixHas(s, 'logforward') && <LogForwardCard s={s} ask={ask} />}
                </Cards>
            )}
        </div>
    );
}
