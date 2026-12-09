<?php
/**
 * index.php — home page.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/core/core.php';
require_once __DIR__ . '/controllers/CatalogueController.php';

$cat = new CatalogueController();
$picks = [];
foreach (['SV-402', 'SV-204', 'SV-303', 'SV-201', 'SV-102', 'SV-401', 'SV-505', 'SV-305', 'SV-001', 'SV-202', 'SV-405', 'SV-501', 'SV-104', 'SV-403'] as $code) {
    if ($c = $cat->getColourByCode($code)) {
        $picks[] = $c;
    }
}
$products = array_slice($cat->products(), 0, 4);
$nav = '';
$page_title = '';
require __DIR__ . '/views/layout/header.php';
?>
<?php if (!empty($_SESSION['flash'])): ?><div class="wrap" style="padding-top:20px"><?php require __DIR__ . '/views/layout/flash.php'; ?></div><?php endif; ?>
<section class="hero">
    <div class="hero-grid">
        <div class="hero-copy">
            <span class="eyebrow">Studio Visio Design Studio · Tema, Greater Accra</span>
            <h1>See the colour on your own wall first.</h1>
            <p class="lead">Photograph your room or your house, tap a wall, and repaint it in any colour on the card, with your own light and shadows. Then buy exactly the paint you need.</p>
            <div class="btn-row">
                <a class="btn btn-dark" href="<?php echo e(app_url('views/visualiser.php')); ?>">Try it on your wall</a>
                <a class="btn" href="<?php echo e(app_url('views/shop.php')); ?>">Shop paint</a>
            </div>
            <div class="trust"><span>Photos stay on your phone</span><span>MoMo or card</span><span>Delivery or pickup</span></div>
        </div>
        <div>
            <div class="hero-figure" data-before-after style="height:100%">
                <img src="<?php echo e(app_url('images/ui/hero-before.jpg')); ?>" alt="A house in Accra before painting">
                <img class="after" src="<?php echo e(app_url('images/ui/hero-after.jpg')); ?>" alt="The same house repainted in the visualiser">
                <span class="divider"></span>
                <span class="tag l">Before</span><span class="tag r">After · SV-402 Labadi Surf</span>
                <input type="range" min="0" max="100" value="50" aria-label="Drag to compare before and after">
            </div>
        </div>
    </div>
    <p class="hero-credit">Repainted with our visualiser. Photo: <a href="https://commons.wikimedia.org/wiki/File:House_in_Accra_2.jpg" target="_blank" rel="noopener">House in Accra 2</a> by Fquasie, CC BY-SA 4.0 (the “after” is modified, same licence).</p>
</section>

<section class="section">
    <div class="wrap">
        <div class="section-head">
            <div><h2>How it works</h2><p>From photo to paint at your door, without a single phone call.</p></div>
        </div>
        <div class="steps">
            <div class="step-card"><h3>Snap your wall</h3><p>Upload a photo of a room or the outside of your house, or start from one of ours.</p></div>
            <div class="step-card"><h3>Tap to paint</h3><p>The AI outlines the wall you tap. Flick through colours and finishes, wall by wall.</p></div>
            <div class="step-card"><h3>Get the right amount</h3><p>Enter each wall's size and we pick the cheapest mix of 1, 4 and 20 litre tins.</p></div>
            <div class="step-card"><h3>Pay and relax</h3><p>Pay with Mobile Money or card. We mix to order and deliver, or you collect.</p></div>
        </div>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <div class="section-head">
            <div><h2>Colours people are choosing</h2><p>Every colour is mixed to order in Matt, Silk or Gloss.</p></div>
            <a class="more" href="<?php echo e(app_url('views/colours.php')); ?>">See all 30 colours →</a>
        </div>
        <div class="chip-grid">
            <?php foreach ($picks as $c) { require __DIR__ . '/views/layout/colour_chip.php'; } ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="wrap"><div class="band">
        <div>
            <span class="eyebrow">The Design Studio</span>
            <h2>For interior designers, contractors and site managers</h2>
            <p>The Design Studio has supplied paint for designers' and builders' jobs for years, mostly by phone and WhatsApp. Now your team can order online, any time, with the quantities worked out and a receipt for every job.</p>
            <div class="btn-row">
                <a class="btn btn-primary" href="<?php echo e(app_url('views/studio.php')); ?>">How we work with trade</a>
                <a class="btn btn-whatsapp" href="<?php echo e(whatsapp_url('Hello Studio Visio, I have a question about a project.')); ?>" target="_blank" rel="noopener">WhatsApp the studio</a>
            </div>
        </div>
        <ul>
            <li><strong>Show clients the colour on their walls</strong>Download before-and-after images from the visualiser to share.</li>
            <li><strong>Quantities for a whole site</strong>The calculator handles many rooms, doors, windows and coats at once.</li>
            <li><strong>Any colour matched</strong>Send a fabric, tile or photo; we mix to match.</li>
        </ul>
    </div></div>
</section>

<section class="section">
    <div class="wrap">
        <div class="section-head">
            <div><h2>Shop</h2><p>Interior and exterior paint, primers, testers and everything to put it on the wall.</p></div>
            <a class="more" href="<?php echo e(app_url('views/shop.php')); ?>">Shop all →</a>
        </div>
        <div class="product-grid product-grid-4">
            <?php foreach ($products as $p) { require __DIR__ . '/views/layout/product_card.php'; } ?>
        </div>
    </div>
</section>
<?php require __DIR__ . '/views/layout/footer.php'; ?>
