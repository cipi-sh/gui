import { ExternalLink, Info, Lock, Plus, ShieldCheck, Undo2 } from 'lucide-react';

import { Detail, Details } from '@/components/details';
import { Field, FieldActions, Fields, FormActions, Optional } from '@/components/field';
import { Notice } from '@/components/notice';
import { Cards, Section, TableActions } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { bind } from '@/lib/bind';
import { t, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import type { SectionProps } from './types';

const Title = ({ Icon, children }: { Icon: typeof Lock; children: React.ReactNode }) => (
    <span className="flex items-center gap-2">
        <Icon className="size-4 shrink-0 text-muted-foreground" />
        {children}
    </span>
);

/** Where new certificates are asked for: Let's Encrypt, or the ACME server of a CA of your own. */
function Acme({ s, ask }: SectionProps) {
    const st = s.state;
    const b = bind(s);
    const can = s.data.canManage;
    const acme = st.acmeCa ?? {};
    const on = (acme.ca ?? 'letsencrypt') === 'custom' && (acme.server ?? '') !== '';
    const certs: string[] = (acme.certificates ?? []).filter((name: unknown) => typeof name === 'string');
    const reach = acme.reachable ?? null;

    return (
        <Section
            title={<Title Icon={Lock}>{t('Where certificates come from')}</Title>}
            description={t(
                "Every certificate this server asks for — apps, previews, this panel and the API — comes from Let's Encrypt, or from the ACME server of a CA of your own (step-ca, Vault PKI, EJBCA…) when the internet cannot reach the server. Each certificate renews where it was issued.",
            )}
            actions={<Badge variant={on ? 'brand' : 'muted'}>{on ? t('Your CA') : "Let's Encrypt"}</Badge>}
        >
            <div className="grid gap-4">
                {on && (
                    <Details>
                        <Detail label={t('Answers')}>
                            {reach === true ? (
                                <Badge variant="success">{t('yes')}</Badge>
                            ) : reach === false ? (
                                <>
                                    <Badge variant="high">{t('no')}</Badge> <span className="text-muted-foreground">— {tServer(acme.error ?? '')}</span>
                                </>
                            ) : (
                                '—'
                            )}
                        </Detail>
                        {acme.eab && <Detail label={t('Account binding')}>{tx('key id :kid', { kid: <code>{acme.eab_kid ?? '?'}</code> })}</Detail>}
                        <Detail label={t('Certificates')}>{certs.length === 0 ? t('none yet') : certs.join(', ')}</Detail>
                    </Details>
                )}
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void s.call('saveAcme');
                    }}
                >
                    <Field label={t('ACME directory')} htmlFor="acme-server" error={s.error('acmeServer')} hint={t('The server asks it for its directory before anything is saved. If its certificate comes from your CA, trust the CA first (below).')}>
                        <Input id="acme-server" type="url" className="font-mono" placeholder="https://ca.internal:9000/acme/acme/directory" autoComplete="off" autoCapitalize="none" spellCheck={false} disabled={!can} {...b.text('acmeServer')} />
                    </Field>
                    <Fields cols={2}>
                        <Field
                            label={
                                <>
                                    {t('Account binding: key id')} <Optional />
                                </>
                            }
                            htmlFor="acme-kid"
                            error={s.error('acmeEabKid')}
                        >
                            <Input id="acme-kid" className="font-mono" autoComplete="off" spellCheck={false} disabled={!can} {...b.text('acmeEabKid')} />
                        </Field>
                        <Field label={t('HMAC key')} htmlFor="acme-hmac" error={s.error('acmeEabHmac')} hint={t("Only when your CA asks for an external account binding. Kept in the server's vault, never shown again.")}>
                            <Input id="acme-hmac" type="password" className="font-mono" autoComplete="new-password" spellCheck={false} disabled={!can} {...b.text('acmeEabHmac')} />
                        </Field>
                    </Fields>
                    {st.acmeRefused && (
                        <Notice type="danger" title={t('Refused — nothing changed')}>
                            <span className="break-words">{tServer(st.acmeRefused)}</span>
                        </Notice>
                    )}
                    {can ? (
                        <FormActions>
                            <Button type="submit" disabled={s.isBusy('saveAcme')}>
                                {on ? t('Save ACME server') : t('Use this ACME server')}
                            </Button>
                            {on && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        ask({
                                            title: t("Ask new certificates of Let's Encrypt again?"),
                                            body: t('The ones your CA issued keep renewing from it until they are asked for again.'),
                                            confirm: t("Back to Let's Encrypt"),
                                            run: () => void s.call('removeAcme'),
                                        })
                                    }
                                >
                                    <Undo2 /> {t("Back to Let's Encrypt")}
                                </Button>
                            )}
                        </FormActions>
                    ) : (
                        <p className="text-sm text-muted-foreground">{t('Changing where certificates come from needs the Manage level on this server.')}</p>
                    )}
                </form>
            </div>
        </Section>
    );
}

/** The CAs of your own this server trusts besides the public ones. */
function Trusted({ s, ask }: SectionProps) {
    const st = s.state;
    const b = bind(s);
    const can = s.data.canManage;
    const cas: any[] = st.trustedCas ?? [];

    return (
        <Section
            flush
            title={<Title Icon={ShieldCheck}>{t('Trusted certificate authorities')}</Title>}
            description={t(
                'CAs of your own this server trusts besides the public ones. curl and the health check after a deploy, PHP, Git, Composer and certbot on the server trust what they sign: an app served with a certificate of your CA, an internal Git server, the ACME server above.',
            )}
            actions={<Badge variant="muted">{cas.length}</Badge>}
        >
            {cas.length === 0 ? (
                <p className="px-5 py-4 text-sm text-muted-foreground">{t('None besides the public ones.')}</p>
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Name')}</TableHead>
                            <TableHead className="hidden @2xl:table-cell">{t('Subject')}</TableHead>
                            <TableHead className="hidden @xl:table-cell">{t('Expires')}</TableHead>
                            {can && <TableHead className="text-right">{t('Actions')}</TableHead>}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {cas.map((ca, i) => {
                            // The fingerprint whole, on as many lines as it takes: cut short it cannot be compared.
                            const subject = (
                                <>
                                    <span className="block whitespace-normal [overflow-wrap:anywhere]">{ca.subject ?? '—'}</span>
                                    <span className="block font-mono text-xs whitespace-normal text-muted-foreground [overflow-wrap:anywhere]" title="SHA-256">
                                        {ca.sha256 ?? ''}
                                    </span>
                                </>
                            );

                            return (
                                <TableRow key={ca.name ?? i}>
                                    <TableCell className="align-top">
                                        <span className="font-mono text-[0.8125rem] font-medium">{ca.name ?? ''}</span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground @xl:hidden">{ca.expires ?? '—'}</span>
                                        <span className="mt-0.5 block text-xs @2xl:hidden">{subject}</span>
                                    </TableCell>
                                    <TableCell className="hidden align-top text-sm @2xl:table-cell">{subject}</TableCell>
                                    <TableCell className="hidden align-top text-sm @xl:table-cell">{ca.expires ?? '—'}</TableCell>
                                    {can && (
                                        <TableCell className="align-top">
                                            <TableActions>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-danger"
                                                    onClick={() =>
                                                        ask({
                                                            title: t('Stop trusting :name?', { name: ca.name ?? '' }),
                                                            body: t('What it signed is no longer trusted on this server: health checks, Git and calls to services that use it fail until another CA covers them.'),
                                                            confirm: t('Stop trusting'),
                                                            danger: true,
                                                            run: () => void s.call('untrustCa', ca.name ?? ''),
                                                        })
                                                    }
                                                >
                                                    {t('Remove')}
                                                </Button>
                                            </TableActions>
                                        </TableCell>
                                    )}
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            )}
            {can && (
                <form
                    className="grid gap-4 border-t p-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void s.call('trustCa');
                    }}
                >
                    <Field label={t("The CA's certificate (PEM)")} htmlFor="ca-pem" error={s.error('caPem')} hint={t('The root certificate of your CA — never a key. One per name.')}>
                        <Textarea id="ca-pem" rows={6} className="font-mono text-xs" placeholder={'-----BEGIN CERTIFICATE-----\n…\n-----END CERTIFICATE-----'} spellCheck={false} {...b.text('caPem')} />
                    </Field>
                    <Fields cols="sm:grid-cols-[minmax(0,20rem)_auto] sm:justify-start">
                        <Field
                            label={
                                <>
                                    {t('Name')} <Optional />
                                </>
                            }
                            htmlFor="ca-name"
                            error={s.error('caName')}
                        >
                            <Input id="ca-name" className="font-mono" placeholder={t('from the certificate')} autoComplete="off" spellCheck={false} {...b.text('caName')} />
                        </Field>
                        <FieldActions>
                            <Button type="submit" disabled={s.isBusy('trustCa')}>
                                <Plus /> {t('Trust this CA')}
                            </Button>
                        </FieldActions>
                    </Fields>
                    {st.caRefused && (
                        <Notice type="danger" title={t('Refused — nothing changed')}>
                            <span className="break-words">{tServer(st.caRefused)}</span>
                        </Notice>
                    )}
                </form>
            )}
        </Section>
    );
}

/** Server → Certificates: the certificate authorities of a private network. */
export function Certificates(props: SectionProps) {
    return (
        <div className="grid gap-4">
            <Cards cols="lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <Acme {...props} />
                <Section title={<Title Icon={Info}>{t('On a private network')}</Title>} description={t('When the internet cannot reach the server.')}>
                    <div className="grid gap-3 text-sm leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-[0.92em] [&_code]:text-foreground/80">
                        <ul className="grid list-disc gap-2 pl-4">
                            <li>{t("A server the internet cannot reach gets no certificate from Let's Encrypt over HTTP. Your CA's ACME server, here, issues and renews them instead.")}</li>
                            <li>{tx('A certificate you already have is installed per app (App → Domains → SSL), and for this panel and the API on the server: `sudo cipi gui ssl --cert=… --key=…`, `sudo cipi api ssl --cert=… --key=…`.')}</li>
                            <li>{t("A domain on Cloudflare can still have Let's Encrypt's certificates over DNS, with nothing reaching the server: App → Domains → SSL → Cloudflare DNS.")}</li>
                            <li>{t('The panel trusts what the server it runs on trusts: to reach the API of a server with a certificate of your CA, trust the CA on this one too.')}</li>
                        </ul>
                        <p>
                            <a href="https://cipi.sh/guides/cipi-private-network" target="_blank" rel="noopener" className="inline-flex items-center gap-1.5 text-signal underline-offset-2 hover:underline">
                                {t('Cipi on a private network')} <ExternalLink className="size-3.5" />
                            </a>
                        </p>
                    </div>
                </Section>
            </Cards>
            <Trusted {...props} />
        </div>
    );
}
