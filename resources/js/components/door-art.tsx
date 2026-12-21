import { useMemo } from 'react';

import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/**
 * The door: beside the sign-in, the mark's own geometry at the size of a wall.
 * A grid of cells — one per app on a server — where one after another goes
 * live for a moment, lime, and one large cell holds the prompt. Flat colours,
 * square corners: nothing the brand does not have.
 *
 * The layout is worked out once from a fixed seed, so it is the same picture
 * on every visit; only which cell is lit changes, slowly.
 */
const COLS = 12;
const ROWS = 16;
const GAP = 0.14;

type Cell = { x: number; y: number; size: number; tone: 0 | 1 | 2; delay: number; lit: boolean };

function rng(seed: number): () => number {
    let s = seed >>> 0;

    return () => {
        s = (Math.imul(s, 1664525) + 1013904223) >>> 0;

        return s / 4294967296;
    };
}

function layout(): { cells: Cell[]; prompt: { x: number; y: number; size: number } } {
    const random = rng(20261218);
    const taken = new Set<string>();
    const key = (x: number, y: number) => `${x}:${y}`;
    const free = (x: number, y: number, size: number) => {
        if (x + size > COLS || y + size > ROWS) {
            return false;
        }
        for (let i = 0; i < size; i++) {
            for (let j = 0; j < size; j++) {
                if (taken.has(key(x + i, y + j))) {
                    return false;
                }
            }
        }

        return true;
    };
    const take = (x: number, y: number, size: number) => {
        for (let i = 0; i < size; i++) {
            for (let j = 0; j < size; j++) {
                taken.add(key(x + i, y + j));
            }
        }
    };

    // The cell that is live: large, off-centre, with the prompt.
    const prompt = { x: 5, y: 5, size: 4 };
    take(prompt.x, prompt.y, prompt.size);

    const cells: Cell[] = [];
    for (let y = 0; y < ROWS; y++) {
        for (let x = 0; x < COLS; x++) {
            if (taken.has(key(x, y))) {
                continue;
            }
            const r = random();
            const size = r > 0.93 && free(x, y, 3) ? 3 : r > 0.72 && free(x, y, 2) ? 2 : 1;
            take(x, y, size);
            // Some places stay empty: the wall breathes.
            if (random() < 0.13) {
                continue;
            }
            const tone = (random() < 0.2 ? 2 : random() < 0.5 ? 1 : 0) as 0 | 1 | 2;
            cells.push({ x, y, size, tone, delay: Math.round(random() * 90) / 10, lit: random() < 0.3 });
        }
    }

    return { cells, prompt };
}

const TONES = ['#18201B', '#1F2A23', '#2A382F'];

export function DoorArt({ className, compact = false }: { className?: string; compact?: boolean }) {
    const { cells, prompt } = useMemo(layout, []);

    return (
        <div className={cn('relative isolate overflow-hidden bg-terminal text-[#E6EDE7]', className)} aria-hidden={compact ? true : undefined}>
            <svg
                viewBox={`0 0 ${COLS} ${ROWS}`}
                preserveAspectRatio="xMidYMid slice"
                className="absolute inset-0 size-full"
                role="img"
                aria-label={t('An abstract grid of cells in Cipi\'s colours; one after another lights up in lime.')}
            >
                {cells.map((c, i) => (
                    <rect
                        key={i}
                        x={c.x + GAP / 2}
                        y={c.y + GAP / 2}
                        width={c.size - GAP}
                        height={c.size - GAP}
                        fill={TONES[c.tone]}
                        className={c.lit ? 'door-cell' : undefined}
                        style={c.lit ? ({ '--cell': TONES[c.tone], animation: `cell ${8 + (i % 5)}s steps(1, end) ${c.delay}s infinite` } as React.CSSProperties) : undefined}
                    />
                ))}
                <rect x={prompt.x + GAP / 2} y={prompt.y + GAP / 2} width={prompt.size - GAP} height={prompt.size - GAP} fill="#84CC16" />
                {/* >_ — the prompt of the mark, at the cell's scale */}
                <path
                    d={`M${prompt.x + 0.95} ${prompt.y + 1.05} L${prompt.x + 1.9} ${prompt.y + 2} L${prompt.x + 0.95} ${prompt.y + 2.95}`}
                    fill="none"
                    stroke="#14201A"
                    strokeWidth="0.5"
                    strokeLinecap="square"
                />
                <rect
                    x={prompt.x + 2.15}
                    y={prompt.y + 2.55}
                    width="1.05"
                    height="0.5"
                    fill="#14201A"
                    className="door-prompt"
                    style={{ animation: 'prompt 1.1s steps(1, end) infinite' }}
                />
            </svg>
            {!compact && (
                <div className="absolute inset-x-0 bottom-0 bg-terminal/85 p-8 xl:p-10">
                    <p className="max-w-md text-2xl leading-tight font-bold tracking-tight xl:text-3xl">{t('Laravel & PHP? Consider it deployed.')}</p>
                    <p className="mt-2 max-w-md text-sm text-[#9AA69E]">{t('Every app in its own cell. Your servers, your data.')}</p>
                </div>
            )}
        </div>
    );
}
