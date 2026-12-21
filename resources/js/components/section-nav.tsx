import { Link } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import type { ReactNode } from 'react';

import { Select, SelectContent, SelectGroup, SelectItem, SelectLabel, SelectTrigger, SelectValue } from '@/components/ui/select';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export type SectionNavData = {
    sections: Record<string, Record<string, string>>;
    activeTab: string;
    counts?: Record<string, number>;
    links?: Record<string, string>;
    backHref: string;
    backLabel: string;
    ariaLabel: string;
};

/**
 * The sections of a server, an app or the connections, grouped: a sticky
 * column next to the content where there is room, a select above it where
 * there is not. A section is a tab of the screen (`onSelect`) or, when it has
 * a link, a page of its own.
 */
export function SectionLayout({ nav, active, onSelect, children }: { nav: SectionNavData; active?: string; onSelect?: (tab: string) => void; children: ReactNode }) {
    const links = nav.links ?? {};
    // The section clicked is marked at once, before the server has answered.
    const current = active ?? nav.activeTab;
    const counts = nav.counts ?? {};
    const groups = Object.entries(nav.sections ?? {});
    const go = (tab: string) => {
        if (links[tab]) {
            window.location.assign(links[tab]);
        } else {
            onSelect?.(tab);
        }
    };

    return (
        <div className="grid gap-6 xl:grid-cols-[13rem_minmax(0,1fr)]">
            <nav aria-label={t(nav.ariaLabel)} className="scrollbar-thin sticky top-20 hidden max-h-[calc(100svh-6rem)] self-start overflow-y-auto xl:block">
                <Link href={nav.backHref} className="mb-2 flex items-center gap-1 px-3 py-1.5 text-sm text-muted-foreground hover:text-foreground">
                    <ChevronLeft className="size-4" /> {t(nav.backLabel)}
                </Link>
                {groups.map(([heading, items]) => (
                    <div key={heading}>
                        <p className="px-3 pt-4 pb-1.5 text-[0.68rem] font-semibold tracking-[0.08em] text-muted-foreground uppercase">{t(heading)}</p>
                        {Object.entries(items).map(([tab, label]) => {
                            const on = current === tab;
                            const className = cn(
                                'flex w-full items-center justify-between gap-2 border-l-2 border-transparent px-3 py-1.5 text-left text-sm text-muted-foreground hover:bg-accent hover:text-foreground',
                                on && 'border-lime bg-accent font-medium text-foreground',
                            );
                            const inner = (
                                <>
                                    <span className="truncate">{t(label)}</span>
                                    {counts[tab] ? <span className="text-xs text-muted-foreground num">{counts[tab]}</span> : null}
                                </>
                            );

                            return links[tab] ? (
                                <Link key={tab} href={links[tab]} className={className} aria-current={on ? 'page' : undefined} data-section-link={tab}>
                                    {inner}
                                </Link>
                            ) : (
                                <button key={tab} type="button" className={className} aria-current={on ? 'page' : undefined} onClick={() => onSelect?.(tab)}>
                                    {inner}
                                </button>
                            );
                        })}
                    </div>
                ))}
            </nav>
            <div className="min-w-0" data-shot="content">
                <div className="mb-4 xl:hidden">
                    <Select value={current} onValueChange={go}>
                        <SelectTrigger className="w-full" aria-label={t(nav.ariaLabel)}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {groups.map(([heading, items]) => (
                                <SelectGroup key={heading}>
                                    <SelectLabel>{t(heading)}</SelectLabel>
                                    {Object.entries(items).map(([tab, label]) => (
                                        <SelectItem key={tab} value={tab}>
                                            {t(label)}
                                            {counts[tab] ? ` (${counts[tab]})` : ''}
                                        </SelectItem>
                                    ))}
                                </SelectGroup>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                {children}
            </div>
        </div>
    );
}
