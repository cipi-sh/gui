import { Check, ChevronDown } from 'lucide-react';

import { Dot } from '@/components/page';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { t } from '@/lib/i18n';

export type FilterOption = { value: string | number; label: string; hint?: string; count?: number; dot?: string };

/** One of the menus above a list: what it filters by, the choice made, and how many rows each choice leaves. */
export function FilterMenu({ name, options, value, onChange }: { name: string; options: FilterOption[]; value: string | number; onChange: (value: string | number) => void }) {
    const current = options.find((o) => String(o.value) === String(value)) ?? options[0];
    const filtered = options.length > 0 && String(current?.value) !== String(options[0].value);

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" className={filtered ? 'border-signal/60 bg-signal-soft' : undefined}>
                    <span className="text-muted-foreground">{t(name)}</span>
                    <span className="max-w-40 truncate font-medium">{current ? t(current.label) : ''}</span>
                    <ChevronDown className="size-3.5 opacity-60" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="max-h-80 min-w-56 overflow-y-auto">
                {options.map((o) => (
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
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
