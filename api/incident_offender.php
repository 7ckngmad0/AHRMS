<?php
// Link a person to an incident, update the outcome, or remove the link.
// Only police officers manage these links.
require_once '../includes/auth.php';
require_role('POLICE_OFFICER', true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'POST only.'], 405);
}
check_csrf(true);

$action = $_POST['action'] ?? '';
$roles = ['ALLEGED_OFFENDER', 'ACCOMPLICE', 'SUSPECT'];

if ($action === 'add') {
    $incident_id = (int) ($_POST['incident_id'] ?? 0);
    $offender_id = (int) ($_POST['offender_id'] ?? 0);
    $role = $_POST['role'] ?? '';

    $incident = find_visible_incident($conn, $incident_id);
    if (!$incident || !can_edit_incident($incident)) {
        json_response(['ok' => false, 'error' => 'People can only be linked while the incident is open.'], 403);
    }
    if (!in_array($role, $roles, true)) {
        json_response(['ok' => false, 'error' => 'Choose a valid role.'], 422);
    }
    if (!db_select_one($conn, 'SELECT offender_id FROM offenders WHERE offender_id = ?', 'i', [$offender_id])) {
        json_response(['ok' => false, 'error' => 'Offender profile not found.'], 404);
    }
    $exists = db_select_one(
        $conn,
        'SELECT incident_offender_id FROM incident_offenders WHERE incident_id = ? AND offender_id = ?',
        'ii',
        [$incident_id, $offender_id]
    );
    if ($exists) {
        json_response(['ok' => false, 'error' => 'This person is already linked to the incident.'], 422);
    }

    db_execute(
        $conn,
        'INSERT INTO incident_offenders (incident_id, offender_id, role) VALUES (?, ?, ?)',
        'iis',
        [$incident_id, $offender_id, $role]
    );
    $new_id = $conn->insert_id;
    audit($conn, 'CREATE', 'incident_offenders', $new_id, ['incident_id' => $incident_id, 'offender_id' => $offender_id]);
    set_flash('success', 'Person linked to the incident.');
    json_response(['ok' => true, 'id' => $new_id]);
}

// update / delete work on an existing link
$link = db_select_one(
    $conn,
    'SELECT incident_offender_id, incident_id FROM incident_offenders WHERE incident_offender_id = ?',
    'i',
    [(int) ($_POST['id'] ?? 0)]
);
if (!$link) {
    json_response(['ok' => false, 'error' => 'Link not found.'], 404);
}
$incident = find_visible_incident($conn, (int) $link['incident_id']);

if ($action === 'update') {
    $outcome = trim($_POST['outcome'] ?? '');
    if (mb_strlen($outcome) > 100) {
        json_response(['ok' => false, 'error' => 'Outcome can be up to 100 characters.'], 422);
    }
    db_execute(
        $conn,
        'UPDATE incident_offenders SET outcome = ? WHERE incident_offender_id = ?',
        'si',
        [$outcome === '' ? null : $outcome, $link['incident_offender_id']]
    );
    audit($conn, 'UPDATE', 'incident_offenders', $link['incident_offender_id'], ['fields' => ['outcome']]);
    json_response(['ok' => true]);
}

if ($action === 'delete') {
    if (!can_edit_incident($incident)) {
        json_response(['ok' => false, 'error' => 'Links on a verified or closed incident can only be changed through a dispute.'], 403);
    }
    $disputes = db_select_one(
        $conn,
        'SELECT COUNT(*) AS total FROM disputes WHERE incident_offender_id = ?',
        'i',
        [$link['incident_offender_id']]
    );
    if ($disputes['total'] > 0) {
        json_response(['ok' => false, 'error' => 'This link has disputes on record and cannot be removed.'], 422);
    }
    db_execute($conn, 'DELETE FROM incident_offenders WHERE incident_offender_id = ?', 'i', [$link['incident_offender_id']]);
    audit($conn, 'DELETE', 'incident_offenders', $link['incident_offender_id'], ['incident_id' => (int) $link['incident_id']]);
    set_flash('success', 'Person removed from the incident.');
    json_response(['ok' => true]);
}

json_response(['ok' => false, 'error' => 'Unknown action.'], 400);
