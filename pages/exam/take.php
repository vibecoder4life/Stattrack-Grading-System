<?php
/**
 * pages/exam/take.php
 * Student quiz/exam taking page + Instructor live preview (?id=X).
 * Renders interactive question cards (Multiple Choice, True/False, Identification)
 * extracted into the `questions` table.
 */
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();

$userRole     = $_SESSION['role'] ?? '';
$isInstructor = ($userRole === 'instructor');

if (!$isInstructor && $userRole !== 'student') {
    redirect('pages/dashboard.php');
}

$studentId    = (int)$_SESSION['user_id'];
$assessmentId = getInt('id');
$errors       = [];
$chosen       = [];
$questions    = [];

try {
    $pdo  = getDBConnection();
    $stmt = $pdo->prepare("SELECT * FROM assessments WHERE assessment_id = ?");
    $stmt->execute([$assessmentId]);
    $assessment = $stmt->fetch();

    if (!$assessment) {
        setFlash('error', 'That quiz/exam was not found.');
        redirect($isInstructor ? 'pages/assessments/index.php' : 'pages/dashboard.php');
    }

    if (!$isInstructor) {
        $done = $pdo->prepare("SELECT score_id FROM scores WHERE student_id = ? AND assessment_id = ?");
        $done->execute([$studentId, $assessmentId]);
        if ($done->fetch()) {
            setFlash('error', 'You have already completed this ' . $assessment['type'] . '.');
            redirect('pages/scores/index.php');
        }
    }

    $qStmt = $pdo->prepare("SELECT * FROM questions WHERE assessment_id = ? ORDER BY question_id ASC");
    $qStmt->execute([$assessmentId]);
    $questions = $qStmt->fetchAll();

    if (!$isInstructor) {
        if (count($questions) === 0 || count($questions) < (int)$assessment['max_items']) {
            setFlash('error', 'This ' . $assessment['type'] . ' is not available online yet.');
            redirect('pages/dashboard.php');
        }
        if (assessmentDateTime($assessment) > new DateTime()) {
            setFlash('error', 'This ' . $assessment['type'] . ' opens on '
                . formatSchedule($assessment['scheduled_date'], $assessment['scheduled_time']) . '.');
            redirect('pages/dashboard.php');
        }
    }

    // --- Password Gate Handling (Students Only) ---
    $requiredPass = (string)($assessment['access_password'] ?? '');
    $isLocked     = !$isInstructor && ($requiredPass !== '') && empty($_SESSION['unlocked_exams'][$assessmentId]);

    if ($isLocked && $_SERVER['REQUEST_METHOD'] === 'POST' && postValue('action') === 'unlock_exam') {
        $typedPass = postValue('exam_password', false);
        if (!csrfIsValid()) {
            $errors[] = 'Your form session expired. Please try again.';
        } elseif ($typedPass !== '' && hash_equals($requiredPass, $typedPass)) {
            $_SESSION['unlocked_exams'][$assessmentId] = true;
            $isLocked = false;
            logActivity('exam_unlocked', 'assessment=' . $assessmentId);
        } else {
            $errors[] = 'Incorrect quiz/exam password. Please check with your instructor.';
        }
    }

    // --- Exam Submission Handling (Students Only) ---
    if (!$isInstructor && !$isLocked && $_SERVER['REQUEST_METHOD'] === 'POST' && postValue('action') === 'submit_exam') {
        $submitted = $_POST['ans'] ?? [];
        if (!is_array($submitted)) {
            $submitted = [];
        }

        $answeredCount = 0;
        foreach ($questions as $q) {
            $qid    = (int)$q['question_id'];
            $qType  = $q['question_type'] ?? 'multiple_choice';
            $rawAns = $submitted[$qid] ?? '';
            $answer = is_string($rawAns) ? cleanInput($rawAns) : '';

            if ($qType === 'multiple_choice') {
                if (in_array($answer, ['A', 'B', 'C', 'D'], true)) {
                    $chosen[$qid] = $answer;
                    $answeredCount++;
                }
            } elseif ($qType === 'true_false') {
                if (in_array($answer, ['True', 'False'], true)) {
                    $chosen[$qid] = $answer;
                    $answeredCount++;
                }
            } else {
                $chosen[$qid] = $answer;
                if ($answer !== '') {
                    $answeredCount++;
                }
            }
        }

        if (!csrfIsValid()) {
            $errors[] = 'Your form session expired. Please submit again.';
        } elseif ($answeredCount < count($questions)) {
            $errors[] = 'Please answer all ' . count($questions) . ' items before submitting ('
                . (count($questions) - $answeredCount) . ' unanswered).';
        }

        $submissionFile = null;
        if (empty($errors) && !empty($assessment['allow_file_upload']) && !empty($_FILES['student_file']['name'])) {
            $up = handleUploadedFile($_FILES['student_file'], 'submissions');
            if ($up['error'] !== null) {
                $errors[] = $up['error'];
            } else {
                $submissionFile = $up['path'];
            }
        }

        if (empty($errors)) {
            $earned = 0;
            foreach ($questions as $q) {
                $qid   = (int)$q['question_id'];
                $qType = $q['question_type'] ?? 'multiple_choice';
                $ans   = $chosen[$qid] ?? '';

                if ($qType === 'identification') {
                    $acceptedList  = explode('|', (string)$q['correct_option']);
                    $caseSensitive = !empty($q['case_sensitive']);
                    foreach ($acceptedList as $valid) {
                        $valid = trim($valid);
                        if ($valid === '') {
                            continue;
                        }
                        $matched = $caseSensitive
                            ? ($ans === $valid)
                            : (mb_strtolower($ans) === mb_strtolower($valid));
                        if ($matched) {
                            $earned++;
                            break;
                        }
                    }
                } else {
                    if (strcasecmp($ans, trim((string)$q['correct_option'])) === 0) {
                        $earned++;
                    }
                }
            }

            $total  = count($questions);
            $status = computeGradeStatus($earned, $total);

            try {
                $ins = $pdo->prepare("INSERT INTO scores (student_id, assessment_id, score_earned, total_items, remarks, submission_file)
                                      VALUES (?, ?, ?, ?, ?, ?)");
                $ins->execute([$studentId, $assessmentId, $earned, $total, $status['remarks'], $submissionFile]);
                unset($_SESSION['unlocked_exams'][$assessmentId]);
                logActivity('exam_submitted', 'assessment=' . $assessmentId . ' score=' . $earned . '/' . $total);
                setFlash('success', 'Submitted! You scored ' . $earned . ' / ' . $total . ' (' . $status['remarks'] . ').');
                redirect('pages/scores/index.php');
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    setFlash('error', 'You have already completed this ' . $assessment['type'] . '.');
                    redirect('pages/scores/index.php');
                }
                throw $e;
            }
        }
    }
} catch (PDOException $e) {
    logSystemError('Take exam error: ' . $e->getMessage());
    setFlash('error', 'We could not process the test right now. Please try again.');
    redirect($isInstructor ? 'pages/assessments/index.php' : 'pages/dashboard.php');
}

$pageTitle = $assessment['title'];
require_once __DIR__ . '/../../includes/header.php';

if ($isLocked): ?>
<div class="form-card">
    <span class="badge badge-<?= e($assessment['type']) ?>"><?= e(strtoupper($assessment['type'])) ?></span>
    <h2 style="margin-top:8px;"><?= e($assessment['title']) ?></h2>
    <p class="muted">This <?= e($assessment['type']) ?> is password-protected. Type the access password provided by your instructor to unlock the questions.</p>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <?php foreach ($errors as $message): ?><p><?= e($message) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="unlock_exam">
        <label for="exam_password">Quiz / Exam Password</label>
        <input type="password" id="exam_password" name="exam_password" placeholder="Enter password..." required autofocus>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Unlock &amp; Start <?= e(ucfirst($assessment['type'])) ?></button>
            <a href="<?= e(url('pages/dashboard.php')) ?>" class="btn btn-secondary">Back</a>
        </div>
    </form>
</div>
<?php
require_once __DIR__ . '/../../includes/footer.php';
exit();
endif;
?>

<?php if ($isInstructor): ?>
    <div style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;padding:12px 18px;border-radius:12px;margin-bottom:18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
        <div>
            <strong>Instructor Preview Mode</strong> &mdash; This is how students see this <?= e($assessment['type']) ?>.
        </div>
        <a href="<?= e(url('pages/assessments/index.php')) ?>" class="btn btn-secondary btn-sm">&laquo; Back to Assessments</a>
    </div>
<?php endif; ?>

<div class="section-header">
    <h2><?= e($assessment['title']) ?></h2>
    <span class="badge badge-<?= e($assessment['type']) ?>"><?= count($questions) ?> items</span>
</div>

<?php if (!empty($assessment['description'])): ?>
    <p><?= e($assessment['description']) ?></p>
<?php endif; ?>

<?php if (empty($questions)): ?>
    <div class="alert alert-error">
        No extracted questions were found for this assessment yet. Delete this old assessment and create a new one by uploading your PDF so the questions are extracted into the database.
    </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <?php foreach ($errors as $message): ?><p><?= e($message) ?></p><?php endforeach; ?>
    </div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data" <?= $isInstructor ? 'onsubmit="alert(\'Preview mode: instructors cannot submit student answers.\'); return false;"' : 'onsubmit="return confirm(\'Submit your answers? You cannot retake this test.\');"' ?>>
    <?= csrfField() ?>
    <input type="hidden" name="action" value="submit_exam">

    <?php foreach ($questions as $index => $q): ?>
        <?php
            $qid   = (int)$q['question_id'];
            $qType = $q['question_type'] ?? 'multiple_choice';
        ?>
        <div class="card question-box">
            <p>
                <strong><?= $index + 1 ?>. <?= e($q['question_text']) ?></strong>
                <?php if ($qType === 'true_false'): ?>
                    <span class="badge badge-type" style="margin-left:6px;">True / False</span>
                <?php elseif ($qType === 'identification'): ?>
                    <span class="badge badge-type" style="margin-left:6px;">Identification</span>
                <?php endif; ?>
            </p>

            <?php if ($qType === 'multiple_choice'): ?>
                <?php foreach (['A' => 'option_a', 'B' => 'option_b', 'C' => 'option_c', 'D' => 'option_d'] as $letter => $column): ?>
                    <label class="radio-opt">
                        <input type="radio" name="ans[<?= $qid ?>]" value="<?= $letter ?>"
                            <?= (($chosen[$qid] ?? '') === $letter) ? 'checked' : '' ?>>
                        <?= $letter ?>. <?= e($q[$column]) ?>
                    </label>
                <?php endforeach; ?>

            <?php elseif ($qType === 'true_false'): ?>
                <?php foreach (['True', 'False'] as $tfVal): ?>
                    <label class="radio-opt">
                        <input type="radio" name="ans[<?= $qid ?>]" value="<?= $tfVal ?>"
                            <?= (($chosen[$qid] ?? '') === $tfVal) ? 'checked' : '' ?>>
                        <?= $tfVal ?>
                    </label>
                <?php endforeach; ?>

            <?php else: ?>
                <input type="text" name="ans[<?= $qid ?>]" maxlength="255"
                       placeholder="Type your identification answer here..."
                       value="<?= e($chosen[$qid] ?? '') ?>">
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <?php if (!empty($assessment['allow_file_upload'])): ?>
        <div class="card question-box">
            <label><strong>Lab / Output File Submission (Drag &amp; Drop, optional, max 15 MB)</strong></label>
            <div class="dropzone" id="studentExamDropzone">
                <p class="dropzone-title" id="studentExamDropText">Drag &amp; drop your output file here (PDF, DOCX, XLSX, CSV, ZIP, Image), or click to select</p>
                <input type="file" name="student_file" id="studentExamFileInput" hidden>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$isInstructor && !empty($questions)): ?>
        <button type="submit" class="btn btn-primary">Submit Answers</button>
        <a href="<?= e(url('pages/dashboard.php')) ?>" class="btn btn-secondary">Cancel</a>
    <?php else: ?>
        <a href="<?= e(url('pages/assessments/index.php')) ?>" class="btn btn-secondary">&laquo; Back to Assessments</a>
    <?php endif; ?>
</form>

<script>
(function () {
    var zone = document.getElementById('studentExamDropzone');
    var input = document.getElementById('studentExamFileInput');
    var text = document.getElementById('studentExamDropText');
    if (!zone || !input) { return; }
    zone.addEventListener('click', function () { input.click(); });
    zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('dragover'); });
    zone.addEventListener('dragleave', function () { zone.classList.remove('dragover'); });
    zone.addEventListener('drop', function (e) {
        e.preventDefault();
        zone.classList.remove('dragover');
        if (e.dataTransfer && e.dataTransfer.files.length) {
            input.files = e.dataTransfer.files;
            text.textContent = 'Ready to submit: ' + e.dataTransfer.files[0].name;
        }
    });
    input.addEventListener('change', function () {
        if (input.files.length) {
            text.textContent = 'Ready to submit: ' + input.files[0].name;
        }
    });
})();
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>