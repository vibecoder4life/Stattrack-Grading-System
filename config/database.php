<?php
/**
 * config/database.php
 * The ONLY place that holds database credentials and opens the connection.
 */

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/../includes/functions.php';

$dbHost = getenv('DB_HOST');
$dbPort = getenv('DB_PORT');
$dbName = getenv('DB_NAME');
$dbUser = getenv('DB_USER');
$dbPass = getenv('DB_PASS');

define('DB_HOST', $dbHost !== false && $dbHost !== '' ? $dbHost : 'localhost');
define('DB_PORT', $dbPort !== false && $dbPort !== '' ? $dbPort : '3306');
define('DB_NAME', $dbName !== false && $dbName !== '' ? $dbName : 'stattrack_db');
define('DB_USER', $dbUser !== false && $dbUser !== '' ? $dbUser : 'root');
define('DB_PASS', $dbPass !== false ? $dbPass : '');

/**
 * Return the shared PDO connection (created once per request).
 * Technical details go to logs/error.log; the user only sees a friendly message.
 */
function getDBConnection(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,   // real prepared statements
            ];
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            logSystemError('Database connection failed: ' . $e->getMessage());
            http_response_code(503);
            die('The system is temporarily unavailable. Please try again later.');
        }
    }
    return $pdo;
}
