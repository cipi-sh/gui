import { Download, Package, RefreshCw } from 'lucide-react';

import { Check, Hint } from '@/components/details';
import { Notice } from '@/components/notice';
import { Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ago } from '@/lib/format';
import { t, tn, tServer } from '@/lib/i18n';

import type { SectionProps } from './types';

/** What the release is made of (cipi app sbom): Composer, Cargo, Go, npm, WordPress — as CycloneDX and SPDX. */
export function Sbom({ s }: SectionProps) {
    const st = s.state;
    const sb = s.data.tab.sbom;

    return (
        <Section
            title={
                <span className="flex items-center gap-2">
                    <Package className="size-4" /> {t('Software bill of materials')}
                </span>
            }
            description={t('Every component of the live release, read on the server from the files its package managers left in it — nothing is fetched. Hand it over as CycloneDX or SPDX to a scanner, a customer or an auditor.')}
            actions={
                <>
                    <Check checked={Boolean(st.sbomDev)} onCheckedChange={(value) => s.set('sbomDev', value === true, true)} className="items-center">
                        {t('Development dependencies')}
                    </Check>
                    <Button variant="outline" size="sm" disabled={s.isBusy('loadSbom')} onClick={() => void s.call('loadSbom')}>
                        <RefreshCw /> {t('Read again')}
                    </Button>
                </>
            }
        >
            {!st.sbomLoaded ? (
                <Skeleton className="h-48 w-full" />
            ) : st.sbomUnavailable ? (
                <Notice type="info">{tServer(st.sbomUnavailable)}</Notice>
            ) : sb ? (
                <div className="grid gap-4">
                    <div className="flex flex-wrap items-start justify-between gap-3 border border-border p-4">
                        <div className="min-w-0">
                            <h3 className="flex flex-wrap items-center gap-2 text-sm font-semibold">
                                {tn(sb.total, ':count component', ':count components')}
                                {sb.counts.map((count: any) => (
                                    <Badge key={count.eco} variant="muted">
                                        {count.eco} {count.count}
                                    </Badge>
                                ))}
                            </h3>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {t('Release')} <span className="font-mono">{sb.release}</span>
                                {sb.commit && (
                                    <>
                                        {' '}
                                        · {t('commit')} <span className="font-mono">{sb.commit}</span>
                                    </>
                                )}
                                {sb.sources.length > 0 && ` · ${t('read from :sources', { sources: sb.sources.join(', ') })}`}
                                {sb.generated_at && ` · ${ago(sb.generated_at)}`}
                            </p>
                        </div>
                        <div className="flex gap-2">
                            <Button variant="outline" size="sm" disabled={s.isBusy('downloadSbom')} onClick={() => void s.call('downloadSbom', 'cyclonedx')}>
                                <Download /> CycloneDX
                            </Button>
                            <Button variant="outline" size="sm" disabled={s.isBusy('downloadSbom')} onClick={() => void s.call('downloadSbom', 'spdx')}>
                                <Download /> SPDX
                            </Button>
                        </div>
                    </div>
                    {sb.warnings.map((warning: string) => (
                        <Notice key={warning} type="warn">
                            {tServer(warning)}
                        </Notice>
                    ))}
                    {sb.total > 0 && (
                        <Input
                            type="search"
                            className="sm:max-w-sm"
                            value={st.sbomFilter ?? ''}
                            onChange={(e) => s.set('sbomFilter', e.target.value, true)}
                            placeholder={t('Filter by name, version, license…')}
                            aria-label={t('Filter components')}
                        />
                    )}

                    {sb.total === 0 ? (
                        <Notice type="info">{t('No dependency manifest in this release: nothing to list.')}</Notice>
                    ) : sb.groups.length === 0 ? (
                        <p className="text-sm text-muted-foreground">{t('Nothing matches “:filter”.', { filter: st.sbomFilter ?? '' })}</p>
                    ) : (
                        sb.groups.map((group: any) => (
                            <div key={group.eco} className="border border-border">
                                <h3 className="flex items-center gap-2 border-b border-border px-4 py-2.5 text-sm font-semibold">
                                    {group.label} <Badge variant="muted">{group.rows.length}</Badge>
                                </h3>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('Component')}</TableHead>
                                            <TableHead>{t('Version')}</TableHead>
                                            <TableHead className="hidden @xl:table-cell">{t('License')}</TableHead>
                                            <TableHead />
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {group.rows.map((row: any, i: number) => (
                                            <TableRow key={`${row.purl}-${i}`}>
                                                <TableCell className="font-mono text-[0.8125rem] whitespace-normal [overflow-wrap:anywhere]" title={row.purl}>
                                                    {row.name}
                                                    {row.kind && <span className="font-sans text-xs text-muted-foreground"> ({row.kind})</span>}
                                                </TableCell>
                                                <TableCell className="font-mono text-[0.8125rem]">{row.version !== '' ? row.version : '—'}</TableCell>
                                                <TableCell className="hidden text-sm @xl:table-cell">{row.license !== '' ? row.license : '—'}</TableCell>
                                                <TableCell className="text-right">{row.dev && <Badge variant="muted">dev</Badge>}</TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        ))
                    )}
                    <Hint>
                        {t('On the server:')} <code>sudo cipi app sbom {st.appName} --format=cyclonedx</code> — {t('a past release with --release=. The NIS2 evidence bundle of sudo cipi compliance report has the SBOM of every app.')}
                    </Hint>
                </div>
            ) : null}
        </Section>
    );
}
