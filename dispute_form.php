<?php
// File a new dispute (dispute_form.php?link=ID) or edit your own while it is
// still "Submitted" (dispute_form.php?id=ID).
require_once 'includes/auth.php';
require_role(['POLICE_OFFICER', 'SHELTER_STAFF']);

$id = (int) ($_GET['id'] ?? 0);
$is_edit = $id > 0;

if ($is_edit) {
    $dispute = find_visible_dispute($conn, $id);
    if (!$dispute || (int) $dispute['submitted_by'] !== $_SESSION['user_id'] || $dispute['dispute_status'] !== 'Submitted') {
        set_flash('danger', 'Only your own disputes that are still "Submitted" can be edited.');
        redirect('disputes.php');
    }
    $link = $dispute;
    $reason = $dispute['reason'];
} else {
    $link = db_select_one(
        $conn,
        'SELECT io.incident_offender_id, io.incident_id, io.role AS link_role, i.incident_no, o.first_name, o.last_name
         FROM incident_offenders io
         JOIN incidents i ON i.incident_id = io.incident_id
         JOIN offenders o ON o.offender_id = io.offender_id
         WHERE io.incident_offender_id = ?',
        'i',
        [(int) ($_GET['link'] ?? 0)]
    );
    if (!$link || !find_visible_incident($conn, (int) $link['incident_id'])) {
        set_flash('warning', 'Choose a person on an incident first.');
        redirect('incidents.php');
    }
    $reason = '';
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $reason = trim($_POST['reason'] ?? '');

    if (mb_strlen($reason) < 15) {
        $error = 'Explain the reason for the dispute (at least 15 characters).';
    } elseif (mb_strlen($reason) > 5000) {
        $error = 'The reason is too long (5000 characters max).';
    } elseif ($is_edit) {
        db_execute($conn, 'UPDATE disputes SET reason = ? WHERE dispute_id = ?', 'si', [$reason, $id]);
        audit($conn, 'UPDATE', 'disputes', $id, ['fields' => ['reason']]);
        set_flash('success', 'Dispute updated.');
        redirect('dispute_view.php?id=' . $id);
    } else {
        db_execute(
            $conn,
            "INSERT INTO disputes (incident_offender_id, submitted_by, dispute_status, reason) VALUES (?, ?, 'Submitted', ?)",
            'iis',
            [$link['incident_offender_id'], $_SESSION['user_id'], $reason]
        );
        $new_id = $conn->insert_id;
        audit($conn, 'CREATE', 'disputes', $new_id, ['incident_offender_id' => (int) $link['incident_offender_id']]);
        set_flash('success', 'Dispute filed. A reviewer will look at it.');
        redirect('dispute_view.php?id=' . $new_id);
    }
}

$page_title = $is_edit ? 'Edit dispute' : 'File a dispute';
$active = 'disputes';
require 'includes/header.php';
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="disputes.php">Disputes</a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= $is_edit ? 'Edit' : 'New' ?></li>
    </ol>
</nav>
<h1 class="mb-3"><?= e($page_title) ?></h1>
<div class="card" style="max-width: 760px">
    <div class="card-body">
        <p>
            <strong>Incident:</strong>
            <a href="incident_view.php?id=<?= (int) $link['incident_id'] ?>"><?= e($link['incident_no']) ?></a><br>
            <strong>Person:</strong> <?= e($link['first_name'] . ' ' . $link['last_name']) ?>
            (<?= e(status_label($link['link_role'])) ?>)
        </p>
        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label for="reason" class="form-label">Reason</label>
                <textarea id="reason" name="reason" rows="6" class="form-control" required><?= e($reason) ?></textarea>
                <div class="form-text">Say what is wrong with the record and what documents support it.</div>
            </div>
            <button class="btn btn-primary"><?= $is_edit ? 'Save changes' : 'Submit dispute' ?></button>
            <a href="<?= $is_edit ? 'dispute_view.php?id=' . $id : 'incident_view.php?id=' . (int) $link['incident_id'] ?>"
               class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
