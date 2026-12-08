<?php
/**
 * pages/verify_email.php - confirms an instructor's email address via token link.
 */
require_once __DIR__ . '/../includes/auth.php';

$token   = getValue('token');
$status  = 'error';
$message = 'Invalid or expired email verification link.';

if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
    try {
        $pdo  = getDBConnection();
        $stmt = $pdo->prepare("SELECT user_id, username, email, approval_status FROM users
                               WHERE verification_token = ? AND email_verified = 0");
        $stmt->execute([$token]);
        $user = $stmt->fetch();

        if ($user) {
            $upd = $pdo->prepare("UPDATE users SET email_verified = 1, verification_token = NULL WHERE user_id = ?");
            $upd->execute([(int)$user['user_id']]);
            logActivity('email_verified', 'username=' . $user['username']);
            $status = 'success';
            if ($user['approval_status'] === 'approved') {
                $message = 'Your email address is confirmed and your instructor account is approved. You may now sign in.';
            } else {
                $message = 'Your email address (' . $user['email'] . ') is now confirmed! Your instructor account is queued for manual approval by an existing instructor.';
            }
        }
    } catch (PDOException $e) {
        logSystemError('Verify email error: ' . $e->getMessage());
        $message = 'We could not verify your email right now. Please try again later.';
    }
}

$pageTitle = 'Email Verification';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="form-card">
    <h2>Instructor Email Confirmation</h2>
    <div class="alert alert-<?= e($status) ?>"><?= e($message) ?></div>
    <p class="center">
        <a href="<?= e(url('pages/login.php?portal=instructor')) ?>" class="btn btn-primary">Go to Instructor Sign In</a>
    </p>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
