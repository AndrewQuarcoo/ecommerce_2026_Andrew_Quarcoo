<?php
/**
 * shop.php — the shop: search and filters on the left (category, use,
 * type), sort on the right, product tiles in a grid. A search also lists
 * matching colours above the products.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CatalogueController.php';

$cat = new CatalogueController();
$categories = $cat->categories();
$f = [
    'cat'  => query_int('cat'),
    'q'    => query_str('q'),
    'use'  => query_str('use', '', 30),
    'type' => query_str('type', '', 30),
    'sort' => query_str('sort', 'featured', 20),
];
$products = $cat->shopProducts($f['cat'], $f['q'], $f['use'], $f['type'], $f['sort']);
$colours = $f['q'] !== '' ? $cat->colours(0, $f['q']) : [];

$uses  = ['interior' => 'Interior', 'exterior' => 'Exterior'];
$types = ['paint' => 'Paint', 'tester' => 'Testers', 'item' => 'Tools & accessories'];
$sorts = ['featured' => 'Featured items', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'name' => 'Name: A to Z'];

/** This page's URL with one filter changed (null removes it). */
$link = function ($key, $value) use ($f) {
    $q = $f;
    $q[$key] = $value;
    $q = array_filter($q, fn($v, $k) => $v !== '' && $v !== 0 && $v !== null && !($k === 'sort' && $v === 'featured'), ARRAY_FILTER_USE_BOTH);
    return app_url('views/shop.php') . ($q ? '?' . http_build_query($q) : '');
};
$catName = '';
foreach ($categories as $k) {
    if ((int) $k['cat_id'] === $f['cat']) {
        $catName = $k['name'];
    }
}
$title = $f['q'] !== '' ? 'Search: ' . $f['q'] : ($catName ?: 'Shop');

$nav = 'shop';
$page_title = $title;
require __DIR__ . '/layout/header.php';
$crumbs = $catName ? [['Shop', app_url('views/shop.php')], [$catName, null]] : [['Shop', null]];
?>
<div class="wrap page">
    <?php require __DIR__ . '/layout/breadcrumbs.php'; ?>
    <?php require __DIR__ . '/layout/flash.php'; ?>
    <div class="page-title-row">
        <h1><?php echo e($title); ?></h1>
        <form class="sort" method="get">
            <?php foreach (['cat', 'q', 'use', 'type'] as $k): if ($f[$k] !== '' && $f[$k] !== 0): ?>
                <input type="hidden" name="<?php echo $k; ?>" value="<?php echo e($f[$k]); ?>">
            <?php endif; endforeach; ?>
            <label class="sr-only" for="sort">Sort by</label>
            <select id="sort" name="sort" data-autosubmit-select>
                <?php foreach ($sorts as $k => $label): ?><option value="<?php echo $k; ?>" <?php echo $f['sort'] === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option><?php endforeach; ?>
            </select>
            <noscript><button class="btn btn-sm" type="submit">Sort</button></noscript>
        </form>
    </div>
    <div class="shop-layout">
        <aside class="shop-side">
            <form class="side-search" method="get" role="search">
                <input type="search" name="q" value="<?php echo e($f['q']); ?>" placeholder="Type to search" aria-label="Search the shop">
                <button type="submit" aria-label="Search"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="m15.5 15.5 5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>
            </form>
            <details class="filter" <?php echo $f['cat'] ? 'open' : ''; ?>>
                <summary>Category</summary>
                <div class="filter-options">
                    <?php foreach ($categories as $k): $on = $f['cat'] === (int) $k['cat_id']; ?>
                        <a class="<?php echo $on ? 'on' : ''; ?>" href="<?php echo e($link('cat', $on ? 0 : (int) $k['cat_id'])); ?>"><span><?php echo e($k['name']); ?></span><span class="muted"><?php echo (int) $k['products']; ?></span></a>
                    <?php endforeach; ?>
                </div>
            </details>
            <details class="filter" <?php echo $f['use'] ? 'open' : ''; ?>>
                <summary>Use</summary>
                <div class="filter-options">
                    <?php foreach ($uses as $k => $label): $on = $f['use'] === $k; ?>
                        <a class="<?php echo $on ? 'on' : ''; ?>" href="<?php echo e($link('use', $on ? '' : $k)); ?>"><span><?php echo e($label); ?></span></a>
                    <?php endforeach; ?>
                </div>
            </details>
            <details class="filter" <?php echo $f['type'] ? 'open' : ''; ?>>
                <summary>Product type</summary>
                <div class="filter-options">
                    <?php foreach ($types as $k => $label): $on = $f['type'] === $k; ?>
                        <a class="<?php echo $on ? 'on' : ''; ?>" href="<?php echo e($link('type', $on ? '' : $k)); ?>"><span><?php echo e($label); ?></span></a>
                    <?php endforeach; ?>
                </div>
            </details>
            <details class="filter">
                <summary>Colour</summary>
                <div class="filter-options">
                    <?php foreach ($cat->collections() as $k): ?>
                        <a href="<?php echo e(app_url('views/colours.php?collection=' . (int) $k['collection_id'])); ?>"><span><?php echo e($k['name']); ?></span><span class="muted"><?php echo (int) $k['colours']; ?></span></a>
                    <?php endforeach; ?>
                </div>
            </details>
        </aside>
        <div>
            <?php $active = array_filter(['cat' => $catName, 'use' => $uses[$f['use']] ?? '', 'type' => $types[$f['type']] ?? '', 'q' => $f['q'] !== '' ? '“' . $f['q'] . '”' : '']); ?>
            <?php if ($active): ?>
                <div class="active-filters">
                    <?php foreach ($active as $k => $label): ?><a href="<?php echo e($link($k, $k === 'cat' ? 0 : '')); ?>"><?php echo e($label); ?></a><?php endforeach; ?>
                    <a href="<?php echo e(app_url('views/shop.php')); ?>" style="border:0;text-decoration:underline">Clear all</a>
                </div>
            <?php endif; ?>
            <?php if ($colours): ?>
                <div class="section-head" style="margin-top:0"><h2>Colours</h2></div>
                <div class="chip-grid" style="margin-bottom:48px">
                    <?php foreach ($colours as $c) { require __DIR__ . '/layout/colour_chip.php'; } ?>
                </div>
                <?php if ($products): ?><div class="section-head"><h2>Products</h2></div><?php endif; ?>
            <?php endif; ?>
            <?php if ($products): ?>
                <p class="result-count"><?php echo count($products); ?> product<?php echo count($products) === 1 ? '' : 's'; ?></p>
                <div class="product-grid">
                    <?php foreach ($products as $p) { require __DIR__ . '/layout/product_card.php'; } ?>
                </div>
            <?php elseif (!$colours): ?>
                <div class="empty-state"><h2>Nothing found</h2><p>Try another word, or clear the filters.</p>
                    <a class="btn" href="<?php echo e(app_url('views/shop.php')); ?>">Clear all</a></div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/layout/footer.php'; ?>
