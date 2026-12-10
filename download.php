<?php
// Sends an evidence file to a user who is allowed to see the incident.
require_once 'includes/auth.php';
require_login();

$evidence = db_select_one(
    $conn,
    'SELECT evidence_id, incident_id, source_link, media_type FROM evidence WHERE evidence_id = ?',
    'i',
    [(int) ($_GET['id'] ?? 0)]
);
if (!$evidence || !find_visible_incident($conn, (int) $evidence['incident_id'])) {
    http_response_code(404);
    exit('File not found.');
}

// Only serve files inside uploads/evidence (protects against ../ tricks).
$base = realpath(UPLOAD_DIR);
$path = realpath(__DIR__ . '/' . $evidence['source_link']);
if ($path === false || $base === false || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0) {
    http_response_code(404);
    $page_title = 'File not available';
    require 'includes/header.php';
    echo '<h1>File not available</h1><p>This record points to <code>' . e($evidence['source_link'])
        . '</code>, which is not stored on this server. The sample data only has the file details, not the files.</p>'
        . '<p><a href="incident_view.php?id=' . (int) $evidence['incident_id'] . '">Back to the incident</a></p>';
    require 'includes/footer.php';
    exit;
}

audit($conn, 'VIEW', 'evidence', $evidence['evidence_id']);

header('Content-Type: ' . $evidence['media_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . basename($path) . '"');
header('X-Content-Type-Options: nosniff');
readfile($path);
