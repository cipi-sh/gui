import { Link } from '@inertiajs/react';
import { MoreHorizontal, Pencil, Plus, Power, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { Field } from '@/components/field';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Copyable, Empty, PageHeader, Section, Spinner } from '@/components/page';
import { SectionLayout, type SectionNavData } from '@/components/section-nav';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useScreen } from '@/hooks/use-screen';
import AppLayout from '@/layouts/app-layout';
import { ago } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { ScreenPayload } from '@/types';

type ServerRow = {
    id: number;
    name: string;
    url: string;
    ip: string | null;
    hostname: string | null;
    machine_name: string | null;
    is_active: boolean;
    error: string | null;
    last_connected_at: string | null;
    token_hint: string | null;
    manage: string;
};

type State = {
    editingId: number | null;
    name: string;
    url: string;
    ip: string;
    token: string;
    accessClientId: string;
    accessClientSecret: string;
    accessClear: boolean;
    showFormModal: boolean;
    confirmDeleteId: number | null;
    testResults: Record<string, { ok: boolean; message: string; cipi?: string | null }>;
};

type Data = { servers: ServerRow[]; tokenCommand: string; abilityCount: number; panelIp: string | null; deleting: string | null; sectionNav: SectionNavData };

export default function Servers({ screen }: { screen: ScreenPayload<State, Data> }) {
    const s = useScreen<State, Data>(screen);
    const { servers, tokenCommand, panelIp, deleting, sectionNav } = s.data;
    const st = s.state;
    const [testing, setTesting] = useState<number | null>(null);
    const withHostname = servers.find((server) => server.machine_name !== null);

    const test = async (id: number) => {
        setTesting(id);
        await s.call('testConnection', id);
        setTesting(null);
    };

    return (
        <AppLayout title={t('Connections')}>
            <SectionLayout nav={sectionNav}>
                <PageHeader
                    title={t('Connections')}
                    subtitle={t('Cipi servers this panel manages through the REST API. Tokens are encrypted at rest.')}
                    actions={
                        <Button onClick={() => s.call('openAdd')}>
                            <Plus /> {t('Add server')}
                        </Button>
                    }
                />

                {servers.length === 0 ? (
                    <div className="border bg-card">
                        <Empty
                            icon="servers"
                            title={t('Connect your first server')}
                            actions={
                                <Button onClick={() => s.call('openAdd')}>
                                    <Plus /> {t('Add server')}
                                </Button>
                            }
                        >
                            {t('Every Cipi server you manage needs the REST API (cipi api) and a token. The panel never stores root credentials — only that token, encrypted.')}
                        </Empty>
                    </div>
                ) : (
                    <div className="border bg-card">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Server')}</TableHead>
                                    <TableHead className="hidden md:table-cell" title={t("The machine's own name (hostname): what a notification calls the server")}>
                                        {t('Hostname')}
                                    </TableHead>
                                    <TableHead className="hidden lg:table-cell">{t('IP')}</TableHead>
                                    <TableHead>{t('Status')}</TableHead>
                                    <TableHead className="hidden lg:table-cell">{t('Last contact')}</TableHead>
                                    <TableHead className="hidden xl:table-cell">{t('Token')}</TableHead>
                                    <TableHead className="text-right">{t('Actions')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {servers.map((server) => {
                                    const result = st.testResults?.[String(server.id)] ?? null;
                                    const failed = result ? !result.ok : false;
                                    const problem = failed ? result!.message : !result && server.error && server.is_active ? server.error : null;

                                    return (
                                        <TableRow key={server.id} className={cn(!server.is_active && 'opacity-60')}>
                                            <TableCell>
                                                <p className="font-semibold">{server.name}</p>
                                                <p className="text-xs break-words text-muted-foreground">{server.url}</p>
                                                {(server.hostname || server.ip) && (
                                                    <p className="mt-0.5 font-mono text-xs text-muted-foreground md:hidden">{[server.hostname, server.ip].filter(Boolean).join(' · ')}</p>
                                                )}
                                            </TableCell>
                                            <TableCell className="hidden md:table-cell">
                                                {server.hostname ? (
                                                    <Badge variant="brand" className="font-mono" title={t("The machine's own name: what a notification calls this server")}>
                                                        {server.hostname}
                                                    </Badge>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground" title={t('Read at the next connection test')}>
                                                        —
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="hidden font-mono text-xs text-muted-foreground lg:table-cell">
                                                {server.ip ? <Copyable value={server.ip} label={t('Copy IP')} /> : '—'}
                                            </TableCell>
                                            <TableCell>
                                                {!server.is_active ? (
                                                    <Badge variant="muted">{t('Disabled')}</Badge>
                                                ) : failed ? (
                                                    <Badge variant="high" title={result!.message}>
                                                        {t('Failed')}
                                                    </Badge>
                                                ) : result ? (
                                                    <Badge variant="success">
                                                        {t('Connected')}
                                                        {result.cipi ? ` · Cipi ${result.cipi}` : ''}
                                                    </Badge>
                                                ) : server.error ? (
                                                    <Badge variant="high" title={server.error}>
                                                        {t('Error')}
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="success">{t('Active')}</Badge>
                                                )}
                                                {problem && (
                                                    <p className="mt-1 max-w-xs truncate text-xs text-danger" title={problem}>
                                                        {problem}
                                                    </p>
                                                )}
                                            </TableCell>
                                            <TableCell className="hidden text-xs whitespace-nowrap text-muted-foreground lg:table-cell">
                                                {server.last_connected_at ? ago(server.last_connected_at) : t('Never')}
                                            </TableCell>
                                            <TableCell className="hidden font-mono text-xs text-muted-foreground xl:table-cell">{server.token_hint ?? t('unreadable')}</TableCell>
                                            <TableCell>
                                                <div className="flex items-center justify-end gap-1">
                                                    <Button variant="ghost" size="sm" onClick={() => test(server.id)} disabled={testing === server.id}>
                                                        {testing === server.id ? <Spinner className="size-3" /> : t('Test')}
                                                    </Button>
                                                    {server.is_active && (
                                                        <Button asChild variant="ghost" size="sm">
                                                            <Link href={server.manage}>{t('Manage')}</Link>
                                                        </Button>
                                                    )}
                                                    <DropdownMenu>
                                                        <DropdownMenuTrigger asChild>
                                                            <Button variant="ghost" size="icon-sm" aria-label={t('More actions')}>
                                                                <MoreHorizontal />
                                                            </Button>
                                                        </DropdownMenuTrigger>
                                                        <DropdownMenuContent align="end">
                                                            <DropdownMenuItem onSelect={() => s.call('openEdit', server.id)}>
                                                                <Pencil /> {t('Edit or rotate token')}
                                                            </DropdownMenuItem>
                                                            <DropdownMenuItem onSelect={() => s.call('toggleActive', server.id)}>
                                                                <Power /> {server.is_active ? t('Disable') : t('Enable')}
                                                            </DropdownMenuItem>
                                                            <DropdownMenuSeparator />
                                                            <DropdownMenuItem variant="destructive" onSelect={() => s.call('confirmDelete', server.id)}>
                                                                <Trash2 /> {t('Remove connection')}
                                                            </DropdownMenuItem>
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </div>
                )}

                {withHostname && (
                    <p className="mt-3 text-xs text-muted-foreground">
                        {t(
                            "Hostname is the machine's own name — what a notification says (Server: :hostname) unless the server is told the name it has here: its page, Notifications.",
                            { hostname: withHostname.hostname ?? '' },
                        )}
                    </p>
                )}

                <Section
                    className="mt-6"
                    title={t('Create a token on the server')}
                    description={t('Run this on each Cipi server, logged in as cipi. It grants every ability the panel uses. With --full-access it grants them all, and the ones the API adds later.')}
                >
                    <Terminal lines={['$ ' + tokenCommand]} title="cipi@your-server" stripPrompt />
                    <p className="mt-3 text-xs text-muted-foreground">
                        {t('Needs the API on that server (sudo cipi api <domain>). Restrict who can call the API with sudo cipi api ip-whitelist and keep this panel on it.')}{' '}
                        {panelIp && (
                            <>
                                {t('It calls from')} <Copyable value={panelIp} label={t('Copy IP')} className="font-mono text-foreground" />.
                            </>
                        )}
                    </p>
                </Section>
            </SectionLayout>

            {st.showFormModal && (
                <Modal
                    title={st.editingId ? t('Edit connection') : t('Add server')}
                    subtitle={st.editingId ? t('Leave the token empty to keep the current one.') : t('The token is tested right after saving.')}
                    persistent
                    onClose={() => s.call('closeForm')}
                >
                    <form
                        className="flex min-h-0 flex-1 flex-col"
                        noValidate
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('save');
                        }}
                    >
                        <ModalBody className="grid gap-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field label={t('Name')} htmlFor="server-name" error={s.error('name')}>
                                    <Input id="server-name" placeholder="production" autoComplete="off" autoFocus value={st.name} onChange={(e) => s.set('name', e.target.value)} />
                                </Field>
                                <Field
                                    label={
                                        <>
                                            {t('Server IP')} <span className="font-normal text-muted-foreground">({t('optional')})</span>
                                        </>
                                    }
                                    htmlFor="server-ip"
                                    error={s.error('ip')}
                                    hint={t('Shown in the list and on the dashboard; read from the server when empty. Not an access rule.')}
                                >
                                    <Input id="server-ip" placeholder={t('Detected automatically')} autoComplete="off" inputMode="decimal" value={st.ip} onChange={(e) => s.set('ip', e.target.value)} />
                                </Field>
                            </div>
                            <Field label={t('API URL')} htmlFor="server-url" error={s.error('url')} hint={t('The host that serves sudo cipi api — the panel calls {url}/api/…')}>
                                <Input id="server-url" type="url" placeholder="https://vps.example.com" autoComplete="off" value={st.url} onChange={(e) => s.set('url', e.target.value)} />
                            </Field>
                            <Field label={t('API token')} htmlFor="server-token" error={s.error('token')}>
                                <Input
                                    id="server-token"
                                    type="password"
                                    placeholder={st.editingId ? t('Unchanged') : t('Paste the token from cipi api token create')}
                                    autoComplete="new-password"
                                    value={st.token}
                                    onChange={(e) => s.set('token', e.target.value)}
                                />
                            </Field>
                            <details open={st.accessClientId !== '' || !!s.error('accessClientId') || !!s.error('accessClientSecret') || undefined}>
                                <summary className="cursor-pointer text-sm text-muted-foreground">
                                    {t('Behind Cloudflare Access')} <span>({t('optional')})</span>
                                </summary>
                                <div className="mt-3 grid gap-4 sm:grid-cols-2">
                                    <Field label="CF-Access-Client-Id" htmlFor="server-cf-id" error={s.error('accessClientId')}>
                                        <Input
                                            id="server-cf-id"
                                            placeholder="1a2b3c….access"
                                            autoComplete="off"
                                            className="font-mono text-xs"
                                            value={st.accessClientId}
                                            onChange={(e) => s.set('accessClientId', e.target.value)}
                                        />
                                    </Field>
                                    <Field label="CF-Access-Client-Secret" htmlFor="server-cf-secret" error={s.error('accessClientSecret')}>
                                        <Input
                                            id="server-cf-secret"
                                            type="password"
                                            placeholder={st.editingId && st.accessClientId !== '' ? t('Unchanged') : t('Shown once by the CLI')}
                                            autoComplete="new-password"
                                            value={st.accessClientSecret}
                                            onChange={(e) => s.set('accessClientSecret', e.target.value)}
                                        />
                                    </Field>
                                </div>
                                <p className="mt-2 text-xs text-muted-foreground">
                                    {t("When the server's API sits behind Cloudflare Access, the panel sends a service token with every call. On the server: sudo cipi zt service-token create panel --for=api")}
                                </p>
                                {st.editingId && st.accessClientId !== '' && (
                                    <div className="mt-2 flex items-center gap-2">
                                        <Checkbox id="server-cf-clear" checked={st.accessClear} onCheckedChange={(v) => s.set('accessClear', v === true)} />
                                        <Label htmlFor="server-cf-clear" className="font-normal">
                                            {t('Remove the service token from this connection')}
                                        </Label>
                                    </div>
                                )}
                            </details>
                        </ModalBody>
                        <ModalFooter>
                            <Button type="button" variant="outline" onClick={() => s.call('closeForm')}>
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" disabled={s.isBusy('save')}>
                                {s.isBusy('save') ? (
                                    <>
                                        <Spinner /> {t('Testing…')}
                                    </>
                                ) : st.editingId ? (
                                    t('Save changes')
                                ) : (
                                    t('Add & test')
                                )}
                            </Button>
                        </ModalFooter>
                    </form>
                </Modal>
            )}

            {deleting && (
                <Modal title={t('Remove connection')} onClose={() => s.call('cancelDelete')}>
                    <ModalBody>
                        <p className="text-sm text-muted-foreground">
                            {t('Remove :name from this panel? The server, its apps and the API token on it are not touched — revoke the token there with sudo cipi api token revoke if you no longer need it.', {
                                name: deleting,
                            })}
                        </p>
                    </ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => s.call('cancelDelete')}>
                            {t('Cancel')}
                        </Button>
                        <Button variant="destructive" onClick={() => s.call('deleteServer')}>
                            {t('Remove')}
                        </Button>
                    </ModalFooter>
                </Modal>
            )}
        </AppLayout>
    );
}
