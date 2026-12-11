<?php
require_once 'includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
$email = '';

$attempts = $_SESSION['login_attempts'] ?? 0;
$locked_until = $_SESSION['login_locked_until'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (time() < $locked_until) {
        $error = 'Too many failed attempts. Please wait a minute and try again.';
    } elseif ($email === '' || $password === '') {
        $error = 'Enter your email and password.';
    } else {
        $user = db_select_one(
            $conn,
            'SELECT user_id, full_name, role, organization_name, password_hash, is_active
             FROM users WHERE email = ?',
            's',
            [$email]
        );

        if ($user && password_verify($password, $user['password_hash'])) {
            if (!$user['is_active']) {
                $error = 'Your account is not active yet. An administrator has to approve it first.';
            } else {
                // New session ID after login to prevent session fixation.
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['user_id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['organization_name'] = $user['organization_name'];
                $_SESSION['last_activity'] = time();
                unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);

                db_execute($conn, 'UPDATE users SET last_login_at = NOW() WHERE user_id = ?', 'i', [$user['user_id']]);
                audit($conn, 'LOGIN', 'users', $user['user_id'], ['result' => 'success']);

                redirect('dashboard.php');
            }
        } else {
            // Same message whether the email exists or not.
            $error = 'Incorrect email or password.';
            $_SESSION['login_attempts'] = $attempts + 1;
            if ($_SESSION['login_attempts'] >= 5) {
                $_SESSION['login_locked_until'] = time() + 60;
                $_SESSION['login_attempts'] = 0;
            }
            audit($conn, 'LOGIN', 'users', $user['user_id'] ?? null, ['result' => 'failed']);
        }
    }
}

$page_title = 'Log in';
require 'includes/header.php';
?>
<div class="auth-box">
    <div class="text-center mb-4">
        <h1 class="mb-1">AHRMS</h1>
        <p class="text-muted mb-0">Animal Harassment Records Management System</p>
    </div>
    <div class="card">
        <div class="card-body p-4">
            <h2 class="mb-3">Log in</h2>
            <?php if ($error): ?>
                <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
            <?php endif; ?>
            <form method="post" action="login.php" novalidate>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" class="form-control" id="email" name="email"
                           value="<?= e($email) ?>" required autocomplete="username" autofocus>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <input type="password" class="form-control" id="password" name="password"
                           required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-primary w-100">Log in</button>
            </form>
        </div>
    </div>
    <p class="text-center mt-3 small">
        No account yet? <a href="register.php">Register here</a>.
        New accounts need to be approved by an administrator.
        <br>Prefer the new single-page screen? <a href="ahrms-1.html">Open the new interface</a>.
    </p>
</div>
<?php require 'includes/footer.php'; ?>
