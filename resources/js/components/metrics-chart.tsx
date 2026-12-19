import { Area, Bar, CartesianGrid, ComposedChart, Line, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';

import { usePage } from '@inertiajs/react';

import { locale, t } from '@/lib/i18n';
import type { SharedProps } from '@/types';

type Series = { name: string; color: string; kind?: 'area' | 'line' | 'bar'; band?: boolean; points: [number, number, number?][] };
export type ChartConfig = {
    unit?: string;
    step?: number;
    from?: number;
    to?: number;
    series: Series[];
    markers?: { t: number; kind: string; label: string }[];
    threshold?: { value: number; label: string } | null;
    yMax?: number;
    /** Things that are counted — requests, events: the axis has whole numbers only. */
    whole?: boolean;
    /** Bars that are parts of one total: one on the other, a line of the card between them. */
    stacked?: boolean;
    /** How wide a bar may be: thin by default, wider where there are few. */
    barSize?: number;
    /** The names of the series above the plot: for two or more that are not named beside it. */
    legend?: boolean;
};

/** The series colours, in their fixed order; errors and states wear the status colours. */
export const SERIES: Record<string, string> = {
    accent: 'var(--series-1)',
    success: 'var(--series-1)',
    info: 'var(--series-2)',
    env: 'var(--series-3)',
    danger: 'var(--danger)',
    warn: 'var(--warning)',
};
const MARK: Record<string, string> = { deploy: 'var(--series-2)', crit: 'var(--danger)', warn: 'var(--warning)', ok: 'var(--success)' };

export function formatMetric(v: number | null | undefined, unit: string, short = false): string {
    if (v === null || v === undefined || Number.isNaN(v)) {
        return '—';
    }
    let a = Math.abs(v);
    if (unit === '%') {
        return `${a >= 10 || short ? Math.round(v) : v.toFixed(1)}%`;
    }
    if (unit === 'ms') {
        return a >= 1000 ? `${(v / 1000).toFixed(a >= 10000 ? 0 : 1)} s` : `${Math.round(v)} ms`;
    }
    if (unit === 'mb') {
        return a >= 1024 ? `${(v / 1024).toFixed(1)} GB` : `${Math.round(v)} MB`;
    }
    if (unit === 'bps') {
        const units = ['B/s', 'KB/s', 'MB/s', 'GB/s'];
        let i = 0;
        let value = v;
        while (a >= 1024 && i < 3) {
            a /= 1024;
            value /= 1024;
            i++;
        }

        return `${i === 0 || a >= 100 ? Math.round(value) : value.toFixed(1)} ${units[i]}`;
    }
    if (a >= 10000) {
        return `${(v / 1000).toFixed(a >= 100000 ? 0 : 1)}k`;
    }
    if (a >= 100 || short) {
        return String(Math.round(v * (a < 10 ? 10 : 1)) / (a < 10 ? 10 : 1));
    }

    return String(Math.round(v * 100) / 100);
}

function timeLabel(ts: number, span: number, timeZone?: string, full = false): string {
    const date = new Date(ts * 1000);
    const time = date.toLocaleTimeString(locale(), { hour: '2-digit', minute: '2-digit', hour12: false, timeZone });
    const day = date.toLocaleDateString(locale(), { day: 'numeric', month: 'short', timeZone });
    if (full) {
        return `${day}, ${time}`;
    }

    return span <= 36 * 3600 ? time : day;
}

/** How far the wall clock of a time zone is from UTC at a moment, in seconds. */
function zoneOffset(ts: number, timeZone?: string): number {
    try {
        const parts = new Intl.DateTimeFormat('en-US', { timeZone, hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' }).formatToParts(new Date(ts * 1000));
        const part = (type: string) => Number(parts.find((p) => p.type === type)?.value ?? 0);

        return Date.UTC(part('year'), part('month') - 1, part('day'), part('hour'), part('minute'), part('second')) / 1000 - Math.floor(ts);
    } catch {
        return 0;
    }
}

/** The marks of the time axis: round hours of the reader's clock, or days — never 03:42. */
function timeTicks(from: number, to: number, timeZone?: string): number[] {
    const span = Math.max(1, to - from);
    const step = [300, 600, 900, 1800, 3600, 2 * 3600, 3 * 3600, 6 * 3600, 12 * 3600, 86400, 2 * 86400, 5 * 86400, 7 * 86400].find((s) => span / s <= 6) ?? 7 * 86400;
    const offset = zoneOffset(from, timeZone);
    const ticks: number[] = [];
    for (let at = Math.ceil((from + offset) / step) * step - offset; at <= to; at += step) {
        ticks.push(at);
    }

    return ticks;
}

/**
 * One chart of the Metrics tab: lines and areas over time on one axis, with a
 * crosshair and a tooltip, the deploys and incidents as marks, a threshold.
 */
export function MetricsChart({ config, title }: { config: ChartConfig; title: string }) {
    const timeZone = usePage<SharedProps>().props.auth?.timezone || undefined;
    const unit = config.unit ?? '';
    const series = config.series ?? [];
    const rows = new Map<number, Record<string, number>>();
    series.forEach((line, i) => {
        for (const point of line.points ?? []) {
            const row = rows.get(point[0]) ?? { t: point[0] };
            row[`s${i}`] = point[1];
            if (line.band && point[2] !== undefined && point[2] !== point[1]) {
                row[`p${i}`] = point[2];
            }
            rows.set(point[0], row);
        }
    });
    const data = [...rows.values()].sort((a, b) => a.t - b.t);

    if (data.length === 0) {
        return <p className="flex h-[200px] items-center justify-center px-4 text-center text-sm text-muted-foreground">{t('No data in this range yet — the collector writes a point every minute.')}</p>;
    }

    const from = config.from ?? data[0].t;
    const to = config.to ?? data[data.length - 1].t;
    const span = Math.max(1, to - from);
    const markers = (config.markers ?? []).filter((mark) => mark.t >= from && mark.t <= to);
    const near = (ts: number) => markers.filter((mark) => Math.abs(mark.t - ts) <= Math.max(config.step ?? 60, span / 120));
    const summary = series
        .map((line) => {
            const own = (line.points ?? []).map((point) => point[1]);

            return own.length ? `${line.name}: ${t('last')} ${formatMetric(own[own.length - 1], unit)}, ${t('min')} ${formatMetric(Math.min(...own), unit)}, ${t('max')} ${formatMetric(Math.max(...own), unit)}` : `${line.name}: —`;
        })
        .join('; ');

    return (
        <div className="grid gap-2">
            {config.legend && series.length > 1 && (
                <ul className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground" aria-hidden="true">
                    {series.map((line, i) => (
                        <li key={i} className="flex items-center gap-1.5">
                            <span className="inline-block size-2 shrink-0" style={{ background: SERIES[line.color] ?? SERIES.accent }} />
                            {t(line.name)}
                        </li>
                    ))}
                </ul>
            )}
            <div role="img" aria-label={`${title}. ${summary}`} className="h-[200px] w-full text-xs">
                <ResponsiveContainer width="100%" height="100%">
                    <ComposedChart data={data} margin={{ top: 8, right: 12, bottom: 0, left: 0 }}>
                        <CartesianGrid stroke="var(--border)" strokeDasharray="0" vertical={false} />
                        <XAxis
                            dataKey="t"
                            type="number"
                            domain={[from, to]}
                            scale="time"
                            ticks={timeTicks(from, to, timeZone)}
                            tickFormatter={(ts: number) => timeLabel(ts, span, timeZone)}
                            tick={{ fill: 'var(--muted-foreground)', fontSize: 11 }}
                            tickLine={false}
                            axisLine={{ stroke: 'var(--border)' }}
                            minTickGap={24}
                        />
                        <YAxis
                            width={56}
                            domain={[0, config.yMax ?? 'auto']}
                            allowDecimals={!config.whole}
                            tickFormatter={(value: number) => formatMetric(value, unit, true).replace(' ', '\u00a0')}
                            tick={{ fill: 'var(--muted-foreground)', fontSize: 11 }}
                            tickLine={false}
                            axisLine={false}
                        />
                        <Tooltip
                            cursor={{ stroke: 'var(--muted-foreground)', strokeWidth: 1 }}
                            isAnimationActive={false}
                            content={({ active, payload, label }) => {
                                if (!active || !payload || payload.length === 0) {
                                    return null;
                                }
                                const ts = Number(label);

                                return (
                                    <div className="border border-border bg-popover px-3 py-2 text-xs text-popover-foreground shadow-none">
                                        <p className="mb-1 font-medium">{timeLabel(ts, span, timeZone, true)}</p>
                                        {series.map((line, i) => {
                                            const row = payload[0].payload as Record<string, number>;
                                            if (row[`s${i}`] === undefined) {
                                                return null;
                                            }

                                            return (
                                                <p key={i} className="flex items-center gap-2">
                                                    <span className="inline-block size-2 shrink-0" style={{ background: SERIES[line.color] ?? SERIES.accent }} />
                                                    <span className="text-muted-foreground">{t(line.name)}</span>
                                                    <span className="ml-auto pl-3 font-mono">
                                                        {formatMetric(row[`s${i}`], unit)}
                                                        {row[`p${i}`] !== undefined ? ` · ${t('peak')} ${formatMetric(row[`p${i}`], unit)}` : ''}
                                                    </span>
                                                </p>
                                            );
                                        })}
                                        {near(ts).map((mark, i) => (
                                            <p key={`m${i}`} className="mt-1 flex items-start gap-2 border-t border-border pt-1">
                                                <span className="mt-1 inline-block h-2 w-0.5 shrink-0" style={{ background: MARK[mark.kind] ?? MARK.ok }} />
                                                <span>{mark.label}</span>
                                            </p>
                                        ))}
                                    </div>
                                );
                            }}
                        />
                        {series.map((line, i) => {
                            const color = SERIES[line.color] ?? SERIES.accent;
                            const kind = line.kind ?? 'area';
                            if (kind === 'bar') {
                                return <Bar key={i} dataKey={`s${i}`} name={line.name} fill={color} maxBarSize={config.barSize ?? 6} stackId={config.stacked ? 'whole' : undefined} stroke={config.stacked ? 'var(--card)' : undefined} strokeWidth={config.stacked ? 1 : 0} isAnimationActive={false} />;
                            }
                            if (kind === 'line') {
                                return <Line key={i} dataKey={`s${i}`} name={line.name} stroke={color} strokeWidth={2} dot={false} activeDot={{ r: 4, stroke: 'var(--card)', strokeWidth: 2 }} isAnimationActive={false} connectNulls />;
                            }

                            return (
                                <Area
                                    key={i}
                                    dataKey={`s${i}`}
                                    name={line.name}
                                    stroke={color}
                                    strokeWidth={2}
                                    fill={color}
                                    fillOpacity={0.12}
                                    dot={false}
                                    activeDot={{ r: 4, stroke: 'var(--card)', strokeWidth: 2 }}
                                    isAnimationActive={false}
                                    connectNulls
                                />
                            );
                        })}
                        {series.map((line, i) =>
                            line.band ? (
                                <Line key={`p${i}`} dataKey={`p${i}`} stroke={SERIES[line.color] ?? SERIES.accent} strokeOpacity={0.45} strokeWidth={1} strokeDasharray="3 3" dot={false} activeDot={false} isAnimationActive={false} connectNulls legendType="none" />
                            ) : null,
                        )}
                        {config.threshold && (
                            <ReferenceLine y={config.threshold.value} stroke="var(--warning)" strokeWidth={1.5} strokeDasharray="6 4" ifOverflow="extendDomain" />
                        )}
                        {markers.map((mark, i) => (
                            <ReferenceLine key={`m${i}`} x={mark.t} stroke={MARK[mark.kind] ?? MARK.ok} strokeWidth={1} strokeDasharray={mark.kind === 'deploy' ? '2 3' : undefined} />
                        ))}
                    </ComposedChart>
                </ResponsiveContainer>
            </div>
        </div>
    );
}

/** The last hour of a figure, in the corner of its tile: a shape, not a chart to read values from. */
export function Spark({ spark, className }: { spark: { area: string; line: string; color?: string } | null | undefined; className?: string }) {
    if (!spark) {
        return null;
    }
    const color = SERIES[spark.color ?? 'accent'] ?? SERIES.accent;

    return (
        <svg viewBox="0 0 96 24" preserveAspectRatio="none" aria-hidden="true" className={className}>
            <path d={spark.area} fill={color} fillOpacity={0.12} />
            <path d={spark.line} fill="none" stroke={color} strokeWidth={1.5} vectorEffect="non-scaling-stroke" />
        </svg>
    );
}
