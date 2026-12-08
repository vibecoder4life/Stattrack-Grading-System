<?php
/**
 * config/app.php
 * Application-wide settings. Database credentials live in config/database.php.
 */

date_default_timezone_set('Asia/Manila');

// Auto-detect BASE_URL from DOCUMENT_ROOT ("" on Railway, "/stattrack_v2" on XAMPP),
// or override explicitly with the APP_BASE_URL environment variable (e.g. "/").
$appBaseUrl = getenv('APP_BASE_URL');
if ($appBaseUrl !== false) {
    $detectedBaseUrl = rtrim(trim($appBaseUrl), '/');
} else {
    $detectedBaseUrl = '';
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    $appRoot = realpath(dirname(__DIR__));
    if ($docRoot !== false && $appRoot !== false) {
        $normDoc = rtrim(str_replace('\\', '/', $docRoot), '/');
        $normApp = rtrim(str_replace('\\', '/', $appRoot), '/');
        $isWin   = (DIRECTORY_SEPARATOR === '\\');
        $cmpDoc  = $isWin ? strtolower($normDoc) : $normDoc;
        $cmpApp  = $isWin ? strtolower($normApp) : $normApp;
        if ($cmpApp === $cmpDoc) {
            $detectedBaseUrl = '';
        } elseif (strpos($cmpApp, $cmpDoc . '/') === 0) {
            $detectedBaseUrl = substr($normApp, strlen($normDoc));
        }
    } elseif (PHP_SAPI !== 'cli' && getenv('RAILWAY_ENVIRONMENT') === false && getenv('PORT') === false) {
        $detectedBaseUrl = '/stattrack_v2';
    }
}
define('BASE_URL', $detectedBaseUrl);
unset($appBaseUrl, $detectedBaseUrl, $docRoot, $appRoot, $normDoc, $normApp, $isWin, $cmpDoc, $cmpApp);

// Folder for the error log and the activity log (file handling).
define('LOG_DIR', dirname(__DIR__) . '/logs');

// Folder for uploaded assessment attachments and student exam submissions.
define('UPLOAD_DIR', dirname(__DIR__) . '/uploads');

// A score at or above this percentage is "Passed" (equivalent to 3.00 on 1.0-5.0 scale).
define('PASSING_PERCENT', 75);

// Default weights for Final Grade calculation (must sum to 1.00).
define('QUIZ_WEIGHT', 0.40);
define('EXAM_WEIGHT', 0.60);

// Allowed number of items per assessment type.
define('QUIZ_MIN_ITEMS', 10);
define('QUIZ_MAX_ITEMS', 20);
define('EXAM_MIN_ITEMS', 30);
define('EXAM_MAX_ITEMS', 60);

// Registering an INSTRUCTOR account requires this code, so students cannot
// give themselves instructor access. Change it before the final demo.
define('INSTRUCTOR_ACCESS_CODE', '48c61d6ea86846dd4400e311477484bee4527f4e');

// Sender address used for instructor email verification.
define('MAIL_FROM', 'noreply@stattrack.local');
