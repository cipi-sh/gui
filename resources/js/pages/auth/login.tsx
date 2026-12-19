import { useForm } from '@inertiajs/react';
import { KeyRound, LoaderCircle } from 'lucide-react';
import { useEffect, useState } from 'react';

import { Divider, Field } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { t } from '@/lib/i18n';
import { passkeys, passkeyWhy } from '@/lib/passkeys';

type Props = {
    passkeys: boolean;
    sso: boolean;
    ssoLabel: string;
    ssoOnly: boolean;
    urls: { submit: string; sso: string; passkeyOptions: string; passkeyLogin: string };
};

export default function Login({ passkeys: withPasskeys, sso, ssoLabel, ssoOnly, urls }: Props) {
    const form = useForm({ email: '', password: '', remember: false });
    const [passkeyError, setPasskeyError] = useState<string | null>(null);
    // What the browser said while it offered passkeys on its own (http, an address of its own): a fact about this
    // page, said quietly — red is for what went wrong after the person asked.
    const [passkeyNote, setPasskeyNote] = useState<string | null>(null);
    const [passkeyBusy, setPasskeyBusy] = useState(false);
    const canPasskey = withPasskeys && !ssoOnly && typeof window !== 'undefined' && passkeys.supported();

    // The email field offers this panel's passkeys as the person types.
    useEffect(() => {
        if (canPasskey) {
            void passkeys.autofill(urls.passkeyOptions, urls.passkeyLogin, setPasskeyNote);
        }
    }, [canPasskey]);

    const signInWithPasskey = async () => {
        setPasskeyError(null);
        setPasskeyBusy(true);
        try {
            await passkeys.use(urls.passkeyOptions, urls.passkeyLogin, { remember: form.data.remember ? 1 : 0 });
        } catch (e) {
            setPasskeyError(passkeyWhy(e));
            setPasskeyBusy(false);
        }
    };

    return (
        <AuthLayout title={t('Sign in to Cipi')} description={t('Manage your servers, apps and deploys.')}>
            {sso && (
                <>
                    <Button asChild size="lg" className="w-full">
                        <a href={urls.sso}>{t('Sign in with :label', { label: ssoLabel })}</a>
                    </Button>
                    {ssoOnly ? (
                        <>
                            {form.errors.email && <p className="mt-3 text-xs text-destructive">{form.errors.email}</p>}
                            <p className="mt-4 text-center text-xs text-muted-foreground">{t('Password sign-in is off on this panel.')}</p>
                        </>
                    ) : (
                        <Divider>{t('or')}</Divider>
                    )}
                </>
            )}

            {!ssoOnly && (
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(urls.submit, { onFinish: () => form.reset('password') });
                    }}
                >
                    <Field label={t('Email')} htmlFor="email" error={form.errors.email}>
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            required
                            autoFocus={!sso}
                            autoComplete={withPasskeys ? 'username webauthn' : 'username'}
                            value={form.data.email}
                            onChange={(e) => form.setData('email', e.target.value)}
                        />
                    </Field>
                    <Field label={t('Password')} htmlFor="password" error={form.errors.password}>
                        <Input
                            id="password"
                            type="password"
                            name="password"
                            required
                            autoComplete="current-password"
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                        />
                    </Field>
                    <div className="flex items-center gap-2">
                        <Checkbox id="remember" checked={form.data.remember} onCheckedChange={(v) => form.setData('remember', v === true)} />
                        <Label htmlFor="remember" className="font-normal">
                            {t('Keep me signed in')}
                        </Label>
                    </div>
                    <Button type="submit" size="lg" className="w-full" disabled={form.processing}>
                        {form.processing && <LoaderCircle className="animate-spin" />}
                        {t('Sign in')}
                    </Button>
                </form>
            )}

            {canPasskey && (
                <>
                    <Divider>{t('or')}</Divider>
                    <Button type="button" variant="outline" size="lg" className="w-full" onClick={signInWithPasskey} disabled={passkeyBusy}>
                        <KeyRound />
                        {t('Sign in with a passkey')}
                    </Button>
                    {passkeyError ? (
                        <p className="mt-2 text-xs text-destructive" role="alert">
                            {passkeyError}
                        </p>
                    ) : (
                        passkeyNote && <p className="mt-2 text-xs text-muted-foreground">{passkeyNote}</p>
                    )}
                    <p className="mt-3 text-center text-xs text-muted-foreground">
                        {t('Face ID, Touch ID, Windows Hello, your phone or a security key — no password, no code.')}
                    </p>
                </>
            )}
        </AuthLayout>
    );
}
