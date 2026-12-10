<?php
require_once 'includes/auth.php';
require_login();

$where = ['1=1'];
$types = '';
$params = [];

$status = $_GET['status'] ?? '';
if ($status === 'open') {
    $where[] = "d.dispute_status IN ('Submitted', 'Under Review')";
} elseif (in_array($status, DISPUTE_STATUSES, true)) {
    $where[] = 'd.dispute_status = ?';
    $types .= 's';
    $params[] = $status;
}

$link = (int) ($_GET['link'] ?? 0);
if ($link > 0) {
    $where[] = 'd.incident_offender_id = ?';
    $types .= 'i';
    $params[] = $link;
}

if (has_role('SHELTER_STAFF')) {
    $where[] = 'd.submitted_by = ?';
    $types .= 'i';
    $params[] = $_SESSION['user_id'];
}

$disputes = db_select(
    $conn,
    'SELECT d.dispute_id, d.dispute_status, d.submitted_at, d.reviewed_at,
            i.incident_id, i.incident_no, o.first_name, o.last_name,
            s.full_name AS submitter_name, r.full_name AS reviewer_name
     FROM disputes d
     JOIN incident_offenders io ON io.incident_offender_id = d.incident_offender_id
     JOIN incidents i ON i.incident_id = io.incident_id
     JOIN offenders o ON o.offender_id = io.offender_id
     JOIN users s ON s.user_id = d.submitted_by
     LEFT JOIN users r ON r.user_id = d.reviewed_by
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY FIELD(d.dispute_status, \'Submitted\', \'Under Review\') DESC, d.submitted_at DESC',
    $types,
    $params
);

$page_title = 'Disputes';
$active = 'disputes';
require 'includes/header.php';
?>
<h1 class="mb-2">Disputes</h1>
<p class="text-muted">
    A dispute challenges the link between a person and an incident. To file one, open the incident and use
    "File dispute" next to the person's name.
    <?php if (has_role('SHELTER_STAFF')): ?>You only see the disputes you filed.<?php endif; ?>
    <?php if (has_role('REVIEWER')): ?>Open a dispute to review it and record a decision.<?php endif; ?>
</p>

<form method="get" class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <label for="status" class="form-label mb-0">Status</label>
    <select id="status" name="status" class="form-select w-auto" onchange="this.form.submit()">
        <option value="">All</option>
        <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Open (submitted or under review)</option>
        <?php foreach (DISPUTE_STATUSES as $s): ?>
            <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e($s) ?></option>
        <?php endforeach; ?>
    </select>
    <noscript><button class="btn btn-outline-secondary btn-sm">Filter</button></noscript>
    <?php if ($link): ?><a href="disputes.php" class="small">Show all disputes</a><?php endif; ?>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>#</th><th>Incident</th><th>Person</th><th>Filed by</th><th>Filed on</th><th>Reviewer</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($disputes as $d): ?>
                <tr>
                    <td><a href="dispute_view.php?id=<?= (int) $d['dispute_id'] ?>">Dispute <?= (int) $d['dispute_id'] ?></a></td>
                    <td><a href="incident_view.php?id=<?= (int) $d['incident_id'] ?>"><?= e($d['incident_no']) ?></a></td>
                    <td><?= e($d['first_name'] . ' ' . $d['last_name']) ?></td>
                    <td><?= e($d['submitter_name']) ?></td>
                    <td><?= e(format_date($d['submitted_at'])) ?></td>
                    <td><?= e($d['reviewer_name'] ?? '-') ?></td>
                    <td><?= status_badge($d['dispute_status']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$disputes): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No disputes found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
