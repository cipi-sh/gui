import { Check, Copy, LoaderCircle } from 'lucide-react';
import { createContext, useContext, useState, type ReactNode } from 'react';

import { Icon } from '@/components/icon';
import { copyText } from '@/lib/http';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/**
 * The top of a page: where it is, what it is with what can be done from here
 * on the same line, then a line (or a row of badges) about it across the page.
 */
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
        <header className={cn('mb-6', className)}>
            {eyebrow && <div className="mb-1.5 text-xs text-muted-foreground">{eyebrow}</div>}
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                <h1 className="min-w-0 truncate text-2xl leading-9 font-bold tracking-tight">{title}</h1>
                {actions && <div className="flex max-w-full flex-wrap items-center gap-2">{actions}</div>}
            </div>
            {subtitle && <div className="mt-2 text-sm text-muted-foreground">{subtitle}</div>}
        </header>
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
                    <p className="mt-1 text-2xl font-bold tracking-tight">{value}</p>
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
            {copied ? <Check className="size-3 shrink-0 text-signal" /> : <Copy className="size-3 shrink-0 opacity-40 transition-opacity group-hover:opacity-100" />}
        </button>
    );
}

export function Spinner({ className }: { className?: string }) {
    return <LoaderCircle className={cn('size-4 animate-spin', className)} aria-hidden />;
}

const InCards = createContext(false);

/**
 * By the room the cards have, not by the window: beside the sidebar and the column of sections a page has
 * 728 px at 1280 — three cards, or a card with another a third its width beside it, would each be a narrow
 * column there. Side by side from: two 40rem, three 60rem, a card and its aside 56rem.
 */
const CARD_COLS: Record<number | 'aside', string> = {
    1: '',
    2: '@[40rem]/cards:grid-cols-2',
    3: '@[60rem]/cards:grid-cols-3',
    aside: '@[56rem]/cards:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]',
};

/**
 * Cards side by side that line up: the headings of a row are one height, so
 * the rules under them are one line across the page, and the cards end
 * together. Each card is two rows of this grid — its heading, its content.
 */
export function Cards({ cols = 2, className, children }: { cols?: 1 | 2 | 3 | 'aside' | string; className?: string; children: ReactNode }) {
    return (
        <InCards.Provider value>
            <div className={cn('@container/cards flow-root', className)}>
                <div data-cards className={cn('-mb-4 grid gap-x-4', CARD_COLS[cols as keyof typeof CARD_COLS] ?? cols)}>
                    {children}
                </div>
            </div>
        </InCards.Provider>
    );
}

/** A section of a page with a heading: a card. `flush` is for a table or a list that runs to the card's edges. */
export function Section({
    title,
    description,
    actions,
    children,
    className,
    flush = false,
}: {
    title?: ReactNode;
    description?: ReactNode;
    actions?: ReactNode;
    children?: ReactNode;
    className?: string;
    flush?: boolean;
}) {
    const lined = useContext(InCards);
    // The title and what is done from the heading share a line; the description has the line under them to itself,
    // as wide as the card — beside a badge or a button it was a narrow column on a phone.
    // A card that is its heading alone — nothing more to say — has no rule under it and no empty box.
    const bare = children == null || children === false;
    const head = (title || actions) && (
        <div className={cn('px-5 py-4', !bare && 'border-b')}>
            <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-3">
                {/* A button with no box at rest ends, as text does, on the card's edge: it is pulled out by its padding (see TableActions). */}
                {/* The title keeps its line whenever it fits the card: what is done from the heading goes under it, not the title into a column. */}
                {title && <h2 className="min-w-fit flex-1 text-base leading-8 font-semibold">{title}</h2>}
                {actions && <div className="flex min-h-8 max-w-full flex-wrap items-center gap-2 [&_[data-slot=button]]:h-8 [&_[data-slot=button]]:px-3 [&_[data-slot=button][data-size^=icon]]:w-8 [&_[data-slot=button][data-size^=icon]]:px-0 [&_input]:h-8 [&_select]:h-8 [&>[data-slot=button][data-variant=ghost]:last-child]:-mr-3">{actions}</div>}
            </div>
            {description && <p className="text-sm leading-relaxed text-muted-foreground [&_code]:font-mono [&_code]:text-[0.92em] [&_code]:text-foreground/80">{description}</p>}
        </div>
    );
    // A table that runs to the card's edges still begins and ends where the heading does: its outer cells take the card's padding.
    // The body is a container: which columns a table shows goes by the card's width (`@xl:table-cell`), never the window's —
    // beside the menus, or in the narrow column of two, a wide window still leaves a narrow card.
    const body = (
        <div className={cn('@container min-w-0', flush ? '[&_td:first-child]:pl-5 [&_td:last-child]:pr-5 [&_th:first-child]:pl-5 [&_th:last-child]:pr-5' : 'p-5')}>{children}</div>
    );

    if (lined) {
        return (
            <section className={cn('row-span-2 mb-4 grid min-w-0 grid-rows-subgrid gap-y-0 border bg-card', className)}>
                {head || <div />}
                {bare ? <div /> : body}
            </section>
        );
    }

    return (
        <section className={cn('min-w-0 border bg-card', className)}>
            {head}
            {!bare && body}
        </section>
    );
}

/**
 * The actions that end a table row. Their buttons have no box at rest, so the
 * group is pulled out by a button's padding: the last icon ends under the
 * column's heading, as the text of every other column does.
 */
export function TableActions({ className, children }: { className?: string; children: ReactNode }) {
    return <div className={cn('-mr-2 flex items-center justify-end gap-1 [&>[data-size=sm]:last-child]:pr-2', className)}>{children}</div>;
}

