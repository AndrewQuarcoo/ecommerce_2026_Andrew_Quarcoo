<?php
/**
 * policies.php — delivery, returns and privacy, in plain words.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
$page_title = 'Delivery, returns & privacy';
require __DIR__ . '/layout/header.php';
?>
<div class="wrap page">
    <?php $crumbs = [['Customer service', null]]; require __DIR__ . '/layout/breadcrumbs.php'; ?>
    <h1>Delivery, returns &amp; privacy</h1>
    <div class="prose">
        <h2 id="delivery">Delivery and pickup</h2>
        <p>Paint is mixed to order by the Design Studio. Orders paid by 3 pm are usually ready the next working day.</p>
        <ul>
            <li><strong>Delivery in Accra:</strong> <?php echo money(setting('delivery_fee')); ?>, free on orders over <?php echo money(setting('free_delivery_over')); ?>. The rider calls the number you give at checkout.</li>
            <li><strong>Pickup:</strong> always free, from <?php echo e(setting('studio_address')); ?> (<?php echo e(setting('studio_hours')); ?>). We message you when it is ready.</li>
            <li>Your order page shows each step: paid, being mixed, ready, delivered.</li>
        </ul>
        <h2 id="returns">Returns</h2>
        <p>Tools and untinted primer can be returned unopened within 14 days for a refund. Paint mixed to a colour is made for you and cannot be returned, unless it does not match the colour you ordered; tell us within 7 days and we will remix it. That is why we sell 250 ml testers: try the colour on your wall first.</p>
        <h2 id="privacy">Privacy</h2>
        <ul>
            <li><strong>Your wall photos never leave your device.</strong> The visualiser runs in your browser; nothing is uploaded.</li>
            <li>Photos you send for a colour match are seen only by you and the Design Studio, with location data removed.</li>
            <li>We keep your name, phone, email and address to deliver orders and answer you. We do not sell or share them.</li>
            <li>Payments are handled by Paystack; we never see your card number or Mobile Money PIN.</li>
        </ul>
        <p>Questions? <a href="<?php echo e(whatsapp_url('Hello Studio Visio, ')); ?>" target="_blank" rel="noopener">WhatsApp the studio</a> or call <?php echo e(setting('studio_phone')); ?>.</p>
    </div>
</div>
<?php require __DIR__ . '/layout/footer.php'; ?>
