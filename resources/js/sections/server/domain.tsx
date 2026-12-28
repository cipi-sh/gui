import { Link } from '@inertiajs/react';
import { Code, ExternalLink, GitBranch, Globe, Link2, Lock, RefreshCw, Trash2 } from 'lucide-react';

import { Check } from '@/components/details';
import { Field, FormActions } from '@/components/field';
import { Notice } from '@/components/notice';
import { Cards, Section, TableActions } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { t, tn, tServer } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import { appUrl, type SectionProps } from './types';

const Title = ({ Icon, children }: { Icon: typeof Globe; children: React.ReactNode }) => (
    <span className="flex items-start gap-2">
        <Icon className="mt-[calc((1lh-1rem)/2)] size-4 shrink-0 text-muted-foreground" />
        {children}
    </span>
);

/** One of the things Cipi does with the domain: its name, then what it means here. */
function Use({ Icon, title, children }: { Icon: typeof Globe; title: string; children: React.ReactNode }) {
    return (
        <div className="grid gap-1.5">
            <p className="flex items-center gap-2 text-sm font-medium">
                <Icon className="size-4 shrink-0 text-muted-foreground" /> {title}
            </p>
            <div className="grid gap-1.5 text-sm leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-[0.92em] [&_code]:text-foreground/80">{children}</div>
        </div>
    );
}

/** Server → Domain: a wildcard record that points at the server, and what Cipi makes under it. */
export function Domain({ s, ask }: SectionProps) {
    const st = s.state;
    const can = s.data.canManage;
    const sd = st.serverDomain ?? {};
    const on = Boolean(sd.configured);
    const base = String(sd.domain ?? '');
    const example = base !== '' ? base : 'example.com';
    const hooks = sd.webhooks ?? {};
    const hookApps: string[] = (hooks.apps ?? []).filter((app: unknown) => typeof app === 'string');
    const previews: any[] = (sd.previews ?? []).filter((preview: unknown) => preview && typeof preview === 'object');
    const cert = Boolean(hooks.certificate);
    const ip = s.data.server?.ip;

    return (
        <div className="grid gap-4">
            <Cards cols="aside">
                <Section
                    title={<Title Icon={Globe}>{t("The server's domain")}</Title>}
                    description={tx('One wildcard DNS record that points at this server — `*.example.com`, or a level down, `*.cipi.example.com`. Cipi makes the names it needs under it; your apps keep the domains they have.')}
                    actions={on ? <Badge variant="success" className="font-mono">{`*.${base}`}</Badge> : <Badge variant="muted">{t('Not set')}</Badge>}
                >
                    <form
                        className="grid gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('saveServerDomain');
                        }}
                    >
                        <Field
                            label={t('Wildcard record')}
                            htmlFor="sd-domain"
                            error={s.error('serverDomainInput')}
                            hint={
                                ip
                                    ? tx("Create the record at your DNS provider first: type `A`, name `*` (or `*.cipi`), value this server's address — :ip. Cipi checks that it reaches the server before it changes anything.", {
                                          ip: <code>{ip}</code>,
                                      })
                                    : tx("Create the record at your DNS provider first: type `A`, name `*` (or `*.cipi`), value this server's address. Cipi checks that it reaches the server before it changes anything.")
                            }
                        >
                            <Input
                                id="sd-domain"
                                className="font-mono"
                                placeholder="*.example.com"
                                autoComplete="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                disabled={!can}
                                value={st.serverDomainInput ?? ''}
                                onChange={(e) => s.set('serverDomainInput', e.target.value)}
                            />
                        </Field>
                        {can && (
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Check checked={Boolean(st.serverDomainSsl)} onCheckedChange={(next) => s.set('serverDomainSsl', next === true)}>
                                    <span className="block font-medium">{t('Issue the certificate')}</span>
                                    <span className="block text-xs leading-relaxed text-muted-foreground">{tx('For the webhook address. Git providers call `https`: leave it on.')}</span>
                                </Check>
                                <Check checked={Boolean(st.serverDomainSkipDns)} onCheckedChange={(next) => s.set('serverDomainSkipDns', next === true)}>
                                    <span className="block font-medium">{t('Skip the DNS check')}</span>
                                    <span className="block text-xs leading-relaxed text-muted-foreground">{t('Only when the server sits behind a proxy and cannot see its own public address.')}</span>
                                </Check>
                            </div>
                        )}
                        {st.serverDomainRefused && (
                            <Notice type="danger" title={t('Refused — nothing changed')}>
                                <span className="break-words">{tServer(st.serverDomainRefused)}</span>
                            </Notice>
                        )}
                        {can ? (
                            <FormActions>
                                <Button type="submit" disabled={s.isBusy('saveServerDomain')}>
                                    {on ? t('Save domain') : t('Set domain')}
                                </Button>
                                {on && (
                                    <>
                                        <Button type="button" variant="outline" title={t("Write every app's webhook endpoint again")} disabled={s.isBusy('syncServerDomain')} onClick={() => void s.call('syncServerDomain')}>
                                            <RefreshCw /> {t('Write endpoints again')}
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="text-danger"
                                            onClick={() =>
                                                ask({
                                                    title: t("Remove the server's domain?"),
                                                    body: t("The webhook address stops answering: webhooks Cipi registered go back to each app's own domain, where a Laravel app needs the cipi/agent package to deploy on push."),
                                                    confirm: t('Remove domain'),
                                                    danger: true,
                                                    run: () => void s.call('removeServerDomain'),
                                                })
                                            }
                                        >
                                            <Trash2 /> {t('Remove')}
                                        </Button>
                                    </>
                                )}
                            </FormActions>
                        ) : (
                            <p className="text-sm text-muted-foreground">{t("Changing the server's domain needs the Manage level on this server.")}</p>
                        )}
                    </form>
                </Section>

                <Section title={t('What Cipi does with it')} description={t('Three things, all under the one record.')}>
                    <div className="grid gap-5">
                        <Use Icon={Link2} title={t('Deploy on push, for every app')}>
                            <p>
                                {tx('The Git webhook of each app is answered by Cipi at :url, so a Laravel app deploys on push without the `cipi/agent` package. Where the package is installed, its own webhook comes first.', {
                                    url: <code>{`https://webhooks.${example}/<app>`}</code>,
                                })}
                            </p>
                            <p>{t('A custom PHP app has its webhook here or nowhere: nothing in it can answer one.')}</p>
                            {!on && <p>{t("Better a domain no app uses: when an app's domain moves, expires or goes behind a proxy, the webhooks stay where they are.")}</p>}
                            {on && (
                                <p className="flex flex-wrap items-center gap-2">
                                    {cert ? (
                                        <Badge variant="success">
                                            <Lock /> {t('Certificate installed')}
                                        </Badge>
                                    ) : (
                                        <Badge variant="medium">{t('No certificate yet')}</Badge>
                                    )}
                                    <span className="text-xs">{tn(hookApps.length, ':count app answers there', ':count apps answer there')}</span>
                                </p>
                            )}
                            {on && !cert && <p className="text-warning">{tx('Git providers call `https`: webhooks there fail until the certificate is issued. Save the domain again with the certificate on.')}</p>}
                        </Use>
                        <Use Icon={GitBranch} title={t('A preview for a branch')}>
                            <p>
                                {tx("From an app's Previews section, a branch gets :name with its own database and HTTPS, deployed at every push and removed when the branch is deleted.", {
                                    name: <code>{`<app>-<branch>-<random>.${example}`}</code>,
                                })}
                            </p>
                        </Use>
                        <Use Icon={Code} title={t('A name for the API')}>
                            <p>
                                {sd.api_domain
                                    ? tx('The API of this server answers at :domain.', { domain: <code>{sd.api_domain}</code> })
                                    : tx('A server whose API is installed without naming a domain is offered :domain.', { domain: <code>{`api.${example}`}</code> })}
                            </p>
                        </Use>
                    </div>
                </Section>
            </Cards>
            {on && (
                <Section
                    flush
                    title={<Title Icon={GitBranch}>{t('Previews')}</Title>}
                    description={tx("Branches with an address of their own under :base. They are created from an app's Previews section and removed when their branch is deleted.", { base: <code>{base}</code> })}
                    actions={<Badge variant="muted">{previews.length}</Badge>}
                >
                    {previews.length === 0 ? (
                        <p className="p-5 text-sm text-muted-foreground">{t('None yet.')}</p>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('App')}</TableHead>
                                    <TableHead className="hidden @xl:table-cell">{t('Branch')}</TableHead>
                                    <TableHead className="text-right">{t('Address')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {previews.map((preview, i) => {
                                    const app = String(preview.app ?? '');
                                    const url = appUrl(s, app);

                                    return (
                                        <TableRow key={preview.name ?? i}>
                                            <TableCell>
                                                <Link href={`${url}${url.includes('?') ? '&' : '?'}tab=previews`} className="font-medium hover:underline">
                                                    {app}
                                                </Link>
                                                <span className="block font-mono text-xs text-muted-foreground @xl:hidden">{preview.branch ?? ''}</span>
                                            </TableCell>
                                            <TableCell className="hidden font-mono text-[0.8125rem] @xl:table-cell">{preview.branch ?? ''}</TableCell>
                                            <TableCell>
                                                <TableActions>
                                                    <a
                                                        href={`https://${preview.domain ?? ''}`}
                                                        target="_blank"
                                                        rel="noopener"
                                                        className="inline-flex max-w-full items-center gap-1.5 font-mono text-[0.8125rem] text-signal underline-offset-2 hover:underline"
                                                    >
                                                        <span className="truncate">{preview.domain ?? ''}</span> <ExternalLink className="size-3.5 shrink-0" />
                                                    </a>
                                                </TableActions>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    )}
                </Section>
            )}
        </div>
    );
}
