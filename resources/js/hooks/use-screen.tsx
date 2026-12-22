import { router, usePage } from '@inertiajs/react';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { toast } from 'sonner';

import { HttpError, postJson } from '@/lib/http';
import { t, tServer } from '@/lib/i18n';
import type { ScreenPayload, SharedProps } from '@/types';

/**
 * A screen, from the page's side.
 *
 * The server holds what a screen does (src/Screens); the page holds what it
 * looks like. Between the two travels the screen's state, signed: the page
 * reads it, changes the properties it may (`set`), asks for an action
 * (`call`), and gets the screen back — state, data to show, messages.
 *
 *     const s = useScreen(props.screen);
 *     <Input value={s.state.q} onChange={(e) => s.set('q', e.target.value)} />
 *     <Button onClick={() => s.call('search')} disabled={s.busy}>…</Button>
 *
 * Calls are sent one at a time, each with the state the one before left:
 * two clicks cannot race. A property changed with `set` goes with the next
 * call; `set(name, value, true)` sends it at once (what a filter does).
 *
 * A read — opening a section, `load('setTab', tab)` — gives way to the read
 * that follows it: a section still being read is let go as soon as another is
 * asked for, and one still waiting its turn is not sent at all. A section
 * that takes long (a server that measures its disk) never holds up the next
 * click. A change (`call`) is never let go: it waits for its turn.
 */

type Listener = (params: Record<string, any>) => void;

/** What screens say to one another on a page: one's dispatch is another's listener. */
const bus = new Map<string, Set<Listener>>();

export function onScreenEvent(event: string, listener: Listener): () => void {
    if (!bus.has(event)) {
        bus.set(event, new Set());
    }
    bus.get(event)!.add(listener);

    return () => {
        bus.get(event)?.delete(listener);
    };
}

function emit(event: string, params: Record<string, any>): void {
    bus.get(event)?.forEach((listener) => listener(params));
}

/** A toast for what the server says: notify(type, message). */
export function notify(type: string | undefined, message: string | undefined): void {
    const text = tServer(message);
    if (!text) {
        return;
    }
    if (type === 'error') {
        toast.error(text, { duration: 8000 });
    } else if (type === 'warning') {
        toast.warning(text, { duration: 8000 });
    } else if (type === 'success') {
        toast.success(text);
    } else {
        toast.info(text);
    }
}

export type Screen<S = Record<string, any>, D = Record<string, any>> = {
    name: string;
    state: S;
    data: D;
    errors: Record<string, string>;
    children: Record<string, string>;
    title: string | null;
    /** A call is under way; `busyWith` names it. */
    busy: boolean;
    busyWith: string | null;
    isBusy: (method?: string) => boolean;
    set: (name: string, value: unknown, live?: boolean) => void;
    setMany: (values: Record<string, unknown>, live?: boolean) => void;
    call: (method: string, ...params: unknown[]) => Promise<ScreenPayload<S, D> | null>;
    /** A read the next read makes unnecessary: opening a section, a list. */
    load: (method: string, ...params: unknown[]) => Promise<ScreenPayload<S, D> | null>;
    refresh: () => Promise<ScreenPayload<S, D> | null>;
    error: (name: string) => string | undefined;
};

export function useScreen<S = Record<string, any>, D = Record<string, any>>(initial: ScreenPayload<S, D>): Screen<S, D> {
    const { urls } = usePage<SharedProps>().props;
    const [payload, setPayload] = useState(initial);
    const [local, setLocal] = useState<Record<string, unknown>>({});
    const [busyWith, setBusyWith] = useState<string | null>(null);

    // What the next call sends: the latest signed state, and the properties changed since.
    const snapshot = useRef(initial.snapshot);
    const pending = useRef<Record<string, unknown>>({});
    const queue = useRef<Promise<unknown>>(Promise.resolve());
    const alive = useRef(true);
    const liveTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
    // The read under way, to let go when another is asked for; the last read asked, to skip the ones before it.
    const reading = useRef<AbortController | null>(null);
    const lastRead = useRef(0);

    // Another visit to the same page gives a new screen: start from it.
    useEffect(() => {
        snapshot.current = initial.snapshot;
        pending.current = {};
        setPayload(initial);
        setLocal({});
    }, [initial.snapshot]);

    useEffect(() => {
        alive.current = true;

        return () => {
            alive.current = false;
            if (liveTimer.current) {
                clearTimeout(liveTimer.current);
            }
        };
    }, []);

    const take = useCallback((next: ScreenPayload<S, D>) => {
        snapshot.current = next.snapshot;
        if (!alive.current) {
            return;
        }
        setPayload(next);
        // What was typed while the answer was on its way is still to send: it stays on the page.
        setLocal({ ...pending.current });
        // What it keeps in the address follows its state, without a visit.
        const urlProps = Object.entries(next.url ?? {});
        if (urlProps.length > 0) {
            const address = new URL(window.location.href);
            for (const [prop, { as, except }] of urlProps) {
                // A server's UUID where the screen keeps its number (urlValues), else the value itself.
                const value = next.urlValues?.[prop] ?? (next.state as Record<string, unknown>)[prop];
                if (value !== null && typeof value === 'object') {
                    // A map (what a list opened from a row needs of that row): scope[zone]=…, one entry each; none when it is empty.
                    for (const key of [...address.searchParams.keys()]) {
                        if (key === as || key.startsWith(`${as}[`)) {
                            address.searchParams.delete(key);
                        }
                    }
                    for (const [key, item] of Object.entries(value as Record<string, unknown>)) {
                        if (item != null && typeof item !== 'object') {
                            address.searchParams.set(`${as}[${key}]`, String(item));
                        }
                    }
                } else if (value == null || value === '' || value === except || String(value) === String(except)) {
                    address.searchParams.delete(as);
                } else {
                    address.searchParams.set(as, String(value));
                }
            }
            if (address.href !== window.location.href) {
                window.history.replaceState(window.history.state, '', address.href);
            }
        }
        for (const event of next.events ?? []) {
            if (event.name === 'notify') {
                notify(event.params.type, event.params.message);
            }
            // A file too large to come with the answer (a database's dump): the browser fetches it, from the panel itself.
            if (event.name === 'save-file' && typeof event.params.url === 'string' && /^\/(?!\/)/.test(event.params.url)) {
                const link = document.createElement('a');
                link.href = event.params.url;
                link.download = '';
                document.body.appendChild(link);
                link.click();
                link.remove();
            }
            emit(event.name, event.params ?? {});
            window.dispatchEvent(new CustomEvent(`cipi:${event.name}`, { detail: event.params ?? {} }));
        }
        // A file the action made (a report, an export): saved from here.
        if (next.download) {
            const bytes = Uint8Array.from(atob(next.download.content), (c) => c.charCodeAt(0));
            const link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([bytes], { type: next.download.type }));
            link.download = next.download.name;
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(link.href), 10000);
        }
        if (next.redirect) {
            router.visit(next.redirect);
        }
    }, []);

    const send = useCallback(
        (method: string | null, params: unknown[], read = false): Promise<ScreenPayload<S, D> | null> => {
            let mine = 0;
            if (read) {
                mine = ++lastRead.current;
                // The read under way is not wanted any more: this one is.
                reading.current?.abort();
            }
            const run = async (): Promise<ScreenPayload<S, D> | null> => {
                // A read that waited its turn while another was asked for: not sent.
                if (read && mine !== lastRead.current) {
                    return null;
                }
                const updates = pending.current;
                pending.current = {};
                const controller = read ? new AbortController() : null;
                reading.current = controller;
                if (alive.current) {
                    setBusyWith(method ?? '$refresh');
                }
                try {
                    const next = await postJson<ScreenPayload<S, D>>(
                        urls.screen,
                        {
                            snapshot: snapshot.current,
                            updates,
                            ...(method ? { call: { method, params } } : {}),
                        },
                        controller?.signal,
                    );
                    take(next);

                    return next;
                } catch (e) {
                    // What was not sent is still to send; what the server refused is said.
                    pending.current = { ...updates, ...pending.current };
                    if (controller?.signal.aborted) {
                        // Let go for the read that followed: nothing to say.
                        return null;
                    }
                    if (e instanceof HttpError && (e.status === 419 || e.status === 401)) {
                        toast.error(t('This page is out of date. Reloading…'));
                        window.location.reload();
                    } else if (e instanceof HttpError && e.status === 403) {
                        toast.error(tServer(e.message) || t('Your access does not include this action.'));
                    } else if (e instanceof HttpError) {
                        toast.error(tServer(e.message) || t('Something went wrong. Try again.'), { duration: 8000 });
                    } else {
                        toast.error(t('The panel did not answer. Check the connection and try again.'), { duration: 8000 });
                    }

                    return null;
                } finally {
                    if (reading.current === controller) {
                        reading.current = null;
                    }
                    if (alive.current) {
                        setBusyWith(null);
                    }
                }
            };
            const result = queue.current.then(run, run);
            queue.current = result.catch(() => null);

            return result;
        },
        [take, urls.screen],
    );

    const call = useCallback((method: string, ...params: unknown[]) => send(method, params), [send]);
    const load = useCallback((method: string, ...params: unknown[]) => send(method, params, true), [send]);
    const refresh = useCallback(() => send(null, []), [send]);

    const setMany = useCallback(
        (values: Record<string, unknown>, live = false) => {
            pending.current = { ...pending.current, ...values };
            setLocal((before) => ({ ...before, ...values }));
            if (live) {
                if (liveTimer.current) {
                    clearTimeout(liveTimer.current);
                }
                liveTimer.current = setTimeout(() => void send(null, []), 250);
            }
        },
        [send],
    );
    const set = useCallback((name: string, value: unknown, live = false) => setMany({ [name]: value }, live), [setMany]);

    // Another screen's dispatch that this one listens for is a call to its method.
    useEffect(() => {
        const off = Object.entries(payload.listeners ?? {}).map(([event, method]) =>
            onScreenEvent(event, (params) => void send(method, Object.values(params ?? {}))),
        );

        return () => off.forEach((stop) => stop());
    }, [JSON.stringify(payload.listeners ?? {}), send]);

    // The state as the page shows it: the server's, with what was typed since on top ("form.name" is a path).
    const state = useMemo(() => {
        const merged: Record<string, any> = { ...(payload.state as Record<string, any>) };
        for (const [path, value] of Object.entries(local)) {
            if (!path.includes('.')) {
                merged[path] = value;
                continue;
            }
            const keys = path.split('.');
            const root = keys[0];
            merged[root] = structuredClone(merged[root] ?? {});
            let at = merged[root];
            for (let i = 1; i < keys.length - 1; i++) {
                at[keys[i]] = at[keys[i]] ?? {};
                at = at[keys[i]];
            }
            at[keys[keys.length - 1]] = value;
        }

        return merged as S;
    }, [payload.state, local]);

    return {
        name: payload.name,
        state,
        data: payload.data,
        errors: payload.errors ?? {},
        children: payload.children ?? {},
        title: payload.title,
        busy: busyWith !== null,
        busyWith,
        isBusy: (method?: string) => (method ? busyWith === method : busyWith !== null),
        set,
        setMany,
        call,
        load,
        refresh,
        error: (name: string) => (payload.errors ?? {})[name],
    };
}

/** Call a method every so often while the page is in front (what wire:poll did). */
export function usePoll(fn: () => void, ms: number, active = true): void {
    const saved = useRef(fn);
    saved.current = fn;
    useEffect(() => {
        if (!active || ms <= 0) {
            return;
        }
        const id = setInterval(() => {
            if (document.visibilityState === 'visible') {
                saved.current();
            }
        }, ms);

        return () => clearInterval(id);
    }, [ms, active]);
}

/** Call once, after the first paint (what wire:init did): a section that loads itself. */
export function useInit(fn: () => void, deps: unknown[] = []): void {
    const saved = useRef(fn);
    saved.current = fn;
    useEffect(() => {
        saved.current();
    }, deps);
}

// ── a screen inside a page: mounted from what its parent signed for it ──

const ChildContext = createContext<Screen | null>(null);

export function useChildScreen<S = Record<string, any>, D = Record<string, any>>(): Screen<S, D> {
    const screen = useContext(ChildContext);
    if (!screen) {
        throw new Error('useChildScreen() is for a component inside <MountScreen>.');
    }

    return screen as unknown as Screen<S, D>;
}

function Mounted({ payload, children }: { payload: ScreenPayload; children: ReactNode | ((screen: Screen) => ReactNode) }) {
    const screen = useScreen(payload);

    return <ChildContext.Provider value={screen}>{typeof children === 'function' ? children(screen) : children}</ChildContext.Provider>;
}

/**
 * Mount a screen inside this page from a token its parent (or the layout)
 * was given: <MountScreen token={s.children.metrics}>{(metrics) => …}</MountScreen>.
 */
export function MountScreen({
    token,
    fallback = null,
    children,
}: {
    token: string | undefined | null;
    fallback?: ReactNode;
    children: ReactNode | ((screen: Screen) => ReactNode);
}) {
    const { urls } = usePage<SharedProps>().props;
    const [payload, setPayload] = useState<ScreenPayload | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        if (!token) {
            return;
        }
        let cancelled = false;
        setPayload(null);
        setFailed(false);
        const query: Record<string, string> = {};
        new URLSearchParams(window.location.search).forEach((value, key) => {
            query[key] = value;
        });
        postJson<ScreenPayload>(urls.mount, { token, query })
            .then((next) => {
                if (!cancelled) {
                    setPayload(next);
                }
            })
            .catch(() => {
                if (!cancelled) {
                    setFailed(true);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [token, urls.mount]);

    if (!token || failed) {
        return null;
    }
    if (!payload) {
        return <>{fallback}</>;
    }

    return <Mounted payload={payload}>{children}</Mounted>;
}
