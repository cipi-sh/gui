import { KeyRound, ShieldCheck } from 'lucide-react';

import { Hint } from '@/components/details';
import { Field } from '@/components/field';
import { Section } from '@/components/page';
import { Secret, SecretList } from '@/components/secret';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { bind } from '@/lib/bind';
import { t, tServer } from '@/lib/i18n';

import type { SectionProps } from './types';

export function Access({ s, ask }: SectionProps) {
    const st = s.state;
    const b = bind(s);
    const auth = st.basicAuth;
    const agent = st.basicAuthAgent;
    const agentPublic = Boolean(agent?.public);
    const agentProtected = (agent?.mode ?? 'public') === 'protected';
    const df = st.disableFunctions;
    const disabled: string[] = df?.functions ?? [];
    const suggested: string[] = df?.suggested ?? [];
    const canEdit = Boolean(st.can?.edit);

    return (
        <div className="grid items-start gap-4 lg:grid-cols-2">
            <Section
                title={
                    <span className="flex items-center gap-2">
                        <KeyRound className="size-4" /> {t('HTTP basic auth')}
                    </span>
                }
                description={t('Put a password in front of the whole site — staging, previews, launches.')}
                actions={auth !== null && auth !== undefined && <Badge variant={auth.enabled ? 'success' : 'muted'}>{auth.enabled ? t('Enabled') : t('Off')}</Badge>}
            >
                {auth === null || auth === undefined ? (
                    <Skeleton className="h-24 w-full" />
                ) : auth.enabled ? (
                    <div className="grid gap-4">
                        <p className="text-sm">
                            {t('Users:')} <span className="font-mono">{(auth.users ?? []).join(', ') || '—'}</span>
                        </p>
                        {st.generatedPassword && (
                            <div className="border border-signal/50 p-3">
                                <p className="mb-2 text-sm font-medium">{t('Generated password — shown once')}</p>
                                <SecretList>
                                    <Secret label={t('Password')} value={st.generatedPassword} />
                                </SecretList>
                            </div>
                        )}
                        {agent !== null && agent !== undefined && (
                            <div className="border border-border p-3">
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium">{t('cipi/agent routes')}</p>
                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                            {agentPublic ? (
                                                <>
                                                    <span className="font-mono">{agent.prefix ?? '/cipi/'}</span>{' '}
                                                    {t('stays reachable without the password: the Git webhook, the health endpoint and MCP check their own tokens, and a Git provider cannot send this password.')}
                                                </>
                                            ) : agentProtected ? (
                                                t('Behind basic auth too: Git webhooks and MCP clients get 401 until they can send the password.')
                                            ) : (
                                                t('Left out of basic auth once the live release has cipi/agent — checked again after every deploy.')
                                            )}
                                        </p>
                                    </div>
                                    <Badge variant={agentPublic ? 'success' : agentProtected ? 'medium' : 'muted'}>{agentPublic ? t('Public') : agentProtected ? t('Protected') : t('No agent')}</Badge>
                                </div>
                                {canEdit && (
                                    <div className="mt-3">
                                        {agentProtected ? (
                                            <Button variant="outline" size="sm" onClick={() => void s.call('setBasicAuthAgent', 'public')}>
                                                {t('Leave the agent out of basic auth')}
                                            </Button>
                                        ) : (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    ask({
                                                        title: t('Keep the agent behind basic auth?'),
                                                        body: t('Git webhooks and MCP clients will get 401.'),
                                                        confirm: t('Protect the agent too'),
                                                        run: () => void s.call('setBasicAuthAgent', 'protected'),
                                                    })
                                                }
                                            >
                                                {t('Protect the agent too')}
                                            </Button>
                                        )}
                                    </div>
                                )}
                            </div>
                        )}
                        {canEdit && (
                            <div>
                                <Button variant="outline" onClick={() => ask({ title: t('Remove the password prompt from this site?'), confirm: t('Disable basic auth'), danger: true, run: () => void s.call('disableBasicAuth') })}>
                                    {t('Disable basic auth')}
                                </Button>
                            </div>
                        )}
                    </div>
                ) : canEdit ? (
                    <form
                        className="grid gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('enableBasicAuth');
                        }}
                    >
                        <div className="grid items-start gap-4 sm:grid-cols-2">
                            <Field label={t('Username')} htmlFor="ba-user" error={s.error('basicAuthUser')}>
                                <Input id="ba-user" {...b.text('basicAuthUser')} autoComplete="off" />
                            </Field>
                            <Field label={t('Password')} htmlFor="ba-pass" error={s.error('basicAuthPassword')}>
                                <Input id="ba-pass" type="password" {...b.text('basicAuthPassword')} placeholder={t('Leave empty to generate')} autoComplete="new-password" />
                            </Field>
                        </div>
                        <div>
                            <Button type="submit" disabled={s.isBusy('enableBasicAuth')}>
                                {t('Enable basic auth')}
                            </Button>
                        </div>
                    </form>
                ) : (
                    <p className="text-sm text-muted-foreground">{t('Off: the site asks no password.')}</p>
                )}
            </Section>

            <Section
                title={
                    <span className="flex items-center gap-2">
                        <ShieldCheck className="size-4" /> {t('PHP functions disabled')}
                    </span>
                }
                description={t("Turned off in this app's PHP-FPM pool, for web requests. Queue workers, artisan and cron run on PHP's CLI and keep them.")}
                actions={df !== null && df !== undefined && <Badge variant={disabled.length > 0 ? 'brand' : 'muted'}>{disabled.length > 0 ? t(':count disabled', { count: disabled.length }) : t('None')}</Badge>}
            >
                {st.disableFunctionsError !== null && st.disableFunctionsError !== undefined ? (
                    <Hint className="text-sm">{tServer(st.disableFunctionsError)}</Hint>
                ) : df === null || df === undefined ? (
                    <Skeleton className="h-24 w-full" />
                ) : (
                    <div className="grid gap-4">
                        {disabled.length > 0 ? (
                            <p className="text-sm">
                                {t('Disabled:')} <span className="font-mono text-[0.82rem]">{disabled.join(', ')}</span>
                            </p>
                        ) : (
                            <p className="text-sm text-muted-foreground">{t('Nothing is disabled: the app can call any function PHP has.')}</p>
                        )}
                        {canEdit && (
                            <form
                                className="grid gap-3"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    ask({
                                        title: t('Disable these functions for this app?'),
                                        body: t('PHP-FPM restarts: every app on its PHP version is interrupted for a moment.'),
                                        confirm: t('Disable'),
                                        run: () => void s.call('addDisableFunctions'),
                                    });
                                }}
                            >
                                <Field label={t('Functions to disable')} htmlFor="df-input" error={s.error('disableFunctionsInput')}>
                                    <Input id="df-input" className="font-mono" {...b.text('disableFunctionsInput')} placeholder="exec, shell_exec, system" autoComplete="off" />
                                </Field>
                                <div className="flex flex-wrap gap-2">
                                    <Button type="submit" variant="outline">
                                        {t('Disable')}
                                    </Button>
                                    {suggested.length > 0 && suggested.some((name) => !disabled.includes(name)) && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={() =>
                                                ask({
                                                    title: t('Disable :functions?', { functions: suggested.join(', ') }),
                                                    body: t("proc_open is what Symfony Process and Laravel's Process facade run on (Browsershot, image optimizers, sendmail): an app that uses them stops working."),
                                                    confirm: t('Disable'),
                                                    danger: true,
                                                    run: () => void s.call('addDisableFunctions', true),
                                                })
                                            }
                                        >
                                            {t("Disable what Cipi's webhook pools do")}
                                        </Button>
                                    )}
                                </div>
                            </form>
                        )}
                        <Hint>
                            {t('The panel adds to this list and never takes a function off it. To enable one again, on the server:')}{' '}
                            <code>sudo cipi ini disable remove &lt;function&gt; --app={st.appName}</code>
                        </Hint>
                    </div>
                )}
            </Section>
        </div>
    );
}
