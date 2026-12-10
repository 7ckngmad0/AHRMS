<?php
require_once 'includes/auth.php';
require_role(['ADMIN', 'POLICE_OFFICER', 'REVIEWER']);

$id = (int) ($_GET['id'] ?? 0);
$offender = db_select_one($conn, 'SELECT * FROM offenders WHERE offender_id = ?', 'i', [$id]);
if (!$offender) {
    set_flash('warning', 'Offender profile not found.');
    redirect('offenders.php');
}
audit($conn, 'VIEW', 'offenders', $id);

$incidents = db_select(
    $conn,
    'SELECT i.incident_id, i.incident_no, i.incident_date, i.location, i.status, ot.name AS offense_name,
            io.incident_offender_id, io.role, io.outcome
     FROM incident_offenders io
     JOIN incidents i ON i.incident_id = io.incident_id
     JOIN offense_types ot ON ot.offense_type_id = i.offense_type_id
     WHERE io.offender_id = ?
     ORDER BY i.incident_date DESC',
    'i',
    [$id]
);

$full_name = trim($offender['first_name'] . ' ' . ($offender['middle_name'] ?? '') . ' ' . $offender['last_name']);
$sex_labels = ['M' => 'Male', 'F' => 'Female', 'O' => 'Other'];

$page_title = $full_name;
$active = 'offenders';
require 'includes/header.php';
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="offenders.php">Offenders</a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= e($full_name) ?></li>
    </ol>
</nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <h1 class="mb-0"><?= e($full_name) ?></h1>
    <?php if (has_role('POLICE_OFFICER')): ?>
        <div class="d-flex gap-2">
            <a href="offender_form.php?id=<?= $id ?>" class="btn btn-sm btn-outline-secondary">Edit profile</a>
            <?php if (!$incidents): ?>
                <form method="post" action="offender_delete.php" data-confirm="Delete this offender profile?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button class="btn btn-sm btn-outline-danger">Delete</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div class="card mb-3">
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-3">Alias</dt><dd class="col-sm-9"><?= e($offender['alias'] ?? '-') ?></dd>
            <dt class="col-sm-3">Birth date</dt><dd class="col-sm-9"><?= e($offender['birth_date'] ? format_date($offender['birth_date']) : '-') ?></dd>
            <dt class="col-sm-3">Sex</dt><dd class="col-sm-9"><?= e($sex_labels[$offender['sex']] ?? '-') ?></dd>
            <dt class="col-sm-3">Last known address</dt><dd class="col-sm-9 mb-0"><?= e($offender['address'] ?? '-') ?></dd>
        </dl>
    </div>
</div>

<div class="card">
    <div class="card-header">Linked incidents (<?= count($incidents) ?>)</div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>Incident</th><th>Date</th><th>Offense</th><th>Role</th><th>Outcome</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($incidents as $inc): ?>
                <tr>
                    <td><a href="incident_view.php?id=<?= (int) $inc['incident_id'] ?>"><?= e($inc['incident_no']) ?></a></td>
                    <td><?= e(format_date($inc['incident_date'])) ?></td>
                    <td><?= e($inc['offense_name']) ?></td>
                    <td><?= e(status_label($inc['role'])) ?></td>
                    <td><?= e($inc['outcome'] ?? '-') ?></td>
                    <td><?= status_badge($inc['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$incidents): ?>
                <tr><td colspan="6" class="text-center text-muted py-3">Not linked to any incident.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
