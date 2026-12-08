<?php
/**
 * pages/scores/final_grades.php
 * - Interactive 5.0 - 1.0 Final Grade Calculator (Instructors Only)
 * - Auto-calculate final grades from recorded quiz & exam scores
 * - Inline editable Final Grades table for instructors
 * - Strictly read-only student final grade view for students
 */
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();

$role         = $_SESSION['role'] ?? '';
$userId       = (int)$_SESSION['user_id'];
$isInstructor = ($role === 'instructor');

$quizWeightPct = (int)round(QUIZ_WEIGHT * 100);
$examWeightPct = (int)round(EXAM_WEIGHT * 100);
$records       = [];

try {
    $pdo = getDBConnection();

    // Block any non-instructor POST requests on the server
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isInstructor) {
        setFlash('error', 'Only instructors can edit or recalculate final grades.');
        redirect('pages/scores/final_grades.php');
    }

    if ($isInstructor && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = postValue('action');

        if (!csrfIsValid()) {
            setFlash('error', 'Your form session expired. Please try again.');
            redirect('pages/scores/final_grades.php');
        }

        // 1. Auto-calculate final grades from recorded scores
        if ($action === 'recalculate_all') {
            $wQuiz = max(0, min(100, (int)($_POST['quiz_weight'] ?? $quizWeightPct)));
            $wExam = max(0, min(100, (int)($_POST['exam_weight'] ?? $examWeightPct)));
            if ($wQuiz + $wExam !== 100) {
                $wQuiz = $quizWeightPct;
                $wExam = $examWeightPct;
            }

            $students = $pdo->query("SELECT user_id FROM users WHERE role = 'student'")->fetchAll(PDO::FETCH_COLUMN);
            $qStmt = $pdo->prepare("
                SELECT AVG((s.score_earned / NULLIF(s.total_items, 0)) * 100)
                FROM scores s
                JOIN assessments a ON a.assessment_id = s.assessment_id
                WHERE s.student_id = ? AND a.type = 'quiz'
            ");
            $eStmt = $pdo->prepare("
                SELECT AVG((s.score_earned / NULLIF(s.total_items, 0)) * 100)
                FROM scores s
                JOIN assessments a ON a.assessment_id = s.assessment_id
                WHERE s.student_id = ? AND a.type = 'exam'
            ");
            $upsert = $pdo->prepare("
                INSERT INTO final_grades (student_id, quiz_avg, exam_avg, overall_percent, final_grade, remarks, updated_by)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    quiz_avg = VALUES(quiz_avg),
                    exam_avg = VALUES(exam_avg),
                    overall_percent = VALUES(overall_percent),
                    final_grade = VALUES(final_grade),
                    remarks = VALUES(remarks),
                    updated_by = VALUES(updated_by)
            ");

            foreach ($students as $sid) {
                $sid = (int)$sid;
                $qStmt->execute([$sid]);
                $qVal = $qStmt->fetchColumn();
                $quizAvg = ($qVal !== null) ? round((float)$qVal, 2) : 0.00;

                $eStmt->execute([$sid]);
                $eVal = $eStmt->fetchColumn();
                $examAvg = ($eVal !== null) ? round((float)$eVal, 2) : 0.00;

                $overall = round(($quizAvg * ($wQuiz / 100)) + ($examAvg * ($wExam / 100)), 2);
                $grade   = transmutePercentageToGrade($overall);
                $remarks = gradePointStatus($grade);

                $upsert->execute([$sid, $quizAvg, $examAvg, $overall, $grade, $remarks, $userId]);
            }

            logActivity('final_grades_recalculated', "weights={$wQuiz}/{$wExam}");
            setFlash('success', "Final grades recalculated ({$wQuiz}% Quiz / {$wExam}% Exam) on the 1.00 - 5.00 scale.");
            redirect('pages/scores/final_grades.php');
        }

        // 2. Save manual inline edits from the Final Grades sheet
        if ($action === 'save_edits' && isset($_POST['grades']) && is_array($_POST['grades'])) {
            $upsert = $pdo->prepare("
                INSERT INTO final_grades (student_id, quiz_avg, exam_avg, overall_percent, final_grade, remarks, notes, updated_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    quiz_avg = VALUES(quiz_avg),
                    exam_avg = VALUES(exam_avg),
                    overall_percent = VALUES(overall_percent),
                    final_grade = VALUES(final_grade),
                    remarks = VALUES(remarks),
                    notes = VALUES(notes),
                    updated_by = VALUES(updated_by)
            ");

            $saved = 0;
            foreach ($_POST['grades'] as $sid => $row) {
                $sid = (int)$sid;
                if ($sid <= 0 or !is_array($row)) {
                    continue;
                }
                $quizAvg = max(0.0, min(100.0, round((float)($row['quiz_avg'] ?? 0), 2)));
                $examAvg = max(0.0, min(100.0, round((float)($row['exam_avg'] ?? 0), 2)));
                $overall = max(0.0, min(100.0, round((float)($row['overall_percent'] ?? 0), 2)));
                $grade   = max(1.00, min(5.00, round((float)($row['final_grade'] ?? 5.00), 2)));
                $remarks = gradePointStatus($grade);
                $notes   = mb_substr(cleanInput($row['notes'] ?? ''), 0, 255);

                $upsert->execute([$sid, $quizAvg, $examAvg, $overall, $grade, $remarks, $notes !== '' ? $notes : null, $userId]);
                $saved++;
            }

            logActivity('final_grades_saved', "rows={$saved}");
            setFlash('success', "Saved final grade changes for {$saved} student(s).");
            redirect('pages/scores/final_grades.php');
        }
    }

    // Load final grades for display
    if ($isInstructor) {
        $records = $pdo->query("
            SELECT u.user_id AS student_id, u.full_name, u.username, u.email,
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
    } else {
        $stmt = $pdo->prepare("
            SELECT u.user_id AS student_id, u.full_name, u.username, u.email,
                   COALESCE(fg.quiz_avg, 0.00)        AS quiz_avg,
                   COALESCE(fg.exam_avg, 0.00)        AS exam_avg,
                   COALESCE(fg.overall_percent, 0.00) AS overall_percent,
                   COALESCE(fg.final_grade, 5.00)     AS final_grade,
                   COALESCE(fg.remarks, 'Failed')     AS remarks,
                   COALESCE(fg.notes, '')             AS notes
            FROM users u
            LEFT JOIN final_grades fg ON fg.student_id = u.user_id
            WHERE u.user_id = ? AND u.role = 'student'
        ");
        $stmt->execute([$userId]);
        $records = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    logSystemError('Final grades page error: ' . $e->getMessage());
    setFlash('error', 'We could not load the final grades right now. Please try again.');
}

$pageTitle = 'Final Grades (1.0 - 5.0)';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="section-header">
    <h2><?= $isInstructor ? 'Final Grades Calculator &amp; Sheet (1.00 &ndash; 5.00)' : 'My Final Grade (1.00 &ndash; 5.00)' ?></h2>
    <a href="<?= e(url('pages/scores/index.php')) ?>" class="btn btn-secondary">&laquo; Back to Scores</a>
</div>

<?php if ($isInstructor): ?>
<!-- Interactive 5.0 - 1.0 Final Grade Calculator (Instructors Only) -->
<div class="card calc-card">
    <div class="section-header" style="margin-top:0;">
        <h3>Final Grade Calculator (Students)</h3>
        <span class="muted">1.00 = Highest &bull; 3.00 = Passing (75%) &bull; 5.00 = Failed (&lt;75%)</span>
    </div>
    <div class="calc-grid">
        <div>
            <label for="calcQuizAvg">Quiz Average (%)</label>
            <input type="number" id="calcQuizAvg" min="0" max="100" step="0.01" value="85" oninput="calculateFinalGrade()">
        </div>
        <div>
            <label for="calcExamAvg">Exam Average (%)</label>
            <input type="number" id="calcExamAvg" min="0" max="100" step="0.01" value="88" oninput="calculateFinalGrade()">
        </div>
        <div>
            <label for="calcQuizWeight">Quiz Weight (%)</label>
            <input type="number" id="calcQuizWeight" min="0" max="100" step="1" value="<?= (int)$quizWeightPct ?>" oninput="syncCalcWeights('quiz')">
        </div>
        <div>
            <label for="calcExamWeight">Exam Weight (%)</label>
            <input type="number" id="calcExamWeight" min="0" max="100" step="1" value="<?= (int)$examWeightPct ?>" oninput="syncCalcWeights('exam')">
        </div>
    </div>
    <div class="calc-result-bar">
        <div>Weighted Overall: <strong id="calcOverallOut">86.80%</strong></div>
        <div>Final Grade (1.0&ndash;5.0): <strong id="calcGradeOut" style="font-size:1.15rem;">2.00</strong></div>
        <div>Status: <span id="calcStatusBadge" class="badge badge-pass">Passed</span></div>
    </div>
</div>

<!-- Toolbar: Auto-Calculate from Scores -->
<div class="card" style="margin-bottom:20px;">
    <div class="toolbar-flex">
        <form method="POST" class="inline-form" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="recalculate_all">
            <input type="hidden" name="quiz_weight" id="hiddenQuizWeight" value="<?= (int)$quizWeightPct ?>">
            <input type="hidden" name="exam_weight" id="hiddenExamWeight" value="<?= (int)$examWeightPct ?>">
            <button type="submit" class="btn btn-primary"
                    onclick="return confirm('Recalculate all student final grades from their recorded quiz and exam scores?');">
                Calculate All From Recorded Scores
            </button>
        </form>
    </div>
</div>

<!-- Editable Final Grades Table -->
<form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save_edits">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Student Name</th>
                    <th>Quiz Avg (%)</th>
                    <th>Exam Avg (%)</th>
                    <th>Overall (%)</th>
                    <th>Final Grade (1.0&ndash;5.0)</th>
                    <th>Status</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($records as $r): ?>
                    <?php
                        $sid   = (int)$r['student_id'];
                        $grade = (float)$r['final_grade'];
                        $pass  = ($grade >= 1.00 && $grade <= 3.00);
                    ?>
                    <tr>
                        <td><?= $sid ?></td>
                        <td>
                            <strong><?= e($r['full_name']) ?></strong><br>
                            <small class="muted"><?= e($r['username']) ?></small>
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0" max="100" class="table-num-input"
                                   name="grades[<?= $sid ?>][quiz_avg]" id="qavg_<?= $sid ?>"
                                   value="<?= e(number_format((float)$r['quiz_avg'], 2, '.', '')) ?>"
                                   oninput="recalcStudentRow(<?= $sid ?>)">
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0" max="100" class="table-num-input"
                                   name="grades[<?= $sid ?>][exam_avg]" id="eavg_<?= $sid ?>"
                                   value="<?= e(number_format((float)$r['exam_avg'], 2, '.', '')) ?>"
                                   oninput="recalcStudentRow(<?= $sid ?>)">
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0" max="100" class="table-num-input"
                                   name="grades[<?= $sid ?>][overall_percent]" id="ovl_<?= $sid ?>"
                                   value="<?= e(number_format((float)$r['overall_percent'], 2, '.', '')) ?>"
                                   oninput="recalcFromOverallRow(<?= $sid ?>)">
                        </td>
                        <td>
                            <input type="number" step="0.25" min="1.00" max="5.00" class="table-num-input"
                                   name="grades[<?= $sid ?>][final_grade]" id="grd_<?= $sid ?>"
                                   value="<?= e(number_format($grade, 2, '.', '')) ?>"
                                   oninput="syncRowBadge(<?= $sid ?>)">
                        </td>
                        <td>
                            <span id="badge_<?= $sid ?>" class="badge <?= $pass ? 'badge-pass' : 'badge-fail' ?>">
                                <?= $pass ? 'Passed' : 'Failed' ?>
                            </span>
                        </td>
                        <td>
                            <input type="text" maxlength="255" class="table-text-input"
                                   name="grades[<?= $sid ?>][notes]"
                                   value="<?= e($r['notes']) ?>" placeholder="Optional remark...">
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <button type="submit" class="btn btn-primary">Save All Final Grade Changes</button>
</form>

<script>
function transmuteScore(pct) {
    if (pct >= 97.0) return 1.00;
    if (pct >= 94.0) return 1.25;
    if (pct >= 91.0) return 1.50;
    if (pct >= 88.0) return 1.75;
    if (pct >= 85.0) return 2.00;
    if (pct >= 82.0) return 2.25;
    if (pct >= 79.0) return 2.50;
    if (pct >= 76.0) return 2.75;
    if (pct >= 75.0) return 3.00;
    return 5.00;
}

function syncCalcWeights(changed) {
    var qw = document.getElementById('calcQuizWeight');
    var ew = document.getElementById('calcExamWeight');
    if (changed === 'quiz') {
        var v = Math.max(0, Math.min(100, parseInt(qw.value || '0', 10)));
        qw.value = v;
        ew.value = 100 - v;
    } else {
        var v2 = Math.max(0, Math.min(100, parseInt(ew.value || '0', 10)));
        ew.value = v2;
        qw.value = 100 - v2;
    }
    var hq = document.getElementById('hiddenQuizWeight');
    var he = document.getElementById('hiddenExamWeight');
    if (hq) hq.value = qw.value;
    if (he) he.value = ew.value;
    calculateFinalGrade();
}

function calculateFinalGrade() {
    var q  = parseFloat(document.getElementById('calcQuizAvg').value) || 0;
    var e  = parseFloat(document.getElementById('calcExamAvg').value) || 0;
    var qw = (parseFloat(document.getElementById('calcQuizWeight').value) || 0) / 100;
    var ew = (parseFloat(document.getElementById('calcExamWeight').value) || 0) / 100;

    var overall = (q * qw) + (e * ew);
    var grade   = transmuteScore(overall);
    var passed  = grade <= 3.00;

    document.getElementById('calcOverallOut').textContent = overall.toFixed(2) + '%';
    document.getElementById('calcGradeOut').textContent   = grade.toFixed(2);
    var badge = document.getElementById('calcStatusBadge');
    badge.textContent = passed ? 'Passed' : 'Failed';
    badge.className   = 'badge ' + (passed ? 'badge-pass' : 'badge-fail');
}

function recalcStudentRow(sid) {
    var q  = parseFloat(document.getElementById('qavg_' + sid).value) || 0;
    var e  = parseFloat(document.getElementById('eavg_' + sid).value) || 0;
    var qw = (parseFloat(document.getElementById('calcQuizWeight').value) || 40) / 100;
    var ew = (parseFloat(document.getElementById('calcExamWeight').value) || 60) / 100;

    var ovl = (q * qw) + (e * ew);
    var grd = transmuteScore(ovl);
    document.getElementById('ovl_' + sid).value = ovl.toFixed(2);
    document.getElementById('grd_' + sid).value = grd.toFixed(2);
    syncRowBadge(sid);
}

function recalcFromOverallRow(sid) {
    var ovl = parseFloat(document.getElementById('ovl_' + sid).value) || 0;
    var grd = transmuteScore(ovl);
    document.getElementById('grd_' + sid).value = grd.toFixed(2);
    syncRowBadge(sid);
}

function syncRowBadge(sid) {
    var grd   = parseFloat(document.getElementById('grd_' + sid).value);
    var badge = document.getElementById('badge_' + sid);
    var pass  = !isNaN(grd) && grd >= 1.00 && grd <= 3.00;
    badge.textContent = pass ? 'Passed' : 'Failed';
    badge.className   = 'badge ' + (pass ? 'badge-pass' : 'badge-fail');
}
</script>

<?php else: ?>
<!-- Read-only Student View -->
<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Student</th>
                <th>Quiz Avg (%)</th>
                <th>Exam Avg (%)</th>
                <th>Overall (%)</th>
                <th>Final Grade (1.0&ndash;5.0)</th>
                <th>Status</th>
                <th>Notes</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($records as $r): ?>
                <?php
                    $grade = (float)$r['final_grade'];
                    $pass  = ($grade >= 1.00 && $grade <= 3.00);
                ?>
                <tr>
                    <td><strong><?= e($r['full_name']) ?></strong></td>
                    <td><?= e(number_format((float)$r['quiz_avg'], 2)) ?>%</td>
                    <td><?= e(number_format((float)$r['exam_avg'], 2)) ?>%</td>
                    <td><?= e(number_format((float)$r['overall_percent'], 2)) ?>%</td>
                    <td><strong style="font-size:1.08rem;"><?= e(number_format($grade, 2)) ?></strong></td>
                    <td><span class="badge <?= $pass ? 'badge-pass' : 'badge-fail' ?>"><?= $pass ? 'Passed' : 'Failed' ?></span></td>
                    <td><?= e($r['notes'] !== '' ? $r['notes'] : '—') ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>