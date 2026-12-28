import { Link } from '@inertiajs/react';
import { Clock, KeyRound, Link2, Play, RefreshCw, Rocket, SquareTerminal, Undo2, Unlock } from 'lucide-react';
import type { ReactNode } from 'react';

import { Hint, NativeSelect } from '@/components/details';
import { Field, Fields } from '@/components/field';
import { Notice } from '@/components/notice';
import { Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { Value, ValueAction } from '@/components/value';
import { bind } from '@/lib/bind';
import { ago } from '@/lib/format';
import { t, tn, tServer } from '@/lib/i18n';

import type { SectionProps } from './types';

function Block({ icon, title, children, shot }: { icon: ReactNode; title: ReactNode; children: ReactNode; shot?: string }) {
    return (
        <div className="mt-5 border-t border-border pt-5" data-shot={shot}>
            <p className="mb-2 flex items-center gap-2 text-sm font-medium [&_svg]:size-4">
                {icon} {title}
            </p>
            {children}
        </div>
    );
}

function minutes(seconds: unknown): string {
    const n = Number(seconds);
    if (!Number.isFinite(n) || n <= 0) {
        return '';
    }

    return n % 60 === 0 ? `${n / 60} min` : `${Math.floor(n / 60)} min ${n % 60} s`;
}

function Webhook({ s, ask }: SectionProps) {
    const st = s.state;
    const hook = st.webhook ?? {};
    const mode = s.data.tab.webhook_mode;
    const auto = hook.auto ?? true;

    return (
        <Block icon={<Link2 />} title={t('Git webhook')} shot="webhook">
            {!st.webhookLoaded ? (
                <Skeleton className="h-16 w-full" />
            ) : st.webhookUnavailable ? (
                // A server that cannot say: what the panel could always do.
                <div className="grid gap-3">
                    <p className="text-sm text-muted-foreground">{t('Recreate the hook on the Git provider, or rotate its secret.')}</p>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" onClick={() => ask({ title: t('Recreate the provider webhook?'), confirm: t('Recreate'), run: () => void s.call('recreateWebhook', false) })}>
                            {t('Recreate')}
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                ask({ title: t('Rotate the webhook secret?'), body: t('The old one stops working immediately.'), confirm: t('Rotate secret'), danger: true, run: () => void s.call('recreateWebhook', true) })
                            }
                        >
                            {t('Rotate secret')}
                        </Button>
                    </div>
                    <Hint>{tServer(st.webhookUnavailable)}</Hint>
                </div>
            ) : !hook.available ? (
                hook.can_enable ? (
                    // A custom PHP app from before the server had a domain: updating Cipi gives it no webhook by itself.
                    <div className="grid gap-3">
                        <p className="text-sm text-muted-foreground">
                            {t("No push deploys this app yet. Cipi can answer its webhook on the server's domain: nothing to install in the app.")}
                        </p>
                        <div>
                            <Button variant="outline" size="sm" disabled={s.isBusy('setWebhookAuto')} onClick={() => void s.call('setWebhookAuto', true)}>
                                {t('Deploy automatically on push')}
                            </Button>
                        </div>
                    </div>
                ) : s.data.tab.webhook_domain_url ? (
                    <p className="text-sm text-muted-foreground">
                        {t("No push deploys this app: nothing in a custom PHP app answers a webhook. With a domain of the server's own, a wildcard such as *.example.com that no app uses, Cipi answers it.")}{' '}
                        {s.data.canManageServer ? (
                            <>
                                {t('Set it from')}{' '}
                                <Link href={s.data.tab.webhook_domain_url} className="text-signal underline-offset-2 hover:underline">
                                    {t('Server → Domain')}
                                </Link>
                                .
                            </>
                        ) : (
                            t('Whoever manages this server sets it from its Domain section.')
                        )}
                    </p>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {hook.public
                            ? t('This app deploys a public repository that is not yours. Only its owner can add a webhook to it, so pushes cannot deploy the app: use Deploy now when you want the latest commit.')
                            : tServer(hook.reason ?? 'This app has no webhook.')}
                    </p>
                )
            ) : (
                <div className="grid gap-3">
                    {mode && (
                        <p className="text-sm text-muted-foreground">
                            <strong className="text-foreground">{tServer(mode.title)}.</strong> {tServer(mode.text)}
                        </p>
                    )}
                    <label className="flex cursor-pointer items-center gap-2 text-sm font-medium">
                        <Checkbox checked={Boolean(auto)} disabled={s.isBusy('setWebhookAuto')} onCheckedChange={() => void s.call('setWebhookAuto', !auto)} /> {t('Deploy automatically on push')}
                    </label>
                    <Hint>
                        {auto ? (
                            <>
                                {t('A push to')} <code>{hook.branch ?? (st.app.branch || 'main')}</code> {t('deploys.')}
                            </>
                        ) : (
                            t('A push is ignored. Deploys you start here or on the server still run.')
                        )}
                    </Hint>
                    {!(hook.ready ?? true) && (hook.needs ?? '') !== '' && <Notice type="warn">{t('Pushes cannot deploy yet: :needs', { needs: tServer(hook.needs) })}</Notice>}
                    <Fields cols={2}>
                        <Field label={t('Payload URL')}>
                            <Value value={String(hook.url ?? '')} label={t('Copy the webhook URL')} />
                        </Field>
                        <Field label={t('Secret')}>
                            <Value
                                value={st.webhookSecret ?? ''}
                                shown={st.webhookSecret ? undefined : '••••••••••••••••'}
                                label={t('Copy the webhook secret')}
                                action={
                                    <ValueAction disabled={s.isBusy('toggleWebhookSecret')} onClick={() => void s.call('toggleWebhookSecret')}>
                                        {st.webhookSecret ? t('Hide') : t('Show')}
                                    </ValueAction>
                                }
                            />
                        </Field>
                    </Fields>
                    <Hint>
                        {hook.registered ? (
                            <>
                                {t('Registered on :provider by Cipi.', { provider: String(hook.provider ?? t('the Git provider')).replace(/^./, (c) => c.toUpperCase()) })}
                                {!(hook.in_sync ?? true) ? ` ${t('The provider still has another URL: recreate the hook to move it.')}` : ''}
                            </>
                        ) : (
                            t("Not registered by Cipi: add it to the repository's webhooks with this URL and secret, for push events, as JSON.")
                        )}
                    </Hint>
                    {st.webhookNotice && <Notice type="warn">{tServer(st.webhookNotice)}</Notice>}
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                ask({ title: t('Make a new webhook secret?'), body: t('The old one stops working immediately.'), confirm: t('New secret'), danger: true, run: () => void s.call('rotateWebhookSecret') })
                            }
                        >
                            <KeyRound /> {t('New secret')}
                        </Button>
                        <Button variant="ghost" size="sm" onClick={() => ask({ title: t('Recreate the webhook on the Git provider?'), confirm: t('Recreate'), run: () => void s.call('recreateWebhook', false) })}>
                            {t('Recreate on the provider')}
                        </Button>
                    </div>
                </div>
            )}
        </Block>
    );
}

/** The key the app reads its repository with — to copy, its fingerprint, whether Cipi put it on the Git forge or where to add it by hand — and a new one. */
function DeployKey({ s, ask }: SectionProps) {
    const st = s.state;
    const view = s.data.tab;
    const dk = st.deployKey ?? {};
    const app = st.app;
    const forge = view.key_forge;
    const needed = Boolean(dk.needed ?? true);
    const registered = Boolean(dk.registered);
    const where: string[] = (dk.where ?? []).filter((line: unknown) => typeof line === 'string' && line !== '');
    const publicKey = typeof dk.public_key === 'string' ? dk.public_key : '';
    const busy = Boolean(s.data.head.deploy_active);
    const changed = st.deployKeyChanged;
    const canDeploy = Boolean(st.can?.deploy);

    return (
        <Block icon={<KeyRound />} title={t('Deploy key')}>
            {!st.deployKeyLoaded ? (
                <Skeleton className="h-16 w-full" />
            ) : st.deployKeyUnavailable ? (
                <Hint className="text-sm">{tServer(st.deployKeyUnavailable)}</Hint>
            ) : (
                <div className="grid gap-3">
                    <p className="text-sm text-muted-foreground">
                        {!needed ? (
                            dk.public_repository ? (
                                t('The repository is public: the app reads it without a key.')
                            ) : dk.reads_with === 'token' ? (
                                // Hub has no SSH: this key opens nothing there.
                                t("The repository is on :forge, read over https with a deploy token of the app's own. This key is not used there.", { forge })
                            ) : (
                                t('The app has no repository to read with it.')
                            )
                        ) : (
                            <>
                                {t('The app reads')} <code className="font-mono">{dk.repository ?? app.repository}</code>
                                {dk.branch ? (
                                    <>
                                        , {t('branch')} <code className="font-mono">{dk.branch}</code>,
                                    </>
                                ) : null}{' '}
                                {t('with this key. It is the public half: the private one never leaves the server.')}
                            </>
                        )}
                    </p>

                    {changed &&
                        (changed.registered ? (
                            <Notice type={['denied', 'nobranch'].includes(changed.access) ? 'warn' : 'success'} title={t('New key, added to the repository on :forge', { forge })}>
                                {changed.previous_removed ? (
                                    `${t('The old key was taken off the repository.')} `
                                ) : changed.previous ? (
                                    <>
                                        {t('The old key is still on the repository: remove it there:')} <code className="font-mono">{changed.previous}</code>.{' '}
                                    </>
                                ) : null}
                                {changed.access === 'ok' && t('The server reads the repository with the new one.')}
                                {changed.access === 'nobranch' && (
                                    <>
                                        {t('The server reads the repository with the new one, but not the branch')} <code className="font-mono">{dk.branch ?? ''}</code>
                                        {changed.error ? `: ${tServer(changed.error)}` : ''}
                                    </>
                                )}
                                {changed.access === 'denied' && `${t('The server cannot read the repository with it yet')}${changed.error ? `: ${tServer(changed.error)}` : '.'}`}
                            </Notice>
                        ) : needed ? (
                            <Notice type="warn" title={t('New key made — add it to the repository')}>
                                {t('Deploys of :app fail until the key below is on the repository, as a read-only deploy key.', { app: app.app })}
                                {changed.previous && (
                                    <>
                                        {' '}
                                        {t('Then remove the old one there:')} <code className="font-mono">{changed.previous}</code>.
                                    </>
                                )}
                            </Notice>
                        ) : (
                            <Notice type="success">{t('New key made.')}</Notice>
                        ))}

                    <div className="grid gap-4">
                        {publicKey !== '' && (
                            <Field label={t('Public key')}>
                                <Value value={publicKey} label={t('Copy the deploy key')} wrap />
                            </Field>
                        )}
                        {dk.fingerprint && (
                            <Field label={t('Fingerprint')}>
                                <Value value={String(dk.fingerprint)} shown={<>{dk.fingerprint}{dk.type ? <span className="font-sans text-muted-foreground"> · {dk.type}</span> : null}</>} label={t('Copy the fingerprint')} />
                            </Field>
                        )}
                        {needed &&
                            (registered ? (
                                <Hint>
                                    {t('Added to the repository on :forge by Cipi', { forge })}
                                    {dk.title ? t(', as :title', { title: dk.title }) : ''}.
                                </Hint>
                            ) : (
                                <div>
                                    <Hint>
                                        {t('Not added by Cipi')}
                                        {!dk.token && dk.provider ? t(': the server has no token for :forge', { forge }) : ''}. {t('Add it to the repository as a read-only deploy key:')}
                                    </Hint>
                                    {where.length > 0 && (
                                        <ul className="mt-1 list-disc pl-4 text-xs text-muted-foreground">
                                            {where.map((line) => (
                                                <li key={line}>{tServer(line)}</li>
                                            ))}
                                        </ul>
                                    )}
                                </div>
                            ))}
                    </div>

                    {st.deployKeyRefused ? (
                        <Notice
                            type="danger"
                            title={t(':forge did not take the new key — nothing changed', { forge })}
                            actions={
                                canDeploy && (
                                    <>
                                        <Button
                                            variant="destructive"
                                            size="sm"
                                            className="h-auto text-left whitespace-normal"
                                            disabled={s.isBusy('regenerateDeployKey')}
                                            onClick={() =>
                                                ask({
                                                    title: t('Make the new key without :forge?', { forge }),
                                                    body: t('Deploys of :app fail until you add the new key to the repository yourself.', { app: app.app }),
                                                    confirm: t('Make it anyway'),
                                                    danger: true,
                                                    run: () => void s.call('regenerateDeployKey', true),
                                                })
                                            }
                                        >
                                            {t('Make it anyway — I add it to the repository by hand')}
                                        </Button>
                                        <Button variant="outline" size="sm" onClick={() => void s.call('dismissDeployKeyRefusal')}>
                                            {t('Keep the key')}
                                        </Button>
                                    </>
                                )
                            }
                        >
                            <p>{tServer(st.deployKeyRefused)}</p>
                            <p className="mt-1">
                                {t('The app still reads the repository with the key above. A new one can be made without asking :forge: deploys then fail until you add it to the repository yourself.', { forge })}
                            </p>
                        </Notice>
                    ) : (
                        st.deployKeyError && (
                            <Notice type="danger" title={t('Refused — nothing changed')}>
                                {tServer(st.deployKeyError)}
                            </Notice>
                        )
                    )}

                    {canDeploy && !st.deployKeyRefused && (
                        <div>
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={busy || s.isBusy('regenerateDeployKey')}
                                title={busy ? t('Not while a deploy is running') : undefined}
                                onClick={() => ask({ title: t('A new deploy key?'), body: tServer(view.key_confirm), confirm: t('New key'), danger: needed && !view.key_goes_on_forge, run: () => void s.call('regenerateDeployKey') })}
                            >
                                <KeyRound /> {t('Regenerate')}
                            </Button>
                        </div>
                    )}
                </div>
            )}
        </Block>
    );
}

function By({ row }: { row: any }) {
    return (
        <>
            {row.operator !== '' ? (
                <span>{row.operator}</span>
            ) : row.claimed_actor !== '' ? (
                <span className="italic" title={t("Reported by the app's own code (:source), not checked by the server", { source: row.claimed_source !== '' ? row.claimed_source : 'cipi/agent' })}>
                    {row.claimed_actor}
                </span>
            ) : (
                '—'
            )}
            {row.ip && <span className="block font-mono text-xs text-muted-foreground">{row.ip}</span>}
            {row.operator !== '' && row.claimed_actor !== '' ? (
                <span className="block text-xs text-muted-foreground" title={row.claimed ?? undefined}>
                    {row.claimed_actor} ({row.claimed_source !== '' ? row.claimed_source : t('claimed')})
                </span>
            ) : row.claimed_actor !== '' && (row.claimed_source !== '' || row.claimed_ip) ? (
                <span className="block text-xs text-muted-foreground" title={row.claimed ?? undefined}>
                    {t('via :source', { source: row.claimed_source !== '' ? row.claimed_source : t('the app') })}
                    {row.claimed_ip ? (
                        <>
                            {' '}
                            · <span className="font-mono">{row.claimed_ip}</span>
                        </>
                    ) : null}
                </span>
            ) : null}
        </>
    );
}

function Audit({ s }: SectionProps) {
    const st = s.state;
    const view = s.data.tab;
    const rows: any[] = view.rows ?? [];
    const live = view.live;
    const canLogs = Boolean(st.can?.logs);
    const eventTone = (event: string) => (event === 'published' ? 'success' : event === 'failed' ? 'destructive' : event === 'rollback' ? 'medium' : 'muted');

    return (
        <Section
            title={t('Deploy audit')}
            description={
                <>
                    {t('Hash-chained ledger of every deploy — who or what started it, and from where. Times in :clock', { clock: view.clock })} (
                    <Link href={view.settings_url} className="text-signal underline-offset-2 hover:underline">
                        {t('your time zone')}
                    </Link>
                    ).
                </>
            }
            actions={
                <>
                    <NativeSelect className="w-auto" aria-label={t('Period')} value={st.auditDays} onChange={(e) => s.set('auditDays', e.target.value, true)}>
                        {[
                            ['7', '7 days'],
                            ['30', '30 days'],
                            ['90', '90 days'],
                            ['365', '1 year'],
                        ].map(([value, label]) => (
                            <option key={value} value={value}>
                                {t(label)}
                            </option>
                        ))}
                    </NativeSelect>
                    <Button variant="outline" size="icon" aria-label={t('Refresh audit')} disabled={s.isBusy('loadDeployAudit')} onClick={() => void s.call('loadDeployAudit')}>
                        <RefreshCw />
                    </Button>
                </>
            }
            flush
        >
            {st.auditUnsupported ? (
                <p className="p-5 text-sm text-muted-foreground">{t('The audit needs an up-to-date Cipi on the server (sudo cipi self-update && sudo cipi api update) and the deploy-manage ability.')}</p>
            ) : !st.auditLoaded ? (
                <div className="p-5">
                    <Skeleton className="h-32 w-full" />
                </div>
            ) : rows.length === 0 && !live ? (
                <p className="p-5 text-sm text-muted-foreground">{t('No records in this period. The ledger starts with the first deploy the server recorded.')}</p>
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="hidden @3xl:table-cell">#</TableHead>
                            {/* The first column below this width, once "#" is gone: it takes the card's padding in its place. */}
                            <TableHead className="@max-3xl:pl-5">{t('When')}</TableHead>
                            <TableHead>{t('Event')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">{t('Release')}</TableHead>
                            <TableHead className="hidden text-right @2xl:table-cell" title={t('From the deploy log')}>
                                {t('Took')}
                            </TableHead>
                            <TableHead className="hidden @3xl:table-cell">{t('Origin')}</TableHead>
                            <TableHead className="hidden @3xl:table-cell" title={t("Who started it: the login user root established, or the actor the app's own code reported (webhook pusher, MCP client)")}>
                                {t('By')}
                            </TableHead>
                            {canLogs && (
                                <TableHead>
                                    <span className="sr-only">{t('Log')}</span>
                                </TableHead>
                            )}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {live && (
                            // The run in flight (or left interrupted): the ledger gets its record when it ends.
                            <TableRow className="bg-signal-soft/50">
                                <TableCell className="hidden @3xl:table-cell">—</TableCell>
                                <TableCell className="@max-3xl:pl-5">
                                    <span className="block whitespace-nowrap">{live.ts ? ago(live.ts) : t('now')}</span>
                                    <span className="block text-xs whitespace-normal text-muted-foreground">
                                        {live.date}
                                        {live.took && <span className="@2xl:hidden"> · {t(':time so far', { time: live.took })}</span>}
                                    </span>
                                </TableCell>
                                <TableCell>
                                    <Badge variant={live.state === 'interrupted' ? 'medium' : 'brand'}>{live.state === 'queued' ? t('queued') : live.state === 'interrupted' ? t('interrupted') : t('in progress')}</Badge>
                                </TableCell>
                                <TableCell className="hidden font-mono text-xs @xl:table-cell">{live.from_release !== '' ? `${live.from_release} → …` : '…'}</TableCell>
                                <TableCell className="hidden text-right num @2xl:table-cell">{live.took ?? '—'}</TableCell>
                                <TableCell className="hidden @3xl:table-cell">
                                    <Badge variant="muted">{live.trigger ?? '—'}</Badge>
                                </TableCell>
                                <TableCell className="hidden @3xl:table-cell">—</TableCell>
                                {canLogs && <TableCell />}
                            </TableRow>
                        )}
                        {rows.map((row) => {
                            const by = row.operator !== '' ? row.operator : row.claimed_actor;

                            return (
                                <TableRow key={`${row.seq}-${row.index}`}>
                                    <TableCell className="hidden text-muted-foreground num @3xl:table-cell">{row.seq}</TableCell>
                                    <TableCell className="@max-3xl:pl-5">
                                        <span className="block whitespace-nowrap" title={row.raw_ts}>
                                            {row.ts ? ago(row.ts) : '—'}
                                        </span>
                                        {/* How long it took, when the Took column has no room. */}
                                        <span className="block text-xs whitespace-normal text-muted-foreground">
                                            {row.date}
                                            {row.took && <span className="@2xl:hidden"> · {t('took :time', { time: row.took })}</span>}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <Badge variant={eventTone(row.event)}>{row.event || '—'}</Badge>
                                        {/* Where it came from and who started it, when their columns have no room. */}
                                        <div className="mt-1 text-xs whitespace-normal text-muted-foreground @3xl:hidden">
                                            {row.origin}
                                            {by !== '' ? ` · ${by}` : ''}
                                        </div>
                                        {/* The release, when a phone has no column for it: whole, on the lines it takes. */}
                                        <div className="mt-0.5 font-mono text-xs whitespace-normal text-muted-foreground [overflow-wrap:anywhere] @xl:hidden">
                                            {row.release}
                                            {row.commit ? ` · ${row.commit}` : ''}
                                        </div>
                                    </TableCell>
                                    <TableCell className="hidden @xl:table-cell">
                                        <span className="font-mono text-xs">
                                            {row.release}
                                            {row.commit && <span className="text-muted-foreground"> · {row.commit}</span>}
                                        </span>
                                        {/* The commit's title, read from the app's clone: whoever pushes writes it. */}
                                        {row.subject && (
                                            <span className="block max-w-64 truncate text-xs text-muted-foreground" title={row.subject}>
                                                {row.subject}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="hidden text-right num @2xl:table-cell">{row.took ?? '—'}</TableCell>
                                    <TableCell className="hidden @3xl:table-cell">
                                        <Badge variant="muted">{row.origin}</Badge>
                                        {row.trigger && <span className="text-xs text-muted-foreground"> {row.trigger}</span>}
                                    </TableCell>
                                    <TableCell className="hidden text-sm @3xl:table-cell">
                                        <By row={row} />
                                    </TableCell>
                                    {canLogs && (
                                        <TableCell className="text-right">
                                            <Button variant="ghost" size="icon" className="size-8" title={t("This deploy's lines of the deploy log")} aria-label={t('Log of this deploy')} onClick={() => void s.call('showAuditLog', row.index)}>
                                                <SquareTerminal />
                                            </Button>
                                        </TableCell>
                                    )}
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            )}
        </Section>
    );
}

function Hook({ s, name, title, children }: { s: SectionProps['s']; name: string; title: string; children: ReactNode }) {
    const b = bind(s);

    return (
        <label className="flex cursor-pointer items-start gap-3 border border-border p-3 has-[[data-state=checked]]:border-signal/60">
            <Checkbox className="mt-0.5" {...b.check(name)} />
            <span className="min-w-0">
                <span className="block font-mono text-sm">{title}</span>
                <span className="block text-xs text-muted-foreground">{children}</span>
            </span>
        </label>
    );
}

function Pipeline({ s }: SectionProps) {
    const st = s.state;
    const d = s.data;
    const view = d.tab;
    const b = bind(s);
    const type = d.appType;
    const horizon: boolean | null = view.runs_horizon;
    const keep = (
        <Field label={t('Releases to keep')} htmlFor="dc-keep" error={s.error('dcKeepReleases')}>
            <Input id="dc-keep" type="number" min={1} max={20} {...b.text('dcKeepReleases')} />
        </Field>
    );
    const build = (hint?: string) => (
        <Field label={t('Asset build')} htmlFor="dc-node" error={s.error('dcNodeBuild')} hint={hint}>
            <Input id="dc-node" className="font-mono" {...b.text('dcNodeBuild')} placeholder={t('npm ci && npm run build — empty to skip')} maxLength={view.build_max} />
        </Field>
    );
    const timeouts = (buildLabel: string, buildHint: string, stepHint: string) =>
        st.dcTimeouts && (
            <>
                <Field
                    label={
                        <>
                            {buildLabel} <span className="font-normal text-muted-foreground">({t('seconds')})</span>
                        </>
                    }
                    htmlFor="dc-build-timeout"
                    error={s.error('dcBuildTimeout')}
                    hint={`${minutes(st.dcBuildTimeout)}${buildHint}`}
                >
                    <Input id="dc-build-timeout" type="number" min={60} max={3600} step={1} {...b.text('dcBuildTimeout')} />
                </Field>
                <Field
                    label={
                        <>
                            {t('Every other step')} <span className="font-normal text-muted-foreground">({t('seconds')})</span>
                        </>
                    }
                    htmlFor="dc-step-timeout"
                    error={s.error('dcStepTimeout')}
                    hint={`${minutes(st.dcStepTimeout)} ${stepHint}`}
                >
                    <Input id="dc-step-timeout" type="number" min={60} max={1800} step={1} {...b.text('dcStepTimeout')} />
                </Field>
            </>
        );
    const compiled = ({ 'laravel-rust': t('a Laravel Rust'), 'laravel-go': t('a Laravel Go') } as Record<string, string>)[type] ?? null;

    return (
        <Section title={t('Deploy pipeline')} description={t("Structured Deployer options. Saving regenerates deploy.php from Cipi's template.")}>
            {st.deployConfigUnsupported ? (
                <Hint className="text-sm">{t('Needs an up-to-date Cipi on the server (sudo cipi self-update && sudo cipi api update) and the apps-deploy-config ability.')}</Hint>
            ) : !st.deployConfigLoaded ? (
                <Skeleton className="h-32 w-full" />
            ) : (
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void s.call('saveDeployConfig');
                    }}
                >
                    {type !== 'laravel' ? (
                        // No artisan hooks outside Laravel: the releases kept, the two clocks, the snapshot — and what each recipe adds.
                        <>
                            <Fields cols={3}>
                                {keep}
                                {timeouts(
                                    t('Install and build time limit'),
                                    ` ${t('each, for installing the packages and for the build. 60 to 3600; 1800 unless changed.')}`,
                                    t('per command: the clone, the switch. 60 to 1800; 300 unless changed.'),
                                )}
                            </Fields>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {['symfony', 'laravel-rust', 'laravel-go'].includes(type) && (
                                    <Hook s={s} name="dcMigrate" title="migrate">
                                        {type === 'symfony' ? t('Run Doctrine migrations') : t('Run migrations')}
                                    </Hook>
                                )}
                                <Hook s={s} name="dcPredeploySnapshot" title={t('DB snapshot')}>
                                    {t("Dump the app's database before each deploy")}
                                </Hook>
                            </div>
                            {['wordpress', 'symfony'].includes(type) ? (
                                build(type === 'wordpress' ? t('The build of the theme or the plugins, run in every release.') : t('Encore or Vite, run in every release.'))
                            ) : (
                                <Hint>
                                    {compiled !== null
                                        ? t('The build command of :kind app is on its Node tab.', { kind: compiled })
                                        : t('The build command, the start command and the output folder of a Node app are on its Node tab.')}
                                </Hint>
                            )}
                        </>
                    ) : (
                        <>
                            {/* queue:restart and horizon:terminate are both on by default, and an app runs either queue workers or Horizon: say which of the two hooks does something here. */}
                            <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                <Hook s={s} name="dcMigrate" title="migrate">
                                    {t('Run migrations')}
                                </Hook>
                                <Hook s={s} name="dcOptimize" title="optimize">
                                    {t('Cache config & routes')}
                                </Hook>
                                <Hook s={s} name="dcStorageLink" title="storage:link">
                                    {t('Public storage link')}
                                </Hook>
                                <Hook s={s} name="dcQueueRestart" title="queue:restart">
                                    {horizon ? t("Reload Horizon's workers") : t('Reload workers')}
                                </Hook>
                                <Hook s={s} name="dcHorizonTerminate" title="horizon:terminate">
                                    {horizon === false ? t('Skipped: no Horizon here') : t('Restart Horizon')}
                                </Hook>
                                <Hook s={s} name="dcPredeploySnapshot" title={t('DB snapshot')}>
                                    {t('Dump before migrating')}
                                </Hook>
                            </div>
                            <Hint>
                                {horizon
                                    ? t("This app runs Horizon: horizon:terminate is the hook that matters here. queue:restart only asks Horizon's workers to reload — harmless, and it can be turned off.")
                                    : horizon === false
                                      ? t('This app does not run Horizon: horizon:terminate is skipped on every deploy — it runs only where laravel/horizon is installed — so leaving it on changes nothing, and queue:restart is the hook that matters here.')
                                      : t('queue:restart and horizon:terminate can both stay on: horizon:terminate runs only where laravel/horizon is installed and is skipped everywhere else.')}{' '}
                                {t("Either way Cipi restarts the app's workers after each deploy.")}
                            </Hint>
                            <Fields cols="sm:grid-cols-[10rem_minmax(0,1fr)]">
                                {keep}
                                {build()}
                            </Fields>
                            {st.dcTimeouts && (
                                <Fields cols={2}>
                                    {timeouts(
                                        t('Asset build time limit'),
                                        `. ${t('How long the asset build may run before the deploy is stopped. 60 to 3600; 1800 unless changed.')}`,
                                        t('per command: the clone, Composer, the migrations. 60 to 1800; 300 unless changed.'),
                                    )}
                                </Fields>
                            )}
                            <Field
                                label={
                                    <>
                                        {t('Extra Artisan commands')} <span className="font-normal text-muted-foreground">({t('one per line, after migrations')})</span>
                                    </>
                                }
                                htmlFor="dc-extra"
                                error={s.error('dcExtraArtisan')}
                            >
                                <Textarea id="dc-extra" rows={3} className="font-mono text-xs" {...b.text('dcExtraArtisan')} placeholder="scout:sync-index-settings" />
                            </Field>
                        </>
                    )}
                    {st.can?.edit && (
                        <div>
                            <Button type="submit" disabled={s.isBusy('saveDeployConfig')}>
                                {t('Save pipeline')}
                            </Button>
                        </div>
                    )}
                </form>
            )}
        </Section>
    );
}

export function Deploy({ s, ask }: SectionProps) {
    const st = s.state;
    const d = s.data;
    const view = d.tab;
    const app = st.app;
    const busy = Boolean(d.head.deploy_active);
    const times = view.times;

    return (
        <div className="grid gap-4">
            <Section title={t('Deploy')}>
                <p className="mb-4 text-sm text-muted-foreground">
                    {t('Zero-downtime release from')} <code className="font-mono text-foreground">{app.branch || 'main'}</code>.{' '}
                    {app.public_repository
                        ? t('A public repository that is not yours has no webhook: this app deploys when you ask.')
                        : app.webhook_auto
                          ? t('Pushes deploy automatically through the webhook.')
                          : t('Automatic deploys are off: a push is ignored, and the app deploys when you ask.')}
                </p>
                {st.can?.deploy ? (
                    <>
                        <div className="flex flex-wrap gap-2">
                            <Button disabled={busy} onClick={() => void s.call('deploy')}>
                                <Rocket /> {t('Deploy now')}
                            </Button>
                            <Button variant="outline" disabled={busy} onClick={() => ask({ title: t('Roll back to the previous release?'), confirm: t('Roll back'), run: () => void s.call('rollback') })}>
                                <Undo2 /> {t('Roll back')}
                            </Button>
                            {view.paused ? (
                                <Button
                                    variant="ghost"
                                    onClick={() =>
                                        ask({
                                            title: t('Resume automatic deploys (and remove a stuck lock, if any)?'),
                                            body: t('Only do this if no deploy is running.'),
                                            confirm: t('Resume'),
                                            run: () => void s.call('unlockDeploy'),
                                        })
                                    }
                                >
                                    <Play /> {t('Resume automatic deploys')}
                                </Button>
                            ) : (
                                <Button variant="ghost" onClick={() => ask({ title: t('Remove the deploy lock?'), body: t('Only do this if no deploy is running.'), confirm: t('Unlock'), run: () => void s.call('unlockDeploy') })}>
                                    <Unlock /> {t('Unlock a stuck deploy')}
                                </Button>
                            )}
                        </div>
                        {st.deployVerbosityKnown && (
                            // How much Deployer says in the output of the deploy or rollback started here (cipi deploy -v, -vv, -vvv).
                            <Field
                                className="mt-4 sm:max-w-md"
                                label={t('Output')}
                                htmlFor="deploy-verbose"
                                hint={t('To find where a deploy waits: -v shows the command it is on, -vv what that command prints. For Deploy now and Roll back here.')}
                            >
                                <NativeSelect id="deploy-verbose" value={String(st.deployVerbose ?? 0)} onChange={(e) => s.set('deployVerbose', Number(e.target.value))}>
                                    {(view.verbosity ?? []).map((level: any) => (
                                        <option key={level.value} value={level.value}>
                                            {t(level.option)} — {t(level.shows)}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        )}
                        {busy && <Hint className="mt-3">{t('A deploy is already running — Deployer holds the lock until it ends, and the page follows it above.')}</Hint>}
                    </>
                ) : (
                    <Hint>{t('Deploying needs the Deploy ability on this app.')}</Hint>
                )}

                {st.auditLoaded && !st.auditUnsupported && (
                    <Block icon={<Clock />} title={t('Deploy time')}>
                        {times ? (
                            <>
                                <p className="text-sm">
                                    {t('Last deploy took')} <strong>{times.last}</strong>
                                    {times.count > 1 && (
                                        <>
                                            {' '}
                                            · <span>{times.average}</span> {tn(times.count, 'on average over :count deploy', 'on average over :count deploys')}
                                        </>
                                    )}
                                    .
                                </p>
                                <Hint>{t('From the deploy log — the Took column in the audit has every deploy.')}</Hint>
                            </>
                        ) : (st.auditRecords ?? []).length > 0 ? (
                            <Hint>{t('No timing yet: it shows here from the next deploy, once the server writes how long each deploy took to the deploy log.')}</Hint>
                        ) : (
                            <Hint>{t('Shown once a deploy has run.')}</Hint>
                        )}
                    </Block>
                )}
                {app.repository !== '' && st.can?.edit && <Webhook s={s} ask={ask} />}
                {app.repository !== '' && <DeployKey s={s} ask={ask} />}
            </Section>

            <Audit s={s} ask={ask} />
            {d.appType !== 'custom' && <Pipeline s={s} ask={ask} />}
        </div>
    );
}
