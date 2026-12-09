<?php
/**
 * product_card.php — one shop tile. Expects $p (a products() row). Tools
 * get a one-click "Add to cart" on hover; paint and testers need a colour
 * first, so theirs is "Choose colour" and opens the product page.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
$href = app_url('views/product.php?id=' . (int) $p['product_id']);
?>
<div class="product-card">
    <div class="product-tile">
        <a class="tile-link" href="<?php echo e($href); ?>" tabindex="-1" aria-hidden="true">
            <img src="<?php echo e(product_image_url($p['image'])); ?>" alt="" loading="lazy">
        </a>
        <?php if ($p['kind'] === 'paint' && $p['tintable']): ?>
            <span class="flag">Any colour</span>
            <span class="swatch-row" aria-hidden="true"><i style="background:#b5532f"></i><i style="background:#d9a033"></i><i style="background:#3f8a8c"></i><i style="background:#8fb8c9"></i><i style="background:#2b3553"></i></span>
        <?php elseif ($p['kind'] === 'tester'): ?>
            <span class="flag">250 ml</span>
        <?php endif; ?>
        <div class="quick">
            <?php if ($p['kind'] === 'item'): ?>
                <form action="<?php echo e(app_url('actions/cart_add.php')); ?>" method="post">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="product_id" value="<?php echo (int) $p['product_id']; ?>">
                    <input type="hidden" name="back" value="<?php echo e($_SERVER['REQUEST_URI'] ?? app_url('views/shop.php')); ?>">
                    <button class="btn btn-dark" type="submit">Add to cart</button>
                </form>
            <?php else: ?>
                <a class="btn btn-dark" href="<?php echo e($href); ?>">Choose colour</a>
            <?php endif; ?>
        </div>
    </div>
    <a class="product-name" href="<?php echo e($href); ?>"><?php echo e($p['name']); ?></a>
    <span class="price"><?php echo $p['kind'] === 'paint' ? 'From ' : ''; ?><?php echo money($p['from_price']); ?></span>
</div>
