import { Link } from '@inertiajs/react';
import { ExternalLink, FileText, GitBranch, KeyRound, Lock, MoreHorizontal, Pause, Play, Plus, RefreshCw, Rocket, Search, Server as ServerIcon, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';

import { useConfirm } from '@/components/confirm';
import { selectClass } from '@/components/details';
import { Field, Fields, Optional } from '@/components/field';
import { FilterMenu, type FilterOption } from '@/components/filter-menu';
import { JobOverlay, type JobData, type JobState } from '@/components/job-overlay';
import { MarketplaceAbout, MarketplaceLogin, MarketplacePicker, type MarketEntry } from '@/components/marketplace';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Dot, Empty, PageHeader, TableActions } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useInit, useScreen, type Screen } from '@/hooks/use-screen';
import AppLayout from '@/layouts/app-layout';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';
import type { ScreenPayload } from '@/types';

/** A server: `id` is its UUID. */
type Brief = { id: string; name: string; host: string };
type DeployCell = { state: 'ok' | 'failed' | 'rollback' | 'none'; when: string; title: string; subject?: string | null };

type Row = {
    app: string;
    /** Its server's UUID. */
    server_id: string;
    server_name: string;
    domain: string;
    aliases: number;
    env: string;
    branch: string;
    kind: string;
    kind_label: string;
    runtime_label: string;
    runtime: string;
    octane: string | null;
    engine_label: string | null;
    linked: { name: string; engine: string }[];
    has_repository: boolean;
    suspended: boolean;
    force_https: boolean;
    basic_auth: boolean;
    redirect_to: string | null;
    preview_of: string | null;
    nested: boolean;
    has_nested: boolean;
    nested_last: boolean;
    can: Record<string, boolean>;
    url: string;
    site_url: string;
    icon: string;
    last_deploy: DeployCell | null;
};

type Engine = { engine: string; label: string; default: boolean; port: number | null };

type State = JobState & {
    loading: boolean;
    error: string | null;
    deploysLoaded: boolean;
    deploysSupported: boolean;
    search: string;
    showCreateModal: boolean;
    createServerId: number;
    createDraft: boolean;
    deleteAppName: string;
    deleteServerName: string;
    deleteConfirmation: string;
    user: string;
    domain: string;
    repository: string;
    publicRepo: boolean;
    branch: string;
    env: string;
    php: string;
    dbName: string;
    appKind: string;
    wordpressLayout: string;
    noDb: boolean;
    rustQueue: boolean;
    rustScheduler: boolean;
    rustSsr: boolean;
    goMain: string;
    createSharedDirs: string;
    createSwitch: string;
    symfonyWorker: boolean;
    symfonyScheduler: boolean;
    docroot: string;
    engine: string;
    dbWhere: string;
    extEngine: string;
    extHost: string;
    extPort: string;
    extName: string;
    extUser: string;
    extPassword: string;
    extSsl: boolean;
    extCheck: boolean;
    noLocalServer: boolean;
    elsewhereSupported: boolean;
    octane: boolean;
    assetBuild: string;
    nodeMode: string;
    nodeFramework: string;
    nodeVersion: string;
    nodeBuild: string;
    nodeStart: string;
    nodeOutput: string;
    nodeHealthPath: string;
    nodeRuntimes: { major: number | string; version?: string; default?: boolean }[];
    nodeUnsupported: boolean;
    market: MarketEntry[];
    marketLoaded: boolean;
    marketUnavailable: string | null;
    marketId: string;
    marketEmail: string;
    marketLogin: string;
    marketImap: string;
    marketSmtp: string;
    marketSsl: boolean;
    legacyPhpVersions: string[];
    defaultPhpVersion: string | null;
};

type Data = {
    servers: Brief[];
    fleet: boolean;
    multiServer: boolean;
    createServers: Brief[];
    canCreate: boolean;
    scopeServer: Brief | null;
    /** The UUID of the server in view, '0' for every server. */
    scopeId: string;
    serverErrors: { id: string; name: string; message: string }[];
    scopeFailed: boolean;
    scopedCount: number;
    rows: Row[];
    visibleCount: number;
    visiblePreviews: number;
    typeFilter: string;
    typeLabel: string;
    serverOptions: FilterOption[];
    typeOptions: FilterOption[];
    isAdmin: boolean;
    otherServers: boolean;
    urls: { servers: string; php: string };
    createServer: Brief | null;
    createServerKey: string;
    phpVersions: string[];
    presets: Record<string, string>;
    preset: { build: string; start: string; output: string };
    ownServer: boolean;
    engines: Engine[];
    /** Where the new app's database can be: server, sqlite, external, none. Empty: not asked. */
    dbPlaces: string[];
    /** The application of the marketplace runs on MySQL and MariaDB alone. */
    marketOnMysql: boolean;
    buildPlaceholder: string;
    buildMaxLength: number;
    envSuggestions: string[];
    envMaxLength: number;
    job: JobData;
};

type S = Screen<State, Data>;

const APP_KINDS: [string, string, string][] = [
    ['laravel', 'Laravel', 'PHP-FPM or Octane, database, queue worker, scheduler'],
    ['wordpress', 'WordPress', 'From Git, zero-downtime releases — classic, Bedrock or Radicle, uploads kept'],
    ['symfony', 'Symfony', 'From Git, zero-downtime releases — Composer, cache, Doctrine migrations'],
    ['rust', 'Laravel Rust', 'Beta — compiled on deploy, blue/green, database, worker, scheduler'],
    ['go', 'Laravel Go', 'Beta — go build on deploy, blue/green, database, worker, scheduler'],
    ['node', 'Node', 'Next, Nuxt, SvelteKit, Astro, Remix or Vite — SPA, static or SSR'],
    ['custom', 'Custom PHP', 'Any PHP or static site — Git or SFTP only, your docroot'],
    ['marketplace', 'Marketplace', 'Ready-made, installed and configured: Matomo, Moodle, Kimai, Hackly, WordPress and more'],
];


/** A checkbox with what it turns on and a line on what that means. */
function Toggle({ checked, onChange, title, children, live }: { checked: boolean; onChange: (value: boolean) => void; title: ReactNode; children?: ReactNode; live?: boolean }) {
    return (
        <label className="flex cursor-pointer items-start gap-3 border border-border p-3 has-[:checked]:border-signal/60 has-[[data-state=checked]]:border-signal/60" data-live={live || undefined}>
            <Checkbox checked={checked} onCheckedChange={(value) => onChange(value === true)} className="mt-0.5" />
            <span className="min-w-0 text-sm">
                <span className="block font-medium">{title}</span>
                {children && <span className="mt-0.5 block text-xs text-muted-foreground [&_code]:font-mono">{children}</span>}
            </span>
        </label>
    );
}

function SiteIcon({ row }: { row: Row }) {
    if (row.nested) {
        return <GitBranch className="size-5 shrink-0 text-muted-foreground" />;
    }

    return <img src={row.icon} alt="" width={20} height={20} loading="lazy" decoding="async" className="size-5 shrink-0" />;
}

function EnvBadge({ env }: { env: string }) {
    return (
        <Badge variant={env === 'production' ? 'muted' : 'brand'} title={t('Environment: :env', { env })} className="font-mono">
            {env}
        </Badge>
    );
}

function StatusBadges({ row }: { row: Row }) {
    return (
        <div className="flex flex-wrap items-center gap-1.5">
            {row.suspended ? <Badge variant="medium">{t('Suspended')}</Badge> : <Badge variant="success">{t('Live')}</Badge>}
            {row.force_https && (
                <Badge variant="muted" title={t('HTTP → HTTPS redirect')}>
                    <Lock className="size-3" /> HTTPS
                </Badge>
            )}
            {row.basic_auth && (
                <Badge variant="muted" title={t('HTTP basic auth')}>
                    <KeyRound className="size-3" /> {t('Auth')}
                </Badge>
            )}
            {row.redirect_to !== null && (
                <Badge variant="muted" title={t('Redirects to :to', { to: row.redirect_to })}>
                    {t('Redirect')}
                </Badge>
            )}
        </div>
    );
}

function LastDeploy({ cell, loaded }: { cell: DeployCell | null; loaded: boolean }) {
    if (!loaded) {
        return <Skeleton className="h-4 w-16" />;
    }
    if (!cell) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <span className="flex items-start gap-1.5" title={cell.title}>
            {cell.state !== 'none' && <Dot tone={cell.state === 'failed' ? 'bad' : cell.state === 'rollback' ? 'warn' : 'ok'} className="mt-1.5" />}
            <span className="min-w-0">
                <span className="whitespace-nowrap">{cell.when}</span>
                {cell.state === 'failed' && <span className="block text-xs text-danger">{t('failed')}</span>}
                {cell.state === 'rollback' && <span className="block text-xs text-warning">{t('rollback')}</span>}
                {cell.subject && <span className="block max-w-44 truncate text-xs text-muted-foreground">{cell.subject}</span>}
            </span>
        </span>
    );
}

function RowActions({ s, row, multi, ask }: { s: S; row: Row; multi: boolean; ask: ReturnType<typeof useConfirm>['ask'] }) {
    const can = row.can;

    return (
        <TableActions>
            {(row.kind !== 'custom' || row.has_repository) && can.deploy && (
                <Button
                    variant="ghost"
                    size="sm"
                    title={multi ? t('Deploy :app on :server', { app: row.app, server: row.server_name }) : t('Deploy :app', { app: row.app })}
                    disabled={s.busy}
                    onClick={() => void s.call('deploy', row.app, row.server_id)}
                >
                    <Rocket className="size-4" /> <span className="hidden xl:inline">{t('Deploy')}</span>
                </Button>
            )}
            <Button variant="ghost" size="sm" asChild>
                <Link href={row.url}>{can.edit ? t('Manage') : t('Open')}</Link>
            </Button>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="ghost" size="icon" className="size-8" aria-label={t('More actions for :app', { app: row.app })}>
                        <MoreHorizontal className="size-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem asChild>
                        <a href={row.site_url} target="_blank" rel="noopener">
                            <ExternalLink /> {t('Open site')}
                        </a>
                    </DropdownMenuItem>
                    {can.logs && (
                        <DropdownMenuItem asChild>
                            <Link href={`${row.url}&tab=logs`}>
                                <FileText /> {t('Logs')}
                            </Link>
                        </DropdownMenuItem>
                    )}
                    {can.edit && (
                        <DropdownMenuItem
                            onSelect={() =>
                                ask({
                                    title: row.suspended ? t('Bring :app back online?', { app: row.app }) : t('Take :app offline with an HTTP 503 maintenance page?', { app: row.app }),
                                    confirm: row.suspended ? t('Unsuspend') : t('Suspend'),
                                    run: () => void s.call('toggleSuspend', row.app, row.suspended, row.server_id),
                                })
                            }
                        >
                            {row.suspended ? <Play /> : <Pause />} {row.suspended ? t('Unsuspend') : t('Suspend')}
                        </DropdownMenuItem>
                    )}
                    {can.delete && (
                        <>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem variant="destructive" onSelect={() => void s.call('confirmDeleteApp', row.app, row.server_id)}>
                                <Trash2 /> {t('Delete app')}
                            </DropdownMenuItem>
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
        </TableActions>
    );
}

function DatabaseCell({ row }: { row: Row }) {
    if (row.kind === 'laravel' || row.engine_label) {
        return (
            <>
                {row.engine_label}
                {row.linked.length > 0 && (
                    <span className="ml-1 text-xs text-muted-foreground" title={t('Linked: :names', { names: row.linked.map((d) => d.name).join(', ') })}>
                        +{row.linked.length}
                    </span>
                )}
            </>
        );
    }
    if (row.linked.length > 0) {
        return (
            <span title={t('Linked with cipi db link: :names', { names: row.linked.map((d) => `${d.name} (${d.engine})`).join(', ') })}>
                {row.linked[0].name}
                {row.linked.length > 1 && <span className="ml-1 text-xs text-muted-foreground">+{row.linked.length - 1}</span>}
            </span>
        );
    }

    return <span className="text-muted-foreground">—</span>;
}

const DB_PLACES: Record<string, string> = {
    server: 'On this server',
    sqlite: 'SQLite: a file of the app',
    external: 'Elsewhere: a managed one, another server',
    none: 'None for now',
};

/**
 * Where the new app's database is. On a server with a database server: one here,
 * as always, unless said otherwise. Without: SQLite or one elsewhere, whose
 * address and login go in the app's .env.
 */
function DatabasePlace({ s, text }: { s: S; text: (name: keyof State, props?: React.ComponentProps<typeof Input>) => ReactNode }) {
    const st = s.state;
    const d = s.data;
    const kind = st.appKind;
    const mysqlOnly = kind === 'wordpress' || d.marketOnMysql;
    const pgsql = !mysqlOnly && st.extEngine === 'pgsql';

    return (
        <div className="grid gap-4">
            <Field
                label={t('Database')}
                htmlFor="app-db-where"
                error={s.error('dbWhere')}
                hint={
                    st.dbWhere === 'sqlite'
                        ? t('A file in shared/, kept across deploys. Enough for a small app on one server.')
                        : st.dbWhere === 'none'
                          ? t('The app starts without one: set it later in its .env.')
                          : st.dbWhere === 'external'
                            ? t('It has to exist already, and let this server in: Cipi creates nothing there.')
                            : undefined
                }
            >
                <select id="app-db-where" className={selectClass} value={st.dbWhere} onChange={(e) => s.set('dbWhere', e.target.value, true)}>
                    {d.dbPlaces.map((place) => (
                        <option key={place} value={place}>
                            {t(DB_PLACES[place] ?? place)}
                        </option>
                    ))}
                </select>
                {st.noLocalServer && <p className="text-xs text-muted-foreground">{t('This server has no database server of its own. One is installed from Server → Databases.')}</p>}
            </Field>
            {st.dbWhere === 'external' && (
                <div className="grid gap-4 border border-border p-3">
                    {!mysqlOnly && (
                        <Field label={t('Database engine')} htmlFor="app-ext-engine" error={s.error('extEngine')}>
                            <select id="app-ext-engine" className={selectClass} value={st.extEngine} onChange={(e) => s.set('extEngine', e.target.value, true)}>
                                <option value="mariadb">MySQL / MariaDB</option>
                                <option value="pgsql">PostgreSQL</option>
                            </select>
                        </Field>
                    )}
                    <Fields cols="sm:grid-cols-[3fr_1fr]">
                        <Field label={t('Host')} htmlFor="app-ext-host" error={s.error('extHost')}>
                            {text('extHost', { id: 'app-ext-host', className: 'font-mono', placeholder: 'db.example.com', maxLength: 260 })}
                        </Field>
                        <Field label={t('Port')} htmlFor="app-ext-port" error={s.error('extPort')}>
                            {text('extPort', { id: 'app-ext-port', className: 'font-mono', placeholder: pgsql ? '5432' : '3306', inputMode: 'numeric', maxLength: 5 })}
                        </Field>
                    </Fields>
                    <Fields cols={3}>
                        <Field label={t('Database name')} htmlFor="app-ext-name" error={s.error('extName')}>
                            {text('extName', { id: 'app-ext-name', className: 'font-mono', placeholder: st.user || t('named like the app'), maxLength: 64 })}
                        </Field>
                        <Field label={t('User')} htmlFor="app-ext-user" error={s.error('extUser')}>
                            {text('extUser', { id: 'app-ext-user', className: 'font-mono', placeholder: st.extName || st.user || t('named like the app'), maxLength: 128 })}
                        </Field>
                        <Field label={t('Password')} htmlFor="app-ext-password" error={s.error('extPassword')}>
                            {text('extPassword', { id: 'app-ext-password', type: 'password', className: 'font-mono', autoComplete: 'new-password', maxLength: 256 })}
                        </Field>
                    </Fields>
                    <p className="text-xs leading-relaxed text-muted-foreground">{t("The password goes in the app's settings on the server. The panel does not keep it.")}</p>
                    <div className="grid gap-2">
                        {kind === 'laravel' && !pgsql && (
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox checked={st.extSsl} onCheckedChange={(v) => s.set('extSsl', v === true)} /> {t('Connect over TLS, checked against the public authorities')}
                            </label>
                        )}
                        {kind !== 'marketplace' && (
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox checked={st.extCheck} onCheckedChange={(v) => s.set('extCheck', v === true)} /> {t('Try the connection from the server before creating the app')}
                            </label>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}

/** New app → Marketplace: the application, then only what it asks for. */
function MarketplaceForm({ s, text }: { s: S; text: (name: keyof State, props?: React.ComponentProps<typeof Input>) => ReactNode }) {
    const st = s.state;
    const d = s.data;
    const entry = st.market.find((item) => item.id === st.marketId) ?? null;
    const asks = (input: string) => entry?.asks.includes(input) ?? false;

    if (st.marketUnavailable !== null) {
        return <Notice type="warn">{tServer(st.marketUnavailable)}</Notice>;
    }

    return (
        <>
            <MarketplacePicker entries={st.market} chosen={st.marketId} error={s.error('marketId')} onChoose={(id) => void s.call('chooseFromMarket', id)} />
            {entry && (
                <>
                    <MarketplaceAbout entry={entry} />
                    <Fields cols={2}>
                        <Field label={t('App name (Linux user)')} htmlFor="app-user" error={s.error('user')}>
                            {text('user', { id: 'app-user', placeholder: entry.default_user })}
                        </Field>
                        <Field label={t('Primary domain')} htmlFor="app-domain" error={s.error('domain')}>
                            {text('domain', { id: 'app-domain', placeholder: 'app.example.com' })}
                        </Field>
                        {asks('admin_user') && (
                            <Field
                                label={
                                    <>
                                        {t("Administrator's user name")} <Optional />
                                    </>
                                }
                                htmlFor="market-login"
                                error={s.error('marketLogin')}
                            >
                                {text('marketLogin', { id: 'market-login', placeholder: 'admin', maxLength: 40, autoCapitalize: 'none' })}
                            </Field>
                        )}
                        {asks('admin_email') && (
                            <Field
                                label={
                                    <>
                                        {t("Administrator's email")} <Optional />
                                    </>
                                }
                                htmlFor="market-email"
                                error={s.error('marketEmail')}
                            >
                                {text('marketEmail', { id: 'market-email', type: 'email', placeholder: `admin@${st.domain.trim() || 'app.example.com'}`, maxLength: 190 })}
                            </Field>
                        )}
                        {asks('imap_host') && (
                            <>
                                <Field label={t('IMAP server')} htmlFor="market-imap" error={s.error('marketImap')} hint={t('Where the mail is read from: a host, or host:port (993).')}>
                                    {text('marketImap', { id: 'market-imap', className: 'font-mono', placeholder: 'mail.example.com', maxLength: 260 })}
                                </Field>
                                <Field
                                    label={
                                        <>
                                            {t('SMTP server')} <Optional />
                                        </>
                                    }
                                    htmlFor="market-smtp"
                                    error={s.error('marketSmtp')}
                                    hint={t('Where it is sent through: a host, or host:port (587). Empty: the same host.')}
                                >
                                    {text('marketSmtp', { id: 'market-smtp', className: 'font-mono', placeholder: st.marketImap.trim().replace(/:\d+$/, '') || 'mail.example.com', maxLength: 260 })}
                                </Field>
                            </>
                        )}
                    </Fields>
                    {d.dbPlaces.length > 0 && <DatabasePlace s={s} text={text} />}
                    {entry.database === 'any' && st.dbWhere === 'server' && d.engines.length > 1 && (
                        <Field label={t('Database engine')} htmlFor="market-engine">
                            <select id="market-engine" className={selectClass} value={st.engine} onChange={(e) => s.set('engine', e.target.value)}>
                                {d.engines.map((item) => (
                                    <option key={item.engine} value={item.engine}>
                                        {item.label}
                                        {item.default ? ` · ${t('default')}` : ''}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={st.marketSsl} onCheckedChange={(v) => s.set('marketSsl', v === true)} /> {t('Install the certificate too: the domain points to this server already')}
                    </label>
                    <MarketplaceLogin entry={entry} />
                </>
            )}
        </>
    );
}

function CreateDialog({ s }: { s: S }) {
    const st = s.state;
    const d = s.data;
    const kind = st.appKind;
    const serverName = d.createServer?.name ?? t('this server');
    const text = (name: keyof State, props: React.ComponentProps<typeof Input> = {}) => (
        <Input value={String(st[name] ?? '')} onChange={(e) => s.set(name, e.target.value)} autoComplete="off" spellCheck={false} {...props} />
    );
    // The app's database is one of this server's: the form asks for its name and its engine.
    const here = d.dbPlaces.length === 0 || st.dbWhere === 'server';
    const rustEngine = st.noDb ? '' : !here ? (st.dbWhere === 'external' ? st.extEngine : '') : st.engine !== '' ? st.engine : (d.engines[0]?.engine ?? '');
    const rustEngineLabel = d.engines.find((e) => e.engine === rustEngine)?.label ?? (rustEngine === 'mariadb' ? 'MySQL' : rustEngine);
    const nodeVersions = (
        <>
            <option value="">{t('Server default')}</option>
            {st.nodeRuntimes.map((runtime) => (
                <option key={String(runtime.major)} value={String(runtime.major)}>
                    Node {runtime.major}
                    {runtime.version ? ` (${runtime.version})` : ''}
                    {runtime.default ? ` · ${t('default')}` : ''}
                </option>
            ))}
        </>
    );
    const sharedAlready: Record<string, string> = {
        laravel: t('storage/ is shared already.'),
        rust: t('storage/ is shared already.'),
        go: t('storage/ is shared already.'),
        symfony: t('var/log and var/sessions are shared already.'),
        wordpress: t('The uploads folder is shared already.'),
    };
    const createLabel: Record<string, string> = {
        laravel: t('Create Laravel app'),
        node: t('Create Node app'),
        custom: t('Create custom app'),
        wordpress: t('Create WordPress app'),
        symfony: t('Create Symfony app'),
        rust: t('Create Laravel Rust app'),
        go: t('Create Laravel Go app'),
        marketplace: t('Install'),
    };
    const fromMarket = kind === 'marketplace';
    const marketName = st.market.find((item) => item.id === st.marketId)?.name;

    return (
        <Modal
            title={t('Create app')}
            subtitle={t('On :server — Cipi provisions the Linux user, vhost, PHP pool or Node process, database and deploy key.', { server: serverName })}
            size="lg"
            persistent
            onClose={() => void s.call('closeCreate')}
        >
            <form
                className="flex min-h-0 flex-1 flex-col"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('createApp');
                }}
            >
                <ModalBody className="space-y-5">
                    {st.createDraft && (
                        <Notice
                            type="info"
                            actions={
                                <Button type="button" variant="outline" size="sm" onClick={() => void s.call('clearCreateForm')}>
                                    {t('Clear the form')}
                                </Button>
                            }
                        >
                            {t('Picked up where you left off — nothing typed here is lost when the dialog closes.')}
                        </Notice>
                    )}

                    {d.createServers.length > 1 && (
                        <Field label={t('Server')} htmlFor="app-server">
                            <select id="app-server" className={selectClass} value={d.createServerKey} onChange={(e) => void s.call('chooseCreateServer', e.target.value)}>
                                {d.createServers.map((server) => (
                                    <option key={server.id} value={server.id}>
                                        {server.name} — {server.host}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}

                    <div>
                        <span className="mb-1.5 block text-sm font-medium">{t('App type')}</span>
                        <div role="radiogroup" className="grid gap-2 sm:grid-cols-2">
                            {APP_KINDS.map(([key, label, hint]) => (
                                <button
                                    key={key}
                                    type="button"
                                    role="radio"
                                    aria-checked={kind === key}
                                    onClick={() => void s.call('setAppKind', key)}
                                    className={cn('border p-3 text-left transition-colors sm:last:odd:col-span-2', kind === key ? 'border-signal bg-signal-soft' : 'border-border hover:bg-muted/60')}
                                >
                                    <strong className="block text-sm">{label}</strong>
                                    <span className="mt-0.5 block text-xs text-muted-foreground">{t(hint)}</span>
                                </button>
                            ))}
                        </div>
                    </div>

                    {fromMarket ? (
                        <MarketplaceForm s={s} text={text} />
                    ) : (
                        <>
                            <Fields cols={2}>
                                <Field label={t('App name (Linux user)')} htmlFor="app-user" error={s.error('user')}>
                                    {text('user', { id: 'app-user', placeholder: 'myapp' })}
                                </Field>
                                <Field label={t('Primary domain')} htmlFor="app-domain" error={s.error('domain')}>
                                    {text('domain', { id: 'app-domain', placeholder: t('app.example.com or *.example.com') })}
                                </Field>
                            </Fields>

                            <Fields cols="sm:grid-cols-[2fr_1fr]">
                                <Field
                                    label={
                                        <>
                                            {t('Repository')}{' '}
                                            <span className="font-normal text-muted-foreground">
                                                {st.publicRepo ? t('(its https address)') : kind === 'custom' ? t('(optional — empty for SFTP only)') : t('(Git SSH URL; on Hub, its https address)')}
                                            </span>
                                        </>
                                    }
                                    htmlFor="app-repo"
                                    error={s.error('repository')}
                                >
                                    {text('repository', { id: 'app-repo', placeholder: 'git@github.com:org/repo.git' })}
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox checked={st.publicRepo} onCheckedChange={(v) => s.set('publicRepo', v === true, true)} /> {t('A public repository that is not mine')}
                                    </label>
                                    {st.publicRepo && (
                                        <p className="text-xs text-muted-foreground">
                                            {t('Its https:// address is enough: Cipi reads it without a deploy key. Only its owner can add a webhook to it, so pushes cannot deploy this app — you deploy it from the panel or the server when you want the latest commit.')}
                                        </p>
                                    )}
                                    {['wordpress', 'symfony', 'rust', 'go'].includes(kind) && (
                                        <p className="text-xs text-muted-foreground">{t('Required: every deploy is a release of this repository. A site uploaded over SFTP, with no repository, is a Custom PHP app.')}</p>
                                    )}
                                    {kind === 'custom' && (
                                        <p className="text-xs text-muted-foreground">
                                            {t('Without a repository the files come over SFTP, and the domain shows a Coming soon page until your index.php or index.html is in the document root.')}
                                        </p>
                                    )}
                                </Field>
                                <Field
                                    label={
                                        <>
                                            {t('Branch')} <Optional />
                                        </>
                                    }
                                    htmlFor="app-branch"
                                    error={s.error('branch')}
                                    hint={t('Empty: main when the repository has it, otherwise its default branch.')}
                                >
                                    {text('branch', { id: 'app-branch', placeholder: t("the repository's own") })}
                                </Field>
                            </Fields>

                            <Field
                                label={t('Environment')}
                                htmlFor="app-env"
                                error={s.error('env')}
                                hint={t(
                                    'Tells the environments of a project apart — production, staging, development, testing or your own word (lowercase letters, digits, - and _). Shown as a badge in the lists, and deploys read cipi-<environment>.yml before cipi.yml.',
                                )}
                            >
                                {text('env', { id: 'app-env', list: 'app-env-options', placeholder: 'production', maxLength: d.envMaxLength, autoCapitalize: 'none', className: 'sm:max-w-xs font-mono' })}
                                <datalist id="app-env-options">
                                    {d.envSuggestions.map((suggestion) => (
                                        <option key={suggestion} value={suggestion} />
                                    ))}
                                </datalist>
                            </Field>

                            {kind === 'node' ? (
                                <>
                                    {st.nodeUnsupported && (
                                        <Notice type="warn">
                                            {t('Node apps need an up-to-date Cipi on the server (sudo cipi self-update && sudo cipi api update) and the node-view ability on the token.')}
                                        </Notice>
                                    )}
                                    <Fields cols={3}>
                                        <Field label={t('Framework')} htmlFor="node-framework">
                                            <select id="node-framework" className={selectClass} value={st.nodeFramework} onChange={(e) => s.set('nodeFramework', e.target.value, true)}>
                                                <option value="">{t('None (set commands)')}</option>
                                                {Object.entries(d.presets).map(([key, label]) => (
                                                    <option key={key} value={key}>
                                                        {label}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <Field label={t('Mode')} htmlFor="node-mode" error={s.error('nodeMode')}>
                                            <select id="node-mode" className={selectClass} value={st.nodeMode} onChange={(e) => s.set('nodeMode', e.target.value, true)}>
                                                <option value="spa">{t('SPA — client-side routing')}</option>
                                                <option value="static">{t('Static — prebuilt files')}</option>
                                                <option value="ssr">{t('SSR — Node process')}</option>
                                            </select>
                                        </Field>
                                        <Field label={t('Node version')} htmlFor="node-version">
                                            <select id="node-version" className={selectClass} value={st.nodeVersion} onChange={(e) => s.set('nodeVersion', e.target.value)}>
                                                {nodeVersions}
                                            </select>
                                        </Field>
                                    </Fields>
                                    <Fields cols={2}>
                                        <Field label={t('Build command')} htmlFor="node-build">
                                            {text('nodeBuild', { id: 'node-build', className: 'font-mono', placeholder: d.preset.build || 'npm run build' })}
                                        </Field>
                                        {st.nodeMode === 'ssr' ? (
                                            <>
                                                <Field label={t('Start command')} htmlFor="node-start">
                                                    {text('nodeStart', { id: 'node-start', className: 'font-mono', placeholder: d.preset.start || 'npm run start' })}
                                                </Field>
                                                <Field label={t('Health path')} htmlFor="node-health" error={s.error('nodeHealthPath')}>
                                                    {text('nodeHealthPath', { id: 'node-health', className: 'font-mono', placeholder: '/' })}
                                                </Field>
                                            </>
                                        ) : (
                                            <Field label={t('Output directory')} htmlFor="node-output">
                                                {text('nodeOutput', { id: 'node-output', className: 'font-mono', placeholder: d.preset.output || 'dist' })}
                                            </Field>
                                        )}
                                    </Fields>
                                </>
                            ) : kind === 'rust' || kind === 'go' ? (
                                <>
                                    <Notice type="info">
                                        {kind === 'go'
                                            ? t('Laravel for Go is in beta and this app type is experimental. The first deploy downloads every module and compiles the app: allow a minute or two.')
                                            : t('Laravel for Rust is in beta and this app type is experimental. The first deploy installs nothing more but compiles every crate: allow several minutes.')}
                                    </Notice>
                                    {rustEngine !== '' && rustEngine !== 'pgsql' && (
                                        <Notice type="info">
                                            {kind === 'go'
                                                ? t("The database of this app will be :engine. Laravel's skeleton lists the PostgreSQL driver only, so the deploy adds mysql.Driver to the app's database configuration.", { engine: rustEngineLabel })
                                                : t("The database of this app will be :engine. Laravel's skeleton builds the PostgreSQL driver only, so the deploy adds database-mysql to the features it builds.", { engine: rustEngineLabel })}
                                        </Notice>
                                    )}
                                    <Fields cols={3}>
                                        <Field
                                            label={
                                                <>
                                                    {t('Node version')} <span className="font-normal text-muted-foreground">({t('frontend build')})</span>
                                                </>
                                            }
                                            htmlFor="rust-node-version"
                                        >
                                            <select id="rust-node-version" className={selectClass} value={st.nodeVersion} onChange={(e) => s.set('nodeVersion', e.target.value)}>
                                                {nodeVersions}
                                            </select>
                                        </Field>
                                        <Field label={t('Frontend build')} htmlFor="rust-build">
                                            {text('nodeBuild', { id: 'rust-build', className: 'font-mono', placeholder: 'npm run build' })}
                                        </Field>
                                        <Field label={t('Health path')} htmlFor="rust-health" error={s.error('nodeHealthPath')}>
                                            {text('nodeHealthPath', { id: 'rust-health', className: 'font-mono', placeholder: '/up' })}
                                        </Field>
                                    </Fields>
                                    {kind === 'go' && (
                                        <Field
                                            label={
                                                <>
                                                    {t('Main package')} <Optional />
                                                </>
                                            }
                                            htmlFor="go-main"
                                            error={s.error('goMain')}
                                        >
                                            {text('goMain', { id: 'go-main', className: 'font-mono', placeholder: './cmd/server', maxLength: 130 })}
                                        </Field>
                                    )}
                                    <div className="grid gap-2">
                                        <Toggle checked={st.rustQueue} onChange={(v) => s.set('rustQueue', v)} title={t('Queue worker')}>
                                            {t("The app's own binary with queue:work, restarted on each new release.")}
                                        </Toggle>
                                        <Toggle checked={st.rustScheduler} onChange={(v) => s.set('rustScheduler', v)} title={t('Scheduler')}>
                                            {t('schedule:run every minute, from the release being served.')}
                                        </Toggle>
                                        <Toggle checked={st.rustSsr} onChange={(v) => s.set('rustSsr', v)} title={t('Inertia server-side rendering')}>
                                            {t('A Node process beside the app renders the first page: npm run build:ssr on deploy, INERTIA_SSR=true in the .env.')}{' '}
                                            {kind === 'go' ? t('Each app has an SSR server of its own, on its own port.') : t('One app per server can have it: the job refuses a second.')}
                                        </Toggle>
                                    </div>
                                </>
                            ) : (
                                <>
                                    <Fields cols={2}>
                                        <Field label={t('PHP version')} htmlFor="app-php" error={s.error('php')}>
                                            <select id="app-php" className={selectClass} value={st.php} onChange={(e) => s.set('php', e.target.value)}>
                                                {d.phpVersions.map((version) => (
                                                    <option key={version} value={version}>
                                                        PHP {version}
                                                        {version === st.defaultPhpVersion ? ` · ${t('default')}` : ''}
                                                    </option>
                                                ))}
                                            </select>
                                            <p className="text-xs text-muted-foreground">
                                                {t('Versions installed on :server', { server: serverName })} ·{' '}
                                                <Link href={d.urls.php} className="text-signal underline-offset-2 hover:underline">
                                                    {t('install another')}
                                                </Link>
                                            </p>
                                            {st.legacyPhpVersions.length > 0 && (
                                                <p className="text-xs text-muted-foreground">
                                                    {tn(st.legacyPhpVersions.length, 'PHP :list is installed too, but legacy: not available to a new app.', 'PHP :list are installed too, but legacy: not available to a new app.', {
                                                        list: st.legacyPhpVersions.join(', '),
                                                    })}
                                                </p>
                                            )}
                                        </Field>
                                        {kind === 'laravel' && here && d.engines.length > 0 && (
                                            <Field label={t('Database engine')} htmlFor="app-engine" error={s.error('engine')}>
                                                <select id="app-engine" className={selectClass} value={st.engine} onChange={(e) => s.set('engine', e.target.value)}>
                                                    {d.engines.map((item) => (
                                                        <option key={item.engine} value={item.engine}>
                                                            {item.label}
                                                            {item.default ? ` · ${t('default')}` : ''}
                                                            {item.port ? ` · :${item.port}` : ''}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                        )}
                                        {kind === 'custom' && (
                                            <Field label={t('Document root')} htmlFor="app-docroot" error={s.error('docroot')}>
                                                {text('docroot', { id: 'app-docroot', className: 'font-mono', placeholder: t('(home root) or public') })}
                                            </Field>
                                        )}
                                        {kind === 'symfony' && (
                                            <Field
                                                label={
                                                    <>
                                                        {t('Document root')} <Optional />
                                                    </>
                                                }
                                                htmlFor="app-docroot"
                                                error={s.error('docroot')}
                                            >
                                                {text('docroot', { id: 'app-docroot', className: 'font-mono', placeholder: 'public' })}
                                            </Field>
                                        )}
                                        {kind === 'wordpress' && (
                                            <Field
                                                label={t('Project layout')}
                                                htmlFor="app-wp-layout"
                                                error={s.error('wordpressLayout')}
                                                hint={
                                                    st.wordpressLayout === 'bedrock'
                                                        ? t('Served from web/, WordPress in web/wp, configured by .env.')
                                                        : st.wordpressLayout === 'radicle'
                                                          ? t('Served from public/, WordPress in public/wp, configured by .env.')
                                                          : t('WordPress at the root of the repository: Cipi writes its wp-config.php.')
                                                }
                                            >
                                                <select id="app-wp-layout" className={selectClass} value={st.wordpressLayout} onChange={(e) => s.set('wordpressLayout', e.target.value, true)}>
                                                    <option value="classic">{t('Classic WordPress')}</option>
                                                    <option value="bedrock">Bedrock (roots.io)</option>
                                                    <option value="radicle">Radicle (roots.io)</option>
                                                </select>
                                            </Field>
                                        )}
                                    </Fields>
                                    {(kind === 'wordpress' || kind === 'symfony') && (
                                        <Field
                                            label={
                                                <>
                                                    {t('Build command')} <Optional />
                                                </>
                                            }
                                            htmlFor="app-fw-build"
                                            error={s.error('assetBuild')}
                                            hint={
                                                kind === 'symfony'
                                                    ? t('Front-end assets (Encore, Vite): runs on every deploy, before the release goes live.')
                                                    : t('Front-end assets (a theme built with Vite or webpack): runs on every deploy, before the release goes live.')
                                            }
                                        >
                                            {text('assetBuild', { id: 'app-fw-build', className: 'font-mono', placeholder: d.buildPlaceholder, maxLength: d.buildMaxLength })}
                                        </Field>
                                    )}
                                    {kind === 'wordpress' && (
                                        <p className="text-xs text-muted-foreground">
                                            {t('Plugins, themes and WordPress itself come from the repository (or Composer): wp-admin does not install or update them, because each deploy replaces the release whole. Uploads are kept in shared/.')}
                                        </p>
                                    )}
                                    {kind === 'laravel' && (
                                        <>
                                            <Toggle checked={st.octane} onChange={(v) => s.set('octane', v)} title={t('Laravel Octane (FrankenPHP)')}>
                                                {t('Nginx proxies to a long-lived Octane worker instead of PHP-FPM. Needs laravel/octane in the repo and more RAM.')}
                                            </Toggle>
                                            <Field
                                                label={
                                                    <>
                                                        {t('Build command')} <Optional />
                                                    </>
                                                }
                                                htmlFor="app-asset-build"
                                                error={s.error('assetBuild')}
                                                hint={t('Front-end assets (Vite, Mix): runs on every deploy, before the release goes live.')}
                                            >
                                                {text('assetBuild', { id: 'app-asset-build', className: 'font-mono', placeholder: d.buildPlaceholder, maxLength: d.buildMaxLength })}
                                            </Field>
                                        </>
                                    )}
                                </>
                            )}

                            {kind === 'symfony' && (
                                <div className="grid gap-2">
                                    <Toggle checked={st.symfonyWorker} onChange={(v) => s.set('symfonyWorker', v)} title={t('Messenger worker')}>
                                        {t('messenger:consume async under Supervisor, started again on each new release. For an app that has symfony/messenger.')}
                                    </Toggle>
                                    <Toggle checked={st.symfonyScheduler} onChange={(v) => s.set('symfonyScheduler', v)} title={t('Scheduler')}>
                                        {t('A worker on scheduler_default, the transport of symfony/scheduler.')}
                                    </Toggle>
                                </div>
                            )}

                            {d.dbPlaces.length > 0 && <DatabasePlace s={s} text={text} />}

                            {st.noLocalServer && d.dbPlaces.length === 0 && (
                                <Notice type="warn" title={t('No database server on this machine')}>
                                    {kind === 'node' || kind === 'custom'
                                        ? t('A database cannot be created with the app: write the address of one elsewhere in its configuration, or install one from Server → Databases.')
                                        : t('This version of Cipi writes a database of this server in the .env, and the app does not start on it. Update Cipi on the server first (6.3.0): the app can then be created on SQLite or on a database elsewhere.')}
                                </Notice>
                            )}

                            {kind !== 'laravel' && here && !st.noLocalServer && (
                                <Fields cols={2}>
                                    {['wordpress', 'symfony', 'rust', 'go'].includes(kind) ? (
                                        <Field label={t('Database')} htmlFor="app-db" error={s.error('dbName')}>
                                            {text('dbName', { id: 'app-db', className: 'font-mono', placeholder: t('named like the app'), maxLength: 64, disabled: st.noDb })}
                                            <label className="flex items-center gap-2 text-sm">
                                                <Checkbox checked={st.noDb} onCheckedChange={(v) => s.set('noDb', v === true, true)} /> {t('No database')}
                                            </label>
                                        </Field>
                                    ) : (
                                        <Field
                                            label={
                                                <>
                                                    {t('New database')} <Optional />
                                                </>
                                            }
                                            htmlFor="app-db"
                                            error={s.error('dbName')}
                                        >
                                            {text('dbName', { id: 'app-db', className: 'font-mono', placeholder: `${kind === 'custom' ? 'wpblog' : 'appdata'} — ${t('empty for none')}`, maxLength: 64 })}
                                        </Field>
                                    )}
                                    {d.engines.length > 1 && kind !== 'wordpress' && !(['rust', 'go', 'symfony'].includes(kind) && st.noDb) && (
                                        <Field label={t('Database engine')} htmlFor="app-db-engine" error={s.error('engine')}>
                                            <select id="app-db-engine" className={selectClass} value={st.engine} onChange={(e) => s.set('engine', e.target.value, true)}>
                                                {d.engines.map((item) => (
                                                    <option key={item.engine} value={item.engine}>
                                                        {item.label}
                                                        {item.default ? ` · ${t('default')}` : ''}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                    )}
                                    <p className="pb-4 text-xs leading-relaxed text-muted-foreground sm:col-span-2">
                                        {t('Created with the app and shown as its own: a user of the same name and a generated password, which the result of the job shows once.')}{' '}
                                        {kind === 'wordpress' && t("On MySQL/MariaDB, and already written to the app's .env with its salts.")}
                                        {(kind === 'rust' || kind === 'go') && t("Already written to the app's .env as DATABASE_URL.")}
                                        {kind === 'symfony' && t("Already written to the app's .env.local as DATABASE_URL, with Messenger on it and a Valkey instance of the app's own as REDIS_URL.")}
                                        {kind === 'custom' && t('WordPress and the like ask for exactly these: database name, user, password, host 127.0.0.1.')}
                                    </p>
                                </Fields>
                            )}

                            {kind !== 'custom' && (
                                <details className="border border-border" open={st.createSharedDirs !== '' || st.createSwitch !== 'bluegreen' || undefined}>
                                    <summary className="cursor-pointer px-3 py-2 text-sm font-medium">{d.ownServer ? t('Shared directories and deploy switch') : t('Shared directories')}</summary>
                                    <div className="grid gap-4 border-t border-border p-3">
                                        <Field
                                            label={
                                                <>
                                                    {t('Shared directories')} <Optional />
                                                </>
                                            }
                                            htmlFor="app-shared-dirs"
                                            error={s.error('createSharedDirs')}
                                            hint={`${t('Folders the app writes to while it runs — uploads, the folder of an SQLite file — kept in shared/ and linked into every release, so a deploy does not lose them. One per line, inside the repository.')} ${sharedAlready[kind] ?? t('Nothing is shared already.')}`}
                                        >
                                            <Textarea
                                                id="app-shared-dirs"
                                                rows={2}
                                                className="font-mono"
                                                placeholder="public/uploads"
                                                autoComplete="off"
                                                spellCheck={false}
                                                value={st.createSharedDirs}
                                                onChange={(e) => s.set('createSharedDirs', e.target.value)}
                                            />
                                        </Field>
                                        {d.ownServer && (
                                            <Field
                                                label={t('Deploy switch')}
                                                htmlFor="app-switch"
                                                hint={t('Stop, then start is for an app that cannot run twice at once (an SQLite file, a lock, a fixed port): the site answers 502 for the seconds in between.')}
                                            >
                                                <select id="app-switch" className={selectClass} value={st.createSwitch} onChange={(e) => s.set('createSwitch', e.target.value)}>
                                                    <option value="bluegreen">{t('Blue/green — the new release starts beside the one serving')}</option>
                                                    <option value="recreate">{t('Stop, then start — the serving release stops first')}</option>
                                                </select>
                                            </Field>
                                        )}
                                    </div>
                                </details>
                            )}
                        </>
                    )}
                </ModalBody>
                <ModalFooter>
                    <Button type="button" variant="outline" onClick={() => void s.call('closeCreate')}>
                        {t('Cancel')}
                    </Button>
                    <Button type="submit" disabled={s.isBusy('createApp') || (fromMarket && !marketName)}>
                        <Plus /> {fromMarket && marketName ? t('Install :name', { name: marketName }) : (createLabel[kind] ?? t('Create app'))}
                    </Button>
                </ModalFooter>
            </form>
        </Modal>
    );
}

export default function Apps({ screen }: { screen: ScreenPayload<State, Data> }) {
    const s = useScreen<State, Data>(screen);
    const st = s.state;
    const d = s.data;
    const { dialog, ask } = useConfirm();
    const everyServer = d.multiServer && d.scopeId === '0';
    const hasServers = d.servers.length > 0;
    const showDeploys = !st.deploysLoaded || st.deploysSupported;

    useInit(() => void s.call('loadApps'));
    // The last deploy of each app is asked once the list is on the page (and again after a reload).
    useInit(() => {
        if (!st.loading && !st.deploysLoaded && d.rows.length > 0) {
            void s.call('loadLastDeploys');
        }
    }, [st.loading, st.deploysLoaded, d.rows.length]);

    const subtitle = d.scopeServer ? (
        <>
            {t('Laravel, Node and custom PHP apps on')} <strong className="text-foreground">{d.scopeServer.name}</strong>.{' '}
            {d.multiServer && (
                <button type="button" className="text-signal underline-offset-2 hover:underline" onClick={() => void s.call('setScope', 0)}>
                    {t('Show every server')}
                </button>
            )}
            {d.otherServers && <span>{t('Switch server from the header.')}</span>}
        </>
    ) : d.multiServer ? (
        t('Laravel, Node and custom PHP apps on every connected server.')
    ) : hasServers ? (
        <>
            {t('Laravel, Node and custom PHP apps on')} <strong className="text-foreground">{d.servers[0].name}</strong>.
        </>
    ) : undefined;

    return (
        <AppLayout title={s.title ?? t('Apps')}>
            <PageHeader
                title={t('Apps')}
                subtitle={subtitle}
                actions={
                    hasServers && (
                        <>
                            <Button variant="outline" onClick={() => void s.call('loadApps')} disabled={s.isBusy('loadApps')}>
                                <RefreshCw className={cn(s.isBusy('loadApps') && 'animate-spin')} /> {t('Refresh')}
                            </Button>
                            {d.canCreate && (
                                <Button onClick={() => void s.call('openCreate')}>
                                    <Plus /> {t('New app')}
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
                    >
                        {t('Connect a Cipi server first; its apps will show up here.')}
                    </Empty>
                ) : (
                    <Empty icon="lock" title={t('No access yet')}>
                        {t('An admin of this panel has not given you a server or an app yet.')}
                    </Empty>
                )
            ) : (
                <>
                    {st.error && (
                        <Notice type="danger" className="mb-4">
                            {tServer(st.error)}
                        </Notice>
                    )}

                    {!st.loading && d.serverErrors.length > 0 && (
                        <Notice
                            type="danger"
                            className="mb-4"
                            title={d.serverErrors.length === 1 ? t('One server did not answer') : t(':count servers did not answer', { count: d.serverErrors.length })}
                            actions={
                                <>
                                    <Button variant="outline" size="sm" onClick={() => void s.call('loadApps')}>
                                        {t('Retry')}
                                    </Button>
                                    <Button variant="ghost" size="sm" asChild>
                                        <Link href={d.urls.servers}>{t('Check connections')}</Link>
                                    </Button>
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

                    <div className="mb-4 flex flex-wrap items-center gap-2">
                        {d.multiServer && <FilterMenu name="Server" options={d.serverOptions} value={d.scopeId} onChange={(value) => void s.call('setScope', String(value))} />}
                        <FilterMenu name="Type" options={d.typeOptions} value={d.typeFilter} onChange={(value) => void s.call('setKindFilter', String(value))} />
                        <div className="relative ml-auto w-full sm:w-72">
                            <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                className="pl-8"
                                value={st.search}
                                onChange={(e) => s.set('search', e.target.value, true)}
                                placeholder={everyServer ? t('Search name, domain, alias, server…') : t('Search name, domain, alias…')}
                                aria-label={t('Search apps')}
                            />
                        </div>
                    </div>

                    {st.loading ? (
                        <div className="grid gap-2">
                            {[1, 2, 3, 4].map((i) => (
                                <Skeleton key={i} className="h-14 w-full" />
                            ))}
                        </div>
                    ) : d.scopedCount === 0 && d.scopeFailed ? (
                        <Empty
                            icon="warning"
                            title={d.scopeServer ? t('Apps on :server could not be loaded', { server: d.scopeServer.name }) : t('Apps could not be loaded')}
                            actions={
                                <Button variant="outline" onClick={() => void s.call('loadApps')}>
                                    {t('Try again')}
                                </Button>
                            }
                        >
                            {t('The server did not answer — the reason is above.')}
                        </Empty>
                    ) : d.scopedCount === 0 ? (
                        <Empty
                            icon="apps"
                            title={d.scopeServer ? t('No apps on :server yet', { server: d.scopeServer.name }) : t('No apps yet')}
                            actions={
                                d.canCreate && (
                                    <Button onClick={() => void s.call('openCreate')}>
                                        <Plus /> {t('Create the first app')}
                                    </Button>
                                )
                            }
                        >
                            {d.canCreate
                                ? t('Create a Laravel app (FPM or Octane), a Node app (SPA, static or SSR) or a custom PHP site. Cipi provisions the user, vhost, database, workers and deploy key.')
                                : t('Nothing to show for your access on :server.', { server: d.scopeServer?.name ?? t('these servers') })}
                        </Empty>
                    ) : d.rows.length === 0 ? (
                        <Empty
                            icon="search"
                            title={t('No apps match')}
                            actions={
                                <Button variant="outline" onClick={() => void s.call('clearFilters')}>
                                    {t('Clear filters')}
                                </Button>
                            }
                        >
                            {t('Nothing matches')}
                            {st.search !== '' ? ` “${st.search}”` : ''}
                            {d.typeFilter !== 'all' ? ` ${t('in :type apps', { type: d.typeLabel })}` : ''}
                            {d.scopeServer ? ` ${t('on :server', { server: d.scopeServer.name })}` : ''}.
                        </Empty>
                    ) : (
                        <>
                            {/* Phones: compact cards. The preview of a branch is a card under its app's, called by its branch. */}
                            <div className="grid gap-2 md:hidden">
                                {d.rows.map((row) => (
                                    <Link key={`${row.server_id}-${row.app}`} href={row.url} className={cn('block border border-border bg-card p-4 hover:bg-muted/50', row.nested && 'ml-5 border-l-2 border-l-signal/50')}>
                                        <div className="flex items-start gap-3">
                                            <SiteIcon row={row} />
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate font-medium">{row.nested ? row.branch || row.app : row.app}</p>
                                                <p className="truncate text-sm text-muted-foreground">{row.domain}</p>
                                                {!row.nested && everyServer && (
                                                    <p className="mt-0.5 flex items-center gap-1 text-xs text-muted-foreground">
                                                        <ServerIcon className="size-3" /> {row.server_name}
                                                    </p>
                                                )}
                                            </div>
                                            <Badge variant={row.suspended ? 'medium' : 'success'}>{row.suspended ? t('Suspended') : t('Live')}</Badge>
                                        </div>
                                        <div className="mt-3 flex flex-wrap items-center gap-1.5 text-xs">
                                            <EnvBadge env={row.env} />
                                            {!row.nested && <Badge variant="muted">{row.kind_label}</Badge>}
                                            {row.preview_of && (
                                                <Badge variant="muted">
                                                    <GitBranch className="size-3" /> {t('Preview')}
                                                </Badge>
                                            )}
                                            <Badge variant="muted">{row.runtime_label}</Badge>
                                            {row.engine_label && <Badge variant="muted">{row.engine_label}</Badge>}
                                        </div>
                                    </Link>
                                ))}
                            </div>

                            {/* The columns leave as the table loses room, least needed first. */}
                            <div className="@container hidden border border-border bg-card md:block">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('App')}</TableHead>
                                            {everyServer && <TableHead className="hidden @3xl:table-cell">{t('Server')}</TableHead>}
                                            <TableHead className="hidden @[54rem]:table-cell">{t('Type')}</TableHead>
                                            <TableHead className="hidden @3xl:table-cell">{t('Runtime')}</TableHead>
                                            <TableHead className="hidden @[72rem]:table-cell">{t('Database')}</TableHead>
                                            <TableHead className="hidden @[72rem]:table-cell">{t('Branch')}</TableHead>
                                            {showDeploys && (
                                                <TableHead className="hidden @[54rem]:table-cell" title={t('The last finished deploy or rollback, whoever started it')}>
                                                    {t('Last deploy')}
                                                </TableHead>
                                            )}
                                            <TableHead>{t('Status')}</TableHead>
                                            <TableHead className="text-right">{t('Actions')}</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {d.rows.map((row) => (
                                            <TableRow key={`${row.server_id}-${row.app}`} className={cn(row.nested && 'bg-muted/30')}>
                                                <TableCell>
                                                    <div className={cn('flex items-center gap-3', row.nested && 'pl-6')}>
                                                        <SiteIcon row={row} />
                                                        {/* A track that may be 0 wide: a long domain (a preview's) is cut, and does not push the last columns out. */}
                                                        <div className="grid min-w-0 grid-cols-[minmax(0,1fr)]">
                                                            <div className="flex items-center gap-2">
                                                                <Link
                                                                    href={row.url}
                                                                    className="truncate font-medium hover:underline"
                                                                    title={row.nested ? t(':app: the preview of this branch of :of', { app: row.app, of: row.preview_of ?? '' }) : undefined}
                                                                >
                                                                    {row.nested ? row.branch || row.app : row.app}
                                                                </Link>
                                                                <EnvBadge env={row.env} />
                                                            </div>
                                                            <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                                                <span className="max-w-72 truncate">{row.domain}</span>
                                                                {row.aliases > 0 && <span>+{row.aliases}</span>}
                                                            </div>
                                                            <div className="mt-0.5 flex items-center gap-2 text-xs text-muted-foreground @[54rem]:hidden">
                                                                {row.nested ? (
                                                                    <span className="flex items-center gap-1">
                                                                        <GitBranch className="size-3" /> {t('Preview')}
                                                                    </span>
                                                                ) : (
                                                                    <>
                                                                        <span>{row.kind_label}</span>
                                                                        {everyServer && (
                                                                            <span className="flex items-center gap-1 @3xl:hidden">
                                                                                <ServerIcon className="size-3" /> {row.server_name}
                                                                            </span>
                                                                        )}
                                                                    </>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </div>
                                                </TableCell>
                                                {everyServer && (
                                                    <TableCell className="hidden @3xl:table-cell">
                                                        {!row.nested && (
                                                            <button
                                                                type="button"
                                                                className="flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                                                                title={t('Only the apps on :server', { server: row.server_name })}
                                                                onClick={() => void s.call('setScope', row.server_id)}
                                                            >
                                                                <ServerIcon className="size-3.5" /> {row.server_name}
                                                            </button>
                                                        )}
                                                    </TableCell>
                                                )}
                                                <TableCell className="hidden @[54rem]:table-cell">
                                                    {!row.nested && <span>{row.kind_label}</span>}
                                                    {row.preview_of && (
                                                        <span className="flex items-center gap-1 text-xs text-muted-foreground" title={t(':app: the preview of a branch of :of, removed when the branch is deleted', { app: row.app, of: row.preview_of })}>
                                                            <GitBranch className="size-3" /> {t('Preview')}
                                                        </span>
                                                    )}
                                                </TableCell>
                                                <TableCell className="hidden whitespace-nowrap @3xl:table-cell">
                                                    {row.runtime}
                                                    {row.octane && (
                                                        <Badge variant="brand" className="ml-1.5" title={row.octane}>
                                                            Octane
                                                        </Badge>
                                                    )}
                                                </TableCell>
                                                <TableCell className="hidden @[72rem]:table-cell">
                                                    <DatabaseCell row={row} />
                                                </TableCell>
                                                <TableCell className="hidden font-mono text-xs @[72rem]:table-cell">{row.branch || '—'}</TableCell>
                                                {showDeploys && (
                                                    <TableCell className="hidden text-sm @[54rem]:table-cell">
                                                        <LastDeploy cell={row.last_deploy} loaded={st.deploysLoaded} />
                                                    </TableCell>
                                                )}
                                                <TableCell>
                                                    <StatusBadges row={row} />
                                                </TableCell>
                                                <TableCell>
                                                    <RowActions s={s} row={row} multi={d.multiServer} ask={ask} />
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>

                            {/* Apps are what is counted: the previews of a branch are under theirs. */}
                            <p className="mt-3 text-xs text-muted-foreground">
                                {t(':visible of :total apps', { visible: d.visibleCount, total: d.scopedCount })}
                                {d.scopeServer ? ` ${t('on :server', { server: d.scopeServer.name })}` : d.multiServer ? ` ${t('on :count servers', { count: d.servers.length })}` : ''}
                                {d.visiblePreviews > 0 && <> · {tn(d.visiblePreviews, ':count preview of a branch', ':count previews of a branch')}</>}
                            </p>
                        </>
                    )}
                </>
            )}

            {st.showCreateModal && <CreateDialog s={s} />}

            {st.deleteAppName !== '' && (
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
                                {st.deleteServerName !== '' && d.multiServer
                                    ? t('Deleting :app on :server removes its Linux user and home, vhost, PHP pool or Node process, workers, and its database.', { app: st.deleteAppName, server: st.deleteServerName })
                                    : t('Deleting :app removes its Linux user and home, vhost, PHP pool or Node process, workers, and its database.', { app: st.deleteAppName })}
                            </Notice>
                            <Field
                                label={tx('Type :name to confirm', { name: <code>{st.deleteAppName}</code> })}
                                htmlFor="delete-confirm"
                                error={s.error('deleteConfirmation')}
                            >
                                <Input id="delete-confirm" autoComplete="off" autoFocus value={st.deleteConfirmation} onChange={(e) => s.set('deleteConfirmation', e.target.value)} />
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
