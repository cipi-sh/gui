import { useForm } from '@inertiajs/react';
import { KeyRound, LoaderCircle } from 'lucide-react';
import { useState } from 'react';

import { Divider, Field } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AuthLayout from '@/layouts/auth-layout';
import { postForm } from '@/lib/http';
import { t } from '@/lib/i18n';
import { passkeys, passkeyWhy } from '@/lib/passkeys';

type Props = {
    email: string;
    secret: string;
    qrCodeSvg: string;
    sso: boolean;
    ssoLabel: string;
    passkeys: boolean;
    urls: { enable: string; passkeyOptions: string; passkeyRegister: string; logout: string };
};

export default function TwoFactorSetup({ email, secret, qrCodeSvg, sso, ssoLabel, passkeys: withPasskeys, urls }: Props) {
    const form = useForm({ code: '' });
    const canPasskey = withPasskeys && typeof window !== 'undefined' && passkeys.supported();
    const [passkeyError, setPasskeyError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const addPasskey = async () => {
        setPasskeyError(null);
        setBusy(true);
        try {
            await passkeys.add(urls.passkeyOptions, urls.passkeyRegister, { setup: 1 });
        } catch (e) {
            setPasskeyError(passkeyWhy(e));
            setBusy(false);
        }
    };

    return (
        <AuthLayout
            title={t('Set up two-factor authentication')}
            description={t('An admin of this panel requires it for every account. It takes a minute, once.')}
        >
            <div className="grid gap-4">
                <ol className="list-decimal space-y-1 pl-5 text-sm text-muted-foreground">
                    <li>{t('Open an authenticator app on your phone — 1Password, Aegis, Google Authenticator, Microsoft Authenticator…')}</li>
                    <li>{t('Scan this QR code, or type the setup key.')}</li>
                    <li>{t('Enter the 6-digit code the app shows.')}</li>
                </ol>

                <div className="flex items-center gap-4">
                    {/* The QR code is made by the panel itself (bacon/bacon-qr-code), from the secret it just generated. */}
                    <div className="size-32 shrink-0 border bg-white p-1.5 [&>svg]:size-full" dangerouslySetInnerHTML={{ __html: qrCodeSvg }} />
                    <div className="min-w-0">
                        <p className="text-xs text-muted-foreground">
                            {t('Setup key for')} <span className="font-medium text-foreground">{email}</span>
                        </p>
                        <p className="font-mono text-sm break-all select-all">{secret.replace(/(.{4})/g, '$1 ').trim()}</p>
                    </div>
                </div>

                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(urls.enable, { onError: () => form.reset('code') });
                    }}
                >
                    <Field label={t('Verification code')} htmlFor="code" error={form.errors.code}>
                        <Input
                            id="code"
                            name="code"
                            inputMode="numeric"
                            pattern="[0-9]{6}"
                            maxLength={6}
                            placeholder="000000"
                            required
                            autoFocus
                            autoComplete="one-time-code"
                            className="h-11 text-center font-mono text-lg tracking-[0.5em]"
                            value={form.data.code}
                            onChange={(e) => form.setData('code', e.target.value.replace(/\D/g, ''))}
                        />
                    </Field>
                    <Button type="submit" size="lg" className="w-full" disabled={form.processing}>
                        {form.processing && <LoaderCircle className="animate-spin" />}
                        {t('Turn on 2FA and continue')}
                    </Button>
                </form>

                <p className="text-xs text-muted-foreground">
                    {t('From now on every sign-in asks for a code from this app. Lost the phone? An admin can reset your 2FA from Team, or on the server:')}{' '}
                    <code>sudo cipi gui reset-user</code>
                </p>

                {canPasskey && (
                    <div>
                        <Divider>{t('or')}</Divider>
                        <Button type="button" variant="outline" size="lg" className="w-full" onClick={addPasskey} disabled={busy}>
                            <KeyRound />
                            {t('Use a passkey instead')}
                        </Button>
                        {passkeyError && (
                            <p className="mt-2 text-xs text-destructive" role="alert">
                                {passkeyError}
                            </p>
                        )}
                        <p className="mt-2 text-xs text-muted-foreground">
                            {t('Face ID, Touch ID, Windows Hello, a phone or a security key: it counts as two-factor authentication, and you can sign in with it alone.')}
                        </p>
                    </div>
                )}
                {sso && (
                    <p className="text-xs text-muted-foreground">
                        {t('Signing in with :label instead? Its own MFA counts: sign out and use “Sign in with :label”.', { label: ssoLabel })}
                    </p>
                )}
            </div>

            <div className="mt-4 text-center">
                <Button type="button" variant="link" size="sm" className="text-muted-foreground" onClick={() => postForm(urls.logout)}>
                    {t('Sign out')}
                </Button>
            </div>
        </AuthLayout>
    );
}
