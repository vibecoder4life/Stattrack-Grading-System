<?php
/**
 * pages/calendar.php - month calendar of LAB quiz and exam schedules.
 * Visible to instructors (their own) and students (all announcements).
 * GET parameter: month=YYYY-MM
 */
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$role   = $_SESSION['role'];
$userId = (int)$_SESSION['user_id'];

// --- Which month to show? (validated GET input, defaults to this month) ---
$today = new DateTimeImmutable('today');
$year  = (int)$today->format('Y');
$month = (int)$today->format('n');

if (preg_match('/^(\d{4})-(\d{2})$/', getValue('month'), $m)) {
    $y = (int)$m[1];
    $mo = (int)$m[2];
    if ($y >= 2000 && $y <= 2100 && $mo >= 1 && $mo <= 12) {
        $year  = $y;
        $month = $mo;
    }
}

$firstOfMonth = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
$prevMonth    = $firstOfMonth->modify('-1 month')->format('Y-m');
$nextMonth    = $firstOfMonth->modify('+1 month')->format('Y-m');
$weeks        = buildCalendarWeeks($year, $month);

// --- Load the month's schedule and group it by day ---
$monthEvents = [];
$eventsByDay = [];
try {
    $pdo = getDBConnection();
    $monthEvents = fetchAnnouncements(
        $pdo, $role, $userId,
        $firstOfMonth->format('Y-m-01'),
        $firstOfMonth->format('Y-m-t')
    );
    foreach ($monthEvents as $row) {
        $day = (int)substr($row['scheduled_date'], 8, 2);
        $eventsByDay[$day][] = $row;
    }
} catch (PDOException $e) {
    logSystemError('Calendar error: ' . $e->getMessage());
    setFlash('error', 'We could not load the calendar right now. Please try again later.');
}

$weekdays  = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
$thisMonth = ((int)$today->format('Y') === $year && (int)$today->format('n') === $month);

$pageTitle = 'Calendar';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="section-header">
    <h2>LAB Quiz &amp; Exam Calendar</h2>
    <div class="cal-legend">
        <span class="cal-chip cal-quiz">Quiz</span>
        <span class="cal-chip cal-exam">Exam</span>
    </div>
</div>

<div class="calendar-nav">
    <a class="btn btn-secondary btn-sm" href="?month=<?= e($prevMonth) ?>">&laquo; Previous</a>
    <h3><?= e($firstOfMonth->format('F Y')) ?></h3>
    <a class="btn btn-secondary btn-sm" href="?month=<?= e($nextMonth) ?>">Next &raquo;</a>
    <a class="btn btn-primary btn-sm" href="?month=<?= e($today->format('Y-m')) ?>">Today</a>
</div>

<div class="table-wrap">
<table class="calendar">
    <thead>
        <tr>
            <?php foreach ($weekdays as $name): ?><th><?= e($name) ?></th><?php endforeach; ?>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($weeks as $week): ?>
            <tr>
                <?php foreach ($week as $day): ?>
                    <?php if ($day === null): ?>
                        <td class="cal-cell cal-empty"></td>
                    <?php else: ?>
                        <td class="cal-cell<?= ($thisMonth && $day === (int)$today->format('j')) ? ' cal-today' : '' ?>">
                            <span class="cal-day"><?= $day ?></span>
                            <?php foreach ($eventsByDay[$day] ?? [] as $event): ?>
                                <a class="cal-chip cal-<?= e($event['type']) ?>"
                                   href="#evt-<?= (int)$event['assessment_id'] ?>"
                                   title="<?= e($event['title']) ?>">
                                    <?= e(date('g:i A', strtotime($event['scheduled_time']))) ?> <?= e($event['title']) ?>
                                </a>
                            <?php endforeach; ?>
                        </td>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>

<div class="section-header"><h3>Schedule for <?= e($firstOfMonth->format('F Y')) ?></h3></div>
<?php if (empty($monthEvents)): ?>
    <p class="muted">No LAB quizzes or exams are scheduled this month.</p>
<?php else: ?>
    <?php $tableRows = $monthEvents; include __DIR__ . '/../includes/announcement_table.php'; ?>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
