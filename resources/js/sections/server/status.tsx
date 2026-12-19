import { Link } from '@inertiajs/react';

import { Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { t, tn } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import { appUrl, stateTone, type SectionProps } from './types';

/** Server → Health: the HTTP healthcheck of each app, as the server last ran it. */
export function Health({ s }: SectionProps) {
    const checks: any[] = s.state.healthChecks ?? [];

    return (
        <Section
            flush
            title={t('HTTP healthchecks')}
            description={tx("Every 5 minutes, and right after each app's deploys (the deploy's verdict reports it); three failures in a row notify `health_fail`. Configure them per app.")}
        >
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('App')}</TableHead>
                        <TableHead className="hidden @xl:table-cell">URL</TableHead>
                        <TableHead className="hidden text-right @2xl:table-cell">{t('Expect')}</TableHead>
                        <TableHead className="text-right">{t('State')}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {checks.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={4} className="py-8 text-center text-sm text-muted-foreground">
                                {t("No healthchecks yet — enable one from an app's overview.")}
                            </TableCell>
                        </TableRow>
                    ) : (
                        checks.map((check) => (
                            <TableRow key={check.app}>
                                <TableCell>
                                    <Link href={appUrl(s, check.app)} className="font-mono text-[0.8125rem] font-medium hover:underline">
                                        {check.app}
                                    </Link>
                                    <span className="block max-w-44 truncate font-mono text-xs text-muted-foreground @xl:hidden">{check.url ?? ''}</span>
                                    {Number(check.failcount ?? 0) > 0 && <span className="block text-xs text-danger @xl:hidden">{tn(Number(check.failcount), ':count fail', ':count fails')}</span>}
                                </TableCell>
                                <TableCell className="hidden max-w-md truncate font-mono text-[0.8125rem] @xl:table-cell">{check.url ?? ''}</TableCell>
                                <TableCell className="hidden text-right num @2xl:table-cell">{check.expect ?? 200}</TableCell>
                                <TableCell>
                                    <span className="flex items-center justify-end gap-2">
                                        {Number(check.failcount ?? 0) > 0 && <span className="hidden text-xs text-danger @xl:inline">{tn(Number(check.failcount), ':count fail', ':count fails')}</span>}
                                        <Badge variant={check.state ? stateTone(check.state) : 'muted'}>{check.state ? String(check.state).toUpperCase() : t('Pending')}</Badge>
                                    </span>
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </Section>
    );
}

type Check = { check: string; state: string; enabled: boolean; thresholds: string; last_alert: string | null };

/** Server → Monitor: the checks the server runs on itself. */
export function Monitor({ s }: SectionProps) {
    const checks: Check[] = s.data.tab.checks ?? [];
    const reminder = s.data.tab.reminder;

    return (
        <Section
            flush
            title={t('System monitor')}
            description={
                reminder != null
                    ? tx('Runs every 5 minutes, alerts on state changes and reminds every :minutes min while failing. Tune with `sudo cipi monitor set`.', { minutes: reminder })
                    : tx('Runs every 5 minutes, alerts on state changes. Tune with `sudo cipi monitor set`.')
            }
        >
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('Check')}</TableHead>
                        <TableHead>{t('State')}</TableHead>
                        <TableHead className="hidden @2xl:table-cell">{t('Thresholds')}</TableHead>
                        <TableHead className="hidden text-right @xl:table-cell">{t('Last alert')}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {checks.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={4} className="py-8 text-center text-sm text-muted-foreground">
                                {t('No checks returned.')}
                            </TableCell>
                        </TableRow>
                    ) : (
                        checks.map((check) => (
                            <TableRow key={check.check}>
                                <TableCell className="font-mono text-[0.8125rem] font-medium">{check.check}</TableCell>
                                <TableCell>
                                    <span className="flex items-center gap-2">
                                        <Badge variant={stateTone(check.state)}>{check.state}</Badge>
                                        {!check.enabled && <Badge variant="muted">{t('disabled')}</Badge>}
                                    </span>
                                </TableCell>
                                <TableCell className="hidden font-mono text-xs whitespace-normal text-muted-foreground @2xl:table-cell">{check.thresholds || '—'}</TableCell>
                                <TableCell className="hidden text-right text-sm text-muted-foreground @xl:table-cell">{check.last_alert ?? '—'}</TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </Section>
    );
}
