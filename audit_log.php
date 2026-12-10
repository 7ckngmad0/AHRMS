<?php
// Admin only: read-only list of audit events with filters and pages.
require_once 'includes/auth.php';
require_role('ADMIN');

$per_page = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = ['1=1'];
$types = '';
$params = [];

$action = $_GET['action'] ?? '';
if ($action !== '') {
    $where[] = 'a.action = ?';
    $types .= 's';
    $params[] = $action;
}
$entity = $_GET['entity'] ?? '';
if ($entity !== '') {
    $where[] = 'a.entity_type = ?';
    $types .= 's';
    $params[] = $entity;
}
$user_q = trim($_GET['user'] ?? '');
if ($user_q !== '') {
    $where[] = 'u.full_name LIKE ?';
    $types .= 's';
    $params[] = '%' . $user_q . '%';
}
$where_sql = implode(' AND ', $where);

$total = db_select_one(
    $conn,
    "SELECT COUNT(*) AS total FROM audit_logs a LEFT JOIN users u ON u.user_id = a.user_id WHERE $where_sql",
    $types,
    $params
)['total'];
$pages = max(1, (int) ceil($total / $per_page));
$page = min($page, $pages);
$offset = ($page - 1) * $per_page;

$logs = db_select(
    $conn,
    "SELECT a.log_id, a.logged_at, a.action, a.entity_type, a.entity_id, a.details_json, u.full_name
     FROM audit_logs a LEFT JOIN users u ON u.user_id = a.user_id
     WHERE $where_sql
     ORDER BY a.log_id DESC LIMIT ? OFFSET ?",
    $types . 'ii',
    array_merge($params, [$per_page, $offset])
);

$actions = array_column(db_select($conn, 'SELECT DISTINCT action FROM audit_logs ORDER BY action'), 'action');
$entities = array_column(db_select($conn, 'SELECT DISTINCT entity_type FROM audit_logs ORDER BY entity_type'), 'entity_type');

// Keep the filters in the pagination links.
function page_link($number)
{
    $query = $_GET;
    $query['page'] = $number;
    return 'audit_log.php?' . http_build_query($query);
}

$page_title = 'Audit log';
$active = 'audit_log';
require 'includes/header.php';
?>
<h1 class="mb-2">Audit log</h1>
<p class="text-muted">Every login, view and change is recorded here. Entries cannot be edited or deleted from the app.</p>

<form method="get" class="card card-body mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-3">
            <label for="action" class="form-label small mb-1">Action</label>
            <select id="action" name="action" class="form-select">
                <option value="">All</option>
                <?php foreach ($actions as $a): ?>
                    <option <?= $action === $a ? 'selected' : '' ?>><?= e($a) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label for="entity" class="form-label small mb-1">Table</label>
            <select id="entity" name="entity" class="form-select">
                <option value="">All</option>
                <?php foreach ($entities as $en): ?>
                    <option <?= $entity === $en ? 'selected' : '' ?>><?= e($en) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label for="user" class="form-label small mb-1">User</label>
            <input type="search" id="user" name="user" class="form-control" value="<?= e($user_q) ?>">
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button class="btn btn-primary">Filter</button>
            <a href="audit_log.php" class="btn btn-outline-secondary">Clear</a>
        </div>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>ID</th><th>Time</th><th>User</th><th>Action</th><th>Record</th><th>Details</th></tr></thead>
            <tbody>
            <?php foreach ($logs as $log): ?>
                <tr>
                    <td><?= (int) $log['log_id'] ?></td>
                    <td class="small text-nowrap"><?= e(format_date($log['logged_at'], true)) ?></td>
                    <td><?= e($log['full_name'] ?? 'Unknown / system') ?></td>
                    <td><span class="badge text-bg-light border"><?= e($log['action']) ?></span></td>
                    <td class="small"><?= e($log['entity_type']) ?><?= $log['entity_id'] !== null ? ' #' . e($log['entity_id']) : '' ?></td>
                    <td><?php if ($log['details_json']): ?><pre class="details"><?= e($log['details_json']) ?></pre><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$logs): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No entries match.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="small text-muted"><?= (int) $total ?> entries, page <?= $page ?> of <?= $pages ?></span>
        <nav aria-label="Audit log pages">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e(page_link($page - 1)) ?>">Previous</a></li>
                <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e(page_link($page + 1)) ?>">Next</a></li>
            </ul>
        </nav>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
