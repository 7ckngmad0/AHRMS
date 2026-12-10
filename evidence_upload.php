<?php
require_once 'includes/auth.php';
require_role(['POLICE_OFFICER', 'SHELTER_STAFF']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('incidents.php');
}
check_csrf();

$incident_id = (int) ($_POST['incident_id'] ?? 0);
$incident = find_visible_incident($conn, $incident_id);
if (!$incident || !can_add_evidence($incident)) {
    set_flash('danger', 'You cannot add evidence to this incident.');
    redirect('incidents.php');
}
$back = 'incident_view.php?id=' . $incident_id;

$caption = trim($_POST['caption'] ?? '');
$file = $_FILES['evidence_file'] ?? null;

if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
    set_flash('danger', 'Choose a file to upload.');
    redirect($back);
}
if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > MAX_UPLOAD_SIZE) {
    set_flash('danger', 'The upload failed. Files must be 5 MB or smaller.');
    redirect($back);
}
if (mb_strlen($caption) > 500) {
    set_flash('danger', 'The caption can be up to 500 characters.');
    redirect($back);
}

// Check the real file type from its contents, not the name the user gave it.
$allowed = [
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'application/pdf' => 'pdf',
    'video/mp4'       => 'mp4',
];
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file['tmp_name']);
if (!isset($allowed[$mime])) {
    set_flash('danger', 'Only JPG, PNG, PDF and MP4 files are accepted.');
    redirect($back);
}

// Save under uploads/evidence/INC-2026-0061/ with a random file name.
$folder = UPLOAD_DIR . $incident['incident_no'] . '/';
if (!is_dir($folder)) {
    mkdir($folder, 0755, true);
}
$filename = 'EV-' . date('Ymd') . '-' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
if (!move_uploaded_file($file['tmp_name'], $folder . $filename)) {
    set_flash('danger', 'The file could not be saved on the server.');
    redirect($back);
}

$source_link = 'uploads/evidence/' . $incident['incident_no'] . '/' . $filename;
db_execute(
    $conn,
    'INSERT INTO evidence (incident_id, uploaded_by, source_link, media_type, caption) VALUES (?, ?, ?, ?, ?)',
    'iisss',
    [$incident_id, $_SESSION['user_id'], $source_link, $mime, $caption === '' ? null : $caption]
);
audit($conn, 'CREATE', 'evidence', $conn->insert_id, ['incident_id' => $incident_id, 'media_type' => $mime]);

set_flash('success', 'Evidence uploaded.');
redirect($back);
