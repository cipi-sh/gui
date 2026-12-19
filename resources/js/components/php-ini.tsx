import { Check as CheckIcon, Settings } from 'lucide-react';

import type { useConfirm } from '@/components/confirm';
import { Hint, NativeSelect } from '@/components/details';
import { Notice } from '@/components/notice';
import { Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import type { Screen } from '@/hooks/use-screen';
import { t, tServer } from '@/lib/i18n';

type Setting = { key: string; field: string; type: string; value: string; description: string; source: string; server_value: string; set: boolean };
export type PhpIniView = { app: string | null; write: boolean; groups: { common: Setting[]; more: Setting[] }; own: number; more_own: number; fpm: boolean; versions: string[]; php: string } | null;

const PLACEHOLDER: Record<string, string> = { size: '64M', int: '300', tz: 'Europe/Rome' };

/**
 * The PHP settings (php.ini) of the server, or of one app: memory and upload
 * limits, timeouts, error display, sessions, OPcache. The server gives the
 * settings that can be written; the form sends back the ones that changed, as
 * one job — PHP-FPM restarts once.
 */
export function PhpIni({ s, view, ask }: { s: Screen<any, any>; view: PhpIniView; ask: ReturnType<typeof useConfirm>['ask'] }) {
    const st = s.state;
    const app = view?.app ?? null;
    const forServer = app === null;
    const write = Boolean(view?.write);
    const form: Record<string, string> = st.phpIniForm ?? {};
    const sources: Record<string, [string, 'brand' | 'muted']> = {
        app: [t('This app'), 'brand'],
        limit: [t('App limits'), 'muted'],
        server: [forServer ? t('Set here') : t('Server'), forServer ? 'brand' : 'muted'],
        cipi: ['Cipi', 'muted'],
        default: [t('PHP default'), 'muted'],
        unset: ['—', 'muted'],
    };
    const own = (n: number) => (forServer ? t(':count set here', { count: n }) : t(':count of its own', { count: n }));

    const table = (settings: Setting[]) => (
        <div className="border border-border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('Setting')}</TableHead>
                        <TableHead className="w-48 min-w-28">{t('Value')}</TableHead>
                        <TableHead className="hidden @2xl:table-cell">{t('Set by')}</TableHead>
                        {!forServer && <TableHead className="hidden @3xl:table-cell">{t('Server')}</TableHead>}
                        {write && <TableHead />}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {settings.map((setting) => {
                        const [label, tone] = sources[setting.source] ?? sources.unset;

                        return (
                            <TableRow key={setting.field}>
                                <TableCell className="whitespace-normal">
                                    {/* A directive is one long word: it breaks where it must, so the value beside it keeps the room to be typed in. */}
                                    <label htmlFor={`ini-${setting.field}`} className="font-mono text-sm [overflow-wrap:anywhere]">
                                        {setting.key}
                                    </label>
                                    <p className="text-xs text-muted-foreground [overflow-wrap:anywhere]">{tServer(setting.description)}</p>
                                </TableCell>
                                <TableCell>
                                    {!write ? (
                                        <span className="font-mono text-sm">{setting.value !== '' ? setting.value : '—'}</span>
                                    ) : setting.type === 'flag' ? (
                                        <NativeSelect id={`ini-${setting.field}`} value={form[setting.field] ?? ''} onChange={(e) => s.set(`phpIniForm.${setting.field}`, e.target.value)}>
                                            {!['On', 'Off'].includes(setting.value) && <option value={setting.value}>{setting.value !== '' ? setting.value : '—'}</option>}
                                            <option value="On">On</option>
                                            <option value="Off">Off</option>
                                        </NativeSelect>
                                    ) : (
                                        <Input
                                            id={`ini-${setting.field}`}
                                            className="font-mono"
                                            value={form[setting.field] ?? ''}
                                            onChange={(e) => s.set(`phpIniForm.${setting.field}`, e.target.value)}
                                            spellCheck={false}
                                            autoCapitalize="off"
                                            autoComplete="off"
                                            placeholder={PLACEHOLDER[setting.type] ?? ''}
                                            maxLength={64}
                                        />
                                    )}
                                </TableCell>
                                <TableCell className="hidden @2xl:table-cell">
                                    <Badge variant={tone}>{label}</Badge>
                                </TableCell>
                                {!forServer && <TableCell className="hidden font-mono text-sm @3xl:table-cell">{setting.server_value !== '' ? setting.server_value : '—'}</TableCell>}
                                {write && (
                                    <TableCell className="text-right">
                                        {setting.set && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    ask({
                                                        title: forServer ? t('Take :key back for this server?', { key: setting.key }) : t('Take :key back for :app?', { key: setting.key, app }),
                                                        body: forServer
                                                            ? t("It follows PHP's own default again. Every PHP-FPM restarts: the apps are interrupted for a moment.")
                                                            : t("It follows the server's value again. PHP-FPM restarts: every app on its PHP version is interrupted for a moment."),
                                                        confirm: t('Reset'),
                                                        run: () => void s.call('unsetPhpIni', setting.key),
                                                    })
                                                }
                                            >
                                                {t('Reset')}
                                            </Button>
                                        )}
                                    </TableCell>
                                )}
                            </TableRow>
                        );
                    })}
                </TableBody>
            </Table>
        </div>
    );

    return (
        <Section
            title={
                <span className="flex items-center gap-2">
                    <Settings className="size-4" /> {t('PHP settings')}
                </span>
            }
            description={
                forServer
                    ? t('The php.ini values of this server: upload and memory limits, timeouts, errors, OPcache. For every PHP installed, web requests and the command line alike. An app with a value of its own keeps it.')
                    : t("The php.ini values of this app: upload and memory limits, timeouts, errors. It follows the server's unless it has one of its own here, for its web requests. Queue workers, artisan and cron run on PHP's command line, with the server's.")
            }
            actions={view && <Badge variant={view.own > 0 ? 'brand' : 'muted'}>{view.own > 0 ? own(view.own) : forServer ? t('PHP defaults') : t('Follows the server')}</Badge>}
        >
            {st.phpIniError !== null && st.phpIniError !== undefined ? (
                <Hint className="text-sm">{tServer(st.phpIniError)}</Hint>
            ) : !view ? (
                <Skeleton className="h-48 w-full" />
            ) : (
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        ask({
                            title: forServer ? t('Save these PHP settings for the server?') : t('Save these PHP settings for :app?', { app }),
                            body: forServer ? t('Every PHP-FPM restarts: the apps are interrupted for a moment.') : t('PHP-FPM restarts: every app on its PHP version is interrupted for a moment.'),
                            confirm: t('Save changes'),
                            run: () => void s.call('savePhpIni'),
                        });
                    }}
                >
                    {!forServer && !view.fpm && (
                        <Notice type="info">{t('This app is not served by PHP-FPM (Octane, or not PHP): a value written here goes in a pool that does not answer its requests. Set it for the server instead.')}</Notice>
                    )}
                    {view.groups.common.length > 0 && table(view.groups.common)}
                    {view.groups.more.length > 0 && (
                        <details open={view.more_own > 0 || Boolean(s.error('phpIniForm')) || undefined}>
                            <summary className="cursor-pointer py-1 text-sm font-medium">
                                {t('All the other settings')}{' '}
                                <span className="font-normal text-muted-foreground">
                                    — {t('errors, sessions, OPcache')}
                                    {view.more_own > 0 ? ` · ${own(view.more_own)}` : ''}
                                </span>
                            </summary>
                            <div className="mt-2">{table(view.groups.more)}</div>
                        </details>
                    )}
                    <div className="grid gap-2">
                        {s.error('phpIniForm') && (
                            <p className="text-sm text-destructive" role="alert">
                                {tServer(s.error('phpIniForm'))}
                            </p>
                        )}
                        {write ? (
                            <div className="flex flex-wrap items-center gap-3">
                                <Button type="submit" disabled={s.isBusy('savePhpIni')}>
                                    <CheckIcon /> {t('Save changes')}
                                </Button>
                                <span className="text-xs text-muted-foreground">{t('Only what you changed is sent. An upload size raises post_max_size and memory_limit with it when they would cap it.')}</span>
                            </div>
                        ) : (
                            <Hint>{forServer ? t('Changing them needs Manage access to this server.') : t('Changing them needs the Edit ability on this app.')}</Hint>
                        )}
                        <Hint>
                            {forServer ? (
                                <>
                                    {view.versions.length > 1 ? `${t('Written for PHP :versions.', { versions: view.versions.join(', ') })} ` : ''}
                                    {t('Uploads are also capped by nginx (256M unless an app says otherwise). What is not here — open_basedir, disable_functions, extensions — is managed by Cipi and cannot be set.')}
                                </>
                            ) : (
                                <>
                                    PHP {view.php}. {t("Memory comes from the app's limits unless it is set here. Uploads are also capped by nginx (256M unless this app says otherwise).")}
                                </>
                            )}
                        </Hint>
                    </div>
                </form>
            )}
        </Section>
    );
}
