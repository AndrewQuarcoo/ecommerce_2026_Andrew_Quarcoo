// AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
// parity.mjs — the browser and the server must price paint identically.
//   node tests/parity.mjs
// The visualiser and calculator show prices from engine.js's tinsFor; the
// cart charges from core/pricing.php's tins_for. 500 random cases (tin
// prices, finishes, litres) go through both and must agree on the tins
// and the cost.
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { tinsFor } from '../js/visualiser/engine.js';

const PHP = process.env.PHP || '/Applications/XAMPP/xamppfiles/bin/php';
const here = p => fileURLToPath(new URL(p, import.meta.url));
let seed = 7;
const rand = () => ((seed = (seed * 1103515245 + 12345) % 2 ** 31) / 2 ** 31);

const cases = [];
for (let i = 0; i < 500; i++) {
    const base = 60 + Math.round(rand() * 80);
    const sizes = [{ id: 1, l: 1, p: base }, { id: 2, l: 4, p: Math.round(base * (3.2 + rand() * 0.8)) },
                   { id: 3, l: 20, p: Math.round(base * (14 + rand() * 4)) }].filter(() => rand() > 0.15);
    if (!sizes.length) sizes.push({ id: 2, l: 4, p: 300 });
    const mult = [1, 1.15, 1.3][Math.floor(rand() * 3)];
    const litres = Math.round(rand() * 6000) / 100;
    cases.push({ sizes: sizes.map(s => ({ ...s, p: Math.round(s.p * mult * 100) / 100 })), litres });
}

const php = `<?php require '${here('../core/pricing.php')}';
$cases = json_decode(stream_get_contents(STDIN), true); $out = [];
foreach ($cases as $c) { $t = array_map(fn($s) => ['size_id' => $s['id'], 'litres' => $s['l'], 'price' => $s['p']], $c['sizes']);
  $r = tins_for($c['litres'], $t); $out[] = ['cost' => $r['cost'], 'litres' => $r['litres'], 'tins' => (object) $r['tins']]; }
echo json_encode($out);`;
const server = JSON.parse(execFileSync(PHP, ['-r', php.replace('<?php', '')], { input: JSON.stringify(cases) }));

let bad = 0;
cases.forEach((c, i) => {
    const js = tinsFor(c.litres, '', c.sizes.map(s => ({ l: s.l, p: s.p })));
    const jsTins = Object.fromEntries(c.sizes.filter(s => js.tins[s.l + ' L']).map(s => [s.id, js.tins[s.l + ' L']]));
    const s = server[i];
    const same = Math.abs(js.cost - s.cost) < 0.005 && js.litres === s.litres
        && JSON.stringify(Object.entries(jsTins).sort()) === JSON.stringify(Object.entries(s.tins).map(([k, v]) => [k, v]).sort());
    if (!same && bad++ < 5) console.log('MISMATCH', JSON.stringify(c), 'js', JSON.stringify(js), 'php', JSON.stringify(s));
});
console.log(`${cases.length - bad} of ${cases.length} cases agree`);
process.exit(bad ? 1 : 0);
