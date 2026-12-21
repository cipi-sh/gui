import { useCallback, useState, type ReactNode } from 'react';

import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { t } from '@/lib/i18n';

type Ask = { title: string; body?: ReactNode; confirm?: string; danger?: boolean; run: () => void };

/**
 * "Are you sure?" before an action that changes something for visitors or
 * cannot be taken back: `ask()` opens it, and the action runs on Confirm only.
 * Render `dialog` once in the page.
 */
export function useConfirm(): { dialog: ReactNode; ask: (ask: Ask) => void } {
    const [pending, setPending] = useState<Ask | null>(null);
    const ask = useCallback((next: Ask) => setPending(next), []);

    const dialog = (
        <AlertDialog open={pending !== null} onOpenChange={(open) => !open && setPending(null)}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{pending?.title}</AlertDialogTitle>
                    {pending?.body ? <AlertDialogDescription asChild><div>{pending.body}</div></AlertDialogDescription> : <AlertDialogDescription className="sr-only">{pending?.title}</AlertDialogDescription>}
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{t('Cancel')}</AlertDialogCancel>
                    <AlertDialogAction
                        className={pending?.danger ? 'bg-destructive text-white hover:bg-destructive/90' : undefined}
                        onClick={() => {
                            const run = pending?.run;
                            setPending(null);
                            run?.();
                        }}
                    >
                        {pending?.confirm ?? t('Confirm')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );

    return { dialog, ask };
}
