// Unit tests for the paint engine. Run from the paint-visualizer folder:
//   node --test tests/unit
// Each test builds small synthetic images whose correct answer is known.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as E from '../../js/engine.js';

/* ── helpers ── */

// A W×H RGBA image filled by fn(x, y) → [r, g, b].
function image(W, H, fn) {
    const d = new Uint8ClampedArray(W * H * 4);
    for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
        const [r, g, b] = fn(x, y), i = (y * W + x) * 4;
        d[i] = r; d[i + 1] = g; d[i + 2] = b; d[i + 3] = 255;
    }
    return d;
}
const count = a => a.reduce((s, v) => s + (v ? 1 : 0), 0);
const close = (a, b, eps, msg) => assert.ok(Math.abs(a - b) <= eps, `${msg}: ${a} vs ${b}`);

// Naive box blur for checking the fast one.
function naiveBlur(src, W, H, r) {
    const out = new Float32Array(W * H);
    for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
        let s = 0, c = 0;
        for (let yy = Math.max(0, y - r); yy <= Math.min(H - 1, y + r); yy++)
            for (let xx = Math.max(0, x - r); xx <= Math.min(W - 1, x + r); xx++) { s += src[yy * W + xx]; c++; }
        out[y * W + x] = s / c;
    }
    return out;
}

/* ── filters ── */

test('boxBlur matches a naive clamped-window blur', () => {
    const W = 23, H = 17, src = new Float32Array(W * H).map((_, i) => (i * 7919) % 101);
    for (const r of [1, 3, 8, 30]) {
        const fast = E.boxBlur(src, W, H, r), slow = naiveBlur(src, W, H, r);
        for (let i = 0; i < src.length; i++) close(fast[i], slow[i], 1e-3, `r=${r} i=${i}`);
    }
});

test('weighted boxBlur only averages weighted pixels', () => {
    const W = 10, H = 1, src = new Float32Array([1, 1, 1, 1, 1, 9, 9, 9, 9, 9]);
    const weight = new Float32Array([1, 1, 1, 1, 1, 0, 0, 0, 0, 0]);
    const out = E.boxBlur(src, W, H, 3, weight);
    // Pixels next to the 9s still read 1: the 9s carry no weight.
    for (let i = 0; i < 5; i++) close(out[i], 1, 1e-6, `i=${i}`);
});

test('guidedFilter keeps a mask edge where the guide has an edge', () => {
    const W = 40, H = 20, guide = new Float32Array(W * H), p = new Float32Array(W * H);
    for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
        guide[y * W + x] = x < 20 ? 0.8 : 0.2;   // a real edge at x = 20
        p[y * W + x] = x < 22 ? 1 : 0;           // mask edge two pixels off
    }
    const q = E.guidedFilter(guide, p, W, H, 4, 1e-4);
    // The matte snaps to the guide's edge: inside high, just past it low.
    assert.ok(q[10 * W + 15] > 0.9, 'inside stays wall');
    assert.ok(q[10 * W + 21] < 0.5, 'the mask overshoot past the real edge is pulled back');
    assert.ok(q[10 * W + 30] < 0.05, 'outside stays clear');
});

test('guidedFilter leaves a flat region untouched', () => {
    const W = 16, H = 16, guide = new Float32Array(W * H).fill(0.5), p = new Float32Array(W * H).fill(1);
    const q = E.guidedFilter(guide, p, W, H, 3, 1e-3);
    for (const v of q) close(v, 1, 1e-4, 'flat');
});

/* ── scene and colour ── */

test('prepareScene computes linear light and brightness', () => {
    const rgba = image(2, 1, x => (x ? [255, 255, 255] : [0, 0, 0]));
    const s = E.prepareScene(rgba, 2, 1);
    close(s.linL[0], 0, 1e-6, 'black'); close(s.linL[1], 1, 1e-6, 'white');
    close(s.gray[1], 1, 1e-6, 'white gray');
});

test('wallColour ignores a small blemish under the click', () => {
    const W = 60, H = 60;
    const rgba = image(W, H, (x, y) => (Math.abs(x - 30) < 2 && Math.abs(y - 30) < 2 ? [250, 250, 250] : [200, 100, 80]));
    const s = E.prepareScene(rgba, W, H);
    const ref = E.wallColour(s, [{ x: 30, y: 30 }]);
    close(ref.cr, 200 / 381, 0.01, 'red share is the wall, not the white blemish');
});

test('colourMatch accepts shadow, refuses a different hue and bright trim', () => {
    const W = 3, H = 1;
    const rgba = image(W, H, x => [[100, 50, 40], [200, 100, 80], [60, 90, 200]][x]);
    const s = E.prepareScene(rgba, W, H);
    const ref = { cr: 200 / 381, cg: 100 / 381, l: 380 / 3 };
    assert.ok(E.colourMatch(s, 0, ref), 'the same paint in shadow (half as bright)');
    assert.ok(!E.colourMatch(s, 2, ref), 'a blue pixel');
    const trim = image(1, 1, () => [255, 255, 255]), st = E.prepareScene(trim, 1, 1);
    assert.ok(!E.colourMatch(st, 0, { cr: 1 / 3, cg: 1 / 3, l: 150 }), 'white trim on a grey wall');
});

/* ── outline choice ── */

function sceneWithMasks(W, H, sizes, colour = [180, 180, 180]) {
    const s = E.prepareScene(image(W, H, () => colour), W, H), n = W * H;
    const masks = new Uint8Array(3 * n);
    sizes.forEach((share, k) => { for (let i = 0; i < Math.round(share * n); i++) masks[k * n + i] = 1; });
    return { s, masks, ref: E.wallColour(s, [{ x: 5, y: 5 }]) };
}

test('pickMask: skips a tiny outline (the clicked crack)', () => {
    const { s, masks, ref } = sceneWithMasks(50, 40, [0.627, 0.001, 0.001]);
    assert.equal(E.pickMask(s, masks, ref), 0);
});

test('pickMask: prefers the surface over the merged whole', () => {
    const { s, masks, ref } = sceneWithMasks(50, 40, [0.66, 0.32, 0.29]);
    assert.equal(E.pickMask(s, masks, ref), 1);
});

test('pickMask: keeps the biggest when the next is only a fragment', () => {
    const { s, masks, ref } = sceneWithMasks(50, 40, [0.5, 0.105, 0.02]);
    assert.equal(E.pickMask(s, masks, ref), 0);
});

test('pickMask: ignores an outline covering nearly the whole photo', () => {
    const { s, masks, ref } = sceneWithMasks(50, 40, [0.95, 0.4, 0.05]);
    assert.equal(E.pickMask(s, masks, ref), 1);
});

test('pickMask: with a scene parse, drops outlines that are mostly not wall', () => {
    const W = 50, H = 40, n = W * H;
    const { s, masks, ref } = sceneWithMasks(W, H, [0.6, 0.4, 0.05]);
    // Parser: only the first 30% of pixels are wall, the rest is roof.
    const group = { wall: new Float32Array(n), fence: new Float32Array(n), ceiling: new Float32Array(n) };
    for (let i = 0; i < n * 0.3; i++) group.wall[i] = 0.95;
    s.semantic = { label: new Uint8Array(n), conf: new Float32Array(n), group };
    // Outline 1 (40%) is 75% wall, outline 0 (60%) only 50%; both pass the
    // 0.5 bar, then the merge rule picks the surface.
    assert.equal(E.pickMask(s, masks, ref, 'wall'), 1);
});

/* ── clean-up ── */

test('closeGaps fills a pinhole but not a window-sized gap', () => {
    const W = 200, H = 200, n = W * H, s = { W, H };
    const sel = new Uint8Array(n).fill(1), outline = new Uint8Array(n).fill(1), excl = new Uint8Array(n);
    sel[100 * W + 100] = 0;                                         // pinhole
    for (let y = 20; y < 60; y++) for (let x = 20; x < 60; x++) sel[y * W + x] = 0;  // 40 px window
    E.closeGaps(s, sel, outline, excl);
    assert.equal(sel[100 * W + 100], 1, 'pinhole filled');
    assert.equal(sel[40 * W + 40], 0, 'window stays out');
});

test('keepConnected drops a small detached piece but keeps clicked ones', () => {
    const W = 50, H = 50, s = { W, H }, sel = new Uint8Array(W * H);
    for (let y = 0; y < 30; y++) for (let x = 0; x < 30; x++) sel[y * W + x] = 1;   // wall
    for (let y = 40; y < 43; y++) for (let x = 40; x < 43; x++) sel[y * W + x] = 1; // stray
    for (let y = 45; y < 47; y++) for (let x = 0; x < 2; x++) sel[y * W + x] = 1;   // clicked bit
    E.keepConnected(s, sel, [{ x: 0, y: 45 }]);
    assert.equal(sel[41 * W + 41], 0, 'stray removed');
    assert.equal(sel[45 * W + 0], 1, 'clicked piece kept');
    assert.equal(sel[10 * W + 10], 1, 'wall kept');
});

test('keepConnected drops a large but blotchy detached piece', () => {
    const W = 200, H = 100, s = { W, H };
    const build = () => {
        const sel = new Uint8Array(W * H);
        for (let y = 0; y < 100; y++) for (let x = 0; x < 90; x++) sel[y * W + x] = 1;           // wall
        // A third-filled stripy patch (every third row), joined into one
        // piece by a vertical spine: big, but not solid.
        for (let y = 10; y < 90; y += 3) for (let x = 110; x < 190; x++) sel[y * W + x] = 1;
        for (let y = 10; y < 90; y++) sel[y * W + 150] = 1;
        return sel;
    };
    const sel = build();
    E.keepConnected(s, sel, [{ x: 10, y: 10 }]);
    assert.equal(sel[40 * W + 150], 0, 'blotchy piece removed');
    assert.equal(sel[50 * W + 50], 1, 'wall kept');
    const off = build();
    E.keepConnected(s, off, [{ x: 10, y: 10 }], 0);
    assert.equal(off[40 * W + 150], 1, 'with the check off, the piece stays');
});

test('keepConnected onlyClicked keeps just the clicked piece', () => {
    const W = 100, H = 50, s = { W, H }, sel = new Uint8Array(W * H);
    for (let y = 0; y < 50; y++) for (let x = 0; x < 40; x++) sel[y * W + x] = 1;
    for (let y = 0; y < 50; y++) for (let x = 60; x < 100; x++) sel[y * W + x] = 1;   // solid, same size
    E.keepConnected(s, sel, [{ x: 10, y: 10 }], 0.6, true);
    assert.equal(sel[10 * W + 10], 1); assert.equal(sel[10 * W + 80], 0);
    // A seed on a refused pixel: the biggest piece stands in.
    const sel2 = new Uint8Array(W * H);
    for (let y = 0; y < 50; y++) for (let x = 0; x < 40; x++) sel2[y * W + x] = 1;
    for (let y = 0; y < 10; y++) for (let x = 60; x < 70; x++) sel2[y * W + x] = 1;
    E.keepConnected(s, sel2, [{ x: 50, y: 25 }], 0.6, true);
    assert.equal(sel2[10 * W + 10], 1); assert.equal(sel2[5 * W + 65], 0);
});

test('components labels separate pieces with sizes', () => {
    const W = 5, H = 1, bin = new Uint8Array([1, 1, 0, 1, 0]);
    const { comp, sizes } = E.components(bin, W, H);
    assert.equal(comp[0], comp[1]); assert.notEqual(comp[0], comp[3]);
    assert.deepEqual(sizes.slice(1).sort(), [1, 2]);
});

/* ── growth ── */

test('grow stops at a sharp edge and never enters excluded pixels', () => {
    const W = 40, H = 10;
    const rgba = image(W, H, x => (x < 25 ? [180, 180, 180] : [40, 40, 40]));
    const s = E.prepareScene(rgba, W, H);
    for (let y = 0; y < H; y++) for (let x = 0; x < 5; x++) s.mask[y * W + x] = 1;
    const excl = new Uint8Array(W * H);
    for (let y = 0; y < H; y++) excl[y * W + 15] = 1;              // a barrier column
    const ref = E.wallColour(s, [{ x: 2, y: 5 }]);
    E.grow(s, 1, 100, 12, excl, q => E.colourMatch(s, q, ref));
    assert.equal(s.mask[5 * W + 14], 1, 'grew up to the barrier');
    assert.equal(s.mask[5 * W + 15], 0, 'barrier respected');
    assert.equal(s.mask[5 * W + 30], 0, 'did not cross into the dark area');
});

test('growWall undoes a far growth that leaks too much', () => {
    // A small wall next to a huge area of the same colour (sky): the far
    // ring would triple the wall, so it is rolled back.
    const W = 300, H = 300;
    const s = E.prepareScene(image(W, H, () => [200, 200, 205]), W, H);
    for (let y = 140; y < 160; y++) for (let x = 140; x < 160; x++) s.mask[y * W + x] = 1;
    const ref = E.wallColour(s, [{ x: 150, y: 150 }]);
    const before = count(s.mask);
    E.growWall(s, 1, ref, null, new Uint8Array(W * H));
    const grownBy = count(s.mask) - before;
    assert.ok(grownBy < before, `only the thin edge ring is kept (grew ${grownBy} on ${before})`);
});

/* ── manual tools ── */

test('floodFill follows a light gradient but stops at a sharp edge and at other walls', () => {
    const W = 60, H = 20;
    // A wall darkening smoothly from left to right, then a dark frame.
    const s = E.prepareScene(image(W, H, x => (x < 40 ? [220 - x * 2, 200 - x * 2, 180 - x * 2] : [30, 30, 30])), W, H);
    for (let y = 0; y < H; y++) s.mask[y * W + 5] = 2;          // another wall's column
    const n = E.floodFill(s, 20, 10, 1);
    assert.ok(n > 0);
    assert.equal(s.mask[10 * W + 35], 1, 'followed the gradient');
    assert.equal(s.mask[10 * W + 50], 0, 'stopped at the frame');
    assert.equal(s.mask[10 * W + 5], 2, 'other wall untouched');
    assert.equal(s.mask[10 * W + 2], 0, 'did not pass through the other wall');
});

test('brush paints a disc and the eraser only removes the active wall', () => {
    const W = 20, H = 20, s = E.prepareScene(image(W, H, () => [100, 100, 100]), W, H);
    E.brush(s, 10, 10, 3, 1);
    assert.equal(s.mask[10 * W + 10], 1); assert.equal(s.mask[10 * W + 14], 0);
    s.mask[10 * W + 11] = 2;
    E.brush(s, 10, 10, 3, 0, 1);
    assert.equal(s.mask[10 * W + 10], 0, 'erased'); assert.equal(s.mask[10 * W + 11], 2, 'other wall kept');
});

/* ── selection end to end ── */

test('selectWall paints the clicked wall, not the window in it, and a negative click removes an object', () => {
    // 100×80 grey wall with a dark window (30..50 × 20..40) and a grey
    // roof strip of the same colour on top (rows 0..9) that the outline
    // includes; a negative click on the roof takes it out.
    const W = 100, H = 80, n = W * H;
    const s = E.prepareScene(image(W, H, (x, y) => (x >= 30 && x < 50 && y >= 20 && y < 40 ? [30, 40, 50] : [190, 190, 190])), W, H);
    // Outline: the left 85% of the photo (an outline of the whole photo
    // is refused by design: no single wall fills it).
    const masks = new Uint8Array(3 * n);
    for (let y = 0; y < H; y++) for (let x = 0; x < 85; x++) { masks[y * W + x] = 1; masks[n + y * W + x] = 1; }
    const neg = new Uint8Array(3 * n);
    for (let y = 0; y < 10; y++) for (let x = 0; x < W; x++) neg[y * W + x] = 1; // the roof
    const pts = [{ x: 80, y: 60, label: 1 }, { x: 50, y: 5, label: 0 }];
    const r = E.selectWall(s, 1, pts, masks, [neg]);
    assert.ok(r.count > 0);
    assert.equal(s.mask[30 * W + 40], 0, 'window not painted');
    assert.equal(s.mask[5 * W + 50], 0, 'roof removed by the negative click');
    assert.equal(s.mask[60 * W + 80], 1, 'wall painted');
});

test('selectWall replaces the wall’s previous AI pixels but keeps brushwork', () => {
    const W = 40, H = 40, n = W * H;
    const s = E.prepareScene(image(W, H, () => [150, 150, 150]), W, H);
    s.mask[0] = 1; s.aiOwner[0] = 1;   // earlier AI pixel
    s.mask[1] = 1;                     // brushed pixel (no AI owner)
    const masks = new Uint8Array(3 * n);
    for (let y = 20; y < 40; y++) for (let x = 0; x < W; x++) { masks[y * W + x] = 1; masks[n + y * W + x] = 1; }
    E.selectWall(s, 1, [{ x: 20, y: 30, label: 1 }], masks, []);
    assert.equal(s.mask[1], 1, 'brushwork kept');
});

/* ── scene parse ── */

test('prepareSemantic upsamples labels and group probabilities', () => {
    // 2 classes at 2×1: left pixel wall (class 0), right pixel sky (class 2).
    const C = 150, h = 1, w = 2, logits = new Float32Array(C * h * w).fill(-10);
    logits[0 * 2 + 0] = 10;   // wall at (0,0)
    logits[2 * 2 + 1] = 10;   // sky at (1,0)
    const sem = E.prepareSemantic(logits, C, h, w, 8, 2);
    assert.equal(sem.label[0], 0); assert.equal(sem.label[7], 2);
    assert.ok(sem.group.wall[0] > 0.99 && sem.group.wall[7] < 0.01);
    assert.equal(E.groupOf(25), 'wall', 'house counts as wall');
    assert.equal(E.groupOf(8), null, 'windowpane is not a surface');
});

test('clickedGroup reads the surface under the click', () => {
    const W = 20, H = 20, n = W * H;
    const s = E.prepareScene(image(W, H, () => [100, 100, 100]), W, H);
    const label = new Uint8Array(n).fill(32);   // fence everywhere
    s.semantic = { label, conf: new Float32Array(n).fill(0.9), group: {} };
    assert.equal(E.clickedGroup(s, [{ x: 10, y: 10 }]), 'fence');
    label.fill(8);                               // windowpane
    assert.equal(E.clickedGroup(s, [{ x: 10, y: 10 }]), null);
});

test('refinePoints suggests a positive click on missed wall and a negative one on a leaked object', () => {
    const W = 120, H = 60, n = W * H;
    // Grey wall everywhere except a dark window at 70..90 × 20..40.
    const s = E.prepareScene(image(W, H, (x, y) => (x >= 70 && x < 90 && y >= 20 && y < 40 ? [40, 50, 60] : [180, 180, 180])), W, H);
    const label = new Uint8Array(n), conf = new Float32Array(n).fill(0.95), wall = new Float32Array(n).fill(0.95);
    for (let y = 20; y < 40; y++) for (let x = 70; x < 90; x++) { label[y * W + x] = 8; wall[y * W + x] = 0.02; }   // windowpane
    s.semantic = { label, conf, group: { wall, fence: new Float32Array(n), ceiling: new Float32Array(n) } };
    // Selection: the left half of the wall plus the window (a leak).
    for (let y = 0; y < H; y++) for (let x = 0; x < 60; x++) s.mask[y * W + x] = 1;
    for (let y = 20; y < 40; y++) for (let x = 70; x < 90; x++) s.mask[y * W + x] = 1;
    const ref = E.wallColour(s, [{ x: 30, y: 30 }]);
    const pts = E.refinePoints(s, 1, ref, 'wall');
    const pos = pts.filter(p => p.label === 1), neg = pts.filter(p => p.label === 0);
    assert.ok(pos.length >= 1 && pos[0].x > 60, 'a positive click on the missed right part');
    assert.ok(neg.length === 1 && neg[0].x >= 70 && neg[0].x < 90 && neg[0].y >= 20 && neg[0].y < 40, 'a negative click inside the window');
    // Without a scene parse it suggests nothing.
    s.semantic = null;
    assert.deepEqual(E.refinePoints(s, 1, ref, 'wall'), []);
});

test('wallSeeds finds one point deep inside each wall region', () => {
    const W = 100, H = 50, n = W * H;
    const s = E.prepareScene(image(W, H, () => [100, 100, 100]), W, H);
    const label = new Uint8Array(n).fill(2);                     // sky
    for (let y = 10; y < 40; y++) for (let x = 5; x < 45; x++) label[y * W + x] = 0;   // wall A
    for (let y = 10; y < 40; y++) for (let x = 55; x < 95; x++) label[y * W + x] = 1;  // building B
    s.semantic = { label, conf: new Float32Array(n).fill(0.9), group: {} };
    const seeds = E.wallSeeds(s);
    assert.equal(seeds.length, 2);
    for (const p of seeds) assert.ok(p.y > 18 && p.y < 32, 'seed is in the middle rows');
    // Once wall A is painted, only B is offered.
    for (let y = 10; y < 40; y++) for (let x = 5; x < 45; x++) s.mask[y * W + x] = 1;
    const next = E.wallSeeds(s);
    assert.equal(next.length, 1);
    assert.ok(next[0].x >= 55, 'the remaining wall');
});

test('solidity: a solid wall scores near 1, a speckled patch well below', () => {
    const W = 200, H = 200, s = E.prepareScene(image(W, H, () => [100, 100, 100]), W, H);
    for (let y = 20; y < 180; y++) for (let x = 20; x < 180; x++) s.mask[y * W + x] = 1;
    assert.ok(E.solidity(s, 1) > 0.95);
    for (let y = 20; y < 180; y++) for (let x = 20; x < 180; x++) if ((x * 7 + y * 13) % 3) s.mask[y * W + x] = 0;
    assert.ok(E.solidity(s, 1) < 0.5);
    assert.equal(E.solidity(s, 9), 0, 'no paint');
});

/* ── painting ── */

test('shading keeps the light: a shadowed half renders darker, flat light renders the swatch', () => {
    const W = 60, H = 20, n = W * H;
    const s = E.prepareScene(image(W, H, x => (x < 30 ? [200, 200, 200] : [100, 100, 100])), W, H);
    s.mask.fill(1);
    const walls = [{ id: 1, colour: { hex: '#8fb8c9' }, finish: 'Matt' }];
    const owner = new Uint8Array(n).fill(1);
    const { shade } = E.computeShading(s, walls, owner);
    assert.ok(shade[10 * W + 5] > shade[10 * W + 55] * 1.5, 'lit side brighter than shadow side');
    // A uniformly lit wall renders exactly the swatch colour.
    const s2 = E.prepareScene(image(10, 10, () => [150, 150, 150]), 10, 10);
    s2.mask.fill(1);
    const sh2 = E.computeShading(s2, walls, new Uint8Array(100).fill(1));
    const out = new Uint8ClampedArray(400);
    E.renderPaint(s2, walls, { alpha: new Float32Array(100).fill(1), owner: new Uint8Array(100).fill(1) }, sh2, out);
    assert.deepEqual([out[0], out[1], out[2]], E.hexRgb('#8fb8c9'));
});

test('gloss keeps highlights that matt does not', () => {
    const W = 30, H = 30, n = W * H;
    const s = E.prepareScene(image(W, H, (x, y) => (Math.hypot(x - 15, y - 15) < 3 ? [255, 255, 255] : [120, 120, 120])), W, H);
    s.mask.fill(1);
    const owner = new Uint8Array(n).fill(1);
    const matt = E.computeShading(s, [{ id: 1, colour: { hex: '#2f5d7c' }, finish: 'Matt' }], owner);
    const gloss = E.computeShading(s, [{ id: 1, colour: { hex: '#2f5d7c' }, finish: 'Gloss' }], owner);
    const c = 15 * W + 15;
    assert.equal(matt.spec[c], 0); assert.ok(gloss.spec[c] > 0.1, 'gloss reflects the highlight');
});

test('renderPaint blends soft edges and leaves unpainted pixels untouched', () => {
    const s = E.prepareScene(image(3, 1, () => [10, 20, 30]), 3, 1);
    const walls = [{ id: 1, colour: { hex: '#ffffff' }, finish: 'Matt' }];
    const mattes = { alpha: new Float32Array([1, 0.5, 0]), owner: new Uint8Array([1, 1, 0]) };
    const out = new Uint8ClampedArray(12);
    E.renderPaint(s, walls, mattes, { shade: new Float32Array([1, 1, 0]), spec: new Float32Array(3) }, out);
    assert.deepEqual([out[0], out[1], out[2]], [255, 255, 255]);
    assert.ok(out[4] > 120 && out[4] < 140, 'half-covered pixel is half way');
    assert.deepEqual([out[8], out[9], out[10]], [10, 20, 30]);
});

test('computeMattes snaps a mask edge to the photo edge', () => {
    const W = 60, H = 30;
    const s = E.prepareScene(image(W, H, x => (x < 30 ? [200, 200, 200] : [40, 40, 40])), W, H);
    // A 2 px overshoot, typical of an upscaled segmenter mask. (With the
    // overshoot as wide as the filter window, no matte could tell.)
    for (let y = 0; y < H; y++) for (let x = 0; x < 32; x++) s.mask[y * W + x] = 1;
    const { alpha } = E.computeMattes(s, [1], 4, 1e-4);
    assert.ok(alpha[15 * W + 10] === 1, 'inside solid');
    assert.ok(alpha[15 * W + 31] < 0.5, 'overshoot onto the dark object is pulled back');
});

/* ── quantities ── */

test('tinsFor finds the cheapest mix', () => {
    assert.deepEqual(E.tinsFor(2.1).tins, { '1 L': 3 });                    // 255 beats a 300 4 L tin
    assert.deepEqual(E.tinsFor(3.5).tins, { '4 L': 1 });                    // 300 beats 4 × 85
    assert.deepEqual(E.tinsFor(22).tins, { '20 L': 1, '1 L': 2 });
    assert.equal(E.tinsFor(0).cost, 0);
    close(E.tinsFor(1, 'Gloss').cost, 85 * 1.3, 1e-9, 'gloss price');
});

test('litresFor subtracts doors and windows', () => {
    close(E.wallArea({ w: 5.2, h: 2.7, windows: 1 }), 14.04 - 1.5, 1e-9, 'area');
    close(E.litresFor({ w: 5.2, h: 2.7, windows: 1, coats: 2 }), (14.04 - 1.5) * 2 / 12, 1e-9, 'litres');
});

/* ── evaluation maths ── */

test('scoreMasks: IoU, precision and recall, ignoring 255', () => {
    const ref = new Uint8Array([1, 1, 1, 0, 0, 255]), pred = new Uint8Array([1, 1, 0, 1, 0, 1]);
    const [r] = E.scoreMasks(pred, ref, 1);
    close(r.iou, 2 / 4, 1e-9, 'iou'); close(r.precision, 2 / 3, 1e-9, 'precision'); close(r.recall, 2 / 3, 1e-9, 'recall');
});

test('boundaryF is 1 for identical masks and drops when edges move', () => {
    const W = 40, H = 40, ref = new Uint8Array(W * H);
    for (let y = 10; y < 30; y++) for (let x = 10; x < 30; x++) ref[y * W + x] = 1;
    close(E.boundaryF(ref, ref, W, H, 1), 1, 1e-9, 'same');
    const moved = new Uint8Array(W * H);
    for (let y = 10; y < 30; y++) for (let x = 18; x < 38; x++) moved[y * W + x] = 1;
    assert.ok(E.boundaryF(moved, ref, W, H, 1, 2) < 0.8, 'moved by 8 px');
});

test('distanceInside finds the middle of a region', () => {
    const W = 9, H = 9, bin = new Uint8Array(W * H).fill(1);
    const d = E.distanceInside(bin, W, H);
    assert.equal(d[4 * W + 4], 5, 'centre is 5 steps from the frame');
    assert.equal(d[0], 1);
});
