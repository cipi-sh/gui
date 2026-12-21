import { Link } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';

import { Notice } from '@/components/notice';
import { Cards, Meter, Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import { appUrl, type SectionProps } from './types';

type AppRow = { app: string; files: string; database: string; total: string; share: number; limit: number | null; limit_percent: number | null; over: boolean };
type Engine = { engine: string; label: string; note: string; on_disk: string | null; memory: string | null; items: { name: string; count: string | null; size: string }[] };

const two = (value: unknown) => Number(value ?? 0).toFixed(2);

/** A figure and what it is of: the three at the top of the page are one row, one height. */
function Figure({ label, value, children }: { label: string; value: React.ReactNode; children: React.ReactNode }) {
    return (
        <div className="border bg-card p-4">
            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{label}</p>
            <div className="mt-1 text-2xl font-bold tracking-tight">{value}</div>
            <div className="mt-1.5 text-xs leading-relaxed text-muted-foreground">{children}</div>
        </div>
    );
}

export function Disk({ s }: SectionProps) {
    const st = s.state;
    const fs = st.disk?.disk ?? {};
    const percent = Math.round(Number(fs.used_percent ?? 0));
    const size = two(fs.size_gb);
    const mount = fs.mount ?? '/';
    const apps: AppRow[] = s.data.tab.apps ?? [];
    const engines: Engine[] = s.data.tab.engines ?? [];
    const over = apps.filter((row) => row.over).length;

    return (
        <div className="grid gap-4">
            <div className="grid gap-4 md:grid-cols-3">
                <Figure label={t('Filesystem :mount', { mount })} value={`${percent}%`}>
                    <Meter percent={percent} className="mb-2" />
                    {t(':used / :size GB used · :free GB free', { used: two(fs.used_gb), size, free: two(fs.free_gb) })}
                </Figure>
                <Figure label={t('All apps')} value={`${two(st.disk?.apps_total_gb)} GB`}>
                    {t(':percent% of the disk', { percent: st.disk?.apps_percent ?? 0 })} · {tn(apps.length, ':count app', ':count apps')}
                    {over > 0 && <span className="text-danger"> · {t(':count over the limit', { count: over })}</span>}
                </Figure>
                <Figure label={t('Everything else')} value={`${two(st.disk?.other_gb)} GB`}>
                    {t(':percent% — system, packages, logs, local backups, other databases', { percent: st.disk?.other_percent ?? 0 })}
                </Figure>
            </div>

            <Section
                flush
                title={t('Apps')}
                description={tx('Files are the app home (releases, shared storage, logs); the database is the one named after the app, plus `DB_DATABASE` of `shared/.env` when it points elsewhere. Largest first, as a share of the :size GB on :mount.', { size, mount })}
                actions={
                    <Button variant="outline" onClick={() => void s.call('refresh')} disabled={s.isBusy('refresh')}>
                        <RefreshCw className={cn(s.isBusy('refresh') && 'animate-spin')} /> {t('Measure again')}
                    </Button>
                }
            >
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('App')}</TableHead>
                            <TableHead className="hidden text-right @xl:table-cell">{t('Files')}</TableHead>
                            <TableHead className="hidden text-right @xl:table-cell">{t('Database')}</TableHead>
                            <TableHead className="text-right">{t('Total')}</TableHead>
                            <TableHead className="hidden w-48 @2xl:table-cell">{t('Disk')}</TableHead>
                            <TableHead className="text-right">{t('Limit')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {apps.length === 0 ? (
                            <TableRow>
                                <TableCell colSpan={6} className="py-8 text-center text-sm text-muted-foreground">
                                    {t('No apps yet.')}
                                </TableCell>
                            </TableRow>
                        ) : (
                            apps.map((row) => (
                                <TableRow key={row.app}>
                                    <TableCell>
                                        <Link href={appUrl(s, row.app)} className="font-mono text-[0.8125rem] font-medium hover:underline">
                                            {row.app}
                                        </Link>
                                    </TableCell>
                                    <TableCell className="hidden text-right num @xl:table-cell">{row.files}</TableCell>
                                    <TableCell className="hidden text-right num @xl:table-cell">{row.database}</TableCell>
                                    <TableCell className="text-right font-medium num">{row.total}</TableCell>
                                    <TableCell className="hidden @2xl:table-cell">
                                        <div className="flex items-center gap-3">
                                            <Meter percent={row.share} className="flex-1" />
                                            <span className="w-12 text-right text-xs text-muted-foreground num">{row.share.toFixed(1)}%</span>
                                        </div>
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {row.limit === null ? (
                                            <span className="text-muted-foreground">—</span>
                                        ) : (
                                            <Badge variant={row.over ? 'destructive' : (row.limit_percent ?? 0) >= 90 ? 'medium' : 'muted'} className="num">
                                                {row.limit} GB · {row.limit_percent}%{row.over ? ` · ${t('over')}` : ''}
                                            </Badge>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
                <p className="border-t px-5 py-3 text-xs leading-relaxed text-muted-foreground">
                    {tx('Measured when this tab opens. Soft limit per app: `sudo cipi app limits <app> --disk=<GB>` on the host — the monitor check `app_disk` warns at 90% and alerts when over; nothing is blocked.')}
                </p>
            </Section>

            {st.diskDbsError && <Notice type="warn">{t('Database sizes: :error', { error: tServer(st.diskDbsError) })}</Notice>}

            {engines.length === 0 ? (
                !st.diskDbsError && <p className="text-sm text-muted-foreground">{t('No database engine found.')}</p>
            ) : (
                <Cards cols={2}>
                    {engines.map((engine) => {
                        const search = engine.engine === 'meilisearch';
                        const valkey = engine.engine === 'valkey';
                        const counted = valkey || search;

                        return (
                            <Section
                                key={engine.engine}
                                flush
                                title={engine.label}
                                description={`${search ? tn(engine.items.length, ':count index', ':count indexes') : tn(engine.items.length, ':count database', ':count databases')}${engine.note ? ` · ${engine.note}` : ''}`}
                                actions={engine.on_disk && <Badge variant="muted">{t(':size on disk', { size: engine.on_disk })}</Badge>}
                            >
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{search ? t('Index') : t('Database')}</TableHead>
                                            {counted && <TableHead className="text-right">{valkey ? t('Keys') : t('Documents')}</TableHead>}
                                            <TableHead className="text-right">{t('Size')}</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {engine.items.length === 0 ? (
                                            <TableRow>
                                                <TableCell colSpan={counted ? 3 : 2} className="py-6 text-center text-sm text-muted-foreground">
                                                    {search ? t('No indexes.') : valkey ? t('No keys stored.') : t('No databases.')}
                                                </TableCell>
                                            </TableRow>
                                        ) : (
                                            engine.items.map((item) => (
                                                <TableRow key={item.name}>
                                                    <TableCell className="font-mono text-[0.8125rem]">{item.name}</TableCell>
                                                    {counted && <TableCell className="text-right num">{item.count ?? '—'}</TableCell>}
                                                    <TableCell className="text-right num">{item.size}</TableCell>
                                                </TableRow>
                                            ))
                                        )}
                                        {engine.memory && (
                                            // A cell a column, as in the rows above: the figure stays under "Size".
                                            <TableRow>
                                                <TableCell className="text-muted-foreground">{t('Memory in use')}</TableCell>
                                                {counted && <TableCell />}
                                                <TableCell className="text-right num">{engine.memory}</TableCell>
                                            </TableRow>
                                        )}
                                    </TableBody>
                                </Table>
                            </Section>
                        );
                    })}
                </Cards>
            )}
        </div>
    );
}
