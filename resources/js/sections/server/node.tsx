import { Link } from '@inertiajs/react';
import { Download, Zap } from 'lucide-react';

import { Check, NativeSelect } from '@/components/details';
import { Field, FieldActions, Fields } from '@/components/field';
import { Section, TableActions } from '@/components/page';
import { RowActions } from '@/components/row-actions';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { t } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import { appUrl, type SectionProps, type ServerScreen } from './types';

/** The apps something is used by, each a link to its page. */
function Apps({ s, apps }: { s: ServerScreen; apps: string[] }) {
    if (apps.length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <span className="flex flex-wrap gap-x-3 gap-y-1">
            {apps.map((app) => (
                <Link key={app} href={appUrl(s, app)} className="font-mono text-[0.8125rem] hover:underline">
                    {app}
                </Link>
            ))}
        </span>
    );
}

/** What runs beside a compiled app's binary. */
function Beside({ app }: { app: Record<string, any> }) {
    const parts = [app.queue && 'Queue worker', app.scheduler && 'Scheduler', app.ssr && 'Inertia SSR', app.reverb && 'Reverb'].filter(Boolean) as string[];
    if (parts.length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <span className="flex flex-wrap gap-1.5">
            {parts.map((part) => (
                <Badge key={part} variant="muted">
                    {t(part)}
                </Badge>
            ))}
        </span>
    );
}

function Rust({ s, ask }: SectionProps) {
    const rust = s.state.rustStatus;
    const can = s.data.canManage;
    const installed = Boolean(rust.installed);
    const apps: any[] = (rust.apps ?? []).filter((app: any) => app && app.app);
    const toolchains: any[] = (rust.toolchains ?? []).filter((toolchain: any) => toolchain && toolchain.name);
    const unused = toolchains.filter((toolchain) => (toolchain.apps ?? []).length === 0);

    return (
        <Section
            flush
            title={t('Rust toolchain')}
            description={tx('What Laravel Rust apps are compiled with: one stable Rust for the server, and the toolchain a repository pins with `rust-toolchain.toml` beside it. An update restarts nothing: each app is rebuilt by its next deploy.')}
            actions={
                can &&
                (installed ? (
                    <>
                        {unused.length > 0 && (
                            <Button
                                variant="outline"
                                onClick={() => ask({ title: t('Remove the toolchains no app builds with (:names)?', { names: unused.map((toolchain) => toolchain.name).join(', ') }), confirm: t('Remove'), run: () => void s.call('rustAction', 'prune') })}
                            >
                                {t('Remove unused')}
                            </Button>
                        )}
                        <Button
                            variant="outline"
                            onClick={() =>
                                ask({ title: t('Update Rust to the latest stable?'), body: t('Apps keep running the binary they have until their next deploy.'), confirm: t('Update'), run: () => void s.call('rustAction', 'update') })
                            }
                        >
                            <Zap /> {t('Update')}
                        </Button>
                    </>
                ) : (
                    <Button variant="outline" onClick={() => void s.call('rustAction', 'install')}>
                        <Download /> {t('Install Rust')}
                    </Button>
                ))
            }
        >
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1.5 px-5 py-3 text-sm">
                {installed ? (
                    <>
                        <span className="font-medium">Rust {rust.version ?? '—'}</span>
                        <span className="text-muted-foreground">· stable · cargo {rust.cargo ?? '—'}</span>
                        {!rust.meets_minimum && rust.min_version && <Badge variant="medium">{t('Laravel Rust needs :version or later', { version: rust.min_version })}</Badge>}
                        {toolchains.map((toolchain) => (
                            <Badge key={toolchain.name} variant="muted" title={(toolchain.apps ?? []).length > 0 ? t('Pinned by: :apps', { apps: (toolchain.apps ?? []).join(', ') }) : t('No app builds with it')}>
                                {toolchain.name}
                            </Badge>
                        ))}
                    </>
                ) : (
                    <span className="text-muted-foreground">{t('Not installed. It comes with the first Laravel Rust app.')}</span>
                )}
            </div>
            {apps.length > 0 && (
                <div className="border-t">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('App')}</TableHead>
                                <TableHead>{t('Toolchain')}</TableHead>
                                <TableHead className="hidden @2xl:table-cell">{t('Beside the app')}</TableHead>
                                {can && <TableHead className="text-right">{t('Actions')}</TableHead>}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {apps.map((app) => (
                                <TableRow key={app.app}>
                                    <TableCell>
                                        <Link href={appUrl(s, app.app)} className="font-mono text-[0.8125rem] font-medium hover:underline">
                                            {app.app}
                                        </Link>
                                    </TableCell>
                                    <TableCell className="font-mono text-[0.8125rem]">{app.toolchain ?? 'stable'}</TableCell>
                                    <TableCell className="hidden @2xl:table-cell">
                                        <Beside app={app} />
                                    </TableCell>
                                    {can && (
                                        <TableCell>
                                            <TableActions>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        ask({
                                                            title: t('Remove the build cache of :app?', { app: app.app }),
                                                            body: t('Its next deploy compiles every crate again: several minutes.'),
                                                            confirm: t('Remove cache'),
                                                            run: () => void s.call('cleanRust', app.app),
                                                        })
                                                    }
                                                >
                                                    {t('Clean build cache')}
                                                </Button>
                                            </TableActions>
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
        </Section>
    );
}

function Go({ s, ask }: SectionProps) {
    const go = s.state.goStatus;
    const can = s.data.canManage;
    const installed = Boolean(go.installed);
    const apps: any[] = (go.apps ?? []).filter((app: any) => app && app.app);

    return (
        <Section
            flush
            title="Go"
            description={tx('What Laravel Go apps are compiled with: one stable Go for the server. A `go.mod` that asks for a newer one is followed by Go itself, for that app alone. An update restarts nothing: each app is rebuilt by its next deploy.')}
            actions={
                can &&
                (installed ? (
                    <Button
                        variant="outline"
                        onClick={() => ask({ title: t('Update Go to the latest stable?'), body: t('Apps keep running the binary they have until their next deploy.'), confirm: t('Update'), run: () => void s.call('goAction', 'update') })}
                    >
                        <Zap /> {t('Update')}
                    </Button>
                ) : (
                    <Button variant="outline" onClick={() => void s.call('goAction', 'install')}>
                        <Download /> {t('Install Go')}
                    </Button>
                ))
            }
        >
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1.5 px-5 py-3 text-sm">
                {installed ? (
                    <>
                        <span className="font-medium">Go {go.version ?? '—'}</span>
                        <span className="text-muted-foreground">· stable</span>
                        {!go.meets_minimum && go.min_version && <Badge variant="medium">{t('Laravel Go needs :version or later', { version: go.min_version })}</Badge>}
                    </>
                ) : (
                    <span className="text-muted-foreground">{t('Not installed. It comes with the first Laravel Go app.')}</span>
                )}
            </div>
            {apps.length > 0 && (
                <div className="border-t">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('App')}</TableHead>
                                <TableHead>{t('Runs on')}</TableHead>
                                <TableHead className="hidden @2xl:table-cell">{t('Beside the app')}</TableHead>
                                {can && <TableHead className="text-right">{t('Actions')}</TableHead>}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {apps.map((app) => {
                                const built = typeof app.built_with === 'string' && app.built_with !== '' ? app.built_with : null;

                                return (
                                    <TableRow key={app.app}>
                                        <TableCell>
                                            <Link href={appUrl(s, app.app)} className="font-mono text-[0.8125rem] font-medium hover:underline">
                                                {app.app}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            {built ? (
                                                <span className="flex items-center gap-2 font-mono text-[0.8125rem]">
                                                    Go {built}
                                                    {built !== (go.version ?? null) && (
                                                        <Badge variant="muted" title={t("The Go its go.mod asks for, or the server's has changed since its last deploy")}>
                                                            {t('its own')}
                                                        </Badge>
                                                    )}
                                                </span>
                                            ) : (
                                                <span className="text-muted-foreground">{t('not deployed yet')}</span>
                                            )}
                                        </TableCell>
                                        <TableCell className="hidden @2xl:table-cell">
                                            <Beside app={app} />
                                        </TableCell>
                                        {can && (
                                            <TableCell>
                                                <TableActions>
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() =>
                                                            ask({
                                                                title: t('Remove the build caches of :app?', { app: app.app }),
                                                                body: t('Its next deploy downloads every module and compiles from the start.'),
                                                                confirm: t('Remove caches'),
                                                                run: () => void s.call('cleanGo', app.app),
                                                            })
                                                        }
                                                    >
                                                        {t('Clean build caches')}
                                                    </Button>
                                                </TableActions>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                </div>
            )}
        </Section>
    );
}

export function Node({ s, ask }: SectionProps) {
    const st = s.state;
    const can = s.data.canManage;
    const runtimes: any[] = st.nodeRuntimes ?? [];
    const managed = runtimes.filter((runtime) => String(runtime.major ?? '') !== 'system');
    const installable: string[] = s.data.tab.installable ?? [];

    return (
        <div className="grid gap-4">
            <Section
                flush
                title={t('Node runtimes')}
                description={tx('Official builds, one directory per major, side by side. The server default is what Laravel asset builds and `sudo cipi app run npm` use; a Node app keeps the major it was given.')}
                actions={
                    can &&
                    managed.length > 0 && (
                        <>
                            <span title={t('After an upgrade, move the SSR apps to the new binary — blue/green, with no downtime. Unticked, each takes it at its next deploy.')}>
                                <Check checked={Boolean(st.nodeUpgradeRestart)} onCheckedChange={(on) => s.set('nodeUpgradeRestart', on === true)} className="items-center">
                                    {t('restart SSR apps')}
                                </Check>
                            </span>
                            <Button variant="outline" onClick={() => ask({ title: t('Upgrade every Node runtime to its latest patch?'), confirm: t('Upgrade all'), run: () => void s.call('upgradeNode', '') })}>
                                <Zap /> {t('Upgrade all')}
                            </Button>
                        </>
                    )
                }
            >
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Major')}</TableHead>
                            <TableHead>{t('Version')}</TableHead>
                            <TableHead className="hidden @2xl:table-cell">{t('Apps')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">
                                <span className="sr-only">{t('Default')}</span>
                            </TableHead>
                            {can && <TableHead className="text-right">{t('Actions')}</TableHead>}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {runtimes.length === 0 ? (
                            <TableRow>
                                <TableCell colSpan={can ? 5 : 4} className="py-8 text-center text-sm text-muted-foreground">
                                    {t('No Node runtimes installed.')}
                                </TableCell>
                            </TableRow>
                        ) : (
                            runtimes.map((runtime) => {
                                const major = String(runtime.major);
                                const system = major === 'system';
                                const apps: string[] = runtime.apps ?? [];
                                const isDefault = Boolean(runtime.default);
                                const name = system ? t('the system Node') : `Node ${major}`;

                                return (
                                    <TableRow key={major}>
                                        <TableCell>
                                            <span className="font-medium">{system ? t('System Node') : `Node ${major}`}</span>
                                            {system && <span className="block text-xs text-muted-foreground">{t('the NodeSource package')}</span>}
                                            {isDefault && (
                                                <span className="mt-1 block @xl:hidden">
                                                    <Badge variant="brand">{t('Server default')}</Badge>
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="font-mono text-[0.8125rem]">{runtime.version ?? '—'}</TableCell>
                                        <TableCell className="hidden @2xl:table-cell">
                                            <Apps s={s} apps={apps} />
                                        </TableCell>
                                        <TableCell className="hidden @xl:table-cell">{isDefault && <Badge variant="brand">{t('Server default')}</Badge>}</TableCell>
                                        {can && (
                                            <TableCell>
                                                <RowActions
                                                    from="lg"
                                                    name={name}
                                                    actions={[
                                                        ...(isDefault
                                                            ? []
                                                            : [
                                                                  {
                                                                      key: 'default',
                                                                      label: t('Set as default'),
                                                                      some: true,
                                                                      run: () =>
                                                                          ask({
                                                                              title: t('Make :name the server default?', { name }),
                                                                              body: t('Laravel asset builds and cipi app run use it from their next run; Node apps keep their own version.'),
                                                                              confirm: t('Set as default'),
                                                                              run: () => void s.call('setNodeDefault', major),
                                                                          }),
                                                                  },
                                                              ]),
                                                        ...(system
                                                            ? []
                                                            : [
                                                                  { key: 'upgrade', label: t('Upgrade'), icon: Zap, title: t('Latest patch of Node :major', { major }), run: () => void s.call('upgradeNode', major) },
                                                                  {
                                                                      key: 'remove',
                                                                      label: t('Remove'),
                                                                      danger: true,
                                                                      disabled: apps.length > 0 || isDefault,
                                                                      title: apps.length > 0 ? t('Used by: :apps', { apps: apps.join(', ') }) : isDefault ? t('It is the server default: choose another default first') : t('Remove Node :major', { major }),
                                                                      run: () => ask({ title: t('Remove Node :major from this server?', { major }), confirm: t('Remove'), danger: true, run: () => void s.call('removeNode', major) }),
                                                                  },
                                                              ]),
                                                    ]}
                                                />
                                            </TableCell>
                                        )}
                                    </TableRow>
                                );
                            })
                        )}
                    </TableBody>
                </Table>
            </Section>

            {can && (
                <Section title={t('Install a Node major')} description={t("From nodejs.org, checked against the release's checksums.")}>
                    {installable.length > 0 ? (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                void s.call('installNode');
                            }}
                        >
                            <Fields cols="sm:grid-cols-[12rem_auto] sm:justify-start">
                                <Field label={t('Major')} htmlFor="node-major" error={s.error('nodeInstallMajor')}>
                                    <NativeSelect id="node-major" value={st.nodeInstallMajor ?? ''} onChange={(e) => s.set('nodeInstallMajor', e.target.value)}>
                                        {installable.map((major) => (
                                            <option key={major} value={major}>
                                                Node {major}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                                <FieldActions>
                                    <Button type="submit" disabled={s.isBusy('installNode')}>
                                        <Download /> {t('Install')}
                                    </Button>
                                </FieldActions>
                            </Fields>
                        </form>
                    ) : (
                        <p className="text-sm text-muted-foreground">{tx('Every major the panel offers is installed. Another one: `sudo cipi node install <major>` on the server.')}</p>
                    )}
                </Section>
            )}

            {/* The toolchains of compiled apps: shown once the server reports them. */}
            {st.rustStatus != null && <Rust s={s} ask={ask} />}
            {st.goStatus != null && <Go s={s} ask={ask} />}
        </div>
    );
}
