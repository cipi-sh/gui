import { Link } from '@inertiajs/react';
import { Check as CheckIcon, Cloud, Eye, EyeOff, KeyRound, Lock, MoreHorizontal, Pause, Pencil, Play, Plus, RefreshCw, Server, ShieldCheck, Signal, Trash2 } from 'lucide-react';

import { CheckTiles, Choices } from '@/components/choices';
import { NativeSelect } from '@/components/details';
import { Field, Fields, FormActions, Optional } from '@/components/field';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { accessOff, OnTheServer } from '@/components/on-the-server';
import { Empty, Section, Spinner } from '@/components/page';
import { Secret, SecretList } from '@/components/secret';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { usePoll } from '@/hooks/use-screen';
import { bind } from '@/lib/bind';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import type { SectionProps } from './types';

type Destination = { name: string; type: string; where: string; title: string; short: string; used: number };
type Profile = { name: string; state: string; enabled: boolean; running: boolean; takes: string; leftOut: string[]; buckets: string[]; when: string; cron: string; where: string[]; encrypted: boolean; keeps: string; last: string | null; failed: boolean; detail: string };

const STATE: Record<string, ['low' | 'muted' | 'medium' | 'high' | 'success' | 'outline', string]> = {
    running: ['low', 'Running'],
    disabled: ['muted', 'Disabled'],
    overdue: ['medium', 'Overdue'],
    failed: ['high', 'Failed'],
    ok: ['success', 'OK'],
    never: ['outline', 'No run yet'],
};
const DEST_ICON: Record<string, typeof Cloud> = { local: Server, sftp: Server, s3: Cloud };

/** The profiles that send their runs to a new destination too. */
function UseProfiles({ s }: SectionProps) {
    const profiles: { name: string; now: string }[] = s.data.tab.backups.useProfiles ?? [];
    if (profiles.length === 0) {
        return null;
    }

    return (
        <Field label={t('Send these profiles there too')} hint={tx('Ticked: the profiles that keep their runs on this server only. Any profile can be pointed here later, in its *Where*.')}>
            <CheckTiles
                label={t('Send these profiles there too')}
                cols="sm:grid-cols-2 lg:grid-cols-3"
                options={profiles.map((profile) => ({ value: profile.name, title: profile.name, text: t('now: :where', { where: profile.now }) }))}
                values={s.state.destUse ?? []}
                onChange={(values) => s.set('destUse', values)}
            />
        </Field>
    );
}

function S3Form({ s, ask }: SectionProps) {
    const st = s.state;
    const b = bind(s);
    const adding = st.s3Editing == null;
    const providers: { value: string; label: string; hint: string }[] = s.data.tab.backups.providers ?? [];
    const provider = providers.find((p) => p.value === st.s3Provider) ?? providers[providers.length - 1];
    const saving = s.isBusy('saveS3Destination');
    const kept = adding ? '' : t('unchanged — leave empty to keep it');

    return (
        <form
            className="grid gap-4 border bg-muted/40 p-4"
            onSubmit={(e) => {
                e.preventDefault();
                void s.call('saveS3Destination');
            }}
        >
            <p className="flex items-center gap-2 text-sm font-medium">
                <Cloud className="size-4 shrink-0 text-muted-foreground" /> {adding ? t('A new S3 bucket') : t('S3 destination :name', { name: st.s3Editing })}
            </p>
            <Fields cols={2}>
                <Field label={t('Provider')} htmlFor="s3-provider" hint={provider ? t(provider.hint) : undefined} className={cn(!adding && 'sm:col-span-2')}>
                    <NativeSelect id="s3-provider" value={st.s3Provider ?? 'aws'} onChange={(e) => s.set('s3Provider', e.target.value, true)}>
                        {providers.map((p) => (
                            <option key={p.value} value={p.value}>
                                {t(p.label)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                {adding && (
                    <Field label={t('Name')} htmlFor="s3-name" error={s.error('s3Name')} hint={tx('How profiles call it in *Where*.')}>
                        <Input id="s3-name" className="font-mono" placeholder="offsite" autoComplete="off" spellCheck={false} {...b.text('s3Name')} />
                    </Field>
                )}
                <Field label={t('Bucket')} htmlFor="s3-bucket" error={s.error('s3Bucket')}>
                    <Input id="s3-bucket" className="font-mono" placeholder="acme-backups" autoComplete="off" spellCheck={false} {...b.text('s3Bucket')} />
                </Field>
                <Field label={t('Region')} htmlFor="s3-region" error={s.error('s3Region')}>
                    <Input id="s3-region" className="font-mono" placeholder="eu-central-1" autoComplete="off" spellCheck={false} {...b.text('s3Region')} />
                </Field>
                <Field
                    label={
                        <>
                            {t('Endpoint')} <span className="font-normal text-muted-foreground">— {t('empty for AWS')}</span>
                        </>
                    }
                    htmlFor="s3-endpoint"
                    error={s.error('s3Endpoint')}
                    className="sm:col-span-2"
                >
                    <Input id="s3-endpoint" className="font-mono" placeholder="https://fsn1.your-objectstorage.com" autoComplete="off" spellCheck={false} {...b.text('s3Endpoint')} />
                </Field>
                <Field label={t('Access key ID')} htmlFor="s3-key" error={s.error('s3Key')}>
                    <Input id="s3-key" className="font-mono" placeholder={adding ? 'AKIA…' : kept} autoComplete="off" spellCheck={false} {...b.text('s3Key')} />
                </Field>
                <Field label={t('Secret access key')} htmlFor="s3-secret" error={s.error('s3Secret')}>
                    <Input id="s3-secret" type="password" className="font-mono" placeholder={kept} autoComplete="new-password" spellCheck={false} {...b.text('s3Secret')} />
                </Field>
            </Fields>
            {adding && <UseProfiles s={s} ask={ask} />}
            <p className="text-xs leading-relaxed text-muted-foreground">
                {tx('The server reaches the bucket with these keys **before** it saves anything: a wrong key changes nothing. The secret goes to the server once — on its standard input, never on a command line or in a log — and the panel does not keep it. Give Cipi a key limited to this bucket.')}
            </p>
            <FormActions>
                <Button type="submit" disabled={saving}>
                    {saving ? (
                        <>
                            <Spinner /> {t('Reaching the bucket…')}
                        </>
                    ) : (
                        <>
                            <CheckIcon /> {adding ? t('Add it') : t('Save')}
                        </>
                    )}
                </Button>
                <Button type="button" variant="outline" onClick={() => void s.call('closeS3Form')}>
                    {t('Cancel')}
                </Button>
            </FormActions>
        </form>
    );
}

function SftpForm({ s, ask }: SectionProps) {
    const st = s.state;
    const b = bind(s);
    const editing: string | null = st.sftpEditing ?? null;

    return (
        <form
            className="grid gap-4 border bg-muted/40 p-4"
            onSubmit={(e) => {
                e.preventDefault();
                void s.call('saveSftpDestination');
            }}
        >
            <div className="flex min-h-8 flex-wrap items-center justify-between gap-2">
                <p className="flex items-center gap-2 text-sm font-medium">
                    <Server className="size-4 shrink-0 text-muted-foreground" /> {editing ? t('SFTP destination :name', { name: editing }) : t('A new SFTP server')}
                </p>
                {!editing && (
                    <Button type="button" variant="outline" size="sm" onClick={() => void s.call('sftpPresetStorageBox')}>
                        Hetzner Storage Box
                    </Button>
                )}
            </div>
            <Fields cols="sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_6rem]">
                <Field label={t('Name')} htmlFor="sftp-name" error={s.error('sftpName')}>
                    <Input id="sftp-name" className="font-mono" placeholder="box" disabled={Boolean(editing)} autoComplete="off" spellCheck={false} {...b.text('sftpName')} />
                </Field>
                <Field label={t('Host')} htmlFor="sftp-host" error={s.error('sftpHost')}>
                    <Input id="sftp-host" className="font-mono" placeholder="u1234.your-storagebox.de" autoComplete="off" spellCheck={false} {...b.text('sftpHost')} />
                </Field>
                <Field label={t('Port')} htmlFor="sftp-port" error={s.error('sftpPort')}>
                    <Input id="sftp-port" className="font-mono" inputMode="numeric" placeholder="22" {...b.text('sftpPort')} />
                </Field>
            </Fields>
            <Fields cols="sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                <Field label={t('User')} htmlFor="sftp-user" error={s.error('sftpUser')}>
                    <Input id="sftp-user" className="font-mono" placeholder="u1234" autoComplete="off" spellCheck={false} {...b.text('sftpUser')} />
                </Field>
                <Field label={t('Folder on the remote')} htmlFor="sftp-path" error={s.error('sftpPath')}>
                    <Input id="sftp-path" className="font-mono" placeholder={t("cipi (empty: the login's home)")} autoComplete="off" spellCheck={false} {...b.text('sftpPath')} />
                </Field>
            </Fields>
            {!editing && <UseProfiles s={s} ask={ask} />}
            <p className="text-xs leading-relaxed text-muted-foreground">
                {tx('Cipi signs in with a key it makes for this destination — never with a password. Only SFTP is asked of the remote: a chrooted `internal-sftp` account works. Runs go to `<folder>/cipi/<profile>/<run>/`.')}
            </p>
            <FormActions>
                <Button type="submit" disabled={s.isBusy('saveSftpDestination')}>
                    <CheckIcon /> {editing ? t('Save') : t('Add it')}
                </Button>
                {editing && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => ask({ title: t('Make a new key for :name?', { name: editing }), body: t('The old one stops working here: install the new one on the remote.'), confirm: t('Save with a new key'), run: () => void s.call('saveSftpDestination', true) })}
                    >
                        <KeyRound /> {t('Save with a new key')}
                    </Button>
                )}
                <Button type="button" variant="outline" onClick={() => void s.call('closeSftpForm')}>
                    {t('Cancel')}
                </Button>
            </FormActions>
        </form>
    );
}

function Destinations({ s, ask }: SectionProps) {
    const st = s.state;
    const d = s.data.tab.backups;
    const can = s.data.canManage;
    const destinations: Destination[] = d.destinations ?? [];
    const added = d.sftpAdded;
    // Where archives go is the server's own to say: shown and tested here, changed at its shell.
    const edits = can && !accessOff(st);

    return (
        <Section
            title={t('Destinations')}
            description={tx(
                "Where archives go: this server, and as many **S3 buckets** (AWS, Hetzner, R2, any S3-compatible service) and **SFTP servers** (a VPS with a backup user, a Hetzner Storage Box) as you want, each with a name. A bucket's secret key is sent to the server once, on its standard input, and never kept by the panel; an SFTP server lets Cipi in with a key Cipi makes for it — no password.",
            )}
            actions={
                can && (
                    <>
                        {destinations.length > 1 && (
                            <Button variant="outline" onClick={() => void s.call('testBackupDestinations')} disabled={s.isBusy('testBackupDestinations')}>
                                <Signal /> {t('Test all')}
                            </Button>
                        )}
                        {edits && (
                            <>
                                <Button variant="outline" onClick={() => void s.call('openS3Form')}>
                                    <Cloud /> {t('Add an S3 bucket')}
                                </Button>
                                <Button variant="outline" onClick={() => void s.call('openSftpForm')}>
                                    <Server /> {t('Add an SFTP server')}
                                </Button>
                            </>
                        )}
                    </>
                )
            }
        >
            <div className="grid gap-4">
                {d.onlyLocal && <Notice type="warn">{t('Backups are only on this server: a copy here is lost with it. Add an S3 bucket or an SFTP server, and send the profiles there too.')}</Notice>}
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    {destinations.map((dest) => {
                        const DestIcon = DEST_ICON[dest.type] ?? Cloud;
                        const remove = (body: string) => ask({ title: t('Remove the destination :name?', { name: dest.name }), body, confirm: t('Remove'), danger: true, run: () => void s.call('deleteBackupDestination', dest.name) });
                        const test = (
                            <Button variant="ghost" size="sm" onClick={() => void s.call('testBackupDestination', dest.name)}>
                                <Signal /> {t('Test')}
                            </Button>
                        );

                        return (
                            <div key={dest.name} className="flex min-w-0 flex-col border p-3">
                                <p className="flex h-6 items-center gap-2 text-sm font-medium">
                                    <DestIcon className="size-4 shrink-0 text-muted-foreground" />
                                    <span className="truncate">{dest.name}</span>
                                    {dest.type === 'sftp' && <Badge variant="muted">SFTP</Badge>}
                                    {dest.type === 's3' && <Badge variant="muted">S3</Badge>}
                                </p>
                                <p className="mt-1 truncate font-mono text-xs text-muted-foreground" title={dest.title}>
                                    {dest.where}
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">{dest.used === 0 ? t('not used by a profile') : tn(dest.used, 'used by :count profile', 'used by :count profiles')}</p>
                                {/* What is done to a destination sits on the tile's last line, so the tiles of a row end alike. */}
                                {dest.type !== 'local' && (dest.type === 'sftp' || can) && (
                                    <div className="mt-auto -mb-1 -ml-2 flex flex-wrap items-center gap-1 pt-2">
                                        {dest.type === 'sftp' && (
                                            <Button variant="ghost" size="sm" onClick={() => void s.call('showSftpKey', dest.name)}>
                                                <KeyRound /> {t('Key')}
                                            </Button>
                                        )}
                                        {can && test}
                                        {edits && (
                                            <Button variant="ghost" size="sm" onClick={() => void s.call(dest.type === 's3' ? 'openS3Form' : 'openSftpForm', dest.name)}>
                                                <Pencil /> {t('Edit')}
                                            </Button>
                                        )}
                                        {edits && dest.used === 0 && (
                                            <Button
                                                variant="ghost"
                                                size="icon-sm"
                                                className="text-danger"
                                                aria-label={t('Remove :name', { name: dest.name })}
                                                onClick={() =>
                                                    remove(
                                                        dest.type === 's3'
                                                            ? t('The archives in the bucket stay there; Cipi stops pruning them, and its keys are deleted on this server.')
                                                            : t('The archives on it stay there; Cipi stops pruning them, and its key is deleted on this server.'),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        )}
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>

                {can && !edits && (
                    <OnTheServer command="sudo cipi backup destination add <name>">{tx('Whoever changes a destination can have the archives sent elsewhere, and this server keeps that for its own shell — `add`, `edit` and `remove`:')}</OnTheServer>
                )}
                {st.showSftpForm && edits && <SftpForm s={s} ask={ask} />}
                {st.showS3Form && edits && <S3Form s={s} ask={ask} />}

                {added && (
                    <div className="grid gap-3 border bg-muted/40 p-4">
                        <p className="flex items-center gap-2 text-sm font-medium">
                            <KeyRound className="size-4 shrink-0 text-muted-foreground" /> {t('The remote has to accept this key — :name', { name: added.name })}
                        </p>
                        <SecretList>
                            <Secret label={t('Public key')} value={added.publicKey} />
                        </SecretList>
                        {added.storageBox ? (
                            <p className="text-sm text-muted-foreground">{tx("A Hetzner Storage Box: save the key above as :file on your computer, then run — it asks the box's password once:", { file: <code>cipi-backup-{added.name || 'box'}.pub</code> })}</p>
                        ) : (
                            <p className="text-sm text-muted-foreground">{tx('On the remote, as :user:', { user: <code>{added.user || t('the backup user')}</code> })}</p>
                        )}
                        <SecretList>
                            <Secret label={t('Command')} value={added.command} />
                        </SecretList>
                        {added.storageBox && <p className="text-sm text-muted-foreground">{tx("Or in Hetzner's console: the Storage Box → SSH keys. Turn on *SSH support* for the box first.")}</p>}
                        <p className="text-sm text-muted-foreground">{tx("Then **Test** it, and choose it in a profile's *Where*.")}</p>
                    </div>
                )}
                {d.test && <Terminal lines={d.test.lines} title="cipi backup destination test" />}
            </div>
        </Section>
    );
}

/** What a profile is, in the five lines every column has: each on one line, so the columns read across. */
function ProfileHead({ s, ask, profile, running }: SectionProps & { profile: Profile; running: boolean }) {
    const can = s.data.canManage;
    const [tone, label] = STATE[profile.state] ?? STATE.never;
    const row = 'grid grid-cols-[3.75rem_minmax(0,1fr)] gap-x-2';
    const dt = 'text-muted-foreground';
    const dd = 'truncate text-foreground';

    return (
        <div className="grid w-44 gap-2 py-1 text-left font-normal @xl:w-52">
            <div className="flex items-center justify-between gap-2">
                <span className="truncate font-mono text-sm font-semibold text-foreground">{profile.name}</span>
                <Badge variant={tone}>
                    {profile.state === 'running' && <Spinner className="size-3" />}
                    {t(label)}
                </Badge>
            </div>
            <dl className="grid gap-0.5 text-xs leading-5">
                <div className={row}>
                    <dt className={dt}>{t('Takes')}</dt>
                    <dd
                        className={dd}
                        title={[profile.leftOut.length > 0 ? t('Left out of the app archives: :paths', { paths: profile.leftOut.join(', ') }) : '', profile.buckets.length > 0 ? t('Buckets: :buckets', { buckets: profile.buckets.join(', ') }) : ''].filter(Boolean).join(' · ') || undefined}
                    >
                        {t(profile.takes)}
                        {profile.leftOut.length > 0 && <span className="text-muted-foreground"> · {tn(profile.leftOut.length, ':count path left out', ':count paths left out')}</span>}
                        {profile.takes !== 'buckets' && profile.buckets.length > 0 && <span className="text-muted-foreground"> · {tn(profile.buckets.length, '+:count bucket', '+:count buckets')}</span>}
                    </dd>
                </div>
                <div className={row}>
                    <dt className={dt}>{t('When')}</dt>
                    <dd className={cn(dd, profile.when === profile.cron && 'font-mono')} title={profile.cron}>
                        {profile.when}
                    </dd>
                </div>
                <div className={row}>
                    <dt className={dt}>{t('Where')}</dt>
                    <dd className={cn(dd, 'flex items-center gap-1')} title={profile.where.join(', ')}>
                        <span className="truncate">{profile.where.join(', ') || '—'}</span>
                        {profile.encrypted && (
                            <>
                                <Lock className="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span className="sr-only">{t('encrypted')}</span>
                            </>
                        )}
                    </dd>
                </div>
                <div className={row}>
                    <dt className={dt}>{t('Keeps')}</dt>
                    <dd className={dd}>{profile.keeps}</dd>
                </div>
                <div className={row}>
                    <dt className={dt}>{t('Last run')}</dt>
                    <dd className={dd} title={profile.detail}>
                        {profile.last ?? t('never')}
                        {profile.last !== null && profile.failed && <span className="text-danger"> — {profile.detail || t('failed')}</span>}
                    </dd>
                </div>
            </dl>
            {can && (
                <div className="-ml-2 flex items-center gap-1">
                    <Button variant="ghost" size="sm" disabled={profile.running} title={t('Start a run of this profile now')} onClick={() => void s.call('runBackup', profile.name)}>
                        <Play /> {t('Run')}
                    </Button>
                    <Button variant="ghost" size="sm" onClick={() => void s.call('openBackupForm', profile.name)}>
                        <Pencil /> {t('Edit')}
                    </Button>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="ghost" size="icon-sm" aria-label={t('More actions for profile :name', { name: profile.name })}>
                                <MoreHorizontal />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start">
                            <DropdownMenuItem disabled={running} onSelect={() => void s.call('verifyBackup', profile.name)}>
                                <ShieldCheck /> {t('Verify the newest run')}
                            </DropdownMenuItem>
                            {profile.enabled ? (
                                <DropdownMenuItem
                                    onSelect={() => ask({ title: t('Disable profile :name?', { name: profile.name }), body: t('It leaves the schedule; its archives stay.'), confirm: t('Disable'), run: () => void s.call('toggleBackupProfile', profile.name, false) })}
                                >
                                    <Pause /> {t('Disable')}
                                </DropdownMenuItem>
                            ) : (
                                <DropdownMenuItem onSelect={() => void s.call('toggleBackupProfile', profile.name, true)}>
                                    <Play /> {t('Enable')}
                                </DropdownMenuItem>
                            )}
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                variant="destructive"
                                onSelect={() =>
                                    ask({
                                        title: t('Remove profile :name?', { name: profile.name }),
                                        body: t('Its archives stay on every destination; what it covered is no longer backed up by it.'),
                                        confirm: t('Remove profile'),
                                        danger: true,
                                        run: () => void s.call('deleteBackupProfile', profile.name),
                                    })
                                }
                            >
                                <Trash2 /> {t('Remove profile')}
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            )}
        </div>
    );
}

/** A mark where the profile takes it: read as yes or no by a screen reader. */
function Mark({ on, title }: { on: boolean; title: string }) {
    return on ? (
        <>
            <CheckIcon className="size-4 text-signal" aria-hidden="true" />
            <span className="sr-only" title={title}>
                {t('yes')}
            </span>
        </>
    ) : (
        <>
            <span aria-hidden="true" className="text-muted-foreground/50">
                ·
            </span>
            <span className="sr-only">{t('no')}</span>
        </>
    );
}

function Matrix({ s, ask }: SectionProps) {
    const d = s.data.tab.backups;
    const can = s.data.canManage;
    const profiles: Profile[] = d.profiles ?? [];
    const apps: any[] = d.apps ?? [];
    const databases: any[] = d.databases ?? [];
    // The names stay in sight while the profiles scroll under them.
    // On a phone the names take what they need and no more — a long one wraps — so one whole profile is in sight beside them.
    const name = 'sticky left-0 z-10 w-36 min-w-36 border-r bg-card py-2.5 pr-3 pl-5 text-left text-sm font-normal whitespace-normal [overflow-wrap:anywhere] @xl:w-56 @xl:min-w-44 @xl:pr-4';
    const cell = 'border-r px-4 py-2.5 last:border-r-0';
    const group = 'sticky left-0 bg-muted/60 px-5 py-1.5 text-left text-xs font-medium tracking-wide text-muted-foreground uppercase';
    const bare = <Badge variant="medium">{t('not backed up')}</Badge>;

    return (
        <Section
            title={t('What is backed up, by which profile')}
            description={t("A column per profile: what it takes, how often, where it goes and how its last run went. A mark where a profile takes that app's files or that database.")}
            actions={
                can && (
                    <>
                        {profiles.length > 1 && (
                            <Button
                                variant="outline"
                                disabled={d.running}
                                onClick={() => ask({ title: t('Run every enabled profile now?'), body: t('Each starts on the server and carries on by itself.'), confirm: t('Run all'), run: () => void s.call('runBackup', '') })}
                            >
                                <Play /> {t('Run all')}
                            </Button>
                        )}
                        <Button onClick={() => void s.call('openBackupForm', '')}>
                            <Plus /> {t('New profile')}
                        </Button>
                    </>
                )
            }
            className="[&>div:last-child]:p-0"
        >
            {profiles.length === 0 ? (
                <Empty
                    icon="cloud"
                    title={t('No backup profile yet')}
                    actions={
                        can && (
                            <Button onClick={() => void s.call('openBackupForm', '')}>
                                <Plus /> {t('Create the first profile')}
                            </Button>
                        )
                    }
                >
                    {t('A profile says what is taken, how often, where it goes and how long it is kept.')}
                </Empty>
            ) : (
                <div data-scrolls className="scrollbar-thin overflow-x-auto">
                    <table className="w-max min-w-full border-collapse text-sm">
                        <thead>
                            <tr className="border-b align-top">
                                <th className={name}>
                                    <span className="sr-only">{t('What')}</span>
                                </th>
                                {profiles.map((profile) => (
                                    <th key={profile.name} className={cn(cell, 'py-3')}>
                                        <ProfileHead s={s} ask={ask} profile={profile} running={Boolean(d.running)} />
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            <tr className="border-b">
                                <th colSpan={profiles.length + 1} className="bg-muted/60 p-0">
                                    <div className={cn(group, 'w-fit bg-transparent')}>{t('Apps — files (:n)', { n: apps.length })}</div>
                                </th>
                            </tr>
                            {apps.length === 0 && (
                                <tr className="border-b">
                                    <td colSpan={profiles.length + 1} className="px-5 py-2.5 text-sm text-muted-foreground">
                                        {t('No apps on this server.')}
                                    </td>
                                </tr>
                            )}
                            {apps.map((app) => (
                                <tr key={app.name} className="border-b">
                                    <th scope="row" className={name}>
                                        <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <Link href={app.url} className="font-medium hover:underline">
                                                {app.name}
                                            </Link>
                                            {app.bare && bare}
                                        </span>
                                    </th>
                                    {profiles.map((profile, i) => (
                                        <td key={profile.name} className={cell}>
                                            <Mark on={Boolean(app.by[i])} title={`${profile.name} → ${app.name}`} />
                                        </td>
                                    ))}
                                </tr>
                            ))}
                            <tr className="border-b">
                                <th colSpan={profiles.length + 1} className="bg-muted/60 p-0">
                                    <div className={cn(group, 'w-fit bg-transparent')}>{t('Databases (:n)', { n: databases.length })}</div>
                                </th>
                            </tr>
                            {databases.length === 0 && (
                                <tr>
                                    <td colSpan={profiles.length + 1} className="px-5 py-2.5 text-sm text-muted-foreground">
                                        {t('No databases on this server.')}
                                    </td>
                                </tr>
                            )}
                            {databases.map((db) => (
                                <tr key={db.key} className="border-b last:border-b-0">
                                    <th scope="row" className={name}>
                                        <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <span className="font-mono text-[0.8125rem] font-medium">{db.name}</span>
                                            <span className="text-xs text-muted-foreground">{db.engine}</span>
                                            {db.bare && bare}
                                        </span>
                                    </th>
                                    {profiles.map((profile, i) => (
                                        <td key={profile.name} className={cell}>
                                            <Mark on={Boolean(db.by[i])} title={`${profile.name} → ${db.name}`} />
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </Section>
    );
}

function StoredRuns({ s, ask }: SectionProps) {
    const d = s.data.tab.backups;
    const can = s.data.canManage;
    const runs: { profile: string; count: number; runs: { run: string; destinations: string }[] }[] | null = d.runs;

    return (
        <Section
            title={t('Stored runs')}
            description={tx(
                "What each destination holds right now. Each profile's retention is applied after its runs; **Apply the retention** does it now, for every profile — **Preview** first lists what it would delete. Downloading or restoring a run is done on the server: `sudo cipi backup fetch <profile> <run>`.",
            )}
            actions={
                <>
                    {can && (
                        <>
                            <Button variant="outline" disabled={d.running} onClick={() => void s.call('pruneBackups', true)}>
                                <Eye /> {t('Preview the retention')}
                            </Button>
                            <Button
                                variant="outline"
                                className="text-danger"
                                disabled={d.running}
                                onClick={() =>
                                    ask({
                                        title: t("Apply every profile's retention now?"),
                                        body: t('The runs it no longer wants are deleted from every destination.'),
                                        confirm: t('Apply the retention'),
                                        danger: true,
                                        run: () => void s.call('pruneBackups', false),
                                    })
                                }
                            >
                                <Trash2 /> {t('Apply the retention')}
                            </Button>
                        </>
                    )}
                    <Button variant="outline" onClick={() => void s.call('loadBackupRuns')} disabled={s.isBusy('loadBackupRuns')}>
                        <RefreshCw className={cn(s.isBusy('loadBackupRuns') && 'animate-spin')} /> {runs === null ? t('List stored runs') : t('List again')}
                    </Button>
                </>
            }
        >
            {runs === null ? (
                <p className="text-sm text-muted-foreground">{t('Not listed yet: it asks every bucket, which takes a few seconds.')}</p>
            ) : (
                <div className="grid gap-4">
                    {(d.runErrors as string[]).map((error) => (
                        <Notice key={error} type="warn">
                            {tServer(error)}
                        </Notice>
                    ))}
                    <div className="grid gap-x-6 gap-y-4 sm:grid-cols-2 xl:grid-cols-3">
                        {runs.map((group) => (
                            <div key={group.profile} className="min-w-0">
                                <p className="mb-1.5 text-sm font-medium">
                                    <span className="font-mono">{group.profile}</span> <span className="font-normal text-muted-foreground">· {tn(group.count, ':count run', ':count runs')}</span>
                                </p>
                                {group.count > 0 ? (
                                    <>
                                        <ul className="divide-y border-y text-xs">
                                            {group.runs.map((run) => (
                                                <li key={run.run} className="flex items-baseline justify-between gap-3 py-1.5">
                                                    <span className="font-mono whitespace-nowrap">{run.run}</span>
                                                    <span className="truncate text-muted-foreground" title={run.destinations}>
                                                        {run.destinations}
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                        {group.count > 12 && <p className="mt-1.5 text-xs text-muted-foreground">{t('and :n older', { n: group.count - 12 })}</p>}
                                    </>
                                ) : (
                                    <p className="text-xs text-muted-foreground">{t('No run stored yet.')}</p>
                                )}
                            </div>
                        ))}
                    </div>
                </div>
            )}
        </Section>
    );
}

function EncryptionKey({ s, ask }: SectionProps) {
    const d = s.data.tab.backups;
    const can = s.data.canManage;
    const shown: string | null = s.state.backupKeyShown ?? null;

    return (
        <Section
            title={t('Encryption key')}
            description={tx(
                'The archives of a profile with *Encrypt* are encrypted on this server (AES-256) before they leave it, so a bucket or a remote never holds readable data. The key lives only here: **keep a copy off the server** — without it nobody can read those archives, not Cipi, not you.',
            )}
            actions={
                can && (
                    <>
                        {shown === null && accessOff(s.state) ? null : shown === null ? (
                            <Button variant="outline" onClick={() => ask({ title: t('Show the backup encryption key?'), body: t('The server logs it and notifies its owner.'), confirm: t('Show the key'), run: () => void s.call('showBackupKey') })}>
                                <KeyRound /> {t('Show the key')}
                            </Button>
                        ) : (
                            <Button variant="outline" onClick={() => void s.call('hideBackupKey')}>
                                <EyeOff /> {t('Hide')}
                            </Button>
                        )}
                        {d.keyOnServer && (
                            <Button
                                variant="outline"
                                className="text-danger"
                                onClick={() =>
                                    ask({
                                        title: t('Make a new encryption key?'),
                                        body: t('The runs to come use it. The archives already made are not encrypted again: they need the old key, which stays on the server — keep both.'),
                                        confirm: t('Make a new key'),
                                        danger: true,
                                        run: () => void s.call('rotateBackupKey'),
                                    })
                                }
                            >
                                <RefreshCw /> {t('Rotate')}
                            </Button>
                        )}
                    </>
                )
            }
        >
            {shown !== null ? (
                <div className="grid gap-3">
                    <SecretList>
                        <Secret label={t('Backup encryption key')} value={shown} />
                    </SecretList>
                    <p className="text-xs leading-relaxed text-muted-foreground">{tx('Save it in a password manager, then Hide. To read an archive elsewhere: `openssl enc -d -aes-256-cbc -pbkdf2 -pass file:key.txt -in archive.enc -out archive`.')}</p>
                </div>
            ) : can && accessOff(s.state) ? (
                <OnTheServer command="sudo cipi backup key show">{t('The key reads every encrypted archive, and this server shows it at its own shell only:')}</OnTheServer>
            ) : d.keyOnServer ? (
                <p className="text-sm text-muted-foreground">{tx('A key is on this server. After a rotation the old keys stay next to it (`.backup_key.<date>`), for the runs made with them.')}</p>
            ) : (
                <p className="text-sm text-muted-foreground">{tx('No key yet: it is made on the first encrypted run — or now, with **Show the key**.')}</p>
            )}
        </Section>
    );
}

function ProfileForm({ s }: SectionProps) {
    const st = s.state;
    const d = s.data.tab.backups;
    const b = bind(s);
    const editing: string | null = st.backupEditing ?? null;
    const destinations: Destination[] = d.destinations ?? [];

    return (
        <Modal title={editing ? t('Edit profile :name', { name: editing }) : t('New backup profile')} size="lg" persistent onClose={() => void s.call('closeBackupForm')}>
            <form
                className="flex min-h-0 flex-1 flex-col"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('saveBackupProfile');
                }}
            >
                <ModalBody className="grid gap-4">
                    {!editing && (
                        <Field label={t('Name')} htmlFor="bp-name" error={s.error('bpName')}>
                            <Input id="bp-name" className="font-mono" placeholder="nightly" autoComplete="off" autoFocus {...b.text('bpName')} />
                        </Field>
                    )}
                    <Field label={t('What it takes')}>
                        <Choices
                            label={t('What it takes')}
                            cols={d.buckets ? 'sm:grid-cols-2' : 'sm:grid-cols-3'}
                            options={[
                                { value: 'all', title: t('Files and databases'), text: d.buckets ? t('Everything a restore needs — and the buckets you name') : t('Everything a restore needs') },
                                { value: 'files', title: t('Files only'), text: t('shared/ of Laravel apps, htdocs/ of custom ones') },
                                { value: 'db', title: t('Databases only'), text: t('Cheap enough to run often') },
                                ...(d.buckets ? [{ value: 'storage', title: t('Buckets only'), text: t('The buckets of Cipi Storage: objects and settings') }] : []),
                            ]}
                            value={st.bpScope ?? 'all'}
                            onChange={(scope) => s.set('bpScope', scope, true)}
                        />
                    </Field>
                    {st.bpScope !== 'db' && st.bpScope !== 'storage' && (
                        <Fields cols={2}>
                            <Field label={t('Apps')} htmlFor="bp-apps" error={s.error('bpApps')} hint={tx('Names or globs, comma-separated. `*` is every app, also the ones created later.')}>
                                <Input id="bp-apps" className="font-mono" placeholder="*" {...b.text('bpApps')} />
                            </Field>
                            <Field
                                label={
                                    <>
                                        {t('Paths to leave out')} <Optional />
                                    </>
                                }
                                htmlFor="bp-expaths"
                                error={s.error('bpExcludePaths')}
                                hint={tx('Relative to the app, comma-separated; `shop:storage/app/uploads` for some apps only. A large uploads folder is better kept with rsync.')}
                            >
                                <Input id="bp-expaths" className="font-mono" placeholder="storage/app/uploads, *.mp4" {...b.text('bpExcludePaths')} />
                            </Field>
                        </Fields>
                    )}
                    {st.bpScope !== 'files' && st.bpScope !== 'storage' && (
                        <Fields cols={2}>
                            <Field label={t('Databases')} htmlFor="bp-dbs" error={s.error('bpDatabases')} hint={tx('Names or globs: `shop, tenant_*`. `*` is every database.')}>
                                <Input id="bp-dbs" className="font-mono" placeholder="*" {...b.text('bpDatabases')} />
                            </Field>
                            <Field
                                label={
                                    <>
                                        {t('Databases to leave out')} <Optional />
                                    </>
                                }
                                htmlFor="bp-exdbs"
                                error={s.error('bpExcludeDatabases')}
                            >
                                <Input id="bp-exdbs" className="font-mono" placeholder="tmp_*" {...b.text('bpExcludeDatabases')} />
                            </Field>
                            <Field
                                label={
                                    <>
                                        {t('Tables to leave out')} <Optional />
                                    </>
                                }
                                htmlFor="bp-extbl"
                                error={s.error('bpExcludeTables')}
                                className="sm:col-span-2"
                            >
                                <Input id="bp-extbl" className="font-mono" placeholder="*.jobs, *.telescope_*" {...b.text('bpExcludeTables')} />
                            </Field>
                        </Fields>
                    )}
                    {d.buckets && (st.bpScope === 'all' || st.bpScope === 'storage') && (
                        <Field
                            label={
                                <>
                                    {t('Buckets')} {st.bpScope === 'all' && <Optional />}
                                </>
                            }
                            htmlFor="bp-buckets"
                            error={s.error('bpBuckets')}
                            hint={tx('The buckets of Cipi Storage to keep: names or globs, comma-separated; `*` is every bucket. None until named — a bucket can be many times the size of everything else.')}
                        >
                            <Input id="bp-buckets" className="font-mono" placeholder={st.bpScope === 'storage' ? '*' : 'media, docs-*'} autoComplete="off" spellCheck={false} {...b.text('bpBuckets')} />
                        </Field>
                    )}
                    <Fields cols={2}>
                        <Field label={t('When')} htmlFor="bp-schedule">
                            <NativeSelect id="bp-schedule" value={st.bpSchedule ?? 'every'} onChange={(e) => s.set('bpSchedule', e.target.value, true)}>
                                <option value="every">{t('At a regular interval')}</option>
                                <option value="cron">{t('A cron expression')}</option>
                            </NativeSelect>
                        </Field>
                        {st.bpSchedule === 'cron' ? (
                            <Field label={t('Cron expression')} htmlFor="bp-cron" error={s.error('bpCron')} hint={t("Five fields, the server's time: minute hour day month weekday.")}>
                                <Input id="bp-cron" className="font-mono" placeholder="0 2 * * *" {...b.text('bpCron')} />
                            </Field>
                        ) : (
                            <Field label={t('Interval')} htmlFor="bp-every" error={s.error('bpEvery')}>
                                <NativeSelect id="bp-every" value={st.bpEvery ?? ''} onChange={(e) => s.set('bpEvery', e.target.value)}>
                                    {(d.every as { value: string; label: string }[]).map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {t(option.label)}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        )}
                    </Fields>
                    <Field label={t('Where it goes')} error={s.error('bpDestinations')} hint={t('A copy on the server alone is lost with the server: add a bucket for anything you cannot afford to lose.')}>
                        <CheckTiles
                            label={t('Where it goes')}
                            cols="sm:grid-cols-2"
                            options={destinations.map((dest) => ({ value: dest.name, title: dest.name, text: dest.type === 'local' ? t('On this server') : dest.short }))}
                            values={st.bpDestinations ?? []}
                            onChange={(values) => s.set('bpDestinations', values)}
                        />
                    </Field>
                    <div className="grid gap-1.5">
                        <p className="text-sm leading-[1.2] font-medium">{t('How long it is kept')}</p>
                        <Fields cols="grid-cols-3">
                            <Field label={t('The last N runs')} htmlFor="bp-keep" error={s.error('bpKeep')}>
                                <Input id="bp-keep" type="number" min={0} {...b.text('bpKeep')} />
                            </Field>
                            <Field label={t('Days')} htmlFor="bp-days" error={s.error('bpKeepDays')}>
                                <Input id="bp-days" type="number" min={0} {...b.text('bpKeepDays')} />
                            </Field>
                            <Field label={t('Weeks')} htmlFor="bp-weeks" error={s.error('bpKeepWeeks')}>
                                <Input id="bp-weeks" type="number" min={0} {...b.text('bpKeepWeeks')} />
                            </Field>
                        </Fields>
                        <p className="text-xs leading-relaxed text-muted-foreground">{t('0 turns a rule off; at least one must be set. A run is kept while any rule still wants it.')}</p>
                    </div>
                    <label className="flex cursor-pointer items-start gap-2.5 border p-3">
                        <Checkbox className="mt-0.5" checked={Boolean(st.bpEncrypt)} onCheckedChange={(on) => s.set('bpEncrypt', on === true)} />
                        <span>
                            <span className="block text-sm leading-5 font-medium">{t('Encrypt the archives')}</span>
                            <span className="block text-xs leading-relaxed text-muted-foreground">
                                {tx('AES-256 before they leave the server. The key is created on the server on first use: save it elsewhere (*Encryption key* on this tab, or `sudo cipi backup key show`) — without it the archives cannot be read.')}
                            </span>
                        </span>
                    </label>
                </ModalBody>
                <ModalFooter>
                    <Button type="button" variant="outline" onClick={() => void s.call('closeBackupForm')}>
                        {t('Cancel')}
                    </Button>
                    <Button type="submit" disabled={s.isBusy('saveBackupProfile')}>
                        {editing ? t('Save profile') : t('Create profile')}
                    </Button>
                </ModalFooter>
            </form>
        </Modal>
    );
}

/** Server → Backups: `cipi backup` as a matrix — a column per profile, a row per app and per database. */
export function Backups(props: SectionProps) {
    const { s } = props;
    const d = s.data.tab.backups;
    const can = s.data.canManage;

    usePoll(() => void s.call('refreshBackups'), 10000, Boolean(d?.running));

    if (!d) {
        return null;
    }
    if (!d.configured) {
        const file = <code>{d.configFile}</code>;

        return (
            <div className="grid gap-4">
                <div className="border bg-card">
                    <Empty
                        icon="cloud"
                        title={t('Backups are not configured on this server')}
                        actions={
                            <>
                                {can && (
                                    <Button onClick={() => void s.call('setUpBackups')} disabled={s.isBusy('setUpBackups')}>
                                        <Cloud /> {t('Set up backups')}
                                    </Button>
                                )}
                                <Button variant="outline" onClick={() => void s.call('refresh')} disabled={s.isBusy('refresh')}>
                                    <RefreshCw /> {t('Check again')}
                                </Button>
                            </>
                        }
                    >
                        {tx('They start here: a nightly profile takes every app and every database and keeps them on this server. Then add an **S3 bucket** and/or an **SFTP server** — a copy only on this server is lost with it.')}
                    </Empty>
                </div>
                <div className="grid gap-2 border bg-card p-5 text-sm leading-relaxed text-muted-foreground">
                    <p>
                        {d.host
                            ? tx('This is the answer of `sudo cipi backup status --json` on :host: it found no :file, the file the setup writes — here or with `sudo cipi backup configure` on the server.', { host: <code>{d.host}</code>, file })
                            : tx('This is the answer of `sudo cipi backup status --json`: it found no :file, the file the setup writes — here or with `sudo cipi backup configure` on the server.', { file })}
                    </p>
                    <p>
                        {tx('Already configured? Check that this is the server you configured, then compare there: :ls and `sudo -u www-data sudo -n /usr/local/bin/cipi backup status --json` — the second is exactly what the panel runs.', {
                            ls: <code>ls -l {d.configFile}</code>,
                        })}
                    </p>
                </div>
            </div>
        );
    }

    const apps: string[] = d.uncovered?.apps ?? [];
    const dbs: string[] = d.uncovered?.databases ?? [];
    const some = (list: string[]) => `${list.slice(0, 6).join(', ')}${list.length > 6 ? '…' : ''}`;
    const left = [apps.length > 0 ? `${tn(apps.length, ':count app', ':count apps')} (${some(apps)})` : '', dbs.length > 0 ? `${tn(dbs.length, ':count database', ':count databases')} (${some(dbs)})` : ''].filter(Boolean).join(` ${t('and')} `);

    return (
        <div className="grid gap-4">
            {left !== '' && (
                <Notice type="warn" title={t('Not in any enabled profile')}>
                    {apps.length + dbs.length === 1 ? t(':what is not backed up. The row is marked below.', { what: left }) : t(':what are not backed up. The rows are marked below.', { what: left })}
                </Notice>
            )}
            <Destinations {...props} />
            <Matrix {...props} />
            {(d.profiles ?? []).length > 0 && <StoredRuns {...props} />}
            <EncryptionKey {...props} />
            {s.state.showBackupForm && <ProfileForm {...props} />}
        </div>
    );
}
