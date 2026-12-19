import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Globe, Lock, Power, RefreshCw, ShieldCheck, Signal, TriangleAlert, X, Zap } from 'lucide-react';

import { useConfirm } from '@/components/confirm';
import { Check, Detail, Details, NativeSelect } from '@/components/details';
import { Field, FieldActions, Fields, FormActions, Optional } from '@/components/field';
import { JobOverlay } from '@/components/job-overlay';
import { Choices } from '@/components/choices';
import { Notice } from '@/components/notice';
import { SixSaid } from '@/components/six';
import { Cards, Section, TableActions } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useInit, type Screen } from '@/hooks/use-screen';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';

type S = Screen<Record<string, any>, Record<string, any>>;
type Ask = ReturnType<typeof useConfirm>['ask'];
type P = { s: S; ask: Ask };

const icon = 'size-4 shrink-0 text-muted-foreground';
const Title = ({ Icon, children }: { Icon: typeof Lock; children: React.ReactNode }) => (
    <span className="flex items-center gap-2">
        <Icon className={icon} />
        {children}
    </span>
);
/** One of the four figures at the top: what it is, its state, a line on what that means. */
function Glance({ label, state, tone, children }: { label: string; state: string; tone: 'success' | 'destructive' | 'muted'; children: React.ReactNode }) {
    return (
        <div className="border bg-card p-4">
            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{label}</p>
            <p className="mt-2">
                <Badge variant={tone}>{state}</Badge>
            </p>
            <p className="mt-2 text-xs leading-relaxed text-muted-foreground">{children}</p>
        </div>
    );
}

function Rules({ s, ask }: P) {
    const d = s.data;
    const st = s.state;
    const KEPT: Record<string, [string, string]> = {
        http3: ['HTTP/3', "HTTP/3's port: it closes when HTTP/3 is turned off, on this page"],
        protected: ['Kept open', "Keeps the server reachable: closed only with Zero Trust — the mesh network in the Zero Trust tab, Cloudflare's lock at the server"],
        other: ['ufw', 'Made at the server with ufw: changed there'],
    };

    return (
        <Cards cols="lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <Section
                flush
                title={<Title Icon={ShieldCheck}>{t('Rules')}</Title>}
                description={t('UFW, in the order it reads them; everything not allowed is :default. A rule kept by a Cipi feature, or that keeps the server reachable, is changed with that feature, not here.', { default: d.ufw.default || t('denied') })}
            >
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Port')}</TableHead>
                            <TableHead>{t('Action')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">{t('From')}</TableHead>
                            <TableHead className="hidden @2xl:table-cell">IP</TableHead>
                            <TableHead className="text-right">
                                <span className="sr-only">{t('Kept by')}</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {(d.rules as any[]).map((rule) => (
                            <TableRow key={`${rule.index}-${rule.port}-${rule.from}`} className="h-12">
                                <TableCell>
                                    <span className="font-mono text-[0.8125rem] font-medium">{rule.port}</span>
                                    {rule.profile !== '' && <span className="block text-xs text-muted-foreground">{t('profile :name', { name: rule.profile })}</span>}
                                    <span className="block text-xs text-muted-foreground @xl:hidden">{rule.from}</span>
                                </TableCell>
                                <TableCell>
                                    <span className="flex items-center gap-1.5">
                                        <Badge variant={rule.allows ? 'success' : 'destructive'}>{t(rule.action)}</Badge>
                                        {rule.out && <Badge variant="muted">{t('out')}</Badge>}
                                    </span>
                                </TableCell>
                                <TableCell className="hidden text-sm @xl:table-cell">
                                    {rule.from}
                                    {rule.interface !== '' && <span className="text-muted-foreground"> {t('on :interface', { interface: rule.interface })}</span>}
                                </TableCell>
                                <TableCell className="hidden text-sm text-muted-foreground @2xl:table-cell">{rule.family}</TableCell>
                                <TableCell>
                                    {rule.kept === 'removable' ? (
                                        <TableActions>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                className="text-danger"
                                                disabled={s.isBusy('removeRule')}
                                                onClick={() => ask({ title: t('Remove the rule :action :port from :from?', { action: t(rule.action), port: rule.port, from: rule.from }), confirm: t('Remove'), danger: true, run: () => void s.call('removeRule', rule.index) })}
                                            >
                                                {t('Remove')}
                                            </Button>
                                        </TableActions>
                                    ) : rule.kept !== '' ? (
                                        <div className="flex justify-end">
                                            <Badge variant="muted" title={rule.kept === 'managed' ? rule.comment : t(KEPT[rule.kept][1])}>
                                                {rule.kept === 'managed' ? rule.managed : t(KEPT[rule.kept][0])}
                                            </Badge>
                                        </div>
                                    ) : null}
                                </TableCell>
                            </TableRow>
                        ))}
                        {d.noRules && (
                            <TableRow>
                                <TableCell colSpan={5} className="py-8 text-center text-sm text-muted-foreground">
                                    {t('No rules: with the default policy, nothing comes in.')}
                                </TableCell>
                            </TableRow>
                        )}
                    </TableBody>
                </Table>
            </Section>

            <Section title={t('Open a port')} description={t('To everyone, or to one address or range only.')}>
                {d.canManage ? (
                    <form
                        className="grid gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('addRule');
                        }}
                    >
                        <Fields cols="grid-cols-[minmax(0,1fr)_6.5rem]">
                            <Field label={t('Port or range')} htmlFor="fw-port" error={s.error('rulePort')}>
                                <Input id="fw-port" className="font-mono" inputMode="numeric" autoComplete="off" placeholder="8080 or 8000:8100" value={st.rulePort ?? ''} onChange={(e) => s.set('rulePort', e.target.value)} />
                            </Field>
                            <Field label={t('Protocol')} htmlFor="fw-proto" error={s.error('ruleProto')}>
                                <NativeSelect id="fw-proto" value={st.ruleProto ?? 'tcp'} onChange={(e) => s.set('ruleProto', e.target.value)}>
                                    <option value="tcp">TCP</option>
                                    <option value="udp">UDP</option>
                                </NativeSelect>
                            </Field>
                        </Fields>
                        <Field
                            label={
                                <>
                                    {t('From')} <Optional />
                                </>
                            }
                            htmlFor="fw-from"
                            error={s.error('ruleFrom')}
                            hint={t('A database or a cache port opened to everyone is reachable from the whole Internet: prefer an address.')}
                        >
                            <Input id="fw-from" className="font-mono" autoComplete="off" placeholder={t('Everyone — or 203.0.113.10, 10.0.0.0/8')} value={st.ruleFrom ?? ''} onChange={(e) => s.set('ruleFrom', e.target.value)} />
                        </Field>
                        <FormActions>
                            <Button type="submit" disabled={s.isBusy('addRule')}>
                                {t('Open port')}
                            </Button>
                        </FormActions>
                    </form>
                ) : (
                    <p className="text-sm text-muted-foreground">{t('Changing the firewall needs Manage access to this server.')}</p>
                )}
            </Section>
        </Cards>
    );
}

function Blocks({ s, ask }: P) {
    const d = s.data;
    const blocks: any[] = d.blocks ?? [];

    return (
        <Cards cols="lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <Section flush title={<Title Icon={Lock}>{t('Blocked addresses')}</Title>} description={t('No port of the server answers them, whatever the rules above allow. Until unblocked — unlike a ban.')}>
                <ul className="divide-y">
                    {blocks.length === 0 ? (
                        <li className="px-5 py-3 text-sm text-muted-foreground">{t('No address is blocked.')}</li>
                    ) : (
                        blocks.map((block) => (
                            <li key={block.from} className="flex min-h-12 items-center justify-between gap-3 px-5 py-1.5">
                                <span className="font-mono text-[0.8125rem]">
                                    {block.from} <span className="font-sans text-xs text-muted-foreground">{block.family}</span>
                                </span>
                                {d.canManage && block.removable && (
                                    <TableActions>
                                        <Button variant="ghost" size="sm" disabled={s.isBusy('unblock')} onClick={() => ask({ title: t('Unblock :address?', { address: block.from }), confirm: t('Unblock'), run: () => void s.call('unblock', block.from) })}>
                                            {t('Unblock')}
                                        </Button>
                                    </TableActions>
                                )}
                            </li>
                        ))
                    )}
                </ul>
            </Section>
            <Section title={t('Block an address')} description={t('One address, or a whole range.')}>
                {d.canManage ? (
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('blockAddress');
                        }}
                    >
                        <Field error={s.error('blockAddress')} hint={t('The server refuses to block the address this panel calls it from.')}>
                            <div className="flex gap-2">
                                <Input className="font-mono" autoComplete="off" placeholder={t('198.51.100.23 or 198.51.100.0/24')} aria-label={t('IP or CIDR')} value={s.state.blockAddress ?? ''} onChange={(e) => s.set('blockAddress', e.target.value)} />
                                <Button type="submit" variant="outline" className="shrink-0" disabled={s.isBusy('blockAddress')}>
                                    {t('Block')}
                                </Button>
                            </div>
                        </Field>
                    </form>
                ) : (
                    <p className="text-sm text-muted-foreground">{t('Blocking needs Manage access to this server.')}</p>
                )}
            </Section>
        </Cards>
    );
}

function Bans({ s, ask }: P) {
    const d = s.data;
    const bans: any[] = d.bans ?? [];
    const f2b = d.f2b;

    return (
        <Cards cols="lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <Section
                flush
                title={<Title Icon={TriangleAlert}>{t('Banned now')}</Title>}
                description={tx(
                    d.cs.running
                        ? 'Banned for a while by fail2ban — **sshd** after failed SSH logins, **recidive** for a week when an address is banned again and again within a day — and by CrowdSec (its scenarios). **Lift** takes away every ban of the address; **×** on one of them lifts that one only. A lifted ban starts short again next time.'
                        : 'Banned for a while by fail2ban — **sshd** after failed SSH logins, **recidive** for a week when an address is banned again and again within a day. **Lift** takes away every ban of the address; **×** on one of them lifts that one only. A lifted ban starts short again next time.',
                )}
                actions={<Badge variant={bans.length > 0 ? 'medium' : 'muted'}>{bans.length}</Badge>}
            >
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Address')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">{t('By')}</TableHead>
                            <TableHead className="hidden @2xl:table-cell">{t('Reason')}</TableHead>
                            {d.canManage && <TableHead className="text-right">{t('Actions')}</TableHead>}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {bans.length === 0 ? (
                            <TableRow>
                                <TableCell colSpan={d.canManage ? 4 : 3} className="py-8 text-center text-sm text-muted-foreground">
                                    {t('Nobody is banned right now.')}
                                </TableCell>
                            </TableRow>
                        ) : (
                            bans.map((ban) => {
                                const sources: any[] = ban.sources ?? [];
                                const many = sources.length > 1;
                                const by = (
                                    <span className="flex flex-wrap gap-1.5">
                                        {sources.map((source) => (
                                            <Badge key={source.from} variant="muted" className="gap-1">
                                                {source.label}
                                                {source.left !== '' && <span className="font-normal">· {source.left}</span>}
                                                {d.canManage && source.liftable && many && (
                                                    <button
                                                        type="button"
                                                        className="-mr-1 hover:text-danger"
                                                        title={t('Lift this ban only')}
                                                        aria-label={t('Lift the :source ban of :ip', { source: source.label, ip: ban.ip })}
                                                        onClick={() => ask({ title: t('Lift the :source ban of :ip?', { source: source.label, ip: ban.ip }), body: t('Its other bans stay.'), confirm: t('Lift'), run: () => void s.call('unban', ban.ip, source.from) })}
                                                    >
                                                        <X className="size-3" />
                                                    </button>
                                                )}
                                            </Badge>
                                        ))}
                                    </span>
                                );

                                return (
                                    <TableRow key={ban.ip}>
                                        <TableCell>
                                            <span className="font-mono text-[0.8125rem] font-medium">{ban.ip}</span>
                                            <span className="mt-1 block @xl:hidden">{by}</span>
                                        </TableCell>
                                        <TableCell className="hidden @xl:table-cell">{by}</TableCell>
                                        <TableCell className="hidden text-sm whitespace-normal @2xl:table-cell">
                                            {ban.reason || '—'}
                                            {ban.duration !== '' && <span className="block text-xs text-muted-foreground">{t(':time left', { time: ban.duration })}</span>}
                                        </TableCell>
                                        {d.canManage && (
                                            <TableCell>
                                                <TableActions>
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        disabled={s.isBusy('unban')}
                                                        onClick={() =>
                                                            ask({
                                                                title: many ? t('Lift every ban of :ip (:sources)?', { ip: ban.ip, sources: sources.map((source) => source.from).join(', ') }) : t('Lift the ban of :ip?', { ip: ban.ip }),
                                                                confirm: many ? t('Lift all') : t('Lift'),
                                                                run: () => void s.call('unban', ban.ip),
                                                            })
                                                        }
                                                    >
                                                        {many ? t('Lift all') : t('Lift')}
                                                    </Button>
                                                </TableActions>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                );
                            })
                        )}
                    </TableBody>
                </Table>
            </Section>

            <Section title={t('SSH login attempts')} description={t('Failed SSH logins, within :window, before fail2ban bans the address for :ban — longer for repeat offenders.', { window: f2b.findtime, ban: f2b.bantime })}>
                <div className="grid gap-3">
                    {d.canManage && f2b.installed ? (
                        <>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    void s.call('saveAttempts');
                                }}
                            >
                                <Fields cols="grid-cols-[minmax(0,1fr)_auto]">
                                    <Field label={t('Failed logins → ban')} htmlFor="fw-attempts" error={s.error('attempts')}>
                                        <Input id="fw-attempts" type="number" min={1} max={100} value={s.state.attempts ?? ''} onChange={(e) => s.set('attempts', e.target.value)} />
                                    </Field>
                                    <FieldActions>
                                        <Button type="submit" variant="outline" disabled={s.isBusy('saveAttempts')}>
                                            {t('Save')}
                                        </Button>
                                    </FieldActions>
                                </Fields>
                            </form>
                            <p className="text-xs text-muted-foreground">
                                {t('Default :n.', { n: f2b.default })}{' '}
                                {f2b.custom !== null && (
                                    <button type="button" className="text-signal underline-offset-2 hover:underline" onClick={() => void s.call('defaultAttempts')}>
                                        {t('Back to the default')}
                                    </button>
                                )}
                            </p>
                            {f2b.pending && <Notice type="warn">{t('Saved as :custom, but fail2ban still runs with :running: restart it from the Services tab.', { custom: f2b.custom, running: f2b.attempts })}</Notice>}
                        </>
                    ) : !f2b.installed ? (
                        <p className="text-sm text-muted-foreground">{t('fail2ban is not installed on this server.')}</p>
                    ) : (
                        <p className="text-2xl font-bold tracking-tight">{f2b.attempts ?? '—'}</p>
                    )}
                    {f2b.installed && !f2b.running && <Notice type="danger">{t('fail2ban is not running: nobody is being banned. Restart it from the Services tab.')}</Notice>}
                </div>
            </Section>
        </Cards>
    );
}

function CloudflareRealIp({ s, ask }: P) {
    const d = s.data;
    const rip = d.rip;
    const busy = s.isBusy('refreshRealIp') || s.isBusy('enableRealIp') || s.isBusy('disableRealIp');

    return (
        <Section
            title={<Title Icon={Globe}>{t('Cloudflare real IP')}</Title>}
            description={t("For domains proxied by Cloudflare (the orange cloud): nginx, the logs, fail2ban, CrowdSec and the apps see the visitor instead of Cloudflare. Only requests from Cloudflare's ranges are believed, so the header cannot be forged from anywhere else; domains not behind Cloudflare are unaffected.")}
            actions={rip && <Badge variant={rip.enabled ? 'success' : 'muted'}>{rip.enabled ? t('On') : t('Off')}</Badge>}
        >
            {rip === null ? (
                <p className="text-sm text-muted-foreground">{tx('Not available on this server yet: update Cipi on it (`sudo cipi self-update`). Until then it is turned on at the server with `sudo cipi nginx real-ip cloudflare`.')}</p>
            ) : rip.kept_by === 'other' ? (
                <Notice type="info">{tx('nginx already has a `real_ip` configuration Cipi did not write (`set_real_ip_from` in /etc/nginx): it is changed at the server, not here.')}</Notice>
            ) : rip.enabled ? (
                <div className="grid gap-4">
                    <Details>
                        <Detail label={t('Header')} mono>
                            {rip.header}
                        </Detail>
                        <Detail label={t('Trusted ranges')}>
                            {rip.ranges}
                            {rip.refreshed && <span className="text-muted-foreground"> · {t('fetched :when', { when: rip.refreshed })}</span>}
                            {rip.nightly && <span className="block text-xs text-muted-foreground">{t('Fetched again every night.')}</span>}
                        </Detail>
                        <Detail label={t('Kept by')}>{rip.kept_by === 'zero-trust' ? 'Zero Trust' : rip.kept_by === 'both' ? t('This setting and Zero Trust') : t('This setting')}</Detail>
                    </Details>
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {tx('PHP-FPM apps read the visitor as `REMOTE_ADDR` (`$request->ip()`, no TrustProxies change); Octane and Node apps in `X-Forwarded-For`. A firewall ban stops direct connections only: a visitor who comes through Cloudflare is blocked at Cloudflare.')}
                    </p>
                    {['zero-trust', 'both'].includes(rip.kept_by) && <Notice type="info">{t('Zero Trust needs it: it stays on until Zero Trust is disabled.')}</Notice>}
                    {d.canManage && (
                        <FormActions>
                            <Button variant="outline" disabled={busy} onClick={() => void s.call('refreshRealIp')}>
                                <RefreshCw /> {t('Fetch the ranges again')}
                            </Button>
                            {rip.can_disable && (
                                <Button
                                    variant="outline"
                                    disabled={busy}
                                    onClick={() =>
                                        ask({
                                            title: t('Turn Cloudflare real IP off?'),
                                            body: rip.bans_active
                                                ? t("With a domain still proxied by Cloudflare, every visitor becomes one of Cloudflare's addresses again, and fail2ban or CrowdSec could ban Cloudflare itself — taking those sites down. Set those domains to DNS only in Cloudflare first.")
                                                : t("Domains proxied by Cloudflare will show Cloudflare's addresses again, in the logs and in the apps."),
                                            confirm: t('Turn off'),
                                            danger: rip.bans_active,
                                            run: () => void s.call('disableRealIp'),
                                        })
                                    }
                                >
                                    {t('Turn off')}
                                </Button>
                            )}
                        </FormActions>
                    )}
                </div>
            ) : (
                <div className="grid gap-4">
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {tx("Off: nginx sees the address of each connection — for a domain behind Cloudflare's proxy, one of Cloudflare's, so every visitor looks alike and a ban would hit Cloudflare. Turning it on fetches Cloudflare's public ranges (no token needed), tells nginx to trust `CF-Connecting-IP` from them only, and keeps fail2ban and CrowdSec from ever banning them. Tested with `nginx -t` first: refused, nothing changes.")}
                    </p>
                    {d.canManage ? (
                        <FormActions>
                            <Button disabled={busy} onClick={() => ask({ title: t("Take the visitor's address from Cloudflare for requests coming from Cloudflare's ranges?"), body: t('nginx reloads.'), confirm: t('Turn on'), run: () => void s.call('enableRealIp') })}>
                                <Power /> {t('Turn on')}
                            </Button>
                        </FormActions>
                    ) : (
                        <p className="text-sm text-muted-foreground">{t('Changing it needs Manage access to this server.')}</p>
                    )}
                </div>
            )}
        </Section>
    );
}

/** What each source means, in a line — the tile under its name. */
const SOURCE_TEXT: Record<string, string> = {
    cloudflare: "Domains proxied by Cloudflare (the orange cloud), or a Cloudflare Tunnel: its ranges, read every night.",
    proxy: 'A load balancer, a reverse proxy, a Cipi balancer: the header is believed from its addresses only.',
    tunnel: 'An agent on this very server forwards the requests: the header is believed from 127.0.0.1 only.',
    fastly: 'Its published ranges, read every night.',
    bunny: 'Its published ranges, read every night.',
    cloudfront: 'Its published ranges, read every night.',
    url: 'An https address that lists the addresses to believe, one per line — read every night.',
    'proxy-protocol': 'A balancer or tunnel that forwards TCP and says who connected: nginx listens for it on a port of its own.',
};
const CDN = ['fastly', 'bunny', 'cloudfront'];

/** The visitor's real address with any source: which one now, or choosing one. One source for the server at a time. */
function RealIp(props: P) {
    const { s, ask } = props;
    const d = s.data;
    const rip = d.rip;
    const sources: { id: string; label: string; header: string }[] = rip?.sources ?? [];
    const [source, setSource] = useState('proxy');
    const [addresses, setAddresses] = useState('');
    const [header, setHeader] = useState('');
    const [url, setUrl] = useState('');
    const [port, setPort] = useState('8443');
    const busy = Boolean(s.state.jobRunning) || s.isBusy('op') || s.isBusy('disableRealIp') || s.isBusy('refreshRealIp');

    // A server before Cipi 6 knows Cloudflare only: the card it always had.
    if (rip === null || sources.length === 0 || rip.kept_by === 'other' || (rip.enabled && (rip.provider ?? 'cloudflare') === 'cloudflare')) {
        return <CloudflareRealIp {...props} />;
    }
    const chosen = sources.find((x) => x.id === source) ?? sources[0];
    const list = addresses.split(/[\s,]+/).filter(Boolean);
    const apply = () => {
        const h = header.trim() !== '' ? { header: header.trim() } : {};
        if (source === 'cloudflare') {
            return ask({ title: t("Take the visitor's address from Cloudflare for requests coming from Cloudflare's ranges?"), body: t('nginx reloads.'), confirm: t('Turn on'), run: () => void s.call('enableRealIp') });
        }
        const [op, input] = CDN.includes(source)
            ? ['realip.cdn', { cdn: source }]
            : source === 'proxy'
              ? ['realip.proxy', { addresses: list, ...h }]
              : source === 'tunnel'
                ? ['realip.tunnel', h]
                : source === 'url'
                  ? ['realip.url', { url: url.trim(), ...h }]
                  : ['realip.proxy_protocol', { addresses: list, port: Number(port) }];
        void s.call('op', op as string, input);
    };
    const ready = source === 'cloudflare' || CDN.includes(source) || source === 'tunnel' || (source === 'url' ? url.trim().startsWith('https://') : list.length > 0);

    return (
        <Section
            title={<Title Icon={Globe}>{t("The visitor's real address")}</Title>}
            description={t('Behind a proxy, a tunnel or a CDN, every request comes from its address: nginx, the logs, fail2ban, CrowdSec, Shield and the apps would see it instead of the visitor. Here nginx is told whom to believe when they say who the visitor is.')}
            actions={<Badge variant={rip.enabled ? 'success' : 'muted'}>{rip.enabled ? t('On') : t('Off')}</Badge>}
        >
            <SixSaid s={s} />
            {rip.enabled ? (
                <div className="grid gap-4">
                    <Details>
                        <Detail label={t('Behind')}>{sources.find((x) => x.id === rip.provider)?.label ?? rip.provider}</Detail>
                        <Detail label={t('Header')} mono>
                            {rip.header}
                        </Detail>
                        {rip.url && (
                            <Detail label={t('List')} mono>
                                <span className="[overflow-wrap:anywhere]">{rip.url}</span>
                            </Detail>
                        )}
                        {rip.port && (
                            <Detail label={t('Port')} mono>
                                {rip.port}
                            </Detail>
                        )}
                        <Detail label={t('Believed from')}>
                            {tn(rip.ranges, ':count address or network', ':count addresses or networks')}
                            {rip.refreshed && <span className="text-muted-foreground"> · {t('read :when', { when: rip.refreshed })}</span>}
                            {rip.nightly && <span className="block text-xs text-muted-foreground">{t('Read again every night.')}</span>}
                            {rip.addresses && rip.addresses.length > 0 && <span className="mt-1 block font-mono text-xs [overflow-wrap:anywhere] text-muted-foreground">{rip.addresses.join('  ')}</span>}
                        </Detail>
                    </Details>
                    {d.canManage && (
                        <FormActions>
                            {rip.nightly && (
                                <Button variant="outline" disabled={busy} onClick={() => void s.call('refreshRealIp')}>
                                    <RefreshCw /> {t('Read the addresses again')}
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                disabled={busy}
                                onClick={() =>
                                    ask({
                                        title: t("Stop taking the visitor's address from it?"),
                                        body: rip.bans_active ? t('Every visitor becomes the address of the proxy again, and fail2ban or CrowdSec could ban the proxy itself — taking every site behind it down.') : t('The logs and the apps will show the address of the proxy again.'),
                                        confirm: t('Turn off'),
                                        danger: rip.bans_active,
                                        run: () => void s.call('disableRealIp'),
                                    })
                                }
                            >
                                {t('Turn off')}
                            </Button>
                        </FormActions>
                    )}
                </div>
            ) : d.canManage ? (
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        apply();
                    }}
                >
                    <Choices label={t('What the server is behind')} cols="@2xl:grid-cols-2" value={source} onChange={setSource} options={sources.map((x) => ({ value: x.id, title: x.label, text: SOURCE_TEXT[x.id] }))} />
                    {(source === 'proxy' || source === 'proxy-protocol') && (
                        <Field label={source === 'proxy' ? t('The proxy’s addresses') : t('The addresses it connects from')} htmlFor="rip-addresses" hint={t('Addresses or networks, apart by spaces or lines: 10.0.0.5 203.0.113.0/24. Only these are believed.')}>
                            <Textarea id="rip-addresses" rows={2} className="font-mono text-xs" spellCheck={false} value={addresses} onChange={(e) => setAddresses(e.target.value)} />
                        </Field>
                    )}
                    {source === 'url' && (
                        <Field label={t('The list’s address')} htmlFor="rip-url">
                            <Input id="rip-url" className="font-mono" placeholder="https://example.com/proxies.txt" value={url} onChange={(e) => setUrl(e.target.value)} />
                        </Field>
                    )}
                    {source === 'proxy-protocol' && (
                        <Field label={t('Port nginx listens on for it')} htmlFor="rip-port" hint={t('A port of its own, besides 80 and 443: opened in the firewall to those addresses only.')}>
                            <Input id="rip-port" type="number" min={1024} max={65535} className="max-w-32" value={port} onChange={(e) => setPort(e.target.value)} />
                        </Field>
                    )}
                    {['proxy', 'tunnel', 'url'].includes(source) && (
                        <Field
                            label={
                                <>
                                    {t('Header')} <Optional />
                                </>
                            }
                            htmlFor="rip-header"
                        >
                            <Input id="rip-header" className="max-w-xs font-mono" placeholder={chosen?.header ?? 'X-Forwarded-For'} spellCheck={false} value={header} onChange={(e) => setHeader(e.target.value)} />
                        </Field>
                    )}
                    <FormActions>
                        <Button type="submit" disabled={busy || !ready}>
                            <Power /> {t('Turn on')}
                        </Button>
                    </FormActions>
                </form>
            ) : (
                <p className="text-sm text-muted-foreground">{t('Off: nginx sees the address of each connection. Changing it needs Manage access to this server.')}</p>
            )}
        </Section>
    );
}

/** One of the two protocols: its state, what that means here, and its switch on the same line. */
function Protocol({ name, on, children, actions }: { name: string; on: boolean; children: React.ReactNode; actions: React.ReactNode }) {
    return (
        <li className="flex flex-wrap items-start justify-between gap-x-6 gap-y-3 px-5 py-4">
            <div className="min-w-64 flex-1">
                <p className="flex items-center gap-2 text-sm font-medium">
                    {name} <Badge variant={on ? 'success' : 'muted'}>{on ? t('On') : t('Off')}</Badge>
                </p>
                <div className="mt-1.5 grid gap-1.5 text-sm leading-relaxed text-muted-foreground">{children}</div>
            </div>
            {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
        </li>
    );
}

function Protocols({ s, ask }: P) {
    const d = s.data;
    const p = d.protocols;
    const busy = s.isBusy('setProtocol');
    const set = (protocol: string, on: boolean) => void s.call('setProtocol', protocol, on);

    if (p === null) {
        return (
            <Section title={<Title Icon={Zap}>{t('HTTP/2 and HTTP/3')}</Title>} description={t("Off until you turn them on, each for the whole server. Off, the sites answer HTTP/1.1 over TLS and nginx's HTTP/2 and HTTP/3 code cannot be reached at all; on, a page loads over fewer and faster connections — HTTP/3 most of all on phones and unsteady networks.")}>
                <p className="text-sm text-muted-foreground">{tx('Not available on this server yet: update Cipi on it (`sudo cipi self-update`).')}</p>
            </Section>
        );
    }
    const h2 = p.http2;
    const h3 = p.http3;
    const lockedBy = (h3.holders ?? []).length > 0 ? (h3.holders as string[]).join(` ${t('and')} `) : null;
    const which = h2.enabled && h3.enabled ? t('HTTP/2 and HTTP/3') : h3.enabled ? 'HTTP/3' : 'HTTP/2';

    return (
        <Section
            flush
            title={<Title Icon={Zap}>{t('HTTP/2 and HTTP/3')}</Title>}
            description={t("Off until you turn them on, each for the whole server. Off, the sites answer HTTP/1.1 over TLS and nginx's HTTP/2 and HTTP/3 code cannot be reached at all; on, a page loads over fewer and faster connections — HTTP/3 most of all on phones and unsteady networks.")}
        >
            {(p.blocked !== null || p.unattended) && (
                <div className="grid gap-3 border-b p-5">
                    {p.blocked !== null && (
                        <Notice type="warn">
                            {tServer(p.blocked)} {tx('Neither is turned on until nginx is updated, at the server: `sudo cipi nginx upgrade`.')}
                        </Notice>
                    )}
                    {p.unattended && <Notice type="warn">{tx("nginx's nightly update is off on this server: with :which on, its next security fixes wait for someone to install them. Turn it back on at the server: `sudo cipi autoupdate on nginx`.", { which })}</Notice>}
                </div>
            )}
            <ul className="divide-y">
                <Protocol
                    name="HTTP/2"
                    on={h2.enabled}
                    actions={
                        d.canManage &&
                        (h2.enabled ? (
                            <Button variant="outline" disabled={busy} onClick={() => ask({ title: t('Turn HTTP/2 off?'), body: `${t('The sites go back to HTTP/1.1 over TLS.')}${h3.enabled ? ` ${t('HTTP/3 stays on.')}` : ''}`, confirm: t('Turn off'), run: () => set('http2', false) })}>
                                {t('Turn off')}
                            </Button>
                        ) : (
                            h2.can_enable && (
                                <Button disabled={busy} onClick={() => ask({ title: t('Turn HTTP/2 on for every HTTPS site of this server?'), body: t('nginx is tested first, then reloads.'), confirm: t('Turn on'), run: () => set('http2', true) })}>
                                    <Power /> {t('Turn on')}
                                </Button>
                            )
                        ))
                    }
                >
                    {h2.enabled ? (
                        <p>{t('Every HTTPS site of this server answers it: the apps, the panel and its API. A browser that does not ask for it gets HTTP/1.1.')}</p>
                    ) : !h2.available ? (
                        <p>{h2.reason ? tServer(h2.reason) : t('The nginx of this server cannot do it.')}</p>
                    ) : (
                        <p>{t('Turned on, every HTTPS site of this server answers it: the apps, the panel and its API. A browser that does not ask for it gets HTTP/1.1, as now.')}</p>
                    )}
                    {(h2.elsewhere ?? []).length > 0 && <p>{tx('Also turned on in configuration Cipi did not write: :files — that is changed at the server.', { files: <code>{(h2.elsewhere as string[]).join(', ')}</code> })}</p>}
                </Protocol>

                <Protocol
                    name="HTTP/3"
                    on={h3.enabled}
                    actions={
                        d.canManage &&
                        (h3.enabled ? (
                            <>
                                {p.blocked === null && (h3.port === 'closed' || (h3.without ?? []).length > 0) && (
                                    <Button variant="outline" disabled={busy} onClick={() => set('http3', true)}>
                                        <RefreshCw /> {t('Check it again')}
                                    </Button>
                                )}
                                <Button variant="outline" disabled={busy} onClick={() => ask({ title: t('Turn HTTP/3 off?'), body: t('443/udp is closed and the apps answer over TCP only.'), confirm: t('Turn off'), run: () => set('http3', false) })}>
                                    {t('Turn off')}
                                </Button>
                            </>
                        ) : (
                            h3.can_enable && (
                                <Button disabled={busy} onClick={() => ask({ title: t('Turn HTTP/3 on for every app with a certificate?'), body: t('443/udp is opened in the firewall; nginx is tested first, then reloads.'), confirm: t('Turn on'), run: () => set('http3', true) })}>
                                    <Power /> {t('Turn on')}
                                </Button>
                            )
                        ))
                    }
                >
                    {h3.enabled ? (
                        <>
                            <p>
                                {h3.https_vhosts === 1
                                    ? t(':n of 1 app on HTTPS answers it, over QUIC on 443/udp. An app answers it from the moment it has a certificate; the panel and its API stay on TCP.', { n: h3.vhosts })
                                    : t(':n of :total apps on HTTPS answer it, over QUIC on 443/udp. An app answers it from the moment it has a certificate; the panel and its API stay on TCP.', { n: h3.vhosts, total: h3.https_vhosts })}
                            </p>
                            {(h3.without ?? []).length > 0 && (
                                <p>
                                    {tx((h3.without as string[]).length === 1 ? 'Left without it: :apps — its vhost is not written the way Cipi writes them.' : 'Left without it: :apps — their vhosts are not written the way Cipi writes them.', {
                                        apps: <code>{(h3.without as string[]).join(', ')}</code>,
                                    })}
                                </p>
                            )}
                            {h3.port === 'open' ? (
                                <p>{t('443/udp is open in this firewall.')}</p>
                            ) : h3.port === 'held' ? (
                                <p>{t('443/udp is closed with 80/443, which Zero Trust keeps to :holders: it opens with them at the unlock. Behind Cloudflare, visitors get HTTP/3 from Cloudflare.', { holders: lockedBy ?? '' })}</p>
                            ) : h3.port === 'unfiltered' ? (
                                <p>{t('No firewall is active on this server: nothing here filters 443/udp.')}</p>
                            ) : (
                                <Notice type="danger">{tx('443/udp is closed in this firewall: HTTP/3 cannot be reached. **Check it again** opens it.')}</Notice>
                            )}
                            {!h2.enabled && <p>{t('HTTP/2 is off: a visitor whose network blocks UDP gets HTTP/1.1. The two are usually on together.')}</p>}
                        </>
                    ) : !h3.available ? (
                        <p>{h3.reason ? tServer(h3.reason) : t('The nginx of this server cannot do it.')}</p>
                    ) : (
                        <>
                            <p>{t('Turned on, every app with a certificate answers it over QUIC, on 443/udp — opened in this firewall — and tells browsers so: a browser uses it from its second request. The panel and its API stay on TCP.')}</p>
                            {lockedBy !== null && <p>{t('Zero Trust keeps 80/443 to :holders: 443/udp would stay closed with them.', { holders: lockedBy })}</p>}
                        </>
                    )}
                    {(h3.elsewhere ?? []).length > 0 && <p>{tx('QUIC is already set up in configuration Cipi did not write: :files — that is changed at the server, not here.', { files: <code>{(h3.elsewhere as string[]).join(', ')}</code> })}</p>}
                </Protocol>
            </ul>
            <p className="border-t px-5 py-3 text-xs leading-relaxed text-muted-foreground">
                {tx("A firewall in front of the server — your provider's — has to let 443/udp through too. A domain proxied by Cloudflare gets HTTP/2 and HTTP/3 from Cloudflare, on or off here. Every change is tested with `nginx -t` first: refused, nothing changes.")}
                {!d.canManage && ` ${t('Changing them needs Manage access to this server.')}`}
            </p>
        </Section>
    );
}

function Wildcards({ s }: P) {
    const d = s.data;
    const held: any[] = d.wildcards ?? [];

    return (
        <Section
            flush
            title={<Title Icon={ShieldCheck}>{t("Names under another app's wildcard")}</Title>}
            description={tx("With `*.example.com` on one app and `crm.example.com` on another, nginx answers `https://crm.example.com` with the wildcard's app for as long as crm has no certificate of its own. Cipi refuses those requests instead, until the name has HTTPS.")}
            actions={
                d.canManage && (
                    <Button variant="outline" title={t('Write the guard again from what nginx loads: for a vhost changed by hand')} onClick={() => void s.call('syncWildcards')} disabled={s.isBusy('syncWildcards')}>
                        {t('Check again')}
                    </Button>
                )
            }
        >
            {held.length === 0 ? (
                <p className="p-5 text-sm text-muted-foreground">{t('None held: every name under a wildcard answers where the wildcard does.')}</p>
            ) : (
                <>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Name')}</TableHead>
                                <TableHead className="hidden @xl:table-cell">{t('Under')}</TableHead>
                                <TableHead>{t('Refused on')}</TableHead>
                                <TableHead className="text-right">
                                    <span className="sr-only">{t('Actions')}</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {held.map((name) => (
                                <TableRow key={name.name}>
                                    <TableCell>
                                        <span className="font-mono text-[0.8125rem] font-medium">{name.name}</span>
                                        {name.app !== '' && <span className="block text-xs text-muted-foreground">{t('app :name', { name: name.app })}</span>}
                                    </TableCell>
                                    <TableCell className="hidden @xl:table-cell">
                                        <span className="font-mono text-[0.8125rem]">{name.wildcard}</span>
                                        {name.wildcard_app !== '' && <span className="block text-xs text-muted-foreground">{t('app :name', { name: name.wildcard_app })}</span>}
                                    </TableCell>
                                    <TableCell>
                                        {name.oneFamily ? (
                                            <Badge variant="medium" title={t('Its vhost listens on one address family only there: a vhost edited by hand')}>
                                                {(name.families as string[]).join(', ')}
                                            </Badge>
                                        ) : (
                                            <span className="flex flex-wrap gap-1.5">
                                                {(name.on as string[]).map((where) => (
                                                    <Badge key={where} variant="muted">
                                                        {where}
                                                    </Badge>
                                                ))}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {name.url && (
                                            <Link href={name.url} className="text-sm text-signal underline-offset-2 hover:underline">
                                                {t('Install its certificate')}
                                            </Link>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    <p className="border-t px-5 py-3 text-xs text-muted-foreground">{t('Plain HTTP always reaches the right app. A name leaves this list by itself once its app has a certificate.')}</p>
                </>
            )}
        </Section>
    );
}

function CrowdSec({ s, ask }: P) {
    const d = s.data;
    const st = s.state;
    const cs = d.cs;
    const recovery: string[] = cs.recovery ?? [];
    const ways = recovery.map((way) => tServer(way)).join('; ');

    return (
        <Section
            title={<Title Icon={Signal}>CrowdSec</Title>}
            description={t('Optional, next to fail2ban: reads the SSH and nginx logs, bans what its scenarios and the community recognise, through a firewall bouncer. Not a WAF.')}
            actions={<Badge variant={cs.installed ? (cs.running ? 'success' : 'destructive') : 'muted'}>{cs.installed ? (cs.running ? t('Running') : t('Stopped')) : t('Off')}</Badge>}
        >
            {!cs.installed ? (
                <div className="grid gap-4">
                    {cs.blockers.length > 0 && (
                        <Notice type="warn" title={t('This server cannot take CrowdSec now')}>
                            <ul className="list-disc pl-4">
                                {(cs.blockers as string[]).map((why) => (
                                    <li key={why}>{tServer(why)}</li>
                                ))}
                            </ul>
                        </Notice>
                    )}
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {t("Enabling installs the engine and a firewall bouncer, allowlists private networks, Let's Encrypt, the GitHub/GitLab/Bitbucket webhooks and this panel's address, and starts a rescue listener whose one-shot link is mailed to the server's notification address. It takes a few minutes and about :need MB of RAM (:free MB free).", {
                            need: cs.ram_required,
                            free: cs.ram_available,
                        })}
                    </p>
                    {d.canManage && cs.knowsRescue && (
                        <div className="grid gap-3">
                            <Check checked={Boolean(st.csNoRescue)} onCheckedChange={(on) => s.set('csNoRescue', on === true, true)}>
                                {t('Without the rescue listener — no extra port, no link in the mailbox')}
                            </Check>
                            {st.csNoRescue && (
                                <div className="grid gap-2 border bg-muted/40 p-4 text-sm">
                                    <p>{t('A CrowdSec ban drops every packet from an address. Without the rescue, the way back after one is:')}</p>
                                    <ul className="list-disc space-y-1 pl-5 text-muted-foreground">
                                        {recovery.map((way) => (
                                            <li key={way}>{tServer(way)}</li>
                                        ))}
                                        <li>{t('this panel: its address goes on the allowlist, and from another server it can lift a ban')}</li>
                                    </ul>
                                    <Check checked={Boolean(st.csConsoleAccess)} onCheckedChange={(on) => s.set('csConsoleAccess', on === true)}>
                                        {t("The provider's console is my way back too")}
                                    </Check>
                                </div>
                            )}
                        </div>
                    )}
                    {d.canManage && (
                        <FormActions>
                            <Button
                                disabled={cs.blockers.length > 0 || Boolean(st.jobRunning)}
                                onClick={() =>
                                    ask({
                                        title: st.csNoRescue && cs.knowsRescue ? t('Install and enable CrowdSec on this server, without the rescue listener?') : t('Install and enable CrowdSec on this server?'),
                                        body: t('It takes a few minutes.'),
                                        confirm: t('Enable CrowdSec'),
                                        run: () => void s.call('enableCrowdsec'),
                                    })
                                }
                            >
                                <Power /> {t('Enable CrowdSec')}
                            </Button>
                        </FormActions>
                    )}
                </div>
            ) : (
                <div className="grid gap-4">
                    <Details>
                        <Detail label={t('Bouncer')}>
                            {cs.bouncer || '—'}
                            {cs.mode !== '' && <span className="text-muted-foreground"> · {cs.mode}</span>}
                        </Detail>
                        <Detail label={t('Decisions')}>{tx(':n — in **Banned now** above', { n: cs.decisions })}</Detail>
                        <Detail label={t('Rescue')}>
                            {cs.rescue_off ? (
                                <>
                                    {t('Off')} <span className="text-muted-foreground">· {t('no port, no token')}</span>
                                    <span className="block text-xs text-muted-foreground">
                                        {recovery.length > 0
                                            ? t('The way back after a ban: :ways.', { ways })
                                            : cs.console
                                              ? t("The way back after a ban: the provider's console.")
                                              : t('No way back after a ban was found: a mesh network, SSH through the tunnel, or an address on the allowlist below.')}
                                    </span>
                                </>
                            ) : (
                                <>
                                    {cs.rescue || '—'}
                                    {cs.rescue_port && <span className="text-muted-foreground"> · {t('port :port', { port: cs.rescue_port })}</span>}
                                    <span className="block text-xs text-muted-foreground">{tx('Break-glass, at the server only: `sudo cipi crowdsec rescue token`')}</span>
                                </>
                            )}
                        </Detail>
                    </Details>

                    {d.canManage && cs.knowsRescue && (
                        <div className="grid gap-3 border bg-muted/40 p-4 text-sm">
                            {cs.rescue_off ? (
                                <>
                                    <p className="leading-relaxed text-muted-foreground">{t('The rescue listener is a TLS port on the server that, with the one-shot link mailed to the notification address, lifts a ban on whoever opens it. It is off by your choice, and stays off through updates.')}</p>
                                    <FormActions>
                                        <Button
                                            variant="outline"
                                            disabled={s.isBusy('crowdsecRescueOn')}
                                            onClick={() => ask({ title: t('Turn the rescue listener on?'), body: t("It opens a port in 47000–47999 and mails a new one-shot link to the server's notification address."), confirm: t('Turn the rescue on'), run: () => void s.call('crowdsecRescueOn') })}
                                        >
                                            {t('Turn the rescue on')}
                                        </Button>
                                    </FormActions>
                                </>
                            ) : (
                                <>
                                    <p className="leading-relaxed text-muted-foreground">
                                        {t('Without the rescue listener the server has no extra port and no link in the mailbox; after a ban you come back another way:')}{' '}
                                        {recovery.length > 0 ? `${ways}.` : t('none was found — a mesh network, SSH through the Cloudflare Tunnel, or an address on the allowlist below would be one.')}
                                    </p>
                                    {recovery.length === 0 && (
                                        <Check checked={Boolean(st.csConsoleAccess)} onCheckedChange={(on) => s.set('csConsoleAccess', on === true)}>
                                            {t("The provider's console is my way back")}
                                        </Check>
                                    )}
                                    <FormActions>
                                        <Button
                                            variant="outline"
                                            disabled={s.isBusy('crowdsecRescueOff')}
                                            onClick={() =>
                                                ask({
                                                    title: t('Turn the rescue listener off?'),
                                                    body: t('Its port closes and the link in earlier mails stops working. The server refuses without another way back after a ban.'),
                                                    confirm: t('Turn the rescue off'),
                                                    run: () => void s.call('crowdsecRescueOff'),
                                                })
                                            }
                                        >
                                            {t('Turn the rescue off')}
                                        </Button>
                                    </FormActions>
                                </>
                            )}
                        </div>
                    )}
                    {cs.running && cs.bouncer !== 'running' && <Notice type="danger">{tx('The engine is up but the bouncer is not: its decisions are not enforced. Restart `crowdsec-firewall-bouncer` from the Services tab.')}</Notice>}

                    <div>
                        <p className="mb-2 text-sm font-medium">
                            {t('Never banned')} <span className="font-normal text-muted-foreground">— {t("besides localhost, private networks, Let's Encrypt and the Git webhooks")}</span>
                        </p>
                        <ul className="divide-y border">
                            {cs.allowlist.length === 0 ? (
                                <li className="px-3 py-2.5 text-sm text-muted-foreground">{t('No address of your own yet.')}</li>
                            ) : (
                                (cs.allowlist as string[]).map((net) => (
                                    <li key={net} className="flex min-h-11 items-center justify-between gap-3 px-3 py-1">
                                        <span className="font-mono text-[0.8125rem]">{net}</span>
                                        {d.canManage && (
                                            <Button variant="ghost" size="sm" className="-mr-2.5 text-danger" disabled={s.isBusy('crowdsecUnallow')} onClick={() => ask({ title: t('Let CrowdSec ban :net again?', { net }), confirm: t('Remove'), run: () => void s.call('crowdsecUnallow', net) })}>
                                                {t('Remove')}
                                            </Button>
                                        )}
                                    </li>
                                ))
                            )}
                        </ul>
                    </div>
                    {d.canManage && (
                        <>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    void s.call('crowdsecAllow');
                                }}
                            >
                                <Field error={s.error('allowAddress')} className="max-w-xl">
                                    <div className="flex gap-2">
                                        <Input className="font-mono" autoComplete="off" placeholder={t('Your office: 203.0.113.0/24')} aria-label={t('IP or CIDR CrowdSec never bans')} value={st.allowAddress ?? ''} onChange={(e) => s.set('allowAddress', e.target.value)} />
                                        <Button type="submit" variant="outline" className="shrink-0" disabled={s.isBusy('crowdsecAllow')}>
                                            {t('Never ban it')}
                                        </Button>
                                    </div>
                                </Field>
                            </form>
                            <FormActions className="border-t pt-4">
                                <Button
                                    variant="outline"
                                    className="text-danger"
                                    disabled={Boolean(st.jobRunning)}
                                    onClick={() => ask({ title: t('Disable CrowdSec?'), body: t('Its firewall rules are flushed and its packages removed; fail2ban stays.'), confirm: t('Disable CrowdSec'), danger: true, run: () => void s.call('disableCrowdsec') })}
                                >
                                    {t('Disable CrowdSec')}
                                </Button>
                            </FormActions>
                        </>
                    )}
                </div>
            )}
        </Section>
    );
}

/** Server → Firewall: a screen of its own, mounted in the server's page. */
export function FirewallScreen({ s }: { s: S }) {
    const st = s.state;
    const d = s.data;
    const { dialog, ask } = useConfirm();

    useInit(() => void s.call('init'));

    const again = (label: string) => (
        <Button variant="outline" size="sm" onClick={() => void s.call('load')} disabled={s.isBusy('load')}>
            <RefreshCw /> {label}
        </Button>
    );

    if (!st.loaded) {
        return (
            <div aria-busy="true" className="grid gap-4">
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    {[1, 2, 3, 4].map((i) => (
                        <Skeleton key={i} className="h-28" />
                    ))}
                </div>
                <p className="text-sm text-muted-foreground">{t('Loading the firewall from the server…')}</p>
            </div>
        );
    }
    if (st.unsupported) {
        return (
            <Notice type="warn" title={t('The firewall is not available on this server')} actions={again(t('Check again'))}>
                <p>
                    {tx('It needs an up-to-date Cipi on the server — `sudo cipi self-update && sudo cipi api update` — and a token with `firewall-view` and `firewall-manage` (recreate it from [Connections](servers)).', {
                        servers: (text) => (
                            <Link href={d.urls.servers} className="underline underline-offset-2">
                                {text}
                            </Link>
                        ),
                    })}
                </p>
                {st.unsupportedReason !== '' && (
                    <p>
                        {t('The server answered:')} <span className="font-mono text-[0.85em] break-words">{tServer(st.unsupportedReason)}</span>
                    </p>
                )}
            </Notice>
        );
    }
    if (st.error != null && d.empty) {
        return (
            <Notice type="danger" title={t('The firewall could not be read')} actions={again(t('Try again'))}>
                <span className="break-words">{tServer(st.error)}</span>
            </Notice>
        );
    }

    const ufw = d.ufw;
    const locks = d.ztLocks;
    const props = { s, ask };

    return (
        <div className="grid gap-4">
            {st.error && <Notice type="danger">{tServer(st.error)}</Notice>}
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <Glance label="UFW" state={!ufw.installed ? t('Not installed') : ufw.active ? t('Active') : t('Inactive')} tone={!ufw.installed ? 'muted' : ufw.active ? 'success' : 'destructive'}>
                    {t('Default: :policy incoming', { policy: ufw.default || '?' })} · {tn(ufw.count, ':count rule', ':count rules')}
                </Glance>
                <div className="border bg-card p-4">
                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{t('Always open')}</p>
                    <p className="mt-2 min-h-[1.375rem] font-mono text-sm font-medium">{(d.protected as string[]).length > 0 ? (d.protected as string[]).join(', ') : '—'}</p>
                    <p className="mt-2 text-xs leading-relaxed text-muted-foreground">{t('SSH, HTTP, HTTPS: how the server is reached')}</p>
                </div>
                <Glance label="fail2ban" state={d.f2b.running ? t('Running') : d.f2b.installed ? t('Stopped') : t('Not installed')} tone={d.f2b.running ? 'success' : d.f2b.installed ? 'destructive' : 'muted'}>
                    {t(':n failed SSH logins → ban :time', { n: d.f2b.attempts ?? '?', time: d.f2b.bantime })}
                </Glance>
                <Glance label="CrowdSec" state={d.cs.running ? t('Running') : d.cs.installed ? t('Stopped') : t('Off')} tone={d.cs.running ? 'success' : d.cs.installed ? 'destructive' : 'muted'}>
                    {tn((d.bans as any[]).length, ':count address banned now', ':count addresses banned now')}
                </Glance>
            </div>

            {locks && (
                <Notice type="info">
                    {tServer(locks.text)}{' '}
                    {locks.mesh ? (
                        <>
                            {tx("The mesh network's locks are reopened in the [Zero Trust tab](zt); at the server:", {
                                zt: (text) => (
                                    <Link href={d.urls.zt} className="underline underline-offset-2">
                                        {text}
                                    </Link>
                                ),
                            })}{' '}
                        </>
                    ) : (
                        `${t('Unlock on the server with')} `
                    )}
                    {(locks.commands as string[]).map((command, i) => (
                        <span key={command}>
                            <code>{command}</code>
                            {i === locks.commands.length - 1 ? '.' : ' / '}
                        </span>
                    ))}
                </Notice>
            )}
            {ufw.installed && !ufw.active && (
                <Notice type="danger" title={t('UFW is not active')}>
                    {tx('Rules are kept, but nothing is filtered. Turn it on at the server: `ufw enable`.')}
                </Notice>
            )}

            <Rules {...props} />
            <Blocks {...props} />
            <Bans {...props} />
            <RealIp {...props} />
            <Protocols {...props} />
            {d.wildcards !== null && <Wildcards {...props} />}
            <CrowdSec {...props} />

            {dialog}
            <JobOverlay s={s} />
        </div>
    );
}
