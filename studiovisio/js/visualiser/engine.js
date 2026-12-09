/* ================================================================
   Studio Visio paint engine.

   Pure image functions with no DOM, browser or model dependency, so
   they run the same in the page, in a Web Worker and under Node's test
   runner (tests/unit). Images are flat typed arrays, row by row:
   pixel p is at (p % W, floor(p / W)); RGBA data has 4 bytes a pixel.

   Pipeline for one wall click (selectWall):
     1. read the wall's colour around the clicks (wallColour)
     2. choose one of the segmenter's three outlines (pickMask)
     3. keep outline pixels that are the wall's colour and, when the
        scene parser has run, not confidently some object (filterPixels)
     4. close small gaps, drop stray pieces (closeGaps, keepConnected)
     5. grow the edge and fill missed patches, with leak limits (growWall)
   Then, for rendering:
     6. soft edges that follow the photo (guidedFilter → alpha)
     7. paint = colour × the photo's light, by finish (computeShading,
        renderPaint)
   ================================================================
   AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
   */

/* ── Colour space ───────────────────────────────────────────────── */

// sRGB byte → linear light (gamma 2.2 approximation) and back.
export const TO_LIN = new Float32Array(256).map((_, i) => Math.pow(i / 255, 2.2));
export const toSrgb = v => 255 * Math.pow(Math.min(1, Math.max(0, v)), 1 / 2.2);
export const hexRgb = h => [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16));

/* ── Filters ────────────────────────────────────────────────────── */

// Separable box blur with a clamped window (edges average over fewer
// pixels rather than padding). With `weight`, a normalised blur: only
// weighted pixels contribute, so a wall's light is never smeared in
// from the furniture next to it; pixels with no weighted neighbours
// keep their own value.
export function boxBlur(src, W, H, r, weight = null) {
    const n = W * H, tmp = new Float32Array(n);
    const pass = (a, b, len, count, stride, step) => {
        for (let line = 0; line < count; line++) {
            const base = line * stride;
            let acc = 0, lo = 0, hi = Math.min(r, len - 1);
            for (let k = 0; k <= hi; k++) acc += a[base + k * step];
            for (let k = 0; k < len; k++) {
                b[base + k * step] = acc / (hi - lo + 1);
                if (k + r + 1 < len) { acc += a[base + (k + r + 1) * step]; hi++; }
                if (k - r >= 0) { acc -= a[base + (k - r) * step]; lo++; }
            }
        }
    };
    const blur = a => { pass(a, tmp, W, H, W, 1); const o = new Float32Array(n); pass(tmp, o, H, W, 1, W); return o; };
    if (!weight) return blur(src);
    const num = new Float32Array(n);
    for (let i = 0; i < n; i++) num[i] = src[i] * weight[i];
    const a = blur(num), b = blur(weight), out = new Float32Array(n);
    for (let i = 0; i < n; i++) out[i] = b[i] > 1e-6 ? a[i] / b[i] : src[i];
    return out;
}

// Guided filter (He, Sun & Tang, 2010). Smooths `p` (here a 0/1 wall
// mask) while following the edges of `guide` (the photo's brightness):
// the result is a soft 0..1 matte whose transitions sit exactly on the
// photo's real edges, instead of the segmenter's blocky low-resolution
// boundary. r: window radius in pixels; eps: how strongly an edge must
// show in the guide to be kept (guide in 0..1).
export function guidedFilter(guide, p, W, H, r, eps) {
    const n = W * H;
    const mI = boxBlur(guide, W, H, r), mP = boxBlur(p, W, H, r);
    const ip = new Float32Array(n), ii = new Float32Array(n);
    for (let i = 0; i < n; i++) { ip[i] = guide[i] * p[i]; ii[i] = guide[i] * guide[i]; }
    const mIP = boxBlur(ip, W, H, r), mII = boxBlur(ii, W, H, r);
    const a = new Float32Array(n), b = new Float32Array(n);
    for (let i = 0; i < n; i++) {
        const cov = mIP[i] - mI[i] * mP[i], v = mII[i] - mI[i] * mI[i];
        a[i] = cov / (v + eps);
        b[i] = mP[i] - a[i] * mI[i];
    }
    const mA = boxBlur(a, W, H, r), mB = boxBlur(b, W, H, r), q = new Float32Array(n);
    for (let i = 0; i < n; i++) q[i] = Math.min(1, Math.max(0, mA[i] * guide[i] + mB[i]));
    return q;
}

/* ── Per-photo data ─────────────────────────────────────────────── */

// Everything later steps need from the photo, computed once.
//   linL  brightness in linear light (what paint multiplies)
//   gray  brightness 0..1 in sRGB (guide for the edge matte)
//   soft  a lightly blurred copy for colour tests, so JPEG blocks,
//         grain and brick texture do not break a wall into pieces
export function prepareScene(rgba, W, H) {
    const n = W * H;
    const linL = new Float32Array(n), gray = new Float32Array(n);
    const R = new Float32Array(n), G = new Float32Array(n), B = new Float32Array(n);
    for (let p = 0, i = 0; p < n; p++, i += 4) {
        linL[p] = 0.2126 * TO_LIN[rgba[i]] + 0.7152 * TO_LIN[rgba[i + 1]] + 0.0722 * TO_LIN[rgba[i + 2]];
        gray[p] = (0.299 * rgba[i] + 0.587 * rgba[i + 1] + 0.114 * rgba[i + 2]) / 255;
        R[p] = rgba[i]; G[p] = rgba[i + 1]; B[p] = rgba[i + 2];
    }
    const r = Math.max(1, Math.round(Math.min(W, H) / 300));
    return {
        W, H, rgba, linL, gray,
        softR: boxBlur(R, W, H, r), softG: boxBlur(G, W, H, r), softB: boxBlur(B, W, H, r),
        mask: new Uint8Array(n),      // wall id painted at each pixel (0 = none)
        aiOwner: new Uint8Array(n),   // wall id whose AI selection set the pixel
        semantic: null,               // scene parse, when available
    };
}

/* ── Scene parsing (ADE20K labels from SegFormer) ───────────────── */

// Surfaces a customer paints, as groups of ADE20K class ids. The parser
// calls the same facade "building" in one photo and "house" in the
// next, so related labels are grouped.
export const SURFACE_GROUPS = {
    wall: [0, 1, 25, 42, 48, 79, 84],   // wall, building, house, column, skyscraper, hovel, tower
    fence: [32, 38],                    // fence, railing: compound walls are often read as fence
    ceiling: [5],
};
const GROUP_OF = new Map(Object.entries(SURFACE_GROUPS).flatMap(([g, ids]) => ids.map(id => [id, g])));
export const groupOf = label => GROUP_OF.get(label) ?? null;

// Turn the parser's raw scores (logits, C × h × w at low resolution)
// into what selection needs, at photo resolution:
//   label  most likely class per pixel
//   conf   its probability
//   group  probability maps per surface group (wall, fence, ceiling)
export function prepareSemantic(logits, C, h, w, W, H) {
    const hw = h * w;
    const probs = { wall: new Float32Array(hw), fence: new Float32Array(hw), ceiling: new Float32Array(hw) };
    const lowLabel = new Uint8Array(hw), lowConf = new Float32Array(hw);
    for (let p = 0; p < hw; p++) {
        let max = -Infinity, arg = 0;
        for (let c = 0; c < C; c++) { const v = logits[c * hw + p]; if (v > max) { max = v; arg = c; } }
        let sum = 0;
        for (let c = 0; c < C; c++) sum += Math.exp(logits[c * hw + p] - max);
        lowLabel[p] = arg; lowConf[p] = 1 / sum;
        for (const [g, ids] of Object.entries(SURFACE_GROUPS)) {
            let s = 0;
            for (const id of ids) s += Math.exp(logits[id * hw + p] - max);
            probs[g][p] = s / sum;
        }
    }
    const n = W * H, label = new Uint8Array(n), conf = new Float32Array(n);
    const group = { wall: new Float32Array(n), fence: new Float32Array(n), ceiling: new Float32Array(n) };
    for (let y = 0; y < H; y++) {
        // Bilinear sampling, pixel centres aligned.
        const fy = Math.min(h - 1, Math.max(0, (y + 0.5) * h / H - 0.5)), y0 = Math.floor(fy), y1 = Math.min(h - 1, y0 + 1), ty = fy - y0;
        for (let x = 0; x < W; x++) {
            const fx = Math.min(w - 1, Math.max(0, (x + 0.5) * w / W - 0.5)), x0 = Math.floor(fx), x1 = Math.min(w - 1, x0 + 1), tx = fx - x0;
            const a = y0 * w + x0, b = y0 * w + x1, c = y1 * w + x0, d = y1 * w + x1;
            const i = y * W + x;
            for (const g in group) {
                const P = probs[g];
                group[g][i] = (P[a] * (1 - tx) + P[b] * tx) * (1 - ty) + (P[c] * (1 - tx) + P[d] * tx) * ty;
            }
            const nn = (ty < 0.5 ? (tx < 0.5 ? a : b) : (tx < 0.5 ? c : d));
            label[i] = lowLabel[nn]; conf[i] = lowConf[nn];
        }
    }
    return { label, conf, group };
}

// The surface group the customer clicked: the most common surface label
// in a patch around the clicks, if surfaces dominate it.
export function clickedGroup(scene, points) {
    const sem = scene.semantic;
    if (!sem) return null;
    const { W, H } = scene, rad = Math.max(3, Math.round(Math.min(W, H) * 0.015));
    const votes = { wall: 0, fence: 0, ceiling: 0 };
    let total = 0;
    for (const p of points) for (let dy = -rad; dy <= rad; dy += 2) for (let dx = -rad; dx <= rad; dx += 2) {
        const x = p.x + dx, y = p.y + dy;
        if (x < 0 || y < 0 || x >= W || y >= H) continue;
        total++;
        const g = groupOf(sem.label[y * W + x]);
        if (g) votes[g]++;
    }
    const [best, count] = Object.entries(votes).sort((a, b) => b[1] - a[1])[0];
    return count >= total * 0.35 ? best : null;
}

/* ── Wall colour ────────────────────────────────────────────────── */

// The wall's colour: the median of a patch around each positive click,
// so a crack, sticker or switch under the cursor does not decide it.
// cr/cg are chromaticity (colour without brightness), l is brightness.
export function wallColour(scene, points) {
    const { W, H, softR, softG, softB } = scene;
    const rad = Math.max(4, Math.round(Math.min(W, H) * 0.02));
    const cr = [], cg = [], l = [];
    for (const p of points) {
        for (let dy = -rad; dy <= rad; dy += 2) for (let dx = -rad; dx <= rad; dx += 2) {
            const x = p.x + dx, y = p.y + dy;
            if (x < 0 || y < 0 || x >= W || y >= H) continue;
            const i = y * W + x, s = softR[i] + softG[i] + softB[i] + 1;
            cr.push(softR[i] / s); cg.push(softG[i] / s); l.push(s / 3);
        }
    }
    const med = a => a.sort((u, v) => u - v)[a.length >> 1];
    return { cr: med(cr), cg: med(cg), l: med(l) };
}

// Same paint under different light keeps its hue but changes brightness,
// so: close in hue, and within a brightness band of the wall colour. The
// band reaches far into shadow but not far above: much brighter than the
// wall is usually white trim or a window, not the same paint in more light.
export function colourMatch(scene, i, ref, tol = 28, lo = 0.3, hi = 1.55) {
    const { softR, softG, softB } = scene;
    const s = softR[i] + softG[i] + softB[i] + 1;
    const ratio = (s / 3) / (ref.l + 1);
    if (ratio < lo || ratio > hi) return false;
    return Math.hypot(softR[i] / s - ref.cr, softG[i] / s - ref.cg) < 0.02 + tol * 0.0012;
}

/* ── Choosing an outline ────────────────────────────────────────── */

/* The segmenter proposes three outlines (part, surface, whole object) in
   no fixed order, and its confidence score is a poor guide for walls.
   Without a scene parse: ignore tiny outlines when a bigger one exists;
   of the rest, the biggest is usually two surfaces merged, so take the
   second biggest unless it is under 30% of the biggest (then it is a
   fragment). This picked the right outline for 12 of 13 test walls.
   With a scene parse, outlines that are mostly not the clicked surface
   (a roof, a window, a sofa) are dropped first. */
export function pickMask(scene, masks, ref, group = null) {
    const { W, H } = scene, n = W * H, cands = [];
    const P = group && scene.semantic ? scene.semantic.group[group] : null;
    for (let k = 0; k < 3; k++) {
        let size = 0, good = 0, surf = 0;
        for (let i = 0; i < n; i++) if (masks[k * n + i]) {
            size++;
            if (colourMatch(scene, i, ref)) good++;
            if (P) surf += P[i];
        }
        if (size < n * 0.003 || size > n * 0.9) continue;
        cands.push({ k, size, purity: good / size, surface: P ? surf / size : 1 });
    }
    if (!cands.length) return -1;
    let pool = cands.filter(c => c.size >= n * 0.01);
    if (!pool.length) pool = cands;
    if (P) {
        const onSurface = pool.filter(c => c.surface >= 0.5);
        if (onSurface.length) pool = onSurface;
    }
    pool.sort((a, b) => b.size - a.size);
    const [a, b] = pool;
    if (b && b.size >= 0.3 * a.size && b.purity >= 0.5) return b.k;
    return a.k;
}

/* ── Pixel filter ───────────────────────────────────────────────── */

// Which pixels of the chosen outline are this wall. Colour must match;
// where the scene parser is very sure a pixel is the clicked surface,
// a looser colour test applies (stained or patchy walls), and where it
// is very sure a pixel is something else (a window, door, person,
// painting, the ceiling) the pixel is refused whatever its colour.
//
// mode 'pixel' refuses every off-colour pixel. Measured on the test set
// that also removes stains, shadows and texture that ARE wall (a fence
// wall striped by railing shadows lost 40% of its area). mode 'region'
// (default) refuses off-colour pixels only where they form an area big
// enough to be an object (a roof, a window, a door, trim along a whole
// window); small off-colour specks stay as wall.
export function filterPixels(scene, inOutline, ref, group, excluded, tol, mode = 'region') {
    const { W, H } = scene, n = W * H, sel = new Uint8Array(n), bad = new Uint8Array(n);
    const sem = scene.semantic, P = group && sem ? sem.group[group] : null;
    let size = 0;
    for (let i = 0; i < n; i++) {
        if (!inOutline[i] || excluded[i]) continue;
        size++;
        if (mode === 'none') { sel[i] = 1; continue; }
        if (P && isOtherObject(sem, i, group)) continue;
        if (colourMatch(scene, i, ref, tol) || (P && P[i] > 0.85 && colourMatch(scene, i, ref, tol * 1.8, 0.25, 1.4))) sel[i] = 1;
        else bad[i] = 1;
    }
    if (mode === 'region') {
        // Off-colour areas under 1.5% of the outline (or 0.15% of the
        // photo, whichever is larger) are wall after all.
        const { comp, sizes } = components(bad, W, H);
        const small = Math.max(size * 0.015, n * 0.0015);
        for (let i = 0; i < n; i++) if (bad[i] && sizes[comp[i]] < small) sel[i] = 1;
    }
    return sel;
}

// Confidently a different thing from the clicked surface.
export function isOtherObject(sem, i, group) {
    if (sem.conf[i] < 0.6) return false;
    return groupOf(sem.label[i]) !== group;
}

/* ── Clean-up ───────────────────────────────────────────────────── */

// Close gaps narrower than about 2% of the photo inside the outline:
// grow the selection by r, then shrink it by r. Textured and heavily
// compressed walls lose speckles this way; windows and trim are wider,
// so they stay out.
export function closeGaps(scene, sel, inOutline, excluded) {
    const { W, H } = scene, n = W * H, r = Math.max(2, Math.round(Math.min(W, H) * 0.01));
    const f = new Float32Array(n);
    for (let i = 0; i < n; i++) f[i] = sel[i];
    const grown = boxBlur(f, W, H, r);
    for (let i = 0; i < n; i++) f[i] = grown[i] > 1e-3 ? 1 : 0;
    const shrunk = boxBlur(f, W, H, r);
    let added = 0;
    for (let i = 0; i < n; i++) if (!sel[i] && inOutline[i] && !excluded[i] && shrunk[i] > 0.999) { sel[i] = 1; added++; }
    return added;
}

// Label 4-connected pieces of a binary map. Returns { comp, sizes }
// with comp[i] = piece number (0 = not set), sizes[piece] = pixel count.
export function components(bin, W, H) {
    const n = W * H, comp = new Int32Array(n), sizes = [0], stack = [];
    for (let s = 0; s < n; s++) {
        if (!bin[s] || comp[s]) continue;
        const id = sizes.length;
        comp[s] = id; stack.push(s);
        let size = 0;
        while (stack.length) {
            const p = stack.pop(), x = p % W;
            size++;
            if (x > 0 && bin[p - 1] && !comp[p - 1]) { comp[p - 1] = id; stack.push(p - 1); }
            if (x < W - 1 && bin[p + 1] && !comp[p + 1]) { comp[p + 1] = id; stack.push(p + 1); }
            if (p >= W && bin[p - W] && !comp[p - W]) { comp[p - W] = id; stack.push(p - W); }
            if (p < n - W && bin[p + W] && !comp[p + W]) { comp[p + W] = id; stack.push(p + W); }
        }
        sizes.push(size);
    }
    return { comp, sizes };
}

// Drop pieces cut off from the clicked wall that are small next to it (a
// stray patch of floor, a fleck on a cupboard) or blotchy (shadow on a
// different surface that happened to match the colour). Pieces with a
// click in them always stay.
// With `onlyClicked`, every piece without a click goes (used when the
// clicks were placed automatically and nobody chose the other pieces).
export function keepConnected(scene, sel, clicks, minSolidity = 0.6, onlyClicked = false) {
    const { W, H } = scene, { comp, sizes } = components(sel, W, H);
    const largest = Math.max(0, ...sizes);
    const keep = new Set(clicks.map(c => comp[c.y * W + c.x]).filter(Boolean));
    // An automatic click can land on a pixel the filter refused: then the
    // biggest piece stands in for it.
    if (onlyClicked && !keep.size && largest) keep.add(sizes.indexOf(largest));
    sizes.forEach((s, id) => {
        if (onlyClicked || !id || keep.has(id) || s < largest * 0.15) return;
        const piece = { W, H, mask: Uint8Array.from(comp, c => (c === id ? 1 : 0)) };
        if (!minSolidity || solidity(piece, 1) >= minSolidity) keep.add(id);
    });
    let removed = 0;
    for (let i = 0; i < sel.length; i++) if (sel[i] && !keep.has(comp[i])) { sel[i] = 0; removed++; }
    return removed;
}

/* ── Growth ─────────────────────────────────────────────────────── */

// Breadth-first growth of wall `id` outward, at most `maxDist` steps,
// into unowned, non-excluded pixels that `accept` approves and that are
// smooth continuations of the pixel they are reached from (no crossing
// a sharp edge). Returns the pixels added.
export function grow(scene, id, maxDist, stepTol, excluded, accept) {
    const { W, H, mask, aiOwner, softR, softG, softB } = scene, n = W * H;
    const dist = new Int32Array(n).fill(-1), queue = [];
    for (let i = 0; i < n; i++) if (mask[i] === id) { dist[i] = 0; queue.push(i); }
    const added = [];
    for (let h = 0; h < queue.length; h++) {
        const p = queue[h];
        if (dist[p] >= maxDist) continue;
        const px = p % W;
        for (const q of [px > 0 ? p - 1 : -1, px < W - 1 ? p + 1 : -1, p >= W ? p - W : -1, p < n - W ? p + W : -1]) {
            if (q < 0 || dist[q] >= 0) continue;
            dist[q] = dist[p] + 1;
            if (mask[q] || excluded[q]) continue;
            const step = Math.hypot(softR[q] - softR[p], softG[q] - softG[p], softB[q] - softB[p]);
            if (step > stepTol || !accept(q)) continue;
            mask[q] = id; aiOwner[q] = id; added.push(q); queue.push(q);
        }
    }
    return added;
}

/* The outline is computed at low resolution, so it stops a pixel or two
   short of objects (a fringe of old colour) and can skip patches of wall.
   Grow it in rings, never into another wall:
   - a thin edge ring, always kept;
   - a wider ring for missed patches, undone if it grows the wall by
     more than a fifth, which means it has escaped into sky, road or
     floor. When the scene parser confirms most of the growth is the
     clicked surface, the limit is relaxed: that is the wall itself. */
//
// mode: 'full' (both rings), 'near' (edge ring only) or 'none'.
export function growWall(scene, id, ref, group, excluded, tol = 28, mode = 'full') {
    if (mode === 'none') return 0;
    const { W, H } = scene, diag = Math.hypot(W, H);
    const sem = scene.semantic, P = group && sem ? sem.group[group] : null;
    const stepTol = 4 + tol * 0.3;
    const accept = q => colourMatch(scene, q, ref, tol) && !(P && isOtherObject(sem, q, group));
    const near = grow(scene, id, Math.max(2, Math.round(diag * 0.006)), stepTol, excluded, accept);
    if (mode === 'near') return near.length;
    const far = grow(scene, id, Math.round(diag * 0.04), stepTol, excluded, accept);
    let size = 0;
    for (let i = 0; i < scene.mask.length; i++) if (scene.mask[i] === id) size++;
    let confirmed = 0;
    if (P) for (const q of far) if (P[q] > 0.6) confirmed++;
    const limit = P && confirmed >= far.length * 0.8 ? 0.6 : 0.2;
    if (far.length > (size - far.length) * limit) {
        for (const p of far) { scene.mask[p] = 0; scene.aiOwner[p] = 0; }
        return near.length;
    }
    return near.length + far.length;
}

/* ── Fill tool (no AI) ──────────────────────────────────────────── */

// Classic flood fill from a clicked pixel, for when the AI is not
// available. A neighbour joins the wall when it is a smooth continuation
// of the pixel it was reached from (so light falloff is followed but
// sharp edges stop it), its hue matches the clicked pixel's, and it is
// not another wall's paint.
export function floodFill(scene, x, y, id, tol = 28) {
    const { W, H, mask, softR, softG, softB } = scene, n = W * H;
    const start = y * W + x;
    if (mask[start] && mask[start] !== id) return 0;
    const s0 = softR[start] + softG[start] + softB[start] + 1;
    const sr = softR[start] / s0, sg = softG[start] / s0, sl = s0 / 3;
    const stepTol = 3 + tol * 0.22, hueTol = tol * 0.0009;
    const seen = new Uint8Array(n), stack = [start];
    seen[start] = 1;
    let count = 0;
    while (stack.length) {
        const p = stack.pop();
        if (mask[p] !== id) { mask[p] = id; count++; }
        const px = p % W;
        for (const q of [px > 0 ? p - 1 : -1, px < W - 1 ? p + 1 : -1, p >= W ? p - W : -1, p < n - W ? p + W : -1]) {
            if (q < 0 || seen[q]) continue;
            seen[q] = 1;
            if (mask[q] && mask[q] !== id) continue;
            if (Math.hypot(softR[q] - softR[p], softG[q] - softG[p], softB[q] - softB[p]) > stepTol) continue;
            const s = softR[q] + softG[q] + softB[q] + 1, ratio = (s / 3) / sl;
            if (ratio < 0.4 || ratio > 2.5 || Math.hypot(softR[q] / s - sr, softG[q] / s - sg) > hueTol) continue;
            stack.push(q);
        }
    }
    return count;
}

// Paint (id > 0) or erase (id = 0, only `eraseId`'s paint) a disc.
export function brush(scene, x, y, r, id, eraseId = 0) {
    const { W, H, mask } = scene;
    for (let dy = -r; dy <= r; dy++) {
        const yy = y + dy;
        if (yy < 0 || yy >= H) continue;
        for (let dx = -r; dx <= r; dx++) {
            const xx = x + dx;
            if (xx < 0 || xx >= W || dx * dx + dy * dy > r * r) continue;
            const p = yy * W + xx;
            if (id) mask[p] = id;
            else if (mask[p] === eraseId) mask[p] = 0;
        }
    }
}

/* ── One click, end to end ──────────────────────────────────────── */

/* Apply the clicks on wall `id`.
     points   all clicks on this wall, { x, y, label } (1 = wall, 0 = not)
     masks    segmenter outlines for all points (3 × W × H bytes)
     negMasks for each negative click, the segmenter's outlines for that
              point alone (it is outlined as an object to keep out)
   Earlier AI pixels of this wall are replaced; brushwork stays. Returns
   a summary for the caller (pixels selected, group, outline chosen). */
export function selectWall(scene, id, points, masks, negMasks = [], opts = {}) {
    const { W, H, mask, aiOwner } = scene, n = W * H, tol = opts.tol ?? 28;
    const pos = points.filter(p => p.label), neg = points.filter(p => !p.label);
    if (!pos.length) return { count: 0 };
    const ref = wallColour(scene, pos);
    const group = opts.semantic === false ? null : clickedGroup(scene, pos);
    const k = opts.forceMask ?? pickMask(scene, masks, ref, group);
    if (k < 0) return { count: 0, group };

    // A negative click removes the object under it. Telling the model
    // "not here" is not enough when the object (a rusty roof, a grey
    // roof on a white house) is the wall's colour and touches it: the
    // growth would paint it straight back. So that object's own outline
    // (the largest offered that contains no wall click) is kept out.
    const excluded = new Uint8Array(n);
    negMasks.forEach(em => {
        let best = -1, bestSize = 0;
        for (let j = 0; j < 3; j++) {
            if (pos.some(q => em[j * n + q.y * W + q.x])) continue;
            let s = 0;
            for (let i = j * n; i < (j + 1) * n; i++) s += em[i];
            if (s < n * 0.9 && s > bestSize) { best = j; bestSize = s; }
        }
        if (best >= 0) for (let i = 0; i < n; i++) if (em[best * n + i]) excluded[i] = 1;
    });

    for (let i = 0; i < n; i++) if (aiOwner[i] === id) { aiOwner[i] = 0; if (mask[i] === id) mask[i] = 0; }
    const outline = masks.subarray(k * n, (k + 1) * n);
    const sel = filterPixels(scene, outline, ref, group, excluded, tol, opts.filter ?? 'region');
    closeGaps(scene, sel, outline, excluded);
    // Solidity 0.6: measured on the evaluation set, stricter values (0.7+)
    // started dropping real wall cut into strips by railings.
    keepConnected(scene, sel, pos, opts.minSolidity ?? 0.6, !!opts.onlyClicked);
    // The newest outline may take pixels from another wall: with two
    // walls the same colour, the second click is how they are separated.
    let count = 0;
    for (let i = 0; i < n; i++) if (sel[i]) { mask[i] = id; aiOwner[i] = id; count++; }
    count += growWall(scene, id, ref, group, excluded, tol, opts.grow ?? 'none');
    return { count, group, outline: k, ref, neg: neg.length };
}

/* ── Self-prompting (measured, not used) ────────────────────────── */

/* EXPERIMENT, OFF BY DEFAULT. On the evaluation set this lowered mean
   IoU from 0.827 to 0.715: the scene parser files roofs under
   "building", so its suggested positive clicks often landed on the roof
   the customer had just excluded. Kept, with its unit test, so the
   result can be reproduced (tests/eval METHODS 'slimsam+refine').

   After a click, check the selection against the scene parse and
   suggest extra clicks the customer would otherwise have to make:
   - a positive click deep inside each sizeable area that is clearly the
     same wall (the clicked surface, the wall's colour, unpainted) and
     touches the selection, but was left out;
   - a negative click deep inside each sizeable area of the selection
     that the parser is sure is some other thing (a window, a door, a
     person).
   Returns the extra points (possibly none). */
export function refinePoints(scene, id, ref, group, { maxEach = 2 } = {}) {
    const sem = scene.semantic;
    if (!sem || !group) return [];
    const { W, H, mask } = scene, n = W * H, P = sem.group[group];
    let size = 0;
    for (let i = 0; i < n; i++) if (mask[i] === id) size++;
    if (!size) return [];
    const extra = [];

    const missed = new Uint8Array(n);
    for (let i = 0; i < n; i++) if (!mask[i] && P[i] > 0.6 && colourMatch(scene, i, ref)) missed[i] = 1;
    const mc = components(missed, W, H), touching = new Set();
    for (let i = 0; i < n; i++) {
        if (mask[i] !== id) continue;
        const x = i % W;
        for (const q of [x > 0 ? i - 1 : -1, x < W - 1 ? i + 1 : -1, i >= W ? i - W : -1, i < n - W ? i + W : -1]) if (q >= 0 && mc.comp[q]) touching.add(mc.comp[q]);
    }
    const bigMissed = [...touching].filter(c => mc.sizes[c] > Math.max(n * 0.01, size * 0.15)).sort((a, b) => mc.sizes[b] - mc.sizes[a]).slice(0, maxEach);
    for (const c of bigMissed) extra.push({ ...deepest(mc.comp, c, W, H), label: 1 });

    const leaked = new Uint8Array(n);
    for (let i = 0; i < n; i++) if (mask[i] === id && isOtherObject(sem, i, group)) leaked[i] = 1;
    const lc = components(leaked, W, H);
    const bigLeaks = lc.sizes.map((s, c) => [s, c]).filter(([s, c]) => c && s > Math.max(n * 0.005, size * 0.05)).sort((a, b) => b[0] - a[0]).slice(0, maxEach);
    for (const [, c] of bigLeaks) extra.push({ ...deepest(lc.comp, c, W, H), label: 0 });
    return extra;
}

// The pixel of component `c` furthest from its edge.
function deepest(comp, c, W, H) {
    const bin = new Uint8Array(W * H);
    for (let i = 0; i < bin.length; i++) bin[i] = comp[i] === c ? 1 : 0;
    const d = distanceInside(bin, W, H);
    let best = 0;
    for (let i = 0; i < d.length; i++) if (d[i] > d[best]) best = i;
    return { x: best % W, y: Math.floor(best / W) };
}

/* ── Finding walls automatically ────────────────────────────────── */

// Where to click to outline every wall the scene parser can see: one
// point deep inside each sizeable wall-like region (the pixel furthest
// from its edge), so a single tap can offer "these are your walls".
// Pixels already painted are skipped, so calling it again after each wall
// is outlined finds the next wall even when the parser saw neighbouring
// walls as one region.
export function wallSeeds(scene, { minShare = 0.03, max = 6, groups = ['wall', 'fence'], labels = null } = {}) {
    const sem = scene.semantic;
    if (!sem) return [];
    const { W, H, mask } = scene, n = W * H, seeds = [];
    // `labels` (exact ADE20K ids) overrides the groups, e.g. [0] for the
    // "wall" class alone.
    const sets = labels ? [['wall', new Set(labels)]] : groups.map(g => [g, null]);
    for (const [g, only] of sets) {
        const bin = new Uint8Array(n);
        for (let i = 0; i < n; i++) bin[i] = !mask[i] && (only ? only.has(sem.label[i]) : groupOf(sem.label[i]) === g) ? 1 : 0;
        const { comp, sizes } = components(bin, W, H);
        const dist = distanceInside(bin, W, H);
        const best = new Map();
        for (let i = 0; i < n; i++) {
            const c = comp[i];
            if (!c || sizes[c] < n * minShare) continue;
            if (!best.has(c) || dist[i] > dist[best.get(c)]) best.set(c, i);
        }
        for (const [c, i] of best) seeds.push({ x: i % W, y: Math.floor(i / W), group: g, size: sizes[c] });
    }
    return seeds.sort((a, b) => b.size - a.size).slice(0, max);
}

// How solid a wall's paint is: its pixel count over the count after
// closing gaps up to ~6% of the photo. A real wall is near 1; a blotchy
// patch of shadow mistaken for a wall is well below.
export function solidity(scene, id) {
    const { W, H, mask } = scene, n = W * H, r = Math.max(3, Math.round(Math.min(W, H) * 0.03));
    const f = new Float32Array(n);
    let count = 0;
    for (let i = 0; i < n; i++) if (mask[i] === id) { f[i] = 1; count++; }
    if (!count) return 0;
    const grown = boxBlur(f, W, H, r);
    for (let i = 0; i < n; i++) f[i] = grown[i] > 1e-3 ? 1 : 0;
    const shrunk = boxBlur(f, W, H, r);
    let closed = 0;
    for (let i = 0; i < n; i++) if (shrunk[i] > 0.999 || mask[i] === id) closed++;
    return count / closed;
}

// City-block distance from each set pixel to the nearest unset pixel
// (two-pass chamfer), used to find the middle of a region. With
// `borderIsOutside`, the frame edge counts as unset (a region touching
// the edge of the photo has its middle away from that edge too).
export function distanceInside(bin, W, H, borderIsOutside = true) {
    const n = W * H, INF = W + H, d = new Int32Array(n), edge = borderIsOutside ? 1 : INF;
    for (let i = 0; i < n; i++) d[i] = bin[i] ? INF : 0;
    for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
        const i = y * W + x;
        if (!d[i]) continue;
        d[i] = Math.min(d[i], x > 0 ? d[i - 1] + 1 : edge, y > 0 ? d[i - W] + 1 : edge);
    }
    for (let y = H - 1; y >= 0; y--) for (let x = W - 1; x >= 0; x--) {
        const i = y * W + x;
        if (!d[i]) continue;
        d[i] = Math.min(d[i], x < W - 1 ? d[i + 1] + 1 : edge, y < H - 1 ? d[i + W] + 1 : edge);
    }
    return d;
}

/* ── Painting ───────────────────────────────────────────────────── */

/* How each finish behaves under light. A photo of a wall is
   (paint colour × light). The light has a smooth part (lamps, sun,
   shadows: kept in full) and a fine part (texture, but also stains and
   old patchy paint). A fresh coat hides most of the fine part. Shinier
   finishes also reflect: they keep the photo's bright highlights on
   top of the colour, which is what makes gloss read as gloss.
     detail    share of fine texture kept (0 = none, 1 = all)
     specular  share of highlights kept as reflection */
export const FINISH_LOOK = {
    Matt: { detail: 0.45, specular: 0 },
    Silk: { detail: 0.5, specular: 0.35 },
    Gloss: { detail: 0.55, specular: 0.8 },
};

// Edge mattes for every wall: a soft 0..1 coverage per pixel that hugs
// the photo's real edges (guided filter on the wall's hard mask). The
// pixel's wall is whichever matte is strongest there, so a soft edge can
// extend a pixel or two past the hard mask onto the true boundary.
export function computeMattes(scene, wallIds, r = null, eps = 1e-4) {
    const { W, H, mask, gray } = scene, n = W * H;
    const rad = r ?? Math.max(1, Math.round(Math.min(W, H) / 400));
    const alpha = new Float32Array(n), owner = new Uint8Array(n);
    for (const id of wallIds) {
        const p = new Float32Array(n);
        let any = false;
        for (let i = 0; i < n; i++) if (mask[i] === id) { p[i] = 1; any = true; }
        if (!any) continue;
        const q = guidedFilter(gray, p, W, H, rad, eps);
        for (let i = 0; i < n; i++) {
            // Only refine near the boundary: deep inside the wall stays 1,
            // far outside stays 0, whatever the filter says.
            const v = mask[i] === id ? Math.max(q[i], 0) : (mask[i] ? 0 : q[i]);
            if (v > alpha[i]) { alpha[i] = v; owner[i] = id; }
        }
    }
    // Clean the matte: tiny values are noise, near-1 inside is solid.
    for (let i = 0; i < n; i++) {
        if (alpha[i] < 0.08) { alpha[i] = 0; owner[i] = 0; }
        else if (mask[i] && mask[i] === owner[i] && alpha[i] > 0.85) alpha[i] = 1;
    }
    return { alpha, owner };
}

// Per pixel: how bright the paint should be relative to the swatch
// (shade), and how much highlight to add on top (spec), for each wall's
// finish. Computed for every pixel a wall's matte touches.
export function computeShading(scene, walls, owner) {
    const { W, H, linL } = scene, n = W * H;
    const shade = new Float32Array(n), spec = new Float32Array(n);
    const rS = Math.max(4, Math.round(Math.max(W, H) * 0.02));
    for (const w of walls) {
        const weight = new Float32Array(n);
        let count = 0;
        for (let i = 0; i < n; i++) if (scene.mask[i] === w.id) { weight[i] = 1; count++; }
        if (!count) continue;
        const look = FINISH_LOOK[w.finish] || FINISH_LOOK.Matt;
        const light = boxBlur(linL, W, H, rS, weight);
        let sum = 0;
        for (let i = 0; i < n; i++) if (weight[i]) sum += light[i];
        // The wall's average light shows the swatch's true colour.
        const ref = sum / count + 1e-6;
        for (let i = 0; i < n; i++) {
            if (owner[i] !== w.id) continue;
            const lt = light[i] + 1e-6, ratio = (linL[i] + 1e-6) / lt;
            shade[i] = Math.min(2.5, Math.max(0.03, (lt / ref) * Math.pow(ratio, look.detail)));
            // Highlights: light well above the local average.
            spec[i] = look.specular * Math.max(0, linL[i] - lt * 1.15);
        }
    }
    return { shade, spec };
}

// Composite the painted walls over the photo into `out` (RGBA bytes).
export function renderPaint(scene, walls, mattes, shading, out) {
    const { rgba, W, H } = scene, n = W * H, { alpha, owner } = mattes, { shade, spec } = shading;
    const lin = {};
    for (const w of walls) lin[w.id] = hexRgb(w.colour.hex).map(c => TO_LIN[c]);
    for (let p = 0, i = 0; p < n; p++, i += 4) {
        out[i + 3] = 255;
        const t = lin[owner[p]], a = alpha[p];
        if (!t || !a) { out[i] = rgba[i]; out[i + 1] = rgba[i + 1]; out[i + 2] = rgba[i + 2]; continue; }
        const k = shade[p] || 1, s = spec[p];
        for (let c = 0; c < 3; c++) {
            const painted = toSrgb(t[c] * k + s);
            out[i + c] = painted * a + rgba[i + c] * (1 - a);
        }
    }
    return out;
}

/* ── Quantities ─────────────────────────────────────────────────── */

export const TINS = [{ l: 20, p: 1350 }, { l: 4, p: 300 }, { l: 1, p: 85 }];
export const FINISH_PRICE = { Matt: 1, Silk: 1.15, Gloss: 1.3 };
export const COVERAGE_M2_PER_L = 12;
export const DOOR_M2 = 1.9, WINDOW_M2 = 1.5;

// Cheapest mix of tins holding at least `litres` (unbounded knapsack
// over whole litres, allowing up to 20 L of overshoot).
export function tinsFor(litres, finish = 'Matt', tins = TINS) {
    const need = Math.ceil(litres - 1e-9);
    if (need <= 0) return { tins: {}, cost: 0, litres: 0 };
    const limit = need + 20, best = new Array(limit + 1).fill(null);
    best[0] = { cost: 0, tins: {} };
    for (let v = 1; v <= limit; v++) {
        for (const t of tins) {
            const prev = best[v - t.l];
            if (v - t.l < 0 || !prev) continue;
            const cost = prev.cost + t.p * (FINISH_PRICE[finish] ?? 1);
            if (!best[v] || cost < best[v].cost - 1e-9) best[v] = { cost, tins: { ...prev.tins, [t.l + ' L']: (prev.tins[t.l + ' L'] || 0) + 1 } };
        }
    }
    let pick = null, pickV = 0;
    for (let v = need; v <= limit; v++) if (best[v] && (!pick || best[v].cost < pick.cost - 1e-9)) { pick = best[v]; pickV = v; }
    return { ...pick, litres: pickV };
}

export function wallArea({ w, h, doors = 0, windows = 0 }) {
    return Math.max(0, w * h - doors * DOOR_M2 - windows * WINDOW_M2);
}
export const litresFor = wall => wallArea(wall) * (wall.coats ?? 2) / COVERAGE_M2_PER_L;

/* ── Evaluation ─────────────────────────────────────────────────── */

// Compare a predicted wall map with a reference: per wall, IoU,
// precision (1 - share painted outside the wall: leak) and recall
// (share of the wall painted). Reference values: wall number, 0 = not
// wall, 255 = ignore. `pred` uses the same wall numbers.
export function scoreMasks(pred, ref, wallCount) {
    const res = [];
    for (let w = 1; w <= wallCount; w++) {
        let tp = 0, fp = 0, fn = 0;
        for (let i = 0; i < ref.length; i++) {
            if (ref[i] === 255) continue;
            const p = pred[i] === w, r = ref[i] === w;
            if (p && r) tp++; else if (p) fp++; else if (r) fn++;
        }
        res.push({
            wall: w, iou: tp / Math.max(1, tp + fp + fn),
            precision: tp / Math.max(1, tp + fp), recall: tp / Math.max(1, tp + fn),
        });
    }
    return res;
}

// Boundary F-score: how well the predicted wall edge follows the true
// edge, within `tol` pixels (the standard measure for mask edges).
export function boundaryF(pred, ref, W, H, wall, tol = 3) {
    const edge = (m, test) => {
        const e = new Uint8Array(W * H);
        for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
            const i = y * W + x;
            if (!test(m[i])) continue;
            if ((x > 0 && !test(m[i - 1])) || (x < W - 1 && !test(m[i + 1])) || (y > 0 && !test(m[i - W])) || (y < H - 1 && !test(m[i + W]))) e[i] = 1;
        }
        return e;
    };
    const ep = edge(pred, v => v === wall), er = edge(ref, v => v === wall);
    // Distance to nearest edge pixel of the other map (chamfer).
    const near = (e) => {
        const inv = new Uint8Array(W * H);
        for (let i = 0; i < inv.length; i++) inv[i] = e[i] ? 0 : 1;
        return distanceInside(inv, W, H, false);
    };
    const dR = near(er), dP = near(ep);
    let hitP = 0, totP = 0, hitR = 0, totR = 0;
    for (let i = 0; i < W * H; i++) {
        if (ref[i] === 255) continue;
        if (ep[i]) { totP++; if (dR[i] <= tol) hitP++; }
        if (er[i]) { totR++; if (dP[i] <= tol) hitR++; }
    }
    const p = hitP / Math.max(1, totP), r = hitR / Math.max(1, totR);
    return p + r ? 2 * p * r / (p + r) : 0;
}
