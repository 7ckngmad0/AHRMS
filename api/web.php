<?php
// Session and write actions used by ahrms-1.html. Rules mirror the PHP pages.
//   GET              -> {ok, user|null, csrf}
//   POST action=...  -> see the list below
// Status changes, user updates, animals and people-links use the existing
// api/incident_status.php, api/user_update.php, api/incident_animal.php and api/incident_offender.php.
require_once '../includes/auth.php';

set_exception_handler(function ($ex) {
    json_response(['ok' => false, 'error' => 'Server error: ' . $ex->getMessage()], 500);
});

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => true, 'user' => current_user(), 'csrf' => csrf_token()]);
}
check_csrf(true);
$action = $_POST['action'] ?? '';

function fail($msg, $code = 422) { json_response(['ok' => false, 'error' => $msg], $code); }

function valid_date($v)
{
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return $d && $d->format('Y-m-d') === $v;
}

function strong_password($p)
{
    return strlen($p) >= 8 && preg_match('/[A-Za-z]/', $p) && preg_match('/[0-9]/', $p);
}

// ---------- actions that work without a login ----------

if ($action === 'login') {
    $locked_until = $_SESSION['login_locked_until'] ?? 0;
    if (time() < $locked_until) {
        fail('Too many failed attempts. Please wait a minute and try again.', 429);
    }
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($email === '' || $password === '') {
        fail('Enter your email and password.');
    }
    $user = db_select_one($conn, 'SELECT user_id, full_name, role, organization_name, password_hash, is_active FROM users WHERE email = ?', 's', [$email]);
    if ($user && password_verify($password, $user['password_hash'])) {
        if (!$user['is_active']) {
            fail('Your account is not active yet. An administrator has to approve it first.', 403);
        }
        $keep_csrf = $_SESSION['csrf_token'];
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = $keep_csrf;
        $_SESSION['user_id'] = (int) $user['user_id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['organization_name'] = $user['organization_name'];
        $_SESSION['last_activity'] = time();
        unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
        db_execute($conn, 'UPDATE users SET last_login_at = NOW() WHERE user_id = ?', 'i', [$user['user_id']]);
        audit($conn, 'LOGIN', 'users', $user['user_id'], ['result' => 'success']);
        json_response(['ok' => true, 'user' => current_user(), 'csrf' => csrf_token()]);
    }
    $_SESSION['login_attempts'] = ($_SESSION['login_attempts'] ?? 0) + 1;
    if ($_SESSION['login_attempts'] >= 5) {
        $_SESSION['login_locked_until'] = time() + 60;
        $_SESSION['login_attempts'] = 0;
    }
    audit($conn, 'LOGIN', 'users', $user['user_id'] ?? null, ['result' => 'failed']);
    fail('Incorrect email or password.', 401);
}

if ($action === 'logout') {
    if (is_logged_in()) {
        audit($conn, 'LOGOUT', 'users', $_SESSION['user_id']);
    }
    $_SESSION = [];
    session_destroy();
    json_response(['ok' => true]);
}

if ($action === 'register') {
    if (is_logged_in()) fail('You are already signed in.');
    $roles = ['POLICE_OFFICER', 'SHELTER_STAFF'];
    $name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $org = trim($_POST['organization_name'] ?? '');
    $role = $_POST['role'] ?? '';
    $pw = $_POST['password'] ?? '';
    if ($name === '' || mb_strlen($name) > 100) fail('Enter your full name (up to 100 characters).');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) fail('Enter a valid email address.');
    if ($org === '' || mb_strlen($org) > 100) fail('Enter your police station or shelter.');
    if (!in_array($role, $roles, true)) fail('Choose a role.');
    if (!strong_password($pw)) fail('Use at least 8 characters with at least one letter and one number.');
    if ($pw !== ($_POST['confirm_password'] ?? '')) fail('The passwords do not match.');
    if (db_select_one($conn, 'SELECT user_id FROM users WHERE email = ?', 's', [$email])) fail('This email is already registered.');
    db_execute($conn, 'INSERT INTO users (role, organization_name, full_name, email, password_hash, is_active) VALUES (?, ?, ?, ?, ?, 0)', 'sssss',
        [$role, $org, $name, $email, password_hash($pw, PASSWORD_DEFAULT)]);
    audit($conn, 'REGISTER', 'users', $conn->insert_id, ['role' => $role]);
    json_response(['ok' => true]);
}

// ---------- everything below needs a login ----------
require_login(true);

function incident_input()
{
    global $conn;
    $type_id = (int) ($_POST['offense_type_id'] ?? 0);
    $date = trim($_POST['incident_date'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    if (!db_select_one($conn, 'SELECT offense_type_id FROM offense_types WHERE offense_type_id = ?', 'i', [$type_id])) fail('Choose an offense type.');
    if (!valid_date($date)) fail('Enter a valid date.');
    if ($date > date('Y-m-d')) fail('The date cannot be in the future.');
    if ($location === '' || mb_strlen($location) > 100) fail('Enter the location (up to 100 characters).');
    if (mb_strlen($desc) < 10) fail('Describe what happened (at least 10 characters).');
    return [$type_id, $date, $location, $desc];
}

function offender_input()
{
    $f = [];
    foreach (['first_name', 'middle_name', 'last_name', 'alias', 'birth_date', 'sex', 'address'] as $k) {
        $f[$k] = trim($_POST[$k] ?? '');
    }
    if ($f['first_name'] === '' || mb_strlen($f['first_name']) > 100) fail('Enter the first name.');
    if ($f['last_name'] === '' || mb_strlen($f['last_name']) > 100) fail('Enter the last name.');
    if (mb_strlen($f['middle_name']) > 100 || mb_strlen($f['alias']) > 100) fail('Middle name and alias can be up to 100 characters.');
    if ($f['birth_date'] !== '' && (!valid_date($f['birth_date']) || $f['birth_date'] > date('Y-m-d'))) fail('Enter a valid birth date.');
    if (!in_array($f['sex'], ['', 'M', 'F', 'O'], true)) fail('Choose a valid option for sex.');
    if (mb_strlen($f['address']) > 250) fail('The address can be up to 250 characters.');
    return $f;
}

function nullable($v) { return $v === '' ? null : $v; }

if ($action === 'incident_create') {
    require_role(['POLICE_OFFICER', 'SHELTER_STAFF'], true);
    [$type_id, $date, $location, $desc] = incident_input();

    $species = trim($_POST['species'] ?? '');
    $aname = trim($_POST['animal_name'] ?? '');
    $acond = trim($_POST['condition_outcome'] ?? '');
    if (mb_strlen($species) > 60 || mb_strlen($aname) > 100 || mb_strlen($acond) > 100) fail('Animal fields are too long.');

    // People can only be linked by police officers.
    $offender_id = 0;
    $link_role = $_POST['role'] ?? 'ALLEGED_OFFENDER';
    $fn = trim($_POST['first_name'] ?? '');
    $ln = trim($_POST['last_name'] ?? '');
    $alias = trim($_POST['alias'] ?? '');
    $bd = trim($_POST['birth_date'] ?? '');
    if (has_role('POLICE_OFFICER')) {
        if (!in_array($link_role, ['ALLEGED_OFFENDER', 'ACCOMPLICE', 'SUSPECT'], true)) fail('Choose a valid role.');
        $offender_id = (int) ($_POST['offender_id'] ?? 0);
        if ($offender_id > 0 && !db_select_one($conn, 'SELECT offender_id FROM offenders WHERE offender_id = ?', 'i', [$offender_id])) fail('Offender profile not found.');
        if ($bd !== '' && (!valid_date($bd) || $bd > date('Y-m-d'))) fail('Enter a valid birth date.');
        if ($offender_id === 0 && ($fn !== '' || $ln !== '') && ($fn === '' || $ln === '')) fail('Enter both the first and last name of the person involved.');
    }

    $conn->begin_transaction();
    try {
        $year = date('Y');
        $last = db_select_one($conn, 'SELECT MAX(CAST(SUBSTRING(incident_no, 10) AS UNSIGNED)) AS last_no FROM incidents WHERE incident_no LIKE ? FOR UPDATE', 's', ['INC-' . $year . '-%']);
        $no = sprintf('INC-%s-%04d', $year, ((int) $last['last_no']) + 1);
        db_execute($conn, "INSERT INTO incidents (incident_no, reported_by, offense_type_id, incident_date, location, description, status) VALUES (?, ?, ?, ?, ?, ?, 'REPORTED')",
            'siisss', [$no, $_SESSION['user_id'], $type_id, $date, $location, $desc]);
        $new_id = $conn->insert_id;
        audit($conn, 'CREATE', 'incidents', $new_id, ['incident_no' => $no, 'offense_type_id' => $type_id]);

        if ($species !== '') {
            db_execute($conn, 'INSERT INTO incident_animals (incident_id, species, name, condition_outcome) VALUES (?, ?, ?, ?)', 'isss',
                [$new_id, $species, nullable($aname), nullable($acond)]);
            audit($conn, 'CREATE', 'incident_animals', $conn->insert_id, ['incident_id' => $new_id]);
        }
        if (has_role('POLICE_OFFICER') && ($offender_id > 0 || ($fn !== '' && $ln !== ''))) {
            if ($offender_id === 0) {
                db_execute($conn, 'INSERT INTO offenders (first_name, last_name, alias, birth_date) VALUES (?, ?, ?, ?)', 'ssss',
                    [$fn, $ln, nullable($alias), nullable($bd)]);
                $offender_id = $conn->insert_id;
                audit($conn, 'CREATE', 'offenders', $offender_id);
            }
            db_execute($conn, 'INSERT INTO incident_offenders (incident_id, offender_id, role) VALUES (?, ?, ?)', 'iis', [$new_id, $offender_id, $link_role]);
            audit($conn, 'CREATE', 'incident_offenders', $conn->insert_id, ['incident_id' => $new_id, 'offender_id' => $offender_id]);
        }
        $conn->commit();
    } catch (mysqli_sql_exception $ex) {
        $conn->rollback();
        throw $ex;
    }
    json_response(['ok' => true, 'id' => $new_id, 'incident_no' => $no]);
}

if ($action === 'incident_update') {
    require_role(['POLICE_OFFICER', 'SHELTER_STAFF'], true);
    $id = (int) ($_POST['id'] ?? 0);
    $incident = find_visible_incident($conn, $id);
    if (!$incident || !can_edit_incident($incident)) fail('That incident cannot be edited.', 403);
    [$type_id, $date, $location, $desc] = incident_input();
    db_execute($conn, 'UPDATE incidents SET offense_type_id = ?, incident_date = ?, location = ?, description = ?, updated_at = NOW() WHERE incident_id = ?',
        'isssi', [$type_id, $date, $location, $desc, $id]);
    audit($conn, 'UPDATE', 'incidents', $id, ['fields' => ['offense_type_id', 'incident_date', 'location', 'description']]);
    json_response(['ok' => true]);
}

if ($action === 'incident_delete') {
    $id = (int) ($_POST['id'] ?? 0);
    $incident = find_visible_incident($conn, $id);
    $allowed = $incident && $incident['status'] === 'REPORTED'
        && (has_role('ADMIN') || (int) $incident['reported_by'] === $_SESSION['user_id']);
    if (!$allowed) fail('Only a report that is still in "Reported" status can be deleted, by its reporter or an admin.', 403);

    $conn->begin_transaction();
    try {
        db_execute($conn, 'DELETE d FROM disputes d JOIN incident_offenders io ON io.incident_offender_id = d.incident_offender_id WHERE io.incident_id = ?', 'i', [$id]);
        db_execute($conn, 'DELETE FROM incident_offenders WHERE incident_id = ?', 'i', [$id]);
        db_execute($conn, 'DELETE FROM incident_animals WHERE incident_id = ?', 'i', [$id]);
        $files = db_select($conn, 'SELECT source_link FROM evidence WHERE incident_id = ?', 'i', [$id]);
        db_execute($conn, 'DELETE FROM evidence WHERE incident_id = ?', 'i', [$id]);
        db_execute($conn, 'DELETE FROM incidents WHERE incident_id = ?', 'i', [$id]);
        audit($conn, 'DELETE', 'incidents', $id, ['incident_no' => $incident['incident_no']]);
        $conn->commit();
    } catch (mysqli_sql_exception $ex) {
        $conn->rollback();
        throw $ex;
    }
    foreach ($files as $file) {
        $path = __DIR__ . '/../' . $file['source_link'];
        if (strpos($file['source_link'], 'uploads/evidence/') === 0 && is_file($path)) unlink($path);
    }
    json_response(['ok' => true, 'incident_no' => $incident['incident_no']]);
}

if ($action === 'evidence_upload') {
    require_role(['POLICE_OFFICER', 'SHELTER_STAFF'], true);
    $incident_id = (int) ($_POST['incident_id'] ?? 0);
    $incident = find_visible_incident($conn, $incident_id);
    if (!$incident || !can_add_evidence($incident)) fail('You cannot add evidence to this incident.', 403);
    $caption = trim($_POST['caption'] ?? '');
    $file = $_FILES['evidence_file'] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) fail('Choose a file to upload.');
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > MAX_UPLOAD_SIZE) fail('The upload failed. Files must be 5 MB or smaller.');
    if (mb_strlen($caption) > 500) fail('The caption can be up to 500 characters.');
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf', 'video/mp4' => 'mp4'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$mime])) fail('Only JPG, PNG, PDF and MP4 files are accepted.');
    $folder = UPLOAD_DIR . $incident['incident_no'] . '/';
    if (!is_dir($folder)) mkdir($folder, 0755, true);
    $filename = 'EV-' . date('Ymd') . '-' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $folder . $filename)) fail('The file could not be saved on the server.', 500);
    db_execute($conn, 'INSERT INTO evidence (incident_id, uploaded_by, source_link, media_type, caption) VALUES (?, ?, ?, ?, ?)', 'iisss',
        [$incident_id, $_SESSION['user_id'], 'uploads/evidence/' . $incident['incident_no'] . '/' . $filename, $mime, nullable($caption)]);
    audit($conn, 'CREATE', 'evidence', $conn->insert_id, ['incident_id' => $incident_id, 'media_type' => $mime]);
    json_response(['ok' => true]);
}

if ($action === 'evidence_delete') {
    require_role(['POLICE_OFFICER', 'SHELTER_STAFF'], true);
    $ev = db_select_one($conn, 'SELECT evidence_id, incident_id, uploaded_by, source_link FROM evidence WHERE evidence_id = ?', 'i', [(int) ($_POST['id'] ?? 0)]);
    $incident = $ev ? find_visible_incident($conn, (int) $ev['incident_id']) : null;
    $allowed = $incident && can_edit_incident($incident) && (has_role('POLICE_OFFICER') || (int) $ev['uploaded_by'] === $_SESSION['user_id']);
    if (!$allowed) fail('You cannot delete this evidence file.', 403);
    db_execute($conn, 'DELETE FROM evidence WHERE evidence_id = ?', 'i', [$ev['evidence_id']]);
    audit($conn, 'DELETE', 'evidence', $ev['evidence_id'], ['incident_id' => (int) $ev['incident_id']]);
    $path = __DIR__ . '/../' . $ev['source_link'];
    if (strpos($ev['source_link'], 'uploads/evidence/') === 0 && is_file($path)) unlink($path);
    json_response(['ok' => true]);
}

// ---------- offender profiles (police only) ----------

if ($action === 'offender_save') {
    require_role('POLICE_OFFICER', true);
    $id = (int) ($_POST['id'] ?? 0);
    $f = offender_input();
    if ($id > 0 && !db_select_one($conn, 'SELECT offender_id FROM offenders WHERE offender_id = ?', 'i', [$id])) fail('Offender profile not found.', 404);

    $link_incident = null;
    $link_role = $_POST['role'] ?? 'ALLEGED_OFFENDER';
    if ($id === 0 && (int) ($_POST['incident_id'] ?? 0) > 0) {
        $link_incident = find_visible_incident($conn, (int) $_POST['incident_id']);
        if (!$link_incident || !can_edit_incident($link_incident)) fail('People can only be linked while the incident is open.', 403);
        if (!in_array($link_role, ['ALLEGED_OFFENDER', 'ACCOMPLICE', 'SUSPECT'], true)) fail('Choose a valid role.');
    }

    // Duplicate check with the stored procedure. The user can still save by confirming "different person".
    if ($f['birth_date'] !== '' && empty($_POST['confirm_new'])) {
        $dups = find_duplicate_offenders($conn, $f['first_name'], $f['last_name'], $f['birth_date'], $id);
        if ($dups) {
            json_response(['ok' => false, 'error' => 'A profile with the same name and birth date already exists.', 'duplicates' => $dups], 409);
        }
    }
    $v = array_map('nullable', $f);
    if ($id > 0) {
        db_execute($conn, 'UPDATE offenders SET first_name = ?, middle_name = ?, last_name = ?, alias = ?, birth_date = ?, sex = ?, address = ? WHERE offender_id = ?',
            'sssssssi', [$v['first_name'], $v['middle_name'], $v['last_name'], $v['alias'], $v['birth_date'], $v['sex'], $v['address'], $id]);
        audit($conn, 'UPDATE', 'offenders', $id);
        json_response(['ok' => true, 'id' => $id]);
    }
    db_execute($conn, 'INSERT INTO offenders (first_name, middle_name, last_name, alias, birth_date, sex, address) VALUES (?, ?, ?, ?, ?, ?, ?)',
        'sssssss', [$v['first_name'], $v['middle_name'], $v['last_name'], $v['alias'], $v['birth_date'], $v['sex'], $v['address']]);
    $new_id = $conn->insert_id;
    audit($conn, 'CREATE', 'offenders', $new_id);
    if ($link_incident) {
        db_execute($conn, 'INSERT INTO incident_offenders (incident_id, offender_id, role) VALUES (?, ?, ?)', 'iis', [$link_incident['incident_id'], $new_id, $link_role]);
        audit($conn, 'CREATE', 'incident_offenders', $conn->insert_id, ['incident_id' => (int) $link_incident['incident_id'], 'offender_id' => $new_id]);
    }
    json_response(['ok' => true, 'id' => $new_id]);
}

if ($action === 'offender_delete') {
    require_role('POLICE_OFFICER', true);
    $id = (int) ($_POST['id'] ?? 0);
    $links = db_select_one($conn, 'SELECT COUNT(*) AS total FROM incident_offenders WHERE offender_id = ?', 'i', [$id]);
    if ($links['total'] > 0) fail('This profile is linked to incidents and cannot be deleted.');
    if (db_execute($conn, 'DELETE FROM offenders WHERE offender_id = ?', 'i', [$id]) < 1) fail('Offender profile not found.', 404);
    audit($conn, 'DELETE', 'offenders', $id);
    json_response(['ok' => true]);
}

// ---------- disputes ----------

if ($action === 'dispute_create') {
    require_role(['POLICE_OFFICER', 'SHELTER_STAFF'], true);
    $link = db_select_one($conn, 'SELECT incident_offender_id, incident_id FROM incident_offenders WHERE incident_offender_id = ?', 'i', [(int) ($_POST['link_id'] ?? 0)]);
    if (!$link || !find_visible_incident($conn, (int) $link['incident_id'])) fail('Choose a person on an incident first.', 404);
    $reason = trim($_POST['reason'] ?? '');
    if (mb_strlen($reason) < 15) fail('Explain the reason for the dispute (at least 15 characters).');
    if (mb_strlen($reason) > 5000) fail('The reason is too long (5000 characters max).');
    db_execute($conn, "INSERT INTO disputes (incident_offender_id, submitted_by, dispute_status, reason) VALUES (?, ?, 'Submitted', ?)", 'iis',
        [$link['incident_offender_id'], $_SESSION['user_id'], $reason]);
    $new_id = $conn->insert_id;
    audit($conn, 'CREATE', 'disputes', $new_id, ['incident_offender_id' => (int) $link['incident_offender_id']]);
    json_response(['ok' => true, 'id' => $new_id]);
}

if ($action === 'dispute_update') {
    require_role(['POLICE_OFFICER', 'SHELTER_STAFF'], true);
    $id = (int) ($_POST['id'] ?? 0);
    $dispute = find_visible_dispute($conn, $id);
    if (!$dispute || (int) $dispute['submitted_by'] !== $_SESSION['user_id'] || $dispute['dispute_status'] !== 'Submitted') {
        fail('Only your own disputes that are still "Submitted" can be edited.', 403);
    }
    $reason = trim($_POST['reason'] ?? '');
    if (mb_strlen($reason) < 15) fail('Explain the reason for the dispute (at least 15 characters).');
    if (mb_strlen($reason) > 5000) fail('The reason is too long (5000 characters max).');
    db_execute($conn, 'UPDATE disputes SET reason = ? WHERE dispute_id = ?', 'si', [$reason, $id]);
    audit($conn, 'UPDATE', 'disputes', $id, ['fields' => ['reason']]);
    json_response(['ok' => true]);
}

if ($action === 'dispute_delete') {
    require_role(['POLICE_OFFICER', 'SHELTER_STAFF'], true);
    $id = (int) ($_POST['id'] ?? 0);
    $deleted = db_execute($conn, "DELETE FROM disputes WHERE dispute_id = ? AND submitted_by = ? AND dispute_status = 'Submitted'", 'ii', [$id, $_SESSION['user_id']]);
    if (!$deleted) fail('This dispute can no longer be withdrawn.', 403);
    audit($conn, 'DELETE', 'disputes', $id);
    json_response(['ok' => true]);
}

if ($action === 'dispute_start' || $action === 'dispute_decide') {
    require_role('REVIEWER', true);
    $id = (int) ($_POST['id'] ?? 0);
    $dispute = find_visible_dispute($conn, $id);
    if (!$dispute) fail('Dispute not found.', 404);
    $status = $dispute['dispute_status'];
    if ($action === 'dispute_start') {
        if ($status !== 'Submitted') fail('This dispute is already being reviewed.');
        db_execute($conn, "UPDATE disputes SET dispute_status = 'Under Review', reviewed_by = ? WHERE dispute_id = ?", 'ii', [$_SESSION['user_id'], $id]);
        audit($conn, 'UPDATE', 'disputes', $id, ['status_from' => $status, 'status_to' => 'Under Review']);
        json_response(['ok' => true]);
    }
    $decision = $_POST['decision'] ?? '';
    $resolution = trim($_POST['resolution'] ?? '');
    if (!in_array($decision, ['Upheld', 'Amended', 'Rejected'], true) || $status !== 'Under Review') fail('This dispute cannot be decided right now.');
    if (mb_strlen($resolution) < 10) fail('Write the reason for your decision (at least 10 characters).');
    db_execute($conn, 'UPDATE disputes SET dispute_status = ?, resolution = ?, reviewed_by = ?, reviewed_at = NOW() WHERE dispute_id = ?', 'ssii',
        [$decision, $resolution, $_SESSION['user_id'], $id]);
    if ($decision === 'Upheld') {
        db_execute($conn, "UPDATE incident_offenders SET outcome = 'Cleared on appeal' WHERE incident_offender_id = ?", 'i', [$dispute['incident_offender_id']]);
    }
    audit($conn, 'UPDATE', 'disputes', $id, ['status_from' => $status, 'status_to' => $decision]);
    json_response(['ok' => true]);
}

// ---------- offense types (admin only) ----------

if ($action === 'offense_save') {
    require_role('ADMIN', true);
    $id = (int) ($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $sev = (int) ($_POST['severity'] ?? 0);
    if ($name === '' || mb_strlen($name) > 100) fail('Enter a name (up to 100 characters).');
    if ($sev < 1 || $sev > 5) fail('Severity must be from 1 to 5.');
    if (db_select_one($conn, 'SELECT offense_type_id FROM offense_types WHERE name = ? AND offense_type_id <> ?', 'si', [$name, $id])) fail('An offense type with this name already exists.');
    if ($id > 0) {
        db_execute($conn, 'UPDATE offense_types SET name = ?, description = ?, severity_level = ? WHERE offense_type_id = ?', 'ssii', [$name, nullable($desc), $sev, $id]);
        audit($conn, 'UPDATE', 'offense_types', $id, ['severity_level' => $sev]);
    } else {
        db_execute($conn, 'INSERT INTO offense_types (name, description, severity_level) VALUES (?, ?, ?)', 'ssi', [$name, nullable($desc), $sev]);
        audit($conn, 'CREATE', 'offense_types', $conn->insert_id);
    }
    json_response(['ok' => true]);
}

if ($action === 'offense_delete') {
    require_role('ADMIN', true);
    $id = (int) ($_POST['id'] ?? 0);
    $used = db_select_one($conn, 'SELECT COUNT(*) AS total FROM incidents WHERE offense_type_id = ?', 'i', [$id]);
    if ($used['total'] > 0) fail('This offense type is used by ' . $used['total'] . ' incident(s) and cannot be deleted.');
    if (db_execute($conn, 'DELETE FROM offense_types WHERE offense_type_id = ?', 'i', [$id]) < 1) fail('Offense type not found.', 404);
    audit($conn, 'DELETE', 'offense_types', $id);
    json_response(['ok' => true]);
}

// kept for older copies of the page
if ($action === 'offense_severity') {
    require_role('ADMIN', true);
    $sev = (int) ($_POST['severity'] ?? 0);
    if ($sev < 1 || $sev > 5) fail('Severity must be from 1 to 5.');
    db_execute($conn, 'UPDATE offense_types SET severity_level = ? WHERE offense_type_id = ?', 'ii', [$sev, (int) ($_POST['id'] ?? 0)]);
    audit($conn, 'UPDATE', 'offense_types', (int) ($_POST['id'] ?? 0), ['severity_level' => $sev]);
    json_response(['ok' => true]);
}

// ---------- my account ----------

if ($action === 'account_profile') {
    $name = trim($_POST['full_name'] ?? '');
    $org = trim($_POST['organization_name'] ?? '');
    if ($name === '' || mb_strlen($name) > 100) fail('Enter your full name (up to 100 characters).');
    if (mb_strlen($org) > 100) fail('Organization name is too long.');
    db_execute($conn, 'UPDATE users SET full_name = ?, organization_name = ?, updated_at = NOW() WHERE user_id = ?', 'ssi', [$name, nullable($org), $_SESSION['user_id']]);
    $_SESSION['full_name'] = $name;
    $_SESSION['organization_name'] = nullable($org);
    audit($conn, 'UPDATE', 'users', $_SESSION['user_id'], ['fields' => ['full_name', 'organization_name']]);
    json_response(['ok' => true]);
}

if ($action === 'account_password') {
    $row = db_select_one($conn, 'SELECT password_hash FROM users WHERE user_id = ?', 'i', [$_SESSION['user_id']]);
    $new = $_POST['new_password'] ?? '';
    if (!password_verify($_POST['current_password'] ?? '', $row['password_hash'])) fail('Your current password is incorrect.');
    if (!strong_password($new)) fail('The new password needs at least 8 characters with a letter and a number.');
    if ($new !== ($_POST['confirm_password'] ?? '')) fail('The new passwords do not match.');
    db_execute($conn, 'UPDATE users SET password_hash = ?, updated_at = NOW() WHERE user_id = ?', 'si', [password_hash($new, PASSWORD_DEFAULT), $_SESSION['user_id']]);
    $keep = $_SESSION['csrf_token'];
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = $keep;
    audit($conn, 'UPDATE', 'users', $_SESSION['user_id'], ['fields' => ['password']]);
    json_response(['ok' => true]);
}

fail('Unknown action.', 400);
