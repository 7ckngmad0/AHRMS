<?php
require_once 'includes/auth.php';
require_role(['POLICE_OFFICER', 'SHELTER_STAFF']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('incidents.php');
}
check_csrf();

$evidence = db_select_one(
    $conn,
    'SELECT evidence_id, incident_id, uploaded_by, source_link FROM evidence WHERE evidence_id = ?',
    'i',
    [(int) ($_POST['id'] ?? 0)]
);
$incident = $evidence ? find_visible_incident($conn, (int) $evidence['incident_id']) : null;

// Evidence can only be removed while the incident is still open, by the
// person who uploaded it or by a police officer.
$allowed = $incident && can_edit_incident($incident)
    && (has_role('POLICE_OFFICER') || (int) $evidence['uploaded_by'] === $_SESSION['user_id']);

if (!$allowed) {
    set_flash('danger', 'You cannot delete this evidence file.');
    redirect($incident ? 'incident_view.php?id=' . $incident['incident_id'] : 'incidents.php');
}

db_execute($conn, 'DELETE FROM evidence WHERE evidence_id = ?', 'i', [$evidence['evidence_id']]);
audit($conn, 'DELETE', 'evidence', $evidence['evidence_id'], ['incident_id' => (int) $evidence['incident_id']]);

$path = __DIR__ . '/' . $evidence['source_link'];
if (strpos($evidence['source_link'], 'uploads/evidence/') === 0 && is_file($path)) {
    unlink($path);
}

set_flash('success', 'Evidence file deleted.');
redirect('incident_view.php?id=' . $incident['incident_id']);
