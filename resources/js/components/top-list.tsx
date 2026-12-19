import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

import { Section } from '@/components/page';
import { Title } from '@/components/six';
import { Badge } from '@/components/ui/badge';
import { number } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** A share as people read it: 52%, 4.5%, <0.1% — never 0.0% for something that happened. */
export const pct = (n: number, all: number) => {
    const share = (n / all) * 100;

    return n === 0 ? '0%' : share < 0.1 ? '<0.1%' : `${share.toFixed(share >= 10 ? 0 : 1)}%`;
};

export type TopRow = { key: string; count: number; note?: ReactNode };

/**
 * The first ones of a kind — paths, countries, addresses — each with its
 * share as a bar behind it, the count and the share on the right.
 */
export function TopList({ title, Icon, rows, total, render, mono, empty, description, actions, format = number }: { title: string; Icon: LucideIcon; rows: TopRow[]; total: number; render?: (key: string) => ReactNode; mono?: boolean; empty: string; description?: string; actions?: ReactNode; format?: (n: number) => string }) {
    const most = Math.max(1, ...rows.map((row) => row.count));

    return (
        <Section flush title={<Title Icon={Icon}>{title}</Title>} description={description} actions={actions}>
            {rows.length === 0 ? (
                <p className="p-5 text-sm text-muted-foreground">{empty}</p>
            ) : (
                <ol className="grid gap-px px-5 py-4">
                    {rows.map((row) => (
                        <li key={row.key} className="relative grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 px-2 py-1.5 text-sm">
                            <span aria-hidden="true" className="absolute inset-y-0 left-0 bg-muted" style={{ width: `${(row.count / most) * 100}%` }} />
                            <span className="relative min-w-0">
                                <span className={cn('block truncate', mono && 'font-mono text-[0.8125rem]')} title={row.key}>
                                    {render ? render(row.key) : row.key}
                                </span>
                                {row.note && <span className="block truncate text-xs text-muted-foreground">{row.note}</span>}
                            </span>
                            <span className="relative text-right num">
                                {format(row.count)} <span className="inline-block w-11 text-xs text-muted-foreground">{total > 0 ? pct(row.count, total) : ''}</span>
                            </span>
                        </li>
                    ))}
                </ol>
            )}
        </Section>
    );
}

const CLASSES = [
    { name: '2xx', tone: 'bg-signal' },
    { name: '3xx', tone: 'bg-[var(--series-2)]' },
    { name: '4xx', tone: 'bg-warning' },
    { name: '5xx', tone: 'bg-danger' },
];

/** The answers by class as one bar with its legend, and the codes under it. */
export function AnswerBar({ classes, codes }: { classes: Record<string, number>; codes: { code: string; count: number }[] }) {
    const all = CLASSES.reduce((n, part) => n + (classes[part.name] ?? 0), 0);

    return (
        <div className="grid gap-4">
            <div className="flex h-3 w-full gap-0.5 overflow-hidden bg-muted" role="img" aria-label={CLASSES.map((part) => `${part.name} ${number(classes[part.name] ?? 0)}`).join(', ')}>
                {CLASSES.map((part) => (classes[part.name] ?? 0) > 0 && <span key={part.name} className={cn(part.tone, 'min-w-0.5')} style={{ flexGrow: classes[part.name] }} />)}
            </div>
            <dl className="grid grid-cols-2 gap-x-6 gap-y-2 text-sm @xl:grid-cols-4">
                {CLASSES.map((part) => (
                    <div key={part.name} className="flex items-center gap-2">
                        <span aria-hidden="true" className={cn('size-2.5 shrink-0', part.tone)} />
                        <dt className="font-mono">{part.name}</dt>
                        <dd className="ml-auto text-right num @xl:ml-0">
                            {number(classes[part.name] ?? 0)} <span className="text-xs text-muted-foreground">{all > 0 ? pct(classes[part.name] ?? 0, all) : ''}</span>
                        </dd>
                    </div>
                ))}
            </dl>
            {codes.length > 0 && (
                <ul className="flex flex-wrap gap-1.5 border-t pt-4" aria-label={t('Answers by code')}>
                    {codes.map((code) => (
                        <li key={code.code}>
                            <Badge variant={code.code.startsWith('5') ? 'high' : code.code.startsWith('4') ? 'medium' : 'muted'} className="gap-1.5 font-mono">
                                {code.code} <span className="font-sans font-normal num opacity-80">{number(code.count)}</span>
                            </Badge>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
