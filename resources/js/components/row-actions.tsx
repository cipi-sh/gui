import { Link } from '@inertiajs/react';
import { MoreHorizontal, type LucideIcon } from 'lucide-react';

import { Spinner, TableActions } from '@/components/page';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export type RowAction = {
    key: string;
    label: string;
    icon?: LucideIcon;
    /** Said on hover: what it does, or why it cannot be done. */
    title?: string;
    danger?: boolean;
    disabled?: boolean;
    /** Not every row has it: it is drawn first, so the ones every row has keep their columns down the list. */
    some?: boolean;
    /** Rarely wanted: it stays in the menu even where the others are buttons. */
    more?: boolean;
    /** At work: a spinner in its place, and it waits. */
    busy?: boolean;
    /** A page to go to, in place of something to run: a link, to open in a tab of its own too. */
    href?: string;
    run?: () => void;
};

// By the width of the card the table is in, not of the window: beside a menu, or in a narrow column, a wide window still has a narrow table.
const AT = {
    sm: ['hidden @xl:flex', '@xl:hidden'],
    md: ['hidden @2xl:flex', '@2xl:hidden'],
    lg: ['hidden @3xl:flex', '@3xl:hidden'],
    xl: ['hidden @[54rem]:flex', '@[54rem]:hidden'],
} as const;

function Menu({ actions, name }: { actions: RowAction[]; name: string }) {
    // What removes comes last, under a rule: not the item a hand lands on by habit.
    const first = actions.findIndex((action) => action.danger);
    const ruled = first > 0 && actions.slice(first).every((action) => action.danger);

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon-sm" aria-label={t('Actions for :name', { name })}>
                    <MoreHorizontal />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {actions.map((action, i) => {
                    const label = (
                        <>
                            {action.icon && <action.icon />} {action.label}
                        </>
                    );

                    return (
                        <span key={action.key} className="contents">
                            {ruled && i === first && <DropdownMenuSeparator />}
                            {action.href ? (
                                <DropdownMenuItem asChild disabled={action.disabled} title={action.title}>
                                    <Link href={action.href}>{label}</Link>
                                </DropdownMenuItem>
                            ) : (
                                <DropdownMenuItem variant={action.danger ? 'destructive' : 'default'} disabled={action.disabled || action.busy} title={action.title} onSelect={action.run}>
                                    {label}
                                </DropdownMenuItem>
                            )}
                        </span>
                    );
                })}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/**
 * What can be done to a row. With room, a button each — and one menu for the
 * ones marked `more`; below `from`, one menu that says what each does: a row
 * of buttons does not fit a phone, and icons alone are a guess there.
 */
export function RowActions({ actions, name, from = 'sm' }: { actions: RowAction[]; name: string; from?: keyof typeof AT }) {
    if (actions.length === 0) {
        return null;
    }
    const [wide, narrow] = AT[from];
    const buttons = actions.filter((action) => !action.more);
    const ordered = [...buttons.filter((action) => action.some), ...buttons.filter((action) => !action.some)];
    const more = actions.filter((action) => action.more);

    return (
        <>
            <TableActions className={wide}>
                {ordered.map((action) =>
                    action.href ? (
                        <Button key={action.key} asChild variant="ghost" size="sm" title={action.title}>
                            <Link href={action.href}>
                                {action.icon && <action.icon />} {action.label}
                            </Link>
                        </Button>
                    ) : (
                        <Button key={action.key} variant="ghost" size="sm" className={cn(action.danger && 'text-danger')} title={action.title} disabled={action.disabled || action.busy} onClick={action.run}>
                            {/* The label keeps its room while it works: the buttons after it do not move. */}
                            {action.busy ? (
                                <span className="relative">
                                    <span className="invisible">{action.label}</span>
                                    <Spinner className="absolute inset-0 m-auto size-3" />
                                </span>
                            ) : (
                                <>
                                    {action.icon && <action.icon />} {action.label}
                                </>
                            )}
                        </Button>
                    ),
                )}
                {more.length > 0 && <Menu actions={more} name={name} />}
            </TableActions>
            <TableActions className={narrow}>
                <Menu actions={actions} name={name} />
            </TableActions>
        </>
    );
}
