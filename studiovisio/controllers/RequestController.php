<?php
/**
 * RequestController.php — Design Studio colour-match requests.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

require_once __DIR__ . '/../classes/ColourRequest.php';

class RequestController
{
    private $req;

    public function __construct()
    {
        $this->req = new ColourRequest();
    }

    const STATUSES = ['new' => 'New', 'mixing' => 'Being matched', 'ready' => 'Ready to order', 'closed' => 'Closed'];

    public function create($customerId, $hex, $description, $photoFile)
    {
        $text = check_field('request_text', $description);
        if (!$text['ok']) {
            return ['success' => false, 'error' => $text['error']];
        }
        $description = $text['value'];
        if ($hex === null || !is_string($hex)) {
            return ['success' => false, 'error' => 'Pick the on-screen colour again.'];
        }
        if ($hex !== '') {
            $hex = clean_hex($hex);
            if ($hex === null) {
                return ['success' => false, 'error' => 'Pick the on-screen colour again.'];
            }
        } else {
            $hex = null;
        }
        $img = validate_uploaded_image($photoFile);
        if (!$img['ok']) {
            return ['success' => false, 'error' => $img['error']];
        }
        $photo = null;
        if ($img['present']) {
            $photo = store_uploaded_image($photoFile, __DIR__ . '/../images/requests', 'r', $img['mime']);
            if ($photo === null) {
                return ['success' => false, 'error' => 'We could not save the photo. Please try again.'];
            }
        }
        $id = $this->req->create((int) $customerId, $hex, $description, $photo);
        return ['success' => true, 'id' => $id];
    }

    public function byCustomer($customerId)
    {
        return $this->req->byCustomer((int) $customerId);
    }

    public function listAll($status = '')
    {
        return $this->req->listAll(isset(self::STATUSES[$status]) ? $status : '');
    }

    public function getById($id)
    {
        return $this->req->getById((int) $id);
    }

    public function getForCustomer($id, $customerId)
    {
        return $this->req->getForCustomer((int) $id, (int) $customerId);
    }

    public function update($id, $status, $note)
    {
        if (!is_string($status) || !isset(self::STATUSES[$status])) {
            return ['success' => false, 'error' => 'Choose a status.'];
        }
        $n = check_field('note', $note, false);
        if (!$n['ok']) {
            return ['success' => false, 'error' => $n['error']];
        }
        if (!$this->req->getById((int) $id)) {
            return ['success' => false, 'error' => 'That request no longer exists.'];
        }
        $this->req->update((int) $id, $status, $n['value']);
        return ['success' => true];
    }

    public function countOpen()
    {
        return $this->req->countOpen();
    }
}
