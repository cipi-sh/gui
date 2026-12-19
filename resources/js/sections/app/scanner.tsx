import { Bug, ChevronDown, FileText, Play, Printer, Radar, Settings2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Check, Detail, Details, NativeSelect } from '@/components/details';
import { Field, Fields, FormActions } from '@/components/field';
import { FilterMenu } from '@/components/filter-menu';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Cards, Section, Spinner, TableActions } from '@/components/page';
import { RowActions } from '@/components/row-actions';
import { SixGate, SixSaid, SlotError, Tile, Title } from '@/components/six';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ago, dateTime } from '@/lib/format';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import type { SectionProps } from './types';

type Issue = { code: string; status: string; severity: string; category: string; title: string; evidence: string; remedy: string; ref: string; source: string; first_seen: string; last_seen: string; seen: number; note: string; count?: number };
type Report = { id: string; finished_at: string; duration_s: number; profile: string; trigger: string; score: number; grade: string; summary: Record<string, number> };

export const SEVERITY: Record<string, 'high' | 'medium' | 'low' | 'muted'> = { critical: 'high', high: 'high', medium: 'medium', low: 'low' };
const STATUS: Record<string, ['high' | 'medium' | 'success' | 'muted', string]> = { open: ['high', 'open'], ack: ['medium', 'acknowledged'], fixed: ['success', 'fixed'], false_positive: ['muted', 'false positive'] };
const GRADE: Record<string, string> = { A: 'text-signal', B: 'text-signal', C: 'text-warning', D: 'text-warning', E: 'text-danger', F: 'text-danger' };
const DAYS: [string, string][] = [
    ['mon', 'Monday'],
    ['tue', 'Tuesday'],
    ['wed', 'Wednesday'],
    ['thu', 'Thursday'],
    ['fri', 'Friday'],
    ['sat', 'Saturday'],
    ['sun', 'Sunday'],
];

/** The score of the last scan as a grade: a letter to read at a glance, the number beside it. */
export function Grade({ grade, score }: { grade?: string | null; score?: number | null }) {
    return grade ? (
        <span className="flex items-baseline gap-2">
            <span className={cn('font-bold', GRADE[grade] ?? '')}>{grade}</span>
            <span className="text-sm font-normal text-muted-foreground num">{score}/100</span>
        </span>
    ) : (
        <span className="text-muted-foreground">—</span>
    );
}

/** Open a report as a page of its own, ready to print — which is also how it becomes a PDF. */
function printable(html: string) {
    const page = window.open('', '_blank');
    if (!page) {
        return;
    }
    page.document.open();
    page.document.write(html);
    page.document.close();
    page.focus();
    setTimeout(() => page.print(), 300);
}

/** Give the person a file made here, in the page: the report as the JSON it is. */
function download(name: string, text: string, type = 'application/json') {
    const url = URL.createObjectURL(new Blob([text], { type }));
    const link = Object.assign(document.createElement('a'), { href: url, download: name });
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function Settings({ s, can }: SectionProps & { can: boolean }) {
    const st = s.state;
    const live = st.six.scanner;
    const [form, setForm] = useState({ profile: live.profile, schedule: live.schedule, at: live.at ?? '03:30', day: live.day ?? 'mon', notify: live.notify, min_severity: live.min_severity, errors: live.errors });
    const key = JSON.stringify([live.profile, live.schedule, live.at, live.day, live.notify, live.min_severity, live.errors]);
    useEffect(() => setForm({ profile: live.profile, schedule: live.schedule, at: live.at ?? '03:30', day: live.day ?? 'mon', notify: live.notify, min_severity: live.min_severity, errors: live.errors }), [key]); // eslint-disable-line react-hooks/exhaustive-deps
    const set = (patch: Partial<typeof form>) => setForm((now) => ({ ...now, ...patch }));
    const [purge, setPurge] = useState(false);
    const [turningOff, setTurningOff] = useState(false);
    const settings = { ...form, ...(form.schedule !== 'weekly' ? { day: undefined } : {}), ...(form.schedule === 'off' ? { at: undefined } : {}) };

    return (
        <Section
            title={<Title Icon={Settings2}>{t('When it scans')}</Title>}
            description={t('A scan looks at the app from the outside — through 127.0.0.1, never over the Internet — and at its files: what is exposed, outdated or misconfigured, for this kind of app. What it finds becomes an issue with a code, kept until it is fixed.')}
            actions={<Badge variant={live.enabled ? 'success' : 'muted'}>{live.enabled ? t('On') : t('Off')}</Badge>}
        >
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('op', live.enabled ? 'secscan.set' : 'secscan.on', live.enabled ? { settings } : settings);
                }}
            >
                <Fields cols="grid-cols-2 @2xl:grid-cols-4">
                    <Field label={t('Depth')} htmlFor="scan-profile">
                        <NativeSelect id="scan-profile" disabled={!can} value={form.profile} onChange={(e) => set({ profile: e.target.value })}>
                            <option value="quick">{t('Quick — Cipi’s own checks')}</option>
                            <option value="standard">{t('Standard — with the engines')}</option>
                            <option value="deep">{t('Deep — every engine, slower')}</option>
                        </NativeSelect>
                    </Field>
                    <Field label={t('How often')} htmlFor="scan-schedule">
                        <NativeSelect id="scan-schedule" disabled={!can} value={form.schedule} onChange={(e) => set({ schedule: e.target.value })}>
                            <option value="daily">{t('Every day')}</option>
                            <option value="weekly">{t('Every week')}</option>
                            <option value="monthly">{t('Every month')}</option>
                            <option value="off">{t('Only by hand')}</option>
                        </NativeSelect>
                    </Field>
                    {form.schedule === 'weekly' && (
                        <Field label={t('Day')} htmlFor="scan-day">
                            <NativeSelect id="scan-day" disabled={!can} value={form.day} onChange={(e) => set({ day: e.target.value })}>
                                {DAYS.map(([value, name]) => (
                                    <option key={value} value={value}>
                                        {t(name)}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}
                    {form.schedule !== 'off' && (
                        <Field label={t('At')} htmlFor="scan-at">
                            <Input id="scan-at" type="time" disabled={!can} value={form.at} onChange={(e) => set({ at: e.target.value })} />
                        </Field>
                    )}
                </Fields>
                <Fields cols="grid-cols-2">
                    <Field label={t('Notify')} htmlFor="scan-notify" hint={t('Through the server’s notification channels.')}>
                        <NativeSelect id="scan-notify" disabled={!can} value={form.notify} onChange={(e) => set({ notify: e.target.value })}>
                            <option value="issues">{t('When something new is found')}</option>
                            <option value="always">{t('After every scan')}</option>
                            <option value="off">{t('Never')}</option>
                        </NativeSelect>
                    </Field>
                    <Field label={t('From severity')} htmlFor="scan-min" hint={t('What is less serious is in the report, not in the notification.')}>
                        <NativeSelect id="scan-min" disabled={!can || form.notify === 'off'} value={form.min_severity} onChange={(e) => set({ min_severity: e.target.value })}>
                            {['low', 'medium', 'high', 'critical'].map((severity) => (
                                <option key={severity} value={severity}>
                                    {t(severity)}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </Fields>
                <Check disabled={!can} checked={form.errors === 'on'} onCheckedChange={(on) => set({ errors: on === true ? 'on' : 'off' })}>
                    <span className="block font-medium">{t('Read the app’s own errors too')}</span>
                    <span className="block text-xs leading-relaxed text-muted-foreground">{t('Exceptions in its logs become issues like the others: one for each kind, with how often it happens.')}</span>
                </Check>
                {can ? (
                    <FormActions>
                        <Button type="submit" disabled={Boolean(st.jobRunning) || s.isBusy('op')}>
                            {live.enabled ? t('Save') : t('Turn the scanner on')}
                        </Button>
                        {live.enabled && (
                            <Button type="button" variant="outline" className="text-danger" disabled={Boolean(st.jobRunning)} onClick={() => setTurningOff(true)}>
                                {t('Turn off')}
                            </Button>
                        )}
                    </FormActions>
                ) : (
                    <p className="text-sm text-muted-foreground">{t('Changing it needs the Edit ability on this app.')}</p>
                )}
                {live.enabled && live.next && <p className="text-xs text-muted-foreground">{t('Next scan: :when, the server’s time.', { when: live.next })}</p>}
            </form>
            {turningOff && (
                <Modal title={t('Turn the scanner off for this app?')} onClose={() => setTurningOff(false)}>
                    <ModalBody className="grid gap-4">
                        <p className="text-sm text-muted-foreground">{t('Its schedule is removed. Its reports and its register of issues are kept, unless you delete them now.')}</p>
                        <Check checked={purge} onCheckedChange={(on) => setPurge(on === true)}>
                            {t('Delete its reports and its issues too')}
                        </Check>
                    </ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => setTurningOff(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={() => {
                                setTurningOff(false);
                                void s.call('op', 'secscan.off', purge ? { purge: true } : {});
                            }}
                        >
                            {t('Turn off')}
                        </Button>
                    </ModalFooter>
                </Modal>
            )}
        </Section>
    );
}

/** Start a scan by hand: the three that run by themselves, and the one that never does. */
function ScanNow({ s, ask, can }: SectionProps & { can: boolean }) {
    const st = s.state;
    const live = st.six.scanner;
    const engines: any[] = st.six.tools?.engines ?? [];
    const zap = engines.find((engine) => engine.id === 'zap')?.installed;
    const [profile, setProfile] = useState<string>(live.profile ?? 'standard');
    const start = () =>
        profile === 'pentest'
            ? ask({
                  title: t('Run a penetration test against this app?'),
                  body: t('ZAP’s active scan submits the app’s forms and follows its links with made-up input: it can create records, send mail and trip rate limits. Run it on an app whose data you can afford to change — a staging copy — and never by a schedule.'),
                  confirm: t('I understand — start it'),
                  danger: true,
                  run: () => void s.call('op', 'secscan.scan', { profile, pentest_confirmed: true }),
              })
            : void s.call('op', 'secscan.scan', { profile });

    return (
        <Section title={<Title Icon={Radar}>{t('Scan now')}</Title>} description={t('It carries on at the server; the report is here when it ends.')}>
            <div className="grid gap-4">
                <Field label={t('Depth')} htmlFor="scan-now-profile">
                    <NativeSelect id="scan-now-profile" disabled={!can} value={profile} onChange={(e) => setProfile(e.target.value)}>
                        <option value="quick">{t('Quick')}</option>
                        <option value="standard">{t('Standard')}</option>
                        <option value="deep">{t('Deep')}</option>
                        <option value="pentest" disabled={!zap}>
                            {t('Penetration test (ZAP)')}
                            {!zap ? ` — ${t('not installed')}` : ''}
                        </option>
                    </NativeSelect>
                </Field>
                {profile === 'pentest' && <Notice type="warn">{t('It submits forms and changes data. By hand only, with a confirmation: it cannot be scheduled.')}</Notice>}
                {can ? (
                    <div>
                        <Button variant="outline" disabled={!live.enabled || Boolean(st.jobRunning)} onClick={start}>
                            <Play /> {t('Start the scan')}
                        </Button>
                    </div>
                ) : (
                    <p className="text-sm text-muted-foreground">{t('Starting a scan needs the Edit ability on this app.')}</p>
                )}
                {!live.enabled && <p className="text-xs text-muted-foreground">{t('Turn the scanner on first.')}</p>}
                <Details className="text-xs leading-5">
                    <Detail label={t('Last scan')}>{live.last ? `${ago(live.last.at)} · ${t(live.last.profile)}` : t('never')}</Detail>
                    <Detail label={t('Engines')}>
                        {engines.filter((engine) => engine.installed).length === 0 ? (
                            t('none: Cipi’s own checks only')
                        ) : (
                            <span className="flex flex-wrap gap-1">
                                {engines
                                    .filter((engine) => engine.installed)
                                    .map((engine) => (
                                        <Badge key={engine.id} variant="muted" className="font-mono">
                                            {engine.id}
                                        </Badge>
                                    ))}
                            </span>
                        )}
                    </Detail>
                </Details>
            </div>
        </Section>
    );
}

function Issues({ s, can }: SectionProps & { can: boolean }) {
    const st = s.state;
    const data = st.six.issues ?? { issues: [], by_status: {} };
    const issues: Issue[] = data.issues ?? [];
    const by: Record<string, number> = data.by_status ?? {};
    const [status, setStatus] = useState('active');
    const [open, setOpen] = useState<string | null>(null);
    const [marking, setMarking] = useState<{ issue: Issue; to: string } | null>(null);
    const [note, setNote] = useState('');
    const read = (next: string) => {
        setStatus(next);
        void s.call('opRead', 'issues', 'secscan.issues', { status: next });
    };
    const mark = () => {
        if (marking) {
            void s.call('op', 'secscan.issue', { code: marking.issue.code, status: marking.to, ...(note.trim() !== '' ? { note: note.trim() } : {}) }).then(() => s.call('opRead', 'issues', 'secscan.issues', { status }));
            setMarking(null);
            setNote('');
        }
    };
    const MARKS: Record<string, [string, string]> = {
        ack: ['Acknowledge', 'It is known and accepted for now: it stays open, and stops being new.'],
        fixed: ['Mark as fixed', 'The next scan checks: found again, it reopens by itself.'],
        'false-positive': ['Not an issue', 'The check is wrong here: it is not counted, and not reported again.'],
        reopen: ['Reopen', 'It counts again.'],
    };

    return (
        <Section
            flush
            title={<Title Icon={Bug}>{t('Issues')}</Title>}
            description={t('What the scans found and nobody closed yet. An issue keeps its code from the day it is found to the day a scan no longer finds it.')}
            actions={
                <FilterMenu
                    name={t('Status')}
                    value={status}
                    onChange={(next) => read(String(next))}
                    options={[
                        { value: 'active', label: t('Open and acknowledged'), count: (by.open ?? 0) + (by.ack ?? 0) },
                        { value: 'fixed', label: t('Fixed'), count: by.fixed ?? 0 },
                        { value: 'false_positive', label: t('Not an issue'), count: by.false_positive ?? 0 },
                        { value: 'all', label: t('All'), count: Object.values(by).reduce((sum, n) => sum + n, 0) },
                    ]}
                />
            }
        >
            <SlotError s={s} slot="issues" />
            {issues.length === 0 ? (
                <p className="p-5 text-sm text-muted-foreground">{status === 'active' ? t('Nothing open. Either the app is in good shape, or it has not been scanned yet.') : t('None.')}</p>
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Issue')}</TableHead>
                            <TableHead className="hidden @3xl:table-cell">{t('Kind')}</TableHead>
                            <TableHead className="hidden @2xl:table-cell">{t('Found')}</TableHead>
                            <TableHead className="text-right">{t('Actions')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {issues.map((issue) => {
                            const [tone, label] = STATUS[issue.status] ?? ['muted', issue.status];
                            const shown = open === issue.code;

                            return (
                                <TableRow key={issue.code}>
                                    <TableCell className="align-top whitespace-normal">
                                        {/* The line with the code opens the issue; its title reads under it, and opens it too. */}
                                        <button type="button" className="flex items-center gap-2 text-left" aria-expanded={shown} aria-label={t('Details of :code', { code: issue.code })} onClick={() => setOpen(shown ? null : issue.code)}>
                                            <ChevronDown className={cn('size-4 shrink-0 text-muted-foreground transition-transform', !shown && '-rotate-90')} />
                                            <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                                <span className="font-mono text-xs font-medium">{issue.code}</span>
                                                <Badge variant={SEVERITY[issue.severity] ?? 'muted'}>{t(issue.severity)}</Badge>
                                                {issue.status !== 'open' && <Badge variant={tone}>{t(label)}</Badge>}
                                            </span>
                                        </button>
                                        <p className="mt-1 ml-6 cursor-pointer text-sm font-medium hover:underline" onClick={() => setOpen(shown ? null : issue.code)}>
                                            {tServer(issue.title)}
                                        </p>
                                        {shown && (
                                            <div className="mt-3 ml-6 grid gap-3 border-l-2 pl-4 text-sm">
                                                <div>
                                                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{t('What was seen')}</p>
                                                    <p className="mt-1 font-mono text-xs leading-relaxed [overflow-wrap:anywhere]">{issue.evidence || '—'}</p>
                                                </div>
                                                {issue.remedy !== '' && (
                                                    <div>
                                                        <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{t('What to do')}</p>
                                                        <p className="mt-1 leading-relaxed">{tServer(issue.remedy)}</p>
                                                    </div>
                                                )}
                                                {issue.note !== '' && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {t('Note')}: {issue.note}
                                                    </p>
                                                )}
                                                <p className="text-xs text-muted-foreground">
                                                    {t('Found by :source · seen in :n scans · last :when', { source: issue.source, n: issue.seen, when: ago(issue.last_seen) })}
                                                    {issue.ref !== '' && (
                                                        <>
                                                            {' · '}
                                                            <a href={issue.ref} target="_blank" rel="noopener noreferrer" className="text-signal underline-offset-2 hover:underline">
                                                                {t('Read more')}
                                                            </a>
                                                        </>
                                                    )}
                                                </p>
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="hidden align-top text-sm leading-[1.375rem] text-muted-foreground @3xl:table-cell">{t(issue.category)}</TableCell>
                                    <TableCell className="hidden align-top text-sm leading-[1.375rem] whitespace-nowrap text-muted-foreground @2xl:table-cell" title={issue.first_seen}>
                                        {ago(issue.first_seen)}
                                        {issue.count ? <span className="block text-xs">{tn(issue.count, ':count time', ':count times')}</span> : null}
                                    </TableCell>
                                    {/* The buttons stand on the line of the code, not in the middle of a row that may be open. */}
                                    <TableCell className="align-top [&>div]:-mt-1.5">
                                        {can && (
                                            <RowActions
                                                from="xl"
                                                name={issue.code}
                                                actions={
                                                    issue.status === 'open' || issue.status === 'ack'
                                                        ? [
                                                              ...(issue.status === 'open' ? [{ key: 'ack', label: t('Acknowledge'), some: true, run: () => setMarking({ issue, to: 'ack' }) }] : []),
                                                              { key: 'fixed', label: t('Fixed'), run: () => setMarking({ issue, to: 'fixed' }) },
                                                              { key: 'fp', label: t('Not an issue'), more: true, run: () => setMarking({ issue, to: 'false-positive' }) },
                                                          ]
                                                        : [{ key: 'reopen', label: t('Reopen'), run: () => setMarking({ issue, to: 'reopen' }) }]
                                                }
                                            />
                                        )}
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            )}
            {marking && (
                <Modal title={`${t(MARKS[marking.to][0])} — ${marking.issue.code}`} subtitle={tServer(marking.issue.title)} onClose={() => setMarking(null)}>
                    <ModalBody className="grid gap-4">
                        <p className="text-sm text-muted-foreground">{t(MARKS[marking.to][1])}</p>
                        <Field label={t('Note')} htmlFor="issue-note" hint={t('Why, for whoever reads the register after you. It is kept with the issue.')}>
                            <Input id="issue-note" maxLength={300} autoFocus value={note} onChange={(e) => setNote(e.target.value)} />
                        </Field>
                    </ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => setMarking(null)}>
                            {t('Cancel')}
                        </Button>
                        <Button onClick={mark}>{t(MARKS[marking.to][0])}</Button>
                    </ModalFooter>
                </Modal>
            )}
        </Section>
    );
}

/** One report, whole: its checks by result, the engines that ran — and the three ways to take it away. */
function ReportView({ s, onClose }: { s: SectionProps['s']; onClose: () => void }) {
    const report = s.state.six.report;
    const page = s.state.six.reportPage;
    const asked = useRef(false);
    // The printable page arrives after it is asked for: it is opened once, when it does.
    useEffect(() => {
        if (asked.current && page?.output) {
            asked.current = false;
            printable(String(page.output));
        }
    }, [page]);
    if (!report) {
        return (
            <Modal title={t('Report')} size="xl" onClose={onClose}>
                <ModalBody>
                    <SlotError s={s} slot="report" />
                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                        <Spinner /> {t('Reading the report…')}
                    </p>
                </ModalBody>
            </Modal>
        );
    }
    const checks: any[] = report.checks ?? [];
    const groups: [string, string, any[]][] = [
        ['fail', 'Failed', checks.filter((c) => c.status === 'fail')],
        ['pass', 'Passed', checks.filter((c) => c.status === 'pass')],
        ['skip', 'Not run', checks.filter((c) => c.status === 'skip')],
    ];

    return (
        <Modal title={t('Report :id', { id: report.id })} subtitle={`${report.domain} · ${dateTime(report.finished_at)} · ${t(report.profile)} · ${tn(Math.round(report.duration_s), ':count second', ':count seconds')}`} size="xl" onClose={onClose}>
            <ModalBody className="grid gap-5">
                <div className="grid grid-cols-2 gap-3 @2xl:grid-cols-4">
                    <Tile label={t('Score')} value={<Grade grade={report.grade} score={report.score} />} />
                    <Tile label={t('Failed')} value={report.summary?.failed ?? 0} tone={(report.summary?.failed ?? 0) > 0 ? 'danger' : undefined} />
                    <Tile label={t('Passed')} value={report.summary?.passed ?? 0} />
                    <Tile label={t('New')} value={report.summary?.new ?? 0} tone={(report.summary?.new ?? 0) > 0 ? 'warning' : undefined} />
                </div>
                {groups
                    .filter(([, , rows]) => rows.length > 0)
                    .map(([key, name, rows]) => (
                        <div key={key}>
                            <p className="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                {t(name)} · {rows.length}
                            </p>
                            <ul className="divide-y border">
                                {rows.map((check) => (
                                    <li key={check.key} className="grid gap-1 px-3 py-2.5 text-sm">
                                        <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            {key === 'fail' && <Badge variant={SEVERITY[check.severity] ?? 'muted'}>{t(check.severity)}</Badge>}
                                            <span className="font-medium">{tServer(check.title)}</span>
                                            {check.issue && <span className="font-mono text-xs text-muted-foreground">{check.issue}</span>}
                                        </span>
                                        {check.evidence !== '' && <span className="font-mono text-xs text-muted-foreground [overflow-wrap:anywhere]">{check.evidence}</span>}
                                        {key === 'fail' && check.remedy !== '' && <span className="text-xs leading-relaxed">{tServer(check.remedy)}</span>}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                <div>
                    <p className="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">{t('What ran')}</p>
                    <ul className="grid gap-1 text-sm">
                        {(report.engines as any[]).map((engine) => (
                            <li key={engine.id} className="flex flex-wrap items-baseline justify-between gap-x-4">
                                <span>{engine.label}</span>
                                <span className="text-xs text-muted-foreground">
                                    {engine.ran ? `${tn(engine.findings, ':count finding', ':count findings')} · ${engine.seconds}s` : t('did not run')}
                                    {engine.note ? ` · ${engine.note}` : ''}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
                <p className="text-xs leading-relaxed text-muted-foreground">{tServer(report.disclaimer ?? '')}</p>
                <SlotError s={s} slot="reportPage" />
            </ModalBody>
            <ModalFooter>
                <Button variant="outline" onClick={() => download(`secscan-${report.app}-${report.id}.json`, JSON.stringify(report, null, 2))}>
                    <FileText /> JSON
                </Button>
                <Button
                    variant="outline"
                    disabled={s.isBusy('opRead')}
                    onClick={() => {
                        asked.current = true;
                        void s.call('opRead', 'reportPage', 'secscan.report.page', { id: report.id, format: 'html' });
                    }}
                >
                    <Printer /> {t('Print or save as PDF')}
                </Button>
                <Button onClick={onClose}>{t('Close')}</Button>
            </ModalFooter>
        </Modal>
    );
}

function Reports({ s }: SectionProps) {
    const reports: Report[] = Array.isArray(s.state.six.reports) ? s.state.six.reports : [];
    const [open, setOpen] = useState(false);
    const show = (id: string) => {
        setOpen(true);
        void s.call('opRead', 'report', 'secscan.report', { id });
    };

    return (
        <Section flush title={<Title Icon={FileText}>{t('Reports')}</Title>} description={t('One for each scan: every check with its result, as JSON to keep or a page to print.')}>
            <SlotError s={s} slot="reports" />
            {reports.length === 0 ? (
                <p className="p-5 text-sm text-muted-foreground">{t('No scan yet.')}</p>
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('When')}</TableHead>
                            <TableHead>{t('Score')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">{t('Open')}</TableHead>
                            <TableHead className="hidden @2xl:table-cell">{t('Depth')}</TableHead>
                            <TableHead className="hidden @3xl:table-cell">{t('Started')}</TableHead>
                            <TableHead className="text-right">{t('Actions')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {reports.map((report) => (
                            <TableRow key={report.id}>
                                <TableCell className="text-sm whitespace-nowrap @max-xl:whitespace-normal" title={report.finished_at}>
                                    {dateTime(report.finished_at)}
                                </TableCell>
                                <TableCell className="text-sm font-medium">
                                    <Grade grade={report.grade} score={report.score} />
                                </TableCell>
                                <TableCell className="hidden @xl:table-cell">
                                    <span className="flex gap-1">
                                        {(['critical', 'high', 'medium', 'low'] as const)
                                            .filter((severity) => (report.summary?.[severity] ?? 0) > 0)
                                            .map((severity) => (
                                                <Badge key={severity} variant={SEVERITY[severity]} title={t(severity)}>
                                                    {report.summary[severity]} {t(severity)}
                                                </Badge>
                                            ))}
                                    </span>
                                </TableCell>
                                <TableCell className="hidden text-sm text-muted-foreground @2xl:table-cell">{t(report.profile)}</TableCell>
                                <TableCell className="hidden text-sm text-muted-foreground @3xl:table-cell">{report.trigger === 'schedule' ? t('by its schedule') : t('by hand')}</TableCell>
                                <TableCell>
                                    <TableActions>
                                        <Button variant="ghost" size="sm" onClick={() => show(report.id)}>
                                            {t('Open')}
                                        </Button>
                                    </TableActions>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
            {open && <ReportView s={s} onClose={() => setOpen(false)} />}
        </Section>
    );
}

function ScannerBody(props: SectionProps) {
    const { s } = props;
    const live = s.state.six.scanner;
    const can = Boolean(s.state.can?.edit);
    const counts = live.counts ?? { critical: 0, high: 0, medium: 0, low: 0 };
    const serious = counts.critical + counts.high;

    return (
        <div className="grid gap-4">
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <Tile label={t('Score')} value={<Grade grade={live.last?.grade} score={live.last?.score} />}>
                    {live.last ? t('Of the last scan, :when', { when: ago(live.last.at) }) : t('No scan yet')}
                </Tile>
                <Tile label={t('Critical and high')} value={serious} tone={serious > 0 ? 'danger' : undefined}>
                    {tx(':critical critical, :high high — open or acknowledged', { critical: counts.critical, high: counts.high })}
                </Tile>
                <Tile label={t('Medium and low')} value={counts.medium + counts.low} tone={counts.medium > 0 ? 'warning' : undefined}>
                    {tx(':medium medium, :low low', { medium: counts.medium, low: counts.low })}
                </Tile>
                <Tile label={t('Errors of the app')} value={live.errors_open ?? 0} tone={(live.errors_open ?? 0) > 0 ? 'warning' : undefined}>
                    {live.errors === 'on' ? t('Kinds of exception in its logs, still happening') : t('Its logs are not read')}
                </Tile>
            </div>
            <SixSaid s={s} />
            <Cards cols="lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <Settings {...props} can={can} />
                <ScanNow {...props} can={can} />
            </Cards>
            {live.enabled || (live.open ?? 0) > 0 ? <Issues {...props} can={can} /> : null}
            <Reports {...props} />
        </div>
    );
}

/** App → Security scanner: what is exposed, outdated or misconfigured — issues with a code, reports to keep. */
export function Scanner(props: SectionProps) {
    return (
        <SixGate s={props.s} section="scanner" feature="The Security Scanner">
            {props.s.state.six?.scanner && <ScannerBody {...props} />}
        </SixGate>
    );
}
