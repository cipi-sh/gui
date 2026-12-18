import { Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';

import { Field } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AuthLayout from '@/layouts/auth-layout';
import { ago } from '@/lib/format';
import { t } from '@/lib/i18n';

type Props = {
    usable: boolean;
    invite: { role: string; label: string | null; expires_at: string | null; accepted: boolean } | null;
    urls: { accept: string; login: string };
};

export default function Invite({ usable, invite, urls }: Props) {
    const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });

    if (!usable || !invite) {
        return (
            <AuthLayout title={t('Invite link not valid')} description={t('Ask an admin of the panel for a new link.')}>
                <p className="text-sm text-muted-foreground">
                    {invite?.accepted
                        ? t('This invite was already used to create an account.')
                        : invite
                          ? t('This invite expired :when.', { when: ago(invite.expires_at) })
                          : t('This link does not match any invite.')}
                </p>
                <Button asChild variant="outline" size="lg" className="mt-4 w-full">
                    <Link href={urls.login}>{t('Sign in')}</Link>
                </Button>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title={t('Join this Cipi panel')} description={invite.label ? t('Create your account — :label.', { label: invite.label }) : t('Create your account.')}>
            <form
                className="grid gap-3.5"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(urls.accept, { onFinish: () => form.reset('password', 'password_confirmation') });
                }}
            >
                <p className="text-sm text-muted-foreground">
                    {invite.role === 'admin'
                        ? t('You join as an admin.')
                        : t('You join as a user, with the servers and apps the admin picked for you.')}{' '}
                    {t('The link works once and expires :when.', { when: ago(invite.expires_at) })}
                </p>
                <Field label={t('Name')} htmlFor="name" error={form.errors.name}>
                    <Input id="name" name="name" required autoFocus autoComplete="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                </Field>
                <Field label={t('Email')} htmlFor="email" error={form.errors.email}>
                    <Input id="email" type="email" name="email" required autoComplete="username" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                </Field>
                <Field
                    label={t('Password')}
                    htmlFor="password"
                    error={form.errors.password}
                    hint={t('At least 12 characters with upper and lower case, a number and a symbol.')}
                >
                    <Input
                        id="password"
                        type="password"
                        name="password"
                        required
                        autoComplete="new-password"
                        value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)}
                    />
                </Field>
                <Field label={t('Confirm password')} htmlFor="password_confirmation">
                    <Input
                        id="password_confirmation"
                        type="password"
                        name="password_confirmation"
                        required
                        autoComplete="new-password"
                        value={form.data.password_confirmation}
                        onChange={(e) => form.setData('password_confirmation', e.target.value)}
                    />
                </Field>
                <Button type="submit" size="lg" className="w-full" disabled={form.processing}>
                    {form.processing && <LoaderCircle className="animate-spin" />}
                    {t('Create account')}
                </Button>
            </form>
        </AuthLayout>
    );
}
