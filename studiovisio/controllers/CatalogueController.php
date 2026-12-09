<?php
/**
 * CatalogueController.php — reads for the shop pages, and the validated
 * writes behind the admin's colour, product, category and pricing screens.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

require_once __DIR__ . '/../classes/Catalogue.php';
require_once __DIR__ . '/../core/pricing.php';

class CatalogueController
{
    private $cat;

    public function __construct()
    {
        $this->cat = new Catalogue();
    }

    /** Pass-through reads (the views call these; no SQL leaks upward). */
    public function __call($name, $args)
    {
        $reads = ['collections', 'getCollection', 'colours', 'getColourByCode', 'getColour', 'nearestColours',
                  'categories', 'getCategory', 'products', 'shopProducts', 'getProduct', 'productSizes', 'paintsWithSizes',
                  'testerProduct', 'finishes', 'getFinish', 'tinSizes', 'settings'];
        if (!in_array($name, $reads, true)) {
            throw new BadMethodCallException($name);
        }
        return $this->cat->$name(...$args);
    }

    /** Colours grouped by collection: [collection name => [colour, ...]]. */
    public function colourCard($collectionId = 0, $search = '')
    {
        $out = [];
        foreach ($this->cat->colours($collectionId, $search) as $c) {
            $out[$c['collection']][] = $c;
        }
        return $out;
    }

    /**
     * What the visualiser and calculator need to price paint in the browser:
     * the colour card, each paint's tins, the finishes and the tester price.
     * Embedded in the page as JSON; the server re-prices on add-to-cart.
     */
    public function pricingData()
    {
        $tester = $this->cat->testerProduct();
        return [
            'colours'  => array_map(fn($c) => ['code' => $c['code'], 'name' => $c['name'], 'hex' => $c['hex'],
                                               'collection' => $c['collection']], $this->cat->colours()),
            'paints'   => array_map(fn($p) => [
                'id' => (int) $p['product_id'], 'name' => $p['name'], 'tintable' => (bool) $p['tintable'],
                'surface' => $p['surface'], 'coverage' => (float) $p['coverage'],
                'sizes' => array_map(fn($s) => ['id' => (int) $s['size_id'], 'litres' => (float) $s['litres'],
                                                 'label' => $s['label'], 'price' => (float) $s['price']], $p['sizes']),
            ], $this->cat->paintsWithSizes()),
            'finishes' => array_map(fn($f) => ['id' => (int) $f['finish_id'], 'name' => $f['name'],
                                               'multiplier' => (float) $f['multiplier']], $this->cat->finishes()),
            'tester'   => $tester ? ['id' => (int) $tester['product_id'], 'price' => (float) $tester['price']] : null,
            'doorM2'   => DOOR_M2,
            'windowM2' => WINDOW_M2,
        ];
    }

    // ── Admin writes ─────────────────────────────────────────
    // Every value arrives raw from the form and is cleaned and checked here
    // (core/validate.php). Nothing is written until the whole form is valid.

    /** A sort position: a whole number from -999 to 999 (blank = 0). */
    private static function sortOrder($v)
    {
        if ($v === '' || $v === null) {
            return 0;
        }
        return is_int($v) ? ($v >= -999 && $v <= 999 ? $v : null) : input_int(['v' => $v], 'v', -999, 999);
    }

    public function saveColour($id, array $d)
    {
        $err = [];
        $code = clean_text($d['code'] ?? null);
        $code = $code === null ? '' : strtoupper($code);
        if (!preg_match('/^[A-Z]{1,4}-?\d{1,6}$/', $code)) {
            $err[] = 'Code must look like SV-402.';
        }
        $name = check_field('label', $d['name'] ?? null);
        if (!$name['ok']) {
            $err[] = 'Name: ' . $name['error'];
        }
        $desc = check_field('description', $d['description'] ?? null, false);
        if (!$desc['ok']) {
            $err[] = $desc['error'];
        }
        $hex = is_string($d['hex'] ?? null) ? clean_hex($d['hex']) : null;
        if ($hex === null) {
            $err[] = 'Pick a colour.';
        }
        if (!is_int($d['collection_id'] ?? null) || !$this->cat->getCollection($d['collection_id'])) {
            $err[] = 'Choose a collection.';
        }
        if ($code !== '' && !$err) {
            $same = $this->cat->getColourByCode($code);
            if ($same && (int) $same['colour_id'] !== (int) $id) {
                $err[] = 'Another colour already uses code ' . $code . '.';
            }
        }
        if ((int) $id && !$this->cat->getColour((int) $id)) {
            $err[] = 'That colour no longer exists.';
        }
        if ($err) {
            return ['success' => false, 'error' => implode(' ', $err)];
        }
        $this->cat->saveColour((int) $id, ['code' => $code, 'name' => $name['value'], 'hex' => $hex,
            'collection_id' => $d['collection_id'], 'description' => $desc['value'],
            'is_active' => empty($d['is_active']) ? 0 : 1]);
        return ['success' => true];
    }

    /** Collections and categories share the same shape: name, description, sort. */
    private function checkGroup($name, $description, $sort, $what)
    {
        $n = check_field('label', $name);
        if (!$n['ok']) {
            return [null, ucfirst($what) . ' name: ' . $n['error']];
        }
        $dsc = check_field('description', $description, false);
        if (!$dsc['ok']) {
            return [null, $dsc['error']];
        }
        $so = self::sortOrder($sort);
        if ($so === null) {
            return [null, 'Sort order must be a whole number from -999 to 999.'];
        }
        return [[$n['value'], $dsc['value'], $so], null];
    }

    public function saveCollection($id, $name, $description, $sort)
    {
        [$v, $error] = $this->checkGroup($name, $description, $sort, 'collection');
        if ($error) {
            return ['success' => false, 'error' => $error];
        }
        if ((int) $id && !$this->cat->getCollection((int) $id)) {
            return ['success' => false, 'error' => 'That collection no longer exists.'];
        }
        try {
            $this->cat->saveCollection((int) $id, ...$v);
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'A collection with that name already exists.'];
        }
        return ['success' => true];
    }

    public function deleteCollection($id)
    {
        try {
            $this->cat->deleteCollection((int) $id);
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Move or delete the colours in this collection first.'];
        }
        return ['success' => true];
    }

    public function saveCategory($id, $name, $description, $sort)
    {
        [$v, $error] = $this->checkGroup($name, $description, $sort, 'category');
        if ($error) {
            return ['success' => false, 'error' => $error];
        }
        if ((int) $id && !$this->cat->getCategory((int) $id)) {
            return ['success' => false, 'error' => 'That category no longer exists.'];
        }
        try {
            $this->cat->saveCategory((int) $id, ...$v);
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'A category with that name already exists.'];
        }
        return ['success' => true];
    }

    public function deleteCategory($id)
    {
        try {
            $this->cat->deleteCategory((int) $id);
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'This category still has products. Move them first.'];
        }
        return ['success' => true];
    }

    /**
     * Save a product. Paint needs a coverage and at least one priced tin
     * size; testers and items need a price. @return ['success', 'error', 'id']
     */
    public function saveProduct($id, array $d, array $sizePrices, $imageFile)
    {
        $err = [];
        $name = check_field('product_name', $d['name'] ?? null);
        if (!$name['ok']) {
            $err[] = 'Name: ' . $name['error'];
        }
        $desc = check_field('long_description', $d['description'] ?? null, false);
        if (!$desc['ok']) {
            $err[] = $desc['error'];
        }
        $catId = input_int($d, 'cat_id', 1);
        if ($catId === null || !$this->cat->getCategory($catId)) {
            $err[] = 'Choose a category.';
        }
        $kind = $d['kind'] ?? null;
        if (!in_array($kind, ['paint', 'tester', 'item'], true)) {
            $err[] = 'Choose a product type.';
            $kind = 'item';
        }
        if ((int) $id && !$this->cat->getProduct((int) $id)) {
            $err[] = 'That product no longer exists.';
        }
        $row = ['name' => $name['value'], 'description' => $desc['value'], 'cat_id' => $catId, 'kind' => $kind,
                'price' => null, 'coverage' => null, 'surface' => null];
        $prices = [];
        if ($kind === 'paint') {
            $row['coverage'] = input_decimal($d['coverage'] ?? null, 1, 30, 1);
            if ($row['coverage'] === null) {
                $err[] = 'Coverage must be a number from 1 to 30 m² per litre (one decimal place).';
            }
            foreach ($sizePrices as $sizeId => $price) {
                if (!is_string($price) && !is_int($price)) {
                    $err[] = 'Tin prices must be amounts such as 85 or 85.50.';
                    break;
                }
                if (trim((string) $price) === '') {
                    continue;
                }
                $amount = input_decimal($price, 0.01, 100000);
                if ($amount === null || !is_int($sizeId) || !$this->cat->getTinSize($sizeId)) {
                    $err[] = 'Tin prices must be amounts from 0.01 to 100,000, such as 85 or 85.50.';
                    break;
                }
                $prices[$sizeId] = round($amount, 2);
            }
            if (!$prices) {
                $err[] = 'Give at least one tin size a price.';
            }
            $surface = $d['surface'] ?? '';
            if (!in_array($surface, ['interior', 'exterior', 'both'], true)) {
                $err[] = 'Choose interior, exterior or both.';
            }
            $row['surface'] = $surface;
        } else {
            $row['price'] = input_decimal($d['price'] ?? null, 0.01, 100000);
            if ($row['price'] === null) {
                $err[] = 'Enter a price from 0.01 to 100,000, such as 35 or 35.50.';
            }
        }
        $row['tintable'] = $kind === 'tester' ? 1 : ($kind === 'paint' && !empty($d['tintable']) ? 1 : 0);
        $row['is_active'] = empty($d['is_active']) ? 0 : 1;

        $img = validate_uploaded_image($imageFile);
        if (!$img['ok']) {
            $err[] = $img['error'];
        }
        if ($err) {
            return ['success' => false, 'error' => implode(' ', $err)];
        }

        $id = $this->cat->saveProduct((int) $id, $row);
        if ($kind === 'paint') {
            $this->cat->setProductSizes($id, $prices);
        }
        if ($img['present']) {
            $file = store_uploaded_image($imageFile, __DIR__ . '/../images/products', 'p' . $id . '-', $img['mime']);
            if ($file) {
                $this->cat->setProductImage($id, $file);
            }
        }
        return ['success' => true, 'id' => $id];
    }

    /**
     * Save finish multipliers, shop settings, and optionally add a tin size.
     * The whole form is checked first; nothing is saved unless all of it is
     * valid, so a bad value never leaves half the settings changed.
     */
    public function savePricing(array $finishes, array $settings, $newLitres)
    {
        $finishWrites = [];
        foreach ($finishes as $id => $f) {
            if (!is_int($id) || !is_array($f) || !$this->cat->getFinish($id)) {
                return ['success' => false, 'error' => 'Unknown finish.'];
            }
            $m = input_decimal($f['multiplier'] ?? null, 0.5, 3);
            if ($m === null) {
                return ['success' => false, 'error' => 'Finish multipliers must be between 0.5 and 3, such as 1.15.'];
            }
            $dsc = check_field('description', $f['description'] ?? '', false);
            if (!$dsc['ok']) {
                return ['success' => false, 'error' => 'Finish description: ' . $dsc['error']];
            }
            $finishWrites[] = [$id, round($m, 2), $dsc['value']];
        }

        $labels = ['delivery_fee' => 'delivery fee', 'free_delivery_over' => 'free delivery threshold',
                   'studio_phone' => 'studio phone', 'whatsapp_number' => 'WhatsApp number',
                   'studio_address' => 'studio address', 'studio_hours' => 'opening hours'];
        $settingWrites = [];
        foreach ($settings as $name => $raw) {
            if (!isset($labels[$name])) {
                return ['success' => false, 'error' => 'Unknown setting.'];
            }
            $value = null;
            switch ($name) {
                case 'delivery_fee':
                    $n = input_decimal($raw, 0, 5000);
                    $value = $n === null ? null : (string) round($n, 2);
                    break;
                case 'free_delivery_over':
                    $n = input_decimal($raw, 0, 1000000);
                    $value = $n === null ? null : (string) round($n, 2);
                    break;
                case 'studio_phone':
                    // Shown as typed ("+233 20 158 8243"), but must be a real Ghana number.
                    $r = check_field('phone', $raw);
                    $value = $r['ok'] ? clean_text($raw) : null;
                    break;
                case 'whatsapp_number':
                    // International digits for wa.me: 233XXXXXXXXX. Spaces and a
                    // leading + may be typed; letters may not.
                    $t = clean_text($raw);
                    $digits = $t === null ? '' : preg_replace('/[ +()-]/', '', $t);
                    $value = preg_match('/^233[2-5]\d{8}$/', $digits) ? $digits : null;
                    break;
                case 'studio_address':
                    $r = check_field('address', $raw);
                    $value = $r['ok'] ? $r['value'] : null;
                    break;
                case 'studio_hours':
                    $r = check_field('hours', $raw, false);
                    $value = $r['ok'] ? $r['value'] : null;
                    break;
            }
            if ($value === null) {
                return ['success' => false, 'error' => 'Check the value for ' . $labels[$name] . '.'];
            }
            $settingWrites[$name] = $value;
        }

        $litres = null;
        if (is_string($newLitres) && trim($newLitres) !== '') {
            $litres = input_int(['v' => trim($newLitres)], 'v', 1, 200);
            if ($litres === null) {
                return ['success' => false, 'error' => 'New tin sizes must be whole litres from 1 to 200.'];
            }
        } elseif (!is_string($newLitres)) {
            return ['success' => false, 'error' => 'New tin sizes must be whole litres from 1 to 200.'];
        }

        $conn = $this->cat->getConnection();
        $conn->beginTransaction();
        try {
            foreach ($finishWrites as [$id, $m, $dsc]) {
                $this->cat->updateFinish($id, $m, $dsc);
            }
            foreach ($settingWrites as $name => $v) {
                $this->cat->saveSetting($name, $v);
            }
            if ($litres !== null) {
                $this->cat->addTinSize($litres, $litres . ' L');
            }
            $conn->commit();
        } catch (PDOException $e) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'That tin size already exists.'];
        }
        return ['success' => true];
    }
}
