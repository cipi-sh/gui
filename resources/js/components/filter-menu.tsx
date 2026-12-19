import { Check, ChevronDown } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Dot } from '@/components/page';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';

export type FilterOption = { value: string | number; label: string; hint?: string; count?: number; dot?: string };

/** A menu longer than this has a field to find one of its choices by name or hint — a fleet of servers, say. */
export const FILTER_SEARCH_FROM = 8;

/** One of the menus above a list: what it filters by, the choice made, and how many rows each choice leaves. */
export function FilterMenu({ name, options, value, onChange }: { name: string; options: FilterOption[]; value: string | number; onChange: (value: string | number) => void }) {
    const current = options.find((o) => String(o.value) === String(value)) ?? options[0];
    const filtered = options.length > 0 && String(current?.value) !== String(options[0].value);
    const searchable = options.length > FILTER_SEARCH_FROM;
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState('');
    const field = useRef<HTMLInputElement>(null);
    const needle = q.trim().toLowerCase();
    const shown = needle === '' ? options : options.filter((o) => `${t(o.label)} ${o.label} ${o.hint ?? ''}`.toLowerCase().includes(needle));

    // The field has the keyboard as the menu opens; the menu would otherwise take it for its first choice.
    useEffect(() => {
        if (!open || !searchable) return;
        const id = window.setTimeout(() => field.current?.focus(), 0);
        return () => window.clearTimeout(id);
    }, [open, searchable]);

    return (
        <DropdownMenu
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (!next) setQ('');
            }}
        >
            <DropdownMenuTrigger asChild>
                <Button variant="outline" className={filtered ? 'border-signal/60 bg-signal-soft' : undefined}>
                    <span className="text-muted-foreground">{t(name)}</span>
                    <span className="max-w-40 truncate font-medium">{current ? t(current.label) : ''}</span>
                    <ChevronDown className="size-3.5 opacity-60" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="max-h-80 min-w-56 overflow-y-auto">
                {searchable && (
                    <div className="sticky -top-1 z-10 -mx-1 -mt-1 mb-1 border-b border-border bg-popover p-1.5">
                        <Input
                            ref={field}
                            type="search"
                            className="h-8"
                            value={q}
                            placeholder={t('Find a :what…', { what: t(name).toLowerCase() })}
                            aria-label={t('Find a :what', { what: t(name).toLowerCase() })}
                            autoComplete="off"
                            spellCheck={false}
                            onChange={(e) => setQ(e.target.value)}
                            // Typing is for the field: the menu's own keys (a letter jumps to a choice) stay off it; arrows and Escape still move or close.
                            onKeyDown={(e) => {
                                if (!['ArrowDown', 'ArrowUp', 'Escape', 'Tab'].includes(e.key)) e.stopPropagation();
                            }}
                        />
                    </div>
                )}
                {shown.map((o) => (
                    <DropdownMenuItem key={String(o.value)} role="menuitemradio" aria-checked={String(o.value) === String(current?.value)} onSelect={() => onChange(o.value)} className="gap-2">
                        {o.dot && <Dot tone={o.dot === 'dot-red' ? 'bad' : 'ok'} />}
                        <span className="min-w-0 flex-1">
                            <span className="block truncate">{t(o.label)}</span>
                            {o.hint && <span className="block truncate font-mono text-xs text-muted-foreground">{o.hint}</span>}
                        </span>
                        {o.count != null && <span className="font-mono text-xs text-muted-foreground">{o.count}</span>}
                        {String(o.value) === String(current?.value) && <Check className="size-4" />}
                    </DropdownMenuItem>
                ))}
                {searchable && shown.length === 0 && <p className="px-2 py-1.5 text-sm text-muted-foreground">{t('Nothing by that name.')}</p>}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
