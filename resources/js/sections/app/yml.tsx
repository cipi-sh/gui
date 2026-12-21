import { Link } from '@inertiajs/react';
import { CircleCheck, FileText, Play, RefreshCw } from 'lucide-react';

import { Detail, Details } from '@/components/details';
import { YmlOutcome } from '@/components/job-overlay';
import { Notice } from '@/components/notice';
import { Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { t, tn, tServer } from '@/lib/i18n';

import type { SectionProps } from './types';

function Bullets({ items }: { items: string[] }) {
    return (
        <ul className="list-disc pl-4">
            {items.map((item, i) => (
                <li key={i}>{tServer(item)}</li>
            ))}
        </ul>
    );
}

export function Yml({ s, ask }: SectionProps) {
    const st = s.state;
    const d = s.data;
    const view = d.tab;
    const app = st.app.app;
    const yml = st.yml;

    if (st.ymlUnsupported === 'ability') {
        return (
            <Notice type="warn" title={t('This token cannot read cipi.yml')}>
                {t('The tab needs the yml-view ability, and yml-manage to apply the file and turn auto-apply on or off. Existing tokens do not get them automatically: recreate the token from')}{' '}
                <Link href={view.servers_url} className="underline underline-offset-2">
                    {t('Connections')}
                </Link>
                .
            </Notice>
        );
    }
    if (st.ymlUnsupported === 'server') {
        return (
            <Notice type="warn" title={t('cipi.yml needs a newer server')}>
                {t('Requires an up-to-date Cipi — run sudo cipi self-update && sudo cipi api update on the server, then give the token yml-view and yml-manage. Until then, over SSH:')}{' '}
                <code className="font-mono">sudo cipi yml plan {app}</code> · <code className="font-mono">sudo cipi yml apply {app}</code>
                {st.ymlUnsupportedDetail && (
                    <p className="mt-1">
                        {t('The server said:')} <code className="font-mono">{st.ymlUnsupportedDetail}</code>
                    </p>
                )}
            </Notice>
        );
    }
    if (!yml) {
        return <Skeleton className="h-48 w-full" />;
    }

    const file = yml.file;
    const changes: any[] = yml.changes ?? [];
    const [tone, state]: ['muted' | 'destructive' | 'success' | 'medium', string] =
        file === null
            ? ['muted', t('No file')]
            : yml.valid === false
              ? ['destructive', t('Invalid')]
              : (yml.blockers ?? []).length > 0
                ? ['destructive', t('Blocked')]
                : yml.in_sync === true
                  ? ['success', t('In sync')]
                  : ['medium', tn(changes.length, ':count change to apply', ':count changes to apply')];
    const nodeExtra = d.head.is_node ? t(', and Node mode, version, build and start command') : '';
    const what = t("this app's aliases, PHP settings, limits, workers, deploy branch and recipe, scheduled commands, databases and backup schedule");

    return (
        <div className="grid gap-4">
            {st.ymlLastApply && <YmlOutcome yml={st.ymlLastApply} />}

            <Section
                title={
                    <span className="flex items-center gap-2">
                        <FileText className="size-4" /> cipi.yml
                    </span>
                }
                description={t('The server settings the repository asks for — aliases, PHP, limits, workers, the deploy branch (deploy.branch) and recipe, crons, backups — compared with what this server has now.')}
                actions={
                    <>
                        <Badge variant={tone}>{state}</Badge>
                        <Button variant="outline" size="icon" aria-label={t('Refresh plan')} disabled={s.isBusy('loadYml')} onClick={() => void s.call('loadYml')}>
                            <RefreshCw />
                        </Button>
                    </>
                }
            >
                <Details>
                    <Detail label={t('Environment')}>
                        <span className="font-mono text-[0.8125rem]">{view.env}</span>{' '}
                        <span className="text-xs text-muted-foreground">
                            · {t('reads')} <code className="font-mono">{view.files[0]}</code> {t('first, then')} <code className="font-mono">{view.files[1]}</code>
                        </span>
                    </Detail>
                    <Detail label={t('File')}>{file !== null ? <span className="font-mono text-[0.8125rem]">{file}</span> : <span className="text-muted-foreground">{t('No cipi.yml in the current release')}</span>}</Detail>
                    {file !== null && <Detail label={t('Valid')}>{yml.valid === false ? t('No — see the errors below') : t('Yes')}</Detail>}
                </Details>

                {file === null ? (
                    <p className="mt-4 text-sm text-muted-foreground">
                        {t('Commit a cipi.yml — or a :file for this environment only — at the root of the repository and deploy. To start from what this server already has, run this on the server:', { file: view.files[0] })}{' '}
                        <code className="font-mono">sudo cipi yml generate {app} &gt; cipi.yml</code>
                    </p>
                ) : (
                    <div className="mt-4 grid gap-3">
                        {yml.valid === false && (
                            <Notice type="danger" title={t('cipi.yml is not valid — fix it in the repository and deploy')}>
                                <Bullets items={yml.errors ?? []} />
                            </Notice>
                        )}
                        {(yml.blockers ?? []).length > 0 && (
                            <Notice type="danger" title={t('Apply is blocked until these are resolved')}>
                                <Bullets items={yml.blockers} />
                            </Notice>
                        )}
                        {(yml.warnings ?? []).length > 0 && (
                            <Notice type="warn" title={t('Warnings')}>
                                <Bullets items={yml.warnings} />
                            </Notice>
                        )}
                        {yml.valid !== false && (
                            <div>
                                <p className="mb-2 text-sm font-medium">{t('Plan')}</p>
                                {yml.in_sync === true ? (
                                    <p className="flex items-center gap-2 text-sm text-success">
                                        <CircleCheck className="size-4" /> {t('In sync — the server already matches cipi.yml.')}
                                    </p>
                                ) : changes.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">{t('No changes to list.')}</p>
                                ) : (
                                    <ul className="divide-y divide-border border border-border">
                                        {changes.map((change, i) => (
                                            <li key={i} className="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                                                <span className="min-w-0 font-mono text-[0.8125rem]">{change.summary}</span>
                                                {change.kind !== '' && <Badge variant="muted">{change.kind}</Badge>}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        )}
                        {(yml.notes ?? []).length > 0 && (
                            <ul className="list-disc pl-4 text-xs text-muted-foreground">
                                {yml.notes.map((note: string, i: number) => (
                                    <li key={i}>{tServer(note)}</li>
                                ))}
                            </ul>
                        )}
                    </div>
                )}

                <div className="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                    <p className="text-sm text-muted-foreground">
                        {view.can_apply ? (
                            <>
                                {t('Runs')} <code className="font-mono">sudo cipi yml apply {app}</code> {t('on the server.')}
                            </>
                        ) : file === null ? (
                            t('Nothing to apply without a cipi.yml.')
                        ) : yml.valid === false ? (
                            t('Fix the errors before applying.')
                        ) : (yml.blockers ?? []).length > 0 ? (
                            t('Resolve the blockers before applying.')
                        ) : (
                            t('Nothing to apply.')
                        )}
                    </p>
                    <Button disabled={!view.can_apply || s.isBusy('applyYml')} onClick={() => void s.call('applyYml')}>
                        <Play /> {t('Apply now')}
                    </Button>
                </div>
            </Section>

            <Section
                title={t('Auto-apply')}
                description={t('Apply cipi.yml after every successful deploy — from the CLI, the panel or the Git webhook.')}
                actions={<Badge variant={yml.auto ? 'success' : 'muted'}>{yml.auto ? t('On') : t('Off')}</Badge>}
            >
                <p className="text-sm text-muted-foreground">
                    {t('While it is on, anyone who can commit to the repository can change')} {what}
                    {nodeExtra}.
                </p>
                {yml.auto && st.ymlSudoers === false && (
                    <Notice type="warn" className="mt-3">
                        {t('The sudo rule that lets webhook deploys apply the file is missing — run this on the server:')} <code className="font-mono">sudo cipi yml auto {app} on</code>
                    </Notice>
                )}
                <div className="mt-4">
                    {yml.auto ? (
                        <Button
                            variant="outline"
                            onClick={() =>
                                ask({
                                    title: t('Turn off auto-apply for :app?', { app }),
                                    body: t('Deploys keep the server settings as they are; cipi.yml is applied only when you apply it.'),
                                    confirm: t('Turn off'),
                                    run: () => void s.call('disableYmlAuto'),
                                })
                            }
                        >
                            {t('Turn off')}
                        </Button>
                    ) : (
                        <Button
                            onClick={() =>
                                ask({
                                    title: t('Turn on auto-apply for :app?', { app }),
                                    body: `${t('cipi.yml will be applied after every successful deploy (CLI, panel and Git webhook): anyone who can commit to the repository can then change')} ${what}${nodeExtra}.`,
                                    confirm: t('Turn on'),
                                    run: () => void s.call('enableYmlAuto'),
                                })
                            }
                        >
                            {t('Turn on')}
                        </Button>
                    )}
                </div>
            </Section>
        </div>
    );
}
