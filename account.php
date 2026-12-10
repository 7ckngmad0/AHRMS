<?php
require_once 'includes/auth.php';
require_login();

$user_id = $_SESSION['user_id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $name = trim($_POST['full_name'] ?? '');
        $org = trim($_POST['organization_name'] ?? '');
        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = 'Enter your full name (up to 100 characters).';
        }
        if (mb_strlen($org) > 100) {
            $errors[] = 'Organization name is too long.';
        }
        if (!$errors) {
            db_execute(
                $conn,
                'UPDATE users SET full_name = ?, organization_name = ?, updated_at = NOW() WHERE user_id = ?',
                'ssi',
                [$name, $org === '' ? null : $org, $user_id]
            );
            $_SESSION['full_name'] = $name;
            $_SESSION['organization_name'] = $org === '' ? null : $org;
            audit($conn, 'UPDATE', 'users', $user_id, ['fields' => ['full_name', 'organization_name']]);
            set_flash('success', 'Your details were updated.');
            redirect('account.php');
        }
    } elseif ($action === 'password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $row = db_select_one($conn, 'SELECT password_hash FROM users WHERE user_id = ?', 'i', [$user_id]);

        if (!password_verify($current, $row['password_hash'])) {
            $errors[] = 'Your current password is incorrect.';
        } elseif (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/[0-9]/', $new)) {
            $errors[] = 'The new password needs at least 8 characters with a letter and a number.';
        } elseif ($new !== $confirm) {
            $errors[] = 'The new passwords do not match.';
        } else {
            db_execute(
                $conn,
                'UPDATE users SET password_hash = ?, updated_at = NOW() WHERE user_id = ?',
                'si',
                [password_hash($new, PASSWORD_DEFAULT), $user_id]
            );
            session_regenerate_id(true);
            audit($conn, 'UPDATE', 'users', $user_id, ['fields' => ['password']]);
            set_flash('success', 'Your password was changed.');
            redirect('account.php');
        }
    }
}

$me = db_select_one(
    $conn,
    'SELECT full_name, email, role, organization_name, created_at, last_login_at FROM users WHERE user_id = ?',
    'i',
    [$user_id]
);

$page_title = 'My account';
require 'includes/header.php';
?>
<h1 class="mb-3">My account</h1>
<?php foreach ($errors as $error): ?>
    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
<?php endforeach; ?>
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">Profile</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="profile">
                    <div class="mb-3">
                        <label class="form-label" for="email">Email</label>
                        <input class="form-control" id="email" value="<?= e($me['email']) ?>" disabled>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="role">Role</label>
                        <input class="form-control" id="role" value="<?= e(role_label($me['role'])) ?>" disabled>
                        <div class="form-text">Only an administrator can change your role.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="full_name">Full name</label>
                        <input class="form-control" id="full_name" name="full_name" maxlength="100"
                               value="<?= e($me['full_name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="organization_name">Station or shelter</label>
                        <input class="form-control" id="organization_name" name="organization_name" maxlength="100"
                               value="<?= e($me['organization_name']) ?>">
                    </div>
                    <button class="btn btn-primary">Save changes</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">Change password</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="password">
                    <div class="mb-3">
                        <label class="form-label" for="current_password">Current password</label>
                        <input type="password" class="form-control" id="current_password" name="current_password"
                               required autocomplete="current-password">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="new_password">New password</label>
                        <input type="password" class="form-control" id="new_password" name="new_password"
                               required autocomplete="new-password">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="confirm_password">Confirm new password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                               required autocomplete="new-password">
                    </div>
                    <button class="btn btn-primary">Change password</button>
                </form>
            </div>
        </div>
        <p class="small text-muted mt-3">
            Account created <?= e(format_date($me['created_at'])) ?>.
            Last login <?= e(format_date($me['last_login_at'], true)) ?>.
        </p>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
