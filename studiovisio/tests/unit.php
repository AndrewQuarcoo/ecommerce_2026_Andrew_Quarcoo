<?php
/**
 * unit.php — tests for the pure functions (pricing, delivery, colour helpers).
 *   php tests/unit.php
 * No database or web server needed.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/../core/pricing.php';
require_once __DIR__ . '/../core/proxy.php';    // pure on the CLI: applies nothing
require_once __DIR__ . '/../core/validate.php';

// core.php starts a session and sends headers; the helpers under test are
// pure, so load just their definitions.
$src = file_get_contents(__DIR__ . '/../core/core.php');
foreach (['clean_hex', 'ink_on', 'money', 'is_safe_local_url', 'e'] as $fn) {
    if (!preg_match('/function ' . $fn . '\(.*?\n}\n/s', $src, $m)) {
        fwrite(STDERR, "could not load $fn\n");
        exit(1);
    }
    eval($m[0]);
}

$pass = 0;
$fail = 0;
function check($name, $cond)
{
    global $pass, $fail;
    $cond ? $pass++ : $fail++;
    echo ($cond ? '  ok   ' : '  FAIL ') . $name . PHP_EOL;
}

$tins = [['size_id' => 1, 'litres' => 1, 'price' => 85], ['size_id' => 2, 'litres' => 4, 'price' => 300],
         ['size_id' => 3, 'litres' => 20, 'price' => 1350]];

echo "tins_for\n";
check('nothing needed buys nothing', tins_for(0, $tins) === ['tins' => [], 'cost' => 0.0, 'litres' => 0]);
check('0.4 L rounds up to one 1 L tin', tins_for(0.4, $tins)['tins'] === [1 => 1]);
check('4 L is one 4 L tin, not four 1 L', tins_for(4, $tins)['tins'] === [2 => 1]);
check('3.5 L: 4 L tin (300) beats four 1 L (340)', tins_for(3.5, $tins)['tins'] === [2 => 1]);
check('3 L: three 1 L (255) beat a 4 L (300)', tins_for(3, $tins)['tins'] === [1 => 3]);
$r = tins_for(17, $tins);
check('17 L never costs more than one 20 L tin', $r['cost'] <= 1350 && $r['litres'] >= 17);
check('17 L picks 4×4 L + 1×1 L at GH₵ 1,285', $r['tins'] === [2 => 4, 1 => 1] && $r['cost'] === 1285.0);
check('19 L: one 20 L tin (1350) beats 4×4 L + 3×1 L (1455)', tins_for(19, $tins)['tins'] === [3 => 1]);
check('40 L is two 20 L tins', tins_for(40, $tins)['tins'] === [3 => 2]);
check('litres held is at least what is needed', tins_for(9.2, $tins)['litres'] >= 9.2);
check('no tins on sale buys nothing', tins_for(5, [])['tins'] === []);
check('zero-priced sizes are ignored', tins_for(2, [['size_id' => 9, 'litres' => 1, 'price' => 0]])['tins'] === []);
$silk = array_map(fn($t) => ['price' => tin_price($t['price'], 1.15)] + $t, $tins);
check('Silk 4 L costs 300 × 1.15 = 345', tins_for(4, $silk)['cost'] === 345.0);

echo "wall_area / litres_for\n";
check('4 × 2.7 wall is 10.8 m²', abs(wall_area(4, 2.7) - 10.8) < 1e-9);
check('a door and a window come off', abs(wall_area(4, 2.7, 1, 1) - (10.8 - 1.9 - 1.5)) < 1e-9);
check('area is never negative', wall_area(1, 1, 3, 3) === 0.0);
check('24 m², 2 coats at 12 m²/L is 4 L', abs(litres_for(24, 2, 12) - 4) < 1e-9);
check('zero coverage gives zero, not division by zero', litres_for(10, 2, 0) === 0.0);

echo "delivery_fee_for\n";
check('pickup is free', delivery_fee_for('pickup', 100, 40, 1500) === 0.0);
check('delivery under the threshold pays the fee', delivery_fee_for('delivery', 100, 40, 1500) === 40.0);
check('delivery at the threshold is free', delivery_fee_for('delivery', 1500, 40, 1500) === 0.0);
check('threshold 0 means never free', delivery_fee_for('delivery', 99999, 40, 0) === 40.0);

echo "helpers\n";
check('clean_hex accepts #AABBCC and lower-cases it', clean_hex('#AABBCC') === '#aabbcc');
check('clean_hex rejects 3-digit and junk', clean_hex('#abc') === null && clean_hex('red') === null && clean_hex('#12345g') === null);
check('clean_hex rejects CSS injection', clean_hex('#000000;background:url(x)') === null);
check('dark ink on a light colour', ink_on('#f7f5ef') === '#2b1d16');
check('white ink on a dark colour', ink_on('#2b3553') === '#ffffff');
check('money formats cedis', money(1350) === 'GH₵ 1,350.00');
check('safe local URL accepted', is_safe_local_url('/studiovisio/views/cart.php'));
check('protocol-relative URL refused', !is_safe_local_url('//evil.example/x'));
check('absolute URL refused', !is_safe_local_url('https://evil.example/'));
check('backslash trick refused', !is_safe_local_url('/\\evil.example'));
check('e() escapes quotes and tags', e('<a href="x">\'') === '&lt;a href=&quot;x&quot;&gt;&#039;');

echo "proxy_facts (paint.visiostudioworks.com Worker)\n";
$secret = str_repeat('k', 64);
$fwd = ['HTTP_X_SV_PROXY_KEY' => $secret, 'HTTP_X_SV_CLIENT_IP' => '41.66.1.2', 'HTTP_X_SV_PROTO' => 'https'];
$f = proxy_facts($fwd, $secret);
check('right secret: client IP and HTTPS believed', $f['trusted'] && $f['ip'] === '41.66.1.2' && $f['https']);
check('wrong secret: nothing believed', proxy_facts(['HTTP_X_SV_PROXY_KEY' => 'guess'] + $fwd, $secret)['trusted'] === false);
check('no secret header: nothing believed', proxy_facts(['HTTP_X_SV_CLIENT_IP' => '1.2.3.4'], $secret)['trusted'] === false);
check('no secret configured: never trusted', proxy_facts($fwd, null)['trusted'] === false);
check('short configured secret refused', proxy_facts(['HTTP_X_SV_PROXY_KEY' => 'abc'] + $fwd, 'abc')['trusted'] === false);
check('empty sent key never matches', proxy_facts(['HTTP_X_SV_PROXY_KEY' => ''] + $fwd, $secret)['trusted'] === false);
check('junk client IP is dropped, not used', proxy_facts(['HTTP_X_SV_CLIENT_IP' => '1.2.3.4, 5.6.7.8'] + $fwd, $secret)['ip'] === null);
check('IPv6 client IP accepted', proxy_facts(['HTTP_X_SV_CLIENT_IP' => '2c0f:2a80::1'] + $fwd, $secret)['ip'] === '2c0f:2a80::1');
check('plain-HTTP visitor is not marked HTTPS', proxy_facts(['HTTP_X_SV_PROTO' => 'http'] + $fwd, $secret)['https'] === false);

echo "validation: shared cases (tests/validation_cases.json, also run by tests/validate.test.mjs)\n";
$cases = json_decode(file_get_contents(__DIR__ . '/validation_cases.json'), true)['cases'];
foreach ($cases as $c) {
    if (($c['needs'] ?? '') === 'intl' && !class_exists('Normalizer')) {
        echo '  skip ' . $c['rule'] . ' ' . json_encode($c['input']) . " (needs the intl extension; the live server has it)\n";
        continue;
    }
    $r = check_field($c['rule'], $c['input'], $c['required'] ?? true);
    $okValue = !array_key_exists('value', $c) || $r['value'] === $c['value'];
    $label = $c['rule'] . ' ' . json_encode($c['input'], JSON_UNESCAPED_UNICODE) . ' → ' . ($c['ok'] ? 'accepted' : 'refused');
    check(mb_strimwidth($label, 0, 90, '…'), $r['ok'] === $c['ok'] && $okValue);
}

echo "validation: reading request values\n";
check('an array is not a string (name[]=x is never "Array")', input_str(['n' => ['x']], 'n') === null);
check('a missing value reads as empty', input_str([], 'n') === '');
check('a string is passed through untouched', input_str(['n' => ' a '], 'n') === ' a ');
check('"5" is the number 5', input_int(['q' => '5'], 'q', 1, 999) === 5);
foreach (['5abc', '1e3', ' 5', '5.0', '0x10', '', '+5'] as $bad) {
    check("\"$bad\" is not a whole number", input_int(['q' => $bad], 'q') === null);
}
check('an array is not a number', input_int(['q' => ['5']], 'q') === null);
check('numbers outside the bounds are refused', input_int(['q' => '1000'], 'q', 1, 999) === null && input_int(['q' => '0'], 'q', 1, 999) === null);
check('"85.50" is an amount', input_decimal('85.50') === 85.5);
foreach (['-1', '1e5', '85.555', 'abc', '', '1,000'] as $bad) {
    check("\"$bad\" is not an amount", input_decimal($bad) === null);
}
check('amount above the maximum refused', input_decimal('100001', 0, 100000) === null);
check('invalid UTF-8 is refused, not stored', clean_text("Ama\xC3\x28") === null);
check('validate_fields writes back cleaned values', (function () {
    $d = ['full_name' => "  Ama \u{00A0} Mensah ", 'company' => ' '];
    $e = validate_fields($d, ['full_name' => 'person_name', 'company' => '?company']);
    return !$e && $d['full_name'] === 'Ama Mensah' && $d['company'] === '';
})());
check('validate_fields reports every failing field', count((function () {
    $d = ['full_name' => '   ', 'phone' => 'x', 'city' => ['a']];
    return validate_fields($d, ['full_name' => 'person_name', 'phone' => 'phone', 'city' => 'place']);
})()) === 3);

echo PHP_EOL . "$pass passed, $fail failed" . PHP_EOL;
exit($fail ? 1 : 0);
