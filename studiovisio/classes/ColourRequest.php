<?php
/**
 * ColourRequest.php — model for sv_colour_requests: "match this colour"
 * requests the Design Studio mixes by hand. SQL only.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

require_once __DIR__ . '/../core/db_class.php';

class ColourRequest extends Database
{
    public function create($customerId, $hex, $description, $photo)
    {
        $this->execute('INSERT INTO sv_colour_requests (customer_id, target_hex, description, photo) VALUES (?, ?, ?, ?)',
            [$customerId, $hex, $description, $photo]);
        return $this->lastInsertId();
    }

    public function byCustomer($customerId)
    {
        return $this->fetchAll('SELECT * FROM sv_colour_requests WHERE customer_id = ? ORDER BY request_id DESC', [$customerId]);
    }

    public function getById($id)
    {
        return $this->fetchOne(
            'SELECT r.*, c.full_name, c.email, c.phone, c.customer_type FROM sv_colour_requests r
               JOIN sv_customers c ON c.customer_id = r.customer_id WHERE r.request_id = ?',
            [$id]
        );
    }

    /** One request, only if it belongs to $customerId (owner check in the query). */
    public function getForCustomer($id, $customerId)
    {
        return $this->fetchOne('SELECT * FROM sv_colour_requests WHERE request_id = ? AND customer_id = ?', [$id, $customerId]);
    }

    public function listAll($status = '')
    {
        return $this->fetchAll(
            'SELECT r.*, c.full_name, c.email, c.phone, c.customer_type FROM sv_colour_requests r
               JOIN sv_customers c ON c.customer_id = r.customer_id
              ' . ($status !== '' ? 'WHERE r.status = ?' : '') . ' ORDER BY r.request_id DESC',
            $status !== '' ? [$status] : []
        );
    }

    public function update($id, $status, $note)
    {
        return $this->execute('UPDATE sv_colour_requests SET status = ?, staff_note = ? WHERE request_id = ?',
            [$status, $note ?: null, $id]);
    }

    public function countOpen()
    {
        return (int) $this->fetchOne("SELECT COUNT(*) AS n FROM sv_colour_requests WHERE status IN ('new','mixing')")['n'];
    }
}
