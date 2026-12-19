import type { ReactNode } from 'react';

import { Icon } from '@/components/icon';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';

export type Choice = { value: string; title: ReactNode; text?: ReactNode; icon?: string; disabled?: boolean };

// A button centres what it holds: here each tile's text starts at its top, so two tiles of a row read on one line.
const tile = 'flex flex-col justify-start border p-3 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-60';
const on = 'border-signal bg-signal-soft';
const off = 'border-border enabled:hover:bg-muted/60';

/** One of a few, each with a line that says what choosing it means: tiles of one height, the chosen one in the brand's colour. */
export function Choices({ label, options, value, onChange, cols = 'sm:grid-cols-2', className }: { label: string; options: Choice[]; value: string; onChange: (value: string) => void; cols?: string; className?: string }) {
    return (
        <div role="radiogroup" aria-label={label} className={cn('grid gap-2', cols, className)}>
            {options.map((option) => (
                <button key={option.value} type="button" role="radio" aria-checked={value === option.value} disabled={option.disabled} onClick={() => onChange(option.value)} className={cn(tile, value === option.value ? on : off)}>
                    <strong className="flex items-center gap-2 text-sm">
                        {option.icon && <Icon name={option.icon} className="size-4 shrink-0" />}
                        {option.title}
                    </strong>
                    {option.text && <span className="mt-0.5 block text-xs leading-relaxed text-muted-foreground">{option.text}</span>}
                </button>
            ))}
        </div>
    );
}

/** Any of a few: the same tiles, each with its box. */
export function CheckTiles({ label, options, values, onChange, cols = 'sm:grid-cols-2', className }: { label: string; options: Choice[]; values: string[]; onChange: (values: string[]) => void; cols?: string; className?: string }) {
    return (
        <div role="group" aria-label={label} className={cn('grid gap-2', cols, className)}>
            {options.map((option) => {
                const checked = values.includes(option.value);

                return (
                    <label key={option.value} className={cn('flex cursor-pointer items-start gap-2.5 border p-3 transition-colors', checked ? on : 'border-border hover:bg-muted/60', option.disabled && 'cursor-not-allowed opacity-60')}>
                        <Checkbox className="mt-0.5" checked={checked} disabled={option.disabled} onCheckedChange={(next) => onChange(next === true ? [...values, option.value] : values.filter((value) => value !== option.value))} />
                        <span className="min-w-0">
                            <span className="block text-sm leading-5 font-medium">{option.title}</span>
                            {option.text && <span className="block truncate text-xs leading-relaxed text-muted-foreground">{option.text}</span>}
                        </span>
                    </label>
                );
            })}
        </div>
    );
}
