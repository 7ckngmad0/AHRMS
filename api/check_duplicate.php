<?php
// Calls the stored procedure sp_check_duplicate_offender to find profiles
// with the same first name, last name and birth date.
require_once '../includes/auth.php';
require_role('POLICE_OFFICER', true);

$first = trim($_GET['first_name'] ?? '');
$last = trim($_GET['last_name'] ?? '');
$birth = $_GET['birth_date'] ?? '';
$exclude = (int) ($_GET['exclude'] ?? 0);   // when editing, ignore the profile itself

if ($first === '' || $last === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $birth)) {
    json_response(['ok' => true, 'matches' => []]);
}

$matches = find_duplicate_offenders($conn, $first, $last, $birth, $exclude);
json_response(['ok' => true, 'matches' => $matches]);
