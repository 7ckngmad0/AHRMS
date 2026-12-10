<?php
// Escape text before printing it in HTML. Use this for every value that
// comes from the database or from the user.
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

// One-time messages shown on the next page (stored in the session).
function set_flash($type, $message)
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes()
{
    $list = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $list;
}

function json_response($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// Write a row to audit_logs. $details is an optional array saved as JSON.
function audit($conn, $action, $entity_type, $entity_id = null, $details = null)
{
    $user_id = $_SESSION['user_id'] ?? null;
    $request_id = bin2hex(random_bytes(8));
    $json = $details === null ? null : json_encode($details);
    $entity_id = $entity_id === null ? null : (string) $entity_id;
    db_execute(
        $conn,
        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, request_id, details_json)
         VALUES (?, ?, ?, ?, ?, ?)',
        'isssss',
        [$user_id, $action, $entity_type, $entity_id, $request_id, $json]
    );
}

const ROLE_LABELS = [
    'ADMIN'          => 'Admin',
    'POLICE_OFFICER' => 'Police Officer',
    'SHELTER_STAFF'  => 'Shelter Staff',
    'REVIEWER'       => 'Reviewer',
];

const INCIDENT_STATUSES = ['REPORTED', 'UNDER_INVESTIGATION', 'VERIFIED', 'DISMISSED', 'CLOSED'];

const DISPUTE_STATUSES = ['Submitted', 'Under Review', 'Upheld', 'Amended', 'Rejected'];

// Allowed status changes for the incident workflow.
const STATUS_FLOW = [
    'REPORTED'            => ['UNDER_INVESTIGATION'],
    'UNDER_INVESTIGATION' => ['VERIFIED', 'DISMISSED'],
    'VERIFIED'            => ['CLOSED'],
    'DISMISSED'           => ['CLOSED'],
    'CLOSED'              => [],
];

function role_label($role)
{
    return ROLE_LABELS[$role] ?? $role;
}

function status_label($status)
{
    return ucwords(strtolower(str_replace('_', ' ', $status)));
}

// Bootstrap badge for an incident or dispute status. The text is always
// shown, so the colour is only a visual aid.
function status_badge($status)
{
    $colors = [
        'REPORTED' => 'secondary', 'UNDER_INVESTIGATION' => 'warning',
        'VERIFIED' => 'success', 'DISMISSED' => 'light', 'CLOSED' => 'dark',
        'Submitted' => 'secondary', 'Under Review' => 'warning',
        'Upheld' => 'success', 'Amended' => 'info', 'Rejected' => 'light',
    ];
    $color = $colors[$status] ?? 'secondary';
    $label = in_array($status, INCIDENT_STATUSES, true) ? status_label($status) : $status;
    return '<span class="badge text-bg-' . $color . ' border">' . e($label) . '</span>';
}

function format_date($value, $with_time = false)
{
    if (!$value) {
        return '';
    }
    return date($with_time ? 'M j, Y g:i A' : 'M j, Y', strtotime($value));
}

// Runs the stored procedure and returns the matching offender profiles.
function find_duplicate_offenders($conn, $first, $last, $birth_date, $exclude_id = 0)
{
    $stmt = $conn->prepare('CALL sp_check_duplicate_offender(?, ?, ?)');
    $stmt->bind_param('sss', $first, $last, $birth_date);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    // A CALL can return extra result sets; clear them before the next query.
    while ($conn->more_results() && $conn->next_result()) {
        $extra = $conn->use_result();
        if ($extra instanceof mysqli_result) {
            $extra->free();
        }
    }

    $matches = [];
    foreach ($rows as $row) {
        if ((int) $row['offender_id'] !== (int) $exclude_id) {
            $row['offender_id'] = (int) $row['offender_id'];
            $row['linked_incidents'] = (int) $row['linked_incidents'];
            $matches[] = $row;
        }
    }
    return $matches;
}
