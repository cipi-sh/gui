/** What every page is given (HandleInertia). */
export type SharedProps = {
    panel: { name: string; version: string; prefix: string; serverNav: 'sidebar' | 'picker'; fleetView: boolean };
    auth: { id: number | string; name: string; email: string; admin: boolean; timezone: string } | null;
    locale: string;
    locales: { code: string; name: string }[];
    messages: Record<string, string>;
    layout: { nav: ScreenPayload; header: ScreenPayload } | null;
    flash: { type?: string; message?: string } | null;
    urls: { screen: string; mount: string; logout: string; switchServer: string; favicon: string };
    errors: Record<string, string>;
};

/** A screen as the server answers it (ScreenRunner::answer). */
export type ScreenPayload<S = Record<string, any>, D = Record<string, any>> = {
    name: string;
    page: string;
    title: string | null;
    state: S;
    data: D;
    errors: Record<string, string>;
    locked: string[];
    url: Record<string, { as: string; except: unknown; server?: boolean }>;
    /** What the address shows of a property instead of its value: a server's UUID for its number. */
    urlValues?: Record<string, string>;
    listeners: Record<string, string>;
    children: Record<string, string>;
    events: { name: string; params: Record<string, any> }[];
    redirect: string | null;
    download?: { name: string; type: string; content: string } | null;
    snapshot: string;
};
