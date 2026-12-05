// Fails the build when the JavaScript the browser must download first grows past the budget.
// Run after `npm run build`.
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { join } from 'node:path';

const BUDGET_KB = 250; // gzip, entry script and everything it imports up front
const buildDir = 'public/build';
const manifest = JSON.parse(readFileSync(join(buildDir, 'manifest.json'), 'utf8'));

const entry = Object.values(manifest).find((chunk) => chunk.isEntry);
if (!entry) {
    console.error('No entry chunk found in the build manifest.');
    process.exit(1);
}

const seen = new Set();
const collect = (chunk) => {
    if (seen.has(chunk.file)) return;
    seen.add(chunk.file);
    (chunk.imports ?? []).forEach((key) => collect(manifest[key]));
};
collect(entry);

let total = 0;
for (const file of seen) {
    total += gzipSync(readFileSync(join(buildDir, file))).length;
}

const totalKb = (total / 1024).toFixed(1);
console.warn(`Initial JavaScript: ${totalKb} KB gzip (budget ${BUDGET_KB} KB)`);

if (total > BUDGET_KB * 1024) {
    console.error('The initial bundle is over budget. Load module code lazily or remove a dependency.');
    process.exit(1);
}
