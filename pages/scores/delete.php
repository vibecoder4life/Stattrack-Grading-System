<?php
/**
 * pages/scores/delete.php - DELETE a score record (POST + CSRF token, with a
 * confirmation prompt in the browser). Only for the instructor's own quizzes.
 */
require_once __DIR__ . '/../../includes/auth.php';
requireRole('instructor');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfIsValid()) {
    setFlash('error', 'Invalid request. Please use the Delete button on the list.');
    redirect('pages/scores/index.php');
}

$scoreId = filter_var($_POST['score_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if ($scoreId === false) {
    setFlash('error', 'Score record not found.');
} else {
    try {
        $pdo  = getDBConnection();
        $stmt = $pdo->prepare("DELETE s FROM scores s
                               JOIN assessments a ON s.assessment_id = a.assessment_id
                               WHERE s.score_id = ? AND a.instructor_id = ?");
        $stmt->execute([$scoreId, (int)$_SESSION['user_id']]);

        if ($stmt->rowCount() > 0) {
            logActivity('score_deleted', 'score_id=' . $scoreId);
            setFlash('success', 'Score record deleted.');
        } else {
            setFlash('error', 'Score record not found.');
        }
    } catch (PDOException $e) {
        logSystemError('Delete score error: ' . $e->getMessage());
        setFlash('error', 'We could not delete the score right now. Please try again.');
    }
}
redirect('pages/scores/index.php');
