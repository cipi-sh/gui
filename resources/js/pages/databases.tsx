import { Link } from '@inertiajs/react';
import { Boxes, Download, KeyRound, Link2, MoreHorizontal, Plus, RefreshCw, Search, Server as ServerIcon, Upload } from 'lucide-react';

import { useConfirm } from '@/components/confirm';
import { NativeSelect } from '@/components/details';
import { Field, Optional } from '@/components/field';
import { FilterMenu, type FilterOption } from '@/components/filter-menu';
import { JobOverlay, type JobData, type JobState } from '@/components/job-overlay';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Empty, PageHeader, TableActions } from '@/components/page';
import { Segmented } from '@/components/segmented';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { humanBytes, useDumpUpload, type UploadTarget } from '@/hooks/use-dump-upload';
import { useInit, useScreen, type Screen } from '@/hooks/use-screen';
import AppLayout from '@/layouts/app-layout';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';
import type { ScreenPayload } from '@/types';

/** A server: `id` is its UUID. */
type Brief = { id: string; name: string; host: string };
type Row = {
    name: string;
    /** Its server's UUID. */
    server_id: string;
    server_name: string;
    engine: string;
    engine_label: string;
    user: string | null;
    size: string | null;
    app: string | null;
    app_url: string | null;
    app_title: string;
    link: string;
    linkable: boolean;
    can_manage: boolean;
    last: string | null;
    last_path: string | null;
};
type State = JobState & {
    loading: boolean;
    error: string | null;
    enginesUnsupported: unknown[];
    search: string;
    showCreateModal: boolean;
    createServerId: number;
    dbName: string;
    dbEngine: string;
    dbApp: string;
    linkName: string | null;
    linkEngine: string | null;
    linkApp: string;
    restoreName: string | null;
    restoreFile: string;
    restoreConfirmation: string;
    restoreMode: string;
};
type Data = {
    servers: Brief[];
    multiServer: boolean;
    everyServer: boolean;
    scopeServer: Brief | null;
    /** The UUID of the server in view, '0' for every server. */
    scopeId: string;
    serverErrors: { id: string; name: string; message: string }[];
    scopeFailed: boolean;
    engineCards: { engine: string; label: string; servers: number; port: number | null; default: boolean; count: number }[];
    noLocal: { id: string; name: string; url: string }[];
    inViewCount: number;
    nothingLocal: boolean;
    serverOptions: FilterOption[];
    engineOptions: FilterOption[];
    engineFilter?: string;
    mysqlLabel: string;
    scopedCount: number;
    rows: Row[];
    canCreate: boolean;
    createServers: Brief[];
    createServer: Brief | null;
    createServerKey: string;
    createEngines: { engine: string; label: string; default: boolean; port: number | null }[];
    createApps: string[];
    linkApps: string[];
    linked: boolean;
    showAppColumn: boolean;
    upload: UploadTarget | null;
    actionServerId: string;
    isAdmin: boolean;
    urls: { servers: string };
    job: JobData;
};
type S = Screen<State, Data>;

function CreateDialog({ s }: { s: S }) {
    const st = s.state;
    const d = s.data;

    return (
        <Modal
            title={t('Create database')}
            subtitle={t('On :server — a user with the same name is created; its password is shown once.', { server: d.createServer?.name ?? t('this server') })}
            persistent
            onClose={() => void s.call('closeCreate')}
        >
            <form
                className="flex min-h-0 flex-1 flex-col"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('createDatabase');
                }}
            >
                <ModalBody className="grid gap-4">
                    {d.createServers.length > 1 && (
                        <Field label={t('Server')} htmlFor="db-server">
                            <NativeSelect id="db-server" value={d.createServerKey} onChange={(e) => void s.call('chooseCreateServer', e.target.value)}>
                                {d.createServers.map((server) => (
                                    <option key={server.id} value={server.id}>
                                        {server.name} — {server.host}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}
                    <Field label={t('Name')} htmlFor="db-name" error={s.error('dbName')}>
                        <Input id="db-name" className="font-mono" value={st.dbName ?? ''} onChange={(e) => s.set('dbName', e.target.value)} placeholder="analytics" autoComplete="off" autoFocus />
                    </Field>
                    {d.createEngines.length > 0 && (
                        <Field label={t('Engine')} error={s.error('dbEngine')}>
                            <div role="radiogroup" className={cn('grid gap-2', d.createEngines.length > 1 && 'sm:grid-cols-2')}>
                                {d.createEngines.map((engine) => (
                                    <button
                                        key={engine.engine}
                                        type="button"
                                        role="radio"
                                        aria-checked={st.dbEngine === engine.engine}
                                        onClick={() => s.set('dbEngine', engine.engine)}
                                        className={cn(
                                            'border p-3 text-left transition-colors last:odd:sm:col-span-full',
                                            st.dbEngine === engine.engine ? 'border-signal bg-signal-soft' : 'border-border hover:bg-muted/60',
                                        )}
                                    >
                                        <strong className="block text-sm">{engine.label}</strong>
                                        <span className="mt-0.5 block text-xs text-muted-foreground">
                                            {engine.default ? t('Server default') : t('Installed')}
                                            {engine.port ? ` · :${engine.port}` : ''}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        </Field>
                    )}
                    {d.createApps.length > 0 && (
                        <Field
                            label={
                                <>
                                    {t('Belongs to app')} <Optional />
                                </>
                            }
                            htmlFor="db-app"
                            error={s.error('dbApp')}
                            hint={t('For the database of a WordPress or another custom app, or a second database of a Laravel app: it is then shown with that app, here and on the server. A label only — nothing is written to the app.')}
                        >
                            <NativeSelect id="db-app" value={st.dbApp ?? ''} onChange={(e) => s.set('dbApp', e.target.value)}>
                                <option value="">{t('No app — a database on its own')}</option>
                                {d.createApps.map((app) => (
                                    <option key={app} value={app}>
                                        {app}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}
                </ModalBody>
                <ModalFooter>
                    <Button type="button" variant="outline" onClick={() => void s.call('closeCreate')}>
                        {t('Cancel')}
                    </Button>
                    <Button type="submit" disabled={s.isBusy('createDatabase')}>
                        <Plus /> {t('Create database')}
                    </Button>
                </ModalFooter>
            </form>
        </Modal>
    );
}

function LinkDialog({ s }: { s: S }) {
    const st = s.state;
    const d = s.data;

    return (
        <Modal
            title={t('Link :name to an app', { name: st.linkName ?? '' })}
            subtitle={tx("It is then shown as that app's database — here, in the apps list and in `cipi db list`. A label: the database keeps its user and password, and stays when the app is deleted.")}
            persistent
            onClose={() => void s.call('closeLink')}
        >
            <form
                className="flex min-h-0 flex-1 flex-col"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('saveLink');
                }}
            >
                <ModalBody>
                    {d.linkApps.length > 0 ? (
                        <Field label={t('App')} htmlFor="link-app" error={s.error('linkApp')}>
                            <NativeSelect id="link-app" value={st.linkApp ?? ''} onChange={(e) => s.set('linkApp', e.target.value)}>
                                <option value="">{t('Choose an app…')}</option>
                                {d.linkApps.map((app) => (
                                    <option key={app} value={app}>
                                        {app}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    ) : (
                        <p className="text-sm text-muted-foreground">{t('There is no app on this server to link it to.')}</p>
                    )}
                </ModalBody>
                <ModalFooter>
                    {d.linked && (
                        <Button type="button" variant="ghost" className="mr-auto text-danger" onClick={() => void s.call('unlink', st.linkName, st.linkEngine ?? '', d.actionServerId)}>
                            {t('Remove the link')}
                        </Button>
                    )}
                    <Button type="button" variant="outline" onClick={() => void s.call('closeLink')}>
                        {t('Cancel')}
                    </Button>
                    <Button type="submit" disabled={d.linkApps.length === 0 || s.isBusy('saveLink')}>
                        <Link2 /> {t('Link')}
                    </Button>
                </ModalFooter>
            </form>
        </Modal>
    );
}

function RestoreDialog({ s }: { s: S }) {
    const st = s.state;
    const d = s.data;
    const name = st.restoreName ?? '';
    const uploading = st.restoreMode === 'upload' && d.upload !== null;
    const upload = useDumpUpload(d.upload, (id) => s.call('restoreFromUpload', id));
    const warning = (
        <Notice type="warn">
            {tx('The dump replaces the current contents of :name. Take a backup first if you may need them.', { name: <strong>{name}</strong> })}
        </Notice>
    );
    const confirm = (disabled: boolean) => (
        <Field
            label={tx('Type :name to confirm', { name: <code>{name}</code> })}
            htmlFor="restore-confirm"
            error={s.error('restoreConfirmation')}
        >
            <Input id="restore-confirm" className="font-mono" autoComplete="off" disabled={disabled} value={st.restoreConfirmation ?? ''} onChange={(e) => s.set('restoreConfirmation', e.target.value)} />
        </Field>
    );

    return (
        <Modal title={t('Restore :name', { name })} persistent onClose={() => void s.call('closeRestore')}>
            {d.upload && (
                <div className="border-b px-6 py-3">
                    <Segmented
                        label={t('Where the dump is')}
                        options={[
                            { value: 'file', label: 'A file on the server' },
                            { value: 'upload', label: 'Upload a dump' },
                        ]}
                        value={st.restoreMode}
                        onChange={(mode) => void s.call('setRestoreMode', mode)}
                    />
                </div>
            )}
            {uploading ? (
                <>
                    <ModalBody className="grid gap-4">
                        {warning}
                        <Field
                            label={t('Dump file on this computer')}
                            htmlFor="restore-upload"
                            error={s.error('restoreUpload')}
                            hint={tx('A `.sql` or `.sql.gz` up to :max. It is sent in pieces, checked on the server, and deleted there when the restore ends. A larger one: copy it to the server and use its path.', { max: d.upload!.maxLabel })}
                        >
                            <Input id="restore-upload" type="file" accept=".sql,.gz,application/gzip,application/sql" disabled={upload.busy} onChange={(e) => upload.pick(e.target.files?.[0] ?? null)} />
                            {upload.tooLarge && <p className="text-xs text-destructive">{t("This file is :size: over the server's limit.", { size: upload.file ? humanBytes(upload.file.size) : '' })}</p>}
                            {upload.wrongType && <p className="text-xs text-destructive">{t('Only .sql and .sql.gz files can be restored.')}</p>}
                            {upload.error !== '' && (
                                <p className="text-xs text-destructive" role="alert">
                                    {tServer(upload.error)}
                                </p>
                            )}
                        </Field>
                        {upload.busy && (
                            <div>
                                <div role="progressbar" aria-label={t('Upload progress')} aria-valuemin={0} aria-valuemax={100} aria-valuenow={upload.percent} className="h-1.5 bg-muted">
                                    <div className="h-full bg-lime transition-[width]" style={{ width: `${upload.percent}%` }} />
                                </div>
                                <p className="mt-1.5 text-xs text-muted-foreground">
                                    {upload.state === 'uploading'
                                        ? t(':sent of :total · :percent%', { sent: humanBytes(upload.sent), total: upload.file ? humanBytes(upload.file.size) : '', percent: upload.percent })
                                        : t('Uploaded — starting the restore…')}
                                </p>
                            </div>
                        )}
                        {confirm(upload.busy)}
                    </ModalBody>
                    <ModalFooter>
                        {upload.state === 'uploading' ? (
                            <Button type="button" variant="outline" onClick={upload.cancel}>
                                {t('Stop the upload')}
                            </Button>
                        ) : (
                            <Button type="button" variant="outline" disabled={upload.state === 'restoring'} onClick={() => void s.call('closeRestore')}>
                                {t('Cancel')}
                            </Button>
                        )}
                        <Button
                            type="button"
                            disabled={!upload.ready}
                            onClick={() => {
                                if (st.restoreConfirmation === name) {
                                    void upload.send();
                                } else {
                                    upload.setError(t('Type the database name to confirm.'));
                                }
                            }}
                        >
                            <Upload /> {t('Upload and restore')}
                        </Button>
                    </ModalFooter>
                </>
            ) : (
                <form
                    className="flex min-h-0 flex-1 flex-col"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void s.call('restore');
                    }}
                >
                    <ModalBody className="grid gap-4">
                        {warning}
                        <Field label={t('Dump file on the server')} htmlFor="restore-file" error={s.error('restoreFile')} hint={tx('A `.sql.gz` created by Backup or `sudo cipi db backup`.')}>
                            <Input id="restore-file" className="font-mono" value={st.restoreFile ?? ''} onChange={(e) => s.set('restoreFile', e.target.value)} placeholder={`/var/log/cipi/backups/mariadb_${name}_20261007_030000.sql.gz`} />
                        </Field>
                        {confirm(false)}
                    </ModalBody>
                    <ModalFooter>
                        <Button type="button" variant="outline" onClick={() => void s.call('closeRestore')}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={s.isBusy('restore')}>
                            <Upload /> {t('Restore')}
                        </Button>
                    </ModalFooter>
                </form>
            )}
        </Modal>
    );
}

/**
 * What can be done to a database. With room, a button each; on a phone, one
 * menu that says what each does — three icons in a row are a guess there.
 */
function RowActions({ s, db, ask }: { s: S; db: Row; ask: ReturnType<typeof useConfirm>['ask'] }) {
    const actions = [
        { key: 'backup', icon: Download, label: t('Backup'), title: t('Back up :name: a dump in /var/log/cipi/backups', { name: db.name }), aria: t('Back up :name', { name: db.name }), run: () => void s.call('backup', db.name, db.engine, db.server_id) },
        { key: 'restore', icon: Upload, label: t('Restore'), title: t('Restore :name from a dump', { name: db.name }), aria: t('Restore :name', { name: db.name }), run: () => void s.call('openRestore', db.name, db.engine, db.server_id) },
        {
            key: 'password',
            icon: KeyRound,
            label: t('New password'),
            title: t('New password for :name', { name: db.name }),
            aria: t('New password for :name', { name: db.name }),
            run: () =>
                ask({
                    title: t('Generate a new password for :name?', { name: db.name }),
                    body: tx('Apps using it need the new `DB_PASSWORD`.'),
                    confirm: t('New password'),
                    run: () => void s.call('regeneratePassword', db.name, db.engine, db.server_id),
                }),
        },
        ...(db.linkable && db.link !== 'own'
            ? [
                  {
                      key: 'link',
                      icon: Link2,
                      label: db.link === 'linked' ? t('Linked') : t('Link'),
                      title: db.link === 'linked' ? t('Linked to :app — change or remove the link', { app: db.app ?? '' }) : t("Show this database as an app's"),
                      aria: t('Link :name to an app', { name: db.name }),
                      run: () => void s.call('openLink', db.name, db.engine, db.server_id),
                  },
              ]
            : []),
    ];

    return (
        <>
            {/* The action only some rows have comes first: the three every row has stay in their columns down the list. */}
            <TableActions className="hidden @xl:flex">
                {[...actions.filter((action) => action.key === 'link'), ...actions.filter((action) => action.key !== 'link')].map((action) => (
                    <Button key={action.key} variant="ghost" size="sm" title={action.title} aria-label={action.aria} onClick={action.run}>
                        <action.icon /> <span className="hidden @[72rem]:inline">{action.label}</span>
                    </Button>
                ))}
            </TableActions>
            <TableActions className="@xl:hidden">
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="icon-sm" aria-label={t('Actions for :name', { name: db.name })}>
                            <MoreHorizontal />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        {actions.map((action) => (
                            <DropdownMenuItem key={action.key} onSelect={action.run}>
                                <action.icon /> {action.label}
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            </TableActions>
        </>
    );
}

export default function Databases({ screen }: { screen: ScreenPayload<State, Data> }) {
    const s = useScreen<State, Data>(screen);
    const st = s.state;
    const d = s.data;
    const { dialog, ask } = useConfirm();
    const hasServers = d.servers.length > 0;
    const engineFilter = String((st as any).engineFilter ?? 'all');

    useInit(() => void s.call('loadDatabases'));

    const subtitle = d.scopeServer ? (
        <>
            {d.nothingLocal
                ? tx('On :server.', { server: <strong className="text-foreground">{d.scopeServer.name}</strong> })
                : tx(':engines and PostgreSQL databases on :server.', { engines: d.mysqlLabel, server: <strong className="text-foreground">{d.scopeServer.name}</strong> })}{' '}
            {d.multiServer && (
                <button type="button" className="text-signal underline-offset-2 hover:underline" onClick={() => void s.call('setScope', 0)}>
                    {t('Show every server')}
                </button>
            )}
        </>
    ) : d.multiServer ? (
        t(':engines and PostgreSQL databases on every connected server.', { engines: d.mysqlLabel })
    ) : undefined;

    return (
        <AppLayout title={s.title ?? t('Databases')}>
            <PageHeader
                title={t('Databases')}
                subtitle={subtitle}
                actions={
                    hasServers && (
                        <>
                            <Button variant="outline" onClick={() => void s.call('loadDatabases')} disabled={s.isBusy('loadDatabases')}>
                                <RefreshCw className={cn(s.isBusy('loadDatabases') && 'animate-spin')} /> {t('Refresh')}
                            </Button>
                            {d.canCreate && !d.nothingLocal && (
                                <Button onClick={() => void s.call('openCreate')}>
                                    <Plus /> {t('New database')}
                                </Button>
                            )}
                        </>
                    )
                }
            />

            {!hasServers ? (
                d.isAdmin ? (
                    <Empty
                        icon="servers"
                        title={t('No server connected')}
                        actions={
                            <Button asChild>
                                <Link href={d.urls.servers}>{t('Connect a server')}</Link>
                            </Button>
                        }
                    />
                ) : (
                    <Empty icon="lock" title={t('No access yet')}>
                        {t('An admin of this panel has not given you a server yet.')}
                    </Empty>
                )
            ) : (
                <div className="grid gap-4">
                    {st.error && <Notice type="danger">{tServer(st.error)}</Notice>}

                    {!st.loading && d.serverErrors.length > 0 && (
                        <Notice
                            type="danger"
                            title={d.serverErrors.length === 1 ? t('One server did not answer') : t(':count servers did not answer', { count: d.serverErrors.length })}
                            actions={
                                <>
                                    <Button variant="outline" size="sm" onClick={() => void s.call('loadDatabases')}>
                                        {t('Retry')}
                                    </Button>
                                    {d.isAdmin && (
                                        <Button variant="ghost" size="sm" asChild>
                                            <Link href={d.urls.servers}>{t('Check connections')}</Link>
                                        </Button>
                                    )}
                                </>
                            }
                        >
                            <ul>
                                {d.serverErrors.map((error) => (
                                    <li key={error.id}>
                                        <strong>{error.name}</strong> — {tServer(error.message)}
                                    </li>
                                ))}
                            </ul>
                        </Notice>
                    )}

                    {!st.loading && d.engineCards.length > 0 ? (
                        <div className="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4">
                            {d.engineCards.map((card) => (
                                <div key={card.engine} className="border bg-card p-4">
                                    <div className="flex items-center justify-between gap-2">
                                        <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{card.label}</p>
                                        {card.default && <Badge variant="brand">{t('Default')}</Badge>}
                                    </div>
                                    <p className="mt-1 text-2xl font-bold tracking-tight">{card.count}</p>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        {card.count === 1 ? t('database') : t('databases')}
                                        {d.scopeId !== '0' && card.port ? ` · ${t('port :port', { port: card.port })}` : d.everyServer && card.servers > 0 ? ` · ${tn(card.servers, 'on :count server', 'on :count servers')}` : ''}
                                    </p>
                                </div>
                            ))}
                        </div>
                    ) : (
                        !st.loading &&
                        (st.enginesUnsupported ?? []).length > 0 && <Notice type="info">{t('This server does not report its engines yet (update Cipi on it): databases are listed without engine information.')}</Notice>
                    )}

                    {!st.loading && d.noLocal.length > 0 && (
                        // A server with no MariaDB, MySQL or PostgreSQL of its own.
                        <Notice
                            type="info"
                            title={d.inViewCount === 1 ? t('No database server on this machine') : t('No database server on :servers', { servers: d.noLocal.map((server) => server.name).join(', ') })}
                        >
                            {d.noLocal.length === 1
                                ? t('It was set up without one, or it was removed: its apps are on SQLite or read a database elsewhere — a managed one, another server — so there is nothing to list, back up or create here.')
                                : t('They were set up without one, or it was removed: their apps are on SQLite or read a database elsewhere — a managed one, another server — so there is nothing to list, back up or create here.')}{' '}
                            {t('Install MariaDB, MySQL or PostgreSQL from')}{' '}
                            {d.noLocal.map((server, i) => (
                                <span key={server.id}>
                                    <Link href={server.url} className="underline underline-offset-2">
                                        {d.inViewCount === 1 ? t('Server → Databases') : t(':server → Databases', { server: server.name })}
                                    </Link>
                                    {i === d.noLocal.length - 1 ? '.' : ', '}
                                </span>
                            ))}
                        </Notice>
                    )}

                    <div className="flex flex-wrap items-center gap-2">
                        {d.multiServer && <FilterMenu name="Server" options={d.serverOptions} value={d.scopeId} onChange={(value) => void s.call('setScope', String(value))} />}
                        <FilterMenu name="Engine" options={d.engineOptions} value={engineFilter} onChange={(value) => void s.call('setEngineFilter', String(value))} />
                        <div className="relative ml-auto w-full sm:w-72">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                className="pl-8"
                                value={st.search ?? ''}
                                onChange={(e) => s.set('search', e.target.value, true)}
                                placeholder={d.everyServer ? t('Search databases, servers…') : t('Search databases…')}
                                aria-label={t('Search databases')}
                            />
                        </div>
                    </div>

                    {st.loading ? (
                        <div className="grid gap-2">
                            {[1, 2, 3].map((i) => (
                                <Skeleton key={i} className="h-12 w-full" />
                            ))}
                        </div>
                    ) : d.scopedCount === 0 && d.scopeFailed ? (
                        <Empty
                            icon="warning"
                            title={d.scopeServer ? t('Databases on :server could not be loaded', { server: d.scopeServer.name }) : t('Databases could not be loaded')}
                            actions={
                                <Button variant="outline" onClick={() => void s.call('loadDatabases')}>
                                    {t('Try again')}
                                </Button>
                            }
                        >
                            {t('The server did not answer — the reason is above.')}
                        </Empty>
                    ) : d.scopedCount === 0 ? (
                        <Empty
                            icon="database"
                            title={d.nothingLocal ? t('No database server here') : d.scopeServer ? t('No databases on :server yet', { server: d.scopeServer.name }) : t('No databases yet')}
                            actions={
                                d.canCreate &&
                                !d.nothingLocal && (
                                    <Button onClick={() => void s.call('openCreate')}>
                                        <Plus /> {t('Create database')}
                                    </Button>
                                )
                            }
                        >
                            {d.nothingLocal
                                ? t('An app says where its own is: Apps → the app → Overview.')
                                : `${t('Laravel apps get their own database automatically.')}${d.canCreate ? ` ${t('Create extra ones here — credentials are shown once.')}` : ''}`}
                        </Empty>
                    ) : d.rows.length === 0 ? (
                        <Empty icon="search" title={t('No databases match your filters')} />
                    ) : (
                        <div>
                            {/* User and the labels of the actions leave first, then the app and the last backup, then engine and server, which go under the name. */}
                            <div className="@container border bg-card">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('Database')}</TableHead>
                                            {d.everyServer && <TableHead className="hidden @3xl:table-cell">{t('Server')}</TableHead>}
                                            {d.showAppColumn && (
                                                <TableHead className="hidden @[54rem]:table-cell" title={t('The app a database belongs to: created with it, named after it, or linked here')}>
                                                    {t('App')}
                                                </TableHead>
                                            )}
                                            <TableHead className="hidden @3xl:table-cell">{t('Engine')}</TableHead>
                                            <TableHead className="hidden @[72rem]:table-cell">{t('User')}</TableHead>
                                            <TableHead className="text-right">{t('Size')}</TableHead>
                                            <TableHead className="hidden @[54rem]:table-cell">{t('Last backup')}</TableHead>
                                            <TableHead className="text-right">{t('Actions')}</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {d.rows.map((db) => (
                                            <TableRow key={`${db.server_id}-${db.engine}-${db.name}`}>
                                                <TableCell>
                                                    <span className="font-mono text-[0.8125rem] font-medium">{db.name}</span>
                                                    <div className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs whitespace-nowrap text-muted-foreground @3xl:hidden">
                                                        <span>{db.engine_label}</span>
                                                        {d.everyServer && (
                                                            <span className="inline-flex items-center gap-1">
                                                                <ServerIcon className="size-3" /> {db.server_name}
                                                            </span>
                                                        )}
                                                        {d.showAppColumn && db.app && (
                                                            <span className="inline-flex items-center gap-1">
                                                                <Boxes className="size-3" /> {db.app}
                                                            </span>
                                                        )}
                                                    </div>
                                                </TableCell>
                                                {d.everyServer && (
                                                    <TableCell className="hidden @3xl:table-cell">
                                                        <button
                                                            type="button"
                                                            className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                                                            title={t('Only the databases on :server', { server: db.server_name })}
                                                            onClick={() => void s.call('setScope', db.server_id)}
                                                        >
                                                            <ServerIcon className="size-3.5" /> {db.server_name}
                                                        </button>
                                                    </TableCell>
                                                )}
                                                {d.showAppColumn && (
                                                    <TableCell className="hidden @[54rem]:table-cell">
                                                        {db.app && db.app_url ? (
                                                            <span className="inline-flex items-center gap-2">
                                                                <Link href={db.app_url} className="hover:underline" title={t(db.app_title)}>
                                                                    {db.app}
                                                                </Link>
                                                                {db.link === 'linked' && <Badge variant="muted">{t('linked')}</Badge>}
                                                            </span>
                                                        ) : db.linkable ? (
                                                            <span className="text-muted-foreground">—</span>
                                                        ) : (
                                                            <span className="text-muted-foreground" title={t('This server does not report it yet: update Cipi on it')}>
                                                                n/a
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                )}
                                                <TableCell className="hidden @3xl:table-cell">
                                                    <Badge variant="muted">{db.engine_label}</Badge>
                                                </TableCell>
                                                <TableCell className="hidden font-mono text-[0.8125rem] @[72rem]:table-cell">{db.user ?? '—'}</TableCell>
                                                <TableCell className="text-right num">{db.size ?? '—'}</TableCell>
                                                <TableCell className="hidden max-w-64 truncate font-mono text-xs text-muted-foreground @[54rem]:table-cell" title={db.last_path ?? undefined}>
                                                    {db.last ?? '—'}
                                                </TableCell>
                                                <TableCell>
                                                    {db.can_manage ? (
                                                        <RowActions s={s} db={db} ask={ask} />
                                                    ) : (
                                                        <p className="text-right text-xs text-muted-foreground">{t('read-only')}</p>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                            <p className="mt-3 text-xs text-muted-foreground">
                                {t(':visible of :total databases', { visible: d.rows.length, total: d.scopedCount })}
                                {d.scopeServer ? ` ${t('on :server', { server: d.scopeServer.name })}` : d.multiServer ? ` ${t('on :count servers', { count: d.servers.length })}` : ''} ·{' '}
                                {tx('Dropping a database stays on the server CLI (`sudo cipi db delete`) by design.')}
                            </p>
                        </div>
                    )}
                </div>
            )}

            {st.showCreateModal && <CreateDialog s={s} />}
            {st.linkName && <LinkDialog s={s} />}
            {st.restoreName && <RestoreDialog key={`${d.actionServerId}-${st.restoreName}`} s={s} />}

            {dialog}
            <JobOverlay s={s} />
        </AppLayout>
    );
}
