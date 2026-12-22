import { Check, Database, Download, KeyRound, Loader2, Package, X } from 'lucide-react';
import { useEffect, useState } from 'react';

import { Notice } from '@/components/notice';
import { Copyable } from '@/components/page';
import { Secret, SecretList } from '@/components/secret';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { usePoll, type Screen } from '@/hooks/use-screen';
import { t, tn, tServer } from '@/lib/i18n';

/** The state every screen that runs jobs has (ManagesAsyncJobs). */
export type JobState = {
    activeJobId: string | null;
    activeJobType: string | null;
    activeJobStatus: string | null;
    activeJobOutput: string | null;
    activeJobResult: Record<string, unknown> | null;
    activeJobStartedAt: number | null;
    activeJobFinishedAt: number | null;
    jobRunning: boolean;
    showJobOverlay: boolean;
    jobLabel: string;
    activeJobError: string | null;
    showDeployHints: boolean;
    deployHints: string[];
};

type Repository = { status: string; branch: string | null; error: string | null; hint: string | null };
type YmlResult = { outcome: string; applied: number; failed: number; failures: string[]; blockers: string[]; errors: string[] };
type EngineGone = { action: string; label: string; to: string | null; databases: string[]; dumps: string | null; data_kept: string | null; apps_local: string[]; default: string | null; local: boolean };

export type JobData = {
    poll_ms: number;
    secrets?: { label: string; value: string; masked: boolean }[];
    backup_file?: string | null;
    /** null: this server cannot send it here. */
    backup_download?: { allowed: boolean; minutes: number } | null;
    live_lines?: string[];
    published?: boolean;
    repository?: Repository | null;
    build?: string | null;
    yml?: YmlResult | null;
    engine_gone?: EngineGone | null;
    app?: string | null;
};

/**
 * A job's log without the secrets it printed: a password, or the URL that
 * holds it, is in the "shown once" rows — hidden until asked for — and as
 * dots here. The longest first, so a URL goes whole before its password.
 */
export function hideSecrets(output: string | null, secrets: { value: string; masked: boolean }[]): string | null {
    if (!output) {
        return output;
    }
    let text = output;
    for (const value of secrets
        .filter((secret) => secret.masked && secret.value.length >= 6)
        .map((secret) => secret.value)
        .sort((x, y) => y.length - x.length)) {
        text = text.split(value).join('••••••••');
    }

    return text;
}

/** How long a job has run: counted here while it runs, fixed once it has ended. */
function Elapsed({ start, end }: { start: number; end: number | null }) {
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        if (end) {
            return;
        }
        const timer = setInterval(() => setNow(Date.now()), 1000);

        return () => clearInterval(timer);
    }, [end]);

    // Both are milliseconds, as the screen keeps them.
    const seconds = Math.max(0, Math.round(((end ?? now) - start) / 1000));
    const text = seconds < 60 ? `${seconds}s` : `${Math.floor(seconds / 60)}m ${String(seconds % 60).padStart(2, '0')}s`;

    return <span className="font-mono text-xs text-muted-foreground">{text}</span>;
}

function Changes({ n }: { n: number }) {
    return <>{tn(n, ':count change', ':count changes')}</>;
}

export function YmlOutcome({ yml }: { yml: YmlResult }) {
    const list = (items: string[]) => (
        <ul className="list-disc pl-5">
            {items.map((item, i) => (
                <li key={i}>{item}</li>
            ))}
        </ul>
    );

    return (
        <>
            {yml.outcome === 'applied' && (
                <Notice type="success">
                    {t('cipi.yml applied')} — <Changes n={yml.applied} />.
                </Notice>
            )}
            {yml.outcome === 'unchanged' && <Notice type="info">{t('Nothing to apply — the server already matches cipi.yml.')}</Notice>}
            {yml.outcome === 'partial' && (
                <Notice type="warn" title={t('cipi.yml applied in part: :n failed', { n: String(yml.failed) })}>
                    <p>
                        <Changes n={yml.applied} /> {t('applied. Fix what failed and apply again — only what still differs is changed.')}
                    </p>
                    {yml.failures.length > 0 && list(yml.failures)}
                </Notice>
            )}
            {yml.outcome === 'blocked' && (
                <Notice type="danger" title={t('cipi.yml not applied — resolve these first')}>
                    {list(yml.blockers)}
                </Notice>
            )}
            {yml.outcome === 'invalid' && (
                <Notice type="danger" title={t('cipi.yml is not valid — nothing was applied')}>
                    {yml.errors.length > 0 && list(yml.errors)}
                </Notice>
            )}
            {yml.outcome === 'no-file' && <Notice type="warn">{t('There is no cipi.yml in the current release — commit one and deploy.')}</Notice>}
            {yml.errors.length > 0 && yml.outcome !== 'invalid' && (
                <Notice type="danger" title={t('Errors')}>
                    {list(yml.errors)}
                </Notice>
            )}
        </>
    );
}

function RepositoryAccess({ repo, type, app }: { repo: Repository; type: string | null; app: string | null }) {
    if (repo.status === 'ok') {
        return (
            <Notice type="success">
                {repo.branch ? t('The deploy key reads the repository, on branch :branch.', { branch: repo.branch }) : t('The deploy key reads the repository.')}
            </Notice>
        );
    }
    if (repo.status === 'nobranch') {
        return (
            <Notice type="warn" title={repo.branch ? t('The repository has no branch :branch', { branch: repo.branch }) : t('The repository has no such branch')}>
                <p>{t('Deploys fail until the app points at an existing branch: change it under Overview → Configuration.')}</p>
                {repo.hint && (
                    <SecretList>
                        <Secret label={t('Run on the server')} value={repo.hint} />
                    </SecretList>
                )}
            </Notice>
        );
    }

    return (
        <Notice type="warn" title={t('The deploy key cannot read the repository')}>
            <p>{type === 'app-edit' ? t('The first deploy will fail until this is fixed. The app itself was updated.') : t('The first deploy will fail until this is fixed. The app itself was created.')}</p>
            {repo.error && (
                <p>
                    {t('Git said:')} <code>{repo.error}</code>
                </p>
            )}
            {repo.hint ? (
                <SecretList>
                    <Secret label={t('Run on the server')} value={repo.hint} />
                </SecretList>
            ) : (
                <p>
                    {t('Add the deploy key to the repository, then check again on the server with')} <code>sudo cipi git check{app ? ` ${app}` : ''}</code>.
                </p>
            )}
        </Notice>
    );
}

function EngineUninstall({ gone }: { gone: EngineGone }) {
    if (gone.action === 'switched') {
        return <Notice type="success" title={t(':to runs in place of :label', { to: gone.to ?? t('The other server'), label: gone.label })} />;
    }

    return (
        <Notice type={gone.apps_local.length > 0 ? 'warn' : 'success'} title={t(':label was removed from this server', { label: gone.label })}>
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                <dt className="text-muted-foreground">{t('Last dumps')}</dt>
                <dd>
                    {gone.dumps ? <Copyable value={gone.dumps} label={t('Copy the path of the dumps')} /> : '—'}
                    {gone.dumps && gone.databases.length > 0 && <> — {tn(gone.databases.length, ':count database', ':count databases')}</>}
                </dd>
                <dt className="text-muted-foreground">{t('Data directory')}</dt>
                <dd>{gone.data_kept ? <Copyable value={gone.data_kept} label={t('Copy the path of the data directory')} /> : '—'}</dd>
                <dt className="text-muted-foreground">{t('Default engine now')}</dt>
                <dd>{gone.default ?? t('none — no database server on this machine')}</dd>
                {gone.apps_local.length > 0 && (
                    <>
                        <dt className="text-muted-foreground">{t('Apps to repoint')}</dt>
                        <dd>
                            {gone.apps_local.join(', ')} — {t('the database on this server is gone: the .env has to point at the new one.')}
                        </dd>
                    </>
                )}
            </dl>
        </Notice>
    );
}

/** The dump of a finished backup, taken to this computer — or what the panel's token on that server lacks for it. */
function BackupDownload({ s, download }: { s: Screen<any, any>; download: { allowed: boolean; minutes: number } }) {
    const error = s.error('backupDownload');

    if (!download.allowed) {
        return (
            <div className="mt-3 space-y-2">
                <p className="text-sm text-muted-foreground">{t('To download it from here, the panel’s token on this server has to name the dbs-download permission: full access does not cover it. Make one on the server, then put it in Servers → Edit or rotate token.')}</p>
                <SecretList>
                    <Secret label={t('On the server')} value="sudo cipi api token create --name=panel-dumps --full-access --abilities=dbs-download" />
                </SecretList>
            </div>
        );
    }

    return (
        <div className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
            <Button variant="outline" size="sm" onClick={() => void s.call('downloadBackup')} disabled={s.isBusy('downloadBackup')}>
                {s.isBusy('downloadBackup') ? <Loader2 className="animate-spin" /> : <Download />} {t('Download')}
            </Button>
            <span className="text-xs text-muted-foreground">
                {tn(download.minutes, 'A copy of the whole database, on this computer. The link lasts :count minute.', 'A copy of the whole database, on this computer. The link lasts :count minutes.')}
            </span>
            {error && (
                <p role="alert" className="basis-full text-sm text-danger">
                    {tServer(error)}
                </p>
            )}
        </div>
    );
}

/**
 * The job a screen started, followed until it ends: its state, what its
 * command prints as it runs, and what it leaves — one-time secrets, a backup's
 * path, the outcome of a cipi.yml apply. Closed while the job still runs
 * ("Run in background"), it keeps asking, so the page reloads its data when
 * the job finishes.
 */
export function JobOverlay({ s }: { s: Screen<any, any> }) {
    const st = s.state as JobState;
    const job = (s.data.job ?? { poll_ms: 1500 }) as JobData;

    usePoll(() => void s.call('pollJob'), job.poll_ms || 1500, !!st.jobRunning);

    if (!st.showJobOverlay) {
        return null;
    }

    const status = st.activeJobStatus ?? (st.jobRunning ? 'running' : 'pending');
    const done = status === 'completed' || status === 'failed';
    const secrets = job.secrets ?? [];
    // What is hidden above is not printed in clear below: the log is what gets copied into a ticket.
    const output = hideSecrets(st.activeJobOutput, secrets);
    const live = job.live_lines ?? [];
    const published = !!job.published;
    const title = `cipi · ${st.activeJobType ?? 'output'}`;

    return (
        <Dialog open onOpenChange={(open) => !open && void s.call('dismissJob')}>
            <DialogContent className="flex max-h-[90svh] flex-col gap-0 p-0 sm:max-w-3xl" showCloseButton={false} onInteractOutside={(e) => e.preventDefault()} aria-describedby="job-overlay-status">
                <div className="flex shrink-0 items-start gap-3 border-b px-5 py-4">
                    <div
                        className={
                            'grid size-9 shrink-0 place-items-center ' +
                            (status === 'completed' ? 'bg-success-soft text-success' : status === 'failed' ? 'bg-danger-soft text-danger' : 'bg-muted text-muted-foreground')
                        }
                        aria-hidden="true"
                    >
                        {status === 'completed' ? <Check className="size-5" strokeWidth={2.5} /> : status === 'failed' ? <X className="size-5" strokeWidth={2.5} /> : <Loader2 className="size-5 animate-spin" />}
                    </div>
                    <div className="min-w-0 flex-1">
                        <DialogTitle className="truncate">{st.jobLabel ? tServer(st.jobLabel) : t('Processing…')}</DialogTitle>
                        <DialogDescription id="job-overlay-status" className="mt-1 flex flex-wrap items-center gap-2">
                            <Badge variant={status === 'completed' ? 'success' : status === 'failed' ? 'destructive' : 'muted'}>{t(status.charAt(0).toUpperCase() + status.slice(1))}</Badge>
                            {st.activeJobStartedAt && <Elapsed start={st.activeJobStartedAt} end={st.activeJobFinishedAt} />}
                            {st.activeJobType && <code className="font-mono text-xs text-muted-foreground">{st.activeJobType}</code>}
                        </DialogDescription>
                    </div>
                    {!st.jobRunning && (
                        <button type="button" className="text-muted-foreground hover:text-foreground" onClick={() => void s.call('dismissJob')} aria-label={t('Close')}>
                            <X className="size-5" />
                        </button>
                    )}
                </div>

                <div className="scrollbar-thin min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4">
                    {st.activeJobError &&
                        (published ? (
                            <Notice type="warn" title={t('The release is live, but the command then failed')}>
                                {st.activeJobError}
                            </Notice>
                        ) : (
                            <Notice type="danger" title={t('The job failed')}>
                                {st.activeJobError}
                            </Notice>
                        ))}

                    {st.showDeployHints && st.deployHints.length > 0 && (
                        <Notice type={published ? 'info' : 'warn'} title={published ? t('What to check') : t('Deploy troubleshooting')}>
                            <ul className="list-disc pl-5">
                                {st.deployHints.map((hint, i) => (
                                    <li key={i}>{tServer(hint)}</li>
                                ))}
                            </ul>
                        </Notice>
                    )}

                    {done && job.repository && <RepositoryAccess repo={job.repository} type={st.activeJobType} app={job.app ?? null} />}
                    {done && job.build && (
                        <p className="flex items-start gap-2 text-sm text-muted-foreground">
                            <Package className="mt-0.5 size-4 shrink-0" />
                            <span>
                                {t('Build command')} <code className="font-mono text-foreground">{job.build}</code> — {t('runs on every deploy, before the release goes live.')}
                            </span>
                        </p>
                    )}
                    {done && job.yml && <YmlOutcome yml={job.yml} />}
                    {job.engine_gone && <EngineUninstall gone={job.engine_gone} />}

                    {secrets.length > 0 && (
                        <div>
                            <p className="mb-2 flex items-center gap-2 text-sm font-medium">
                                <KeyRound className="size-4 text-warning" /> {t('Shown once: copy these now')}
                            </p>
                            <SecretList>
                                {secrets.map((secret) => (
                                    <Secret key={secret.label} label={tServer(secret.label)} value={secret.value} masked={secret.masked} />
                                ))}
                            </SecretList>
                        </div>
                    )}

                    {job.backup_file != null && (
                        <div>
                            <p className="mb-2 flex items-center gap-2 text-sm font-medium">
                                <Database className="size-4" /> {t('The dump is on the server')}
                            </p>
                            <SecretList>
                                <Secret label={t('Backup file')} value={job.backup_file} />
                            </SecretList>
                            {job.backup_download && <BackupDownload s={s} download={job.backup_download} />}
                        </div>
                    )}

                    {live.length > 0 ? (
                        <Terminal key="live" lines={live} title={title} subtitle={t('live')} follow />
                    ) : output ? (
                        <Terminal key="output" lines={output} title={title} />
                    ) : st.activeJobResult && secrets.length === 0 && job.backup_file == null ? (
                        <Terminal key="result" lines={JSON.stringify(st.activeJobResult, null, 2)} title={title} subtitle={t('result')} />
                    ) : st.jobRunning ? (
                        <div key="waiting" className="flex items-center gap-3 border border-[#232d27] bg-terminal px-4 py-6 font-mono text-sm text-[#9AA69E]">
                            <Loader2 className="size-4 animate-spin" /> {t('Waiting for the server…')}
                        </div>
                    ) : null}

                    {st.activeJobId && <p className="font-mono text-xs text-muted-foreground">job {st.activeJobId}</p>}
                </div>

                <div className="flex shrink-0 justify-end gap-2 border-t px-5 py-3">
                    {st.jobRunning ? (
                        <Button variant="outline" onClick={() => void s.call('dismissJob')}>
                            {t('Run in background')}
                        </Button>
                    ) : (
                        <Button onClick={() => void s.call('dismissJob')}>{t('Done')}</Button>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
