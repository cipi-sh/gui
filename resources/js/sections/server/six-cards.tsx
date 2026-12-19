import { ArrowRightLeft, Clock3, DatabaseBackup, HardDrive, History, Send, Turtle } from 'lucide-react';
import { useState } from 'react';

import { Check, Detail, Details, NativeSelect } from '@/components/details';
import { Field, FieldActions, Fields, FormActions, Optional } from '@/components/field';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Section, TableActions } from '@/components/page';
import { Segmented } from '@/components/segmented';
import { SixSaid, SlotError, Title } from '@/components/six';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ago, bytes, dateTime, number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import type { SectionProps } from './types';

/** A card Cipi 6 added to a tab that was there before: drawn when the server knows it, and not at all otherwise. */
export function sixHas(s: SectionProps['s'], section: string): boolean {
    return s.state.six?.[`@${section}`] === 'ok' && s.state.six?.[section] !== undefined;
}

// ── The SSH port ─────────────────────────────────────────────────

/**
 * The SSH port, moved the only safe way: the new port opens beside the old
 * one, you sign in through it, and only then is the old one closed — or it
 * goes back by itself. Never one click, never from a wildcard.
 */
export function SshPortCard({ s, ask }: SectionProps) {
    const sp = s.state.six.sshport;
    const can = Boolean(s.data.canManage);
    const busy = Boolean(s.state.jobRunning);
    const [port, setPort] = useState('');
    const host = s.data.server?.ip ?? s.data.server?.host ?? 'server';
    const n = Number(port);
    const valid = n === 22 || (n >= 1024 && n <= 65535);

    return (
        <Section title={<Title Icon={ArrowRightLeft}>{t('SSH port')}</Title>} description={t('Moving SSH off 22 does not make it safer by itself — keys and fail2ban do — but it takes away most of the noise of the bots that knock on 22.')} actions={<Badge variant={sp.pending ? 'medium' : 'muted'}>{sp.pending ? t('Moving') : sp.default ? t('22, the default') : t('Port :n', { n: sp.port })}</Badge>}>
            <SixSaid s={s} />
            {sp.pending ? (
                <div className="grid gap-4">
                    <Notice type="warn" title={t('Port :to waits to be confirmed', { to: sp.pending.port })}>
                        {t('SSH answers on both :from and :to until :until. Sign in through the new one now, in another window; when it works, confirm. If nobody confirms, it goes back to :from by itself.', { from: sp.pending.previous, to: sp.pending.port, until: dateTime(sp.pending.until) })}
                    </Notice>
                    <Terminal title={t('In another window')} lines={`ssh -p ${sp.pending.port} cipi@${host}`} />
                    {can && (
                        <FormActions>
                            <Button disabled={busy} onClick={() => ask({ title: t('Confirm port :to?', { to: sp.pending.port }), body: t('Port :from is closed in SSH and in the firewall. Confirm only after signing in through :to.', { from: sp.pending.previous, to: sp.pending.port }), confirm: t('I signed in — confirm'), run: () => void s.call('op', 'sshport.confirm') })}>
                                {t('Confirm port :to', { to: sp.pending.port })}
                            </Button>
                            <Button variant="outline" disabled={busy} onClick={() => void s.call('op', 'sshport.revert')}>
                                {t('Go back to :from', { from: sp.pending.previous })}
                            </Button>
                        </FormActions>
                    )}
                </div>
            ) : (
                <div className="grid gap-4">
                    <Details>
                        <Detail label={t('Port')} mono>
                            {sp.port}
                        </Detail>
                        <Detail label={t('Firewall')}>{sp.firewall_open === null ? t('not active') : sp.firewall_open ? t('open for it') : t('not open for it')}</Detail>
                        {sp.changed_at && <Detail label={t('Changed')}>{ago(sp.changed_at)}</Detail>}
                    </Details>
                    {can && (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                ask({
                                    title: t('Open SSH on port :n as well?', { n }),
                                    body: t('Nothing is closed yet: :from keeps answering until you confirm the new port after signing in through it — or for 30 minutes, then it goes back by itself.', { from: sp.port }),
                                    confirm: t('Open it'),
                                    run: () => {
                                        setPort('');
                                        void s.call('op', 'sshport.move', { port: n });
                                    },
                                });
                            }}
                        >
                            <Fields cols="@xl:grid-cols-[12rem_auto]">
                                <Field label={t('Move it to')} htmlFor="ssh-port" hint={t('22, or 1024 to 65535.')}>
                                    <Input id="ssh-port" type="number" min={22} max={65535} placeholder="2222" value={port} onChange={(e) => setPort(e.target.value)} />
                                </Field>
                                <FieldActions>
                                    <Button type="submit" variant="outline" disabled={busy || !valid || n === sp.port}>
                                        {t('Open the new port')}
                                    </Button>
                                </FieldActions>
                            </Fields>
                        </form>
                    )}
                </div>
            )}
        </Section>
    );
}

// ── Swap ─────────────────────────────────────────────────────────

export function SwapCard({ s, ask }: SectionProps) {
    const sw = s.state.six.swap;
    const can = Boolean(s.data.canManage);
    const busy = Boolean(s.state.jobRunning);
    const [size, setSize] = useState(`${Math.max(1, Math.round((sw.size_mb || 2048) / 1024))}G`);
    const [swappiness, setSwappiness] = useState(String(sw.swappiness ?? 10));
    const usedPct = sw.total_mb > 0 ? Math.round((sw.used_mb / sw.total_mb) * 100) : 0;

    return (
        <Section title={<Title Icon={HardDrive}>{t('Swap')}</Title>} description={t('Disk the kernel uses when memory runs out: slower than RAM, but a build or a peak slows down instead of a process being killed.')} actions={<Badge variant={sw.enabled ? 'success' : 'muted'}>{sw.enabled ? t('On') : t('Off')}</Badge>}>
            <div className="grid gap-4">
                {sw.enabled && (
                    <div className="grid gap-1.5">
                        <div className="flex items-baseline justify-between text-sm">
                            <span>{t(':used of :total in use', { used: `${number(sw.used_mb)} MB`, total: `${number(sw.total_mb)} MB` })}</span>
                            <span className="text-xs text-muted-foreground num">{usedPct}%</span>
                        </div>
                        <div className="h-1.5 bg-muted" role="img" aria-label={`${usedPct}%`}>
                            <div className={cn('h-full', usedPct > 70 ? 'bg-warning' : 'bg-[var(--series-1)]')} style={{ width: `${usedPct}%` }} />
                        </div>
                        <p className="text-xs text-muted-foreground">{t(':file · RAM :ram MB', { file: sw.file, ram: number(sw.ram_mb) })}</p>
                    </div>
                )}
                {can ? (
                    <>
                        <Fields cols="grid-cols-2 @2xl:grid-cols-[10rem_auto_10rem_auto]">
                            <Field label={t('Size')} htmlFor="swap-size" hint={t('2G, 512M')}>
                                <Input id="swap-size" className="font-mono" value={size} onChange={(e) => setSize(e.target.value)} />
                            </Field>
                            <FieldActions>
                                <Button variant="outline" disabled={busy || !/^[1-9][0-9]{0,5}[mMgG]$/.test(size)} onClick={() => ask({ title: t('Make the swap :size?', { size }), body: t('What is in swap now goes back to memory first: on a busy server, do it at a quiet hour.'), confirm: t('Resize'), run: () => void s.call('op', 'swap.resize', { size }) })}>
                                    {sw.exists ? t('Resize') : t('Create')}
                                </Button>
                            </FieldActions>
                            <Field label={t('Swappiness')} htmlFor="swap-swappiness" hint={t('0–100: low keeps memory first.')}>
                                <Input id="swap-swappiness" type="number" min={0} max={100} value={swappiness} onChange={(e) => setSwappiness(e.target.value)} />
                            </Field>
                            <FieldActions>
                                <Button variant="outline" disabled={busy || String(sw.swappiness) === swappiness} onClick={() => void s.call('op', 'swap.swappiness', { value: Number(swappiness) })}>
                                    {t('Set')}
                                </Button>
                            </FieldActions>
                        </Fields>
                        {sw.exists && (
                            <div>
                                <Button variant="ghost" size="sm" className={cn('-ml-2.5', sw.enabled && 'text-danger')} disabled={busy} onClick={() => ask({ title: sw.enabled ? t('Turn swap off?') : t('Turn swap on?'), body: sw.enabled ? t('Its pages go back to memory; with too little free, processes can be killed. The file is kept.') : t('The file is used again.'), confirm: sw.enabled ? t('Turn off') : t('Turn on'), danger: sw.enabled, run: () => void s.call('op', 'swap.state', { enabled: !sw.enabled }) })}>
                                    {sw.enabled ? t('Turn swap off') : t('Turn swap on')}
                                </Button>
                            </div>
                        )}
                    </>
                ) : (
                    <p className="text-sm">{t('Swappiness :n.', { n: sw.swappiness })}</p>
                )}
            </div>
        </Section>
    );
}

// ── Log forwarding ───────────────────────────────────────────────

/** Where the logs are copied, and a test line. Choosing the server they go to is root's, at the shell. */
export function LogForwardCard({ s }: SectionProps) {
    const lf = s.state.six.logforward;
    const can = Boolean(s.data.canManage);
    const [all, setAll] = useState(false);
    const following: string[] = lf.following ?? [];

    return (
        <Section title={<Title Icon={Send}>{t('Log forwarding')}</Title>} description={t('A copy of the logs — the system’s, nginx’s, the apps’ — sent as they are written to a syslog server of your own: a SIEM, Graylog, Papertrail. Nothing on this server changes.')} actions={<Badge variant={lf.enabled ? (lf.rsyslog_running ? 'success' : 'high') : 'muted'}>{lf.enabled ? (lf.rsyslog_running ? t('On') : t('rsyslog stopped')) : t('Off')}</Badge>}>
            <SixSaid s={s} />
            {lf.enabled ? (
                <div className="grid gap-4">
                    <Details>
                        <Detail label={t('To')} mono>
                            {`${lf.host}:${lf.port}`}
                        </Detail>
                        <Detail label={t('Over')}>{`${String(lf.protocol).toUpperCase()}${lf.tls ? ' + TLS' : ''}`}</Detail>
                        <Detail label={t('Apps')}>{lf.apps === 'all' ? t('every app') : (lf.apps as string[]).join(', ')}</Detail>
                        <Detail label={t('Since')}>{lf.since ? ago(lf.since) : '—'}</Detail>
                        <Detail label={t('Files followed')}>
                            {tn(following.length, ':count file', ':count files')}
                            {following.length > 0 && (
                                <button type="button" className="ml-2 text-signal underline-offset-2 hover:underline" onClick={() => setAll((v) => !v)}>
                                    {all ? t('hide') : t('show')}
                                </button>
                            )}
                            {all && <span className="mt-1 block font-mono text-xs [overflow-wrap:anywhere] text-muted-foreground">{following.join('  ')}</span>}
                        </Detail>
                    </Details>
                    {can && (
                        <FormActions>
                            <Button variant="outline" disabled={s.isBusy('op')} onClick={() => void s.call('op', 'logforward.test')}>
                                <Send /> {t('Send a test line')}
                            </Button>
                        </FormActions>
                    )}
                </div>
            ) : (
                <p className="text-sm text-muted-foreground">{t('Off: the logs stay on this server.')}</p>
            )}
            <p className="mt-4 text-xs leading-relaxed text-muted-foreground">{tx('Where they go is set by root at the shell — `sudo cipi logs forward syslog logs.example.net:6514 --tls` — never from the panel: a panel that could point the logs elsewhere could hide what it did.')}</p>
        </Section>
    );
}

// ── Point-in-time recovery ───────────────────────────────────────

function Recover({ s, db, onClose }: SectionProps & { db: Record<string, any>; onClose: () => void }) {
    const [mode, setMode] = useState('ago');
    const [ago_, setAgo] = useState('15m');
    const [to, setTo] = useState('');
    const [as, setAs] = useState('');

    return (
        <Modal title={t('Recover :db', { db: db.name })} subtitle={t('Into a new database beside it, as it was at a moment: the one in use is never touched. Compare, then copy back what you need.')} onClose={onClose}>
            <ModalBody className="grid gap-4">
                <p className="text-sm text-muted-foreground">{t('Any second from :from to now.', { from: dateTime(db.from) })}</p>
                <Segmented
                    label={t('The moment')}
                    className="w-fit"
                    options={[
                        { value: 'ago', label: 'Some time ago' },
                        { value: 'to', label: 'At a date and time' },
                    ]}
                    value={mode}
                    onChange={setMode}
                />
                {mode === 'ago' ? (
                    <Field label={t('How long ago')} htmlFor="pitr-ago" hint={t('90s, 15m, 2h, 1d — before the mistake.')}>
                        <Input id="pitr-ago" className="max-w-40 font-mono" value={ago_} onChange={(e) => setAgo(e.target.value)} />
                    </Field>
                ) : (
                    <Field label={t('At')} htmlFor="pitr-to" hint={t('The server’s time (UTC).')}>
                        <Input id="pitr-to" type="datetime-local" step={1} className="w-fit" value={to} onChange={(e) => setTo(e.target.value)} />
                    </Field>
                )}
                <Field
                    label={
                        <>
                            {t('Name of the new database')} <Optional />
                        </>
                    }
                    htmlFor="pitr-as"
                    hint={t(':db_ and the moment, if empty.', { db: db.name })}
                >
                    <Input id="pitr-as" className="font-mono" placeholder={`${db.name}_recovered`} value={as} onChange={(e) => setAs(e.target.value)} />
                </Field>
                <p className="text-xs leading-relaxed text-muted-foreground">{t('Its user and password are shown once when it ends; a new password can be set from the Databases page.')}</p>
            </ModalBody>
            <ModalFooter>
                <Button variant="outline" onClick={onClose}>
                    {t('Cancel')}
                </Button>
                <Button
                    disabled={mode === 'ago' ? !/^[1-9][0-9]*[smhd]$/.test(ago_) : to === ''}
                    onClick={() => {
                        onClose();
                        void s.call('op', 'pitr.recover', { name: db.name, ...(mode === 'ago' ? { ago: ago_ } : { to: to.replace('T', ' ') }), ...(as.trim() ? { as: as.trim() } : {}) });
                    }}
                >
                    <History /> {t('Recover')}
                </Button>
            </ModalFooter>
        </Modal>
    );
}

export function PitrCard(props: SectionProps) {
    const { s, ask } = props;
    const pt = s.state.six.pitr;
    const can = Boolean(s.data.canManage);
    const busy = Boolean(s.state.jobRunning);
    const [days, setDays] = useState(String(pt.days ?? 7));
    const [recovering, setRecovering] = useState<Record<string, any> | null>(null);

    if (!pt.installed) {
        return null;
    }

    return (
        <Section flush title={<Title Icon={DatabaseBackup}>{t('Point-in-time recovery')}</Title>} description={t('A MariaDB or MySQL database back as it was at any second of the last days — the moment before a DELETE without a WHERE — from a base taken every night and the binary log since.')} actions={<Badge variant={pt.enabled ? 'success' : 'muted'}>{pt.enabled ? t(':n days', { n: pt.days }) : t('Off')}</Badge>}>
            <div className="grid gap-4 p-5">
                {pt.restart_needed && <Notice type="warn">{t('The database server must be restarted for the binary log to be :state: it is done at the next restart from the Services tab.', { state: pt.enabled ? t('on') : t('off') })}</Notice>}
                {pt.enabled ? (
                    <p className="text-sm">{t('On since :since · binary log :fmt, :n files, :size · bases :bases', { since: pt.since ? ago(pt.since) : '—', fmt: pt.binlog_format ?? '—', n: pt.binlogs?.count ?? 0, size: bytes(pt.binlogs?.bytes ?? 0), bases: bytes(pt.bases_bytes ?? 0) })}</p>
                ) : (
                    <p className="text-sm text-muted-foreground">{t('Off. Turning it on writes the binary log (a little more disk and I/O) and restarts the database server once.')}</p>
                )}
                {can && (
                    <Fields cols="@xl:grid-cols-[10rem_auto]">
                        <Field label={t('Days kept')} htmlFor="pitr-days">
                            <NativeSelect id="pitr-days" value={days} onChange={(e) => setDays(e.target.value)}>
                                {[1, 3, 7, 14, 30].map((d) => (
                                    <option key={d} value={d}>
                                        {tn(d, ':count day', ':count days')}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <FieldActions>
                            {pt.enabled ? (
                                <>
                                    <Button variant="outline" disabled={busy || String(pt.days) === days} onClick={() => void s.call('op', 'pitr.on', { days: Number(days) })}>
                                        {t('Keep :n days', { n: days })}
                                    </Button>
                                    <Button variant="outline" disabled={busy} onClick={() => void s.call('op', 'pitr.base')}>
                                        {t('Take a base now')}
                                    </Button>
                                    <Button variant="ghost" className="text-danger" disabled={busy} onClick={() => ask({ title: t('Turn point-in-time recovery off?'), body: t('The binary log stops at the next restart of the database server. What is kept is kept until it is older than the days kept; to delete it now, it is the shell’s: cipi db pitr off --purge.'), confirm: t('Turn off'), danger: true, run: () => void s.call('op', 'pitr.off') })}>
                                        {t('Turn off')}
                                    </Button>
                                </>
                            ) : (
                                <Button disabled={busy} onClick={() => ask({ title: t('Turn point-in-time recovery on?'), body: t('The database server restarts once — a few seconds — and a base of every database is taken.'), confirm: t('Turn on'), run: () => void s.call('op', 'pitr.on', { days: Number(days) }) })}>
                                    {t('Turn on')}
                                </Button>
                            )}
                        </FieldActions>
                    </Fields>
                )}
            </div>
            {(pt.databases ?? []).length > 0 && pt.enabled && (
                <Table className="border-t">
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Database')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">{t('From')}</TableHead>
                            <TableHead className="hidden text-right @2xl:table-cell">{t('Bases')}</TableHead>
                            {can && <TableHead className="text-right">{t('Actions')}</TableHead>}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {pt.databases.map((db: Record<string, any>) => (
                            <TableRow key={db.name}>
                                <TableCell className="align-top">
                                    <span className="font-mono text-[0.8125rem] leading-5 font-medium">{db.name}</span>
                                    {db.app && <span className="block text-xs text-muted-foreground">{db.app}</span>}
                                </TableCell>
                                <TableCell className="hidden align-top text-sm leading-5 @xl:table-cell">{db.from ? dateTime(db.from) : <span className="text-muted-foreground">{t('no base yet')}</span>}</TableCell>
                                <TableCell className="hidden text-right align-top text-sm leading-5 num @2xl:table-cell">
                                    {db.bases} <span className="block text-xs text-muted-foreground">{bytes(db.bytes)}</span>
                                </TableCell>
                                {can && (
                                    <TableCell className="align-top">
                                        <TableActions>
                                            <Button variant="ghost" size="sm" className="-my-1.5" disabled={busy || !db.from} onClick={() => setRecovering(db)}>
                                                {t('Recover…')}
                                            </Button>
                                        </TableActions>
                                    </TableCell>
                                )}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
            {recovering && <Recover {...props} db={recovering} onClose={() => setRecovering(null)} />}
        </Section>
    );
}

// ── The slow query log ───────────────────────────────────────────

export function SlowLogCard({ s, ask }: SectionProps) {
    const sl = s.state.six.slowlog;
    const can = Boolean(s.data.canManage);
    const busy = Boolean(s.state.jobRunning);
    const [seconds, setSeconds] = useState(String(sl.seconds ?? 1));
    const [noIndex, setNoIndex] = useState(Boolean(sl.not_using_indexes));
    const digest = s.state.six.slowDigest;

    return (
        <Section title={<Title Icon={Turtle}>{t('Slow query log')}</Title>} description={t('The queries of MariaDB or MySQL that took longer than a limit, grouped by their shape: what to index, what to rewrite.')} actions={<Badge variant={sl.enabled ? 'success' : 'muted'}>{sl.enabled ? t('Over :n s', { n: sl.seconds }) : t('Off')}</Badge>}>
            <div className="grid gap-4">
                {can && (
                    <>
                        <Fields cols="@xl:grid-cols-[10rem_auto]">
                            <Field label={t('Slower than')} htmlFor="slow-seconds">
                                <div className="flex items-center gap-2">
                                    <Input id="slow-seconds" type="number" min={0.1} step={0.1} value={seconds} onChange={(e) => setSeconds(e.target.value)} />
                                    <span className="text-sm text-muted-foreground">s</span>
                                </div>
                            </Field>
                            <FieldActions>
                                <Button variant="outline" disabled={busy || Number(seconds) <= 0} onClick={() => void s.call('op', 'slowlog.on', { seconds: Number(seconds), no_index: noIndex })}>
                                    {sl.enabled ? t('Save') : t('Turn on')}
                                </Button>
                                {sl.enabled && (
                                    <Button variant="ghost" disabled={busy} onClick={() => void s.call('op', 'slowlog.off')}>
                                        {t('Turn off')}
                                    </Button>
                                )}
                            </FieldActions>
                        </Fields>
                        <Check checked={noIndex} onCheckedChange={(on) => setNoIndex(on === true)}>
                            {t('Every query that uses no index too, however fast — noisy, for a while')}
                        </Check>
                    </>
                )}
                {sl.enabled && (
                    <div className="flex flex-wrap items-center gap-2 border-t pt-4">
                        <Button variant="outline" disabled={s.isBusy('opRead')} onClick={() => void s.call('opRead', 'slowDigest', 'slowlog.digest', { range: '24h', top: 10 })}>
                            <Clock3 /> {t('The slowest of the last 24 hours')}
                        </Button>
                        <span className="text-xs text-muted-foreground">{t(':size logged', { size: bytes(sl.size_bytes) })}</span>
                        {can && sl.size_bytes > 0 && (
                            <Button variant="ghost" size="sm" className="-mr-2.5 ml-auto" disabled={busy} onClick={() => ask({ title: t('Empty the slow query log?'), body: t('What it has is deleted.'), confirm: t('Empty it'), danger: true, run: () => void s.call('op', 'slowlog.clear') })}>
                                {t('Empty it')}
                            </Button>
                        )}
                    </div>
                )}
                <SlotError s={s} slot="slowDigest" />
                {digest && (
                    <div className="grid gap-3">
                        <p className="text-sm">{digest.queries === 0 ? t('None in the last 24 hours.') : t(':n slow queries, :sec s in all, :shapes shapes', { n: number(digest.queries), sec: number(Math.round(digest.seconds)), shapes: digest.shapes })}</p>
                        <ul className="divide-y border">
                            {(digest.top ?? []).map((q: Record<string, any>) => (
                                <li key={q.fingerprint ?? q.query} className="grid gap-1 px-3 py-2.5">
                                    <code className="font-mono text-xs leading-relaxed [overflow-wrap:anywhere]">{q.query}</code>
                                    <span className="text-xs text-muted-foreground">
                                        {t(':count× · :avg s on average, :max s at most · :db', { count: number(q.count), avg: q.avg_seconds, max: q.max_seconds, db: q.database ?? '—' })}
                                    </span>
                                    {q.hint && <span className="text-xs text-warning">{q.hint}</span>}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </div>
        </Section>
    );
}
