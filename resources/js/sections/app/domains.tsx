import { KeyRound, Lock, RefreshCw, ShieldCheck } from 'lucide-react';
import { useRef } from 'react';

import { Detail, Details, Hint } from '@/components/details';
import { Field } from '@/components/field';
import { Notice } from '@/components/notice';
import { Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { bind } from '@/lib/bind';
import { t, tn, tServer } from '@/lib/i18n';

import type { SectionProps } from './types';

const EXPIRY: Record<string, 'muted' | 'destructive' | 'medium' | 'success'> = { neutral: 'muted', red: 'destructive', amber: 'medium', green: 'success' };

function OwnCertificate({ s, ask }: SectionProps) {
    const st = s.state;
    const view = s.data.tab;
    const b = bind(s);
    const key = useRef<HTMLTextAreaElement>(null);
    const cert = st.customCert ?? {};
    const chain = Number(cert.chain_length ?? 0);

    return (
        <div className="mt-5 border-t border-border pt-5">
            <p className="mb-3 flex items-center gap-2 text-sm font-medium">
                <KeyRound className="size-4" /> {t('Certificate of your own')}
            </p>
            {!st.customCertLoaded ? (
                <Skeleton className="h-16 w-full" />
            ) : st.customCertUnavailable ? (
                <Hint className="text-sm">{tServer(st.customCertUnavailable)}</Hint>
            ) : (
                <div className="grid gap-3">
                    {view.cert_installed ? (
                        <>
                            <Details>
                                <Detail label={t('Names')}>{(cert.names ?? []).join(', ') || '—'}</Detail>
                                <Detail label={t('Issued by')}>
                                    {cert.issuer ?? '—'}
                                    {cert.self_signed && (
                                        <Badge variant="medium" className="ml-2">
                                            {t('Self-signed')}
                                        </Badge>
                                    )}
                                </Detail>
                                <Detail label={t('Expiry')}>
                                    <Badge variant={EXPIRY[view.cert_expiry?.variant] ?? 'muted'}>{tServer(view.cert_expiry?.text)}</Badge>
                                </Detail>
                                <Detail label={t('Chain')}>
                                    {tn(chain, ':count certificate', ':count certificates')}
                                    {chain <= 1 && !cert.self_signed ? ` — ${t('without its chain: some clients will not trust it')}` : ''}
                                </Detail>
                            </Details>
                            {!view.cert_served && <Notice type="warn">{t('This certificate is on the server and the app is not served with it. Install it again, or remove it.')}</Notice>}
                        </>
                    ) : (
                        <Hint className="text-sm">
                            {t("One bought from a certificate authority, issued by your company's, or made by hand: it is served instead of the Let's Encrypt one, which stays on the server and keeps renewing.")}
                        </Hint>
                    )}
                    {(st.customCertNotes ?? []).map((note: string) => (
                        <Notice key={note} type="warn">
                            {tServer(note)}
                        </Notice>
                    ))}

                    {st.customCertForm ? (
                        // The key is the argument of the call, never a property of the page; its field is emptied when the call answers.
                        <form
                            className="grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void s.call('installCustomCert', key.current?.value ?? '').finally(() => {
                                    if (key.current) {
                                        key.current.value = '';
                                    }
                                });
                            }}
                        >
                            <Field label={t('Certificate')} htmlFor="custom-cert-pem" error={s.error('customCertPem')} hint={t('In PEM, with its chain after it — the fullchain.pem a certificate authority gives.')}>
                                <Textarea id="custom-cert-pem" rows={6} className="font-mono text-xs" {...b.text('customCertPem')} spellCheck={false} autoCapitalize="off" autoComplete="off" placeholder="-----BEGIN CERTIFICATE-----" />
                            </Field>
                            <Field
                                label={t('Private key')}
                                htmlFor="custom-cert-key"
                                error={s.error('customCertKey')}
                                hint={t('In PEM, without a passphrase. It is sent to the server once and is not kept by the panel: if the certificate is refused, paste the key again.')}
                            >
                                <Textarea id="custom-cert-key" ref={key} rows={6} className="font-mono text-xs" spellCheck={false} autoCapitalize="off" autoComplete="off" placeholder="-----BEGIN PRIVATE KEY-----" />
                            </Field>
                            <Field
                                label={
                                    <>
                                        {t('Chain')} <span className="font-normal text-muted-foreground">({t('optional')})</span>
                                    </>
                                }
                                htmlFor="custom-cert-chain"
                                error={s.error('customCertChain')}
                                hint={t("The authority's intermediate certificates, when they are not after the certificate above.")}
                            >
                                <Textarea id="custom-cert-chain" rows={3} className="font-mono text-xs" {...b.text('customCertChain')} spellCheck={false} autoCapitalize="off" autoComplete="off" placeholder="-----BEGIN CERTIFICATE-----" />
                            </Field>
                            {st.customCertError && <Notice type="danger">{tServer(st.customCertError)}</Notice>}
                            <div className="flex gap-2">
                                <Button type="submit" disabled={s.isBusy('installCustomCert')}>
                                    {t('Install certificate')}
                                </Button>
                                <Button type="button" variant="outline" onClick={() => void s.call('closeCustomCertForm')}>
                                    {t('Cancel')}
                                </Button>
                            </div>
                        </form>
                    ) : (
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" onClick={() => void s.call('openCustomCertForm')}>
                                <KeyRound /> {view.cert_installed ? t('Install the next one') : t('Install a certificate')}
                            </Button>
                            {view.cert_installed && (
                                <Button
                                    variant="ghost"
                                    onClick={() =>
                                        ask({
                                            title: t('Remove the certificate of your own from :app?', { app: st.app.app }),
                                            body: t("The app goes back to its Let's Encrypt certificate — or to http:// when it has none."),
                                            confirm: t('Remove'),
                                            danger: true,
                                            run: () => void s.call('removeCustomCert'),
                                        })
                                    }
                                >
                                    {t('Remove')}
                                </Button>
                            )}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}

export function Domains({ s, ask }: SectionProps) {
    const st = s.state;
    const view = s.data.tab;
    const app = st.app;
    const canEdit = Boolean(st.can?.edit);
    const www = st.wwwStatus;

    return (
        <div className="grid gap-4">
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <Section title={t('Domains')} description={t('The primary domain plus aliases served by the same vhost.')}>
                    <ul className="divide-y divide-border border border-border">
                        <li className="flex items-center justify-between gap-3 px-3 py-2">
                            <span className="min-w-0 truncate font-mono text-sm">{app.domain}</span>
                            <Badge variant="brand">{t('Primary')}</Badge>
                        </li>
                        {(st.aliases ?? []).map((alias: string) => (
                            <li key={alias} className="flex items-center justify-between gap-3 px-3 py-2">
                                <span className="min-w-0 truncate font-mono text-sm">{alias}</span>
                                {canEdit && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        className="text-danger"
                                        onClick={() => ask({ title: t('Remove alias :alias?', { alias }), confirm: t('Remove'), danger: true, run: () => void s.call('removeAlias', alias) })}
                                    >
                                        {t('Remove')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                    {canEdit && (
                        <form
                            className="mt-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void s.call('addAlias');
                            }}
                        >
                            <Field label={t('Add alias')} htmlFor="new-alias" error={s.error('newAlias')} hint={t('Re-run the certificate after adding hostnames.')}>
                                <div className="flex gap-2">
                                    <Input id="new-alias" value={st.newAlias ?? ''} onChange={(e) => s.set('newAlias', e.target.value)} placeholder="www.example.com" autoComplete="off" spellCheck={false} />
                                    <Button type="submit" disabled={s.isBusy('addAlias')}>
                                        {t('Add')}
                                    </Button>
                                </div>
                            </Field>
                        </form>
                    )}
                </Section>

                <Section
                    title={
                        <span className="flex items-center gap-2">
                            <ShieldCheck className="size-4" /> {t('SSL certificate')}
                        </span>
                    }
                    description={
                        view.cert_served
                            ? t('Served with a certificate of your own. Nothing renews it: install the next one before it expires.')
                            : t("Let's Encrypt for the primary domain and every alias, renewed automatically.")
                    }
                    actions={
                        app.force_https ? (
                            <Badge variant="success">
                                <Lock className="size-3" /> {t('HTTPS forced')}
                            </Badge>
                        ) : (
                            <Badge variant="medium">{t('HTTP allowed')}</Badge>
                        )
                    }
                >
                    {canEdit && (
                        <div className="flex flex-wrap gap-2">
                            {view.cert_served ? (
                                <Button
                                    onClick={() =>
                                        ask({
                                            title: t("Issue a Let's Encrypt certificate for :domain?", { domain: app.domain }),
                                            body: t('Yours keeps serving until it is issued, and is then removed.'),
                                            confirm: t('Replace'),
                                            run: () => void s.call('replaceCustomCertWithLetsEncrypt'),
                                        })
                                    }
                                >
                                    <ShieldCheck /> {t("Replace with Let's Encrypt")}
                                </Button>
                            ) : (
                                <Button onClick={() => void s.call('installSsl')}>
                                    <ShieldCheck /> {t('Issue / renew certificate')}
                                </Button>
                            )}
                            <Button variant="outline" onClick={() => void s.call('forceSsl')}>
                                {t('Re-apply HTTPS redirect')}
                            </Button>
                        </div>
                    )}
                    <Hint className="mt-3">
                        {t('Wildcard (*.domain) certificates need DNS-01 with a Cloudflare token — run this on the host:')} <code>sudo cipi ssl install {app.app} --dns=cloudflare --wildcard</code>
                    </Hint>
                    {canEdit && <OwnCertificate s={s} ask={ask} />}
                </Section>
            </div>

            <Section
                title={t('www ↔ apex')}
                description={t('Serve both hostnames, or make one canonical with a 301.')}
                actions={
                    <Button variant="outline" size="sm" disabled={s.isBusy('loadWwwStatus')} onClick={() => void s.call('loadWwwStatus')}>
                        <RefreshCw /> {t('Refresh')}
                    </Button>
                }
            >
                {st.wwwUnsupported ? (
                    <Hint className="text-sm">{t('Needs an up-to-date Cipi on the server (sudo cipi self-update && sudo cipi api update) and the www-manage ability.')}</Hint>
                ) : www === null || www === undefined ? (
                    <Skeleton className="h-16 w-full" />
                ) : (
                    <>
                        <div className="grid gap-3 sm:grid-cols-3">
                            {[
                                [t('Apex'), www.apex ?? '—'],
                                ['www', www.www ?? '—'],
                                [t('Canonical'), tServer(view.www_label)],
                            ].map(([label, value]) => (
                                <div key={label} className="border border-border p-3">
                                    <p className="text-xs text-muted-foreground">{label}</p>
                                    <p className="mt-0.5 truncate font-mono text-sm">{value}</p>
                                </div>
                            ))}
                        </div>
                        {canEdit && (
                            <div className="mt-4 flex flex-wrap gap-2">
                                <Button variant="outline" onClick={() => void s.call('wwwAdd')}>
                                    {t('Add the other hostname as alias')}
                                </Button>
                                <Button variant="outline" onClick={() => void s.call('wwwForceToRoot')}>
                                    www → apex
                                </Button>
                                <Button variant="outline" onClick={() => void s.call('wwwForceFromRoot')}>
                                    apex → www
                                </Button>
                                {www.redirect && (
                                    <Button variant="ghost" onClick={() => ask({ title: t('Serve both hostnames without a redirect?'), confirm: t('Clear redirect'), run: () => void s.call('wwwClear') })}>
                                        {t('Clear redirect')}
                                    </Button>
                                )}
                            </div>
                        )}
                    </>
                )}
            </Section>
        </div>
    );
}
