<?php
/**
 * Catalogue.php — model for everything a customer browses: the colour card
 * (collections, colours), the products and how paint is priced (tin sizes,
 * per-size prices, finishes), plus the admin-editable settings. SQL only.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

require_once __DIR__ . '/../core/db_class.php';

class Catalogue extends Database
{
    // ── Colour card ──────────────────────────────────────────

    public function collections()
    {
        return $this->fetchAll(
            'SELECT k.*, (SELECT COUNT(*) FROM sv_colours c WHERE c.collection_id = k.collection_id) AS colours
               FROM sv_collections k ORDER BY k.sort_order, k.name'
        );
    }

    public function getCollection($id)
    {
        return $this->fetchOne('SELECT * FROM sv_collections WHERE collection_id = ?', [$id]);
    }

    public function saveCollection($id, $name, $description, $sort)
    {
        if ($id) {
            return $this->execute('UPDATE sv_collections SET name = ?, description = ?, sort_order = ? WHERE collection_id = ?',
                [$name, $description ?: null, $sort, $id]);
        }
        $this->execute('INSERT INTO sv_collections (name, description, sort_order) VALUES (?, ?, ?)',
            [$name, $description ?: null, $sort]);
        return $this->lastInsertId();
    }

    public function deleteCollection($id)
    {
        return $this->execute('DELETE FROM sv_collections WHERE collection_id = ?', [$id]);
    }

    /**
     * Colours, optionally filtered. Search matches the name or the code, with
     * LIKE wildcards in the search text escaped so "%" is not "everything".
     */
    public function colours($collectionId = 0, $search = '', $activeOnly = true)
    {
        $where = [];
        $params = [];
        if ($activeOnly) {
            $where[] = 'c.is_active = 1';
        }
        if ($collectionId) {
            $where[] = 'c.collection_id = ?';
            $params[] = $collectionId;
        }
        if ($search !== '') {
            $like = '%' . addcslashes($search, '\\%_') . '%';
            $where[] = '(c.name LIKE ? OR c.code LIKE ?)';
            array_push($params, $like, $like);
        }
        return $this->fetchAll(
            'SELECT c.*, k.name AS collection
               FROM sv_colours c JOIN sv_collections k ON k.collection_id = c.collection_id
              ' . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . '
              ORDER BY k.sort_order, c.code',
            $params
        );
    }

    public function getColourByCode($code)
    {
        return $this->fetchOne(
            'SELECT c.*, k.name AS collection FROM sv_colours c
               JOIN sv_collections k ON k.collection_id = c.collection_id WHERE c.code = ?',
            [$code]
        );
    }

    public function getColour($id)
    {
        return $this->fetchOne('SELECT * FROM sv_colours WHERE colour_id = ?', [$id]);
    }

    public function saveColour($id, $d)
    {
        $p = [$d['code'], $d['name'], $d['hex'], $d['collection_id'], $d['description'] ?: null, $d['is_active']];
        if ($id) {
            $p[] = $id;
            return $this->execute('UPDATE sv_colours SET code = ?, name = ?, hex = ?, collection_id = ?,
                                   description = ?, is_active = ? WHERE colour_id = ?', $p);
        }
        $this->execute('INSERT INTO sv_colours (code, name, hex, collection_id, description, is_active)
                        VALUES (?, ?, ?, ?, ?, ?)', $p);
        return $this->lastInsertId();
    }

    /** Colours whose hex is closest to $hex (simple RGB distance), for "similar colours". */
    public function nearestColours($hex, $exceptId = 0, $limit = 5)
    {
        $all = $this->colours();
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
        foreach ($all as &$c) {
            [$r2, $g2, $b2] = sscanf($c['hex'], '#%02x%02x%02x');
            $c['dist'] = ($r - $r2) ** 2 + ($g - $g2) ** 2 + ($b - $b2) ** 2;
        }
        unset($c);
        $all = array_filter($all, fn($c) => (int) $c['colour_id'] !== (int) $exceptId);
        usort($all, fn($a, $b) => $a['dist'] <=> $b['dist']);
        return array_slice($all, 0, $limit);
    }

    // ── Categories ───────────────────────────────────────────

    public function categories()
    {
        return $this->fetchAll(
            'SELECT k.*, (SELECT COUNT(*) FROM sv_products p WHERE p.cat_id = k.cat_id AND p.is_active = 1) AS products
               FROM sv_categories k ORDER BY k.sort_order, k.name'
        );
    }

    public function getCategory($id)
    {
        return $this->fetchOne('SELECT * FROM sv_categories WHERE cat_id = ?', [$id]);
    }

    public function saveCategory($id, $name, $description, $sort)
    {
        if ($id) {
            return $this->execute('UPDATE sv_categories SET name = ?, description = ?, sort_order = ? WHERE cat_id = ?',
                [$name, $description ?: null, $sort, $id]);
        }
        $this->execute('INSERT INTO sv_categories (name, description, sort_order) VALUES (?, ?, ?)',
            [$name, $description ?: null, $sort]);
        return $this->lastInsertId();
    }

    public function deleteCategory($id)
    {
        return $this->execute('DELETE FROM sv_categories WHERE cat_id = ?', [$id]);
    }

    // ── Products ─────────────────────────────────────────────

    /**
     * Products with their category and "from" price (cheapest tin for paint).
     */
    public function products($catId = 0, $search = '', $activeOnly = true)
    {
        $where = [];
        $params = [];
        if ($activeOnly) {
            $where[] = 'p.is_active = 1';
        }
        if ($catId) {
            $where[] = 'p.cat_id = ?';
            $params[] = $catId;
        }
        if ($search !== '') {
            $like = '%' . addcslashes($search, '\\%_') . '%';
            $where[] = '(p.name LIKE ? OR p.description LIKE ?)';
            array_push($params, $like, $like);
        }
        return $this->fetchAll(
            'SELECT p.*, k.name AS category,
                    COALESCE(p.price, (SELECT MIN(ps.price) FROM sv_product_sizes ps WHERE ps.product_id = p.product_id)) AS from_price
               FROM sv_products p JOIN sv_categories k ON k.cat_id = p.cat_id
              ' . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . '
              ORDER BY k.sort_order, p.name',
            $params
        );
    }

    /**
     * The shop listing: category, search, use (interior/exterior) and type
     * filters, and a sort. Sort and filter values are whitelisted here, so
     * nothing from the URL reaches the SQL except as a bound parameter.
     */
    public function shopProducts($catId, $search, $use, $kind, $sort)
    {
        $where = ['p.is_active = 1'];
        $params = [];
        if ($catId) {
            $where[] = 'p.cat_id = ?';
            $params[] = $catId;
        }
        if ($search !== '') {
            $like = '%' . addcslashes($search, '\\%_') . '%';
            $where[] = '(p.name LIKE ? OR p.description LIKE ?)';
            array_push($params, $like, $like);
        }
        if (in_array($use, ['interior', 'exterior'], true)) {
            $where[] = "(p.surface = ? OR p.surface = 'both')";
            $params[] = $use;
        }
        if (in_array($kind, ['paint', 'tester', 'item'], true)) {
            $where[] = 'p.kind = ?';
            $params[] = $kind;
        }
        $order = [
            'featured'   => 'k.sort_order, p.product_id',
            'price_asc'  => 'from_price ASC, p.name',
            'price_desc' => 'from_price DESC, p.name',
            'name'       => 'p.name',
        ][$sort] ?? 'k.sort_order, p.product_id';
        return $this->fetchAll(
            'SELECT p.*, k.name AS category,
                    COALESCE(p.price, (SELECT MIN(ps.price) FROM sv_product_sizes ps WHERE ps.product_id = p.product_id)) AS from_price
               FROM sv_products p JOIN sv_categories k ON k.cat_id = p.cat_id
              WHERE ' . implode(' AND ', $where) . "
              ORDER BY $order",
            $params
        );
    }

    public function getProduct($id)
    {
        return $this->fetchOne(
            'SELECT p.*, k.name AS category FROM sv_products p
               JOIN sv_categories k ON k.cat_id = p.cat_id WHERE p.product_id = ?',
            [$id]
        );
    }

    public function saveProduct($id, $d)
    {
        $p = [$d['cat_id'], $d['name'], $d['kind'], $d['tintable'], $d['surface'] ?: null,
              $d['coverage'] ?: null, $d['price'], $d['description'] ?: null, $d['is_active']];
        if ($id) {
            $p[] = $id;
            $this->execute('UPDATE sv_products SET cat_id = ?, name = ?, kind = ?, tintable = ?, surface = ?,
                            coverage = ?, price = ?, description = ?, is_active = ? WHERE product_id = ?', $p);
            return $id;
        }
        $this->execute('INSERT INTO sv_products (cat_id, name, kind, tintable, surface, coverage, price, description, is_active)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', $p);
        return $this->lastInsertId();
    }

    public function setProductImage($id, $filename)
    {
        return $this->execute('UPDATE sv_products SET image = ? WHERE product_id = ?', [$filename, $id]);
    }

    /** Tin sizes a paint is sold in, with the base-finish price of each. */
    public function productSizes($productId)
    {
        return $this->fetchAll(
            'SELECT s.size_id, s.litres, s.label, ps.price
               FROM sv_product_sizes ps JOIN sv_tin_sizes s ON s.size_id = ps.size_id
              WHERE ps.product_id = ? ORDER BY s.litres',
            [$productId]
        );
    }

    /** Replace a paint's size prices: [size_id => price], price ≤ 0 drops the size. */
    public function setProductSizes($productId, array $prices)
    {
        $conn = $this->getConnection();
        $conn->beginTransaction();
        try {
            $this->execute('DELETE FROM sv_product_sizes WHERE product_id = ?', [$productId]);
            foreach ($prices as $sizeId => $price) {
                if ($price > 0) {
                    $this->execute('INSERT INTO sv_product_sizes (product_id, size_id, price) VALUES (?, ?, ?)',
                        [$productId, $sizeId, $price]);
                }
            }
            $conn->commit();
            return true;
        } catch (PDOException $e) {
            $conn->rollBack();
            log_error('setProductSizes: ' . $e->getMessage());
            return false;
        }
    }

    /** Every active paint with its sizes: what the visualiser and calculator price with. */
    public function paintsWithSizes()
    {
        $paints = $this->fetchAll(
            "SELECT product_id, name, tintable, surface, coverage FROM sv_products
              WHERE kind = 'paint' AND is_active = 1 ORDER BY cat_id, name"
        );
        foreach ($paints as &$p) {
            $p['sizes'] = $this->productSizes($p['product_id']);
        }
        unset($p);
        return array_values(array_filter($paints, fn($p) => $p['sizes']));
    }

    /** The active tester product (one 250 ml pot of a colour). */
    public function testerProduct()
    {
        return $this->fetchOne("SELECT * FROM sv_products WHERE kind = 'tester' AND is_active = 1 ORDER BY product_id LIMIT 1");
    }

    // ── Finishes and tin sizes ───────────────────────────────

    public function finishes()
    {
        return $this->fetchAll('SELECT * FROM sv_finishes ORDER BY multiplier, name');
    }

    public function getFinish($id)
    {
        return $this->fetchOne('SELECT * FROM sv_finishes WHERE finish_id = ?', [$id]);
    }

    public function getFinishByName($name)
    {
        return $this->fetchOne('SELECT * FROM sv_finishes WHERE name = ?', [$name]);
    }

    public function updateFinish($id, $multiplier, $description)
    {
        return $this->execute('UPDATE sv_finishes SET multiplier = ?, description = ? WHERE finish_id = ?',
            [$multiplier, $description ?: null, $id]);
    }

    public function tinSizes()
    {
        return $this->fetchAll('SELECT * FROM sv_tin_sizes ORDER BY litres');
    }

    public function getTinSize($id)
    {
        return $this->fetchOne('SELECT * FROM sv_tin_sizes WHERE size_id = ?', [$id]);
    }

    public function addTinSize($litres, $label)
    {
        $this->execute('INSERT INTO sv_tin_sizes (litres, label) VALUES (?, ?)', [$litres, $label]);
        return $this->lastInsertId();
    }

    // ── Settings ─────────────────────────────────────────────

    public function settings()
    {
        $out = [];
        foreach ($this->fetchAll('SELECT name, value FROM sv_settings') as $r) {
            $out[$r['name']] = $r['value'];
        }
        return $out;
    }

    public function saveSetting($name, $value)
    {
        return $this->execute('INSERT INTO sv_settings (name, value) VALUES (?, ?)
                               ON DUPLICATE KEY UPDATE value = VALUES(value)', [$name, $value]);
    }
}
