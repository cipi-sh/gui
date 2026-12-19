import type { ComponentProps, ReactNode } from 'react';

import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';

/**
 * Facts about one thing, a label beside each: what a <dl> is for. The labels take the room of the longest —
 * never more than half the card: past that a label wraps, and the values keep their half.
 */
export function Details({ children, className }: { children: ReactNode; className?: string }) {
    return <dl className={cn('grid grid-cols-[fit-content(50%)_minmax(0,1fr)] items-baseline gap-x-5 gap-y-2 text-sm leading-6 [&_code]:whitespace-nowrap', className)}>{children}</dl>;
}

export function Detail({ label, children, mono, className }: { label: ReactNode; children: ReactNode; mono?: boolean; className?: string }) {
    return (
        <>
            <dt className="min-w-24 text-muted-foreground">{label}</dt>
            <dd className={cn('min-w-0 break-words', mono && 'font-mono text-[0.8125rem]', className)}>{children}</dd>
        </>
    );
}

/**
 * The classes of a native select: the same box as an input — height, border, fill, focus — with the browser's own list.
 * The browser's arrow is replaced by the panel's (select-box): with its own, a select's text begins four pixels after an input's.
 */
export const selectClass =
    'select-box h-9 w-full min-w-0 border border-input bg-transparent pr-8 pl-3 text-base outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 md:text-sm dark:bg-input/30 [&>option]:bg-popover [&>option]:text-popover-foreground';

/** The browser's own select, in the panel's dress: the right one for a long list on a phone. */
export function NativeSelect({ className, ...props }: ComponentProps<'select'>) {
    return <select className={cn(selectClass, className)} {...props} />;
}

/** A line under a field or a heading that says what it is for. */
export function Hint({ children, className }: { children: ReactNode; className?: string }) {
    return <p className={cn('text-xs text-muted-foreground [&_a]:text-signal [&_a]:underline-offset-2 hover:[&_a]:underline [&_code]:font-mono [&_code]:text-foreground/80', className)}>{children}</p>;
}

/** A label with a tick box before it. */
export function Check({ children, className, ...props }: { children: ReactNode; className?: string } & ComponentProps<typeof Checkbox>) {
    return (
        <label className={cn('flex cursor-pointer items-start gap-2 text-sm', className)}>
            <Checkbox className="mt-0.5" {...props} />
            <span className="min-w-0">{children}</span>
        </label>
    );
}
