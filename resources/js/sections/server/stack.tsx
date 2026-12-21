import { Link } from '@inertiajs/react';

import { Detail, Details } from '@/components/details';
import { FormActions } from '@/components/field';
import { Cards, Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import { appUrl, type SectionProps } from './types';

/** Server → Search: the Meilisearch of the server, and the apps that use it. */
export function Search({ s }: SectionProps) {
    const search = s.state.search ?? {};
    const installed = Boolean(search.installed);
    const apps = Object.entries((search.apps && typeof search.apps === 'object' ? search.apps : {}) as Record<string, any>);

    return (
        <Section
            title="Meilisearch"
            description={tx('Install, upgrade and key rotation stay on the host (`sudo cipi search`); enable it per Laravel app.')}
            actions={<Badge variant={installed ? (search.running ? 'success' : 'destructive') : 'muted'}>{installed ? (search.running ? t('Running') : t('Stopped')) : t('Not installed')}</Badge>}
        >
            {installed ? (
                <div className="grid gap-5 lg:grid-cols-2">
                    <Details>
                        <Detail label={t('Version')} mono>
                            {search.version ?? '—'}
                        </Detail>
                        <Detail label={t('Health')}>{search.health ?? '—'}</Detail>
                        <Detail label={t('Data')}>{search.data_size ?? '—'}</Detail>
                        <Detail label={t('Listen')} mono>
                            {search.host ?? '127.0.0.1'}:{search.port ?? 7700}
                        </Detail>
                    </Details>
                    <div>
                        <p className="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">{t('Apps using it')}</p>
                        {apps.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('No app has search enabled yet.')}</p>
                        ) : (
                            <ul className="divide-y border">
                                {apps.map(([name, meta]) => (
                                    <li key={name} className="flex min-h-10 flex-wrap items-center justify-between gap-x-3 gap-y-1 px-3 py-1.5 text-sm">
                                        <Link href={appUrl(s, name)} className="font-mono text-[0.8125rem] font-medium hover:underline">
                                            {name}
                                        </Link>
                                        {meta && typeof meta === 'object' && meta.prefix && <span className="text-xs text-muted-foreground">{tx('index prefix :prefix', { prefix: <code>{meta.prefix}*</code> })}</span>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </div>
            ) : (
                <p className="text-sm text-muted-foreground">{tx("Run `sudo cipi search install` on the host, then enable it from a Laravel app's overview.")}</p>
            )}
        </Section>
    );
}

/** Server → Packages: the closed catalog of system packages the server installs. */
export function Packages({ s, ask }: SectionProps) {
    const st = s.state;
    const can = s.data.canManage;
    const packages: any[] = st.packages ?? [];

    return (
        <div className="grid gap-4">
            {packages.length === 0 ? (
                <p className="text-sm text-muted-foreground">{t('No packages returned.')}</p>
            ) : (
                <Cards cols={2}>
                    {packages.map((pkg) => {
                        const id = String(pkg.id ?? '');
                        const installed = Boolean(pkg.installed);
                        const partial = !installed && Boolean(pkg.partial);
                        const outdated = !installed && Boolean(pkg.outdated);
                        const upstream = pkg.source === 'upstream';
                        const version = String(pkg.version ?? '');
                        const action = outdated ? t('Update') : partial ? t('Complete') : t('Install');

                        return (
                            <Section
                                key={id}
                                title={
                                    <span className="flex flex-wrap items-center gap-2">
                                        <span className="font-mono">{id !== '' ? id : '—'}</span>
                                        {pkg.kind === 'libraries' && (
                                            <Badge variant="muted" title={t('System libraries for software the app brings itself')}>
                                                {t('Libraries')}
                                            </Badge>
                                        )}
                                        {upstream && (
                                            <Badge variant="muted" title={t('An upstream release pinned in Cipi by version and SHA-256: a download that does not match is refused')}>
                                                {t('Upstream')}
                                                {version !== '' ? ` ${version}` : ''}
                                            </Badge>
                                        )}
                                    </span>
                                }
                                description={pkg.description ?? ''}
                                actions={<Badge variant={installed ? 'success' : outdated || partial ? 'medium' : 'muted'}>{installed ? t('Installed') : outdated ? t('Update available') : partial ? t('Partial') : t('Not installed')}</Badge>}
                            >
                                <div className="grid gap-2 text-sm">
                                    {(pkg.binaries ?? []).length > 0 && (
                                        <p>
                                            <span className="text-muted-foreground">{t('Commands:')}</span> <span className="font-mono text-[0.8125rem]">{(pkg.binaries as string[]).join(', ')}</span>
                                        </p>
                                    )}
                                    {id === 'browsershot' && <p className="text-xs leading-relaxed text-muted-foreground">{tx('Chrome itself comes from Puppeteer in the app (`npm install puppeteer`): this entry installs the libraries it needs to start.')}</p>}
                                    {partial && (pkg.missing ?? []).length > 0 && (
                                        <p className="text-warning">
                                            {t('Missing:')} <span className="font-mono text-[0.8125rem]">{(pkg.missing as string[]).join(' ')}</span>
                                        </p>
                                    )}
                                    {outdated && <p className="text-warning">{t(':installed is installed; this Cipi pins :version.', { installed: pkg.installed_version ?? t('An older version'), version })}</p>}
                                    {(pkg.packages ?? []).length > 0 && <p className="font-mono text-xs leading-relaxed break-words text-muted-foreground">apt: {(pkg.packages as string[]).join(' ')}</p>}
                                    {can && id !== '' && (
                                        <FormActions className="mt-2">
                                            {!installed && (
                                                <Button
                                                    disabled={Boolean(st.jobRunning)}
                                                    onClick={() =>
                                                        ask({
                                                            title: outdated ? t('Update :id to :version on this server?', { id, version }) : t(':action :id on this server?', { action, id }),
                                                            body: upstream ? t('The download is checked against its pinned SHA-256; it can take a few minutes.') : t('apt can take a few minutes.'),
                                                            confirm: action,
                                                            run: () => void s.call('installPackage', id),
                                                        })
                                                    }
                                                >
                                                    {outdated ? t('Update to :version', { version }) : partial ? t('Complete install') : t('Install')}
                                                </Button>
                                            )}
                                            {(installed || partial || outdated) && (
                                                <Button
                                                    variant="outline"
                                                    disabled={Boolean(st.jobRunning)}
                                                    onClick={() =>
                                                        ask({
                                                            title: t('Remove :id from this server?', { id }),
                                                            body: t('Apps that use it stop working; what other packages still need stays installed.'),
                                                            confirm: t('Remove'),
                                                            danger: true,
                                                            run: () => void s.call('removePackage', id),
                                                        })
                                                    }
                                                >
                                                    {t('Remove')}
                                                </Button>
                                            )}
                                        </FormActions>
                                    )}
                                </div>
                            </Section>
                        );
                    })}
                </Cards>
            )}
            <p className="text-xs leading-relaxed text-muted-foreground">
                {tx(
                    "A closed catalog: the server installs only these entries — from Ubuntu's own repositories, or, marked **Upstream**, releases Cipi pins by version and SHA-256 (the `sec-*` scanners Hackly runs) — and removes only what no other package needs. Installing and removing from the panel needs an up-to-date Cipi and a token with `packages-manage`; until then run `sudo cipi package install <id>` on the host.",
                )}
            </p>
        </div>
    );
}
