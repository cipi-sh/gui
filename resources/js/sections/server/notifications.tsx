import { Check as CheckIcon, Pencil, Play, Plus, RefreshCw, Search, Signal, Undo2, Zap } from 'lucide-react';

import { useConfirm } from '@/components/confirm';
import { Check, NativeSelect } from '@/components/details';
import { Field, Fields, FormActions } from '@/components/field';
import { Icon } from '@/components/icon';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Dot, Empty, Section } from '@/components/page';
import { RowActions } from '@/components/row-actions';
import { Segmented } from '@/components/segmented';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useInit, type Screen } from '@/hooks/use-screen';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

type S = Screen<Record<string, any>, Record<string, any>>;
type Ask = ReturnType<typeof useConfirm>['ask'];
type Channel = { id: string; enabled: boolean; type: string; icon: string; target: string; test: { ok: boolean; message: string } | null; events: string[] | null };
type FormField = { field: string; label: string; input: string; placeholder: string; required: boolean; hint: string | null; stored: boolean; wide: boolean };

const Title = ({ Icon: I, children }: { Icon: typeof Signal; children: React.ReactNode }) => (
    <span className="flex flex-wrap items-start gap-2">
        <I className="mt-[calc((1lh-1rem)/2)] size-4 shrink-0 text-muted-foreground" />
        {children}
    </span>
);

function Channels({ s, ask }: { s: S; ask: Ask }) {
    const d = s.data;
    const channels: Channel[] = d.channels ?? [];
    const can = d.canManage;

    return (
        <Section
            flush
            title={<Title Icon={Signal}>{t('Channels')}</Title>}
            description={t('Where notifications go. A trigger that is on reaches every channel that is on and takes it — everything, or only the events you choose per channel · :on of :all on · secrets are never sent back to the panel.', { on: d.active, all: channels.length })}
            actions={
                can && (
                    <>
                        {channels.length > 1 && (
                            <Button variant="outline" onClick={() => void s.call('testChannel', 'all')} disabled={s.isBusy('testChannel')}>
                                <Play /> {t('Test all')}
                            </Button>
                        )}
                        <Button onClick={() => void s.call('openAdd', 'slack')}>
                            <Plus /> {t('Add channel')}
                        </Button>
                    </>
                )
            }
        >
            {channels.length === 0 ? (
                <div className="p-5">
                    <Empty
                        icon="signal"
                        title={t('No channels yet')}
                        actions={
                            can && (
                                <>
                                    <Button variant="outline" onClick={() => void s.call('openAdd', 'smtp')}>
                                        <Icon name="mail" /> {t('Email')}
                                    </Button>
                                    <Button variant="outline" onClick={() => void s.call('openAdd', 'slack')}>
                                        <Icon name="bolt" /> Slack
                                    </Button>
                                    <Button variant="outline" onClick={() => void s.call('openAdd', 'telegram')}>
                                        <Icon name="signal" /> Telegram
                                    </Button>
                                </>
                            )
                        }
                    >
                        {t('Nothing is sent: every event is only written to /var/log/cipi/events.log. Add an email, a chat or a push channel.')}
                    </Empty>
                </div>
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Channel')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">{t('Type')}</TableHead>
                            <TableHead className="hidden w-full @2xl:table-cell">{t('Sends to')}</TableHead>
                            {d.supportsEvents && <TableHead className="hidden @[54rem]:table-cell">{t('Receives')}</TableHead>}
                            {can && <TableHead className="text-right">{t('Actions')}</TableHead>}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {channels.map((channel) => {
                            const result = channel.test && (
                                <p className={cn('mt-0.5 text-xs whitespace-normal', channel.test.ok ? 'text-signal' : 'text-danger')}>{channel.test.ok ? `✓ ${t('Test sent')}` : `✗ ${tServer(channel.test.message)}`}</p>
                            );

                            return (
                                <TableRow key={channel.id}>
                                    <TableCell>
                                        <span className="flex items-center gap-2">
                                            <Dot tone={channel.enabled ? 'ok' : 'idle'} />
                                            <span className="font-mono text-[0.8125rem] font-medium">{channel.id}</span>
                                            {!channel.enabled && <Badge variant="muted">{t('paused')}</Badge>}
                                        </span>
                                        <span className="mt-0.5 block max-w-56 truncate text-xs text-muted-foreground @2xl:hidden">
                                            <span className="@xl:hidden">{channel.type} · </span>
                                            {channel.target || '—'}
                                        </span>
                                        <span className="@2xl:hidden">{result}</span>
                                    </TableCell>
                                    <TableCell className="hidden @xl:table-cell">
                                        <span className="flex items-center gap-1.5 text-sm">
                                            <Icon name={channel.icon} className="size-3.5 text-muted-foreground" /> {channel.type}
                                        </span>
                                    </TableCell>
                                    {/* The one column that gives: it takes the room the others leave, and cuts what does not fit. */}
                                    <TableCell className="hidden w-full max-w-0 @2xl:table-cell">
                                        <span className="block truncate font-mono text-[0.8125rem]" title={channel.target}>
                                            {channel.target || '—'}
                                        </span>
                                        {result}
                                    </TableCell>
                                    {d.supportsEvents && (
                                        <TableCell className="hidden @[54rem]:table-cell">
                                            {channel.events === null ? (
                                                <span className="text-sm text-muted-foreground">{t('Everything')}</span>
                                            ) : (
                                                <span className="flex max-w-xs flex-wrap gap-1">
                                                    {channel.events.map((event) => (
                                                        <Badge key={event} variant="muted">
                                                            {t(event)}
                                                        </Badge>
                                                    ))}
                                                </span>
                                            )}
                                        </TableCell>
                                    )}
                                    {can && (
                                        <TableCell>
                                            <RowActions
                                                from="lg"
                                                name={channel.id}
                                                actions={[
                                                    { key: 'test', label: t('Test'), title: t('Send a test notification'), run: () => void s.call('testChannel', channel.id) },
                                                    { key: 'edit', label: t('Edit'), icon: Pencil, run: () => void s.call('openEdit', channel.id) },
                                                    { key: 'toggle', label: channel.enabled ? t('Pause') : t('Turn on'), more: true, run: () => void s.call('toggleChannel', channel.id) },
                                                    {
                                                        key: 'remove',
                                                        label: t('Remove'),
                                                        danger: true,
                                                        more: true,
                                                        run: () => ask({ title: t('Remove the channel :id?', { id: channel.id }), body: t('Its settings and secrets are deleted from the server.'), confirm: t('Remove'), danger: true, run: () => void s.call('removeChannel', channel.id) }),
                                                    },
                                                ]}
                                            />
                                        </TableCell>
                                    )}
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            )}
            {!can && <p className="border-t px-5 py-3 text-xs text-muted-foreground">{t('Changing channels and triggers needs Manage access to this server.')}</p>}
        </Section>
    );
}

/** Written as: the server's name and the time zone of every notification. */
function WrittenAs({ s }: { s: S }) {
    const st = s.state;
    const d = s.data;
    const settings = st.settings;
    const can = d.canManage;

    return (
        <Section
            title={<Title Icon={Pencil}>{t('Written as')}</Title>}
            description={
                <>
                    {t('How every notification names this server and writes its time. Now:')}{' '}
                    <span className="font-mono text-[0.8125rem] text-foreground/80">
                        Server: {settings.server_name ? `${settings.server_name} (${settings.hostname})` : settings.hostname} · Time: {settings.now}
                    </span>
                </>
            }
        >
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('saveSettings');
                }}
            >
                <Fields cols={2}>
                    <Field
                        label={t('Server name')}
                        htmlFor="notif-server-name"
                        error={s.error('settingsServerName')}
                        hint={
                            <>
                                {tx("Empty: the machine's hostname, :host. With a name, subjects carry it and the body says :example.", { host: <code>{settings.hostname}</code>, example: <code>name ({settings.hostname})</code> })}{' '}
                                {d.panelName && can && (
                                    <button type="button" className="text-signal underline-offset-2 hover:underline" onClick={() => void s.call('usePanelName')}>
                                        {t('Use “:name”, the name it has in this panel', { name: d.panelName })}
                                    </button>
                                )}
                            </>
                        }
                    >
                        <Input id="notif-server-name" maxLength={40} autoComplete="off" disabled={!can} placeholder={settings.hostname} value={st.settingsServerName ?? ''} onChange={(e) => s.set('settingsServerName', e.target.value)} />
                    </Field>
                    <Field
                        label={t('Time zone')}
                        htmlFor="notif-timezone"
                        error={s.error('settingsTimezone')}
                        hint={tx("For the `Time:` line of notifications only: the server's clock, cron and logs stay on :zone.", { zone: settings.server_timezone })}
                    >
                        <NativeSelect id="notif-timezone" disabled={!can} value={st.settingsTimezone ?? ''} onChange={(e) => s.set('settingsTimezone', e.target.value)}>
                            <option value="">{t("The server's own — :zone", { zone: settings.server_timezone })}</option>
                            {(d.timezones as string[]).map((zone) => (
                                <option key={zone} value={zone}>
                                    {zone}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </Fields>
                {can && (
                    <FormActions>
                        <Button type="submit" disabled={s.isBusy('saveSettings') || s.isBusy('usePanelName')}>
                            {t('Save')}
                        </Button>
                    </FormActions>
                )}
            </form>
        </Section>
    );
}

function Triggers({ s, ask }: { s: S; ask: Ask }) {
    const st = s.state;
    const d = s.data;
    const can = d.canManage;
    const state: Record<string, boolean> = st.triggerState ?? {};
    const saved: Record<string, boolean> = st.triggersSaved ?? {};
    const groups: { category: string; triggers: { id: string; label: string }[] }[] = d.groups ?? [];
    // What was ticked since the last save: counted here, as it is ticked.
    const changed = Object.keys(state).filter((id) => id in saved && Boolean(state[id]) !== Boolean(saved[id]));
    const on = Object.values(state).filter(Boolean).length;
    const total = Object.keys(state).length || Number(st.summary?.total ?? 0);

    return (
        <Section
            flush
            title={
                <Title Icon={Zap}>
                    {t('Triggers')} <Badge variant="muted">{t(':on / :total on', { on, total })}</Badge>
                </Title>
            }
            description={tx('Which events notify. Muted events are still written to `/var/log/cipi/events.log`.')}
            actions={
                can && (
                    <>
                        <Button variant="outline" onClick={() => void s.call('setAllTriggers', true)}>
                            {t('All on')}
                        </Button>
                        <Button variant="outline" onClick={() => void s.call('setAllTriggers', false)}>
                            {t('All off')}
                        </Button>
                        <Button variant="outline" onClick={() => ask({ title: t('Turn every trigger back on, now?'), confirm: t('Defaults'), run: () => void s.call('resetTriggers') })}>
                            <Undo2 /> {t('Defaults')}
                        </Button>
                    </>
                )
            }
        >
            <div className="flex flex-wrap items-center gap-2 border-b px-5 py-3">
                <div className="relative w-full sm:w-80">
                    <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input type="search" className="pl-8" autoComplete="off" aria-label={t('Filter triggers')} placeholder={t('Filter: deploy, ssh, backup, monitor…')} value={st.triggerSearch ?? ''} onChange={(e) => s.set('triggerSearch', e.target.value, true)} />
                </div>
                {can && changed.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2 sm:ml-auto">
                        <span className="text-sm text-warning">{tn(changed.length, ':count unsaved change', ':count unsaved changes')}</span>
                        <Button variant="outline" onClick={() => void s.call('discardTriggers')}>
                            {t('Discard')}
                        </Button>
                        <Button onClick={() => void s.call('saveTriggers')} disabled={s.isBusy('saveTriggers')}>
                            <CheckIcon /> {t('Save')}
                        </Button>
                    </div>
                )}
            </div>

            {groups.length === 0 ? (
                <p className="p-5 text-sm text-muted-foreground">{t('No trigger matches “:search”.', { search: st.triggerSearch ?? '' })}</p>
            ) : (
                <div className="divide-y" inert={!can}>
                    {groups.map((group) => {
                        const groupOn = group.triggers.filter((trigger) => Boolean(state[trigger.id])).length;

                        return (
                            <div key={group.category} className="px-5 py-4">
                                <div className="mb-3 flex items-baseline justify-between gap-3">
                                    <h3 className="text-sm font-semibold">
                                        {t(group.category)}{' '}
                                        <span className="ml-1 text-xs font-normal text-muted-foreground num">
                                            {groupOn}/{group.triggers.length}
                                        </span>
                                    </h3>
                                    {can && (
                                        <span className="flex gap-3 text-xs">
                                            <button type="button" className="text-signal underline-offset-2 hover:underline" onClick={() => void s.call('setCategory', group.category, true)}>
                                                {t('all')}
                                            </button>
                                            <button type="button" className="text-signal underline-offset-2 hover:underline" onClick={() => void s.call('setCategory', group.category, false)}>
                                                {t('none')}
                                            </button>
                                        </span>
                                    )}
                                </div>
                                {/* One column a trigger's width down the whole page: the boxes of every group stand on the same lines. */}
                                <div className="grid gap-x-6 gap-y-2.5 sm:grid-cols-2 xl:grid-cols-3">
                                    {group.triggers.map((trigger) => {
                                        const dirty = changed.includes(trigger.id);

                                        return (
                                            <label key={trigger.id} title={trigger.id} className={cn('flex cursor-pointer items-start gap-2 text-sm', dirty && 'text-warning')}>
                                                <Checkbox className="mt-0.5" disabled={!can} checked={Boolean(state[trigger.id])} onCheckedChange={(value) => s.set(`triggerState.${trigger.id}`, value === true)} />
                                                <span className="min-w-0">
                                                    <span className="block leading-5">{t(trigger.label)}</span>
                                                    <span className="block truncate font-mono text-xs text-muted-foreground">{trigger.id}</span>
                                                </span>
                                            </label>
                                        );
                                    })}
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}
        </Section>
    );
}

/** Add or edit a channel: its type, where it sends, what it receives. */
function ChannelForm({ s }: { s: S }) {
    const st = s.state;
    const d = s.data;
    const form = d.form;
    const adding = st.editing == null;
    const values: Record<string, string> = st.form ?? {};
    const events: Record<string, boolean> = st.formEvents ?? {};
    const extra: string[] = st.formEventsExtra ?? [];
    const check = (name: string) => ({ checked: Boolean(st[name]), onCheckedChange: (on: boolean | 'indeterminate') => s.set(name, on === true) });

    return (
        <Modal
            title={adding ? t('Add a notification channel') : t('Edit :id', { id: st.editing })}
            subtitle={adding ? t('The triggers that are on reach it as soon as it is saved — all of them, or the events you choose below.') : t(':type · secrets left empty keep their stored value.', { type: form.typeLabel })}
            size="lg"
            persistent
            onClose={() => void s.call('closeForm')}
        >
            <form
                className="flex min-h-0 flex-1 flex-col"
                onSubmit={(e) => {
                    e.preventDefault();
                    void s.call('saveChannel');
                }}
            >
                <ModalBody className="grid gap-4">
                    {adding && (
                        <Field label={t('Type')}>
                            <div role="radiogroup" className="grid gap-2 sm:grid-cols-2">
                                {(form.types as any[]).map((type) => (
                                    <button
                                        key={type.type}
                                        type="button"
                                        role="radio"
                                        aria-checked={st.formType === type.type}
                                        disabled={type.taken}
                                        onClick={() => void s.call('setFormType', type.type)}
                                        className={cn(
                                            'flex flex-col justify-start border p-3 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-60',
                                            st.formType === type.type ? 'border-signal bg-signal-soft' : 'border-border enabled:hover:bg-muted/60',
                                        )}
                                    >
                                        <strong className="flex items-center gap-2 text-sm">
                                            <Icon name={type.icon} className="size-4 shrink-0" /> {type.label}
                                        </strong>
                                        <span className="mt-0.5 block text-xs leading-relaxed text-muted-foreground">{type.taken ? t('Already set — edit it from the list.') : t(type.hint)}</span>
                                    </button>
                                ))}
                            </div>
                        </Field>
                    )}

                    <Fields cols={2}>
                        {st.formType !== 'smtp' && (
                            <Field label={t('Channel id')} htmlFor="ch-id" error={s.error('formId')} hint={tx('How it is named in `sudo cipi notification`: lowercase letters, digits, dashes.')} className="sm:col-span-2">
                                <Input id="ch-id" className="font-mono" placeholder="ops" autoComplete="off" spellCheck={false} disabled={!adding} value={st.formId ?? ''} onChange={(e) => s.set('formId', e.target.value)} />
                            </Field>
                        )}
                        {(form.fields as FormField[]).map((field) => (
                            <Field
                                key={`${st.formType}-${field.field}`}
                                label={
                                    <>
                                        {t(field.label)} {(!field.required || field.stored) && <span className="font-normal text-muted-foreground">· {field.stored ? t('stored') : t('optional')}</span>}
                                    </>
                                }
                                htmlFor={`ch-${field.field}`}
                                error={s.error(`form.${field.field}`)}
                                hint={field.hint ? t(field.hint) : undefined}
                                className={cn(field.wide && 'sm:col-span-2')}
                            >
                                {field.input === 'select' ? (
                                    <NativeSelect id={`ch-${field.field}`} value={values[field.field] ?? ''} onChange={(e) => s.set(`form.${field.field}`, e.target.value)}>
                                        {(form.priorities as string[]).map((priority) => (
                                            <option key={priority} value={priority}>
                                                {priority}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                ) : (
                                    <Input
                                        id={`ch-${field.field}`}
                                        type={field.input}
                                        value={values[field.field] ?? ''}
                                        onChange={(e) => s.set(`form.${field.field}`, e.target.value)}
                                        placeholder={field.stored ? t('Unchanged — type to replace') : field.placeholder}
                                        autoComplete={field.input === 'password' ? 'new-password' : 'off'}
                                        spellCheck={false}
                                        {...(field.input === 'number' ? { min: 1, max: 65535 } : {})}
                                    />
                                )}
                            </Field>
                        ))}
                    </Fields>

                    {d.supportsEvents && (
                        <Field label={t('What it receives')} error={s.error('formEvents')}>
                            <Segmented
                                label={t('What this channel receives')}
                                options={[
                                    { value: 'all', label: 'Everything' },
                                    { value: 'some', label: 'Only some events' },
                                ]}
                                value={st.formEventsMode ?? 'all'}
                                onChange={(mode) => s.set('formEventsMode', mode)}
                            />
                            {st.formEventsMode === 'some' && (
                                <div className="grid gap-3 border bg-muted/40 p-4">
                                    <div className="grid gap-x-6 gap-y-2 sm:grid-cols-2">
                                        <span title={t('Failures and security events: a failed deploy, backup or cron, a health check down, a service or a worker stopped, the disk filling up, an SSH login, sudo, malware found…')}>
                                            <Check checked={Boolean(events[d.urgent])} onCheckedChange={(on) => s.set(`formEvents.${d.urgent}`, on === true)}>
                                                <strong>{t('Urgent')}</strong> <span className="text-muted-foreground">— {t('failures and security')}</span>
                                            </Check>
                                        </span>
                                        {(st.categories as any[]).map((category) => (
                                            <Check key={category.id} checked={Boolean(events[category.id])} onCheckedChange={(on) => s.set(`formEvents.${category.id}`, on === true)}>
                                                {t(category.label)} <span className="text-xs text-muted-foreground num">{Number(category.triggers ?? 0)}</span>
                                            </Check>
                                        ))}
                                    </div>
                                    {extra.length > 0 && (
                                        <p className="text-xs text-muted-foreground">
                                            {t('Also, set at the server:')}{' '}
                                            {extra.map((event, i) => (
                                                <span key={event}>
                                                    <code>{event}</code>
                                                    {i < extra.length - 1 ? ', ' : ''}
                                                </span>
                                            ))}{' '}
                                            — {t('kept as they are.')}
                                        </p>
                                    )}
                                    <p className="text-xs leading-relaxed text-muted-foreground">
                                        {tx('A trigger reaches this channel when it is on (Triggers, below) and is in one of the kinds chosen here. For a single trigger: :command at the server.', {
                                            command: <code>sudo cipi notification events {st.formType === 'smtp' ? 'smtp' : st.formId || '<id>'} backup_fail,…</code>,
                                        })}
                                    </p>
                                </div>
                            )}
                        </Field>
                    )}

                    <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
                        {st.formType === 'smtp' && (
                            <Check {...check('formTls')} className="items-center">
                                STARTTLS / TLS
                            </Check>
                        )}
                        {form.signed && !adding && (
                            <Check {...check('formClearSecret')} className="items-center">
                                {t('Stop signing (remove the secret)')}
                            </Check>
                        )}
                        <Check {...check('formEnabled')} className="items-center">
                            {t('On')}
                        </Check>
                        <Check {...check('formTest')} className="items-center">
                            {t('Send a test after saving')}
                        </Check>
                    </div>
                </ModalBody>
                <ModalFooter>
                    <Button type="button" variant="outline" onClick={() => void s.call('closeForm')}>
                        {t('Cancel')}
                    </Button>
                    <Button type="submit" disabled={s.isBusy('saveChannel')}>
                        {adding ? <Plus /> : <CheckIcon />} {adding ? t('Add :type', { type: form.typeLabel }) : t('Save')}
                    </Button>
                </ModalFooter>
            </form>
        </Modal>
    );
}

/** Server → Notifications: a screen of its own, mounted in the server's page. */
export function NotificationsScreen({ s }: { s: S }) {
    const st = s.state;
    const d = s.data;
    const { dialog, ask } = useConfirm();

    useInit(() => void s.call('init'));

    const again = (label: string) => (
        <Button variant="outline" size="sm" onClick={() => void s.call('load')} disabled={s.isBusy('load')}>
            <RefreshCw /> {label}
        </Button>
    );

    if (!st.loaded) {
        return (
            <div aria-busy="true" className="grid gap-4">
                <Skeleton className="h-40" />
                <Skeleton className="h-64" />
                <p className="text-sm text-muted-foreground">{t('Loading notifications from the server…')}</p>
            </div>
        );
    }
    if (st.unsupported) {
        return (
            <Notice type="warn" title={t('Notifications are not available on this server')} actions={again(t('Check again'))}>
                <p>{tx('Channels and triggers need an up-to-date Cipi on the server: `sudo cipi self-update && sudo cipi api update`.')}</p>
                {st.unsupportedReason !== '' && (
                    <p>
                        {t('The server answered:')} <span className="font-mono text-[0.85em] break-words">{tServer(st.unsupportedReason)}</span>
                    </p>
                )}
            </Notice>
        );
    }
    if (st.error != null && d.empty) {
        return (
            <Notice type="danger" title={t('Notifications could not be read')} actions={again(t('Try again'))}>
                <span className="break-words">{tServer(st.error)}</span>
            </Notice>
        );
    }

    return (
        <div className="grid gap-4">
            {st.error && <Notice type="danger">{tServer(st.error)}</Notice>}
            <Channels s={s} ask={ask} />
            {st.settings != null && <WrittenAs s={s} />}
            <Triggers s={s} ask={ask} />
            {st.formOpen && d.canManage && d.form && <ChannelForm s={s} />}
            {dialog}
        </div>
    );
}
