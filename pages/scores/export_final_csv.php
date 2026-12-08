<?php
/**
 * pages/scores/export_final_csv.php
 * Exports an organized Excel-friendly CSV (UTF-8 BOM) of Final Grades (1.0 - 5.0).
 * Changes made in Excel and saved as .csv can be uploaded back on final_grades.php.
 */
require_once __DIR__ . '/../../includes/auth.php';
requireRole('instructor');

try {
    $pdo  = getDBConnection();
    $rows = $pdo->query("
        SELECT u.user_id, u.full_name, u.username, u.email,
               COALESCE(fg.quiz_avg, 0.00)        AS quiz_avg,
               COALESCE(fg.exam_avg, 0.00)        AS exam_avg,
               COALESCE(fg.overall_percent, 0.00) AS overall_percent,
               COALESCE(fg.final_grade, 5.00)     AS final_grade,
               COALESCE(fg.remarks, 'Failed')     AS remarks,
               COALESCE(fg.notes, '')             AS notes
        FROM users u
        LEFT JOIN final_grades fg ON fg.student_id = u.user_id
        WHERE u.role = 'student'
        ORDER BY u.full_name ASC
    ")->fetchAll();
} catch (PDOException $e) {
    logSystemError('Final CSV export error: ' . $e->getMessage());
    setFlash('error', 'Could not export final grades CSV right now.');
    redirect('pages/scores/final_grades.php');
}

logActivity('final_grades_csv_export', count($rows) . ' students');

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="stattrack_final_grades_' . date('Y-m-d') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Microsoft Excel opens columns cleanly
fputcsv($out, [
    'Student ID',
    'Student Name',
    'Username',
    'Email',
    'Quiz Avg (%)',
    'Exam Avg (%)',
    'Overall (%)',
    'Final Grade (1.0-5.0)',
    'Status',
    'Notes',
], ',', '"', '');

foreach ($rows as $r) {
    fputcsv($out, [
        (int)$r['user_id'],
        csvSafe($r['full_name']),
        csvSafe($r['username']),
        csvSafe($r['email']),
        number_format((float)$r['quiz_avg'], 2, '.', ''),
        number_format((float)$r['exam_avg'], 2, '.', ''),
        number_format((float)$r['overall_percent'], 2, '.', ''),
        number_format((float)$r['final_grade'], 2, '.', ''),
        csvSafe($r['remarks']),
        csvSafe($r['notes']),
    ], ',', '"', '');
}

fclose($out);
exit();
