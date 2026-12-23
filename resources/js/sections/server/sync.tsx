import { Link } from '@inertiajs/react';
import { ChevronRight, Upload, Zap } from 'lucide-react';

import { CheckTiles, Choices } from '@/components/choices';
import { NativeSelect } from '@/components/details';
import { Field, Fields, FormActions } from '@/components/field';
import { Notice } from '@/components/notice';
import { accessOff, OnTheServer } from '@/components/on-the-server';
import { Cards, Copyable, Section, Spinner } from '@/components/page';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import type { SectionProps } from './types';

/** One of the three steps of a transfer: its number and name over what is chosen in it. */
function Step({ n, title, children }: { n: number; title: string; children: React.ReactNode }) {
    return (
        <section className="grid gap-4 border-t pt-5 first:border-t-0 first:pt-0">
            <h3 className="flex items-center gap-2.5 text-sm font-semibold">
                <span className="grid size-6 shrink-0 place-items-center bg-foreground font-mono text-xs text-background num">{n}</span>
                {title}
            </h3>
            {children}
        </section>
    );
}

/** A box to tick with a line that says what ticking it means. */
function Option({ checked, onChange, title, children, className }: { checked: boolean; onChange: (on: boolean) => void; title: React.ReactNode; children: React.ReactNode; className?: string }) {
    return (
        <label className={cn('flex cursor-pointer items-start gap-2.5 border p-3 transition-colors', checked ? 'border-signal bg-signal-soft' : 'hover:bg-muted/60', className)}>
            <Checkbox className="mt-0.5" checked={checked} onCheckedChange={(next) => onChange(next === true)} />
            <span className="min-w-0">
                <span className="block text-sm leading-5 font-medium">{title}</span>
                <span className="block text-xs leading-relaxed text-muted-foreground [&_code]:font-mono">{children}</span>
            </span>
        </label>
    );
}

/** Server → Transfer: this server's apps sent to another server (cipi sync). */
export function Sync({ s, ask }: SectionProps) {
    const st = s.state;
    const can = s.data.canManage;
    const d = s.data.tab.sync;

    if (st.syncUnsupported === 'ability') {
        return (
            <Notice type="warn" title={t('This token cannot move apps')}>
                {tx(
                    'The tab needs the `sync-manage` ability. It is as strong as `ssh-manage` — whoever holds it can have the server send its apps, databases included, to a host of their choosing — so existing tokens do not get it by themselves: recreate the token from [Connections](servers).',
                    {
                        servers: (text) => (
                            <Link href={s.data.urls.servers} className="underline underline-offset-2">
                                {text}
                            </Link>
                        ),
                    },
                )}
            </Notice>
        );
    }
    if (st.syncUnsupported === 'server') {
        return (
            <Notice type="warn" title={t('Transfers from the panel need a newer server')}>
                {tx('Run `sudo cipi self-update && sudo cipi api update` on the server. Until then, over SSH: `sudo cipi sync push --host=<target> --import`.')}
            </Notice>
        );
    }
    if (!d) {
        return null;
    }

    const all = st.syncScope !== 'chosen';
    const apps: { app: string; domain: string; kind: string }[] = d.apps ?? [];
    const peers: { id: string; name: string }[] = d.peers ?? [];
    const checking = s.isBusy('checkSync');
    const name = <strong>{d.serverName}</strong>;

    return (
        <Cards cols="aside">
            <Section
                title={t('Send apps to another server')}
                description={tx('A copy of the apps of :name — settings, `.env`, deploy recipe, and their data when asked — made on another Cipi server. Nothing is removed or stopped here.', { name })}
            >
                {!can ? (
                    <p className="text-sm text-muted-foreground">{t('Moving apps needs Manage access to this server.')}</p>
                ) : accessOff(st) ? (
                    <OnTheServer command="sudo cipi sync push --host=<target> --import --with-db">
                        {tx('A transfer sends the apps, databases included, to a server of your choosing, and this server keeps that for its own shell. The target has to trust it first: `sudo cipi sync trust` there, with the key of `sudo cipi sync pubkey` here.')}
                    </OnTheServer>
                ) : d.movable === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('This server has no apps to send.')} {d.nodeApps > 0 && t('Its Node apps are not moved by a transfer: create them on the other server — they deploy from Git.')}
                    </p>
                ) : (
                    <form
                        className="grid gap-5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('checkSync');
                        }}
                    >
                        <Step n={1} title={t('What')}>
                            <Choices
                                label={t('What is sent')}
                                options={[
                                    { value: 'all', title: t('Every app'), text: t('All :n of this server', { n: d.movable }) },
                                    { value: 'chosen', title: t('Chosen apps'), text: t('Tick them below') },
                                ]}
                                value={all ? 'all' : 'chosen'}
                                onChange={(scope) => s.set('syncScope', scope, true)}
                            />
                            {!all && (
                                <Field error={s.error('syncApps')}>
                                    <CheckTiles
                                        label={t('The apps to send')}
                                        cols="sm:grid-cols-2 xl:grid-cols-3"
                                        options={apps.map((item) => ({
                                            value: item.app,
                                            title: item.app,
                                            text: item.kind === 'node' ? `${item.domain} · ${t('Node app: not moved')}` : `${item.domain} · ${item.kind}`,
                                            disabled: item.kind === 'node',
                                        }))}
                                        values={st.syncApps ?? []}
                                        onChange={(values) => s.set('syncApps', values, true)}
                                    />
                                </Field>
                            )}
                            {d.nodeApps > 0 && (
                                <p className="text-xs leading-relaxed text-muted-foreground">
                                    {tn(
                                        d.nodeApps,
                                        ':count Node app of this server is not moved: a transfer does not recreate Node apps yet. Create it on the target — the code comes from Git with the first deploy.',
                                        ':count Node apps of this server are not moved: a transfer does not recreate Node apps yet. Create them on the target — the code comes from Git with the first deploy.',
                                    )}
                                </p>
                            )}
                            <div className="grid gap-2 sm:grid-cols-2">
                                <Option checked={Boolean(st.syncWithDb)} onChange={(on) => s.set('syncWithDb', on, true)} title={t('Databases')}>
                                    {t('Dumped here, restored there — replacing the database of an app that is already on the target')}
                                </Option>
                                <Option checked={Boolean(st.syncWithStorage)} onChange={(on) => s.set('syncWithStorage', on, true)} title={t('Uploaded files')}>
                                    {tx('`shared/storage` of each app: can be large')}
                                </Option>
                            </div>
                        </Step>

                        <Step n={2} title={t('Where')}>
                            <div className="grid gap-1.5">
                                <Fields cols="sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_7rem]">
                                    <Field label={t('Target server')} htmlFor="sync-peer">
                                        <NativeSelect id="sync-peer" value={String(d.peerKey ?? '0')} onChange={(e) => void s.call('chooseSyncPeer', e.target.value)}>
                                            {peers.map((peer) => (
                                                <option key={peer.id} value={peer.id}>
                                                    {peer.name}
                                                </option>
                                            ))}
                                            <option value="0">{t('A server that is not in this panel…')}</option>
                                        </NativeSelect>
                                    </Field>
                                    <Field label={t('SSH address')} htmlFor="sync-host" error={s.error('syncHost')}>
                                        <Input id="sync-host" className="font-mono" placeholder="203.0.113.9" autoComplete="off" value={st.syncHost ?? ''} onChange={(e) => s.set('syncHost', e.target.value)} onBlur={(e) => s.set('syncHost', e.target.value, true)} />
                                    </Field>
                                    <Field label={t('SSH port')} htmlFor="sync-port" error={s.error('syncPort')}>
                                        <Input id="sync-port" type="number" min={1} max={65535} value={st.syncPort ?? ''} onChange={(e) => s.set('syncPort', e.target.value)} onBlur={(e) => s.set('syncPort', e.target.value, true)} />
                                    </Field>
                                </Fields>
                                <p className="text-xs leading-relaxed text-muted-foreground">
                                    {tx('The address **this server** reaches the target on over SSH — its public IP, or a private or mesh address when the two share a network. The target needs Cipi and room for the apps.')}
                                </p>
                            </div>
                            {(d.byHand || d.peer === null) && st.syncKey?.key ? (
                                <div className="grid gap-2 border bg-muted/40 p-4 text-sm leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-[0.92em] [&_code]:text-foreground/80">
                                    <p>
                                        {d.byHand
                                            ? tx(':name takes keys at its own shell only, not from this panel. There: `sudo cipi sync trust`, and paste this key —', { name: <strong>{d.peer}</strong> })
                                            : tx('A server that is not in this panel has to be told to trust this one. On the target, as root: `sudo cipi sync trust`, and paste this key —')}
                                    </p>
                                    <Copyable value={st.syncKey.key} label={t('Copy the key')} className="border bg-card px-3 py-2 font-mono text-xs text-foreground" />
                                    <p>{tx('Fingerprint :fingerprint. To take it back later: `sudo cipi sync untrust --key="…"` there.', { fingerprint: <code className="[overflow-wrap:anywhere]">{st.syncKey.fingerprint ?? ''}</code> })}</p>
                                </div>
                            ) : (
                                d.peer !== null && (
                                    <div className="grid gap-3">
                                        <p className="text-sm leading-relaxed text-muted-foreground">
                                            {t(":name is in this panel: checking the connection adds this server's key to it, and the key is taken out again when the transfer ends — while this page is open to see it end.", { name: d.peer })}{' '}
                                            <button type="button" className="text-signal underline-offset-2 hover:underline" onClick={() => void s.call('forgetSyncTrust')}>
                                                {t('Remove the key from :name now', { name: d.peer })}
                                            </button>
                                        </p>
                                        <Option className="max-w-xl" checked={Boolean(st.syncKeepTrust)} onChange={(on) => s.set('syncKeepTrust', on)} title={t('Keep this server trusted on :name', { name: d.peer })}>
                                            {tx("For transfers that will be repeated. Trusted means: this server's `cipi` user can sign in there.")}
                                        </Option>
                                    </div>
                                )
                            )}
                            <FormActions>
                                <Button type="submit" variant="outline" disabled={checking}>
                                    {checking ? <Spinner /> : <Zap />} {t('Check the connection')}
                                </Button>
                                {checking && <span className="text-sm text-muted-foreground">{t('Asking :name to reach the target…', { name: d.serverName })}</span>}
                            </FormActions>
                            {st.syncNote && <Notice type="info">{tServer(st.syncNote)}</Notice>}
                            {d.state !== 'none' && <Notice type={d.state === 'ok' ? 'success' : d.state === 'error' ? 'danger' : 'warn'}>{tServer(d.verdict)}</Notice>}
                        </Step>

                        <Step n={3} title={t('Encryption and transfer')}>
                            <p className="text-sm leading-relaxed text-muted-foreground">
                                {tx(
                                    "The apps travel as **one archive, encrypted (AES-256) on this server** before it leaves, over SSH. Its passphrase is made by the server for this one transfer, handed to the target's import over the same SSH connection, and then gone: it is never shown, never stored, and never passes through this panel. The archive is removed from both servers when the import ends.",
                                )}
                            </p>
                            <FormActions>
                                <Button type="button" disabled={!d.ready || Boolean(st.jobRunning)} onClick={() => ask({ title: t('Start the transfer?'), body: tServer(d.summary), confirm: t('Start the transfer'), run: () => void s.call('startSync') })}>
                                    <Upload /> {t('Start the transfer')}
                                </Button>
                                {!d.ready && <span className="text-sm text-muted-foreground">{d.checked ? t('Choose at least one app.') : t('Check the connection first.')}</span>}
                            </FormActions>
                        </Step>

                        {d.trusted && (
                            <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                                <p className="text-sm text-muted-foreground">{tx("This server's key is trusted on :name since the last check.", { name: <strong>{d.trusted}</strong> })}</p>
                                <Button type="button" variant="outline" size="sm" onClick={() => void s.call('forgetSyncTrust')}>
                                    {t('Remove it now')}
                                </Button>
                            </div>
                        )}
                    </form>
                )}
            </Section>

            {/* One card for the column: its heading stands on the line of the form's, and what a transfer does reads under it. */}
            <Section flush title={t('Bring apps here')} description={t('Start from the server that has them.')}>
                <p className="px-5 pt-4 text-sm leading-relaxed text-muted-foreground">{tx('To host on :name an app that lives on another server, start from the server that has it: it is the one that exports and sends.', { name })}</p>
                {(d.from ?? []).length > 0 ? (
                    <ul className="mt-4 divide-y border-y">
                        {(d.from as { name: string; url: string }[]).map((peer) => (
                            <li key={peer.url}>
                                <Link href={peer.url} className="flex items-center justify-between gap-3 px-5 py-3 text-sm hover:bg-muted/60" title={t('From :name', { name: peer.name })}>
                                    <span>{t('From :name', { name: peer.name })}</span>
                                    <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="border-b px-5 pt-3 pb-4 text-sm leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-[0.92em] [&_code]:text-foreground/80">
                        {tx('No other server in this panel. From a server that is not in it, over SSH there: :command, after `sudo cipi sync trust` here.', { command: <code className="[overflow-wrap:anywhere]">sudo cipi sync push --host={d.serverIp || '<this server>'} --import</code> })}
                    </p>
                )}
                <div className="grid gap-3 p-5">
                    <h3 className="text-sm font-semibold">{t('What a transfer does')}</h3>
                    <ul className="grid list-disc gap-2 pl-4 text-sm leading-relaxed text-muted-foreground">
                        <li>{tx('Apps that are **not** on the target are created there: user, PHP, Nginx, workers, crons, deploy key.')}</li>
                        <li>{t('Laravel and custom apps travel. Node apps do not yet.')}</li>
                        <li>{tx("Apps that **are** there are updated from this server's.")}</li>
                        <li>{t('Domains keep pointing where DNS says: nothing changes for visitors until you move the records.')}</li>
                        <li>{t('Certificates are issued on the target once DNS points at it.')}</li>
                        <li>{t('This server keeps everything. Delete the apps here when the target has taken over.')}</li>
                    </ul>
                </div>
            </Section>
        </Cards>
    );
}
