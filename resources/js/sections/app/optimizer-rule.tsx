import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { Check, NativeSelect } from '@/components/details';
import { Field, Fields, Optional } from '@/components/field';
import { Modal, ModalBody, ModalFooter } from '@/components/modal';
import { Notice } from '@/components/notice';
import { Segmented } from '@/components/segmented';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { t } from '@/lib/i18n';
import { tx } from '@/lib/tx';

/** A rule of the Optimizer, as its file writes it: what it matches, what it does, and the rules inside it. */
export type Rule = Record<string, any> & { id?: string; match?: string | string[]; not?: string | string[]; enabled?: boolean; note?: string; rules?: Rule[] };

const ELEMENT_OPS: [string, string][] = [
    ['attr', 'Set attributes'],
    ['text', 'Replace its text'],
    ['html', 'Replace its content (HTML)'],
    ['before', 'HTML before it'],
    ['after', 'HTML after it'],
    ['prepend', 'HTML at its start'],
    ['append', 'HTML at its end'],
    ['add_class', 'Add classes'],
    ['remove_class', 'Remove classes'],
    ['remove', 'Remove it'],
];
const HEAD_KEYS = ['title', 'meta.description', 'meta.robots', 'html.lang', 'og:title', 'og:description', 'og:image', 'og:site_name', 'twitter:card', 'header.X-Frame-Options', 'header.Referrer-Policy'];
const list = (value: string | string[] | undefined) => (value === undefined ? '' : Array.isArray(value) ? value.join(', ') : value);
const globs = (text: string): string | string[] | undefined => {
    const parts = text
        .split(/[\s,]+/)
        .map((part) => part.trim())
        .filter(Boolean);

    return parts.length === 0 ? undefined : parts.length === 1 ? parts[0] : parts;
};

/** Names and their values, a row each: the head's tags, the headers, an element's attributes. */
function Pairs({ id, value, onChange, keyLabel, valueLabel, keyPlaceholder, suggestions, add }: { id: string; value: Record<string, any>; onChange: (next: Record<string, any>) => void; keyLabel: string; valueLabel: string; keyPlaceholder: string; suggestions?: string[]; add: string }) {
    const rows = Object.entries(value);
    const set = (index: number, key: string, val: any) => onChange(Object.fromEntries(rows.map(([k, v], i) => (i === index ? [key, val] : [k, v]))));

    return (
        <div className="grid gap-2">
            {rows.map(([key, val], i) => (
                <div key={i} className="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)_auto] gap-2">
                    <Input className="font-mono" aria-label={keyLabel} placeholder={keyPlaceholder} list={suggestions ? `${id}-keys` : undefined} value={key} onChange={(e) => set(i, e.target.value, val)} />
                    <Input aria-label={valueLabel} placeholder={val === null ? t('removed') : ''} value={val === null || val === true ? '' : String(val)} onChange={(e) => set(i, key, e.target.value)} />
                    <Button type="button" variant="ghost" size="icon" aria-label={t('Remove :name', { name: key || keyLabel })} onClick={() => onChange(Object.fromEntries(rows.filter((_, j) => j !== i)))}>
                        <Trash2 />
                    </Button>
                </div>
            ))}
            {suggestions && (
                <datalist id={`${id}-keys`}>
                    {suggestions.map((key) => (
                        <option key={key} value={key} />
                    ))}
                </datalist>
            )}
            <div>
                <Button type="button" variant="outline" size="sm" onClick={() => onChange({ ...value, '': '' })} disabled={'' in value}>
                    <Plus /> {add}
                </Button>
            </div>
        </div>
    );
}

/** A part of a rule with a name over it, so a long form reads as a few short ones. */
function Part({ title, hint, children }: { title: string; hint?: React.ReactNode; children: React.ReactNode }) {
    return (
        <fieldset className="grid gap-3 border-t pt-4">
            <legend className="float-left w-full text-sm font-semibold">
                {title}
                {hint && <span className="mt-0.5 block text-xs font-normal leading-relaxed text-muted-foreground">{hint}</span>}
            </legend>
            {children}
        </fieldset>
    );
}

/** What a rule does, cleaned for the file: nothing empty is written. */
function clean(rule: Rule): Rule {
    const out: Rule = {};
    for (const [key, value] of Object.entries(rule)) {
        if (value === undefined || value === '' || (Array.isArray(value) && value.length === 0 && key !== 'rules')) {
            continue;
        }
        if (value && typeof value === 'object' && !Array.isArray(value)) {
            const kept = Object.fromEntries(Object.entries(value).filter(([k]) => k !== ''));
            if (Object.keys(kept).length === 0) {
                continue;
            }
            out[key] = kept;
            continue;
        }
        if (key === 'enabled' && value !== false) {
            continue;
        }
        if (key === 'remove' && value !== true) {
            continue;
        }
        out[key] = value;
    }
    if (out.rules && out.rules.length === 0) {
        delete out.rules;
    }

    return out;
}

/**
 * One rule, edited: as a form that names every thing a rule can do, or as
 * the JSON it is in the file — the two say the same, and either can be used.
 */
export function RuleEditor({ rule, taken, onSave, onClose }: { rule: Rule; taken: string[]; onSave: (rule: Rule) => void; onClose: () => void }) {
    const [view, setView] = useState('form');
    const [draft, setDraft] = useState<Rule>(rule);
    const [json, setJson] = useState('');
    const [problem, setProblem] = useState<string | null>(null);
    const set = (patch: Rule) => setDraft((now) => ({ ...now, ...patch }));
    const replaces: { text: string; with?: string; case?: boolean }[] = draft.replace === undefined ? [] : Array.isArray(draft.replace) ? draft.replace : [draft.replace];
    const elementOps = ELEMENT_OPS.filter(([key]) => key in draft);
    const free = ELEMENT_OPS.filter(([key]) => !(key in draft));
    const canonicalMode = draft.canonical === undefined || draft.canonical === '' ? '' : ['self', 'no-query', 'none'].includes(String(draft.canonical)) ? String(draft.canonical) : 'url';
    const toJson = () => {
        // The rules inside it are edited from the list, not here: they are left out of the text and put back.
        const { rules: _inside, ...own } = clean(draft);
        void _inside;
        setJson(JSON.stringify(own, null, 2));
        setProblem(null);
        setView('json');
    };
    const fromJson = (): Rule | null => {
        try {
            const parsed = JSON.parse(json);
            if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
                throw new Error(t('A rule is an object: { … }'));
            }

            return { ...parsed, ...(draft.rules ? { rules: draft.rules } : {}) };
        } catch (e) {
            setProblem(e instanceof Error ? e.message : String(e));

            return null;
        }
    };
    const save = () => {
        const next = view === 'json' ? fromJson() : draft;
        if (!next) {
            return;
        }
        const id = String(next.id ?? '').trim();
        if (id !== '' && !/^[a-z0-9][a-z0-9_-]{0,63}$/.test(id)) {
            return setProblem(t('An id is lower-case letters, digits, - and _ (64 at most).'));
        }
        if (id !== '' && taken.includes(id)) {
            return setProblem(t('Another rule is called “:id”.', { id }));
        }
        onSave(clean(next));
    };

    return (
        <Modal title={rule.id ? t('Rule :id', { id: rule.id }) : t('New rule')} subtitle={t('What it matches, and what it does to the pages it matches. The rules inside it inherit what it matches.')} size="xl" persistent onClose={onClose}>
            <ModalBody className="grid gap-4">
                <Segmented
                    label={t('How the rule is edited')}
                    className="w-fit"
                    options={[
                        { value: 'form', label: 'Form' },
                        { value: 'json', label: 'JSON' },
                    ]}
                    value={view}
                    onChange={(next) => {
                        if (next === 'json') {
                            toJson();
                        } else {
                            const parsed = fromJson();
                            if (parsed) {
                                setDraft(parsed);
                                setProblem(null);
                                setView('form');
                            }
                        }
                    }}
                />
                {problem && <Notice type="danger">{problem}</Notice>}

                {view === 'json' ? (
                    <Field label={t('The rule, as the file has it')} htmlFor="rule-json" hint={tx('Every part a rule can have: `match`, `not`, `set`, `canonical`, `headers`, `head`, `replace`, `select` with `attr`, `text`, `html`, `before`, `after`, `prepend`, `append`, `add_class`, `remove_class`, `remove`.')}>
                        <Textarea id="rule-json" rows={18} className="font-mono text-xs leading-relaxed" spellCheck={false} value={json} onChange={(e) => setJson(e.target.value)} />
                    </Field>
                ) : (
                    <>
                        <Fields cols="@2xl:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                            <Field
                                label={
                                    <>
                                        {t('Name')} <Optional />
                                    </>
                                }
                                htmlFor="rule-id"
                                hint={t('How it is called in the list and in the versions.')}
                            >
                                <Input id="rule-id" className="font-mono" placeholder="home" autoComplete="off" spellCheck={false} value={draft.id ?? ''} onChange={(e) => set({ id: e.target.value })} />
                            </Field>
                            <Field
                                label={
                                    <>
                                        {t('Note')} <Optional />
                                    </>
                                }
                                htmlFor="rule-note"
                            >
                                <Input id="rule-note" maxLength={500} value={draft.note ?? ''} onChange={(e) => set({ note: e.target.value })} />
                            </Field>
                        </Fields>
                        <Fields cols="@2xl:grid-cols-2">
                            <Field label={t('Pages')} htmlFor="rule-match" hint={tx('Paths, with `*` for anything: `/`, `/products/*`. Several, apart by commas. Empty: every page.')}>
                                <Input id="rule-match" className="font-mono" placeholder="/*" autoComplete="off" spellCheck={false} value={list(draft.match)} onChange={(e) => set({ match: globs(e.target.value) })} />
                            </Field>
                            <Field
                                label={
                                    <>
                                        {t('But not')} <Optional />
                                    </>
                                }
                                htmlFor="rule-not"
                            >
                                <Input id="rule-not" className="font-mono" placeholder="/products/*/reviews" autoComplete="off" spellCheck={false} value={list(draft.not)} onChange={(e) => set({ not: globs(e.target.value) })} />
                            </Field>
                        </Fields>
                        <Check checked={draft.enabled !== false} onCheckedChange={(on) => set({ enabled: on === true ? undefined : false })}>
                            {t('On — off, the rule and the ones inside it are kept and do nothing')}
                        </Check>

                        <Part title={t('The head of the page')} hint={tx('`title`, `meta.<name>`, `og:<property>`, `twitter:<name>`, `html.lang` — and `header.<Name>` for a response header. In a value, `{title}`, `{h1}`, `{path}`, `{host}`, `{lang}` and `{url}` stand for the page’s own. To take a tag of the app away, give it `null` in the JSON.')}>
                            <Pairs id="rule-set" value={draft.set ?? {}} onChange={(next) => set({ set: next })} keyLabel={t('Tag')} valueLabel={t('Value')} keyPlaceholder="meta.description" suggestions={HEAD_KEYS} add={t('Add a tag')} />
                            <Fields cols="@2xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                                <Field label={t('Canonical address')} htmlFor="rule-canonical" hint={t('What search engines are told the page’s one address is.')}>
                                    <NativeSelect id="rule-canonical" value={canonicalMode} onChange={(e) => set({ canonical: e.target.value === 'url' ? 'https://' : e.target.value === '' ? undefined : e.target.value })}>
                                        <option value="">{t('Left as the app has it')}</option>
                                        <option value="self">{t('The page’s own address')}</option>
                                        <option value="no-query">{t('The page’s own, without its query')}</option>
                                        <option value="url">{t('An address…')}</option>
                                        <option value="none">{t('Taken away')}</option>
                                    </NativeSelect>
                                </Field>
                                {canonicalMode === 'url' && (
                                    <Field label={t('Address')} htmlFor="rule-canonical-url" hint={tx('`{path}` stands for the page’s path: `https://example.com{path}`.')}>
                                        <Input id="rule-canonical-url" className="font-mono" placeholder="https://example.com{path}" autoComplete="off" spellCheck={false} value={String(draft.canonical ?? '')} onChange={(e) => set({ canonical: e.target.value })} />
                                    </Field>
                                )}
                            </Fields>
                            <Field
                                label={
                                    <>
                                        {t('HTML added to the head')} <Optional />
                                    </>
                                }
                                htmlFor="rule-head"
                            >
                                <Textarea id="rule-head" rows={3} className="font-mono text-xs" spellCheck={false} placeholder={'<link rel="preload" href="/fonts/a.woff2" as="font" crossorigin>'} value={draft.head ?? ''} onChange={(e) => set({ head: e.target.value })} />
                            </Field>
                        </Part>

                        <Part title={t('Response headers')}>
                            <Pairs id="rule-headers" value={draft.headers ?? {}} onChange={(next) => set({ headers: next })} keyLabel={t('Header')} valueLabel={t('Value')} keyPlaceholder="Cache-Control" add={t('Add a header')} />
                        </Part>

                        <Part title={t('Text replaced')} hint={t('Wherever it is read in the page — never inside a tag or a script.')}>
                            {replaces.map((row, i) => {
                                const change = (patch: Partial<typeof row>) => set({ replace: replaces.map((r, j) => (j === i ? { ...r, ...patch } : r)) });

                                return (
                                    <div key={i} className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] items-center gap-2 @2xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto_auto]">
                                        <Input aria-label={t('Text')} placeholder={t('Text')} value={row.text ?? ''} onChange={(e) => change({ text: e.target.value })} />
                                        <Input aria-label={t('Replaced with')} placeholder={t('Replaced with')} value={row.with ?? ''} onChange={(e) => change({ with: e.target.value })} />
                                        <Check className="col-span-2 items-center @2xl:col-span-1" checked={row.case === false} onCheckedChange={(on) => change({ case: on === true ? false : undefined })}>
                                            {t('Any case')}
                                        </Check>
                                        <Button type="button" variant="ghost" size="icon" className="col-start-3 row-start-1 @2xl:col-start-4" aria-label={t('Remove this replacement')} onClick={() => set({ replace: replaces.filter((_, j) => j !== i) })}>
                                            <Trash2 />
                                        </Button>
                                    </div>
                                );
                            })}
                            <div>
                                <Button type="button" variant="outline" size="sm" onClick={() => set({ replace: [...replaces, { text: '', with: '' }] })}>
                                    <Plus /> {t('Add a replacement')}
                                </Button>
                            </div>
                        </Part>

                        <Part title={t('Elements of the page')} hint={tx('Chosen with a CSS selector — `img.product`, `a[href^="http"]`, `main > h1` — and changed in place. `{title}`, `{path}` and the others work here too.')}>
                            <Field label={t('Selector')} htmlFor="rule-select">
                                <Input id="rule-select" className="font-mono" placeholder="img.product" autoComplete="off" spellCheck={false} value={draft.select ?? ''} onChange={(e) => set({ select: e.target.value })} />
                            </Field>
                            {elementOps.map(([key, name]) => (
                                <div key={key} className="grid gap-1.5">
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-sm font-medium">{t(name)}</span>
                                        <Button type="button" variant="ghost" size="sm" className="-mr-2.5 text-danger" onClick={() => setDraft((now) => Object.fromEntries(Object.entries(now).filter(([k]) => k !== key)))}>
                                            {t('Remove')}
                                        </Button>
                                    </div>
                                    {key === 'attr' ? (
                                        <Pairs id="rule-attr" value={draft.attr ?? {}} onChange={(next) => set({ attr: next })} keyLabel={t('Attribute')} valueLabel={t('Value')} keyPlaceholder="loading" add={t('Add an attribute')} />
                                    ) : key === 'remove' ? (
                                        <p className="text-xs text-muted-foreground">{t('The element is taken out of the page: nothing else can be done to it.')}</p>
                                    ) : key === 'add_class' || key === 'remove_class' || key === 'text' ? (
                                        <Input className={key === 'text' ? '' : 'font-mono'} aria-label={t(name)} value={draft[key] ?? ''} onChange={(e) => set({ [key]: e.target.value })} />
                                    ) : (
                                        <Textarea rows={2} className="font-mono text-xs" spellCheck={false} aria-label={t(name)} value={draft[key] ?? ''} onChange={(e) => set({ [key]: e.target.value })} />
                                    )}
                                </div>
                            ))}
                            {free.length > 0 && (
                                <NativeSelect
                                    aria-label={t('What to do with them')}
                                    className="@2xl:max-w-xs"
                                    value=""
                                    onChange={(e) => {
                                        const key = e.target.value;
                                        if (key !== '') {
                                            set({ [key]: key === 'attr' ? { '': '' } : key === 'remove' ? true : '' });
                                        }
                                    }}
                                >
                                    <option value="">{t('Add what to do with them…')}</option>
                                    {free.map(([key, name]) => (
                                        <option key={key} value={key}>
                                            {t(name)}
                                        </option>
                                    ))}
                                </NativeSelect>
                            )}
                        </Part>
                    </>
                )}
            </ModalBody>
            <ModalFooter>
                <Button variant="outline" onClick={onClose}>
                    {t('Cancel')}
                </Button>
                <Button onClick={save}>{t('Keep the rule')}</Button>
            </ModalFooter>
        </Modal>
    );
}
