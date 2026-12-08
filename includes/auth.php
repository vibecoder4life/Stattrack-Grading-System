<?php
/**
 * includes/auth.php
 * Include this FIRST on every page. It loads the configuration, helper
 * functions and database connection, starts a hardened session, and provides
 * the login and role checks.
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../config/database.php';

registerErrorHandlers();

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');   // reject session IDs the server did not create
    ini_set('session.use_only_cookies', '1');  // never accept the session ID from the URL
    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    session_set_cookie_params([
        'lifetime' => 0,                       // ends when the browser closes
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,                    // JavaScript cannot read the cookie
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Is someone signed in? */
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['role']);
}

/** Protected pages call this: guests are sent to the login page. */
function requireLogin(): void
{
    if (!isLoggedIn()) {
        setFlash('error', 'Please sign in to continue.');
        redirect('pages/login.php');
    }
}

/** Role-restricted pages call this: other roles are sent back to the dashboard. */
function requireRole(string $role): void
{
    requireLogin();
    if ($_SESSION['role'] !== $role) {
        logActivity('access_denied', 'tried to open ' . ($_SERVER['REQUEST_URI'] ?? ''));
        setFlash('error', 'Access denied: you do not have permission to open that page.');
        redirect('pages/dashboard.php');
    }
}

/** Login and register pages call this: signed-in users go to the dashboard. */
function redirectIfLoggedIn(): void
{
    if (isLoggedIn()) {
        redirect('pages/dashboard.php');
    }
}
