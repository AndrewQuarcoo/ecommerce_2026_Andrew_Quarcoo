<?php
/**
 * CustomerController.php — sign-up, sign-in and profile rules.
 *
 * Write methods return ['success' => bool, 'errors' => [field => message]]
 * so an action can flash them and refill the form.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

require_once __DIR__ . '/../classes/Customer.php';
require_once __DIR__ . '/../classes/Cart.php';

class CustomerController
{
    private $customers;

    public function __construct()
    {
        $this->customers = new Customer();
    }

    /**
     * Shared rules for the sign-up and profile forms (core/validate.php).
     * Cleans $d in place: names and places are tidied, the phone is stored
     * as digits.
     */
    private function validateProfile(array &$d)
    {
        $err = validate_fields($d, [
            'full_name' => 'person_name',
            'phone'     => 'phone',
            'city'      => 'place',
            'address'   => '?address',
            'company'   => '?company',
        ]);
        if (!is_string($d['customer_type'] ?? null) || !isset(CUSTOMER_TYPES[$d['customer_type']])) {
            $err['customer_type'] = 'Choose what describes you best.';
        }
        return $err;
    }

    public function register(array $d)
    {
        $err = $this->validateProfile($d);
        $err += validate_fields($d, ['email' => 'email']);
        if (!isset($err['email']) && $this->customers->getByEmail($d['email'])) {
            $err['email'] = 'An account with this email already exists. Sign in instead.';
        }
        $pw = check_field('password', $d['password'] ?? null);
        if (!$pw['ok']) {
            $err['password'] = $pw['error'];
        } elseif (self::isCommon($d['password'], $d['email'])) {
            $err['password'] = 'That password is too easy to guess. Choose another.';
        } elseif (!is_string($d['password2'] ?? null) || !hash_equals($d['password'], $d['password2'])) {
            $err['password2'] = 'The passwords do not match.';
        }
        if ($err) {
            return ['success' => false, 'errors' => $err];
        }
        try {
            $id = $this->customers->create($d);
        } catch (PDOException $e) {
            // Two sign-ups with one email at the same moment: the UNIQUE key wins.
            return ['success' => false, 'errors' => ['email' => 'An account with this email already exists.']];
        }
        return ['success' => true, 'customer' => $this->customers->getById($id)];
    }

    /**
     * Check a sign-in. The same message for a wrong email and a wrong
     * password, so the form does not reveal which emails have accounts.
     */
    public function login($email, $password)
    {
        $e = check_field('email', $email);
        $c = $e['ok'] ? $this->customers->getByEmail($e['value']) : null;
        $password = is_string($password) ? $password : '';
        // Verify against a dummy hash when the email is unknown, so the reply
        // takes as long as for a real account and timing reveals nothing.
        $hash = $c['password_hash'] ?? '$2y$10$a53tOgmEOfijih9HlCHuvONwTKjc6R/WGybY3t2k5hhirTIWnwUOG';
        if (!password_verify($password, $hash) || !$c) {
            return ['success' => false, 'errors' => ['email' => 'Email or password is incorrect.']];
        }
        if (password_needs_rehash($c['password_hash'], PASSWORD_DEFAULT)) {
            $this->customers->rehash($c['customer_id'], $password);
        }
        return ['success' => true, 'customer' => $c];
    }

    /**
     * Passwords attackers try first: the most common leaked passwords that
     * meet the length/letter/digit rule, and anything built on the email.
     */
    private static function isCommon($password, $email)
    {
        $p = strtolower($password);
        $common = ['password1', 'password123', 'passw0rd', '12345678a', 'abc12345', 'qwerty123', 'iloveyou1',
                   'welcome1', 'admin123', 'letmein1', 'football1', 'ghana123', 'accra123', 'studiovisio1'];
        $local = strtolower(strstr($email, '@', true) ?: '');
        return in_array($p, $common, true) || ($local !== '' && strlen($local) >= 4 && strpos($p, $local) !== false);
    }

    /** Put a customer in the session and bring their guest cart with them. */
    public function startSession(array $c)
    {
        $guestOwner = cart_owner();       // before the id is set: the guest's key
        session_regenerate_id(true);       // defeat session fixation
        $_SESSION['customer_id']   = (int) $c['customer_id'];
        $_SESSION['customer_name'] = $c['full_name'];
        $_SESSION['customer_email'] = $c['email'];
        $_SESSION['user_role']     = (int) $c['user_role'];
        $_SESSION['last_seen']     = time();
        (new Cart())->merge($guestOwner, cart_owner());
        unset($_SESSION['guest_token']);
    }

    public function getById($id)
    {
        return $this->customers->getById($id);
    }

    public function updateProfile($id, array $d)
    {
        $err = $this->validateProfile($d);
        if ($err) {
            return ['success' => false, 'errors' => $err];
        }
        $this->customers->updateProfile($id, $d);
        $_SESSION['customer_name'] = $d['full_name'];
        return ['success' => true];
    }

    public function listWithSpend($type = '')
    {
        return $this->customers->listWithSpend(isset(CUSTOMER_TYPES[$type]) ? $type : '');
    }
}
