import { Check, ExternalLink, Plus, Search } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import { Notice } from '@/components/notice';
import { Input } from '@/components/ui/input';
import { t, tServer } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** An application of the marketplace, as `CipiGui\Support\Marketplace` reads it. */
export type MarketEntry = {
    id: string;
    name: string;
    tagline: string;
    about: string;
    kind: 'app' | 'files';
    database: 'any' | 'mysql' | 'none';
    login: 'email' | 'user' | 'password' | 'key' | 'none';
    asks: string[];
    default_user: string;
    needs: { name: string; why: string; installed: boolean }[];
    source: string;
    site: string;
    license: string;
};

/** Where it comes from: its site, its code, its licence. */
export function MarketLinks({ entry }: { entry: MarketEntry }) {
    const link = (href: string, text: string) => (
        <a href={href} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-signal underline-offset-2 hover:underline">
            {text} <ExternalLink className="size-3" aria-hidden />
        </a>
    );

    return (
        <p className="flex flex-wrap gap-x-4 gap-y-1 text-xs">
            {entry.site !== '' && link(entry.site, t('Website'))}
            {entry.source !== '' && link(entry.source, t('Source code'))}
            {entry.license !== '' && <span className="text-muted-foreground">{t('Licence: :name', { name: entry.license })}</span>}
        </p>
    );
}

/** The list, in the server's order, with a filter: one is chosen. */
export function MarketplacePicker({ entries, chosen, error, onChoose }: { entries: MarketEntry[]; chosen: string; error?: string | null; onChoose: (id: string) => void }) {
    const [filter, setFilter] = useState('');
    const needle = filter.trim().toLowerCase();
    const shown = needle === '' ? entries : entries.filter((entry) => `${entry.name} ${tServer(entry.tagline)}`.toLowerCase().includes(needle));

    return (
        <div>
            <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                <span className="text-sm font-medium" id="market-label">
                    {t('Application')}
                </span>
                <span className="relative">
                    <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden />
                    <Input
                        className="h-8 w-52 pl-8"
                        value={filter}
                        onChange={(e) => setFilter(e.target.value)}
                        onKeyDown={(e) => e.key === 'Enter' && e.preventDefault()}
                        placeholder={t('Filter')}
                        aria-label={t('Filter the applications')}
                        autoComplete="off"
                    />
                </span>
            </div>
            <div role="radiogroup" aria-labelledby="market-label" className="scrollbar-thin grid max-h-80 gap-px overflow-y-auto border border-border bg-border sm:grid-cols-2">
                {shown.map((entry) => (
                    <button
                        key={entry.id}
                        type="button"
                        role="radio"
                        aria-checked={chosen === entry.id}
                        onClick={() => onChoose(entry.id)}
                        className={cn('flex flex-col justify-start p-3 text-left transition-colors sm:last:odd:col-span-2', chosen === entry.id ? 'bg-signal-soft' : 'bg-card hover:bg-muted')}
                    >
                        <strong className={cn('block text-sm', chosen === entry.id && 'text-signal')}>{entry.name}</strong>
                        <span className="mt-0.5 block text-xs text-muted-foreground">{tServer(entry.tagline)}</span>
                    </button>
                ))}
                {shown.length === 0 && <p className="bg-card p-3 text-sm text-muted-foreground sm:col-span-2">{t('No application has that in its name or description.')}</p>}
            </div>
            {error && <p className="mt-1.5 text-xs text-destructive">{tServer(error)}</p>}
        </div>
    );
}

/** What the chosen one is for, and what its installation adds to the server. */
export function MarketplaceAbout({ entry }: { entry: MarketEntry }) {
    const missing = entry.needs.filter((need) => !need.installed);
    const line = (icon: ReactNode, need: MarketEntry['needs'][number]) => (
        <li key={need.name} className="flex gap-2">
            {icon}
            <span>
                {need.name} {need.why !== '' && <span className="text-muted-foreground">· {tServer(need.why)}</span>}
            </span>
        </li>
    );

    return (
        <div className="space-y-3 border border-border p-3 text-sm">
            <p className="leading-relaxed">{tServer(entry.about)}</p>
            <MarketLinks entry={entry} />
            {entry.needs.length > 0 && (
                <div>
                    <p className="mb-1 text-xs font-medium">{missing.length > 0 ? t('What it needs on the server: what is missing is installed with it') : t('What it needs is on the server already')}</p>
                    <ul className="space-y-1 text-xs">
                        {entry.needs.map((need) =>
                            line(
                                need.installed ? <Check className="mt-0.5 size-3.5 shrink-0 text-success" aria-label={t('Installed')} /> : <Plus className="mt-0.5 size-3.5 shrink-0 text-signal" aria-label={t('To be installed')} />,
                                need,
                            ),
                        )}
                    </ul>
                </div>
            )}
        </div>
    );
}

/** How one signs in once it is there: said before, because the result shows it once. */
export function MarketplaceLogin({ entry }: { entry: MarketEntry }) {
    const said: Record<MarketEntry['login'], string> = {
        email: t('Cipi makes the administrator and a password for them. The result of the job shows the address, the email and the password, once.'),
        user: t('Cipi makes the administrator and a password for them. The result of the job shows the address, the user name and the password, once.'),
        password: t('Cipi makes the password that protects it. The result of the job shows it, once.'),
        key: t('It has no pages of its own: the result of the job shows its address and its API key, once.'),
        none: entry.asks.includes('imap_host') ? t('It has no administrator: people sign in with their own mailbox.') : t('It has no accounts: anybody who opens the page can use it.'),
    };

    return <Notice type="info">{said[entry.login]}</Notice>;
}
