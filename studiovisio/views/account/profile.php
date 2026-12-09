<?php
/**
 * profile.php — the customer's own details.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
require_login();
require_once __DIR__ . '/../../controllers/CustomerController.php';

$me = (new CustomerController())->getById($_SESSION['customer_id']);
$form = form_state();
$v = fn($k) => e($form['old'][$k] ?? $me[$k] ?? '');
$er = fn($k) => isset($form['errors'][$k]) ? '<div class="field-error">' . e($form['errors'][$k]) . '</div>' : '';
$page_title = 'My details';
require __DIR__ . '/../layout/header.php';
?>
<div class="wrap page" style="max-width:720px">
    <div class="panel panel-white">
        <h1>My details</h1>
        <p class="muted">Signed in as <?php echo e($me['email']); ?>.</p>
        <?php require __DIR__ . '/../layout/flash.php'; ?>
        <form action="<?php echo e(app_url('actions/profile.php')); ?>" method="post" novalidate data-validate>
            <?php echo csrf_field(); ?>
            <div class="form-grid">
                <div class="field"><label for="full_name">Full name</label><input id="full_name" name="full_name" data-rule="person_name" value="<?php echo $v('full_name'); ?>" required><?php echo $er('full_name'); ?></div>
                <div class="field"><label for="phone">Phone</label><input id="phone" type="tel" name="phone" data-rule="phone" value="<?php echo $v('phone'); ?>" required><?php echo $er('phone'); ?></div>
                <div class="field"><label for="city">Town or city</label><input id="city" name="city" data-rule="place" value="<?php echo $v('city'); ?>" required><?php echo $er('city'); ?></div>
                <div class="field"><label for="customer_type">I am a…</label><select id="customer_type" name="customer_type">
                    <?php foreach (CUSTOMER_TYPES as $k => $label): ?><option value="<?php echo $k; ?>" <?php echo ($form['old']['customer_type'] ?? $me['customer_type']) === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option><?php endforeach; ?>
                </select></div>
                <div class="field span-2"><label for="address">Delivery address or landmark</label><input id="address" name="address" data-rule="?address" value="<?php echo $v('address'); ?>"><?php echo $er('address'); ?></div>
                <div class="field span-2"><label for="company">Company or studio</label><input id="company" name="company" data-rule="?company" value="<?php echo $v('company'); ?>"><?php echo $er('company'); ?></div>
            </div>
            <button class="btn btn-primary" type="submit">Save</button>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
