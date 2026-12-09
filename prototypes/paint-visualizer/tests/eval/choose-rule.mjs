// Choose how to pick among the segmenter's three outlines, and which
// clean-up variant to run, from the grid data (tests/eval/run-eval.html
// gridData). Prints, per pipeline variant, the mean IoU of each rule.
//
// Learned rules are scored with leave-one-out: for each wall, weights
// are fitted on the other walls and applied to it, so the number shown
// is what the rule achieves on a wall it has not seen.
//
//   node tests/eval/choose-rule.mjs ../results/eval/grid-sam21t.json
import { readFileSync } from 'node:fs';

const rows = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const VARIANTS = Object.keys(rows[0].cands[0].variants);
const mean = a => a.reduce((s, v) => s + v, 0) / a.length;

// Candidates any rule may choose: same limits as the engine.
const eligible = r => {
    const ok = r.cands.filter(c => c.size >= 0.003 && c.size <= 0.9);
    const real = ok.filter(c => c.size >= 0.01);
    return real.length ? real : ok;
};
const surf = c => c.surface ?? 1;

function sizeRule(r) {   // the engine's current rule, applied to these features
    const pool = eligible(r).slice();
    const onSurface = pool.filter(c => surf(c) >= 0.5);
    const p = (onSurface.length ? onSurface : pool).sort((a, b) => b.size - a.size);
    const [a, b] = p;
    return b && b.size >= 0.3 * a.size && b.purity >= 0.5 ? b : a;
}

// Features for a learned score. Size enters as its rank among the
// candidates (0 = smallest) to stay comparable across photos.
function feats(r, c) {
    const pool = eligible(r), ranks = pool.slice().sort((a, b) => a.size - b.size);
    return [c.score, c.purity, surf(c), ranks.indexOf(c) / Math.max(1, pool.length - 1)];
}
const WEIGHTS = [];
for (const a of [-1, 0, 1, 2]) for (const b of [-1, 0, 1, 2, 3]) for (const c of [-1, 0, 1, 2, 3]) for (const d of [-1, -0.5, 0, 0.5, 1])
    WEIGHTS.push([a, b, c, d]);
const pickBy = (r, w) => {
    let best = null, bv = -Infinity;
    for (const c of eligible(r)) { const f = feats(r, c), v = f.reduce((s, x, i) => s + x * w[i], 0); if (v > bv) { bv = v; best = c; } }
    return best;
};
const iouOf = (c, v) => (c ? c.variants[v] : 0);

const lines = [];
lines.push(`${rows.length} walls · oracle (best outline, best variant per wall): ${mean(rows.map(r => Math.max(...r.cands.flatMap(c => Object.values(c.variants))))).toFixed(3)}`);
lines.push('');
lines.push('| Variant (filter/grow) | Oracle pick | Size rule (current) | Max model score | Max purity×surface | Learned (leave-one-out) |');
lines.push('|---|---|---|---|---|---|');
let bestOverall = null;
for (const v of VARIANTS) {
    const oracle = mean(rows.map(r => Math.max(...eligible(r).map(c => c.variants[v]), 0)));
    const size = mean(rows.map(r => iouOf(sizeRule(r), v)));
    const score = mean(rows.map(r => iouOf(eligible(r).sort((a, b) => b.score - a.score)[0], v)));
    const ps = mean(rows.map(r => iouOf(eligible(r).sort((a, b) => b.purity * surf(b) - a.purity * surf(a))[0], v)));
    // Leave-one-out: fit weights on all walls but one.
    const loo = mean(rows.map((held, h) => {
        const train = rows.filter((_, i) => i !== h);
        let bw = WEIGHTS[0], bs = -1;
        for (const w of WEIGHTS) { const s = mean(train.map(r => iouOf(pickBy(r, w), v))); if (s > bs) { bs = s; bw = w; } }
        return iouOf(pickBy(held, bw), v);
    }));
    lines.push(`| ${v} | ${oracle.toFixed(3)} | ${size.toFixed(3)} | ${score.toFixed(3)} | ${ps.toFixed(3)} | ${loo.toFixed(3)} |`);
    for (const [name, val] of [['size rule', size], ['learned', loo]]) if (!bestOverall || val > bestOverall.val) bestOverall = { v, name, val };
}
// Weights fitted on all walls, for the best variant (what would ship).
let bw = WEIGHTS[0], bs = -1;
for (const w of WEIGHTS) { const s = mean(rows.map(r => iouOf(pickBy(r, w), bestOverall.v))); if (s > bs) { bs = s; bw = w; } }
lines.push('');
lines.push(`Best: ${bestOverall.name} with ${bestOverall.v} → ${bestOverall.val.toFixed(3)} (leave-one-out where learned).`);
lines.push(`Weights fitted on all walls for ${bestOverall.v} [score, purity, surface, size rank]: ${JSON.stringify(bw)} → ${bs.toFixed(3)} (in-sample)`);
console.log(lines.join('\n'));
