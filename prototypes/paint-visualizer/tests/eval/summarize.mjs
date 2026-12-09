// Summarise an evaluation run: one row per method.
//   node tests/eval/summarize.mjs ../results/eval/metrics-all.json [--cases]
// Columns: mean IoU, how many walls reach IoU >= 0.8 ("good") and
// >= 0.6 ("usable"), the worst wall, mean leak (1 - precision), mean
// miss (1 - recall), mean boundary F-score, and timings.
import { readFileSync } from 'node:fs';

const [file, flag] = process.argv.slice(2);
const rows = JSON.parse(readFileSync(file, 'utf8'));
const byMethod = new Map();
for (const r of rows) {
    if (r.error) { byMethod.set(r.method, { error: r.error }); continue; }
    if (!byMethod.has(r.method)) byMethod.set(r.method, { walls: [], enc: [], parse: [], dec: [], cases: [] });
    const m = byMethod.get(r.method);
    r.walls.forEach(w => m.walls.push({ ...w, n: r.n }));
    m.enc.push(r.encodeMs); m.parse.push(r.parseMs); m.dec.push(r.decodeMs);
    m.cases.push(r);
}
const mean = a => a.reduce((s, v) => s + v, 0) / Math.max(1, a.length);
const pct = v => (v * 100).toFixed(1).padStart(5);
const out = [];
out.push('| Method | Mean IoU | Good (≥0.8) | Usable (≥0.6) | Worst | Leak | Miss | Edge F | Encode | Parse | Decode/wall |');
out.push('|---|---|---|---|---|---|---|---|---|---|---|');
for (const [name, m] of byMethod) {
    if (m.error) { out.push(`| ${name} | error: ${m.error} |||||||||`); continue; }
    const w = m.walls, iou = w.map(x => x.iou);
    const worst = w.reduce((a, b) => (b.iou < a.iou ? b : a));
    out.push(`| ${name} | ${mean(iou).toFixed(3)} | ${iou.filter(v => v >= 0.8).length}/${w.length} | ${iou.filter(v => v >= 0.6).length}/${w.length} | ${worst.iou.toFixed(2)} (#${worst.n}) | ${pct(mean(w.map(x => 1 - x.precision)))}% | ${pct(mean(w.map(x => 1 - x.recall)))}% | ${mean(w.map(x => x.bf)).toFixed(3)} | ${Math.round(mean(m.enc))} ms | ${Math.round(mean(m.parse))} ms | ${Math.round(mean(m.dec) / Math.max(1, mean(m.cases.map(c => c.walls.length))))} ms |`);
}
console.log(out.join('\n'));
if (flag === '--cases') {
    const names = [...byMethod.keys()].filter(k => !byMethod.get(k).error);
    console.log('\n| # | Case | ' + names.join(' | ') + ' |');
    console.log('|---|---|' + names.map(() => '---').join('|') + '|');
    const cases = byMethod.get(names[0]).cases;
    for (const c of cases) {
        const cells = names.map(n => {
            const r = byMethod.get(n).cases.find(x => x.n === c.n);
            return r ? r.walls.map(w => w.iou.toFixed(2)).join(' / ') : '-';
        });
        console.log(`| ${c.n} | ${c.label} | ${cells.join(' | ')} |`);
    }
}
