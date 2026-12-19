/** The XSRF token Laravel keeps in a cookie: sent back on every request that changes something. */
function xsrf(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export class HttpError extends Error {
    constructor(
        public status: number,
        message: string,
        public body: any = null,
    ) {
        super(message);
    }
}

/** POST JSON, read JSON. A 4xx/5xx is thrown with what the server said. */
export async function postJson<T>(url: string, body: unknown, signal?: AbortSignal): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        signal,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrf(),
        },
        body: JSON.stringify(body),
    });
    let data: any = null;
    try {
        data = await response.json();
    } catch {
        data = null;
    }
    if (!response.ok) {
        throw new HttpError(response.status, (data && (data.message || data.error)) || `HTTP ${response.status}`, data);
    }

    return data as T;
}

/** A form posted as a browser would: for what answers with a redirect (logout, the server switch). */
export function postForm(url: string, fields: Record<string, string | number> = {}): void {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = url;
    const add = (name: string, value: string) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    };
    add('_token', document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '');
    for (const [name, value] of Object.entries(fields)) {
        add(name, String(value));
    }
    document.body.appendChild(form);
    form.submit();
}

export async function copyText(text: string): Promise<boolean> {
    try {
        await navigator.clipboard.writeText(text);

        return true;
    } catch {
        const area = document.createElement('textarea');
        area.value = text;
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        const ok = document.execCommand('copy');
        area.remove();

        return ok;
    }
}
