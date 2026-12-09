<?php
/**
 * flash.php — one-time messages set with flash().
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
foreach ($_SESSION['flash'] ?? [] as $f): ?>
    <div class="flash flash-<?php echo e($f['type']); ?>" role="<?php echo $f['type'] === 'error' ? 'alert' : 'status'; ?>"><?php echo e($f['text']); ?></div>
<?php endforeach;
unset($_SESSION['flash']);
