<?php
/**
 * colour_chip.php — one colour chip: the colour, then a white label with
 * the code and name. Expects $c (a colour row); $chipLink overrides the link.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
$href = $chipLink ?? app_url('views/colour.php?code=' . rawurlencode($c['code']));
?>
<a class="chip-card" href="<?php echo e($href); ?>">
    <span class="chip-swatch" style="background:<?php echo e($c['hex']); ?>"></span>
    <span class="chip-meta"><span><?php echo e($c['code']); ?></span><strong><?php echo e($c['name']); ?></strong></span>
</a>
