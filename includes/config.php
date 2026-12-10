<?php
// Database settings. These are the XAMPP defaults (user "root", no password).
// Change them here if your MySQL setup is different.
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'ahrms');

// Log the user out after 30 minutes without activity.
define('SESSION_TIMEOUT', 30 * 60);

// Evidence files are saved here. The folder has an .htaccess file that blocks
// direct access, so files can only be opened through download.php.
define('UPLOAD_DIR', __DIR__ . '/../uploads/evidence/');
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5 MB

date_default_timezone_set('Asia/Manila');
