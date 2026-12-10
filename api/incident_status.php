<?php
// Moves an incident to the next workflow status.
require_once '../includes/auth.php';
require_role(['POLICE_OFFICER', 'REVIEWER'], true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'POST only.'], 405);
}
check_csrf(true);

$id = (int) ($_POST['id'] ?? 0);
$new_status = $_POST['status'] ?? '';

$incident = find_visible_incident($conn, $id);
if (!$incident) {
    json_response(['ok' => false, 'error' => 'Incident not found.'], 404);
}
if (!in_array($new_status, allowed_status_changes($incident), true)) {
    json_response(['ok' => false, 'error' => 'You cannot move this incident from '
        . status_label($incident['status']) . ' to ' . status_label($new_status) . '.'], 400);
}

try {
    db_execute(
        $conn,
        'UPDATE incidents SET status = ?, updated_at = NOW() WHERE incident_id = ?',
        'si',
        [$new_status, $id]
    );
} catch (mysqli_sql_exception $ex) {
    // SQLSTATE 45000 is the error raised by trg_incidents_require_evidence.
    if ($ex->getSqlState() === '45000') {
        json_response(['ok' => false, 'error' => $ex->getMessage()], 400);
    }
    throw $ex;
}

$action = ['VERIFIED' => 'VERIFY', 'DISMISSED' => 'DISMISS'][$new_status] ?? 'UPDATE';
audit($conn, $action, 'incidents', $id, ['status_from' => $incident['status'], 'status_to' => $new_status]);
set_flash('success', $incident['incident_no'] . ' is now ' . status_label($new_status) . '.');

json_response(['ok' => true, 'status' => $new_status]);
