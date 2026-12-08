<?php
/**
 * pages/scores/export_csv.php - download the (filtered) results as a CSV file.
 * Instructors only; contains only their own quizzes/exams.
 */
require_once __DIR__ . '/../../includes/auth.php';
requireRole('instructor');

try {
    $pdo  = getDBConnection();
    $rows = fetchInstructorScores($pdo, (int)$_SESSION['user_id'], getInt('assessment_id'), getValue('search'));
} catch (PDOException $e) {
    logSystemError('CSV export error: ' . $e->getMessage());
    setFlash('error', 'We could not export the grades right now. Please try again.');
    redirect('pages/scores/index.php');
}

logActivity('csv_export', count($rows) . ' rows');

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="stattrack_grades_' . date('Y-m-d') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel shows accented names correctly
fputcsv($out, ['Student Name', 'Assessment', 'Type', 'Score', 'Total Items', 'Percentage', 'Remarks', 'Date Recorded'], ',', '"', '');
foreach ($rows as $row) {
    $calc = computeGradeStatus($row['score_earned'], $row['total_items']);
    fputcsv($out, [
        csvSafe($row['student_name']),
        csvSafe($row['assessment_title']),
        csvSafe($row['type']),
        (int)$row['score_earned'],
        (int)$row['total_items'],
        $calc['percentage'] . '%',
        $calc['remarks'],
        $row['recorded_at'],
    ], ',', '"', '');
}
fclose($out);
exit();
