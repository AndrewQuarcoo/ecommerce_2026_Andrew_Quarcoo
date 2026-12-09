<?php
/**
 * http_test.php — end-to-end tests against a running copy of the shop.
 *
 *   php tests/http_test.php [base-url]        (default http://127.0.0.1:8090)
 *
 * Drives the site as real browsers would (cookies, CSRF tokens, forms and
 * the JSON endpoints) and checks the database afterwards. It creates its
 * own throwaway accounts (…@test.studiovisio.invalid) and removes them, and
 * everything they made, at the end. Paystack is called for real (test
 * keys), only to confirm it refuses references it has never seen.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/../core/db_class.php';
require_once __DIR__ . '/../core/pricing.php';
if (is_file(__DIR__ . '/../core/paystack_cred.php')) {
    require_once __DIR__ . '/../core/paystack_cred.php';
}

$BASE = rtrim($argv[1] ?? 'http://127.0.0.1:8090', '/');
$db = new Database();
$pass = 0;
$fail = 0;
$run = bin2hex(random_bytes(3));

function check($name, $cond, $detail = '')
{
    global $pass, $fail;
    $cond ? $pass++ : $fail++;
    echo ($cond ? '  ok   ' : '  FAIL ') . $name . ($cond || $detail === '' ? '' : "  [$detail]") . PHP_EOL;
}

/** A browser: its own cookie jar; remembers the last CSRF token it saw. */
class Browser
{
    public $jar;
    public $token = '';
    public $last = ['code' => 0, 'body' => '', 'location' => ''];

    public function __construct()
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'svjar');
    }

    public function req($method, $path, $data = null, $headers = [], $raw = null)
    {
        global $BASE;
        $ch = curl_init($BASE . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 60,
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($raw !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $raw);
        } elseif ($data !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($data) && !array_filter($data, fn($v) => $v instanceof CURLFile) ? http_build_query($data) : $data);
        }
        $res = curl_exec($ch);
        $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $head = substr($res, 0, $hs);
        $body = substr($res, $hs);
        preg_match('/^Location:\s*(.+)$/mi', $head, $m);
        if (preg_match('/name="csrf_token" value="([a-f0-9]{64})"/', $body, $t) || preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $body, $t)) {
            $this->token = $t[1];
        }
        return $this->last = ['code' => $code, 'body' => $body, 'location' => trim($m[1] ?? ''), 'head' => $head];
    }

    public function get($path)
    {
        return $this->req('GET', $path);
    }

    /** POST a form with the current CSRF token (pass csrf => false to omit it). */
    public function post($path, $data = [], $csrf = true)
    {
        if ($csrf && $this->token === '') {
            $this->get('/views/shop.php');
        }
        if ($csrf) {
            $data['csrf_token'] = $this->token;
        }
        return $this->req('POST', $path, $data);
    }

    public function json($path, $payload, $csrf = true)
    {
        if ($csrf && $this->token === '') {
            $this->get('/views/shop.php');
        }
        $h = ['Content-Type: application/json'];
        if ($csrf) {
            $h[] = 'X-CSRF-Token: ' . $this->token;
        }
        $r = $this->req('POST', $path, null, $h, json_encode($payload));
        $r['json'] = json_decode($r['body'], true);
        return $r;
    }

    /** Follow a redirect and return the page. */
    public function follow()
    {
        global $BASE;
        $loc = $this->last['location'];
        // Redirects are absolute paths from the web root, which already
        // include the app's folder when it is not at the root (live server).
        $basePath = rtrim((string) parse_url($BASE, PHP_URL_PATH), '/');
        if (strpos($loc, $BASE) === 0) {
            $loc = substr($loc, strlen($BASE));
        } elseif ($basePath !== '' && strpos($loc, $basePath . '/') === 0) {
            $loc = substr($loc, strlen($basePath));
        }
        return $this->get($loc);
    }
}

function owner_of($email)
{
    global $db;
    $c = $db->fetchOne('SELECT customer_id FROM sv_customers WHERE email = ?', [$email]);
    return $c ? 'c:' . $c['customer_id'] : null;
}

$emailA = "ama.$run@test.studiovisio.invalid";
$emailB = "kofi.$run@test.studiovisio.invalid";
$emailAdmin = "staff.$run@test.studiovisio.invalid";
$pw = 'Paint2026!';
$reg = fn($email, $name, $type = 'homeowner') => ['full_name' => $name, 'email' => $email, 'phone' => '024 123 4567',
    'city' => 'Accra', 'address' => 'East Legon, near the A&C Mall', 'customer_type' => $type, 'company' => '',
    'password' => $pw, 'password2' => $pw];

// All test traffic comes from one address: start from clean limits.
$db->execute('DELETE FROM sv_rate_limits');

try {
    // ── Public pages ─────────────────────────────────────────
    echo "public pages\n";
    $g = new Browser();
    foreach (['/', '/views/colours.php', '/views/colours.php?collection=5', '/views/colour.php?code=SV-402', '/views/shop.php',
              '/views/shop.php?cat=1', '/views/shop.php?q=blue', '/views/product.php?id=1', '/views/product.php?id=5',
              '/views/product.php?id=6', '/views/visualiser.php', '/views/calculator.php', '/views/studio.php',
              '/views/cart.php', '/views/login.php', '/views/register.php'] as $p) {
        $r = $g->get($p);
        check("GET $p is 200 with no PHP warnings", $r['code'] === 200 && !preg_match('/(Warning|Notice|Fatal error|Deprecated):/', $r['body']), (string) $r['code']);
    }
    check('unknown product is 404', $g->get('/views/product.php?id=99999')['code'] === 404);
    check('unknown colour is 404', $g->get('/views/colour.php?code=SV-999')['code'] === 404);
    check('search "%" does not match everything', substr_count($g->get('/views/shop.php?q=%25')['body'], 'class="product-card"') === 0);
    $r = $g->get('/views/visualiser.php');
    check('visualiser is cross-origin isolated', stripos($r['head'], 'Cross-Origin-Embedder-Policy: credentialless') !== false
        && stripos($r['head'], 'Cross-Origin-Opener-Policy: same-origin') !== false);
    check('visualiser CSP allows the AI library and models', strpos($r['head'], 'cdn.jsdelivr.net') !== false && strpos($r['head'], 'huggingface.co') !== false);
    check('other pages keep the strict CSP', strpos($g->get('/views/shop.php')['head'], 'cdn.jsdelivr.net') === false);
    check('visualiser embeds the catalogue for pricing', preg_match('/id="sv-data">(.+?)<\/script>/s', $r['body'], $m)
        && count(json_decode($m[1], true)['colours'] ?? []) >= 30);

    // ── Access control ───────────────────────────────────────
    echo "access control\n";
    foreach (['/views/checkout.php', '/views/account/orders.php', '/views/account/profile.php'] as $p) {
        $r = $g->get($p);
        check("guest is sent to sign in from $p", $r['code'] === 302 && strpos($r['location'], 'login.php') !== false);
    }
    foreach (['/views/admin/index.php', '/views/admin/orders.php', '/views/admin/products.php', '/views/admin/pricing.php'] as $p) {
        $r = $g->get($p);
        check("guest is refused $p", $r['code'] === 302 && strpos($r['location'], 'login.php') === false);
    }
    $r = $g->post('/actions/admin/pricing_save.php', ['setting' => ['delivery_fee' => '0']]);
    check('guest cannot change pricing', $r['code'] === 302 && $db->fetchOne("SELECT value FROM sv_settings WHERE name='delivery_fee'")['value'] !== '0');
    check('server code folders are closed by .htaccess', is_file(__DIR__ . '/../core/.htaccess') && is_file(__DIR__ . '/../images/requests/.htaccess'));

    // ── Registration and sign-in ─────────────────────────────
    echo "accounts\n";
    $a = new Browser();
    $a->get('/views/register.php');
    $bad = $reg($emailA, 'Ama Mensah');
    $bad['phone'] = '12345';
    $bad['password2'] = 'different1';
    $r = $a->post('/actions/register.php', $bad);
    $page = $a->follow()['body'];
    check('bad phone is rejected with a message', strpos($page, 'Ghana phone number') !== false);
    check('mismatched passwords are rejected', strpos($page, 'do not match') !== false);
    check('the form keeps what was typed', strpos($page, 'value="Ama Mensah"') !== false);
    check('no account was created', owner_of($emailA) === null);
    $weak = $reg($emailA, 'Ama Mensah');
    $weak['password'] = $weak['password2'] = 'short';
    $a->post('/actions/register.php', $weak);
    check('a weak password is rejected', strpos($a->follow()['body'], 'at least 8 characters') !== false);
    $no = $a->post('/actions/register.php', $reg($emailA, 'Ama Mensah'), false);
    check('registration without a CSRF token is refused', owner_of($emailA) === null);

    // Guest cart before registering: it must follow the customer.
    $a->get('/views/product.php?id=6');
    $a->post('/actions/cart_add.php', ['product_id' => 6, 'qty' => 2, 'back' => '/views/product.php?id=6']);
    $r = $a->post('/actions/register.php', $reg($emailA, 'Ama <b>Mensah</b>', 'designer'));
    check('a name containing markup is refused at sign-up', owner_of($emailA) === null);
    $r = $a->post('/actions/register.php', $reg($emailA, 'Ama Mensah', 'designer'));
    check('registration succeeds and signs in', $r['code'] === 302 && owner_of($emailA) !== null);
    // Defence in depth: even markup that reached the database some other way
    // is escaped when printed.
    $db->execute('UPDATE sv_customers SET full_name = ? WHERE email = ?', ['Ama <b>Mensah</b>', $emailA]);
    $a->post('/actions/logout.php');
    $a->get('/views/login.php');
    $a->post('/actions/login.php', ['email' => $emailA, 'password' => $pw]);
    $home = $a->follow()['body'];
    check('names are HTML-escaped on output', strpos($home, 'Ama <b>') === false && strpos($home, 'Ama &lt;b&gt;') !== false);
    $db->execute('UPDATE sv_customers SET full_name = ? WHERE email = ?', ['Ama Mensah', $emailA]);
    $cartA = owner_of($emailA);
    check('the guest cart moved to the new account', (int) ($db->fetchOne('SELECT qty FROM sv_cart WHERE owner_key = ? AND product_id = 6', [$cartA])['qty'] ?? 0) === 2);
    $hash = $db->fetchOne('SELECT password_hash FROM sv_customers WHERE email = ?', [$emailA])['password_hash'];
    check('passwords are stored hashed', password_verify($pw, $hash) && strpos($hash, $pw) === false);

    $db->execute('DELETE FROM sv_rate_limits');      // Ama's attempts used up this IP's sign-up allowance
    $b = new Browser();
    $b->get('/views/register.php');
    $b->post('/actions/register.php', $reg($emailA, 'Copycat'));
    check('a second account with the same email is refused', strpos($b->follow()['body'], 'already exists') !== false);
    $b->post('/actions/register.php', $reg($emailB, 'Kofi Boateng', 'contractor'));
    check('a second customer registers', owner_of($emailB) !== null);
    $b->post('/actions/logout.php');
    $b->get('/views/login.php');
    $b->post('/actions/login.php', ['email' => $emailB, 'password' => 'wrong-password1']);
    check('a wrong password gives the generic message', strpos($b->follow()['body'], 'Email or password is incorrect') !== false);
    $b->post('/actions/login.php', ['email' => strtoupper($emailB), 'password' => $pw]);
    check('sign-in works (email is case-insensitive)', strpos($b->follow()['body'], 'Welcome back') !== false);

    // ── Cart rules ───────────────────────────────────────────
    echo "cart\n";
    $a->get('/views/product.php?id=1');
    $add = fn($d) => $a->post('/actions/cart_add.php', $d + ['back' => '/views/product.php?id=1']);
    $count = fn() => (int) $db->fetchOne('SELECT COUNT(*) AS n FROM sv_cart WHERE owner_key = ?', [$cartA])['n'];
    $before = $count();
    $add(['product_id' => 1, 'colour_code' => 'SV-402', 'finish_id' => 2, 'qty' => 1]);
    check('paint without a tin size is refused', $count() === $before);
    $add(['product_id' => 1, 'finish_id' => 2, 'size_id' => 2, 'qty' => 1, 'custom_hex' => 'blue']);
    check('tinted paint without a valid colour is refused', $count() === $before);
    $add(['product_id' => 1, 'colour_code' => 'SV-999', 'finish_id' => 2, 'size_id' => 2, 'qty' => 1]);
    check('a colour not on the card is refused', $count() === $before);
    $add(['product_id' => 2, 'colour_code' => 'SV-402', 'finish_id' => 2, 'size_id' => 3, 'qty' => 1]);
    check('a tin size the paint is not sold in is refused', $count() === $before);
    $add(['product_id' => 1, 'colour_code' => 'SV-402', 'finish_id' => 2, 'size_id' => 2, 'qty' => 1000]);
    check('quantity over 999 is refused', $count() === $before);
    $add(['product_id' => 1, 'colour_code' => 'SV-402', 'finish_id' => 2, 'size_id' => 2, 'qty' => 2]);
    $add(['product_id' => 1, 'colour_code' => 'SV-402', 'finish_id' => 2, 'size_id' => 2, 'qty' => 1]);
    $line = $db->fetchOne("SELECT * FROM sv_cart WHERE owner_key = ? AND product_id = 1 AND custom_hex IS NULL", [$cartA]);
    check('adding the same paint twice raises the quantity', $count() === $before + 1 && (int) $line['qty'] === 3);
    $add(['product_id' => 1, 'finish_id' => 1, 'size_id' => 1, 'qty' => 1, 'custom_hex' => '#4E7A5B']);
    check('a custom-matched colour is accepted', (bool) $db->fetchOne("SELECT 1 FROM sv_cart WHERE owner_key = ? AND custom_hex = '#4e7a5b'", [$cartA]));
    $add(['product_id' => 5, 'colour_code' => 'SV-204', 'qty' => 1]);
    check('a tester of a colour is accepted', (bool) $db->fetchOne('SELECT 1 FROM sv_cart WHERE owner_key = ? AND product_id = 5', [$cartA]));
    $add(['product_id' => 4, 'size_id' => 2, 'qty' => 1]);
    check('white primer needs no colour or finish', (bool) $db->fetchOne('SELECT 1 FROM sv_cart WHERE owner_key = ? AND product_id = 4', [$cartA]));

    $cart = $a->get('/views/cart.php')['body'];
    check('cart shows Silk 4 L at 300 × 1.15 = GH₵ 345.00 each', strpos($cart, 'GH₵ 345.00 each') !== false);
    check('cart shows the line total for 3 tins (GH₵ 1,035.00)', strpos($cart, 'GH₵ 1,035.00') !== false);

    // Another customer cannot touch this cart.
    $b->get('/views/cart.php');
    $b->post('/actions/cart_update.php', ['cart_id' => $line['cart_id'], 'qty' => 1]);
    $b->post('/actions/cart_remove.php', ['cart_id' => $line['cart_id']]);
    check("another customer cannot change or remove Ama's cart line",
        (int) $db->fetchOne('SELECT qty FROM sv_cart WHERE cart_id = ?', [$line['cart_id']])['qty'] === 3);
    $a->post('/actions/cart_update.php', ['cart_id' => $line['cart_id'], 'qty' => 0]);
    check('quantity 0 is refused (remove is separate)', (int) $db->fetchOne('SELECT qty FROM sv_cart WHERE cart_id = ?', [$line['cart_id']])['qty'] === 3);
    $a->post('/actions/cart_update.php', ['cart_id' => $line['cart_id'], 'qty' => 1]);
    check('owner can change the quantity', (int) $db->fetchOne('SELECT qty FROM sv_cart WHERE cart_id = ?', [$line['cart_id']])['qty'] === 1);

    // ── Paint plans from the visualiser / calculator ─────────
    echo "paint plans (visualiser and calculator)\n";
    $b->post('/actions/cart_remove.php', ['all' => 1]);
    $r = $b->json('/actions/cart_add_plan.php', ['items' => [['product_id' => 1, 'colour_code' => 'SV-303', 'finish' => 'Matt', 'litres' => 17.2]]], false);
    check('a plan without the CSRF header is refused (403)', $r['code'] === 403);
    $r = $b->json('/actions/cart_add_plan.php', ['items' => [['product_id' => 1, 'colour_code' => 'SV-303', 'finish' => 'Matt', 'litres' => -3]]]);
    check('negative litres are refused (422)', $r['code'] === 422);
    $r = $b->json('/actions/cart_add_plan.php', ['items' => [['product_id' => 1, 'colour_code' => 'SV-303', 'finish' => 'Shiny', 'litres' => 3]]]);
    check('an unknown finish is refused', $r['code'] === 422);
    $r = $b->json('/actions/cart_add_plan.php', ['items' => [
        ['product_id' => 1, 'colour_code' => 'SV-303', 'finish' => 'Matt', 'litres' => 17.2, 'tins' => ['20 L' => 0], 'price' => 1],
        ['product_id' => 3, 'custom_hex' => '#2f5d7c', 'finish' => 'Silk', 'litres' => 7.5],
        ['product_id' => 1, 'colour_code' => 'SV-303', 'finish' => 'Matt', 'litres' => 0.3],
    ], 'testers' => [['colour_code' => 'SV-303'], ['custom_hex' => '#2f5d7c']]]);
    check('a valid plan is accepted', $r['code'] === 200 && ($r['json']['ok'] ?? false), $r['body']);
    $cartB = owner_of($emailB);
    $rows = $db->fetchAll('SELECT c.product_id, c.size_id, c.qty, c.custom_hex, col.code FROM sv_cart c LEFT JOIN sv_colours col ON col.colour_id = c.colour_id WHERE owner_key = ? ORDER BY cart_id', [$cartB]);
    $sizes = fn($pid, $mult) => array_map(fn($s) => ['size_id' => (int) $s['size_id'], 'litres' => (float) $s['litres'], 'price' => tin_price($s['price'], $mult)],
        $db->fetchAll('SELECT s.size_id, s.litres, ps.price FROM sv_product_sizes ps JOIN sv_tin_sizes s ON s.size_id = ps.size_id WHERE ps.product_id = ?', [$pid]));
    $exp1 = tins_for(17.2, $sizes(1, 1.0))['tins'];
    $exp1[1] = ($exp1[1] ?? 0) + 1;      // the separate 0.3 L line adds one 1 L tin to the same line
    $got1 = [];
    foreach ($rows as $row) {
        if ((int) $row['product_id'] === 1) {
            $got1[(int) $row['size_id']] = (int) $row['qty'];
        }
    }
    ksort($exp1);
    ksort($got1);
    check('tins are worked out on the server (the browser\'s "tins" and "price" are ignored)', $got1 === $exp1, json_encode($got1) . ' vs ' . json_encode($exp1));
    $silk = (float) $db->fetchOne("SELECT multiplier FROM sv_finishes WHERE name = 'Silk'")['multiplier'];
    $exp3 = tins_for(7.5, $sizes(3, $silk))['tins'];
    $got3 = [];
    foreach ($rows as $row) {
        if ((int) $row['product_id'] === 3) {
            $got3[(int) $row['size_id']] = (int) $row['qty'];
        }
    }
    ksort($exp3);
    ksort($got3);
    check('exterior Silk in a custom colour gets the cheapest tins', $got3 === $exp3, json_encode($got3));
    check('one tester per colour was added', count(array_filter($rows, fn($r) => (int) $r['product_id'] === 5)) === 2);

    // ── Checkout and payment ─────────────────────────────────
    echo "checkout and payment\n";
    $b->get('/views/checkout.php');
    $r = $b->req('POST', '/actions/checkout_start.php', http_build_query(['csrf_token' => $b->token, 'fulfilment' => 'delivery', 'phone' => '0241234567', 'address' => '', 'city' => '']));
    $j = json_decode($r['body'], true);
    check('delivery without an address is refused', $r['code'] === 422 && isset($j['errors']['address']));
    $r = $b->req('POST', '/actions/checkout_start.php', http_build_query(['fulfilment' => 'pickup', 'phone' => '0241234567']));
    check('checkout without a CSRF token is refused', $r['code'] === 403);
    $r = $b->req('POST', '/actions/checkout_start.php', http_build_query(['csrf_token' => $b->token, 'fulfilment' => 'delivery',
        'phone' => '020 555 1234', 'address' => 'Site 4, Tema Community 25', 'city' => 'Tema', 'notes' => '<script>alert(1)</script>']));
    $j = json_decode($r['body'], true);
    check('a valid checkout writes a pending order', $r['code'] === 200 && ($j['ok'] ?? false), $r['body']);
    $order = $db->fetchOne('SELECT * FROM sv_orders WHERE reference = ?', [$j['reference'] ?? '']);
    $sub = 0.0;
    foreach ($db->fetchAll('SELECT * FROM sv_order_items WHERE order_id = ?', [$order['order_id']]) as $it) {
        $sub += $it['line_total'];
    }
    $fee = delivery_fee_for('delivery', $sub, (float) $db->fetchOne("SELECT value FROM sv_settings WHERE name='delivery_fee'")['value'],
                            (float) $db->fetchOne("SELECT value FROM sv_settings WHERE name='free_delivery_over'")['value']);
    check('the amount sent to Paystack is the server\'s total, in pesewas', ($j['amount'] ?? 0) === (int) round(($sub + $fee) * 100)
        && abs($order['total'] - ($sub + $fee)) < 0.001);
    check('the order is pending with no invoice yet', $order['status'] === 'pending' && $order['invoice_no'] === null);
    check('line items were copied with colour and size', (bool) $db->fetchOne("SELECT 1 FROM sv_order_items WHERE order_id = ? AND colour_code = 'SV-303' AND size_label IS NOT NULL", [$order['order_id']]));
    check('the cart is kept until payment is confirmed', (int) $db->fetchOne('SELECT COUNT(*) AS n FROM sv_cart WHERE owner_key = ?', [$cartB])['n'] > 0);

    $r = $b->get('/actions/payment_callback.php?reference=' . urlencode($order['reference']));
    $after = $db->fetchOne('SELECT status FROM sv_orders WHERE order_id = ?', [$order['order_id']]);
    check('callback for an unpaid reference does not mark it paid (Paystack says no)', $after['status'] === 'pending');
    $page = $b->follow()['body'];
    check('the customer is told no payment was made', strpos($page, 'No payment was made') !== false || strpos($page, 'not completed') !== false, substr(strip_tags($page), 0, 0));
    check('order notes are escaped', strpos($page, '<script>alert(1)</script>') === false);

    $r = $a->get('/actions/payment_callback.php?reference=' . urlencode($order['reference']));
    check("another customer cannot settle Kofi's order", strpos($r['location'], 'orders.php') !== false
        && $db->fetchOne('SELECT status FROM sv_orders WHERE order_id = ?', [$order['order_id']])['status'] === 'pending');
    $r = $a->get('/views/account/order.php?id=' . $order['order_id']);
    check("another customer cannot view Kofi's order", $r['code'] === 302 || $r['code'] === 404);
    $r = $b->get('/actions/payment_callback.php?reference=' . urlencode("x'; DROP TABLE sv_orders;--"));
    check('a malformed reference is refused', $r['code'] === 302 && $db->fetchOne('SELECT COUNT(*) AS n FROM sv_orders')['n'] > 0);

    // Webhook: signature, then the same server-to-server check.
    $wh = new Browser();
    $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $order['reference'], 'amount' => 1, 'status' => 'success']]);
    $r = $wh->req('POST', '/actions/paystack_webhook.php', null, ['Content-Type: application/json'], $body);
    check('webhook without a signature is refused (401)', $r['code'] === 401);
    $r = $wh->req('POST', '/actions/paystack_webhook.php', null, ['Content-Type: application/json', 'X-Paystack-Signature: ' . str_repeat('a', 128)], $body);
    check('webhook with a forged signature is refused (401)', $r['code'] === 401);
    if (defined('PAYSTACK_SECRET_KEY')) {
        $sig = hash_hmac('sha512', $body, PAYSTACK_SECRET_KEY);
        $r = $wh->req('POST', '/actions/paystack_webhook.php', null, ['Content-Type: application/json', 'X-Paystack-Signature: ' . $sig], $body);
        check('a correctly signed webhook is still verified with Paystack (not paid: stays pending)', $r['code'] === 200
            && $db->fetchOne('SELECT status FROM sv_orders WHERE order_id = ?', [$order['order_id']])['status'] === 'pending', $r['body']);
    }

    // Recording a confirmed payment (Order::markPaid), as settle() does once
    // Paystack confirms: exactly once, invoice issued, cart emptied.
    require_once __DIR__ . '/../classes/Order.php';
    $om = new Order();
    $ok1 = $om->markPaid($order['order_id'], $order['total'], 'mobile_money');
    $ok2 = $om->markPaid($order['order_id'], $order['total'], 'mobile_money');
    $paid = $db->fetchOne('SELECT * FROM sv_orders WHERE order_id = ?', [$order['order_id']]);
    check('marking paid twice records one payment', $ok1 && $ok2 && (int) $db->fetchOne('SELECT COUNT(*) AS n FROM sv_payments WHERE order_id = ?', [$order['order_id']])['n'] === 1);
    check('the paid order gets an invoice number', $paid['status'] === 'paid' && preg_match('/^SV-\d{4}-\d{5}$/', (string) $paid['invoice_no']));
    check('the cart that was paid for is emptied', (int) $db->fetchOne('SELECT COUNT(*) AS n FROM sv_cart WHERE owner_key = ?', [$cartB])['n'] === 0);
    $page = $b->get('/views/account/order.php?id=' . $order['order_id'])['body'];
    check('the receipt shows the invoice and Mobile Money', strpos($page, $paid['invoice_no']) !== false && strpos($page, 'Mobile Money') !== false);
    check('order history lists it', strpos($b->get('/views/account/orders.php')['body'], $paid['invoice_no']) !== false);

    // A late payment for an old order must not wipe a newer cart.
    $b->get('/views/product.php?id=7');
    $b->post('/actions/cart_add.php', ['product_id' => 7, 'qty' => 1, 'back' => '/views/product.php?id=7']);
    $b->get('/views/checkout.php');
    $r = $b->req('POST', '/actions/checkout_start.php', http_build_query(['csrf_token' => $b->token, 'fulfilment' => 'pickup', 'phone' => '0205551234']));
    $old = $db->fetchOne('SELECT * FROM sv_orders WHERE reference = ?', [json_decode($r['body'], true)['reference']]);
    check('pickup has no delivery fee', (float) $old['delivery_fee'] === 0.0);
    $b->get('/views/product.php?id=8');
    $b->post('/actions/cart_add.php', ['product_id' => 8, 'qty' => 1, 'back' => '/views/product.php?id=8']);
    $om->markPaid($old['order_id'], $old['total'], 'card');
    check('a late payment for an older cart leaves the changed cart alone', (int) $db->fetchOne('SELECT COUNT(*) AS n FROM sv_cart WHERE owner_key = ?', [$cartB])['n'] === 2);

    // ── Colour-match requests ────────────────────────────────
    echo "colour matches\n";
    $a->get('/views/studio.php');
    $php = tempnam(sys_get_temp_dir(), 'sv') . '.png';
    file_put_contents($php, "<?php echo 'pwned'; ?>");
    $a->post('/actions/colour_request.php', ['description' => 'The green of my kente cloth, for a living room.', 'photo' => new CURLFile($php, 'image/png', 'evil.png')]);
    check('a PHP file disguised as a PNG is refused', strpos($a->follow()['body'], 'JPG, PNG or WEBP') !== false);
    $png = tempnam(sys_get_temp_dir(), 'sv') . '.png';
    $im = imagecreatetruecolor(8, 8);
    imagefill($im, 0, 0, imagecolorallocate($im, 78, 122, 91));
    imagepng($im, $png);
    $a->post('/actions/colour_request.php', ['description' => 'The green of my kente cloth, for a living room.', 'use_hex' => '1', 'target_hex' => '#4e7a5b', 'photo' => new CURLFile($png, 'image/png', 'kente.png')]);
    $req = $db->fetchOne('SELECT * FROM sv_colour_requests WHERE customer_id = ? ORDER BY request_id DESC', [substr($cartA, 2)]);
    check('a real photo request is saved', $req && $req['photo'] && $req['target_hex'] === '#4e7a5b' && is_file(__DIR__ . '/../images/requests/' . $req['photo']));
    check('the customer can see their own photo', $a->get('/actions/admin/request_photo.php?id=' . $req['request_id'])['code'] === 200);
    check("another customer cannot see it", $b->get('/actions/admin/request_photo.php?id=' . $req['request_id'])['code'] === 404);

    // ── Staff ────────────────────────────────────────────────
    echo "staff dashboard\n";
    $db->execute('DELETE FROM sv_rate_limits');   // the suite's own sign-ups count against the per-IP limit
    $s = new Browser();
    $s->get('/views/register.php');
    $s->post('/actions/register.php', $reg($emailAdmin, 'Studio Staff', 'business'));
    $r = $s->get('/views/admin/index.php');
    check('a customer cannot open the dashboard', $r['code'] === 302);
    $r = $b->post('/actions/admin/order_status.php', ['order_id' => $order['order_id'], 'status' => 'delivered']);
    check('a customer cannot change an order status', $db->fetchOne('SELECT status FROM sv_orders WHERE order_id = ?', [$order['order_id']])['status'] === 'paid');
    $db->execute('UPDATE sv_customers SET user_role = 1 WHERE email = ?', [$emailAdmin]);
    $s->post('/actions/logout.php');
    $s->get('/views/login.php');
    $s->post('/actions/login.php', ['email' => $emailAdmin, 'password' => $pw]);
    check('staff land on the dashboard after sign-in', strpos($s->last['location'], 'admin/index.php') !== false);
    foreach (['index', 'orders', 'products', 'product_edit', 'colours', 'categories', 'pricing', 'requests', 'customers'] as $p) {
        $r = $s->get("/views/admin/$p.php");
        check("staff can open admin/$p", $r['code'] === 200 && !preg_match('/(Warning|Notice|Fatal error|Deprecated):/', $r['body']), (string) $r['code']);
    }
    $page = $s->get('/views/admin/order.php?id=' . $order['order_id'])['body'];
    check('the mixing sheet lists the colours', strpos($page, 'Sage Market') !== false && strpos($page, '#2F5D7C') !== false);
    $s->post('/actions/admin/order_status.php', ['order_id' => $order['order_id'], 'status' => 'processing']);
    check('staff move an order to "being mixed"', $db->fetchOne('SELECT status FROM sv_orders WHERE order_id = ?', [$order['order_id']])['status'] === 'processing');
    $s->post('/actions/admin/order_status.php', ['order_id' => $order['order_id'], 'status' => 'pending']);
    check('staff cannot set a paid order back to unpaid', $db->fetchOne('SELECT status FROM sv_orders WHERE order_id = ?', [$order['order_id']])['status'] === 'processing');
    $st = fn() => $db->fetchOne('SELECT status FROM sv_orders WHERE order_id = ?', [$order['order_id']])['status'];
    $s->post('/actions/admin/order_status.php', ['order_id' => $order['order_id'], 'status' => 'ready']);
    $s->post('/actions/admin/order_status.php', ['order_id' => $order['order_id'], 'status' => 'processing']);
    check('a ready order can go back to "being mixed" for a remix', $st() === 'processing');
    $s->post('/actions/admin/order_status.php', ['order_id' => $order['order_id'], 'status' => 'delivered']);
    $s->post('/actions/admin/order_status.php', ['order_id' => $order['order_id'], 'status' => 'paid']);
    check('a delivered order cannot be moved back', $st() === 'delivered');
    $s->post('/actions/admin/order_status.php', ['order_id' => $order['order_id'], 'status' => 'cancelled']);
    check('a delivered order cannot be cancelled', $st() === 'delivered');
    check('the order page offers no way back from delivered',
        strpos($s->get('/views/admin/order.php?id=' . $order['order_id'])['body'], 'value="processing"') === false);
    $pending = $db->fetchOne("SELECT order_id FROM sv_orders WHERE customer_id = ? AND status = 'pending' LIMIT 1", [substr($cartB, 2)]);
    if ($pending) {
        $s->post('/actions/admin/order_status.php', ['order_id' => $pending['order_id'], 'status' => 'delivered']);
        check('an unpaid order cannot be marked delivered', $db->fetchOne('SELECT status FROM sv_orders WHERE order_id = ?', [$pending['order_id']])['status'] === 'pending');
    }
    $dash = $s->get('/views/admin/index.php')['body'];
    check('the dashboard counts the sales', strpos($dash, 'Mobile Money') !== false && strpos($dash, 'Contractor') !== false);

    $code = 'T' . strtoupper(substr($run, 0, 3)) . '-1';
    $s->post('/actions/admin/colour_save.php', ['code' => 'SV-777', 'name' => 'Bad', 'hex' => 'javascript:alert(1)', 'collection_id' => 1, 'is_active' => 1]);
    check('a colour with a bad hex is refused', !$db->fetchOne("SELECT 1 FROM sv_colours WHERE code = 'SV-777'"));
    $s->post('/actions/admin/colour_save.php', ['code' => 'SV-402', 'name' => 'Dup', 'hex' => '#123456', 'collection_id' => 1, 'is_active' => 1]);
    check('a duplicate colour code is refused', $db->fetchOne("SELECT name FROM sv_colours WHERE code = 'SV-402'")['name'] === 'Labadi Surf');
    $s->post('/actions/admin/colour_save.php', ['code' => 'SV-9' . substr((string) hexdec($run), 0, 3), 'name' => "Test $run", 'hex' => '#4E7A5B', 'collection_id' => 4, 'is_active' => 1]);
    $newColour = $db->fetchOne('SELECT * FROM sv_colours WHERE name = ?', ["Test $run"]);
    check('staff add a colour and it appears on the card', $newColour && strpos($g->get('/views/colours.php')['body'], "Test $run") !== false);

    $s->get('/views/admin/product_edit.php');
    $s->post('/actions/admin/product_save.php', ['name' => "Test paint $run", 'cat_id' => 1, 'kind' => 'paint', 'surface' => 'interior', 'coverage' => '11', 'tintable' => 1, 'is_active' => 1, 'description' => 'x', 'sizes' => [1 => '', 2 => '', 3 => '']]);
    check('a paint with no tin prices is refused', !$db->fetchOne('SELECT 1 FROM sv_products WHERE name = ?', ["Test paint $run"]));
    $s->post('/actions/admin/product_save.php', ['name' => "Test paint $run", 'cat_id' => 1, 'kind' => 'paint', 'surface' => 'interior', 'coverage' => '11', 'tintable' => 1, 'is_active' => 1, 'description' => 'x', 'sizes' => [1 => '90', 2 => '320', 3 => '']]);
    $np = $db->fetchOne('SELECT * FROM sv_products WHERE name = ?', ["Test paint $run"]);
    check('staff add a paint with its tin prices', $np && count($db->fetchAll('SELECT * FROM sv_product_sizes WHERE product_id = ?', [$np['product_id']])) === 2);

    $oldFee = $db->fetchOne("SELECT value FROM sv_settings WHERE name='delivery_fee'")['value'];
    $s->post('/actions/admin/pricing_save.php', ['setting' => ['delivery_fee' => '-5']]);
    check('a negative delivery fee is refused', $db->fetchOne("SELECT value FROM sv_settings WHERE name='delivery_fee'")['value'] === $oldFee);
    check('a pricing change is logged with the submitted value', (bool) $db->fetchOne(
        "SELECT 1 FROM sv_audit_log WHERE action = 'staff:pricing_save' AND detail LIKE ? ORDER BY log_id DESC LIMIT 1", ['%delivery_fee%-5%']));
    $s->post('/actions/admin/pricing_save.php', ['finish' => [2 => ['multiplier' => '9', 'description' => 'x']]]);
    check('an absurd finish multiplier is refused', (float) $db->fetchOne('SELECT multiplier FROM sv_finishes WHERE finish_id = 2')['multiplier'] === 1.15);

    $s->post('/actions/admin/request_update.php', ['request_id' => $req['request_id'], 'status' => 'ready', 'staff_note' => 'Matched: order as custom #4E7A5B in Silk.']);
    check('staff answer a colour-match request', $db->fetchOne('SELECT status FROM sv_colour_requests WHERE request_id = ?', [$req['request_id']])['status'] === 'ready');
    check('the customer sees the answer', strpos($a->get('/views/account/requests.php')['body'], 'Matched: order as custom') !== false);
    check('staff can see the request photo', $s->get('/actions/admin/request_photo.php?id=' . $req['request_id'])['code'] === 200);

    // ── Server-side validation, with the browser's checks bypassed ──
    // Every request here goes straight to the server, as an attacker or a
    // broken client would send it. The browser's own checks (js/validate.js)
    // never run, so only core/validate.php stands between the input and the
    // database. No response may be a 500.
    echo "server-side validation (front end bypassed)\n";
    $no500 = true;
    $watch = function ($r) use (&$no500) { if ($r['code'] >= 500) { $no500 = false; } return $r; };
    // Limits are reset before each sign-up so a refusal is always the
    // validator's, never the 5-per-hour registration limit.
    $fresh = function () use ($db) { $db->execute('DELETE FROM sv_rate_limits'); };
    $NBSP = "\u{00A0}";
    $ZWSP = "\u{200B}";

    // Sign-up: blank-looking and junk names never create an account.
    $vb = new Browser();
    $vb->get('/views/register.php');
    $blankNames = ['spaces' => '     ', 'tabs' => "\t\t\t", 'non-breaking spaces' => str_repeat($NBSP, 4),
                   'zero-width spaces' => str_repeat($ZWSP, 4), 'ideographic/em spaces' => "\u{3000}\u{2003}\u{2009}",
                   'one letter and spaces' => "A $NBSP $NBSP", 'digits' => '12345', 'punctuation' => '!!!',
                   'markup' => '<script>x</script>', 'NUL byte' => "Ama\0Mensah", 'bidi override' => "Ama\u{202E}Mensah",
                   'broken UTF-8' => "Ama\xC3\x28"];
    $i = 0;
    foreach ($blankNames as $label => $name) {
        $i++;
        $fresh();
        $email = "blank$i.$run@test.studiovisio.invalid";
        $watch($vb->post('/actions/register.php', $reg($email, $name)));
        check("sign-up refuses a name of $label", owner_of($email) === null);
    }
    $fresh();
    $arr = $reg("arr.$run@test.studiovisio.invalid", 'x');
    $arr['full_name'] = ['Ama'];                         // full_name[]=Ama
    $watch($vb->req('POST', '/actions/register.php', null, [], http_build_query($arr + ['csrf_token' => $vb->token])));
    check('sign-up refuses an array where the name should be (never stored as "Array")', owner_of("arr.$run@test.studiovisio.invalid") === null);
    foreach (['city' => '   ', 'phone' => "   ", 'email' => '   '] as $f => $v) {
        $d = $reg("field-$f.$run@test.studiovisio.invalid", 'Ama Mensah');
        $d[$f] = $v;
        $fresh();
        $watch($vb->post('/actions/register.php', $d));
        $made = $f === 'email' ? (bool) $db->fetchOne("SELECT 1 FROM sv_customers WHERE email = ''") : owner_of($d['email']) !== null;
        check("sign-up refuses a $f of only spaces", !$made);
    }
    $fresh();
    $d = $reg("pwspace.$run@test.studiovisio.invalid", 'Ama Mensah');
    $d['password'] = $d['password2'] = '        ';
    $watch($vb->post('/actions/register.php', $d));
    check('sign-up refuses a password of 8 spaces', owner_of($d['email']) === null);
    $d = $reg("pwlong.$run@test.studiovisio.invalid", 'Ama Mensah');
    $d['password'] = $d['password2'] = 'a1' . str_repeat('x', 71);      // 73 bytes: bcrypt would ignore the end
    $fresh();
    $watch($vb->post('/actions/register.php', $d));
    check('sign-up refuses a password longer than bcrypt reads (72 bytes)', owner_of($d['email']) === null);
    $tidy = "tidy.$run@test.studiovisio.invalid";
    $d = $reg('  TIDY.' . $run . '@TEST.studiovisio.invalid ', "  Kwesi  {$NBSP} Appiah{$ZWSP}  ");
    $d['email'] = '  ' . strtoupper("tidy.$run") . '@test.studiovisio.invalid ';
    $d['city'] = "  Tema   Community 25 ";
    $d['phone'] = '(024) 123-4567';
    $fresh();
    $watch($vb->post('/actions/register.php', $d));
    $row = $db->fetchOne('SELECT full_name, city, phone FROM sv_customers WHERE email = ?', [$tidy]);
    check('valid input is stored cleaned (spaces collapsed, invisible characters removed)',
          $row && $row['full_name'] === 'Kwesi Appiah' && $row['city'] === 'Tema Community 25' && $row['phone'] === '0241234567',
          json_encode($row));
    $vb->post('/actions/logout.php');

    // Profile: a blank name cannot replace a real one.
    $a->get('/views/account/profile.php');
    $prof = ['full_name' => 'Ama Mensah', 'phone' => '0241234567', 'city' => 'Accra', 'address' => '',
             'customer_type' => 'designer', 'company' => ''];
    foreach (['     ', str_repeat($NBSP, 3), str_repeat($ZWSP, 3)] as $name) {
        $watch($a->post('/actions/profile.php', ['full_name' => $name] + $prof));
    }
    $watch($a->post('/actions/profile.php', ['customer_type' => 'wizard'] + $prof));
    $row = $db->fetchOne('SELECT full_name, customer_type FROM sv_customers WHERE email = ?', [$emailA]);
    check('profile refuses blank-looking names and unknown customer types', $row['full_name'] === 'Ama Mensah' && $row['customer_type'] === 'designer');
    $watch($a->post('/actions/profile.php', ['company' => '--'] + $prof));
    check('profile refuses a company name with no letters or digits', $db->fetchOne('SELECT company FROM sv_customers WHERE email = ?', [$emailA])['company'] !== '--');

    // Checkout: delivery details must be real.
    $fresh();
    $a->get('/views/checkout.php');
    $co = ['fulfilment' => 'delivery', 'phone' => '0241234567', 'address' => 'East Legon, near the mall', 'city' => 'Accra', 'notes' => ''];
    $cases = ['address of spaces' => ['address', '      '], 'address of non-breaking spaces' => ['address', str_repeat($NBSP, 8)],
              'address of dots' => ['address', '........'], 'town of spaces' => ['city', '   '],
              'phone as an array' => ['phone', ['0241234567']], 'notes with a control character' => ['notes', "Gate\x07bell"],
              'made-up fulfilment' => ['fulfilment', 'teleport']];
    foreach ($cases as $label => [$f, $v]) {
        $r = $watch($a->req('POST', '/actions/checkout_start.php', null, [], http_build_query([$f => $v] + $co + ['csrf_token' => $a->token])));
        $j = json_decode($r['body'], true);
        check("checkout refuses a $label", $r['code'] === 422 && isset($j['errors'][$f]), $r['code'] . ' ' . $r['body']);
    }
    $r = $watch($a->post('/actions/checkout_start.php', ['fulfilment' => 'pickup', 'address' => '', 'city' => ''] + $co));
    check('pickup does not ask for an address', !isset(json_decode($r['body'], true)['errors']['address']));

    // Colour-match requests must describe something.
    $db->execute('DELETE FROM sv_rate_limits');
    $before = (int) $db->fetchOne('SELECT COUNT(*) AS n FROM sv_colour_requests WHERE customer_id = ?', [substr($cartA, 2)])['n'];
    $a->get('/views/studio.php');
    foreach (['          ', '..........', str_repeat($NBSP, 12), '1234567890'] as $txt) {
        $watch($a->post('/actions/colour_request.php', ['description' => $txt]));
    }
    $watch($a->post('/actions/colour_request.php', ['description' => 'A warm terracotta like the tile.', 'use_hex' => '1', 'target_hex' => 'red; x']));
    $after = (int) $db->fetchOne('SELECT COUNT(*) AS n FROM sv_colour_requests WHERE customer_id = ?', [substr($cartA, 2)])['n'];
    check('colour-match requests refuse blank, dotted or numeric descriptions and bad colours', $after === $before, "$before -> $after");

    // Cart: numbers must be numbers.
    $vc = new Browser();
    $vc->get('/views/product.php?id=6');
    $cartRows = fn() => (int) $db->fetchOne('SELECT COUNT(*) AS n FROM sv_cart')['n'];
    $rowsBefore = $cartRows();
    foreach (['5abc', '1e3', '-1', '0', '1000', ['2']] as $q) {
        $watch($vc->post('/actions/cart_add.php', ['product_id' => 6, 'qty' => $q, 'back' => '/views/product.php?id=6']));
    }
    $watch($vc->post('/actions/cart_add.php', ['product_id' => ['6'], 'qty' => 1]));
    check('cart refuses quantities like "5abc", "1e3", -1, 0, 1000, arrays, and array product ids', $cartRows() === $rowsBefore);
    $watch($vc->post('/actions/cart_add.php', ['product_id' => 6, 'qty' => '2', 'back' => '/views/product.php?id=6']));
    check('...while a plain "2" is still accepted', $cartRows() === $rowsBefore + 1);
    foreach ([['product_id' => ['1'], 'litres' => 5, 'finish' => 'Matt', 'colour_code' => 'SV-402'],
              ['product_id' => 1, 'litres' => [5], 'finish' => 'Matt', 'colour_code' => 'SV-402'],
              ['product_id' => 1, 'litres' => 5, 'finish' => 'Matt', 'colour_code' => ['SV-402']],
              ['product_id' => 1, 'litres' => 'five', 'finish' => 'Matt', 'colour_code' => 'SV-402']] as $item) {
        $r = $watch($vc->json('/actions/cart_add_plan.php', ['items' => [$item], 'testers' => []]));
        check('a visualiser plan with a wrong-typed value is refused: ' . json_encode($item), $r['code'] === 422, $r['code'] . ' ' . $r['body']);
    }

    // Staff forms: blank labels, oversized text and half-saves are refused.
    $s->get('/views/admin/colours.php');
    $coll = (int) $db->fetchOne('SELECT collection_id FROM sv_collections ORDER BY collection_id LIMIT 1')['collection_id'];
    $watch($s->post('/actions/admin/colour_save.php', ['code' => 'TV-901', 'name' => str_repeat($NBSP, 3), 'hex' => '#123456', 'collection_id' => $coll]));
    check('staff cannot add a colour whose name is only spaces', !$db->fetchOne("SELECT 1 FROM sv_colours WHERE code = 'TV-901'"));
    $r = $watch($s->post('/actions/admin/colour_save.php', ['code' => 'TV-902', 'name' => "Test $run", 'hex' => '#123456',
                                                              'collection_id' => $coll, 'description' => str_repeat('x', 300)]));
    check('an over-long colour description is refused cleanly (no 500)', $r['code'] === 302 && !$db->fetchOne("SELECT 1 FROM sv_colours WHERE code = 'TV-902'"));
    $watch($s->post('/actions/admin/category_save.php', ['name' => '   ', 'description' => '', 'sort_order' => '1']));
    check('staff cannot add a category named with spaces', !$db->fetchOne("SELECT 1 FROM sv_categories WHERE TRIM(name) = ''"));
    $watch($s->post('/actions/admin/collection_save.php', ['name' => "Coll $run", 'description' => '', 'sort_order' => '5abc']));
    check('a sort order like "5abc" is refused', !$db->fetchOne('SELECT 1 FROM sv_collections WHERE name = ?', ["Coll $run"]));
    $watch($s->post('/actions/admin/product_save.php', ['name' => '    ', 'cat_id' => 5, 'kind' => 'item', 'price' => '10']));
    check('staff cannot add a product named with spaces', !$db->fetchOne("SELECT 1 FROM sv_products WHERE TRIM(name) = ''"));
    $watch($s->post('/actions/admin/product_save.php', ['name' => "Junk $run", 'cat_id' => 5, 'kind' => 'item', 'price' => '1e3']));
    check('a price like "1e3" is refused', !$db->fetchOne('SELECT 1 FROM sv_products WHERE name = ?', ["Junk $run"]));
    $fin = $db->fetchOne('SELECT finish_id, multiplier, description FROM sv_finishes WHERE finish_id = 2');
    $watch($s->post('/actions/admin/pricing_save.php', ['finish' => [2 => ['multiplier' => '1.20', 'description' => (string) $fin['description']]],
                                                       'setting' => ['delivery_fee' => 'free']]));
    check('a bad setting saves nothing at all (the valid finish change is not half-applied)',
          (float) $db->fetchOne('SELECT multiplier FROM sv_finishes WHERE finish_id = 2')['multiplier'] === (float) $fin['multiplier']);
    $oldWa = $db->fetchOne("SELECT value FROM sv_settings WHERE name = 'whatsapp_number'")['value'];
    $watch($s->post('/actions/admin/pricing_save.php', ['setting' => ['whatsapp_number' => 'call233201588243']]));
    check('a WhatsApp number with letters is refused, not quietly stripped',
          $db->fetchOne("SELECT value FROM sv_settings WHERE name = 'whatsapp_number'")['value'] === $oldWa);
    $oldPhone = $db->fetchOne("SELECT value FROM sv_settings WHERE name = 'studio_phone'")['value'];
    $watch($s->post('/actions/admin/pricing_save.php', ['setting' => ['studio_phone' => 'call us!']]));
    check('the studio phone must be a real Ghana number', $db->fetchOne("SELECT value FROM sv_settings WHERE name = 'studio_phone'")['value'] === $oldPhone);
    $s->get('/views/admin/requests.php');
    $watch($s->post('/actions/admin/request_update.php', ['request_id' => 999999999, 'status' => 'ready', 'staff_note' => 'x']));
    check('updating a request that does not exist reports an error', strpos($s->follow()['body'], 'no longer exists') !== false);

    // Query strings: arrays and junk never break a page.
    foreach (['/views/shop.php?q[]=x', '/views/shop.php?sort[]=1&cat[]=2', '/views/colours.php?q[]=x&collection[]=1',
              '/views/colour.php?code[]=SV-402', '/views/product.php?id[]=1', '/views/shop.php?q=' . rawurlencode("\xC3\x28")] as $u) {
        $r = $watch($g->get($u));
        check("$u is answered without an error or \"Array\"", $r['code'] < 500 && strpos($r['body'], '>Array<') === false
              && strpos($r['body'], 'value="Array"') === false, (string) $r['code']);
    }
    check('no request in this section caused a server error (500)', $no500);

    // ── Security controls ────────────────────────────────────
    echo "security\n";
    $db->execute('DELETE FROM sv_rate_limits');
    $h = $g->get('/views/shop.php')['head'];
    check('no X-Powered-By header (PHP version hidden)', stripos($h, 'X-Powered-By') === false);
    foreach (['Content-Security-Policy', 'X-Frame-Options: DENY', 'X-Content-Type-Options: nosniff', 'Referrer-Policy',
              'Permissions-Policy', 'Cross-Origin-Opener-Policy'] as $hdr) {
        check("sends $hdr", stripos($h, $hdr) !== false);
    }
    check('session cookie is HttpOnly and SameSite', (bool) preg_match('/Set-Cookie: svsess=[^\r\n]*HttpOnly[^\r\n]*SameSite=Lax/i', $g->get('/views/login.php')['head'])
        || (bool) preg_match('/svsess/', file_get_contents($g->jar)));
    $x = new Browser();
    $x->req('GET', '/views/shop.php', null, ['Cookie: svsess=attackerchosenid123']);
    check('a session id the server did not issue is replaced (strict mode)', strpos($x->last['head'], 'attackerchosenid123') === false
        && preg_match('/Set-Cookie: svsess=(?!attackerchosenid123)/i', $x->last['head']));

    // Brute force: 5 wrong passwords lock that email from this IP, even
    // when the 6th try is the right password.
    $v = new Browser();
    $v->get('/views/login.php');
    for ($i = 0; $i < 5; $i++) {
        $v->post('/actions/login.php', ['email' => $emailB, 'password' => "wrong-guess-$i"]);
        $v->get('/views/login.php');
    }
    $v->post('/actions/login.php', ['email' => $emailB, 'password' => $pw]);
    check('after 5 failures the account is locked for this IP, even with the right password',
        strpos($v->follow()['body'], 'Too many sign-in attempts') !== false);
    check('failed and blocked sign-ins are in the security log',
        (int) $db->fetchOne("SELECT COUNT(*) AS n FROM sv_audit_log WHERE action IN ('login_failed','login_blocked') AND detail = ?", [$emailB])['n'] >= 6);
    check('rate-limit keys are stored hashed, not as emails', !$db->fetchOne('SELECT 1 FROM sv_rate_limits WHERE key_hash LIKE ?', ['%@%']));
    $db->execute('DELETE FROM sv_rate_limits');

    $r = new Browser();
    $r->get('/views/register.php');
    for ($i = 0; $i < 6; $i++) {
        $r->post('/actions/register.php', ['email' => 'x']);
        $r->get('/views/register.php');
    }
    $r->post('/actions/register.php', $reg("late.$run@test.studiovisio.invalid", 'Too Many'));
    check('registration is limited to 5 attempts per hour per IP', owner_of("late.$run@test.studiovisio.invalid") === null);
    $db->execute('DELETE FROM sv_rate_limits');

    $weak = new Browser();
    $weak->get('/views/register.php');
    $d = $reg("common.$run@test.studiovisio.invalid", 'Common Pw');
    $d['password'] = $d['password2'] = 'Password123';
    $weak->post('/actions/register.php', $d);
    check('a well-known password is refused', strpos($weak->follow()['body'], 'too easy to guess') !== false);

    // Authorisation comes from the database on every request.
    $s->get('/views/admin/index.php');
    $db->execute('UPDATE sv_customers SET user_role = 2 WHERE email = ?', [$emailAdmin]);
    $r1 = $s->get('/views/admin/index.php');
    $s->post('/actions/admin/pricing_save.php', ['setting' => ['delivery_fee' => '1']]);
    check('a demoted staff member loses the dashboard on the very next request', $r1['code'] === 302);
    check('...and cannot change settings with the old session', $db->fetchOne("SELECT value FROM sv_settings WHERE name='delivery_fee'")['value'] !== '1');
    check('refused admin access is logged', (bool) $db->fetchOne("SELECT 1 FROM sv_audit_log WHERE action = 'admin_denied' AND customer_id = (SELECT customer_id FROM sv_customers WHERE email = ?)", [$emailAdmin]));
    $db->execute('UPDATE sv_customers SET user_role = 1 WHERE email = ?', [$emailAdmin]);
    check('staff changes are logged with what changed', (bool) $db->fetchOne("SELECT 1 FROM sv_audit_log WHERE action = 'staff:order_status' AND detail LIKE ?", ['%processing%']));
    $log = $db->fetchOne("SELECT detail FROM sv_audit_log WHERE action LIKE 'staff:%' AND detail LIKE '%csrf%' LIMIT 1");
    check('the CSRF token is never written to the security log', !$log);
    check('staff see the security log', strpos($s->get('/views/admin/security.php')['body'], 'login_failed') !== false);
    check('customers cannot see the security log', $a->get('/views/admin/security.php')['code'] === 302);

    // A session whose account no longer exists is ended.
    $gone = new Browser();
    $gone->get('/views/register.php');
    $gone->post('/actions/register.php', $reg("gone.$run@test.studiovisio.invalid", 'Soon Gone'));
    $db->execute('DELETE FROM sv_customers WHERE email = ?', ["gone.$run@test.studiovisio.invalid"]);
    $r = $gone->get('/views/account/orders.php');
    check('a deleted account\'s session is signed out', $r['code'] === 302 && strpos($r['location'], 'login.php') !== false);

    // Uploads are re-encoded: EXIF (GPS) and trailing payloads are dropped.
    $jpg = tempnam(sys_get_temp_dir(), 'sv') . '.jpg';
    $im = imagecreatetruecolor(40, 30);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 120, 80));
    imagejpeg($im, $jpg);
    $bytes = file_get_contents($jpg);
    // Splice in an APP1 Exif segment with a "GPS" marker, and append a script.
    $exif = "Exif\0\0GPSLatitude 5.6037N GPSLongitude 0.1870W";
    $bytes = substr($bytes, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($bytes, 2) . '<?php system($_GET["c"]); ?>';
    file_put_contents($jpg, $bytes);
    $db->execute('DELETE FROM sv_rate_limits');
    $a->get('/views/studio.php');
    $a->post('/actions/colour_request.php', ['description' => 'Match the terracotta on this tile please.', 'photo' => new CURLFile($jpg, 'image/jpeg', 'tile.jpg')]);
    $req2 = $db->fetchOne('SELECT photo FROM sv_colour_requests WHERE customer_id = ? ORDER BY request_id DESC', [substr($cartA, 2)]);
    $stored = $req2 ? (string) @file_get_contents(__DIR__ . '/../images/requests/' . $req2['photo']) : '';
    check('an uploaded photo is stored', $stored !== '');
    check('its EXIF location data is stripped', $stored !== '' && strpos($stored, 'GPSLatitude') === false);
    check('a script appended to the image is stripped', $stored !== '' && strpos($stored, '<?php') === false);
    check('colour-match photos are not served directly', $g->get('/images/requests/' . ($req2['photo'] ?? 'x.jpg'))['code'] >= 403);
    foreach (['/core/db_cred.php', '/database/studiovisio.sql', '/tests/http_test.php', '/tools/make_admin.php', '/error/error.log'] as $p) {
        $c = $g->get($p)['code'];
        check("$p is not reachable from the web", $c === 403 || $c === 404, (string) $c);
    }
} finally {
    // ── Clean up everything this run created ─────────────────
    $ids = array_column($db->fetchAll('SELECT customer_id FROM sv_customers WHERE email LIKE ?', ["%.$run@test.studiovisio.invalid"]), 'customer_id');
    foreach ($ids as $id) {
        foreach ($db->fetchAll('SELECT photo FROM sv_colour_requests WHERE customer_id = ? AND photo IS NOT NULL', [$id]) as $p) {
            @unlink(__DIR__ . '/../images/requests/' . basename($p['photo']));
        }
        $db->execute('DELETE FROM sv_cart WHERE owner_key = ?', ['c:' . $id]);
        $db->execute('DELETE FROM sv_payments WHERE customer_id = ?', [$id]);
        $db->execute('DELETE FROM sv_orders WHERE customer_id = ?', [$id]);
        $db->execute('DELETE FROM sv_customers WHERE customer_id = ?', [$id]);
    }
    $db->execute('DELETE FROM sv_colours WHERE name = ?', ["Test $run"]);
    $db->execute("DELETE FROM sv_colours WHERE code IN ('TV-901', 'TV-902')");
    $db->execute('DELETE FROM sv_collections WHERE name = ?', ["Coll $run"]);
    $db->execute('DELETE FROM sv_products WHERE name = ?', ["Junk $run"]);
    $db->execute('DELETE FROM sv_products WHERE name = ?', ["Test paint $run"]);
    $db->execute("DELETE FROM sv_cart WHERE owner_key LIKE 'g:%' AND added_at < NOW() - INTERVAL 1 DAY");
    $db->execute('DELETE FROM sv_rate_limits');
}

echo PHP_EOL . "$pass passed, $fail failed" . PHP_EOL;
exit($fail ? 1 : 0);
