import { Children, createContext, useContext, type ReactNode } from 'react';

import { Label } from '@/components/ui/label';
import { t, tServer } from '@/lib/i18n';
import { cn } from '@/lib/utils';

const InFields = createContext(false);

const COLS: Record<number, string> = {
    1: '',
    2: 'sm:grid-cols-2',
    3: 'sm:grid-cols-2 lg:grid-cols-3',
    4: 'sm:grid-cols-2 lg:grid-cols-4',
};

/**
 * Fields side by side that line up whatever their labels and hints say: every
 * field is three rows of one grid — its label, its control, what is said
 * under it — so the labels sit on one line, the controls on the next, the
 * hints on the third, in every column. `cols` is how many per row from a
 * tablet up, or the columns themselves ("sm:grid-cols-[2fr_1fr]").
 */
export function Fields({ cols = 2, className, children }: { cols?: 1 | 2 | 3 | 4 | string; className?: string; children: ReactNode }) {
    return (
        <InFields.Provider value>
            <div className={cn('flow-root', className)}>
                <div data-fields className={cn('-mb-4 grid gap-x-4', typeof cols === 'number' ? COLS[cols] : cols)}>
                    {children}
                </div>
            </div>
        </InFields.Provider>
    );
}

/**
 * A form field: its label, the control, a hint, and what the server said was
 * wrong. `below` is what belongs right under the control — a tick box that
 * goes with it, a second line of help.
 */
export function Field({
    label,
    htmlFor,
    hint,
    error,
    below,
    className,
    children,
}: {
    label?: ReactNode;
    htmlFor?: string;
    hint?: ReactNode;
    error?: string | null;
    below?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    const lined = useContext(InFields);
    // The first child is the control; whatever follows it — a tick box, a line of help — goes under it.
    const [control, ...rest] = Children.toArray(children);
    const under = (below || rest.length > 0 || error || hint) && (
        <div className="grid content-start gap-1.5">
            {rest}
            {below}
            {hint && !error && <p className="text-xs leading-relaxed text-muted-foreground [&_a]:text-signal [&_a]:underline-offset-2 hover:[&_a]:underline [&_code]:font-mono [&_code]:text-foreground/80">{hint}</p>}
            {error && (
                <p className="text-xs leading-relaxed text-destructive" role="alert">
                    {tServer(error)}
                </p>
            )}
        </div>
    );

    if (lined) {
        return (
            // The gaps are the rows' own padding, not the grid's: a row of fields with nothing under them ends at its controls.
            <div data-field className={cn('row-span-3 grid min-w-0 grid-rows-subgrid gap-y-0 pb-4', className)}>
                <div className="flex min-h-[1.625rem] items-end pb-1.5">{label && <Label htmlFor={htmlFor}><span className="leading-[1.2]">{label}</span></Label>}</div>
                <div className="min-w-0">{control}</div>
                <div className={under ? 'pt-1.5' : undefined}>{under}</div>
            </div>
        );
    }

    return (
        <div className={cn('grid min-w-0 content-start gap-1.5', className)}>
            {label && <Label htmlFor={htmlFor}><span className="leading-[1.2]">{label}</span></Label>}
            {control}
            {under}
        </div>
    );
}

/** The buttons of a row of fields, on the line of its controls — never a few pixels above or below them. */
export function FieldActions({ className, children }: { className?: string; children: ReactNode }) {
    const lined = useContext(InFields);

    if (lined) {
        return (
            <div data-field className={cn('row-span-3 grid grid-rows-subgrid gap-y-0 pb-4', className)}>
                <div className="min-h-[1.625rem]" aria-hidden="true" />
                <div className="flex min-h-9 flex-wrap items-center gap-2">{children}</div>
                <div />
            </div>
        );
    }

    return <div className={cn('flex flex-wrap items-center gap-2', className)}>{children}</div>;
}

/** The buttons under a form: one row, the main action first. */
export function FormActions({ className, children }: { className?: string; children: ReactNode }) {
    return <div className={cn('flex flex-wrap items-center gap-2', className)}>{children}</div>;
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

/** After a label: the field may be left empty. */
export function Optional() {
    return <span className="font-normal text-muted-foreground">({t('optional')})</span>;
}

