<?php
/**
 * index.php - Landing page with separate Instructor and Student portals.
 */
require_once __DIR__ . '/includes/auth.php';
redirectIfLoggedIn();

$minItems = defined('QUIZ_MIN_ITEMS') ? (int)QUIZ_MIN_ITEMS : 10;
$maxItems = defined('EXAM_MAX_ITEMS') ? (int)EXAM_MAX_ITEMS : 60;

$pageTitle = 'Welcome';
require_once __DIR__ . '/includes/header.php';
?>
<div class="hero-card">
    <h1>Stattrack Grading Online and Learning System</h1>
    <p>Asses your learning and grades here on this website.</p>
    <div class="portal-grid">
        <div class="card">
            <h3>Instructor Portal</h3>
            <p>Instructor log in only for Exam & Quiz for students.</p>
            <a href="<?= e(url('pages/login.php?portal=instructor')) ?>" class="btn btn-primary">Instructor Sign In</a>
        </div>
        <div class="card">
            <h3>Student Portal</h3>
            <p>Assess your knowledge and standout your grades.</p>
            <a href="<?= e(url('pages/login.php?portal=student')) ?>" class="btn btn-secondary">Student Sign In</a>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>