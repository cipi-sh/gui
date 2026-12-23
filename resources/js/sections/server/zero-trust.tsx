import { Cloud, Link2, Lock, LockOpen, Share2, Unlink } from 'lucide-react';

import { Check, Detail, Details, NativeSelect } from '@/components/details';
import { Field, Fields, FormActions, Optional } from '@/components/field';
import { Notice } from '@/components/notice';
import { accessOff, OnTheServer } from '@/components/on-the-server';
import { Cards, Section, Spinner } from '@/components/page';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { bind } from '@/lib/bind';
import { t, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import type { SectionProps } from './types';

const Title = ({ Icon, children }: { Icon: typeof Cloud; children: React.ReactNode }) => (
    <span className="flex items-start gap-2">
        <Icon className="mt-[calc((1lh-1rem)/2)] size-4 shrink-0 text-muted-foreground" />
        {children}
    </span>
);
const TONE: Record<string, 'success' | 'medium' | 'high' | 'muted'> = { green: 'success', amber: 'medium', red: 'high', gray: 'muted' };

/** The tunnel that publishes the sites: status only — it is changed at the server's shell. */
function Tunnel({ s }: SectionProps) {
    const d = s.data.tab.zt;

    return (
        <Section
            title={<Title Icon={Cloud}>Cloudflare Zero Trust</Title>}
            description={tx("The tunnel that publishes the sites. Status only — it is changed at the server's shell (`sudo cipi zt`). Cloudflare's DNS and zones are in Infrastructure → Cloudflare.")}
            actions={<Badge variant={d.tone}>{t(d.state)}</Badge>}
        >
            {d.enabled ? (
                <Details>
                    <Detail label={t('Tunnel')}>
                        <span className="font-mono text-[0.8125rem]">{d.tunnel}</span> {d.replica && <Badge variant="muted">{t('replica of :server', { server: d.replica })}</Badge>}
                    </Detail>
                    <Detail label={t('Connectors')}>
                        {(d.connectors as any[]).length === 0 ? (
                            <span className="text-muted-foreground">{d.token ? t('none') : t('Cloudflare not asked: no token on the server')}</span>
                        ) : (
                            <span className="grid gap-1">
                                {(d.connectors as any[]).map((connector, i) => (
                                    <span key={i} className="flex flex-wrap items-center gap-x-2">
                                        <span className="font-mono text-[0.8125rem]">{connector.ips}</span>
                                        <span className="text-muted-foreground">· {t(':n connections', { n: connector.conns })}</span>
                                        {connector.here && <Badge variant="brand">{t('this server')}</Badge>}
                                    </span>
                                ))}
                            </span>
                        )}
                    </Detail>
                    <Detail label={t('Real IP')}>{d.realIp ? <span className="font-mono text-[0.8125rem]">CF-Connecting-IP</span> : t('off')}</Detail>
                    <Detail label="HTTP 80/443">{t(d.http)}</Detail>
                    <Detail label="SSH 22">{t(d.ssh)}</Detail>
                </Details>
            ) : (
                <p className="text-sm text-muted-foreground [&_code]:font-mono [&_code]:text-[0.92em] [&_code]:text-foreground/80">{tx('Off on this server. `sudo cipi zt token set`, then `sudo cipi zt enable`.')}</p>
            )}
        </Section>
    );
}

/** Join a mesh network: the provider, its key, and the options few need. */
function JoinMesh({ s }: SectionProps) {
    const st = s.state;
    const d = s.data.tab.zt;
    const b = bind(s);
    const netbird = st.meshProvider === 'netbird';
    const provider = (d.providers as any[]).find((p) => p.id === st.meshProvider) ?? d.providers[0];
    const joining = s.isBusy('joinMesh');
    const open = Boolean(st.meshHostname || st.meshControlUrl || st.meshTags || st.meshDirect || st.meshAcceptDns || st.meshAcceptRoutes || st.meshSsh || s.error('meshHostname') || s.error('meshControlUrl') || s.error('meshTags'));
    const check = (name: string) => ({ checked: Boolean(st[name]), onCheckedChange: (on: boolean | 'indeterminate') => s.set(name, on === true) });

    return (
        <form
            className="grid gap-4"
            onSubmit={(e) => {
                e.preventDefault();
                void s.call('joinMesh');
            }}
        >
            <Fields cols="sm:grid-cols-[12rem_minmax(0,1fr)]">
                <Field label={t('Network')} htmlFor="mesh-provider" error={s.error('meshProvider')}>
                    <NativeSelect id="mesh-provider" value={st.meshProvider ?? 'tailscale'} onChange={(e) => s.set('meshProvider', e.target.value, true)}>
                        {(d.providers as any[]).map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field label={t(provider?.keyName ?? 'Auth key')} htmlFor="mesh-key" error={s.error('meshKey')}>
                    <Input id="mesh-key" type="password" className="font-mono" autoComplete="off" spellCheck={false} placeholder={netbird ? 'XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX' : 'tskey-auth-…'} {...b.text('meshKey')} />
                </Field>
            </Fields>
            <p className="text-xs leading-relaxed text-muted-foreground">
                {netbird
                    ? tx('Made in NetBird under **Setup Keys**: one-off is enough, and its groups decide what the server may reach.')
                    : tx('Made in the Tailscale admin console under **Settings → Keys**: one-off is enough. Give the key a **tag** — a tagged machine has a key that never expires, which closing SSH asks for.')}{' '}
                {t('The key is sent to the server once and kept nowhere in the panel. Left empty, a client that is already installed and connected on the server is taken as it is.')}
            </p>
            <details open={open || undefined} className="group border">
                <summary className="cursor-pointer px-3 py-2 text-sm font-medium select-none hover:bg-muted/60">{t('More options')}</summary>
                <div className="grid gap-4 border-t p-3">
                    <Fields cols={netbird ? 1 : 2}>
                        <Field
                            label={
                                <>
                                    {t('Name on the network')} <Optional />
                                </>
                            }
                            htmlFor="mesh-hostname"
                            error={s.error('meshHostname')}
                        >
                            <Input id="mesh-hostname" autoComplete="off" placeholder={t("The server's hostname")} {...b.text('meshHostname')} />
                        </Field>
                        {!netbird && (
                            <Field
                                label={
                                    <>
                                        {t('Tags')} <Optional />
                                    </>
                                }
                                htmlFor="mesh-tags"
                                error={s.error('meshTags')}
                            >
                                <Input id="mesh-tags" autoComplete="off" placeholder="cipi, prod" {...b.text('meshTags')} />
                            </Field>
                        )}
                    </Fields>
                    <Field
                        label={
                            <>
                                {t('Coordination server')} <Optional />
                            </>
                        }
                        htmlFor="mesh-control"
                        error={s.error('meshControlUrl')}
                    >
                        <Input id="mesh-control" type="url" autoComplete="off" placeholder={netbird ? t('https://netbird.example.com — a self-hosted NetBird') : t('https://headscale.example.com — a Headscale')} {...b.text('meshControlUrl')} />
                    </Field>
                    <div className="grid gap-2.5">
                        <Check {...check('meshDirect')}>{t("Direct connections — also open the client's UDP port, so devices connect straight to the server instead of through a relay")}</Check>
                        <Check {...check('meshAcceptDns')}>{t("Let the network set the server's DNS")}</Check>
                        <Check {...check('meshAcceptRoutes')}>{t('Accept the routes other machines of the network advertise')}</Check>
                        {!netbird && <Check {...check('meshSsh')}>{t("Tailscale SSH — the tailnet's policy says who signs in, without the server's keys")}</Check>}
                    </div>
                </div>
            </details>
            <FormActions>
                <Button type="submit" disabled={joining}>
                    {joining ? <Spinner /> : <Link2 />} {t('Join the network')}
                </Button>
                {joining && <span className="text-sm text-muted-foreground">{t('Installing the client and signing in — a minute or two…')}</span>}
            </FormActions>
        </form>
    );
}

/** One thing the mesh can close or open: its name, its button on the same line, and a sentence under them when there is one. */
function MeshSwitch({ name, action, children }: { name: string; action: React.ReactNode; children?: React.ReactNode }) {
    return (
        <li className="grid gap-1.5 px-5 py-3">
            <div className="flex min-h-8 items-center justify-between gap-3">
                <span className="text-sm font-medium">{name}</span>
                {action}
            </div>
            {children && <p className="text-xs leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-foreground/80">{children}</p>}
        </li>
    );
}

function Mesh({ s, ask }: SectionProps) {
    const st = s.state;
    const can = s.data.canManage;
    const d = s.data.tab.zt;
    const mesh = d.mesh;
    const blocked = mesh.blocked;
    const busy = s.isBusy('lockMesh') || s.isBusy('unlockMesh');
    const reopen = (port: string, title: string, body: string, confirm: string) => (
        <Button variant="outline" size="sm" disabled={busy} onClick={() => ask({ title, body, confirm, run: () => void s.call('unlockMesh', port) })}>
            <LockOpen /> {t('Reopen')}
        </Button>
    );
    const close = (port: string, title: string, body: string, confirm: string, why: string | null) => (
        <Button variant="outline" size="sm" className="text-danger" disabled={busy || why !== null} onClick={() => ask({ title, body, confirm, danger: true, run: () => void s.call('lockMesh', port) })}>
            <Lock /> {t('Close')}
        </Button>
    );

    return (
        <Cards cols="aside">
            <Section
                title={<Title Icon={Share2}>{t('Mesh network')}</Title>}
                description={t('Tailscale or NetBird: how the people who run the server reach it — SSH, the panel, the API and the sites, on a private address only the devices of the network can route to. Cloudflare publishes the sites; the mesh is the way in for you.')}
                actions={<Badge variant={TONE[mesh.tone] ?? 'muted'}>{tServer(mesh.badge)}</Badge>}
            >
                <div className="grid gap-4">
                    {st.meshMessage && <Notice type="success">{tServer(st.meshMessage)}</Notice>}
                    {mesh.on ? (
                        <>
                            {(mesh.warnings as string[]).map((warning) => (
                                <Notice key={warning} type="warn">
                                    {tServer(warning)}
                                </Notice>
                            ))}
                            <Details>
                                <Detail label={t('Network')}>
                                    {mesh.label}
                                    {mesh.network !== '' && ` · ${mesh.network}`} {mesh.controlUrl !== '' && <span className="font-mono text-xs text-muted-foreground">{mesh.controlUrl}</span>}
                                </Detail>
                                <Detail label={t('Address')}>
                                    {/* The address and the name, each whole: the name goes under the address rather than break at a hyphen, and is cut
                                        (…, its whole in the tooltip) only where even its own line is too short for it. */}
                                    <span className="font-mono text-[0.8125rem] whitespace-nowrap">{mesh.ip || '—'}</span>
                                    {mesh.fqdn !== '' && (
                                        <>
                                            {' '}
                                            <span className="inline-block max-w-full truncate align-bottom font-mono text-[0.8125rem] text-muted-foreground" title={mesh.fqdn}>
                                                · {mesh.fqdn}
                                            </span>
                                        </>
                                    )}
                                </Detail>
                                <Detail label={t('State')}>
                                    {mesh.state} <span className="text-muted-foreground">· {t(':online of :total peers online', { online: mesh.online, total: mesh.total })}</span>
                                </Detail>
                                {mesh.key !== null && <Detail label={t('Node key')}>{tServer(mesh.key)}</Detail>}
                                <Detail label={t('SSH over the mesh')}>
                                    {/* The command on a line of its own: whole where it fits, broken where a phone has no room for it. */}
                                    {mesh.command && <span className="block font-mono text-[0.8125rem] [overflow-wrap:anywhere]">{mesh.command}</span>}
                                    {tServer(mesh.sshText)}
                                    {mesh.seen !== null && <span className="block text-xs text-muted-foreground">{tServer(mesh.seen)}</span>}
                                </Detail>
                                <Detail label="SSH 22">{mesh.lockSsh ? t('Closed to the world — from the network only') : t('Open')}</Detail>
                                <Detail label="HTTP 80/443">{mesh.lockHttp ? t('Closed to the world — the sites, the panel and the API answer on the network only') : t('Open')}</Detail>
                                {mesh.route !== null && <Detail label={t('This panel')}>{tServer(mesh.route)}</Detail>}
                            </Details>
                        </>
                    ) : can && accessOff(s.state) ? (
                        <OnTheServer command="sudo cipi zt tailscale enable --auth-key=<key>">
                            {tx('Whoever chooses the network chooses who reaches this server, and this server keeps that for its own shell. Run it there — for NetBird, `sudo cipi zt netbird enable --setup-key=<key>`:')}
                        </OnTheServer>
                    ) : can ? (
                        <JoinMesh s={s} ask={ask} />
                    ) : (
                        <p className="text-sm text-muted-foreground">{t('Off on this server. Joining a network needs Manage access to this server.')}</p>
                    )}
                </div>
            </Section>

            {mesh.on ? (
                <Section flush={can && blocked.managed} title={<Title Icon={Lock}>{t('Close the server to the world')}</Title>} description={t('Each port stays open on the network. Nothing is closed by joining.')}>
                    {!can ? (
                        <p className="text-sm text-muted-foreground">{t('Changing this needs Manage access to this server.')}</p>
                    ) : !blocked.managed ? (
                        <p className="text-sm leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-[0.92em] [&_code]:text-foreground/80">
                            {tx('This server does not say what the panel may do with its mesh: update Cipi on it (`sudo cipi self-update && sudo cipi api update`), or use :command at its shell.', { command: <code>sudo cipi zt {mesh.provider}</code> })}
                        </p>
                    ) : (
                        <>
                            <ul className="divide-y">
                                <MeshSwitch
                                    name="SSH"
                                    action={
                                        mesh.lockSsh
                                            ? reopen('ssh', t('Reopen SSH to the world?'), t('Port 22 answers every address again; fail2ban keeps watching it.'), t('Reopen SSH'))
                                            : close(
                                                  'ssh',
                                                  t('Close SSH to the world?'),
                                                  t("Port 22 will answer on the :label network only: from then on a device outside it cannot sign in, and if the server leaves the network the provider's console is the way back.", { label: mesh.label }),
                                                  t('Close SSH'),
                                                  blocked.lock_ssh,
                                              )
                                    }
                                >
                                    {!mesh.lockSsh && blocked.lock_ssh !== null ? tServer(blocked.lock_ssh) : mesh.lockSsh && d.cfLockSsh ? tx("Cloudflare's own lock holds SSH too: reopening here leaves it closed until `sudo cipi zt ssh unlock` at the server.") : null}
                                </MeshSwitch>
                                <MeshSwitch
                                    name="HTTP 80/443"
                                    action={
                                        mesh.lockHttp
                                            ? reopen('http', t('Reopen 80/443 to the world?'), t('The sites, the panel and the API answer every address again.'), t('Reopen 80/443'))
                                            : close(
                                                  'http',
                                                  t('Close 80/443 to the world?'),
                                                  t('Every site of this server, its panel and its API will answer on the :label network only — visitors from the Internet get nothing, unless the sites are published through the Cloudflare tunnel.', { label: mesh.label }),
                                                  t('Close 80/443'),
                                                  blocked.lock_http,
                                              )
                                    }
                                >
                                    {!mesh.lockHttp && blocked.lock_http !== null
                                        ? tServer(blocked.lock_http)
                                        : mesh.lockHttp && d.cfLockHttp
                                          ? tx("Cloudflare's own lock holds 80/443 too: reopening here leaves them closed until `sudo cipi zt unlock http` at the server.")
                                          : null}
                                </MeshSwitch>
                                {mesh.provider === 'tailscale' && (
                                    <MeshSwitch
                                        name="Tailscale SSH"
                                        action={
                                            mesh.providerSsh ? (
                                                <Button variant="outline" size="sm" disabled={s.isBusy('setMeshSsh')} onClick={() => void s.call('setMeshSsh', false)}>
                                                    {t('Turn off')}
                                                </Button>
                                            ) : accessOff(s.state) ? null : (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={s.isBusy('setMeshSsh')}
                                                    onClick={() =>
                                                        ask({
                                                            title: t('Turn Tailscale SSH on?'),
                                                            body: t("On the tailnet address, port 22 is then answered by Tailscale: who signs in, and as which user, is decided by the tailnet's policy — not by the keys on this server."),
                                                            confirm: t('Turn on'),
                                                            run: () => void s.call('setMeshSsh', true),
                                                        })
                                                    }
                                                >
                                                    {t('Turn on')}
                                                </Button>
                                            )
                                        }
                                    >
                                        {mesh.providerSsh ? t("On: the tailnet's policy says who signs in. With it on, SSH is closed to the world at the server's shell, not from here.") : t("Off: SSH over the network is OpenSSH, with the server's keys.")}
                                        {!mesh.providerSsh && accessOff(s.state) && <> {tx('Turned on at the shell of the server: `sudo cipi zt tailscale ssh enable`.')}</>}
                                    </MeshSwitch>
                                )}
                            </ul>
                            <div className="grid gap-1.5 border-t px-5 py-4">
                                <div>
                                    <Button
                                        variant="outline"
                                        className="text-danger"
                                        disabled={s.isBusy('leaveMesh') || blocked.leave !== null}
                                        onClick={() =>
                                            ask({
                                                title: t('Leave the :label network?', { label: mesh.label }),
                                                body: t("What its locks closed is reopened to the world first, then the client is removed from the server. The machine stays listed in the provider's console until it is deleted there."),
                                                confirm: t('Leave the network'),
                                                danger: true,
                                                run: () => void s.call('leaveMesh'),
                                            })
                                        }
                                    >
                                        <Unlink /> {t('Leave the network')}
                                    </Button>
                                </div>
                                {blocked.leave !== null && <p className="text-xs leading-relaxed text-muted-foreground">{tServer(blocked.leave)}</p>}
                            </div>
                        </>
                    )}
                </Section>
            ) : (
                <Section title={t('In three steps')} description={t('Nothing is closed until you say so.')}>
                    <div className="grid gap-3 text-sm leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-[0.92em] [&_code]:text-foreground/80">
                        <ol className="grid list-decimal gap-2 pl-5">
                            <li>{tx('**Join.** The server installs the client, signs in with the key and lets the network through its firewall. Nothing is closed.')}</li>
                            <li>{tx("**Sign in once over it.** From a device of the network, `ssh cipi@<the server's address on it>`: that login is the proof the way in works.")}</li>
                            <li>{tx('**Close what you want.** SSH, then 80/443 if the sites are private or come through Cloudflare — each with its own button, each reopened the same way.')}</li>
                        </ol>
                        <p className="text-xs">{tx("One mesh per server; Cloudflare Tunnel may be on beside it. The same at the server's shell: `sudo cipi zt tailscale`, `sudo cipi zt netbird`.")}</p>
                    </div>
                </Section>
            )}
        </Cards>
    );
}

function Hostnames({ s }: SectionProps) {
    const d = s.data.tab.zt;
    const rows: { name: string; note: string; domains: string; access: string; more: string; tokens: string; after: string }[] = d.hostnames ?? [];
    const wraps = 'whitespace-normal [overflow-wrap:anywhere]';

    return (
        <Section flush title={t('Hostnames')} description={t('What the tunnel serves and who may open it.')}>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('App')}</TableHead>
                        <TableHead className="hidden @xl:table-cell">{t('Domains')}</TableHead>
                        <TableHead className="hidden @2xl:table-cell">{t('Access')}</TableHead>
                        <TableHead className="hidden @3xl:table-cell">{t('Service tokens')}</TableHead>
                        <TableHead className="hidden @[54rem]:table-cell">{t('After deploy')}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {rows.length === 0 && (
                        <TableRow>
                            <TableCell colSpan={5} className="py-8 text-center text-sm text-muted-foreground">
                                {t('Nothing is on the tunnel yet.')}
                            </TableCell>
                        </TableRow>
                    )}
                    {rows.map((row, i) => {
                        const access = (
                            <>
                                {tServer(row.access)}
                                {row.more !== '' && <span className="block text-xs text-muted-foreground">{tServer(row.more)}</span>}
                            </>
                        );
                        const domains = row.domains.split(', ');

                        return (
                            <TableRow key={`${row.name}-${i}`}>
                                <TableCell className="align-top">
                                    <span className="font-medium">{row.name}</span>
                                    {row.note !== '' && <span className="block text-xs text-muted-foreground">{tServer(row.note)}</span>}
                                    {/* What has no column at this width goes under the name, the address first. */}
                                    <span className={`mt-0.5 block font-mono text-xs text-muted-foreground @xl:hidden ${wraps}`}>{row.domains}</span>
                                    <span className={`mt-0.5 block text-xs text-muted-foreground @2xl:hidden ${wraps}`}>{access}</span>
                                </TableCell>
                                {/* A name to a line, never cut: an address is read whole. */}
                                <TableCell className="hidden align-top font-mono text-[0.8125rem] @xl:table-cell">
                                    {domains.map((domain) => (
                                        <span key={domain} className="block">
                                            {domain}
                                        </span>
                                    ))}
                                </TableCell>
                                <TableCell className="hidden align-top text-sm whitespace-normal @2xl:table-cell">{access}</TableCell>
                                <TableCell className="hidden align-top text-sm whitespace-normal @3xl:table-cell">{row.tokens}</TableCell>
                                <TableCell className="hidden min-w-28 align-top text-sm whitespace-normal @[54rem]:table-cell">{row.after !== '' ? tServer(row.after) : ''}</TableCell>
                            </TableRow>
                        );
                    })}
                </TableBody>
            </Table>
            {(d.missing as string[]).length > 0 && (
                <p className="border-t px-5 py-3 text-xs leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-foreground/80">
                    {tx('Not on the tunnel: :apps — `sudo cipi zt hostname add <app>`, or everything at once with `sudo cipi zt lockdown`.', { apps: (d.missing as string[]).join(', ') })}
                </p>
            )}
        </Section>
    );
}

/** Server → Zero Trust: Cloudflare's tunnel as the server reports it, and the mesh network the panel can join it to. */
export function ZeroTrust(props: SectionProps) {
    const d = props.s.data.tab.zt;
    if (!d) {
        return null;
    }
    if (d.legacy) {
        return (
            <div className="grid gap-4">
                <Section
                    title={<Title Icon={Cloud}>Cloudflare Zero Trust</Title>}
                    description={tx('Status only — every change stays with the operator on the CLI (`sudo cipi zt`).')}
                    actions={<Badge variant={d.enabled ? 'success' : 'muted'}>{d.enabled ? t('Enabled') : t('Disabled')}</Badge>}
                >
                    <Details>
                        {(d.facts as [string, string][]).map(([label, value]) => (
                            <Detail key={label} label={t(label)}>
                                {tServer(value)}
                            </Detail>
                        ))}
                    </Details>
                </Section>
                {d.raw && <Terminal lines={d.raw} title="cipi zt status" />}
            </div>
        );
    }

    return (
        <div className="grid gap-4">
            <Tunnel {...props} />
            {d.mesh === null ? (
                <Notice type="info">
                    {tx('A mesh network — Tailscale or NetBird — reaches the server on a private address, so SSH and the panel need not be open to the Internet. Joining one from here needs an up-to-date Cipi on this server: `sudo cipi self-update && sudo cipi api update`.')}
                </Notice>
            ) : (
                <Mesh {...props} />
            )}
            {d.enabled && <Hostnames {...props} />}
        </div>
    );
}
