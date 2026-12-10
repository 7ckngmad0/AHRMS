<?php
// Delete an incident that is still in REPORTED status (e.g. a duplicate or a
// report made by mistake). Allowed for the person who reported it and admins.
require_once 'includes/auth.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('incidents.php');
}
check_csrf();

$id = (int) ($_POST['id'] ?? 0);
$incident = find_visible_incident($conn, $id);

$allowed = $incident
    && $incident['status'] === 'REPORTED'
    && (has_role('ADMIN') || (int) $incident['reported_by'] === $_SESSION['user_id']);

if (!$allowed) {
    set_flash('danger', 'Only a report that is still in "Reported" status can be deleted, by its reporter or an admin.');
    redirect($incident ? 'incident_view.php?id=' . $id : 'incidents.php');
}

// Remove child rows first because of the foreign keys.
$conn->begin_transaction();
try {
    db_execute($conn, 'DELETE d FROM disputes d JOIN incident_offenders io ON io.incident_offender_id = d.incident_offender_id
                       WHERE io.incident_id = ?', 'i', [$id]);
    db_execute($conn, 'DELETE FROM incident_offenders WHERE incident_id = ?', 'i', [$id]);
    db_execute($conn, 'DELETE FROM incident_animals WHERE incident_id = ?', 'i', [$id]);
    $files = db_select($conn, 'SELECT source_link FROM evidence WHERE incident_id = ?', 'i', [$id]);
    db_execute($conn, 'DELETE FROM evidence WHERE incident_id = ?', 'i', [$id]);
    db_execute($conn, 'DELETE FROM incidents WHERE incident_id = ?', 'i', [$id]);
    audit($conn, 'DELETE', 'incidents', $id, ['incident_no' => $incident['incident_no']]);
    $conn->commit();
} catch (mysqli_sql_exception $ex) {
    $conn->rollback();
    throw $ex;
}

// Delete the uploaded files after the database rows are gone.
foreach ($files as $file) {
    $path = __DIR__ . '/' . $file['source_link'];
    if (strpos($file['source_link'], 'uploads/evidence/') === 0 && is_file($path)) {
        unlink($path);
    }
}

set_flash('success', 'Incident ' . $incident['incident_no'] . ' was deleted.');
redirect('incidents.php');
