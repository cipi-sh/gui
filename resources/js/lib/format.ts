import { locale } from '@/lib/i18n';

/** 1.2 GB */
export function bytes(n: number | null | undefined): string {
    if (n == null || !Number.isFinite(n)) {
        return '—';
    }
    const units = ['B', 'kB', 'MB', 'GB', 'TB', 'PB'];
    let value = n;
    let unit = 0;
    while (Math.abs(value) >= 1000 && unit < units.length - 1) {
        value /= 1000;
        unit++;
    }

    return `${new Intl.NumberFormat(locale(), { maximumFractionDigits: unit === 0 ? 0 : 1 }).format(value)} ${units[unit]}`;
}

export function number(n: number | null | undefined, digits = 0): string {
    return n == null || !Number.isFinite(n) ? '—' : new Intl.NumberFormat(locale(), { maximumFractionDigits: digits }).format(n);
}

/** A moment in the account's time zone, as its language writes it. */
export function dateTime(value: string | number | Date | null | undefined, timeZone?: string, withSeconds = false): string {
    if (value == null || value === '') {
        return '—';
    }
    const date = value instanceof Date ? value : new Date(typeof value === 'number' && value < 1e12 ? value * 1000 : value);
    if (Number.isNaN(date.getTime())) {
        return String(value);
    }

    return new Intl.DateTimeFormat(locale(), {
        dateStyle: 'medium',
        timeStyle: withSeconds ? 'medium' : 'short',
        timeZone: timeZone || undefined,
    }).format(date);
}

/** "3 minutes ago", in the language in use. */
export function ago(value: string | number | Date | null | undefined): string {
    if (value == null || value === '') {
        return '—';
    }
    const date = value instanceof Date ? value : new Date(typeof value === 'number' && value < 1e12 ? value * 1000 : value);
    const seconds = Math.round((date.getTime() - Date.now()) / 1000);
    if (Number.isNaN(seconds)) {
        return String(value);
    }
    const rtf = new Intl.RelativeTimeFormat(locale(), { numeric: 'auto' });
    const steps: [number, Intl.RelativeTimeFormatUnit][] = [
        [60, 'second'],
        [60, 'minute'],
        [24, 'hour'],
        [30, 'day'],
        [12, 'month'],
        [Infinity, 'year'],
    ];
    let amount = seconds;
    for (const [size, unit] of steps) {
        if (Math.abs(amount) < size) {
            return rtf.format(Math.round(amount), unit);
        }
        amount /= size;
    }

    return String(value);
}

/** 45s, 1m 35s, 1h 2m */
export function duration(seconds: number | null | undefined): string {
    if (seconds == null || !Number.isFinite(seconds)) {
        return '—';
    }
    const s = Math.max(0, Math.round(seconds));
    if (s < 60) {
        return `${s}s`;
    }
    if (s < 3600) {
        return s % 60 ? `${Math.floor(s / 60)}m ${s % 60}s` : `${Math.floor(s / 60)}m`;
    }
    const m = Math.floor((s % 3600) / 60);

    return m ? `${Math.floor(s / 3600)}h ${m}m` : `${Math.floor(s / 3600)}h`;
}
