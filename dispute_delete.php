<?php
// Withdraw (delete) your own dispute while it is still "Submitted".
require_once 'includes/auth.php';
require_role(['POLICE_OFFICER', 'SHELTER_STAFF']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('disputes.php');
}
check_csrf();

$id = (int) ($_POST['id'] ?? 0);
$deleted = db_execute(
    $conn,
    "DELETE FROM disputes WHERE dispute_id = ? AND submitted_by = ? AND dispute_status = 'Submitted'",
    'ii',
    [$id, $_SESSION['user_id']]
);

if ($deleted) {
    audit($conn, 'DELETE', 'disputes', $id);
    set_flash('success', 'Dispute withdrawn.');
} else {
    set_flash('danger', 'This dispute can no longer be withdrawn.');
}
redirect('disputes.php');
