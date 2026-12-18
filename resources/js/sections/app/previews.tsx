import { Link } from '@inertiajs/react';
import { ExternalLink, GitBranch, Plus, RefreshCw, Trash2 } from 'lucide-react';

import { Check, Hint, NativeSelect } from '@/components/details';
import { Field } from '@/components/field';
import { Notice } from '@/components/notice';
import { Empty, Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { bind } from '@/lib/bind';
import { t, tServer } from '@/lib/i18n';
import { cn } from '@/lib/utils';

import type { SectionProps } from './types';

export function Previews({ s, ask }: SectionProps) {
    const st = s.state;
    const d = s.data;
    const view = d.tab;
    const b = bind(s);
    const app = st.app;
    const rows: any[] = view.rows ?? [];

    return (
        <div className="grid gap-4">
            <Section
                className="[&>div:last-child]:p-0"
                title={
                    <span className="flex items-center gap-2">
                        <GitBranch className="size-4" /> {t('Previews')}
                    </span>
                }
                description={t("A branch of this app's repository on a URL of its own, with its own database and HTTPS. It deploys at every push to the branch and is removed when the branch is deleted from the repository.")}
                actions={
                    <Button variant="outline" size="icon" aria-label={t('Reload previews')} onClick={() => void s.call('loadPreviews')}>
                        <RefreshCw className={cn(s.isBusy('loadPreviews') && 'animate-spin')} />
                    </Button>
                }
            >
                {!st.previewsLoaded ? (
                    <div className="p-5">
                        <Skeleton className="h-24 w-full" />
                    </div>
                ) : st.previewsUnavailable ? (
                    <div className="p-5">
                        <Notice type="warn">{tServer(st.previewsUnavailable)}</Notice>
                    </div>
                ) : rows.length === 0 ? (
                    <Empty icon="branch" title={t('No previews')} className="border-0">
                        {st.previewsDomain ? (
                            <>
                                {t('Create one from a branch: it gets an address like')}{' '}
                                <code className="font-mono">
                                    {app.app}-&lt;branch&gt;-&lt;random&gt;.{st.previewsDomain}
                                </code>
                                .
                            </>
                        ) : (
                            t("Previews live under the server's own domain, and this server has none yet.")
                        )}
                    </Empty>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Branch')}</TableHead>
                                <TableHead>{t('Address')}</TableHead>
                                <TableHead className="hidden md:table-cell">{t('Database')}</TableHead>
                                <TableHead>{t('Deploys')}</TableHead>
                                <TableHead className="text-right">{t('Actions')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.map((preview) => (
                                <TableRow key={preview.name}>
                                    <TableCell>
                                        <span className="block font-mono text-sm">{preview.branch}</span>
                                        <Link href={preview.page} className="text-xs text-muted-foreground hover:text-foreground hover:underline" title={t('A preview is an app: open its page')}>
                                            {preview.name}
                                        </Link>
                                    </TableCell>
                                    <TableCell>
                                        {preview.url !== '' ? (
                                            <a href={preview.url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-signal underline-offset-2 hover:underline">
                                                {preview.domain} <ExternalLink className="size-3" />
                                            </a>
                                        ) : (
                                            <span>{preview.domain}</span>
                                        )}
                                    </TableCell>
                                    <TableCell className="hidden font-mono text-xs md:table-cell">{preview.database ?? '—'}</TableCell>
                                    <TableCell>
                                        <div className="flex flex-wrap gap-1.5">
                                            {!preview.webhook ? (
                                                <Badge variant="medium" title={t('Cipi could not register a webhook for it: deploy it from its page')}>
                                                    {t('By hand')}
                                                </Badge>
                                            ) : preview.auto ? (
                                                <Badge variant="success">{t('On push')}</Badge>
                                            ) : (
                                                <Badge variant="muted" title={t('Automatic deploys are off for this preview')}>
                                                    {t('Off')}
                                                </Badge>
                                            )}
                                            {preview.keep && (
                                                <Badge variant="muted" title={t('Not removed when its branch is deleted')}>
                                                    {t('Kept')}
                                                </Badge>
                                            )}
                                        </div>
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {view.can && (
                                            <div className="flex items-center justify-end gap-1">
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    title={preview.keep ? t('Remove it when its branch is deleted') : t('Keep it when its branch is deleted')}
                                                    onClick={() => void s.call('togglePreviewKeep', preview.name)}
                                                >
                                                    {preview.keep ? t('Do not keep') : t('Keep')}
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-8 text-danger"
                                                    title={t('Delete this preview')}
                                                    aria-label={t('Delete the preview of :branch', { branch: preview.branch })}
                                                    onClick={() =>
                                                        ask({
                                                            title: t('Delete the preview of :branch?', { branch: preview.branch }),
                                                            body: t('Its address, certificate, database and files are removed.'),
                                                            confirm: t('Delete preview'),
                                                            danger: true,
                                                            run: () => void s.call('deletePreview', preview.name),
                                                        })
                                                    }
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </div>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </Section>

            <Section title={t('New preview')}>
                {st.previewsUnavailable ? (
                    <p className="text-sm text-muted-foreground">{t('Not available on this server yet.')}</p>
                ) : st.previewsLoaded && !st.previewsDomain ? (
                    <p className="text-sm text-muted-foreground">
                        {t("Previews need the server's own domain: a wildcard record that points at the server, such as *.example.com.")}{' '}
                        {d.canManageServer && view.domain_url ? (
                            <>
                                {t('Set it from')}{' '}
                                <Link href={view.domain_url} className="text-signal underline-offset-2 hover:underline">
                                    {t('Server → Domain')}
                                </Link>
                                .
                            </>
                        ) : (
                            t('Whoever manages this server sets it from its Domain section.')
                        )}
                    </p>
                ) : !view.can ? (
                    <p className="text-sm text-muted-foreground">{t('A preview is a new app on the server: creating one needs the Manage level on this server.')}</p>
                ) : (
                    <>
                        <form
                            className="grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void s.call('createPreview');
                            }}
                        >
                            <div className="grid items-start gap-4 sm:grid-cols-2">
                                <Field
                                    label={t('Branch')}
                                    htmlFor="preview-branch"
                                    error={s.error('previewBranch')}
                                    hint={
                                        <>
                                            {t('Any branch but')} <code className="font-mono">{app.branch || 'main'}</code>, {t('which this app deploys.')}
                                        </>
                                    }
                                >
                                    <Input id="preview-branch" className="font-mono" {...b.text('previewBranch')} placeholder="feature/new-cart" autoComplete="off" autoCapitalize="none" spellCheck={false} />
                                </Field>
                                <Field label={t('Database')} htmlFor="preview-db" error={s.error('previewDb')} hint={t("Its own database either way — never this app's. A copy takes as long as the database is large.")}>
                                    <NativeSelect id="preview-db" {...b.text('previewDb')}>
                                        {(view.db_modes ?? []).map((mode: any) => (
                                            <option key={mode.value} value={mode.value}>
                                                {t(mode.label)}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                            </div>
                            <Check {...b.check('previewKeep')}>{t('Keep it when the branch is deleted')}</Check>
                            {st.previewRefused && (
                                <Notice type="danger" title={t('Refused — nothing was created')}>
                                    {tServer(st.previewRefused)}
                                </Notice>
                            )}
                            <div>
                                <Button type="submit" disabled={s.isBusy('createPreview')}>
                                    <Plus /> {t('Create preview')}
                                </Button>
                            </div>
                        </form>
                        <Hint className="mt-4">
                            {t("It is made like this app — same type, PHP, build and .env, without what is this app's own: its key, its database, its domain. Its environment is preview, so a cipi-preview.yml in the repository is read before cipi.yml.")}
                        </Hint>
                    </>
                )}
            </Section>
        </div>
    );
}
