import { Link } from '@inertiajs/react';
import { CircleCheck, CircleX, Cloud, Database, Info, KeyRound, List, Mail, Package, RefreshCw, TriangleAlert, Upload, Wrench, Zap } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';

import { Check, Hint } from '@/components/details';
import { Field } from '@/components/field';
import { Notice } from '@/components/notice';
import { Copyable, Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { bind } from '@/lib/bind';
import { ago, number } from '@/lib/format';
import { t, tServer } from '@/lib/i18n';

import type { SectionProps } from './types';

/** One AWS service of the app: what it is, whether it is on, and its form. */
export function Service({ icon, title, description, badge, children }: { icon: ReactNode; title: string; description: ReactNode; badge?: ReactNode; children: ReactNode }) {
    return (
        <div className="border border-border">
            <div className="flex flex-wrap items-start justify-between gap-3 border-b border-border px-4 py-3">
                <div className="min-w-[12rem] flex-1">
                    <h3 className="flex items-center gap-2 text-sm font-semibold [&_svg]:size-4">
                        {icon} {title}
                    </h3>
                    <p className="mt-0.5 text-xs text-muted-foreground">{description}</p>
                </div>
                {badge}
            </div>
            <div className="grid gap-3 p-4">{children}</div>
        </div>
    );
}

export function OnOff({ state }: { state: 'on' | 'off' | 'pending' }) {
    return <Badge variant={state === 'on' ? 'success' : state === 'pending' ? 'medium' : 'muted'}>{state === 'on' ? t('On') : state === 'pending' ? t('Waiting for the instance') : t('Off')}</Badge>;
}

/** What a check found: done, missing, to look at. */
export function Checks({ checks }: { checks: any[] }) {
    return (
        <ul className="grid gap-1.5">
            {checks.map((check, i) => {
                const status = String(check.status ?? 'info');

                return (
                    <li key={i} className="flex items-start gap-2 text-sm">
                        {status === 'ok' ? (
                            <CircleCheck className="mt-0.5 size-4 shrink-0 text-success" />
                        ) : status === 'fail' ? (
                            <CircleX className="mt-0.5 size-4 shrink-0 text-danger" />
                        ) : status === 'warn' ? (
                            <TriangleAlert className="mt-0.5 size-4 shrink-0 text-warning" />
                        ) : (
                            <Info className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                        )}
                        <span>
                            {tServer(check.item ?? '')}
                            {check.hint && <span className="text-muted-foreground"> — {tServer(check.hint)}</span>}
                        </span>
                    </li>
                );
            })}
        </ul>
    );
}

export function Aws({ s, ask }: SectionProps) {
    const st = s.state;
    const view = s.data.tab;
    const b = bind(s);
    const app = st.appName;
    const aa = st.appAws;
    const target = String(aa?.target ?? '');
    const supported = ['laravel', 'symfony', 'wp-dotenv', 'wp-config'].includes(target);
    const canEdit = Boolean(st.can?.edit);
    const busy = Boolean(st.jobRunning);
    const wp = target.startsWith('wp-');
    const mail = aa?.mail && typeof aa.mail === 'object' ? aa.mail : null;
    const storage = aa?.storage && typeof aa.storage === 'object' ? aa.storage : null;
    const mailOn = Boolean(mail?.attached);
    const storageOn = Boolean(storage?.attached);
    // RDS, ElastiCache and SQS: a server that knows them gives the three keys, null when unused.
    const hasData = aa !== null && aa !== undefined && 'database' in aa;
    const db = aa?.database && typeof aa.database === 'object' ? aa.database : null;
    const cache = aa?.cache && typeof aa.cache === 'object' ? aa.cache : null;
    const queues = aa?.queues && typeof aa.queues === 'object' ? aa.queues : null;
    const dbOn = Boolean(db?.attached);
    const cacheOn = Boolean(cache?.attached);
    const queuesOn = Boolean(queues?.attached);
    const jobs = ['laravel', 'symfony'].includes(target); // cache and queues: not WordPress
    const dbState = dbOn ? 'on' : db?.pending ? 'pending' : 'off';
    const cacheState = cacheOn ? 'on' : cache?.pending ? 'pending' : 'off';
    const confirmed = (title: string, method: string, body?: string, danger = false) => (e?: FormEvent) => {
        e?.preventDefault();
        ask({ title, body, confirm: t('Confirm'), danger, run: () => void s.call(method) });
    };

    return (
        <Section
            title={
                <span className="flex items-center gap-2">
                    <Cloud className="size-4" /> AWS
                </span>
            }
            description={t("The app's mail through Amazon SES and its files on an S3 bucket of its own. The server gives the app an IAM user of its own and writes its key where the app reads it — the panel never sees the secret.")}
            actions={
                <Button variant="outline" size="sm" disabled={s.isBusy('loadAppAws')} onClick={() => void s.call('loadAppAws')}>
                    <RefreshCw /> {t('Read again')}
                </Button>
            }
        >
            {!st.appAwsLoaded ? (
                <Skeleton className="h-48 w-full" />
            ) : st.appAwsUnavailable ? (
                <Notice type="info">
                    {tServer(st.appAwsUnavailable)}{' '}
                    {st.appAwsNotSetUp && view.server_url && (
                        <Link href={view.server_url} className="underline underline-offset-2">
                            {t('Server → AWS')}
                        </Link>
                    )}
                </Notice>
            ) : !supported ? (
                <Notice type="info">{t('SES and S3 are wired for Laravel, Symfony and WordPress apps: this one is none of them.')}</Notice>
            ) : (
                <div className="grid gap-4">
                    <p className="text-sm text-muted-foreground">
                        {t('Wired as :target', { target: tServer(view.target_label) })} · {aa.region ?? ''}
                        {aa.user && (
                            <>
                                {' '}
                                · {t('IAM user')} <span className="font-mono">{aa.user}</span>, {t('key')} <span className="font-mono">{aa.key_id ?? '—'}</span>
                            </>
                        )}
                    </p>

                    {/* Mail through SES */}
                    <Service
                        icon={<Mail />}
                        title={t('Mail through SES')}
                        description={`${target === 'laravel' ? t("MAIL_MAILER=ses in the app's .env.") : target === 'symfony' ? t("MAILER_DSN=ses+api://… in the app's .env (symfony/amazon-mailer).") : t('The keys WP Offload SES reads.')} ${t('The earlier settings come back when it is turned off.')}`}
                        badge={mail && <OnOff state={mailOn ? 'on' : 'off'} />}
                    >
                        {mail && (
                            <>
                                <p className="flex flex-wrap items-center gap-2 text-sm">
                                    <span className="font-mono">{mail.domain ?? ''}</span>
                                    <Badge variant={mail.verified ? 'success' : 'medium'}>{mail.verified ? t('verified') : t('not verified yet')}</Badge>
                                    {mail.dkim_status && <Badge variant="muted">DKIM {String(mail.dkim_status).toLowerCase()}</Badge>}
                                </p>
                                {!mail.verified && (mail.records ?? []).length > 0 && (
                                    <div>
                                        <Hint className="mb-2">{t('Add these records at the DNS of the domain; SES checks them by itself.')}</Hint>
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
                                                    {mail.records.map((record: any, i: number) => (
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
                                    </div>
                                )}
                                {mail.sandbox === true && (
                                    <Notice type="warn">
                                        {t('The AWS account is in the SES sandbox: it sends only to addresses verified in SES. Ask AWS for production access in the SES console of :region.', { region: aa.region ?? t('the region') })}
                                    </Notice>
                                )}
                                {mail.max_24h !== undefined && mail.max_24h !== null && !Number.isNaN(Number(mail.max_24h)) && (
                                    <Hint>{t('Up to :count messages a day for the account.', { count: number(Number(mail.max_24h)) })}</Hint>
                                )}
                            </>
                        )}
                        {canEdit &&
                            (mailOn ? (
                                <div>
                                    <Button
                                        variant="outline"
                                        disabled={busy}
                                        onClick={confirmed(t('Stop sending the mail of :app through SES?', { app }), 'awsMailOff', t('Its earlier mail settings come back; the SES identity stays.'))}
                                    >
                                        {t('Turn off')}
                                    </Button>
                                </div>
                            ) : (
                                <form className="grid gap-3" onSubmit={confirmed(t('Send the mail of :app through SES?', { app }), 'awsMailOn', t('The app gets an IAM user of its own and its mail settings change.'))}>
                                    <Field label={t('The domain the app sends from')} htmlFor="aws-mail-domain" error={s.error('awsMailDomain')} className="sm:max-w-sm">
                                        <Input id="aws-mail-domain" {...b.text('awsMailDomain')} placeholder="example.com" autoComplete="off" spellCheck={false} />
                                    </Field>
                                    <Check {...b.check('awsMailForce')}>{t('Replace AWS keys the app already has')}</Check>
                                    <div>
                                        <Button type="submit" disabled={busy}>
                                            {mail ? t('Turn on again') : t('Send through SES')}
                                        </Button>
                                    </div>
                                </form>
                            ))}
                    </Service>

                    {/* Files on S3 */}
                    <Service
                        icon={<Package />}
                        title={t('Files on S3')}
                        description={`${t("A bucket of the app's own: versioning (old versions kept 30 days), no ACLs, HTTPS only. Anyone may read only what is under the public prefixes.")} ${
                            target === 'laravel' ? t("FILESYSTEM_DISK=s3 and AWS_BUCKET in the app's .env.") : target === 'symfony' ? t("AWS_BUCKET in the app's .env, for a Flysystem S3 storage.") : t('The settings WP Offload Media reads.')
                        }`}
                        badge={storage && <OnOff state={storageOn ? 'on' : 'off'} />}
                    >
                        {storage && (
                            <p className="text-sm">
                                {t('Bucket')} <Copyable value={String(storage.bucket ?? '')} /> · {t('public:')}{' '}
                                {(storage.public ?? []).length > 0 ? <span className="font-mono">{storage.public.join(', ')}</span> : <span className="text-muted-foreground">{t('nothing (private)')}</span>}
                            </p>
                        )}
                        {canEdit && (
                            <>
                                <form
                                    className="grid gap-3"
                                    onSubmit={confirmed(
                                        storageOn ? t('Set the public prefixes of the bucket?') : t('Keep the files of :app on a bucket of its own?', { app }),
                                        'awsStorageOn',
                                        storageOn ? t('Those given replace the ones it has.') : t('Its storage settings change; files already on the server are not moved.'),
                                    )}
                                >
                                    <Field label={t('Prefixes anyone may read')} htmlFor="aws-public" error={s.error('awsPublic')} className="sm:max-w-md">
                                        <Input id="aws-public" className="font-mono" {...b.text('awsPublic')} placeholder={t('avatars/, media/ — empty: all private')} autoComplete="off" spellCheck={false} />
                                    </Field>
                                    {!storageOn && <Check {...b.check('awsStorageForce')}>{t('Replace AWS keys the app already has')}</Check>}
                                    <div className="flex flex-wrap gap-2">
                                        <Button type="submit" disabled={busy}>
                                            {storageOn ? t('Save the prefixes') : storage ? t('Turn on again') : t('Use a bucket')}
                                        </Button>
                                        {storageOn && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={busy}
                                                onClick={confirmed(t("Put the files of :app back on the server's disk?", { app }), 'awsStorageOff', t('The bucket and its files stay.'))}
                                            >
                                                {t('Turn off')}
                                            </Button>
                                        )}
                                    </div>
                                </form>
                                {storage && (
                                    <form className="grid gap-3 border-t border-border pt-3" onSubmit={confirmed(t('Copy these files to the bucket?'), 'awsSync', t('A large folder can take a while.'))}>
                                        <p className="text-sm">
                                            <strong>{t('Copy existing files to the bucket.')}</strong>{' '}
                                            <span className="text-muted-foreground">{t('Nothing is deleted, on either side; a copy that stops goes on where it was when run again.')}</span>
                                        </p>
                                        <div className="grid items-start gap-3 sm:grid-cols-2">
                                            <Field label={t('Folder in ~/shared')} htmlFor="aws-sync-from" error={s.error('awsSyncFrom')}>
                                                <Input id="aws-sync-from" className="font-mono" {...b.text('awsSyncFrom')} placeholder={wp ? 'wp-content/uploads' : 'storage/app/public'} autoComplete="off" spellCheck={false} />
                                            </Field>
                                            <Field label={t('Prefix in the bucket')} htmlFor="aws-sync-to" error={s.error('awsSyncTo')}>
                                                <Input id="aws-sync-to" className="font-mono" {...b.text('awsSyncTo')} placeholder={wp ? 'wp-content/uploads/' : 'avatars/'} autoComplete="off" spellCheck={false} />
                                            </Field>
                                        </div>
                                        <div>
                                            <Button type="submit" variant="outline" disabled={busy}>
                                                <Upload /> {t('Copy')}
                                            </Button>
                                        </div>
                                    </form>
                                )}
                            </>
                        )}
                    </Service>

                    {hasData ? (
                        <>
                            {/* The database on RDS */}
                            <Service
                                icon={<Database />}
                                title={t('Database on RDS')}
                                description={`${t('The same engine and version as the server, so moving it is a copy. The app gets a database, a user and a password of its own on the instance, read over TLS.')} ${
                                    target === 'laravel' ? t("DB_HOST and the rest in the app's .env.") : target === 'symfony' ? t("DATABASE_URL in the app's .env.") : t("DB_HOST, DB_NAME, DB_USER and DB_PASSWORD in the app's .env.")
                                }`}
                                badge={db && <OnOff state={dbState} />}
                            >
                                {db && (
                                    <>
                                        <p className="flex flex-wrap items-center gap-2 text-sm">
                                            <span className="font-mono">{db.instance ?? ''}</span>
                                            <Badge variant="muted">{db.shared === false ? t("the app's own") : t("shared by the server's apps")}</Badge>
                                            <span className="text-muted-foreground">
                                                {view.db_engine}
                                                {db.class ? ` · ${db.class}` : ''}
                                                {db.status ? ` · ${db.status}` : ''}
                                            </span>
                                        </p>
                                        <p className="text-sm">
                                            {t('Database')} <span className="font-mono">{db.name ?? ''}</span>, {t('user')} <span className="font-mono">{db.user ?? ''}</span>
                                            {db.endpoint && (
                                                <>
                                                    {' '}
                                                    · <Copyable value={`${db.endpoint}:${db.port ?? ''}`} className="text-xs" />
                                                </>
                                            )}
                                            {dbOn && view.db_since && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · {t('since :when', { when: ago(view.db_since) })}
                                                    {db.copied === false ? `, ${t('started without a copy')}` : ''}
                                                </span>
                                            )}
                                        </p>
                                        {dbState === 'pending' && (
                                            <Notice type="info">
                                                {t('The RDS instance was still being created when the job ended. The app still uses the database on the server: turn it on again once the instance is available, and the move finishes.')}
                                            </Notice>
                                        )}
                                    </>
                                )}
                                {canEdit &&
                                    (dbOn ? (
                                        <div>
                                            <Button
                                                variant="outline"
                                                disabled={busy}
                                                onClick={confirmed(
                                                    t('Put :app back on the database on the server, as it was when it moved?', { app }),
                                                    'awsDatabaseOff',
                                                    t('What the app wrote on RDS since then stays there and is not copied back. The database on RDS stays.'),
                                                    true,
                                                )}
                                            >
                                                {t("Back to the server's database")}
                                            </Button>
                                        </div>
                                    ) : (
                                        <form
                                            className="grid gap-3"
                                            onSubmit={confirmed(
                                                t('Move the database of :app to RDS?', { app }),
                                                'awsDatabaseOn',
                                                `${db ? '' : `${t('An instance may be created first: 5 to 15 minutes, billed by the hour.')} `}${t('The database on the server stays as it is.')}`,
                                            )}
                                        >
                                            {!db && (
                                                <>
                                                    <Check {...b.check('awsDbDedicated')}>{t("An instance of the app's own, instead of the one the server's apps share")}</Check>
                                                    <div className="grid items-start gap-3 sm:grid-cols-2 sm:max-w-md">
                                                        <Field label={t('Class')} htmlFor="aws-db-class" error={s.error('awsDbClass')}>
                                                            <Input id="aws-db-class" className="font-mono" {...b.text('awsDbClass')} placeholder="db.t4g.micro" autoComplete="off" spellCheck={false} />
                                                        </Field>
                                                        <Field label={t('Storage (GB)')} htmlFor="aws-db-storage" error={s.error('awsDbStorage')}>
                                                            <Input id="aws-db-storage" inputMode="numeric" {...b.text('awsDbStorage')} placeholder="20" autoComplete="off" />
                                                        </Field>
                                                    </div>
                                                    <Hint>
                                                        {t('Class and storage are for an instance created now: a shared instance that is there already is used as it is. Creating one takes 5 to 15 minutes, and AWS bills it by the hour for as long as it exists.')}
                                                    </Hint>
                                                </>
                                            )}
                                            <fieldset className="grid gap-1.5">
                                                <legend className="mb-1 text-sm font-medium">{t('The data')}</legend>
                                                {[
                                                    ['copy', t("Copy the app's database from the server")],
                                                    ...(db ? [['replace', t('Copy it over what RDS holds from the last time')]] : []),
                                                    ['none', db ? t('Do not copy: use what RDS holds') : t('Do not copy: start with an empty database')],
                                                ].map(([value, label]) => (
                                                    <label key={value} className="flex cursor-pointer items-center gap-2 text-sm">
                                                        <input type="radio" name="aws-db-copy" className="accent-[var(--color-lime)]" value={value} checked={st.awsDbCopy === value} onChange={() => s.set('awsDbCopy', value, true)} />
                                                        {label}
                                                    </label>
                                                ))}
                                                {s.error('awsDbCopy') && <p className="text-xs text-destructive">{tServer(s.error('awsDbCopy'))}</p>}
                                            </fieldset>
                                            {target === 'laravel' ? (
                                                <Hint>{t('During the copy the app is in maintenance mode (php artisan down), and back up when it ends.')}</Hint>
                                            ) : (
                                                st.awsDbCopy !== 'none' && (
                                                    <>
                                                        <Check {...b.check('awsDbForce')}>{t('Copy without a maintenance mode: what the app writes during the copy stays behind')}</Check>
                                                        <Hint>{t(':kind has no maintenance mode Cipi can turn on: copy it when the site is quiet.', { kind: wp ? 'WordPress' : 'Symfony' })}</Hint>
                                                    </>
                                                )
                                            )}
                                            <div>
                                                <Button type="submit" disabled={busy}>
                                                    {db ? t('Turn on again') : t('Move to RDS')}
                                                </Button>
                                            </div>
                                        </form>
                                    ))}
                            </Service>

                            {jobs && (
                                <>
                                    {/* The cache on ElastiCache */}
                                    <Service
                                        icon={<Zap />}
                                        title={t('Cache on ElastiCache')}
                                        description={`${t("Valkey on ElastiCache, over TLS. On the shared instance the app's user reaches only its own keys.")} ${
                                            target === 'laravel' ? t("REDIS_URL, REDIS_PREFIX and CACHE_STORE=redis in the app's .env — and SESSION_DRIVER=redis with the sessions.") : t("REDIS_URL in the app's .env.")
                                        }`}
                                        badge={cache && <OnOff state={cacheState} />}
                                    >
                                        {cache && (
                                            <>
                                                <p className="flex flex-wrap items-center gap-2 text-sm">
                                                    <span className="font-mono">{cache.instance ?? ''}</span>
                                                    <Badge variant="muted">{cache.shared === false ? t("the app's own") : t("shared by the server's apps")}</Badge>
                                                    <span className="text-muted-foreground">
                                                        {view.cache_engine}
                                                        {cache.class ? ` · ${cache.class}` : ''}
                                                        {cache.status ? ` · ${cache.status}` : ''}
                                                    </span>
                                                </p>
                                                <p className="text-sm">
                                                    {t('User')} <span className="font-mono">{cache.user ?? ''}</span>, {t('keys under')} <span className="font-mono">{cache.prefix ?? ''}</span>
                                                    {cache.sessions ? ` · ${t('sessions too')}` : ''}
                                                </p>
                                                {cacheState === 'pending' && <Notice type="info">{t('The ElastiCache instance was still being created when the job ended. Turn it on again once the instance is available.')}</Notice>}
                                                {cacheOn && cache.shared !== false && target === 'laravel' && (
                                                    <Hint>{t("On a shared instance, php artisan cache:clear is refused: it would empty the other apps' keys too. Forget keys one by one, or use an instance of the app's own.")}</Hint>
                                                )}
                                            </>
                                        )}
                                        {canEdit && (
                                            <form
                                                className="grid gap-3"
                                                onSubmit={confirmed(
                                                    cacheOn ? t('Save the cache settings of :app?', { app }) : t('Keep the cache of :app on ElastiCache?', { app }),
                                                    'awsCacheOn',
                                                    cacheOn ? undefined : `${cache ? '' : `${t('An instance may be created first: 5 to 15 minutes, billed by the hour.')} `}${t('What the cache holds now is not copied.')}`,
                                                )}
                                            >
                                                {!cache && (
                                                    <>
                                                        <Check {...b.check('awsCacheDedicated')}>{t("An instance of the app's own, instead of the one the server's apps share — it reaches every key")}</Check>
                                                        <Field label={t('Node type')} htmlFor="aws-cache-class" error={s.error('awsCacheClass')} className="sm:max-w-xs">
                                                            <Input id="aws-cache-class" className="font-mono" {...b.text('awsCacheClass')} placeholder="cache.t4g.micro" autoComplete="off" spellCheck={false} />
                                                        </Field>
                                                        <Hint>
                                                            {t('The node type is for an instance created now: a shared instance that is there already is used as it is. Creating one takes 5 to 15 minutes, and AWS bills it by the hour for as long as it exists.')}
                                                        </Hint>
                                                    </>
                                                )}
                                                {target === 'laravel' && <Check {...b.check('awsCacheSessions')}>{t('Sessions on ElastiCache too — everyone signed in signs in again once')}</Check>}
                                                <div className="flex flex-wrap gap-2">
                                                    <Button type="submit" disabled={busy}>
                                                        {cacheOn ? t('Save') : cache ? t('Turn on again') : t('Use ElastiCache')}
                                                    </Button>
                                                    {cacheOn && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            disabled={busy}
                                                            onClick={confirmed(
                                                                t('Put the cache of :app back on Valkey on the server?', { app }),
                                                                'awsCacheOff',
                                                                `${t('The cache on ElastiCache stays.')}${cache?.sessions ? ` ${t('Everyone signed in signs in again once.')}` : ''}`,
                                                            )}
                                                        >
                                                            {t('Turn off')}
                                                        </Button>
                                                    )}
                                                </div>
                                            </form>
                                        )}
                                    </Service>

                                    {/* The jobs on SQS */}
                                    <Service
                                        icon={<List />}
                                        title={t('Jobs on SQS')}
                                        description={`${t("Queues of the app's own, each with a dead-letter queue that keeps a job after 5 failed tries, for 14 days. The first is the default queue.")} ${
                                            target === 'laravel'
                                                ? t("QUEUE_CONNECTION=sqs in the app's .env; the workers of these queues read SQS. Not with Horizon.")
                                                : t("MESSENGER_TRANSPORT_DSN (the first queue) and SQS_<NAME>_DSN in the app's .env (symfony/amazon-sqs-messenger).")
                                        }`}
                                        badge={queues && <OnOff state={queuesOn ? 'on' : 'off'} />}
                                    >
                                        {queues && (queues.queues ?? []).length > 0 && (
                                            <div className="border border-border">
                                                <Table>
                                                    <TableHeader>
                                                        <TableRow>
                                                            <TableHead>{t('Queue')}</TableHead>
                                                            <TableHead>{t('On SQS')}</TableHead>
                                                            <TableHead className="text-right">{t('Waiting')}</TableHead>
                                                            <TableHead className="text-right">{t('Being run')}</TableHead>
                                                        </TableRow>
                                                    </TableHeader>
                                                    <TableBody>
                                                        {queues.queues.map((queue: any, i: number) => (
                                                            <TableRow key={queue.queue ?? i}>
                                                                <TableCell className="font-mono text-[0.82rem]">
                                                                    {queue.queue ?? ''}
                                                                    {i === 0 && (
                                                                        <Badge variant="muted" className="ml-2 font-sans">
                                                                            {t('default')}
                                                                        </Badge>
                                                                    )}
                                                                </TableCell>
                                                                <TableCell className="font-mono text-xs">{queue.name ?? ''}</TableCell>
                                                                <TableCell className="text-right tabular-nums">{Number.isFinite(Number(queue.waiting ?? NaN)) ? number(Number(queue.waiting)) : '—'}</TableCell>
                                                                <TableCell className="text-right tabular-nums">{Number.isFinite(Number(queue.in_flight ?? NaN)) ? number(Number(queue.in_flight)) : '—'}</TableCell>
                                                            </TableRow>
                                                        ))}
                                                    </TableBody>
                                                </Table>
                                            </div>
                                        )}
                                        {canEdit && (
                                            <form
                                                className="grid gap-3"
                                                onSubmit={confirmed(
                                                    queuesOn ? t('Set the SQS queues of :app?', { app }) : t('Run the jobs of :app on SQS?', { app }),
                                                    'awsQueuesOn',
                                                    queuesOn ? t('The workers are restarted.') : t("Jobs already waiting on the server's queue stay there: let the workers finish them first."),
                                                )}
                                            >
                                                <Field
                                                    label={t('Queues')}
                                                    htmlFor="aws-queue-names"
                                                    error={s.error('awsQueueNames')}
                                                    hint={t("Up to 10. Those given replace the app's; a queue taken away stays on SQS with its jobs.")}
                                                    className="sm:max-w-md"
                                                >
                                                    <Input id="aws-queue-names" className="font-mono" {...b.text('awsQueueNames')} placeholder="default, pdf" autoComplete="off" spellCheck={false} />
                                                </Field>
                                                <div className="flex flex-wrap gap-2">
                                                    <Button type="submit" disabled={busy}>
                                                        {queuesOn ? t('Save the queues') : queues ? t('Turn on again') : t('Use SQS')}
                                                    </Button>
                                                    {queuesOn && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            disabled={busy}
                                                            onClick={confirmed(t('Put the jobs of :app back on its own queue connection?', { app }), 'awsQueuesOff', t('The SQS queues stay, with the jobs still waiting on them.'))}
                                                        >
                                                            {t('Turn off')}
                                                        </Button>
                                                    )}
                                                </div>
                                            </form>
                                        )}
                                    </Service>
                                </>
                            )}
                        </>
                    ) : (
                        <Hint className="text-sm">
                            {t('The database on RDS, the cache on ElastiCache and the jobs on SQS need an up-to-date Cipi on this server:')} <code>sudo cipi self-update &amp;&amp; sudo cipi api update</code>.
                        </Hint>
                    )}

                    {/* What the code still needs */}
                    <Service
                        icon={<Wrench />}
                        title={t("What the app's code needs")}
                        description={`${t("The packages or plugins that read these settings, the firewall rule that keeps the server's role for root, the domain in SES")}${hasData ? t(', and whether the server reaches the database and the cache') : ''}.`}
                        badge={
                            <Button variant="outline" size="sm" disabled={s.isBusy('checkAppAws')} onClick={() => void s.call('checkAppAws')}>
                                {t('Check')}
                            </Button>
                        }
                    >
                        {st.appAwsDoctorError ? (
                            <p className="text-sm text-danger">{tServer(st.appAwsDoctorError)}</p>
                        ) : st.appAwsDoctor !== null && st.appAwsDoctor !== undefined ? (
                            <Checks checks={st.appAwsDoctor.checks ?? []} />
                        ) : (
                            <p className="text-sm text-muted-foreground">{t('Not checked yet.')}</p>
                        )}
                    </Service>

                    {canEdit && aa.key_id && (
                        <div>
                            <Button
                                variant="outline"
                                disabled={busy}
                                onClick={confirmed(
                                    t('Give the IAM user of :app a new access key?', { app }),
                                    'awsRotateKey',
                                    t('It is written where the app reads it, then the old one is deleted. A Laravel app with a cached config picks it up at its next deploy.'),
                                )}
                            >
                                <KeyRound /> {t('Rotate the access key')}
                            </Button>
                        </div>
                    )}
                    <Hint>
                        {t('Turning off keeps the SES identity, the bucket and its files. Deleting them is done on the server:')} <code>sudo cipi aws mail {app} destroy --confirm={app}</code>,{' '}
                        <code>sudo cipi aws storage {app} destroy --confirm={app}</code> {t('(a bucket with files is refused).')}
                    </Hint>
                    {hasData && (
                        <Hint>
                            {t('The database on RDS, the cache and the queues stay as well when turned off. Deleting them is done on the server too:')} <code>sudo cipi aws database {app} destroy --confirm={app}</code>{' '}
                            {t("(a last dump is kept on the server; an instance of the app's own gets a final snapshot)")}, <code>sudo cipi aws cache {app} destroy --confirm={app}</code>,{' '}
                            <code>sudo cipi aws queues {app} destroy --confirm={app}</code>.
                        </Hint>
                    )}
                </div>
            )}
        </Section>
    );
}
