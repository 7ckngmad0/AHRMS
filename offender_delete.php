<?php
require_once 'includes/auth.php';
require_role('POLICE_OFFICER');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('offenders.php');
}
check_csrf();

$id = (int) ($_POST['id'] ?? 0);
$links = db_select_one($conn, 'SELECT COUNT(*) AS total FROM incident_offenders WHERE offender_id = ?', 'i', [$id]);

// Profiles linked to incidents are kept so the incident history stays complete.
if ($links['total'] > 0) {
    set_flash('danger', 'This profile is linked to incidents and cannot be deleted.');
    redirect('offender_view.php?id=' . $id);
}

if (db_execute($conn, 'DELETE FROM offenders WHERE offender_id = ?', 'i', [$id]) > 0) {
    audit($conn, 'DELETE', 'offenders', $id);
    set_flash('success', 'Offender profile deleted.');
}
redirect('offenders.php');
