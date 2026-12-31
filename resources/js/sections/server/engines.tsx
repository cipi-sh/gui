import { Trash2 } from 'lucide-react';

import { Check } from '@/components/details';
import { Field } from '@/components/field';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Cards, Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import { PitrCard, SlowLogCard, sixHas } from './six-cards';
import { stateTone, type SectionProps } from './types';

type Plan = { label: string; databases: string[]; local: string[]; elsewhere: string[]; switch: string | null; canSwitch: boolean; answers: boolean; needsForce: boolean; after: string };

/** One of the two ways to uninstall: a tile to choose, said in full. */
function Choice({ on, disabled, title, onClick, children }: { on: boolean; disabled?: boolean; title: string; onClick: () => void; children: React.ReactNode }) {
    return (
        <button
            type="button"
            role="radio"
            aria-checked={on}
            disabled={disabled}
            onClick={onClick}
            className={cn('flex flex-col justify-start border p-3 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-65', on ? 'border-signal bg-signal-soft' : 'border-border enabled:hover:bg-muted/60')}
        >
            <strong className="block text-sm">{title}</strong>
            <span className="mt-0.5 block text-xs leading-relaxed text-muted-foreground">{children}</span>
        </button>
    );
}

/**
 * Uninstall…: a database server replaced by the other one on its port, or
 * taken off the machine. The server says what it would do first — its
 * databases, the apps that still read it — and nothing is sent before a choice.
 */
function Uninstall({ s, plan }: { s: SectionProps['s']; plan: Plan }) {
    const st = s.state;
    const action = st.uninstallAction;
    const one = plan.local.length === 1;

    return (
        <Modal
            title={t('Uninstall :engine', { engine: plan.label })}
            subtitle={t('On :server — replace it, or take the database server off the machine.', { server: s.data.server?.name ?? t('this server') })}
            size="lg"
            persistent
            onClose={() => void s.call('closeUninstall')}
        >
            {st.uninstallPlan == null ? (
                <>
                    <ModalBody>
                        <Notice type="warn">{tServer(st.uninstallPlanError) || t('The server did not say what uninstalling it would do.')}</Notice>
                    </ModalBody>
                    <ModalFooter>
                        <Button variant="outline" onClick={() => void s.call('closeUninstall')}>
                            {t('Close')}
                        </Button>
                    </ModalFooter>
                </>
            ) : (
                <form
                    className="flex min-h-0 flex-1 flex-col"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void s.call('uninstallEngineNow');
                    }}
                >
                    <ModalBody className="grid gap-4">
                        {!plan.answers && (
                            <Notice type="warn" title={t(':engine does not answer', { engine: plan.label })}>
                                {t('Its databases cannot be listed or dumped. Start it from Server → Services to keep a last dump — or remove it without one.')}
                            </Notice>
                        )}

                        <div>
                            <div role="radiogroup" className={cn('grid gap-2', plan.switch !== null && 'sm:grid-cols-2')}>
                                {plan.switch !== null && (
                                    <Choice on={action === 'switch'} disabled={!plan.canSwitch} title={t('Replace it with :engine', { engine: plan.switch })} onClick={() => s.set('uninstallAction', 'switch', true)}>
                                        {plan.canSwitch ? (
                                            t(':engine takes its place on the same port. Nothing is converted: there are no databases to convert.', { engine: plan.switch })
                                        ) : (
                                            <>
                                                {t('Not on this server: :engine takes its place only where the port has no databases and no apps, because the data is not converted.', { engine: plan.switch })}
                                                {(plan.databases.length > 0 || plan.local.length > 0) && (
                                                    <>
                                                        {' '}
                                                        {t('Here it has :databases', { databases: tn(plan.databases.length, ':count database', ':count databases') })}
                                                        {plan.local.length > 0 ? ` ${t('and :apps reading it', { apps: tn(plan.local.length, ':count app', ':count apps') })}` : ''}.
                                                    </>
                                                )}
                                            </>
                                        )}
                                    </Choice>
                                )}
                                <Choice on={action === 'remove'} title={t('Remove it from this server')} onClick={() => s.set('uninstallAction', 'remove', true)}>
                                    {t('For a server whose apps read their database elsewhere — Amazon RDS, another host.')} {tServer(plan.after)}
                                </Choice>
                            </div>
                            {s.error('uninstallAction') && (
                                <p className="mt-1.5 text-xs text-destructive" role="alert">
                                    {tServer(s.error('uninstallAction'))}
                                </p>
                            )}
                        </div>

                        {action === 'remove' && (
                            <>
                                <div className="grid gap-2 border bg-muted/40 p-4 text-sm">
                                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{t('Databases')}</p>
                                    {!plan.answers ? (
                                        <p className="text-muted-foreground">{t('Not known: :engine does not answer.', { engine: plan.label })}</p>
                                    ) : plan.databases.length === 0 ? (
                                        <p className="text-muted-foreground">{t('None.')}</p>
                                    ) : (
                                        <p className="flex flex-wrap gap-1.5">
                                            {plan.databases.map((name) => (
                                                <Badge key={name} variant="muted" className="font-mono">
                                                    {name}
                                                </Badge>
                                            ))}
                                        </p>
                                    )}
                                    <p className="text-xs leading-relaxed text-muted-foreground">
                                        {tx('A last dump of each is kept on the server, under `/var/backups/cipi-db-uninstall`, and the data directory is moved aside, not deleted. The command-line clients stay installed. The job says where both are.')}
                                    </p>
                                    <Check checked={Boolean(st.uninstallNoDump)} onCheckedChange={(on) => s.set('uninstallNoDump', on === true, true)}>
                                        {t('No last dump')}
                                    </Check>
                                    {s.error('uninstallNoDump') && (
                                        <p className="text-xs text-destructive" role="alert">
                                            {tServer(s.error('uninstallNoDump'))}
                                        </p>
                                    )}
                                    {st.uninstallNoDump && <p className="text-xs text-warning">{t('Nothing is dumped: what is left of the databases is the data directory, moved aside.')}</p>}
                                </div>

                                {(plan.local.length > 0 || plan.needsForce) && (
                                    <Notice type="danger" title={plan.local.length === 0 ? t('Apps still read this server') : one ? t('One app still reads this server') : t(':count apps still read this server', { count: plan.local.length })}>
                                        {plan.local.length > 0 && (
                                            <p>
                                                {tx(
                                                    one
                                                        ? ':apps — its `.env` points at the database on this machine, and it stops working when it is removed. Move its database first, or remove it all the same.'
                                                        : ':apps — their `.env` points at the database on this machine, and they stop working when it is removed. Move their database first, or remove it all the same.',
                                                    { apps: <strong>{plan.local.join(', ')}</strong> },
                                                )}
                                            </p>
                                        )}
                                        <Check className="mt-2" checked={Boolean(st.uninstallForce)} onCheckedChange={(on) => s.set('uninstallForce', on === true, true)}>
                                            {plan.local.length === 0 ? t('Remove it although apps still read it') : one ? t('Remove it although this app still reads it') : t('Remove it although these apps still read it')}
                                        </Check>
                                        {s.error('uninstallForce') && (
                                            <p className="mt-1 text-xs" role="alert">
                                                {tServer(s.error('uninstallForce'))}
                                            </p>
                                        )}
                                    </Notice>
                                )}
                                {plan.elsewhere.length > 0 && (
                                    <p className="text-xs leading-relaxed text-muted-foreground">{t('Not touched — they read their database elsewhere, or have none: :apps.', { apps: plan.elsewhere.join(', ') })}</p>
                                )}

                                <Field label={tx('Type :name to confirm', { name: <code>{st.uninstallEngine}</code> })} htmlFor="uninstall-confirm" error={s.error('uninstallConfirmation')}>
                                    <Input id="uninstall-confirm" className="font-mono" autoComplete="off" autoCapitalize="none" spellCheck={false} value={st.uninstallConfirmation ?? ''} onChange={(e) => s.set('uninstallConfirmation', e.target.value)} />
                                </Field>
                            </>
                        )}
                    </ModalBody>
                    <ModalFooter>
                        <Button type="button" variant="outline" onClick={() => void s.call('closeUninstall')}>
                            {t('Cancel')}
                        </Button>
                        {action === 'switch' ? (
                            <Button type="submit" disabled={s.isBusy('uninstallEngineNow')}>
                                {t('Replace with :engine', { engine: plan.switch ?? '' })}
                            </Button>
                        ) : action === 'remove' ? (
                            <Button type="submit" variant="destructive" disabled={s.isBusy('uninstallEngineNow')}>
                                <Trash2 /> {t('Remove :engine', { engine: plan.label })}
                            </Button>
                        ) : (
                            <Button type="submit" disabled>
                                {t('Choose one')}
                            </Button>
                        )}
                    </ModalFooter>
                </form>
            )}
        </Modal>
    );
}

export function Engines({ s, ask }: SectionProps) {
    const st = s.state;
    const d = s.data;
    const data = st.enginesData ?? {};
    const engines: any[] = data.engines ?? [];
    const labels: Record<string, string> = d.tab.labels ?? {};
    const replaceable = Boolean(d.tab.replaceable);

    return (
        <div className="grid gap-4">
            {data.local === false && (
                // No MariaDB, MySQL or PostgreSQL on the machine: said by the server, never guessed.
                <Notice type="info" title={t('No database server on this machine')}>
                    {t('The apps of this server are on SQLite or read a database elsewhere — a managed one, another server. Nothing here listens on port 3306 or 5432.')}
                    {d.canManage && ` ${t('Install one below when an app needs a database on this server.')}`}
                </Notice>
            )}

            {engines.length === 0 ? (
                <p className="text-sm text-muted-foreground">{t('No engine information.')}</p>
            ) : (
                <Cards cols={2}>
                    {engines.map((engine) => {
                        const key = String(engine.engine ?? '');
                        const label = labels[key] ?? key;
                        const ready = ['installed', 'running'].includes(engine.status ?? '');
                        const isDefault = Boolean(engine.default) || data.default === engine.engine;
                        const canUninstall = ready && d.canManage && replaceable && ['mariadb', 'pgsql'].includes(key);
                        const port3306 = key === 'mariadb' && ready && engine.server != null;

                        return (
                            <Section
                                key={key}
                                title={label}
                                description={ready ? `${t('Installed')}${engine.port ? ` · ${t('port :port', { port: engine.port })}` : ''}` : t('Not installed')}
                                actions={
                                    <>
                                        {isDefault && <Badge variant="brand">{t('Default')}</Badge>}
                                        <Badge variant={ready ? 'success' : stateTone(engine.status)}>{engine.status ?? ''}</Badge>
                                    </>
                                }
                            >
                                {(port3306 || (!ready && d.canManage) || canUninstall) && (
                                    <div className="grid gap-3">
                                        {port3306 && (
                                            // Which server runs on port 3306 is chosen on the server, or — where it can be replaced from here — with Uninstall….
                                            <p className="text-sm leading-relaxed text-muted-foreground">
                                                {replaceable
                                                    ? engine.server === 'mysql'
                                                        ? tx('MySQL runs in place of MariaDB on port 3306. Back to MariaDB, while there are no databases: **Uninstall…**')
                                                        : tx('MySQL instead of MariaDB, on a server with no databases yet: **Uninstall…**')
                                                    : engine.server === 'mysql'
                                                      ? tx('MySQL runs in place of MariaDB on port 3306. Back to MariaDB, while there are no databases: `sudo cipi db switch mariadb` on the server.')
                                                      : tx('MySQL instead of MariaDB, on a server with no databases yet: `sudo cipi db switch mysql` on the server.')}
                                            </p>
                                        )}
                                        {!ready && d.canManage && (
                                            <div>
                                                <Button onClick={() => ask({ title: t('Install :engine on this server?', { engine: label }), confirm: t('Install'), run: () => void s.call('installEngine', key) })}>{t('Install')}</Button>
                                            </div>
                                        )}
                                        {canUninstall && (
                                            // Replace it with the other server on its port, or take it off the machine: the server says what it would do first.
                                            <div>
                                                <Button variant="outline" disabled={s.isBusy('openUninstall')} onClick={() => void s.call('openUninstall', key)}>
                                                    {t('Uninstall…')}
                                                </Button>
                                            </div>
                                        )}
                                    </div>
                                )}
                            </Section>
                        );
                    })}
                </Cards>
            )}

            <p className="text-sm text-muted-foreground">
                {t('Per-database sizes:')}{' '}
                <button type="button" className="text-signal underline-offset-2 hover:underline" onClick={() => void s.load('setTab', 'disk')}>
                    {t('Disk tab')}
                </button>
                .
            </p>

            {sixHas(s, 'pitr') && <PitrCard s={s} ask={ask} />}
            {sixHas(s, 'slowlog') && <SlowLogCard s={s} ask={ask} />}
            {d.tab.uninstall && <Uninstall s={s} plan={d.tab.uninstall as Plan} />}
        </div>
    );
}
