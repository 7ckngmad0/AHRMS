<?php
// Everything the single-page AHRMS screen (ahrms-1.html) needs, filtered for the
// logged-in user. Uses the same visibility and permission rules as the PHP pages.
require_once '../includes/auth.php';
require_login(true);

$me = current_user();
$is_shelter = has_role('SHELTER_STAFF');
[$vis_sql, $vis_types, $vis_params] = incident_visibility_filter();

$offense_types = db_select(
    $conn,
    'SELECT ot.offense_type_id AS id, ot.name, ot.description AS descr, ot.severity_level AS sev,
            (SELECT COUNT(*) FROM incidents i WHERE i.offense_type_id = ot.offense_type_id) AS used
     FROM offense_types ot ORDER BY ot.offense_type_id'
);
foreach ($offense_types as &$t) {
    $t['id'] = (int) $t['id']; $t['sev'] = (int) $t['sev']; $t['used'] = (int) $t['used']; $t['descr'] = $t['descr'] ?? '';
}
unset($t);

$orgs = array_column(db_select($conn, 'SELECT DISTINCT organization_name FROM users WHERE organization_name IS NOT NULL ORDER BY organization_name'), 'organization_name');

$base = "FROM incidents i JOIN users u ON u.user_id = i.reported_by WHERE $vis_sql";

$incidents = db_select(
    $conn,
    "SELECT i.incident_id, i.incident_no, i.incident_date, i.location, i.status, i.offense_type_id, i.reported_by,
            i.description, u.organization_name AS org, u.full_name AS reporter
     $base ORDER BY i.incident_date DESC, i.incident_id DESC LIMIT 500",
    $vis_types,
    $vis_params
);
$by_id = [];
foreach ($incidents as $row) {
    // Narrative is hidden from shelter staff of other organizations.
    $show = !$is_shelter || $row['org'] === $me['org'];
    // Same permission helpers the PHP pages use.
    $check = ['status' => $row['status'], 'reporter_org' => $row['org']];
    $can_delete = $row['status'] === 'REPORTED'
        && (has_role('ADMIN') || (int) $row['reported_by'] === (int) $me['id']);
    $by_id[(int) $row['incident_id']] = [
        'id'   => (int) $row['incident_id'],
        'n'    => $row['incident_no'],
        'd'    => $row['incident_date'],
        'loc'  => $row['location'],
        'ot'   => (int) $row['offense_type_id'],
        'org'  => $row['org'],
        'by'   => $row['reporter'],
        'st'   => $row['status'],
        'desc' => $show ? $row['description'] : '',
        'ce'   => can_edit_incident($check),
        'cev'  => can_add_evidence($check),
        'cd'   => $can_delete,
        'nx'   => allowed_status_changes($check),
        'off'  => [], 'an' => [], 'ev' => [],
    ];
}

foreach (db_select(
    $conn,
    "SELECT io.incident_id, io.incident_offender_id, io.offender_id, io.role, io.outcome
     FROM incident_offenders io JOIN incidents i ON i.incident_id = io.incident_id JOIN users u ON u.user_id = i.reported_by
     WHERE $vis_sql ORDER BY io.incident_offender_id",
    $vis_types,
    $vis_params
) as $r) {
    $by_id[(int) $r['incident_id']]['off'][] = [(int) $r['offender_id'], $r['role'], $r['outcome'] ?? '-', (int) $r['incident_offender_id']];
}
foreach (db_select(
    $conn,
    "SELECT a.incident_animal_id, a.incident_id, a.species, a.name, a.condition_outcome
     FROM incident_animals a JOIN incidents i ON i.incident_id = a.incident_id JOIN users u ON u.user_id = i.reported_by
     WHERE $vis_sql ORDER BY a.incident_animal_id",
    $vis_types,
    $vis_params
) as $r) {
    $by_id[(int) $r['incident_id']]['an'][] = [$r['species'], $r['name'] ?? '-', $r['condition_outcome'] ?? '-', (int) $r['incident_animal_id']];
}
foreach (db_select(
    $conn,
    "SELECT e.evidence_id, e.incident_id, e.source_link, e.media_type, e.caption, e.uploaded_by, up.full_name
     FROM evidence e JOIN incidents i ON i.incident_id = e.incident_id JOIN users u ON u.user_id = i.reported_by
     JOIN users up ON up.user_id = e.uploaded_by
     WHERE $vis_sql ORDER BY e.uploaded_at",
    $vis_types,
    $vis_params
) as $r) {
    $by_id[(int) $r['incident_id']]['ev'][] = [basename($r['source_link']), $r['media_type'], $r['caption'] ?? '', $r['full_name'], (int) $r['evidence_id'], (int) $r['uploaded_by']];
}

// Offender profiles. Shelter staff only get people linked to incidents they can see, without addresses.
if ($is_shelter) {
    $off_rows = db_select(
        $conn,
        "SELECT DISTINCT o.offender_id, o.first_name, o.last_name, o.alias, o.birth_date
         FROM offenders o JOIN incident_offenders io ON io.offender_id = o.offender_id
         JOIN incidents i ON i.incident_id = io.incident_id JOIN users u ON u.user_id = i.reported_by
         WHERE $vis_sql ORDER BY o.last_name, o.first_name",
        $vis_types,
        $vis_params
    );
} else {
    $off_rows = db_select($conn, 'SELECT offender_id, first_name, middle_name, last_name, alias, birth_date, sex, address FROM offenders ORDER BY last_name, first_name LIMIT 1000');
}
$offenders = array_map(fn($o) => [
    'id' => (int) $o['offender_id'], 'fn' => $o['first_name'], 'mn' => $o['middle_name'] ?? '', 'ln' => $o['last_name'],
    'al' => $o['alias'] ?? '', 'bd' => $o['birth_date'] ?? '', 'sx' => $o['sex'] ?? '',
    'ad' => $is_shelter ? 'Restricted' : ($o['address'] ?? ''),
], $off_rows);

// Disputes. Shelter staff only see the ones they filed.
$dsql = "SELECT d.dispute_id, d.dispute_status, d.reason, d.resolution, d.incident_offender_id, d.submitted_by, d.submitted_at,
                i.incident_no, o.first_name, o.last_name, s.full_name AS submitter, r.full_name AS reviewer
         FROM disputes d
         JOIN incident_offenders io ON io.incident_offender_id = d.incident_offender_id
         JOIN incidents i ON i.incident_id = io.incident_id
         JOIN offenders o ON o.offender_id = io.offender_id
         JOIN users s ON s.user_id = d.submitted_by
         LEFT JOIN users r ON r.user_id = d.reviewed_by";
$drows = $is_shelter
    ? db_select($conn, "$dsql WHERE d.submitted_by = ? ORDER BY d.dispute_id", 'i', [$me['id']])
    : db_select($conn, "$dsql ORDER BY d.dispute_id");
$disputes = array_map(fn($d) => [
    'id' => (int) $d['dispute_id'], 'io' => $d['incident_no'] . ' · ' . $d['first_name'] . ' ' . $d['last_name'],
    'by' => $d['submitter'], 'uid' => (int) $d['submitted_by'], 'at' => substr($d['submitted_at'], 0, 10), 'rev' => $d['reviewer'] ?? '',
    'st' => $d['dispute_status'], 'reason' => $d['reason'], 'res' => $d['resolution'] ?? '',
], $drows);

$users = [];
$logs = [];
if (has_role('ADMIN')) {
    foreach (db_select($conn, 'SELECT user_id, full_name, email, role, organization_name, is_active, created_at, last_login_at FROM users ORDER BY is_active, user_id') as $u) {
        $users[] = [$u['full_name'], $u['role'], $u['organization_name'] ?? '', (int) $u['is_active'], (int) $u['user_id'], $u['email'],
                    substr($u['created_at'], 0, 10), $u['last_login_at'] ? substr($u['last_login_at'], 0, 16) : ''];
    }
    foreach (db_select(
        $conn,
        'SELECT a.log_id, a.logged_at, COALESCE(u.full_name, \'(system)\') AS who, a.action, a.entity_type, a.entity_id, a.details_json
         FROM audit_logs a LEFT JOIN users u ON u.user_id = a.user_id ORDER BY a.log_id DESC LIMIT 200'
    ) as $l) {
        $logs[] = [(int) $l['log_id'], $l['logged_at'], $l['who'], $l['action'], $l['entity_type'], $l['entity_id'] ?? '-',
                   $l['details_json'] ? json_decode($l['details_json'], true) : new stdClass()];
    }
}

$mine = db_select_one($conn, 'SELECT email FROM users WHERE user_id = ?', 'i', [$me['id']]);

json_response([
    'ok' => true,
    'me' => ['id' => (int) $me['id'], 'n' => $me['name'], 'org' => $me['org'], 'role' => $me['role'], 'email' => $mine['email'] ?? ''],
    'ot' => $offense_types, 'orgs' => $orgs,
    'inc' => array_values($by_id), 'off' => $offenders, 'dis' => $disputes, 'users' => $users, 'logs' => $logs,
]);
