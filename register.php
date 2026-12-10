<?php
require_once 'includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

// Only these roles can be requested on the public form. Admin and Reviewer
// accounts are assigned by an administrator from the User accounts page.
$allowed_roles = ['POLICE_OFFICER' => 'Police Officer', 'SHELTER_STAFF' => 'Shelter Staff'];

$errors = [];
$form = ['full_name' => '', 'email' => '', 'organization_name' => '', 'role' => 'SHELTER_STAFF'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    foreach ($form as $key => $default) {
        $form[$key] = trim($_POST[$key] ?? '');
    }
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($form['full_name'] === '' || mb_strlen($form['full_name']) > 100) {
        $errors['full_name'] = 'Enter your full name (up to 100 characters).';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || strlen($form['email']) > 100) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($form['organization_name'] === '' || mb_strlen($form['organization_name']) > 100) {
        $errors['organization_name'] = 'Enter your police station or shelter.';
    }
    if (!isset($allowed_roles[$form['role']])) {
        $errors['role'] = 'Choose a role.';
    }
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors['password'] = 'Use at least 8 characters with at least one letter and one number.';
    }
    if ($password !== $confirm) {
        $errors['confirm_password'] = 'The passwords do not match.';
    }

    if (!isset($errors['email'])) {
        $exists = db_select_one($conn, 'SELECT user_id FROM users WHERE email = ?', 's', [$form['email']]);
        if ($exists) {
            $errors['email'] = 'This email is already registered.';
        }
    }

    if (!$errors) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        // is_active = 0: the account cannot log in until an admin activates it.
        db_execute(
            $conn,
            'INSERT INTO users (role, organization_name, full_name, email, password_hash, is_active)
             VALUES (?, ?, ?, ?, ?, 0)',
            'sssss',
            [$form['role'], $form['organization_name'], $form['full_name'], $form['email'], $hash]
        );
        $new_id = $conn->insert_id;
        audit($conn, 'REGISTER', 'users', $new_id, ['role' => $form['role']]);

        set_flash('success', 'Your account was created. You can log in once an administrator activates it.');
        redirect('login.php');
    }
}

// Prints the "is-invalid" class and the error message for a field.
function field_error($errors, $field)
{
    return isset($errors[$field]) ? '<div class="invalid-feedback d-block">' . e($errors[$field]) . '</div>' : '';
}
function invalid($errors, $field)
{
    return isset($errors[$field]) ? ' is-invalid' : '';
}

$page_title = 'Register';
$page_scripts = ['register.js'];
require 'includes/header.php';
?>
<div class="auth-box wide">
    <div class="text-center mb-4">
        <h1 class="mb-1">AHRMS</h1>
        <p class="text-muted mb-0">Animal Harassment Records Management System</p>
    </div>
    <div class="card">
        <div class="card-body p-4">
            <h2 class="mb-1">Create an account</h2>
            <p class="text-muted small">For police and animal shelter staff. An administrator will check and
                activate your account before you can log in.</p>
            <form method="post" action="register.php" id="registerForm" novalidate>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="full_name" class="form-label">Full name</label>
                    <input type="text" class="form-control<?= invalid($errors, 'full_name') ?>" id="full_name"
                           name="full_name" maxlength="100" value="<?= e($form['full_name']) ?>" required>
                    <?= field_error($errors, 'full_name') ?>
                </div>
                <div class="mb-3">
                    <label for="email" class="form-label">Work email</label>
                    <input type="email" class="form-control<?= invalid($errors, 'email') ?>" id="email" name="email"
                           maxlength="100" value="<?= e($form['email']) ?>" required autocomplete="username">
                    <div id="emailStatus" class="form-text"></div>
                    <?= field_error($errors, 'email') ?>
                </div>
                <div class="row">
                    <div class="col-sm-6 mb-3">
                        <label for="role" class="form-label">Role</label>
                        <select class="form-select<?= invalid($errors, 'role') ?>" id="role" name="role">
                            <?php foreach ($allowed_roles as $value => $label): ?>
                                <option value="<?= e($value) ?>" <?= $form['role'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= field_error($errors, 'role') ?>
                    </div>
                    <div class="col-sm-6 mb-3">
                        <label for="organization_name" class="form-label">Station or shelter</label>
                        <input type="text" class="form-control<?= invalid($errors, 'organization_name') ?>"
                               id="organization_name" name="organization_name" maxlength="100"
                               value="<?= e($form['organization_name']) ?>" placeholder="e.g. Pasig Animal Welfare Center" required>
                        <?= field_error($errors, 'organization_name') ?>
                    </div>
                </div>
                <div class="row">
                    <div class="col-sm-6 mb-3">
                        <label for="password" class="form-label">Password</label>
                        <input type="password" class="form-control<?= invalid($errors, 'password') ?>" id="password"
                               name="password" required autocomplete="new-password" aria-describedby="passwordHelp">
                        <div id="passwordHelp" class="form-text">At least 8 characters, with a letter and a number.</div>
                        <?= field_error($errors, 'password') ?>
                    </div>
                    <div class="col-sm-6 mb-3">
                        <label for="confirm_password" class="form-label">Confirm password</label>
                        <input type="password" class="form-control<?= invalid($errors, 'confirm_password') ?>"
                               id="confirm_password" name="confirm_password" required autocomplete="new-password">
                        <?= field_error($errors, 'confirm_password') ?>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary w-100">Register</button>
            </form>
        </div>
    </div>
    <p class="text-center mt-3 small">Already have an account? <a href="login.php">Log in</a>.</p>
</div>
<?php require 'includes/footer.php'; ?>
