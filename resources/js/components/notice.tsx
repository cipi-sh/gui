import { CircleAlert, CircleCheck, Info, TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';

import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { cn } from '@/lib/utils';

type Tone = 'info' | 'success' | 'warn' | 'danger';

const VARIANT = { info: 'info', success: 'success', warn: 'warning', danger: 'destructive' } as const;
const ICON = { info: Info, success: CircleCheck, warn: TriangleAlert, danger: CircleAlert };

/** A message in the page: what happened, or what to know before going on. */
export function Notice({ type = 'info', title, children, className, actions }: { type?: Tone; title?: ReactNode; children?: ReactNode; className?: string; actions?: ReactNode }) {
    const Icon = ICON[type];

    return (
        <Alert variant={VARIANT[type]} className={cn(type === 'danger' && 'border-danger/30 bg-danger-soft', className)}>
            <Icon />
            {title && <AlertTitle className="line-clamp-none text-foreground">{title}</AlertTitle>}
            {children != null && children !== false && (
                // One block: a sentence with a name set in code or in bold stays a sentence, and paragraphs keep a gap between them.
                <AlertDescription className="block text-foreground/80 [&_code]:font-mono [&_code]:text-[0.85em] [&>:is(p,ul,ol,div,dl,pre)+:is(p,ul,ol,div,dl,pre)]:mt-1">{children}</AlertDescription>
            )}
            {actions && <div className="col-start-2 mt-2 flex flex-wrap gap-2">{actions}</div>}
        </Alert>
    );
}
