import { Check as CheckIcon, Database, ExternalLink, EyeOff, Flame, Lightbulb, Link2, RefreshCw, ShieldCheck, SlidersHorizontal, Trash2, Zap } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import { Check, Detail, Details, Hint, NativeSelect } from '@/components/details';
import { Field, Fields } from '@/components/field';
import { Notice } from '@/components/notice';
import { Cards, Section } from '@/components/page';
import { Secret, SecretList } from '@/components/secret';
import { AddLine, Chips, SixSaid } from '@/components/six';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { bind } from '@/lib/bind';
import { number } from '@/lib/format';
import { t, tServer } from '@/lib/i18n';

import type { SectionProps } from './types';

type Option = { value: string; label: string };

function Title({ icon, children }: { icon: ReactNode; children: ReactNode }) {
    return (
        <span className="flex items-start gap-2 [&_svg]:mt-[calc((1lh-1rem)/2)] [&_svg]:size-4 [&_svg]:shrink-0">
            {icon} {children}
        </span>
    );
}

function Figures({ items }: { items: [ReactNode, ReactNode][] }) {
    return (
        <div className="mb-4 grid gap-3 sm:grid-cols-3">
            {items.map(([label, value], i) => (
                <div key={i} className="border border-border p-3">
                    <p className="text-xs text-muted-foreground">{label}</p>
                    <p className="mt-0.5 text-lg font-semibold">{value}</p>
                </div>
            ))}
        </div>
    );
}

function Options({ options }: { options: Option[] }) {
    return (
        <>
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {t(option.label)}
                </option>
            ))}
        </>
    );
}

function Refused({ text, title }: { text: string | null | undefined; title?: string }) {
    return text ? (
        <Notice type="danger" title={title ?? t('Refused — nothing changed on the server')}>
            {tServer(text)}
        </Notice>
    ) : null;
}

function OnServer({ children }: { children: ReactNode }) {
    return (
        <Hint className="mt-4">
            {t('On the server:')} {children}
        </Hint>
    );
}

function PageCache({ s, ask }: SectionProps) {
    const st = s.state;
    const view = s.data.tab;
    const b = bind(s);
    const app = st.app.app;
    const pc = st.pageCache ?? {};
    const on = Boolean(pc.enabled);
    const live = on && Boolean(pc.active);
    const canEdit = Boolean(st.can?.edit);
    const mayClear = Boolean(st.can?.deploy) || canEdit;
    const inMemory = Boolean(pc.in_memory);
    const clear = (
        <Button type="button" variant="outline" disabled={s.isBusy('clearPageCache')} onClick={() => void s.call('clearPageCache')}>
            <Trash2 /> {t('Empty the cache now')}
        </Button>
    );

    return (
        <Section
            title={<Title icon={<Zap />}>{t('Page cache')}</Title>}
            description={t('nginx keeps the page PHP made and answers the next visitors with it — for a page that is kept, PHP does not run at all.')}
            actions={st.pageCacheLoaded && <Badge variant={live ? 'success' : on ? 'medium' : 'muted'}>{live ? t('On') : on ? t('On — not in the vhost now') : t('Off')}</Badge>}
        >
            {st.pageCacheUnavailable ? (
                <Hint className="text-sm">{tServer(st.pageCacheUnavailable)}</Hint>
            ) : !st.pageCacheLoaded ? (
                <Skeleton className="h-32 w-full" />
            ) : pc.supported === false ? (
                <Hint className="text-sm">{t('Not available for a Node app: its pages come from its own server.')}</Hint>
            ) : (
                <>
                    {on ? (
                        <>
                            <Figures
                                items={[
                                    [t('Pages kept now'), number(Number(pc.files ?? 0))],
                                    [
                                        inMemory ? t('In memory') : t('On disk'),
                                        <>
                                            {view.bytes} <span className="text-sm font-normal text-muted-foreground">{t('of :size', { size: view.size_label })}</span>
                                        </>,
                                    ],
                                    [t('Kept for'), tServer(view.ttl_label)],
                                ]}
                            />
                            {!live && (
                                <Notice type="warn" className="mb-4">
                                    {t("The cache is saved but not in the app's vhost right now — a suspended app answers with its maintenance page. It is back when the app is.")}
                                </Notice>
                            )}
                            {view.has_storage && (pc.storage ?? 'disk') === 'memory' && !inMemory && (
                                <Notice type="warn" className="mb-4">
                                    {t('Memory was asked for and is not mounted: the pages are kept on disk meanwhile. On the server:')} <code className="font-mono">sudo cipi cache {app} storage</code>.
                                </Notice>
                            )}
                        </>
                    ) : (
                        <p className="mb-4 text-sm text-muted-foreground">
                            {t('Off: every request runs PHP. Turn it on for a WordPress site, a blog, a catalogue, a landing page — any app whose pages are the same for everyone who is not signed in.')}
                        </p>
                    )}

                    {canEdit ? (
                        <form
                            className="grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void s.call('savePageCache');
                            }}
                        >
                            <Fields cols={2}>
                                <Field
                                    label={t('Keep a page for')}
                                    htmlFor="cache-ttl"
                                    error={s.error('cacheTtl')}
                                    hint={
                                        <>
                                            {t('For pages that say nothing themselves: a Cache-Control: max-age of the app wins. Any other time:')} <code className="font-mono">sudo cipi cache {app} ttl 45m</code>
                                        </>
                                    }
                                >
                                    <NativeSelect id="cache-ttl" {...b.text('cacheTtl')}>
                                        <Options options={view.ttl_choices} />
                                    </NativeSelect>
                                </Field>
                                <Field
                                    label={t('Use up to')}
                                    htmlFor="cache-size"
                                    error={s.error('cacheSize')}
                                    hint={`${view.has_storage && st.cacheStorage === 'memory' ? t('Of its memory.') : t("Of the server's disk.")} ${t('Past it nginx drops the pages asked for least.')}`}
                                >
                                    <NativeSelect id="cache-size" {...b.text('cacheSize', view.has_storage)}>
                                        <Options options={view.size_choices} />
                                    </NativeSelect>
                                </Field>
                            </Fields>
                            {view.has_storage && (
                                <Field label={t('Keep the pages')} htmlFor="cache-storage" error={s.error('cacheStorage')}>
                                    <NativeSelect id="cache-storage" className="sm:max-w-xs" {...b.text('cacheStorage', true)}>
                                        <Options options={view.storages} />
                                    </NativeSelect>
                                    {st.cacheStorage === 'memory' ? (
                                        <>
                                            <Hint>
                                                {t('A tmpfs of its own on the same folder: :mb MB of RAM at most (the size and room for what nginx writes before it deletes the oldest pages)', { mb: number(view.tmpfs_mb) })}
                                                {view.ram_mb > 0 ? t(", of the server's :mb MB", { mb: number(view.ram_mb) }) : ''}.{' '}
                                                {t('Every cache in memory may take :limit MB together, and the other caches take :others MB. Empty after a reboot.', { limit: number(view.limit_mb), others: number(view.others_mb) })}
                                            </Hint>
                                            {!view.memory_fits && <Hint className="text-danger">{t('More than this server gives caches in memory: a smaller size, or on disk.')}</Hint>}
                                            {view.ram_mb > 0 && view.ram_mb < 2048 && (
                                                <Hint className="text-warning">
                                                    {t('This server has :mb MB of RAM: what the cache keeps in memory is taken from PHP and the database.', { mb: number(view.ram_mb) })}
                                                </Hint>
                                            )}
                                        </>
                                    ) : (
                                        <Hint>
                                            {t("The default. The kernel keeps the pages read most in RAM already: memory gains on a slow or shared disk, where every new page is a write next to the database's.")}
                                        </Hint>
                                    )}
                                </Field>
                            )}
                            <Check {...b.check('cacheClearOnDeploy')}>{t('Empty it after every deploy and rollback')}</Check>
                            <Refused text={st.pageCacheRefused} />
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" disabled={s.isBusy('savePageCache')}>
                                    {on ? <CheckIcon /> : <Zap />} {on ? t('Save') : t('Turn the page cache on')}
                                </Button>
                                {on && (
                                    <>
                                        {clear}
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={() =>
                                                ask({
                                                    title: t('Turn the page cache of :app off?', { app }),
                                                    body: t('Its pages are deleted and every request runs PHP again.'),
                                                    confirm: t('Turn off'),
                                                    run: () => void s.call('disablePageCache'),
                                                })
                                            }
                                        >
                                            {t('Turn off')}
                                        </Button>
                                    </>
                                )}
                            </div>
                        </form>
                    ) : (
                        <div className="grid gap-3">
                            {on && mayClear && <div>{clear}</div>}
                            <Hint>
                                {t('Turning the page cache on or off needs the Edit ability on this app')}
                                {mayClear ? t('; emptying it comes with Deploy') : ''}.
                            </Hint>
                        </div>
                    )}
                </>
            )}
        </Section>
    );
}

function ObjectCache({ s, ask }: SectionProps) {
    const st = s.state;
    const oc = st.objectCache ?? {};
    const view = s.data.tab.oc;
    const b = bind(s);
    const app = st.app.app;
    const on = Boolean(oc.enabled);
    const canEdit = Boolean(st.can?.edit);
    const mayFlush = Boolean(st.can?.deploy) || canEdit;
    const flush = (
        <Button type="button" variant="outline" disabled={s.isBusy('flushObjectCache')} onClick={() => void s.call('flushObjectCache')}>
            <Trash2 /> {t('Empty it now')}
        </Button>
    );

    return (
        <Section
            title={<Title icon={<Database />}>{t('Object cache · WordPress')}</Title>}
            description={t('For what the page cache never answers — wp-admin, signed-in visitors, carts and checkouts: WordPress keeps in memory what it would ask the database again at every request.')}
            actions={st.objectCacheLoaded && <Badge variant={view.tone}>{t(view.label)}</Badge>}
        >
            {st.objectCacheUnavailable ? (
                <Hint className="text-sm">{tServer(st.objectCacheUnavailable)}</Hint>
            ) : !st.objectCacheLoaded ? (
                <Skeleton className="h-32 w-full" />
            ) : view.state === 'not-wordpress' || view.state === 'unsupported' ? (
                <Hint className="text-sm">{t('No WordPress in this app: Cipi looks for a wp-config.php that loads wp-settings.php in the folder the app is served from, or the one above it.')}</Hint>
            ) : (
                <div className="grid gap-4">
                    {on ? (
                        <Figures
                            items={[
                                [t('Keys'), number(Number(oc.keys ?? 0))],
                                [
                                    t('Memory used'),
                                    <>
                                        {oc.used_memory ?? '—'} <span className="text-sm font-normal text-muted-foreground">{t('of :size', { size: view.memory_label })}</span>
                                    </>,
                                ],
                                [t('Reads found'), view.hit_ratio],
                            ]}
                        />
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            {t('Off: every request that the page cache does not answer asks the database for options, posts, terms and transients again. On, the app gets a Valkey of its own and Cipi writes its address in wp-config.php.')}
                        </p>
                    )}
                    {view.state === 'plugin' && (
                        <Notice type="info" title={t('One step in WordPress')}>
                            <ol className="list-decimal pl-4">
                                <li>{t('Plugins → Add New → search Redis Object Cache → Install, then Activate.')}</li>
                                <li>{t('Settings → Redis → Enable Object Cache.')}</li>
                            </ol>
                            <p className="mt-1">
                                {t('The plugin reads the WP_REDIS_* lines Cipi wrote: nothing to fill in.')}{' '}
                                <a href={view.plugin_url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 underline underline-offset-2">
                                    wordpress.org/plugins/redis-cache <ExternalLink className="size-3" />
                                </a>
                            </p>
                        </Notice>
                    )}
                    {view.state === 'other-dropin' && (
                        <Notice type="warn">
                            {t("Another plugin's object cache is in wp-content/object-cache.php, and it does not read the WP_REDIS_* lines: turn that object cache off in WordPress, and enable the one of Redis Object Cache.")}
                        </Notice>
                    )}
                    {view.state === 'config' && <Notice type="danger">{t("Cipi's lines are not in wp-config.php any more: WordPress does not reach its Valkey. Save writes them again.")}</Notice>}
                    {view.state === 'stopped' && (
                        <Notice type="danger">
                            {t('Its Valkey is not running. On the server:')} <code className="font-mono">sudo cipi valkey restart {app}</code>.
                        </Notice>
                    )}
                    {view.state === 'disabled' && (
                        <Notice type="info">
                            {t("Off. The drop-in of Redis Object Cache is still in wp-content, so wp-config.php says WP_REDIS_DISABLED and WordPress does not look for a Valkey. In WordPress: Settings → Redis → Disable Object Cache — then Remove Cipi's line, here.")}
                        </Notice>
                    )}
                    {canEdit ? (
                        <form
                            className="grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void s.call('saveObjectCache');
                            }}
                        >
                            <Field
                                label={t('Memory of its Valkey')}
                                htmlFor="object-cache-memory"
                                error={s.error('objectCacheMemory')}
                                hint={`${t('At the limit, the keys used least recently go first. Nothing is saved to disk: an object cache is rebuilt, never restored.')}${
                                    view.limit_mb > 0 ? ` ${t('Every cache in memory may take :limit MB together on this server; the others take :others MB.', { limit: number(view.limit_mb), others: number(view.others_mb) })}` : ''
                                }`}
                            >
                                <NativeSelect id="object-cache-memory" className="sm:max-w-xs" {...b.text('objectCacheMemory')}>
                                    <Options options={view.choices} />
                                </NativeSelect>
                            </Field>
                            {view.conflict && (
                                <Notice type="warn">
                                    {t("wp-config.php defines :name itself: it would win over Cipi's lines. Remove the WP_REDIS_* lines of your own first.", { name: view.conflict })}
                                </Notice>
                            )}
                            <Refused text={st.objectCacheRefused} />
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" disabled={s.isBusy('saveObjectCache')}>
                                    {on ? <CheckIcon /> : <Zap />} {on ? t('Save') : t('Turn the object cache on')}
                                </Button>
                                {on ? (
                                    <>
                                        {flush}
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={() =>
                                                ask({
                                                    title: t('Turn the object cache of :app off?', { app }),
                                                    body: t("Its Valkey and what it holds go, and Cipi's lines leave wp-config.php."),
                                                    confirm: t('Turn off'),
                                                    run: () => void s.call('disableObjectCache'),
                                                })
                                            }
                                        >
                                            {t('Turn off')}
                                        </Button>
                                    </>
                                ) : (
                                    view.state === 'disabled' && (
                                        <Button type="button" variant="outline" onClick={() => void s.call('disableObjectCache')}>
                                            {t("Remove Cipi's line")}
                                        </Button>
                                    )
                                )}
                            </div>
                        </form>
                    ) : (
                        <div className="grid gap-3">
                            {on && mayFlush && <div>{flush}</div>}
                            <Hint>
                                {t('Turning the object cache on or off needs the Edit ability on this app')}
                                {mayFlush ? t('; emptying it comes with Deploy') : ''}.
                            </Hint>
                        </div>
                    )}
                    <Hint>
                        {t('On the server:')} <code>sudo cipi cache {app} object</code>. {t('No password goes through the panel: it is in wp-config.php, on the server.')}
                    </Hint>
                </div>
            )}
        </Section>
    );
}

function AppValkey({ s, ask }: SectionProps) {
    const st = s.state;
    const vk = st.appValkey ?? {};
    const uses = String(vk.uses ?? '');
    const manage = Boolean(s.data.tab.valkey_manage);
    const app = st.app.app;
    const badge: Record<string, ['success' | 'medium' | 'muted', string]> = {
        own: ['success', 'Its own'],
        shared: ['medium', 'Shared'],
        external: ['muted', 'Elsewhere'],
        none: ['muted', 'Not used'],
    };

    return (
        <Section
            title={<Title icon={<Database />}>Valkey</Title>}
            description={t("The cache, the sessions and the queues of the app. On the server's shared instance every app holds the same password and can read and write the others' keys; with an instance of its own — its port, its password, its memory — it cannot.")}
            actions={st.appValkeyLoaded && uses !== '' && <Badge variant={(badge[uses] ?? ['muted', '—'])[0]}>{t((badge[uses] ?? ['muted', '—'])[1])}</Badge>}
        >
            {st.appValkeyUnavailable ? (
                <Hint className="text-sm">{tServer(st.appValkeyUnavailable)}</Hint>
            ) : !st.appValkeyLoaded ? (
                <Skeleton className="h-24 w-full" />
            ) : uses === 'own' ? (
                <>
                    <Details>
                        <Detail label={t('Instance')}>
                            <span className="font-mono text-[0.8125rem]">127.0.0.1:{vk.port ?? '—'}</span> · {vk.instance ?? '—'}
                        </Detail>
                        <Detail label={t('Memory')}>{vk.memory ?? '—'}</Detail>
                        <Detail label={t('Keys')}>{vk.keys !== undefined && vk.keys !== null ? number(Number(vk.keys)) : '—'}</Detail>
                    </Details>
                    {manage && (
                        <div className="mt-4 flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                onClick={() =>
                                    ask({ title: t('Restart the Valkey of :app?', { app }), body: t('It saves on the way down and loads on the way up.'), confirm: t('Restart'), run: () => void s.call('restartAppValkey') })
                                }
                            >
                                <RefreshCw /> {t('Restart')}
                            </Button>
                            <Button
                                variant="ghost"
                                onClick={() =>
                                    ask({
                                        title: t('Move :app back to the shared Valkey and remove its instance?', { app }),
                                        body: t('Every other app on the shared instance can then read its cache, sessions and queues.'),
                                        confirm: t('Share again'),
                                        danger: true,
                                        run: () => void s.call('shareAppValkey'),
                                    })
                                }
                            >
                                {t('Share again')}
                            </Button>
                        </div>
                    )}
                </>
            ) : uses === 'shared' ? (
                <div className="grid gap-3">
                    <p className="text-sm text-muted-foreground">
                        {t("On the server's shared instance, with every other app that is there. An instance of its own: its keys are copied with the app in maintenance mode for the seconds it takes, and its workers restart.")}
                    </p>
                    {manage ? (
                        <div>
                            <Button
                                onClick={() =>
                                    ask({
                                        title: t('Give :app its own Valkey instance?', { app }),
                                        body: t('It goes into maintenance mode for the seconds its keys take to copy, and its workers restart.'),
                                        confirm: t('Give it its own'),
                                        run: () => void s.call('isolateAppValkey'),
                                    })
                                }
                            >
                                <ShieldCheck /> {t('Give it a Valkey of its own')}
                            </Button>
                        </div>
                    ) : (
                        <Hint>{t('Giving it an instance of its own is for whoever manages the server.')}</Hint>
                    )}
                </div>
            ) : uses === 'external' ? (
                <p className="text-sm text-muted-foreground">{t('Its .env points Redis at another host, another port or a REDIS_URL: Cipi leaves it as it is.')}</p>
            ) : (
                <p className="text-sm text-muted-foreground">{t('Its .env does not use Valkey.')}</p>
            )}
            <OnServer>
                <code>sudo cipi valkey isolate {app}</code> — {t("every app at once: the server's Services tab.")}
            </OnServer>
        </Section>
    );
}

/** A list of the app's own — paths, cookies — one per line. */
function OwnList({
    s,
    icon,
    title,
    description,
    items,
    field,
    rows,
    placeholder,
    hint,
    refused,
    save,
    saveLabel,
    none,
    command,
}: {
    s: SectionProps['s'];
    icon: ReactNode;
    title: string;
    description: string;
    items: string[];
    field: string;
    rows: number;
    placeholder: string;
    hint: ReactNode;
    refused: string | null;
    save: string;
    saveLabel: string;
    none: string;
    command: string;
}) {
    const st = s.state;
    const b = bind(s);
    const on = Boolean(st.pageCache?.enabled);

    return (
        <Section title={<Title icon={icon}>{title}</Title>} description={description} actions={<Badge variant="muted">{items.length === 0 ? t('None') : items.length}</Badge>}>
            {st.can?.edit ? (
                <form
                    className="grid gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void s.call(save);
                    }}
                >
                    <Field label={field === 'cacheExclude' ? t('One path per line') : t('One cookie per line')} htmlFor={field} error={s.error(field)} hint={hint}>
                        <Textarea id={field} rows={rows} className="font-mono text-xs" {...b.text(field)} spellCheck={false} autoCapitalize="off" autoComplete="off" placeholder={placeholder} />
                    </Field>
                    <Refused text={refused} />
                    <div className="flex flex-wrap items-center gap-3">
                        <Button type="submit" variant="outline" disabled={s.isBusy(save)}>
                            <CheckIcon /> {saveLabel}
                        </Button>
                        {!on && <span className="text-xs text-muted-foreground">{t('The cache is off: the list is kept for when it is turned on.')}</span>}
                    </div>
                </form>
            ) : items.length === 0 ? (
                <p className="text-sm text-muted-foreground">{none}</p>
            ) : (
                <>
                    <ul className="grid gap-1">
                        {items.map((item) => (
                            <li key={item}>
                                <code className="font-mono text-sm">{item}</code>
                            </li>
                        ))}
                    </ul>
                    <Hint className="mt-2">{t('Changing the list needs the Edit ability on this app.')}</Hint>
                </>
            )}
            <OnServer>
                <code>{command}</code>.
            </OnServer>
        </Section>
    );
}

/** Cipi 6: the query parameters of this app that do not change its pages — a campaign's, a newsletter's. */
function TrackingParams({ s, view }: SectionProps & { view: Record<string, any> }) {
    const can = Boolean(s.state.can?.edit);
    const initial: string[] = view.params ?? [];
    const [list, setList] = useState<string[]>(initial);
    const changed = list.join(' ') !== initial.join(' ');

    return (
        <Section title={<Title icon={<Link2 />}>{t('Tracking parameters of this app')}</Title>} description={t('On top of the usual ones (utm_*, fbclid, gclid, msclkid…): a link with them is the same page, cached once.')} actions={<Badge variant="muted">{initial.length === 0 ? t('None') : initial.length}</Badge>}>
            <div className="grid gap-3">
                <Chips items={list} empty={t('None of its own.')} onRemove={can ? (item) => setList((now) => now.filter((p) => p !== item)) : undefined} />
                {can && (
                    <>
                        <AddLine id="cache-param" label={t('A parameter')} placeholder="ref  mc_eid  _hsenc" onAdd={(values) => setList((now) => [...new Set([...now, ...values])].slice(0, view.params_max ?? 20))} />
                        <div className="flex flex-wrap items-center gap-3">
                            <Button variant="outline" disabled={!changed || Boolean(s.state.jobRunning)} onClick={() => void s.call('op', 'cache.params', { params: list })}>
                                <CheckIcon /> {t('Save parameters')}
                            </Button>
                            {changed && (
                                <Button variant="ghost" onClick={() => setList(initial)}>
                                    {t('Discard')}
                                </Button>
                            )}
                            <span className="text-xs text-muted-foreground">{t('Up to :max.', { max: view.params_max ?? 20 })}</span>
                        </div>
                    </>
                )}
            </div>
        </Section>
    );
}

/** Cipi 6: after a purge or a deploy, the pages people open first are asked for again, so the first visitor gets a cached one. */
function Warming({ s, view }: SectionProps & { view: Record<string, any> }) {
    const can = Boolean(s.state.can?.edit);
    const [max, setMax] = useState(String(view.warm_max ?? 30));
    const busy = Boolean(s.state.jobRunning);

    return (
        <Section title={<Title icon={<Flame />}>{t('Warming')}</Title>} description={t('After a purge or a deploy, the home page and the first pages of the sitemap are asked for again — so the first visitor gets a cached page, not a slow one.')} actions={<Badge variant={view.warm ? 'success' : 'muted'}>{view.warm ? t('On') : t('Off')}</Badge>}>
            <form
                className="grid gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('op', 'cache.warm', { enabled: true, max: Number(max) });
                }}
            >
                <Field label={t('Pages asked for')} htmlFor="cache-warm-max" hint={t('Of the sitemap, in its order: 200 at most.')}>
                    <Input id="cache-warm-max" type="number" min={1} max={200} className="max-w-32" disabled={!can} value={max} onChange={(e) => setMax(e.target.value)} />
                </Field>
                {can && (
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" variant="outline" disabled={busy}>
                            <CheckIcon /> {view.warm ? t('Save') : t('Turn warming on')}
                        </Button>
                        {view.warm && (
                            <Button type="button" variant="outline" disabled={busy} onClick={() => void s.call('op', 'cache.warm', { enabled: false })}>
                                {t('Turn off')}
                            </Button>
                        )}
                        <Button type="button" variant="ghost" disabled={busy || !s.state.pageCache?.enabled} title={s.state.pageCache?.enabled ? undefined : t('The cache is off')} onClick={() => void s.call('op', 'cache.warm.now')}>
                            <Flame /> {t('Warm now')}
                        </Button>
                    </div>
                )}
            </form>
        </Section>
    );
}

export function Cache({ s, ask }: SectionProps) {
    const st = s.state;
    const d = s.data;
    const view = d.tab;
    const head = d.head;
    const b = bind(s);
    const app = st.app.app;
    const pc = st.pageCache ?? {};
    const on = Boolean(pc.enabled);
    const mayClear = Boolean(st.can?.deploy) || Boolean(st.can?.edit);

    return (
        <div className="grid gap-4">
            <PageCache s={s} ask={ask} />
            {head.kind === 'custom' ? <ObjectCache s={s} ask={ask} /> : head.is_laravel ? <AppValkey s={s} ask={ask} /> : null}

            {(view.has_exclude || view.has_cookies) && (
                <Cards cols={2}>
                    {view.has_exclude && (
                        <OwnList
                            s={s}
                            icon={<EyeOff />}
                            title={t('Paths that are never cached')}
                            description={t('Of this app, on top of the rules for every app: a page that is different for each visitor with no cookie saying so, a feed, a page with a counter.')}
                            items={view.exclude}
                            field="cacheExclude"
                            rows={5}
                            placeholder={'/cart*\n/checkout*\n/my-account*\n/feed'}
                            hint={t('/cart* is everything that starts so — * stands for anything. Without it, the path itself: /feed is /feed and /feed/, whatever its query string. Upper and lower case are the same. Up to :max.', { max: view.exclude_max })}
                            refused={st.cacheExcludeRefused}
                            save="saveCacheExclude"
                            saveLabel={t('Save paths')}
                            none={t('None: only the rules for every app apply.')}
                            command={`sudo cipi cache ${app} exclude add '/cart*'`}
                        />
                    )}
                    {view.has_cookies && (
                        <OwnList
                            s={s}
                            icon={<SlidersHorizontal />}
                            title={t('Cookies that skip the cache')}
                            description={t('Of this app, on top of the logins and sessions Cipi knows: a cookie that changes the page — a currency or a language chosen through one. Who sends it reaches PHP; everyone else keeps the cached page.')}
                            items={view.cookies}
                            field="cacheCookies"
                            rows={3}
                            placeholder={'wmc_current_currency\npll_*'}
                            hint={t("The cookie's name: letters, digits, _ and -. With a * at its end, every name that starts so: pll_*. Upper and lower case are the same. Up to :max.", { max: view.cookies_max })}
                            refused={st.cacheCookiesRefused}
                            save="saveCacheCookies"
                            saveLabel={t('Save cookies')}
                            none={t('None: only the logins and sessions Cipi knows skip the cache.')}
                            command={`sudo cipi cache ${app} cookies add wmc_current_currency`}
                        />
                    )}
                </Cards>
            )}

            {(view.has_params || view.has_warm) && (
                <Cards cols={2}>
                    {view.has_params && <TrackingParams s={s} ask={ask} view={view} key={(view.params ?? []).join(' ')} />}
                    {view.has_warm && <Warming s={s} ask={ask} view={view} key={`${view.warm}-${view.warm_max}`} />}
                </Cards>
            )}
            <SixSaid s={s} />

            {on && mayClear && (
                <Section title={<Title icon={<Trash2 />}>{t('Purge some pages')}</Title>} description={t('Only those pages: the rest of the cache stays warm.')}>
                    <form
                        className="grid gap-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('purgePageCache');
                        }}
                    >
                        <Field
                            label={t('One page per line')}
                            htmlFor="cache-purge"
                            error={s.error('cachePurge')}
                            hint={t('/blog/hello-world/ is that page on every domain of the app, over http and https, with its ?utm_… variants. /category/news/* is every page under it — its pagination and its feed too. A full URL is that page on that domain only. Up to :max.', { max: view.purge_max })}
                        >
                            <Textarea id="cache-purge" rows={4} className="font-mono text-xs" {...b.text('cachePurge')} spellCheck={false} autoCapitalize="off" autoComplete="off" placeholder={'/blog/hello-world/\n/category/news/*\n/'} />
                        </Field>
                        <Refused text={st.cachePurgeRefused} title={t('Refused — nothing was purged')} />
                        <div>
                            <Button type="submit" variant="outline" disabled={s.isBusy('purgePageCache')}>
                                <Trash2 /> {t('Purge these pages')}
                            </Button>
                        </div>
                    </form>
                    <OnServer>
                        <code>sudo cipi cache {app} purge /blog/hello-world/</code>.
                    </OnServer>
                </Section>
            )}

            <Section title={<Title icon={<RefreshCw />}>{t('When the content changes')}</Title>} description={t('A cached page is the old page until it expires or the cache is emptied.')}>
                <Details className="mb-4">
                    <Detail label={t('A Cipi deploy')}>
                        {!st.pageCacheLoaded || (pc.clear_on_deploy ?? true) ? (
                            t('Nothing to add: Cipi empties the cache by itself after every successful deploy and rollback — sudo cipi deploy, the Git webhook, the Deploy button here.')
                        ) : (
                            <>
                                <Badge variant="medium">{t('Not emptied')}</Badge> — {t('"Empty it after every deploy" is off for this app: the old pages stay until they expire.')}
                            </>
                        )}
                    </Detail>
                    <Detail label={t('From this page')}>
                        {t('Empty the cache now, above — or this on the server:')} <span className="font-mono text-[0.8125rem] [overflow-wrap:anywhere]">sudo cipi cache {app} clear</span>.{' '}
                        {t('It is immediate however many pages there are: the old ones are deleted afterwards, at the lowest priority.')}
                    </Detail>
                    <Detail label={t('Anything else')}>{t("One command, as the app's own user (no password asked, and it can empty this app's cache only) — every page, or the ones named:")}</Detail>
                </Details>
                <SecretList>
                    <Secret label={t('Command')} value={view.clear} />
                    <Secret label={t('Some pages')} value={view.some} />
                </SecretList>
                <p className="mt-5 mb-2 text-sm font-medium">{t('In a deploy recipe of your own')}</p>
                <Terminal lines={view.recipe} title="deploy recipe" />
                <div className="mt-5 grid items-start gap-5 lg:grid-cols-2">
                    <div>
                        <p className="text-sm font-medium">{t('WordPress: the Cipi Cache plugin')}</p>
                        <Hint className="mt-1 mb-2">
                            {t('Purges the pages a change touches — the post, its categories and tags, its author, its archives, the home page, the feeds — when a post is published, updated or deleted, a comment approved, a menu or the theme changed.')}{' '}
                            <a href={view.wp_plugin_repo} target="_blank" rel="noopener">
                                cipi-sh/cache-wp ↗
                            </a>
                        </Hint>
                        <Terminal lines={view.wordpress} title="install" />
                        <Hint className="mt-2">
                            {t('Or download')} <a href={view.wp_plugin_zip}>cipi-cache.zip</a> {t('and upload it under Plugins → Add New. Then Tools → Cipi Cache → Check the connection.')}
                        </Hint>
                    </div>
                    <div>
                        <p className="text-sm font-medium">{t('Laravel and any PHP app: cipi/cache')}</p>
                        <Hint className="mt-1 mb-2">
                            {t('Purge by path, by prefix or by route from the code that changes the content, and mark which routes nginx may keep.')}{' '}
                            <a href={view.php_package_repo} target="_blank" rel="noopener">
                                cipi-sh/cache-php ↗
                            </a>
                        </Hint>
                        <Terminal lines={view.php} title="composer" />
                    </div>
                </div>
                <Hint className="mt-4">{t('Or leave it to the time above: with pages kept :ttl, an edit shows up by itself within that time.', { ttl: tServer(view.ttl_label) })}</Hint>
            </Section>

            <Cards cols={3}>
                <Section title={<Title icon={<Lightbulb />}>{t('Not OPcache — the other cache')}</Title>}>
                    <div className="grid gap-3 text-sm text-muted-foreground [&_strong]:text-foreground">
                        <p>
                            <strong>{t('OPcache is on already')}</strong>
                            {t(", on every PHP of this server, and there is nothing to turn on: it keeps PHP's compiled code in memory, so PHP does not read and parse its files at every request.")}
                        </p>
                        <p>
                            {t('But with OPcache')} <strong>{t('PHP still runs')}</strong>
                            {t(': the framework boots, WordPress loads its plugins and theme, the database is asked, and the same page is built again — for every visitor.')}
                        </p>
                        <p>
                            <strong>{t('The page cache keeps the page itself.')}</strong>{' '}
                            {t('nginx answers the next visitors from its disk, and PHP does not start. The two add up: OPcache makes the first build of a page quicker, the page cache makes the others free.')}
                        </p>
                    </div>
                </Section>
                <Section title={t('What you get')}>
                    <ul className="grid list-disc gap-2 pl-4 text-sm text-muted-foreground [&_strong]:text-foreground">
                        <li>
                            <strong>{t('WordPress, WooCommerce, blogs, catalogues, landing pages:')}</strong> {t('a page comes back in about a millisecond instead of a few hundred.')}
                        </li>
                        <li>
                            <strong>{t('Traffic peaks:')}</strong> {t('a newsletter, an ad, a post that goes around — a small server holds what would have filled its PHP workers.')}
                        </li>
                        <li>
                            <strong>{t('A safety net:')}</strong> {t('while PHP or the database is down or slow, nginx keeps answering with the page it has.')}
                        </li>
                        <li>
                            <strong>{t('Nothing to install in the app:')}</strong> {t('no cache plugin, no change to the code.')}
                        </li>
                    </ul>
                </Section>
                <Section title={t('What is never cached')}>
                    <ul className="grid list-disc gap-2 pl-4 text-sm text-muted-foreground [&_code]:font-mono [&_code]:text-foreground/80">
                        <li>{t('Signed-in visitors and carts: WordPress and WooCommerce cookies, PHP and Laravel sessions.')}</li>
                        <li>{t('Anything but GET and HEAD — a form, a checkout, an API write.')}</li>
                        <li>
                            <code>/wp-admin</code>, <code>wp-login.php</code>, <code>/wp-json</code>, <code>xmlrpc.php</code>, {t('and a request with an Authorization header.')}
                        </li>
                        <li>
                            {t('A URL with a query string — searches, filters, previews — unless it only carries tracking parameters (utm_*, fbclid, gclid, msclkid…): the links of a campaign are cached as one page, apart from the page without them.')}
                        </li>
                        <li>{t('Whatever the app marks private or no-cache, or answers with a cookie.')}</li>
                        {view.has_exclude && (
                            <li>
                                {t('The paths this app adds itself, in Paths that are never cached')} — {view.exclude.length === 0 ? t('none for now') : t(':count now', { count: view.exclude.length })}.
                            </li>
                        )}
                    </ul>
                </Section>
            </Cards>

            {head.is_laravel && (
                <Notice type="info" title={t('A Laravel app chooses its pages')}>
                    {t('Laravel marks every response no-cache, private, and a route of the web group starts a session: nothing is cached until a route says so. Give the pages that are the same for everyone a route without session and cookies, and this middleware:')}{' '}
                    <code className="font-mono">-&gt;middleware('cache.headers:public;max_age=600')</code>
                </Notice>
            )}
            <div>
                <p className="mb-2 text-sm text-muted-foreground">
                    {t('Every answer says what happened in the X-Cache-Status header — HIT, MISS, BYPASS, EXPIRED, STALE:')}
                </p>
                <SecretList>
                    <Secret label={t('Check')} value={view.check} />
                </SecretList>
            </div>
        </div>
    );
}
