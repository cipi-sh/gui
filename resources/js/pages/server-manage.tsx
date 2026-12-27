import { Link } from '@inertiajs/react';
import { Boxes, RefreshCw, Server as ServerIcon } from 'lucide-react';
import { useState } from 'react';

import { useConfirm } from '@/components/confirm';
import { NativeSelect } from '@/components/details';
import { JobOverlay } from '@/components/job-overlay';
import { Notice } from '@/components/notice';
import { Copyable, Empty, PageHeader } from '@/components/page';
import { SectionLayout, type SectionNavData } from '@/components/section-nav';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useInit, useScreen } from '@/hooks/use-screen';
import AppLayout from '@/layouts/app-layout';
import { t, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';
import { SECTIONS } from '@/sections/server';
import type { ScreenPayload } from '@/types';

type Data = {
    canManage: boolean;
    picker: { id: string; name: string }[];
    server: { id: string; name: string; host: string; ip: string | null; machine: string | null } | null;
    urls: { servers: string; apps?: string; app?: string };
    tabs: Record<string, string>;
    tab: Record<string, any>;
    sectionNav: SectionNavData;
};

/** The abilities a section's read needs, said when the server refuses it. */
const ABILITIES: Record<string, string> = {
    backups: '(abilities `backups-view` and `backups-manage`)',
    domain: '(abilities `apps-view` and `nginx-manage`)',
    certificates: '(ability `ssl-manage`)',
    metrics: '(abilities `metrics-view` and `metrics-manage`)',
    notifications: '(abilities `smtp-view` and `smtp-manage`, or `notifications-view` and `notifications-manage`)',
    audit: '(ability `audit-view`: a token made before the audit trail existed does not have it)',
};

export default function ServerManage({ screen }: { screen: ScreenPayload<Record<string, any>, Data> }) {
    const s = useScreen<Record<string, any>, Data>(screen);
    const st = s.state;
    const d = s.data;
    const { dialog, ask } = useConfirm();
    const server = d.server;
    // The section clicked shows at once: what the page holds of it already, or that it is being read.
    const [going, setGoing] = useState<string | null>(null);
    const tab = going ?? String(st.activeTab ?? 'overview');
    // What a section shows comes with the answer: until it is in, the section is being read.
    const loaded = tab === st.activeTab && Boolean(st.loaded?.[tab]);
    const unsupported = Boolean(st.unsupported?.[tab]);
    const failed = String(st.tabError?.[tab] ?? '');
    const reason = String(st.unsupportedReason?.[tab] ?? '');
    const sys = st.status?.system ?? {};
    const Section = SECTIONS[tab];
    const refreshing = s.isBusy('refresh') || s.isBusy('setTab');

    // The page is sent before the server is asked: the first read starts here.
    useInit(() => void s.load('init'));

    // Another section: shown at once, read in the background; a click on yet another lets this one go.
    const open = (next: string) => {
        setGoing(next);
        void s.load('setTab', next).then(() => setGoing((now) => (now === next ? null : now)));
    };

    const again = (label: string) => (
        <Button variant="outline" size="sm" onClick={() => void s.load('refresh')} disabled={s.isBusy('refresh')}>
            <RefreshCw className={cn(s.isBusy('refresh') && 'animate-spin')} /> {label}
        </Button>
    );

    const header = (
        <PageHeader
            eyebrow={
                <span className="inline-flex items-center gap-1.5">
                    <ServerIcon className="size-3.5" /> {t('Server')}
                </span>
            }
            title={server?.name ?? t('Server')}
            subtitle={
                server ? (
                    <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                        {server.machine && (
                            <>
                                <span title={t("The machine's own name (hostname): what a notification calls this server")}>{server.machine}</span>
                                <span aria-hidden="true">·</span>
                            </>
                        )}
                        <span className="font-mono text-[0.8125rem]">{server.host}</span>
                        {server.ip && (
                            <>
                                <span aria-hidden="true">·</span>
                                <Copyable value={server.ip} label={t('Copy IP')} className="font-mono text-[0.8125rem]" />
                            </>
                        )}
                        {sys.cipi && (
                            <>
                                <span aria-hidden="true">·</span>
                                <span>Cipi {sys.cipi}</span>
                            </>
                        )}
                        {sys.api && (
                            <>
                                <span aria-hidden="true">·</span>
                                <span>API {sys.api}</span>
                            </>
                        )}
                    </span>
                ) : (
                    t('Connect a server to manage PHP, Node, services, notifications, the firewall and API access.')
                )
            }
            actions={
                server && (
                    <>
                        {d.picker.length > 1 && (
                            <NativeSelect className="w-auto max-w-48" aria-label={t('Server')} value={server.id} onChange={(e) => void s.call('switchServer', e.target.value)}>
                                {d.picker.map((other) => (
                                    <option key={other.id} value={other.id}>
                                        {other.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        )}
                        <Button variant="outline" asChild>
                            <Link href={d.urls.apps ?? '#'}>
                                <Boxes /> {t('Apps')}
                            </Link>
                        </Button>
                        <Button variant="outline" onClick={() => void s.load('refresh')} disabled={refreshing}>
                            <RefreshCw className={cn(refreshing && 'animate-spin')} /> {t('Refresh')}
                        </Button>
                    </>
                )
            }
        />
    );

    if (!server) {
        return (
            <AppLayout title={s.title ?? t('Server')}>
                {header}
                <Empty
                    icon="servers"
                    title={t('No server selected')}
                    actions={
                        <Button asChild>
                            <Link href={d.urls.servers}>{t('Connect a server')}</Link>
                        </Button>
                    }
                />
            </AppLayout>
        );
    }

    return (
        <AppLayout title={s.title ?? t('Server')} section={`server.${tab}`}>
            <SectionLayout nav={d.sectionNav} active={tab} onSelect={open}>
                {header}

                <div className="grid gap-4">
                    {st.error && <Notice type="danger">{tServer(st.error)}</Notice>}
                    {!d.canManage && <Notice type="info">{t('Read-only: your access lets you look at this server, not change it.')}</Notice>}

                    {loaded && tab !== 'backups' && !unsupported && failed !== '' && (
                        // The read failed: what follows is empty because of that, not because the server has nothing.
                        <Notice type="danger" title={t('This section could not be read')} actions={again(t('Try again'))}>
                            <p>{t('What is shown below is not what the server holds.')}</p>
                            <p>
                                {t('The server answered:')} <span className="font-mono text-[0.85em] break-words">{tServer(failed)}</span>
                            </p>
                        </Notice>
                    )}

                    {!loaded ? (
                        // What shows while the server is asked.
                        <div aria-busy="true" className="grid gap-4">
                            <div className="grid gap-4 md:grid-cols-3">
                                <Skeleton className="h-40" />
                                <Skeleton className="h-40" />
                                <Skeleton className="h-40" />
                            </div>
                            <Skeleton className="h-56" />
                            <p className="text-sm text-muted-foreground">{t('Loading :section from the server…', { section: d.tabs[tab] ? t(d.tabs[tab]) : t('this section') })}</p>
                        </div>
                    ) : unsupported ? (
                        <Notice type="warn" title={t('Not available on this server')} actions={again(t('Check again'))}>
                            <p>
                                {tx('This section needs a newer Cipi API or a token with the matching abilities. Run `sudo cipi self-update && sudo cipi api update` on the server and recreate the token from [Connections](servers).', {
                                    servers: (text) => (
                                        <Link href={d.urls.servers} className="underline underline-offset-2">
                                            {text}
                                        </Link>
                                    ),
                                })}{' '}
                                {ABILITIES[tab] && tx(ABILITIES[tab])}
                            </p>
                            {reason !== '' && (
                                <p>
                                    {t('The server answered:')} <span className="font-mono text-[0.85em] break-words">{tServer(reason)}</span>
                                </p>
                            )}
                        </Notice>
                    ) : tab === 'backups' && failed !== '' ? (
                        // A read that failed is not a server without backups: no empty state here.
                        <Notice type="danger" title={t('The backup status could not be read')} actions={again(t('Try again'))}>
                            <p>{t('The server did not return its backup status, so nothing is shown rather than a guess.')}</p>
                            <p>
                                {t('The server answered:')} <span className="font-mono text-[0.85em] break-words">{tServer(failed)}</span>
                            </p>
                            <p>{tx('What the panel asks for is `sudo cipi backup status --json`, run by the API on the server. To read the same there: `sudo -u www-data sudo -n /usr/local/bin/cipi backup status --json`')}</p>
                        </Notice>
                    ) : (
                        Section && <Section s={s} ask={ask} />
                    )}
                </div>
            </SectionLayout>

            {dialog}
            <JobOverlay s={s} />
        </AppLayout>
    );
}
