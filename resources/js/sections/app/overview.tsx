import { Link } from '@inertiajs/react';
import { Heart, RefreshCw, Search } from 'lucide-react';

import { Check, Detail, Details, Hint, NativeSelect } from '@/components/details';
import { Field, FieldActions, Fields } from '@/components/field';
import { Cards, Copyable, Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { bind } from '@/lib/bind';
import { t } from '@/lib/i18n';

import { MarketplaceCard } from './marketplace';
import type { SectionProps } from './types';

export function Overview({ s, ask }: SectionProps) {
    const st = s.state;
    const d = s.data;
    const app = st.app;
    const head = d.head;
    const b = bind(s);
    const canEdit = Boolean(st.can?.edit);
    const nodeInfo = st.nodeInfo;
    const search = st.searchStatus;
    const nodeOptions = (withVersion: boolean) => (
        <>
            <option value="">{t('Server default')}</option>
            {(st.nodeRuntimes ?? []).map((runtime: any) => (
                <option key={String(runtime.major)} value={String(runtime.major)}>
                    Node {runtime.major}
                    {withVersion && runtime.version ? ` (${runtime.version})` : ''}
                    {runtime.default ? ` · ${t('default')}` : ''}
                </option>
            ))}
        </>
    );

    return (
        <Cards cols={2}>
            <Section title={t('Details')} description={t('What the server reports about this app: how it runs, where it lives and how to reach it.')}>
                <Details>
                    <Detail label={t('Type')}>
                        {head.kind_label}
                        {head.is_node && nodeInfo?.framework ? ` · ${String(nodeInfo.framework).charAt(0).toUpperCase()}${String(nodeInfo.framework).slice(1)}` : ''}
                    </Detail>
                    <Detail label={t('Runtime')}>{head.is_node ? `Node ${app.node_version || t('server default')}` : `PHP ${app.php} · ${head.runtime}`}</Detail>
                    {!head.is_laravel && head.db_at && <Detail label={t('Database')}>{head.engine_label}</Detail>}
                    {head.is_laravel && (
                        <>
                            <Detail label={t('Database')}>
                                {head.db_at === 'sqlite' ? (
                                    t('SQLite, a file in shared/ kept across deploys')
                                ) : head.db_at === 'external' ? (
                                    head.engine_label
                                ) : (
                                    <>
                                        {head.engine_label} · <span className="font-mono text-[0.8125rem]">{app.app}</span>
                                    </>
                                )}
                            </Detail>
                            {app.node_version && <Detail label={t('Asset build')}>{t('Node :version (pinned)', { version: app.node_version })}</Detail>}
                        </>
                    )}
                    <Detail label={t('Repository')} mono>
                        {app.repository !== '' ? (
                            head.repo_url ? (
                                <a href={head.repo_url} target="_blank" rel="noopener" className="text-signal underline-offset-2 hover:underline">
                                    {app.repository}
                                </a>
                            ) : (
                                app.repository
                            )
                        ) : (
                            <span className="font-sans text-muted-foreground">{t('None — SFTP uploads')}</span>
                        )}
                    </Detail>
                    <Detail label={t('Branch')} mono>
                        {app.branch || '—'}
                    </Detail>
                    <Detail label={t('Environment')}>
                        <span className="font-mono text-[0.8125rem]">{app.env}</span>
                        <span className="block text-xs leading-5 text-muted-foreground">
                            {t('deploys read')} <code>cipi-{app.env}.yml</code>, {t('then')} <code>cipi.yml</code>
                        </span>
                    </Detail>
                    <Detail label={t('Domains')}>
                        {app.domain}
                        {(st.aliases ?? []).map((alias: string) => (
                            <span key={alias} className="block text-muted-foreground">
                                {alias}
                            </span>
                        ))}
                    </Detail>
                    <Detail label={t('User')}>
                        {head.app_user !== '' ? (
                            <>
                                <Copyable value={head.app_user} label={t('Copy user')} /> <span className="text-xs text-muted-foreground">· {t('SSH and SFTP')}</span>
                            </>
                        ) : (
                            '—'
                        )}
                    </Detail>
                    <Detail label={t('Server IP')}>
                        {d.serverIp ? (
                            <>
                                <Copyable value={d.serverIp} label={t('Copy server IP')} />
                                {d.server && <span className="text-xs text-muted-foreground"> · {d.server.name}</span>}
                            </>
                        ) : (
                            <>
                                <span>{t('Not known yet')}</span>{' '}
                                <span className="text-xs text-muted-foreground">
                                    · {t("read from the server's status when the dashboard loads, or typed under")}{' '}
                                    {d.isAdmin ? (
                                        <Link href={d.urls.servers} className="text-signal underline-offset-2 hover:underline">
                                            {t('Connections')}
                                        </Link>
                                    ) : (
                                        t('Connections by an admin')
                                    )}
                                </span>
                            </>
                        )}
                    </Detail>
                    {d.sshCommand && (
                        <Detail label="SSH">
                            <Copyable value={d.sshCommand} label={t('Copy SSH command')} />
                        </Detail>
                    )}
                    {head.takes_shared_dirs && (
                        <Detail label={t('Shared')} mono>
                            {head.shared_dirs_default}
                            {(app.shared_dirs ?? []).map((dir: string) => (
                                <span key={dir} className="block">
                                    {dir}
                                </span>
                            ))}
                            <span className="font-sans text-xs text-muted-foreground"> · {t('kept between releases')}</span>
                        </Detail>
                    )}
                    {head.own_server && <Detail label={t('Deploy switch')}>{app.switch === 'recreate' ? t('Stop, then start') : t('Blue/green')}</Detail>}
                    <Detail label={t('Home')} mono>
                        /home/{app.app}
                    </Detail>
                    <Detail label={t('Created')}>{app.created_at || '—'}</Detail>
                </Details>
            </Section>

            {canEdit && (
                <Section title={t('Configuration')} description={t('Only changed fields are sent. Changing the repository recreates the deploy key and webhook.')}>
                    <form
                        className="grid gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('saveApp');
                        }}
                    >
                        <Fields cols={2}>
                            <Field className="sm:col-span-2" label={t('Primary domain')} htmlFor="edit-domain" error={s.error('editDomain')}>
                                <Input id="edit-domain" {...b.text('editDomain')} placeholder={t('app.example.com or *.example.com')} autoComplete="off" spellCheck={false} />
                            </Field>
                            <Field className="sm:col-span-2" label={t('Repository')} htmlFor="edit-repo" error={s.error('editRepository')}>
                                <Input id="edit-repo" className="font-mono" {...b.text('editRepository')} placeholder="git@github.com:org/repo.git" autoComplete="off" spellCheck={false} />
                                <Check {...b.check('editPublic', true)}>{t('A public repository that is not yours')}</Check>
                                {st.editPublic && (
                                    <Hint>
                                        {t('Cipi reads it over https, with no deploy key. Nobody but its owner can add a webhook to it, so a push cannot deploy this app: deploy it from here, or from the server, when you want the latest commit.')}
                                    </Hint>
                                )}
                            </Field>
                            <Field label={t('Branch')} htmlFor="edit-branch" error={s.error('editBranch')}>
                                <Input id="edit-branch" className="font-mono" {...b.text('editBranch')} autoComplete="off" spellCheck={false} />
                            </Field>
                            <Field label={t('Environment')} htmlFor="edit-env" error={s.error('editEnv')}>
                                <Input id="edit-env" className="font-mono" {...b.text('editEnv')} list="edit-env-options" placeholder="production" maxLength={d.envMaxLength} autoComplete="off" autoCapitalize="none" spellCheck={false} />
                                <datalist id="edit-env-options">
                                    {(d.envSuggestions ?? []).map((suggestion: string) => (
                                        <option key={suggestion} value={suggestion} />
                                    ))}
                                </datalist>
                            </Field>

                            {head.is_node ? (
                                <>
                                    <Field label={t('Mode')} htmlFor="edit-mode" error={s.error('editNodeMode')}>
                                        <NativeSelect id="edit-mode" {...b.text('editNodeMode', true)}>
                                            <option value="spa">SPA</option>
                                            <option value="static">Static</option>
                                            <option value="ssr">SSR</option>
                                        </NativeSelect>
                                    </Field>
                                    <Field label={t('Node version')} htmlFor="edit-node" error={s.error('editNodeVersion')}>
                                        <NativeSelect id="edit-node" {...b.text('editNodeVersion')}>
                                            {nodeOptions(true)}
                                        </NativeSelect>
                                    </Field>
                                    <Field label={t('Build command')} htmlFor="edit-build" error={s.error('editBuild')}>
                                        <Input id="edit-build" className="font-mono" {...b.text('editBuild')} placeholder="npm run build" />
                                    </Field>
                                    {st.editNodeMode === 'ssr' ? (
                                        <>
                                            <Field label={t('Start command')} htmlFor="edit-start" error={s.error('editStart')}>
                                                <Input id="edit-start" className="font-mono" {...b.text('editStart')} placeholder="npm run start" />
                                            </Field>
                                            <Field label={t('Health path')} htmlFor="edit-health" error={s.error('editHealthPath')}>
                                                <Input id="edit-health" className="font-mono" {...b.text('editHealthPath')} placeholder="/" />
                                            </Field>
                                        </>
                                    ) : (
                                        <Field label={t('Output directory')} htmlFor="edit-output" error={s.error('editOutput')}>
                                            <Input id="edit-output" className="font-mono" {...b.text('editOutput')} placeholder="dist" />
                                        </Field>
                                    )}
                                </>
                            ) : (
                                <>
                                    <Field label={t('PHP version')} htmlFor="edit-php" error={s.error('editPhp')}>
                                        <NativeSelect id="edit-php" {...b.text('editPhp')}>
                                            {(head.extra_php ?? []).map((version: string) => (
                                                <option key={version} value={version}>
                                                    PHP {version} {(d.legacyPhpVersions ?? []).includes(version) ? t('(legacy)') : t('(not installed?)')}
                                                </option>
                                            ))}
                                            {(d.phpVersions ?? []).map((version: string) => (
                                                <option key={version} value={version}>
                                                    PHP {version}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                        <Hint>
                                            {st.phpListUnsupported ? (
                                                t('PHP list unavailable — showing local hints.')
                                            ) : (
                                                <>
                                                    {t('Installed on this server')} · <Link href={d.urls.server_php}>{t('manage PHP')}</Link>
                                                </>
                                            )}
                                        </Hint>
                                        {head.on_legacy_php && (
                                            <Hint className="text-warning">
                                                {t('PHP :version is a legacy version. The app keeps running on it, but a server with Deployer 8 refuses to deploy it, and once moved to a current version it cannot go back.', {
                                                    version: app.php,
                                                })}
                                            </Hint>
                                        )}
                                    </Field>
                                    {head.is_laravel && (
                                        <Field label={t('Node for asset builds')} htmlFor="edit-node-pin" hint={t('Pins npm run build during deploys to a Node major.')}>
                                            <NativeSelect id="edit-node-pin" {...b.text('editNodeVersion')}>
                                                {nodeOptions(false)}
                                            </NativeSelect>
                                        </Field>
                                    )}
                                </>
                            )}
                        </Fields>
                        {head.takes_shared_dirs && (
                            <Field
                                label={t('Shared directories')}
                                htmlFor="edit-shared-dirs"
                                error={s.error('editSharedDirs')}
                                hint={`${t("Folders the app writes to while it runs — uploads, an SQLite file's folder — kept in shared/ and linked into every release, so a deploy does not lose them. One per line, inside the repository.")} ${t(':default is shared already.', { default: String(head.shared_dirs_default).charAt(0).toUpperCase() + String(head.shared_dirs_default).slice(1) })} ${t('Takes effect on the next deploy; a folder taken off the list keeps its files in shared/.')}`}
                            >
                                <Textarea id="edit-shared-dirs" rows={2} className="font-mono" {...b.text('editSharedDirs')} placeholder={d.appType === 'symfony' ? 'var/data' : 'public/uploads'} autoComplete="off" spellCheck={false} />
                            </Field>
                        )}
                        {head.own_server && (
                            <Field
                                label={t('Deploy switch')}
                                htmlFor="edit-switch"
                                hint={t('Stop, then start is for an app that cannot run twice at once: it writes to an SQLite file, holds a lock, listens on a fixed port. The site answers 502 for the seconds in between; if the new release does not start, the old one is started again.')}
                            >
                                <NativeSelect id="edit-switch" {...b.text('editSwitch')}>
                                    <option value="bluegreen">{t('Blue/green — the new release starts beside the one serving')}</option>
                                    <option value="recreate">{t('Stop, then start — the serving release stops first')}</option>
                                </NativeSelect>
                            </Field>
                        )}
                        <div>
                            <Button type="submit" disabled={s.isBusy('saveApp')}>
                                {t('Save changes')}
                            </Button>
                        </div>
                    </form>
                </Section>
            )}

            {app.marketplace && <MarketplaceCard s={s} ask={ask} />}

            <Section
                className="lg:col-span-2"
                title={
                    <span className="flex items-center gap-2">
                        <Heart className="size-4" /> {t('HTTP healthcheck')}
                    </span>
                }
                description={t("Probed every 5 minutes, and right after every deploy — the deploy's verdict then says whether the new release answers. Three failures in a row send the health_fail notification.")}
                actions={
                    st.healthEnabled && (
                        <Badge variant={st.health?.state === 'ok' ? 'success' : st.health?.state === 'fail' ? 'destructive' : 'muted'}>
                            {st.health?.state ? String(st.health.state).toUpperCase() : t('Pending')}
                            {(st.health?.failcount ?? 0) > 0 ? ` · ${t(':count fails', { count: st.health.failcount })}` : ''}
                        </Badge>
                    )
                }
            >
                {st.healthUnsupported ? (
                    <Hint className="text-sm">
                        {t('Healthchecks need an up-to-date Cipi on the server (sudo cipi self-update && sudo cipi api update) and the health-view / health-manage abilities.')}
                    </Hint>
                ) : (
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('saveHealth');
                        }}
                    >
                        <Fields cols="sm:grid-cols-[minmax(0,2fr)_10rem] lg:grid-cols-[minmax(0,2fr)_10rem_auto]">
                        <Field
                            label="URL"
                            htmlFor="health-url"
                            error={s.error('healthUrl')}
                            hint={head.is_laravel ? t("Laravel answers /up only with the health route on (bootstrap/app.php: health: '/up'); without it the check gets a 404.") : undefined}
                        >
                            <Input id="health-url" {...b.text('healthUrl')} placeholder={`https://${app.domain}/up`} disabled={!canEdit} />
                        </Field>
                        <Field label={t('Expected status')} htmlFor="health-expect" error={s.error('healthExpect')}>
                            <Input id="health-expect" type="number" min={100} max={599} {...b.text('healthExpect')} disabled={!canEdit} />
                        </Field>
                        <FieldActions className="sm:col-span-2 lg:col-span-1">
                            {canEdit && <Button type="submit">{st.healthEnabled ? t('Update') : t('Enable healthcheck')}</Button>}
                            {st.healthEnabled && (
                                <>
                                    <Button type="button" variant="outline" disabled={s.isBusy('runHealthCheck')} onClick={() => void s.call('runHealthCheck')}>
                                        {t('Check now')}
                                    </Button>
                                    {canEdit && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={() => ask({ title: t('Disable the healthcheck for this app?'), confirm: t('Disable'), run: () => void s.call('disableHealth') })}
                                        >
                                            {t('Disable')}
                                        </Button>
                                    )}
                                </>
                            )}
                            {st.healthCheckResult && (
                                <span className="text-sm text-muted-foreground">
                                    {t('Got :got · expected :expect', { got: st.healthCheckResult.got ?? '?', expect: st.healthCheckResult.expect ?? '?' })}
                                </span>
                            )}
                        </FieldActions>
                        </Fields>
                    </form>
                )}
            </Section>

            {head.is_laravel ? (
                <Section
                    className="lg:col-span-2"
                    title={
                        <span className="flex items-center gap-2">
                            <Search className="size-4" /> {t('Search')}
                        </span>
                    }
                    description={t('Meilisearch for Laravel Scout, with a key scoped to this app.')}
                    actions={search !== null && head.search_enabled && <Badge variant="success">{t('Enabled')}</Badge>}
                >
                    {st.searchUnsupported ? (
                        <Hint className="text-sm">{t('Needs an up-to-date Cipi on the server (sudo cipi self-update && sudo cipi api update) and the search-view ability.')}</Hint>
                    ) : search === null ? (
                        <Button variant="outline" disabled={s.isBusy('loadSearchStatus')} onClick={() => void s.call('loadSearchStatus')}>
                            {t('Load search status')}
                        </Button>
                    ) : !search.installed ? (
                        <Hint className="text-sm">{t('Meilisearch is not installed on this server. Install it on the host with sudo cipi search install.')}</Hint>
                    ) : (
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p className="text-sm text-muted-foreground">
                                Meilisearch {search.version ?? ''} · {search.running ? t('running') : t('stopped')}
                                {head.search_enabled && search.apps?.[st.appName]?.prefix ? (
                                    <>
                                        {' '}
                                        · {t('indexes')} <code className="font-mono">{search.apps[st.appName].prefix}*</code>
                                    </>
                                ) : null}
                            </p>
                            {canEdit &&
                                (head.search_enabled ? (
                                    <Button
                                        variant="outline"
                                        onClick={() =>
                                            ask({ title: t('Disable Meilisearch for this app?'), body: t('The previous SCOUT_DRIVER is restored.'), confirm: t('Disable search'), run: () => void s.call('disableSearch') })
                                        }
                                    >
                                        {t('Disable search')}
                                    </Button>
                                ) : (
                                    <Button disabled={!search.running} onClick={() => void s.call('enableSearch')}>
                                        {t('Enable search')}
                                    </Button>
                                ))}
                        </div>
                    )}
                </Section>
            ) : head.is_node && nodeInfo ? (
                <Section
                    className="lg:col-span-2"
                    title={t('Node runtime')}
                    actions={
                        head.is_ssr &&
                        canEdit && (
                            <Button variant="outline" size="sm" onClick={() => ask({ title: t('Blue/green restart :app?', { app: app.app }), confirm: t('Restart'), run: () => void s.call('restartNode') })}>
                                <RefreshCw /> {t('Restart')}
                            </Button>
                        )
                    }
                >
                    <Details>
                        <Detail label={t('Mode')}>{head.node_mode_label}</Detail>
                        <Detail label={t('Version')}>Node {nodeInfo.version ?? t('default')}</Detail>
                        <Detail label={t('Build')} mono>
                            {nodeInfo.build ?? '—'}
                        </Detail>
                        {head.is_ssr ? (
                            <>
                                <Detail label={t('Start')} mono>
                                    {nodeInfo.start ?? '—'}
                                </Detail>
                                <Detail label={t('Health path')} mono>
                                    {nodeInfo.health_path ?? '/'}
                                </Detail>
                            </>
                        ) : (
                            <Detail label={t('Output')} mono>
                                {nodeInfo.output ?? 'dist'}
                            </Detail>
                        )}
                    </Details>
                </Section>
            ) : null}
        </Cards>
    );
}
