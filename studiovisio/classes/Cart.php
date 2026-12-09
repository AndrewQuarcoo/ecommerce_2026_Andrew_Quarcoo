<?php
/**
 * Cart.php — model for sv_cart. SQL only.
 *
 * Prices are never stored in the cart: every read joins the current prices,
 * so a cart always shows (and checkout always charges) today's price.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

require_once __DIR__ . '/../core/db_class.php';

class Cart extends Database
{
    /**
     * The cart, priced. unit_price is the tin price × finish multiplier for
     * paint and the fixed price otherwise; it is NULL when a line can no
     * longer be sold (product withdrawn, size no longer stocked), which the
     * cart page shows and checkout refuses.
     */
    public function lines($owner)
    {
        return $this->fetchAll(
            "SELECT c.cart_id, c.line_key, c.product_id, c.colour_id, c.custom_hex, c.finish_id, c.size_id, c.qty,
                    p.name AS product_name, p.kind, p.tintable, p.image, p.is_active,
                    col.code AS colour_code, col.name AS colour_name, col.hex AS colour_hex,
                    f.name AS finish_name, s.label AS size_label, s.litres,
                    CASE WHEN p.is_active = 0 THEN NULL
                         WHEN p.kind = 'paint' THEN ROUND(ps.price * COALESCE(f.multiplier, 1), 2)
                         ELSE p.price END AS unit_price
               FROM sv_cart c
               JOIN sv_products p        ON p.product_id = c.product_id
          LEFT JOIN sv_colours col       ON col.colour_id = c.colour_id
          LEFT JOIN sv_finishes f        ON f.finish_id = c.finish_id
          LEFT JOIN sv_tin_sizes s       ON s.size_id = c.size_id
          LEFT JOIN sv_product_sizes ps  ON ps.product_id = c.product_id AND ps.size_id = c.size_id
              WHERE c.owner_key = ?
           ORDER BY c.cart_id",
            [$owner]
        );
    }

    /** Number of items (sum of quantities) for the header badge. */
    public function count($owner)
    {
        $row = $this->fetchOne('SELECT COALESCE(SUM(qty), 0) AS n FROM sv_cart WHERE owner_key = ?', [$owner]);
        return (int) $row['n'];
    }

    /** Add a line, or raise the quantity of the identical line already there. */
    public function add($owner, $lineKey, $productId, $colourId, $customHex, $finishId, $sizeId, $qty)
    {
        return $this->execute(
            'INSERT INTO sv_cart (owner_key, line_key, product_id, colour_id, custom_hex, finish_id, size_id, qty)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE qty = LEAST(qty + VALUES(qty), 999)',
            [$owner, $lineKey, $productId, $colourId, $customHex, $finishId, $sizeId, $qty]
        );
    }

    /** The owner_key in every WHERE is the authorisation check: nobody edits another cart. */
    public function setQty($owner, $cartId, $qty)
    {
        return $this->execute('UPDATE sv_cart SET qty = ? WHERE cart_id = ? AND owner_key = ?', [$qty, $cartId, $owner]);
    }

    public function remove($owner, $cartId)
    {
        return $this->execute('DELETE FROM sv_cart WHERE cart_id = ? AND owner_key = ?', [$cartId, $owner]);
    }

    public function clear($owner)
    {
        return $this->execute('DELETE FROM sv_cart WHERE owner_key = ?', [$owner]);
    }

    /**
     * Move a guest's cart to the customer who just signed in. Lines they
     * already had are merged by adding the quantities.
     */
    public function merge($fromOwner, $toOwner)
    {
        $conn = $this->getConnection();
        $conn->beginTransaction();
        try {
            $this->execute(
                'INSERT INTO sv_cart (owner_key, line_key, product_id, colour_id, custom_hex, finish_id, size_id, qty)
                 SELECT ?, line_key, product_id, colour_id, custom_hex, finish_id, size_id, qty
                   FROM sv_cart g WHERE g.owner_key = ?
                 ON DUPLICATE KEY UPDATE qty = LEAST(sv_cart.qty + VALUES(qty), 999)',
                [$toOwner, $fromOwner]
            );
            $this->execute('DELETE FROM sv_cart WHERE owner_key = ?', [$fromOwner]);
            $conn->commit();
        } catch (PDOException $e) {
            $conn->rollBack();
            log_error('Cart merge failed: ' . $e->getMessage());
        }
    }

    /**
     * A fingerprint of the cart's contents. Stored on the order at checkout,
     * so paying for that order empties the cart only if the cart has not
     * changed since; a late Mobile Money approval for an old order must not
     * wipe a newer cart.
     */
    public function hash($owner)
    {
        $rows = $this->fetchAll('SELECT line_key, qty FROM sv_cart WHERE owner_key = ? ORDER BY line_key', [$owner]);
        return sha1(json_encode($rows));
    }
}
