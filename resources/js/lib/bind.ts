import type { ChangeEvent } from 'react';

import type { Screen } from '@/hooks/use-screen';

function read(state: Record<string, any>, path: string): unknown {
    return path.split('.').reduce<any>((at, key) => (at == null ? undefined : at[key]), state);
}

/**
 * What wire:model did, for a field of a screen: its value from the state, and
 * the change put back into it (`live`: sent at once, not with the next action).
 * A name may be a path into an array of the state: "phpIniForm.memory_limit".
 */
export function bind(s: Screen<any, any>) {
    return {
        value: (name: string) => read(s.state, name),
        text: (name: string, live = false) => ({
            value: String(read(s.state, name) ?? ''),
            onChange: (e: ChangeEvent<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>) => s.set(name, e.target.value, live),
        }),
        check: (name: string, live = false) => ({
            checked: Boolean(read(s.state, name)),
            onCheckedChange: (value: boolean | 'indeterminate') => s.set(name, value === true, live),
        }),
    };
}
