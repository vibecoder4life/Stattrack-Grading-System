<?php
/**
 * pages/scores/index.php
 * Instructor: all scores for their quizzes/exams, with search, assessment
 *             filter, summary numbers, PIE GRAPHS, and submitted file links.
 * Student:    read-only list of their own grades.
 */
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();

$role         = $_SESSION['role'];
$userId       = (int)$_SESSION['user_id'];
$isInstructor = ($role === 'instructor');

$search        = getValue('search');
$assessmentId  = getInt('assessment_id');
$scores        = [];
$myAssessments = [];

try {
    $pdo = getDBConnection();

    if ($isInstructor) {
        $scores = fetchInstructorScores($pdo, $userId, $assessmentId, $search);

        $list = $pdo->prepare("SELECT assessment_id, title FROM assessments
                               WHERE instructor_id = ? ORDER BY scheduled_date DESC");
        $list->execute([$userId]);
        $myAssessments = $list->fetchAll();
    } else {
        $stmt = $pdo->prepare("SELECT s.*, a.title AS assessment_title, a.type, a.scheduled_date
                               FROM scores s
                               JOIN assessments a ON s.assessment_id = a.assessment_id
                               WHERE s.student_id = ?
                               ORDER BY a.scheduled_date DESC");
        $stmt->execute([$userId]);
        $scores = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    logSystemError('Scores list error: ' . $e->getMessage());
    setFlash('error', 'We could not load the grades right now. Please try again later.');
}

$stats = summarizeScores($scores);

$pageTitle = $isInstructor ? 'Scores & Results' : 'My Scores';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="section-header">
    <h2><?= $isInstructor ? 'Student Quiz &amp; Exam Results' : 'My Assessment Scores' ?></h2>
    <div>
        <a href="<?= e(url('pages/scores/final_grades.php')) ?>" class="btn btn-secondary">Final Grades (1.0&ndash;5.0)</a>
        <?php if ($isInstructor): ?>
            <a href="<?= e(url('pages/scores/encode.php' . ($assessmentId ? '?assessment_id=' . $assessmentId : ''))) ?>" class="btn btn-primary">+ Encode Score</a>
            <a href="<?= e(url('pages/scores/export_csv.php?' . http_build_query(['assessment_id' => $assessmentId, 'search' => $search]))) ?>" class="btn btn-secondary">Export CSV</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($isInstructor): ?>
<form method="GET" class="filter-bar">
    <input type="text" name="search" placeholder="Search student or quiz title..." maxlength="100" value="<?= e($search) ?>">
    <select name="assessment_id">
        <option value="0">All quizzes &amp; exams</option>
        <?php foreach ($myAssessments as $a): ?>
            <option value="<?= (int)$a['assessment_id'] ?>" <?= $assessmentId === (int)$a['assessment_id'] ? 'selected' : '' ?>>
                <?= e($a['title']) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-secondary">Apply</button>
    <a href="<?= e(url('pages/scores/index.php')) ?>" class="btn btn-secondary">Reset</a>
</form>

<div class="stat-grid">
    <div class="stat-card"><span class="stat-number"><?= $stats['count'] ?></span>Records</div>
    <div class="stat-card"><span class="stat-number"><?= e($stats['average']) ?>%</span>Average</div>
    <div class="stat-card"><span class="stat-number"><?= e($stats['highest']) ?>%</span>Highest</div>
    <div class="stat-card"><span class="stat-number"><?= e($stats['lowest']) ?>%</span>Lowest</div>
</div>

<div class="chart-grid">
    <div class="card">
        <h3>Passed vs Failed</h3>
        <p class="muted">Passing mark: <?= PASSING_PERCENT ?>%</p>
        <?= renderPieChartSvg([
            ['label' => 'Passed', 'value' => $stats['passed'], 'color' => '#16a34a'],
            ['label' => 'Failed', 'value' => $stats['failed'], 'color' => '#dc2626'],
        ], 'Pie graph of passed versus failed students') ?>
    </div>
    <div class="card">
        <h3>Score Distribution</h3>
        <p class="muted">Share of students per percentage range</p>
        <?php
            $bandColors = ['#15803d', '#65a30d', '#f59e0b', '#dc2626'];
            $bandSlices = [];
            foreach (scoreBandLabels() as $i => $label) {
                $bandSlices[] = ['label' => $label, 'value' => $stats['bands'][$label], 'color' => $bandColors[$i]];
            }
            echo renderPieChartSvg($bandSlices, 'Pie graph of score ranges');
        ?>
    </div>
</div>
<?php endif; ?>

<?php if (empty($scores)): ?>
    <p class="muted"><?= $isInstructor ? 'No score records found.' : 'You have no grades yet. Grades appear here after you finish a test or your instructor encodes your score.' ?></p>
<?php else: ?>
<div class="table-wrap">
<table>
    <thead>
        <tr>
            <?php if ($isInstructor): ?><th>Student</th><?php endif; ?>
            <th>Assessment</th>
            <th>Type</th>
            <th>Score</th>
            <th>Percentage</th>
            <th>Remarks</th>
            <?php if ($isInstructor): ?><th>Actions</th><?php endif; ?>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($scores as $row): ?>
            <?php $calc = computeGradeStatus($row['score_earned'], $row['total_items']); ?>
            <tr>
                <?php if ($isInstructor): ?><td><?= e($row['student_name']) ?></td><?php endif; ?>
                <td><?= e($row['assessment_title']) ?></td>
                <td><span class="badge badge-<?= e($row['type']) ?>"><?= e(strtoupper($row['type'])) ?></span></td>
                <td><strong><?= (int)$row['score_earned'] ?> / <?= (int)$row['total_items'] ?></strong></td>
                <td><?= e($calc['percentage']) ?>%</td>
                <td><span class="badge <?= $calc['remarks'] === 'Passed' ? 'badge-pass' : 'badge-fail' ?>"><?= e($calc['remarks']) ?></span></td>
                <?php if ($isInstructor): ?>
                    <td class="actions">
                        <a href="<?= e(url('pages/scores/encode.php?edit_id=' . (int)$row['score_id'])) ?>" class="btn btn-primary btn-sm">Edit</a>
                        <form method="POST" action="<?= e(url('pages/scores/delete.php')) ?>" class="inline-form"
                              onsubmit="return confirm('Delete this score record? This cannot be undone.');">
                            <?= csrfField() ?>
                            <input type="hidden" name="score_id" value="<?= (int)$row['score_id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                        </form>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
