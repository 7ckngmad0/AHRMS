<?php
// Returns the incidents the current user can see, filtered by the query string.
require_once '../includes/auth.php';
require_login(true);

$limit = 200;
$where = [];
$types = '';
$params = [];

[$vis_sql, $vis_types, $vis_params] = incident_visibility_filter();
$where[] = $vis_sql;
$types .= $vis_types;
$params = array_merge($params, $vis_params);

$q = trim($_GET['q'] ?? '');
if ($q !== '') {
    $like = '%' . $q . '%';
    if (has_role('SHELTER_STAFF')) {
        // Shelter staff cannot search by offender name.
        $where[] = '(i.incident_no LIKE ? OR i.location LIKE ?)';
        $types .= 'ss';
        array_push($params, $like, $like);
    } else {
        $where[] = "(i.incident_no LIKE ? OR i.location LIKE ? OR EXISTS (
                        SELECT 1 FROM incident_offenders io
                        JOIN offenders o ON o.offender_id = io.offender_id
                        WHERE io.incident_id = i.incident_id
                          AND (CONCAT(o.first_name, ' ', o.last_name) LIKE ? OR o.alias LIKE ?)))";
        $types .= 'ssss';
        array_push($params, $like, $like, $like, $like);
    }
}

$status = $_GET['status'] ?? '';
if (in_array($status, INCIDENT_STATUSES, true)) {
    $where[] = 'i.status = ?';
    $types .= 's';
    $params[] = $status;
}

$offense_type = (int) ($_GET['offense_type'] ?? 0);
if ($offense_type > 0) {
    $where[] = 'i.offense_type_id = ?';
    $types .= 'i';
    $params[] = $offense_type;
}

$organization = trim($_GET['organization'] ?? '');
if ($organization !== '') {
    $where[] = 'u.organization_name = ?';
    $types .= 's';
    $params[] = $organization;
}

foreach (['date_from' => '>=', 'date_to' => '<='] as $field => $op) {
    $value = $_GET[$field] ?? '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        $where[] = "i.incident_date $op ?";
        $types .= 's';
        $params[] = $value;
    }
}

$sql = "SELECT i.incident_id, i.incident_no, i.incident_date, i.location, i.status,
               ot.name AS offense_name, ot.severity_level, u.organization_name AS reporter_org,
               (SELECT COUNT(*) FROM evidence e WHERE e.incident_id = i.incident_id) AS evidence_count
        FROM incidents i
        JOIN offense_types ot ON ot.offense_type_id = i.offense_type_id
        JOIN users u ON u.user_id = i.reported_by
        WHERE " . implode(' AND ', $where) . "
        ORDER BY i.incident_date DESC, i.incident_id DESC
        LIMIT $limit";

$rows = db_select($conn, $sql, $types, $params);
foreach ($rows as &$row) {
    $row['incident_id'] = (int) $row['incident_id'];
    $row['severity_level'] = (int) $row['severity_level'];
    $row['evidence_count'] = (int) $row['evidence_count'];
}

json_response(['ok' => true, 'limit' => $limit, 'incidents' => $rows]);
