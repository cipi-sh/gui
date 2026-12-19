import { NativeSelect } from '@/components/details';
import { FormActions } from '@/components/field';
import { Cards, Section } from '@/components/page';
import { PhpIni } from '@/components/php-ini';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { t } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import { stateTone, type SectionProps } from './types';

export function Php({ s, ask }: SectionProps) {
    const st = s.state;
    const d = s.data;
    const versions: any[] = st.phpData?.versions ?? [];
    const legacy: string[] = d.tab.legacy ?? [];
    const installable: string[] = d.tab.installable ?? [];
    const offered: string[] = d.tab.offered ?? [];

    return (
        <div className="grid gap-4">
            <Cards cols="lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <Section flush title={t('Installed PHP versions')} description={t('Each app picks its own version; switching is per app from its configuration.')}>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Version')}</TableHead>
                                <TableHead>FPM</TableHead>
                                <TableHead className="text-right @max-xl:pr-5">{t('Apps')}</TableHead>
                                <TableHead className="hidden text-right @xl:table-cell">
                                    <span className="sr-only">{t('Default')}</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {versions.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={4} className="py-8 text-center text-sm text-muted-foreground">
                                        {t('No PHP versions detected.')}
                                    </TableCell>
                                </TableRow>
                            ) : (
                                versions.map((row) => {
                                    const isDefault = Boolean(row.default) || st.phpData?.default === row.version;

                                    return (
                                        <TableRow key={row.version}>
                                            <TableCell>
                                                <span className="flex flex-wrap items-center gap-2 font-medium">
                                                    PHP {row.version}
                                                    {legacy.includes(String(row.version)) && (
                                                        <Badge variant="medium" title={t('Installed by an older Cipi. Apps on it keep running; no app can be created on it or moved to it.')}>
                                                            {t('legacy')}
                                                        </Badge>
                                                    )}
                                                    {isDefault && (
                                                        <Badge variant="brand" className="@xl:hidden">
                                                            {t('CLI default')}
                                                        </Badge>
                                                    )}
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant={stateTone(row.status)}>{row.status ?? 'unknown'}</Badge>
                                            </TableCell>
                                            <TableCell className="text-right num @max-xl:pr-5">{row.apps ?? 0}</TableCell>
                                            <TableCell className="hidden text-right @xl:table-cell">{isDefault && <Badge variant="brand">{t('CLI default')}</Badge>}</TableCell>
                                        </TableRow>
                                    );
                                })
                            )}
                        </TableBody>
                    </Table>
                    {legacy.length > 0 && (
                        <p className="border-t px-5 py-3 text-xs leading-relaxed text-muted-foreground">
                            {tx(
                                legacy.length === 1
                                    ? 'PHP :versions: legacy, installed by an older Cipi. The apps on it keep running and can be moved to a current version from their configuration; no app can be created on or moved to a legacy version, and a server with Deployer 8 refuses to deploy one that is. Remove a version no app uses on the host: `sudo cipi php remove <version>`.'
                                    : 'PHP :versions: legacy, installed by an older Cipi. The apps on them keep running and can be moved to a current version from their configuration; no app can be created on or moved to a legacy version, and a server with Deployer 8 refuses to deploy one that is. Remove a version no app uses on the host: `sudo cipi php remove <version>`.',
                                { versions: legacy.join(', ') },
                            )}
                        </p>
                    )}
                </Section>

                <Section title={t('Install PHP')} description={t('FPM, CLI and the extensions Laravel needs. Takes a few minutes.')}>
                    <div className="grid gap-3">
                        {!d.canManage ? (
                            <p className="text-sm text-muted-foreground">{t('Installing a PHP version needs Manage access to this server.')}</p>
                        ) : installable.length === 0 || st.phpInstallVersion === '' ? (
                            <p className="text-sm text-muted-foreground">{t('Every installable version (:versions) is already installed.', { versions: offered.join(', ') })}</p>
                        ) : (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    void s.call('installPhp');
                                }}
                            >
                                <FormActions className="flex-nowrap">
                                    <NativeSelect aria-label={t('PHP version')} value={st.phpInstallVersion ?? ''} onChange={(e) => s.set('phpInstallVersion', e.target.value)}>
                                        {installable.map((version) => (
                                            <option key={version} value={version}>
                                                PHP {version}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <Button type="submit" className="shrink-0" disabled={s.isBusy('installPhp')}>
                                        {t('Install')}
                                    </Button>
                                </FormActions>
                            </form>
                        )}
                        <p className="text-xs leading-relaxed text-muted-foreground">{tx('Removing a version and changing the CLI default stay on the host (`sudo cipi php`).')}</p>
                    </div>
                </Section>
            </Cards>

            <PhpIni s={s} view={d.tab.ini} ask={ask} />
        </div>
    );
}
