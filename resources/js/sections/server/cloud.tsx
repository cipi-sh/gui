import { Link } from '@inertiajs/react';
import { Cloud, FileText, RefreshCw, Server, ShieldCheck, Zap } from 'lucide-react';

import { Choices } from '@/components/choices';
import { Detail, Details, NativeSelect } from '@/components/details';
import { Field, FieldActions, Fields, FormActions } from '@/components/field';
import { Notice } from '@/components/notice';
import { Cards, Section } from '@/components/page';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { t, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import { appUrl, type SectionProps } from './types';

const Title = ({ Icon, children }: { Icon: typeof Cloud; children: React.ReactNode }) => (
    <span className="flex items-center gap-2">
        <Icon className="size-4 shrink-0 text-muted-foreground" />
        {children}
    </span>
);
const steps = 'grid list-decimal gap-2 pl-5 text-sm leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-[0.92em] [&_code]:text-foreground/80';
const off = <Badge variant="muted">{t('off')}</Badge>;
const again = (s: SectionProps['s'], method: string) => (
    <Button variant="outline" onClick={() => void s.call(method)} disabled={s.isBusy(method)}>
        <RefreshCw /> {t('Read again')}
    </Button>
);

/** Server → AWS: SES, S3, RDS, ElastiCache and SQS for the apps of a server on EC2. Nothing here deletes. */
export function Aws({ s, ask }: SectionProps) {
    const st = s.state;
    const can = s.data.canManage;
    const d = s.data.tab.aws ?? { installedAgo: null, policies: null, instances: [] };
    const aw = st.awsServer ?? {};
    const apps: any[] = Array.isArray(aw.apps) ? aw.apps : [];
    const installed = Boolean(aw.installed);
    const boundary = String(aw.boundary_policy ?? 'cipi-app-boundary');
    const role = String(aw.suggested_role ?? 'cipi-server');
    // RDS, ElastiCache and SQS: a server that knows them lists its instances (an empty list when none).
    const data = 'instances' in aw;
    const net = aw.network && typeof aw.network === 'object' ? aw.network : null;
    const policies: { name: string; json: string; what: string }[] | null = d.policies;
    const show = (label: string) => (
        <Button variant="outline" onClick={() => void s.call('loadAwsPolicy')} disabled={s.isBusy('loadAwsPolicy')}>
            <FileText /> {label}
        </Button>
    );

    return (
        <div className="grid gap-4">
            <Cards cols="lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <Section
                    title={<Title Icon={Cloud}>{t('AWS for the apps of this server')}</Title>}
                    description={
                        data
                            ? t("An app's mail through Amazon SES and its files on an S3 bucket of its own, its database on RDS, its cache on ElastiCache and its jobs on SQS — for Laravel, Symfony and WordPress apps, on a server that runs on EC2. No key is typed here: the server uses the role of its instance, and gives each app an IAM user of its own.")
                            : t("An app's mail through Amazon SES and its files on an S3 bucket of its own — for Laravel, Symfony and WordPress apps, on a server that runs on EC2. No key is typed here: the server uses the role of its instance, and gives each app an IAM user of its own.")
                    }
                    actions={again(s, 'loadAws')}
                >
                    {st.awsUnavailable ? (
                        <Notice type="warn">{tServer(st.awsUnavailable)}</Notice>
                    ) : st.awsServer == null ? (
                        <Skeleton className="h-32" />
                    ) : !aw.ec2 ? (
                        <Notice type="info">{t('This server is not an EC2 instance: SES and S3 for its apps need a Cipi server on EC2. An app on any server can still use them with keys of its own, in its Environment.')}</Notice>
                    ) : !installed ? (
                        <div className="grid gap-4">
                            <p className="text-sm">{tx('Set it up once, in the AWS console of account :account (:region):', { account: <span className="font-mono">{aw.account ?? '?'}</span>, region: aw.region ?? '?' })}</p>
                            <ol className={steps}>
                                <li>{tx('IAM → Policies → Create policy, with the first document below, named :name: the most any app of this server can ever do. Cipi cannot change it.', { name: <code>{boundary}</code> })}</li>
                                <li>{tx('IAM → Policies → Create policy, with the second document, named :name.', { name: <code>{role}</code> })}</li>
                                <li>{tx('IAM → Roles → Create role → AWS service: EC2 → attach :policy, named :name.', { policy: <code>{role}</code>, name: <code>{role}</code> })}</li>
                                <li>{tx('EC2 → this instance → Actions → Security → Modify IAM role → :name.', { name: <code>{role}</code> })}</li>
                                <li>{t('Then set it up here.')}</li>
                                <li>{tx('For Laravel apps on Lambda as well (Server → Lambda): IAM → Policies → Create policy with the third document, named `cipi-server-lambda`, and attach it to the same role. Without it, SES and S3 work all the same.')}</li>
                                {data && <li>{tx("For apps' databases on RDS, caches on ElastiCache and jobs on SQS: IAM → Policies → Create policy with the fourth document, named `cipi-server-data`, and attach it to the same role. Without it, the rest works all the same.")}</li>}
                            </ol>
                            <FormActions>
                                {can && (
                                    <Button
                                        disabled={Boolean(st.jobRunning)}
                                        onClick={() => ask({ title: t('Set up AWS on this server?'), body: t('The role of the instance is checked, and a firewall rule lets only root reach the instance metadata.'), confirm: t('Set up AWS'), run: () => void s.call('installAws') })}
                                    >
                                        <ShieldCheck /> {t('Set up AWS')}
                                    </Button>
                                )}
                                {show(t('Show the policies'))}
                            </FormActions>
                        </div>
                    ) : (
                        <div className="grid gap-4">
                            <Details>
                                <Detail label={t('Account')}>
                                    <span className="font-mono">{aw.account ?? '—'}</span> <span className="text-muted-foreground">{aw.region ?? ''}</span>
                                </Detail>
                                <Detail label={t('Role of the instance')} mono>
                                    {aw.role ?? '—'}
                                </Detail>
                                <Detail label={t('Who may use the role')}>{aw.guard ? <Badge variant="success">{t('root only')}</Badge> : <Badge variant="high">{t('anyone on the server')}</Badge>}</Detail>
                                <Detail label={t('Set up')}>{d.installedAgo ?? '—'}</Detail>
                            </Details>
                            {!aw.guard && <Notice type="warn">{t('The firewall rule that keeps the role for root is not working: any user of the server could use it. Set AWS up again to put it back.')}</Notice>}
                            <FormActions>
                                {show(t('The policies'))}
                                {can && (
                                    <Button
                                        variant="outline"
                                        disabled={Boolean(st.jobRunning)}
                                        onClick={() => ask({ title: t('Set AWS up again?'), body: t('The role is checked again and the firewall rule written again.'), confirm: t('Set up again'), run: () => void s.call('installAws') })}
                                    >
                                        <RefreshCw /> {t('Set up again')}
                                    </Button>
                                )}
                            </FormActions>
                        </div>
                    )}
                </Section>

                <Section flush title={t('Apps')} description={data ? t('Which app uses what.') : t('Which app uses SES or S3.')}>
                    {apps.length === 0 ? (
                        <p className="p-5 text-sm text-muted-foreground">{data ? t("No app uses AWS yet. Turn each service on from an app's AWS section.") : t("No app uses SES or S3 yet. Turn them on from an app's AWS section.")}</p>
                    ) : (
                        <ul className="divide-y">
                            {apps.map((app, i) => {
                                const uses = (
                                    [
                                        ['RDS', app.database, app.database_attached],
                                        ['ElastiCache', app.cache, app.cache_attached],
                                        ['SQS', app.queues, app.queues_attached],
                                    ] as [string, unknown, unknown][]
                                ).filter(([, where]) => (Array.isArray(where) ? where.length > 0 : Boolean(where)));
                                const url = appUrl(s, String(app.app ?? ''));

                                return (
                                    <li key={app.app ?? i} className="grid gap-1.5 px-5 py-3 text-sm">
                                        <Link href={`${url}${url.includes('?') ? '&' : '?'}tab=aws`} className="w-fit font-medium hover:underline">
                                            {app.app ?? ''}
                                        </Link>
                                        {/* One line for each thing the app has on AWS, the name first: the lines of every app read alike. */}
                                        <dl className="grid grid-cols-[3rem_minmax(0,1fr)] items-center gap-x-3 gap-y-0.5 text-xs [&>*]:min-h-[1.375rem]">
                                            <dt className="flex items-center text-muted-foreground">{t('Mail')}</dt>
                                            <dd className="flex min-w-0 items-center gap-2">
                                                {app.mail ? (
                                                    <>
                                                        <span className="truncate">{app.mail}</span> {!app.mail_attached && off}
                                                    </>
                                                ) : (
                                                    '—'
                                                )}
                                            </dd>
                                            <dt className="flex items-center text-muted-foreground">{t('Files')}</dt>
                                            <dd className="flex min-w-0 items-center gap-2">
                                                {app.bucket ? (
                                                    <>
                                                        <span className="truncate font-mono">{app.bucket}</span> {!app.storage_attached && off}
                                                    </>
                                                ) : (
                                                    '—'
                                                )}
                                            </dd>
                                            {data && (
                                                <>
                                                    <dt className="flex items-center text-muted-foreground">{t('Data')}</dt>
                                                    <dd className="flex min-w-0 flex-wrap items-center gap-1.5">
                                                        {uses.length === 0
                                                            ? '—'
                                                            : uses.map(([what, where, on]) => (
                                                                  <Badge key={what} variant={on ? 'low' : 'muted'} title={Array.isArray(where) ? where.join(', ') : String(where)}>
                                                                      {what}
                                                                      {!on && ` · ${t('off')}`}
                                                                  </Badge>
                                                              ))}
                                                    </dd>
                                                </>
                                            )}
                                        </dl>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </Section>
            </Cards>

            {st.awsPolicyError ? (
                <Notice type="warn">{tServer(st.awsPolicyError)}</Notice>
            ) : (
                policies && (
                    <Section title={<Title Icon={FileText}>{t('The policies')}</Title>} description={t('The documents to paste in the AWS console, with the account of this server filled in.')}>
                        <div className="grid gap-5">
                            {policies.map((policy) => (
                                <div key={policy.name} className="grid gap-2">
                                    <p className="text-sm leading-relaxed text-muted-foreground">
                                        <span className="font-mono font-medium text-foreground">{policy.name}</span> — {t(policy.what)}
                                    </p>
                                    <Terminal lines={policy.json} title={policy.name} maxHeight="18rem" />
                                </div>
                            ))}
                        </div>
                    </Section>
                )
            )}

            {data && installed && (
                <Section
                    flush
                    title={<Title Icon={Server}>{t('RDS and ElastiCache')}</Title>}
                    description={t("The instances of this server's apps: one of each shared by them, as MariaDB and Valkey are on the server, and those of an app's own. AWS bills each by the hour for as long as it exists.")}
                >
                    {(d.instances as any[]).length === 0 ? (
                        <p className="p-5 text-sm text-muted-foreground">{t('None yet. The first app that moves its database or its cache creates the shared one.')}</p>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Instance')}</TableHead>
                                    <TableHead className="hidden @2xl:table-cell">{t('Kind')}</TableHead>
                                    <TableHead className="hidden @xl:table-cell">{t('Used by')}</TableHead>
                                    <TableHead className="text-right">{t('Status')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {(d.instances as any[]).map((instance) => {
                                    const kind = [instance.kind, instance.engine, instance.class].filter(Boolean).join(' · ');
                                    const by = instance.apps.length > 0 ? instance.apps.join(', ') : t('no app');

                                    return (
                                        <TableRow key={instance.id}>
                                            <TableCell>
                                                <span className="flex items-center gap-2">
                                                    <span className="font-mono text-[0.8125rem] font-medium">{instance.id}</span>
                                                    <Badge variant="muted">{instance.shared ? t('shared') : t('of :app', { app: instance.app || t('one app') })}</Badge>
                                                </span>
                                                <span className="mt-0.5 block text-xs whitespace-normal text-muted-foreground @2xl:hidden">{kind}</span>
                                                <span className="block text-xs whitespace-normal text-muted-foreground @xl:hidden">{by}</span>
                                            </TableCell>
                                            <TableCell className="hidden text-sm @2xl:table-cell">{kind}</TableCell>
                                            <TableCell className="hidden text-sm @xl:table-cell">{by}</TableCell>
                                            <TableCell className="text-right">{instance.status !== '' ? <Badge variant={instance.status === 'available' ? 'success' : 'medium'}>{instance.status}</Badge> : '—'}</TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    )}
                    {net && (
                        <p className="border-t px-5 py-3 text-xs leading-relaxed text-muted-foreground">
                            {tx('Private subnets :cidrs in :vpc; reached only from this server, and from its Lambda functions once they are set up, through :sg.', {
                                cidrs: (net.cidrs ?? []).map(String).join(', '),
                                vpc: <span className="font-mono">{net.vpc ?? ''}</span>,
                                sg: <span className="font-mono">{net.sg ?? ''}</span>,
                            })}
                        </p>
                    )}
                </Section>
            )}

            <p className="text-xs leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-foreground/80">
                {data
                    ? tx(
                          'Turning off keeps the SES identity, the bucket and its files, the database on RDS, the cache and the queues. Deleting them, and removing AWS from the server, is done on the server: `sudo cipi aws mail|storage|database|cache|queues <app> destroy --confirm=<app>`, `sudo cipi aws instances destroy <id> --confirm=<id>` (an instance no app uses), `sudo cipi aws uninstall`.',
                      )
                    : tx('Turning off keeps the SES identity, the bucket and its files. Deleting them, and removing AWS from the server, is done on the server: `sudo cipi aws mail|storage <app> destroy --confirm=<app>`, `sudo cipi aws uninstall`.')}
            </p>
        </div>
    );
}

const PORTS: Record<number, string> = { 3306: 'MySQL / MariaDB', 5432: 'PostgreSQL', 6379: 'Valkey / Redis', 11211: 'Memcached', 25: 'mail', 465: 'mail', 587: 'mail', 2525: 'mail' };

/** Server → Lambda: what the server set up so its Laravel apps can run on AWS Lambda too. Nothing here removes it. */
export function Lambda({ s, ask }: SectionProps) {
    const st = s.state;
    const can = s.data.canManage;
    const d = s.data.tab.sls ?? { setupAgo: null, awsUrl: '#' };
    const sl = st.slsServer ?? {};
    const apps: any[] = Array.isArray(sl.apps) ? sl.apps : [];
    const ports: number[] = (sl.ports ?? []).map(Number);
    // AWS itself: read with the tab — Lambda needs it set up first.
    const awsKnown = st.awsServer != null && typeof st.awsServer === 'object';
    const awsReady = awsKnown && Boolean(st.awsServer.installed);
    const notEc2 = awsKnown && !st.awsServer.ec2;
    const awsLink = (text: string) => (
        <Link href={d.awsUrl} className="underline underline-offset-2">
            {text}
        </Link>
    );

    return (
        <div className="grid gap-4">
            <Cards cols="lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <Section
                    title={<Title Icon={Zap}>{t('Lambda for the Laravel apps of this server')}</Title>}
                    description={t(
                        "A Laravel app of this server can run on AWS Lambda too, with Bref: a few routes (offload — the rest stays here, under nginx) or the whole app behind CloudFront (primary — this server stays the fallback). Each deploy here is a deploy on Lambda too; the app's database, Valkey and mail stay on this server, reached from a private subnet.",
                    )}
                    actions={again(s, 'loadServerless')}
                >
                    {st.slsUnavailable ? (
                        <Notice type="warn">
                            {tServer(st.slsUnavailable)} {st.slsAwsMissing && awsLink(t('Server → AWS'))}
                        </Notice>
                    ) : st.slsServer == null ? (
                        <Skeleton className="h-32" />
                    ) : notEc2 ? (
                        <Notice type="info">{t('This server is not an EC2 instance: Lambda for its apps needs a Cipi server on EC2, in the VPC the functions join.')}</Notice>
                    ) : !sl.setup ? (
                        awsKnown && !awsReady ? (
                            <Notice type="info">{tx('AWS is not set up on this server yet: do that first, with the third policy attached to the role — [Server → AWS](aws).', { aws: awsLink })}</Notice>
                        ) : (
                            <div className="grid gap-4">
                                <p className="text-sm">{t('Before setting it up, in the AWS console:')}</p>
                                <ol className={steps}>
                                    <li>{tx('Update the boundary policy `cipi-app-boundary` with the document of today (Server → AWS → the policies): it now lets a function write its logs, join the subnet and read its own parameters.')}</li>
                                    <li>{tx('IAM → Policies → Create policy with the third document, named `cipi-server-lambda`, and attach it to the role of the instance next to `cipi-server`.')}</li>
                                </ol>
                                <p className="text-sm leading-relaxed text-muted-foreground">
                                    {t(
                                        "Setting up creates, in the server's VPC and availability zone: a small private subnet for the functions (a /26 nobody else uses), two security groups — the functions reach this server and nothing else does — a bucket for the packages, an IAM user that may only invoke the functions, and the proxy nginx sends offloaded routes to. Run again, it puts back what is missing.",
                                    )}
                                </p>
                                <Field label={t("The functions' way out to the internet (AWS APIs, Stripe, …)")} error={s.error('slsNat')}>
                                    <Choices
                                        label={t("The functions' way out to the internet")}
                                        options={[
                                            { value: 'instance', title: t('Through this server'), text: t('No cost; the server forwards their traffic (its firewall keeps doing its job).') },
                                            { value: 'gateway', title: t('A NAT gateway'), text: t('AWS bills it by the hour and by the GB; the functions reach the internet even with this server down.') },
                                        ]}
                                        value={st.slsNat ?? 'instance'}
                                        onChange={(nat) => s.set('slsNat', nat)}
                                    />
                                </Field>
                                {can && (
                                    <FormActions>
                                        <Button
                                            disabled={Boolean(st.jobRunning)}
                                            onClick={() =>
                                                ask({
                                                    title: t('Set up Lambda on this server?'),
                                                    body: t('A subnet, two security groups, a bucket, an IAM user and a proxy are created; the firewall opens the ports the functions use, to the subnet alone.'),
                                                    confirm: t('Set up Lambda'),
                                                    run: () => void s.call('setupServerless'),
                                                })
                                            }
                                        >
                                            <Zap /> {t('Set up Lambda')}
                                        </Button>
                                    </FormActions>
                                )}
                            </div>
                        )
                    ) : (
                        <div className="grid gap-4">
                            <Details>
                                <Detail label={t('Subnet of the functions')}>
                                    <span className="font-mono">{sl.subnet ?? '—'}</span> <span className="text-muted-foreground">{sl.cidr ?? ''}</span>
                                </Detail>
                                <Detail label={t('This server, for the functions')} mono>
                                    {sl.private_ip ?? '—'}
                                </Detail>
                                <Detail label={t('Way out to the internet')}>{sl.nat === 'gateway' ? t('a NAT gateway') : t('through this server')}</Detail>
                                <Detail label={t('Proxy for offloaded routes')}>{sl.proxy ? <Badge variant="success">{t('running')}</Badge> : <Badge variant="high">{t('not running')}</Badge>}</Detail>
                                <Detail label={t('Bucket of the packages')} mono>
                                    {sl.bucket ?? '—'}
                                </Detail>
                                <Detail label={t('Set up')}>{d.setupAgo ?? '—'}</Detail>
                                <Detail label={t('Open to the functions, and only to them')}>
                                    {ports.length === 0 ? (
                                        <span className="text-muted-foreground">{t("nothing yet — an app's first deploy on Lambda opens what its .env uses")}</span>
                                    ) : (
                                        <span className="flex flex-wrap gap-1.5">
                                            {ports.map((port) => (
                                                <Badge key={port} variant="muted" className="font-mono">
                                                    {port}
                                                    {PORTS[port] && <span className="font-sans font-normal">{t(PORTS[port])}</span>}
                                                </Badge>
                                            ))}
                                        </span>
                                    )}
                                </Detail>
                            </Details>
                            {!sl.proxy && <Notice type="warn">{t('The proxy is not running: offloaded routes answer 502. Set Lambda up again to put it back.')}</Notice>}
                            {can && (
                                <Fields cols="grid-cols-[minmax(0,16rem)_auto] justify-start">
                                    <Field label={t('Way out')} htmlFor="sls-nat">
                                        <NativeSelect id="sls-nat" value={st.slsNat ?? 'instance'} onChange={(e) => s.set('slsNat', e.target.value)}>
                                            <option value="instance">{t('through this server')}</option>
                                            <option value="gateway">{t('a NAT gateway')}</option>
                                        </NativeSelect>
                                    </Field>
                                    <FieldActions>
                                        <Button
                                            variant="outline"
                                            disabled={Boolean(st.jobRunning)}
                                            onClick={() => ask({ title: t('Set Lambda up again?'), body: t('What is missing is put back; with another way out, the route of the subnet changes.'), confirm: t('Set up again'), run: () => void s.call('setupServerless') })}
                                        >
                                            <RefreshCw /> {t('Set up again')}
                                        </Button>
                                    </FieldActions>
                                </Fields>
                            )}
                        </div>
                    )}
                </Section>

                <Section flush title={t('Apps on Lambda')} description={t('Which app runs there, and how.')}>
                    {apps.length === 0 ? (
                        <p className="p-5 text-sm text-muted-foreground">{tx("No app is on Lambda yet. Turn it on from a Laravel app's Lambda section, or with `serverless:` in its cipi.yml.")}</p>
                    ) : (
                        <ul className="divide-y">
                            {apps.map((app, i) => {
                                const url = appUrl(s, String(app.app ?? ''));

                                return (
                                    <li key={app.app ?? i} className="grid gap-1 px-5 py-3 text-sm">
                                        <span className="flex items-center justify-between gap-3">
                                            <Link href={`${url}${url.includes('?') ? '&' : '?'}tab=serverless`} className="truncate font-medium hover:underline">
                                                {app.app ?? ''}
                                            </Link>
                                            <span className="shrink-0 text-xs text-muted-foreground">{app.version ? t('version :n', { n: app.version }) : '—'}</span>
                                        </span>
                                        <span className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                            <Badge variant="low">{app.mode ?? ''}</Badge>
                                            {app.mode === 'offload' && (app.routes ?? []).length > 0 && <span className="font-mono [overflow-wrap:anywhere]">{(app.routes as string[]).join(', ')}</span>}
                                            {app.mode === 'primary' && <span>{app.live ? t('cut over') : t('not cut over')}</span>}
                                        </span>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </Section>
            </Cards>
            <p className="text-xs leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-foreground/80">
                {tx("Removing Lambda from the server is done on the server, once no app is on it: `sudo cipi serverless uninstall`. Artisan on Lambda, too, is the server's shell: `sudo cipi serverless run <app> -- about` (migrations already run here, at each deploy).")}
            </p>
        </div>
    );
}
