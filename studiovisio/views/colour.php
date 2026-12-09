<?php
/**
 * colour.php — one colour: large swatch, buy it in a paint, tester, try on wall.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CatalogueController.php';

$cat = new CatalogueController();
$c = $cat->getColourByCode(strtoupper(query_str('code', '', 12)));
if (!$c || !$c['is_active']) {
    http_response_code(404);
    $page_title = 'Colour not found';
    require __DIR__ . '/layout/header.php';
    echo '<div class="wrap page"><div class="empty-state"><h1>We could not find that colour</h1><p>It may have been retired from the card.</p><a class="btn btn-primary" href="' . e(app_url('views/colours.php')) . '">Browse the colour card</a></div></div>';
    require __DIR__ . '/layout/footer.php';
    exit;
}
$similar = $cat->nearestColours($c['hex'], $c['colour_id'], 5);
$paints = array_filter($cat->paintsWithSizes(), fn($p) => $p['tintable']);
$tester = $cat->testerProduct();
$self = app_url('views/colour.php?code=' . rawurlencode($c['code']));

$nav = 'colours';
$page_title = $c['name'] . ' ' . $c['code'];
require __DIR__ . '/layout/header.php';
?>
<div class="wrap page">
    <?php $crumbs = [['Colours', app_url('views/colours.php')], [$c['collection'], app_url('views/colours.php?collection=' . (int) $c['collection_id'])], [$c['code'] . ' ' . $c['name'], null]];
          require __DIR__ . '/layout/breadcrumbs.php'; ?>
    <?php require __DIR__ . '/layout/flash.php'; ?>
    <div class="colour-hero">
        <div class="colour-big" style="background:<?php echo e($c['hex']); ?>">
            <div class="chip-label"><strong><?php echo e($c['code']); ?></strong><span><?php echo e($c['name']); ?></span></div>
        </div>
        <div class="buy">
            <span class="eyebrow"><?php echo e($c['collection']); ?></span>
            <h1><?php echo e($c['code'] . ' ' . $c['name']); ?></h1>
            <p class="tagline"><?php echo e($c['description'] ?: 'Mixed to order in any of our paints, in Matt, Silk or Gloss.'); ?></p>
            <?php [$r, $g, $b] = sscanf($c['hex'], '#%02x%02x%02x'); ?>
            <dl class="colour-values">
                <dt>Code</dt><dd><?php echo e($c['code']); ?></dd>
                <dt>Collection</dt><dd><?php echo e($c['collection']); ?></dd>
                <dt>HEX</dt><dd><?php echo e(strtoupper($c['hex'])); ?></dd>
                <dt>RGB</dt><dd><?php echo "$r, $g, $b"; ?></dd>
            </dl>
            <div class="cart-row">
                <a class="btn btn-dark" href="<?php echo e(app_url('views/visualiser.php?colour=' . rawurlencode($c['code']))); ?>">Try it on your wall</a>
            </div>
            <?php if ($tester): ?>
            <form action="<?php echo e(app_url('actions/cart_add.php')); ?>" method="post" style="margin-bottom:26px">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="product_id" value="<?php echo (int) $tester['product_id']; ?>">
                <input type="hidden" name="colour_code" value="<?php echo e($c['code']); ?>">
                <input type="hidden" name="back" value="<?php echo e($self); ?>">
                <button class="btn btn-block" type="submit">Add a 250 ml tester · <?php echo money($tester['price']); ?></button>
            </form>
            <?php endif; ?>
            <div class="accordion">
                <details open>
                    <summary>Buy <?php echo e($c['name']); ?> in</summary>
                    <div class="acc-body">
                        <?php foreach ($paints as $p): ?>
                            <div class="summary-row">
                                <a href="<?php echo e(app_url('views/product.php?id=' . (int) $p['product_id'] . '&colour=' . rawurlencode($c['code']))); ?>"><?php echo e($p['name']); ?></a>
                                <span>from <?php echo money(min(array_column($p['sizes'], 'price'))); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </details>
                <details>
                    <summary>Colour on screen</summary>
                    <div class="acc-body">Screens show colours differently, and paint looks different in morning and evening light. A tester on your own wall is the surest way to choose.</div>
                </details>
            </div>
        </div>
    </div>
    <section class="section">
        <div class="section-head"><h2>Similar colours</h2></div>
        <div class="chip-grid">
            <?php foreach ($similar as $c) { require __DIR__ . '/layout/colour_chip.php'; } ?>
        </div>
    </section>
</div>
<?php require __DIR__ . '/layout/footer.php'; ?>
