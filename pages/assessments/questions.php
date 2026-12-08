<?php
/**
 * pages/assessments/questions.php
 * Redirects the instructor directly to the live interactive question-card view
 * (pages/exam/take.php?id=X) when clicking the "Questions" button.
 */
require_once __DIR__ . '/../../includes/auth.php';
requireRole('instructor');

$instructorId = (int)$_SESSION['user_id'];
$assessmentId = getInt('id');

if ($assessmentId <= 0) {
    setFlash('error', 'Invalid quiz/exam ID.');
    redirect('pages/assessments/index.php');
}

try {
    $pdo        = getDBConnection();
    $assessment = getOwnedAssessment($pdo, $assessmentId, $instructorId);

    if (!$assessment) {
        setFlash('error', 'Quiz/exam not found.');
        redirect('pages/assessments/index.php');
    }

    redirect('pages/exam/take.php?id=' . $assessmentId);
} catch (PDOException $e) {
    logSystemError('Questions redirect error: ' . $e->getMessage());
    setFlash('error', 'Could not open the questions view right now.');
    redirect('pages/assessments/index.php');
}