import { Mail } from 'lucide-react';

import { Check } from '@/components/details';
import { Field, Fields, FormActions } from '@/components/field';
import { Metrics } from '@/components/metrics';
import { Notice } from '@/components/notice';
import { Cards, Section } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { MountScreen } from '@/hooks/use-screen';
import { bind } from '@/lib/bind';
import { t } from '@/lib/i18n';
import { tx } from '@/lib/tx';

import { FirewallScreen } from './firewall';
import { NotificationsScreen } from './notifications';
import type { SectionProps } from './types';

const loading = <Skeleton className="h-64 w-full" />;

/** The firewall and the metrics: screens of their own, mounted from what the server's screen signed for them. */
export function Firewall({ s }: SectionProps) {
    return (
        <MountScreen key={`firewall-${s.data.server?.id}`} token={s.children.firewall} fallback={loading}>
            {(firewall) => <FirewallScreen s={firewall} />}
        </MountScreen>
    );
}

export function ServerMetrics({ s }: SectionProps) {
    return (
        <MountScreen key={`metrics-${s.data.server?.id}`} token={s.children.metrics} fallback={loading}>
            {(metrics) => <Metrics s={metrics} />}
        </MountScreen>
    );
}

/** A server whose API knows email only: the one SMTP configuration, as its form. */
function LegacySmtp({ s, ask }: SectionProps) {
    const st = s.state;
    const b = bind(s);
    const can = s.data.canManage;
    const smtp = st.smtp ?? {};
    const configured = Boolean(smtp.configured);

    return (
        <div className="grid gap-4">
            <Notice type="info">
                {tx('This server manages only email from the panel. With an up-to-date Cipi (`sudo cipi self-update && sudo cipi api update`) this tab manages every channel — Slack, Discord, Telegram, ntfy, Pushover, Resend, SES, webhooks — and which events notify.')}
            </Notice>
            <Cards cols="lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <Section
                    title={
                        <span className="flex items-center gap-2">
                            <Mail className="size-4 shrink-0 text-muted-foreground" />
                            {t('Email notifications')}
                        </span>
                    }
                    description={t('Deploys, healthchecks, monitor alerts, security events. The password is never sent back.')}
                    actions={<Badge variant={configured ? (smtp.enabled ? 'success' : 'medium') : 'muted'}>{configured ? (smtp.enabled ? t('Enabled') : t('Paused')) : t('Not configured')}</Badge>}
                >
                    <form
                        className="grid gap-4"
                        inert={!can}
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('saveSmtp');
                        }}
                    >
                        <Fields cols="sm:grid-cols-[minmax(0,1fr)_8rem]">
                            <Field label={t('SMTP host')} htmlFor="smtp-host" error={s.error('smtpHost')}>
                                <Input id="smtp-host" autoComplete="off" placeholder="smtp.example.com" {...b.text('smtpHost')} />
                            </Field>
                            <Field label={t('Port')} htmlFor="smtp-port" error={s.error('smtpPort')}>
                                <Input id="smtp-port" type="number" min={1} max={65535} {...b.text('smtpPort')} />
                            </Field>
                        </Fields>
                        <Fields cols={2}>
                            <Field label={t('Username')} htmlFor="smtp-user" error={s.error('smtpUser')}>
                                <Input id="smtp-user" autoComplete="off" {...b.text('smtpUser')} />
                            </Field>
                            <Field label={t('Password')} htmlFor="smtp-pass" error={s.error('smtpPassword')}>
                                <Input id="smtp-pass" type="password" autoComplete="new-password" placeholder={configured ? t('Unchanged') : ''} {...b.text('smtpPassword')} />
                            </Field>
                            <Field label={t('From')} htmlFor="smtp-from" error={s.error('smtpFrom')}>
                                <Input id="smtp-from" type="email" placeholder="cipi@example.com" {...b.text('smtpFrom')} />
                            </Field>
                            <Field label={t('Send alerts to')} htmlFor="smtp-to" error={s.error('smtpTo')}>
                                <Input id="smtp-to" type="email" placeholder="ops@example.com" {...b.text('smtpTo')} />
                            </Field>
                        </Fields>
                        <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
                            <Check {...b.check('smtpTls')} className="items-center">
                                STARTTLS / TLS
                            </Check>
                            <Check {...b.check('smtpEnabled')} className="items-center">
                                {t('Enabled')}
                            </Check>
                            <Check {...b.check('smtpSendTest')} className="items-center">
                                {t('Send a test email')}
                            </Check>
                        </div>
                        <FormActions>
                            <Button type="submit" disabled={s.isBusy('saveSmtp')}>
                                {t('Save')}
                            </Button>
                        </FormActions>
                    </form>
                </Section>

                <Section title={t('Actions')} description={t('Test it, pause it or remove it.')}>
                    <div className="grid gap-3">
                        {!can ? (
                            <p className="text-sm text-muted-foreground">{t('Managing notifications needs Manage access to this server.')}</p>
                        ) : configured ? (
                            <div className="grid gap-2">
                                <Button variant="outline" onClick={() => void s.call('testSmtp')} disabled={s.isBusy('testSmtp')}>
                                    {t('Send test email')}
                                </Button>
                                <Button variant="outline" onClick={() => void s.call(smtp.enabled ? 'disableSmtp' : 'enableSmtp')}>
                                    {smtp.enabled ? t('Pause notifications') : t('Resume notifications')}
                                </Button>
                                <Button variant="outline" className="text-danger" onClick={() => ask({ title: t('Remove the SMTP configuration from this server?'), confirm: t('Remove configuration'), danger: true, run: () => void s.call('deleteSmtp') })}>
                                    {t('Remove configuration')}
                                </Button>
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">{t('Save a configuration first.')}</p>
                        )}
                        <p className="text-xs leading-relaxed text-muted-foreground">{tx('On this server, Slack, Discord, Telegram, ntfy and webhook channels, and which events notify, are set on the host with `sudo cipi notification`.')}</p>
                    </div>
                </Section>
            </Cards>
        </div>
    );
}

/** Server → Notifications: every channel and which events notify — or, on an older server, email alone. */
export function Notifications(props: SectionProps) {
    const { s } = props;
    if (s.state.notificationsLegacy) {
        return <LegacySmtp {...props} />;
    }

    return (
        <MountScreen key={`notifications-${s.data.server?.id}`} token={s.children.notifications} fallback={loading}>
            {(notifications) => <NotificationsScreen s={notifications} />}
        </MountScreen>
    );
}
