import type { ReactNode } from 'react';

import { Notice } from '@/components/notice';
import { Copyable } from '@/components/page';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** Whether the server keeps for its own shell what gives access to it (`cipi api access-commands` off). A server that does not say has no such switch. */
export function accessOff(state: Record<string, any>): boolean {
    const said = state.accessCommands;

    return said?.supported === true && said.enabled === false;
}

/** A command to run at the server's shell, whole and copied with a click. */
export function ServerCommand({ command, className }: { command: string; className?: string }) {
    return (
        <Copyable value={command} label={t('Copy the command')} className={cn('w-full justify-between border bg-card px-3 py-2 font-mono text-xs text-foreground', className)}>
            <span className="whitespace-normal [overflow-wrap:anywhere]">{command}</span>
        </Copyable>
    );
}

/** In place of a form: what it did is done at the server's shell, and this is the command. */
export function OnTheServer({ command, children }: { command: string; children?: ReactNode }) {
    return (
        <Notice type="info" title={t('Done on the server, not from here')}>
            <p>{children ?? t('It gives access to the server, and this server keeps that for its own shell. Run it there:')}</p>
            <div>
                <ServerCommand command={command} />
            </div>
        </Notice>
    );
}
