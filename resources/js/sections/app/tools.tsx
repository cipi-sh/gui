import { Link } from '@inertiajs/react';
import { Check as CheckIcon, Code, Pencil, Play, Plus, SquareTerminal, X } from 'lucide-react';

import { Hint } from '@/components/details';
import { Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { t, tServer } from '@/lib/i18n';

import type { SectionProps } from './types';

/** The one-click commands above the Artisan and Commands inputs: one list for everyone on the panel, edited by its admins. */
function Presets({ s, ask, presets, use }: SectionProps & { presets: string[]; use: string }) {
    const st = s.state;
    const d = s.data;
    const view = d.tab;
    const kind: string = view.preset_kind;
    const editing = st.presetEditing === kind;
    const artisan = kind === 'artisan';

    return (
        <div className="mb-4">
            <div className="flex flex-wrap items-center gap-1.5">
                {presets.length === 0 && (
                    <span className="text-sm text-muted-foreground">
                        {t('No saved commands.')}
                        {d.canEditPresets && !editing ? ` ${t('Add the ones your team runs.')}` : ''}
                    </span>
                )}
                {presets.map((preset) =>
                    editing ? (
                        <span key={preset} className="inline-flex h-7 items-center gap-1 border border-border bg-muted/40 pr-1 pl-2 font-mono text-xs">
                            {preset}
                            <button
                                type="button"
                                className="text-muted-foreground hover:text-danger"
                                title={t('Remove :command from the list', { command: preset })}
                                aria-label={t('Remove :command from the list', { command: preset })}
                                onClick={() => void s.call('removePreset', kind, preset)}
                            >
                                <X className="size-3.5" />
                            </button>
                        </span>
                    ) : (
                        <button key={preset} type="button" className="inline-flex h-7 items-center border border-border px-2 font-mono text-xs hover:border-signal hover:bg-signal-soft" onClick={() => void s.call(use, preset)}>
                            {preset}
                        </button>
                    ),
                )}
                {d.canEditPresets && (
                    <Button variant="ghost" size="sm" className="h-7" onClick={() => void s.call('editPresets', kind)}>
                        {editing ? <CheckIcon /> : <Pencil />} {editing ? t('Done') : t('Edit list')}
                    </Button>
                )}
            </div>
            {editing && (
                <div className="mt-3 border border-border bg-muted/30 p-3">
                    <form
                        className="flex items-center gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('addPreset', kind);
                        }}
                    >
                        <span className="shrink-0 font-mono text-sm text-muted-foreground">{artisan ? 'php artisan' : '$'}</span>
                        <Input
                            className="font-mono"
                            value={st.presetDraft ?? ''}
                            onChange={(e) => s.set('presetDraft', e.target.value)}
                            maxLength={view.preset_max}
                            placeholder={view.preset_placeholder}
                            autoComplete="off"
                            aria-label={t('Command to save')}
                        />
                        <Button type="submit" variant="outline" className="shrink-0">
                            <Plus /> {t('Save command')}
                        </Button>
                    </form>
                    {s.error('presetDraft') && <p className="mt-1 text-xs text-destructive">{tServer(s.error('presetDraft'))}</p>}
                    <Hint className="mt-2">
                        {artisan
                            ? t('One list for every app and everyone on the panel.')
                            : t('One list for every :type app and everyone on the panel — each type of app has its own.', { type: view.preset_label })}{' '}
                        {t('Leave the box empty to save what is in the input below.')}{' '}
                        {d.presetsCustom?.[kind] && (
                            <button
                                type="button"
                                className="text-signal underline-offset-2 hover:underline"
                                onClick={() =>
                                    ask({
                                        title: t('Restore the default list?'),
                                        body: t('The commands you added are removed and the ones you removed come back.'),
                                        confirm: t('Restore defaults'),
                                        run: () => void s.call('resetPresets', kind),
                                    })
                                }
                            >
                                {t('Restore the defaults')}
                            </button>
                        )}
                    </Hint>
                </div>
            )}
        </div>
    );
}

function Prompt({ s, prefix, field, run, placeholder, label }: { s: SectionProps['s']; prefix: string; field: string; run: string; placeholder: string; label: string }) {
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                void s.call(run);
            }}
        >
            <div className="flex items-center gap-2 border border-[#232d27] bg-terminal px-3 py-1.5 text-[#E6EDE7] focus-within:border-lime">
                <span className="shrink-0 font-mono text-sm text-[#A3E635]">{prefix}</span>
                <input
                    className="min-w-0 flex-1 bg-transparent py-1.5 font-mono text-sm outline-none placeholder:text-[#6f7b73]"
                    value={s.state[field] ?? ''}
                    onChange={(e) => s.set(field, e.target.value)}
                    placeholder={placeholder}
                    autoComplete="off"
                    spellCheck={false}
                    aria-label={label}
                />
                <Button type="submit" size="sm" disabled={s.isBusy(run)}>
                    <Play /> {t('Run')}
                </Button>
            </div>
            {s.error(field) && <p className="mt-1 text-xs text-destructive">{tServer(s.error(field))}</p>}
        </form>
    );
}

export function Artisan({ s, ask }: SectionProps) {
    return (
        <Section
            title={
                <span className="flex items-center gap-2">
                    <SquareTerminal className="size-4" /> Artisan
                </span>
            }
            description={t('Runs as the app user in the current release. Interactive commands like tinker are refused.')}
        >
            <Presets s={s} ask={ask} presets={s.data.artisanPresets ?? []} use="useArtisanPreset" />
            <Prompt s={s} prefix="php artisan" field="artisanCommand" run="runArtisan" placeholder="migrate --force" label={t('Artisan command')} />
        </Section>
    );
}

const RUNS: Record<string, string> = {
    wordpress: 'WP-CLI (wp), composer, file tools.',
    symfony: 'the console (php bin/console), composer, npm, file tools.',
    node: 'npm, node, file tools.',
    'laravel-rust': 'npm for the frontend, file tools.',
    'laravel-go': 'npm for the frontend, file tools.',
    custom: 'composer, git, php, file tools.',
};

export function Commands({ s, ask }: SectionProps) {
    const st = s.state;
    const d = s.data;
    const type = d.appType;
    const app = st.app.app;
    const presets: string[] = d.runPresets ?? [];
    const allowed: string[] = st.runAllowedCommands ?? [];

    return (
        <Section
            title={
                <span className="flex items-center gap-2">
                    <Code className="size-4" /> {t('Commands')}
                </span>
            }
            description={
                <>
                    {t("Whitelisted, non-interactive commands, run as the app's user in")}{' '}
                    {type === 'custom' ? (
                        <>
                            {t("the app's folder")} (<code className="font-mono">/home/{app}/htdocs</code>)
                        </>
                    ) : (
                        <>
                            {t('the release being served')} (<code className="font-mono">/home/{app}/current</code>)
                        </>
                    )}{' '}
                    — {t(RUNS[type] ?? 'composer, npm, file tools.')}
                </>
            }
        >
            {st.runUnsupported ? (
                <Hint className="text-sm">{t('Needs an up-to-date Cipi on the server (sudo cipi self-update && sudo cipi api update) and the apps-run ability.')}</Hint>
            ) : (
                <>
                    <Presets s={s} ask={ask} presets={presets} use="useRunPreset" />
                    <Prompt s={s} prefix="$" field="runCommand" run="runAppCommand" placeholder={presets[0] ?? 'ls -al'} label={t('Command')} />
                    {type === 'wordpress' && (
                        <Hint className="mt-3">
                            {t('wp is WP-CLI: where it is not on the server yet, install it from')} {d.tab.packages_url ? <Link href={d.tab.packages_url}>{t('Server → Packages')}</Link> : t('Server → Packages')}.{' '}
                            {t('Its interactive commands — wp shell, wp db cli, anything that opens an editor — are refused.')}
                        </Hint>
                    )}
                    {st.runLoaded && allowed.length > 0 && (
                        <details className="mt-4 text-sm">
                            <summary className="cursor-pointer text-muted-foreground hover:text-foreground">{t('Allowed programs (:count)', { count: allowed.length })}</summary>
                            <div className="mt-2 flex flex-wrap gap-1.5">
                                {allowed.map((command) => (
                                    <Badge key={command} variant="muted" className="font-mono">
                                        {command}
                                    </Badge>
                                ))}
                            </div>
                            {(st.runNotes ?? []).length > 0 && (
                                <ul className="mt-2 list-disc pl-4 text-xs text-muted-foreground">
                                    {st.runNotes.map((note: string) => (
                                        <li key={note}>{tServer(note)}</li>
                                    ))}
                                </ul>
                            )}
                        </details>
                    )}
                </>
            )}
        </Section>
    );
}

export function AuthJson({ s, ask }: SectionProps) {
    const st = s.state;

    return (
        <Section
            title="Composer auth.json"
            description={t('Credentials for private Composer repositories (Nova, Spark, Satis…), shared across releases. Not the same as HTTP basic auth.')}
            actions={st.authJsonLoaded && <Badge variant={st.authJsonExists ? 'success' : 'muted'}>{st.authJsonExists ? 'shared/auth.json' : t('Not created')}</Badge>}
        >
            {st.authJsonUnsupported ? (
                <Hint className="text-sm">{t('Needs an up-to-date Cipi on the server (sudo cipi self-update && sudo cipi api update) and the apps-auth ability.')}</Hint>
            ) : !st.authJsonLoaded ? (
                <Skeleton className="h-48 w-full" />
            ) : (
                <>
                    <Textarea rows={14} className="font-mono text-xs" value={st.authJsonContent ?? ''} onChange={(e) => s.set('authJsonContent', e.target.value)} spellCheck={false} aria-label="auth.json" />
                    {s.error('authJsonContent') && <p className="mt-1 text-xs text-destructive">{tServer(s.error('authJsonContent'))}</p>}
                    <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-muted-foreground">{st.authJsonExists ? t('Saving replaces the whole file.') : t('Edit the template, then create the file.')}</p>
                        <div className="flex gap-2">
                            {st.authJsonExists && (
                                <Button variant="ghost" onClick={() => ask({ title: t('Delete shared/auth.json for this app?'), confirm: t('Delete'), danger: true, run: () => void s.call('deleteAuthJson') })}>
                                    {t('Delete')}
                                </Button>
                            )}
                            <Button disabled={s.isBusy('saveAuthJson')} onClick={() => void s.call('saveAuthJson')}>
                                {st.authJsonExists ? t('Save') : t('Create auth.json')}
                            </Button>
                        </div>
                    </div>
                </>
            )}
        </Section>
    );
}
