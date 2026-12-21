import { Link } from '@inertiajs/react';
import { ArrowLeft, MoreHorizontal, Plus, Puzzle, RefreshCw, Search, Settings } from 'lucide-react';

import { useConfirm } from '@/components/confirm';
import { Check, NativeSelect, selectClass } from '@/components/details';
import { Field, Optional } from '@/components/field';
import { FilterMenu, type FilterOption } from '@/components/filter-menu';
import { Icon } from '@/components/icon';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Copyable, Empty, PageHeader, Section, Spinner, TableActions } from '@/components/page';
import { SectionLayout, type SectionNavData } from '@/components/section-nav';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useScreen, type Screen } from '@/hooks/use-screen';
import AppLayout from '@/layouts/app-layout';
import { t, tn, tServer } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { ScreenPayload } from '@/types';

type ActionButton = { key: string; label: string; icon: string; danger: boolean; primary: boolean; confirm: string | null };
type FieldView = { name: string; label: string; type: string; required: boolean; placeholder: string | null; help: string | null; options: { value: string; label: string }[]; optionsError: string | null };
type Cell = { text: string; href: string | null; tone: string | null; title: string | null; long: boolean };
type Row = { id: string; cells: Cell[]; opens: ActionButton[]; menu: ActionButton[] };
type State = {
    account: string | null;
    filters: Record<string, string>;
    search: string;
    formAction: string | null;
    form: Record<string, string | boolean | string[]>;
    resultTitle: string | null;
    resultText: string | null;
    resultPoll: string | null;
};
type Data = {
    definition: { key: string; label: string; short: string; description: string };
    urls: { integrations: string; accounts: string };
    current: { uuid: string; name: string } | null;
    hasAccounts: boolean;
    accountOptions: FilterOption[];
    section: { key: string; label: string; icon: string; description: string | null; kind: string; within: string | null; parent: string | null };
    filters: FieldView[];
    toolbar: ActionButton[];
    columns: { label: string; format: string }[];
    rows: Row[];
    info: { title: string; lines: { label: string; value: string }[] | null; text: string | null }[];
    searching: boolean;
    error: string | null;
    formOpen: { label: string; confirm: string | null; danger: boolean; fields: FieldView[] } | null;
    sectionNav: SectionNavData;
};
type S = Screen<State, Data>;
type Ask = ReturnType<typeof useConfirm>['ask'];

const TONE: Record<string, 'success' | 'destructive' | 'medium' | 'brand' | 'muted'> = { green: 'success', red: 'destructive', yellow: 'medium', amber: 'medium', orange: 'medium', blue: 'brand', sky: 'brand' };

/**
 * What a connector lists is its own, so the columns answer to the room the
 * table has, not to the window: the first always, the second with a little
 * room, the third with more, the next two with more still, the rest only
 * when it is wide. What has left is said under the row's first cell, labelled.
 */
const fit = (i: number) => (i === 0 ? '' : i === 1 ? 'hidden @md:table-cell' : i === 2 ? 'hidden @xl:table-cell' : i < 5 ? 'hidden @3xl:table-cell' : 'hidden @5xl:table-cell');
const gone = (i: number) => (i === 1 ? '@md:hidden' : i === 2 ? '@xl:hidden' : '@3xl:hidden');

function CellValue({ cell, format, first }: { cell: Cell; format: string; first: boolean }) {
    if (cell.href && cell.text !== '') {
        return (
            <a href={cell.href} target="_blank" rel="noopener noreferrer" className={cn('text-signal underline-offset-2 hover:underline', cell.long && 'line-clamp-2 break-all')}>
                {cell.text}
            </a>
        );
    }
    if (cell.text === '') {
        return <span className="text-muted-foreground">—</span>;
    }
    if (format === 'badge' || format === 'bool') {
        return <Badge variant={TONE[cell.tone ?? ''] ?? 'muted'}>{cell.text}</Badge>;
    }
    if (format === 'mono') {
        return <span className={cn('font-mono text-xs', cell.long ? 'line-clamp-3 break-all' : 'whitespace-nowrap')}>{cell.text}</span>;
    }
    if (format === 'date') {
        return (
            <span className="text-xs whitespace-nowrap text-muted-foreground" title={cell.title ?? undefined}>
                {cell.text}
            </span>
        );
    }

    // "anywhere", not "break-word": only the first lets a column be narrower than its longest word, and a path is one long word.
    return <span className={cn(first && 'font-medium', cell.long && 'line-clamp-3 [overflow-wrap:anywhere]')}>{cell.text}</span>;
}

/** Run an action: at once, or after the question it wants answered first. One with a form opens it (the screen decides). */
function run(s: S, ask: Ask, action: ActionButton, id?: string) {
    const go = () => void (id === undefined ? s.call('start', action.key) : s.call('start', action.key, id));
    if (action.confirm) {
        ask({ title: t(action.label), body: t(action.confirm), confirm: t(action.label), danger: action.danger, run: go });
    } else {
        go();
    }
}

function RowButtons({ s, row, ask }: { s: S; row: Row; ask: Ask }) {
    return (
        <TableActions>
            {row.opens.map((action) => (
                <Button key={action.key} variant="ghost" size="sm" onClick={() => run(s, ask, action, row.id)}>
                    <Icon name={action.icon} /> <span className="hidden @3xl:inline">{t(action.label)}</span>
                    <span className="sr-only @3xl:hidden">{t(action.label)}</span>
                </Button>
            ))}
            {row.menu.length > 0 ? (
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="icon-sm" aria-label={t('Actions')}>
                            <MoreHorizontal />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        {row.menu.map((action, i) => (
                            <span key={action.key} className="contents">
                                {action.danger && i > 0 && <DropdownMenuSeparator />}
                                <DropdownMenuItem variant={action.danger ? 'destructive' : 'default'} onSelect={() => run(s, ask, action, row.id)}>
                                    <Icon name={action.icon} /> {t(action.label)}
                                </DropdownMenuItem>
                            </span>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            ) : (
                // The place of the menu other rows have: what opens a row ends on one line down the list.
                row.opens.length > 0 && <span className="size-8" aria-hidden="true" />
            )}
        </TableActions>
    );
}

/** One field of an action's form, as the connector describes it. */
function FormField({ s, field }: { s: S; field: FieldView }) {
    const id = `infra-${field.name}`;
    const path = `form.${field.name}`;
    const value = s.state.form?.[field.name];
    const error = s.error(path);
    const help = field.help ? t(field.help) : undefined;

    if (field.type === 'checkbox') {
        return (
            <div>
                <Check checked={value === true} onCheckedChange={(on) => s.set(path, on === true)}>
                    <span className="block font-medium">{t(field.label)}</span>
                    {help && <span className="mt-0.5 block text-xs leading-relaxed text-muted-foreground">{help}</span>}
                </Check>
                {error && (
                    <p className="mt-1.5 text-xs text-destructive" role="alert">
                        {tServer(error)}
                    </p>
                )}
            </div>
        );
    }

    const label = (
        <>
            {t(field.label)} {!field.required && <Optional />}
        </>
    );
    const common = { label, htmlFor: id, error, hint: help };
    const text = typeof value === 'string' ? value : '';

    if (field.type === 'textarea') {
        return (
            <Field {...common}>
                <Textarea id={id} rows={4} value={text} onChange={(e) => s.set(path, e.target.value)} placeholder={field.placeholder ?? undefined} />
            </Field>
        );
    }
    if (field.type === 'multiselect') {
        const chosen = Array.isArray(value) ? value : [];

        return (
            <Field {...common} below={field.optionsError ? <p className="text-xs text-destructive">{tServer(field.optionsError)}</p> : undefined}>
                <select
                    id={id}
                    multiple
                    size={5}
                    className={cn(selectClass, 'h-auto bg-none py-1 pr-3')}
                    value={chosen}
                    onChange={(e) =>
                        s.set(
                            path,
                            [...e.target.selectedOptions].map((option) => option.value),
                        )
                    }
                >
                    {field.options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
            </Field>
        );
    }
    if (field.type === 'select') {
        const known = field.options.some((option) => option.value === text);

        return (
            <Field {...common} below={field.optionsError ? <p className="text-xs text-destructive">{tServer(field.optionsError)}</p> : undefined}>
                <NativeSelect id={id} value={text} onChange={(e) => s.set(path, e.target.value)}>
                    {/* "None" is offered once: the connector's own word for it when it has one. */}
                    {!field.required && !field.options.some((option) => option.value === '') && <option value="">—</option>}
                    {field.required && !known && <option value="">{t('Choose…')}</option>}
                    {field.options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
        );
    }
    if (field.type === 'suggest') {
        const names = field.options.slice(0, 3).map((option) => option.value);

        return (
            <Field {...common}>
                <Input
                    id={id}
                    list={`${id}-list`}
                    autoComplete="off"
                    value={text}
                    onChange={(e) => s.set(path, e.target.value)}
                    placeholder={field.placeholder ?? (names.length > 0 ? t('An address, or a server: :names', { names: names.join(', ') }) : undefined)}
                />
                <datalist id={`${id}-list`}>
                    {field.options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </datalist>
            </Field>
        );
    }

    return (
        <Field {...common}>
            <Input id={id} type={field.type === 'number' ? 'number' : field.type === 'password' ? 'password' : 'text'} autoComplete="off" value={text} onChange={(e) => s.set(path, e.target.value)} placeholder={field.placeholder ?? undefined} />
        </Field>
    );
}

function Listing({ s, ask }: { s: S; ask: Ask }) {
    const d = s.data;
    const st = s.state;
    const section = d.section;
    const table = section.kind === 'table';
    const tools = d.filters.length > 0 || table || d.toolbar.length > 0;

    return (
        <Section
            flush
            title={
                section.within !== null ? (
                    <span className="flex flex-wrap items-center gap-x-2">
                        {t(section.label)} <span className="font-normal text-muted-foreground">· {section.within}</span>
                    </span>
                ) : (
                    <span className="flex items-center gap-2">
                        <Icon name={section.icon} className="size-4 shrink-0 text-muted-foreground" />
                        {t(section.label)}
                    </span>
                )
            }
            description={
                <>
                    {section.description && <span className="block">{t(section.description)}</span>}
                    <span className="block text-xs">{t(':account · read from :provider, kept for two minutes', { account: d.current?.name ?? '', provider: d.definition.label })}</span>
                </>
            }
            actions={
                section.parent && (
                    <Button variant="outline" onClick={() => void s.call('back')}>
                        <ArrowLeft /> {t(section.parent)}
                    </Button>
                )
            }
        >
            {tools && (
                <div className="flex flex-wrap items-center gap-2 border-b px-5 py-3">
                    {d.filters.map((filter) =>
                        filter.type === 'text' ? (
                            <Input
                                key={filter.name}
                                type="search"
                                className="w-full sm:w-56"
                                value={st.filters?.[filter.name] ?? ''}
                                onChange={(e) => s.set(`filters.${filter.name}`, e.target.value, true)}
                                placeholder={t(filter.placeholder ?? filter.label)}
                                aria-label={t(filter.label)}
                            />
                        ) : (
                            <NativeSelect key={filter.name} className="w-full sm:w-auto sm:max-w-64" value={st.filters?.[filter.name] ?? ''} onChange={(e) => s.set(`filters.${filter.name}`, e.target.value, true)} aria-label={t(filter.label)}>
                                {filter.help ? (
                                    <option value="">
                                        {t(filter.label)}: {t(filter.help)}
                                    </option>
                                ) : (
                                    // A filter with no choice made yet says what it shows then, rather than an empty box.
                                    !filter.options.some((option) => option.value === '') && <option value="">{t(':filter: all', { filter: t(filter.label) })}</option>
                                )}
                                {filter.options.map((option) => (
                                    <option key={option.value} value={option.value}>
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        ),
                    )}
                    {table && (
                        <div className="relative w-full sm:w-56">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input type="search" className="pl-8" value={st.search ?? ''} onChange={(e) => s.set('search', e.target.value, true)} placeholder={t('Search')} aria-label={t('Search :list', { list: t(section.label) })} />
                        </div>
                    )}
                    {d.toolbar.length > 0 && (
                        <div className="flex flex-wrap items-center gap-2 sm:ml-auto">
                            {d.toolbar.map((action) => (
                                <Button key={action.key} variant={action.primary ? 'default' : 'outline'} onClick={() => run(s, ask, action)}>
                                    <Icon name={action.icon} /> {t(action.label)}
                                </Button>
                            ))}
                        </div>
                    )}
                </div>
            )}

            {d.error ? (
                <div className="p-5">
                    <Notice type="danger" title={t(':provider did not answer as expected', { provider: d.definition.label })}>
                        <span className="break-words">{tServer(d.error)}</span>
                    </Notice>
                </div>
            ) : section.kind === 'info' ? (
                <div className="grid gap-x-8 gap-y-6 p-5 lg:grid-cols-2">
                    {d.info.map((block) => (
                        <div key={block.title} className="min-w-0">
                            <h3 className="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">{t(block.title)}</h3>
                            {block.lines === null ? (
                                <div className="text-sm break-words">{block.text}</div>
                            ) : block.lines.length === 0 ? (
                                <p className="text-sm text-muted-foreground">{t('Nothing here.')}</p>
                            ) : (
                                <dl className="grid grid-cols-[minmax(6rem,auto)_minmax(0,1fr)] gap-x-5 gap-y-1.5 text-sm leading-6">
                                    {block.lines.map((line, i) => (
                                        <div key={i} className="contents">
                                            <dt className="text-muted-foreground">{line.label}</dt>
                                            <dd className="min-w-0 break-words">{line.value}</dd>
                                        </div>
                                    ))}
                                </dl>
                            )}
                        </div>
                    ))}
                </div>
            ) : (
                <div className={cn('@container transition-opacity', s.busy && 'opacity-60')}>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                {d.columns.map((column, i) => (
                                    <TableHead key={i} className={fit(i)}>
                                        {t(column.label)}
                                    </TableHead>
                                ))}
                                <TableHead className="text-right">{t('Actions')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {d.rows.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={d.columns.length + 1} className="py-10 text-center text-sm text-muted-foreground">
                                        {d.searching ? t('Nothing matches the search.') : t('Nothing here yet.')}
                                    </TableCell>
                                </TableRow>
                            ) : (
                                d.rows.map((row) => (
                                    <TableRow key={row.id} data-shot={`row-${String(row.id).toLowerCase().replace(/[^a-z0-9]+/g, '-')}`}>
                                        {row.cells.map((cell, i) => (
                                            // A name keeps to its line; a sentence wraps, and takes what room the other columns leave.
                                            <TableCell key={i} className={cn('max-w-[28rem] text-sm', cell.long && !['badge', 'bool', 'date'].includes(d.columns[i]?.format ?? '') && 'whitespace-normal', fit(i))}>
                                                <CellValue cell={cell} format={d.columns[i]?.format ?? 'text'} first={i === 0} />
                                                {i === 0 && row.cells.length > 1 && (
                                                    // As wide as its longest line, 16rem at most and less on a phone (the table's width but its
                                                    // Actions): past that a line is cut. Its own width (w-max) is what the table gives the column —
                                                    // a grid alone would let the lines run into the next cell.
                                                    <dl className="mt-1 grid w-max max-w-[min(16rem,calc(100cqw-9rem))] gap-0.5 text-xs font-normal whitespace-nowrap text-muted-foreground @3xl:hidden">
                                                        {row.cells.slice(1, 5).map((other, j) => (
                                                            <div key={j} className={cn('flex gap-1.5', gone(j + 1))}>
                                                                <dt className="shrink-0">{t(d.columns[j + 1]?.label ?? '')}</dt>
                                                                {/* A short value whole (yes, warning, nyc1): only a long one is cut, as the column may not grow for it. */}
                                                                <dd className={cn('text-foreground/80', other.text.length > 24 ? 'min-w-0 truncate' : 'shrink-0')}>{other.text === '' ? '—' : other.text}</dd>
                                                            </div>
                                                        ))}
                                                    </dl>
                                                )}
                                            </TableCell>
                                        ))}
                                        <TableCell>
                                            <RowButtons s={s} row={row} ask={ask} />
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                    {d.rows.length > 0 && <p className="border-t px-5 py-3 text-xs text-muted-foreground">{tn(d.rows.length, ':count item', ':count items')}</p>}
                </div>
            )}
        </Section>
    );
}

export default function Infrastructure({ screen }: { screen: ScreenPayload<State, Data> }) {
    const s = useScreen<State, Data>(screen);
    const st = s.state;
    const d = s.data;
    const { dialog, ask } = useConfirm();

    const header = (
        <PageHeader
            eyebrow={
                <span className="inline-flex items-center gap-1.5">
                    <Puzzle className="size-3.5" />
                    <Link href={d.urls.integrations} className="hover:text-foreground hover:underline">
                        {t('Integrations')}
                    </Link>
                </span>
            }
            title={d.definition.label}
            subtitle={t(d.definition.description)}
            actions={
                <>
                    {/* One account at a time: a menu, however many there are. */}
                    {d.accountOptions.length > 1 && <FilterMenu name="Account" options={d.accountOptions} value={d.current?.uuid ?? ''} onChange={(uuid) => void s.call('useAccount', String(uuid))} />}
                    {d.current && (
                        <Button variant="outline" onClick={() => void s.call('refresh')} disabled={s.isBusy('refresh')}>
                            <RefreshCw className={cn(s.isBusy('refresh') && 'animate-spin')} /> {t('Refresh')}
                        </Button>
                    )}
                    <Button variant="outline" asChild>
                        <Link href={d.urls.accounts}>
                            <Settings /> {t('Accounts')}
                        </Link>
                    </Button>
                </>
            }
        />
    );

    return (
        <AppLayout title={s.title ?? d.definition.label}>
            {!d.hasAccounts || !d.current ? (
                <>
                    {header}
                    <Empty
                        icon="cloud"
                        title={t('No :provider account yet', { provider: d.definition.label })}
                        actions={
                            <Button asChild>
                                <Link href={d.urls.accounts}>
                                    <Plus /> {t('Add an account')}
                                </Link>
                            </Button>
                        }
                    >
                        {t('Add one in Integrations: the panel keeps its credentials encrypted and shows here what it reaches.')}
                    </Empty>
                </>
            ) : (
                <SectionLayout nav={d.sectionNav} onSelect={(tab) => void s.load('setTab', tab)}>
                    {header}
                    <Listing s={s} ask={ask} />
                </SectionLayout>
            )}

            {d.formOpen && (
                <Modal title={t(d.formOpen.label)} subtitle={d.formOpen.confirm ? t(d.formOpen.confirm) : undefined} persistent onClose={() => void s.call('closeForm')}>
                    <form
                        noValidate
                        className="flex min-h-0 flex-1 flex-col"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void s.call('submit');
                        }}
                    >
                        <ModalBody className="grid gap-4">
                            {d.formOpen.fields.map((field) => (
                                <FormField key={`${st.formAction}-${field.name}`} s={s} field={field} />
                            ))}
                        </ModalBody>
                        <ModalFooter>
                            <Button type="button" variant="outline" onClick={() => void s.call('closeForm')}>
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" variant={d.formOpen.danger ? 'destructive' : 'default'} disabled={s.isBusy('submit')}>
                                {s.isBusy('submit') ? (
                                    <>
                                        <Spinner className="size-3.5" /> {t('Working…')}
                                    </>
                                ) : (
                                    t(d.formOpen.label)
                                )}
                            </Button>
                        </ModalFooter>
                    </form>
                </Modal>
            )}

            {st.resultTitle !== null && (
                <Modal title={t(st.resultTitle)} size="lg" onClose={() => void s.call('closeResult')}>
                    <ModalBody className="grid gap-3">
                        {(st.resultText ?? '') !== '' && (
                            <>
                                <pre className="scrollbar-thin max-h-96 overflow-auto border bg-muted/50 p-3 font-mono text-xs leading-relaxed whitespace-pre-wrap">{st.resultText}</pre>
                                <p>
                                    <Copyable value={st.resultText ?? ''} label={t('Copy')}>
                                        {t('Copy')}
                                    </Copyable>
                                </p>
                            </>
                        )}
                        {st.resultPoll && <p className="text-sm text-muted-foreground">{t(':provider is still working on it.', { provider: d.definition.label })}</p>}
                    </ModalBody>
                    <ModalFooter>
                        {st.resultPoll && (
                            <Button variant="outline" onClick={() => void s.call('poll')} disabled={s.isBusy('poll')}>
                                <RefreshCw className={cn(s.isBusy('poll') && 'animate-spin')} /> {t('Check again')}
                            </Button>
                        )}
                        <Button onClick={() => void s.call('closeResult')}>{t('Done')}</Button>
                    </ModalFooter>
                </Modal>
            )}

            {dialog}
        </AppLayout>
    );
}
