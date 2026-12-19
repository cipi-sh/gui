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

type Props = { totp: boolean; passkey: boolean; urls: { verify: string; passkeyOptions: string; passkey: string; logout: string } };

export default function TwoFactor({ totp, passkey, urls }: Props) {
    const form = useForm({ code: '' });
    const supported = typeof window !== 'undefined' && passkeys.supported();
    const [passkeyError, setPasskeyError] = useState<string | null>(
        passkey && !supported ? t('This browser has no passkeys: use the code from your authenticator app.') : null,
    );
    const [busy, setBusy] = useState(false);

    const usePasskey = async () => {
        setPasskeyError(null);
        setBusy(true);
        try {
            await passkeys.use(urls.passkeyOptions, urls.passkey);
        } catch (e) {
            setPasskeyError(passkeyWhy(e));
            setBusy(false);
        }
    };

    return (
        <AuthLayout
            title={t('Two-factor check')}
            description={
                totp
                    ? passkey
                        ? t('Enter the 6-digit code from your authenticator app, or use a passkey.')
                        : t('Enter the 6-digit code from your authenticator app.')
                    : t('Use your passkey to finish signing in.')
            }
        >
            {totp && (
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(urls.verify, { onError: () => form.reset('code') });
                    }}
                >
                    <Field error={form.errors.code}>
                        <Input
                            id="code"
                            name="code"
                            aria-label={t('Authentication code')}
                            inputMode="numeric"
                            pattern="[0-9]{6}"
                            maxLength={6}
                            placeholder="000000"
                            required
                            autoFocus={!passkey}
                            autoComplete="one-time-code"
                            className="h-12 text-center font-mono text-xl tracking-[0.5em]"
                            value={form.data.code}
                            onChange={(e) => form.setData('code', e.target.value.replace(/\D/g, ''))}
                        />
                    </Field>
                    <Button type="submit" size="lg" className="w-full" disabled={form.processing}>
                        {form.processing && <LoaderCircle className="animate-spin" />}
                        {t('Verify')}
                    </Button>
                </form>
            )}

            {passkey && (
                <>
                    {totp && <Divider>{t('or')}</Divider>}
                    <Button type="button" variant={totp ? 'outline' : 'default'} size="lg" className="w-full" onClick={usePasskey} disabled={busy || !supported}>
                        <KeyRound />
                        {t('Use a passkey')}
                    </Button>
                    {passkeyError && (
                        <p className="mt-2 text-xs text-destructive" role="alert">
                            {passkeyError}
                        </p>
                    )}
                </>
            )}

            <div className="mt-4 text-center">
                <Button type="button" variant="link" size="sm" className="text-muted-foreground" onClick={() => postForm(urls.logout)}>
                    {t('Use another account')}
                </Button>
            </div>
        </AuthLayout>
    );
}
