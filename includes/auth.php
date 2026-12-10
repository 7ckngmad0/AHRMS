<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

// Start the session with safer cookie settings.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,      // JavaScript cannot read the session cookie
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

// Log out users who have been idle for too long.
if (isset($_SESSION['user_id'])) {
    if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > SESSION_TIMEOUT) {
        $_SESSION = [];
        session_destroy();
        session_start();
        set_flash('warning', 'You were logged out after 30 minutes of inactivity.');
    } else {
        $_SESSION['last_activity'] = time();
    }
}

function is_logged_in()
{
    return isset($_SESSION['user_id']);
}

// Information about the logged-in user, saved in the session at login.
function current_user()
{
    if (!is_logged_in()) {
        return null;
    }
    return [
        'id'   => $_SESSION['user_id'],
        'name' => $_SESSION['full_name'],
        'role' => $_SESSION['role'],
        'org'  => $_SESSION['organization_name'],
    ];
}

function has_role(...$roles)
{
    return is_logged_in() && in_array($_SESSION['role'], $roles, true);
}

// Call at the top of every page that needs a logged-in user.
// For API files pass $is_api = true to get a JSON error instead of a redirect.
function require_login($is_api = false)
{
    if (!is_logged_in()) {
        if ($is_api) {
            json_response(['ok' => false, 'error' => 'Your session has ended. Please log in again.'], 401);
        }
        redirect('login.php');
    }
}

function require_role($roles, $is_api = false)
{
    require_login($is_api);
    if (!in_array($_SESSION['role'], (array) $roles, true)) {
        if ($is_api) {
            json_response(['ok' => false, 'error' => 'You do not have permission to do this.'], 403);
        }
        http_response_code(403);
        exit('403 - You do not have permission to open this page. <a href="dashboard.php">Back to dashboard</a>');
    }
}

// CSRF protection: every form and every fetch() POST sends this token back.
function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function check_csrf($is_api = false)
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        if ($is_api) {
            json_response(['ok' => false, 'error' => 'Invalid form token. Reload the page and try again.'], 400);
        }
        http_response_code(400);
        exit('Invalid form token. Go back, reload the page and try again.');
    }
}

// Shelter staff only see verified/closed incidents plus the ones reported by
// their own organization. Everyone else sees all incidents.
// Returns [sql, types, params] to add to a WHERE clause. Expects the incident
// table to be aliased "i" and the reporting user "u".
function incident_visibility_filter()
{
    if (has_role('SHELTER_STAFF')) {
        return ["(i.status IN ('VERIFIED','CLOSED') OR u.organization_name = ?)", 's', [$_SESSION['organization_name']]];
    }
    return ['1=1', '', []];
}

// Load one incident if the current user may see it, otherwise null.
function find_visible_incident($conn, $incident_id)
{
    [$vis_sql, $vis_types, $vis_params] = incident_visibility_filter();
    return db_select_one(
        $conn,
        "SELECT i.*, ot.name AS offense_name, ot.severity_level,
                u.full_name AS reporter_name, u.organization_name AS reporter_org
         FROM incidents i
         JOIN offense_types ot ON ot.offense_type_id = i.offense_type_id
         JOIN users u ON u.user_id = i.reported_by
         WHERE i.incident_id = ? AND $vis_sql",
        'i' . $vis_types,
        array_merge([$incident_id], $vis_params)
    );
}

// Police officers, and staff from the organization that reported the
// incident, can edit it while it is still open.
function can_edit_incident($incident)
{
    if (!in_array($incident['status'], ['REPORTED', 'UNDER_INVESTIGATION'], true)) {
        return false;
    }
    if (has_role('POLICE_OFFICER')) {
        return true;
    }
    return has_role('SHELTER_STAFF') && $incident['reporter_org'] === $_SESSION['organization_name'];
}

// Evidence can be added until the incident is closed or dismissed.
function can_add_evidence($incident)
{
    if (!in_array($incident['status'], ['REPORTED', 'UNDER_INVESTIGATION', 'VERIFIED'], true)) {
        return false;
    }
    if (has_role('POLICE_OFFICER')) {
        return true;
    }
    return has_role('SHELTER_STAFF') && $incident['reporter_org'] === $_SESSION['organization_name'];
}

// Which status changes the current user may make on this incident.
function allowed_status_changes($incident)
{
    $next = STATUS_FLOW[$incident['status']] ?? [];
    if (has_role('POLICE_OFFICER')) {
        return $next;
    }
    if (has_role('REVIEWER')) {
        // Reviewers decide verified/dismissed and can close cases, but do not start investigations.
        return array_values(array_diff($next, ['UNDER_INVESTIGATION']));
    }
    return [];
}

// Shelter staff only see the disputes they filed. Other roles see all.
function find_visible_dispute($conn, $dispute_id)
{
    $sql = "SELECT d.*, io.incident_id, io.role AS link_role, io.outcome,
                   i.incident_no, i.status AS incident_status,
                   o.offender_id, o.first_name, o.last_name,
                   s.full_name AS submitter_name, s.organization_name AS submitter_org,
                   r.full_name AS reviewer_name
            FROM disputes d
            JOIN incident_offenders io ON io.incident_offender_id = d.incident_offender_id
            JOIN incidents i ON i.incident_id = io.incident_id
            JOIN offenders o ON o.offender_id = io.offender_id
            JOIN users s ON s.user_id = d.submitted_by
            LEFT JOIN users r ON r.user_id = d.reviewed_by
            WHERE d.dispute_id = ?";
    if (has_role('SHELTER_STAFF')) {
        return db_select_one($conn, $sql . ' AND d.submitted_by = ?', 'ii', [$dispute_id, $_SESSION['user_id']]);
    }
    return db_select_one($conn, $sql, 'i', [$dispute_id]);
}
