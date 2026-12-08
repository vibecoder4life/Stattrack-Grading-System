<?php
/**
 * pages/scores/encode.php
 * CREATE (encode) a score, or UPDATE one (?edit_id=). Instructors only, and
 * only for their own quizzes/exams. Scores from the online test and scores
 * typed in here (for lab-based work) end up in the same table.
 */
require_once __DIR__ . '/../../includes/auth.php';
requireRole('instructor');

$instructorId = (int)$_SESSION['user_id'];
$editId       = getInt('edit_id');
$errors       = [];
$form         = ['student_id' => '', 'assessment_id' => (string)getInt('assessment_id'), 'score_earned' => ''];
$editing      = null;       // the score row being updated, if any
$students     = [];
$assessments  = [];

try {
    $pdo = getDBConnection();

    if ($editId > 0) {
        $stmt = $pdo->prepare("SELECT s.*, u.full_name AS student_name, a.title AS assessment_title, a.max_items
                               FROM scores s
                               JOIN users u ON s.student_id = u.user_id
                               JOIN assessments a ON s.assessment_id = a.assessment_id
                               WHERE s.score_id = ? AND a.instructor_id = ?");
        $stmt->execute([$editId, $instructorId]);
        $editing = $stmt->fetch();
        if (!$editing) {
            setFlash('error', 'Score record not found.');
            redirect('pages/scores/index.php');
        }
        $form = [
            'student_id'    => (string)$editing['student_id'],
            'assessment_id' => (string)$editing['assessment_id'],
            'score_earned'  => (string)$editing['score_earned'],
        ];
    }

    $students    = $pdo->query("SELECT user_id, full_name FROM users WHERE role = 'student' ORDER BY full_name")->fetchAll();
    $aStmt       = $pdo->prepare("SELECT assessment_id, title, max_items FROM assessments
                                  WHERE instructor_id = ? ORDER BY scheduled_date DESC");
    $aStmt->execute([$instructorId]);
    $assessments = $aStmt->fetchAll();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $form['score_earned'] = postValue('score_earned');
        if (!$editing) {
            $form['student_id']    = postValue('student_id');
            $form['assessment_id'] = postValue('assessment_id');
        }

        if (!csrfIsValid()) {
            $errors['form'] = 'Your form session expired. Please try again.';
        }

        // Which assessment is the score for? (must belong to this instructor)
        $target = null;
        if ($editing) {
            $target = ['assessment_id' => (int)$editing['assessment_id'], 'max_items' => (int)$editing['max_items']];
        } else {
            $assessmentId = filter_var($form['assessment_id'], FILTER_VALIDATE_INT);
            $target = ($assessmentId !== false) ? getOwnedAssessment($pdo, $assessmentId, $instructorId) : false;
            if (!$target) {
                $errors['assessment_id'] = 'Choose one of your quizzes or exams.';
            }

            $studentId = filter_var($form['student_id'], FILTER_VALIDATE_INT);
            $studentOk = false;
            if ($studentId !== false) {
                $chk = $pdo->prepare("SELECT user_id FROM users WHERE user_id = ? AND role = 'student'");
                $chk->execute([$studentId]);
                $studentOk = (bool)$chk->fetch();
            }
            if (!$studentOk) {
                $errors['student_id'] = 'Choose a valid student.';
            }
        }

        // Score must be a whole number from 0 up to the number of items.
        $score = filter_var($form['score_earned'], FILTER_VALIDATE_INT);
        if ($score === false) {
            $errors['score_earned'] = 'Score must be a whole number.';
        } elseif ($target && ($score < 0 || $score > (int)$target['max_items'])) {
            $errors['score_earned'] = 'Score must be between 0 and ' . (int)$target['max_items'] . '.';
        }

        if (empty($errors)) {
            $total  = (int)$target['max_items'];
            $status = computeGradeStatus($score, $total);

            if ($editing) {
                $upd = $pdo->prepare("UPDATE scores SET score_earned = ?, total_items = ?, remarks = ? WHERE score_id = ?");
                $upd->execute([$score, $total, $status['remarks'], $editId]);
                logActivity('score_updated', 'score_id=' . $editId . ' new=' . $score . '/' . $total);
                setFlash('success', 'Score updated.');
                redirect('pages/scores/index.php');
            }

            try {
                $ins = $pdo->prepare("INSERT INTO scores (student_id, assessment_id, score_earned, total_items, remarks)
                                      VALUES (?, ?, ?, ?, ?)");
                $ins->execute([(int)$studentId, (int)$target['assessment_id'], $score, $total, $status['remarks']]);
                logActivity('score_encoded', 'student=' . (int)$studentId . ' assessment=' . (int)$target['assessment_id'] . ' score=' . $score . '/' . $total);
                setFlash('success', 'Score encoded successfully.');
                redirect('pages/scores/index.php?assessment_id=' . (int)$target['assessment_id']);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {   // duplicate entry
                    $errors['form'] = 'That student already has a score for this quiz/exam. Edit the existing record instead.';
                } else {
                    throw $e;
                }
            }
        }
    }
} catch (PDOException $e) {
    logSystemError('Encode score error: ' . $e->getMessage());
    setFlash('error', 'We could not save the score right now. Please try again.');
    redirect('pages/scores/index.php');
}

$pageTitle = $editing ? 'Update Score' : 'Encode Score';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="form-card">
    <h2><?= $editing ? 'Update' : 'Encode' ?> Quiz / Exam Score</h2>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <strong>Please fix the following:</strong>
            <ul>
                <?php foreach ($errors as $message): ?><li><?= e($message) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!$editing && (empty($students) || empty($assessments))): ?>
        <p class="muted">
            <?= empty($assessments)
                ? 'You have no quizzes or exams yet. Create one first.'
                : 'There are no registered students yet.' ?>
        </p>
    <?php else: ?>
    <form method="POST" novalidate>
        <?= csrfField() ?>

        <?php if ($editing): ?>
            <p><strong>Student:</strong> <?= e($editing['student_name']) ?><br>
               <strong>Assessment:</strong> <?= e($editing['assessment_title']) ?> (<?= (int)$editing['max_items'] ?> items)</p>
        <?php else: ?>
            <label for="student_id">Student</label>
            <select id="student_id" name="student_id" required>
                <option value="">-- Select student --</option>
                <?php foreach ($students as $s): ?>
                    <option value="<?= (int)$s['user_id'] ?>" <?= $form['student_id'] === (string)$s['user_id'] ? 'selected' : '' ?>>
                        <?= e($s['full_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['student_id'])): ?><span class="field-error"><?= e($errors['student_id']) ?></span><?php endif; ?>

            <label for="assessment_id">LAB Quiz / Exam</label>
            <select id="assessment_id" name="assessment_id" required>
                <option value="">-- Select quiz or exam --</option>
                <?php foreach ($assessments as $a): ?>
                    <option value="<?= (int)$a['assessment_id'] ?>" <?= $form['assessment_id'] === (string)$a['assessment_id'] ? 'selected' : '' ?>>
                        <?= e($a['title']) ?> (max <?= (int)$a['max_items'] ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['assessment_id'])): ?><span class="field-error"><?= e($errors['assessment_id']) ?></span><?php endif; ?>
        <?php endif; ?>

        <label for="score_earned">Score earned</label>
        <input type="number" id="score_earned" name="score_earned" min="0" max="<?= EXAM_MAX_ITEMS ?>" value="<?= e($form['score_earned']) ?>" required>
        <?php if (isset($errors['score_earned'])): ?><span class="field-error"><?= e($errors['score_earned']) ?></span><?php endif; ?>

        <button type="submit" class="btn btn-primary"><?= $editing ? 'Update Score' : 'Save Score' ?></button>
        <a href="<?= e(url('pages/scores/index.php')) ?>" class="btn btn-secondary">Cancel</a>
    </form>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
