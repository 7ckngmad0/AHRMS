<?php
require_once 'includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}
check_csrf();

if (is_logged_in()) {
    audit($conn, 'LOGOUT', 'users', $_SESSION['user_id']);
}

$_SESSION = [];
$params = session_get_cookie_params();
setcookie(session_name(), '', time() - 3600, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
session_destroy();

session_start();
set_flash('success', 'You have been logged out.');
redirect('login.php');
