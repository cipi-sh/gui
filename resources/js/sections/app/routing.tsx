import { Check, Hint, NativeSelect } from '@/components/details';
import { Field, Fields } from '@/components/field';
import { Notice } from '@/components/notice';
import { Cards, Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { bind } from '@/lib/bind';
import { t, tServer } from '@/lib/i18n';

import type { SectionProps } from './types';

const CODES: [string, string][] = [
    ['301', '301 permanent'],
    ['302', '302 temporary'],
    ['307', '307 temporary'],
    ['308', '308 permanent'],
];

function Nginx({ s, ask }: SectionProps) {
    const st = s.state;
    const b = bind(s);
    const app = st.app.app;
    const saved = String(st.nginxSaved ?? '').trim() !== '';
    const rows = Math.min(24, Math.max(8, String(st.nginxConfig ?? '').split('\n').length + 2));

    return (
        <Section
            title={t('Nginx directives')}
            description={t("Headers, caching, limits, rewrites, location blocks of this app's own. Cipi keeps them and includes them in the app's server block, so they survive every change of the vhost. Tested with nginx -t before nginx reloads: a refused text changes nothing.")}
            actions={st.nginxLoaded && saved && <Badge variant={st.nginxActive ? 'success' : 'medium'}>{st.nginxActive ? t('Live') : t('Saved — not in the vhost now')}</Badge>}
        >
            {st.nginxUnavailable ? (
                <Hint className="text-sm">{tServer(st.nginxUnavailable)}</Hint>
            ) : !st.nginxLoaded ? (
                <Skeleton className="h-32 w-full" />
            ) : (
                <form
                    className="grid gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void s.call('saveNginx');
                    }}
                >
                    <label htmlFor="nginx-config" className="sr-only">
                        {t('Nginx directives of :app', { app })}
                    </label>
                    <Textarea
                        id="nginx-config"
                        rows={rows}
                        className="font-mono text-xs"
                        {...b.text('nginxConfig')}
                        spellCheck={false}
                        autoComplete="off"
                        autoCapitalize="none"
                        placeholder={'client_max_body_size 512M;\n\nlocation ^~ /downloads/ {\n    add_header Cache-Control "public, max-age=31536000, immutable";\n}'}
                    />
                    {(st.nginxReasons ?? []).length > 0 && (
                        <Notice type="danger" title={t('Refused — nothing changed on the server')}>
                            <ul className="list-disc pl-4">
                                {st.nginxReasons.map((reason: string) => (
                                    <li key={reason}>{tServer(reason)}</li>
                                ))}
                            </ul>
                        </Notice>
                    )}
                    <Hint>
                        {t("From the panel a subset of nginx's language is accepted: no access_log or error_log path, include, listen, server_name, *_pass or certificates; root and alias under /home/:app/. Reverse proxies and redirects are the cards above. The whole language is on the server:", { app })}{' '}
                        <code>sudo cipi nginx edit {app}</code>
                    </Hint>
                    <div className="flex gap-2">
                        <Button type="submit" disabled={s.isBusy('saveNginx')}>
                            {t('Save and reload nginx')}
                        </Button>
                        {saved && (
                            <Button type="button" variant="ghost" onClick={() => ask({ title: t('Remove the nginx directives of :app?', { app }), confirm: t('Remove'), danger: true, run: () => void s.call('resetNginx') })}>
                                {t('Remove')}
                            </Button>
                        )}
                    </div>
                </form>
            )}
        </Section>
    );
}

export function Routing({ s, ask }: SectionProps) {
    const st = s.state;
    const b = bind(s);
    const canEdit = Boolean(st.can?.edit);
    const redirect = st.appRedirect;

    if (st.routingUnsupported) {
        return (
            <Notice type="warn" title={t('Routing needs a newer server')}>
                {t('Redirects and proxies need an up-to-date Cipi on the server (sudo cipi self-update && sudo cipi api update), plus the abilities redirects-view, redirects-manage, proxies-view, proxies-manage.')}
            </Notice>
        );
    }
    if (!st.routingLoaded) {
        return <Skeleton className="h-48 w-full" />;
    }

    const options = (proxy: any) => (
        <span className="flex flex-wrap gap-1.5">
            <Badge variant="muted">{proxy.timeout ?? 60}s</Badge>
            {proxy.strip_prefix && <Badge variant="muted">{t('strip prefix')}</Badge>}
            {proxy.preserve_host && <Badge variant="muted">{t('preserve host')}</Badge>}
            <Badge variant="muted">{!('buffering' in proxy) || proxy.buffering ? t('buffered') : t('streaming')}</Badge>
        </span>
    );

    return (
        <div className="grid gap-4">
            <Cards cols={2}>
                <Section
                    title={t('Whole-app redirect')}
                    description={t('Every hostname redirects in one hop — handy for moved or retired sites. ACME challenges stay reachable.')}
                    actions={redirect && <Badge variant={redirect.enabled ? 'success' : 'muted'}>{redirect.enabled ? t('Active') : t('Saved · off')}</Badge>}
                >
                    <form
                        className="grid gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('saveAppRedirect');
                        }}
                    >
                        <Fields cols="sm:grid-cols-[minmax(0,1fr)_11rem]">
                            <Field label={t('Target URL')} htmlFor="redirect-to" error={s.error('redirectTo')}>
                                <Input id="redirect-to" {...b.text('redirectTo')} placeholder="https://new.example.com" disabled={!canEdit} />
                            </Field>
                            <Field label={t('Status')} htmlFor="redirect-code">
                                <NativeSelect id="redirect-code" {...b.text('redirectCode')} disabled={!canEdit}>
                                    {CODES.map(([code, label]) => (
                                        <option key={code} value={code}>
                                            {t(label)}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        </Fields>
                        <Check {...b.check('redirectKeepPath')} disabled={!canEdit}>
                            {t('Keep path and query')}
                        </Check>
                        {canEdit && (
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" disabled={s.isBusy('saveAppRedirect')}>
                                    {t('Save redirect')}
                                </Button>
                                {redirect && (
                                    <>
                                        <Button type="button" variant="outline" onClick={() => void s.call('toggleAppRedirect')}>
                                            {redirect.enabled ? t('Disable') : t('Enable')}
                                        </Button>
                                        <Button type="button" variant="ghost" onClick={() => ask({ title: t('Remove the whole-app redirect?'), confirm: t('Remove'), danger: true, run: () => void s.call('removeAppRedirect') })}>
                                            {t('Remove')}
                                        </Button>
                                    </>
                                )}
                            </div>
                        )}
                    </form>
                </Section>

                <Section title={t('Path redirects')} description={t('A source ending in / matches the whole prefix.')}>
                    {(st.pathRedirects ?? []).length === 0 ? (
                        <p className="text-sm text-muted-foreground">{t('No path redirects.')}</p>
                    ) : (
                        <ul className="divide-y divide-border border border-border">
                            {st.pathRedirects.map((rule: any) => (
                                <li key={rule.from} className="flex items-center justify-between gap-3 px-3 py-2">
                                    <div className="min-w-0">
                                        <p className="truncate text-sm">
                                            <span className="font-mono">{rule.from ?? ''}</span> <span className="text-muted-foreground">→</span> {rule.to ?? ''}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {rule.code ?? 301}
                                            {rule.keep_path ? ` · ${t('keeps path')}` : ''}
                                        </p>
                                    </div>
                                    {canEdit && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="text-danger"
                                            onClick={() => ask({ title: t('Remove this redirect?'), confirm: t('Remove'), danger: true, run: () => void s.call('removePathRedirect', rule.from ?? '') })}
                                        >
                                            {t('Remove')}
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {canEdit && (
                        <form
                            className="mt-4 grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void s.call('addPathRedirect');
                            }}
                        >
                            <Fields cols="sm:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_5.5rem]">
                                <Field label={t('From')} htmlFor="pr-from" error={s.error('pathRedirectFrom')}>
                                    <Input id="pr-from" className="font-mono" {...b.text('pathRedirectFrom')} placeholder="/blog/" />
                                </Field>
                                <Field label={t('To')} htmlFor="pr-to" error={s.error('pathRedirectTo')}>
                                    <Input id="pr-to" {...b.text('pathRedirectTo')} placeholder="https://blog.example.com/" />
                                </Field>
                                <Field label={t('Status')} htmlFor="pr-code">
                                    <NativeSelect id="pr-code" {...b.text('pathRedirectCode')}>
                                        {CODES.map(([code]) => (
                                            <option key={code} value={code}>
                                                {code}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                            </Fields>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <Check {...b.check('pathRedirectKeepPath')}>{t('Keep path')}</Check>
                                <Button type="submit" variant="outline" disabled={s.isBusy('addPathRedirect')}>
                                    {t('Add redirect')}
                                </Button>
                            </div>
                        </form>
                    )}
                </Section>
            </Cards>

            <Section title={t('Prefix reverse proxies')} description={t('Send a path prefix to another service. Ports Cipi already uses (SSH, databases, Valkey, Meilisearch, other apps) are refused.')}>
                {(st.proxies ?? []).length === 0 ? (
                    <p className="text-sm text-muted-foreground">{t('No proxies.')}</p>
                ) : (
                    <div className="border border-border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Prefix')}</TableHead>
                                    <TableHead className="hidden @md:table-cell">{t('Upstream')}</TableHead>
                                    <TableHead className="hidden @lg:table-cell">{t('Options')}</TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {st.proxies.map((proxy: any) => (
                                    <TableRow key={proxy.prefix}>
                                        <TableCell>
                                            <span className="font-mono">{proxy.prefix ?? ''}</span>
                                            {/* Where it goes and how, under the prefix when the card has no columns for them. */}
                                            <span className="mt-0.5 block font-mono text-xs whitespace-normal text-muted-foreground [overflow-wrap:anywhere] @md:hidden">→ {proxy.upstream ?? ''}</span>
                                            <span className="mt-1 block @lg:hidden">{options(proxy)}</span>
                                        </TableCell>
                                        <TableCell className="hidden font-mono @md:table-cell">{proxy.upstream ?? ''}</TableCell>
                                        <TableCell className="hidden @lg:table-cell">{options(proxy)}</TableCell>
                                        <TableCell className="text-right">
                                            {canEdit && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-danger"
                                                    onClick={() => ask({ title: t('Remove this proxy?'), confirm: t('Remove'), danger: true, run: () => void s.call('removeProxy', proxy.prefix ?? '') })}
                                                >
                                                    {t('Remove')}
                                                </Button>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
                {canEdit && (
                    <form
                        className="mt-5 grid gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('addProxy');
                        }}
                    >
                        <Fields cols="sm:grid-cols-[1fr_2fr_8rem]">
                        <Field label={t('Prefix')} htmlFor="px-prefix" error={s.error('proxyPrefix')}>
                            <Input id="px-prefix" className="font-mono" {...b.text('proxyPrefix')} placeholder="/api/" />
                        </Field>
                        <Field label={t('Upstream')} htmlFor="px-upstream" error={s.error('proxyUpstream')}>
                            <Input id="px-upstream" className="font-mono" {...b.text('proxyUpstream')} placeholder="http://127.0.0.1:3000" />
                        </Field>
                        <Field label={t('Timeout (s)')} htmlFor="px-timeout" error={s.error('proxyTimeout')}>
                            <Input id="px-timeout" type="number" min={1} max={3600} {...b.text('proxyTimeout')} />
                        </Field>
                        </Fields>
                        <div className="flex flex-wrap items-center gap-x-5 gap-y-2">
                            <Check {...b.check('proxyStripPrefix')}>{t('Strip prefix')}</Check>
                            <Check {...b.check('proxyPreserveHost')}>{t('Preserve Host header')}</Check>
                            <Check {...b.check('proxyBuffering')}>{t('Buffering')}</Check>
                            <Button type="submit" variant="outline" className="ml-auto" disabled={s.isBusy('addProxy')}>
                                {t('Add proxy')}
                            </Button>
                        </div>
                    </form>
                )}
            </Section>

            {s.data.canManageNginx && <Nginx s={s} ask={ask} />}
        </div>
    );
}
