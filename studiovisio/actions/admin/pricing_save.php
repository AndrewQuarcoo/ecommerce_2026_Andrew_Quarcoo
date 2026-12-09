<?php
/**
 * pricing_save.php — finish multipliers, tin sizes, delivery and contact settings.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
require_once __DIR__ . '/../../core/core.php';
$back = app_url('views/admin/pricing.php');
require __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../controllers/CatalogueController.php';

done((new CatalogueController())->savePricing(
    is_array($_POST['finish'] ?? null) ? $_POST['finish'] : [],
    is_array($_POST['setting'] ?? null) ? $_POST['setting'] : [],
    input_str($_POST, 'new_litres')
), 'Pricing and settings saved.', $back);
