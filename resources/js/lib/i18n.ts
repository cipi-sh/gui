/**
 * The panel's texts. English is the source: a text is its own key, and a
 * language is a map English → translation (resources/lang/<code>.json). What
 * a language does not have is shown in English.
 *
 *     t('Save')                              "Salva"
 *     t(':count apps', { count: 3 })         "3 app"
 *
 * The same map translates what the server says in a toast, when it has it.
 */
let messages: Record<string, string> = {};
let current = 'en';

export function setMessages(locale: string, map: Record<string, string> | null | undefined): void {
    current = locale || 'en';
    messages = map && typeof map === 'object' ? map : {};
}

export function locale(): string {
    return current;
}

export function t(text: string, replace?: Record<string, string | number | null | undefined>): string {
    let line = messages[text] ?? text;
    if (replace) {
        // The longest name first: ":pages" is not ":page" followed by an s.
        for (const [key, value] of Object.entries(replace).sort((a, b) => b[0].length - a[0].length)) {
            line = line.split(`:${key}`).join(value == null ? '' : String(value));
        }
    }

    return line;
}

/** One or many: tn(3, ':count app', ':count apps'). */
export function tn(count: number, one: string, many: string, replace?: Record<string, string | number>): string {
    return t(count === 1 ? one : many, { count, ...replace });
}

/** A text the server made (a toast, an error): translated when the language has that very sentence. */
export function tServer(text: string | null | undefined): string {
    if (!text) {
        return '';
    }

    return messages[text] ?? text;
}
