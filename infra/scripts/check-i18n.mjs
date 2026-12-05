#!/usr/bin/env node
/*
 * Checks the screen's translations (resources/js/i18n/locales):
 *
 * 1. Every key the code uses as a literal — $t('a.b'), t('a.b'), $te('a.b'), title: 'a.b' in
 *    route meta — exists in English.
 * 2. Tamil and Hindi have exactly the same keys as English, and use the same {placeholders}.
 *
 * Keys built at run time (`home.memberTypes.${type}`) are checked by their fixed prefix.
 * Run: node infra/scripts/check-i18n.mjs
 */
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { pathToFileURL } from 'node:url';

const root = new URL('../../', import.meta.url).pathname;
const localesDir = join(root, 'resources/js/i18n/locales');
const sourceDir = join(root, 'resources/js');

const load = async (code) => (await import(pathToFileURL(join(localesDir, `${code}.js`)).href)).default;

function flatten(object, prefix = '', out = {}) {
    for (const [key, value] of Object.entries(object)) {
        const path = prefix ? `${prefix}.${key}` : key;
        if (value && typeof value === 'object') flatten(value, path, out);
        else out[path] = String(value);
    }
    return out;
}

const placeholders = (text) => [...text.matchAll(/\{(\w+)\}/g)].map((m) => m[1]).sort().join(',');

function files(dir) {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) return name === 'locales' ? [] : files(path);
        return /\.(vue|js)$/.test(name) ? [path] : [];
    });
}

const problems = [];
const en = flatten(await load('en'));
const enKeys = new Set(Object.keys(en));
const prefixes = new Set([...enKeys].flatMap((k) => k.split('.').map((_, i, parts) => parts.slice(0, i + 1).join('.'))));

// 1. Keys used in code.
const literal = /(?:\$t|\bt|\$te|\$tc)\(\s*'([a-zA-Z][\w.]*)'|(?:\$t|\bt|\$te)\(\s*`([a-zA-Z][\w.]*)\$\{|\btitle:\s*'([a-z][\w]*\.[\w.]+)'/g;
for (const file of files(sourceDir)) {
    const text = readFileSync(file, 'utf8');
    for (const match of text.matchAll(literal)) {
        const [, full, dynamic, routeTitle] = match;
        const key = full ?? routeTitle;
        if (key && !enKeys.has(key) && !(match[0].startsWith('$te') && prefixes.has(key))) {
            problems.push(`${relative(root, file)}: "${key}" is not in en.js`);
        }
        if (dynamic && !prefixes.has(dynamic.replace(/\.$/, ''))) {
            problems.push(`${relative(root, file)}: no keys start with "${dynamic}"`);
        }
    }
}

// 2. Parity of the other languages with English.
for (const code of ['ta', 'hi']) {
    const other = flatten(await load(code));
    for (const key of enKeys) {
        if (!(key in other)) problems.push(`${code}.js: "${key}" is missing`);
        else if (placeholders(other[key]) !== placeholders(en[key])) problems.push(`${code}.js: "${key}" has different {placeholders} from English`);
    }
    for (const key of Object.keys(other)) {
        if (!enKeys.has(key)) problems.push(`${code}.js: "${key}" is not in English`);
    }
}

if (problems.length) {
    console.error(`Translation check failed (${problems.length}):\n  ${[...new Set(problems)].join('\n  ')}`);
    process.exit(1);
}
console.log(`Translations OK: ${enKeys.size} keys in en, ta and hi.`);
