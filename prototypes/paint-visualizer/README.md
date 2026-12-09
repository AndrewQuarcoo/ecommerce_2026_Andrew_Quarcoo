# Studio Visio Paint Visualiser

Customers photograph a room or a house, tap a wall, and see it repainted
in any Studio Visio colour, with the photo's real light, shadow and
texture kept. Then the page works out how many litres and which tins to
buy. Everything, including the AI, runs in the customer's browser: no
server-side AI, no per-use cost, and the photo never leaves the device.

```
paint-visualizer/
├── index.html            the visualiser page (UI only)
├── js/
│   ├── engine.js         all image work: selection, clean-up, painting, quantities, scoring
│   ├── model-worker.js   AI models, in a Web Worker (page never freezes)
│   ├── models.js         page side of the worker + click handling + per-model settings
│   └── colours.js        the Studio Visio colour card
├── samples/              four openly licensed sample photos (credited in the page)
├── tests/
│   ├── unit/             37 unit tests for engine.js (Node)
│   ├── eval/             accuracy benchmark against reference wall outlines
│   ├── ground-truth/     reference outlines (PNG) for the 15 test photos
│   ├── cases.js          the test clicks (what a customer would tap)
│   └── lab.html          scratch page for loading and timing models
└── package.json
```

## How a click becomes a painted wall

1. **Analyse the photo once** (in the worker, when the photo is opened):
   - **Segmenter** (SlimSAM or EdgeTAM, from Meta's Segment Anything family)
     computes an image embedding, so every later click takes ~0.1–0.3 s.
   - **Scene parser** (SegFormer-b0 trained on ADE20K) labels every pixel
     as one of 150 things: wall, building, window, door, floor, sky, person…
2. **On a click**, the segmenter proposes three outlines (part, surface,
   whole object). `engine.selectWall` then:
   1. reads the wall's colour as the median of a patch around the click,
      so a crack or switch under the finger doesn't decide it;
   2. **chooses an outline** (`pickMask`): drops outlines the parser says
      are mostly not the clicked surface, drops tiny ones, and prefers the
      second-largest unless it is a fragment (the largest is usually two
      surfaces merged: wall + roof, wall + the next wall);
   3. **filters by colour region** (`filterPixels`): removes areas inside
      the outline that are a different colour *and big enough to be an
      object* (a roof, a window, trim), but keeps small stains, shadows and
      texture, which are wall;
   4. refuses pixels the parser is confident are another object;
   5. closes pinholes, and drops detached pieces that are small next to
      the clicked one or blotchy (solidity under 0.6).
3. **Shift-click (or right-click) = "not this".** The object under it is
   outlined on its own and kept out completely, even if it is the wall's
   colour and touches it (a rusty roof on a weathered wall).
4. **Painting** (`computeShading`, `renderPaint`), in linear light:
   paint colour × the photo's light. Smooth light (sun, lamps, shadows) is
   kept in full; fine detail (texture, but also stains and old patchy
   paint) at about half, the way a fresh coat hides it. **Silk and Gloss
   keep the photo's highlights as reflections**, so the finish dropdown
   changes how the wall looks, not just the price.
5. **Soft edges** (`computeMattes`): a guided filter turns the hard mask
   into a 0–1 matte that follows the photo's real edges, so painted edges
   are anti-aliased instead of jagged. This is a visual improvement: it
   left IoU unchanged (0.827) and the edge score about the same (0.382 vs
   0.397), so it is not counted as an accuracy gain.
6. **Find my walls** (rooms): the parser's "wall" regions are outlined one
   at a time from a point deep inside each, re-checking what is still
   unpainted after every wall, so one tap paints up to four walls. Only the
   piece under each automatic point is kept, and too-small or blotchy
   results are discarded. **Outdoors it deliberately does nothing but ask
   for a tap**: ADE20K has no "roof" class, so the parser labels the whole
   house, roof included, "building", and automatic outlines took in roofs
   and neighbouring houses in testing. A customer's own tap outdoors scores
   well (see results).

## Models: what was tried, what ships, and why

All candidates run through [Transformers.js](https://huggingface.co/docs/transformers.js) 4.3.2.

| Model | Download | Photo analysis* | Per click | Mean IoU** | Licence | Verdict |
|---|---|---|---|---|---|---|
| **SlimSAM-77** (`Xenova/slimsam-77-uniform`) | 21 MB GPU (fp16) · 14 MB CPU (8-bit) | 1.1 s GPU · 4.6 s CPU · 6.2 s 1 thread | 0.15–0.35 s | **0.827** GPU · 0.830 CPU | Apache-2.0 | **Ships** on devices with WebGPU |
| **EdgeTAM** (`onnx-community/EdgeTAM-ONNX`) | 18 MB | 0.5 s GPU · 1.2 s CPU · 1.7 s 1 thread | 0.2 s | 0.773 GPU · **0.815 CPU** | Apache-2.0 | **Ships** on CPU-only devices |
| SAM 2.1 tiny (`onnx-community/sam2.1-hiera-tiny-ONNX`) | 40–80 MB | 0.7 s GPU | 0.15 s | 0.799 | Apache-2.0 | Bigger, not better |
| SAM 3 tracker (`onnx-community/sam3-tracker-ONNX`) | ~300 MB | 4.5 s GPU | 0.15 s | 0.773 (v6a run) | SAM License, gated | Too heavy; used only to build reference outlines |
| SegFormer-b0 ADE20K (`Xenova/segformer-b0-finetuned-ade-512-512`) | 4.4 MB | 0.8 s | – | +0.04 to +0.07 when added | NVIDIA, **non-commercial** | Ships (see licence note) |

\* Apple M-series laptop, Chrome, plus the scene parse (0.4–0.8 s); "1 thread" approximates a low-end phone. Browser timings vary by ±30% run to run.
\*\* Mean IoU over 21 walls in 15 photos (see below); 1 = perfect.

Things learned while testing that shaped the code:

- **Newer and bigger is not better for walls.** SAM 3 is 20× SlimSAM's size
  and did not beat it. Each model fails on *different* photos.
- **Combining two models** would reach 0.854 with a perfect chooser, but no
  practical way of choosing beat SlimSAM alone, so it is not done.
- **Quantisation bugs:** EdgeTAM's 8-bit image encoder and SlimSAM's 8-bit
  model on WebGPU both return garbage; the worker uses 16-bit where needed.
- **Multi-threading needs cross-origin isolation** (see Deployment): it
  roughly halved SlimSAM's CPU time (6.5 s → 3.3–4.6 s).
- **EdgeTAM is better on the CPU than on the graphics card** (0.815 vs
  0.773): its CPU build uses an 8-bit mask decoder whose outlines happen
  to suit walls better. On CPU it is within 0.015 of SlimSAM at a third of
  the time, which is why CPU-only devices get it.
- **Self-prompting was tried and rejected**: letting the scene parser add
  follow-up clicks lowered IoU from 0.827 to 0.715 (it files roofs under
  "building" and re-added excluded roofs). The code and its test remain,
  off, so the result is reproducible.

### Licence note for a commercial launch

SlimSAM, EdgeTAM and SAM 2.1 are Apache-2.0. **The SegFormer scene parser
is under NVIDIA's non-commercial licence**: fine for this university
project, but a commercial Studio Visio would need to swap it (no small,
permissively licensed ADE20K model existed for the browser at the time of
writing) or turn it off. The visualiser still works without it: it scored
0.785 (v5, no parser) versus 0.827 with it.

## Accuracy: how it was measured

- **Test set:** 15 openly licensed photos from Wikimedia Commons
  (`../test-images/SOURCES.md`): Accra house fronts (weathered, painted,
  two-storey with a compound wall), unpainted block walls inside and out,
  white, sunlit, coloured and patterned rooms, a kitchen and a period
  bedroom; 21 walls in all, plus two-click refinement cases.
- **Reference outlines** (`tests/ground-truth/*.png`): built with SAM 3
  from many reference clicks (`tests/eval/gt-spec.js`), checked by eye,
  cleaned (holes filled, specks removed) and hand-drawn where SAM 3 itself
  failed (block texture, a printed pattern, a heavily weathered wall).
  Genuinely ambiguous surfaces are marked "ignore".
- **Scoring** (`engine.scoreMasks`, `engine.boundaryF`): IoU, leak
  (1 − precision), miss (1 − recall) and the boundary F-score (edge
  accuracy within 3 px). As in the PASCAL VOC benchmark, a 3 px band
  along reference edges is not scored for IoU.
- **Choosing settings without fooling ourselves:** the outline-choice rule
  and clean-up settings were compared on all walls, and learned
  alternatives with **leave-one-out** (fit on 20 walls, test on the 21st).
  The simple rule beat the learned ones, so the simple rule ships.

### Results (21 walls, one click each)

| Version | Mean IoU | Good walls (IoU ≥ 0.8) | Leak | Miss | Edge F | Photo analysis |
|---|---|---|---|---|---|---|
| v5 (previous release) | 0.785 | 10 / 21 | 15.0% | 7.9% | 0.281 | 3.6 s (CPU) |
| **v6, WebGPU (SlimSAM)** | **0.827** | **14 / 21** | **10.6%** | **7.3%** | **0.397** | **1.0 s + 0.4 s parse** |
| v6, CPU-only (EdgeTAM) | 0.815 | 12 / 21 | 9.1% | 10.4% | 0.347 | 1.2 s + 0.6 s parse (1.7 s on 1 thread) |

Per-case scores and side-by-side images: `../results/eval/` and the
summary page `../results/index.html` (built by `tests/eval/report.mjs`).

The two-click cases show the Shift-click at work: Nima's wall with its
rusty roof goes from 0.67 to 0.88, the two-storey house from 0.60 to 0.93.

### Known limits

- Two neighbouring walls painted the **same colour** can come out as one;
  a Shift-click on the other wall separates them.
- **Roofs the same hue as the wall** (rusty iron on laterite render) can be
  included; one Shift-click on the roof removes it (tested: 0.67 → 0.88).
- Thin white **trim on textured block** is sometimes painted; the eraser
  fixes it in seconds.
- Analysis on a phone without WebGPU takes several seconds; the page
  shows progress and stays responsive (worker).

## Running it

Locally, from the `prototypes` folder:

```
python3 paint-visualizer/tests/serve.py .      # then open http://127.0.0.1:8765/paint-visualizer/
```

`tests/serve.py` sends the headers below and lets the evaluation pages
save results into `../results`. Any static server works for the page
itself, but for multi-threaded CPU inference it must be **cross-origin
isolated**:

```
Cross-Origin-Opener-Policy: same-origin
Cross-Origin-Embedder-Policy: credentialless
```

On the PHP host (Apache), add to the visualiser folder's `.htaccess`:

```apache
<IfModule mod_headers.c>
    Header set Cross-Origin-Opener-Policy "same-origin"
    Header set Cross-Origin-Embedder-Policy "credentialless"
</IfModule>
```

`credentialless` keeps the CDN script, the model downloads (Hugging Face)
and Google Fonts working without extra headers. The site's Content
Security Policy must allow `cdn.jsdelivr.net` (script), `huggingface.co`
and its CDN (`connect-src`, model files) and `blob:` workers. Models are
cached by the browser after the first visit (~25 MB total).

## Tests

```
npm test                         # 37 unit tests for engine.js (Node 20+)
```

Accuracy benchmark (run `tests/serve.py`, open
`http://127.0.0.1:8765/paint-visualizer/tests/eval/run-eval.html`):

```js
await runEval(['slimsam', 'edgetam'], { tag: 'mine' })   // in the page console
```

```
node tests/eval/summarize.mjs ../results/eval/metrics-mine.json --cases
node tests/eval/choose-rule.mjs ../results/eval/grid-slimsam.json
node tests/eval/report.mjs       # rebuilds ../results/index.html
```

## PHP integration (next step)

- `colours.js` → a `colours` table (code, name, hex, collection).
- `TINS`, `FINISH_PRICE`, `COVERAGE_M2_PER_L` in `engine.js` → admin-editable
  settings or a `tin_sizes` table.
- "Add to cart" already produces the payload for
  `actions/add_paint_to_cart.php` (colour code, finish, tins, testers).
