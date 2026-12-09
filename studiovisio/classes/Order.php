<?php
/**
 * Order.php — model for sv_orders, sv_order_items and sv_payments. SQL only.
 *
 * Life of an order:
 *   createPending()  the customer presses Pay: the cart is copied into an
 *                    order with its own Paystack reference.
 *   markPaid()       Paystack confirms that reference (browser callback,
 *                    webhook or a later check): the order becomes 'paid',
 *                    gets an invoice number, and the payment is recorded.
 *   setStatus()      the Design Studio moves it on: being mixed, ready,
 *                    delivered.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

require_once __DIR__ . '/../core/db_class.php';

class Order extends Database
{
    /**
     * Write a pending order and its line items in one transaction.
     * $lines are priced cart lines (Cart::lines); $o holds the checkout
     * details and totals. @return array|false the new order row
     */
    public function createPending($customerId, array $o, array $lines)
    {
        $conn = $this->getConnection();
        $conn->beginTransaction();
        try {
            $reference = 'SV-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(6)));
            $this->execute(
                'INSERT INTO sv_orders (customer_id, reference, status, fulfilment, contact_phone, delivery_address,
                                        city, notes, subtotal, delivery_fee, total, cart_hash)
                 VALUES (?, ?, \'pending\', ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$customerId, $reference, $o['fulfilment'], $o['phone'], $o['address'] ?: null, $o['city'] ?: null,
                 $o['notes'] ?: null, $o['subtotal'], $o['delivery_fee'], $o['total'], $o['cart_hash']]
            );
            $orderId = $this->lastInsertId();
            foreach ($lines as $l) {
                $isCustom = $l['custom_hex'] !== null;
                $hasColour = $l['colour_id'] !== null || $isCustom;
                $this->execute(
                    'INSERT INTO sv_order_items (order_id, product_id, product_name, kind, colour_code, colour_name, hex,
                                                 finish, size_label, litres, unit_price, qty, line_total)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$orderId, $l['product_id'], $l['product_name'], $l['kind'],
                     $hasColour ? ($isCustom ? 'CUSTOM' : $l['colour_code']) : null,
                     $hasColour ? ($isCustom ? 'Custom match ' . strtoupper($l['custom_hex']) : $l['colour_name']) : null,
                     $hasColour ? ($isCustom ? $l['custom_hex'] : $l['colour_hex']) : null,
                     $l['finish_name'], $l['size_label'],
                     $l['kind'] === 'tester' ? 0.25 : $l['litres'],
                     $l['unit_price'], $l['qty'], round($l['unit_price'] * $l['qty'], 2)]
                );
            }
            $conn->commit();
            return $this->getById($orderId);
        } catch (PDOException $e) {
            $conn->rollBack();
            log_error('createPending failed: ' . $e->getMessage());
            return false;
        }
    }

    public function getById($id)
    {
        return $this->fetchOne(
            'SELECT o.*, c.full_name, c.email, c.customer_type, c.company,
                    p.channel, p.amount AS paid_amount
               FROM sv_orders o
               JOIN sv_customers c ON c.customer_id = o.customer_id
          LEFT JOIN sv_payments  p ON p.order_id = o.order_id
              WHERE o.order_id = ?',
            [$id]
        );
    }

    /**
     * One order, only if it belongs to $customerId. Customer-facing pages use
     * this rather than getById(), so ownership is enforced by the query
     * itself (row-level security in the model) as well as by the page.
     */
    public function getForCustomer($id, $customerId)
    {
        $row = $this->fetchOne('SELECT order_id FROM sv_orders WHERE order_id = ? AND customer_id = ?', [$id, $customerId]);
        return $row ? $this->getById($row['order_id']) : false;
    }

    public function getByReferenceForCustomer($reference, $customerId)
    {
        $row = $this->fetchOne('SELECT order_id FROM sv_orders WHERE reference = ? AND customer_id = ?', [$reference, $customerId]);
        return $row ? $this->getById($row['order_id']) : false;
    }

    public function getByReference($reference)
    {
        $row = $this->fetchOne('SELECT order_id FROM sv_orders WHERE reference = ?', [$reference]);
        return $row ? $this->getById($row['order_id']) : false;
    }

    public function items($orderId)
    {
        return $this->fetchAll('SELECT * FROM sv_order_items WHERE order_id = ? ORDER BY item_id', [$orderId]);
    }

    /**
     * Record a confirmed payment, exactly once.
     *
     * The order row is locked (FOR UPDATE) and its status re-read inside the
     * transaction, so the browser callback and the webhook arriving together
     * cannot both settle it; the UNIQUE reference on sv_payments backs that
     * up. The cart is emptied only if it is still the cart that was paid for.
     *
     * @return bool true if the order is paid (now or already)
     */
    public function markPaid($orderId, $amount, $channel)
    {
        $conn = $this->getConnection();
        $conn->beginTransaction();
        try {
            $o = $this->fetchOne('SELECT * FROM sv_orders WHERE order_id = ? FOR UPDATE', [$orderId]);
            if (!$o) {
                $conn->rollBack();
                return false;
            }
            if ($o['status'] !== 'pending') {
                $conn->commit();
                return $o['status'] !== 'cancelled';
            }
            $invoice = 'SV-' . date('ym') . '-' . str_pad((string) $orderId, 5, '0', STR_PAD_LEFT);
            $this->execute("UPDATE sv_orders SET status = 'paid', paid_at = NOW(), invoice_no = ? WHERE order_id = ?",
                [$invoice, $orderId]);
            $this->execute(
                'INSERT INTO sv_payments (order_id, customer_id, amount, currency, reference, channel, paid_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())',
                [$orderId, $o['customer_id'], $amount, defined('PAYSTACK_CURRENCY') ? PAYSTACK_CURRENCY : 'GHS',
                 $o['reference'], $channel ?: null]
            );
            $owner = 'c:' . (int) $o['customer_id'];
            $rows  = $this->fetchAll('SELECT line_key, qty FROM sv_cart WHERE owner_key = ? ORDER BY line_key', [$owner]);
            if ($o['cart_hash'] !== null && hash_equals($o['cart_hash'], sha1(json_encode($rows)))) {
                $this->execute('DELETE FROM sv_cart WHERE owner_key = ?', [$owner]);
            }
            $conn->commit();
            return true;
        } catch (PDOException $e) {
            $conn->rollBack();
            if ($e->getCode() === '23000') {
                // Someone else recorded this payment a moment ago.
                $now = $this->fetchOne('SELECT status FROM sv_orders WHERE order_id = ?', [$orderId]);
                return $now && $now['status'] !== 'pending';
            }
            log_error('markPaid failed: ' . $e->getMessage());
            return false;
        }
    }

    /** Paid orders waiting to be mixed or sent (the admin menu badge). */
    public function countToFulfil()
    {
        return (int) $this->fetchOne("SELECT COUNT(*) AS n FROM sv_orders WHERE status IN ('paid','processing')")['n'];
    }

    public function setStatus($orderId, $status)
    {
        return $this->execute("UPDATE sv_orders SET status = ? WHERE order_id = ? AND status <> 'pending'",
            [$status, $orderId]);
    }

    /** A customer's orders, newest first. Unpaid attempts are listed separately. */
    public function byCustomer($customerId, $paid = true)
    {
        return $this->fetchAll(
            'SELECT o.*, (SELECT COALESCE(SUM(qty), 0) FROM sv_order_items i WHERE i.order_id = o.order_id) AS items
               FROM sv_orders o
              WHERE o.customer_id = ? AND ' . ($paid ? "o.status <> 'pending'" : "o.status = 'pending'") . '
           ORDER BY o.order_id DESC',
            [$customerId]
        );
    }

    /** The customer's unpaid orders from the last two days, to re-check with Paystack. */
    public function recentPending($customerId)
    {
        return $this->fetchAll(
            "SELECT * FROM sv_orders WHERE customer_id = ? AND status = 'pending'
                AND created_at > NOW() - INTERVAL 2 DAY ORDER BY order_id DESC LIMIT 5",
            [$customerId]
        );
    }

    /** Admin order list. $status '' = every paid order (not unpaid attempts). */
    public function listAll($status = '', $search = '')
    {
        $where = [];
        $params = [];
        if ($status === '') {
            $where[] = "o.status <> 'pending'";
        } else {
            $where[] = 'o.status = ?';
            $params[] = $status;
        }
        if ($search !== '') {
            $like = '%' . addcslashes($search, '\\%_') . '%';
            $where[] = '(o.invoice_no LIKE ? OR o.reference LIKE ? OR c.full_name LIKE ? OR c.email LIKE ? OR o.contact_phone LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }
        return $this->fetchAll(
            'SELECT o.*, c.full_name, c.customer_type, p.channel,
                    (SELECT COALESCE(SUM(qty), 0) FROM sv_order_items i WHERE i.order_id = o.order_id) AS items
               FROM sv_orders o
               JOIN sv_customers c ON c.customer_id = o.customer_id
          LEFT JOIN sv_payments p ON p.order_id = o.order_id
              WHERE ' . implode(' AND ', $where) . '
           ORDER BY o.order_id DESC LIMIT 300',
            $params
        );
    }

    // ── Dashboard figures (paid orders only) ─────────────────

    private const PAID = "o.status IN ('paid','processing','ready','delivered')";

    public function totals()
    {
        return $this->fetchOne(
            'SELECT COUNT(*) AS orders, COALESCE(SUM(o.total), 0) AS revenue, COALESCE(AVG(o.total), 0) AS average,
                    (SELECT COALESCE(SUM(i.qty * i.litres), 0) FROM sv_order_items i
                       JOIN sv_orders o ON o.order_id = i.order_id WHERE ' . self::PAID . ') AS litres,
                    (SELECT COUNT(*) FROM sv_orders WHERE status IN (\'paid\',\'processing\')) AS to_fulfil
               FROM sv_orders o WHERE ' . self::PAID
        );
    }

    /** Revenue per day for the last $days days (days with no sales included as 0). */
    public function dailyRevenue($days = 14)
    {
        $rows = $this->fetchAll(
            'SELECT DATE(o.paid_at) AS d, SUM(o.total) AS revenue, COUNT(*) AS orders
               FROM sv_orders o
              WHERE ' . self::PAID . ' AND o.paid_at >= CURDATE() - INTERVAL ' . ((int) $days - 1) . ' DAY
           GROUP BY DATE(o.paid_at)'
        );
        $by = array_column($rows, null, 'd');
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i day"));
            $out[] = ['d' => $d, 'revenue' => (float) ($by[$d]['revenue'] ?? 0), 'orders' => (int) ($by[$d]['orders'] ?? 0)];
        }
        return $out;
    }

    public function topColours($limit = 6)
    {
        return $this->fetchAll(
            'SELECT i.colour_code, i.colour_name, i.hex, SUM(i.qty * i.litres) AS litres, SUM(i.line_total) AS revenue
               FROM sv_order_items i JOIN sv_orders o ON o.order_id = i.order_id
              WHERE ' . self::PAID . ' AND i.colour_code IS NOT NULL
           GROUP BY i.colour_code, i.colour_name, i.hex
           ORDER BY litres DESC LIMIT ' . (int) $limit
        );
    }

    public function byCustomerType()
    {
        return $this->fetchAll(
            'SELECT c.customer_type, COUNT(*) AS orders, SUM(o.total) AS revenue
               FROM sv_orders o JOIN sv_customers c ON c.customer_id = o.customer_id
              WHERE ' . self::PAID . ' GROUP BY c.customer_type ORDER BY revenue DESC'
        );
    }

    public function byChannel()
    {
        return $this->fetchAll(
            'SELECT COALESCE(p.channel, \'unknown\') AS channel, COUNT(*) AS payments, SUM(p.amount) AS amount
               FROM sv_payments p JOIN sv_orders o ON o.order_id = p.order_id
              WHERE ' . self::PAID . ' GROUP BY COALESCE(p.channel, \'unknown\') ORDER BY amount DESC'
        );
    }
}
