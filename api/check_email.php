<?php
// Used by register.js to tell the user if an email is already registered.
require_once '../includes/auth.php';

$email = trim($_GET['email'] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_response(['ok' => true, 'taken' => false]);
}
$row = db_select_one($conn, 'SELECT user_id FROM users WHERE email = ?', 's', [$email]);
json_response(['ok' => true, 'taken' => $row !== null]);
