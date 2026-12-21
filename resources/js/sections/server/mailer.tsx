import { AtSign, Download, Globe, Inbox, KeyRound, ListChecks, Lock, Mail, Plus, Power, RefreshCw, Send, Server, ShieldCheck, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';

import { Detail, Details, NativeSelect } from '@/components/details';
import { Field, FieldActions, Fields, FormActions, Optional } from '@/components/field';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Cards, Section, TableActions } from '@/components/page';
import { RowActions } from '@/components/row-actions';
import { AddLine, Chips, DnsRecords, SixGate, SixSaid, SlotError, Tile, Title } from '@/components/six';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ago, bytes, dateTime, number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import type { SectionProps } from './types';

const CHECK_TONE: Record<string, 'success' | 'medium' | 'high' | 'muted'> = { ok: 'success', warn: 'medium', fail: 'high', skip: 'muted' };

/** Can this server deliver mail: port 25, its name, reverse DNS, a certificate, blocklists — and what to do when not. */
function Readiness({ s, auto = false }: SectionProps & { auto?: boolean }) {
    const check = s.state.six.mailCheck;
    const failed = Boolean(s.state.sixErrors?.mailCheck);
    const checking = s.isBusy('opRead') && !check;

    // Before installing, the section asks once it shows: the check asks the DNS and tries port 25,
    // seconds the section is not kept waiting for — and a click elsewhere lets it go.
    useEffect(() => {
        if (auto && !check && !failed) {
            void s.load('opRead', 'mailCheck', 'mailer.check');
        }
    }, []);

    return (
        <Section
            title={<Title Icon={ListChecks}>{t('Can this server send mail?')}</Title>}
            description={t('What the big mailboxes look at before they accept a message from a server.')}
            actions={
                <Button variant="outline" disabled={s.isBusy('opRead')} onClick={() => void s.call('opRead', 'mailCheck', 'mailer.check')}>
                    <RefreshCw /> {check ? t('Check again') : t('Check')}
                </Button>
            }
        >
            <SlotError s={s} slot="mailCheck" />
            {!check && checking ? (
                <div aria-busy="true" className="grid gap-2">
                    <Skeleton className="h-10" />
                    <Skeleton className="h-10" />
                    <p className="text-sm text-muted-foreground">{t('Checking: the DNS, the reverse DNS, the blocklists and port 25 — a few seconds.')}</p>
                </div>
            ) : !check ? (
                <p className="text-sm text-muted-foreground">{t('Not checked yet: it asks the DNS and tries port 25, a few seconds.')}</p>
            ) : (
                <ul className="divide-y border">
                    {(check.server ?? []).map((row: Record<string, any>) => (
                        <li key={row.id} className="grid gap-1 px-3 py-2.5">
                            <span className="flex flex-wrap items-center gap-2 text-sm">
                                <Badge variant={CHECK_TONE[row.status] ?? 'muted'}>{row.status === 'ok' ? t('ok') : row.status === 'warn' ? t('to look at') : row.status === 'fail' ? t('fails') : t('not yet')}</Badge>
                                <span className="font-medium">{t(row.title)}</span>
                                <span className="text-xs text-muted-foreground [overflow-wrap:anywhere]">{row.detail}</span>
                            </span>
                            {row.fix && <span className="text-xs text-warning">{row.fix}</span>}
                        </li>
                    ))}
                </ul>
            )}
            {check && !check.ready && <p className="mt-3 text-xs leading-relaxed text-muted-foreground">{tx('Port 25 closed by the provider is common (AWS, Vultr, IONOS block it by default): a relay — an SMTP service that delivers for you — gets around it, below once installed.')}</p>}
        </Section>
    );
}

function Install({ s, ask }: SectionProps) {
    const [hostname, setHostname] = useState('');
    const [port, setPort] = useState('587');
    const [implicit, setImplicit] = useState('');
    const can = Boolean(s.data.canManage);

    return (
        <Section title={<Title Icon={Mail}>{t('Cipi Mailer')}</Title>} description={t('Authenticated SMTP on this server for your own domains: the apps — of this server or any other — sign in and send, every message signed with DKIM, each domain and user with a daily limit. Postfix, OpenDKIM and fail2ban, set up for you.')}>
            {can ? (
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        ask({ title: t('Install Cipi Mailer as :h?', { h: hostname }), body: t('Postfix and OpenDKIM are installed, the sending port is opened in the firewall, and fail2ban watches the sign-ins. Nothing is sent until a domain and a user exist.'), confirm: t('Install'), run: () => void s.call('op', 'mailer.install', { hostname, port: Number(port), ...(implicit ? { implicit: Number(implicit) } : {}) }) });
                    }}
                >
                    <Fields cols="@xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]">
                        <Field label={t('Its name')} htmlFor="mail-hostname" hint={t('A name pointing to this server: also its reverse DNS.')}>
                            <Input id="mail-hostname" className="font-mono" placeholder="mail.example.com" autoComplete="off" spellCheck={false} value={hostname} onChange={(e) => setHostname(e.target.value.toLowerCase())} />
                        </Field>
                        <Field label={t('Sign-in port')} htmlFor="mail-port" hint={t('587, or another if the clients’ network blocks it.')}>
                            <Input id="mail-port" type="number" min={1} max={65535} value={port} onChange={(e) => setPort(e.target.value)} />
                        </Field>
                        <Field
                            label={
                                <>
                                    {t('TLS port')} <Optional />
                                </>
                            }
                            htmlFor="mail-implicit"
                            hint={t('465: TLS from the first byte.')}
                        >
                            <Input id="mail-implicit" type="number" min={1} max={65535} placeholder="465" value={implicit} onChange={(e) => setImplicit(e.target.value)} />
                        </Field>
                    </Fields>
                    <FormActions>
                        <Button type="submit" disabled={!/^[a-z0-9.-]+\.[a-z]{2,}$/.test(hostname) || Boolean(s.state.jobRunning)}>
                            <Download /> {t('Install')}
                        </Button>
                    </FormActions>
                </form>
            ) : (
                <p className="text-sm text-muted-foreground">{t('Not installed. Installing it needs the Manage level on this server.')}</p>
            )}
        </Section>
    );
}

function Service({ s, ask }: SectionProps) {
    const ml = s.state.six.mailer;
    const can = Boolean(s.data.canManage);
    const [port, setPort] = useState(String(ml.port ?? 587));
    const [implicit, setImplicit] = useState(ml.implicit ? String(ml.implicit) : '');
    const [access, setAccess] = useState<string[]>(ml.access ?? []);
    const accessChanged = JSON.stringify(access) !== JSON.stringify(ml.access ?? []);

    return (
        <Section title={<Title Icon={Server}>{t('The service')}</Title>} description={t('Where the apps sign in, and who may reach it.')} actions={<Badge variant={ml.enabled && ml.running ? 'success' : ml.enabled ? 'high' : 'muted'}>{ml.enabled ? (ml.running ? t('On') : t('Postfix stopped')) : t('Off')}</Badge>}>
            <div className="grid gap-5">
                <Details>
                    <Detail label={t('Host')} mono>
                        {ml.hostname}
                    </Detail>
                    <Detail label={t('Ports')}>{`${ml.port} (STARTTLS)${ml.implicit ? `, ${ml.implicit} (TLS)` : ''}`}</Detail>
                    <Detail label={t('Out')}>{ml.relay ? t('through :h', { h: `${ml.relay.host}:${ml.relay.port}` }) : t('from this server, to port 25 of the recipients')}</Detail>
                    <Detail label={t('Since')}>{ml.since ? ago(ml.since) : '—'}</Detail>
                </Details>
                {can && (
                    <>
                        <Fields cols="grid-cols-2 @2xl:grid-cols-[9rem_9rem_auto]">
                            <Field label={t('Sign-in port')} htmlFor="mail-port-edit">
                                <Input id="mail-port-edit" type="number" value={port} onChange={(e) => setPort(e.target.value)} />
                            </Field>
                            <Field
                                label={
                                    <>
                                        {t('TLS port')} <Optional />
                                    </>
                                }
                                htmlFor="mail-implicit-edit"
                            >
                                <Input id="mail-implicit-edit" type="number" value={implicit} onChange={(e) => setImplicit(e.target.value)} />
                            </Field>
                            <FieldActions>
                                <Button variant="outline" disabled={s.isBusy('op') || (port === String(ml.port) && implicit === (ml.implicit ? String(ml.implicit) : ''))} onClick={() => void s.call('op', 'mailer.port', { port: Number(port), ...(implicit ? { implicit: Number(implicit) } : {}) })}>
                                    {t('Change the ports')}
                                </Button>
                            </FieldActions>
                        </Fields>
                        <div className="grid gap-2">
                            <p className="text-sm leading-[1.2] font-medium">{t('Who may connect')}</p>
                            <Chips items={access} empty={t('Everyone — a user and password are still needed.')} onRemove={(item) => setAccess((now) => now.filter((x) => x !== item))} />
                            <AddLine id="mail-access" label={t('An address or network')} placeholder="10.0.0.0/24  203.0.113.50" onAdd={(values) => setAccess((now) => [...new Set([...now, ...values])])} />
                            {accessChanged && (
                                <div>
                                    <Button variant="outline" disabled={s.isBusy('op')} onClick={() => void s.call('op', access.length > 0 ? 'mailer.access' : 'mailer.access.open', access.length > 0 ? { addresses: access } : {})}>
                                        {t('Save who may connect')}
                                    </Button>
                                </div>
                            )}
                        </div>
                        <FormActions className="border-t pt-4">
                            <Button variant="outline" disabled={Boolean(s.state.jobRunning)} onClick={() => void s.call('op', 'mailer.tls')}>
                                <Lock /> {t('Get a certificate')}
                            </Button>
                            <Button variant="outline" className={ml.enabled ? 'text-danger' : ''} disabled={s.isBusy('op')} onClick={() => ask({ title: ml.enabled ? t('Turn Cipi Mailer off?') : t('Turn Cipi Mailer on?'), body: ml.enabled ? t('Nothing is accepted: the apps get an error when they send. What is queued waits.') : t('The apps can send again.'), confirm: ml.enabled ? t('Turn off') : t('Turn on'), danger: ml.enabled, run: () => void s.call('op', 'mailer.power', { enabled: !ml.enabled }) })}>
                                <Power /> {ml.enabled ? t('Turn off') : t('Turn on')}
                            </Button>
                        </FormActions>
                    </>
                )}
            </div>
        </Section>
    );
}

/** A relay: when port 25 is closed, a provider's SMTP delivers. Its password goes to the server as the argument of one call, and the field is emptied. */
function Relay({ s, ask }: SectionProps) {
    const ml = s.state.six.mailer;
    const can = Boolean(s.data.canManage);
    const [host, setHost] = useState('');
    const [port, setPort] = useState('587');
    const [user, setUser] = useState('');
    const [password, setPassword] = useState('');

    return (
        <Section title={<Title Icon={Send}>{t('Relay')}</Title>} description={t('When this server cannot deliver itself — port 25 closed, a new address with no reputation — mail leaves through a provider’s SMTP: Amazon SES, Brevo, Mailgun, Postmark.')} actions={<Badge variant={ml.relay ? 'success' : 'muted'}>{ml.relay ? t('On') : t('Off')}</Badge>}>
            {ml.relay ? (
                <div className="grid gap-4">
                    <Details>
                        <Detail label={t('Through')} mono>{`${ml.relay.host}:${ml.relay.port}`}</Detail>
                        <Detail label={t('As')} mono>
                            {ml.relay.user || '—'}
                        </Detail>
                    </Details>
                    {can && (
                        <div>
                            <Button variant="outline" disabled={s.isBusy('op')} onClick={() => ask({ title: t('Stop using the relay?'), body: t('Mail leaves from this server again, to port 25 of the recipients.'), confirm: t('Stop'), run: () => void s.call('op', 'mailer.relay.off') })}>
                                {t('Stop using it')}
                            </Button>
                        </div>
                    )}
                </div>
            ) : can ? (
                <form
                    className="grid gap-4"
                    autoComplete="off"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const secret = password;
                        setPassword('');
                        void s.call('op', 'mailer.relay', { host: host.trim(), port: Number(port), user: user.trim(), password: secret });
                    }}
                >
                    <Fields cols="grid-cols-[minmax(0,1fr)_6rem]">
                        <Field label={t('Host')} htmlFor="relay-host">
                            <Input id="relay-host" className="font-mono" placeholder="email-smtp.eu-west-1.amazonaws.com" autoComplete="off" spellCheck={false} value={host} onChange={(e) => setHost(e.target.value)} />
                        </Field>
                        <Field label={t('Port')} htmlFor="relay-port">
                            <Input id="relay-port" type="number" value={port} onChange={(e) => setPort(e.target.value)} />
                        </Field>
                    </Fields>
                    <Fields cols="@xl:grid-cols-2">
                        <Field label={t('User')} htmlFor="relay-user">
                            <Input id="relay-user" className="font-mono" autoComplete="off" spellCheck={false} value={user} onChange={(e) => setUser(e.target.value)} />
                        </Field>
                        <Field label={t('Password')} htmlFor="relay-password" hint={t('Sent to the server once, kept by Postfix for root only, never shown again.')}>
                            <Input id="relay-password" type="password" autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} />
                        </Field>
                    </Fields>
                    <FormActions>
                        <Button type="submit" variant="outline" disabled={!host.trim() || !password || s.isBusy('op')}>
                            {t('Send through it')}
                        </Button>
                    </FormActions>
                </form>
            ) : (
                <p className="text-sm text-muted-foreground">{t('Off: mail leaves from this server.')}</p>
            )}
        </Section>
    );
}

function Domains({ s, ask }: SectionProps) {
    const rows: Record<string, any>[] = s.state.six.domains?.domains ?? [];
    const can = Boolean(s.data.canManage);
    const [domain, setDomain] = useState('');
    const [limit, setLimit] = useState('500');
    const [open, setOpen] = useState<string | null>(null);
    const [limitOf, setLimitOf] = useState<{ domain: string; limit: string } | null>(null);
    const shown = s.state.six.mailDomain;

    return (
        <Section flush title={<Title Icon={Globe}>{t('Domains')}</Title>} description={t('Mail from a domain is signed with its DKIM key; its DNS says this server may send for it.')}>
            <SlotError s={s} slot="domains" />
            {rows.length === 0 ? (
                <p className="px-5 pt-4 text-sm text-muted-foreground">{t('None yet: add the first one below.')}</p>
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Domain')}</TableHead>
                            <TableHead className="hidden @2xl:table-cell">{t('Users')}</TableHead>
                            <TableHead className="hidden text-right @xl:table-cell">{t('Today')}</TableHead>
                            <TableHead className="text-right">{t('Actions')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow key={row.domain}>
                                <TableCell className="align-top">
                                    <span className="font-mono text-[0.8125rem] leading-5 font-medium">{row.domain}</span>
                                    <span className="block text-xs text-muted-foreground">{row.limit ? t('DKIM :sel · :sent of :limit today', { sel: row.selector, sent: number(row.sent_today), limit: number(row.limit) }) : t('DKIM :sel · :sent today, no limit', { sel: row.selector, sent: number(row.sent_today) })}</span>
                                </TableCell>
                                <TableCell className="hidden align-top text-sm leading-5 @2xl:table-cell">{(row.users ?? []).length === 0 ? <span className="text-muted-foreground">{t('none')}</span> : tn(row.users.length, ':count user', ':count users')}</TableCell>
                                <TableCell className="hidden text-right align-top text-sm leading-5 num @xl:table-cell">
                                    {number(row.sent_today)}
                                    {row.limit > 0 && <span className="block text-xs text-muted-foreground">{`${Math.round((row.sent_today / row.limit) * 100)}%`}</span>}
                                </TableCell>
                                <TableCell className="align-top [&>div]:-mt-1.5">
                                    <RowActions
                                        name={row.domain}
                                        from="md"
                                        actions={[
                                            {
                                                key: 'dns',
                                                label: t('DNS'),
                                                icon: Globe,
                                                run: () => {
                                                    setOpen(row.domain);
                                                    void s.call('opRead', 'mailDomain', 'mailer.domain.show', { domain: row.domain });
                                                },
                                            },
                                            ...(can
                                                ? [
                                                      { key: 'limit', label: t('Daily limit'), more: true, run: () => setLimitOf({ domain: row.domain, limit: String(row.limit) }) },
                                                      { key: 'rotate', label: t('New DKIM key'), icon: KeyRound, more: true, run: () => ask({ title: t('A new DKIM key for :d?', { d: row.domain }), body: t('The new key signs from now on: put its record in the DNS. The old one stays published so mail already sent still checks.'), confirm: t('Make it'), run: () => void s.call('op', 'mailer.domain.rotate', { domain: row.domain }) }) },
                                                      { key: 'remove', label: t('Remove…'), icon: Trash2, danger: true, more: true, run: () => ask({ title: t('Remove :d and its users?', { d: row.domain }), body: t('Its users can no longer sign in, and its DKIM key is deleted.'), confirm: t('Remove'), danger: true, run: () => void s.call('op', 'mailer.domain.remove', { domain: row.domain }) }) },
                                                  ]
                                                : []),
                                        ]}
                                    />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
            {can && (
                <form
                    className={cn('p-5', rows.length > 0 && 'border-t')}
                    onSubmit={(e) => {
                        e.preventDefault();
                        void s.call('op', 'mailer.domain.add', { domain: domain.trim().toLowerCase(), limit: Number(limit) || 0 });
                        setDomain('');
                    }}
                >
                    <Fields cols="grid-cols-[minmax(0,1fr)_7rem]">
                        <Field label={t('Add a domain')} htmlFor="mail-domain">
                            <Input id="mail-domain" className="font-mono" placeholder="example.com" autoComplete="off" spellCheck={false} value={domain} onChange={(e) => setDomain(e.target.value)} />
                        </Field>
                        <Field label={t('A day at most')} htmlFor="mail-domain-limit">
                            <Input id="mail-domain-limit" type="number" min={0} value={limit} onChange={(e) => setLimit(e.target.value)} />
                        </Field>
                    </Fields>
                    <div className="mt-3 flex flex-wrap items-center gap-3">
                        <Button type="submit" variant="outline" disabled={!/^[a-z0-9.-]+\.[a-z]{2,}$/i.test(domain.trim()) || s.isBusy('op')}>
                            <Plus /> {t('Add')}
                        </Button>
                        <span className="text-xs text-muted-foreground">{t('Its DNS records and a first user are shown once.')}</span>
                    </div>
                </form>
            )}
            {open && (
                <Modal title={t('DNS of :d', { d: open })} subtitle={t('What its DNS must say for mail from it to be trusted — as the server found it now.')} size="lg" onClose={() => setOpen(null)}>
                    <ModalBody>{shown && shown.domain === open ? <DnsRecords records={shown.records ?? []} /> : <SlotError s={s} slot="mailDomain" />}</ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => void s.call('opRead', 'mailDomain', 'mailer.domain.show', { domain: open })}>
                            <RefreshCw /> {t('Check again')}
                        </Button>
                        <Button onClick={() => setOpen(null)}>{t('Close')}</Button>
                    </ModalFooter>
                </Modal>
            )}
            {limitOf && (
                <Modal title={t('Daily limit of :d', { d: limitOf.domain })} onClose={() => setLimitOf(null)}>
                    <ModalBody>
                        <Field label={t('Messages a day at most')} htmlFor="mail-limit-edit" hint={t('0: no limit. Past it, a message is refused with a temporary error and tried again tomorrow by the app.')}>
                            <Input id="mail-limit-edit" type="number" min={0} className="max-w-40" value={limitOf.limit} onChange={(e) => setLimitOf({ ...limitOf, limit: e.target.value })} />
                        </Field>
                    </ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => setLimitOf(null)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            onClick={() => {
                                void s.call('op', 'mailer.domain.limit', { domain: limitOf.domain, limit: Number(limitOf.limit) || 0 });
                                setLimitOf(null);
                            }}
                        >
                            {t('Save')}
                        </Button>
                    </ModalFooter>
                </Modal>
            )}
        </Section>
    );
}

function Users({ s, ask }: SectionProps) {
    const rows: Record<string, any>[] = s.state.six.users?.users ?? [];
    const domains: string[] = (s.state.six.domains?.domains ?? []).map((d: Record<string, any>) => d.domain);
    const can = Boolean(s.data.canManage);
    const [local, setLocal] = useState('');
    const [domain, setDomain] = useState(domains[0] ?? '');

    return (
        <Section flush title={<Title Icon={AtSign}>{t('Users')}</Title>} description={t('What an app signs in as. A password is shown once, when it is made.')}>
            {rows.length > 0 && (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('User')}</TableHead>
                            <TableHead className="hidden text-right @xl:table-cell">{t('Today')}</TableHead>
                            <TableHead className="text-right">{t('Actions')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow key={row.user}>
                                <TableCell className="align-top">
                                    <span className="font-mono text-[0.8125rem] leading-5 [overflow-wrap:anywhere]">{row.user}</span>
                                    <span className="block text-xs text-muted-foreground">{row.limit ? t(':sent of :n today', { sent: number(row.sent_today), n: number(row.limit) }) : t(':sent today, the domain’s limit', { sent: number(row.sent_today) })}</span>
                                </TableCell>
                                <TableCell className="hidden text-right align-top text-sm leading-5 num @xl:table-cell">{number(row.sent_today)}</TableCell>
                                <TableCell className="align-top [&>div]:-mt-1.5">
                                    {can && (
                                        <RowActions
                                            name={row.user}
                                            from="sm"
                                            actions={[
                                                { key: 'password', label: t('New password'), icon: KeyRound, run: () => ask({ title: t('A new password for :u?', { u: row.user }), body: t('The old one stops working at once: the apps that use it need the new one.'), confirm: t('Make it'), run: () => void s.call('op', 'mailer.user.password', { user: row.user }) }) },
                                                { key: 'remove', label: t('Remove'), icon: Trash2, danger: true, more: true, run: () => ask({ title: t('Remove :u?', { u: row.user }), body: t('It can no longer sign in.'), confirm: t('Remove'), danger: true, run: () => void s.call('op', 'mailer.user.remove', { user: row.user }) }) },
                                            ]}
                                        />
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
            {can && domains.length > 0 && (
                <form
                    className={cn('p-5', rows.length > 0 && 'border-t')}
                    onSubmit={(e) => {
                        e.preventDefault();
                        void s.call('op', 'mailer.user.add', { user: `${local.trim().toLowerCase()}@${domain}` });
                        setLocal('');
                    }}
                >
                    <Field label={t('Add a user')} htmlFor="mail-user">
                        <div className="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2">
                            <Input id="mail-user" className="font-mono" placeholder="orders" autoComplete="off" spellCheck={false} value={local} onChange={(e) => setLocal(e.target.value)} />
                            <span className="text-sm text-muted-foreground">@</span>
                            <NativeSelect aria-label={t('Domain')} value={domain} onChange={(e) => setDomain(e.target.value)}>
                                {domains.map((d) => (
                                    <option key={d} value={d}>
                                        {d}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    </Field>
                    <div className="mt-3 flex flex-wrap items-center gap-3">
                        <Button type="submit" variant="outline" disabled={!/^[a-z0-9._+-]+$/i.test(local.trim()) || s.isBusy('op')}>
                            <Plus /> {t('Add')}
                        </Button>
                        <span className="text-xs text-muted-foreground">{t('Its password is shown once.')}</span>
                    </div>
                </form>
            )}
        </Section>
    );
}

function Test({ s }: SectionProps) {
    const users: string[] = (s.state.six.users?.users ?? []).map((u: Record<string, any>) => u.user);
    const [from, setFrom] = useState(users[0] ?? '');
    const [to, setTo] = useState('');

    return (
        <Section title={<Title Icon={Send}>{t('Send a test')}</Title>} description={t('A short message through the service, as one of its users: then see it in the log, and check its headers in the mailbox.')}>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('op', 'mailer.test', { from, to: to.trim() });
                }}
            >
                <Fields cols="@xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
                    <Field label={t('From')} htmlFor="mail-test-from">
                        <NativeSelect id="mail-test-from" value={from} onChange={(e) => setFrom(e.target.value)}>
                            {users.map((u) => (
                                <option key={u} value={u}>
                                    {u}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('To')} htmlFor="mail-test-to">
                        <Input id="mail-test-to" type="email" placeholder="you@gmail.com" value={to} onChange={(e) => setTo(e.target.value)} />
                    </Field>
                    <FieldActions>
                        <Button type="submit" variant="outline" disabled={!from || !/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i.test(to.trim()) || s.isBusy('op')}>
                            <Send /> {t('Send')}
                        </Button>
                    </FieldActions>
                </Fields>
            </form>
        </Section>
    );
}

function Queue({ s, ask }: SectionProps) {
    const q = s.state.six.queue;
    const can = Boolean(s.data.canManage);
    const rows: Record<string, any>[] = q?.messages ?? [];

    return (
        <Section
            flush
            title={<Title Icon={Inbox}>{t('Waiting')}</Title>}
            description={t('Messages not delivered yet: the recipient’s server said to try later. Postfix tries again for five days.')}
            actions={
                can &&
                rows.length > 0 && (
                    <span className="flex gap-2">
                        <Button variant="outline" disabled={s.isBusy('op')} onClick={() => void s.call('op', 'mailer.queue.flush')}>
                            <RefreshCw /> {t('Try now')}
                        </Button>
                        <Button
                            variant="outline"
                            className="text-danger"
                            disabled={s.isBusy('op')}
                            onClick={() => ask({ title: tn(rows.length, 'Delete the message waiting?', 'Delete the :count messages waiting?'), body: t('None of them will be delivered, and their senders are not told.'), confirm: t('Delete all'), danger: true, run: () => void s.call('op', 'mailer.queue.clear') })}
                        >
                            <Trash2 /> {t('Delete all')}
                        </Button>
                    </span>
                )
            }
        >
            {rows.length === 0 ? (
                <p className="p-5 text-sm text-muted-foreground">{t('Nothing waits.')}</p>
            ) : (
                <ul className="divide-y">
                    {rows.map((m) => (
                        <li key={m.id} className="grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 px-5 py-3 text-sm">
                            <span className="min-w-0">
                                <span className="font-mono text-[0.8125rem] [overflow-wrap:anywhere]">{(m.to ?? []).join(', ')}</span>
                                <span className="block text-xs text-muted-foreground [overflow-wrap:anywhere]">{t('from :f · :size · :when', { f: m.from, size: bytes(m.size), when: ago(new Date(m.at * 1000)) })}</span>
                                {m.reason && <span className="block text-xs text-warning [overflow-wrap:anywhere]">{m.reason}</span>}
                            </span>
                            {can && (
                                <TableActions>
                                    <Button variant="ghost" size="sm" className="-my-1.5 text-danger" onClick={() => ask({ title: t('Delete this message?'), body: t('It will not be delivered.'), confirm: t('Delete'), danger: true, run: () => void s.call('op', 'mailer.queue.delete', { id: m.id }) })}>
                                        {t('Delete')}
                                    </Button>
                                </TableActions>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

function Log({ s }: SectionProps) {
    const log = s.state.six.mailLog;
    const rows: Record<string, any>[] = log?.deliveries ?? [];
    const tone: Record<string, 'success' | 'medium' | 'high' | 'muted'> = { sent: 'success', deferred: 'medium', bounced: 'high' };

    return (
        <Section
            flush
            title={<Title Icon={Mail}>{t('Delivered')}</Title>}
            description={log ? t('The last 24 hours: :s sent, :d deferred, :b bounced.', { s: log.totals?.sent ?? 0, d: log.totals?.deferred ?? 0, b: log.totals?.bounced ?? 0 }) : t('What happened to each message, from Postfix’s log.')}
            actions={
                <Button variant="outline" disabled={s.isBusy('opRead')} onClick={() => void s.call('opRead', 'mailLog', 'mailer.log', { hours: 24, lines: 50 })}>
                    <RefreshCw /> {log ? t('Read again') : t('Read the log')}
                </Button>
            }
        >
            <SlotError s={s} slot="mailLog" />
            {log && (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('To')}</TableHead>
                            <TableHead className="hidden @2xl:table-cell">{t('From')}</TableHead>
                            <TableHead className="hidden @3xl:table-cell">{t('Answer')}</TableHead>
                            <TableHead className="text-right">{t('State')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((r, i) => (
                            <TableRow key={`${r.id}-${i}`}>
                                <TableCell className="align-top">
                                    <span className="font-mono text-[0.8125rem] leading-5 [overflow-wrap:anywhere]">{r.to}</span>
                                    <span className="block text-xs text-muted-foreground" title={dateTime(new Date(r.at * 1000))}>
                                        {ago(new Date(r.at * 1000))}
                                    </span>
                                </TableCell>
                                <TableCell className="hidden align-top font-mono text-xs leading-5 @2xl:table-cell">{r.from}</TableCell>
                                <TableCell className="hidden max-w-0 align-top text-xs leading-5 text-muted-foreground @3xl:table-cell">
                                    <span className="block truncate" title={r.detail}>
                                        {r.detail}
                                    </span>
                                </TableCell>
                                <TableCell className="text-right align-top">
                                    <Badge variant={tone[r.status] ?? 'muted'}>{r.status}</Badge>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
        </Section>
    );
}

/** Server → Mailer: authenticated SMTP for your domains, DKIM-signed, with limits, a relay when port 25 is closed, and what it delivered. */
export function ServerMailer(props: SectionProps) {
    const { s } = props;
    const six = s.state.six ?? {};
    const ml = six.mailer;

    return (
        <SixGate s={s} section="mailer" feature="Cipi Mailer">
            {ml && (
                <div className="grid gap-4">
                    <SixSaid s={s} />
                    {!ml.installed ? (
                        <>
                            <Readiness {...props} auto />
                            <Install {...props} />
                        </>
                    ) : (
                        <>
                            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                                <Tile label={t('State')} value={ml.enabled && ml.running ? t('On') : ml.enabled ? t('Stopped') : t('Off')} tone={ml.enabled && ml.running ? 'success' : ml.enabled ? 'danger' : undefined}>
                                    {ml.hostname}
                                </Tile>
                                <Tile label={t('Sent today')} value={number(ml.sent_today)}>
                                    {tn(ml.domains, ':count domain', ':count domains')}, {tn(ml.users, ':count user', ':count users')}
                                </Tile>
                                <Tile label={t('Waiting')} value={ml.queue} tone={ml.queue > 0 ? 'warning' : undefined}>
                                    {t('to be tried again')}
                                </Tile>
                                <Tile label={t('Sign in on')} value={ml.port}>
                                    {ml.access.length === 0 ? t('open to everyone, with a password') : t('from :n addresses', { n: ml.access.length })}
                                </Tile>
                            </div>
                            <Notice type="info" title={t('For a Laravel app')}>
                                <span className="font-mono text-xs [overflow-wrap:anywhere]">{`MAIL_MAILER=smtp MAIL_HOST=${ml.hostname} MAIL_PORT=${ml.port} MAIL_USERNAME=<user> MAIL_PASSWORD=<password> MAIL_ENCRYPTION=tls`}</span>
                            </Notice>
                            <Cards cols={2}>
                                <Domains {...props} />
                                <Users {...props} />
                            </Cards>
                            <Cards cols={2}>
                                <Service {...props} />
                                <Relay {...props} />
                            </Cards>
                            <Readiness {...props} />
                            <Test {...props} />
                            <Queue {...props} />
                            <Log {...props} />
                            <p className="text-xs leading-relaxed text-muted-foreground">
                                <ShieldCheck className="mr-1 inline size-3.5 align-text-bottom" />
                                {tx('Uninstalling is root’s, at the shell: `sudo cipi mailer uninstall`.')}
                            </p>
                        </>
                    )}
                </div>
            )}
        </SixGate>
    );
}
