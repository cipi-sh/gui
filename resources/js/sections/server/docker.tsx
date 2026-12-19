import { Container, Download, FileText, KeyRound, Play, Plus, RefreshCw, RotateCw, Square, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { Choices } from '@/components/choices';
import { Check } from '@/components/details';
import { Field, Fields, Optional } from '@/components/field';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Section } from '@/components/page';
import { RowActions } from '@/components/row-actions';
import { SixGate, SixSaid, Tile, Title } from '@/components/six';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ago } from '@/lib/format';
import { t } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import type { SectionProps } from './types';

type Service = { name: string; status: string; image: string; preset: string | null; app: string | null; ports: { container: number; host: number; address: string }[]; volume: string | null; memory: string; cpus: string; created_at: string };

const STATUS_TONE: Record<string, 'success' | 'medium' | 'high' | 'muted'> = { running: 'success', restarting: 'medium', paused: 'medium', exited: 'muted', dead: 'high', 'not created': 'muted' };

function AddService({ s, onClose }: SectionProps & { onClose: () => void }) {
    const presets: Record<string, any>[] = Array.isArray(s.state.six.presets) ? s.state.six.presets : [];
    const [preset, setPreset] = useState(presets[0]?.name ?? 'mailpit');
    const [name, setName] = useState<string>(presets[0]?.name ?? 'mailpit');
    const [app, setApp] = useState('');
    const [memory, setMemory] = useState('');
    const [cpus, setCpus] = useState('');
    const [tag, setTag] = useState('');
    const chosen = presets.find((p) => p.name === preset);
    const valid = /^[a-z][a-z0-9-]{1,30}$/.test(name);

    return (
        <Modal title={t('Add a service')} subtitle={t('A container beside the apps, from a preset: its ports bound to 127.0.0.1, its data in a folder of its own, its memory and CPU capped.')} size="lg" onClose={onClose}>
            <ModalBody className="grid gap-4">
                <Choices label={t('Preset')} cols="@xl:grid-cols-2" value={preset} onChange={(value) => { setPreset(value); if (name === '' || presets.some((p) => p.name === name)) setName(value); }} options={presets.map((p) => ({ value: p.name, title: p.name, text: p.description }))} />
                {chosen && <p className="font-mono text-xs text-muted-foreground">{`${chosen.image} · ${(chosen.ports as number[]).join(', ')}`}</p>}
                <Fields cols="@xl:grid-cols-2">
                    <Field label={t('Name')} htmlFor="dk-name" hint={t('Lower-case letters, digits and -.')}>
                        <Input id="dk-name" className="font-mono" placeholder={preset} autoComplete="off" spellCheck={false} value={name} onChange={(e) => setName(e.target.value)} />
                    </Field>
                    <Field
                        label={
                            <>
                                {t('For the app')} <Optional />
                            </>
                        }
                        htmlFor="dk-app"
                        hint={t('Its .env lines are written for this app.')}
                    >
                        <Input id="dk-app" className="font-mono" autoComplete="off" spellCheck={false} value={app} onChange={(e) => setApp(e.target.value)} />
                    </Field>
                </Fields>
                <Fields cols="grid-cols-3">
                    <Field
                        label={
                            <>
                                {t('Memory')} <Optional />
                            </>
                        }
                        htmlFor="dk-memory"
                    >
                        <Input id="dk-memory" className="font-mono" placeholder="512m" value={memory} onChange={(e) => setMemory(e.target.value)} />
                    </Field>
                    <Field
                        label={
                            <>
                                {t('CPUs')} <Optional />
                            </>
                        }
                        htmlFor="dk-cpus"
                    >
                        <Input id="dk-cpus" className="font-mono" placeholder="1" value={cpus} onChange={(e) => setCpus(e.target.value)} />
                    </Field>
                    <Field
                        label={
                            <>
                                {t('Tag')} <Optional />
                            </>
                        }
                        htmlFor="dk-tag"
                    >
                        <Input id="dk-tag" className="font-mono" placeholder={chosen?.image?.split(':')[1] ?? 'latest'} value={tag} onChange={(e) => setTag(e.target.value)} />
                    </Field>
                </Fields>
                <p className="text-xs leading-relaxed text-muted-foreground">{tx('An image of your own, the ports it publishes, what it mounts and what it runs are root’s, at the shell: `sudo cipi docker add name --image=vendor/name:1.2 --port=8080`.')}</p>
            </ModalBody>
            <ModalFooter>
                <Button variant="outline" onClick={onClose}>
                    {t('Cancel')}
                </Button>
                <Button
                    disabled={!valid}
                    onClick={() => {
                        onClose();
                        void s.call('op', 'docker.add', { name, preset, ...(app.trim() ? { app: app.trim() } : {}), ...(memory.trim() ? { memory: memory.trim() } : {}), ...(cpus.trim() ? { cpus: cpus.trim() } : {}), ...(tag.trim() ? { tag: tag.trim() } : {}) });
                    }}
                >
                    <Plus /> {t('Add')}
                </Button>
            </ModalFooter>
        </Modal>
    );
}

function Remove({ s, name, onClose }: SectionProps & { name: string; onClose: () => void }) {
    const [purge, setPurge] = useState(false);

    return (
        <Modal title={t('Remove :name?', { name })} subtitle={t('The container is stopped and deleted.')} onClose={onClose}>
            <ModalBody>
                <Check checked={purge} onCheckedChange={(on) => setPurge(on === true)}>
                    <span className="block font-medium">{t('Delete its data too')}</span>
                    <span className="block text-xs leading-relaxed text-muted-foreground">{t('Otherwise its folder stays, and a service added again with the same name finds it.')}</span>
                </Check>
            </ModalBody>
            <ModalFooter>
                <Button variant="outline" onClick={onClose}>
                    {t('Cancel')}
                </Button>
                <Button
                    variant="destructive"
                    onClick={() => {
                        onClose();
                        void s.call('op', 'docker.remove', { service: name, purge });
                    }}
                >
                    {purge ? t('Remove with its data') : t('Remove')}
                </Button>
            </ModalFooter>
        </Modal>
    );
}

/** Server → Docker: services beside the apps — a mail catcher, a PDF engine, a broker, a document database — from presets. */
export function ServerDocker(props: SectionProps) {
    const { s, ask } = props;
    const six = s.state.six ?? {};
    const dk = six.docker;
    const rows: Service[] = dk?.services ?? [];
    const can = Boolean(s.data.canManage);
    const busy = Boolean(s.state.jobRunning);
    const [adding, setAdding] = useState(false);
    const [removing, setRemoving] = useState<string | null>(null);
    const [logsOf, setLogsOf] = useState<string | null>(null);
    const logs = six.dockerLogs;

    return (
        <SixGate s={s} section="docker" feature="Docker services">
            {dk && (
                <div className="grid gap-4">
                    <SixSaid s={s} />
                    {!dk.installed ? (
                        <Section title={<Title Icon={Container}>{t('Docker')}</Title>} description={t('For the services an app needs beside it that are not a database or a cache Cipi runs: a mail catcher for a staging app, a PDF engine, a message broker, a document database.')}>
                            <div className="grid gap-3">
                                <p className="text-sm text-muted-foreground">{t('Not installed on this server. Installing it changes nothing for the apps; every port a service opens is bound to 127.0.0.1.')}</p>
                                {can && (
                                    <div>
                                        <Button disabled={busy} onClick={() => ask({ title: t('Install Docker?'), body: t('Docker Engine from Docker’s own repository, with logs rotated and ports kept to this server.'), confirm: t('Install'), run: () => void s.call('op', 'docker.install') })}>
                                            <Download /> {t('Install Docker')}
                                        </Button>
                                    </div>
                                )}
                            </div>
                        </Section>
                    ) : (
                        <>
                            <div className="grid grid-cols-2 gap-4 lg:grid-cols-3">
                                <Tile label={t('Services')} value={rows.length}>
                                    {t(':n running', { n: rows.filter((r) => r.status === 'running').length })}
                                </Tile>
                                <Tile label={t('Memory capped at')} value={rows.length === 0 ? '—' : rows.map((r) => r.memory).join(' + ')}>
                                    {t('every service has a limit')}
                                </Tile>
                                <Tile label={t('Docker')} value={(dk.version ?? '').replace(/^Docker version ([0-9.]+).*/, '$1') || '—'}>
                                    {t('its ports on 127.0.0.1 only')}
                                </Tile>
                            </div>
                            <Section
                                flush
                                title={<Title Icon={Container}>{t('Services')}</Title>}
                                description={t('Reachable from this server only: an app reads the address in its .env.')}
                                actions={
                                    can && (
                                        <Button onClick={() => setAdding(true)} disabled={busy}>
                                            <Plus /> {t('Add a service')}
                                        </Button>
                                    )
                                }
                            >
                                {rows.length === 0 ? (
                                    <p className="p-5 text-sm text-muted-foreground">{t('None yet.')}</p>
                                ) : (
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>{t('Service')}</TableHead>
                                                <TableHead className="hidden @3xl:table-cell">{t('Address')}</TableHead>
                                                <TableHead className="hidden @[60rem]:table-cell">{t('Limits')}</TableHead>
                                                <TableHead className="hidden @xl:table-cell">{t('State')}</TableHead>
                                                <TableHead className="text-right">{t('Actions')}</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {rows.map((row) => {
                                                const running = row.status === 'running';

                                                return (
                                                    <TableRow key={row.name}>
                                                        <TableCell className="align-top">
                                                            <span className="font-mono text-[0.8125rem] leading-5 font-medium">{row.name}</span>
                                                            <span className="block text-xs text-muted-foreground [overflow-wrap:anywhere]">
                                                                {row.image}
                                                                {row.app && ` · ${t('for :app', { app: row.app })}`}
                                                            </span>
                                                            <span className="block text-xs text-muted-foreground @[60rem]:hidden">{t(':m memory, :c CPU', { m: row.memory, c: row.cpus })}</span>
                                                            <span className="mt-1 block @xl:hidden">
                                                                <Badge variant={STATUS_TONE[row.status] ?? 'muted'}>{row.status}</Badge>
                                                            </span>
                                                        </TableCell>
                                                        <TableCell className="hidden align-top @3xl:table-cell">
                                                            {row.ports.map((p) => (
                                                                <span key={p.host} className="block font-mono text-[0.8125rem] leading-5">
                                                                    {p.address} <span className="text-xs text-muted-foreground">→ {p.container}</span>
                                                                </span>
                                                            ))}
                                                        </TableCell>
                                                        <TableCell className="hidden align-top text-sm leading-5 @[60rem]:table-cell">
                                                            {t(':m memory, :c CPU', { m: row.memory, c: row.cpus })}
                                                            <span className="block text-xs text-muted-foreground">{t('added :when', { when: ago(row.created_at) })}</span>
                                                        </TableCell>
                                                        <TableCell className="hidden align-top @xl:table-cell">
                                                            <Badge variant={STATUS_TONE[row.status] ?? 'muted'}>{row.status}</Badge>
                                                        </TableCell>
                                                        <TableCell className="align-top [&>div]:-mt-1.5">
                                                            <RowActions
                                                                name={row.name}
                                                                from="lg"
                                                                actions={[
                                                                    {
                                                                        key: 'logs',
                                                                        label: t('Logs'),
                                                                        icon: FileText,
                                                                        run: () => {
                                                                            setLogsOf(row.name);
                                                                            void s.call('opRead', 'dockerLogs', 'docker.logs', { service: row.name, lines: 200 });
                                                                        },
                                                                    },
                                                                    ...(can
                                                                        ? [
                                                                              running
                                                                                  ? { key: 'restart', label: t('Restart'), icon: RotateCw, disabled: busy, run: () => void s.call('op', 'docker.restart', { service: row.name }) }
                                                                                  : { key: 'start', label: t('Start'), icon: Play, disabled: busy, run: () => void s.call('op', 'docker.start', { service: row.name }) },
                                                                              ...(running ? [{ key: 'stop', label: t('Stop'), icon: Square, more: true, disabled: busy, run: () => ask({ title: t('Stop :name?', { name: row.name }), body: t('An app that uses it gets errors until it is started again.'), confirm: t('Stop'), run: () => void s.call('op', 'docker.stop', { service: row.name }) }) }] : []),
                                                                              { key: 'env', label: t('Its .env lines'), icon: KeyRound, more: true, run: () => void s.call('opRead', 'dockerEnv', 'docker.env', { service: row.name }) },
                                                                              { key: 'pull', label: t('Pull the image again'), icon: RefreshCw, more: true, disabled: busy, run: () => void s.call('op', 'docker.pull', { service: row.name }) },
                                                                              { key: 'remove', label: t('Remove…'), icon: Trash2, danger: true, more: true, disabled: busy, run: () => setRemoving(row.name) },
                                                                          ]
                                                                        : []),
                                                                ]}
                                                            />
                                                        </TableCell>
                                                    </TableRow>
                                                );
                                            })}
                                        </TableBody>
                                    </Table>
                                )}
                            </Section>
                        </>
                    )}
                    {adding && <AddService {...props} onClose={() => setAdding(false)} />}
                    {removing && <Remove {...props} name={removing} onClose={() => setRemoving(null)} />}
                    {logsOf && (
                        <Modal title={t('Logs of :name', { name: logsOf })} subtitle={t('Its last 200 lines.')} size="xl" onClose={() => setLogsOf(null)}>
                            <ModalBody>{logs ? <Terminal title={logsOf} lines={String(logs.output ?? logs)} maxHeight="28rem" /> : <p className="text-sm text-muted-foreground">{t('Reading…')}</p>}</ModalBody>
                            <ModalFooter>
                                <Button variant="outline" onClick={() => void s.call('opRead', 'dockerLogs', 'docker.logs', { service: logsOf, lines: 200 })}>
                                    <RefreshCw /> {t('Again')}
                                </Button>
                                <Button onClick={() => setLogsOf(null)}>{t('Close')}</Button>
                            </ModalFooter>
                        </Modal>
                    )}
                </div>
            )}
        </SixGate>
    );
}
