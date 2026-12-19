import { useCallback, useEffect, useState, useSyncExternalStore } from 'react';

export type Appearance = 'light' | 'dark' | 'system';

const KEY = 'cipi-gui-theme';

function stored(): Appearance {
    try {
        const value = localStorage.getItem(KEY);

        return value === 'light' || value === 'dark' ? value : 'system';
    } catch {
        return 'system';
    }
}

function systemDark(): boolean {
    return window.matchMedia('(prefers-color-scheme: dark)').matches;
}

function apply(appearance: Appearance): void {
    const dark = appearance === 'dark' || (appearance === 'system' && systemDark());
    document.documentElement.classList.toggle('dark', dark);
}

const listeners = new Set<() => void>();

function subscribe(listener: () => void) {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

function emit() {
    listeners.forEach((listener) => listener());
}

export function initializeAppearance(): void {
    apply(stored());
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
        if (stored() === 'system') {
            apply('system');
            emit();
        }
    });
}

export function useAppearance() {
    const appearance = useSyncExternalStore(subscribe, stored, () => 'system' as Appearance);
    const [resolved, setResolved] = useState<'light' | 'dark'>(() =>
        typeof document !== 'undefined' && document.documentElement.classList.contains('dark') ? 'dark' : 'light',
    );

    useEffect(() => {
        setResolved(document.documentElement.classList.contains('dark') ? 'dark' : 'light');
    }, [appearance]);

    const update = useCallback((value: Appearance) => {
        try {
            if (value === 'system') {
                localStorage.removeItem(KEY);
            } else {
                localStorage.setItem(KEY, value);
            }
        } catch {
            // private mode: the choice lasts for this page only
        }

        apply(value);
        emit();
    }, []);

    return { appearance, resolved, update } as const;
}
