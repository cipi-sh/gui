import { t } from '@/lib/i18n';

/**
 * Passkeys: the browser half of the ceremonies. The panel's routes give the
 * options and check the answers (CipiGui\Services\WebAuthn); here they only
 * travel between them and navigator.credentials, as base64url.
 */
const b64 = (buf: ArrayBuffer): string =>
    btoa(String.fromCharCode(...new Uint8Array(buf)))
        .replace(/\+/g, '-')
        .replace(/\//g, '_')
        .replace(/=+$/, '');

const unb64 = (s: string): ArrayBuffer => {
    let v = s.replace(/-/g, '+').replace(/_/g, '/');
    v += '='.repeat((4 - (v.length % 4)) % 4);

    return Uint8Array.from(atob(v), (c) => c.charCodeAt(0)).buffer;
};

const csrf = (): string => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

async function post(url: string, body: Record<string, unknown> = {}): Promise<any> {
    const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(body),
    });
    let data: any = {};
    try {
        data = await res.json();
    } catch {
        data = {};
    }
    if (!res.ok) {
        throw new Error(data.message || t('The panel answered :status.', { status: res.status }));
    }

    return data;
}

function asJson(cred: any): Record<string, unknown> {
    const r = cred.response;
    const out: any = { id: cred.id, rawId: b64(cred.rawId), type: cred.type, response: { clientDataJSON: b64(r.clientDataJSON) } };
    if (r.attestationObject) {
        out.response.attestationObject = b64(r.attestationObject);
        out.response.transports = typeof r.getTransports === 'function' ? r.getTransports() : [];
    }
    if (r.authenticatorData) {
        out.response.authenticatorData = b64(r.authenticatorData);
        out.response.signature = b64(r.signature);
        out.response.userHandle = r.userHandle ? b64(r.userHandle) : null;
    }

    return out;
}

export function passkeyWhy(e: any): string {
    if (e && (e.name === 'NotAllowedError' || e.name === 'AbortError')) {
        return t('Cancelled, or no passkey of this panel on this device.');
    }
    if (e && e.name === 'InvalidStateError') {
        return t('This device already has a passkey for your account.');
    }
    if (e && e.name === 'SecurityError') {
        return t("Passkeys need https and the panel's own address.");
    }

    return (e && e.message) || t('The passkey did not go through.');
}

let conditional: AbortController | null = null;

export const passkeys = {
    supported: (): boolean => !!(window.PublicKeyCredential && navigator.credentials && typeof navigator.credentials.get === 'function'),

    /** Sign in, or the second step: options from optionsUrl, the answer to submitUrl. */
    async use(optionsUrl: string, submitUrl: string, extra: Record<string, unknown> = {}, mediation: 'conditional' | null = null): Promise<any> {
        if (conditional && mediation !== 'conditional') {
            conditional.abort();
            conditional = null;
        }
        const o = await post(optionsUrl);
        o.challenge = unb64(o.challenge);
        o.allowCredentials = (o.allowCredentials || []).map((c: any) => ({ ...c, id: unb64(c.id) }));
        const args: any = { publicKey: o };
        if (mediation === 'conditional') {
            conditional = new AbortController();
            args.mediation = 'conditional';
            args.signal = conditional.signal;
        }
        const cred = await navigator.credentials.get(args);
        const res = await post(submitUrl, { credential: asJson(cred), ...extra });
        if (res.redirect) {
            window.location.assign(res.redirect);
        }

        return res;
    },

    async add(optionsUrl: string, submitUrl: string, extra: Record<string, unknown> = {}): Promise<any> {
        const o = await post(optionsUrl);
        o.challenge = unb64(o.challenge);
        o.user.id = unb64(o.user.id);
        o.excludeCredentials = (o.excludeCredentials || []).map((c: any) => ({ ...c, id: unb64(c.id) }));
        const cred = await navigator.credentials.create({ publicKey: o });
        const res = await post(submitUrl, { credential: asJson(cred), ...extra });
        if (res.redirect) {
            window.location.assign(res.redirect);
        }

        return res;
    },

    /** Autofill: the email field offers this panel's passkeys as the person types. */
    async autofill(optionsUrl: string, submitUrl: string, onError?: (message: string) => void): Promise<void> {
        try {
            const pkc: any = window.PublicKeyCredential;
            if (!pkc || !pkc.isConditionalMediationAvailable || !(await pkc.isConditionalMediationAvailable())) {
                return;
            }
            await this.use(optionsUrl, submitUrl, {}, 'conditional');
        } catch (e: any) {
            if (e && e.name !== 'AbortError' && e.name !== 'NotAllowedError' && onError) {
                onError(passkeyWhy(e));
            }
        }
    },
};
