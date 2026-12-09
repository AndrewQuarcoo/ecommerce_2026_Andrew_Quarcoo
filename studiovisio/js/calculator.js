/* ============================================================
   calculator.js — the paint calculator page (views/calculator.php).
   Each room is a colour in a paint and finish; rooms sharing all three
   are bought together, so their litres combine before tins are chosen.
   ============================================================
   AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
   */
import { DATA, paintById, colourByCode, wallArea, tinPlan, describeTins, cedi, addPlanToCart } from './pricing.js';

const $ = id => document.getElementById(id);
let mode = 'room';
let rooms = [];
let nextId = 1;
const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

function newRoom() {
    const n = nextId++;
    return { id: n, name: (mode === 'room' ? 'Room ' : 'Wall ') + n, l: 4, w: 3.5, h: 2.7, doors: 1, windows: 1, ceiling: false,
             coats: 2, paint: DATA.paints[0]?.id, finish: DATA.finishes[0]?.name, colour: 'SV-001', custom: '#5b8fa8' };
}

function area(r) {
    if (mode === 'wall') return wallArea(r.w, r.h, r.doors, r.windows);
    const walls = wallArea(2 * (r.l + r.w), r.h, r.doors, r.windows);
    return walls + (r.ceiling ? r.l * r.w : 0);
}
const litres = r => { const p = paintById(r.paint); return p ? area(r) * r.coats / p.coverage : 0; };

const colourOptions = sel => {
    const groups = {};
    DATA.colours.forEach(c => (groups[c.collection] ??= []).push(c));
    return Object.entries(groups).map(([g, list]) => `<optgroup label="${esc(g)}">${list.map(c =>
        `<option value="${esc(c.code)}" ${c.code === sel ? 'selected' : ''}>${esc(c.name)} · ${esc(c.code)}</option>`).join('')}</optgroup>`).join('')
        + `<option value="custom" ${sel === 'custom' ? 'selected' : ''}>Custom match…</option>`;
};

function render() {
    $('rooms').innerHTML = rooms.map(r => {
        const p = paintById(r.paint);
        const hex = r.colour === 'custom' ? r.custom : colourByCode(r.colour)?.hex;
        const num = (k, label, step = 0.1, min = 0) => `<div class="field"><label>${label}</label><input type="number" data-k="${k}" step="${step}" min="${min}" value="${r[k]}"></div>`;
        return `<div class="room-card" data-id="${r.id}">
            <div class="room-head"><input type="text" data-k="name" value="${esc(r.name)}" aria-label="Name">
                ${rooms.length > 1 ? `<button class="btn btn-sm btn-ghost" data-del="${r.id}" type="button">Remove</button>` : ''}</div>
            <div class="room-grid">
                ${mode === 'room' ? num('l', 'Length (m)') : ''}${num('w', mode === 'room' ? 'Width (m)' : 'Wall width (m)')}${num('h', 'Height (m)')}
                ${num('doors', 'Doors', 1)}${num('windows', 'Windows', 1)}${num('coats', 'Coats', 1, 1)}
            </div>
            <div class="room-grid" style="margin-top:10px;grid-template-columns:2fr 1fr 2fr">
                <div class="field"><label>Paint</label><select data-k="paint">${DATA.paints.map(x => `<option value="${x.id}" ${x.id === r.paint ? 'selected' : ''}>${esc(x.name)}</option>`).join('')}</select></div>
                <div class="field"><label>Finish</label><select data-k="finish" ${p?.tintable ? '' : 'disabled'}>${DATA.finishes.map(f => `<option ${f.name === r.finish ? 'selected' : ''}>${esc(f.name)}</option>`).join('')}</select></div>
                <div class="field"><label>Colour <span class="dot" style="background:${p?.tintable ? hex : '#ffffff'};width:14px;height:14px;margin:0 0 0 4px"></span></label>
                    <select data-k="colour" ${p?.tintable ? '' : 'disabled'}>${colourOptions(r.colour)}</select>
                    ${r.colour === 'custom' && p?.tintable ? `<input type="color" data-k="custom" value="${r.custom}" style="margin-top:6px">` : ''}</div>
            </div>
            ${mode === 'room' ? `<label class="check small" style="margin-top:8px"><input type="checkbox" data-k="ceiling" ${r.ceiling ? 'checked' : ''}> Paint the ceiling in the same paint</label>` : ''}
            <div class="room-out">${area(r).toFixed(1)} m² × ${r.coats} coat${r.coats > 1 ? 's' : ''} ÷ ${p?.coverage ?? '–'} m²/L = <strong>${litres(r).toFixed(1)} L</strong></div>
        </div>`;
    }).join('');
    summary();
}

// Rooms with the same paint, finish and colour are bought together.
function groups() {
    const g = {};
    rooms.forEach(r => {
        const p = paintById(r.paint);
        if (!p || litres(r) <= 0) return;
        const colour = p.tintable ? r.colour : '';
        const finish = p.tintable ? r.finish : '';
        const key = [p.id, finish, colour === 'custom' ? r.custom : colour].join('|');
        g[key] ??= { paint: p, finish, colour, custom: r.custom, litres: 0, rooms: [] };
        g[key].litres += litres(r);
        g[key].rooms.push(r.name);
    });
    return Object.values(g).map(x => ({ ...x, plan: tinPlan(x.paint, x.finish, x.litres) }));
}

function summary() {
    const gs = groups();
    const testers = $('testers').checked ? [...new Set(gs.filter(x => x.paint.tintable).map(x => x.colour === 'custom' ? x.custom : x.colour))] : [];
    const testerCost = DATA.tester ? testers.length * DATA.tester.price : 0;
    const total = gs.reduce((s, x) => s + x.plan.cost, 0) + testerCost;
    $('to-cart').disabled = !gs.length;
    if (!gs.length) { $('summary').innerHTML = '<p class="muted small">Enter a room to see what you need.</p>'; return; }
    $('summary').innerHTML = gs.map(x => {
        const c = x.colour === 'custom' ? { name: 'Custom match', hex: x.custom } : colourByCode(x.colour);
        return `<div class="order-row"><span>${x.paint.tintable ? `<span class="dot" style="background:${c.hex};width:14px;height:14px"></span>${esc(c.name)} · ` : ''}${esc(x.paint.name)}${x.finish ? ` (${esc(x.finish)})` : ''}<br>
            <span class="small muted">${x.litres.toFixed(1)} L → ${describeTins(x.plan)} · ${esc(x.rooms.join(', '))}</span></span><span>${cedi(x.plan.cost)}</span></div>`;
    }).join('') + (testers.length ? `<div class="order-row"><span>Testers × ${testers.length}</span><span>${cedi(testerCost)}</span></div>` : '')
      + `<div class="order-row total"><span>Total</span><span>${cedi(total)}</span></div>`;
}

$('rooms').addEventListener('input', e => {
    const card = e.target.closest('.room-card'), k = e.target.dataset.k;
    if (!card || !k) return;
    const r = rooms.find(x => x.id === +card.dataset.id);
    if (k === 'name' || k === 'finish' || k === 'colour' || k === 'custom') r[k] = e.target.value;
    else if (k === 'paint') r.paint = +e.target.value;
    else if (k === 'ceiling') r.ceiling = e.target.checked;
    else r[k] = Math.max(k === 'coats' ? 1 : 0, Math.min(k === 'coats' ? 5 : 500, parseFloat(e.target.value) || 0));
    // Re-render on choices that change the card itself; plain numbers only
    // need the totals (re-rendering would steal the input's focus).
    if (['paint', 'colour', 'ceiling'].includes(k)) render();
    else { card.querySelector('.room-out').innerHTML = `${area(r).toFixed(1)} m² × ${r.coats} coat${r.coats > 1 ? 's' : ''} ÷ ${paintById(r.paint).coverage} m²/L = <strong>${litres(r).toFixed(1)} L</strong>`; summary(); }
});
$('rooms').addEventListener('click', e => {
    const del = e.target.closest('[data-del]');
    if (del) { rooms = rooms.filter(r => r.id !== +del.dataset.del); render(); }
});
$('add-room').addEventListener('click', () => { if (rooms.length < 30) { rooms.push(newRoom()); render(); } });
$('testers').addEventListener('change', summary);
document.querySelectorAll('input[name=mode]').forEach(m => m.addEventListener('change', () => { mode = m.value; render(); }));

$('to-cart').addEventListener('click', async () => {
    const gs = groups();
    const items = gs.map(x => ({ product_id: x.paint.id, finish: x.finish, litres: +x.litres.toFixed(2),
        ...(x.colour === 'custom' ? { custom_hex: x.custom } : { colour_code: x.colour }) }));
    const testers = $('testers').checked ? [...new Map(gs.filter(x => x.paint.tintable).map(x => x.colour === 'custom'
        ? [x.custom, { custom_hex: x.custom }] : [x.colour, { colour_code: x.colour }])).values()] : [];
    const btn = $('to-cart');
    btn.disabled = true; btn.textContent = 'Adding…';
    const res = await addPlanToCart(items, testers);
    btn.disabled = false; btn.textContent = 'Add all to cart';
    if (!res.ok) { $('calc-error').textContent = res.error; return; }
    window.location = res.cart;
});

rooms.push(newRoom());
render();
