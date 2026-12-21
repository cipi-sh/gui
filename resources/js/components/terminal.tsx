import { useEffect, useRef, useState } from 'react';

import { copyText } from '@/lib/http';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/**
 * What a terminal printed, or a command to run: dark, in mono, with the two
 * ways to copy it — as text, or as a Markdown code block. `follow` keeps the
 * view on the last line while lines keep coming (a job that is running),
 * unless the reader scrolled up to read.
 */
export function Terminal({
    lines,
    title = 'output',
    subtitle,
    stripPrompt = false,
    follow = false,
    className,
    maxHeight = '24rem',
    empty,
}: {
    lines: string[] | string;
    title?: string;
    subtitle?: string;
    stripPrompt?: boolean;
    follow?: boolean;
    className?: string;
    maxHeight?: string;
    /** What to say when there is not a line. */
    empty?: string;
}) {
    const list = Array.isArray(lines) ? lines : String(lines ?? '').split('\n');
    const text = list.join('\n');
    const toCopy = stripPrompt ? list.map((l) => l.replace(/^\$ /, '')).join('\n') : text;
    const [copied, setCopied] = useState(false);
    const body = useRef<HTMLPreElement>(null);
    const pinned = useRef(true);

    useEffect(() => {
        const el = body.current;
        if (follow && el && pinned.current) {
            el.scrollTop = el.scrollHeight;
        }
    }, [text, follow]);

    return (
        <div className={cn('border border-[#232d27] bg-terminal text-[#E6EDE7]', className)}>
            <div className="flex items-center gap-1.5 border-b border-[#232d27] px-3 py-2">
                <span className="size-2.5 bg-[#ff5f57]" />
                <span className="size-2.5 bg-[#febc2e]" />
                <span className="size-2.5 bg-[#28c840]" />
                <span className="ml-2 truncate font-mono text-xs text-[#9AA69E]" title={title}>
                    {title}
                </span>
                <div className="ml-auto flex items-center gap-2 font-mono text-xs text-[#9AA69E]">
                    {subtitle && <span className="hidden sm:inline">{subtitle}</span>}
                    {text !== '' && (
                        <>
                            <button
                                type="button"
                                className="hover:text-white"
                                title={copied ? t('Copied') : t('Copy text')}
                                onClick={async () => {
                                    if (await copyText(toCopy)) {
                                        setCopied(true);
                                        setTimeout(() => setCopied(false), 1600);
                                    }
                                }}
                            >
                                {copied ? t('Copied') : t('Copy')}
                            </button>
                            <button type="button" className="hover:text-white" title={t('Copy as a Markdown code block')} onClick={() => void copyText('```\n' + toCopy + '\n```')}>
                                MD
                            </button>
                        </>
                    )}
                </div>
            </div>
            <pre
                ref={body}
                className="scrollbar-thin overflow-auto p-3 font-mono text-xs leading-relaxed break-words whitespace-pre-wrap"
                style={{ maxHeight }}
                onScroll={(e) => {
                    const el = e.currentTarget;
                    pinned.current = el.scrollHeight - el.scrollTop - el.clientHeight < 24;
                }}
            >
                {text === '' && empty && <div className="text-[#9AA69E]">{empty}</div>}
                {list.map((line, i) => (
                    <div key={i} className={cn(line.startsWith('$ ') && 'text-[#A3E635]')}>
                        {line === '' ? '\u00a0' : line}
                    </div>
                ))}
            </pre>
        </div>
    );
}
