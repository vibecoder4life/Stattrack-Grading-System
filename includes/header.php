<?php
/**
 * includes/header.php
 * Shared page header and navigation. Pages include auth.php before this file
 * and may set $pageTitle.
 */
$pageTitle   = $pageTitle ?? 'Stattrack Grading System';
$navRole     = $_SESSION['role'] ?? null;
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$isGuestPage = ($navRole === null);

$flash = null;
if (!empty($_SESSION['flash'])) {
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    if (!in_array($flash['type'], ['success', 'error'], true)) {
        $flash['type'] = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | Stattrack Grading System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
    <style>
        /* Full-height layout so footer sits cleanly at the bottom */
        html, body {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        main.container {
            flex: 1;
            width: 94%;
            max-width: 1380px;
            padding-bottom: 36px;
        }

        /* Wide, balanced top navigation bar */
        .navbar {
            width: 94%;
            max-width: 1380px;
            margin: 16px auto 8px auto;
            border-radius: 18px;
        }
        .navbar .nav-flex {
            width: 100%;
            max-width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }
        .navbar .nav-links {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            margin: 0;
            padding: 4px;
            background: rgba(241, 245, 249, 0.75);
            border-radius: 14px;
        }
        .navbar .nav-links li a {
            padding: 8px 14px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.9rem;
            transition: all 0.15s ease;
        }

        /* Separated User Account & Sign Out area on the right */
        .nav-account {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .nav-role-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 999px;
            background: rgba(37, 99, 235, 0.1);
            color: #1d4ed8;
            font-size: 0.82rem;
            font-weight: 700;
        }
        .nav-account .btn-logout {
            padding: 8px 14px;
            border-radius: 10px;
            background: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            font-weight: 600;
            font-size: 0.85rem;
            cursor: pointer;
            transition: background 0.15s ease;
        }
        .nav-account .btn-logout:hover {
            background: #fecaca;
        }

        /* Fill space cleanly on tables & cards */
        .table-wrap table {
            width: 100%;
        }

        <?php if ($isGuestPage): ?>
        /* Larger, high-visibility top brand logo on Home, Login & Register */
        body.guest-auth-page .navbar .nav-flex {
            justify-content: center;
            padding-top: 6px;
            padding-bottom: 6px;
        }
        body.guest-auth-page .navbar .brand {
            gap: 14px;
            font-size: 1.55rem;
            font-weight: 800;
            letter-spacing: -0.02em;
        }
        body.guest-auth-page .navbar .brand-mark {
            width: 48px;
            height: 48px;
            font-size: 1.25rem;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 20px rgba(37, 99, 235, 0.28);
        }
        .bg-st-watermark {
            position: fixed;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            pointer-events: none;
            z-index: 0;
            overflow: hidden;
            user-select: none;
        }
        .bg-st-watermark span {
            font-size: clamp(220px, 38vw, 460px);
            font-weight: 800;
            letter-spacing: -0.06em;
            color: rgba(37, 99, 235, 0.065);
            border: 14px solid rgba(37, 99, 235, 0.055);
            border-radius: 72px;
            padding: 18px 54px;
            line-height: 1;
            transform: rotate(-8deg);
        }
        body.guest-auth-page main.container {
            position: relative;
            z-index: 1;
        }
        <?php endif; ?>
    </style>
</head>
<body class="<?= $isGuestPage ? 'guest-auth-page' : '' ?>">
<div class="liquid-bg" aria-hidden="true"></div>
<?php if ($isGuestPage): ?>
    <div class="bg-st-watermark" aria-hidden="true"><span>ST</span></div>
<?php endif; ?>
<nav class="navbar">
    <div class="container nav-flex">
        <a href="<?= e(url($navRole !== null ? 'pages/dashboard.php' : 'index.php')) ?>" class="brand" aria-label="Stattrack home">
            <span class="brand-mark">ST</span>
            <span>Stattrack</span>
        </a>

        <?php if ($navRole !== null): ?>
            <ul class="nav-links">
                <li><a class="<?= str_contains($requestPath, '/pages/dashboard.php') ? 'active' : '' ?>" href="<?= e(url('pages/dashboard.php')) ?>">Dashboard</a></li>
                <?php if ($navRole === 'instructor'): ?>
                    <li><a class="<?= str_contains($requestPath, '/pages/assessments/') ? 'active' : '' ?>" href="<?= e(url('pages/assessments/index.php')) ?>">Quizzes &amp; Exams</a></li>
                    <li><a class="<?= str_contains($requestPath, '/pages/calendar.php') ? 'active' : '' ?>" href="<?= e(url('pages/calendar.php')) ?>">Calendar</a></li>
                    <li><a class="<?= (str_contains($requestPath, '/pages/scores/') && !str_contains($requestPath, 'final_grades.php')) ? 'active' : '' ?>" href="<?= e(url('pages/scores/index.php')) ?>">Scores &amp; Results</a></li>
                    <li><a class="<?= str_contains($requestPath, 'final_grades.php') ? 'active' : '' ?>" href="<?= e(url('pages/scores/final_grades.php')) ?>">Final Grades</a></li>
                <?php else: ?>
                    <li><a class="<?= str_contains($requestPath, '/pages/calendar.php') ? 'active' : '' ?>" href="<?= e(url('pages/calendar.php')) ?>">Calendar</a></li>
                    <li><a class="<?= (str_contains($requestPath, '/pages/scores/') && !str_contains($requestPath, 'final_grades.php')) ? 'active' : '' ?>" href="<?= e(url('pages/scores/index.php')) ?>">My Scores</a></li>
                    <li><a class="<?= str_contains($requestPath, 'final_grades.php') ? 'active' : '' ?>" href="<?= e(url('pages/scores/final_grades.php')) ?>">My Final Grade</a></li>
                <?php endif; ?>
            </ul>

            <div class="nav-account">
                <span class="nav-role-pill">
                    <?= e(ucfirst($navRole)) ?> &bull; <?= e($_SESSION['username'] ?? '') ?>
                </span>
                <form method="POST" action="<?= e(url('pages/logout.php')) ?>" class="inline-form" style="margin:0;">
                    <?= csrfField() ?>
                    <button type="submit" class="btn-logout">Sign Out</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</nav>
<main class="container">
    <?php if ($flash !== null): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>