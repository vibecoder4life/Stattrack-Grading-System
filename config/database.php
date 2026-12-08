<?php
/**
 * config/database.php
 * The ONLY place that holds database credentials and opens the connection.
 */

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/../includes/functions.php';

// Supports custom DB_* vars, Railway's native MYSQL* vars, MYSQL_URL / DATABASE_URL,
// and falls back to local XAMPP defaults when none are set.
$envFirst = static function (array $keys): ?string {
    foreach ($keys as $key) {
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return $val;
        }
    }
    return null;
};

$urlParts = [];
$dbUrl = $envFirst(['DB_URL', 'MYSQL_URL', 'DATABASE_URL']);
if ($dbUrl !== null) {
    $parsed = parse_url($dbUrl);
    if (is_array($parsed)) {
        $pathDb = isset($parsed['path']) ? ltrim($parsed['path'], '/') : '';
        $urlParts = [
            'host' => $parsed['host'] ?? null,
            'port' => isset($parsed['port']) ? (string)$parsed['port'] : null,
            'name' => $pathDb !== '' ? $pathDb : null,
            'user' => isset($parsed['user']) ? rawurldecode($parsed['user']) : null,
            'pass' => isset($parsed['pass']) ? rawurldecode($parsed['pass']) : null,
        ];
    }
}

$dbPassRaw = getenv('DB_PASS');
if ($dbPassRaw === false) {
    $dbPassRaw = getenv('MYSQLPASSWORD');
}
if ($dbPassRaw === false && isset($urlParts['pass']) && $urlParts['pass'] !== null) {
    $dbPassRaw = $urlParts['pass'];
}

define('DB_HOST', $envFirst(['DB_HOST', 'MYSQLHOST']) ?? ($urlParts['host'] ?? 'localhost'));
define('DB_PORT', $envFirst(['DB_PORT', 'MYSQLPORT']) ?? ($urlParts['port'] ?? '3306'));
define('DB_NAME', $envFirst(['DB_NAME', 'MYSQLDATABASE']) ?? ($urlParts['name'] ?? 'stattrack_db'));
define('DB_USER', $envFirst(['DB_USER', 'MYSQLUSER']) ?? ($urlParts['user'] ?? 'root'));
define('DB_PASS', $dbPassRaw !== false ? $dbPassRaw : '');

unset($envFirst, $urlParts, $dbUrl, $parsed, $pathDb, $dbPassRaw);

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
