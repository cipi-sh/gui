import { RefreshCw } from 'lucide-react';

import { Check } from '@/components/details';
import { Notice } from '@/components/notice';
import { Dot } from '@/components/page';
import { Terminal } from '@/components/terminal';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useInit, usePoll, type Screen } from '@/hooks/use-screen';
import { number } from '@/lib/format';
import { t, tServer } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** The logs of an app, by kind, a page at a time — live when asked. A screen of its own, mounted in the page. */
export function LogViewer({ s }: { s: Screen<any, any> }) {
    const st = s.state;
    const d = s.data;
    const files: any[] = st.files ?? [];
    const reading = s.isBusy('refresh') || s.isBusy('loadLogs');

    useInit(() => void s.call('loadLogs'));
    usePoll(() => void s.call('polledRefresh'), 5000, Boolean(st.autoRefresh));

    return (
        <div className="grid gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div role="tablist" aria-label={t('Log type')} className="flex flex-wrap border border-border">
                    {(d.types ?? []).map((type: any) => (
                        <button
                            key={type.value}
                            type="button"
                            role="tab"
                            aria-selected={st.logType === type.value}
                            title={type.value === d.own ? t("The app's own log") : undefined}
                            className={cn(
                                'px-3 py-1.5 text-sm',
                                st.logType === type.value ? 'bg-primary font-medium text-primary-foreground' : 'text-muted-foreground hover:bg-muted',
                                type.value === d.own && st.logType !== type.value && 'text-foreground',
                            )}
                            onClick={() => s.set('logType', type.value, true)}
                        >
                            {t(type.label)}
                        </button>
                    ))}
                </div>
                <div className="flex flex-wrap items-center gap-3">
                    <Check checked={Boolean(st.autoRefresh)} onCheckedChange={(value) => s.set('autoRefresh', value === true, true)} className="items-center">
                        <span className="inline-flex items-center gap-1.5">
                            {t('Live (5s)')} {st.autoRefresh && <Dot tone="ok" />}
                        </span>
                    </Check>
                    <div className="flex items-center gap-1">
                        <Button variant="outline" size="sm" title={t('Older lines')} onClick={() => void s.call('nextPage')}>
                            ← {t('Older')}
                        </Button>
                        <span className="px-1 text-sm text-muted-foreground tabular-nums">{t('Page :n', { n: st.page })}</span>
                        <Button variant="outline" size="sm" title={t('Newer lines')} disabled={Number(st.page) <= 1} onClick={() => void s.call('prevPage')}>
                            {t('Newer')} →
                        </Button>
                    </div>
                    <Button variant="outline" size="icon" aria-label={t('Reload logs')} onClick={() => void s.call('refresh')}>
                        <RefreshCw className={cn(reading && 'animate-spin')} />
                    </Button>
                </div>
            </div>

            {st.error && <Notice type="danger">{tServer(st.error)}</Notice>}
            {st.hint && <Notice type="info">{tServer(st.hint)}</Notice>}

            {st.loading && files.length === 0 ? (
                <Skeleton className="h-64 w-full" />
            ) : files.length === 0 ? (
                <Terminal lines={[]} title={`${st.appName} — ${t(d.label ?? '')}`} empty={t('No lines.')} />
            ) : (
                <div className="grid gap-4">
                    {files.map((file, i) => (
                        <Terminal
                            key={file.path ?? i}
                            lines={file.lines ?? []}
                            title={file.path ?? 'log'}
                            subtitle={file.empty ? t('empty') : t(':lines lines · page :page/:pages', { lines: number(Number(file.total_lines ?? 0)), page: file.page ?? 1, pages: Math.max(1, Number(file.total_pages ?? 1)) })}
                            empty={file.empty ? t('Empty — nothing has been written to it since it was created or last rotated.') : t('No older lines in this file.')}
                            maxHeight={files.length === 1 ? '70vh' : '24rem'}
                            follow={Boolean(st.autoRefresh)}
                        />
                    ))}
                </div>
            )}

            {(st.warnings ?? []).length > 0 && (
                <Notice type="warn" title={t('Warnings')}>
                    {st.warnings.map((warning: string) => (
                        <p key={warning}>{tServer(warning)}</p>
                    ))}
                </Notice>
            )}
        </div>
    );
}
