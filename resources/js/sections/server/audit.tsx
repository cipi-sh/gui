import { ShieldCheck } from 'lucide-react';

import { Check, NativeSelect } from '@/components/details';
import { Field, FieldActions, Fields } from '@/components/field';
import { Notice } from '@/components/notice';
import { Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { bind } from '@/lib/bind';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import type { SectionProps } from './types';

type Row = { key: string; server: boolean; seq: string; when: string; ts: string; who: string; whoNote: string; whoTitle: string; from: string; via: string; event: string; tone: 'brand' | 'success' | 'high' | 'medium' | 'low' | 'muted'; what: string; command: string; app: string; status: number | null };
type Chain = { name: string; command: string; chain: string; records: number; first: string; last: string; brokenAt: string; reason: string };

const wraps = 'whitespace-normal [overflow-wrap:anywhere]';

/** What a check of a chain found, as one notice. */
function ChainVerdict({ chain }: { chain: Chain }) {
    const name = t(chain.name);
    switch (chain.chain) {
        case 'ok':
            return <Notice type="success">{t(':name: intact — :n records, #:first to #:last. Each one carries the hash of the one before it.', { name, n: chain.records, first: chain.first, last: chain.last })}</Notice>;
        case 'empty':
            return <Notice type="info">{t(':name: nothing recorded yet.', { name })}</Notice>;
        case 'broken':
            return (
                <Notice type="danger" title={t(':name: the chain is broken at record #:n', { name, n: chain.brokenAt })}>
                    {tServer(chain.reason)}. {tx("Compare it with root's copy on the server: :command.", { command: <code>{chain.command}</code> })}
                </Notice>
            );
        case 'unavailable':
            return (
                <Notice type="info">
                    {name}: {chain.reason !== '' ? tServer(chain.reason) : t('not available here')}
                </Notice>
            );
        default:
            return (
                <Notice type="warn">
                    {t(':name: the chain could not be checked', { name })} — {tServer(chain.reason)}
                </Notice>
            );
    }
}

/** Server → Audit trail: who changed what on this server, through the panel, the API, MCP and its own shell. */
export function Audit({ s }: SectionProps) {
    const st = s.state;
    const b = bind(s);
    const d = s.data.tab.audit ?? { rows: [], days: st.auditDays, total: 0, pages: 0, truncated: null, chains: null, serverMissing: null };
    const rows: Row[] = d.rows ?? [];
    const page = Number(st.auditPage ?? 1);

    return (
        <div className="grid gap-4">
            <Section
                title={
                    <span className="flex items-center gap-2">
                        <ShieldCheck className="size-4 shrink-0 text-muted-foreground" />
                        {t('Audit trail')}
                    </span>
                }
                description={tx(
                    "Who changed what on this server: through this panel, the API and MCP — by which token, for whom, from where — and on the server itself with `sudo cipi` over SSH, by cron or by a timer — the user who logged in, the SSH key and address of the session, the command without its secrets. Reads of a secret (an app's `.env`, the backup key) and refused requests too.",
                )}
                actions={
                    <Button variant="outline" onClick={() => void s.call('verifyAuditTrail')} disabled={s.isBusy('verifyAuditTrail')}>
                        <ShieldCheck /> {t('Verify the chains')}
                    </Button>
                }
            >
                <div className="grid gap-4">
                    {d.chains && (
                        <div className="grid gap-2">
                            {(d.chains as Chain[]).map((chain) => (
                                <ChainVerdict key={chain.name} chain={chain} />
                            ))}
                        </div>
                    )}
                    <form
                        className="grid gap-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('filterAuditTrail');
                        }}
                    >
                        <Fields cols="grid-cols-2 sm:grid-cols-[6rem_minmax(0,1fr)_minmax(0,1.4fr)_minmax(0,1.4fr)_auto]">
                            <Field label={t('Days')} htmlFor="audit-days" error={s.error('auditDays')}>
                                <Input id="audit-days" type="number" min={1} max={3650} {...b.text('auditDays')} />
                            </Field>
                            <Field label={t('App')} htmlFor="audit-app" error={s.error('auditApp')}>
                                <Input id="audit-app" placeholder={t('any')} autoComplete="off" {...b.text('auditApp')} />
                            </Field>
                            <Field label={t('Where')} htmlFor="audit-source">
                                <NativeSelect id="audit-source" value={st.auditSource ?? 'all'} onChange={(e) => s.set('auditSource', e.target.value)}>
                                    <option value="all">{t('everywhere')}</option>
                                    <option value="api">{t('this panel, the API, MCP')}</option>
                                    <option value="server">{t('the server (sudo cipi)')}</option>
                                </NativeSelect>
                            </Field>
                            <Field label={t('Kind')} htmlFor="audit-kind">
                                <NativeSelect id="audit-kind" value={st.auditEvent ?? ''} onChange={(e) => s.set('auditEvent', e.target.value)}>
                                    <option value="">{t('everything')}</option>
                                    <option value="cli.action">{t('changes on the server')}</option>
                                    <option value="api.request">{t('changes through the API')}</option>
                                    <option value="api.read">{t('secrets read')}</option>
                                    <option value="mcp.call">{t('MCP tools')}</option>
                                    <option value="auth.denied">{t('refused')}</option>
                                </NativeSelect>
                            </Field>
                            <FieldActions className="max-sm:col-span-2">
                                <Button type="submit" disabled={s.isBusy('filterAuditTrail')}>
                                    {t('Show')}
                                </Button>
                            </FieldActions>
                        </Fields>
                        <Check checked={Boolean(st.auditShowReads)} onCheckedChange={(on) => s.set('auditShowReads', on === true)} className="items-center">
                            {t('Who opened this page')}
                        </Check>
                    </form>
                    {d.serverMissing !== null && (
                        <Notice type="info">
                            {d.serverMissing !== ''
                                ? `${t('Changes made on the server over SSH are not in this list.')} ${tServer(d.serverMissing)}`
                                : tx("Changes made on the server over SSH are not in this list: this server's API does not read them yet. On the server: `sudo cipi self-update && sudo cipi api update`.")}
                        </Notice>
                    )}
                </div>
            </Section>

            <Section flush>
                {rows.length === 0 ? (
                    <p className="p-5 text-sm text-muted-foreground">{t('Nothing recorded in these :n days.', { n: d.days })}</p>
                ) : (
                    <>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="hidden @3xl:table-cell">#</TableHead>
                                    <TableHead className="@max-3xl:pl-5">{t('When')}</TableHead>
                                    <TableHead className="hidden @xl:table-cell">{t('Who')}</TableHead>
                                    <TableHead className="hidden @[54rem]:table-cell">{t('From')}</TableHead>
                                    <TableHead>{t('What')}</TableHead>
                                    <TableHead className="text-right">{t('Result')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row) => {
                                    const from = (
                                        <>
                                            <span title={row.via !== '' ? t('The address the panel saw for the person signed in') : undefined}>{row.from}</span>
                                            {row.via !== '' && (
                                                <span className="block text-xs text-muted-foreground" title={t('The address the API saw: the panel')}>
                                                    {t('via :ip', { ip: row.via })}
                                                </span>
                                            )}
                                        </>
                                    );
                                    const who = (narrow: boolean) => (
                                        <>
                                            <span className="leading-5 font-medium">{row.who}</span>
                                            {row.whoNote !== '' && (
                                                <span className={cn('block text-xs text-muted-foreground', narrow ? wraps : 'whitespace-normal')} title={row.whoTitle || undefined}>
                                                    {row.whoNote}
                                                </span>
                                            )}
                                        </>
                                    );

                                    return (
                                        <TableRow key={row.key}>
                                            <TableCell className="hidden align-top font-mono text-xs leading-5 text-muted-foreground @3xl:table-cell" title={row.server ? t("The server's ledger") : t("The API's trail")}>
                                                {row.seq}
                                            </TableCell>
                                            <TableCell className="align-top @max-3xl:pl-5" title={row.ts}>
                                                {/* The date and the hour on two lines where a phone has no room for one. */}
                                                <span className="block font-mono text-xs leading-5 whitespace-nowrap @max-xl:whitespace-normal">{row.when}</span>
                                                {/* Who and from where, under the time when they have no column of their own. */}
                                                <span className="mt-0.5 block text-xs @xl:hidden">{who(true)}</span>
                                                <span className="mt-0.5 block font-mono text-xs text-muted-foreground @[54rem]:hidden">{from}</span>
                                            </TableCell>
                                            <TableCell className="hidden align-top text-sm @xl:table-cell">{who(false)}</TableCell>
                                            <TableCell className="hidden align-top font-mono text-xs leading-5 @[54rem]:table-cell">{from}</TableCell>
                                            <TableCell className={cn('align-top', wraps)}>
                                                <Badge variant={row.tone} className="mr-2 align-middle">
                                                    {t(row.event)}
                                                </Badge>
                                                <span className="font-mono text-xs leading-5">{row.what}</span>
                                                {row.app !== '' && <span className="text-xs text-muted-foreground"> · {row.app}</span>}
                                                {row.command !== '' && <span className="mt-0.5 block font-mono text-xs text-muted-foreground">{row.command}</span>}
                                            </TableCell>
                                            <TableCell className="text-right align-top">
                                                {row.status === null ? <Badge variant="muted">{t('done')}</Badge> : <Badge variant={row.status >= 400 ? 'high' : 'success'}>{row.status}</Badge>}
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                        {d.pages > 1 && (
                            <div className="flex flex-wrap items-center justify-between gap-3 border-t px-5 py-3">
                                <span className="text-sm text-muted-foreground">
                                    {t('Page :page of :pages', { page, pages: d.pages })} · {tn(d.total, ':count record', ':count records')}
                                </span>
                                <span className="flex gap-2">
                                    <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => void s.call('auditTrailPage', page - 1)}>
                                        {t('Newer')}
                                    </Button>
                                    <Button variant="outline" size="sm" disabled={page >= d.pages} onClick={() => void s.call('auditTrailPage', page + 1)}>
                                        {t('Older')}
                                    </Button>
                                </span>
                            </div>
                        )}
                        {d.truncated && <p className="border-t px-5 py-3 text-xs text-muted-foreground">{tServer(d.truncated)}</p>}
                    </>
                )}
            </Section>

            <p className="text-xs leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-foreground/80">
                {tx(
                    "The person next to a token, and the address next to the panel's, are what the panel says: the API records them as claimed. Who did something on the server is read by the server itself — the user who logged in, the SSH key of the session — and kept by root in `/var/log/cipi/actions.jsonl`; everything is copied to `/var/log/cipi/audit.log`, sealed every night. On the server: `sudo cipi audit`.",
                )}
            </p>
        </div>
    );
}
