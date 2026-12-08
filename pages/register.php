<?php
/**
 * pages/register.php - account registration.
 * Students register freely.
 * Instructor accounts require INSTRUCTOR_ACCESS_CODE, send a confirmation email link,
 * and enter 'pending' status until manually confirmed by an approved instructor.
 */
require_once __DIR__ . '/../includes/auth.php';
redirectIfLoggedIn();

$errors = [];
$form   = ['role' => 'student', 'full_name' => '', 'username' => '', 'email' => ''];
$verificationNoticeUrl = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['role']      = postValue('role');
    $form['full_name'] = postValue('full_name');
    $form['username']  = postValue('username');
    $form['email']     = postValue('email');
    $password          = postValue('password', false);
    $confirm           = postValue('confirm_password', false);
    $accessCode        = postValue('access_code');

    if (!csrfIsValid()) {
        $errors['form'] = 'Your form session expired. Please try again.';
    }

    if (!in_array($form['role'], ['student', 'instructor'], true)) {
        $errors['role'] = 'Choose a valid account type.';
    } elseif ($form['role'] === 'instructor' && !hash_equals(INSTRUCTOR_ACCESS_CODE, $accessCode)) {
        $errors['access_code'] = 'The instructor access code is incorrect.';
    }

    if ($form['full_name'] === '') {
        $errors['full_name'] = 'Full name is required.';
    } elseif (mb_strlen($form['full_name']) > 100) {
        $errors['full_name'] = 'Full name must be 100 characters or fewer.';
    } elseif (!preg_match('/^[\p{L} .,\'-]+$/u', $form['full_name'])) {
        $errors['full_name'] = 'Full name may contain letters, spaces and . , \' - only.';
    }

    if (!preg_match('/^[A-Za-z0-9_]{4,50}$/', $form['username'])) {
        $errors['username'] = 'Username must be 4-50 characters: letters, numbers and underscore only.';
    }

    if ($form['email'] === '' || mb_strlen($form['email']) > 100 || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address (100 characters or fewer).';
    }

    if (strlen($password) < 8 || strlen($password) > 72
        || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors['password'] = 'Password must be 8-72 characters and contain at least one letter and one number.';
    } elseif ($password !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        try {
            $pdo   = getDBConnection();
            $check = $pdo->prepare("SELECT username, email FROM users WHERE username = ? OR email = ?");
            $check->execute([$form['username'], $form['email']]);
            $existing = $check->fetch();

            if ($existing) {
                if (strcasecmp($existing['username'], $form['username']) === 0) {
                    $errors['username'] = 'That username is already taken.';
                } else {
                    $errors['email'] = 'That email is already registered.';
                }
            } else {
                $isInstructor    = ($form['role'] === 'instructor');
                $emailVerified   = $isInstructor ? 0 : 1;
                $token           = $isInstructor ? bin2hex(random_bytes(32)) : null;
                $approvalStatus  = $isInstructor ? 'pending' : 'approved';

                $insert = $pdo->prepare("INSERT INTO users
                    (full_name, username, email, password_hash, role, email_verified, verification_token, approval_status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $insert->execute([
                    $form['full_name'], $form['username'], $form['email'],
                    password_hash($password, PASSWORD_DEFAULT), $form['role'],
                    $emailVerified, $token, $approvalStatus,
                ]);
                logActivity('register', 'new ' . $form['role'] . ' account: ' . $form['username']);

                if ($isInstructor) {
                    $mailInfo = sendInstructorVerificationEmail($form['email'], $form['full_name'], $token);
                    $verificationNoticeUrl = $mailInfo['url'];
                } else {
                    setFlash('success', 'Registration successful! Please sign in.');
                    redirect('pages/login.php?portal=student');
                }
            }
        } catch (PDOException $e) {
            logSystemError('Registration error: ' . $e->getMessage());
            $errors['form'] = ($e->getCode() === '23000')
                ? 'That username or email is already registered.'
                : 'We could not create your account right now. Please try again later.';
        }
    }
}

$pageTitle = 'Register';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="form-card">
    <h2>Create Stattrack Account</h2>

    <?php if ($verificationNoticeUrl !== ''): ?>
        <div class="alert alert-success">
            <strong>Instructor Registration Submitted!</strong>
            <p style="margin-top:8px;">
                1. A confirmation link has been sent to <strong><?= e($form['email']) ?></strong>.<br>
                2. After confirming your email, an existing approved instructor will manually approve your account before sign-in.
            </p>
            <p style="margin-top:8px; font-size:0.84rem;">
                <em>Local XAMPP / Testing shortcut:</em> If local SMTP mail is not configured on this machine, click here to confirm your email now:<br>
                <a href="<?= e($verificationNoticeUrl) ?>">Confirm Email Address Now</a>
            </p>
        </div>
        <p class="center"><a href="<?= e(url('pages/login.php?portal=instructor')) ?>" class="btn btn-primary">Go to Instructor Sign In</a></p>
    <?php else: ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <strong>Please fix the following:</strong>
                <ul>
                    <?php foreach ($errors as $message): ?><li><?= e($message) ?></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <?= csrfField() ?>

            <label for="role">Account type</label>
            <select id="role" name="role" onchange="toggleInstructorCode()">
                <option value="student" <?= $form['role'] === 'student' ? 'selected' : '' ?>>Student</option>
                <option value="instructor" <?= $form['role'] === 'instructor' ? 'selected' : '' ?>>Instructor</option>
            </select>

            <div id="instructor-code-wrap" style="<?= $form['role'] === 'instructor' ? '' : 'display:none;' ?>">
                <label for="access_code">Instructor access code <small class="muted">(required for instructors)</small></label>
                <input type="password" id="access_code" name="access_code" autocomplete="off">
                <small class="muted">Requires email confirmation and manual instructor approval after registration.</small>
                <?php if (isset($errors['access_code'])): ?><span class="field-error"><?= e($errors['access_code']) ?></span><?php endif; ?>
            </div>

            <label for="full_name">Full name</label>
            <input type="text" id="full_name" name="full_name" maxlength="100" value="<?= e($form['full_name']) ?>" required>
            <?php if (isset($errors['full_name'])): ?><span class="field-error"><?= e($errors['full_name']) ?></span><?php endif; ?>

            <label for="username">Username</label>
            <input type="text" id="username" name="username" maxlength="50" value="<?= e($form['username']) ?>" required>
            <?php if (isset($errors['username'])): ?><span class="field-error"><?= e($errors['username']) ?></span><?php endif; ?>

            <label for="email">Email address</label>
            <input type="email" id="email" name="email" maxlength="100" value="<?= e($form['email']) ?>" required>
            <?php if (isset($errors['email'])): ?><span class="field-error"><?= e($errors['email']) ?></span><?php endif; ?>

            <label for="password">Password <small class="muted">(8+ characters, letters and numbers)</small></label>
            <input type="password" id="password" name="password" required>
            <?php if (isset($errors['password'])): ?><span class="field-error"><?= e($errors['password']) ?></span><?php endif; ?>

            <label for="confirm_password">Confirm password</label>
            <input type="password" id="confirm_password" name="confirm_password" required>
            <?php if (isset($errors['confirm_password'])): ?><span class="field-error"><?= e($errors['confirm_password']) ?></span><?php endif; ?>

            <button type="submit" class="btn btn-primary">Register Account</button>
        </form>
        <p class="muted center">Already registered? <a href="<?= e(url('pages/login.php')) ?>">Sign in</a>.</p>
    <?php endif; ?>
</div>
<script>
function toggleInstructorCode() {
    var role = document.getElementById('role').value;
    document.getElementById('instructor-code-wrap').style.display = (role === 'instructor') ? 'block' : 'none';
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
