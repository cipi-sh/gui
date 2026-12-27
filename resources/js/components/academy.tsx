import { ArrowUpRight, GraduationCap, Play, Terminal } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

const academy = 'https://cipi.sh/academy';

// Public examples only. Neither links nor commands contain data from the panel.
function cases() {
    return [
        {
            section: 'app.previews', id: 'panelpreview', label: t('Previews'),
            title: t('Which checkout should the reviewer open?'),
            check: t('Match the branch to its address and database in Previews. A kept preview stays when its branch is deleted.'),
            command: 'sudo cipi preview list shop',
        },
        {
            section: 'app.deploy', id: 'paneldeploy', label: t('Deploy'),
            title: t('Why is the new code missing?'),
            check: t('Read the branch under Deploy and the setting under Git webhook. Compare the last successful commit with the one you pushed.'),
            command: 'sudo cipi deploy shop --audit',
        },
        {
            section: 'app.routing', id: 'panelrouting', label: t('Routing'),
            title: t('Does the browser leave the shop?'),
            check: t('Open a child path. A redirect sends a new location to the browser. A proxy keeps the original address while the server contacts the upstream.'),
            command: 'sudo cipi redirect list shop\nsudo cipi proxy list shop',
        },
        {
            section: 'app.analytics', id: 'panelanalytics', label: t('Analytics'),
            title: t('How many people visited this week?'),
            check: t('Select seven days. Compare Visitors with Pages seen and Requests. The request total includes bots.'),
            command: 'sudo cipi analytics shop --range=7d',
        },
        {
            section: 'app.cache', id: 'panelcache', label: t('Cache'),
            title: t('Which cache can help at checkout?'),
            check: t('Compare the two cache cards in a WordPress app. Object cache can reuse data while each customer gets their own cart.'),
            command: 'sudo cipi cache blog\nsudo cipi cache blog object',
        },
        {
            section: 'server.docker', id: 'paneldocker', label: t('Docker'),
            title: t('Why is the invoice missing?'),
            check: t('Find the PDF service. The address on the left of the port mapping is the one the app uses on the host.'),
            command: 'sudo cipi docker show pdf',
        },
        {
            section: 'server.storage', id: 'panelstorage', label: t('Storage'),
            title: t('Where did the export go?'),
            check: t('Compare the date of the missing object with the bucket’s expiry rule. Check which prefixes it covers.'),
            command: 'sudo cipi storage bucket show exports',
        },
        {
            section: 'server.balancers', id: 'panelbalancers', label: t('Balancers'),
            title: t('Is the entire shop offline?'),
            check: t('Read the serving count for each pool. Check a real page as well as the backend that failed its check.'),
            command: 'sudo cipi balancer show shoplb',
        },
    ];
}

function Lessons({ section }: { section?: string }) {
    const lessons = cases();
    const [active, setActive] = useState(() => lessons.find((item) => item.section === section) ?? lessons[0]);

    return (
        <div className="min-h-0 overflow-y-auto px-5 pb-6">
            <section className="border-t-2 border-lime bg-muted/50 p-4" aria-live="polite">
                <p className="text-xs font-semibold tracking-wide text-signal uppercase">{active.label} · GUI + CLI</p>
                <h3 className="mt-2 text-lg font-semibold leading-tight">{active.title}</h3>
                <p className="mt-2 text-sm text-muted-foreground">{active.check}</p>
                <p className="mt-4 flex items-center gap-2 text-xs font-medium">
                    <Terminal className="size-4" /> {t('Example over SSH · read only')}
                </p>
                <pre className="mt-2 border bg-background p-2.5 font-mono text-xs leading-relaxed whitespace-pre-wrap break-all">{active.command}</pre>
                <Button asChild size="sm" className="mt-4">
                    <a href={`${academy}#watch-${active.id}`} target="_blank" rel="noopener noreferrer">
                        <Play /> {t('Watch on cipi.sh')} · 1:09 <ArrowUpRight />
                    </a>
                </Button>
            </section>
            <h3 className="mt-5 mb-2 text-sm font-medium">{t('Choose a topic')}</h3>
            <div className="grid grid-cols-2 gap-2">
                {lessons.map((lesson) => (
                    <button
                        key={lesson.id}
                        type="button"
                        aria-pressed={lesson.id === active.id}
                        onClick={() => setActive(lesson)}
                        className={cn(
                            'border px-3 py-2 text-left text-sm break-words hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring',
                            lesson.id === active.id && 'border-signal bg-accent font-medium text-signal',
                        )}
                    >
                        {lesson.label}
                    </button>
                ))}
            </div>
            <div className="mt-5 flex flex-wrap gap-x-5 gap-y-3 text-sm text-signal">
                <a className="inline-flex items-center gap-1 hover:underline" href={`${academy}#path`} target="_blank" rel="noopener noreferrer">
                    {t('All courses')} <ArrowUpRight className="size-4" />
                </a>
                <a className="inline-flex items-center gap-1 hover:underline" href={`${academy}#practice`} target="_blank" rel="noopener noreferrer">
                    {t('Exercises')} <ArrowUpRight className="size-4" />
                </a>
            </div>
        </div>
    );
}

export function Academy({ section }: { section?: string }) {
    return (
        <Sheet>
            <SheetTrigger asChild>
                <Button variant="ghost" size="sm" aria-label={t('Cipi Academy')} title={t('Cipi Academy')}>
                    <GraduationCap /> <span className="hidden sm:inline">{t('Academy')}</span>
                </Button>
            </SheetTrigger>
            <SheetContent className="w-full gap-0 sm:max-w-md">
                <SheetHeader className="p-5 pr-10">
                    <SheetTitle>{t('Cipi Academy')}</SheetTitle>
                    <SheetDescription>{t('Read the panel, then check the same thing on a test server. Replace the example names with your own.')}</SheetDescription>
                </SheetHeader>
                <Lessons section={section} />
            </SheetContent>
        </Sheet>
    );
}
