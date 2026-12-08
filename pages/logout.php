<?php
/**
 * pages/logout.php - ends the session. Sign Out is a POST form with a CSRF
 * token, so another website cannot sign a user out by loading this URL.
 */
require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfIsValid()) {
    // Opened by link or with a bad token: do nothing and go back.
    redirect(isLoggedIn() ? 'pages/dashboard.php' : 'index.php');
}

logActivity('logout');

$_SESSION = [];                                   // clear session data
if (ini_get('session.use_cookies')) {             // expire the session cookie
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $p['path'],
        'domain'   => $p['domain'],
        'secure'   => $p['secure'],
        'httponly' => $p['httponly'],
        'samesite' => 'Lax',
    ]);
}
session_destroy();                                // destroy session on the server

session_start();                                  // new session only to carry the message
setFlash('success', 'You have been signed out.');
redirect('pages/login.php');
