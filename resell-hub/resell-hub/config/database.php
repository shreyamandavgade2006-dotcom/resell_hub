<?php
/**
 * ReSell Hub — Database configuration
 * ------------------------------------
 * Default credentials match a standard XAMPP install (root / no password).
 * Override with environment variables if your setup differs:
 *   DB_HOST, DB_NAME, DB_USER, DB_PASS
 */

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'resell_hub');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

/* Absolute path of the uploads folder (product images). */
define('UPLOAD_PATH', dirname(__DIR__) . '/uploads');

/**
 * Returns a shared PDO connection (singleton).
 * All queries in the project use PDO prepared statements.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            die('Database connection failed. Is MySQL running and database "' . DB_NAME . '" imported? '
                . 'Details: ' . htmlspecialchars($e->getMessage()));
        }
    }
    return $pdo;
}
