<?php
require_once 'includes/auth.php';
require_role('ADMIN');

$filter = $_GET['status'] ?? '';
$where = '1=1';
if ($filter === 'pending') {
    $where = 'is_active = 0 AND last_login_at IS NULL';
} elseif ($filter === 'active') {
    $where = 'is_active = 1';
} elseif ($filter === 'inactive') {
    $where = 'is_active = 0';
}

$users = db_select(
    $conn,
    "SELECT user_id, full_name, email, role, organization_name, is_active, created_at, last_login_at
     FROM users WHERE $where ORDER BY is_active, created_at DESC"
);

$page_title = 'User accounts';
$active = 'users';
$page_scripts = ['users.js'];
require 'includes/header.php';
?>
<h1 class="mb-2">User accounts</h1>
<p class="text-muted">New accounts from the registration page start as inactive. Check the person's details,
    set the right role and switch the account to active. Accounts are deactivated instead of deleted so the
    audit log keeps its history.</p>

<div id="messages"></div>

<div class="btn-group mb-3" role="group" aria-label="Filter accounts">
    <?php foreach (['' => 'All', 'pending' => 'Waiting for activation', 'active' => 'Active', 'inactive' => 'Inactive'] as $value => $label): ?>
        <a href="users.php<?= $value ? '?status=' . $value : '' ?>"
           class="btn btn-sm <?= $filter === $value ? 'btn-secondary' : 'btn-outline-secondary' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Name</th><th>Email</th><th>Organization</th><th>Role</th><th>Active</th><th>Registered</th><th>Last login</th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <?php $is_me = (int) $u['user_id'] === $_SESSION['user_id']; ?>
                <tr>
                    <td><?= e($u['full_name']) ?><?= $is_me ? ' <span class="text-muted small">(you)</span>' : '' ?></td>
                    <td class="small"><?= e($u['email']) ?></td>
                    <td class="small"><?= e($u['organization_name'] ?? '-') ?></td>
                    <td>
                        <label class="visually-hidden" for="role<?= (int) $u['user_id'] ?>">Role of <?= e($u['full_name']) ?></label>
                        <select id="role<?= (int) $u['user_id'] ?>" class="form-select form-select-sm js-role"
                                data-user-id="<?= (int) $u['user_id'] ?>" <?= $is_me ? 'disabled' : '' ?>>
                            <?php foreach (ROLE_LABELS as $value => $label): ?>
                                <option value="<?= e($value) ?>" <?= $u['role'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td>
                        <div class="form-check form-switch">
                            <input class="form-check-input js-active" type="checkbox" role="switch"
                                   id="active<?= (int) $u['user_id'] ?>" data-user-id="<?= (int) $u['user_id'] ?>"
                                   <?= $u['is_active'] ? 'checked' : '' ?> <?= $is_me ? 'disabled' : '' ?>>
                            <label class="form-check-label small" for="active<?= (int) $u['user_id'] ?>">
                                <?= $u['is_active'] ? 'Active' : 'Inactive' ?>
                            </label>
                        </div>
                    </td>
                    <td class="small"><?= e(format_date($u['created_at'])) ?></td>
                    <td class="small"><?= e($u['last_login_at'] ? format_date($u['last_login_at'], true) : 'Never') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$users): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No accounts in this list.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
