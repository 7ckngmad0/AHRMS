<?php
require_once __DIR__ . '/config.php';

// Make mysqli throw exceptions so errors are not silently ignored.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $ex) {
    http_response_code(500);
    exit('Could not connect to the database. Check that MySQL is running in XAMPP '
        . 'and that the ahrms database has been imported.');
}

// Helper: run a prepared SELECT and return all rows as arrays.
// $types is the bind_param type string, e.g. "is" for (int, string).
function db_select($conn, $sql, $types = '', $params = [])
{
    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

// Same as db_select but returns only the first row (or null).
function db_select_one($conn, $sql, $types = '', $params = [])
{
    $rows = db_select($conn, $sql, $types, $params);
    return $rows ? $rows[0] : null;
}

// Helper: run a prepared INSERT / UPDATE / DELETE.
// Returns the number of affected rows.
function db_execute($conn, $sql, $types = '', $params = [])
{
    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();
    return $affected;
}
