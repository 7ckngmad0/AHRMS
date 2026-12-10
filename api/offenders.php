<?php
// Offender search used by the Offenders page and the "Link a person" box.
require_once '../includes/auth.php';
require_role(['ADMIN', 'POLICE_OFFICER', 'REVIEWER'], true);

$q = trim($_GET['q'] ?? '');
$like = '%' . $q . '%';

$rows = db_select(
    $conn,
    "SELECT o.offender_id, o.first_name, o.middle_name, o.last_name, o.alias, o.birth_date, o.sex,
            COUNT(DISTINCT io.incident_offender_id) AS incident_count,
            COUNT(DISTINCT CASE WHEN d.dispute_status IN ('Submitted', 'Under Review') THEN d.dispute_id END) AS open_disputes
     FROM offenders o
     LEFT JOIN incident_offenders io ON io.offender_id = o.offender_id
     LEFT JOIN disputes d ON d.incident_offender_id = io.incident_offender_id
     WHERE ? = ''
        OR CONCAT(o.first_name, ' ', o.last_name) LIKE ?
        OR CONCAT(o.last_name, ', ', o.first_name) LIKE ?
        OR o.alias LIKE ?
        OR o.birth_date LIKE ?
     GROUP BY o.offender_id, o.first_name, o.middle_name, o.last_name, o.alias, o.birth_date, o.sex
     ORDER BY o.last_name, o.first_name
     LIMIT 200",
    'sssss',
    [$q, $like, $like, $like, $like]
);

foreach ($rows as &$row) {
    $row['offender_id'] = (int) $row['offender_id'];
    $row['incident_count'] = (int) $row['incident_count'];
    $row['open_disputes'] = (int) $row['open_disputes'];
}

json_response(['ok' => true, 'offenders' => $rows]);
