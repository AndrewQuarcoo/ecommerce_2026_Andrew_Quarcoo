<?php
/**
 * breadcrumbs.php — HOME › … trail. Expects $crumbs = [[label, url|null], ...].
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
?>
<nav class="breadcrumb" aria-label="Breadcrumb">
    <a href="<?php echo e(app_url('index.php')); ?>">Home</a>
    <?php foreach ($crumbs as [$label, $url]): ?>
        <span aria-hidden="true">›</span>
        <?php if ($url): ?><a href="<?php echo e($url); ?>"><?php echo e($label); ?></a><?php else: ?><span aria-current="page"><?php echo e($label); ?></span><?php endif; ?>
    <?php endforeach; ?>
</nav>
