import { Boxes, Download, Globe, KeyRound, Link2, Plus, Settings2, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { Detail, Details, NativeSelect } from '@/components/details';
import { Field, FieldActions, Fields, Optional } from '@/components/field';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Section } from '@/components/page';
import { RowActions } from '@/components/row-actions';
import { AddLine, Chips, SixGate, SixSaid, SlotError, Tile, Title } from '@/components/six';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ago, bytes, number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import type { SectionProps } from './types';

const SCOPES = [
    ['read', 'Read'],
    ['write', 'Write'],
    ['read-write', 'Read and write'],
    ['full', 'Full (and its settings)'],
];
const quotaOf = (n: number | null) => (n === null ? '' : n % 1099511627776 === 0 ? `${n / 1099511627776}T` : n % 1073741824 === 0 ? `${n / 1073741824}G` : `${Math.round(n / 1048576)}M`);

/** One part of a bucket's dialog: a name, what it is for, and its own Save. */
function Part({ title, hint, children }: { title: string; hint?: React.ReactNode; children: React.ReactNode }) {
    return (
        <div className="grid gap-3 border-t pt-4 first:border-t-0 first:pt-0">
            <p className="text-sm font-semibold">
                {title}
                {hint && <span className="mt-0.5 block text-xs font-normal leading-relaxed text-muted-foreground">{hint}</span>}
            </p>
            {children}
        </div>
    );
}

/** A bucket, everything about it: who reaches it, its quota, lifecycle, CORS, a public address. */
function BucketDialog({ s, ask, name, onClose }: SectionProps & { name: string; onClose: () => void }) {
    const b = (s.state.six.storage?.buckets ?? []).find((x: Record<string, any>) => x.name === name);
    const keys: Record<string, any>[] = s.state.six.keys?.keys ?? [];
    const apps: string[] = (s.state.six.appNames ?? []) as string[];
    const can = Boolean(s.data.canManage);
    const busy = s.isBusy('op') || Boolean(s.state.jobRunning);
    const [quota, setQuota] = useState(quotaOf(b?.quota?.bytes ?? null));
    const [keyName, setKeyName] = useState('');
    const [keyScope, setKeyScope] = useState('read-write');
    const [app, setApp] = useState('');
    const [appScope, setAppScope] = useState('read-write');
    const [expire, setExpire] = useState(b?.lifecycle?.expire_days ? String(b.lifecycle.expire_days) : '');
    const [prefix, setPrefix] = useState(b?.lifecycle?.expire_prefix ?? '');
    const [abort, setAbort] = useState(b?.lifecycle?.abort_days ? String(b.lifecycle.abort_days) : '');
    const [origins, setOrigins] = useState<string[]>(b?.cors ?? []);
    const [domain, setDomain] = useState('');

    if (!b) {
        return null;
    }
    const appKeys = (b.keys ?? []).filter((k: Record<string, any>) => String(k.name).startsWith('app-'));
    const ownKeys = (b.keys ?? []).filter((k: Record<string, any>) => !String(k.name).startsWith('app-'));

    return (
        <Modal title={t('Bucket :name', { name })} subtitle={t(':objects objects, :size · S3 on :endpoint', { objects: number(b.objects), size: bytes(b.bytes), endpoint: s.state.six.storage?.endpoint ? `https://${s.state.six.storage.endpoint}` : '127.0.0.1:3900' })} size="xl" onClose={onClose}>
            <ModalBody className="grid gap-5">
                <SixSaid s={s} />
                <Part title={t('Apps')} hint={t('An app linked gets a key of its own for this bucket, and its .env the lines to use it — Laravel’s s3 disk reads them as they are.')}>
                    {appKeys.length === 0 ? (
                        <p className="text-sm text-muted-foreground">{t('No app yet.')}</p>
                    ) : (
                        <ul className="divide-y border">
                            {appKeys.map((k: Record<string, any>) => (
                                <li key={k.id} className="flex min-h-11 items-center justify-between gap-3 px-3 py-1 text-sm">
                                    <span>
                                        <span className="font-medium">{String(k.name).slice(4)}</span> <span className="text-muted-foreground">· {k.scope}</span>
                                    </span>
                                    {can && (
                                        <Button variant="ghost" size="sm" className="-mr-2.5 text-danger" disabled={busy} onClick={() => ask({ title: t('Unlink :app?', { app: String(k.name).slice(4) }), body: t('Its key for this bucket is deleted: the app gets errors where it uses it. Its .env lines stay until you remove them.'), confirm: t('Unlink'), danger: true, run: () => void s.call('op', 'storage.unlink', { bucket: name, name: String(k.name).slice(4) }) })}>
                                            {t('Unlink')}
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {can && (
                        <Fields cols="@xl:grid-cols-[minmax(0,1fr)_12rem_auto]">
                            <Field label={t('Link an app')} htmlFor="st-app">
                                <NativeSelect id="st-app" value={app} onChange={(e) => setApp(e.target.value)}>
                                    <option value="">{t('Choose…')}</option>
                                    {apps
                                        .filter((a) => !(b.apps ?? []).includes(a))
                                        .map((a) => (
                                            <option key={a} value={a}>
                                                {a}
                                            </option>
                                        ))}
                                </NativeSelect>
                            </Field>
                            <Field label={t('May')} htmlFor="st-app-scope">
                                <NativeSelect id="st-app-scope" value={appScope} onChange={(e) => setAppScope(e.target.value)}>
                                    {SCOPES.filter(([v]) => v !== 'full').map(([v, l]) => (
                                        <option key={v} value={v}>
                                            {t(l)}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <FieldActions>
                                <Button variant="outline" disabled={!app || busy} onClick={() => void s.call('op', 'storage.link', { bucket: name, name: app, scope: appScope }).then(() => setApp(''))}>
                                    <Link2 /> {t('Link')}
                                </Button>
                            </FieldActions>
                        </Fields>
                    )}
                </Part>
                <Part title={t('Keys')} hint={t('For what is not an app of this server: a partner, a backup tool, a front end that uploads.')}>
                    {ownKeys.length === 0 ? (
                        <p className="text-sm text-muted-foreground">{t('No key reaches it.')}</p>
                    ) : (
                        <ul className="divide-y border">
                            {ownKeys.map((k: Record<string, any>) => (
                                <li key={k.id} className="flex min-h-11 items-center justify-between gap-3 px-3 py-1 text-sm">
                                    <span className="min-w-0">
                                        <span className="font-medium">{k.name}</span> <span className="text-muted-foreground">· {k.scope}</span>
                                    </span>
                                    {can && (
                                        <Button variant="ghost" size="sm" className="-mr-2.5 text-danger" disabled={busy} onClick={() => void s.call('op', 'storage.deny', { bucket: name, key: k.name })}>
                                            {t('Take away')}
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {can && keys.length > 0 && (
                        <Fields cols="@xl:grid-cols-[minmax(0,1fr)_12rem_auto]">
                            <Field label={t('Allow a key')} htmlFor="st-key">
                                <NativeSelect id="st-key" value={keyName} onChange={(e) => setKeyName(e.target.value)}>
                                    <option value="">{t('Choose…')}</option>
                                    {keys.map((k) => (
                                        <option key={k.name} value={k.name}>
                                            {k.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field label={t('May')} htmlFor="st-key-scope">
                                <NativeSelect id="st-key-scope" value={keyScope} onChange={(e) => setKeyScope(e.target.value)}>
                                    {SCOPES.map(([v, l]) => (
                                        <option key={v} value={v}>
                                            {t(l)}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <FieldActions>
                                <Button variant="outline" disabled={!keyName || busy} onClick={() => void s.call('op', 'storage.allow', { bucket: name, key: keyName, scope: keyScope }).then(() => setKeyName(''))}>
                                    <KeyRound /> {t('Allow')}
                                </Button>
                            </FieldActions>
                        </Fields>
                    )}
                </Part>
                {can && (
                    <Part title={t('Quota')} hint={t('Past it, uploads are refused. Empty: no limit.')}>
                        <Fields cols="grid-cols-[10rem_auto]">
                            <Field label={t('Size at most')} htmlFor="st-quota">
                                <Input id="st-quota" className="font-mono" placeholder="50G" value={quota} onChange={(e) => setQuota(e.target.value.toUpperCase())} />
                            </Field>
                            <FieldActions>
                                <Button variant="outline" disabled={busy || quota === quotaOf(b.quota?.bytes ?? null) || (quota !== '' && !/^[0-9]+[MGT]$/.test(quota))} onClick={() => void s.call('op', 'storage.bucket.quota', { bucket: name, quota: quota || 'none' })}>
                                    {t('Save')}
                                </Button>
                            </FieldActions>
                        </Fields>
                    </Part>
                )}
                {can && (
                    <Part title={t('Lifecycle')} hint={t('Objects deleted by themselves after some days — exports, temporary files — and uploads left half-done cleaned up.')}>
                        <Fields cols="grid-cols-2 @2xl:grid-cols-[9rem_minmax(0,1fr)_9rem]">
                            <Field
                                label={
                                    <>
                                        {t('Expire after')} <Optional />
                                    </>
                                }
                                htmlFor="st-expire"
                                hint={t('days')}
                            >
                                <Input id="st-expire" type="number" min={1} value={expire} onChange={(e) => setExpire(e.target.value)} />
                            </Field>
                            <Field
                                label={
                                    <>
                                        {t('Only under')} <Optional />
                                    </>
                                }
                                htmlFor="st-prefix"
                                hint={t('A prefix: tmp/. Empty: the whole bucket.')}
                            >
                                <Input id="st-prefix" className="font-mono" placeholder="tmp/" value={prefix} onChange={(e) => setPrefix(e.target.value)} />
                            </Field>
                            <Field
                                label={
                                    <>
                                        {t('Half-done')} <Optional />
                                    </>
                                }
                                htmlFor="st-abort"
                                hint={t('uploads, gone after these days')}
                            >
                                <Input id="st-abort" type="number" min={1} value={abort} onChange={(e) => setAbort(e.target.value)} />
                            </Field>
                        </Fields>
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" disabled={busy || (!expire && !abort)} onClick={() => void s.call('op', 'storage.lifecycle', { bucket: name, ...(expire ? { expire_days: Number(expire) } : {}), ...(prefix ? { prefix } : {}), ...(abort ? { abort_days: Number(abort) } : {}) })}>
                                {t('Save')}
                            </Button>
                            {(b.lifecycle?.expire_days || b.lifecycle?.abort_days) && (
                                <Button variant="ghost" disabled={busy} onClick={() => void s.call('op', 'storage.lifecycle.off', { bucket: name })}>
                                    {t('Nothing expires')}
                                </Button>
                            )}
                        </div>
                    </Part>
                )}
                {can && (
                    <Part title={t('Browsers of other sites (CORS)')} hint={t('The sites whose pages may read and upload to this bucket directly — a front end that uploads with a signed URL.')}>
                        <Chips items={origins} empty={t('None.')} onRemove={(item) => setOrigins((now) => now.filter((x) => x !== item))} />
                        <AddLine id="st-origin" label={t('A site')} placeholder="https://www.example.com" onAdd={(values) => setOrigins((now) => [...new Set([...now, ...values])])} />
                        {JSON.stringify(origins) !== JSON.stringify(b.cors ?? []) && (
                            <div>
                                <Button variant="outline" disabled={busy} onClick={() => void s.call('op', origins.length > 0 ? 'storage.cors' : 'storage.cors.off', origins.length > 0 ? { bucket: name, origins } : { bucket: name })}>
                                    {t('Save the sites')}
                                </Button>
                            </div>
                        )}
                    </Part>
                )}
                <Part title={t('Public address')} hint={t('Everyone can read its objects at an https address of your own — images, downloads, a static site. Writing still needs a key.')}>
                    {b.public ? (
                        <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                            <span>
                                <Globe className="mr-1.5 inline size-3.5 align-text-bottom text-signal" />
                                <span className="font-mono [overflow-wrap:anywhere]">{`https://${b.domain}/<object>`}</span>
                            </span>
                            {can && (
                                <Button variant="outline" className="text-danger" disabled={busy} onClick={() => ask({ title: t('Make :name private?', { name }), body: t('Its address stops answering: links to its objects break.'), confirm: t('Make private'), danger: true, run: () => void s.call('op', 'storage.public.off', { bucket: name }) })}>
                                    {t('Make private')}
                                </Button>
                            )}
                        </div>
                    ) : can ? (
                        <Fields cols="@xl:grid-cols-[minmax(0,1fr)_auto]">
                            <Field label={t('Its domain')} htmlFor="st-public" hint={t('Point it to this server first: a certificate is made for it.')}>
                                <Input id="st-public" className="font-mono" placeholder="media.example.com" value={domain} onChange={(e) => setDomain(e.target.value.toLowerCase())} />
                            </Field>
                            <FieldActions>
                                <Button variant="outline" disabled={busy || !/^[a-z0-9.-]+\.[a-z]{2,}$/.test(domain)} onClick={() => ask({ title: t('Make :name public at :d?', { name, d: domain }), body: t('Everyone who knows an object’s name can read it.'), confirm: t('Make public'), run: () => void s.call('op', 'storage.public', { bucket: name, domain }) })}>
                                    <Globe /> {t('Make public')}
                                </Button>
                            </FieldActions>
                        </Fields>
                    ) : (
                        <p className="text-sm text-muted-foreground">{t('Private.')}</p>
                    )}
                </Part>
            </ModalBody>
            <ModalFooter className="justify-between">
                {can ? (
                    <Button variant="ghost" className="text-danger" disabled={busy || b.objects > 0} title={b.objects > 0 ? t('Empty it first, with any S3 client') : undefined} onClick={() => ask({ title: t('Delete the bucket :name?', { name }), body: t('Its keys and links go with it.'), confirm: t('Delete'), danger: true, run: () => { onClose(); void s.call('op', 'storage.bucket.delete', { bucket: name }); } })}>
                        <Trash2 /> {t('Delete the bucket')}
                    </Button>
                ) : (
                    <span />
                )}
                <Button onClick={onClose}>{t('Done')}</Button>
            </ModalFooter>
        </Modal>
    );
}

/** Server → Storage: S3 object storage beside the apps — buckets shared by several apps, keys, quotas, lifecycle, a public address. */
export function ServerStorage(props: SectionProps) {
    const { s, ask } = props;
    const six = s.state.six ?? {};
    const st = six.storage;
    const can = Boolean(s.data.canManage);
    const busy = Boolean(s.state.jobRunning) || s.isBusy('op');
    const [open, setOpen] = useState<string | null>(null);
    const [bucket, setBucket] = useState('');
    const [quota, setQuota] = useState('');
    const [keyName, setKeyName] = useState('');
    const [endpoint, setEndpoint] = useState('');
    const buckets: Record<string, any>[] = st?.buckets ?? [];
    const keys: Record<string, any>[] = six.keys?.keys ?? [];

    return (
        <SixGate s={s} section="storage" feature="Cipi Storage">
            {st && (
                <div className="grid gap-4">
                    <SixSaid s={s} />
                    {!st.installed ? (
                        <Section title={<Title Icon={Boxes}>{t('Cipi Storage')}</Title>} description={t('S3 object storage on this server — Garage — for the apps’ uploads, images and exports: a bucket shared by several apps, a tenant’s files apart from another’s, without a cloud provider.')}>
                            <div className="grid gap-3">
                                <p className="text-sm text-muted-foreground">{t('Not installed. Its data is in /var/lib/cipi/storage, backed up with the server’s backups when they are set.')}</p>
                                {can && (
                                    <div>
                                        <Button disabled={busy} onClick={() => ask({ title: t('Install Cipi Storage?'), body: t('Garage, from its release with its checksum checked, answering S3 on 127.0.0.1:3900 — this server only, until you give it an address.'), confirm: t('Install'), run: () => void s.call('op', 'storage.install') })}>
                                            <Download /> {t('Install')}
                                        </Button>
                                    </div>
                                )}
                            </div>
                        </Section>
                    ) : (
                        <>
                            {!st.running && <Notice type="danger">{t('Garage does not answer: restart it from the Services tab.')}</Notice>}
                            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                                <Tile label={t('Buckets')} value={st.totals?.buckets ?? 0}>
                                    {tn(keys.length, ':count key', ':count keys')}
                                </Tile>
                                <Tile label={t('Objects')} value={number(st.totals?.objects ?? 0)}>
                                    {t('every bucket')}
                                </Tile>
                                <Tile label={t('Stored')} value={bytes(st.totals?.bytes ?? 0)}>
                                    {st.data}
                                </Tile>
                                <Tile label={t('Garage')} value={st.version}>
                                    {st.health ?? '—'}
                                </Tile>
                            </div>
                            <Section
                                flush
                                title={<Title Icon={Boxes}>{t('Buckets')}</Title>}
                                description={t('Open one for who reaches it, its quota, lifecycle, CORS and public address.')}
                            >
                                {buckets.length === 0 ? (
                                    <p className="px-5 pt-4 text-sm text-muted-foreground">{t('None yet.')}</p>
                                ) : (
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>{t('Bucket')}</TableHead>
                                                <TableHead className="hidden @2xl:table-cell">{t('Apps')}</TableHead>
                                                <TableHead className="hidden text-right @xl:table-cell">{t('Stored')}</TableHead>
                                                <TableHead className="text-right">{t('Actions')}</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {buckets.map((b) => (
                                                <TableRow key={b.name}>
                                                    <TableCell className="align-top whitespace-normal">
                                                        <span className="flex flex-wrap items-center gap-2 leading-5">
                                                            <button type="button" className="font-mono text-[0.8125rem] font-medium hover:underline" onClick={() => setOpen(b.name)}>
                                                                {b.name}
                                                            </button>
                                                            {b.public && <Badge variant="medium">{t('public')}</Badge>}
                                                        </span>
                                                        <span className="block text-xs text-muted-foreground [overflow-wrap:anywhere]">
                                                            {[b.public && b.domain ? b.domain : null, b.lifecycle?.expire_days ? t('expires after :n days', { n: b.lifecycle.expire_days }) : null, (b.cors ?? []).length > 0 ? t('CORS') : null].filter(Boolean).join(' · ') || t('private')}
                                                        </span>
                                                    </TableCell>
                                                    <TableCell className="hidden align-top text-sm leading-5 @2xl:table-cell">{(b.apps ?? []).length === 0 ? <span className="text-muted-foreground">{t('none')}</span> : (b.apps as string[]).join(', ')}</TableCell>
                                                    <TableCell className="hidden text-right align-top text-sm leading-5 num @xl:table-cell">
                                                        {bytes(b.bytes)}
                                                        <span className={cn('block text-xs', b.quota?.bytes && b.bytes / b.quota.bytes > 0.85 ? 'text-warning' : 'text-muted-foreground')}>{b.quota?.bytes ? t('of :q', { q: bytes(b.quota.bytes) }) : t(':n objects', { n: number(b.objects) })}</span>
                                                    </TableCell>
                                                    <TableCell className="align-top [&>div]:-mt-1.5">
                                                        <RowActions name={b.name} from="sm" actions={[{ key: 'open', label: t('Settings'), icon: Settings2, run: () => setOpen(b.name) }]} />
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                )}
                                {can && (
                                    <form
                                        className={cn('p-5', buckets.length > 0 && 'border-t')}
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            void s.call('op', 'storage.bucket.create', { name: bucket, ...(quota ? { quota } : {}) });
                                            setBucket('');
                                            setQuota('');
                                        }}
                                    >
                                        <Fields cols="@xl:grid-cols-[minmax(0,1fr)_9rem_auto]">
                                            <Field label={t('New bucket')} htmlFor="st-new" hint={t('Lower-case letters, digits and -.')}>
                                                <Input id="st-new" className="font-mono" placeholder="media" autoComplete="off" spellCheck={false} value={bucket} onChange={(e) => setBucket(e.target.value.toLowerCase())} />
                                            </Field>
                                            <Field
                                                label={
                                                    <>
                                                        {t('Quota')} <Optional />
                                                    </>
                                                }
                                                htmlFor="st-new-quota"
                                            >
                                                <Input id="st-new-quota" className="font-mono" placeholder="50G" value={quota} onChange={(e) => setQuota(e.target.value.toUpperCase())} />
                                            </Field>
                                            <FieldActions>
                                                <Button type="submit" variant="outline" disabled={!/^[a-z0-9][a-z0-9-]{2,62}$/.test(bucket) || busy}>
                                                    <Plus /> {t('Create')}
                                                </Button>
                                            </FieldActions>
                                        </Fields>
                                    </form>
                                )}
                            </Section>
                            <Section flush title={<Title Icon={KeyRound}>{t('Keys')}</Title>} description={t('An access key and its secret, for what is not an app of this server. A secret is shown once, when its key is made; later, root reads it at the shell.')}>
                                <SlotError s={s} slot="keys" />
                                {keys.length === 0 ? (
                                    <p className="px-5 pt-4 text-sm text-muted-foreground">{t('None yet.')}</p>
                                ) : (
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>{t('Key')}</TableHead>
                                                <TableHead className="hidden @xl:table-cell">{t('Reaches')}</TableHead>
                                                {can && <TableHead className="text-right">{t('Actions')}</TableHead>}
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {keys.map((k) => (
                                                <TableRow key={k.id}>
                                                    <TableCell className="align-top">
                                                        <span className="block text-sm leading-5 font-medium">{k.name}</span>
                                                        <span className="block font-mono text-xs text-muted-foreground [overflow-wrap:anywhere]">{k.id}</span>
                                                    </TableCell>
                                                    <TableCell className="hidden align-top text-sm leading-5 @xl:table-cell">{(k.buckets ?? []).length === 0 ? <span className="text-muted-foreground">{t('no bucket')}</span> : (k.buckets as Record<string, string>[]).map((b) => `${b.name} (${b.scope})`).join(', ')}</TableCell>
                                                    {can && (
                                                        <TableCell className="align-top [&>div]:-mt-1.5">
                                                            <RowActions name={k.name} from="sm" actions={[{ key: 'delete', label: t('Delete'), icon: Trash2, danger: true, run: () => ask({ title: t('Delete the key :k?', { k: k.name }), body: t('Whatever uses it is refused from now on.'), confirm: t('Delete'), danger: true, run: () => void s.call('op', 'storage.key.delete', { key: k.name }) }) }]} />
                                                        </TableCell>
                                                    )}
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                )}
                                {can && (
                                    <form
                                        className={cn('p-5', keys.length > 0 && 'border-t')}
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            void s.call('op', 'storage.key.create', { name: keyName });
                                            setKeyName('');
                                        }}
                                    >
                                        <Fields cols="@xl:grid-cols-[minmax(0,1fr)_auto]">
                                            <Field label={t('New key')} htmlFor="st-key-new" hint={t('It reaches no bucket until a bucket allows it.')}>
                                                <Input id="st-key-new" className="font-mono" placeholder="partner-acme" autoComplete="off" spellCheck={false} value={keyName} onChange={(e) => setKeyName(e.target.value.toLowerCase())} />
                                            </Field>
                                            <FieldActions>
                                                <Button type="submit" variant="outline" disabled={!/^[a-z0-9][a-z0-9._-]{1,62}$/.test(keyName) || busy}>
                                                    <Plus /> {t('Create')}
                                                </Button>
                                            </FieldActions>
                                        </Fields>
                                    </form>
                                )}
                            </Section>
                            <Section title={<Title Icon={Globe}>{t('S3 address')}</Title>} description={t('The apps of this server use 127.0.0.1:3900. For another server, a phone app, a backup tool: an https address of your own.')} actions={<Badge variant={st.endpoint ? 'success' : 'muted'}>{st.endpoint ? t('Public') : t('This server only')}</Badge>}>
                                <div className="grid gap-4">
                                    <Details>
                                        <Detail label={t('Here')} mono>{`http://${st.s3_endpoint}`}</Detail>
                                        <Detail label={t('From outside')} mono>
                                            {st.endpoint ? `https://${st.endpoint}` : '—'}
                                        </Detail>
                                        <Detail label={t('Region')} mono>
                                            {st.region}
                                        </Detail>
                                        <Detail label={t('Since')}>{st.since ? ago(st.since) : '—'}</Detail>
                                    </Details>
                                    {can &&
                                        (st.endpoint ? (
                                            <div>
                                                <Button variant="outline" className="text-danger" disabled={busy} onClick={() => ask({ title: t('Keep S3 to this server only?'), body: t(':d stops answering: whatever reaches the buckets from outside is cut off.', { d: st.endpoint }), confirm: t('Keep it here'), danger: true, run: () => void s.call('op', 'storage.endpoint.off') })}>
                                                    {t('This server only')}
                                                </Button>
                                            </div>
                                        ) : (
                                            <Fields cols="@xl:grid-cols-[minmax(0,1fr)_auto]">
                                                <Field label={t('Its domain')} htmlFor="st-endpoint" hint={t('Point it to this server first: a certificate is made for it.')}>
                                                    <Input id="st-endpoint" className="font-mono" placeholder="s3.example.com" value={endpoint} onChange={(e) => setEndpoint(e.target.value.toLowerCase())} />
                                                </Field>
                                                <FieldActions>
                                                    <Button variant="outline" disabled={busy || !/^[a-z0-9.-]+\.[a-z]{2,}$/.test(endpoint)} onClick={() => void s.call('op', 'storage.endpoint', { domain: endpoint })}>
                                                        <Globe /> {t('Give it the address')}
                                                    </Button>
                                                </FieldActions>
                                            </Fields>
                                        ))}
                                    <Terminal title={t('A Laravel app’s .env')} lines={`FILESYSTEM_DISK=s3\nAWS_ENDPOINT=${st.endpoint ? `https://${st.endpoint}` : `http://${st.s3_endpoint}`}\nAWS_DEFAULT_REGION=${st.region}\nAWS_USE_PATH_STYLE_ENDPOINT=true\nAWS_BUCKET=<bucket>\nAWS_ACCESS_KEY_ID=<key>\nAWS_SECRET_ACCESS_KEY=<secret>`} />
                                </div>
                            </Section>
                            <p className="text-xs leading-relaxed text-muted-foreground">{tx('Moving the data elsewhere, reading a key’s secret again and uninstalling are root’s, at the shell: `sudo cipi storage export`, `key show <name> --secret`, `uninstall`.')}</p>
                        </>
                    )}
                    {open && <BucketDialog {...props} name={open} onClose={() => setOpen(null)} />}
                </div>
            )}
        </SixGate>
    );
}
