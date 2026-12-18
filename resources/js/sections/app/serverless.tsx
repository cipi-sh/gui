import { Link } from '@inertiajs/react';
import { ExternalLink, FileText, Globe, KeyRound, List, Power, RefreshCw, Rocket, SlidersHorizontal, Undo2, Wrench, Zap } from 'lucide-react';
import type { FormEvent } from 'react';

import { Check, Detail, Details, Hint, NativeSelect } from '@/components/details';
import { Field, FieldActions, Fields } from '@/components/field';
import { Notice } from '@/components/notice';
import { Copyable, Section } from '@/components/page';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { bind } from '@/lib/bind';
import { ago } from '@/lib/format';
import { copyText } from '@/lib/http';
import { t, tServer } from '@/lib/i18n';

import { Checks, Service } from './aws';
import type { SectionProps } from './types';

/** A Laravel app on AWS Lambda too, with Bref (cipi serverless). Nothing here runs artisan on Lambda or removes Lambda from the server. */
export function Serverless({ s, ask }: SectionProps) {
    const st = s.state;
    const view = s.data.tab;
    const b = bind(s);
    const app = st.appName;
    const as = st.appSls ?? {};
    const on = Boolean(as.enabled);
    const mode = String(as.mode ?? '');
    const primary = as.primary && typeof as.primary === 'object' ? as.primary : {};
    const env = as.env && typeof as.env === 'object' ? as.env : {};
    const canEdit = Boolean(st.can?.edit);
    const busy = Boolean(st.jobRunning);
    const cert = String(primary.cert_status ?? '');
    const live = Boolean(primary.live);
    const dist = String(primary.distribution_domain ?? '');
    const confirmed = (title: string, method: string, body?: string, danger = false) => (e?: FormEvent) => {
        e?.preventDefault();
        ask({ title, body, confirm: t('Confirm'), danger, run: () => void s.call(method) });
    };

    return (
        <Section
            title={
                <span className="flex items-center gap-2">
                    <Zap className="size-4" /> Lambda
                </span>
            }
            description={t('The app on AWS Lambda too, with Bref. Offload: a few URL prefixes go to a function — a PDF, an export, an import — and the rest stays on this server, under nginx. Primary: the whole app behind CloudFront and API Gateway, with this server as the fallback. Every deploy here is a deploy on Lambda too; the database, Valkey and mail stay on this server.')}
            actions={
                <Button variant="outline" size="sm" disabled={s.isBusy('loadAppServerless')} onClick={() => void s.call('loadAppServerless')}>
                    <RefreshCw /> {t('Read again')}
                </Button>
            }
        >
            {!st.appSlsLoaded ? (
                <Skeleton className="h-48 w-full" />
            ) : st.appSlsUnavailable ? (
                <Notice type="info">
                    {tServer(st.appSlsUnavailable)}{' '}
                    {st.appSlsNotSetUp && view.server_url && (
                        <Link href={view.server_url} className="underline underline-offset-2">
                            {t('Server → Lambda')}
                        </Link>
                    )}
                </Notice>
            ) : (
                <div className="grid gap-4">
                    {on && (
                        // What is live
                        <Service
                            icon={<Rocket />}
                            title={mode === 'primary' ? t('On Lambda — the whole app') : t('On Lambda — some routes')}
                            description={
                                <>
                                    <span className="font-mono">{as.functions?.web ?? ''}</span> · {as.memory ?? '—'} MB · {as.timeout ?? '—'} s · {t('concurrency :n', { n: as.concurrency ?? '—' })}
                                    {as.concurrency_reserved === false ? ` (${t("not reserved: the account's quota is too low")})` : ''} · PHP {as.php ?? '—'} {as.arch ?? ''}
                                </>
                            }
                            badge={<Badge variant="brand">{mode}</Badge>}
                        >
                            <Details>
                                <Detail label={t('Live')}>
                                    {t('version')} <span className="font-mono">{as.alias_version ?? as.version ?? '—'}</span>, {t('release')} <span className="font-mono">{as.release ?? '—'}</span>
                                </Detail>
                                <Detail label={t('Deployed')}>{view.deployed_at ? ago(view.deployed_at) : '—'}</Detail>
                                <Detail label={t('Environment')}>
                                    {t(':ssm secrets in SSM, :inline settings inline', { ssm: Number(env.ssm ?? 0), inline: Number(env.inline ?? 0) })}{' '}
                                    <span className="text-xs text-muted-foreground">· {t('synced :when', { when: view.synced_at ? ago(view.synced_at) : '—' })}</span>
                                </Detail>
                            </Details>
                            {(as.in_sync ?? true) === false && (
                                <Notice type="warn">
                                    {t('This server runs release :here, Lambda :there: the last deploy on Lambda did not go through. Deploy on Lambda again — the reason is in the deploy\'s notification and in the function\'s logs.', {
                                        here: as.release_on_ec2 ?? '—',
                                        there: as.release ?? '—',
                                    })}
                                </Notice>
                            )}
                            {mode === 'offload' && (
                                <div>
                                    <p className="text-sm text-muted-foreground">{t('Sent to Lambda by nginx (with this app\'s basic auth, if it has one) — everything else stays here:')}</p>
                                    <div className="mt-2 flex flex-wrap gap-1.5">
                                        {(as.routes ?? []).map((route: string) => (
                                            <Badge key={route} variant="muted" className="font-mono">
                                                {route}
                                            </Badge>
                                        ))}
                                    </div>
                                    <Hint className="mt-2">{t("Lambda's own limits: a request body up to 4 MB (past it nginx answers 413), an answer up to about 6 MB.")}</Hint>
                                </div>
                            )}
                            {st.can?.deploy && (
                                <div className="flex flex-wrap items-center gap-3">
                                    <Button
                                        disabled={busy}
                                        onClick={confirmed(t('Deploy the release of this server on Lambda?'), 'deployServerless', t('The function is checked first; the live version changes only if the check passes.'))}
                                    >
                                        <Rocket /> {t('Deploy on Lambda')}
                                    </Button>
                                    <Check {...b.check('slsDeployForce')} className="items-center">
                                        {t('even if it is already there')}
                                    </Check>
                                    <Button
                                        variant="outline"
                                        disabled={busy}
                                        onClick={confirmed(
                                            t("Send the app's .env to the function again?"),
                                            'syncServerlessEnv',
                                            t("Secrets go to SSM Parameter Store, never into the function's settings; a new version goes live after the check."),
                                        )}
                                    >
                                        <KeyRound /> {t('Sync the environment')}
                                    </Button>
                                </div>
                            )}
                        </Service>
                    )}

                    {on && mode === 'primary' && (
                        // Primary: certificate, CloudFront, the DNS
                        <Service
                            icon={<Globe />}
                            title={t('CloudFront in front of the app')}
                            description={`${(primary.domains ?? []).join(', ')} — ${t('the build and static files from S3, a few prefixes kept on this server, everything else to the function.')}`}
                            badge={<Badge variant={live ? 'success' : 'muted'}>{live ? t('traffic on Lambda') : t('traffic on this server')}</Badge>}
                        >
                            <p className="flex items-center gap-2 text-sm">
                                {t('Certificate (ACM, us-east-1):')}
                                {cert === 'ISSUED' ? <Badge variant="success">{t('issued')}</Badge> : cert !== '' ? <Badge variant="medium">{cert.replaceAll('_', ' ').toLowerCase()}</Badge> : <span>—</span>}
                            </p>
                            {cert !== 'ISSUED' && (primary.cert_records ?? []).length > 0 && (
                                <div>
                                    <Hint className="mb-2">{t('Add these records at the DNS of the domains: AWS checks them by itself, then issues the certificate. They do not move any traffic.')}</Hint>
                                    <div className="border border-border">
                                        <Table>
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead>{t('Type')}</TableHead>
                                                    <TableHead>{t('Name')}</TableHead>
                                                    <TableHead>{t('Value')}</TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {primary.cert_records.map((record: any, i: number) => (
                                                    <TableRow key={i}>
                                                        <TableCell className="font-mono text-xs">{record.type ?? 'CNAME'}</TableCell>
                                                        <TableCell className="whitespace-normal">
                                                            <Copyable value={String(record.name ?? '')} className="text-xs break-all" />
                                                        </TableCell>
                                                        <TableCell className="whitespace-normal">
                                                            <Copyable value={String(record.value ?? '')} className="text-xs break-all" />
                                                        </TableCell>
                                                    </TableRow>
                                                ))}
                                            </TableBody>
                                        </Table>
                                    </div>
                                    <Hint className="mt-2">{t('Once it is issued (Read again), save the settings below once more: that creates CloudFront.')}</Hint>
                                </div>
                            )}
                            {dist !== '' && (
                                <>
                                    <p className="text-sm">
                                        {t('Try it before moving the DNS:')}{' '}
                                        <a href={`https://${dist}`} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-signal underline-offset-2 hover:underline">
                                            https://{dist} <ExternalLink className="size-3" />
                                        </a>
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        API Gateway <span className="font-mono">{primary.api_endpoint ?? '—'}</span>
                                        {view.cutover_at ? ` · ${t('cut over :when', { when: ago(view.cutover_at) })}` : ''}
                                        {view.failback_at ? ` · ${t('back on this server :when', { when: ago(view.failback_at) })}` : ''}
                                    </p>
                                    {canEdit && (
                                        <>
                                            <div>
                                                {!live ? (
                                                    <Button
                                                        disabled={busy}
                                                        onClick={confirmed(
                                                            t('Cut over :app to CloudFront?', { app }),
                                                            'cutoverServerless',
                                                            t("The certificate, the distribution and the test URL are checked; then the job's output gives the DNS records to change at your DNS provider — traffic moves when you change them."),
                                                        )}
                                                    >
                                                        <Zap /> {t('Cutover')}
                                                    </Button>
                                                ) : (
                                                    <Button
                                                        variant="outline"
                                                        disabled={busy}
                                                        onClick={confirmed(
                                                            t('Send :app back to this server?', { app }),
                                                            'failbackServerless',
                                                            t("The job's output gives the DNS records to put back; this server answers as it always did, with its own certificate."),
                                                        )}
                                                    >
                                                        <Undo2 /> {t('Failback')}
                                                    </Button>
                                                )}
                                            </div>
                                            <Hint>{t("Cipi does not change your DNS: the job's output says which records to change, and where they point.")}</Hint>
                                        </>
                                    )}
                                </>
                            )}
                        </Service>
                    )}

                    {/* Settings: turn on, change, turn off */}
                    <Service
                        icon={<SlidersHorizontal />}
                        title={on ? t('Settings') : t('Turn Lambda on')}
                        description={
                            on
                                ? t('Saved, they are deployed on Lambda at once. An app whose cipi.yml has serverless: gets those settings back at its next apply — change them there.')
                                : t('AWS must be set up on this server, with the third policy on its role (Server → AWS). The first app turned on sets Lambda up on the server too: a private subnet, the proxy, a bucket. The app needs bref/bref and bref/laravel-bridge (and bref/secrets-loader) in its composer.json, deployed — Check below says what is missing.')
                        }
                    >
                        {canEdit ? (
                            <form
                                className="grid gap-4"
                                onSubmit={confirmed(
                                    on ? t('Save the Lambda settings of :app?', { app }) : t('Turn Lambda on for :app?', { app }),
                                    'enableServerless',
                                    on ? t('They are deployed on Lambda at once.') : t('Its role, its function and its parameters are created on AWS, and the current release is deployed there.'),
                                )}
                            >
                                <div className="grid gap-1.5">
                                    {[
                                        ['offload', t('Offload'), t('some routes on Lambda, the rest on this server')],
                                        ['primary', t('Primary'), t('the whole app on Lambda, behind CloudFront; this server as the fallback')],
                                    ].map(([value, name, text]) => (
                                        <label key={value} className="flex cursor-pointer items-start gap-2 text-sm">
                                            <input type="radio" name="sls-mode" className="mt-1 accent-[var(--color-lime)]" value={value} checked={st.slsMode === value} onChange={() => s.set('slsMode', value, true)} />
                                            <span>
                                                <strong>{name}</strong> — {text}
                                            </span>
                                        </label>
                                    ))}
                                    {s.error('slsMode') && <p className="text-xs text-destructive">{tServer(s.error('slsMode'))}</p>}
                                </div>
                                {st.slsMode === 'offload' ? (
                                    <Field
                                        label={t('The prefixes Lambda answers')}
                                        htmlFor="sls-routes"
                                        error={s.error('slsRoutes')}
                                        hint={t('Up to 10, each starting and ending with /. A prefix already used by a proxy, a redirect or a static route of the app is refused.')}
                                        className="sm:max-w-md"
                                    >
                                        <Input id="sls-routes" className="font-mono" {...b.text('slsRoutes')} placeholder="/pdf/, /exports/" autoComplete="off" spellCheck={false} />
                                    </Field>
                                ) : (
                                    <Fields cols={3}>
                                        <Field
                                            label={t('From S3, as they are in public/')}
                                            htmlFor="sls-assets"
                                            error={s.error('slsAssets')}
                                            hint={t('Up to 20 files or folders. Uploaded files (storage/) are not here: in primary mode they belong on S3 (App → AWS).')}
                                        >
                                            <Input id="sls-assets" className="font-mono" {...b.text('slsAssets')} placeholder={t('empty: build, favicon.ico, … found by the server')} autoComplete="off" spellCheck={false} />
                                        </Field>
                                        <Field
                                            label={t('Kept on this server')}
                                            htmlFor="sls-vps"
                                            error={s.error('slsRoutesVps')}
                                            hint={t('Up to 4 prefixes CloudFront sends here rather than to the function — long work, websockets. Empty: none.')}
                                        >
                                            <Input id="sls-vps" className="font-mono" {...b.text('slsRoutesVps')} placeholder="/exports/, /horizon/" autoComplete="off" spellCheck={false} />
                                        </Field>
                                        <Field
                                            label={t('This server, for CloudFront')}
                                            htmlFor="sls-origin"
                                            error={s.error('slsOrigin')}
                                            hint={t("A hostname of this server that answers with the app's certificate, for the prefixes kept here — origin.example.com.")}
                                        >
                                            <Input id="sls-origin" className="font-mono" {...b.text('slsOrigin')} placeholder={t("empty: the instance's public name")} autoComplete="off" spellCheck={false} />
                                        </Field>
                                    </Fields>
                                )}
                                <Fields cols={3}>
                                    <Field label={t('Memory (MB)')} htmlFor="sls-memory" error={s.error('slsMemory')}>
                                        <Input id="sls-memory" type="number" min={128} max={10240} step={64} {...b.text('slsMemory')} />
                                    </Field>
                                    <Field label={t('Timeout (s)')} htmlFor="sls-timeout" error={s.error('slsTimeout')}>
                                        <Input id="sls-timeout" type="number" min={1} max={st.slsMode === 'primary' ? 28 : 900} {...b.text('slsTimeout')} />
                                    </Field>
                                    <Field label={t('Concurrency')} htmlFor="sls-concurrency" error={s.error('slsConcurrency')} hint={t("Requests at the same time, at most: it also caps the connections to this server's database.")}>
                                        <Input id="sls-concurrency" type="number" min={1} max={1000} {...b.text('slsConcurrency')} />
                                    </Field>
                                </Fields>
                                <div className="flex flex-wrap gap-2">
                                    <Button type="submit" disabled={busy}>
                                        {on ? t('Save the settings') : t('Turn Lambda on')}
                                    </Button>
                                    {on && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={busy || live}
                                            title={live ? t('It is cut over: fail back first, and wait for DNS.') : undefined}
                                            onClick={confirmed(
                                                t('Turn Lambda off for :app?', { app }),
                                                'disableServerless',
                                                mode === 'primary'
                                                    ? t('Its routes come back to this server first, then its functions, role, parameters, CloudFront distribution and certificate are removed from AWS.')
                                                    : t('Its routes come back to this server first, then its functions, role and parameters are removed from AWS.'),
                                                true,
                                            )}
                                        >
                                            <Power /> {t('Turn Lambda off')}
                                        </Button>
                                    )}
                                </div>
                            </form>
                        ) : (
                            <Hint>{t('Turning Lambda on and changing its settings needs Edit on this app.')}</Hint>
                        )}
                    </Service>

                    {/* What the app needs */}
                    <Service
                        icon={<Wrench />}
                        title={t('What the app needs')}
                        description={`${t('Bref and its Laravel bridge in the release, the PHP version, sessions, cache and database that work from Lambda, the size of vendor/ and of the environment, the version live on Lambda')}${
                            st.slsMode === 'primary' || mode === 'primary' ? t(', the certificate and CloudFront') : ''
                        }.`}
                        badge={
                            <Button variant="outline" size="sm" disabled={s.isBusy('checkAppServerless')} onClick={() => void s.call('checkAppServerless')}>
                                {t('Check')}
                            </Button>
                        }
                    >
                        {st.appSlsDoctorError ? (
                            <p className="text-sm text-danger">{tServer(st.appSlsDoctorError)}</p>
                        ) : st.appSlsDoctor !== null && st.appSlsDoctor !== undefined ? (
                            <Checks checks={st.appSlsDoctor.checks ?? []} />
                        ) : (
                            <p className="text-sm text-muted-foreground">{t('Not checked yet.')}</p>
                        )}
                    </Service>

                    {on && st.can?.logs && (
                        // The function's logs
                        <Service
                            icon={<List />}
                            title={t("The function's logs")}
                            description={t("What CloudWatch has: Laravel's log (it writes to stderr on Lambda), PHP's errors, the time and memory of each request.")}
                        >
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    void s.call('readServerlessLogs');
                                }}
                            >
                                <Fields cols="sm:grid-cols-[14rem_10rem_auto]">
                                <Field label={t('Function')} htmlFor="sls-log-fn">
                                    <NativeSelect id="sls-log-fn" {...b.text('slsLogFunction')}>
                                        <option value="web">{t('web — the requests')}</option>
                                        <option value="artisan">{t('artisan — the commands')}</option>
                                    </NativeSelect>
                                </Field>
                                <Field label={t('Since')} htmlFor="sls-log-since">
                                    <NativeSelect id="sls-log-since" {...b.text('slsLogSince')}>
                                        {[
                                            ['15m', '15 minutes'],
                                            ['1h', 'an hour'],
                                            ['6h', '6 hours'],
                                            ['1d', 'a day'],
                                            ['7d', 'a week'],
                                        ].map(([value, label]) => (
                                            <option key={value} value={value}>
                                                {t(label)}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                                <FieldActions>
                                    <Button type="submit" variant="outline" disabled={s.isBusy('readServerlessLogs')}>
                                        {t('Read')}
                                    </Button>
                                </FieldActions>
                                </Fields>
                            </form>
                            {st.appSlsLogsError ? (
                                <p className="text-sm text-danger">{tServer(st.appSlsLogsError)}</p>
                            ) : st.appSlsLogs !== null && st.appSlsLogs !== undefined ? (
                                (st.appSlsLogs.lines ?? []).length === 0 ? (
                                    <p className="text-sm text-muted-foreground">{t('Nothing in this time.')}</p>
                                ) : (
                                    <Terminal lines={st.appSlsLogs.lines} title={as.functions?.[st.appSlsLogs.function ?? 'web'] ?? 'lambda'} subtitle={t('since :since', { since: st.appSlsLogs.since ?? '' })} />
                                )
                            ) : null}
                        </Service>
                    )}

                    {on && (
                        // Leaving Cipi
                        <Service
                            icon={<FileText />}
                            title={t('A serverless.yml for plain Bref')}
                            description={t('The same function, role and settings for the Serverless Framework, if one day the app leaves Cipi. Nothing changes on AWS: it is a file to keep.')}
                            badge={
                                <Button variant="outline" size="sm" disabled={s.isBusy('ejectServerless')} onClick={() => void s.call('ejectServerless')}>
                                    {t('Show')}
                                </Button>
                            }
                        >
                            {st.appSlsEjectError ? (
                                <p className="text-sm text-danger">{tServer(st.appSlsEjectError)}</p>
                            ) : st.appSlsEject !== null && st.appSlsEject !== undefined ? (
                                <div className="relative">
                                    <Button variant="outline" size="sm" className="absolute top-2 right-2" onClick={() => void copyText(String(st.appSlsEject.yaml ?? ''))}>
                                        {t('Copy')}
                                    </Button>
                                    <pre className="max-h-96 overflow-auto border border-border bg-muted/40 p-3 font-mono text-xs">{st.appSlsEject.yaml ?? ''}</pre>
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">{t('Not shown yet.')}</p>
                            )}
                        </Service>
                    )}

                    <Hint>
                        {t('Done on the server, not here: artisan on Lambda —')} <code>sudo cipi serverless run {app} -- about</code> — {t('and removing Lambda from the server once no app uses it —')}{' '}
                        <code>sudo cipi serverless uninstall</code>.
                    </Hint>
                </div>
            )}
        </Section>
    );
}
