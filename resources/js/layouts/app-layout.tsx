import { Head, Link, usePage } from '@inertiajs/react';
import { Check, ChevronsUpDown, FileText, LogOut, Menu, Moon, Plus, Settings, Sun, User } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import { Academy } from '@/components/academy';
import { Icon } from '@/components/icon';
import { Logo } from '@/components/logo';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Sheet, SheetContent, SheetTitle } from '@/components/ui/sheet';
import { useAppearance } from '@/hooks/use-appearance';
import { useScreen } from '@/hooks/use-screen';
import { postForm } from '@/lib/http';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { ScreenPayload, SharedProps } from '@/types';

type NavLink = { section?: string; href?: string; active?: boolean; icon?: string; label?: string; title?: string; dot?: string; meta?: string };

function NavLinks({ links, onNavigate }: { links: NavLink[]; onNavigate?: () => void }) {
    return (
        <nav className="scrollbar-thin flex-1 overflow-y-auto px-3 pb-4" aria-label={t('Main navigation')}>
            {links.map((link, i) =>
                link.section !== undefined ? (
                    <p key={`s-${link.section}-${i}`} className="px-3 pt-5 pb-1.5 text-[0.68rem] font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                        {t(link.section)}
                    </p>
                ) : (
                    <Link
                        key={link.href}
                        href={link.href ?? '#'}
                        title={link.title}
                        aria-current={link.active ? 'page' : undefined}
                        onClick={onNavigate}
                        className={cn(
                            'flex items-center gap-2.5 border-l-2 border-transparent px-3 py-2 text-sm text-muted-foreground transition-colors hover:bg-accent hover:text-foreground',
                            link.active && 'border-lime bg-accent font-medium text-foreground',
                        )}
                    >
                        <Icon name={link.icon} className="size-4 shrink-0" />
                        {/* A server's or an integration's own name is not a text of the panel: it is shown as it is. */}
                        <span className="truncate">{link.title !== undefined || link.dot !== undefined ? link.label : t(link.label ?? '')}</span>
                        {link.dot && <span className={cn('ml-auto size-1.5 shrink-0', link.dot === 'dot-red' ? 'bg-danger' : 'bg-lime')} />}
                        {link.meta && <span className="ml-auto truncate text-xs text-muted-foreground">{link.meta}</span>}
                    </Link>
                ),
            )}
        </nav>
    );
}

function Sidebar({ nav, onNavigate }: { nav: ScreenPayload; onNavigate?: () => void }) {
    const { panel } = usePage<SharedProps>().props;
    // Its links follow the servers and the integrations: another screen says when they changed.
    const screen = useScreen<Record<string, any>, { links: NavLink[] }>(nav as ScreenPayload<Record<string, any>, { links: NavLink[] }>);

    return (
        <div className="flex h-full min-h-0 flex-col bg-sidebar text-sidebar-foreground">
            <div className={cn('flex h-14 shrink-0 items-center justify-between gap-3 border-b px-5', onNavigate && 'pr-12')}>
                <Link href={`/${panel.prefix}`.replace(/\/+$/, '') || '/'} onClick={onNavigate} aria-label={t('Dashboard')}>
                    <Logo />
                </Link>
                <span className="border px-1.5 py-0.5 font-mono text-[0.65rem] text-muted-foreground uppercase">{t('panel')}</span>
            </div>
            <NavLinks links={screen.data.links ?? []} onNavigate={onNavigate} />
            <div className="flex shrink-0 items-center justify-between gap-2 border-t px-5 py-3 text-xs text-muted-foreground">
                <span className="font-mono">cipi/gui {panel.version}</span>
                <a href="https://cipi.sh/docs/gui" target="_blank" rel="noopener" className="hover:text-foreground">
                    {t('Docs')} ↗
                </a>
            </div>
        </div>
    );
}

type HeaderData = {
    email: string;
    isAdmin: boolean;
    displayName: string;
    initials: string;
    fleetView: boolean;
    switcherServers: { id: string; name: string; host: string; error: boolean }[];
    currentServerId: string | null;
};

function Header({ header, onMenu, section }: { header: ScreenPayload; onMenu: () => void; section?: string }) {
    const { urls, panel } = usePage<SharedProps>().props;
    const screen = useScreen<Record<string, any>, HeaderData>(header as ScreenPayload<Record<string, any>, HeaderData>);
    const d = screen.data;
    const { resolved, update } = useAppearance();
    const base = `/${panel.prefix}`.replace(/\/+$/, '');
    const current = d.switcherServers?.find((s) => s.id === d.currentServerId) ?? null;

    return (
        <header className="sticky top-0 z-30 flex h-14 shrink-0 items-center justify-between gap-3 border-b bg-background px-4 lg:px-6">
            <div className="flex min-w-0 items-center gap-2">
                <Button variant="ghost" size="icon-sm" className="lg:hidden" onClick={onMenu} aria-label={t('Open menu')}>
                    <Menu />
                </Button>
                {!d.fleetView && current && (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="outline" size="sm" className="max-w-[calc(100vw-13rem)] gap-2 sm:max-w-[40vw]" title={t('Switch server')}>
                                <span className={cn('size-2 shrink-0', current.error ? 'bg-danger' : 'bg-lime')} />
                                <span className="hidden text-muted-foreground sm:inline">{t('Server')}</span>
                                <span className="truncate font-semibold">{current.name}</span>
                                <ChevronsUpDown className="text-muted-foreground" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start" className="w-72">
                            <DropdownMenuLabel>{t('Switch server')}</DropdownMenuLabel>
                            {d.switcherServers.map((s) => (
                                <DropdownMenuItem key={s.id} onSelect={() => postForm(urls.switchServer, { server_id: s.id })}>
                                    <span className={cn('size-2 shrink-0', s.error ? 'bg-danger' : 'bg-lime')} />
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium">{s.name}</span>
                                        <span className="block truncate text-xs text-muted-foreground">{s.host}</span>
                                    </span>
                                    {s.id === current.id && <Check className="text-signal" />}
                                </DropdownMenuItem>
                            ))}
                            {d.isAdmin && (
                                <>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem asChild>
                                        <Link href={`${base}/servers`}>
                                            <Plus /> {t('Add or manage connections')}
                                        </Link>
                                    </DropdownMenuItem>
                                </>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>

            <div className="flex items-center gap-1.5">
                <Academy section={section} />
                <Button
                    variant="ghost"
                    size="icon-sm"
                    aria-label={resolved === 'dark' ? t('Switch to the light theme') : t('Switch to the dark theme')}
                    onClick={() => update(resolved === 'dark' ? 'light' : 'dark')}
                >
                    {resolved === 'dark' ? <Sun /> : <Moon />}
                </Button>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="sm" className="gap-2 px-2">
                            <span className="grid size-7 place-items-center bg-foreground text-xs font-bold text-background">{d.initials || 'A'}</span>
                            <span className="hidden max-w-40 truncate sm:block">{d.displayName}</span>
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="w-60">
                        <DropdownMenuLabel className="truncate font-normal text-muted-foreground">
                            {d.email} · {d.isAdmin ? t('admin') : t('user')}
                        </DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem asChild>
                            <Link href={`${base}/settings`}>
                                <Settings /> {t('Settings')}
                            </Link>
                        </DropdownMenuItem>
                        {d.isAdmin && (
                            <DropdownMenuItem asChild>
                                <Link href={`${base}/team`}>
                                    <User /> {t('Team')}
                                </Link>
                            </DropdownMenuItem>
                        )}
                        <DropdownMenuItem asChild>
                            <a href="https://cipi.sh/docs/gui" target="_blank" rel="noopener">
                                <FileText /> {t('Documentation')}
                            </a>
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem onSelect={() => postForm(urls.logout)}>
                            <LogOut /> {t('Sign out')}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>
    );
}

/** The panel behind the sign-in: the navigation on the side, the header, the page. */
export default function AppLayout({ title, children, section }: { title?: string | null; children: ReactNode; section?: string }) {
    const { layout } = usePage<SharedProps>().props;
    const [mobileNav, setMobileNav] = useState(false);

    return (
        <div className="flex min-h-svh">
            {title && <Head title={title} />}
            <a href="#main" className="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:bg-primary focus:px-3 focus:py-2 focus:text-primary-foreground">
                {t('Skip to content')}
            </a>
            {layout && (
                <>
                    <aside className="sticky top-0 hidden h-svh w-64 shrink-0 border-r lg:block">
                        <Sidebar nav={layout.nav} />
                    </aside>
                    <Sheet open={mobileNav} onOpenChange={setMobileNav}>
                        {/* The close button on the line of the logo, clear of the "panel" badge (pr-12 below). */}
                        <SheetContent side="left" className="w-72 p-0 [&>[data-slot=sheet-close-button]]:top-5">
                            <SheetTitle className="sr-only">{t('Main navigation')}</SheetTitle>
                            <Sidebar nav={layout.nav} onNavigate={() => setMobileNav(false)} />
                        </SheetContent>
                    </Sheet>
                </>
            )}
            <div className="flex min-w-0 flex-1 flex-col">
                {layout && <Header header={layout.header} section={section} onMenu={() => setMobileNav(true)} />}
                <main id="main" className="mx-auto w-full max-w-[1400px] flex-1 px-4 py-6 lg:px-8 lg:py-8">
                    {children}
                </main>
            </div>
        </div>
    );
}
