<?php
// Add or remove an animal on an incident.
require_once '../includes/auth.php';
require_role(['POLICE_OFFICER', 'SHELTER_STAFF'], true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'POST only.'], 405);
}
check_csrf(true);

$action = $_POST['action'] ?? '';

if ($action === 'add') {
    $incident_id = (int) ($_POST['incident_id'] ?? 0);
    $species = trim($_POST['species'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $condition = trim($_POST['condition_outcome'] ?? '');
} elseif ($action === 'delete') {
    $animal = db_select_one(
        $conn,
        'SELECT incident_animal_id, incident_id FROM incident_animals WHERE incident_animal_id = ?',
        'i',
        [(int) ($_POST['id'] ?? 0)]
    );
    if (!$animal) {
        json_response(['ok' => false, 'error' => 'Animal record not found.'], 404);
    }
    $incident_id = (int) $animal['incident_id'];
} else {
    json_response(['ok' => false, 'error' => 'Unknown action.'], 400);
}

$incident = find_visible_incident($conn, $incident_id);
if (!$incident || !can_edit_incident($incident)) {
    json_response(['ok' => false, 'error' => 'You cannot change the animals on this incident.'], 403);
}

if ($action === 'add') {
    if ($species === '' || mb_strlen($species) > 60) {
        json_response(['ok' => false, 'error' => 'Enter the species (up to 60 characters).'], 422);
    }
    if (mb_strlen($name) > 100 || mb_strlen($condition) > 100) {
        json_response(['ok' => false, 'error' => 'Name and condition can be up to 100 characters.'], 422);
    }
    db_execute(
        $conn,
        'INSERT INTO incident_animals (incident_id, species, name, condition_outcome) VALUES (?, ?, ?, ?)',
        'isss',
        [$incident_id, $species, $name === '' ? null : $name, $condition === '' ? null : $condition]
    );
    $new_id = $conn->insert_id;
    audit($conn, 'CREATE', 'incident_animals', $new_id, ['incident_id' => $incident_id]);
    json_response(['ok' => true, 'animal' => [
        'incident_animal_id' => $new_id,
        'species' => $species,
        'name' => $name,
        'condition_outcome' => $condition,
    ]]);
}

db_execute($conn, 'DELETE FROM incident_animals WHERE incident_animal_id = ?', 'i', [$animal['incident_animal_id']]);
audit($conn, 'DELETE', 'incident_animals', $animal['incident_animal_id'], ['incident_id' => $incident_id]);
json_response(['ok' => true]);
