import { Link } from '@inertiajs/react';
import { ExternalLink, Pencil, Play, Plus, Puzzle, Trash2 } from 'lucide-react';

import { useConfirm } from '@/components/confirm';
import { Check, NativeSelect } from '@/components/details';
import { Field, FormActions, Optional } from '@/components/field';
import { Icon } from '@/components/icon';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { PageHeader, Section, Spinner, TableActions } from '@/components/page';
import { SectionLayout, type SectionNavData } from '@/components/section-nav';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { MountScreen, useScreen, type Screen } from '@/hooks/use-screen';
import AppLayout from '@/layouts/app-layout';
import { t, tn, tServer } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { ScreenPayload } from '@/types';

type Entry = { key: string; label: string; icon: string; count: number; blurb: string };
type FieldDef = { name: string; label: string; type: string; secret: boolean; required: boolean; placeholder: string | null; help: string | null; options: { value: string; label: string }[] };
type Definition = { key: string; label: string; short: string; description: string; instructions: string[]; docs: string; fields: FieldDef[]; url: string };
type Account = { uuid: string; name: string; status: string; checked: string | null; url: string };
type ChildState = { managing: string | null; editing: string | null; accountName: string; credentials: Record<string, string | boolean> };
type ChildData = { title: string; groups: { category: string; label: string; entries: Entry[] }[]; definition: Definition | null; accounts: Account[] };
type C = Screen<ChildState, ChildData>;

/** One field of a connector's form, as the connector describes it. A secret already stored is never shown: left empty, it is kept. */
function CredentialField({ s, field, replacing }: { s: C; field: FieldDef; replacing: boolean }) {
    const id = `conn-${field.name}`;
    const path = `credentials.${field.name}`;
    const value = s.state.credentials?.[field.name];
    const label = (
        <>
            {t(field.label)} {!field.required && <Optional />}
        </>
    );
    const common = { label, htmlFor: id, error: s.error(path), hint: field.help ? t(field.help) : undefined };

    if (field.type === 'checkbox') {
        return (
            <Field {...common} htmlFor={undefined}>
                <Check id={id} checked={value === true} onCheckedChange={(on) => s.set(path, on === true)}>
                    {t('Yes')}
                </Check>
            </Field>
        );
    }
    if (field.type === 'select') {
        return (
            <Field {...common}>
                <NativeSelect id={id} value={String(value ?? '')} onChange={(e) => s.set(path, e.target.value)}>
                    {field.options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {t(option.label)}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
        );
    }
    if (field.type === 'textarea') {
        return (
            <Field {...common}>
                <Textarea
                    id={id}
                    rows={5}
                    className="font-mono text-[0.8125rem]"
                    autoComplete="off"
                    value={String(value ?? '')}
                    onChange={(e) => s.set(path, e.target.value)}
                    placeholder={field.secret && replacing ? t('Unchanged — paste a new one to replace it') : (field.placeholder ?? undefined)}
                />
            </Field>
        );
    }

    return (
        <Field {...common}>
            <Input
                id={id}
                type={field.secret ? 'password' : 'text'}
                autoComplete={field.secret ? 'new-password' : 'off'}
                value={String(value ?? '')}
                onChange={(e) => s.set(path, e.target.value)}
                placeholder={field.secret && replacing ? t('Unchanged') : (field.placeholder ?? undefined)}
            />
        </Field>
    );
}

function ConnectorDialog({ s, definition }: { s: C; definition: Definition }) {
    const st = s.state;
    const accounts = s.data.accounts;
    const { dialog, ask } = useConfirm();

    return (
        <Modal title={definition.label} subtitle={t(definition.description)} size="lg" persistent onClose={() => void s.call('close')}>
            <ModalBody className="grid gap-5">
                {accounts.length > 0 && (
                    <div className="grid gap-3">
                        <div className="border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Account')}</TableHead>
                                        <TableHead className="hidden @xl:table-cell">{t('Status')}</TableHead>
                                        <TableHead className="hidden @xl:table-cell">{t('Checked')}</TableHead>
                                        <TableHead className="text-right">{t('Actions')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {accounts.map((account) => (
                                        <TableRow key={account.uuid}>
                                            <TableCell>
                                                <p className="text-sm font-medium">{account.name}</p>
                                                <p className="text-xs text-muted-foreground @xl:hidden">
                                                    {account.status || '—'}
                                                    {account.checked ? ` · ${account.checked}` : ''}
                                                </p>
                                            </TableCell>
                                            <TableCell className="hidden max-w-56 text-sm text-muted-foreground @xl:table-cell">{account.status || '—'}</TableCell>
                                            <TableCell className="hidden text-sm whitespace-nowrap text-muted-foreground @xl:table-cell">{account.checked ?? '—'}</TableCell>
                                            <TableCell>
                                                <TableActions>
                                                    <Button variant="ghost" size="icon-sm" asChild title={t('Open :name', { name: account.name })}>
                                                        <Link href={account.url} aria-label={t('Open :name', { name: account.name })}>
                                                            <ExternalLink />
                                                        </Link>
                                                    </Button>
                                                    <Button variant="ghost" size="icon-sm" title={t('Test :name', { name: account.name })} aria-label={t('Test :name', { name: account.name })} disabled={s.isBusy('test')} onClick={() => void s.call('test', account.uuid)}>
                                                        <Play />
                                                    </Button>
                                                    <Button variant="ghost" size="icon-sm" title={t('Edit :name', { name: account.name })} aria-label={t('Edit :name', { name: account.name })} onClick={() => void s.call('edit', account.uuid)}>
                                                        <Pencil />
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon-sm"
                                                        className="text-danger"
                                                        title={t('Remove :name', { name: account.name })}
                                                        aria-label={t('Remove :name', { name: account.name })}
                                                        onClick={() =>
                                                            ask({
                                                                title: t('Remove :name from the panel?', { name: account.name }),
                                                                body: t('Revoke its credentials at :provider too.', { provider: definition.label }),
                                                                confirm: t('Remove'),
                                                                danger: true,
                                                                run: () => void s.call('remove', account.uuid),
                                                            })
                                                        }
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                </TableActions>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        {st.editing === null && (
                            <FormActions>
                                <Button variant="outline" onClick={() => void s.call('edit')}>
                                    <Plus /> {t('Add another account')}
                                </Button>
                            </FormActions>
                        )}
                    </div>
                )}

                {st.editing !== null && (
                    <div className="grid gap-5">
                        <div className="border bg-muted/40 p-4">
                            <h3 className="text-sm font-semibold">{t('Where to make the credentials')}</h3>
                            <ol className="mt-2 list-decimal space-y-1.5 pl-5 text-sm leading-relaxed text-muted-foreground">
                                {definition.instructions.map((step, i) => (
                                    <li key={i}>{t(step)}</li>
                                ))}
                            </ol>
                            <p className="mt-3 text-sm">
                                <a href={definition.docs} target="_blank" rel="noopener" className="inline-flex items-center gap-1.5 text-signal underline-offset-2 hover:underline">
                                    {t(':provider documentation', { provider: definition.label })} <ExternalLink className="size-3.5 opacity-70" />
                                </a>
                            </p>
                        </div>
                        <form
                            noValidate
                            className="grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void s.call('save');
                            }}
                        >
                            <Field label={t('Name in the panel')} htmlFor="conn-name" error={s.error('accountName')}>
                                <Input id="conn-name" value={st.accountName ?? ''} onChange={(e) => s.set('accountName', e.target.value)} placeholder={`${definition.short} — production`} autoComplete="off" />
                            </Field>
                            {definition.fields.map((field) => (
                                <CredentialField key={`${definition.key}-${field.name}`} s={s} field={field} replacing={st.editing !== 'new'} />
                            ))}
                            {s.error('credentials') && <Notice type="danger">{tServer(s.error('credentials'))}</Notice>}
                            <FormActions>
                                <Button type="submit" disabled={s.isBusy('save')}>
                                    {s.isBusy('save') ? (
                                        <>
                                            <Spinner className="size-3.5" /> {t('Checking…')}
                                        </>
                                    ) : st.editing === 'new' ? (
                                        t('Check & add')
                                    ) : (
                                        t('Check & save')
                                    )}
                                </Button>
                                {accounts.length > 0 && (
                                    <Button type="button" variant="outline" onClick={() => void s.call('cancel')}>
                                        {t('Cancel')}
                                    </Button>
                                )}
                            </FormActions>
                        </form>
                    </div>
                )}
            </ModalBody>
            <ModalFooter>
                {accounts.length > 0 && (
                    <Button variant="outline" asChild className="mr-auto">
                        <Link href={definition.url}>
                            <ExternalLink /> {t('Open :name', { name: definition.short })}
                        </Link>
                    </Button>
                )}
                {/* With the form open, the form's button is the one to press: this one closes. */}
                <Button variant={st.editing !== null ? 'outline' : 'default'} onClick={() => void s.call('close')}>
                    {t('Done')}
                </Button>
            </ModalFooter>
            {dialog}
        </Modal>
    );
}

/** The providers, group by group: a tile each, with how many accounts it has. */
function Connectors({ s }: { s: C }) {
    const d = s.data;
    const single = d.groups.length === 1;

    return (
        <>
            <Section
                title={
                    <span className="flex items-center gap-2">
                        <Puzzle className="size-4 shrink-0 text-muted-foreground" />
                        {t(d.title)}
                    </span>
                }
                description={t('Clouds and VPS, domains and DNS — records pointed at a server of the panel by its name — object storage, email, monitoring, security scanners, and what you host yourself: Git, databases, web analytics, newsletters. Each account is checked with the provider before it is saved, and kept encrypted. An integration with an account gets an entry of its own in the sidebar, under Infrastructure.')}
            >
                <div className="grid gap-6">
                    {d.groups.map((group) => (
                        <div key={group.category} data-connector-group={group.category}>
                            {!single && <h3 className="mb-3 text-xs font-medium tracking-wide text-muted-foreground uppercase">{t(group.label)}</h3>}
                            {/* By the card's room, not the window's: three across only where a name and its state fit on one line. */}
                            <div className="grid gap-3 @xl:grid-cols-2 @4xl:grid-cols-3">
                                {group.entries.map((entry) => (
                                    <button
                                        key={entry.key}
                                        type="button"
                                        data-connector={entry.key}
                                        onClick={() => void s.call('open', entry.key)}
                                        // A button centres what it holds: the tiles of a row read on one line, from their top.
                                        className={cn('flex flex-col justify-start gap-1.5 border p-3 text-left transition-colors hover:bg-muted/60', entry.count > 0 && 'border-signal/40')}
                                    >
                                        <span className="flex w-full flex-wrap items-center justify-between gap-x-3 gap-y-0.5">
                                            <span className="flex min-w-0 items-center gap-2 text-sm font-semibold">
                                                <Icon name={entry.icon} className="size-4 shrink-0 text-muted-foreground" />
                                                <span>{entry.label}</span>
                                            </span>
                                            <span className={cn('shrink-0 text-xs', entry.count > 0 ? 'font-medium text-signal' : 'text-muted-foreground')}>
                                                {entry.count > 0 ? tn(entry.count, ':count account', ':count accounts') : t('Not connected')}
                                            </span>
                                        </span>
                                        <span className="text-xs leading-relaxed text-muted-foreground">{t(entry.blurb)}</span>
                                    </button>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>
            </Section>
            {d.definition && <ConnectorDialog s={s} definition={d.definition} />}
        </>
    );
}

type Data = { category: string; categoryLabel: string | null; sectionNav: SectionNavData; urls: { servers: string } };

export default function Integrations({ screen }: { screen: ScreenPayload<Record<string, never>, Data> }) {
    const s = useScreen<Record<string, never>, Data>(screen);
    const d = s.data;

    return (
        <AppLayout title={s.title ?? t('Integrations')}>
            <SectionLayout nav={d.sectionNav}>
                <PageHeader
                    // Connections is the entry of the sidebar this page is under: the servers are a click away, here and in the section column.
                    eyebrow={
                        <span className="inline-flex items-center gap-1.5">
                            <Puzzle className="size-3.5" />
                            <Link href={d.urls.servers} className="hover:text-foreground hover:underline">
                                {t('Connections')}
                            </Link>
                        </span>
                    }
                    title={t('Integrations')}
                    subtitle={t('The providers around your servers, driven from here.')}
                />
                {/* A group at a time is the same list, shorter: mounted again when the group changes. */}
                <MountScreen key={d.category} token={s.children['connector-accounts']} fallback={<Skeleton className="h-96 w-full" />}>
                    {(child) => <Connectors s={child as unknown as C} />}
                </MountScreen>
            </SectionLayout>
        </AppLayout>
    );
}
