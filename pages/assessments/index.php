<?php
/**
 * pages/assessments/index.php - READ (list) with SEARCH and FILTER.
 * Instructors only see and manage their own quizzes and exams.
 */
require_once __DIR__ . '/../../includes/auth.php';
requireRole('instructor');

$instructorId = (int)$_SESSION['user_id'];
$search       = getValue('search');
$typeFilter   = getValue('type');
$assessments  = [];

try {
    $pdo = getDBConnection();

    $sql = "SELECT a.*,
                   (SELECT COUNT(*) FROM questions q WHERE q.assessment_id = a.assessment_id) AS question_count
            FROM assessments a
            WHERE a.instructor_id = ?";
    $params = [$instructorId];

    if ($search !== '') {
        $sql .= " AND a.title LIKE ?";
        $params[] = '%' . addcslashes($search, '%_\\') . '%';
    }
    if (in_array($typeFilter, ['quiz', 'exam'], true)) {
        $sql .= " AND a.type = ?";
        $params[] = $typeFilter;
    }
    $sql .= " ORDER BY a.scheduled_date DESC, a.scheduled_time DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $assessments = $stmt->fetchAll();
} catch (PDOException $e) {
    logSystemError('Assessment list error: ' . $e->getMessage());
    setFlash('error', 'We could not load your quizzes and exams right now.');
}

$pageTitle = 'Manage Quizzes & Exams';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="section-header">
    <h2>Manage LAB Quizzes &amp; Exams</h2>
    <a href="<?= e(url('pages/assessments/create.php')) ?>" class="btn btn-primary">+ New Quiz / Exam</a>
</div>

<form method="GET" class="filter-bar">
    <input type="text" name="search" placeholder="Search title..." maxlength="100" value="<?= e($search) ?>">
    <select name="type">
        <option value="">All types</option>
        <option value="quiz" <?= $typeFilter === 'quiz' ? 'selected' : '' ?>>LAB Quiz</option>
        <option value="exam" <?= $typeFilter === 'exam' ? 'selected' : '' ?>>LAB Exam</option>
    </select>
    <button type="submit" class="btn btn-secondary">Filter</button>
    <a href="<?= e(url('pages/assessments/index.php')) ?>" class="btn btn-secondary">Reset</a>
</form>

<?php if (empty($assessments)): ?>
    <p class="muted">No quizzes or exams found.</p>
<?php else: ?>
<div class="table-wrap">
<table>
    <thead>
        <tr>
            <th>Title</th><th>Type</th><th>Schedule</th><th>Questions</th><th>Actions</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($assessments as $row): ?>
            <tr>
                <td><?= e($row['title']) ?></td>
                <td><span class="badge badge-<?= e($row['type']) ?>"><?= e(strtoupper($row['type'])) ?></span></td>
                <td><?= e(formatSchedule($row['scheduled_date'], $row['scheduled_time'])) ?></td>
                <td><?= (int)$row['question_count'] ?> / <?= (int)$row['max_items'] ?></td>
                <td class="actions">
                    <a href="<?= e(url('pages/assessments/questions.php?id=' . (int)$row['assessment_id'])) ?>" class="btn btn-secondary btn-sm">Questions</a>
                    <a href="<?= e(url('pages/assessments/edit.php?id=' . (int)$row['assessment_id'])) ?>" class="btn btn-primary btn-sm">Edit</a>
                    <form method="POST" action="<?= e(url('pages/assessments/delete.php')) ?>" class="inline-form"
                          onsubmit="return confirm('Delete this quiz/exam together with all its questions and scores? This cannot be undone.');">
                        <?= csrfField() ?>
                        <input type="hidden" name="assessment_id" value="<?= (int)$row['assessment_id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
