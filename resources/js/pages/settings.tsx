import { Link } from '@inertiajs/react';
import { ArrowRight, ExternalLink, KeyRound, LayoutDashboard, Pencil, Plus, ShieldCheck, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { useConfirm } from '@/components/confirm';
import { Check, Detail, Details, Hint, NativeSelect } from '@/components/details';
import { Field, FieldActions, Fields, FormActions } from '@/components/field';
import { Notice } from '@/components/notice';
import { PageHeader, Section } from '@/components/page';
import { Secret, SecretList } from '@/components/secret';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Value } from '@/components/value';
import { MountScreen, notify, useScreen, type Screen } from '@/hooks/use-screen';
import AppLayout from '@/layouts/app-layout';
import { bind } from '@/lib/bind';
import { t, tn, tServer } from '@/lib/i18n';
import { passkeys, passkeyWhy } from '@/lib/passkeys';
import { tx } from '@/lib/tx';
import type { ScreenPayload } from '@/types';

type State = {
    name: string;
    email: string;
    timezone: string;
    locale: string;
    currentPassword: string;
    newPassword: string;
    newPasswordConfirmation: string;
    twoFactorEnabled: boolean;
    setupSecret: string | null;
    verificationCode: string;
    disablePassword: string;
    fleetView: boolean;
    serverNav: string;
};
type Data = {
    isAdmin: boolean;
    role: string;
    twoFactorRequired: boolean;
    // Admins only: how single sign-on is set up.
    sso: { enabled: boolean; label: string; host: string; only: boolean; domains: string[]; redirect: string } | null;
    versions: { label: string; version: string }[];
    zones: { region: string; zones: string[] }[];
    locales: { code: string; name: string }[];
    canChooseLocale: boolean;
    browserLocale: string;
    qr: string | null;
    urls: { team: string; integrations: string };
};
type S = Screen<State, Data>;

/** A heading with its icon: the icon is as tall as a capital, and sits on the title's line. */
function Title({ icon: Icon, children }: { icon?: typeof KeyRound; children: React.ReactNode }) {
    return (
        <span className="flex items-start gap-2">
            {Icon && <Icon className="mt-[calc((1lh-1rem)/2)] size-4 shrink-0 text-muted-foreground" />}
            {children}
        </span>
    );
}

function PanelSettings({ s }: { s: S }) {
    const b = bind(s);
    const d = s.data;

    return (
        <Section title={<Title icon={LayoutDashboard}>{t('Panel')}</Title>} description={t('For everyone who signs in. Admins decide.')}>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('savePanel');
                }}
            >
                <Check {...b.check('fleetView')}>
                    <span className="block font-medium">{t('Fleet view')}</span>
                    <span className="mt-0.5 block text-muted-foreground">
                        {t('Apps and databases of every connected server in one list, with a server column and filter; no server switcher in the header. Off: one server at a time, picked from the header, as in older versions.')}
                    </span>
                </Check>
                <Field label={t('Server page, in fleet view')} htmlFor="panel-server-nav" error={s.error('serverNav')} hint={t('The sidebar list suits a handful of servers; the picker scales to many.')} className="max-w-md">
                    <NativeSelect id="panel-server-nav" disabled={!s.state.fleetView} {...b.text('serverNav')}>
                        <option value="sidebar">{t('One entry per server in the sidebar')}</option>
                        <option value="picker">{t('One “Server” entry, with a picker on the page')}</option>
                    </NativeSelect>
                </Field>
                <FormActions>
                    <Button type="submit" disabled={s.isBusy('savePanel')}>
                        {t('Save panel settings')}
                    </Button>
                </FormActions>
                <ul className="grid gap-1 border-t pt-4 text-sm">
                    <li>
                        <Link href={d.urls.team} className="inline-flex items-center gap-1 text-signal underline-offset-2 hover:underline">
                            {t('Team: users, roles, invites and required 2FA')} <ArrowRight className="size-3.5 shrink-0" />
                        </Link>
                    </li>
                    <li>
                        <Link href={d.urls.integrations} className="inline-flex items-center gap-1 text-signal underline-offset-2 hover:underline">
                            {t('Integrations: Cloudflare, AWS, DigitalOcean, Resend… have a page of their own')} <ArrowRight className="size-3.5 shrink-0" />
                        </Link>
                    </li>
                </ul>
            </form>
        </Section>
    );
}

function SingleSignOn({ s }: { s: S }) {
    const sso = s.data.sso;
    if (sso === null) {
        return null;
    }

    return (
        <Section
            title={<Title icon={KeyRound}>{t('Single sign-on')}</Title>}
            description={t("Sign in through the organisation's identity provider over OpenID Connect — Microsoft Entra ID, Google Workspace, Okta, Keycloak… The provider runs its own MFA, so the panel's 2FA step is not asked for after SSO.")}
            actions={<Badge variant={sso.enabled ? 'success' : 'muted'}>{sso.enabled ? t('On') : t('Off')}</Badge>}
        >
            <div className="grid gap-4">
                {sso.enabled ? (
                    <Details>
                        <Detail label={t('Provider')}>
                            {sso.label} <span className="text-muted-foreground">· {sso.host}</span>
                        </Detail>
                        <Detail label={t('SSO only')}>{sso.only ? t('Yes — password sign-in is off for everyone') : t('No — password sign-in stays available')}</Detail>
                        <Detail label={t('Auto-provisioned domains')}>
                            {sso.domains.length > 0 ? (
                                <>
                                    {sso.domains.join(', ')} <span className="text-muted-foreground">— {t('the first sign-in creates a user with no access; grant it in Team')}</span>
                                </>
                            ) : (
                                <span className="text-muted-foreground">{t('None — only existing and invited accounts can sign in')}</span>
                            )}
                        </Detail>
                        <Detail label={t('Redirect URI')}>
                            <Value value={sso.redirect} label={t('Copy the redirect URI')} />
                            <Hint className="mt-1.5">{t('Register it at the identity provider.')}</Hint>
                        </Detail>
                    </Details>
                ) : (
                    <p className="text-sm text-muted-foreground">{t('Off — everyone signs in with email and password.')}</p>
                )}
                <Hint className="leading-relaxed">
                    {tx(
                        "Set up on the server that hosts the panel, where its `.env` is written: `sudo cipi gui sso set --issuer=… --client-id=… --client-secret=…`, then `sudo cipi gui sso status`, `sudo cipi gui sso only on|off`, `sudo cipi gui sso disable`.",
                    )}
                </Hint>
            </div>
        </Section>
    );
}

function Profile({ s }: { s: S }) {
    const b = bind(s);
    const d = s.data;
    const zones = d.zones.flatMap((group) => group.zones);
    const useBrowserZone = () => {
        // The browser knows where you are; the choice is still yours, and saved with the profile.
        const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
        if (zones.includes(zone)) {
            s.set('timezone', zone);
        } else {
            notify('error', t('This browser reports :zone, which is not in the list.', { zone }));
        }
    };

    return (
        <Section title={t('Profile')} description={t('Used to sign in and shown in the header.')} actions={<Badge variant="muted">{d.role === 'admin' ? t('Admin') : t('User')}</Badge>}>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('saveProfile');
                }}
            >
                <Fields cols={2}>
                    <Field label={t('Name')} htmlFor="profile-name" error={s.error('name')}>
                        <Input id="profile-name" autoComplete="name" {...b.text('name')} />
                    </Field>
                    <Field label={t('Email')} htmlFor="profile-email" error={s.error('email')}>
                        <Input id="profile-email" type="email" autoComplete="email" {...b.text('email')} />
                    </Field>
                    {d.canChooseLocale && (
                        <Field label={t('Language')} htmlFor="profile-locale" error={s.error('locale')} hint={t('The language of the panel for this account. What a server answers — a command’s output, its errors — stays as the server wrote it.')}>
                            <NativeSelect id="profile-locale" {...b.text('locale')}>
                                <option value="">{t("The browser's (:language)", { language: d.browserLocale })}</option>
                                {d.locales.map((locale) => (
                                    <option key={locale.code} value={locale.code} lang={locale.code}>
                                        {locale.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}
                    <Field label={t('Time zone')} htmlFor="profile-timezone" error={s.error('timezone')} hint={t('Every time the panel shows — deploys, the audit, alerts — is in this zone. Accounts start on UTC.')}>
                        <div className="flex gap-2">
                            <NativeSelect id="profile-timezone" {...b.text('timezone')}>
                                {d.zones.map((group) => (
                                    <optgroup key={group.region} label={group.region}>
                                        {group.zones.map((zone) => (
                                            <option key={zone} value={zone}>
                                                {zone}
                                            </option>
                                        ))}
                                    </optgroup>
                                ))}
                            </NativeSelect>
                            <Button type="button" variant="outline" className="shrink-0" onClick={useBrowserZone}>
                                {t("Use my browser's")}
                            </Button>
                        </div>
                    </Field>
                </Fields>
                <FormActions>
                    <Button type="submit" disabled={s.isBusy('saveProfile')}>
                        {t('Save profile')}
                    </Button>
                </FormActions>
            </form>
        </Section>
    );
}

function PasswordForm({ s }: { s: S }) {
    const b = bind(s);

    return (
        <Section title={t('Password')} description={t('At least 12 characters with upper and lower case, a number and a symbol. Other sessions are signed out.')}>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('changePassword');
                }}
            >
                <Fields cols={3}>
                    <Field label={t('Current password')} htmlFor="pw-current" error={s.error('currentPassword')}>
                        <Input id="pw-current" type="password" autoComplete="current-password" {...b.text('currentPassword')} />
                    </Field>
                    <Field label={t('New password')} htmlFor="pw-new" error={s.error('newPassword')}>
                        <Input id="pw-new" type="password" autoComplete="new-password" {...b.text('newPassword')} />
                    </Field>
                    <Field label={t('Confirm')} htmlFor="pw-confirm" error={s.error('newPasswordConfirmation')}>
                        <Input id="pw-confirm" type="password" autoComplete="new-password" {...b.text('newPasswordConfirmation')} />
                    </Field>
                </Fields>
                <FormActions>
                    <Button type="submit" disabled={s.isBusy('changePassword')}>
                        {t('Change password')}
                    </Button>
                </FormActions>
            </form>
        </Section>
    );
}

function TwoFactor({ s }: { s: S }) {
    const b = bind(s);
    const st = s.state;
    const d = s.data;
    const lockedOut = tx('Locked out? On the server: `sudo cipi gui reset-user`.');

    return (
        <Section
            title={<Title icon={ShieldCheck}>{t('Two-factor authentication')}</Title>}
            description={t('A 6-digit code from an authenticator app (1Password, Aegis, Google Authenticator…) on every sign-in.')}
            actions={
                <>
                    {d.twoFactorRequired && (
                        <Badge variant="brand" title={t('An admin requires it for every account')}>
                            {t('Required')}
                        </Badge>
                    )}
                    <Badge variant={st.twoFactorEnabled ? 'success' : 'muted'}>{st.twoFactorEnabled ? t('On') : t('Off')}</Badge>
                </>
            }
        >
            {st.setupSecret ? (
                <div className="grid gap-4">
                    {st.twoFactorEnabled && <Notice type="info">{t('Moving 2FA to a new device: the current one keeps working until a code from the new one checks out.')}</Notice>}
                    <div className="grid gap-5 md:grid-cols-[auto_minmax(0,1fr)] md:items-start">
                        <div className="grid gap-3">
                            {d.qr && <img src={d.qr} alt={t('QR code for the authenticator app')} className="size-44 border bg-white p-2" />}
                        </div>
                        <form
                            className="grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void s.call('confirmTwoFactor');
                            }}
                        >
                            <ol className="list-decimal space-y-1 pl-5 text-sm">
                                <li>{t('Scan the QR code with your authenticator app, or type the setup key.')}</li>
                                <li>{t('Enter the 6-digit code it shows.')}</li>
                            </ol>
                            <SecretList>
                                <Secret label={t('Setup key')} value={st.setupSecret} />
                            </SecretList>
                            <Fields cols="sm:grid-cols-[12rem_auto] sm:justify-start">
                                <Field label={t('Verification code')} htmlFor="tfa-code" error={s.error('verificationCode')}>
                                    <Input id="tfa-code" className="font-mono tracking-[0.3em]" maxLength={6} inputMode="numeric" autoComplete="one-time-code" placeholder="000000" autoFocus {...b.text('verificationCode')} />
                                </Field>
                                <FieldActions>
                                    <Button type="submit" disabled={s.isBusy('confirmTwoFactor')}>
                                        {st.twoFactorEnabled ? t('Use the new device') : t('Turn on 2FA')}
                                    </Button>
                                    <Button type="button" variant="outline" onClick={() => void s.call('cancelSetup')}>
                                        {t('Cancel')}
                                    </Button>
                                </FieldActions>
                            </Fields>
                        </form>
                    </div>
                </div>
            ) : st.twoFactorEnabled ? (
                d.twoFactorRequired ? (
                    <div className="grid gap-4">
                        <Notice type="info">{t('An admin requires two-factor authentication for every account on this panel: it stays on. A new phone? Move it there.')}</Notice>
                        <FormActions>
                            <Button variant="outline" onClick={() => void s.call('startTwoFactorSetup')}>
                                <ShieldCheck /> {t('Move to a new device')}
                            </Button>
                        </FormActions>
                        <Hint>{tx('Locked out? An admin resets it from Team, or on the server: `sudo cipi gui reset-user`.')}</Hint>
                    </div>
                ) : (
                    <div className="grid gap-4">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                void s.call('disableTwoFactor');
                            }}
                        >
                            <Fields cols="sm:grid-cols-[minmax(0,20rem)_auto] sm:justify-start">
                                <Field label={t('Confirm with your password to turn it off')} htmlFor="tfa-pass" error={s.error('disablePassword')}>
                                    <Input id="tfa-pass" type="password" autoComplete="current-password" {...b.text('disablePassword')} />
                                </Field>
                                <FieldActions>
                                    <Button type="submit" variant="destructive" disabled={s.isBusy('disableTwoFactor')}>
                                        {t('Disable 2FA')}
                                    </Button>
                                </FieldActions>
                            </Fields>
                        </form>
                        <Hint>
                            <button type="button" className="text-signal underline-offset-2 hover:underline" onClick={() => void s.call('startTwoFactorSetup')}>
                                {t('Move it to a new device')}
                            </button>{' '}
                            · {lockedOut}
                        </Hint>
                    </div>
                )
            ) : (
                <div className="grid gap-4">
                    {d.twoFactorRequired ? (
                        <Notice type="info">{t('An admin requires two-factor authentication for every account. You signed in through single sign-on, whose MFA counts; set it up here to sign in with your password too.')}</Notice>
                    ) : (
                        <Notice type="warn">{t('This panel can deploy and delete apps on every connected server. Protect it with a second factor.')}</Notice>
                    )}
                    <FormActions>
                        <Button onClick={() => void s.call('startTwoFactorSetup')} disabled={s.isBusy('startTwoFactorSetup')}>
                            <ShieldCheck /> {t('Set up 2FA')}
                        </Button>
                    </FormActions>
                </div>
            )}
        </Section>
    );
}

type Passkey = { id: number; name: string; synced: boolean; added: string; last_used: string | null };
type PasskeyState = { newName: string; renaming: number | null; renameTo: string };
type PasskeyData = { enabled: boolean; ssoOnly: boolean; passkeys: Passkey[]; rpId: string; urls: { options: string; register: string } };

/** Settings → Passkeys: the account's passkeys. The browser makes the key; the list is read again when one is added. */
function Passkeys({ s }: { s: Screen<PasskeyState, PasskeyData> }) {
    const b = bind(s);
    const st = s.state;
    const d = s.data;
    const { dialog, ask } = useConfirm();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const supported = passkeys.supported();

    const add = async () => {
        setBusy(true);
        setError('');
        try {
            await passkeys.add(d.urls.options, d.urls.register, { name: st.newName });
            notify('success', t('Passkey added: next time, sign in with it alone.'));
            await s.call('refreshList');
        } catch (e) {
            setError(passkeyWhy(e));
        }
        setBusy(false);
    };

    return (
        <Section
            title={
                <span id="passkeys" className="flex items-center gap-2">
                    <KeyRound className="size-4 shrink-0 text-muted-foreground" />
                    {t('Passkeys')}
                </span>
            }
            description={t('Sign in with Face ID, Touch ID, Windows Hello, your phone or a security key — no password and no code: a passkey is the device and what unlocks it. It also works as the second step after the password, and it counts as two-factor authentication where an admin requires it. The private key never leaves the device; the panel keeps only the public one.')}
            actions={<Badge variant={d.passkeys.length > 0 ? 'success' : 'muted'}>{d.passkeys.length > 0 ? tn(d.passkeys.length, ':count passkey', ':count passkeys') : t('None')}</Badge>}
        >
            {!d.enabled ? (
                <p className="text-sm text-muted-foreground">{d.ssoOnly ? t('Passkeys are off on this panel: only single sign-on signs in.') : t('Passkeys are off on this panel.')}</p>
            ) : (
                <div className="grid gap-4">
                    {d.passkeys.length > 0 && (
                        <ul className="divide-y border">
                            {d.passkeys.map((pk) => (
                                <li key={pk.id} className="flex min-h-14 flex-wrap items-center justify-between gap-x-4 gap-y-2 px-3 py-2">
                                    {st.renaming === pk.id ? (
                                        <form
                                            className="flex w-full flex-wrap items-start gap-2"
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                void s.call('rename');
                                            }}
                                        >
                                            <div className="min-w-48 flex-1">
                                                <Input maxLength={80} aria-label={t('Name')} autoFocus {...b.text('renameTo')} />
                                                {s.error('renameTo') && <p className="mt-1 text-xs text-destructive">{tServer(s.error('renameTo'))}</p>}
                                            </div>
                                            <Button type="submit">{t('Save')}</Button>
                                            <Button type="button" variant="outline" onClick={() => void s.call('cancelRename')}>
                                                {t('Cancel')}
                                            </Button>
                                        </form>
                                    ) : (
                                        <>
                                            <div className="min-w-0">
                                                <p className="flex items-center gap-2 text-sm font-medium">
                                                    <span className="truncate">{pk.name}</span>
                                                    {pk.synced && <Badge variant="muted">{t('synced')}</Badge>}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {t('Added :when', { when: pk.added })} · {pk.last_used ? t('last used :when', { when: pk.last_used }) : t('not used yet')}
                                                </p>
                                            </div>
                                            <div className="-mr-2 flex items-center gap-1">
                                                <Button variant="ghost" size="sm" onClick={() => void s.call('startRename', pk.id)}>
                                                    <Pencil /> {t('Rename')}
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-danger"
                                                    onClick={() =>
                                                        ask({
                                                            title: t('Remove the passkey “:name”?', { name: pk.name }),
                                                            body: t('It will no longer open this panel.'),
                                                            confirm: t('Remove'),
                                                            danger: true,
                                                            run: () => void s.call('remove', pk.id),
                                                        })
                                                    }
                                                >
                                                    <Trash2 /> {t('Remove')}
                                                </Button>
                                            </div>
                                        </>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}

                    {supported ? (
                        <div className="flex flex-wrap gap-2">
                            <Input className="min-w-48 flex-1 sm:max-w-sm" maxLength={80} placeholder={t('Name it: MacBook, iPhone, YubiKey…')} aria-label={t('Passkey name')} {...b.text('newName')} />
                            <Button type="button" onClick={() => void add()} disabled={busy}>
                                <Plus /> {busy ? t('Waiting for the device…') : t('Add a passkey')}
                            </Button>
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">{t('This browser has no passkeys. Open the panel in Safari, Chrome, Edge or Firefox.')}</p>
                    )}
                    {error && (
                        <p className="text-sm text-destructive" role="alert">
                            {error}
                        </p>
                    )}
                    <Hint>{tx('For :address: a passkey works on this address. On another device, use your phone (a QR code) or add a passkey there too.', { address: <code>{d.rpId}</code> })}</Hint>
                </div>
            )}
            {dialog}
        </Section>
    );
}

const RESOURCES = [
    ['Panel documentation', 'https://cipi.sh/docs/gui'],
    ['REST API & tokens', 'https://cipi.sh/docs/advanced#cipi-api'],
    ['cipi-sh/gui on GitHub', 'https://github.com/cipi-sh/gui'],
    ["What's new in Cipi", 'https://cipi.sh/whats-new'],
];

export default function Settings({ screen }: { screen: ScreenPayload<State, Data> }) {
    const s = useScreen<State, Data>(screen);
    const d = s.data;

    return (
        <AppLayout title={s.title ?? t('Settings')}>
            <PageHeader title={t('Settings')} subtitle={t('Your account and the security of this panel.')} />

            <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_20rem] xl:items-start">
                <div className="grid min-w-0 gap-4">
                    {d.isAdmin && <PanelSettings s={s} />}
                    {d.isAdmin && <SingleSignOn s={s} />}
                    <Profile s={s} />
                    <PasswordForm s={s} />
                    <TwoFactor s={s} />
                    <MountScreen token={s.children['passkey-list']} fallback={<Skeleton className="h-40 w-full" />}>
                        {(passkeyList) => <Passkeys s={passkeyList as unknown as Screen<PasskeyState, PasskeyData>} />}
                    </MountScreen>
                </div>

                <aside className="grid min-w-0 gap-4">
                    <Section title={t('About')} description={t('What this panel runs.')}>
                        <Details className="grid-cols-[auto_minmax(0,1fr)]">
                            {d.versions.map((row) => (
                                <Detail key={row.label} label={row.label} mono className="text-right">
                                    {row.version}
                                </Detail>
                            ))}
                        </Details>
                        <Hint className="mt-4 leading-relaxed">{t('Each server shows the Cipi and API versions it runs at the top of its own page.')}</Hint>
                        <Hint className="mt-2 leading-relaxed">{tx('Update with `sudo cipi gui update` on the server that hosts the panel.')}</Hint>
                    </Section>
                    <Section title={t('Resources')} description={t('Guides, the API and the source.')}>
                        <ul className="grid gap-2 text-sm">
                            {RESOURCES.map(([label, url]) => (
                                <li key={url}>
                                    <a href={url} target="_blank" rel="noopener" className="inline-flex items-center gap-1.5 text-signal underline-offset-2 hover:underline">
                                        {t(label)} <ExternalLink className="size-3.5 opacity-70" />
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </Section>
                </aside>
            </div>
        </AppLayout>
    );
}
