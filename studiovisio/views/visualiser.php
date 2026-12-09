<?php
/**
 * visualiser.php — "Try it on your wall".
 *
 * The AI runs in the customer's browser (js/visualiser/: engine, models,
 * model worker; see prototypes/paint-visualizer/README.md for how it was
 * chosen and measured). Photos are never uploaded. CSP_VISUALISER widens
 * the Content-Security-Policy for this page only, and makes it
 * cross-origin isolated so the AI can use every CPU core.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
define('CSP_VISUALISER', true);
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CatalogueController.php';

$data = (new CatalogueController())->pricingData();
$nav = 'visualiser';
$page_title = 'Try a colour on your wall';
require __DIR__ . '/layout/header.php';
?>
<div class="wrap vis-page" style="max-width:1600px">
    <?php $crumbs = [['Try on your wall', null]]; require __DIR__ . '/layout/breadcrumbs.php'; ?>
    <?php require __DIR__ . '/layout/flash.php'; ?>
    <div class="vis-app">
        <!-- Colours -->
        <aside>
            <div class="panel">
                <h2>Colours</h2>
                <div class="picked" id="picked"></div>
                <input type="search" class="vis-search" id="search" placeholder="Search name or code, e.g. Volta or SV-310" aria-label="Search colours">
                <div id="collections"></div>
                <div class="match">
                    <input type="color" id="custom" value="#5b8fa8" title="Pick any colour" aria-label="Pick any colour">
                    <button class="btn btn-sm" id="use-custom" type="button">Use this colour</button>
                </div>
                <p class="vis-note">A colour from a fabric or another wall? We mix to match. Picked colours are ordered as a “Custom match”; for an exact match, <a href="<?php echo e(app_url('views/studio.php#match')); ?>">send us a sample</a>.</p>
            </div>
        </aside>

        <!-- Photo -->
        <section>
            <div class="panel">
                <p class="vis-step"><b>1.</b> Upload a photo of your room or house (or try a sample). <b>2.</b> Tap <b>Find my walls</b>, or click a wall with <b>AI select</b>; click again to add more of it, and Shift-click or right-click anything that is not wall. <b>3.</b> Tidy edges with the brush or eraser. Your photo stays on your device.</p>
                <div class="ai-status" id="status">
                    <span class="ai-dot"></span>
                    <span id="status-text">AI not loaded yet</span>
                    <div class="ai-bar" id="bar"><span></span></div>
                    <span style="flex:1"></span>
                    <label>AI model
                        <select id="model">
                            <option value="auto">Automatic (recommended)</option>
                            <option value="slimsam">Most accurate (SlimSAM, 21 MB)</option>
                            <option value="edgetam">Fastest (EdgeTAM, 18 MB)</option>
                        </select>
                    </label>
                </div>
                <div class="vis-toolbar">
                    <label class="btn">Upload photo<input type="file" id="photo" accept="image/*" hidden></label>
                    <select id="sample" aria-label="Sample photos">
                        <option value="">Try a sample photo…</option>
                        <option value="accra-house">House front, Accra</option>
                        <option value="accra-two-storey">Two-storey house, Accra</option>
                        <option value="blue-room">Living room</option>
                        <option value="kitchen">Kitchen</option>
                    </select>
                    <button class="btn btn-primary" id="find" type="button" disabled>Find my walls</button>
                    <div class="toolgroup" role="group" aria-label="Tools">
                        <button class="btn active" data-tool="ai" type="button">AI select</button>
                        <button class="btn" data-tool="fill" type="button">Fill</button>
                        <button class="btn" data-tool="brush" type="button">Brush</button>
                        <button class="btn" data-tool="erase" type="button">Eraser</button>
                    </div>
                    <label class="slider" id="tol-wrap">Edge <input type="range" id="tol" min="5" max="80" value="28"></label>
                    <label class="slider" id="size-wrap" style="display:none">Size <input type="range" id="size" min="4" max="80" value="22"></label>
                    <button class="btn" id="undo" type="button" disabled>Undo</button>
                    <span style="flex:1"></span>
                    <button class="btn" id="download" type="button">Download image</button>
                </div>
                <div class="canvas-wrap">
                    <canvas id="cv"></canvas>
                    <div class="vis-hint" id="hint"></div>
                </div>
                <div class="compare">Compare with the original: <input type="range" id="compare" min="0" max="100" value="0" aria-label="Compare with the original photo"></div>
                <p class="vis-note" id="credit"></p>
            </div>
        </section>

        <!-- Walls, quantities, cart -->
        <aside>
            <div class="panel">
                <h2>Your walls</h2>
                <p class="vis-step">Each wall keeps its own colour, paint and finish. Enter its size to work out how much to buy.</p>
                <div id="walls"></div>
                <button class="btn btn-sm" id="add-wall" type="button">+ Add another wall</button>
            </div>
            <div class="panel">
                <h2>What to buy</h2>
                <div id="order"><p class="vis-note">Paint a wall to see what you need.</p></div>
                <label class="check small" style="margin-top:8px"><input type="checkbox" id="testers"> Add a 250 ml tester of each colour<?php echo $data['tester'] ? ' (' . money($data['tester']['price']) . ' each)' : ''; ?></label>
                <div class="field-error" id="cart-error" role="alert"></div>
                <div class="btn-row" style="margin-top:10px">
                    <button class="btn btn-primary" id="to-cart" type="button" disabled>Add to cart</button>
                    <a class="btn" id="go-cart" href="<?php echo e(app_url('views/cart.php')); ?>" hidden>View cart</a>
                </div>
            </div>
        </aside>
    </div>
</div>
<script type="application/json" id="sv-data"><?php echo json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
<meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
<script type="module" src="<?php echo e(app_url('js/visualiser/page.js')); ?>?v=1"></script>
<?php require __DIR__ . '/layout/footer.php'; ?>
