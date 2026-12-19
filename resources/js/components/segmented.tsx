import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export type Segment = { value: string; label: string; title?: string; strong?: boolean };

/**
 * A few choices of which one is on — a range of time, a kind of log: as tall
 * as the buttons and fields it shares a line with, and it scrolls inside
 * itself when a phone has no room for all of them.
 */
export function Segmented({ label, options, value, onChange, className }: { label: string; options: Segment[]; value: string; onChange: (value: string) => void; className?: string }) {
    return (
        <div role="tablist" aria-label={label} className={cn('scrollbar-thin inline-flex h-9 max-w-full overflow-x-auto border border-border bg-card', className)}>
            {options.map((option) => {
                const on = option.value === value;

                return (
                    <button
                        key={option.value}
                        type="button"
                        role="tab"
                        aria-selected={on}
                        title={option.title}
                        className={cn(
                            'shrink-0 px-3 text-sm whitespace-nowrap transition-colors',
                            on ? 'bg-primary font-medium text-primary-foreground' : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                            option.strong && !on && 'text-foreground',
                        )}
                        onClick={() => onChange(option.value)}
                    >
                        {t(option.label)}
                    </button>
                );
            })}
        </div>
    );
}
