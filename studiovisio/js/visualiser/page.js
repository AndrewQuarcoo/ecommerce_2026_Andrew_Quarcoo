/* ================================================================
   page.js — the visualiser page (views/visualiser.php).

   Ported from the prototype (prototypes/paint-visualizer/index.html):
   the same engine, models and tools, now priced from the shop's own
   catalogue and connected to the cart.

   State
     scene   the photo and per-pixel data (see engine.prepareScene)
     walls   { id, colour, finish, paint, w, h, doors, windows, coats, points }
     looks   cached soft-edge mattes and shading, rebuilt when the
             painted pixels or a finish change (not on a colour change)
   ================================================================
   AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
   */
import * as E from './engine.js';
import { Models, applyClicks, chooseSegmenter } from './models.js';
import { DATA, paintById, wallArea, tinPlan, describeTins, cedi, addPlanToCart } from '../pricing.js';

const cv = document.getElementById('cv');
const ctx = cv.getContext('2d', { willReadFrequently: true });
const $ = id => document.getElementById(id);
const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const ALL = DATA.colours;
const byCode = code => ALL.find(c => c.code === code);
const PAINTS = DATA.paints.filter(p => p.tintable);
const defaultPaint = (surface = 'interior') => (PAINTS.find(p => p.surface === surface) ?? PAINTS[0])?.id;
const FINISHES = DATA.finishes.map(f => f.name);

let scene = null, original = null, painted = null;
let walls = [], activeId = null, nextId = 1;
let colour = byCode(new URLSearchParams(location.search).get('colour') ?? '') ?? byCode('SV-402') ?? ALL[0];
let looks = null, looksDirty = true;
const history = [];

/* ── AI models (in a worker) ─────────────────────────────────── */
const status = { el: $('status'), text: $('status-text'), bar: $('bar') };
function setStatus(text, state = '') { status.text.textContent = text; status.el.className = 'ai-status ' + state; }
const downloads = new Map();
const models = new Models(p => {
    downloads.set(p.file, p);
    let loaded = 0, total = 0;
    for (const d of downloads.values()) { loaded += d.status === 'done' ? d.total || d.loaded : d.loaded; total += d.total || 0; }
    status.bar.style.display = total ? 'block' : 'none';
    status.bar.firstElementChild.style.width = total ? (100 * loaded / total).toFixed(1) + '%' : '0';
    setStatus(`Downloading the AI (first visit only): ${(loaded / 1e6).toFixed(1)} of ${(total / 1e6).toFixed(1)} MB`, 'busy');
});
let modelReady = null, analysed = null;

function loadModels() {
    if (modelReady) return modelReady;
    setStatus('Loading the AI…', 'busy');
    downloads.clear();
    modelReady = chooseSegmenter($('model').value).then(segmenter => models.load({ segmenter, semantic: true })).then(info => {
        status.bar.style.display = 'none';
        setStatus(`AI ready · ${info.segmenter === 'slimsam' ? 'SlimSAM' : 'EdgeTAM'} on ${info.device === 'webgpu' ? 'the graphics card' : `the CPU (${info.threads} thread${info.threads > 1 ? 's' : ''})`}`, 'ready');
        return info;
    }).catch(err => {
        modelReady = null;
        setStatus('The AI could not load on this device. The Fill, Brush and Eraser tools still work.', '');
        throw err;
    });
    return modelReady;
}
$('model').addEventListener('change', () => { modelReady = null; analysed = null; if (scene) analyse(); });

// The segmenter's embedding (makes clicks instant) and the scene parse
// (what is wall, window, floor...).
function analyse() {
    if (analysed) return analysed;
    const photoAtStart = original;
    analysed = loadModels().then(async () => {
        setStatus('Analysing your photo…', 'busy');
        const t0 = performance.now();
        const enc = await models.encode(original, true);
        if (photoAtStart !== original) return analyse();
        if (enc.parse) scene.semantic = E.prepareSemantic(enc.parse.logits, enc.parse.C, enc.parse.h, enc.parse.w, scene.W, scene.H);
        setStatus(`Photo analysed in ${((performance.now() - t0) / 1000).toFixed(1)} s · click a wall`, 'ready');
        $('find').disabled = false;
        return true;
    }).catch(err => { console.error(err); analysed = null; $('find').disabled = true; throw err; });
    return analysed;
}

/* ── Photo ───────────────────────────────────────────────────── */
function setImage(source, outside = false) {
    const s = Math.min(1, 1100 / source.width);
    cv.width = Math.round(source.width * s);
    cv.height = Math.round(source.height * s);
    ctx.drawImage(source, 0, 0, cv.width, cv.height);
    original = ctx.getImageData(0, 0, cv.width, cv.height);
    painted = ctx.createImageData(cv.width, cv.height);
    scene = E.prepareScene(original.data, cv.width, cv.height);
    history.length = 0; $('undo').disabled = true;
    walls = []; nextId = 1; addWall(outside ? defaultPaint('exterior') : undefined);
    analysed = null; $('find').disabled = true;
    looksDirty = true; render();
    analyse().catch(() => {});
}

const SAMPLES = {
    'accra-house': { file: 'accra-house.jpg', outside: true, credit: 'House in Accra 2 by Fquasie, CC BY-SA 4.0', url: 'https://commons.wikimedia.org/wiki/File:House_in_Accra_2.jpg' },
    'accra-two-storey': { file: 'accra-two-storey.jpg', outside: true, credit: 'Two Storey House in Accra 2 by Gkbediako, CC BY-SA 4.0', url: 'https://commons.wikimedia.org/wiki/File:Two_Storey_House_in_Accra_2.jpg' },
    'blue-room': { file: 'blue-room.jpg', credit: 'The Blue Room by Rosmarie Voegtli, CC BY 2.0', url: 'https://commons.wikimedia.org/wiki/File:The_Blue_Room_-_Flickr_-_Rosmarie_Voegtli.jpg' },
    'kitchen': { file: 'kitchen.jpg', credit: 'Kitchen in New Orleans 2002 by Bart Everson, CC BY 2.0', url: 'https://commons.wikimedia.org/wiki/File:Kitchen_in_New_Orleans_2002.jpg' },
};
function loadSample(key) {
    const s = SAMPLES[key], img = new Image();
    img.onload = () => {
        setImage(img, s.outside);
        $('credit').innerHTML = `Sample photo: <a href="${s.url}" target="_blank" rel="noopener">${esc(s.credit)}</a>`;
    };
    img.src = new URL('../../images/samples/' + s.file, import.meta.url);
}
$('sample').addEventListener('change', e => { if (e.target.value) loadSample(e.target.value); e.target.value = ''; });
$('photo').addEventListener('change', e => {
    const file = e.target.files[0];
    if (!file) return;
    const img = new Image();
    img.onload = () => { setImage(img); URL.revokeObjectURL(img.src); $('credit').textContent = ''; };
    img.onerror = () => showHint('That file could not be opened as a photo. Try a JPG or PNG.', 4000);
    img.src = URL.createObjectURL(file);
    e.target.value = '';
});

/* ── Rendering ───────────────────────────────────────────────── */
function render(fast = false) {
    if (!scene) return;
    if (fast || looksDirty || !looks) {
        const ids = walls.map(w => w.id);
        const mattes = fast
            ? { alpha: Float32Array.from(scene.mask, v => (v ? 1 : 0)), owner: scene.mask }
            : E.computeMattes(scene, ids);
        looks = { mattes, shading: E.computeShading(scene, walls, mattes.owner) };
        looksDirty = fast;
    }
    E.renderPaint(scene, walls, looks.mattes, looks.shading, painted.data);
    draw();
}
function draw() {
    if (!painted) return;
    ctx.putImageData(painted, 0, 0);
    const beforeW = Math.round(cv.width * $('compare').value / 100);
    if (beforeW > 0) {
        ctx.putImageData(original, 0, 0, 0, 0, beforeW, cv.height);
        if (beforeW < cv.width) { ctx.fillStyle = '#fff'; ctx.fillRect(beforeW - 1, 0, 3, cv.height); }
    }
}
$('compare').addEventListener('input', draw);
const changed = () => { looksDirty = true; render(); renderWalls(); };

/* ── Undo ────────────────────────────────────────────────────── */
function snapshot() {
    history.push({ mask: scene.mask.slice(), aiOwner: scene.aiOwner.slice(), points: walls.map(w => [w.id, w.points.slice()]) });
    if (history.length > 25) history.shift();
    $('undo').disabled = false;
}
$('undo').addEventListener('click', () => {
    const s = history.pop();
    if (!s) return;
    scene.mask.set(s.mask); scene.aiOwner.set(s.aiOwner);
    walls.forEach(w => { const e = s.points.find(([id]) => id === w.id); w.points = e ? e[1] : []; });
    $('undo').disabled = !history.length;
    changed();
});

/* ── Tools ───────────────────────────────────────────────────── */
let tool = 'ai';
document.querySelectorAll('[data-tool]').forEach(b => b.addEventListener('click', () => {
    tool = b.dataset.tool;
    document.querySelectorAll('[data-tool]').forEach(x => x.classList.toggle('active', x === b));
    $('tol-wrap').style.display = tool === 'fill' || tool === 'ai' ? '' : 'none';
    $('size-wrap').style.display = tool === 'brush' || tool === 'erase' ? '' : 'none';
}));

function canvasPoint(e) {
    const r = cv.getBoundingClientRect();
    return { x: Math.min(cv.width - 1, Math.max(0, Math.floor((e.clientX - r.left) / r.width * cv.width))), y: Math.min(cv.height - 1, Math.max(0, Math.floor((e.clientY - r.top) / r.height * cv.height))) };
}

let aiBusy = false;
async function aiClick(pt, negative) {
    const w = walls.find(w => w.id === activeId);
    if (negative && !w.points.some(p => p.label)) { showHint('Click the wall first, then Shift-click what isn’t wall.', 3000); return; }
    aiBusy = true;
    try {
        if (!(await analyse().catch(() => false))) { showHint('The AI is not available. Use Fill instead.', 3500); return; }
        snapshot();
        w.points.push({ x: pt.x, y: pt.y, label: negative ? 0 : 1 });
        const r = await applyClicks(scene, models, w.id, w.points, { tol: +$('tol').value });
        if (!r.count) showHint(negative ? 'Nothing of this wall there to remove.' : 'Nothing selected there. Try clicking nearer the middle of the wall.', 3000);
        changed();
    } catch (err) {
        console.error(err);
        history.pop();
        showHint('Something went wrong with the AI. Fill still works.', 3500);
    } finally { aiBusy = false; }
}

let painting = false, last = null, frame = null;
cv.addEventListener('contextmenu', e => { if (tool === 'ai') e.preventDefault(); });
cv.addEventListener('pointerdown', e => {
    if (!scene) return;
    if (!activeId) addWall();
    const pt = canvasPoint(e);
    if (tool === 'ai') { if (!aiBusy) aiClick(pt, e.shiftKey || e.button === 2); return; }
    snapshot();
    if (tool === 'fill') {
        const n = E.floodFill(scene, pt.x, pt.y, activeId, +$('tol').value);
        if (n < 400) showHint('That area is very small. Try a higher Edge setting, or use AI select.', 3500);
        changed();
        return;
    }
    painting = true; last = pt;
    cv.setPointerCapture(e.pointerId);
    E.brush(scene, pt.x, pt.y, +$('size').value, tool === 'brush' ? activeId : 0, activeId);
    render(true);
});
cv.addEventListener('pointermove', e => {
    if (!painting) return;
    const pt = canvasPoint(e), r = +$('size').value;
    const steps = Math.max(1, Math.ceil(Math.hypot(pt.x - last.x, pt.y - last.y) / 4));
    for (let k = 1; k <= steps; k++) E.brush(scene, Math.round(last.x + (pt.x - last.x) * k / steps), Math.round(last.y + (pt.y - last.y) * k / steps), r, tool === 'brush' ? activeId : 0, activeId);
    last = pt;
    if (!frame) frame = requestAnimationFrame(() => { frame = null; render(true); });
});
const endStroke = () => { if (!painting) return; painting = false; changed(); };
cv.addEventListener('pointerup', endStroke);
cv.addEventListener('pointercancel', endStroke);

/* ── Find my walls ───────────────────────────────────────────── */
// The scene parser finds each sizeable wall in a room; each gets an AI
// outline from a point deep inside it and a starting colour. Rooms only:
// outdoors the parser calls the whole house, roof included, "building".
const STARTERS = ['SV-402', 'SV-204', 'SV-303', 'SV-202', 'SV-404', 'SV-301'];
$('find').addEventListener('click', async () => {
    if (aiBusy || !(await analyse().catch(() => false))) return;
    if (!E.wallSeeds(scene).length) { showHint('No walls recognised in this photo. Click a wall with AI select instead.', 4000); return; }
    if (!E.wallSeeds(scene, { max: 1, labels: [0] }).length) {
        showHint('This looks like an outside photo: tap the wall you want to paint (Find my walls works on rooms).', 5000);
        return;
    }
    aiBusy = true;
    snapshot();
    try {
        let k = 0;
        const minPaint = scene.W * scene.H * 0.02;
        for (let round = 0; round < 4; round++) {
            const [s] = E.wallSeeds(scene, { max: 1, labels: [0], minShare: round ? 0.05 : 0.03 });
            if (!s) break;
            let w = walls.find(w => !w.points.length && !hasPaint(w.id));
            if (!w) { if (walls.length >= 8) break; w = addWall(); }
            w.colour = byCode(STARTERS[k++ % STARTERS.length]) ?? colour;
            w.points = [{ x: s.x, y: s.y, label: 1 }];
            await applyClicks(scene, models, w.id, w.points, { tol: +$('tol').value, onlyClicked: true });
            const size = scene.mask.reduce((c, v) => c + (v === w.id), 0);
            if (size < minPaint || E.solidity(scene, w.id) < 0.85) {
                for (let i = 0; i < scene.mask.length; i++) if (scene.mask[i] === w.id) { scene.mask[i] = 0; scene.aiOwner[i] = 0; }
                w.points = [];
                break;
            }
            activeId = w.id;
        }
        const found = walls.filter(w => hasPaint(w.id));
        showHint(found.length ? `Found ${found.length} wall${found.length > 1 ? 's' : ''}. Click a wall card to change its colour.` : 'No walls could be outlined. Click a wall with AI select instead.', 4000);
        const first = found[0];
        if (first) { activeId = first.id; colour = first.colour; }
    } finally { aiBusy = false; changed(); renderPicked(); renderCollections(); }
});
const hasPaint = id => scene.mask.includes(id);

/* ── Hints ───────────────────────────────────────────────────── */
let hintTimer;
function showHint(text, ms) {
    const el = $('hint');
    clearTimeout(hintTimer);
    el.textContent = text;
    el.style.display = text ? 'block' : 'none';
    if (ms) hintTimer = setTimeout(() => (el.style.display = 'none'), ms);
}

$('download').addEventListener('click', () => {
    if (!scene) return;
    const a = document.createElement('a');
    a.download = 'studio-visio-walls.png';
    a.href = cv.toDataURL('image/png');
    a.click();
});

/* ── Colours ─────────────────────────────────────────────────── */
function renderPicked() {
    $('picked').innerHTML = `<div class="chip" style="background:${colour.hex}"></div><div><strong>${esc(colour.name)}</strong><span>${colour.custom ? 'Custom match' : esc(colour.code)} · ${colour.hex.toUpperCase()}</span></div>`;
}
function renderCollections() {
    const q = $('search').value.trim().toLowerCase();
    const groups = {};
    ALL.forEach(c => (groups[c.collection] ??= []).push(c));
    $('collections').innerHTML = Object.entries(groups).map(([title, list]) => {
        const shown = list.filter(c => !q || c.code.toLowerCase().includes(q) || c.name.toLowerCase().includes(q));
        if (!shown.length) return '';
        return `<div class="vis-collection"><h3>${esc(title)}</h3><div class="swatches">${shown.map(c =>
            `<button type="button" class="swatch ${c.code === colour.code ? 'on' : ''}" style="background:${c.hex}" title="${esc(c.name)} · ${esc(c.code)}" aria-label="${esc(c.name)}" data-code="${esc(c.code)}"></button>`).join('')}</div></div>`;
    }).join('') || '<p class="vis-note">No colours match.</p>';
    $('collections').querySelectorAll('.swatch').forEach(b => b.addEventListener('click', () => pickColour(byCode(b.dataset.code))));
}
// Repaints the active wall at once (only the colour changed, so no
// re-matting), so swatches can be flicked through.
function pickColour(c) {
    colour = c;
    renderPicked(); renderCollections();
    const w = walls.find(w => w.id === activeId);
    if (w) { w.colour = c; render(); renderWalls(); }
}
$('search').addEventListener('input', renderCollections);
$('use-custom').addEventListener('click', () => {
    const hex = $('custom').value.toLowerCase();
    pickColour({ code: 'CUSTOM-' + hex.slice(1).toUpperCase(), name: 'Custom match', hex, custom: true });
});

/* ── Walls and quantities ────────────────────────────────────── */
function addWall(paint) {
    const prev = walls.find(w => w.id === activeId);
    const w = { id: nextId++, colour, finish: FINISHES[0], paint: paint ?? prev?.paint ?? defaultPaint(), w: 4, h: 2.7, doors: 0, windows: 0, coats: 2, points: [] };
    walls.push(w);
    activeId = w.id;
    renderWalls();
    return w;
}
$('add-wall').addEventListener('click', () => {
    if (walls.length >= 8) { showHint('Up to 8 walls.', 2500); return; }
    addWall();
    showHint('New wall added. Pick a colour and click the wall.', 3000);
});

const litresFor = w => { const p = paintById(w.paint); return p ? wallArea(w.w, w.h, w.doors, w.windows) * w.coats / p.coverage : 0; };

function renderWalls() {
    const el = $('walls');
    el.innerHTML = walls.map((w, idx) => {
        const p = paintById(w.paint), litres = litresFor(w), plan = p ? tinPlan(p, w.finish, litres) : null;
        return `<div class="wall ${w.id === activeId ? 'on' : ''}" data-id="${w.id}">
            <div class="wall-head"><div class="chip" style="background:${w.colour.hex}"></div>
                <div><strong>Wall ${idx + 1}</strong><br><span>${esc(w.colour.name)}${w.colour.custom ? ' ' + w.colour.hex.toUpperCase() : ' · ' + esc(w.colour.code)}${scene && hasPaint(w.id) ? '' : ' · not painted yet'}</span></div>
                ${walls.length > 1 ? `<button class="btn btn-sm x" data-del="${w.id}" type="button" title="Remove wall" aria-label="Remove wall">✕</button>` : ''}</div>
            <div class="wall-body">
                <div class="grid2">
                    <div class="full"><label>Paint</label><select data-k="paint">${PAINTS.map(x => `<option value="${x.id}" ${x.id === w.paint ? 'selected' : ''}>${esc(x.name)}</option>`).join('')}</select></div>
                    <div><label>Width (m)</label><input type="number" step="0.1" min="0" data-k="w" value="${w.w}"></div>
                    <div><label>Height (m)</label><input type="number" step="0.1" min="0" data-k="h" value="${w.h}"></div>
                    <div><label>Doors</label><input type="number" min="0" data-k="doors" value="${w.doors}"></div>
                    <div><label>Windows</label><input type="number" min="0" data-k="windows" value="${w.windows}"></div>
                    <div><label>Coats</label><input type="number" min="1" max="5" data-k="coats" value="${w.coats}"></div>
                    <div><label>Finish</label><select data-k="finish">${FINISHES.map(f => `<option ${f === w.finish ? 'selected' : ''}>${esc(f)}</option>`).join('')}</select></div>
                </div>
                ${p ? `<div class="calc">${wallArea(w.w, w.h, w.doors, w.windows).toFixed(1)} m² × ${w.coats} coats ÷ ${p.coverage} m²/L = <b>${litres.toFixed(1)} L</b><br>
                    Buy: <b>${describeTins(plan)}</b> · ${cedi(plan.cost)}</div>` : ''}
            </div></div>`;
    }).join('');
    el.querySelectorAll('.wall').forEach(card => card.addEventListener('click', e => {
        if (e.target.closest('input,select,button')) return;
        activeId = +card.dataset.id;
        colour = walls.find(w => w.id === activeId).colour;
        renderPicked(); renderCollections(); renderWalls();
    }));
    el.querySelectorAll('[data-k]').forEach(inp => inp.addEventListener('change', () => {
        const w = walls.find(w => w.id === +inp.closest('.wall').dataset.id), k = inp.dataset.k;
        if (k === 'finish') { w.finish = inp.value; looksDirty = true; render(); }   // finishes look different
        else if (k === 'paint') w.paint = +inp.value;
        else w[k] = Math.max(k === 'coats' ? 1 : 0, Math.min(k === 'coats' ? 5 : 200, parseFloat(inp.value) || 0));
        renderWalls();
    }));
    el.querySelectorAll('[data-del]').forEach(b => b.addEventListener('click', () => {
        const id = +b.dataset.del;
        if (scene) {
            snapshot();
            for (let i = 0; i < scene.mask.length; i++) if (scene.mask[i] === id) { scene.mask[i] = 0; scene.aiOwner[i] = 0; }
        }
        walls = walls.filter(w => w.id !== id);
        if (activeId === id) activeId = walls[0].id;
        changed();
    }));
    renderOrder();
}

// Painted walls grouped by what is bought: same paint, finish and colour
// combine, so their litres share tins.
function orderGroups() {
    const g = {};
    walls.filter(w => scene && hasPaint(w.id) && litresFor(w) > 0).forEach(w => {
        const key = [w.paint, w.finish, w.colour.hex, w.colour.code].join('|');
        g[key] ??= { paint: paintById(w.paint), finish: w.finish, colour: w.colour, litres: 0 };
        g[key].litres += litresFor(w);
    });
    return Object.values(g).map(x => ({ ...x, plan: tinPlan(x.paint, x.finish, x.litres) }));
}
const testerColours = gs => [...new Map(gs.map(x => [x.colour.custom ? x.colour.hex : x.colour.code, x.colour])).values()];

function renderOrder() {
    const gs = orderGroups(), el = $('order');
    $('to-cart').disabled = !gs.length;
    if (!gs.length) { el.innerHTML = '<p class="vis-note">Paint a wall to see what you need.</p>'; return; }
    const testers = $('testers').checked && DATA.tester ? testerColours(gs).length : 0;
    const total = gs.reduce((s, x) => s + x.plan.cost, 0) + testers * (DATA.tester?.price ?? 0);
    el.innerHTML = gs.map(x => `<div class="order-row"><span><span class="dot" style="background:${x.colour.hex};width:14px;height:14px"></span>${esc(x.colour.name)} · ${esc(x.paint.name)} (${esc(x.finish)})<br><span class="vis-note">${x.litres.toFixed(1)} L → ${describeTins(x.plan)}</span></span><span>${cedi(x.plan.cost)}</span></div>`).join('')
        + (testers ? `<div class="order-row"><span>Testers × ${testers}</span><span>${cedi(testers * DATA.tester.price)}</span></div>` : '')
        + `<div class="order-row total"><span>Total</span><span>${cedi(total)}</span></div>`;
}
$('testers').addEventListener('change', renderOrder);

// The server works the tins out again from the litres; nothing priced
// here is trusted.
$('to-cart').addEventListener('click', async () => {
    const gs = orderGroups();
    const ref = c => (c.custom ? { custom_hex: c.hex } : { colour_code: c.code });
    const items = gs.map(x => ({ product_id: x.paint.id, finish: x.finish, litres: +x.litres.toFixed(2), ...ref(x.colour) }));
    const testers = $('testers').checked ? testerColours(gs).map(ref) : [];
    const btn = $('to-cart');
    btn.disabled = true; btn.textContent = 'Adding…';
    $('cart-error').textContent = '';
    const res = await addPlanToCart(items, testers);
    btn.disabled = false; btn.textContent = 'Add to cart';
    if (!res.ok) { $('cart-error').textContent = res.error; return; }
    $('go-cart').hidden = false;
    showHint('Added to your cart. Keep painting, or view your cart to check out.', 4000);
});

renderPicked();
renderCollections();
loadSample('blue-room');

// For automated tests: read-only access to the live state.
window.visualiser = { get scene() { return scene; }, get walls() { return walls; }, models, analyse, setImage, aiClick: (x, y, neg) => aiClick({ x, y }, neg) };
