<?php
/**
 * studio.php — the Design Studio: who it serves, how to reach it, colour matching.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
$form = form_state();
$nav = 'studio';
$page_title = 'Design Studio';
require __DIR__ . '/layout/header.php';
?>
<div class="wrap page">
    <?php $crumbs = [['Design Studio', null]]; require __DIR__ . '/layout/breadcrumbs.php'; ?>
    <div class="page-head">
        <span class="eyebrow">Studio Visio Design Studio</span>
        <h1>Paint for homes, design jobs and building sites</h1>
        <p>The Design Studio is the part of Studio Visio that helps people get the right paint for the job: homeowners repainting a room, interior designers presenting a scheme to a client, and contractors finishing a whole site. Until now that meant phone calls and WhatsApp messages. Everything you used to ask us for is now here, any time of day.</p>
    </div>
    <?php require __DIR__ . '/layout/flash.php'; ?>

    <div class="who-grid">
        <div class="who">
            <span class="eyebrow">Interior designers</span>
            <h3>Show the client before they commit</h3>
            <p>Paint the client's own photo in the visualiser, compare schemes wall by wall, and download the before-and-after image to send. Order testers in the same click.</p>
        </div>
        <div class="who">
            <span class="eyebrow">Contractors and painters</span>
            <h3>Order the right quantity for the site</h3>
            <p>The paint calculator takes every room's size, doors, windows and coats, and buys the cheapest mix of 1, 4 and 20 litre tins. Delivered to site, with a receipt for every job.</p>
        </div>
        <div class="who">
            <span class="eyebrow">Homeowners</span>
            <h3>Choose with confidence</h3>
            <p>See the colour on your own wall in your own light, live with a 250 ml tester for a few days, then order. Pay with Mobile Money or card.</p>
        </div>
    </div>

    <div class="grid-2 section">
        <section class="panel panel-white" id="match">
            <h2>Match a colour</h2>
            <p class="muted">Love a colour on a fabric, a tile, a magazine page or another building? Describe it and add a photo; we mix paint to match and send you a code to order with. Usually within one working day.</p>
            <?php if (!is_logged_in()): ?>
                <p class="notice">Please <a href="<?php echo e(app_url('views/login.php')); ?>">sign in</a> or <a href="<?php echo e(app_url('views/register.php')); ?>">create an account</a> so we can send you the match.</p>
            <?php else: ?>
            <form action="<?php echo e(app_url('actions/colour_request.php')); ?>" method="post" enctype="multipart/form-data" novalidate data-validate>
                <?php echo csrf_field(); ?>
                <div class="field">
                    <label for="description">What should we match?</label>
                    <textarea id="description" name="description" data-rule="request_text" required minlength="10" maxlength="1000" placeholder="e.g. The green of the kente cloth in the photo, for a living room wall in Silk. About 40 m²."><?php echo e($form['old']['description'] ?? ''); ?></textarea>
                </div>
                <div class="field">
                    <label for="photo">Photo of the sample (optional)</label>
                    <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
                    <div class="hint">JPG, PNG or WEBP up to 4 MB. Photograph it in daylight, next to a sheet of white paper if you can.</div>
                </div>
                <div class="field">
                    <label class="check"><input type="checkbox" name="use_hex" value="1"> I also have a colour on screen</label>
                    <input type="color" name="target_hex" value="#5b8fa8" aria-label="Colour on screen" style="margin-top:6px">
                </div>
                <button class="btn btn-primary" type="submit">Send to the Design Studio</button>
            </form>
            <?php endif; ?>
        </section>
        <section class="panel">
            <h2>Talk to us</h2>
            <p>Prefer to talk it through? We still answer WhatsApp and the phone, and now we can send you a link to your order or a matched colour instead of a long message.</p>
            <div class="btn-row" style="margin-bottom:18px">
                <a class="btn btn-whatsapp" href="<?php echo e(whatsapp_url('Hello Studio Visio Design Studio, ')); ?>" target="_blank" rel="noopener">WhatsApp the studio</a>
                <a class="btn" href="tel:<?php echo e(preg_replace('/[^\d+]/', '', setting('studio_phone'))); ?>">Call <?php echo e(setting('studio_phone')); ?></a>
            </div>
            <dl class="spec">
                <dt>Visit</dt><dd><?php echo e(setting('studio_address')); ?></dd>
                <dt>Hours</dt><dd><?php echo e(setting('studio_hours')); ?></dd>
                <dt>Delivery</dt><dd>Next working day in Accra, <?php echo money(setting('delivery_fee')); ?>; free over <?php echo money(setting('free_delivery_over')); ?></dd>
                <dt>Collect</dt><dd>Free from the studio once we message you it is ready</dd>
            </dl>
        </section>
    </div>
</div>
<?php require __DIR__ . '/layout/footer.php'; ?>
