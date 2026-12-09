<?php
/**
 * db_class.php — the database base class every model extends.
 *
 * PDO with real prepared statements and exceptions. Models inherit
 * fetchAll() / fetchOne() / execute() and add the SQL; nothing here prints
 * HTML or reads the request.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

require_once __DIR__ . '/db_cred.php';

class Database
{
    /** One connection per request, shared by every model. */
    private static $shared = null;

    protected $conn;

    public function __construct()
    {
        if (self::$shared === null) {
            try {
                self::$shared = new PDO(
                    'mysql:host=' . DB_HOST . ';port=' . (defined('DB_PORT') ? DB_PORT : 3306)
                        . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                    DB_USER,
                    DB_PASS,
                    [
                        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES   => false,
                    ]
                );
            } catch (PDOException $e) {
                if (function_exists('log_error')) {
                    log_error('DB connection failed: ' . $e->getMessage());
                }
                http_response_code(503);
                die('The shop is temporarily unavailable. Please try again shortly.');
            }
        }
        $this->conn = self::$shared;
    }

    /** @return array list of rows */
    public function fetchAll($sql, $params = [])
    {
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array|false one row */
    public function fetchOne($sql, $params = [])
    {
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch();
    }

    /** @return int rows affected */
    public function execute($sql, $params = [])
    {
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public function lastInsertId()
    {
        return (int) $this->conn->lastInsertId();
    }

    public function getConnection()
    {
        return $this->conn;
    }
}
