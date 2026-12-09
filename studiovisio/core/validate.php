<?php
/**
 * validate.php — input cleaning and validation for every form and endpoint.
 *
 * The browser checks the same rules (js/validate.js) so people get instant
 * feedback, but anything can be sent to the server directly, so these rules
 * are the ones that count. tests/validation_cases.json lists the cases both
 * must agree on; tests/unit.php runs them here and tests/validate.test.mjs
 * runs them in JavaScript.
 *
 * Reading input
 *   input_str($src, $key)   the raw string, '' if missing, null if it is not a
 *                           string (an array such as name[]=x is never "Array")
 *   input_int(...)          a whole number written as digits, else null
 *                           ("5abc", "1e3", " 5" and arrays are refused)
 *   input_decimal(...)      a non-negative amount with up to 2 decimals
 *
 * Cleaning text: clean_text()
 *   - refuses non-strings and invalid UTF-8;
 *   - removes invisible characters (zero-width space, joiners, BOM, soft hyphen)
 *     and turns every kind of space (non-breaking, ideographic, tab...) into
 *     an ordinary space, then collapses runs and trims, so "   " and
 *     "\u{00A0}\u{200B}" both become "" and are caught as empty;
 *   - refuses any other control character (NUL, ESC, bidi overrides...);
 *   - single-line fields lose line breaks; multi-line ones keep them.
 *
 * Rules: check_field($rule, $value, $required) returns the cleaned value or
 * a message. validate_fields() applies a whole form spec and writes the
 * cleaned values back.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

/** Raw string input: '' if absent, null if the value is not a string. */
function input_str(array $src, $key)
{
    if (!array_key_exists($key, $src) || $src[$key] === null) {
        return '';
    }
    return is_string($src[$key]) ? $src[$key] : null;
}

/** Whole number written as digits (optional leading minus), within bounds, else null. */
function input_int(array $src, $key, $min = PHP_INT_MIN, $max = PHP_INT_MAX)
{
    $v = $src[$key] ?? null;
    if (is_int($v)) {
        $n = $v;
    } elseif (is_string($v) && preg_match('/^-?\d{1,15}$/', $v)) {
        $n = (int) $v;
    } else {
        return null;
    }
    return ($n < $min || $n > $max) ? null : $n;
}

/** Non-negative amount such as "85", "85.5" or "1350.00", within bounds, else null. */
function input_decimal($v, $min = 0, $max = 1000000, $places = 2)
{
    if (is_int($v) || is_float($v)) {
        $v = (string) $v;
    }
    if (!is_string($v) || !preg_match('/^\d{1,9}(\.\d{1,' . (int) $places . '})?$/', trim($v))) {
        return null;
    }
    $n = (float) trim($v);
    return ($n < $min || $n > $max) ? null : $n;
}

/** A query-string value, cleaned and cut to $max characters; $default if absent or not a string. */
function query_str($key, $default = '', $max = 60)
{
    $v = clean_text(input_str($_GET, $key));
    return ($v === null || $v === '') ? $default : mb_substr($v, 0, $max);
}

/** A query-string id or number (digits only), or 0. */
function query_int($key)
{
    return input_int($_GET, $key, 0, 2147483647) ?? 0;
}

/** Zero-width and other invisible formatting characters that are stripped. */
const INVISIBLE_CHARS = '/[\x{00AD}\x{180E}\x{200B}-\x{200F}\x{2060}-\x{2064}\x{FEFF}]/u';

/**
 * Clean user text. Returns the tidy string, or null if the value cannot be
 * accepted at all (not a string, broken UTF-8, control characters).
 */
function clean_text($v, $multiline = false)
{
    if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) {
        return null;
    }
    if (class_exists('Normalizer')) {
        $v = Normalizer::normalize($v, Normalizer::FORM_C) ?: $v;
    }
    $v = preg_replace(INVISIBLE_CHARS, '', $v);
    $v = str_replace(["\r\n", "\r"], "\n", $v);
    if (!$multiline) {
        $v = str_replace("\n", ' ', $v);
    }
    // Every Unicode space (and tab) becomes a plain space.
    $v = preg_replace('/[\t\p{Zs}]/u', ' ', $v);
    // Anything else invisible or controlling (NUL, ESC, bidi overrides,
    // private use, unpaired surrogates) is refused rather than stored.
    if (preg_match($multiline ? '/[^\P{C}\n]/u' : '/\p{C}/u', $v)) {
        return null;
    }
    if ($multiline) {
        $lines = array_map(fn($l) => trim(preg_replace('/ {2,}/', ' ', $l)), explode("\n", $v));
        $v = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    } else {
        $v = trim(preg_replace('/ {2,}/', ' ', $v));
    }
    return $v;
}

/** Number of letters (any script) in a string. */
function letter_count($s)
{
    return preg_match_all('/\p{L}/u', (string) $s);
}

/**
 * Field rules. Each has length limits, an optional character whitelist, a
 * minimum number of letters or letters-and-digits, and the message shown.
 * The same table is in js/validate.js.
 */
const FIELD_RULES = [
    // People's names: letters in any script, with spaces, hyphens, apostrophes
    // and full stops between them ("Ama Mensah-Owusu", "Kwame O'Neil", "J. Quarcoo").
    'person_name' => ['min' => 2, 'max' => 100, 'letters' => 2,
        'pattern' => '/^\p{L}[\p{L}\p{M}\'\x{2019} .-]*$/u', 'end' => '/[\p{L}\p{M}.]$/u',
        'msg' => 'Enter your name using letters (spaces, hyphens and apostrophes are fine).'],
    // Towns and areas: "Tema Community 25", "East Legon", "Kumasi (Adum)".
    'place' => ['min' => 2, 'max' => 60, 'letters' => 2,
        'pattern' => '/^[\p{L}\p{M}\p{N} \'\x{2019}.,()\/&#-]+$/u',
        'msg' => 'Enter a town or area using letters and numbers.'],
    // Addresses and landmarks, including GhanaPost digital addresses (GA-123-4567).
    'address' => ['min' => 5, 'max' => 255, 'letters' => 1, 'alnum' => 3,
        'pattern' => '/^[\p{L}\p{M}\p{N} \'\x{2019}.,()\/&#:;+-]+$/u',
        'msg' => 'Enter an address or landmark (letters and numbers, at least 5 characters).'],
    'company' => ['min' => 2, 'max' => 100, 'alnum' => 2,
        'pattern' => '/^[\p{L}\p{M}\p{N} \'\x{2019}.,()\/&@+#!-]+$/u',
        'msg' => 'Enter a company name using letters and numbers.'],
    // Short labels staff type: colour, collection, category and product names.
    'label' => ['min' => 1, 'max' => 60, 'alnum' => 1,
        'pattern' => '/^[\p{L}\p{M}\p{N} \'\x{2019}".,()\/&+#%:×-]+$/u',
        'msg' => 'Use letters and numbers (60 characters at most).'],
    'product_name' => ['min' => 2, 'max' => 100, 'alnum' => 2,
        'pattern' => '/^[\p{L}\p{M}\p{N} \'\x{2019}".,()\/&+#%:×-]+$/u',
        'msg' => 'Enter a product name using letters and numbers (100 characters at most).'],
    // Free text: notes, descriptions. Any printable text, line breaks allowed.
    'note' => ['min' => 0, 'max' => 500, 'multiline' => true,
        'msg' => 'Keep this to 500 characters.'],
    'description' => ['min' => 0, 'max' => 255, 'multiline' => true,
        'msg' => 'Keep the description to 255 characters.'],
    'long_description' => ['min' => 0, 'max' => 1000, 'multiline' => true,
        'msg' => 'Keep the description to 1,000 characters.'],
    // A colour-match request must actually describe something.
    'request_text' => ['min' => 10, 'max' => 1000, 'letters' => 5, 'multiline' => true,
        'msg' => 'Describe the colour in a sentence or two (10 to 1,000 characters).'],
    'hours' => ['min' => 0, 'max' => 100,
        'msg' => 'Keep opening hours to 100 characters.'],
];

const REQUIRED_MSG = 'This field is required.';

/**
 * Check one value against a rule.
 * @return array ['ok' => bool, 'value' => cleaned string, 'error' => ?string]
 */
function check_field($rule, $value, $required = true)
{
    $special = ['email', 'phone', 'password'];
    if (in_array($rule, $special, true)) {
        return check_special($rule, $value, $required);
    }
    $r = FIELD_RULES[$rule];
    $clean = clean_text($value, !empty($r['multiline']));
    if ($clean === null) {
        return ['ok' => false, 'value' => '', 'error' => 'That contains characters we cannot accept.'];
    }
    if ($clean === '') {
        return $required && $r['min'] > 0
            ? ['ok' => false, 'value' => '', 'error' => REQUIRED_MSG]
            : ['ok' => true, 'value' => '', 'error' => null];
    }
    $len = mb_strlen($clean);
    $bad = $len < $r['min'] || $len > $r['max']
        || (isset($r['pattern']) && !preg_match($r['pattern'], $clean))
        || (isset($r['end']) && !preg_match($r['end'], $clean))
        || (isset($r['letters']) && letter_count($clean) < $r['letters'])
        || (isset($r['alnum']) && preg_match_all('/[\p{L}\p{N}]/u', $clean) < $r['alnum']);
    return $bad ? ['ok' => false, 'value' => $clean, 'error' => $r['msg']]
                : ['ok' => true, 'value' => $clean, 'error' => null];
}

/** Email, Ghana phone and password have their own rules. */
function check_special($rule, $value, $required)
{
    if ($rule === 'password') {
        // Passwords are taken exactly as typed (no trimming), but must be
        // real text. bcrypt only reads the first 72 bytes, so longer ones
        // are refused rather than silently cut.
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match('/\p{Cc}/u', $value)) {
            return ['ok' => false, 'value' => '', 'error' => 'That contains characters we cannot accept.'];
        }
        if ($value === '' && $required) {
            return ['ok' => false, 'value' => '', 'error' => REQUIRED_MSG];
        }
        if (strlen($value) > 72) {
            return ['ok' => false, 'value' => '', 'error' => 'Use 72 characters or fewer.'];
        }
        // A letter and a digit are required, so a password of spaces alone
        // can never pass.
        if (mb_strlen($value) < 8 || !preg_match('/\p{L}/u', $value) || !preg_match('/\p{N}/u', $value)) {
            return ['ok' => false, 'value' => '', 'error' => 'Use at least 8 characters with a letter and a number.'];
        }
        return ['ok' => true, 'value' => $value, 'error' => null];
    }
    $clean = clean_text($value);
    if ($clean === null) {
        return ['ok' => false, 'value' => '', 'error' => 'That contains characters we cannot accept.'];
    }
    if ($clean === '') {
        return $required ? ['ok' => false, 'value' => '', 'error' => REQUIRED_MSG]
                         : ['ok' => true, 'value' => '', 'error' => null];
    }
    if ($rule === 'email') {
        $clean = strtolower($clean);
        [$local, $domain] = array_pad(explode('@', $clean, 2), 2, '');
        $labelsOk = !array_filter(explode('.', $domain), fn($l) => $l === '' || $l[0] === '-' || substr($l, -1) === '-');
        $ok = strlen($clean) <= 100 && filter_var($clean, FILTER_VALIDATE_EMAIL) !== false
            && preg_match('/^[a-z0-9._%+\'-]+@[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/', $clean)
            && !preg_match('/^\.|\.$|\.\./', $local) && $labelsOk;
        return $ok ? ['ok' => true, 'value' => $clean, 'error' => null]
                   : ['ok' => false, 'value' => $clean, 'error' => 'Enter a valid email address.'];
    }
    // Ghana phone: 0XX XXX XXXX or +233 XX XXX XXXX; spaces, hyphens and
    // brackets are allowed while typing and removed before saving.
    $digits = preg_replace('/[ ()-]/', '', $clean);
    $ok = (bool) preg_match('/^(\+233|0)[2-5]\d{8}$/', $digits);
    return $ok ? ['ok' => true, 'value' => $digits, 'error' => null]
               : ['ok' => false, 'value' => $clean, 'error' => 'Enter a Ghana phone number, e.g. 024 123 4567.'];
}

/**
 * Validate a whole form. $spec maps field => rule, with a leading '?' for
 * optional fields. Cleaned values are written back into $d.
 * @return array field => message for every failing field
 */
function validate_fields(array &$d, array $spec)
{
    $errors = [];
    foreach ($spec as $field => $rule) {
        $optional = $rule[0] === '?';
        $r = check_field(ltrim($rule, '?'), $d[$field] ?? '', !$optional);
        $d[$field] = $r['value'];
        if (!$r['ok']) {
            $errors[$field] = $r['error'];
        }
    }
    return $errors;
}
