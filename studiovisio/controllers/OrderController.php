<?php
/**
 * OrderController.php — checkout, payment confirmation and order status.
 *
 * The rule throughout: the browser is never believed about money. Totals are
 * computed here from the database; a payment counts only once Paystack's own
 * API, called server-to-server with the secret key, says the transaction for
 * that order's reference succeeded, in cedis, for at least the order total.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

require_once __DIR__ . '/../classes/Order.php';
require_once __DIR__ . '/CartController.php';
require_once __DIR__ . '/../core/paystack.php';
require_once __DIR__ . '/../core/pricing.php';

class OrderController
{
    private $orders;

    public function __construct()
    {
        $this->orders = new Order();
    }

    /** Cart subtotal, delivery and total for a fulfilment choice. */
    public function quote($owner, $fulfilment)
    {
        $s = (new CartController())->summary($owner);
        $fee = delivery_fee_for($fulfilment, $s['subtotal'], (float) setting('delivery_fee', '0'),
                                (float) setting('free_delivery_over', '0'));
        return $s + ['delivery_fee' => $fee, 'total' => round($s['subtotal'] + $fee, 2)];
    }

    /**
     * Validate the checkout form and write a pending order for the cart.
     * @return array ['success', 'errors' => [field => msg], 'order']
     */
    public function startCheckout($customerId, array $d)
    {
        $owner = 'c:' . (int) $customerId;
        $err = [];
        if (!in_array($d['fulfilment'] ?? null, ['delivery', 'pickup'], true)) {
            $err['fulfilment'] = 'Choose delivery or pickup.';
            $d['fulfilment'] = 'delivery';
        }
        // Address and town are needed only for delivery; for pickup they are
        // ignored (and not stored), but never accepted unchecked.
        $delivery = $d['fulfilment'] === 'delivery';
        $err += validate_fields($d, [
            'phone'   => 'phone',
            'address' => $delivery ? 'address' : '?address',
            'city'    => $delivery ? 'place' : '?place',
            'notes'   => '?note',
        ]);
        if (isset($err['phone'])) {
            $err['phone'] = 'Enter a Ghana phone number the rider or studio can call.';
        }

        $q = $this->quote($owner, $d['fulfilment']);
        if (!$q['lines']) {
            $err['cart'] = 'Your cart is empty.';
        } elseif ($q['blocked']) {
            $err['cart'] = 'Something in your cart is no longer available. Remove it to continue.';
        } elseif ($q['total'] < 1) {
            $err['cart'] = 'Your order total is too small to pay online.';
        }
        if ($err) {
            return ['success' => false, 'errors' => $err];
        }

        $order = $this->orders->createPending($customerId, [
            'fulfilment'   => $d['fulfilment'],
            'phone'        => $d['phone'],
            'address'      => $delivery ? $d['address'] : '',
            'city'         => $delivery ? $d['city'] : '',
            'notes'        => $d['notes'],
            'subtotal'     => $q['subtotal'],
            'delivery_fee' => $q['delivery_fee'],
            'total'        => $q['total'],
            'cart_hash'    => (new CartController())->hash($owner),
        ], $q['lines']);
        if (!$order) {
            return ['success' => false, 'errors' => ['cart' => 'We could not start your order. Please try again.']];
        }
        return ['success' => true, 'order' => $order];
    }

    /**
     * Ask Paystack about an order's reference and record it if paid.
     * Used by the browser callback, the webhook and the "check again" button.
     *
     * @return array ['status' => 'paid'|'unpaid'|'error', 'message' => string]
     */
    public function settle(array $order)
    {
        if ($order['status'] !== 'pending') {
            return ['status' => $order['status'] === 'cancelled' ? 'error' : 'paid', 'message' => ''];
        }
        if (!paystack_configured()) {
            return ['status' => 'error', 'message' => 'Payments are not configured on this server yet.'];
        }
        $tx = paystack_verify($order['reference']);
        if ($tx['error'] !== null) {
            // Paystack answers 400 for a reference it has never seen: the
            // customer closed the payment window before paying.
            if (($tx['http'] ?? 0) === 400) {
                return ['status' => 'unpaid', 'message' => 'No payment was made for this order.'];
            }
            log_error('Paystack verify failed (' . $tx['error'] . ') ref=' . $order['reference']);
            return ['status' => 'error', 'message' => 'We could not reach Paystack to confirm your payment. Please check again in a minute.'];
        }
        if (!$tx['paid']) {
            $msg = $tx['status'] === 'ongoing' || $tx['status'] === 'pending'
                ? 'Your payment is still being processed. If you approved a Mobile Money prompt, check again in a minute.'
                : 'The payment was not completed.';
            return ['status' => 'unpaid', 'message' => $msg];
        }
        $expected = (int) round($order['total'] * 100);
        if ($tx['currency'] !== PAYSTACK_CURRENCY) {
            audit('payment_mismatch', $order['reference'] . ' currency ' . $tx['currency']);
            log_error("Currency mismatch {$tx['currency']} ref={$order['reference']}");
            return ['status' => 'error', 'message' => 'That payment was made in the wrong currency. Please contact us.'];
        }
        if ($tx['amount'] < $expected) {
            audit('payment_mismatch', $order['reference']);
            log_error("Underpayment {$tx['amount']} < $expected ref={$order['reference']}");
            return ['status' => 'error', 'message' => 'The amount paid does not match the order total. Please contact us.'];
        }
        $paidNow = $this->orders->markPaid($order['order_id'], round($tx['amount'] / 100, 2), $tx['channel']);
        if ($paidNow) {
            audit('payment_confirmed', $order['reference'] . ' ' . $tx['amount'] . ' ' . $tx['channel']);
        }
        if (!$paidNow) {
            log_error('markPaid failed after a verified payment, ref=' . $order['reference']);
            return ['status' => 'error', 'message' => 'Your payment went through but we could not save the order. Please contact us with reference ' . $order['reference'] . '.'];
        }
        return ['status' => 'paid', 'message' => ''];
    }

    /**
     * Re-check this customer's recent unpaid orders (closed tab, late MoMo
     * approval). Each order checked is one Paystack API call, so each counts
     * against the same per-customer limit as the "Check payment" button.
     */
    public function settleRecent($customerId)
    {
        $paid = [];
        foreach ($this->orders->recentPending($customerId) as $o) {
            if (!throttle('pay_check', (string) $customerId, 30, 600)) {
                break;
            }
            $r = $this->settle($this->orders->getById($o['order_id']));
            if ($r['status'] === 'paid') {
                $paid[] = (int) $o['order_id'];
            }
        }
        return $paid;
    }

    public function getById($id)
    {
        return $this->orders->getById((int) $id);
    }

    public function getForCustomer($id, $customerId)
    {
        return $this->orders->getForCustomer((int) $id, (int) $customerId);
    }

    public function getByReferenceForCustomer($reference, $customerId)
    {
        return $this->orders->getByReferenceForCustomer($reference, (int) $customerId);
    }

    public function getByReference($reference)
    {
        return $this->orders->getByReference($reference);
    }

    public function items($orderId)
    {
        return $this->orders->items((int) $orderId);
    }

    public function byCustomer($customerId, $paid = true)
    {
        return $this->orders->byCustomer((int) $customerId, $paid);
    }

    public function listAll($status = '', $search = '')
    {
        return $this->orders->listAll(isset(ORDER_STATUSES[$status]) ? $status : '', trim($search));
    }

    /**
     * Staff move a paid order along, only by the steps in ORDER_TRANSITIONS:
     * unpaid orders cannot be "delivered", and a delivered or cancelled order
     * cannot be reopened.
     */
    public function setStatus($orderId, $status)
    {
        if (!is_string($status) || !isset(ORDER_STATUSES[$status]) || $status === 'pending') {
            return ['success' => false, 'error' => 'Choose a valid status.'];
        }
        $o = $this->orders->getById((int) $orderId);
        if (!$o || $o['status'] === 'pending') {
            return ['success' => false, 'error' => 'Only paid orders can be updated.'];
        }
        if ($status === $o['status']) {
            return ['success' => true];
        }
        if (!in_array($status, ORDER_TRANSITIONS[$o['status']] ?? [], true)) {
            return ['success' => false, 'error' => 'An order that is "' . ORDER_STATUSES[$o['status']]
                . '" cannot be moved to "' . ORDER_STATUSES[$status] . '".'];
        }
        $this->orders->setStatus((int) $orderId, $status);
        return ['success' => true];
    }

    public function countToFulfil()
    {
        return $this->orders->countToFulfil();
    }

    public function dashboard()
    {
        return [
            'totals'   => $this->orders->totals(),
            'daily'    => $this->orders->dailyRevenue(14),
            'colours'  => $this->orders->topColours(6),
            'types'    => $this->orders->byCustomerType(),
            'channels' => $this->orders->byChannel(),
            'recent'   => array_slice($this->orders->listAll(), 0, 8),
        ];
    }
}
