import type { ReactNode } from 'react';

import { Label } from '@/components/ui/label';
import { tServer } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** A form field: its label, the control, a hint, and what the server said was wrong. */
export function Field({
    label,
    htmlFor,
    hint,
    error,
    className,
    children,
}: {
    label?: ReactNode;
    htmlFor?: string;
    hint?: ReactNode;
    error?: string | null;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className={cn('grid gap-1.5', className)}>
            {label && <Label htmlFor={htmlFor}>{label}</Label>}
            {children}
            {hint && !error && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && (
                <p className="text-xs text-destructive" role="alert">
                    {tServer(error)}
                </p>
            )}
        </div>
    );
}

export function Divider({ children }: { children: ReactNode }) {
    return (
        <div className="my-4 flex items-center gap-3 text-xs text-muted-foreground">
            <hr className="flex-1" />
            {children}
            <hr className="flex-1" />
        </div>
    );
}
