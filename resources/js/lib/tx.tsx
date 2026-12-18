import { Fragment, type ReactNode } from 'react';

import { t } from '@/lib/i18n';

type Part = ReactNode | ((text: string) => ReactNode);

/**
 * A translated sentence with something in it that is not text. The sentence
 * stays whole — a language puts its words in its own order — and says where
 * the rest goes:
 *
 *     tx('Type :name to confirm', { name: <code>{name}</code> })      a node in a placeholder
 *     tx('A `.sql.gz` created by `sudo cipi db backup`.')              code between backticks
 *     tx('It replaces **everything** in :name.', { name })             strong between asterisks
 *     tx('Read [the guide](docs) first.', { docs: (text) => <a href={url}>{text}</a> })   a link around its words
 *
 * Nothing here is HTML: what a translation holds is text, and the nodes are
 * the page's own.
 */
export function tx(text: string, parts: Record<string, Part> = {}): ReactNode {
    const line = t(text);
    const names = Object.keys(parts)
        .sort((a, b) => b.length - a.length)
        .map((name) => name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    const pattern = new RegExp(['`([^`]+)`', '\\*\\*([^*]+)\\*\\*', '\\[([^\\]]+)\\]\\(([A-Za-z0-9_]+)\\)', names.length ? `:(${names.join('|')})(?![A-Za-z0-9_])` : null].filter(Boolean).join('|'), 'g');
    const out: ReactNode[] = [];
    let last = 0;
    let key = 0;
    for (let m = pattern.exec(line); m; m = pattern.exec(line)) {
        if (m.index > last) {
            out.push(line.slice(last, m.index));
        }
        if (m[1] !== undefined) {
            out.push(<code key={key++}>{m[1]}</code>);
        } else if (m[2] !== undefined) {
            out.push(<strong key={key++}>{m[2]}</strong>);
        } else if (m[3] !== undefined) {
            const wrap = parts[m[4]];
            out.push(<Fragment key={key++}>{typeof wrap === 'function' ? wrap(m[3]) : m[3]}</Fragment>);
        } else {
            const part = parts[m[5]];
            out.push(<Fragment key={key++}>{typeof part === 'function' ? part('') : part}</Fragment>);
        }
        last = m.index + m[0].length;
    }
    if (last < line.length) {
        out.push(line.slice(last));
    }

    return out.length === 1 && typeof out[0] === 'string' ? out[0] : <>{out}</>;
}
