<?php
/**
 * Customer.php — model for sv_customers. SQL only.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

require_once __DIR__ . '/../core/db_class.php';

class Customer extends Database
{
    public function create($d)
    {
        $this->execute(
            'INSERT INTO sv_customers (full_name, email, password_hash, phone, city, address, customer_type, company)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$d['full_name'], $d['email'], password_hash($d['password'], PASSWORD_DEFAULT), $d['phone'],
             $d['city'], $d['address'] ?: null, $d['customer_type'], $d['company'] ?: null]
        );
        return $this->lastInsertId();
    }

    public function getByEmail($email)
    {
        return $this->fetchOne('SELECT * FROM sv_customers WHERE email = ?', [$email]);
    }

    public function getById($id)
    {
        return $this->fetchOne('SELECT * FROM sv_customers WHERE customer_id = ?', [$id]);
    }

    public function updateProfile($id, $d)
    {
        return $this->execute(
            'UPDATE sv_customers SET full_name = ?, phone = ?, city = ?, address = ?, customer_type = ?, company = ?
              WHERE customer_id = ?',
            [$d['full_name'], $d['phone'], $d['city'], $d['address'] ?: null, $d['customer_type'],
             $d['company'] ?: null, $id]
        );
    }

    /** Re-hash in place when PHP's default algorithm moves on. */
    public function rehash($id, $password)
    {
        return $this->execute('UPDATE sv_customers SET password_hash = ? WHERE customer_id = ?',
            [password_hash($password, PASSWORD_DEFAULT), $id]);
    }

    /** Admin list with what each customer has spent. */
    public function listWithSpend($type = '')
    {
        $where  = $type !== '' ? 'WHERE c.customer_type = ?' : '';
        $params = $type !== '' ? [$type] : [];
        return $this->fetchAll(
            "SELECT c.customer_id, c.full_name, c.email, c.phone, c.city, c.customer_type, c.company,
                    c.user_role, c.created_at,
                    COUNT(o.order_id) AS orders, COALESCE(SUM(o.total), 0) AS spent
               FROM sv_customers c
          LEFT JOIN sv_orders o ON o.customer_id = c.customer_id AND o.status NOT IN ('pending','cancelled')
               $where
           GROUP BY c.customer_id, c.full_name, c.email, c.phone, c.city, c.customer_type, c.company,
                    c.user_role, c.created_at
           ORDER BY c.created_at DESC",
            $params
        );
    }
}
