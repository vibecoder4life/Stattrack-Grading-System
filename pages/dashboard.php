<?php
/**
 * pages/dashboard.php - overview for both roles.
 * Instructors: summary cards, pending instructor approvals, and their announcements.
 * Students: upcoming and open quizzes/exams they can take.
 */
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$role         = $_SESSION['role'];
$userId       = (int)$_SESSION['user_id'];
$isInstructor = ($role === 'instructor');

$upcoming           = [];
$past               = [];
$pendingInstructors = [];
$scoreCount         = 0;
$totalCount         = 0;

try {
    $pdo = getDBConnection();

    // Handle manual confirmation/rejection of pending instructor registrations
    if ($isInstructor && $_SERVER['REQUEST_METHOD'] === 'POST' && postValue('action') === 'review_instructor') {
        $targetUserId = (int)filter_var($_POST['target_user_id'] ?? 0, FILTER_VALIDATE_INT);
        $decision     = postValue('decision');
        if (!csrfIsValid()) {
            setFlash('error', 'Your session expired. Please try again.');
        } elseif ($targetUserId > 0 && in_array($decision, ['approved', 'rejected'], true)) {
            $upd = $pdo->prepare("UPDATE users SET approval_status = ?, email_verified = IF(? = 'approved', 1, email_verified)
                                  WHERE user_id = ? AND role = 'instructor'");
            $upd->execute([$decision, $decision, $targetUserId]);
            logActivity('instructor_' . $decision, 'target_user_id=' . $targetUserId);
            setFlash('success', 'Instructor account marked as ' . ucfirst($decision) . '.');
        }
        redirect('pages/dashboard.php');
    }

    $now = new DateTime();
    foreach (fetchAnnouncements($pdo, $role, $userId) as $row) {
        $status = assessmentStatus($row, $role);
        if (assessmentDateTime($row) >= $now || $status['can_take']) {
            $upcoming[] = $row;
        } else {
            $past[] = $row;
        }
    }
    $totalCount = count($upcoming) + count($past);
    $past = array_slice(array_reverse($past), 0, 10);

    if ($isInstructor) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM scores s
                               JOIN assessments a ON s.assessment_id = a.assessment_id
                               WHERE a.instructor_id = ?");
        $stmt->execute([$userId]);
        $scoreCount = (int)$stmt->fetchColumn();

        $pStmt = $pdo->query("SELECT user_id, full_name, username, email, email_verified, created_at
                              FROM users
                              WHERE role = 'instructor' AND approval_status = 'pending'
                              ORDER BY created_at DESC");
        $pendingInstructors = $pStmt->fetchAll();
    }
} catch (PDOException $e) {
    logSystemError('Dashboard error: ' . $e->getMessage());
    setFlash('error', 'We could not load your dashboard right now. Please try again later.');
}

$pageTitle = 'Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<h2>Welcome, <?= e($_SESSION['full_name']) ?> <span class="badge"><?= e(ucfirst($role)) ?></span></h2>

<?php if ($isInstructor): ?>
    <div class="stat-grid">
        <div class="stat-card"><span class="stat-number"><?= $totalCount ?></span>Quizzes &amp; exams</div>
        <div class="stat-card"><span class="stat-number"><?= count($upcoming) ?></span>Upcoming</div>
        <div class="stat-card"><span class="stat-number"><?= $scoreCount ?></span>Scores recorded</div>
    </div>

    <?php if (!empty($pendingInstructors)): ?>
        <div class="section-header">
            <h3>Pending Instructor Code Confirmations (<?= count($pendingInstructors) ?>)</h3>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Full Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Email Status</th>
                        <th>Manual Confirmation</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingInstructors as $inst): ?>
                        <tr>
                            <td><?= e($inst['full_name']) ?></td>
                            <td><?= e($inst['username']) ?></td>
                            <td><?= e($inst['email']) ?></td>
                            <td>
                                <?php if ((int)$inst['email_verified'] === 1): ?>
                                    <span class="badge badge-pass">Email Confirmed</span>
                                <?php else: ?>
                                    <span class="badge status-upcoming">Awaiting Email Link</span>
                                <?php endif; ?>
                            </td>
                            <td class="actions">
                                <form method="POST" class="inline-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="review_instructor">
                                    <input type="hidden" name="target_user_id" value="<?= (int)$inst['user_id'] ?>">
                                    <button type="submit" name="decision" value="approved" class="btn btn-primary btn-sm">Confirm &amp; Approve</button>
                                    <button type="submit" name="decision" value="rejected" class="btn btn-danger btn-sm"
                                            onclick="return confirm('Reject this instructor registration?');">Reject</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>

<div class="section-header">
    <h3>Upcoming LAB Quizzes &amp; Exams</h3>
    <div>
        <a href="<?= e(url('pages/calendar.php')) ?>" class="btn btn-secondary">View Calendar</a>
        <?php if ($isInstructor): ?>
            <a href="<?= e(url('pages/assessments/create.php')) ?>" class="btn btn-primary">+ Post Announcement</a>
        <?php endif; ?>
    </div>
</div>

<?php if (empty($upcoming)): ?>
    <p class="muted">No upcoming LAB quizzes or exams.</p>
<?php else: ?>
    <?php $tableRows = $upcoming; include __DIR__ . '/../includes/announcement_table.php'; ?>
<?php endif; ?>

<?php if (!empty($past)): ?>
    <div class="section-header"><h3><?= $isInstructor ? 'Recently held' : 'Completed / past' ?></h3></div>
    <?php $tableRows = $past; include __DIR__ . '/../includes/announcement_table.php'; ?>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
