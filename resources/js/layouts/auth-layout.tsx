import { Head, usePage } from '@inertiajs/react';
import { Moon, Sun } from 'lucide-react';
import type { ReactNode } from 'react';

import { DoorArt } from '@/components/door-art';
import { Logo } from '@/components/logo';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { t } from '@/lib/i18n';
import type { SharedProps } from '@/types';

/**
 * The door: the form on one side, the wall of cells on the other. It is
 * exactly as tall as the screen — nothing to scroll: on a phone the wall
 * becomes a band above the form, on a short window the form scrolls inside
 * its own column and the page still does not.
 */
export default function AuthLayout({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    const { panel } = usePage<SharedProps>().props;
    const { resolved, update } = useAppearance();

    return (
        <div className="grid h-svh grid-rows-[auto_minmax(0,1fr)] overflow-hidden lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)] lg:grid-rows-1">
            <Head title={title} />
            <DoorArt compact className="h-20 sm:h-24 lg:hidden" />
            <div className="flex min-h-0 min-w-0 flex-col">
                <header className="flex shrink-0 items-center justify-between gap-3 px-6 pt-5 md:px-10 md:pt-8">
                    <Logo />
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label={resolved === 'dark' ? t('Switch to the light theme') : t('Switch to the dark theme')}
                        onClick={() => update(resolved === 'dark' ? 'light' : 'dark')}
                    >
                        {resolved === 'dark' ? <Sun /> : <Moon />}
                    </Button>
                </header>
                <main className="scrollbar-thin flex min-h-0 flex-1 items-center justify-center overflow-y-auto px-6 py-4 md:px-10">
                    <div className="w-full max-w-sm">
                        <div className="mb-5 space-y-1.5">
                            <h1 className="text-2xl font-bold tracking-tight text-balance">{title}</h1>
                            {description && <p className="text-sm text-balance text-muted-foreground">{description}</p>}
                        </div>
                        {children}
                    </div>
                </main>
                <footer className="shrink-0 px-6 pb-4 text-xs text-muted-foreground md:px-10 md:pb-6">
                    {t('Cipi control panel')} · v{panel.version} ·{' '}
                    <a href="https://cipi.sh/docs/gui" target="_blank" rel="noopener" className="text-signal underline-offset-4 hover:underline">
                        {t('Documentation')}
                    </a>
                </footer>
            </div>
            <DoorArt className="hidden lg:block" />
        </div>
    );
}
