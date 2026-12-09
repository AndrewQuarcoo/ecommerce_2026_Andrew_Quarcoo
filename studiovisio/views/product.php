<?php
/**
 * product.php — one product. Gallery on the left (the tin, the chosen
 * colour as a chip, the colour on a wall); on the right the name, price,
 * options (colour, finish, tin size), quantity and Add to cart, then the
 * description and details. "Discover more" and a details table follow.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CatalogueController.php';

$cat = new CatalogueController();
$p = $cat->getProduct(query_int('id'));
if (!$p || !$p['is_active']) {
    http_response_code(404);
    $page_title = 'Product not found';
    require __DIR__ . '/layout/header.php';
    echo '<div class="wrap page"><div class="empty-state"><h1>Product not found</h1><p>It may no longer be sold.</p><a class="btn btn-dark" href="' . e(app_url('views/shop.php')) . '">Back to the shop</a></div></div>';
    require __DIR__ . '/layout/footer.php';
    exit;
}
$isPaint = $p['kind'] === 'paint';
$needsColour = $p['kind'] === 'tester' || ($isPaint && $p['tintable']);
$sizes = $isPaint ? $cat->productSizes($p['product_id']) : [];
$finishes = $isPaint && $p['tintable'] ? $cat->finishes() : [];
$card = $needsColour ? $cat->colourCard() : [];
$preset = $needsColour ? ($cat->getColourByCode(strtoupper(query_str('colour', '', 12))) ?: $cat->getColourByCode('SV-402')) : false;
$related = array_slice(array_filter($cat->products((int) $p['cat_id']), fn($r) => (int) $r['product_id'] !== (int) $p['product_id']), 0, 4);
if (count($related) < 4) {
    $related = array_slice(array_merge($related, array_filter($cat->products(), fn($r) => (int) $r['product_id'] !== (int) $p['product_id'] && (int) $r['cat_id'] !== (int) $p['cat_id'])), 0, 4);
}
$self = app_url('views/product.php?id=' . (int) $p['product_id']);
$from = $p['price'] ?? ($sizes[0]['price'] ?? 0);
$coverage = rtrim(rtrim((string) $p['coverage'], '0'), '.');
$tagline = match (true) {
    $isPaint && (bool) $p['tintable'] => 'Mixed to order in any colour on the card, in ' . implode(', ', array_column($finishes, 'name')) . '.',
    $isPaint                          => 'The first coat for new plaster and blocks, so your colour goes further.',
    $p['kind'] === 'tester'           => 'Live with a colour on your own wall before you commit.',
    default                           => 'Everything you need to put the colour on the wall.',
};
$surface = ['interior' => 'Interior walls and ceilings', 'exterior' => 'Exterior walls, fences and shopfronts', 'both' => 'Inside and outside'][$p['surface'] ?? ''] ?? null;

$nav = 'shop';
$page_title = $p['name'];
require __DIR__ . '/layout/header.php';
$crumbs = [['Shop', app_url('views/shop.php')], [$p['category'], app_url('views/shop.php?cat=' . (int) $p['cat_id'])], [$p['name'], null]];
?>
<div class="wrap page">
    <?php require __DIR__ . '/layout/breadcrumbs.php'; ?>
    <?php require __DIR__ . '/layout/flash.php'; ?>
    <div class="product-page">
        <div class="gallery">
            <div class="thumbs" role="group" aria-label="Pictures">
                <button type="button" data-view="product" aria-pressed="true" aria-label="Product"><img src="<?php echo e(product_image_url($p['image'])); ?>" alt=""></button>
                <?php if ($needsColour): ?>
                    <button type="button" data-view="colour" aria-pressed="false" aria-label="The colour"><span class="thumb-colour" data-thumb-colour style="background:<?php echo e($preset['hex']); ?>"></span></button>
                    <button type="button" data-view="room" aria-pressed="false" aria-label="On a wall"><img src="<?php echo e(app_url('images/ui/hero-after.jpg')); ?>" alt=""></button>
                <?php endif; ?>
            </div>
            <div class="stage">
                <img class="stage-product" data-stage="product" src="<?php echo e(product_image_url($p['image'])); ?>" alt="<?php echo e($p['name']); ?>">
                <?php if ($needsColour): ?>
                    <div class="stage-colour" data-stage="colour" hidden style="background:<?php echo e($preset['hex']); ?>">
                        <div class="chip-label"><strong data-colour-code><?php echo e($preset['code']); ?></strong><span data-colour-name><?php echo e($preset['name']); ?></span></div>
                    </div>
                    <img class="stage-room" data-stage="room" hidden src="<?php echo e(app_url('images/ui/hero-after.jpg')); ?>" alt="A house repainted with the Studio Visio visualiser">
                    <a class="stage-note" data-stage="room" hidden href="<?php echo e(app_url('views/visualiser.php')); ?>">Try it on your own wall →</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="buy">
            <h1><?php echo e($p['name']); ?></h1>
            <p class="tagline"><?php echo e($tagline); ?></p>
            <p class="big-price"><span id="unit-price"><?php echo money($from); ?></span> <small><?php echo $isPaint ? 'per tin' : 'each'; ?></small></p>

            <form id="buy" action="<?php echo e(app_url('actions/cart_add.php')); ?>" method="post">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="product_id" value="<?php echo (int) $p['product_id']; ?>">
                <input type="hidden" name="back" value="<?php echo e($self); ?>">

                <?php if ($needsColour): ?>
                <div class="option-block">
                    <label for="colour_code">Colour <span class="tint-preview" id="tint-preview"><i style="background:<?php echo e($preset['hex']); ?>"></i><span><?php echo e($preset['name'] . ' · ' . $preset['code']); ?></span></span></label>
                    <select name="colour_code" id="colour_code">
                        <option value="">Custom match: pick any colour below</option>
                        <?php foreach ($card as $name => $colours): ?>
                            <optgroup label="<?php echo e($name); ?>">
                            <?php foreach ($colours as $c): ?>
                                <option value="<?php echo e($c['code']); ?>" data-hex="<?php echo e($c['hex']); ?>" data-name="<?php echo e($c['name']); ?>" <?php echo $preset['code'] === $c['code'] ? 'selected' : ''; ?>><?php echo e($c['name'] . ' · ' . $c['code']); ?></option>
                            <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <div class="colour-picker" id="picker" hidden></div>
                    <div class="match" id="custom-row">
                        <input type="color" name="custom_hex" id="custom_hex" value="#5b8fa8" aria-label="Custom colour">
                        <span class="small muted">Or pick any colour and we mix to match. For an exact match, <a href="<?php echo e(app_url('views/studio.php#match')); ?>">send us a sample</a>.</span>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($finishes): ?>
                <div class="option-block">
                    <span class="label">Finish</span>
                    <div class="pills">
                        <?php foreach ($finishes as $i => $f): ?>
                            <label class="pill" title="<?php echo e($f['description']); ?>"><input type="radio" name="finish_id" value="<?php echo (int) $f['finish_id']; ?>" data-mult="<?php echo e($f['multiplier']); ?>" <?php echo $i === 0 ? 'checked' : ''; ?>><span><?php echo e($f['name']); ?><small><?php echo (float) $f['multiplier'] === 1.0 ? 'Standard price' : '+' . round(($f['multiplier'] - 1) * 100) . '%'; ?></small></span></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($sizes): ?>
                <div class="option-block">
                    <span class="label">Tin size</span>
                    <div class="pills">
                        <?php foreach ($sizes as $i => $s): ?>
                            <label class="pill"><input type="radio" name="size_id" value="<?php echo (int) $s['size_id']; ?>" data-price="<?php echo e($s['price']); ?>" data-litres="<?php echo e($s['litres']); ?>" <?php echo $i === 0 ? 'checked' : ''; ?>><span><?php echo e($s['label']); ?><small data-size-price><?php echo money($s['price']); ?></small></span></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="cart-row">
                    <div class="qty"><button type="button" data-step="-1" aria-label="One fewer">−</button><input type="number" id="qty" name="qty" value="1" min="1" max="999" aria-label="Quantity"><button type="button" data-step="1" aria-label="One more">+</button></div>
                    <button class="btn btn-dark" type="submit">Add to cart</button>
                </div>
                <div class="buy-total"><span>Total</span><strong id="total" data-unit="<?php echo e($from); ?>"><?php echo money($from); ?></strong></div>
                <button class="btn btn-block" type="submit" name="then" value="cart">Buy now</button>
                <?php if ($isPaint): ?>
                    <p class="buy-note" style="margin-top:14px">Not sure how much? <a href="<?php echo e(app_url('views/calculator.php')); ?>">Use the paint calculator</a> or <a href="<?php echo e(app_url('views/visualiser.php')); ?>">paint a photo of your wall</a> and we will work it out.</p>
                <?php endif; ?>
            </form>

            <p class="buy-desc"><?php echo e($p['description']); ?></p>

            <div class="accordion">
                <?php if ($isPaint): ?>
                <details open>
                    <summary>Features</summary>
                    <div class="acc-body"><ul>
                        <?php if ($p['tintable']): ?><li>Mixed to order in any of <?php echo count($cat->colours()); ?> colours, or matched to your sample</li><?php endif; ?>
                        <li>About <?php echo e($coverage); ?> m² per litre per coat</li>
                        <li><?php echo e($surface); ?></li>
                        <li>Sold in <?php echo e(implode(', ', array_column($sizes, 'label'))); ?> tins; bigger tins cost less per litre</li>
                    </ul></div>
                </details>
                <details>
                    <summary>How much do I need?</summary>
                    <div class="acc-body">Measure each wall (width × height), take off about 1.9 m² per door and 1.5 m² per window, multiply by the number of coats (usually 2) and divide by <?php echo e($coverage); ?>. Or let the <a href="<?php echo e(app_url('views/calculator.php')); ?>">paint calculator</a> do it and choose the cheapest tins.</div>
                </details>
                <?php endif; ?>
                <details>
                    <summary>Delivery &amp; pickup</summary>
                    <div class="acc-body">Paint is mixed to order and ready the next working day. Delivery in Accra is <?php echo money(setting('delivery_fee')); ?>, free over <?php echo money(setting('free_delivery_over')); ?>. Collecting from the Design Studio is always free. <a href="<?php echo e(app_url('views/policies.php#delivery')); ?>">Delivery and returns</a></div>
                </details>
                <details>
                    <summary>Questions?</summary>
                    <div class="acc-body">The Design Studio answers on WhatsApp during opening hours (<?php echo e(setting('studio_hours')); ?>). <a href="<?php echo e(whatsapp_url('Hello Studio Visio, a question about ' . $p['name'] . ': ')); ?>" target="_blank" rel="noopener">Message us about this product</a>.</div>
                </details>
            </div>
        </div>
    </div>

    <?php if ($related): ?>
    <section class="section">
        <div class="section-head"><h2>Discover more</h2></div>
        <div class="product-grid product-grid-4">
            <?php foreach ($related as $p2) { $keep = $p; $p = $p2; require __DIR__ . '/layout/product_card.php'; $p = $keep; } ?>
        </div>
    </section>
    <?php endif; ?>

    <section class="section">
        <div class="section-head"><h2>Product details</h2></div>
        <table class="details-table">
            <tr><th>Category</th><td><?php echo e($p['category']); ?></td></tr>
            <?php if ($surface): ?><tr><th>Use</th><td><?php echo e($surface); ?></td></tr><?php endif; ?>
            <?php if ($isPaint): ?>
                <tr><th>Coverage</th><td>About <?php echo e($coverage); ?> m² per litre per coat</td></tr>
                <tr><th>Colours</th><td><?php echo $p['tintable'] ? 'Any on the card, or custom-matched' : 'White'; ?></td></tr>
                <?php if ($finishes): ?><tr><th>Finishes</th><td><?php echo e(implode(', ', array_column($finishes, 'name'))); ?></td></tr><?php endif; ?>
                <tr><th>Tin sizes</th><td><?php echo e(implode(', ', array_map(fn($s) => $s['label'] . ' (' . money($s['price']) . ')', $sizes))); ?></td></tr>
            <?php elseif ($p['kind'] === 'tester'): ?>
                <tr><th>Size</th><td>250 ml, enough for a 1 m² patch, two coats</td></tr>
            <?php endif; ?>
            <tr><th>Made to order</th><td><?php echo $needsColour ? 'Yes, mixed by the Design Studio' : 'No, from stock'; ?></td></tr>
        </table>
    </section>
</div>
<script src="<?php echo e(app_url('js/product.js')); ?>?v=3"></script>
<?php require __DIR__ . '/layout/footer.php'; ?>
