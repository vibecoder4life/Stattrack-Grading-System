<?php
/**
 * pages/assessments/edit.php - UPDATE an announcement (GET ?id= loads it,
 * POST saves it). Only the owner can edit.
 */
require_once __DIR__ . '/../../includes/auth.php';
requireRole('instructor');

$instructorId = (int)$_SESSION['user_id'];
$id           = getInt('id');
$errors       = [];

try {
    $pdo        = getDBConnection();
    $assessment = getOwnedAssessment($pdo, $id, $instructorId);
    if (!$assessment) {
        setFlash('error', 'Quiz/exam not found.');
        redirect('pages/assessments/index.php');
    }
    $questionCount = countQuestions($pdo, $id);

    $form = [
        'title'             => $assessment['title'],
        'type'              => $assessment['type'],
        'max_items'         => (string)$assessment['max_items'],
        'scheduled_date'    => $assessment['scheduled_date'],
        'scheduled_time'    => substr($assessment['scheduled_time'], 0, 5),
        'description'       => (string)$assessment['description'],
        'access_password'   => (string)($assessment['access_password'] ?? ''),
        'allow_file_upload' => (int)($assessment['allow_file_upload'] ?? 0),
        'attachment_path'   => (string)($assessment['attachment_path'] ?? ''),
    ];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        [$form, $errors] = validateAssessmentForm($_POST, $questionCount);
        $form['attachment_path'] = (string)($assessment['attachment_path'] ?? '');

        if (!csrfIsValid()) {
            $errors['form'] = 'Your form session expired. Please try again.';
        }

        $newAttachment = $form['attachment_path'] !== '' ? $form['attachment_path'] : null;
        if (!empty($_POST['remove_attachment'])) {
            $newAttachment = null;
        }

        if (empty($errors) && !empty($_FILES['attachment_file']['name'])) {
            $uploadResult = handleUploadedFile($_FILES['attachment_file'], 'assessments');
            if ($uploadResult['error'] !== null) {
                $errors['attachment_file'] = $uploadResult['error'];
            } elseif ($uploadResult['path'] !== null) {
                $newAttachment = $uploadResult['path'];
            }
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare("UPDATE assessments
                SET title = ?, type = ?, max_items = ?, scheduled_date = ?, scheduled_time = ?,
                    description = ?, access_password = ?, attachment_path = ?, allow_file_upload = ?
                WHERE assessment_id = ? AND instructor_id = ?");
            $stmt->execute([
                $form['title'],
                $form['type'],
                (int)$form['max_items'],
                $form['scheduled_date'],
                $form['scheduled_time'],
                $form['description'],
                $form['access_password'] !== '' ? $form['access_password'] : null,
                $newAttachment,
                (int)$form['allow_file_upload'],
                $id,
                $instructorId,
            ]);
            logActivity('assessment_updated', 'id=' . $id);
            setFlash('success', 'Quiz/exam updated.');
            redirect('pages/assessments/index.php');
        }
    }
} catch (PDOException $e) {
    logSystemError('Edit assessment error: ' . $e->getMessage());
    setFlash('error', 'We could not update the quiz/exam right now. Please try again.');
    redirect('pages/assessments/index.php');
}

$pageTitle   = 'Edit Quiz / Exam';
$heading     = 'Edit LAB Quiz / Exam';
$submitLabel = 'Update';
require_once __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/assessment_form.php';
require_once __DIR__ . '/../../includes/footer.php';
