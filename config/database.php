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
 * Ensure all required tables and columns exist (safe and non-destructive).
 * On a brand-new empty database (e.g. Railway MySQL), creates the 5 tables
 * and seeds the default demo records once. Existing data is never dropped.
 */
function ensureDatabaseSchema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    $schemaReady = static function (PDO $pdo): bool {
        $stmt = $pdo->query(
            "SELECT
                (SELECT COUNT(*) FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME IN ('users', 'assessments', 'questions', 'scores', 'final_grades')) AS table_count,
                (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME = 'users'
                    AND COLUMN_NAME IN ('email_verified', 'verification_token', 'approval_status')) AS user_cols,
                (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME = 'assessments'
                    AND COLUMN_NAME IN ('access_password', 'attachment_path', 'allow_file_upload')) AS assess_cols,
                (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME = 'questions'
                    AND COLUMN_NAME IN ('question_type', 'case_sensitive')) AS q_cols,
                (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME = 'scores'
                    AND COLUMN_NAME = 'submission_file') AS score_cols"
        );
        $meta = $stmt->fetch();
        return $meta
            && (int)$meta['table_count'] === 5
            && (int)$meta['user_cols'] === 3
            && (int)$meta['assess_cols'] === 3
            && (int)$meta['q_cols'] === 2
            && (int)$meta['score_cols'] === 1;
    };

    if ($schemaReady($pdo)) {
        $checked = true;
        return;
    }

    $locked = false;
    try {
        $lockStmt = $pdo->query("SELECT GET_LOCK('stattrack_schema_init', 10)");
        $locked   = ((int)$lockStmt->fetchColumn() === 1);

        if ($schemaReady($pdo)) {
            $checked = true;
            return;
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            user_id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            full_name          VARCHAR(100) NOT NULL,
            username           VARCHAR(50)  NOT NULL UNIQUE,
            email              VARCHAR(100) NOT NULL UNIQUE,
            password_hash      VARCHAR(255) NOT NULL,
            role               ENUM('instructor', 'student') NOT NULL DEFAULT 'student',
            email_verified     TINYINT(1)   NOT NULL DEFAULT 1,
            verification_token VARCHAR(64)  NULL,
            approval_status    ENUM('approved', 'pending', 'rejected') NOT NULL DEFAULT 'approved',
            created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS assessments (
            assessment_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            instructor_id     INT UNSIGNED NOT NULL,
            title             VARCHAR(150) NOT NULL,
            type              ENUM('quiz', 'exam') NOT NULL,
            max_items         TINYINT UNSIGNED NOT NULL,
            scheduled_date    DATE NOT NULL,
            scheduled_time    TIME NOT NULL,
            description       TEXT NULL,
            access_password   VARCHAR(255) NULL,
            attachment_path   VARCHAR(255) NULL,
            allow_file_upload TINYINT(1) NOT NULL DEFAULT 0,
            created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_assessments_schedule (scheduled_date, scheduled_time),
            CONSTRAINT fk_assessments_instructor FOREIGN KEY (instructor_id)
                REFERENCES users (user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS questions (
            question_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            assessment_id  INT UNSIGNED NOT NULL,
            question_type  ENUM('multiple_choice', 'true_false', 'identification') NOT NULL DEFAULT 'multiple_choice',
            question_text  TEXT NOT NULL,
            option_a       VARCHAR(255) NULL,
            option_b       VARCHAR(255) NULL,
            option_c       VARCHAR(255) NULL,
            option_d       VARCHAR(255) NULL,
            correct_option VARCHAR(255) NOT NULL,
            case_sensitive TINYINT(1) NOT NULL DEFAULT 0,
            CONSTRAINT fk_questions_assessment FOREIGN KEY (assessment_id)
                REFERENCES assessments (assessment_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS scores (
            score_id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            student_id      INT UNSIGNED NOT NULL,
            assessment_id   INT UNSIGNED NOT NULL,
            score_earned    TINYINT UNSIGNED NOT NULL,
            total_items     TINYINT UNSIGNED NOT NULL,
            remarks         VARCHAR(50) NOT NULL,
            submission_file VARCHAR(255) NULL,
            recorded_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_student_assessment (student_id, assessment_id),
            CONSTRAINT fk_scores_student FOREIGN KEY (student_id)
                REFERENCES users (user_id) ON DELETE CASCADE,
            CONSTRAINT fk_scores_assessment FOREIGN KEY (assessment_id)
                REFERENCES assessments (assessment_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS final_grades (
            final_grade_id  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            student_id      INT UNSIGNED NOT NULL UNIQUE,
            quiz_avg        DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            exam_avg        DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            overall_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            final_grade     DECIMAL(3,2) NOT NULL DEFAULT 5.00,
            remarks         VARCHAR(20)  NOT NULL DEFAULT 'Failed',
            notes           VARCHAR(255) NULL,
            updated_by      INT UNSIGNED NULL,
            updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_final_grades_student FOREIGN KEY (student_id)
                REFERENCES users (user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Upgrade older tables in-place if any newer columns are missing.
        $hasColumn = static function (PDO $pdo, string $table, string $column): bool {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
            );
            $stmt->execute([$table, $column]);
            return (int)$stmt->fetchColumn() > 0;
        };

        $migrations = [
            ['users', 'email_verified',     "ALTER TABLE users ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 1 AFTER role"],
            ['users', 'verification_token', "ALTER TABLE users ADD COLUMN verification_token VARCHAR(64) NULL AFTER email_verified"],
            ['users', 'approval_status',    "ALTER TABLE users ADD COLUMN approval_status ENUM('approved', 'pending', 'rejected') NOT NULL DEFAULT 'approved' AFTER verification_token"],
            ['assessments', 'access_password',   "ALTER TABLE assessments ADD COLUMN access_password VARCHAR(255) NULL AFTER description"],
            ['assessments', 'attachment_path',   "ALTER TABLE assessments ADD COLUMN attachment_path VARCHAR(255) NULL AFTER access_password"],
            ['assessments', 'allow_file_upload', "ALTER TABLE assessments ADD COLUMN allow_file_upload TINYINT(1) NOT NULL DEFAULT 0 AFTER attachment_path"],
            ['questions', 'question_type',  "ALTER TABLE questions ADD COLUMN question_type ENUM('multiple_choice', 'true_false', 'identification') NOT NULL DEFAULT 'multiple_choice' AFTER assessment_id, MODIFY COLUMN option_a VARCHAR(255) NULL, MODIFY COLUMN option_b VARCHAR(255) NULL, MODIFY COLUMN option_c VARCHAR(255) NULL, MODIFY COLUMN option_d VARCHAR(255) NULL, MODIFY COLUMN correct_option VARCHAR(255) NOT NULL"],
            ['questions', 'case_sensitive', "ALTER TABLE questions ADD COLUMN case_sensitive TINYINT(1) NOT NULL DEFAULT 0 AFTER correct_option"],
            ['scores', 'submission_file',   "ALTER TABLE scores ADD COLUMN submission_file VARCHAR(255) NULL AFTER remarks"],
        ];
        foreach ($migrations as [$table, $col, $sql]) {
            if (!$hasColumn($pdo, $table, $col)) {
                $pdo->exec($sql);
            }
        }

        // Seed demo data only when the users table is completely empty.
        $userCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
        if ($userCount === 0) {
            $pdo->exec("INSERT INTO users (user_id, full_name, username, email, password_hash, role, email_verified, approval_status) VALUES
                (1, 'Prof. Elena Reyes',  'prof_reyes',       'ereyes@sgs.edu.ph',   '\$2y\$10\$9nmi/YSG1oWhb3HcquHJteM8/0mjxQpzfiLjP9bSvU3tOlMsFfaj2', 'instructor', 1, 'approved'),
                (2, 'Juan Dela Cruz',     'juan_delacruz',    'juan@sgs.edu.ph',     '\$2y\$10\$iiFmjb4KLZoU1QEtKLG1Eu0u3ofIJEZjp6LvcO5.z9hZJ6cFS.n9S', 'student',    1, 'approved'),
                (3, 'Maria Santos',       'maria_santos',     'maria@sgs.edu.ph',    '\$2y\$10\$iiFmjb4KLZoU1QEtKLG1Eu0u3ofIJEZjp6LvcO5.z9hZJ6cFS.n9S', 'student',    1, 'approved'),
                (4, 'Carlo Mendoza',      'carlo_mendoza',    'carlo@sgs.edu.ph',    '\$2y\$10\$iiFmjb4KLZoU1QEtKLG1Eu0u3ofIJEZjp6LvcO5.z9hZJ6cFS.n9S', 'student',    1, 'approved'),
                (5, 'Ana Lopez',          'ana_lopez',        'ana@sgs.edu.ph',      '\$2y\$10\$iiFmjb4KLZoU1QEtKLG1Eu0u3ofIJEZjp6LvcO5.z9hZJ6cFS.n9S', 'student',    1, 'approved'),
                (6, 'Bea Villanueva',     'bea_villanueva',   'bea@sgs.edu.ph',      '\$2y\$10\$iiFmjb4KLZoU1QEtKLG1Eu0u3ofIJEZjp6LvcO5.z9hZJ6cFS.n9S', 'student',    1, 'approved')");

            $pdo->exec("INSERT INTO assessments (assessment_id, instructor_id, title, type, max_items, scheduled_date, scheduled_time, description, access_password, allow_file_upload) VALUES
                (1, 1, 'LAB Quiz 1: Descriptive Statistics',   'quiz', 10, '2026-11-25', '09:00:00', 'Covers mean, median, mode, range and standard deviation.', NULL, 0),
                (2, 1, 'Prelim LAB Exam',                      'exam', 30, '2026-11-18', '13:00:00', 'Lab-based exam. Scores are encoded by the instructor.', NULL, 1),
                (3, 1, 'LAB Quiz 2: Probability Basics',       'quiz', 10, '2026-12-03', '09:00:00', 'Covers sample spaces, events and basic probability rules.', 'STAT2026', 0),
                (4, 1, 'Midterm LAB Exam',                     'exam', 40, '2026-12-10', '13:00:00', 'Covers Weeks 1 to 8. Bring your lab notebook.', 'MIDTERM26', 1),
                (5, 1, 'LAB Quiz 3: Sampling Distributions',   'quiz', 15, '2026-12-17', '10:00:00', 'Covers the central limit theorem and standard error.', NULL, 0),
                (6, 1, 'Final LAB Exam',                       'exam', 60, '2026-12-21', '08:00:00', 'Comprehensive. All topics.', 'FINAL2026', 1)");

            $pdo->exec("INSERT INTO questions (assessment_id, question_type, question_text, option_a, option_b, option_c, option_d, correct_option, case_sensitive) VALUES
                (1, 'multiple_choice', 'What is the mean of 2, 4, 6, 8 and 10?', '5', '6', '7', '8', 'B', 0),
                (1, 'multiple_choice', 'What is the median of 1, 3, 5, 7 and 9?', '3', '4', '5', '7', 'C', 0),
                (1, 'multiple_choice', 'What is the mode of 2, 3, 3, 4, 5, 3, 6?', '3', '4', '5', '6', 'A', 0),
                (1, 'multiple_choice', 'What is the range of the values 4, 9, 15 and 21?', '11', '15', '17', '21', 'C', 0),
                (1, 'multiple_choice', 'Which of these is a measure of spread (variability)?', 'Mean', 'Median', 'Mode', 'Standard deviation', 'D', 0),
                (1, 'multiple_choice', 'Which measure of central tendency is most affected by outliers?', 'Mean', 'Median', 'Mode', 'Interquartile range', 'A', 0),
                (1, 'multiple_choice', 'The variance is the square of the:', 'Mean', 'Range', 'Standard deviation', 'Median', 'C', 0),
                (1, 'true_false',      'True or False: The median is always equal to the arithmetic mean in skewed distributions.', 'True', 'False', NULL, NULL, 'False', 0),
                (1, 'true_false',      'True or False: Adding 5 to every observation increases the sample mean by 5.', 'True', 'False', NULL, NULL, 'True', 0),
                (1, 'identification',  'Identify the statistical measure equal to the sum of values divided by the number of observations.', NULL, NULL, NULL, NULL, 'Mean|Arithmetic Mean', 0)");

            $pdo->exec("INSERT INTO scores (student_id, assessment_id, score_earned, total_items, remarks) VALUES
                (3, 1, 10, 10, 'Passed'),
                (4, 1,  6, 10, 'Failed'),
                (5, 1,  9, 10, 'Passed'),
                (6, 1,  7, 10, 'Failed'),
                (2, 2, 24, 30, 'Passed'),
                (3, 2, 29, 30, 'Passed'),
                (4, 2, 19, 30, 'Failed'),
                (5, 2, 27, 30, 'Passed'),
                (6, 2, 22, 30, 'Failed')");

            $pdo->exec("INSERT INTO final_grades (student_id, quiz_avg, exam_avg, overall_percent, final_grade, remarks, updated_by) VALUES
                (2,   0.00, 80.00, 48.00, 5.00, 'Failed', 1),
                (3, 100.00, 96.67, 98.00, 1.00, 'Passed', 1),
                (4,  60.00, 63.33, 62.00, 5.00, 'Failed', 1),
                (5,  90.00, 90.00, 90.00, 1.75, 'Passed', 1),
                (6,  70.00, 73.33, 72.00, 5.00, 'Failed', 1)");
        }

        $checked = true;
    } catch (PDOException $e) {
        logSystemError('Database schema initialization failed: ' . $e->getMessage());
        throw $e;
    } finally {
        if ($locked) {
            try {
                $pdo->query("SELECT RELEASE_LOCK('stattrack_schema_init')");
            } catch (PDOException $ignore) {
            }
        }
    }
}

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
            ensureDatabaseSchema($pdo);
        } catch (PDOException $e) {
            logSystemError('Database connection failed: ' . $e->getMessage());
            http_response_code(503);
            die('The system is temporarily unavailable. Please try again later.');
        }
    }
    return $pdo;
}
