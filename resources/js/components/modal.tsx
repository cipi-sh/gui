import type { ReactNode } from 'react';

import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

/**
 * A dialog the screen opens and closes (its state says when): `onClose` is
 * the screen's own action. `persistent` keeps a dialog with a form open on a
 * click outside it — Cancel, the X and Escape close it.
 */
export function Modal({
    open = true,
    title,
    subtitle,
    size,
    persistent = false,
    onClose,
    children,
}: {
    open?: boolean;
    title: ReactNode;
    subtitle?: ReactNode;
    size?: 'lg' | 'xl';
    persistent?: boolean;
    onClose: () => void;
    children: ReactNode;
}) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent
                className={cn('flex max-h-[90svh] flex-col gap-0 p-0', size === 'lg' && 'sm:max-w-2xl', size === 'xl' && 'sm:max-w-4xl')}
                onInteractOutside={(e) => persistent && e.preventDefault()}
            >
                <DialogHeader className="shrink-0 border-b px-5 py-4 text-left">
                    <DialogTitle>{title}</DialogTitle>
                    {subtitle ? <DialogDescription>{subtitle}</DialogDescription> : <DialogDescription className="sr-only">{title}</DialogDescription>}
                </DialogHeader>
                {children}
            </DialogContent>
        </Dialog>
    );
}

/** The body of a dialog: it scrolls when the dialog is taller than the window, and a table in it answers to its width (`@xl:table-cell`). */
export function ModalBody({ className, children }: { className?: string; children: ReactNode }) {
    return <div className={cn('@container scrollbar-thin min-h-0 flex-1 overflow-y-auto px-5 py-4', className)}>{children}</div>;
}

export function ModalFooter({ className, children }: { className?: string; children: ReactNode }) {
    return <div className={cn('flex shrink-0 flex-wrap justify-end gap-2 border-t px-5 py-3', className)}>{children}</div>;
}
