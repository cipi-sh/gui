import { cn } from '@/lib/utils';

/**
 * The Cipi mark: four cells, one per app; one is lime — the one that is live —
 * and holds a prompt. Sharp corners, as drawn (cipi.sh/docs/brand).
 */
export function LogoMark({ className }: { className?: string }) {
    return (
        <svg viewBox="0 0 64 64" role="img" aria-label="Cipi" className={cn('size-7 shrink-0', className)}>
            <rect x="2" y="2" width="28" height="28" className="fill-foreground" />
            <rect x="34" y="2" width="28" height="28" fill="#84CC16" />
            <rect x="2" y="34" width="28" height="28" className="fill-foreground" />
            <rect x="34" y="34" width="28" height="28" className="fill-foreground" />
            <path d="M40 9 L47 16 L40 23" fill="none" stroke="#14201A" strokeWidth="4" strokeLinecap="square" />
            <rect x="49" y="20" width="8" height="4" fill="#14201A" />
        </svg>
    );
}

export function Logo({ className }: { className?: string }) {
    return (
        <span className={cn('inline-flex items-center gap-2.5 text-xl font-bold tracking-tight', className)}>
            <LogoMark />
            cipi
        </span>
    );
}
