/* ================================================================
   Page-side client for the model worker, plus the glue that turns a
   customer's clicks into a painted wall: decode outlines in the worker,
   then run the engine's selection on them.
   ================================================================
   AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
   */
import { selectWall, refinePoints } from './engine.js';

/* Clean-up settings per segmenter, chosen on the evaluation set
   (tests/eval/choose-rule.mjs, 21 walls, mean IoU in brackets):
   SlimSAM's outlines often take in a roof or a window, so its pixels
   are filtered by colour region (0.830); EdgeTAM's and SAM 2.1's
   outlines are cleaner, and filtering them removed real wall, so they
   only get the thin edge ring (0.773, 0.780). The wide growth ring
   lowered every model's score, so none uses it. */
export const PROFILES = {
    slimsam: { filter: 'region', grow: 'none' },
    edgetam: { filter: 'none', grow: 'near' },
    sam21t: { filter: 'none', grow: 'near' },
    sam3: { filter: 'none', grow: 'near' },
};

/* Which segmenter to run. Measured on the evaluation set (mean IoU,
   photo analysis time on the test laptop):
     SlimSAM  GPU 0.827 in 1.1 s · CPU 0.830 in 4.6 s (6.2 s, 1 thread)
     EdgeTAM  GPU 0.773 in 0.5 s · CPU 0.815 in 1.2 s (1.7 s, 1 thread)
   So: SlimSAM wherever WebGPU works; on CPU-only devices EdgeTAM, which
   is within 0.015 of SlimSAM there at about a third of the time. */
export async function chooseSegmenter(choice = 'auto') {
    if (choice !== 'auto') return choice;
    try {
        if (navigator.gpu && await navigator.gpu.requestAdapter()) return 'slimsam';
    } catch { /* no WebGPU */ }
    return 'edgetam';
}

export class Models {
    constructor(onProgress = () => {}) {
        this.worker = new Worker(new URL('./model-worker.js', import.meta.url), { type: 'module' });
        this.pending = new Map();
        this.next = 1;
        this.worker.onmessage = ({ data }) => {
            if (data.type === 'progress') return onProgress(data);
            const p = this.pending.get(data.id);
            if (!p) return;
            this.pending.delete(data.id);
            data.ok ? p.resolve(data.result) : p.reject(new Error(data.error));
        };
        this.worker.onerror = e => { for (const p of this.pending.values()) p.reject(e); this.pending.clear(); };
    }

    call(type, payload = {}, transfer = []) {
        const id = this.next++;
        return new Promise((resolve, reject) => {
            this.pending.set(id, { resolve, reject });
            this.worker.postMessage({ id, type, ...payload }, transfer);
        });
    }

    load(opts) { return this.call('load', opts).then(info => (this.info = info)); }

    // Analyse a photo (ImageData). Copies the pixels: the page keeps its own.
    encode(imageData, semantic = true) {
        const data = new Uint8ClampedArray(imageData.data);
        return this.call('encode', { width: imageData.width, height: imageData.height, data: data.buffer, semantic }, [data.buffer]);
    }

    decode(points) { return this.call('decode', { points }); }

    terminate() { this.worker.terminate(); }
}

/* Apply a wall's clicks: one decode for all its points, plus one per
   negative click (that object's own outline, to keep it out), then the
   engine's selection. Returns the engine's summary with timings. */
export async function applyClicks(scene, models, wallId, points, opts = {}) {
    const t0 = performance.now();
    const main = await models.decode(points);
    const negs = [];
    for (const p of points.filter(p => !p.label)) negs.push((await models.decode([{ x: p.x, y: p.y, label: 1 }])).masks);
    const t1 = performance.now();
    const profile = PROFILES[models.info?.segmenter] ?? PROFILES.slimsam;
    const res = selectWall(scene, wallId, points, main.masks, negs, { ...profile, ...opts });
    // Self-prompting: let the scene parse suggest the follow-up clicks a
    // customer would make, and apply them once (opts.refine).
    if (opts.refine && res.count && res.group) {
        const extra = refinePoints(scene, wallId, res.ref, res.group);
        if (extra.length) {
            const more = await applyClicks(scene, models, wallId, [...points, ...extra], { ...opts, refine: false });
            return { ...more, auto: extra, decodeMs: more.decodeMs + (t1 - t0), engineMs: more.engineMs + performance.now() - t1 };
        }
    }
    return { ...res, decodeMs: t1 - t0, engineMs: performance.now() - t1, scores: main.scores };
}
