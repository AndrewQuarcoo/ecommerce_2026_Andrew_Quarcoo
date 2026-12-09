<?php
/**
 * calculator.php — how much paint for a whole job: rooms or walls, each
 * with its size, doors, windows and coats; one colour, paint and finish
 * per room. Adds the cheapest mix of tins to the cart (priced again on
 * the server).
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CatalogueController.php';

$cat = new CatalogueController();
$data = $cat->pricingData();
$nav = 'calculator';
$page_title = 'Paint calculator';
require __DIR__ . '/layout/header.php';
?>
<div class="wrap page">
    <?php $crumbs = [['Paint calculator', null]]; require __DIR__ . '/layout/breadcrumbs.php'; ?>
    <div class="page-head">
        <h1>How much paint do I need?</h1>
        <p>Add each room (or each wall), with its size, doors and windows. We work out the litres and the cheapest mix of tins for every colour, ready to add to your cart. Built for site managers and painters pricing a whole job.</p>
    </div>
    <?php require __DIR__ . '/layout/flash.php'; ?>
    <div class="split">
        <div>
            <div class="btn-row" style="margin-bottom:12px">
                <label class="check"><input type="radio" name="mode" value="room" checked> Measure rooms (length × width × height)</label>
                <label class="check"><input type="radio" name="mode" value="wall"> Measure single walls (width × height)</label>
            </div>
            <div id="rooms"></div>
            <button class="btn" type="button" id="add-room">+ Add another</button>
            <p class="small muted" style="margin-top:14px">We take off <?php echo e($data['doorM2']); ?> m² per door and <?php echo e($data['windowM2']); ?> m² per window, and round up to whole litres. Coverage is per paint (about 10–12 m² per litre per coat); rough or new block walls take more, so prime them first.</p>
        </div>
        <aside class="panel sticky">
            <h2>Your paint</h2>
            <div id="summary"><p class="muted small">Enter a room to see what you need.</p></div>
            <label class="check small" style="margin:10px 0"><input type="checkbox" id="testers"> Add a tester of each colour<?php echo $data['tester'] ? ' (' . money($data['tester']['price']) . ' each)' : ''; ?></label>
            <div class="field-error" id="calc-error" role="alert"></div>
            <button class="btn btn-primary btn-block" type="button" id="to-cart" disabled>Add all to cart</button>
            <p class="small muted" style="margin-top:10px">Prices include the finish. Delivery is added at checkout.</p>
        </aside>
    </div>
</div>
<script type="application/json" id="sv-data"><?php echo json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
<meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
<script type="module" src="<?php echo e(app_url('js/calculator.js')); ?>?v=1"></script>
<?php require __DIR__ . '/layout/footer.php'; ?>
