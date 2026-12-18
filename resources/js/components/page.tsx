import { Check, Copy, LoaderCircle } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import { Icon } from '@/components/icon';
import { copyText } from '@/lib/http';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** The top of a page: what it is, a line about it, what can be done from here. */
export function PageHeader({
    title,
    subtitle,
    eyebrow,
    actions,
    className,
}: {
    title: ReactNode;
    subtitle?: ReactNode;
    eyebrow?: ReactNode;
    actions?: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('mb-6 flex flex-wrap items-end justify-between gap-4', className)}>
            <div className="min-w-[14rem] flex-1">
                {eyebrow && <div className="mb-1 text-xs text-muted-foreground">{eyebrow}</div>}
                <h1 className="truncate text-2xl font-bold tracking-tight">{title}</h1>
                {subtitle && <div className="mt-1 text-sm text-muted-foreground">{subtitle}</div>}
            </div>
            {actions && <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div>}
        </div>
    );
}

/** Nothing here yet — and what to do about it. */
export function Empty({ icon = 'info', title, children, actions, className }: { icon?: string; title: ReactNode; children?: ReactNode; actions?: ReactNode; className?: string }) {
    return (
        <div className={cn('mx-auto flex max-w-xl flex-col items-center px-6 py-12 text-center', className)}>
            <div className="mb-4 grid size-11 place-items-center border bg-muted text-muted-foreground">
                <Icon name={icon} className="size-5" />
            </div>
            <h3 className="text-base font-semibold">{title}</h3>
            {children && <p className="mt-1.5 text-sm text-balance text-muted-foreground">{children}</p>}
            {actions && <div className="mt-4 flex flex-wrap justify-center gap-2">{actions}</div>}
        </div>
    );
}

/** A number with its name: the cards at the top of a page. */
export function Stat({ label, value, meta, loading, tone }: { label: ReactNode; value?: ReactNode; meta?: ReactNode; loading?: boolean; tone?: 'danger' | 'warning' }) {
    return (
        <div className="border bg-card p-4">
            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{label}</p>
            {loading ? (
                <div className="mt-2 h-8 w-24 animate-pulse bg-muted" />
            ) : (
                <>
                    <p className="mt-1 text-2xl font-bold tracking-tight tabular-nums">{value}</p>
                    {meta && <p className={cn('mt-0.5 text-xs text-muted-foreground', tone === 'danger' && 'text-danger', tone === 'warning' && 'text-warning')}>{meta}</p>}
                </>
            )}
        </div>
    );
}

/** A bar that fills: lime while there is room, amber when it is getting tight, red when it is. */
export function Meter({ percent, className }: { percent: number | null | undefined; className?: string }) {
    const value = percent == null ? 0 : Math.max(0, Math.min(100, percent));

    return (
        <div className={cn('h-1.5 w-full bg-muted', className)} role="meter" aria-valuenow={value} aria-valuemin={0} aria-valuemax={100}>
            <div className={cn('h-full bg-lime transition-[width]', value >= 90 ? 'bg-danger' : value >= 75 ? 'bg-warning' : '')} style={{ width: `${value}%` }} />
        </div>
    );
}

/** A state as a small square and a word: lime is live. */
export function Dot({ tone = 'ok', className }: { tone?: 'ok' | 'warn' | 'bad' | 'idle'; className?: string }) {
    return <span className={cn('inline-block size-2 shrink-0', { ok: 'bg-lime', warn: 'bg-warning', bad: 'bg-danger', idle: 'bg-muted-foreground/40' }[tone], className)} />;
}

/** A value to copy with a click: an IP, a key, a command. */
export function Copyable({ value, label, className, children }: { value: string; label?: string; className?: string; children?: ReactNode }) {
    const [copied, setCopied] = useState(false);

    return (
        <button
            type="button"
            title={label ?? t('Copy')}
            className={cn('group inline-flex max-w-full items-center gap-1 text-left hover:text-foreground', className)}
            onClick={async (e) => {
                e.stopPropagation();
                if (await copyText(value)) {
                    setCopied(true);
                    setTimeout(() => setCopied(false), 1500);
                }
            }}
        >
            <span className="truncate">{children ?? value}</span>
            {copied ? <Check className="size-3 shrink-0 text-signal" /> : <Copy className="size-3 shrink-0 opacity-0 transition-opacity group-hover:opacity-60" />}
        </button>
    );
}

export function Spinner({ className }: { className?: string }) {
    return <LoaderCircle className={cn('size-4 animate-spin', className)} aria-hidden />;
}

/** A section of a page with a heading: a card. */
export function Section({ title, description, actions, children, className }: { title?: ReactNode; description?: ReactNode; actions?: ReactNode; children: ReactNode; className?: string }) {
    return (
        <section className={cn('border bg-card', className)}>
            {(title || actions) && (
                <div className="flex flex-wrap items-start justify-between gap-3 border-b px-5 py-4">
                    <div className="min-w-[12rem] flex-1">
                        {title && <h2 className="text-base font-semibold">{title}</h2>}
                        {description && <p className="mt-0.5 text-sm text-muted-foreground">{description}</p>}
                    </div>
                    {actions && <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div>}
                </div>
            )}
            <div className="p-5">{children}</div>
        </section>
    );
}
