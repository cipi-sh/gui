import { MoreHorizontal, type LucideIcon } from 'lucide-react';

import { TableActions } from '@/components/page';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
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
    run: () => void;
};

const AT = {
    sm: ['hidden sm:flex', 'sm:hidden'],
    md: ['hidden md:flex', 'md:hidden'],
    lg: ['hidden lg:flex', 'lg:hidden'],
} as const;

/**
 * What can be done to a row. With room, a button each; below `from`, one menu
 * that says what each does — a row of buttons does not fit a phone, and icons
 * alone are a guess there.
 */
export function RowActions({ actions, name, from = 'sm' }: { actions: RowAction[]; name: string; from?: keyof typeof AT }) {
    if (actions.length === 0) {
        return null;
    }
    const [wide, narrow] = AT[from];
    const ordered = [...actions.filter((action) => action.some), ...actions.filter((action) => !action.some)];

    return (
        <>
            <TableActions className={wide}>
                {ordered.map((action) => (
                    <Button key={action.key} variant="ghost" size="sm" className={cn(action.danger && 'text-danger')} title={action.title} disabled={action.disabled} onClick={action.run}>
                        {action.icon && <action.icon />} {action.label}
                    </Button>
                ))}
            </TableActions>
            <TableActions className={narrow}>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="icon-sm" aria-label={t('Actions for :name', { name })}>
                            <MoreHorizontal />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        {actions.map((action) => (
                            <DropdownMenuItem key={action.key} variant={action.danger ? 'destructive' : 'default'} disabled={action.disabled} title={action.title} onSelect={action.run}>
                                {action.icon && <action.icon />} {action.label}
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            </TableActions>
        </>
    );
}
