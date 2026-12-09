<?php
/**
 * helpers.php — small display helpers shared by cart, checkout and receipts.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

/** Colour hex and label of a cart line, or [null, null] for lines without a colour. */
function line_colour(array $l)
{
    if (!empty($l['custom_hex'])) {
        return [$l['custom_hex'], 'Custom match ' . strtoupper($l['custom_hex'])];
    }
    if (!empty($l['colour_code'])) {
        return [$l['colour_hex'], $l['colour_name'] . ' · ' . $l['colour_code']];
    }
    return [null, null];
}

/** "Labadi Surf · SV-402 · Silk · 4 L" for a cart line. */
function line_options(array $l)
{
    [, $label] = line_colour($l);
    return implode(' · ', array_filter([$label, $l['finish_name'] ?? null, $l['size_label'] ?? null]));
}

/** The same for a stored order item. */
function item_options(array $i)
{
    $colour = $i['colour_code'] === 'CUSTOM' ? $i['colour_name']
            : ($i['colour_code'] ? $i['colour_name'] . ' · ' . $i['colour_code'] : null);
    return implode(' · ', array_filter([$colour, $i['finish'], $i['size_label']]));
}

function status_badge($status)
{
    return '<span class="status status-' . e($status) . '">' . e(ORDER_STATUSES[$status] ?? ucfirst($status)) . '</span>';
}
