import { Link } from '@inertiajs/react';
import { Download, HardDrive, KeyRound, Lock, RefreshCw, RotateCw, ScanSearch, ShieldCheck, Wrench } from 'lucide-react';
import { useState } from 'react';

import { Detail, Details } from '@/components/details';
import { Field } from '@/components/field';
import { Notice } from '@/components/notice';
import { Cards, Section } from '@/components/page';
import { Segmented } from '@/components/segmented';
import { SixGate, SixSaid, SlotError, Tile, Title } from '@/components/six';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ago, bytes, dateTime, number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import { Grade } from '../app/scanner';
import { appUrl, type SectionProps } from './types';

const WAF_TONE: Record<string, 'success' | 'medium' | 'muted'> = { block: 'success', detect: 'medium', off: 'muted' };

/** An app's name as a link to its page, at the tab that is about the same thing. */
function AppLink({ s, app, tab, domain }: { s: SectionProps['s']; app: string; tab: string; domain?: string | null }) {
    return (
        <>
            <Link href={`${appUrl(s, app)}&tab=${tab}`} className="font-medium hover:underline">
                {app}
            </Link>
            {domain && <span className="block text-xs text-muted-foreground [overflow-wrap:anywhere]">{domain}</span>}
        </>
    );
}

// ── Shield ───────────────────────────────────────────────────────

function WafEngine({ s, ask }: SectionProps) {
    const waf = s.state.six.waf;
    const can = Boolean(s.data.canManage);
    const busy = Boolean(s.state.jobRunning);

    return (
        <Section
            title={<Title Icon={ShieldCheck}>{t('Web application firewall')}</Title>}
            description={t('Coraza with the OWASP Core Rule Set, in a service of its own beside nginx: every app that turns it on sends it its requests to be scored. Each app chooses its mode in its own Shield tab.')}
            actions={<Badge variant={!waf.installed ? 'muted' : waf.running ? 'success' : 'high'}>{!waf.installed ? t('Not installed') : waf.running ? t('Running') : t('Stopped')}</Badge>}
        >
            {!waf.installed ? (
                <div className="grid gap-3">
                    <p className="text-sm text-muted-foreground">{t('Not on this server yet. Installing it changes nothing for the apps: each one turns it on, first in detect mode, to see what it would block.')}</p>
                    {can && (
                        <div>
                            <Button disabled={busy} onClick={() => void s.call('op', 'waf.install')}>
                                <Download /> {t('Install the WAF')}
                            </Button>
                        </div>
                    )}
                </div>
            ) : (
                <div className="grid gap-4">
                    <Details>
                        <Detail label={t('Versions')}>{t('Coraza :c, Core Rule Set :r — service :v', { c: waf.coraza ?? '—', r: waf.crs ?? '—', v: waf.version ?? '—' })}</Detail>
                        <Detail label={t('Running since')}>{waf.started ? `${dateTime(waf.started)} · ${ago(waf.started)}` : '—'}</Detail>
                        <Detail label={t('Apps using it')}>{(waf.apps_on ?? []).length === 0 ? t('None yet') : (waf.apps_on as string[]).join(', ')}</Detail>
                    </Details>
                    {waf.upgrade && <Notice type="info">{t('A newer Core Rule Set or service is available.')}</Notice>}
                    <Field label={t('If the WAF does not answer')} htmlFor="waf-failure" hint={waf.failure === 'closed' ? t('Closed: requests are refused (503) until it is back — safer, and the sites are down meanwhile.') : t('Open: requests pass unscored until it is back — the sites stay up, unprotected meanwhile.')}>
                        <Segmented
                            label={t('If the WAF does not answer')}
                            className="w-fit"
                            options={[
                                { value: 'open', label: 'Let requests pass' },
                                { value: 'closed', label: 'Refuse them' },
                            ]}
                            value={waf.failure ?? 'open'}
                            onChange={(mode) =>
                                can &&
                                mode !== waf.failure &&
                                ask({
                                    title: mode === 'closed' ? t('Refuse requests when the WAF does not answer?') : t('Let requests pass when the WAF does not answer?'),
                                    body: mode === 'closed' ? t('Every app with the WAF on answers 503 while it is down.') : t('Requests reach the apps unscored while it is down.'),
                                    confirm: t('Change'),
                                    run: () => void s.call('op', 'waf.failure', { mode }),
                                })
                            }
                        />
                    </Field>
                    {can && (
                        <div className="flex flex-wrap gap-2">
                            {waf.upgrade && (
                                <Button disabled={busy} onClick={() => void s.call('op', 'waf.upgrade')}>
                                    <RefreshCw /> {t('Upgrade')}
                                </Button>
                            )}
                            <Button variant="outline" disabled={busy} onClick={() => ask({ title: t('Restart the WAF?'), body: t('A second or two: requests meanwhile follow the rule above.'), confirm: t('Restart'), run: () => void s.call('op', 'waf.restart') })}>
                                <RotateCw /> {t('Restart')}
                            </Button>
                        </div>
                    )}
                </div>
            )}
        </Section>
    );
}

function ShieldApps({ s }: SectionProps) {
    const rows: Record<string, any>[] = s.state.six.shields?.apps ?? [];
    const waf = s.state.six.waf?.apps ?? {};

    return (
        <Section flush title={<Title Icon={ShieldCheck}>{t('Apps')}</Title>} description={t('What each app has turned on, and what it stopped in the last 24 hours. The rules are set on each app’s page.')}>
            <SlotError s={s} slot="shields" />
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('App')}</TableHead>
                        <TableHead className="hidden text-right @2xl:table-cell">{t('Rules')}</TableHead>
                        <TableHead className="hidden text-right @xl:table-cell">{t('Blocked, 24h')}</TableHead>
                        <TableHead className="hidden text-right @3xl:table-cell">{t('Scored')}</TableHead>
                        <TableHead className="text-right">{t('WAF')}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {rows.map((row) => {
                        const rules = (row.rate ?? 0) + (row.ip ?? 0) + (row.block ?? 0) + (row.bots ?? 0);
                        const scored = waf[row.app];

                        return (
                            <TableRow key={row.app}>
                                <TableCell className="align-top">
                                    <AppLink s={s} app={row.app} tab="shield" domain={row.domain} />
                                </TableCell>
                                <TableCell className="hidden text-right align-top text-sm num @2xl:table-cell">{rules === 0 ? <span className="text-muted-foreground">{t('none')}</span> : rules}</TableCell>
                                <TableCell className="hidden text-right align-top text-sm num @xl:table-cell">
                                    {number(row.last_24h?.blocked ?? 0)}
                                    {(row.last_24h?.would_block ?? 0) > 0 && <span className="block text-xs text-muted-foreground">{t(':n would be', { n: number(row.last_24h.would_block) })}</span>}
                                </TableCell>
                                <TableCell className="hidden text-right align-top text-sm text-muted-foreground num @3xl:table-cell">{scored ? `${number(scored.requests)} · ${scored.avg_ms} ms` : '—'}</TableCell>
                                <TableCell className="text-right align-top">
                                    <Badge variant={WAF_TONE[row.waf] ?? 'muted'}>{row.waf === 'block' ? t('blocks') : row.waf === 'detect' ? t('detects') : t('off')}</Badge>
                                    <span className="mt-1 block text-xs text-muted-foreground @xl:hidden">{t(':n blocked, 24h', { n: number(row.last_24h?.blocked ?? 0) })}</span>
                                </TableCell>
                            </TableRow>
                        );
                    })}
                </TableBody>
            </Table>
        </Section>
    );
}

/** Server → Shield: the WAF's engine, and what every app has turned on. */
export function ServerShield(props: SectionProps) {
    const six = props.s.state.six ?? {};
    const rows: Record<string, any>[] = six.shields?.apps ?? [];

    return (
        <SixGate s={props.s} section="shield" feature="Shield">
            {six.waf && (
                <div className="grid gap-4">
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        <Tile label={t('Apps with Shield')} value={rows.filter((r) => r.active).length}>
                            {t('of :n', { n: rows.length })}
                        </Tile>
                        <Tile label={t('WAF blocking')} value={rows.filter((r) => r.waf === 'block').length}>
                            {t(':n detecting only', { n: rows.filter((r) => r.waf === 'detect').length })}
                        </Tile>
                        <Tile label={t('Blocked, 24h')} value={number(rows.reduce((n, r) => n + (r.last_24h?.blocked ?? 0), 0))}>
                            {t('by every rule')}
                        </Tile>
                        <Tile label={t('Flagged, 24h')} value={number(rows.reduce((n, r) => n + (r.last_24h?.flagged ?? 0), 0))}>
                            {t('scored, under the threshold')}
                        </Tile>
                    </div>
                    <SixSaid s={props.s} />
                    <WafEngine {...props} />
                    <ShieldApps {...props} />
                </div>
            )}
        </SixGate>
    );
}

// ── Security scanner ─────────────────────────────────────────────

function Tools({ s }: SectionProps) {
    const tools = s.state.six.tools;
    const can = Boolean(s.data.canManage);
    const busy = Boolean(s.state.jobRunning);
    const missing: Record<string, any>[] = (tools?.engines ?? []).filter((e: any) => !e.installed);
    const [token, setToken] = useState('');

    if (!tools) {
        return <SlotError s={s} slot="tools" />;
    }

    return (
        <Cards cols={2}>
            <Section
                flush
                title={<Title Icon={Wrench}>{t('What scans')}</Title>}
                description={t('The engines a scan runs, by depth. A missing one is skipped, and the report says so.')}
                actions={
                    can && (
                        <Button variant="outline" disabled={busy} onClick={() => void s.call('op', 'secscan.tools.update')}>
                            <RefreshCw /> {t('Update all')}
                        </Button>
                    )
                }
            >
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Engine')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">{t('From')}</TableHead>
                            <TableHead className="text-right">{t('State')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {(tools.engines ?? []).map((engine: Record<string, any>) => (
                            <TableRow key={engine.id}>
                                <TableCell className="align-top">
                                    <span className="font-mono text-[0.8125rem] leading-5 font-medium">{engine.id}</span>
                                    {engine.only && <span className="block text-xs text-muted-foreground">{t('for :kind apps', { kind: engine.only })}</span>}
                                </TableCell>
                                <TableCell className="hidden align-top text-sm leading-5 @xl:table-cell">{t('the :p scan', { p: engine.profile })}</TableCell>
                                <TableCell className="text-right align-top">
                                    <Badge variant={engine.installed ? 'success' : 'muted'}>{engine.installed ? t('installed') : t('missing')}</Badge>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
                {can && missing.length > 0 && (
                    <div className="flex flex-wrap items-center gap-3 border-t px-5 py-4">
                        {missing.some((e) => e.profile !== 'deep' && e.profile !== 'pentest') && (
                            <Button variant="outline" disabled={busy} onClick={() => void s.call('op', 'secscan.tools.install', { engines: 'standard' })}>
                                <Download /> {t('Install the standard ones')}
                            </Button>
                        )}
                        <Button variant="outline" disabled={busy} onClick={() => void s.call('op', 'secscan.tools.install', { engines: 'all' })}>
                            <Download /> {t('Install all')}
                        </Button>
                        <span className="text-xs text-muted-foreground">{t('All adds the deep scan’s and ZAP, for the penetration test — which is only ever run by hand.')}</span>
                    </div>
                )}
            </Section>
            <Section title={<Title Icon={KeyRound}>{t('WPScan')}</Title>} description={t('WordPress apps are checked against WPScan’s list of known flaws in plugins and themes — with a token of your own, free up to 25 requests a day.')} actions={<Badge variant={tools.wpscan_token ? 'success' : 'muted'}>{tools.wpscan_token ? t('Token set') : t('No token')}</Badge>}>
                {can ? (
                    <form
                        className="grid gap-3"
                        autoComplete="off"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const value = token.trim();
                            setToken('');
                            void s.call('op', 'secscan.wpscan', { token: value });
                        }}
                    >
                        <Field label={tools.wpscan_token ? t('Replace the token') : t('Token')} htmlFor="wpscan-token" hint={t('From wpscan.com → your profile. Sent to the server once; it is not shown again.')}>
                            <Input id="wpscan-token" type="password" autoComplete="off" spellCheck={false} value={token} onChange={(e) => setToken(e.target.value)} />
                        </Field>
                        <div className="flex flex-wrap gap-2">
                            <Button type="submit" variant="outline" disabled={token.trim().length < 20 || s.isBusy('op')}>
                                {t('Save the token')}
                            </Button>
                            {tools.wpscan_token && (
                                <Button type="button" variant="ghost" className="text-danger" onClick={() => void s.call('op', 'secscan.wpscan.clear')}>
                                    {t('Remove it')}
                                </Button>
                            )}
                        </div>
                    </form>
                ) : (
                    <p className="text-sm text-muted-foreground">{t('Setting it needs the Manage level on this server.')}</p>
                )}
            </Section>
        </Cards>
    );
}

function ScannerApps({ s }: SectionProps) {
    const rows: Record<string, any>[] = s.state.six.scanner?.apps ?? [];

    return (
        <Section flush title={<Title Icon={ScanSearch}>{t('Apps')}</Title>} description={t('Each app is scanned on its own schedule, set on its page. A penetration test is only ever started by hand there.')}>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('App')}</TableHead>
                        <TableHead className="hidden text-right @xl:table-cell">{t('Open issues')}</TableHead>
                        <TableHead className="hidden @3xl:table-cell">{t('Schedule')}</TableHead>
                        <TableHead className="text-right">{t('Last scan')}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {rows.map((row) => (
                        <TableRow key={row.app}>
                            <TableCell className="align-top">
                                <AppLink s={s} app={row.app} tab="scanner" domain={row.kind} />
                            </TableCell>
                            <TableCell className="hidden text-right align-top text-sm num @xl:table-cell">
                                {row.open ?? 0}
                                {(row.counts?.critical ?? 0) + (row.counts?.high ?? 0) > 0 && <span className="block text-xs text-danger">{t(':n high or critical', { n: (row.counts?.critical ?? 0) + (row.counts?.high ?? 0) })}</span>}
                            </TableCell>
                            <TableCell className="hidden align-top text-sm leading-5 @3xl:table-cell">
                                {row.enabled ? (row.schedule === 'off' ? t('by hand') : t(':schedule at :at · :profile', { schedule: row.schedule === 'weekly' ? t('weekly') : t('daily'), at: row.at, profile: row.profile })) : <span className="text-muted-foreground">{t('off')}</span>}
                                {row.enabled && row.next && <span className="block text-xs text-muted-foreground">{t('next :when', { when: row.next })}</span>}
                            </TableCell>
                            <TableCell className="text-right align-top">
                                {!row.enabled && !row.last ? (
                                    <Badge variant="muted">{t('off')}</Badge>
                                ) : row.last ? (
                                    <span className="flex items-center justify-end gap-2">
                                        <Grade grade={row.last.grade} score={row.last.score} />
                                        <span className="text-xs text-muted-foreground">{ago(row.last.at)}</span>
                                    </span>
                                ) : (
                                    <span className="text-sm text-muted-foreground">{t('not yet')}</span>
                                )}
                                <span className="mt-1 block text-xs text-muted-foreground @xl:hidden">{tn(row.open ?? 0, ':count open issue', ':count open issues')}</span>
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </Section>
    );
}

/** Server → Security scanner: every app's last grade and open issues, and the engines the scans run. */
export function ServerScanner(props: SectionProps) {
    const six = props.s.state.six ?? {};
    const rows: Record<string, any>[] = six.scanner?.apps ?? [];

    return (
        <SixGate s={props.s} section="scanner" feature="The Security Scanner">
            {six.scanner && (
                <div className="grid gap-4">
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        <Tile label={t('Apps scanned')} value={rows.filter((r) => r.enabled).length}>
                            {t('of :n', { n: rows.length })}
                        </Tile>
                        <Tile label={t('Open issues')} value={rows.reduce((n, r) => n + (r.open ?? 0), 0)}>
                            {t('every app')}
                        </Tile>
                        <Tile label={t('High or critical')} value={rows.reduce((n, r) => n + (r.counts?.critical ?? 0) + (r.counts?.high ?? 0), 0)} tone={rows.some((r) => (r.counts?.critical ?? 0) + (r.counts?.high ?? 0) > 0) ? 'danger' : undefined}>
                            {t('to look at first')}
                        </Tile>
                        <Tile label={t('Engines')} value={`${(six.tools?.engines ?? []).filter((e: any) => e.installed).length}/${(six.tools?.engines ?? []).length}`}>
                            {t('installed')}
                        </Tile>
                    </div>
                    <SixSaid s={props.s} />
                    <ScannerApps {...props} />
                    <Tools {...props} />
                </div>
            )}
        </SixGate>
    );
}

// ── Encryption at rest ───────────────────────────────────────────

/** Server → Encryption: whether the apps, databases and logs are on an encrypted volume. Read only: turning it on, unlocking and the passphrase are the server's shell. */
export function ServerEncryption(props: SectionProps) {
    const enc = props.s.state.six?.encryption;

    return (
        <SixGate s={props.s} section="encryption" feature="Encryption at rest">
            {enc && (
                <div className="grid gap-4">
                    {enc.enabled && !enc.unlocked && (
                        <Notice type="danger" title={t('Locked')}>
                            {tx('The apps and the databases wait for the volume: on the server, `sudo cipi encryption unlock`.')}
                        </Notice>
                    )}
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        <Tile label={t('State')} value={!enc.enabled ? t('Off') : enc.unlocked ? t('On') : t('Locked')} tone={!enc.enabled ? undefined : enc.unlocked ? 'success' : 'danger'}>
                            {enc.enabled ? t('since :when', { when: enc.created_at ? ago(enc.created_at) : '—' }) : t('on the plain disk')}
                        </Tile>
                        <Tile label={t('Volume')} value={enc.enabled ? bytes(enc.size_bytes) : '—'}>
                            {enc.enabled ? t(':used used', { used: bytes(enc.used_bytes) }) : t('none')}
                        </Tile>
                        <Tile label={t('Folders on it')} value={enc.enabled ? `${enc.mounted_paths}/${enc.paths}` : '—'}>
                            {(enc.groups ?? []).join(', ') || t('none')}
                        </Tile>
                        <Tile label={t('Cost')} value={enc.cpu_aes ? t('Low') : t('High')} tone={enc.cpu_aes ? undefined : 'warning'}>
                            {enc.cpu_aes ? t('the CPU has AES instructions') : t('no AES instructions on this CPU')}
                        </Tile>
                    </div>
                    <Section title={<Title Icon={HardDrive}>{t('Encryption at rest')}</Title>} description={t('A LUKS volume holds the apps’ homes, the databases and the logs: a disk taken out of the server, or a snapshot of it, reads as noise. Files keep their owners and permissions, and nothing changes for the apps.')}>
                        {enc.enabled ? (
                            <Details>
                                <Detail label={t('Volume')} mono>
                                    {enc.device}
                                </Detail>
                                <Detail label={t('Backed by')} mono>
                                    {enc.backing}
                                </Detail>
                                <Detail label={t('Cipher')} mono>
                                    {enc.cipher}
                                </Detail>
                                <Detail label={t('Key')}>{enc.key === 'keyfile' ? t('A file on this server: it unlocks by itself at boot. It protects a disk taken away, not a server that is running.') : t('A passphrase: after every reboot the server waits for it.')}</Detail>
                                <Detail label={t('Apps')}>{(enc.apps ?? []).length === 0 ? t('none') : tn(enc.apps.length, ':count app', ':count apps')}</Detail>
                                {enc.plain_copies > 0 && <Detail label={t('Plain copies')}>{tn(enc.plain_copies, ':count folder still has its unencrypted copy beside the volume — removed with cipi encryption clean', ':count folders still have their unencrypted copy beside the volume — removed with cipi encryption clean')}</Detail>}
                            </Details>
                        ) : (
                            <p className="text-sm text-muted-foreground">{t('Off: the apps, the databases and the logs are on the plain disk.')}</p>
                        )}
                    </Section>
                    <Section title={<Title Icon={Lock}>{t('From the server’s shell only')}</Title>} description={t('Turning it on or off, locking, unlocking and the passphrase are never done from the panel: whoever holds the panel must not hold the key too.')}>
                        <Terminal
                            title="ssh"
                            lines={
                                enc.enabled
                                    ? 'sudo cipi encryption status\nsudo cipi encryption unlock        # after a reboot, with a passphrase\nsudo cipi encryption passphrase    # change it, or move from a key file to one'
                                    : 'sudo cipi encryption check --size=40G   # what it would take, nothing changes\nsudo cipi encryption enable --size=40G  # the apps wait a few minutes while they move'
                            }
                        />
                    </Section>
                </div>
            )}
        </SixGate>
    );
}
