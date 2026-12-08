<?php
/**
 * includes/functions.php
 * Reusable helper functions for the Stattrack Grading System.
 * Requires config/app.php to be loaded first (constants such as LOG_DIR).
 */

/* =====================================================================
 * 1. LOGGING AND ERROR HANDLING  (file handling)
 * ===================================================================== */

/** Write a technical error to logs/error.log (never shown to users). */
function logSystemError(string $message): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . str_replace(["\r", "\n"], ' ', $message) . PHP_EOL;
    @file_put_contents(LOG_DIR . '/error.log', $line, FILE_APPEND | LOCK_EX);
    if (getenv('RAILWAY_ENVIRONMENT') !== false || getenv('PORT') !== false) {
        @error_log('[stattrack] ' . trim($line), 4);
    }
}

/** Write an audit entry (login, create, delete...) to logs/activity.log. */
function logActivity(string $action, string $detail = ''): void
{
    $user = $_SESSION['username'] ?? 'guest';
    $role = $_SESSION['role'] ?? '-';
    $ip   = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    $line = sprintf('[%s] user=%s role=%s ip=%s action=%s', date('Y-m-d H:i:s'), $user, $role, $ip, $action);
    if ($detail !== '') {
        $line .= ' | ' . $detail;
    }
    $line = str_replace(["\r", "\n"], ' ', $line) . PHP_EOL;
    @file_put_contents(LOG_DIR . '/activity.log', $line, FILE_APPEND | LOCK_EX);
}

/**
 * Hide PHP errors from the screen, send them to the log file instead, and
 * show a friendly page for any exception that was not caught.
 */
function registerErrorHandlers(): void
{
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', LOG_DIR . '/error.log');

    set_exception_handler(function (Throwable $e) {
        logSystemError('Uncaught ' . get_class($e) . ': ' . $e->getMessage()
            . ' in ' . $e->getFile() . ':' . $e->getLine());
        if (!headers_sent()) {
            http_response_code(500);
        }
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Error</title></head>'
           . '<body style="font-family:Arial,sans-serif;text-align:center;padding:60px">'
           . '<h1>Something went wrong</h1><p>The problem has been recorded. Please try again later.</p>'
           . '<p><a href="' . htmlspecialchars(BASE_URL . '/index.php', ENT_QUOTES, 'UTF-8') . '">Back to home</a></p>'
           . '</body></html>';
        exit();
    });
}

/* =====================================================================
 * 2. OUTPUT ESCAPING, INPUT CLEANING, URLS, FLASH MESSAGES
 * ===================================================================== */

/** Escape a value for safe HTML output (prevents XSS). */
function e($string): string
{
    return htmlspecialchars((string)$string, ENT_QUOTES, 'UTF-8');
}

/** Trim a value and strip control characters. Non-strings become ''. */
function cleanInput($data): string
{
    if (!is_string($data)) {
        return '';
    }
    $data = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $data);
    return trim((string)$data);
}

/** Read a POST field as a string (optionally without trimming, e.g. passwords). */
function postValue(string $key, bool $trim = true): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    return $trim ? cleanInput($value) : $value;
}

/** Read a GET field as a cleaned string. */
function getValue(string $key): string
{
    return cleanInput($_GET[$key] ?? '');
}

/** Read a GET field as a positive integer (0 when missing or invalid). */
function getInt(string $key): int
{
    $value = filter_var($_GET[$key] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $value === false ? 0 : (int)$value;
}

/** Build a URL inside the project, e.g. url('pages/login.php'). */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

/** Redirect to a project path and stop the script. */
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit();
}

/** Store a one-time message that the header will display. */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/* =====================================================================
 * 3. CSRF PROTECTION (all state-changing requests use POST + token)
 * ===================================================================== */

/** Get (or create) the CSRF token for this session. */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Hidden input to place inside every POST form. */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

/** True when the submitted token matches the session token. */
function csrfIsValid(): bool
{
    $sent = $_POST['csrf_token'] ?? '';
    return is_string($sent)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $sent);
}

/* =====================================================================
 * 4. VALIDATION
 * ===================================================================== */

/** [min, max] items allowed for 'quiz' or 'exam' (null for unknown types). */
function itemLimitsForType(string $type): ?array
{
    if ($type === 'quiz') {
        return [QUIZ_MIN_ITEMS, QUIZ_MAX_ITEMS];
    }
    if ($type === 'exam') {
        return [EXAM_MIN_ITEMS, EXAM_MAX_ITEMS];
    }
    return null;
}

/** Quiz: 10-20 items. Exam: 30-60 items. */
function validateItemLimit(string $type, int $items): bool
{
    $limits = itemLimitsForType($type);
    return $limits !== null && $items >= $limits[0] && $items <= $limits[1];
}

/** True for a real calendar date in YYYY-MM-DD format. */
function isValidDate(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

/** True for a real time in HH:MM (24-hour) format. */
function isValidTime(string $time): bool
{
    $t = DateTime::createFromFormat('H:i', $time);
    return $t !== false && $t->format('H:i') === $time;
}

/**
 * Validate the quiz/exam announcement form (used by create and edit).
 * Returns [cleanedValues, errors]. $existingQuestions stops the instructor
 * from lowering the item count below the questions already written.
 */
function validateAssessmentForm(array $input, int $existingQuestions = 0): array
{
    $data = [
        'title'             => cleanInput($input['title'] ?? ''),
        'type'              => cleanInput($input['type'] ?? ''),
        'max_items'         => cleanInput($input['max_items'] ?? ''),
        'scheduled_date'    => cleanInput($input['scheduled_date'] ?? ''),
        'scheduled_time'    => cleanInput($input['scheduled_time'] ?? ''),
        'description'       => cleanInput($input['description'] ?? ''),
        'access_password'   => cleanInput($input['access_password'] ?? ''),
        'allow_file_upload' => !empty($input['allow_file_upload']) ? 1 : 0,
    ];
    $errors = [];

    if ($data['title'] === '') {
        $errors['title'] = 'Title is required.';
    } elseif (mb_strlen($data['title']) > 150) {
        $errors['title'] = 'Title must be 150 characters or fewer.';
    }

    $typeIsValid = in_array($data['type'], ['quiz', 'exam'], true);
    if (!$typeIsValid) {
        $errors['type'] = 'Choose either LAB Quiz or LAB Exam.';
    }

    $items = filter_var($data['max_items'], FILTER_VALIDATE_INT);
    if ($items === false) {
        $errors['max_items'] = 'Number of items must be a whole number.';
    } elseif ($typeIsValid && !validateItemLimit($data['type'], $items)) {
        $limits = itemLimitsForType($data['type']);
        $errors['max_items'] = 'A LAB ' . ucfirst($data['type']) . ' must have between '
            . $limits[0] . ' and ' . $limits[1] . ' items.';
    } elseif ($items < $existingQuestions) {
        $errors['max_items'] = 'This assessment already has ' . $existingQuestions
            . ' questions, so the item count cannot be lower than that.';
    }

    if (!isValidDate($data['scheduled_date'])) {
        $errors['scheduled_date'] = 'Enter a valid date.';
    }
    if (!isValidTime($data['scheduled_time'])) {
        $errors['scheduled_time'] = 'Enter a valid time.';
    }
    if (mb_strlen($data['description']) > 1000) {
        $errors['description'] = 'Instructions must be 1000 characters or fewer.';
    }
    if (mb_strlen($data['access_password']) > 100) {
        $errors['access_password'] = 'Quiz/Exam password must be 100 characters or fewer.';
    }

    return [$data, $errors];
}

/**
 * Validate one question (multiple_choice, true_false, or identification).
 * Returns [cleanedValues, errors].
 */
function validateQuestionForm(array $input): array
{
    $qType = cleanInput($input['question_type'] ?? 'multiple_choice');
    if (!in_array($qType, ['multiple_choice', 'true_false', 'identification'], true)) {
        $qType = 'multiple_choice';
    }

    $data = [
        'question_type'  => $qType,
        'question_text'  => cleanInput($input['question_text'] ?? ''),
        'option_a'       => cleanInput($input['option_a'] ?? ''),
        'option_b'       => cleanInput($input['option_b'] ?? ''),
        'option_c'       => cleanInput($input['option_c'] ?? ''),
        'option_d'       => cleanInput($input['option_d'] ?? ''),
        'correct_option' => cleanInput($input['correct_option'] ?? ''),
        'tf_correct'     => cleanInput($input['tf_correct'] ?? 'True'),
        'id_correct'     => cleanInput($input['id_correct'] ?? ''),
        'case_sensitive' => !empty($input['case_sensitive']) ? 1 : 0,
    ];
    $errors = [];

    if ($data['question_text'] === '') {
        $errors['question_text'] = 'Question text is required.';
    } elseif (mb_strlen($data['question_text']) > 1000) {
        $errors['question_text'] = 'Question must be 1000 characters or fewer.';
    }

    if ($qType === 'multiple_choice') {
        foreach (['a', 'b', 'c', 'd'] as $letter) {
            $key = 'option_' . $letter;
            if ($data[$key] === '') {
                $errors[$key] = 'Option ' . strtoupper($letter) . ' is required.';
            } elseif (mb_strlen($data[$key]) > 255) {
                $errors[$key] = 'Option ' . strtoupper($letter) . ' must be 255 characters or fewer.';
            }
        }
        if (!in_array($data['correct_option'], ['A', 'B', 'C', 'D'], true)) {
            $errors['correct_option'] = 'Choose the correct answer (A, B, C or D).';
        }
    } elseif ($qType === 'true_false') {
        $data['option_a'] = 'True';
        $data['option_b'] = 'False';
        $data['option_c'] = null;
        $data['option_d'] = null;
        if (!in_array($data['tf_correct'], ['True', 'False'], true)) {
            $errors['tf_correct'] = 'Choose either True or False.';
        } else {
            $data['correct_option'] = $data['tf_correct'];
        }
    } else {
        // Identification
        $data['option_a'] = null;
        $data['option_b'] = null;
        $data['option_c'] = null;
        $data['option_d'] = null;
        if ($data['id_correct'] === '') {
            $errors['id_correct'] = 'Expected answer is required for Identification items.';
        } elseif (mb_strlen($data['id_correct']) > 255) {
            $errors['id_correct'] = 'Expected answer must be 255 characters or fewer.';
        } else {
            $data['correct_option'] = $data['id_correct'];
        }
    }

    return [$data, $errors];
}

/* =====================================================================
 * 5. GRADES, 1.0 - 5.0 TRANSMUTATION AND STATISTICS
 * ===================================================================== */

/** Percentage and Passed/Failed remark for a score. */
function computeGradeStatus($earned, $total): array
{
    $earned = (int)$earned;
    $total  = (int)$total;
    if ($total <= 0) {
        return ['percentage' => 0, 'remarks' => 'Incomplete'];
    }
    $percentage = round(($earned / $total) * 100, 2);
    return [
        'percentage' => $percentage,
        'remarks'    => ($percentage >= PASSING_PERCENT) ? 'Passed' : 'Failed',
    ];
}

/**
 * Transmute percentage (0-100) into Philippine collegiate 1.00 - 5.00 scale.
 * 1.00 = highest, 3.00 = passing cutoff (75%), 5.00 = failed (<75%).
 */
function transmutePercentageToGrade(float $pct): float
{
    if ($pct >= 97.0) return 1.00;
    if ($pct >= 94.0) return 1.25;
    if ($pct >= 91.0) return 1.50;
    if ($pct >= 88.0) return 1.75;
    if ($pct >= 85.0) return 2.00;
    if ($pct >= 82.0) return 2.25;
    if ($pct >= 79.0) return 2.50;
    if ($pct >= 76.0) return 2.75;
    if ($pct >= 75.0) return 3.00;
    return 5.00;
}

/** Return 'Passed' for 1.00..3.00, 'Failed' for > 3.00. */
function gradePointStatus(float $grade): string
{
    return ($grade >= 1.00 && $grade <= 3.00) ? 'Passed' : 'Failed';
}

/** Labels of the score ranges used by the distribution pie chart. */
function scoreBandLabels(): array
{
    return ['90–100%', '75–89%', '50–74%', 'Below 50%'];
}

/** Which score range a percentage falls into. */
function scoreBand(float $percentage): string
{
    $labels = scoreBandLabels();
    if ($percentage >= 90) {
        return $labels[0];
    }
    if ($percentage >= 75) {
        return $labels[1];
    }
    if ($percentage >= 50) {
        return $labels[2];
    }
    return $labels[3];
}

/** Count, average, highest, lowest, pass/fail and range counts for a list of score rows. */
function summarizeScores(array $scores): array
{
    $stats = [
        'count' => 0, 'average' => 0, 'highest' => 0, 'lowest' => 0,
        'passed' => 0, 'failed' => 0,
        'bands' => array_fill_keys(scoreBandLabels(), 0),
    ];
    if (empty($scores)) {
        return $stats;
    }

    $percentages = [];
    foreach ($scores as $row) {
        $pct = (float)computeGradeStatus($row['score_earned'], $row['total_items'])['percentage'];
        $percentages[] = $pct;
        if ($pct >= PASSING_PERCENT) {
            $stats['passed']++;
        } else {
            $stats['failed']++;
        }
        $stats['bands'][scoreBand($pct)]++;
    }

    $stats['count']   = count($percentages);
    $stats['average'] = round(array_sum($percentages) / $stats['count'], 2);
    $stats['highest'] = max($percentages);
    $stats['lowest']  = min($percentages);
    return $stats;
}

/**
 * Draw a pie chart as inline SVG (no JavaScript or external library needed).
 * $slices = [['label' => 'Passed', 'value' => 4, 'color' => '#16a34a'], ...]
 */
function renderPieChartSvg(array $slices, string $title, int $size = 200): string
{
    $total = 0;
    foreach ($slices as $slice) {
        $total += (int)$slice['value'];
    }
    if ($total <= 0) {
        return '<p class="muted">No data to chart yet.</p>';
    }

    $cx = $size / 2;
    $cy = $size / 2;
    $r  = ($size / 2) - 4;

    $nonZero = [];
    foreach ($slices as $slice) {
        if ((int)$slice['value'] > 0) {
            $nonZero[] = $slice;
        }
    }

    $svg = '<svg viewBox="0 0 ' . $size . ' ' . $size . '" width="' . $size . '" height="' . $size
         . '" role="img" aria-label="' . e($title) . '">';

    if (count($nonZero) === 1) {
        $svg .= sprintf('<circle cx="%.2F" cy="%.2F" r="%.2F" fill="%s"><title>%s: %d</title></circle>',
            $cx, $cy, $r, e($nonZero[0]['color']), e($nonZero[0]['label']), (int)$nonZero[0]['value']);
    } else {
        $angle = -M_PI / 2;
        foreach ($nonZero as $slice) {
            $sweep = 2 * M_PI * ((int)$slice['value'] / $total);
            $end   = $angle + $sweep;
            $x1 = $cx + $r * cos($angle);
            $y1 = $cy + $r * sin($angle);
            $x2 = $cx + $r * cos($end);
            $y2 = $cy + $r * sin($end);
            $largeArc = ($sweep > M_PI) ? 1 : 0;
            $path = sprintf('M %.2F %.2F L %.2F %.2F A %.2F %.2F 0 %d 1 %.2F %.2F Z',
                $cx, $cy, $x1, $y1, $r, $r, $largeArc, $x2, $y2);
            $svg .= '<path d="' . $path . '" fill="' . e($slice['color']) . '" stroke="#ffffff" stroke-width="2">'
                  . '<title>' . e($slice['label']) . ': ' . (int)$slice['value'] . '</title></path>';
            $angle = $end;
        }
    }
    $svg .= '</svg>';

    $legend = '<ul class="pie-legend">';
    foreach ($slices as $slice) {
        $percent = round(((int)$slice['value'] / $total) * 100, 1);
        $legend .= '<li><span class="swatch" style="background:' . e($slice['color']) . '"></span>'
                 . e($slice['label']) . ' &mdash; <strong>' . (int)$slice['value'] . '</strong> ('
                 . e($percent) . '%)</li>';
    }
    $legend .= '</ul>';

    return '<div class="pie-wrap">' . $svg . $legend . '</div>';
}

/* =====================================================================
 * 6. FILE UPLOADS & INSTRUCTOR EMAIL VERIFICATION
 * ===================================================================== */

/**
 * Safely store an uploaded file inside uploads/<subFolder>.
 * Returns ['path' => ?string, 'error' => ?string].
 */
function handleUploadedFile(
    array $file,
    string $subFolder,
    array $allowedExts = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'zip', 'png', 'jpg', 'jpeg']
): array {
    if (empty($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['path' => null, 'error' => null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['path' => null, 'error' => 'File upload failed (error code ' . (int)$file['error'] . ').'];
    }
    if (($file['size'] ?? 0) > 15 * 1024 * 1024) {
        return ['path' => null, 'error' => 'Uploaded file must be 15 MB or smaller.'];
    }

    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts, true)) {
        return ['path' => null, 'error' => 'Unsupported file format (.' . $ext . '). Allowed: ' . implode(', ', $allowedExts)];
    }

    $targetDir = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . trim($subFolder, '/\\');
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
        return ['path' => null, 'error' => 'Could not prepare upload directory on the server.'];
    }

    $cleanBase = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string)$file['name']));
    $storedName = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '_' . $cleanBase;
    $destPath   = $targetDir . DIRECTORY_SEPARATOR . $storedName;

    if (!@move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['path' => null, 'error' => 'Could not save the uploaded file.'];
    }

    return ['path' => $storedName, 'error' => null];
}

/** Build full clickable verification URL for an instructor registration token. */
function buildVerificationUrl(string $token): string
{
    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . url('pages/verify_email.php?token=' . urlencode($token));
}

/**
 * Send confirmation email to an instructor registering with the instructor code.
 * Also logs the URL to activity.log so local XAMPP environments without SMTP can verify immediately.
 */
function sendInstructorVerificationEmail(string $email, string $fullName, string $token): array
{
    $verifyUrl = buildVerificationUrl($token);
    $subject   = 'Stattrack - Confirm Your Instructor Email Address';
    $body      = "Hello {$fullName},\n\n"
               . "Your instructor access code was accepted on Stattrack Grading System.\n"
               . "Please confirm your email address by opening the link below:\n\n"
               . "{$verifyUrl}\n\n"
               . "Once confirmed, an existing approved instructor will manually approve your account.\n";
    $headers   = 'From: ' . MAIL_FROM . "\r\n"
               . "Content-Type: text/plain; charset=UTF-8\r\n";

    logActivity('instructor_verification_sent', "email={$email} url={$verifyUrl}");
    $sent = @mail($email, $subject, $body, $headers);
    return ['sent' => (bool)$sent, 'url' => $verifyUrl];
}

/* =====================================================================
 * 7. DATES, SCHEDULES AND THE CALENDAR
 * ===================================================================== */

/** "Dec 03, 2026 at 09:00 AM" */
function formatSchedule(string $date, string $time): string
{
    return date('M d, Y', strtotime($date)) . ' at ' . date('h:i A', strtotime($time));
}

/** The scheduled date + time of an assessment row as a DateTime. */
function assessmentDateTime(array $row): DateTime
{
    return new DateTime($row['scheduled_date'] . ' ' . $row['scheduled_time']);
}

/**
 * Lay out one month as weeks (Sunday first). Each week has 7 cells that hold
 * a day number or null for blank cells before the 1st / after the last day.
 */
function buildCalendarWeeks(int $year, int $month): array
{
    $first       = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
    $daysInMonth = (int)$first->format('t');
    $startOffset = (int)$first->format('w');

    $cells = array_fill(0, $startOffset, null);
    for ($day = 1; $day <= $daysInMonth; $day++) {
        $cells[] = $day;
    }
    while (count($cells) % 7 !== 0) {
        $cells[] = null;
    }
    return array_chunk($cells, 7);
}

/**
 * Where an assessment stands for the current user.
 * Students: completed / open / upcoming / not_ready. Instructors: upcoming / past.
 * Returns ['key', 'label', 'can_take'].
 */
function assessmentStatus(array $row, string $role): array
{
    $hasStarted = assessmentDateTime($row) <= new DateTime();

    if ($role !== 'student') {
        return $hasStarted
            ? ['key' => 'past', 'label' => 'Held / Past', 'can_take' => false]
            : ['key' => 'upcoming', 'label' => 'Upcoming', 'can_take' => false];
    }

    if (!empty($row['score_id'])) {
        return ['key' => 'completed', 'can_take' => false,
                'label' => 'Completed: ' . (int)$row['score_earned'] . ' / ' . (int)$row['total_items']];
    }
    if ((int)$row['question_count'] < (int)$row['max_items']) {
        $label = ((int)$row['question_count'] === 0) ? 'Lab-based (no online test)' : 'Questions being prepared';
        return ['key' => 'not_ready', 'label' => $label, 'can_take' => false];
    }
    if (!$hasStarted) {
        return ['key' => 'upcoming', 'label' => 'Upcoming', 'can_take' => false];
    }
    return ['key' => 'open', 'label' => 'Open: take now', 'can_take' => true];
}

/* =====================================================================
 * 8. DATABASE QUERIES SHARED BY SEVERAL PAGES (all prepared statements)
 * ===================================================================== */

function fetchAnnouncements(PDO $pdo, string $role, int $userId, ?string $fromDate = null, ?string $toDate = null): array
{
    $sql = "SELECT a.*, u.full_name AS instructor_name,
                   (SELECT COUNT(*) FROM questions q WHERE q.assessment_id = a.assessment_id) AS question_count,";
    $params = [$userId];

    if ($role === 'student') {
        $sql .= " s.score_id, s.score_earned, s.total_items
                  FROM assessments a
                  JOIN users u ON a.instructor_id = u.user_id
                  LEFT JOIN scores s ON s.assessment_id = a.assessment_id AND s.student_id = ?
                  WHERE 1 = 1";
    } else {
        $sql .= " NULL AS score_id, NULL AS score_earned, NULL AS total_items
                  FROM assessments a
                  JOIN users u ON a.instructor_id = u.user_id
                  WHERE a.instructor_id = ?";
    }

    if ($fromDate !== null) {
        $sql .= " AND a.scheduled_date >= ?";
        $params[] = $fromDate;
    }
    if ($toDate !== null) {
        $sql .= " AND a.scheduled_date <= ?";
        $params[] = $toDate;
    }
    $sql .= " ORDER BY a.scheduled_date ASC, a.scheduled_time ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getOwnedAssessment(PDO $pdo, int $assessmentId, int $instructorId)
{
    $stmt = $pdo->prepare("SELECT * FROM assessments WHERE assessment_id = ? AND instructor_id = ?");
    $stmt->execute([$assessmentId, $instructorId]);
    return $stmt->fetch();
}

function countQuestions(PDO $pdo, int $assessmentId): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM questions WHERE assessment_id = ?");
    $stmt->execute([$assessmentId]);
    return (int)$stmt->fetchColumn();
}

function fetchInstructorScores(PDO $pdo, int $instructorId, int $assessmentId = 0, string $search = ''): array
{
    $sql = "SELECT s.*, u.full_name AS student_name, a.title AS assessment_title, a.type
            FROM scores s
            JOIN users u ON s.student_id = u.user_id
            JOIN assessments a ON s.assessment_id = a.assessment_id
            WHERE a.instructor_id = ?";
    $params = [$instructorId];

    if ($assessmentId > 0) {
        $sql .= " AND s.assessment_id = ?";
        $params[] = $assessmentId;
    }
    if ($search !== '') {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $sql .= " AND (u.full_name LIKE ? OR a.title LIKE ?)";
        $params[] = $like;
        $params[] = $like;
    }
    $sql .= " ORDER BY a.scheduled_date DESC, u.full_name ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/* =====================================================================
 * 9. EXPORT HELPERS
 * ===================================================================== */

/** Stop spreadsheet formula injection: prefix risky cells with an apostrophe. */
function csvSafe($value): string
{
    $value = (string)$value;
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $value;
    }
    return $value;
}
