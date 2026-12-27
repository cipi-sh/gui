import { Link } from '@inertiajs/react';
import { ChevronDown, ChevronRight, Copy, ExternalLink, GitBranch, Lock, Pause, Play, RefreshCw, Rocket, Server as ServerIcon, Trash2, TriangleAlert, Unlock, Wrench } from 'lucide-react';
import { useEffect, useState } from 'react';

import { useConfirm } from '@/components/confirm';
import { Check, Hint } from '@/components/details';
import { Field, Fields, Optional } from '@/components/field';
import { JobOverlay } from '@/components/job-overlay';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Copyable, Empty, PageHeader, Spinner } from '@/components/page';
import { SectionLayout } from '@/components/section-nav';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { usePoll, useScreen } from '@/hooks/use-screen';
import AppLayout from '@/layouts/app-layout';
import { bind } from '@/lib/bind';
import { dateTime, duration } from '@/lib/format';
import { t, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { SECTIONS } from '@/sections/app';
import type { AppScreen, Ask } from '@/sections/app/types';
import type { ScreenPayload } from '@/types';

/** How long a deploy has been running, counted here between two answers of the server. */
function Elapsed({ seconds }: { seconds: number }) {
    const [start] = useState(() => Date.now() - seconds * 1000);
    const [now, setNow] = useState(() => Date.now());
    useEffect(() => {
        const id = setInterval(() => setNow(Date.now()), 1000);

        return () => clearInterval(id);
    }, []);

    return <span className="font-mono text-xs">{duration(Math.max(0, (now - start) / 1000))}</span>;
}

function DeployBanner({ s, ask }: { s: AppScreen; ask: Ask }) {
    const banner = s.data.head.banner;
    const tail: string[] = s.state.deployTail ?? [];
    const running = banner.state === 'running';

    return (
        <div role="status" className={`mb-4 flex gap-3 border p-4 ${banner.state === 'interrupted' ? 'border-warning/50 bg-warning/10' : 'border-signal/40 bg-signal-soft'}`}>
            {banner.state === 'interrupted' ? <TriangleAlert className="mt-0.5 size-5 shrink-0 text-warning" /> : <Spinner className="mt-0.5 size-5 shrink-0" />}
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-x-3 gap-y-1 font-medium">
                    <span>{tServer(banner.title)}</span>
                    {banner.elapsed !== null && running && <Elapsed key={banner.started_text} seconds={banner.elapsed} />}
                    {banner.branch !== '' && (
                        <span className="flex items-center gap-1 font-mono text-xs font-normal text-muted-foreground">
                            <GitBranch className="size-3" /> {banner.branch}
                        </span>
                    )}
                </p>
                <p className="mt-0.5 text-sm text-muted-foreground">{`${tServer(banner.detail)} ${banner.started_text}`.trim()}</p>
                {tail.length > 0 && (
                    <details className="mt-2" open={running || undefined}>
                        <summary className="cursor-pointer text-sm text-muted-foreground hover:text-foreground">{t('Last lines of the deploy log')}</summary>
                        <div className="mt-2">
                            <Terminal lines={tail} title="deploy.log" subtitle={running ? t('live') : undefined} follow={running} maxHeight="16rem" />
                        </div>
                    </details>
                )}
                {banner.state === 'interrupted' && s.state.can?.deploy && (
                    <div className="mt-3 flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => ask({ title: t('Remove the deploy lock?'), body: t('Only do this if no deploy is running.'), confirm: t('Unlock'), run: () => void s.call('unlockDeploy') })}
                        >
                            <Unlock /> {t('Unlock')}
                        </Button>
                        <Button variant="ghost" size="sm" onClick={() => void s.load('setTab', 'deploy')}>
                            {t('Deploy tab')}
                        </Button>
                    </div>
                )}
            </div>
        </div>
    );
}

function CloneDialog({ s }: { s: AppScreen }) {
    const st = s.state;
    const b = bind(s);
    const custom = s.data.appType === 'custom';
    const domain = String(st.app.domain ?? '').replace('*.', '').replace(/^\.+/, '');

    return (
        <Modal title={t('Clone :app', { app: st.appName })} subtitle={t('An app of its own on another domain: a staging copy, a demo')} persistent onClose={() => void s.call('closeClone')}>
            <form
                className="flex min-h-0 flex-1 flex-col"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('cloneApp');
                }}
            >
                <ModalBody className="space-y-4">
                    <p className="text-sm text-muted-foreground">
                        {custom
                            ? t("The copy gets this app's files and, for each of its databases, one of its own. Its database user signs in with this app's password, and the lines of the copied files that name the database — wp-config.php, an .env — are pointed at the copy's, so the clone never writes into this app's data.")
                            : t("The copy deploys the same repository with its own database, a copy of this one's, and this app's .env without its keys. Octane, Reverb, search and the shared directories come with it.")}
                    </p>
                    {st.cloneRefused && <Notice type="danger">{tServer(st.cloneRefused)}</Notice>}
                    <Field label={t('Domain')} htmlFor="clone-domain" error={s.error('cloneDomain')}>
                        <Input id="clone-domain" {...b.text('cloneDomain')} placeholder={`staging.${domain}`} autoComplete="off" autoFocus />
                    </Field>
                    <Fields cols={2}>
                        <Field
                            label={
                                <>
                                    {t('Name')} <Optional />
                                </>
                            }
                            htmlFor="clone-name"
                            error={s.error('cloneName')}
                        >
                            <Input id="clone-name" className="font-mono" {...b.text('cloneName')} placeholder={t('from the domain')} autoComplete="off" maxLength={32} />
                        </Field>
                        <Field label={t('Environment')} htmlFor="clone-env" error={s.error('cloneEnv')}>
                            <Input id="clone-env" className="font-mono" {...b.text('cloneEnv')} list="clone-env-options" placeholder="staging" maxLength={s.data.envMaxLength} autoComplete="off" />
                            <datalist id="clone-env-options">
                                {(s.data.envSuggestions ?? []).map((suggestion: string) => (
                                    <option key={suggestion} value={suggestion} />
                                ))}
                            </datalist>
                        </Field>
                        {!custom && (
                            <Field
                                label={
                                    <>
                                        {t('Branch')} <Optional />
                                    </>
                                }
                                htmlFor="clone-branch"
                                error={s.error('cloneBranch')}
                            >
                                <Input id="clone-branch" className="font-mono" {...b.text('cloneBranch')} placeholder={st.app.branch || 'main'} autoComplete="off" />
                            </Field>
                        )}
                    </Fields>
                    <Check {...b.check('cloneWithDb')}>
                        {custom ? t('Copy the data of the databases') : t('Copy the data of the database')} <span className="text-muted-foreground">— {t('otherwise the copy starts with empty ones')}</span>
                    </Check>
                </ModalBody>
                <ModalFooter>
                    <Button type="button" variant="outline" onClick={() => void s.call('closeClone')}>
                        {t('Cancel')}
                    </Button>
                    <Button type="submit" disabled={s.isBusy('cloneApp')}>
                        <Copy /> {t('Clone')}
                    </Button>
                </ModalFooter>
            </form>
        </Modal>
    );
}

export default function AppDetail({ screen }: { screen: ScreenPayload<Record<string, any>, Record<string, any>> }) {
    const s = useScreen<Record<string, any>, Record<string, any>>(screen);
    const st = s.state;
    const d = s.data;
    const app = st.app;
    const head = d.head;
    const can = st.can ?? {};
    const { dialog, ask } = useConfirm();
    // The section clicked shows at once that it is being read; a click on another lets it go.
    const [going, setGoing] = useState<string | null>(null);
    const open = (next: string) => {
        setGoing(next);
        void s.load('setTab', next).then(() => setGoing((now) => (now === next ? null : now)));
    };

    // A deploy in progress — whoever started it. Asked often while one runs, now and then otherwise;
    // not while the page is waiting for an answer already, so asks do not pile up behind a slow one.
    usePoll(() => void (s.busy ? null : s.call('pollDeployStatus')), head?.deploy_active ? 3000 : 10000, Boolean(app) && !st.deployStatusUnsupported);

    if (!app) {
        return (
            <AppLayout title={s.title ?? st.appName}>
                {st.loading ? (
                    <div className="grid gap-4">
                        <Skeleton className="h-4 w-32" />
                        <Skeleton className="h-8 w-64" />
                        <div className="grid gap-4 lg:grid-cols-2">
                            <Skeleton className="h-40 w-full" />
                            <Skeleton className="h-40 w-full" />
                        </div>
                    </div>
                ) : (
                    <>
                        <PageHeader title={st.appName} eyebrow={<Link href={d.urls?.apps ?? '/apps'}>← {t('Apps')}</Link>} />
                        <Empty
                            icon="warning"
                            title={t('App not available')}
                            actions={
                                <Button variant="outline" asChild>
                                    <Link href={d.urls?.apps ?? '/apps'}>{t('Back to apps')}</Link>
                                </Button>
                            }
                        >
                            {String(tServer(st.error) || t('The app could not be loaded')).replace(/\.+$/, '')}. {t('It may live on another server — switch server from the header.')}
                        </Empty>
                    </>
                )}
            </AppLayout>
        );
    }

    const tab = going ?? String(st.activeTab ?? 'overview');
    // The overview is read with the app: it shows at once. Any other section, once the server has answered.
    const reading = tab !== st.activeTab && tab !== 'overview';
    const Section = SECTIONS[tab];
    const sectionLabel = Object.values((d.sectionNav?.sections ?? {}) as Record<string, Record<string, string>>).reduce<string>((found, items) => found || items[tab] || '', '') || tab;
    const auditRecord = st.auditLogIndex !== null && st.auditLogIndex !== undefined ? ((st.auditRecords ?? [])[st.auditLogIndex] ?? {}) : null;
    const noRepository = !head.is_node && !head.is_laravel && app.repository === '';

    return (
        <AppLayout title={s.title ?? app.app} section={`app.${tab}`}>
            <SectionLayout nav={d.sectionNav} active={tab} onSelect={open}>
                <PageHeader
                    title={app.app}
                    eyebrow={
                        <span className="flex items-center gap-1">
                            <Link href={d.urls.apps} className="hover:text-foreground">
                                {t('Apps')}
                            </Link>
                            <ChevronRight className="size-3" />
                            {d.server && (
                                <Link href={d.urls.server_apps} className="hover:text-foreground" title={t('Apps on :server', { server: d.server.name })}>
                                    {d.server.name}
                                </Link>
                            )}
                        </span>
                    }
                    subtitle={
                        <span className="flex flex-wrap items-center gap-1.5">
                            {app.suspended ? (
                                <Badge variant="medium">
                                    <Pause className="size-3" /> {t('Suspended')}
                                </Badge>
                            ) : (
                                <Badge variant="success">{t('Live')}</Badge>
                            )}
                            <Badge variant={app.env === 'production' ? 'muted' : 'brand'} className="font-mono" title={t('Environment')}>
                                {app.env}
                            </Badge>
                            <Badge variant="muted">{head.kind_label}</Badge>
                            <Badge variant="muted">{head.runtime_label}</Badge>
                            {head.preview_of_url && (
                                <Link href={head.preview_of_url} title={t('This app is the preview of a branch: it is removed when the branch is deleted from the repository')}>
                                    <Badge variant="muted">
                                        <GitBranch className="size-3" /> {t('Preview of :app', { app: app.preview_of })}
                                    </Badge>
                                </Link>
                            )}
                            {app.force_https && (
                                <Badge variant="muted">
                                    <Lock className="size-3" /> HTTPS
                                </Badge>
                            )}
                            <a href={head.site_url} target="_blank" rel="noopener" className="ml-1 inline-flex items-center gap-1 hover:text-foreground">
                                {app.domain} <ExternalLink className="size-3" />
                            </a>
                            {d.server && d.urls.server && (
                                <>
                                    <Link href={d.urls.server} className="ml-1 inline-flex items-center gap-1 hover:text-foreground" title={t('Open the server this app runs on')}>
                                        <ServerIcon className="size-3" /> {d.server.name}
                                    </Link>
                                    {d.serverIp && <Copyable value={d.serverIp} label={t('Copy server IP')} className="text-xs" />}
                                </>
                            )}
                        </span>
                    }
                    actions={
                        <>
                            {noRepository ? (
                                <Badge variant="muted">{t('SFTP-only app')}</Badge>
                            ) : (
                                can.deploy && (
                                    <Button onClick={() => void s.call('deploy')} disabled={head.deploy_active} title={head.deploy_active ? t('A deploy is already running') : undefined}>
                                        <Rocket /> {t('Deploy')}
                                    </Button>
                                )
                            )}
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline">
                                        {t('Actions')} <ChevronDown />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem asChild>
                                        <a href={head.site_url} target="_blank" rel="noopener">
                                            <ExternalLink /> {t('Open site')}
                                        </a>
                                    </DropdownMenuItem>
                                    {d.server && d.urls.server && (
                                        <DropdownMenuItem asChild>
                                            <Link href={d.urls.server}>
                                                <ServerIcon /> {t('Server: :server', { server: d.server.name })}
                                            </Link>
                                        </DropdownMenuItem>
                                    )}
                                    {can.edit && (
                                        <>
                                            {head.is_ssr && (
                                                <DropdownMenuItem
                                                    onSelect={() =>
                                                        ask({
                                                            title: t('Blue/green restart :app?', { app: app.app }),
                                                            body: t('The new process must pass its health path before traffic switches.'),
                                                            confirm: t('Restart'),
                                                            run: () => void s.call('restartNode'),
                                                        })
                                                    }
                                                >
                                                    <RefreshCw /> {t('Restart Node')}
                                                </DropdownMenuItem>
                                            )}
                                            <DropdownMenuItem
                                                onSelect={() => ask({ title: t('Restore ownership and modes of /home/:app?', { app: app.app }), confirm: t('Fix permissions'), run: () => void s.call('fixPermissions') })}
                                            >
                                                <Wrench /> {t('Fix permissions')}
                                            </DropdownMenuItem>
                                            {head.can_clone && (
                                                <DropdownMenuItem onSelect={() => void s.call('openClone')}>
                                                    <Copy /> {t('Clone app')}
                                                </DropdownMenuItem>
                                            )}
                                            {app.suspended ? (
                                                <DropdownMenuItem onSelect={() => void s.call('unsuspendApp')}>
                                                    <Play /> {t('Unsuspend')}
                                                </DropdownMenuItem>
                                            ) : (
                                                <DropdownMenuItem
                                                    onSelect={() =>
                                                        ask({ title: t('Take :app offline with an HTTP 503 maintenance page?', { app: app.app }), confirm: t('Suspend'), run: () => void s.call('suspendApp') })
                                                    }
                                                >
                                                    <Pause /> {t('Suspend')}
                                                </DropdownMenuItem>
                                            )}
                                        </>
                                    )}
                                    {can.delete && (
                                        <>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem variant="destructive" onSelect={() => void s.call('confirmDeleteApp')}>
                                                <Trash2 /> {t('Delete app')}
                                            </DropdownMenuItem>
                                        </>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </>
                    }
                />

                {head.banner && <DeployBanner s={s} ask={ask} />}

                {head.paused_commit && (
                    <Notice
                        type="warn"
                        className="mb-4"
                        title={
                            <>
                                {t('Automatic deploys paused on commit')} <code className="font-mono">{String(head.paused_commit).slice(0, 12)}</code>
                            </>
                        }
                        actions={
                            can.deploy && (
                                <>
                                    <Button size="sm" onClick={() => void s.call('deploy')}>
                                        <Rocket /> {t('Deploy now')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            ask({
                                                title: t('Let the webhook deploy commit :commit again?', { commit: String(head.paused_commit).slice(0, 12) }),
                                                confirm: t('Resume'),
                                                run: () => void s.call('unlockDeploy'),
                                            })
                                        }
                                    >
                                        <Play /> {t('Resume automatic deploys')}
                                    </Button>
                                </>
                            )
                        }
                    >
                        {t('Its deploy failed, so the webhook does not try the same commit again. The next push deploys as usual; a deploy started here that succeeds resumes them too.')}
                    </Notice>
                )}

                {!can.edit && (
                    <Notice type="info" className="mb-4">
                        {can.deploy ? t('Read-only: your access lets you look at this app and deploy it, not change it.') : t('Read-only: your access lets you look at this app, not change it.')}
                    </Notice>
                )}

                {st.error && (
                    <Notice type="danger" className="mb-4">
                        {tServer(st.error)}
                    </Notice>
                )}

                {reading ? (
                    <div aria-busy="true" className="grid gap-4">
                        <Skeleton className="h-40" />
                        <Skeleton className="h-56" />
                        <p className="text-sm text-muted-foreground">{t('Loading :section from the server…', { section: t(sectionLabel) })}</p>
                    </div>
                ) : Section ? (
                    <Section s={s} ask={ask} />
                ) : (
                    <Hint>{t('This section is not available.')}</Hint>
                )}
            </SectionLayout>

            {auditRecord && (
                <Modal
                    title={t('Deploy log — release :release', { release: auditRecord.release ?? '?' })}
                    subtitle={[String(auditRecord.event ?? 'deploy').replace(/^./, (c) => c.toUpperCase()), auditRecord.ts ? dateTime(auditRecord.ts) : null, auditRecord.origin || null].filter(Boolean).join(' · ')}
                    size="lg"
                    onClose={() => void s.call('closeAuditLog')}
                >
                    <ModalBody>
                        {st.auditLogMissing ? (
                            <Notice type="info" title={t('Not in the part of the log the panel reads')}>
                                {t('This deploy is older than the last 2000 lines of the deploy log. On the server:')} <code className="font-mono">sudo cipi deploy {app.app} --log=5000</code>.
                            </Notice>
                        ) : (
                            <Terminal lines={st.auditLogLines ?? []} title="deploy.log" maxHeight="60vh" />
                        )}
                    </ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => void s.call('closeAuditLog')}>
                            {t('Close')}
                        </Button>
                    </ModalFooter>
                </Modal>
            )}

            {st.showCloneModal && <CloneDialog s={s} />}

            {st.showDeleteModal && (
                <Modal title={t('Delete app')} onClose={() => void s.call('cancelDeleteApp')}>
                    <form
                        className="flex min-h-0 flex-1 flex-col"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('deleteApp');
                        }}
                    >
                        <ModalBody className="space-y-4">
                            <Notice type="danger" title={t('This cannot be undone')}>
                                {t('Deleting :app removes its Linux user and home, vhost, PHP pool or Node process, workers and database.', { app: st.appName })}
                            </Notice>
                            <Field
                                label={tx('Type :name to confirm', { name: <code>{st.appName}</code> })}
                                htmlFor="delete-confirm"
                                error={s.error('deleteConfirmation')}
                            >
                                <Input id="delete-confirm" autoComplete="off" autoFocus value={st.deleteConfirmation ?? ''} onChange={(e) => s.set('deleteConfirmation', e.target.value)} />
                            </Field>
                        </ModalBody>
                        <ModalFooter>
                            <Button type="button" variant="outline" onClick={() => void s.call('cancelDeleteApp')}>
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" variant="destructive" disabled={s.isBusy('deleteApp')}>
                                <Trash2 /> {t('Delete app')}
                            </Button>
                        </ModalFooter>
                    </form>
                </Modal>
            )}

            {dialog}
            <JobOverlay s={s} />
        </AppLayout>
    );
}
