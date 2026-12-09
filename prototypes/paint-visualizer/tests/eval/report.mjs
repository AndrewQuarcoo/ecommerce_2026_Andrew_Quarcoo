// Build results/index.html: the before/after report for the paint
// visualiser's wall selection, straight from the evaluation metrics.
//   node tests/eval/report.mjs
// Reads ../results/eval/metrics-v6.json (v5 baseline and model comparison)
// and metrics-final.json (shipping configurations); links the panels the
// evaluation saved (results/eval/<method>-NN.jpg).
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const here = p => fileURLToPath(new URL(p, import.meta.url));
const load = f => JSON.parse(readFileSync(here('../../../results/eval/' + f), 'utf8'));
// The final run supersedes the v6 run for any method it repeats.
const final = load('metrics-final.json'), finalMethods = new Set(final.map(r => r.method));
const all = [...load('metrics-v6.json').filter(r => !finalMethods.has(r.method)), ...final];
const by = m => all.filter(r => r.method === m);
const mean = a => a.reduce((s, v) => s + v, 0) / Math.max(1, a.length);

function stats(method) {
    const rows = by(method), w = rows.flatMap(r => r.walls);
    return {
        iou: mean(w.map(x => x.iou)), good: w.filter(x => x.iou >= 0.8).length, usable: w.filter(x => x.iou >= 0.6).length, n: w.length,
        leak: mean(w.map(x => 1 - x.precision)), miss: mean(w.map(x => 1 - x.recall)), bf: mean(w.map(x => x.bf)),
        enc: mean(rows.map(r => r.encodeMs)), parse: mean(rows.map(r => r.parseMs)), device: rows[0]?.device,
    };
}
const ROWS = [
    ['v5-slimsam', 'v5 (previous version)', 'SlimSAM, CPU, no scene parser'],
    ['slimsam', 'v6 · graphics card (WebGPU)', 'SlimSAM + scene parser + tuned clean-up'],
    ['edgetam-cpu', 'v6 · CPU only', 'EdgeTAM + scene parser + tuned clean-up'],
    ['sam21t', 'Tried: SAM 2.1 tiny', 'bigger, not better'],
    ['edgetam', 'Tried: EdgeTAM on GPU', 'less accurate than on CPU'],
    ['slimsam+refine', 'Tried: self-prompting', 'rejected: re-adds roofs'],
];
const pct = v => (v * 100).toFixed(1) + '%';
const cls = v => (v >= 0.8 ? 'ok' : v >= 0.6 ? 'warn' : 'bad');
const v5 = by('v5-slimsam'), v6 = by('slimsam');
const caseRows = v6.map(r => {
    const old = v5.find(o => o.n === r.n);
    const cell = x => x.walls.map(w => `<span class="${cls(w.iou)}">${w.iou.toFixed(2)}</span>`).join(' / ');
    return `<tr><td>${r.n}</td><td>${r.label}</td><td>${old ? cell(old) : '–'}</td><td>${cell(r)}</td></tr>`;
}).join('\n');
const nn = n => String(n).padStart(2, '0');
const gallery = v6.map(r => `
<div class="case"><h3>${r.n}. ${r.label}</h3>
  <div class="tag">v5</div><img loading="lazy" src="eval/v5-slimsam-${nn(r.n)}.jpg" alt="">
  <div class="tag">v6</div><img loading="lazy" src="eval/slimsam-${nn(r.n)}.jpg" alt="">
</div>`).join('');

const html = `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Paint Visualiser Test Results</title>
<style>
:root { --bg: #f6efe4; --ink: #2b1d16; --muted: #7a6a5d; --line: #e4d8c6; --ok: #2f7a3e; --warn: #b7791f; --bad: #b42318; }
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: var(--ink); font: 15px/1.5 system-ui, sans-serif; }
main { max-width: 1300px; margin: 0 auto; padding: 24px 16px 60px; }
h1 { font-family: Georgia, serif; margin: 0 0 6px; } h2 { font-family: Georgia, serif; margin: 32px 0 10px; }
p { max-width: 85ch; } .muted { color: var(--muted); }
table { border-collapse: collapse; width: 100%; background: #fff; border: 1px solid var(--line); margin: 10px 0 24px; font-size: 14px; }
th, td { text-align: left; padding: 7px 10px; border-top: 1px solid var(--line); vertical-align: top; }
th { background: #fbf6ee; border-top: 0; }
tr.ship td { background: #f1f8f2; font-weight: 600; }
.ok { color: var(--ok); font-weight: 700; } .warn { color: var(--warn); font-weight: 700; } .bad { color: var(--bad); font-weight: 700; }
.case { background: #fff; border: 1px solid var(--line); border-radius: 10px; padding: 12px; margin-bottom: 16px; }
.case h3 { margin: 0 0 6px; font-size: 15px; } .case img { width: 100%; display: block; border-radius: 6px; }
.tag { font-size: 12px; color: var(--muted); text-transform: uppercase; letter-spacing: .05em; margin: 8px 0 3px; }
.wrap { overflow-x: auto; }
</style>
</head>
<body>
<main>
<h1>Paint visualiser: wall selection test results</h1>
<p class="muted">15 openly licensed photos (credits: <code>test-images/SOURCES.md</code>), 21 walls, each selected with the clicks a customer would make, then scored against reference wall outlines (<code>paint-visualizer/tests/ground-truth</code>). IoU = overlap with the true wall (1 = perfect); leak = paint outside the wall; miss = wall left unpainted; edge F = how closely the edge follows the true edge. Method and reproduction: <code>paint-visualizer/README.md</code>.</p>

<h2>Summary</h2>
<div class="wrap"><table>
<tr><th>Version</th><th>Setup</th><th>Mean IoU</th><th>Good walls (≥ 0.8)</th><th>Usable (≥ 0.6)</th><th>Leak</th><th>Miss</th><th>Edge F</th><th>Photo analysis</th></tr>
${ROWS.map(([m, name, setup]) => { const s = stats(m); if (!s.n) return ''; return `<tr class="${m === 'slimsam' || m === 'edgetam-cpu' ? 'ship' : ''}"><td>${name}</td><td>${setup}</td><td>${s.iou.toFixed(3)}</td><td>${s.good} / ${s.n}</td><td>${s.usable} / ${s.n}</td><td>${pct(s.leak)}</td><td>${pct(s.miss)}</td><td>${s.bf.toFixed(3)}</td><td>${(s.enc / 1000).toFixed(1)} s + ${(s.parse / 1000).toFixed(1)} s parse (${s.device === 'webgpu' ? 'GPU' : 'CPU'})</td></tr>`; }).join('\n')}
</table></div>
<p class="muted">Timings on an Apple M-series laptop in Chrome; browser timings vary by about ±30% run to run. Highlighted rows ship: the page picks SlimSAM when the device has WebGPU, EdgeTAM otherwise.</p>

<h2>Per case (IoU, one click per wall; cases 16–17 add one Shift-click on the roof)</h2>
<div class="wrap"><table>
<tr><th>#</th><th>Photo</th><th>v5</th><th>v6</th></tr>
${caseRows}
</table></div>

<h2>Side by side</h2>
<p class="muted">Each image: what was selected (left, tinted) and the painted result (right).</p>
${gallery}
</main>
</body>
</html>
`;
writeFileSync(here('../../../results/index.html'), html);
console.log('wrote results/index.html');
