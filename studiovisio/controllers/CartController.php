<?php
/**
 * CartController.php — what may go in a cart, and turning a painted wall
 * plan from the visualiser or calculator into tins.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

require_once __DIR__ . '/../classes/Cart.php';
require_once __DIR__ . '/../classes/Catalogue.php';
require_once __DIR__ . '/../core/pricing.php';

class CartController
{
    private $cart;
    private $cat;

    public function __construct()
    {
        $this->cart = new Cart();
        $this->cat  = new Catalogue();
    }

    public function lines($owner)
    {
        return $this->cart->lines($owner);
    }

    public function count($owner)
    {
        return $this->cart->count($owner);
    }

    /** Subtotal of the lines that can be bought, and whether any cannot. */
    public function summary($owner)
    {
        $lines = $this->cart->lines($owner);
        $subtotal = 0.0;
        $blocked = false;
        foreach ($lines as $l) {
            if ($l['unit_price'] === null) {
                $blocked = true;
                continue;
            }
            $subtotal += $l['unit_price'] * $l['qty'];
        }
        return ['lines' => $lines, 'subtotal' => round($subtotal, 2), 'blocked' => $blocked,
                'count' => array_sum(array_column($lines, 'qty'))];
    }

    public function hash($owner)
    {
        return $this->cart->hash($owner);
    }

    /**
     * Add one line after checking it is something we can actually sell:
     *  paint   needs a tin size it is stocked in; tintable paint needs a
     *          colour (from the card or a custom match) and a finish.
     *  tester  needs a colour.
     *  item    takes no options.
     * @return array ['success' => bool, 'error' => string]
     */
    public function add($owner, $productId, $colourCode, $customHex, $finishId, $sizeId, $qty)
    {
        $p = $this->cat->getProduct((int) $productId);
        if (!$p || !$p['is_active']) {
            return ['success' => false, 'error' => 'That product is not available.'];
        }
        if (!is_int($qty) || $qty < 1 || $qty > 999) {
            return ['success' => false, 'error' => 'Quantity must be a whole number from 1 to 999.'];
        }
        // Colour inputs must be plain strings: a code like SV-402, or #rrggbb.
        if (($colourCode !== null && !is_string($colourCode)) || ($customHex !== null && !is_string($customHex))) {
            return ['success' => false, 'error' => 'Choose a colour.'];
        }
        $colourCode = strtoupper(clean_text((string) $colourCode) ?? '#');
        if ($colourCode !== '' && !preg_match('/^[A-Z]{1,4}-?\d{1,6}$/', $colourCode)) {
            return ['success' => false, 'error' => 'That colour is not on the card.'];
        }

        $colourId = null;
        $hex = null;
        $needsColour = $p['kind'] === 'tester' || ($p['kind'] === 'paint' && $p['tintable']);
        if ($needsColour) {
            if ($colourCode !== '' && $colourCode !== null) {
                $c = $this->cat->getColourByCode($colourCode);
                if (!$c || !$c['is_active']) {
                    return ['success' => false, 'error' => 'That colour is not on the card.'];
                }
                $colourId = (int) $c['colour_id'];
            } else {
                $hex = clean_hex($customHex);
                if ($hex === null) {
                    return ['success' => false, 'error' => 'Choose a colour.'];
                }
            }
        }

        $fId = null;
        $sId = null;
        if ($p['kind'] === 'paint') {
            if ($p['tintable']) {
                if (!$this->cat->getFinish((int) $finishId)) {
                    return ['success' => false, 'error' => 'Choose a finish.'];
                }
                $fId = (int) $finishId;
            }
            $sizes = array_column($this->cat->productSizes($p['product_id']), null, 'size_id');
            if (!isset($sizes[(int) $sizeId])) {
                return ['success' => false, 'error' => 'Choose a tin size.'];
            }
            $sId = (int) $sizeId;
        }

        $key = implode('|', ['p' . $p['product_id'], 'c' . $colourId, 'h' . $hex, 'f' . $fId, 's' . $sId]);
        $this->cart->add($owner, $key, (int) $p['product_id'], $colourId, $hex, $fId, $sId, $qty);
        return ['success' => true];
    }

    /**
     * Turn a paint plan into cart lines, pricing it here rather than trusting
     * the browser's figures. Each item is one colour in one paint and finish
     * with the litres its walls need; the cheapest mix of tins is worked out
     * again server-side. Testers are one pot per colour.
     *
     * @param array $items   [{product_id, colour_code|custom_hex, finish, litres}]
     * @param array $testers [{colour_code|custom_hex}]
     * @return array ['success', 'error', 'added' => lines added]
     */
    public function addPlan($owner, array $items, array $testers)
    {
        if (count($items) > 20 || count($testers) > 20) {
            return ['success' => false, 'error' => 'That plan is too large. Split it into smaller orders.'];
        }
        $finishes = array_column($this->cat->finishes(), null, 'name');
        $planned = [];
        // JSON from the page: every value must be the type it claims to be,
        // so ["x"] is never read as product 1 or as one litre.
        $isId = fn($v) => (is_int($v) && $v > 0) || (is_string($v) && preg_match('/^[1-9]\d{0,9}$/', $v));
        $isText = fn($v) => $v === null || is_string($v);
        foreach (array_merge($items, $testers) as $it) {
            if (!$isText($it['colour_code'] ?? null) || !$isText($it['custom_hex'] ?? null) || !$isText($it['finish'] ?? null)) {
                return ['success' => false, 'error' => 'Bad request.'];
            }
        }
        foreach ($items as $it) {
            if (!$isId($it['product_id'] ?? null)
                || !(is_int($it['litres'] ?? null) || is_float($it['litres'] ?? null)
                     || (is_string($it['litres'] ?? null) && is_numeric($it['litres']) && preg_match('/^\d/', $it['litres'])))) {
                return ['success' => false, 'error' => 'Enter the size of each wall so we can work out the paint.'];
            }
            $p = $this->cat->getProduct((int) ($it['product_id'] ?? 0));
            if (!$p || $p['kind'] !== 'paint' || !$p['is_active']) {
                return ['success' => false, 'error' => 'One of the paints is no longer available.'];
            }
            $litres = (float) ($it['litres'] ?? 0);
            if (!is_finite($litres) || $litres <= 0 || $litres > 5000) {
                return ['success' => false, 'error' => 'Enter the size of each wall so we can work out the paint.'];
            }
            $finish = $p['tintable'] ? ($finishes[$it['finish'] ?? ''] ?? null) : null;
            if ($p['tintable'] && !$finish) {
                return ['success' => false, 'error' => 'Choose a finish for each wall.'];
            }
            $mult = $finish ? (float) $finish['multiplier'] : 1.0;
            $tins = array_map(fn($s) => ['size_id' => (int) $s['size_id'], 'litres' => (float) $s['litres'],
                                         'price' => tin_price($s['price'], $mult)],
                              $this->cat->productSizes($p['product_id']));
            $buy = tins_for($litres, $tins);
            foreach ($buy['tins'] as $sizeId => $qty) {
                $planned[] = [$p['product_id'], $it['colour_code'] ?? '', $it['custom_hex'] ?? '',
                              $finish ? $finish['finish_id'] : null, $sizeId, $qty];
            }
        }
        if ($testers) {
            $tester = $this->cat->testerProduct();
            if (!$tester) {
                return ['success' => false, 'error' => 'Testers are not available right now.'];
            }
            foreach ($testers as $t) {
                $planned[] = [$tester['product_id'], $t['colour_code'] ?? '', $t['custom_hex'] ?? '', null, null, 1];
            }
        }
        if (!$planned) {
            return ['success' => false, 'error' => 'Nothing to add yet: paint a wall first.'];
        }

        // Validate every line before adding any, so a bad line does not leave
        // half a plan in the cart.
        $conn = $this->cart->getConnection();
        $conn->beginTransaction();
        foreach ($planned as $args) {
            $r = $this->add($owner, ...$args);
            if (!$r['success']) {
                $conn->rollBack();
                return $r;
            }
        }
        $conn->commit();
        return ['success' => true, 'added' => count($planned)];
    }

    public function setQty($owner, $cartId, $qty)
    {
        if (!is_int($qty) || $qty < 1 || $qty > 999) {
            return ['success' => false, 'error' => 'Quantity must be a whole number from 1 to 999.'];
        }
        $this->cart->setQty($owner, (int) $cartId, $qty);
        return ['success' => true];
    }

    public function remove($owner, $cartId)
    {
        $this->cart->remove($owner, (int) $cartId);
        return ['success' => true];
    }

    public function clear($owner)
    {
        return $this->cart->clear($owner);
    }
}
