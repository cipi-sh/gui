import { ArchiveRestore, ExternalLink, GitBranch, LogIn, Package, Palette, RefreshCw } from 'lucide-react';
import { useState } from 'react';

import { Check } from '@/components/details';
import { Field } from '@/components/field';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Empty, Section, TableActions } from '@/components/page';
import { SixGate, SixSaid, SlotError, Tile, Title } from '@/components/six';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ago, bytes, dateTime } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import type { SectionProps } from './types';

type Item = { name: string; status: string; version: string; update: string; update_version: string };

/** Plugins or themes: each with its version and the one waiting; the ones ticked are updated together. */
function Items({ s, kind, rows, can }: SectionProps & { kind: 'plugins' | 'themes'; rows: Item[]; can: boolean }) {
    const waiting = rows.filter((row) => row.update === 'available');
    const [picked, setPicked] = useState<string[]>([]);
    const busy = Boolean(s.state.jobRunning);
    const title = kind === 'plugins' ? t('Plugins') : t('Themes');
    const Icon = kind === 'plugins' ? Package : Palette;

    return (
        <Section
            flush
            title={<Title Icon={Icon}>{title}</Title>}
            description={waiting.length > 0 ? tn(waiting.length, ':count update waits', ':count updates wait') : t('All up to date.')}
            actions={
                can &&
                waiting.length > 0 && (
                    <Button variant="outline" disabled={busy} onClick={() => void s.call('op', 'wp.update', { what: kind, ...(picked.length > 0 ? { only: picked } : {}) })}>
                        <RefreshCw /> {picked.length > 0 ? t('Update :count ticked', { count: picked.length }) : t('Update all')}
                    </Button>
                )
            }
        >
            {rows.length === 0 ? (
                <p className="p-5 text-sm text-muted-foreground">{t('None installed.')}</p>
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow>
                            {can && waiting.length > 0 && <TableHead className="w-0 pr-0" />}
                            <TableHead>{t('Name')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">{t('State')}</TableHead>
                            <TableHead className="text-right">{t('Version')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => {
                            const behind = row.update === 'available';

                            return (
                                <TableRow key={row.name}>
                                    {can && waiting.length > 0 && (
                                        <TableCell className="w-0 pr-0 align-top">
                                            {behind && <Checkbox className="mt-0.5" aria-label={t('Update :name', { name: row.name })} checked={picked.includes(row.name)} onCheckedChange={(on) => setPicked((now) => (on === true ? [...now, row.name] : now.filter((n) => n !== row.name)))} />}
                                        </TableCell>
                                    )}
                                    <TableCell className="align-top">
                                        <span className="font-mono text-[0.8125rem] leading-5 font-medium [overflow-wrap:anywhere]">{row.name}</span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground @xl:hidden">{row.status === 'active' ? t('active') : t('inactive')}</span>
                                    </TableCell>
                                    <TableCell className="hidden align-top @xl:table-cell">
                                        <Badge variant={row.status === 'active' ? 'success' : 'muted'}>{row.status === 'active' ? t('active') : row.status === 'parent' ? t('parent') : t('inactive')}</Badge>
                                    </TableCell>
                                    <TableCell className="text-right align-top text-sm leading-5 whitespace-nowrap num">
                                        {behind ? (
                                            <>
                                                <span className="text-muted-foreground">{row.version}</span> → <span className="font-medium text-warning">{row.update_version}</span>
                                            </>
                                        ) : (
                                            row.version
                                        )}
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            )}
        </Section>
    );
}

function Snapshots({ s, ask, can }: SectionProps & { can: boolean }) {
    const rows: Record<string, any>[] = Array.isArray(s.state.six.snapshots) ? s.state.six.snapshots : [];

    return (
        <Section flush title={<Title Icon={ArchiveRestore}>{t('Snapshots')}</Title>} description={t('Taken before every update: the database and the files it touched. The last five are kept.')}>
            <SlotError s={s} slot="snapshots" />
            {rows.length === 0 ? (
                <p className="p-5 text-sm text-muted-foreground">{t('None yet: the first is taken before the first update.')}</p>
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Taken')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">{t('Before')}</TableHead>
                            <TableHead className="hidden @2xl:table-cell">{t('Holds')}</TableHead>
                            {can && <TableHead className="text-right">{t('Actions')}</TableHead>}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((snap) => (
                            <TableRow key={snap.id}>
                                <TableCell className="align-top">
                                    <span className="block text-sm leading-5" title={dateTime(snap.at)}>
                                        {ago(snap.at)}
                                    </span>
                                    <span className="block font-mono text-xs text-muted-foreground">{snap.id}</span>
                                </TableCell>
                                <TableCell className="hidden align-top text-sm leading-5 @xl:table-cell">
                                    {t('the update of :what', { what: snap.what === 'all' ? t('everything') : snap.what })}
                                    <span className="block text-xs text-muted-foreground">{t('WordPress :v', { v: snap.version })}</span>
                                </TableCell>
                                <TableCell className="hidden align-top text-sm leading-5 @2xl:table-cell">
                                    {t('database :db, files :files', { db: bytes(snap.db_bytes), files: bytes(snap.files_bytes) })}
                                    <span className="block font-mono text-xs text-muted-foreground [overflow-wrap:anywhere]">{(snap.paths ?? []).join(' ')}</span>
                                </TableCell>
                                {can && (
                                    <TableCell className="align-top">
                                        <TableActions>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="-my-1.5"
                                            disabled={Boolean(s.state.jobRunning)}
                                            onClick={() =>
                                                ask({
                                                    title: t('Go back to the snapshot of :when?', { when: dateTime(snap.at) }),
                                                    body: t('The database and the files it holds are put back as they were — what was written to the database since is lost. The site is checked after.'),
                                                    confirm: t('Go back'),
                                                    danger: true,
                                                    run: () => void s.call('op', 'wp.rollback', { snapshot: snap.id }),
                                                })
                                            }
                                        >
                                            {t('Go back')}
                                        </Button>
                                        </TableActions>
                                    </TableCell>
                                )}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
        </Section>
    );
}

/** A way into wp-admin without a password: a link good once, for a minute. */
function Login({ s, can }: SectionProps & { can: boolean }) {
    const [open, setOpen] = useState(false);
    const [user, setUser] = useState('');

    if (!can) {
        return null;
    }

    return (
        <>
            <Button variant="outline" onClick={() => setOpen(true)}>
                <LogIn /> {t('Sign in to wp-admin')}
            </Button>
            {open && (
                <Modal title={t('Sign in to wp-admin')} subtitle={t('A link good once, for a minute, as an administrator: no password is asked or kept. Every one is noted in the audit trail.')} onClose={() => setOpen(false)}>
                    <ModalBody>
                        <Field label={t('As')} htmlFor="wp-user" hint={t('A user name or e-mail of the site. Empty: its first administrator.')}>
                            <Input id="wp-user" autoComplete="off" spellCheck={false} value={user} onChange={(e) => setUser(e.target.value)} />
                        </Field>
                    </ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => setOpen(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            onClick={() => {
                                setOpen(false);
                                void s.call('op', 'wp.login', user.trim() !== '' ? { user: user.trim() } : {});
                            }}
                        >
                            {t('Make the link')}
                        </Button>
                    </ModalFooter>
                </Modal>
            )}
        </>
    );
}

function WordpressBody(props: SectionProps) {
    const { s } = props;
    const st = s.state;
    const wp = st.six.wordpress;
    const can = Boolean(st.can?.edit);
    const canRun = can && Boolean(st.can?.run);
    const [update, setUpdate] = useState(false);
    const [snapshot, setSnapshot] = useState(true);

    if (wp.wordpress === false) {
        return (
            <div className="border bg-card">
                <Empty icon="info" title={t('This app does not run WordPress')}>
                    {tx('No `wp-load.php` where its pages are served from. When WordPress is put there — uploaded, or installed with WP-CLI — this tab shows its core, plugins and themes.')}
                </Empty>
            </div>
        );
    }
    if (wp.wp_cli === false) {
        return (
            <Notice type="warn" title={t('WP-CLI is not installed on this server')}>
                {tx('It reads and updates WordPress. It is installed once, for every app: `cipi package install wp-cli`, or from the server’s **Packages** section.')}
            </Notice>
        );
    }
    const managedByGit = wp.managed === 'git';
    const may = can && wp.can_update && !managedByGit;

    return (
        <div className="grid gap-4">
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <Tile label={t('WordPress')} value={wp.version ?? '—'} tone={wp.core_update ? 'warning' : undefined}>
                    {wp.core_update ? t(':v is out (:type)', { v: wp.core_update.version, type: wp.core_update.type ?? t('update') }) : t('The latest')}
                </Tile>
                <Tile label={t('Updates waiting')} value={wp.updates} tone={wp.updates > 0 ? 'warning' : 'success'}>
                    {t('core, plugins and themes')}
                </Tile>
                <Tile label={t('Plugins')} value={(wp.plugins ?? []).length}>
                    {t(':n active', { n: (wp.plugins ?? []).filter((p: Item) => p.status === 'active').length })}
                </Tile>
                <Tile label={t('Snapshots')} value={wp.snapshots}>
                    {t('to go back to')}
                </Tile>
            </div>
            <SixSaid s={s} />
            {managedByGit && (
                <Notice type="info" title={t('Its code comes from a repository')}>
                    {t('Core, plugins and themes are updated there and arrive with a deploy: an update made on the server would be undone by the next one. This tab shows what is behind.')}
                </Notice>
            )}
            <Section
                title={<Title Icon={RefreshCw}>{t('Core')}</Title>}
                description={t('WordPress itself: an update takes a snapshot first, and puts it back by itself if the site does not answer after.')}
                actions={
                    <>
                        {canRun && <Login {...props} can={canRun} />}
                        {may && wp.updates > 0 && (
                            <Button disabled={Boolean(st.jobRunning)} onClick={() => setUpdate(true)}>
                                <RefreshCw /> {t('Update everything')}
                            </Button>
                        )}
                    </>
                }
            >
                <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                    <p>
                        {wp.core_update ? tx('WordPress :v is installed; :new is out.', { v: <strong>{wp.version}</strong>, new: <strong>{wp.core_update.version}</strong> }) : tx('WordPress :v is installed: the latest.', { v: <strong>{wp.version}</strong> })}
                        {wp.site_url && (
                            <a className="ml-2 inline-flex items-center gap-1 text-muted-foreground underline-offset-4 hover:underline" href={wp.site_url} target="_blank" rel="noopener noreferrer">
                                {wp.site_url.replace(/^https?:\/\//, '')} <ExternalLink className="size-3" />
                            </a>
                        )}
                    </p>
                    {may && (
                        <span className="flex flex-wrap gap-2">
                            {wp.core_update && (
                                <Button variant="outline" disabled={Boolean(st.jobRunning)} onClick={() => void s.call('op', 'wp.update', { what: 'core' })}>
                                    {t('Update the core')}
                                </Button>
                            )}
                            <Button variant="outline" disabled={Boolean(st.jobRunning)} title={t('After a core update that asks for it')} onClick={() => void s.call('op', 'wp.update.db')}>
                                {t('Update the database')}
                            </Button>
                        </span>
                    )}
                </div>
                {managedByGit && (
                    <p className="mt-3 flex items-center gap-1.5 text-xs text-muted-foreground">
                        <GitBranch className="size-3.5" /> {t('Updated by a deploy')}
                    </p>
                )}
            </Section>
            <Items {...props} kind="plugins" rows={wp.plugins ?? []} can={may} />
            <Items {...props} kind="themes" rows={wp.themes ?? []} can={may} />
            <Snapshots {...props} can={may} />
            {update && (
                <Modal title={t('Update everything?')} subtitle={tn(wp.updates, ':count update: core, plugins and themes.', ':count updates: core, plugins and themes.')} onClose={() => setUpdate(false)}>
                    <ModalBody className="grid gap-3">
                        <p className="text-sm">{t('If the site does not answer after, it is put back by itself.')}</p>
                        <Check checked={snapshot} onCheckedChange={(on) => setSnapshot(on === true)}>
                            <span className="block font-medium">{t('Take a snapshot first')}</span>
                            <span className="block text-xs leading-relaxed text-muted-foreground">{t('The database and the files the update touches. Without it, there is nothing to go back to.')}</span>
                        </Check>
                    </ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => setUpdate(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            onClick={() => {
                                setUpdate(false);
                                void s.call('op', 'wp.update', { what: 'all', ...(snapshot ? {} : { no_snapshot: true }) });
                            }}
                        >
                            {t('Update')}
                        </Button>
                    </ModalFooter>
                </Modal>
            )}
        </div>
    );
}

/** App → WordPress: core, plugins and themes, updated with a snapshot first and back by itself when the site breaks. */
export function Wordpress(props: SectionProps) {
    return (
        <SixGate s={props.s} section="wordpress" feature="WordPress">
            {props.s.state.six?.wordpress && <WordpressBody {...props} />}
        </SixGate>
    );
}
