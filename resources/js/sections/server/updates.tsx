import { Check as CheckIcon, ExternalLink, ShieldCheck } from 'lucide-react';

import { Detail, Details, NativeSelect } from '@/components/details';
import { Field } from '@/components/field';
import { Notice } from '@/components/notice';
import { accessOff } from '@/components/on-the-server';
import { Cards, Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';
import { cn } from '@/lib/utils';

import type { SectionProps } from './types';

type Signer = { fingerprint?: string; principal?: string };

/** A key by its fingerprint — whole, on as many lines as it takes — and whose it is. */
function Key({ signer }: { signer: Signer }) {
    return (
        <span className="block">
            <span className="font-mono text-xs [overflow-wrap:anywhere]">{signer.fingerprint ?? ''}</span> <span className="text-xs text-muted-foreground">{signer.principal ?? ''}</span>
        </span>
    );
}

/** Server → Updates: how the server updates Cipi itself. Both safeguards are off unless turned on. */
export function Updates({ s }: SectionProps) {
    const st = s.state;
    const can = s.data.canManage;
    const d = s.data.tab.updates ?? { delays: [], pendingSeen: '', heldAt: '' };
    const policy = st.updatePolicy ?? null;
    const up = policy ?? {};
    const signers: Signer[] = up.signers ?? [];
    const shipped: Signer[] = up.shipped_signers ?? [];
    // Signed releases: not to be had until a release ships a signer (Cipi says so in signed_releases).
    const signed = 'signed_releases' in up ? Boolean(up.signed_releases) : shipped.length > 0 || signers.length > 0;
    const pending = up.pending && typeof up.pending === 'object' ? up.pending : null;
    const held = up.held && typeof up.held === 'object' ? up.held : null;
    const noVerify = !can || (!signed && !up.verify);

    return (
        <Cards cols="aside">
            <Section
                title={
                    <span className="flex items-center gap-2">
                        <ShieldCheck className="size-4 shrink-0 text-muted-foreground" />
                        {t('How this server updates Cipi')}
                    </span>
                }
                description={t('Every night the server installs the latest Cipi from GitHub. That stays as it is unless you add one of these safeguards — so that an account that is taken over cannot reach every server within a day.')}
            >
                {st.updatePolicyUnsupported ? (
                    <Notice type="warn">{tServer(st.updatePolicyUnsupported)}</Notice>
                ) : policy === null ? (
                    <div aria-busy="true" className="grid gap-3">
                        <Skeleton className="h-16" />
                        <Skeleton className="h-16" />
                        <span className="sr-only">{t('Loading…')}</span>
                    </div>
                ) : (
                    <form
                        className="grid gap-5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('saveUpdatePolicy');
                        }}
                    >
                        <div className="grid gap-3">
                            <label className={cn('flex items-start gap-2.5 border p-3', noVerify ? 'cursor-not-allowed opacity-70' : 'cursor-pointer')}>
                                <Checkbox className="mt-0.5" disabled={noVerify} checked={Boolean(st.upVerify)} onCheckedChange={(on) => s.set('upVerify', on === true, true)} />
                                <span>
                                    <span className="flex flex-wrap items-center gap-2 text-sm leading-5 font-medium">
                                        {t('Install only signed releases')} {!signed && <Badge variant="muted">{t('not available yet')}</Badge>}
                                    </span>
                                    <span className="mt-0.5 block text-xs leading-relaxed text-muted-foreground">
                                        {t('A release goes in only when its tag is signed by a key this server trusts, and points at exactly what was downloaded. A release that is not is not installed, and you are notified.')}
                                    </span>
                                </span>
                            </label>
                            {!signed && <p className="text-xs leading-relaxed text-muted-foreground">{t('Signed releases are not available at the moment: Cipi releases are not signed yet, so this cannot be turned on. The delay below is the safeguard to use meanwhile.')}</p>}
                            {st.upVerify && !up.signers_ready && signed && (
                                <div className="grid gap-3 border bg-muted/40 p-4 text-sm">
                                    <p className="leading-relaxed">
                                        {tx('**The first trust is yours.** These are the keys that came with the installed release. Compare a fingerprint with the one published at [cipi.sh/docs/self-update](docs), and paste it below.', {
                                            docs: (text) => (
                                                <a href="https://cipi.sh/docs/self-update#signers" target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-signal underline-offset-2 hover:underline">
                                                    {text} <ExternalLink className="size-3.5" />
                                                </a>
                                            ),
                                        })}
                                    </p>
                                    {shipped.length === 0 ? <p className="text-muted-foreground">{t('This release ships no key yet: signed releases cannot be required until it does.')}</p> : shipped.map((signer, i) => <Key key={signer.fingerprint ?? i} signer={signer} />)}
                                    <Field label={t('The fingerprint you compared')} htmlFor="up-fingerprint" error={s.error('upFingerprint')}>
                                        <Input id="up-fingerprint" className="font-mono" placeholder="SHA256:…" autoComplete="off" spellCheck={false} value={st.upFingerprint ?? ''} onChange={(e) => s.set('upFingerprint', e.target.value)} />
                                    </Field>
                                </div>
                            )}
                        </div>

                        <Field
                            label={t('Wait before installing a new release')}
                            htmlFor="up-delay"
                            error={s.error('upDelay')}
                            hint={t(
                                "A new release is installed once this server has seen it for that long: time for a bad release to be noticed and taken back before it lands here. The clock is the server's own — a date in a commit can be forged — and a release that changes starts its wait again. While a delay is on, the server checks every hour, so a release goes in once it is due.",
                            )}
                        >
                            <NativeSelect id="up-delay" className="sm:max-w-xs" disabled={!can} value={String(st.upDelay ?? '0')} onChange={(e) => s.set('upDelay', e.target.value, true)}>
                                {(d.delays as { value: string; label: string; recommended: boolean }[]).map((delay) => (
                                    <option key={delay.value} value={delay.value}>
                                        {t(delay.label)}
                                        {delay.recommended ? ` — ${t('recommended')}` : ''}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>

                        {can && accessOff(st) && (
                            <p className="text-xs leading-relaxed text-muted-foreground">
                                {tx('From here the updates can only be made stricter. A shorter delay, or the signature check off, is set at the shell of the server: `sudo cipi self-update policy`.')}
                            </p>
                        )}
                        {st.upRefused && (
                            <Notice type="danger" title={t('Refused — nothing changed')}>
                                <span className="break-words">{tServer(st.upRefused)}</span>
                            </Notice>
                        )}
                        {can ? (
                            <div>
                                <Button type="submit" disabled={s.isBusy('saveUpdatePolicy')}>
                                    <CheckIcon /> {t('Save')}
                                </Button>
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">{t('Changing it needs Manage on this server.')}</p>
                        )}
                    </form>
                )}
            </Section>

            <Section title={t('Now')} description={t('What the server does today.')}>
                <div className="grid gap-4">
                    {policy !== null && (
                        <Details>
                            <Detail label={t('Signature')}>{up.verify ? t('required') : t('not checked')}</Detail>
                            <Detail label={t('Delay')}>{Number(up.delay_hours ?? 0) > 0 ? tn(Number(up.delay_hours), ':count hour', ':count hours') : t('none')}</Detail>
                            <Detail label={t('Trusted keys')}>{signers.length === 0 ? <span className="text-muted-foreground">{t('none yet')}</span> : signers.map((signer, i) => <Key key={signer.fingerprint ?? i} signer={signer} />)}</Detail>
                            {pending && (
                                <Detail label={t('Waiting')}>
                                    {pending.version ? `v${pending.version} ` : ''}
                                    <span className="font-mono text-xs">{String(pending.sha ?? '').slice(0, 12)}</span>
                                    {d.pendingSeen !== '' && <span className="text-muted-foreground">, {t('seen :when', { when: d.pendingSeen })}</span>}
                                </Detail>
                            )}
                            {held && (
                                <Detail label={t('Last held')}>
                                    <span className="text-warning">{tServer(held.reason ?? '')}</span> <span className="text-xs text-muted-foreground">{d.heldAt}</span>
                                </Detail>
                            )}
                        </Details>
                    )}
                    <div className="grid gap-2 text-xs leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-foreground/80">
                        <p className="text-sm font-medium text-foreground">{t('On the server')}</p>
                        <p>{tx('`sudo cipi self-update policy` shows the same. `sudo cipi self-update --now` installs a release held by the delay at once — the signature is still checked.')}</p>
                        <p>{t("Starting an update is not done from the panel: it stays the server's, at its shell or every night.")}</p>
                    </div>
                </div>
            </Section>
        </Cards>
    );
}
