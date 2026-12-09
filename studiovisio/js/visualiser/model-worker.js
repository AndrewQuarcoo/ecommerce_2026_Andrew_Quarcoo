/* ================================================================
   Model worker: runs the AI models off the page's main thread, so the
   page stays responsive while a model downloads or analyses a photo.

   Two kinds of model, both from the Hugging Face hub through
   Transformers.js, both running on the visitor's device:
     segmenter  outlines the thing under a click (Segment Anything family)
     parser     labels every pixel: wall, window, floor, sky... (SegFormer)

   Messages in:   { id, type: 'load' | 'encode' | 'decode', ... }
   Messages out:  { id, ok, result } or { id, ok: false, error },
                  plus { type: 'progress', ... } while downloading.
   ================================================================
   AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
   */

const LIB = 'https://cdn.jsdelivr.net/npm/@huggingface/transformers@4.3.2';

// Candidate segmenters. dtype per device: what tested correctly and
// fastest on that device (tests/lab.html). Notes from testing:
//  - EdgeTAM's 8-bit image encoder returns all-zero scores, so its
//    encoder runs in 16-bit even on CPU (still 0.56 s a photo).
//  - SlimSAM's 8-bit model on WebGPU returns whole-photo masks, so on
//    the graphics card it runs in 16-bit (1.3 s), on CPU in 8-bit.
export const SEGMENTERS = {
    slimsam: {
        label: 'SlimSAM-77 (compressed SAM 1)', cls: 'SamModel', id: 'Xenova/slimsam-77-uniform', licence: 'Apache-2.0',
        dtype: { webgpu: 'fp16', wasm: 'q8' },
    },
    edgetam: {
        label: 'EdgeTAM (Meta, on-device SAM 2)', cls: 'EdgeTamModel', id: 'onnx-community/EdgeTAM-ONNX', licence: 'Apache-2.0',
        dtype: { webgpu: 'fp16', wasm: { vision_encoder: 'fp16', prompt_encoder_mask_decoder: 'q8' } },
    },
    sam21t: {
        label: 'SAM 2.1 tiny (Meta)', cls: 'Sam2Model', id: 'onnx-community/sam2.1-hiera-tiny-ONNX', licence: 'Apache-2.0',
        dtype: { webgpu: 'fp16', wasm: 'q8' },
    },
    sam3: {
        label: 'SAM 3 tracker (Meta, ~300 MB)', cls: 'Sam3TrackerModel', id: 'onnx-community/sam3-tracker-ONNX', licence: 'SAM License',
        dtype: { webgpu: { vision_encoder: 'q4f16', prompt_encoder_mask_decoder: 'fp16' } }, gpuOnly: true,
    },
};
export const PARSER = { id: 'Xenova/segformer-b0-finetuned-ade-512-512', dtype: 'q8', licence: 'NVIDIA Source Code License (non-commercial)' };

let T = null;
let seg = null;        // { key, model, processor, device }
let parser = null;     // { model, processor }
let image = null;      // { inputs, embeddings, W, H }

async function lib() {
    T ??= await import(LIB);
    return T;
}

async function hasWebGPU() {
    try { return !!(navigator.gpu && await navigator.gpu.requestAdapter()); } catch { return false; }
}

const progress = (what) => (p) => {
    if (p.status === 'progress' || p.status === 'done') {
        postMessage({ type: 'progress', what, file: p.file, loaded: p.loaded ?? 0, total: p.total ?? 0, status: p.status });
    }
};

async function load({ segmenter = 'slimsam', semantic = true, device = 'auto', threads = null }) {
    const T = await lib();
    // Benchmarks can pin the CPU thread count (1 ≈ a low-end phone).
    if (threads) T.env.backends.onnx.wasm.numThreads = threads;
    const spec = SEGMENTERS[segmenter];
    if (!spec) throw new Error('Unknown segmenter ' + segmenter);
    const gpu = await hasWebGPU();
    let dev = device === 'auto' ? (gpu && !spec.cpuOnly ? 'webgpu' : 'wasm') : device;
    if (spec.gpuOnly) { if (!gpu) throw new Error(spec.label + ' needs WebGPU'); dev = 'webgpu'; }
    if (spec.cpuOnly) dev = 'wasm';
    if (!seg || seg.key !== segmenter || seg.device !== dev) {
        const model = await T[spec.cls].from_pretrained(spec.id, { dtype: spec.dtype[dev], device: dev, progress_callback: progress('segmenter') });
        const processor = await T.AutoProcessor.from_pretrained(spec.id);
        seg = { key: segmenter, model, processor, device: dev };
        image = null;
    }
    if (semantic && !parser) {
        const model = await T.AutoModelForSemanticSegmentation.from_pretrained(PARSER.id, { dtype: PARSER.dtype, device: 'wasm', progress_callback: progress('parser') });
        const processor = await T.AutoProcessor.from_pretrained(PARSER.id);
        parser = { model, processor };
    }
    return {
        segmenter, device: dev, webgpu: gpu, semantic: !!(semantic && parser),
        threads: T.env.backends.onnx.wasm.numThreads, isolated: self.crossOriginIsolated,
    };
}

// Analyse a photo once: the segmenter's image embedding (reused by every
// click) and, optionally, the scene parse.
async function encode({ width, height, data, semantic = true }) {
    const T = await lib();
    const raw = new T.RawImage(new Uint8ClampedArray(data), width, height, 4).rgb();
    const t0 = performance.now();
    const inputs = await seg.processor(raw);
    const embeddings = await seg.model.get_image_embeddings(inputs);
    const t1 = performance.now();
    image = { inputs, embeddings, W: width, H: height };
    let parse = null;
    if (semantic && parser) {
        const pin = await parser.processor(raw);
        const { logits } = await parser.model(pin);
        const [, C, h, w] = logits.dims;
        const out = new Float32Array(logits.data);
        parse = { logits: out, C, h, w };
    }
    const t2 = performance.now();
    return { result: { encodeMs: t1 - t0, parseMs: t2 - t1, parse }, transfer: parse ? [parse.logits.buffer] : [] };
}

// Outlines for a set of points: 3 candidate masks, W × H each.
async function decode({ points }) {
    if (!image) throw new Error('No photo analysed yet');
    const T = await lib();
    const [rh, rw] = image.inputs.reshaped_input_sizes[0];
    const input_points = new T.Tensor('float32', points.flatMap(p => [p.x / image.W * rw, p.y / image.H * rh]), [1, 1, points.length, 2]);
    const input_labels = new T.Tensor('int64', points.map(p => BigInt(p.label)), [1, 1, points.length]);
    const t0 = performance.now();
    const out = await seg.model({ ...image.embeddings, input_points, input_labels });
    const masks = await seg.processor.post_process_masks(out.pred_masks, image.inputs.original_sizes, image.inputs.reshaped_input_sizes);
    const data = new Uint8Array(masks[0].data);
    return { result: { masks: data, scores: Array.from(out.iou_scores.data), ms: performance.now() - t0 }, transfer: [data.buffer] };
}

const handlers = { load: async m => ({ result: await load(m) }), encode, decode };

self.onmessage = async ({ data: msg }) => {
    try {
        const { result, transfer = [] } = await handlers[msg.type](msg);
        postMessage({ id: msg.id, ok: true, result }, transfer);
    } catch (err) {
        postMessage({ id: msg.id, ok: false, error: String(err && err.message || err) });
    }
};
