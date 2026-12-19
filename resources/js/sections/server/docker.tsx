import { Boxes, CircleCheck, Container, Download, FileText, FileUp, GitBranch, KeyRound, LogIn, LogOut, Play, Plus, RefreshCw, RotateCw, ScanSearch, Square, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';

import { Choices } from '@/components/choices';
import { Check } from '@/components/details';
import { Field, Fields, Optional } from '@/components/field';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Section } from '@/components/page';
import { RowActions } from '@/components/row-actions';
import { Segmented } from '@/components/segmented';
import { SixGate, SixSaid, Tile, Title } from '@/components/six';
import { Terminal } from '@/components/terminal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { Value } from '@/components/value';
import { ago } from '@/lib/format';
import { t } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import type { SectionProps } from './types';

type Port = { container: number; host: number; address: string; service?: string; protocol?: string };
type Box = { service: string; image: string | null; build: boolean; status?: string };
type Service = {
    name: string;
    kind?: 'preset' | 'image' | 'project';
    status: string;
    image: string | null;
    preset: string | null;
    app: string | null;
    ports: Port[];
    volume: string | null;
    memory: string;
    cpus: string;
    command?: string | null;
    created_at: string;
    updated_at?: string | null;
    source?: { type: 'git' | 'compose'; url?: string; branch?: string; file: string; from?: string };
    containers?: Box[];
};
type Plan = { ok: boolean; containers?: (Box & { ports: { container: number; protocol: string }[] })[]; errors?: string[] };
type Kind = 'preset' | 'image' | 'compose' | 'git';

const STATUS_TONE: Record<string, 'success' | 'medium' | 'high' | 'muted'> = { running: 'success', partial: 'medium', restarting: 'medium', paused: 'medium', exited: 'muted', dead: 'high', 'not created': 'muted' };

// The patterns the API checks with: a value that does not match is not sent.
const RE_NAME = /^[a-z][a-z0-9-]{1,30}[a-z0-9]$/;
const RE_IMAGE = /^(?!.*(\/\/|\.\.))([a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:\d{1,5})?\/)?[a-z0-9]([a-z0-9._/-]{0,198}[a-z0-9])?(:[A-Za-z0-9_][A-Za-z0-9._-]{0,127})?(@sha256:[a-f0-9]{64})?$/;
const RE_PORTS = /^\d{1,5}(,\d{1,5}){0,7}$/;
const RE_CPATH = /^\/(?!.*\.\.)[A-Za-z0-9._/-]{1,200}$/;
const RE_GIT = /^(?!.*\.\.)(https:\/\/[A-Za-z0-9.-]{1,253}(:\d{1,5})?\/|git@[A-Za-z0-9.-]{1,253}:|ssh:\/\/git@[A-Za-z0-9.-]{1,253}(:\d{1,5})?\/)[A-Za-z0-9._~/-]{1,300}$/;
const RE_GITREF = /^(?![-/])(?!.*\.\.)[A-Za-z0-9._/-]{0,99}[A-Za-z0-9._-]$/;
const RE_RELPATH = /^(?![-/])(?!.*\.\.)[A-Za-z0-9._/-]{1,200}$/;
const RE_REGISTRY = /^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:\d{1,5})?$/;

const COMPOSE_EXAMPLE = `services:
  umami:
    image: ghcr.io/umami-software/umami:postgresql-latest
    ports: ["3000"]
    environment:
      DATABASE_URL: postgresql://umami:\${DB_PASSWORD}@db:5432/umami
      APP_SECRET: \${APP_SECRET}
    depends_on: [db]
  db:
    image: postgres:16-alpine
    environment:
      POSTGRES_USER: umami
      POSTGRES_PASSWORD: \${DB_PASSWORD}
    volumes: ["db:/var/lib/postgresql/data"]
volumes:
  db: {}`;

/** NAME=value, a line each: the object the API takes, or why not. */
function parseEnv(text: string): { env: Record<string, string>; error: string | null } {
    const env: Record<string, string> = {};
    for (const raw of text.split('\n')) {
        const line = raw.trim();
        if (line === '' || line.startsWith('#')) continue;
        const at = line.indexOf('=');
        const key = at > 0 ? line.slice(0, at).trim() : '';
        if (!/^[A-Za-z_][A-Za-z0-9_]{0,63}$/.test(key)) return { env, error: t('“:line” is not NAME=value.', { line: line.slice(0, 40) }) };
        env[key] = line.slice(at + 1);
    }

    return { env, error: Object.keys(env).length > 40 ? t('40 variables at most.') : null };
}

function hostOf(image: string): string | null {
    const first = image.split('/')[0];

    return image.includes('/') && (first.includes('.') || first.includes(':') || first === 'localhost') ? first : null;
}

function AddService({ s, onClose }: SectionProps & { onClose: () => void }) {
    const six = s.state.six ?? {};
    const presets: Record<string, any>[] = Array.isArray(six.presets) ? six.presets : [];
    const registries: string[] = six.docker?.registries ?? [];
    const busy = Boolean(s.state.jobRunning) || s.isBusy('op');
    const [kind, setKind] = useState<Kind>('preset');
    const [preset, setPreset] = useState(presets[0]?.name ?? 'mailpit');
    const [name, setName] = useState<string>(presets[0]?.name ?? 'mailpit');
    const [app, setApp] = useState('');
    const [memory, setMemory] = useState('');
    const [cpus, setCpus] = useState('');
    const [tag, setTag] = useState('');
    const [image, setImage] = useState('');
    const [ports, setPorts] = useState('');
    const [volume, setVolume] = useState('');
    const [command, setCommand] = useState('');
    const [compose, setCompose] = useState('');
    const [git, setGit] = useState('');
    const [branch, setBranch] = useState('');
    const [path, setPath] = useState('');
    const [envText, setEnvText] = useState('');
    const [checked, setChecked] = useState<string | null>(null);
    const file = useRef<HTMLInputElement>(null);
    const chosen = presets.find((p) => p.name === preset);
    const { env, error: envError } = parseEnv(envText);
    const project = kind === 'compose' || kind === 'git';

    // What was checked is what is added: a change to the file, its variables or the name asks for a check again.
    const checkKey = JSON.stringify([name, compose, env]);
    const plan: Plan | null = checked === checkKey && six.dockerPlan && typeof six.dockerPlan === 'object' ? six.dockerPlan : null;
    const key: { name: string; public_key: string } | null = six.dockerKey?.name === name ? six.dockerKey : null;
    const host = hostOf(image.trim());

    const valid =
        RE_NAME.test(name) &&
        envError === null &&
        (memory.trim() === '' || /^[1-9]\d{0,4}[mg]$/.test(memory.trim())) &&
        (cpus.trim() === '' || /^\d{1,2}(\.\d{1,2})?$/.test(cpus.trim())) &&
        (kind === 'preset'
            ? Boolean(chosen)
            : kind === 'image'
              ? RE_IMAGE.test(image.trim()) && RE_PORTS.test(ports.trim()) && (volume.trim() === '' || RE_CPATH.test(volume.trim()))
              : kind === 'git'
                ? RE_GIT.test(git.trim()) && (branch.trim() === '' || RE_GITREF.test(branch.trim())) && (path.trim() === '' || RE_RELPATH.test(path.trim()))
                : plan?.ok === true);

    const common = { ...(app.trim() ? { app: app.trim() } : {}), ...(memory.trim() ? { memory: memory.trim() } : {}), ...(cpus.trim() ? { cpus: cpus.trim() } : {}), ...(Object.keys(env).length ? { env } : {}) };
    const add = () => {
        onClose();
        const source =
            kind === 'preset'
                ? { preset, ...(tag.trim() ? { tag: tag.trim() } : {}) }
                : kind === 'image'
                  ? { image: image.trim(), port: ports.trim(), ...(volume.trim() ? { volume: volume.trim() } : {}), ...(command.trim() ? { command: command.trim() } : {}) }
                  : kind === 'git'
                    ? { git: git.trim(), ...(branch.trim() ? { branch: branch.trim() } : {}), ...(path.trim() ? { path: path.trim() } : {}) }
                    : { staged: true };
        void s.call('op', 'docker.add', { name, ...source, ...common });
    };

    const subtitle: Record<Kind, string> = {
        preset: t('A container beside the apps, from a preset: its ports bound to 127.0.0.1, its data in a folder of its own, its memory and CPU capped.'),
        image: t('Any image, a private registry’s too: Cipi writes its compose file — its ports on 127.0.0.1, its data in a folder of its own, its memory and CPU capped.'),
        compose: t('A Compose project of your own: the server reads its file and checks it before anything runs — no privileged container, no capability, no device, no host network, nothing mounted from outside its folder.'),
        git: t('A Compose project from a repository: cloned, its compose file checked, what it builds built here. Pull reads the repository again.'),
    };

    return (
        <Modal title={t('Add a service')} subtitle={subtitle[kind]} size="lg" onClose={onClose}>
            <ModalBody className="grid gap-4">
                <Segmented
                    label={t('What it runs')}
                    value={kind}
                    onChange={(value) => {
                        const next = value as Kind;
                        setKind(next);
                        // A name the preset filled in is the preset's: another kind starts without one, and back to a preset it is filled in again.
                        if (next !== 'preset' && presets.some((p) => p.name === name)) setName('');
                        if (next === 'preset' && name === '') setName(preset);
                    }}
                    options={[
                        { value: 'preset', label: 'Preset', title: t('One of the presets') },
                        { value: 'image', label: 'Image', title: t('Any image, a private registry’s too') },
                        { value: 'compose', label: 'Compose', title: t('A compose file') },
                        { value: 'git', label: 'Git', title: t('A Git repository') },
                    ]}
                />

                <Fields cols="@xl:grid-cols-2">
                    <Field label={t('Name')} htmlFor="dk-name" hint={t('Lower-case letters, digits and -.')}>
                        <Input id="dk-name" className="font-mono" placeholder={kind === 'preset' ? preset : 'analytics'} autoComplete="off" spellCheck={false} value={name} onChange={(e) => setName(e.target.value)} />
                    </Field>
                    <Field
                        label={
                            <>
                                {t('For the app')} <Optional />
                            </>
                        }
                        htmlFor="dk-app"
                        hint={kind === 'preset' ? t('Its .env lines are written for this app.') : t('Shown beside it.')}
                    >
                        <Input id="dk-app" className="font-mono" autoComplete="off" spellCheck={false} value={app} onChange={(e) => setApp(e.target.value)} />
                    </Field>
                </Fields>

                {kind === 'preset' && (
                    <>
                        <Choices label={t('Preset')} cols="@xl:grid-cols-2" value={preset} onChange={(value) => { setPreset(value); if (name === '' || presets.some((p) => p.name === name)) setName(value); }} options={presets.map((p) => ({ value: p.name, title: p.name, text: p.description }))} />
                        {chosen && <p className="font-mono text-xs text-muted-foreground">{`${chosen.image} · ${(chosen.ports as number[]).join(', ')}`}</p>}
                    </>
                )}

                {kind === 'image' && (
                    <Fields cols="@xl:grid-cols-2">
                        <Field label={t('Image')} htmlFor="dk-image" hint={host ? (registries.includes(host) ? t('Docker is signed in to :host.', { host }) : t('A private image of :host needs Docker signed in to it first: Private registries, below.', { host })) : t('vendor/name:tag — a tag of its own changes only when you say so.')}>
                            <Input id="dk-image" className="font-mono" placeholder="ghcr.io/acme/worker:1.4" autoComplete="off" spellCheck={false} value={image} onChange={(e) => setImage(e.target.value)} />
                        </Field>
                        <Field label={t('Ports')} htmlFor="dk-ports" hint={t('What it listens on in its container; each gets a port of this server on 127.0.0.1.')}>
                            <Input id="dk-ports" className="font-mono" placeholder="8080" autoComplete="off" spellCheck={false} value={ports} onChange={(e) => setPorts(e.target.value)} />
                        </Field>
                        <Field
                            label={
                                <>
                                    {t('Data folder')} <Optional />
                                </>
                            }
                            htmlFor="dk-volume"
                            hint={t('The folder of the container whose content is kept.')}
                        >
                            <Input id="dk-volume" className="font-mono" placeholder="/data" autoComplete="off" spellCheck={false} value={volume} onChange={(e) => setVolume(e.target.value)} />
                        </Field>
                        <Field
                            label={
                                <>
                                    {t('Command')} <Optional />
                                </>
                            }
                            htmlFor="dk-command"
                        >
                            <Input id="dk-command" className="font-mono" placeholder="worker --queue=pdf" autoComplete="off" spellCheck={false} value={command} onChange={(e) => setCommand(e.target.value)} />
                        </Field>
                    </Fields>
                )}

                {kind === 'compose' && (
                    <div className="grid gap-3">
                        <Field label={t('Compose file')} htmlFor="dk-compose" hint={t('Its ports become Cipi’s on 127.0.0.1; ./folders are the project’s own; ${VARIABLES} take the values below.')}>
                            <Textarea
                                id="dk-compose"
                                rows={12}
                                wrap="off"
                                className="scrollbar-thin overflow-x-auto font-mono text-[0.8125rem] leading-5 whitespace-pre"
                                placeholder={COMPOSE_EXAMPLE}
                                spellCheck={false}
                                value={compose}
                                onChange={(e) => setCompose(e.target.value)}
                            />
                        </Field>
                        <div className="flex flex-wrap gap-2">
                            <input
                                ref={file}
                                type="file"
                                accept=".yml,.yaml,text/yaml,application/yaml"
                                className="hidden"
                                onChange={async (e) => {
                                    const f = e.target.files?.[0];
                                    if (f && f.size <= 256 * 1024) setCompose(await f.text());
                                    e.target.value = '';
                                }}
                            />
                            <Button variant="outline" onClick={() => file.current?.click()}>
                                <FileUp /> {t('Load a file…')}
                            </Button>
                            <Button
                                variant="outline"
                                disabled={busy || !RE_NAME.test(name) || compose.trim() === '' || envError !== null}
                                onClick={() => {
                                    setChecked(checkKey);
                                    void s.call('op', 'docker.stage', { service: name, compose, ...(Object.keys(env).length ? { env } : {}) }, 'dockerPlan');
                                }}
                            >
                                <ScanSearch /> {t('Check')}
                            </Button>
                        </div>
                        {plan?.ok === false && (
                            <Notice type="warn" title={t('Not taken: what the file asks that a project may not do')}>
                                <ul className="list-disc pl-4 font-mono text-[0.8125rem] leading-5 [overflow-wrap:anywhere]">
                                    {(plan.errors ?? []).map((e) => (
                                        <li key={e}>{e}</li>
                                    ))}
                                </ul>
                            </Notice>
                        )}
                        {plan?.ok && (
                            <Notice type="success" title={t('Taken: what it will run')}>
                                <ul className="grid gap-0.5 text-[0.8125rem] leading-5">
                                    {(plan.containers ?? []).map((c) => (
                                        <li key={c.service} className="[overflow-wrap:anywhere]">
                                            <span className="font-mono font-medium">{c.service}</span> <span className="text-muted-foreground">· {c.build ? t('built here') : c.image}</span>
                                            {c.ports.length > 0 && <span className="text-muted-foreground"> · {t('ports :list on 127.0.0.1', { list: c.ports.map((p) => p.container + (p.protocol === 'udp' ? '/udp' : '')).join(', ') })}</span>}
                                        </li>
                                    ))}
                                </ul>
                            </Notice>
                        )}
                        {compose.trim() !== '' && !plan && <p className="text-xs text-muted-foreground">{t('Check it first: the server says what it would run, or each thing it will not take.')}</p>}
                    </div>
                )}

                {kind === 'git' && (
                    <div className="grid gap-3">
                        <Fields cols="@xl:grid-cols-[2fr_1fr]">
                            <Field label={t('Repository')} htmlFor="dk-git" hint={t('https:// for a public one; git@… for a private one, read with its deploy key.')}>
                                <Input id="dk-git" className="font-mono" placeholder="git@github.com:acme/stack.git" autoComplete="off" spellCheck={false} value={git} onChange={(e) => setGit(e.target.value)} />
                            </Field>
                            <Field
                                label={
                                    <>
                                        {t('Branch')} <Optional />
                                    </>
                                }
                                htmlFor="dk-branch"
                            >
                                <Input id="dk-branch" className="font-mono" placeholder="main" autoComplete="off" spellCheck={false} value={branch} onChange={(e) => setBranch(e.target.value)} />
                            </Field>
                        </Fields>
                        <Field
                            label={
                                <>
                                    {t('Compose file')} <Optional />
                                </>
                            }
                            htmlFor="dk-path"
                            hint={t('Its path in the repository, or its folder; otherwise compose.yml at the top.')}
                        >
                            <Input id="dk-path" className="font-mono" placeholder="deploy/compose.yml" autoComplete="off" spellCheck={false} value={path} onChange={(e) => setPath(e.target.value)} />
                        </Field>
                        {git.trim().startsWith('https://') ? null : (
                            <div className="grid gap-2">
                                {key ? (
                                    <>
                                        <Value value={key.public_key} wrap label={t('Copy the deploy key')} />
                                        <p className="text-xs leading-relaxed text-muted-foreground">{t('Add it to the repository’s deploy keys — on GitHub: Settings → Deploy keys → Add, read access — then add the project.')}</p>
                                    </>
                                ) : (
                                    <div>
                                        <Button variant="outline" disabled={busy || !RE_NAME.test(name)} onClick={() => void s.call('op', 'docker.key', { service: name }, 'dockerKey')}>
                                            <KeyRound /> {t('Its deploy key')}
                                        </Button>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                )}

                <Fields cols={kind === 'preset' ? 'grid-cols-3' : 'grid-cols-2'}>
                    <Field
                        label={
                            <>
                                {t('Memory')} <Optional />
                            </>
                        }
                        htmlFor="dk-memory"
                        hint={project ? t('Of each container that sets none.') : undefined}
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
                        hint={project ? t('Of each container that sets none.') : undefined}
                    >
                        <Input id="dk-cpus" className="font-mono" placeholder="1" value={cpus} onChange={(e) => setCpus(e.target.value)} />
                    </Field>
                    {kind === 'preset' && (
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
                    )}
                </Fields>
                <Field
                    label={
                        <>
                            {project ? t('Values for its ${VARIABLES}') : t('Variables')} <Optional />
                        </>
                    }
                    htmlFor="dk-env"
                    hint={t('NAME=value, a line each. Kept on the server in a file root alone reads.')}
                    error={envError}
                >
                    <Textarea id="dk-env" rows={3} className="font-mono text-[0.8125rem] leading-5" placeholder={project ? 'DB_PASSWORD=…\nAPP_SECRET=…' : 'TZ=Europe/Rome'} spellCheck={false} autoComplete="off" value={envText} onChange={(e) => setEnvText(e.target.value)} />
                </Field>
            </ModalBody>
            <ModalFooter>
                <Button variant="outline" onClick={onClose}>
                    {t('Cancel')}
                </Button>
                <Button disabled={!valid || busy} onClick={add}>
                    <Plus /> {t('Add')}
                </Button>
            </ModalFooter>
        </Modal>
    );
}

function Remove({ s, row, onClose }: SectionProps & { row: Service; onClose: () => void }) {
    const [purge, setPurge] = useState(false);
    const project = row.kind === 'project';

    return (
        <Modal title={t('Remove :name?', { name: row.name })} subtitle={project ? t('Its containers are stopped and deleted, with the images it built here.') : t('The container is stopped and deleted.')} onClose={onClose}>
            <ModalBody>
                <Check checked={purge} onCheckedChange={(on) => setPurge(on === true)}>
                    <span className="block font-medium">{t('Delete its data too')}</span>
                    <span className="block text-xs leading-relaxed text-muted-foreground">
                        {project ? t('Its folder, its volumes and its deploy key. Otherwise they stay, and a project added again with the same name finds them.') : t('Otherwise its folder stays, and a service added again with the same name finds it.')}
                    </span>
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
                        void s.call('op', 'docker.remove', { service: row.name, purge });
                    }}
                >
                    {purge ? t('Remove with its data') : t('Remove')}
                </Button>
            </ModalFooter>
        </Modal>
    );
}

function SignIn({ s, onClose }: SectionProps & { onClose: () => void }) {
    const [registry, setRegistry] = useState('');
    const [username, setUsername] = useState('');
    const [password, setPassword] = useState('');
    const valid = RE_REGISTRY.test(registry.trim()) && /^[A-Za-z0-9_][^\s:]{0,199}$/.test(username.trim()) && password !== '' && !/[\x00-\x1f\x7f]/.test(password);

    return (
        <Modal title={t('Sign in to a registry')} subtitle={t('Docker signs in once; then its private images can be added, as a service or in a project. The password or token goes to docker login on the server and stays there.')} onClose={onClose}>
            <ModalBody className="grid gap-4">
                <Field label={t('Registry')} htmlFor="dk-registry" hint={t('Its host: ghcr.io, registry.gitlab.com, docker.io.')}>
                    <Input id="dk-registry" className="font-mono" placeholder="ghcr.io" autoComplete="off" spellCheck={false} value={registry} onChange={(e) => setRegistry(e.target.value)} />
                </Field>
                <Fields cols="@lg:grid-cols-2">
                    <Field label={t('User')} htmlFor="dk-reg-user">
                        <Input id="dk-reg-user" className="font-mono" autoComplete="off" spellCheck={false} value={username} onChange={(e) => setUsername(e.target.value)} />
                    </Field>
                    <Field label={t('Password or token')} htmlFor="dk-reg-pass" hint={t('A token that reads packages is enough.')}>
                        <Input id="dk-reg-pass" type="password" className="font-mono" autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} />
                    </Field>
                </Fields>
            </ModalBody>
            <ModalFooter>
                <Button variant="outline" onClick={onClose}>
                    {t('Cancel')}
                </Button>
                <Button
                    disabled={!valid}
                    onClick={() => {
                        const secret = password;
                        setPassword('');
                        onClose();
                        void s.call('op', 'docker.login', { registry: registry.trim(), username: username.trim(), password: secret });
                    }}
                >
                    <LogIn /> {t('Sign in')}
                </Button>
            </ModalFooter>
        </Modal>
    );
}

function Logs({ s, row, onClose }: SectionProps & { row: Service; onClose: () => void }) {
    const logs = s.state.six?.dockerLogs;
    const boxes = row.kind === 'project' ? (row.containers ?? []).map((c) => c.service) : [];
    const [only, setOnly] = useState('');
    const read = (container: string) => void s.call('opRead', 'dockerLogs', 'docker.logs', { service: row.name, lines: 200, ...(container ? { container } : {}) });

    return (
        <Modal title={t('Logs of :name', { name: row.name })} subtitle={boxes.length ? t('Its last 200 lines, of all its containers or of one.') : t('Its last 200 lines.')} size="xl" onClose={onClose}>
            <ModalBody className="grid gap-3">
                {boxes.length > 1 && (
                    <Segmented
                        label={t('Container')}
                        value={only}
                        onChange={(value) => {
                            setOnly(value);
                            read(value);
                        }}
                        options={[{ value: '', label: 'All' }, ...boxes.map((b) => ({ value: b, label: b }))]}
                    />
                )}
                {logs ? <Terminal title={only || row.name} lines={String(logs.output ?? logs)} maxHeight="28rem" /> : <p className="text-sm text-muted-foreground">{t('Reading…')}</p>}
            </ModalBody>
            <ModalFooter>
                <Button variant="outline" onClick={() => read(only)}>
                    <RefreshCw /> {t('Again')}
                </Button>
                <Button onClick={onClose}>{t('Close')}</Button>
            </ModalFooter>
        </Modal>
    );
}

function from(row: Service): string {
    if (row.kind !== 'project') return row.image ?? '';
    const src = row.source;
    if (src?.type === 'git') return `${(src.url ?? '').replace(/^(https:\/\/|git@|ssh:\/\/git@)/, '').replace(/\.git$/, '')}${src.branch ? ` · ${src.branch}` : ''}`;

    return t('a compose file');
}

/** Server → Docker: services beside the apps — presets, any image, Compose projects from Git or a file — on 127.0.0.1 only. */
export function ServerDocker(props: SectionProps) {
    const { s, ask } = props;
    const six = s.state.six ?? {};
    const dk = six.docker;
    const rows: Service[] = dk?.services ?? [];
    const registries: string[] = dk?.registries ?? [];
    const can = Boolean(s.data.canManage);
    const busy = Boolean(s.state.jobRunning);
    const [adding, setAdding] = useState(false);
    const [signingIn, setSigningIn] = useState(false);
    const [removing, setRemoving] = useState<Service | null>(null);
    const [logsOf, setLogsOf] = useState<Service | null>(null);
    const containers = rows.reduce((n, r) => n + (r.kind === 'project' ? (r.containers?.length ?? 0) : 1), 0);

    return (
        <SixGate s={s} section="docker" feature="Docker services">
            {dk && (
                <div className="grid gap-4">
                    <SixSaid s={s} />
                    {!dk.installed ? (
                        <Section title={<Title Icon={Container}>{t('Docker')}</Title>} description={t('For what an app needs beside it that is not a database or a cache Cipi runs: a mail catcher for a staging app, a PDF engine, a message broker — any image, or a Compose project of your own.')}>
                            <div className="grid gap-3">
                                <p className="text-sm text-muted-foreground">{t('Not installed on this server. Installing it changes nothing for the apps; every port a service opens is bound to 127.0.0.1.')}</p>
                                {can && (
                                    <div>
                                        <Button disabled={busy} onClick={() => ask({ title: t('Install Docker?'), body: t('Docker from Ubuntu’s own packages, with logs rotated and ports kept to this server.'), confirm: t('Install'), run: () => void s.call('op', 'docker.install') })}>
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
                                    {t(':n running, :c containers', { n: rows.filter((r) => r.status === 'running').length, c: containers })}
                                </Tile>
                                <Tile label={t('Every container capped')} value={rows.length === 0 ? '—' : t(':n limits', { n: containers })}>
                                    {t('memory, CPU and processes')}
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
                                                const running = row.status === 'running' || row.status === 'partial';
                                                const project = row.kind === 'project';
                                                const limits = project ? t(':m memory, :c CPU each', { m: row.memory, c: row.cpus }) : t(':m memory, :c CPU', { m: row.memory, c: row.cpus });

                                                return (
                                                    <TableRow key={row.name}>
                                                        <TableCell className="min-w-[11rem] align-top whitespace-normal">
                                                            <span className="flex items-center gap-1.5">
                                                                {project && <Boxes className="size-3.5 shrink-0 text-muted-foreground" aria-label={t('Compose project')} />}
                                                                <span className="font-mono text-[0.8125rem] leading-5 font-medium">{row.name}</span>
                                                            </span>
                                                            <span className="block text-xs text-muted-foreground [overflow-wrap:anywhere]">
                                                                {project && row.source?.type === 'git' && <GitBranch className="mr-1 inline size-3 align-[-2px]" />}
                                                                {from(row)}
                                                                {row.app && ` · ${t('for :app', { app: row.app })}`}
                                                            </span>
                                                            {project && (
                                                                <span className="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-xs">
                                                                    {(row.containers ?? []).map((c) => (
                                                                        <span key={c.service} className="inline-flex items-center gap-1 [overflow-wrap:anywhere]" title={c.build ? t('built here') : (c.image ?? '')}>
                                                                            <span className={c.status === 'running' ? 'size-1.5 rounded-full bg-signal' : 'size-1.5 rounded-full bg-muted-foreground/50'} aria-hidden />
                                                                            <span className="font-mono">{c.service}</span>
                                                                        </span>
                                                                    ))}
                                                                </span>
                                                            )}
                                                            {row.ports.length > 0 && (
                                                                <span className="mt-0.5 block font-mono text-xs leading-5 @3xl:hidden">
                                                                    {row.ports.map((p) => (
                                                                        <span key={p.host} className="mr-3 inline">
                                                                            <span className="whitespace-nowrap">{p.address}</span>{' '}
                                                                            <span className="whitespace-nowrap text-muted-foreground">
                                                                                → {p.service ? `${p.service}:` : ''}
                                                                                {p.container}
                                                                            </span>{' '}
                                                                        </span>
                                                                    ))}
                                                                </span>
                                                            )}
                                                            <span className="block text-xs text-muted-foreground @[60rem]:hidden">{limits}</span>
                                                            <span className="mt-1 block @xl:hidden">
                                                                <Badge variant={STATUS_TONE[row.status] ?? 'muted'}>{row.status}</Badge>
                                                            </span>
                                                        </TableCell>
                                                        <TableCell className="hidden align-top @3xl:table-cell">
                                                            {row.ports.length === 0 && <span className="text-xs text-muted-foreground">{t('none published')}</span>}
                                                            {row.ports.map((p) => (
                                                                <span key={p.host} className="block font-mono text-[0.8125rem] leading-5 whitespace-nowrap">
                                                                    {p.address}{' '}
                                                                    <span className="text-xs text-muted-foreground">
                                                                        → {p.service ? `${p.service}:` : ''}
                                                                        {p.container}
                                                                    </span>
                                                                </span>
                                                            ))}
                                                        </TableCell>
                                                        <TableCell className="hidden align-top text-sm leading-5 @[60rem]:table-cell">
                                                            {limits}
                                                            <span className="block text-xs text-muted-foreground">{row.updated_at ? t('updated :when', { when: ago(row.updated_at) }) : t('added :when', { when: ago(row.created_at) })}</span>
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
                                                                            setLogsOf(row);
                                                                            void s.call('opRead', 'dockerLogs', 'docker.logs', { service: row.name, lines: 200 });
                                                                        },
                                                                    },
                                                                    ...(can
                                                                        ? [
                                                                              running
                                                                                  ? { key: 'restart', label: t('Restart'), icon: RotateCw, disabled: busy, run: () => void s.call('op', 'docker.restart', { service: row.name }) }
                                                                                  : { key: 'start', label: t('Start'), icon: Play, disabled: busy, run: () => void s.call('op', 'docker.start', { service: row.name }) },
                                                                              ...(running ? [{ key: 'stop', label: t('Stop'), icon: Square, more: true, disabled: busy, run: () => ask({ title: t('Stop :name?', { name: row.name }), body: t('An app that uses it gets errors until it is started again.'), confirm: t('Stop'), run: () => void s.call('op', 'docker.stop', { service: row.name }) }) }] : []),
                                                                              { key: 'env', label: row.kind === 'preset' || (!row.kind && row.preset) ? t('Its .env lines') : t('Its variables'), icon: KeyRound, more: true, run: () => void s.call('opRead', 'dockerEnv', 'docker.env', { service: row.name }) },
                                                                              {
                                                                                  key: 'pull',
                                                                                  label: project ? (row.source?.type === 'git' ? t('Update from the repository') : t('Pull and rebuild')) : t('Pull the image again'),
                                                                                  icon: RefreshCw,
                                                                                  more: true,
                                                                                  disabled: busy,
                                                                                  run: () => void s.call('op', 'docker.pull', { service: row.name }),
                                                                              },
                                                                              { key: 'remove', label: t('Remove…'), icon: Trash2, danger: true, more: true, disabled: busy, run: () => setRemoving(row) },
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
                            <Section
                                title={<Title Icon={KeyRound}>{t('Private registries')}</Title>}
                                description={tx('Where Docker is signed in: their private images can be added, as a service or in a project. The credentials stay in root’s Docker configuration on the server.')}
                                actions={
                                    can && (
                                        <Button variant="outline" onClick={() => setSigningIn(true)} disabled={busy}>
                                            <LogIn /> {t('Sign in to a registry')}
                                        </Button>
                                    )
                                }
                            >
                                {registries.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">{t('None: public images only.')}</p>
                                ) : (
                                    <ul className="grid gap-2">
                                        {registries.map((r) => (
                                            <li key={r} className="flex min-h-9 items-center gap-2 border border-border px-3">
                                                <CircleCheck className="size-4 shrink-0 text-signal" />
                                                <span className="min-w-0 flex-1 truncate font-mono text-[0.8125rem]">{r}</span>
                                                {can && (
                                                    <Button variant="ghost" size="sm" disabled={busy} onClick={() => ask({ title: t('Sign out of :r?', { r }), body: t('Its credentials leave the server. What runs keeps running; a pull of its private images fails until Docker signs in again.'), confirm: t('Sign out'), run: () => void s.call('op', 'docker.logout', { registry: r }) })}>
                                                        <LogOut /> {t('Sign out')}
                                                    </Button>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </Section>
                        </>
                    )}
                    {adding && <AddService {...props} onClose={() => setAdding(false)} />}
                    {signingIn && <SignIn {...props} onClose={() => setSigningIn(false)} />}
                    {removing && <Remove {...props} row={removing} onClose={() => setRemoving(null)} />}
                    {logsOf && <Logs {...props} row={logsOf} onClose={() => setLogsOf(null)} />}
                </div>
            )}
        </SixGate>
    );
}
