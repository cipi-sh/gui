import { ShieldCheck } from 'lucide-react';

import { Field, FormActions } from '@/components/field';
import { Notice } from '@/components/notice';
import { accessOff, OnTheServer, ServerCommand } from '@/components/on-the-server';
import { Cards, Section, TableActions } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { t } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import { SshPortCard, sixHas } from './six-cards';
import type { SectionProps } from './types';

/** Server → SSH: the keys that may sign in as the cipi user. */
export function Ssh({ s, ask }: SectionProps) {
    const st = s.state;
    const can = s.data.canManage;
    const keys: any[] = st.sshKeys ?? [];

    return (
        <div className="grid gap-4">
        <Cards cols="aside">
            <Section flush title={t('Authorized keys — cipi user')} description={tx('App users have their own SSH access (`sudo cipi ssh apps`).')}>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="hidden w-10 @xl:table-cell">#</TableHead>
                            <TableHead className="@max-xl:pl-5">{t('Key')}</TableHead>
                            <TableHead className="hidden @2xl:@max-3xl:table-cell @[54rem]:table-cell">{t('Fingerprint')}</TableHead>
                            <TableHead className="text-right">{t('Actions')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {keys.length === 0 ? (
                            <TableRow>
                                <TableCell colSpan={4} className="py-8 text-center text-sm text-muted-foreground">
                                    {t('No keys.')}
                                </TableCell>
                            </TableRow>
                        ) : (
                            keys.map((key) => (
                                <TableRow key={key.id}>
                                    <TableCell className="hidden text-muted-foreground num @xl:table-cell">{key.id}</TableCell>
                                    <TableCell className="@max-xl:pl-5">
                                        <p className="text-sm font-medium">{key.comment || '—'}</p>
                                        <p className="font-mono text-xs text-muted-foreground">{key.type}</p>
                                        <p className="mt-0.5 font-mono text-xs whitespace-normal text-muted-foreground [overflow-wrap:anywhere] @2xl:@max-3xl:hidden @[54rem]:hidden">{key.fingerprint}</p>
                                    </TableCell>
                                    <TableCell className="hidden @2xl:@max-3xl:table-cell @[54rem]:table-cell">
                                        {/* Whole, on two lines where one is too short: a fingerprint cut short cannot be compared. */}
                                        <span className="block font-mono text-xs whitespace-normal [overflow-wrap:anywhere]">{key.fingerprint}</span>
                                    </TableCell>
                                    <TableCell>
                                        {key.current_session ? (
                                            <div className="flex justify-end">
                                                <Badge variant="brand" title={t('Used by the current SSH session — cannot be removed from here')}>
                                                    {t('In use')}
                                                </Badge>
                                            </div>
                                        ) : (
                                            can && (
                                                <TableActions>
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        className="text-danger"
                                                        onClick={() => ask({ title: t('Remove the key :name?', { name: key.comment || `#${key.id}` }), confirm: t('Remove'), danger: true, run: () => void s.call('removeSshKey', Number(key.id)) })}
                                                    >
                                                        {t('Remove')}
                                                    </Button>
                                                </TableActions>
                                            )
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </Section>

            <Section title={t('Add a key')}>
                {can && accessOff(st) ? (
                    <OnTheServer command="sudo cipi ssh add 'ssh-ed25519 AAAA… you@laptop'" />
                ) : can ? (
                    <form
                        className="grid gap-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('addSshKey');
                        }}
                    >
                        <Field error={s.error('sshKey')}>
                            <Textarea rows={5} className="font-mono text-[0.8125rem] break-all" value={st.sshKey ?? ''} onChange={(e) => s.set('sshKey', e.target.value)} placeholder="ssh-ed25519 AAAA… you@laptop" aria-label={t('Public key')} spellCheck={false} />
                        </Field>
                        <FormActions>
                            <Button type="submit" disabled={s.isBusy('addSshKey')}>
                                {t('Add key')}
                            </Button>
                        </FormActions>
                    </form>
                ) : (
                    <p className="text-sm text-muted-foreground">{t('Adding keys needs Manage access to this server.')}</p>
                )}
            </Section>
        </Cards>
            {sixHas(s, 'sshport') && <SshPortCard s={s} ask={ask} />}
        </div>
    );
}

/** What the panel may do to the server itself: the switch as the server has it, and the command that changes it. */
function PanelAccess({ s }: { s: SectionProps['s'] }) {
    const said = s.state.accessCommands;
    if (!said?.supported) {
        return null;
    }

    return (
        <Section
            title={t('What this panel may do to the server')}
            description={t('Add an SSH key, send apps to another server, join a mesh network, change where backups go, let an address into the API: each is a way in that stays after the panel is closed.')}
            actions={<Badge variant={said.enabled ? 'medium' : 'success'}>{said.enabled ? t('Allowed') : t('Off')}</Badge>}
        >
            <div className="grid gap-3">
                <p className="text-sm leading-relaxed text-muted-foreground">
                    {!said.enabled
                        ? t('Off: whoever takes over this panel, or its token, cannot make themselves a way into the server. Those commands are run at its shell.')
                        : said.chosen
                          ? t('Allowed: whoever takes over this panel, or a token with those abilities, can take the server. Turn it off unless you use them from here.')
                          : t('Allowed because it was before the last update: nobody has chosen it. Turn it off unless you use them from here — or on, to keep it and end this notice.')}
                </p>
                <div className="grid gap-1.5">
                    <p className="text-xs text-muted-foreground">{t('Changed at the shell of the server only:')}</p>
                    <ServerCommand command={`sudo cipi api access-commands ${said.enabled ? 'off' : 'on'}`} />
                </div>
            </div>
        </Section>
    );
}

/** Server → API access: who may call /api and /mcp on this server. */
export function ApiAccess({ s, ask }: SectionProps) {
    const st = s.state;
    const can = s.data.canManage;
    const list = st.ipWhitelist ?? {};
    const entries: string[] = Array.isArray(list.entries) ? list.entries : [];
    const mine = list.client_ip ?? null;
    // From everyone to a list is stricter: the panel's to do. An address let into a list is not.
    const closed = accessOff(st) && !list.allow_all;

    return (
        <div className="grid gap-4">
        <Cards cols="aside">
            <Section
                flush
                title={
                    <span className="flex items-center gap-2">
                        <ShieldCheck className="size-4 shrink-0 text-muted-foreground" />
                        {t('API IP whitelist')}
                    </span>
                }
                description={tx('Who may call `/api` and `/mcp` on this server.')}
                actions={<Badge variant={list.allow_all ? 'medium' : 'success'}>{list.allow_all ? t('Open to any IP') : t('Restricted')}</Badge>}
            >
                {mine && (
                    <div className="border-b p-5">
                        <Notice type="info">{tx('This panel calls the API from :ip. Cipi refuses to drop it — you cannot lock yourself out from here.', { ip: <code>{mine}</code> })}</Notice>
                    </div>
                )}
                <ul className="divide-y">
                    {entries.length === 0 ? (
                        <li className="px-5 py-3 text-sm text-muted-foreground">{t('No entries.')}</li>
                    ) : (
                        entries.map((entry) => (
                            <li key={entry} className="flex min-h-12 items-center justify-between gap-3 px-5 py-1.5">
                                <span className="flex min-w-0 items-center gap-2 font-mono text-[0.8125rem]">
                                    <span className="truncate">{entry}</span>
                                    {mine === entry && (
                                        <Badge variant="brand" className="font-sans">
                                            {t('this panel')}
                                        </Badge>
                                    )}
                                </span>
                                {can && entry !== '*' && mine !== entry && (
                                    <TableActions>
                                        <Button variant="ghost" size="sm" className="text-danger" onClick={() => ask({ title: t('Remove :entry?', { entry }), confirm: t('Remove'), danger: true, run: () => void s.call('removeIpWhitelistEntry', entry) })}>
                                            {t('Remove')}
                                        </Button>
                                    </TableActions>
                                )}
                            </li>
                        ))
                    )}
                </ul>
            </Section>

            <Section title={t('Allow an address')}>
                <div className="grid gap-3">
                    {can && closed ? (
                        <OnTheServer command="sudo cipi api ip-whitelist add <address>" />
                    ) : can ? (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                void s.call('addIpWhitelistEntry');
                            }}
                        >
                            <Field error={s.error('ipWhitelistEntry')}>
                                <div className="flex gap-2">
                                    <Input className="font-mono" value={st.ipWhitelistEntry ?? ''} onChange={(e) => s.set('ipWhitelistEntry', e.target.value)} placeholder={t('203.0.113.10 or 10.0.0.0/8')} aria-label={t('IP or CIDR')} />
                                    <Button type="submit" className="shrink-0" disabled={s.isBusy('addIpWhitelistEntry')}>
                                        {t('Add')}
                                    </Button>
                                </div>
                            </Field>
                        </form>
                    ) : (
                        <p className="text-sm text-muted-foreground">{t('Changing the whitelist needs Manage access to this server.')}</p>
                    )}
                    {can && accessOff(st) && list.allow_all && (
                        <p className="text-xs leading-relaxed text-muted-foreground">{tx('The first address closes the API to the others. The next ones are added at the shell of the server: `sudo cipi api ip-whitelist add`.')}</p>
                    )}
                    {can && !closed && entries.length > 0 && !list.allow_all && (
                        <FormActions>
                            <Button variant="outline" onClick={() => ask({ title: t('Allow every client IP to call the API?'), confirm: t('Allow all IPs'), run: () => void s.call('allowAllIpWhitelist') })}>
                                {t('Allow all IPs')}
                            </Button>
                        </FormActions>
                    )}
                    <p className="text-xs leading-relaxed text-muted-foreground">{tx('Stored in :file.', { file: <code>{list.file ?? '/etc/cipi/api-ip-whitelist'}</code> })}</p>
                </div>
            </Section>
        </Cards>
            <PanelAccess s={s} />
        </div>
    );
}
