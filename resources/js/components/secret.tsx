import { Check, Copy, Eye, EyeOff } from 'lucide-react';
import { useState } from 'react';

import { copyText } from '@/lib/http';
import { t } from '@/lib/i18n';

/** A value shown once — a password, a token, a path: hidden until asked for when it is a secret, copied in one click. */
export function Secret({ label, value, masked = false }: { label: string; value: string; masked?: boolean }) {
    const [show, setShow] = useState(!masked);
    const [copied, setCopied] = useState(false);

    return (
        <div className="flex items-center gap-3 border-b border-border px-3 py-2 last:border-b-0">
            <span className="w-32 shrink-0 text-xs text-muted-foreground">{label}</span>
            <code className="min-w-0 flex-1 break-all font-mono text-sm">{show ? value : '••••••••••••••••'}</code>
            {masked && (
                <button type="button" className="text-muted-foreground hover:text-foreground" onClick={() => setShow(!show)} aria-label={show ? t('Hide') : t('Reveal')}>
                    {show ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                </button>
            )}
            <button
                type="button"
                className="text-muted-foreground hover:text-foreground"
                aria-label={t('Copy')}
                onClick={async () => {
                    if (await copyText(value)) {
                        setCopied(true);
                        setTimeout(() => setCopied(false), 1500);
                    }
                }}
            >
                {copied ? <Check className="size-4 text-success" /> : <Copy className="size-4" />}
            </button>
        </div>
    );
}

export function SecretList({ children }: { children: React.ReactNode }) {
    return <div className="border border-border bg-card">{children}</div>;
}
