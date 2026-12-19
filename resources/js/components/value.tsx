import { Check, Copy } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import { copyText } from '@/lib/http';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/**
 * A value to read and copy, in the dress of a field: an address, a key, a
 * fingerprint. As tall as an input, so it sits in a row of fields on their
 * line. `wrap` lets a long key take the lines it needs; `action` is what can
 * be done with the value beside copying it (show, hide).
 */
export function Value({ value, shown, label, wrap = false, action, className }: { value: string; shown?: ReactNode; label?: string; wrap?: boolean; action?: ReactNode; className?: string }) {
    const [copied, setCopied] = useState(false);

    return (
        <div className={cn('flex min-h-9 items-center gap-2 border border-input bg-muted/40 pr-1 pl-3', className)}>
            <span className={cn('min-w-0 flex-1 py-1.5 font-mono text-[0.8125rem] leading-5', wrap ? 'break-all' : 'truncate')} title={wrap ? undefined : typeof shown === 'string' || shown === undefined ? value : undefined}>
                {shown ?? value}
            </span>
            {action}
            {value !== '' && (
                <button
                    type="button"
                    className="grid size-7 shrink-0 place-items-center text-muted-foreground hover:bg-muted hover:text-foreground"
                    title={label ?? t('Copy')}
                    aria-label={label ?? t('Copy')}
                    onClick={async () => {
                        if (await copyText(value)) {
                            setCopied(true);
                            setTimeout(() => setCopied(false), 1500);
                        }
                    }}
                >
                    {copied ? <Check className="size-4 text-signal" /> : <Copy className="size-4" />}
                </button>
            )}
        </div>
    );
}

/** The small text button inside a value's box: Show, Hide. */
export function ValueAction({ children, ...props }: React.ComponentProps<'button'>) {
    return (
        <button type="button" className="shrink-0 px-1.5 text-xs font-medium text-signal underline-offset-2 hover:underline disabled:opacity-50" {...props}>
            {children}
        </button>
    );
}
