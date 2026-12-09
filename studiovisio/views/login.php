<?php
/**
 * login.php — sign in.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
if (is_logged_in()) {
    redirect(app_url('index.php'));
}
$form = form_state();
$page_title = 'Sign in';
require __DIR__ . '/layout/header.php';
?>
<div class="wrap page" style="max-width:480px">
    <div class="panel panel-white">
        <h1>Sign in</h1>
        <p class="muted">To check out, track orders and request colour matches.</p>
        <?php require __DIR__ . '/layout/flash.php'; ?>
        <form action="<?php echo e(app_url('actions/login.php')); ?>" method="post" novalidate data-validate>
            <?php echo csrf_field(); ?>
            <div class="field <?php echo isset($form['errors']['email']) ? 'has-error' : ''; ?>">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" data-rule="email" autocomplete="email" required value="<?php echo e($form['old']['email'] ?? ''); ?>">
                <?php if (isset($form['errors']['email'])): ?><div class="field-error"><?php echo e($form['errors']['email']); ?></div><?php endif; ?>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" data-rule="present" autocomplete="current-password" required>
            </div>
            <button class="btn btn-primary btn-block" type="submit">Sign in</button>
        </form>
        <p class="small" style="margin-top:16px">New to Studio Visio? <a href="<?php echo e(app_url('views/register.php')); ?>">Create an account</a> (your cart comes with you).</p>
    </div>
</div>
<?php require __DIR__ . '/layout/footer.php'; ?>
