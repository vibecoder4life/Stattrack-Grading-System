<?php
/**
 * config/app.php
 * Application-wide settings. Database credentials live in config/database.php.
 */

date_default_timezone_set('Asia/Manila');

// Set APP_BASE_URL to "/" on Railway, or keep the XAMPP subfolder default.
$appBaseUrl = getenv('APP_BASE_URL');
define('BASE_URL', $appBaseUrl === false ? '/stattrack_v2' : rtrim($appBaseUrl, '/'));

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
