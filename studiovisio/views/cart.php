<?php
/**
 * cart.php — the cart, priced at today's prices.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CartController.php';
require_once __DIR__ . '/../core/pricing.php';
require_once __DIR__ . '/layout/helpers.php';

$s = (new CartController())->summary(cart_owner());
$fee = (float) setting('delivery_fee', '0');
$freeOver = (float) setting('free_delivery_over', '0');
$nav = '';
$page_title = 'Your cart';
require __DIR__ . '/layout/header.php';
?>
<div class="wrap page">
    <?php $crumbs = [['Cart', null]]; require __DIR__ . '/layout/breadcrumbs.php'; ?>
    <div class="page-head"><h1>Your cart</h1></div>
    <?php require __DIR__ . '/layout/flash.php'; ?>
    <?php if (!$s['lines']): ?>
        <div class="panel empty-state">
            <h2>Your cart is empty</h2>
            <p>Start with a colour, or paint a photo of your wall and we will fill the cart with exactly what you need.</p>
            <div class="btn-row" style="justify-content:center">
                <a class="btn btn-primary" href="<?php echo e(app_url('views/visualiser.php')); ?>">Try on your wall</a>
                <a class="btn" href="<?php echo e(app_url('views/colours.php')); ?>">Browse colours</a>
            </div>
        </div>
    <?php else: ?>
    <div class="split">
        <div>
            <?php foreach ($s['lines'] as $l): [$hex] = line_colour($l); ?>
                <div class="cart-line">
                    <a class="cart-thumb" href="<?php echo e(app_url('views/product.php?id=' . (int) $l['product_id'])); ?>">
                        <img src="<?php echo e(product_image_url($l['image'])); ?>" alt="">
                        <?php if ($hex): ?><i style="background:<?php echo e($hex); ?>"></i><?php endif; ?>
                    </a>
                    <div>
                        <h3><?php echo e($l['product_name']); ?></h3>
                        <div class="opts"><?php echo e(line_options($l)); ?></div>
                        <?php if ($l['unit_price'] === null): ?>
                            <div class="warn">No longer available. Please remove it.</div>
                        <?php else: ?>
                            <div class="opts"><?php echo money($l['unit_price']); ?> each</div>
                        <?php endif; ?>
                    </div>
                    <form action="<?php echo e(app_url('actions/cart_update.php')); ?>" method="post" data-autosubmit>
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="cart_id" value="<?php echo (int) $l['cart_id']; ?>">
                        <div class="qty"><button type="button" data-step="-1" aria-label="One fewer">−</button><input type="number" name="qty" value="<?php echo (int) $l['qty']; ?>" min="1" max="999" aria-label="Quantity"><button type="button" data-step="1" aria-label="One more">+</button></div>
                        <noscript><button class="btn btn-sm" type="submit">Update</button></noscript>
                    </form>
                    <div class="line-total">
                        <?php echo $l['unit_price'] === null ? '–' : money($l['unit_price'] * $l['qty']); ?>
                        <form action="<?php echo e(app_url('actions/cart_remove.php')); ?>" method="post">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="cart_id" value="<?php echo (int) $l['cart_id']; ?>">
                            <button class="btn-link small" type="submit">Remove</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
            <form action="<?php echo e(app_url('actions/cart_remove.php')); ?>" method="post" style="margin-top:12px">
                <?php echo csrf_field(); ?><input type="hidden" name="all" value="1">
                <button class="btn btn-sm btn-ghost" type="submit" data-confirm="Click again to empty the cart">Empty cart</button>
            </form>
        </div>
        <aside class="panel summary sticky">
            <h2>Summary</h2>
            <div class="summary-row"><span>Items (<?php echo (int) $s['count']; ?>)</span><span><?php echo money($s['subtotal']); ?></span></div>
            <div class="summary-row"><span>Delivery in Accra</span><span><?php echo delivery_fee_for('delivery', $s['subtotal'], $fee, $freeOver) ? money($fee) : 'Free'; ?></span></div>
            <p class="small muted"><?php if ($freeOver > 0 && $s['subtotal'] < $freeOver): ?>Free delivery over <?php echo money($freeOver); ?>. <?php endif; ?>Collecting from the Design Studio is always free.</p>
            <?php if ($s['blocked']): ?>
                <p class="notice">Remove the items marked as unavailable to continue.</p>
            <?php else: ?>
                <a class="btn btn-primary btn-block" href="<?php echo e(app_url('views/checkout.php')); ?>">Checkout</a>
            <?php endif; ?>
            <div class="pay-methods"><span>MTN MoMo</span><span>Telecel Cash</span><span>AT Money</span><span>Visa</span><span>Mastercard</span></div>
        </aside>
    </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/layout/footer.php'; ?>
