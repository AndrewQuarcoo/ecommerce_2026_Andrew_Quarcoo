<?php
/**
 * register.php — create an account.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../core/core.php';
if (is_logged_in()) {
    redirect(app_url('index.php'));
}
$form = form_state();
$old = $form['old'];
$err = $form['errors'];
$field = function ($name, $label, $type = 'text', $extra = '', $hint = '') use ($old, $err) {
    $h = '<div class="field' . (isset($err[$name]) ? ' has-error' : '') . '"><label for="' . $name . '">' . $label . '</label>'
       . '<input type="' . $type . '" id="' . $name . '" name="' . $name . '" ' . $extra
       . ($type !== 'password' ? ' value="' . e($old[$name] ?? '') . '"' : '') . '>';
    if ($hint) {
        $h .= '<div class="hint">' . $hint . '</div>';
    }
    if (isset($err[$name])) {
        $h .= '<div class="field-error">' . e($err[$name]) . '</div>';
    }
    return $h . '</div>';
};
$page_title = 'Create an account';
require __DIR__ . '/layout/header.php';
?>
<div class="wrap page" style="max-width:720px">
    <div class="panel panel-white">
        <h1>Create your account</h1>
        <p class="muted">It takes a minute. We use your phone number only for delivery and order updates.</p>
        <?php require __DIR__ . '/layout/flash.php'; ?>
        <form action="<?php echo e(app_url('actions/register.php')); ?>" method="post" id="register-form" novalidate data-validate>
            <?php echo csrf_field(); ?>
            <div class="form-grid">
                <?php echo $field('full_name', 'Full name', 'text', 'data-rule="person_name" autocomplete="name" required maxlength="100"'); ?>
                <?php echo $field('email', 'Email', 'email', 'data-rule="email" autocomplete="email" required maxlength="100"'); ?>
                <?php echo $field('phone', 'Phone (MoMo or WhatsApp)', 'tel', 'data-rule="phone" autocomplete="tel" required placeholder="024 123 4567"'); ?>
                <?php echo $field('city', 'Town or city', 'text', 'data-rule="place" autocomplete="address-level2" required maxlength="60" placeholder="Accra"'); ?>
                <div class="span-2"><?php echo $field('address', 'Delivery address or landmark (optional)', 'text', 'data-rule="?address" autocomplete="street-address" maxlength="255"'); ?></div>
                <div class="field <?php echo isset($err['customer_type']) ? 'has-error' : ''; ?>">
                    <label for="customer_type">I am a…</label>
                    <select id="customer_type" name="customer_type">
                        <?php foreach (CUSTOMER_TYPES as $k => $label): ?>
                            <option value="<?php echo $k; ?>" <?php echo ($old['customer_type'] ?? '') === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($err['customer_type'])): ?><div class="field-error"><?php echo e($err['customer_type']); ?></div><?php endif; ?>
                </div>
                <?php echo $field('company', 'Company or studio (optional)', 'text', 'data-rule="?company" maxlength="100" autocomplete="organization"'); ?>
                <?php echo $field('password', 'Password', 'password', 'data-rule="password" autocomplete="new-password" required minlength="8"', 'At least 8 characters, with a letter and a number.'); ?>
                <?php echo $field('password2', 'Repeat password', 'password', 'data-rule="present" data-match="password" autocomplete="new-password" required'); ?>
            </div>
            <button class="btn btn-primary" type="submit">Create account</button>
        </form>
        <p class="small" style="margin-top:16px">Already have an account? <a href="<?php echo e(app_url('views/login.php')); ?>">Sign in</a></p>
    </div>
</div>
<?php require __DIR__ . '/layout/footer.php'; ?>
