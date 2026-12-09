<?php
/**
 * colours.php — the colour card, by collection, with search.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CatalogueController.php';

$cat = new CatalogueController();
$collections = $cat->collections();
$current = query_int('collection');
$q = query_str('q');
$card = $cat->colourCard($current, mb_substr($q, 0, 60));
$about = array_column($collections, 'description', 'name');

$nav = 'colours';
$page_title = 'Colour card';
require __DIR__ . '/layout/header.php';
?>
<div class="wrap page">
    <?php $crumbs = [['Colours', null]]; require __DIR__ . '/layout/breadcrumbs.php'; ?>
    <div class="page-head">
        <h1>Colour card</h1>
        <p>Thirty colours, each mixed to order in any of our paints and finishes. Tap one to see it large, buy a tester, or try it on a photo of your own wall. Need something else? <a href="<?php echo e(app_url('views/studio.php#match')); ?>">We match any colour.</a></p>
    </div>
    <?php require __DIR__ . '/layout/flash.php'; ?>
    <form class="filter-bar" method="get">
        <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Search by name or code, e.g. Volta or SV-310" style="max-width:380px">
        <?php if ($current): ?><input type="hidden" name="collection" value="<?php echo $current; ?>"><?php endif; ?>
        <button class="btn btn-sm" type="submit">Search</button>
        <?php if ($q !== ''): ?><a class="btn btn-sm btn-ghost" href="?<?php echo $current ? 'collection=' . $current : ''; ?>">Clear</a><?php endif; ?>
    </form>
    <nav class="collection-nav" aria-label="Collections">
        <a href="?" class="<?php echo $current ? '' : 'on'; ?>">All colours</a>
        <?php foreach ($collections as $k): ?>
            <a href="?collection=<?php echo (int) $k['collection_id']; ?>" class="<?php echo $current === (int) $k['collection_id'] ? 'on' : ''; ?>"><?php echo e($k['name']); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$card): ?>
        <div class="empty-state"><h2>No colours match “<?php echo e($q); ?>”</h2><p>Try another name, or ask the Design Studio to match a colour for you.</p>
            <a class="btn btn-dark" href="<?php echo e(app_url('views/studio.php#match')); ?>">Request a colour match</a></div>
    <?php endif; ?>
    <?php foreach ($card as $name => $colours): ?>
        <section class="collection-block">
            <h2><?php echo e($name); ?></h2>
            <?php if (!empty($about[$name])): ?><p><?php echo e($about[$name]); ?></p><?php endif; ?>
            <div class="chip-grid">
                <?php foreach ($colours as $c) { require __DIR__ . '/layout/colour_chip.php'; } ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/layout/footer.php'; ?>
