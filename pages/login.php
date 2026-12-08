<?php
/**
 * pages/login.php - separate sign-in for instructors and students.
 * Enforces instructor email confirmation and manual approval before sign-in.
 */
require_once __DIR__ . '/../includes/auth.php';
redirectIfLoggedIn();

$portal   = (getValue('portal') === 'instructor') ? 'instructor' : 'student';
$username = cleanInput($_COOKIE['stattrack_user'] ?? '');
$remember = ($username !== '');
$errors   = [];
$unverifiedEmail = '';
$resendLinkUrl   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action   = postValue('action') ?: 'login';
    $portal   = (postValue('portal') === 'instructor') ? 'instructor' : 'student';
    $username = postValue('username');

    if (!csrfIsValid()) {
        $errors[] = 'Your form session expired. Please try again.';
    } elseif ($action === 'resend_verification' && $username !== '') {
        try {
            $pdo  = getDBConnection();
            $stmt = $pdo->prepare("SELECT user_id, full_name, email, email_verified, verification_token
                                   FROM users WHERE username = ? AND role = 'instructor'");
            $stmt->execute([$username]);
            $inst = $stmt->fetch();
            if ($inst && (int)$inst['email_verified'] === 0) {
                $token = $inst['verification_token'] ?: bin2hex(random_bytes(32));
                if (empty($inst['verification_token'])) {
                    $pdo->prepare("UPDATE users SET verification_token = ? WHERE user_id = ?")
                        ->execute([$token, (int)$inst['user_id']]);
                }
                $mailInfo = sendInstructorVerificationEmail($inst['email'], $inst['full_name'], $token);
                $resendLinkUrl = $mailInfo['url'];
                setFlash('success', 'Verification email resent to ' . $inst['email'] . '.');
            }
        } catch (PDOException $e) {
            logSystemError('Resend verification error: ' . $e->getMessage());
            $errors[] = 'Could not resend verification email right now.';
        }
    } else {
        $password = postValue('password', false);
        $remember = isset($_POST['remember']);

        if ($username === '' || $password === '') {
            $errors[] = 'Both username and password are required.';
        } else {
            try {
                $pdo  = getDBConnection();
                $stmt = $pdo->prepare("SELECT user_id, full_name, username, email, password_hash, role, email_verified, approval_status
                                       FROM users WHERE username = ? AND role = ?");
                $stmt->execute([$username, $portal]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password_hash'])) {
                    if ($user['role'] === 'instructor') {
                        if ((int)$user['email_verified'] !== 1) {
                            $unverifiedEmail = $user['email'];
                            $errors[] = 'Please confirm your email address (' . $user['email'] . ') via the verification link before signing in.';
                        } elseif ($user['approval_status'] === 'pending') {
                            $errors[] = 'Your email is verified, but your instructor account is still awaiting manual confirmation by an existing instructor.';
                        } elseif ($user['approval_status'] === 'rejected') {
                            $errors[] = 'Your instructor registration request was rejected. Contact the department administrator.';
                        }
                    }

                    if (empty($errors)) {
                        session_regenerate_id(true);
                        unset($_SESSION['csrf_token']);
                        $_SESSION['user_id']   = (int)$user['user_id'];
                        $_SESSION['username']  = $user['username'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['role']      = $user['role'];

                        $cookieOptions = ['path' => BASE_URL . '/', 'httponly' => true, 'samesite' => 'Lax'];
                        if ($remember) {
                            setcookie('stattrack_user', $user['username'], $cookieOptions + ['expires' => time() + 86400 * 30]);
                        } else {
                            setcookie('stattrack_user', '', $cookieOptions + ['expires' => time() - 3600]);
                        }

                        logActivity('login', 'portal=' . $portal);
                        redirect('pages/dashboard.php');
                    }
                } else {
                    logActivity('login_failed', 'username=' . $username . ' portal=' . $portal);
                    $errors[] = 'Invalid username or password for the ' . ucfirst($portal) . ' portal.';
                }
            } catch (PDOException $e) {
                logSystemError('Login error: ' . $e->getMessage());
                $errors[] = 'Unable to sign in right now. Please try again later.';
            }
        }
    }
}

$pageTitle = ucfirst($portal) . ' Sign In';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="form-card">
    <div class="tab-switch">
        <a href="?portal=student" class="<?= $portal === 'student' ? 'active' : '' ?>">Student Login</a>
        <a href="?portal=instructor" class="<?= $portal === 'instructor' ? 'active' : '' ?>">Instructor Login</a>
    </div>
    <h2><?= e(ucfirst($portal)) ?> Sign In</h2>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <?php foreach ($errors as $err): ?><p><?= e($err) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($resendLinkUrl !== ''): ?>
        <div class="alert alert-success">
            Local verification link: <a href="<?= e($resendLinkUrl) ?>">Confirm Email Address Now</a>
        </div>
    <?php endif; ?>

    <?php if ($unverifiedEmail !== ''): ?>
        <form method="POST" style="margin-bottom:14px;">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="resend_verification">
            <input type="hidden" name="portal" value="instructor">
            <input type="hidden" name="username" value="<?= e($username) ?>">
            <button type="submit" class="btn btn-secondary btn-sm">Resend Confirmation Email</button>
        </form>
    <?php endif; ?>

    <form method="POST" novalidate>
        <?= csrfField() ?>
        <input type="hidden" name="action" value="login">
        <input type="hidden" name="portal" value="<?= e($portal) ?>">

        <label for="username">Username</label>
        <input type="text" id="username" name="username" maxlength="50" value="<?= e($username) ?>" required>

        <label for="password">Password</label>
        <input type="password" id="password" name="password" required>

        <label class="checkbox-inline">
            <input type="checkbox" name="remember" <?= $remember ? 'checked' : '' ?>> Remember my username
        </label>

        <button type="submit" class="btn btn-primary">Sign In as <?= e(ucfirst($portal)) ?></button>
    </form>
    <p class="muted center">No account yet? <a href="<?= e(url('pages/register.php')) ?>">Register here</a>.</p>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
