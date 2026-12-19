import { Link } from '@inertiajs/react';
import { Link2, MoreHorizontal, Plus, ShieldCheck, X } from 'lucide-react';
import type { CSSProperties } from 'react';

import { useConfirm } from '@/components/confirm';
import { NativeSelect } from '@/components/details';
import { Field } from '@/components/field';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { PageHeader, Section, TableActions } from '@/components/page';
import { Secret, SecretList } from '@/components/secret';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useScreen, type Screen } from '@/hooks/use-screen';
import AppLayout from '@/layouts/app-layout';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';
import type { ScreenPayload } from '@/types';

type User = { id: number; name: string; email: string; role: string; two_factor: boolean; sso: boolean; access: string; self: boolean };
type Invite = { id: number; label: string; created: string; role: string; access: string; expires: string };
type Labelled = { key: string; label: string; hint: string };
type AppRow = { app: string; domain: string };
type State = {
    editorRole: string;
    serverLevels: Record<string, string>;
    appGrants: Record<string, Record<string, string[]>>;
    serverApps: Record<string, AppRow[]>;
    serverAppErrors: Record<string, string>;
    appsLoaded: boolean;
    showInvite: boolean;
    inviteLabel: string;
    inviteLink: string | null;
    shownInvite: string | null;
    editingUserId: number | null;
    editingName: string;
};
type Data = {
    users: User[];
    invites: Invite[];
    servers: { id: number; name: string; host: string }[];
    abilities: Labelled[];
    levels: Labelled[];
    inviteDays: number;
    deleting: { name: string } | null;
    resetting: { name: string } | null;
    twoFactorRequired: boolean;
    withoutTwoFactor: string[];
    me: number;
    urls: { settings: string };
};
type S = Screen<State, Data>;

/** "2 servers · 5 apps", as the server counted them: each part in the page's language. */
function access(text: string): string {
    return text
        .split(' · ')
        .map((part) => {
            const m = part.match(/^(\d+) (server|servers|app|apps)$/);

            return m ? tn(Number(m[1]), `:count ${m[2].replace(/s$/, '')}`, `:count ${m[2].replace(/s$/, '')}s`) : t(part);
        })
        .join(' · ');
}

/** Role and grants of one account: shared by the invite and the edit dialogs. */
function AccessEditor({ s, lockRole = false }: { s: S; lockRole?: boolean }) {
    const st = s.state;
    const d = s.data;
    const roles = [
        { key: 'user', label: t('User'), hint: t('Only the servers and apps picked below') },
        { key: 'admin', label: t('Admin'), hint: t('Every server and app, connections, API tokens, the team and the panel settings') },
    ];
    const toggle = (server: number, app: string, ability: string, on: boolean) => {
        const now = st.appGrants?.[server]?.[app] ?? [];
        s.set(`appGrants.${server}.${app}`, on ? [...new Set([...now, ability])] : now.filter((a) => a !== ability));
    };
    // One column an ability, down every app of every server: the boxes line up under their heading.
    const columns = { '--abilities': d.abilities.length } as CSSProperties;
    const grid = 'sm:grid sm:grid-cols-[minmax(0,1fr)_repeat(var(--abilities),5.25rem)] sm:items-center';

    return (
        <div className="grid gap-4">
            <Field label={t('Role')} error={s.error('editorRole')}>
                <div role="radiogroup" className="grid gap-2 sm:grid-cols-2">
                    {roles.map((role) => (
                        <button
                            key={role.key}
                            type="button"
                            role="radio"
                            aria-checked={st.editorRole === role.key}
                            disabled={lockRole}
                            onClick={() => s.set('editorRole', role.key)}
                            className={cn(
                                // A button centres what it holds: here each tile's text starts at its top, so two tiles of a row read on one line.
                                'flex flex-col justify-start border p-3 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-60',
                                st.editorRole === role.key ? 'border-signal bg-signal-soft' : 'border-border enabled:hover:bg-muted/60',
                            )}
                        >
                            <strong className="block text-sm">{role.label}</strong>
                            <span className="mt-0.5 block text-xs leading-relaxed text-muted-foreground">{role.hint}</span>
                        </button>
                    ))}
                </div>
            </Field>

            {st.editorRole === 'user' &&
                (d.servers.length === 0 ? (
                    <Notice type="info">{t('No server is connected yet — a user gets access once servers exist. Admins can connect them under Connections.')}</Notice>
                ) : (
                    <>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            {tx('On a server, **View** opens its page read-only and lists its apps and databases; **Manage** is everything, apps included. Without a level, tick abilities on single apps.')}
                        </p>
                        {d.servers.map((server) => {
                            const level = st.serverLevels?.[server.id] ?? '';
                            const apps = st.serverApps?.[server.id] ?? [];
                            const failed = st.serverAppErrors?.[server.id];

                            return (
                                <div key={server.id} className="border" style={columns}>
                                    <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b bg-muted/40 px-3 py-2">
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium">{server.name}</p>
                                            <p className="truncate font-mono text-xs text-muted-foreground">{server.host}</p>
                                        </div>
                                        <NativeSelect className="w-full shrink-0 bg-card sm:w-40" aria-label={t('Access to :server', { server: server.name })} value={level} onChange={(e) => s.set(`serverLevels.${server.id}`, e.target.value)}>
                                            <option value="">{t('No access')}</option>
                                            {d.levels.map((item) => (
                                                <option key={item.key} value={item.key}>
                                                    {t(item.label)}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </div>
                                    <div className="px-3 py-2.5">
                                        {level === 'manage' ? (
                                            <p className="text-sm text-muted-foreground">{t('Everything on this server, every app included.')}</p>
                                        ) : !st.appsLoaded ? (
                                            <Skeleton className="h-8 w-full" />
                                        ) : failed ? (
                                            <p className="text-sm text-destructive">{t('Apps could not be listed: :error', { error: tServer(failed) })}</p>
                                        ) : apps.length === 0 ? (
                                            <p className="text-sm text-muted-foreground">{t('No apps on this server yet.')}</p>
                                        ) : (
                                            <div>
                                                <div className={cn('hidden pb-1.5 text-xs text-muted-foreground', grid)}>
                                                    <span>{level === 'view' ? t('Per app — on top of viewing every app') : t('Per app')}</span>
                                                    {d.abilities.map((ability) => (
                                                        <span key={ability.key} className="text-center" title={t(ability.hint)}>
                                                            {t(ability.label)}
                                                        </span>
                                                    ))}
                                                </div>
                                                <p className="pb-1.5 text-xs text-muted-foreground sm:hidden">{level === 'view' ? t('Per app — on top of viewing every app') : t('Per app')}</p>
                                                <ul className="divide-y border-t">
                                                    {apps.map((app) => {
                                                        const granted = st.appGrants?.[server.id]?.[app.app] ?? [];

                                                        return (
                                                            <li key={app.app} className={cn('py-2', grid)}>
                                                                <div className="min-w-0 pr-3">
                                                                    <span className="block truncate font-mono text-[0.8125rem] font-medium">{app.app}</span>
                                                                    {app.domain !== '' && (
                                                                        <span className="block truncate text-xs text-muted-foreground" title={app.domain}>
                                                                            {t(app.domain)}
                                                                        </span>
                                                                    )}
                                                                </div>
                                                                <div role="group" aria-label={t('Abilities on :app', { app: app.app })} className="mt-2 flex flex-wrap gap-x-4 gap-y-2 sm:mt-0 sm:contents">
                                                                    {d.abilities.map((ability) => {
                                                                        // Viewing every app comes with the server's level: shown, not unticked here.
                                                                        const given = level === 'view' && ability.key === 'view';

                                                                        return (
                                                                            <label key={ability.key} className="flex cursor-pointer items-center gap-1.5 sm:justify-center" title={t(ability.hint)}>
                                                                                <Checkbox
                                                                                    checked={given || granted.includes(ability.key)}
                                                                                    disabled={given}
                                                                                    onCheckedChange={(value) => toggle(server.id, app.app, ability.key, value === true)}
                                                                                    aria-label={t(':ability on :app', { ability: t(ability.label), app: app.app })}
                                                                                />
                                                                                <span className="text-xs sm:sr-only">{t(ability.label)}</span>
                                                                            </label>
                                                                        );
                                                                    })}
                                                                </div>
                                                            </li>
                                                        );
                                                    })}
                                                </ul>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            );
                        })}
                        <details className="group text-sm">
                            <summary className="cursor-pointer text-signal underline-offset-2 hover:underline">{t('What each ability allows')}</summary>
                            <dl className="mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-sm leading-relaxed">
                                {d.abilities.map((ability) => (
                                    <div key={ability.key} className="contents">
                                        <dt className="font-medium">{t(ability.label)}</dt>
                                        <dd className="text-muted-foreground">{t(ability.hint)}</dd>
                                    </div>
                                ))}
                            </dl>
                        </details>
                    </>
                ))}
        </div>
    );
}

function TwoFactorCell({ user, required }: { user: User; required: boolean }) {
    if (user.two_factor) {
        return <Badge variant="success">{t('On')}</Badge>;
    }
    if (required && user.sso) {
        return (
            <Badge variant="muted" title={t('Signs in through the identity provider, whose MFA counts; with a password it would be asked to set up 2FA')}>
                {t('Via SSO')}
            </Badge>
        );
    }
    if (required) {
        return (
            <Badge variant="medium" title={t('Asked to set it up before anything else, at the next page')}>
                {t('Setup pending')}
            </Badge>
        );
    }

    return <Badge variant="muted">{t('Off')}</Badge>;
}

export default function Team({ screen }: { screen: ScreenPayload<State, Data> }) {
    const s = useScreen<State, Data>(screen);
    const st = s.state;
    const d = s.data;
    const { dialog, ask } = useConfirm();
    const without = d.withoutTwoFactor;

    return (
        <AppLayout title={s.title ?? t('Team')}>
            <PageHeader
                title={t('Team')}
                subtitle={t('Who signs in to this panel and what each account may do. Admins see and do everything; users only what they are given.')}
                actions={
                    <Button onClick={() => void s.call('openInvite')} disabled={s.isBusy('openInvite')}>
                        <Plus /> {t('Invite')}
                    </Button>
                }
            />

            <div className="grid gap-4">
                <Section
                    title={
                        <span className="flex items-center gap-2">
                            <ShieldCheck className="size-4 shrink-0 text-muted-foreground" />
                            {t('Two-factor authentication')}
                        </span>
                    }
                    description={t("Required: every account that signs in with a password sets up 2FA before anything else — at its next sign-in, or at the next page of a session already open — and cannot turn it off. Sign-ins through single sign-on rely on the identity provider's MFA.")}
                    actions={<Badge variant={d.twoFactorRequired ? 'success' : 'muted'}>{d.twoFactorRequired ? t('Required for everyone') : t('Optional')}</Badge>}
                >
                    <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                        <p className="min-w-0 text-sm">
                            {without.length === 0 ? (
                                t('Every account has 2FA.')
                            ) : (
                                <>
                                    {tn(without.length, ':count account without 2FA', ':count accounts without 2FA')}
                                    {d.twoFactorRequired ? ` — ${t('asked to set it up at the next page')}` : ''}: <span className="text-muted-foreground">{without.join(', ')}</span>
                                </>
                            )}
                        </p>
                        {d.twoFactorRequired ? (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    ask({
                                        title: t('Stop requiring two-factor authentication?'),
                                        body: t('Accounts that have it keep it; new ones may skip it.'),
                                        confirm: t('Make it optional'),
                                        run: () => void s.call('setTwoFactorRequired', false),
                                    })
                                }
                            >
                                {t('Make it optional')}
                            </Button>
                        ) : (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    ask({
                                        title: t('Require two-factor authentication for every account?'),
                                        body: t('Whoever has none sets it up before anything else, starting from their next page.'),
                                        confirm: t('Require for everyone'),
                                        run: () => void s.call('setTwoFactorRequired', true),
                                    })
                                }
                            >
                                <ShieldCheck /> {t('Require for everyone')}
                            </Button>
                        )}
                    </div>
                    {s.error('twoFactor') && (
                        <p className="mt-3 text-sm text-destructive" role="alert">
                            {tServer(s.error('twoFactor'))}
                        </p>
                    )}
                </Section>

                <Section title={t('Accounts')} description={tn(d.users.length, ':count account signs in to this panel.', ':count accounts sign in to this panel.')} flush>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Account')}</TableHead>
                                <TableHead className="hidden @xl:table-cell">{t('Role')}</TableHead>
                                <TableHead className="hidden @2xl:table-cell">{t('2FA')}</TableHead>
                                <TableHead className="hidden @3xl:table-cell">{t('Access')}</TableHead>
                                <TableHead className="text-right">{t('Actions')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {d.users.map((user) => (
                                <TableRow key={user.id}>
                                    <TableCell>
                                        <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-medium">
                                            <span className="truncate">{user.name || user.email}</span>
                                            {user.self && <Badge variant="outline">{t('you')}</Badge>}
                                            {user.sso && (
                                                <Badge variant="muted" title={t('Signs in through the identity provider')}>
                                                    SSO
                                                </Badge>
                                            )}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">{user.email}</p>
                                        {/* What the columns that left this width said, on one line under the name. */}
                                        <p className="mt-1 text-xs text-muted-foreground @3xl:hidden">
                                            <span className="@xl:hidden">{user.role === 'admin' ? t('Admin') : t('User')} · </span>
                                            <span className="@2xl:hidden">{user.two_factor ? t('2FA on') : t('2FA off')} · </span>
                                            {access(user.access)}
                                        </p>
                                    </TableCell>
                                    <TableCell className="hidden @xl:table-cell">
                                        <Badge variant={user.role === 'admin' ? 'brand' : 'muted'}>{user.role === 'admin' ? t('Admin') : t('User')}</Badge>
                                    </TableCell>
                                    <TableCell className="hidden @2xl:table-cell">
                                        <TwoFactorCell user={user} required={d.twoFactorRequired} />
                                    </TableCell>
                                    <TableCell className="hidden text-sm text-muted-foreground @3xl:table-cell">{access(user.access)}</TableCell>
                                    <TableCell>
                                        <TableActions>
                                            <Button variant="ghost" size="sm" className="hidden @xl:inline-flex" onClick={() => void s.call('openEdit', user.id)}>
                                                {user.self ? t('Your access') : t('Edit access')}
                                            </Button>
                                            <DropdownMenu>
                                                <DropdownMenuTrigger asChild>
                                                    <Button variant="ghost" size="icon-sm" aria-label={t('More actions for :name', { name: user.name || user.email })}>
                                                        <MoreHorizontal />
                                                    </Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end">
                                                    <DropdownMenuItem className="@xl:hidden" onSelect={() => void s.call('openEdit', user.id)}>
                                                        {user.self ? t('Your access') : t('Edit access')}
                                                    </DropdownMenuItem>
                                                    {user.self ? (
                                                        // One's own second factor and account are not handled from this list.
                                                        <DropdownMenuItem asChild>
                                                            <Link href={d.urls.settings}>{t('Your 2FA and passkeys are in Settings')}</Link>
                                                        </DropdownMenuItem>
                                                    ) : (
                                                        <>
                                                            {user.two_factor && (
                                                                <DropdownMenuItem onSelect={() => void s.call('confirmResetTwoFactor', user.id)} title={t("A lost phone: remove this account's 2FA and its passkeys")}>
                                                                    {t('Reset 2FA')}
                                                                </DropdownMenuItem>
                                                            )}
                                                            <DropdownMenuItem variant="destructive" onSelect={() => void s.call('confirmDelete', user.id)}>
                                                                {t('Remove')}
                                                            </DropdownMenuItem>
                                                        </>
                                                    )}
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </TableActions>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </Section>

                <Section
                    title={t('Pending invites')}
                    description={t('A link creates one account with the role and access chosen when it was made. Links expire after :days days; nothing is emailed — copy and send them yourself.', { days: d.inviteDays })}
                    flush
                >
                    {d.invites.length === 0 ? (
                        <p className="p-5 text-sm text-muted-foreground">{t('No open invites.')}</p>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Invite')}</TableHead>
                                    <TableHead className="hidden @xl:table-cell">{t('Role')}</TableHead>
                                    <TableHead className="hidden @3xl:table-cell">{t('Access')}</TableHead>
                                    <TableHead className="hidden @2xl:table-cell">{t('Expires')}</TableHead>
                                    <TableHead className="text-right">{t('Actions')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {d.invites.map((invite) => (
                                    <TableRow key={invite.id}>
                                        <TableCell>
                                            {/* A track that may be 0 wide: a long label is cut and the dates wrap, so the actions stay in sight on a phone. */}
                                            <div className="grid min-w-0 grid-cols-[minmax(0,1fr)]">
                                                <p className="truncate text-sm font-medium">{invite.label}</p>
                                                <p className="text-xs whitespace-normal text-muted-foreground">
                                                    {t('created :when', { when: invite.created })}
                                                    <span className="@2xl:hidden"> · {t('expires :when', { when: invite.expires })}</span>
                                                </p>
                                            </div>
                                        </TableCell>
                                        <TableCell className="hidden @xl:table-cell">
                                            <Badge variant={invite.role === 'admin' ? 'brand' : 'muted'}>{invite.role === 'admin' ? t('Admin') : t('User')}</Badge>
                                        </TableCell>
                                        <TableCell className="hidden text-sm text-muted-foreground @3xl:table-cell">{access(invite.access)}</TableCell>
                                        <TableCell className="hidden text-sm text-muted-foreground @2xl:table-cell">{invite.expires}</TableCell>
                                        <TableCell>
                                            <TableActions>
                                                <Button variant="ghost" size="sm" onClick={() => void s.call('showInviteLink', invite.id)} aria-label={t('Show link')} title={t('Show link')}>
                                                    <Link2 /> <span className="hidden @lg:inline">{t('Show link')}</span>
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-danger"
                                                    aria-label={t('Revoke')}
                                                    title={t('Revoke')}
                                                    onClick={() =>
                                                        ask({
                                                            title: t('Revoke this invite?'),
                                                            body: t('The link stops working.'),
                                                            confirm: t('Revoke'),
                                                            danger: true,
                                                            run: () => void s.call('revokeInvite', invite.id),
                                                        })
                                                    }
                                                >
                                                    <X className="@lg:hidden" /> <span className="hidden @lg:inline">{t('Revoke')}</span>
                                                </Button>
                                            </TableActions>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </Section>
            </div>

            {st.showInvite && (
                <Modal
                    title={t('Invite someone')}
                    subtitle={t('Pick the role and the access, then copy the link. It works once and expires after :days days.', { days: d.inviteDays })}
                    size="xl"
                    persistent
                    onClose={() => void s.call('closeInvite')}
                >
                    {st.inviteLink ? (
                        <>
                            <ModalBody className="grid gap-4">
                                <Notice type="success" title={t('Invite link ready')}>
                                    {t('Send it to the person yourself — by chat, email, however you like. Whoever opens it first creates the account.')}
                                </Notice>
                                <SecretList>
                                    <Secret label={t('Invite link')} value={st.inviteLink} />
                                </SecretList>
                            </ModalBody>
                            <ModalFooter>
                                <Button onClick={() => void s.call('closeInvite')}>{t('Done')}</Button>
                            </ModalFooter>
                        </>
                    ) : (
                        <form
                            className="flex min-h-0 flex-1 flex-col"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void s.call('createInvite');
                            }}
                        >
                            <ModalBody className="grid gap-4">
                                <Field
                                    label={
                                        <>
                                            {t('Who is it for')} <span className="font-normal text-muted-foreground">({t('optional note, shown on the sign-up page')})</span>
                                        </>
                                    }
                                    htmlFor="invite-label"
                                    error={s.error('inviteLabel')}
                                >
                                    <Input id="invite-label" value={st.inviteLabel ?? ''} onChange={(e) => s.set('inviteLabel', e.target.value)} placeholder="Mario — Acme agency" autoComplete="off" autoFocus />
                                </Field>
                                <AccessEditor s={s} />
                            </ModalBody>
                            <ModalFooter>
                                <Button type="button" variant="outline" onClick={() => void s.call('closeInvite')}>
                                    {t('Cancel')}
                                </Button>
                                <Button type="submit" disabled={s.isBusy('createInvite')}>
                                    <Link2 /> {t('Create invite link')}
                                </Button>
                            </ModalFooter>
                        </form>
                    )}
                </Modal>
            )}

            {!st.showInvite && st.inviteLink && (
                <Modal title={t('Invite link')} subtitle={st.shownInvite ?? undefined} onClose={() => void s.call('closeInviteLink')}>
                    <ModalBody className="grid gap-4">
                        <p className="text-sm text-muted-foreground">{t('Send it to the person yourself — by chat, email, however you like. Whoever opens it first creates the account.')}</p>
                        <SecretList>
                            <Secret label={t('Invite link')} value={st.inviteLink} />
                        </SecretList>
                    </ModalBody>
                    <ModalFooter>
                        <Button onClick={() => void s.call('closeInviteLink')}>{t('Done')}</Button>
                    </ModalFooter>
                </Modal>
            )}

            {st.editingUserId !== null && (
                <Modal title={t('Access of :name', { name: st.editingName })} subtitle={t('Changes apply on the next page the person opens.')} size="xl" persistent onClose={() => void s.call('closeEdit')}>
                    <form
                        className="flex min-h-0 flex-1 flex-col"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('saveAccess');
                        }}
                    >
                        <ModalBody className="grid gap-4">
                            {st.editingUserId === d.me && <Notice type="info">{t('This is your own account: an admin cannot take the admin role away from themselves, nor remove their own account.')}</Notice>}
                            <AccessEditor s={s} lockRole={st.editingUserId === d.me} />
                        </ModalBody>
                        <ModalFooter>
                            <Button type="button" variant="outline" onClick={() => void s.call('closeEdit')}>
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" disabled={s.isBusy('saveAccess')}>
                                {t('Save access')}
                            </Button>
                        </ModalFooter>
                    </form>
                </Modal>
            )}

            {d.resetting && (
                <Modal title={t('Reset two-factor authentication')} onClose={() => void s.call('cancelResetTwoFactor')}>
                    <ModalBody className="grid gap-3 text-sm leading-relaxed">
                        <p>{tx('Remove the 2FA of :name? For a lost or replaced phone: their authenticator app stops being asked for, and their passkeys are removed.', { name: <strong>{d.resetting.name}</strong> })}</p>
                        <p className="text-muted-foreground">
                            {d.twoFactorRequired ? t('Two-factor authentication is required: they set it up again before anything else, at their next page.') : t('They can set it up again from Settings. Sessions already open stay open.')}
                        </p>
                    </ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => void s.call('cancelResetTwoFactor')}>
                            {t('Cancel')}
                        </Button>
                        <Button variant="destructive" onClick={() => void s.call('resetTwoFactor')} disabled={s.isBusy('resetTwoFactor')}>
                            {t('Reset 2FA')}
                        </Button>
                    </ModalFooter>
                </Modal>
            )}

            {d.deleting && (
                <Modal title={t('Remove account')} onClose={() => void s.call('cancelDelete')}>
                    <ModalBody className="text-sm leading-relaxed">
                        <p>{tx('Remove :name from this panel? They can no longer sign in. Nothing changes on the servers.', { name: <strong>{d.deleting.name}</strong> })}</p>
                    </ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => void s.call('cancelDelete')}>
                            {t('Cancel')}
                        </Button>
                        <Button variant="destructive" onClick={() => void s.call('deleteUser')} disabled={s.isBusy('deleteUser')}>
                            {t('Remove')}
                        </Button>
                    </ModalFooter>
                </Modal>
            )}

            {dialog}
        </AppLayout>
    );
}
