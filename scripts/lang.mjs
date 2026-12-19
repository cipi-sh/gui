#!/usr/bin/env node
/**
 * The catalogs of the panel's languages: resources/lang/<code>.json, English
 * text → translation (src/Support/Lang.php reads them; a text a catalog does
 * not have, or has empty, is shown in English).
 *
 *     npm run lang                 how many texts there are, and how many each catalog translates
 *     npm run lang -- it fr        writes resources/lang/it.json and fr.json: every text, with the
 *                                  translations already there kept and the new ones empty
 *     npm run lang -- --all        the same for every language of Lang::LOCALES
 *     npm run lang -- --check      exits 1 if a catalog lacks a text (for CI, once catalogs exist)
 *
 * The texts are found where the pages and the screens write them:
 *   - resources/js: the first argument of t(), tx() and tServer(), the 2nd and 3rd of tn(),
 *     when they are a literal; and label/hint/title/… properties written as a literal, which
 *     reach t() through a variable;
 *   - src and packages/connectors/src: __(), Lang::t(), the message of a 'notify', the text of
 *     addError(), a tab's name ($tabs['x'] = '…'), the headings of TAB_GROUPS, and
 *     label/hint/title/… array entries. The service provider registers these catalogs with
 *     Laravel's translator, so __() reads them as the pages do.
 * A text built from pieces cannot be translated whole and is not found. A translation in a
 * catalog is never dropped, even of a text no longer found here (a screen may still send it).
 */
import { existsSync, mkdirSync, readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const langDir = join(root, 'resources/lang');

function files(dir, exts) {
    const out = [];
    for (const name of readdirSync(dir)) {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) {
            if (name !== 'node_modules' && name !== 'Testing') {
                out.push(...files(path, exts));
            }
        } else if (exts.some((ext) => name.endsWith(ext))) {
            out.push(path);
        }
    }

    return out;
}

/** The text of a literal — '…', "…" or `…` with no ${} — or null when the argument is anything else. */
function literal(raw, php) {
    const s = raw.trim();
    if (s.length < 2) {
        return null;
    }
    const q = s[0];
    if (!(q === "'" || q === '"' || (q === '`' && !php)) || s[s.length - 1] !== q) {
        return null;
    }
    const body = s.slice(1, -1);
    // One literal, not two joined: no unescaped quote of the same kind inside.
    for (let i = 0; i < body.length; i++) {
        if (body[i] === '\\') {
            i++;
        } else if (body[i] === q) {
            return null;
        }
    }
    if ((q === '`' && body.includes('${')) || (php && q === '"' && /(^|[^\\])(\$|\{\$)/.test(body))) {
        return null;
    }
    if (php && q === "'") {
        return body.replace(/\\([\\'])/g, '$1');
    }
    const escapes = { n: '\n', t: '\t', r: '\r', '0': '\0', $: '$' };

    return body.replace(/\\(u\{[0-9a-fA-F]+\}|u[0-9a-fA-F]{4}|x[0-9a-fA-F]{2}|.)/gs, (_, e) => {
        if (e[0] === 'u' && e.length > 1) {
            return String.fromCodePoint(parseInt(e.replace(/[u{}]/g, ''), 16));
        }
        if (e[0] === 'x' && e.length === 3) {
            return String.fromCharCode(parseInt(e.slice(1), 16));
        }

        return escapes[e] ?? e;
    });
}

/** The arguments of the call whose "(" is at `open`, as raw text: strings, comments and brackets are skipped whole. */
function args(src, open, php) {
    const out = [];
    let depth = 0;
    let start = open + 1;
    for (let i = open; i < src.length; i++) {
        const c = src[i];
        if (c === "'" || c === '"' || c === '`') {
            for (i++; i < src.length && src[i] !== c; i++) {
                if (src[i] === '\\') {
                    i++;
                } else if (c === '`' && src[i] === '$' && src[i + 1] === '{') {
                    // A template's ${…}: to the brace that closes it.
                    let d = 0;
                    for (i++; i < src.length; i++) {
                        if (src[i] === '{') {
                            d++;
                        } else if (src[i] === '}' && --d === 0) {
                            break;
                        }
                    }
                }
            }
        } else if (c === '/' && src[i + 1] === '/') {
            i = src.indexOf('\n', i);
            if (i < 0) {
                break;
            }
        } else if (c === '/' && src[i + 1] === '*') {
            i = src.indexOf('*/', i + 2) + 1;
            if (i <= 0) {
                break;
            }
        } else if (c === '(' || c === '[' || c === '{') {
            depth++;
        } else if (c === ')' || c === ']' || c === '}') {
            if (--depth === 0) {
                out.push(src.slice(start, i));
                return out;
            }
        } else if (c === ',' && depth === 1) {
            out.push(src.slice(start, i));
            start = i + 1;
        }
    }

    return out;
}

const PROPS = 'label|hint|title|help|description|heading|confirm|placeholder|ariaLabel|backLabel|empty';
const QUOTED = String.raw`'(?:[^'\\\n]|\\.)*'|"(?:[^"\\\n]|\\.)*"`;

function fromJs(src, add) {
    for (const m of src.matchAll(/(?<![\w$.])(t|tn|tx|tServer)\(/g)) {
        const a = args(src, m.index + m[0].length - 1, false);
        for (const n of m[1] === 'tn' ? [1, 2] : [0]) {
            const text = a[n] !== undefined ? literal(a[n], false) : null;
            if (text !== null) {
                add(text);
            }
        }
    }
    for (const m of src.matchAll(new RegExp(String.raw`(?<![\w$])(?:${PROPS})\??:\s*(${QUOTED}|\`[^\`$\\]*\`)\s*(?=[,}\n])`, 'g'))) {
        const text = literal(m[1], false);
        if (text !== null) {
            add(text);
        }
    }
}

function fromPhp(src, add) {
    const take = (raw) => {
        const text = literal(raw, true);
        if (text !== null) {
            add(text);
        }
    };
    for (const m of src.matchAll(/(?<![\w$>:])(__|Lang::t)\(|->addError\(|dispatch\('notify',/g)) {
        const open = m[0].startsWith('dispatch') ? m.index + m[0].indexOf('(') : m.index + m[0].length - 1;
        const a = args(src, open, true);
        if (m[0].startsWith('dispatch')) {
            const message = a.find((x) => /^\s*message:/.test(x));
            if (message) {
                take(message.replace(/^\s*message:/, ''));
            }
        } else if (m[0].includes('addError')) {
            if (a[1] !== undefined) {
                take(a[1]);
            }
        } else if (a[0] !== undefined) {
            take(a[0]);
        }
    }
    for (const m of src.matchAll(new RegExp(String.raw`\$tabs\['[\w-]+'\]\s*=\s*(${QUOTED})\s*;`, 'g'))) {
        take(m[1]);
    }
    for (const m of src.matchAll(new RegExp(String.raw`'(?:${PROPS})'\s*=>\s*(${QUOTED})\s*(?=[,\]\n])`, 'g'))) {
        take(m[1]);
    }
    const groups = src.indexOf('const TAB_GROUPS = [');
    if (groups >= 0) {
        const block = src.slice(groups, src.indexOf('];', groups));
        for (const m of block.matchAll(/'([^'\\]+)'\s*=>\s*\[/g)) {
            add(m[1]);
        }
    }
}

const texts = new Set();
const add = (text) => {
    if (/\p{L}/u.test(text) && text.trim() === text && text.length <= 600) {
        texts.add(text);
    }
};
for (const file of files(join(root, 'resources/js'), ['.ts', '.tsx'])) {
    if (!relative(root, file).includes('components/ui/')) {
        fromJs(readFileSync(file, 'utf8'), add);
    }
}
for (const dir of ['src', 'packages/connectors/src']) {
    for (const file of files(join(root, dir), ['.php'])) {
        fromPhp(readFileSync(file, 'utf8'), add);
    }
}

const langPhp = readFileSync(join(root, 'src/Support/Lang.php'), 'utf8');
const localesBlock = langPhp.slice(langPhp.indexOf('LOCALES = ['), langPhp.indexOf('];', langPhp.indexOf('LOCALES = [')));
const locales = [...localesBlock.matchAll(/'([a-z]{2,3}(?:-[A-Za-z]{2,4})?)'\s*=>/g)].map((m) => m[1]).filter((code) => code !== 'en');

const argv = process.argv.slice(2);
const check = argv.includes('--check');
const asked = argv.includes('--all') ? locales : argv.filter((a) => !a.startsWith('--'));
for (const code of asked) {
    if (!locales.includes(code)) {
        console.error(`"${code}" is not a language of the panel (src/Support/Lang.php): ${locales.join(', ')}`);
        process.exit(2);
    }
}
const existing = existsSync(langDir) ? readdirSync(langDir).filter((f) => f.endsWith('.json')).map((f) => f.slice(0, -5)) : [];
const sorted = [...texts].sort((a, b) => a.localeCompare(b, 'en'));

console.log(`${sorted.length} texts in the pages and the screens.`);
let lacking = 0;
for (const code of [...new Set([...existing, ...asked])].sort()) {
    const path = join(langDir, `${code}.json`);
    const old = existsSync(path) ? JSON.parse(readFileSync(path, 'utf8')) : {};
    const catalog = {};
    for (const text of sorted) {
        catalog[text] = typeof old[text] === 'string' ? old[text] : '';
    }
    // A translation is kept even when its text was not found: a screen may still send it.
    for (const [text, value] of Object.entries(old)) {
        if (!(text in catalog) && typeof value === 'string' && value !== '') {
            catalog[text] = value;
        }
    }
    const translated = Object.values(catalog).filter((v) => v !== '').length;
    const missing = sorted.filter((text) => !(text in old)).length;
    lacking += missing;
    console.log(`  ${code}: ${translated} of ${sorted.length} translated${missing ? `, ${missing} new` : ''}`);
    if (asked.includes(code)) {
        mkdirSync(langDir, { recursive: true });
        writeFileSync(path, JSON.stringify(catalog, null, 4) + '\n');
    }
}
if (!existing.length && !asked.length) {
    console.log('No catalog yet: `npm run lang -- it` writes resources/lang/it.json with every text to translate.');
}
if (check && lacking) {
    console.error(`${lacking} texts are not in a catalog: run npm run lang -- <code>.`);
    process.exit(1);
}
