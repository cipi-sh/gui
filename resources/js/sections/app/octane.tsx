import { Link } from '@inertiajs/react';
import { Cpu, Download, Lightbulb, RefreshCw, Repeat, Wrench } from 'lucide-react';

import { Detail, Details, Hint, NativeSelect } from '@/components/details';
import { Field } from '@/components/field';
import { Notice } from '@/components/notice';
import { Cards, Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { bind } from '@/lib/bind';
import { t, tServer } from '@/lib/i18n';

import type { SectionProps } from './types';

const STATES: Record<string, ['success' | 'medium' | 'destructive' | 'muted', string]> = {
    ok: ['success', 'One PHP'],
    mismatch: ['medium', 'Two PHP versions'],
    vulnerable: ['destructive', 'Build to update'],
    unpinned: ['muted', 'Not pinned yet'],
    missing: ['destructive', 'Build missing'],
};

export function Octane({ s, ask }: SectionProps) {
    const st = s.state;
    const d = s.data;
    const view = d.tab;
    const b = bind(s);
    const app = st.app.app;
    const oc = st.octane ?? {};
    const state = String(oc.state ?? '');
    const php = oc.php ?? st.app.php;
    const minor = view.minor ?? oc.php ?? '';
    const canEdit = Boolean(st.can?.edit);

    return (
        <div className="grid gap-4">
            <Section
                title={
                    <span className="flex items-center gap-2">
                        <Cpu className="size-4" /> Octane
                    </span>
                }
                description={t('The app stays in memory and FrankenPHP answers its requests. An Octane app runs two PHP — this page keeps them on one.')}
                actions={st.octaneLoaded && STATES[state] && <Badge variant={STATES[state][0]}>{t(STATES[state][1])}</Badge>}
            >
                {st.octaneUnavailable ? (
                    <Hint className="text-sm">{tServer(st.octaneUnavailable)}</Hint>
                ) : !st.octaneLoaded ? (
                    <Skeleton className="h-32 w-full" />
                ) : (
                    <div className="grid gap-4">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="border border-border p-4">
                                <p className="text-xs text-muted-foreground">{t('Answers the requests')}</p>
                                <p className="mt-0.5 text-xl font-semibold">PHP {oc.octane_php ?? '—'}</p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {t('Built into FrankenPHP :version', { version: oc.frankenphp ?? '—' })}
                                    {oc.build ? (
                                        <>
                                            {' '}
                                            · <span className="font-mono">{oc.build}</span>
                                        </>
                                    ) : null}
                                </p>
                            </div>
                            <div className="border border-border p-4">
                                <p className="text-xs text-muted-foreground">{t('Runs the rest')}</p>
                                <p className="mt-0.5 text-xl font-semibold">PHP {php}</p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {t('Composer, artisan, cron, queue workers')} · <span className="font-mono">/usr/bin/php{php}</span>
                                </p>
                            </div>
                        </div>

                        {state === 'mismatch' && (
                            <Notice
                                type="warn"
                                title={t('Two PHP versions in one app')}
                                actions={
                                    canEdit &&
                                    view.fix_version && (
                                        <Button
                                            size="sm"
                                            onClick={() =>
                                                ask({
                                                    title: t('Put :app on PHP :version?', { app, version: view.fix_version }),
                                                    body: t('Octane restarts and is checked; the previous build comes back if it does not answer.'),
                                                    confirm: t('Switch PHP'),
                                                    run: () => void s.call('switchOctanePhp', view.fix_version),
                                                })
                                            }
                                        >
                                            <Wrench /> {t('Put everything on PHP :version', { version: view.fix_version })}
                                        </Button>
                                    )
                                }
                            >
                                {t('Requests are answered on PHP :octane, while Composer, artisan, cron and the workers run PHP :php: a package installed for one may not load on the other.', {
                                    octane: oc.octane_php ?? '?',
                                    php: oc.php ?? '?',
                                })}
                                {view.fix_why ? ` ${tServer(view.fix_why).replace(/^./, (c) => c.toUpperCase())}.` : ''}
                                {!(canEdit && view.fix_version) && view.fix_command && (
                                    <p className="mt-1">
                                        {t('On the server:')} <code className="font-mono">{view.fix_command}</code>
                                    </p>
                                )}
                            </Notice>
                        )}
                        {state === 'vulnerable' && (
                            <Notice type="danger" title={t('The PHP inside this build has security fixes waiting')}>
                                {t('apt never patches the PHP built into FrankenPHP: a newer build does. Update the build, below, moves the app to the newest one on PHP :php.', { php: minor })}
                            </Notice>
                        )}
                        {state === 'unpinned' && (
                            <Notice type="info">{t('The app runs the FrankenPHP binary it downloaded at its first deploy. Choosing a PHP version, or updating the build, pins one Cipi keeps and checks.')}</Notice>
                        )}
                        {state === 'missing' && <Notice type="danger">{t('The build this app is pinned to is not on the server any more. Choose a PHP version below to fetch one.')}</Notice>}
                        {oc.restart_pending && <Notice type="warn">{t('Octane has not been restarted since its build changed: it still runs the previous one.')}</Notice>}

                        {canEdit ? (
                            <>
                                <Field
                                    label={t('PHP version')}
                                    htmlFor="octane-php"
                                    error={s.error('octanePhpTarget')}
                                    hint={
                                        <>
                                            {t("By its number, as for any other app. Octane first: the FrankenPHP build that carries that PHP — fetched from FrankenPHP's releases when this server has none — is started and has to answer; when it does not, the previous build comes back and nothing else changes. Then Composer, artisan, cron and the workers move. Versions listed are the ones installed on this server")}{' '}
                                            (
                                            {view.server_php_url ? (
                                                <Link href={view.server_php_url} className="text-signal underline-offset-2 hover:underline">
                                                    {t('Server → PHP')}
                                                </Link>
                                            ) : (
                                                t('Server → PHP')
                                            )}
                                            ).
                                        </>
                                    }
                                >
                                    <div className="flex flex-wrap gap-2">
                                        <NativeSelect id="octane-php" className="w-auto min-w-56" {...b.text('octanePhpTarget')}>
                                            {(d.phpVersions ?? []).map((version: string) => (
                                                <option key={version} value={version}>
                                                    PHP {version}
                                                    {version === oc.php && version === view.minor ? ` — ${t('current')}` : (view.available ?? []).includes(version) ? ` — ${t('build on this server')}` : ''}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                ask({
                                                    title: t('Put :app on the PHP version chosen?', { app }),
                                                    body: t('Octane restarts and is checked; the previous build comes back if it does not answer.'),
                                                    confirm: t('Switch PHP'),
                                                    run: () => void s.call('switchOctanePhp'),
                                                })
                                            }
                                        >
                                            <Repeat /> {t('Switch PHP')}
                                        </Button>
                                    </div>
                                </Field>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        variant="outline"
                                        onClick={() => ask({ title: t('Restart Octane of :app?', { app }), body: t('Requests wait a moment while it comes back.'), confirm: t('Restart'), run: () => void s.call('restartOctane') })}
                                    >
                                        <RefreshCw /> {t('Restart Octane')}
                                    </Button>
                                    <Button
                                        variant="outline"
                                        onClick={() =>
                                            ask({
                                                title: t('Move :app to the newest FrankenPHP build on PHP :php?', { app, php: minor }),
                                                body: t('Octane restarts and is checked.'),
                                                confirm: t('Update the build'),
                                                run: () => void s.call('upgradeOctaneBuild'),
                                            })
                                        }
                                    >
                                        <Download /> {t('Update the build')}
                                    </Button>
                                </div>
                                <Hint>{t('Update the build takes the newest FrankenPHP on the PHP the app has — security fixes of that PHP, never another version. Another version is Switch PHP.')}</Hint>
                            </>
                        ) : (
                            <Hint>{t('Switching PHP and restarting Octane need the Edit ability on this app.')}</Hint>
                        )}
                    </div>
                )}
            </Section>

            <Cards cols={2}>
                <Section
                    title={
                        <span className="flex items-center gap-2">
                            <Lightbulb className="size-4" /> {t('Why two PHP')}
                        </span>
                    }
                >
                    <div className="grid gap-3 text-sm text-muted-foreground [&_strong]:text-foreground">
                        <p>
                            {t('FrankenPHP is one binary with PHP built in:')} <strong>{t('a release carries one PHP version')}</strong>
                            {t(', and apt never updates it. So Cipi keeps a build per Octane app, pinned — each app has its own, and updating one never moves another.')}
                        </p>
                        <p>{t("Everything that is not a web request — composer install at a deploy, artisan, the scheduler, the queue workers — runs the server's PHP, the one apt keeps patched.")}</p>
                        <p>{t('The two should be the same version. They drift when a deploy downloads the newest FrankenPHP and it carries a newer PHP than the app was created with; this page puts them back on one.')}</p>
                    </div>
                </Section>
                <Section title={t('On the server')}>
                    <Details className="[&_dd]:font-mono [&_dd]:text-[0.8125rem]">
                        <Detail label={t('What it runs')}>sudo cipi frankenphp php {app}</Detail>
                        <Detail label={t('Switch PHP')}>sudo cipi frankenphp php {app} 8.5</Detail>
                        <Detail label={t('Update the build')}>sudo cipi frankenphp upgrade {app}</Detail>
                        <Detail label={t('Restart')}>sudo cipi frankenphp restart {app}</Detail>
                        <Detail label={t('Log')}>
                            /var/log/cipi-apps/{app}/octane.log <span className="font-sans text-muted-foreground">— {t('the Logs tab')}</span>
                        </Detail>
                    </Details>
                </Section>
            </Cards>
        </div>
    );
}
