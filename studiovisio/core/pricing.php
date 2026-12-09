<?php
/**
 * pricing.php — how much paint to buy, as pure functions.
 *
 * The same arithmetic runs in the browser (js/visualiser/engine.js:
 * wallArea, tinsFor) so the visualiser and calculator can show prices
 * instantly; this copy is the one that counts, because the server never
 * trusts a tin count or price sent by the browser. tests/parity.mjs checks
 * both give the same answers on 500 random cases.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

const DOOR_M2   = 1.9;   // a standard door, 0.9 × 2.1 m
const WINDOW_M2 = 1.5;   // a typical window

/** Paintable area of a wall in m²: width × height minus doors and windows. */
function wall_area($w, $h, $doors = 0, $windows = 0)
{
    return max(0.0, $w * $h - $doors * DOOR_M2 - $windows * WINDOW_M2);
}

/** Litres for an area, a number of coats and a coverage (m² per litre). */
function litres_for($area, $coats, $coverage)
{
    return $coverage > 0 ? $area * $coats / $coverage : 0.0;
}

/**
 * The cheapest mix of tins holding at least $litres.
 *
 * Unbounded knapsack over whole litres: best[v] is the cheapest way to hold
 * exactly v litres; the answer is the cheapest best[v] for v ≥ need. Up to
 * 20 L of overshoot is considered, because one 20 L tin can be cheaper than
 * 16 L made of 4 L tins.
 *
 * @param float $litres litres needed
 * @param array $tins   list of ['size_id' => int, 'litres' => float, 'price' => float]
 * @return array ['tins' => [size_id => qty], 'cost' => float, 'litres' => int]
 */
function tins_for($litres, array $tins)
{
    $need = (int) ceil($litres - 1e-9);
    $tins = array_values(array_filter($tins, fn($t) => $t['litres'] >= 1 && $t['price'] > 0));
    if ($need <= 0 || !$tins) {
        return ['tins' => [], 'cost' => 0.0, 'litres' => 0];
    }
    $limit = $need + 20;
    $best  = array_fill(0, $limit + 1, null);
    $best[0] = ['cost' => 0.0, 'tins' => []];
    for ($v = 1; $v <= $limit; $v++) {
        foreach ($tins as $t) {
            $l = (int) round($t['litres']);
            if ($v - $l < 0 || $best[$v - $l] === null) {
                continue;
            }
            $cost = $best[$v - $l]['cost'] + $t['price'];
            if ($best[$v] === null || $cost < $best[$v]['cost'] - 1e-9) {
                $mix = $best[$v - $l]['tins'];
                $mix[$t['size_id']] = ($mix[$t['size_id']] ?? 0) + 1;
                $best[$v] = ['cost' => $cost, 'tins' => $mix];
            }
        }
    }
    $pick = null;
    $pickV = 0;
    for ($v = $need; $v <= $limit; $v++) {
        if ($best[$v] !== null && ($pick === null || $best[$v]['cost'] < $pick['cost'] - 1e-9)) {
            $pick  = $best[$v];
            $pickV = $v;
        }
    }
    return $pick === null
        ? ['tins' => [], 'cost' => 0.0, 'litres' => 0]
        : ['tins' => $pick['tins'], 'cost' => round($pick['cost'], 2), 'litres' => $pickV];
}

/** Price of one tin in a finish: the tin's base price × the finish multiplier. */
function tin_price($basePrice, $multiplier)
{
    return round($basePrice * $multiplier, 2);
}

/**
 * Delivery fee for an order: free for pickup and over the threshold.
 * A threshold of 0 means delivery is never free.
 */
function delivery_fee_for($fulfilment, $subtotal, $fee, $freeOver)
{
    if ($fulfilment === 'pickup') {
        return 0.0;
    }
    return ($freeOver > 0 && $subtotal >= $freeOver) ? 0.0 : (float) $fee;
}
