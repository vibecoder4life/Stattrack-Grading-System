<?php
/**
 * pages/assessments/delete.php - DELETE an assessment (POST + CSRF token;
 * the browser asks for confirmation first). Only the owner can delete.
 * Questions and scores are removed by the foreign key ON DELETE CASCADE.
 */
require_once __DIR__ . '/../../includes/auth.php';
requireRole('instructor');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfIsValid()) {
    setFlash('error', 'Invalid request. Please use the Delete button on the list.');
    redirect('pages/assessments/index.php');
}

$id = filter_var($_POST['assessment_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if ($id === false) {
    setFlash('error', 'Quiz/exam not found.');
} else {
    try {
        $pdo  = getDBConnection();
        $stmt = $pdo->prepare("DELETE FROM assessments WHERE assessment_id = ? AND instructor_id = ?");
        $stmt->execute([$id, (int)$_SESSION['user_id']]);

        if ($stmt->rowCount() > 0) {
            logActivity('assessment_deleted', 'id=' . $id);
            setFlash('success', 'Quiz/exam deleted.');
        } else {
            setFlash('error', 'Quiz/exam not found.');   // missing, or not yours
        }
    } catch (PDOException $e) {
        logSystemError('Delete assessment error: ' . $e->getMessage());
        setFlash('error', 'We could not delete the quiz/exam right now. Please try again.');
    }
}
redirect('pages/assessments/index.php');
