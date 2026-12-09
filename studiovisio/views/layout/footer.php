<?php /* AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md. */ ?>
</main>
<footer class="site-footer">
    <div class="wrap footer-grid">
        <div class="footer-lead">
            <h2>Not sure which colour?</h2>
            <p>Try it on a photo of your own wall, <a href="<?php echo e(app_url('views/visualiser.php')); ?>">right here</a>.<br>
               Have a sample you love? <a href="<?php echo e(app_url('views/studio.php#match')); ?>">We will match it</a>.<br>
               Rather talk? <a href="<?php echo e(whatsapp_url('Hello Studio Visio, ')); ?>" target="_blank" rel="noopener">WhatsApp the Design Studio</a>.</p>
        </div>
        <div>
            <h4>Shop</h4>
            <a href="<?php echo e(app_url('views/shop.php?cat=1')); ?>">Interior paint</a>
            <a href="<?php echo e(app_url('views/shop.php?cat=2')); ?>">Exterior paint</a>
            <a href="<?php echo e(app_url('views/shop.php?cat=4')); ?>">Testers</a>
            <a href="<?php echo e(app_url('views/shop.php?cat=5')); ?>">Tools</a>
            <a href="<?php echo e(app_url('views/colours.php')); ?>">Colour card</a>
        </div>
        <div>
            <h4>Design Studio</h4>
            <a href="<?php echo e(app_url('views/studio.php')); ?>">Designers &amp; contractors</a>
            <a href="<?php echo e(app_url('views/studio.php#match')); ?>">Colour matching</a>
            <a href="<?php echo e(app_url('views/calculator.php')); ?>">Paint calculator</a>
            <a href="<?php echo e(app_url('views/visualiser.php')); ?>">Wall visualiser</a>
        </div>
        <div>
            <h4>Customer service</h4>
            <a href="<?php echo e(app_url('views/account/orders.php')); ?>">My orders</a>
            <a href="<?php echo e(app_url('views/policies.php#delivery')); ?>">Delivery &amp; pickup</a>
            <a href="<?php echo e(app_url('views/policies.php#returns')); ?>">Returns</a>
            <a href="<?php echo e(app_url('views/policies.php#privacy')); ?>">Privacy</a>
            <a href="tel:<?php echo e(preg_replace('/[^\d+]/', '', setting('studio_phone'))); ?>"><?php echo e(setting('studio_phone')); ?></a>
        </div>
    </div>
    <div class="wrap footer-base">
        <span class="logo-word">STUDIO VISIO</span>
        <span>© <?php echo date('Y'); ?> Studio Visio · <?php echo e(setting('studio_address')); ?> · <?php echo e(setting('studio_hours')); ?></span>
        <span>Colours on screen are a guide: try a tester before you paint.</span>
    </div>
</footer>
<script src="<?php echo e(app_url('js/app.js')); ?>?v=3"></script>
<script type="module" src="<?php echo e(app_url('js/validate.js')); ?>?v=1"></script>
</body>
</html>
