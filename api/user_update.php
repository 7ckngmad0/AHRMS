<?php
// Admin only: change a user's role or activate/deactivate the account.
require_once '../includes/auth.php';
require_role('ADMIN', true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'POST only.'], 405);
}
check_csrf(true);

$id = (int) ($_POST['id'] ?? 0);
$field = $_POST['field'] ?? '';
$value = $_POST['value'] ?? '';

if ($id === $_SESSION['user_id']) {
    json_response(['ok' => false, 'error' => 'You cannot change your own role or status.'], 400);
}
$user = db_select_one($conn, 'SELECT user_id, role, is_active FROM users WHERE user_id = ?', 'i', [$id]);
if (!$user) {
    json_response(['ok' => false, 'error' => 'User not found.'], 404);
}

if ($field === 'is_active') {
    $active = $value === '1' ? 1 : 0;
    db_execute($conn, 'UPDATE users SET is_active = ?, updated_at = NOW() WHERE user_id = ?', 'ii', [$active, $id]);
    audit($conn, 'UPDATE', 'users', $id, ['is_active' => (bool) $active]);
    json_response(['ok' => true]);
}

if ($field === 'role') {
    if (!isset(ROLE_LABELS[$value])) {
        json_response(['ok' => false, 'error' => 'Unknown role.'], 422);
    }
    db_execute($conn, 'UPDATE users SET role = ?, updated_at = NOW() WHERE user_id = ?', 'si', [$value, $id]);
    audit($conn, 'UPDATE', 'users', $id, ['role_from' => $user['role'], 'role_to' => $value]);
    json_response(['ok' => true]);
}

json_response(['ok' => false, 'error' => 'Unknown field.'], 400);
