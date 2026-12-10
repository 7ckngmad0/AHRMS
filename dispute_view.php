<?php
require_once 'includes/auth.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
$dispute = find_visible_dispute($conn, $id);
if (!$dispute) {
    set_flash('warning', 'Dispute not found.');
    redirect('disputes.php');
}

$is_reviewer = has_role('REVIEWER');
$is_owner = (int) $dispute['submitted_by'] === $_SESSION['user_id'];
$status = $dispute['dispute_status'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $is_reviewer) {
    check_csrf();
    $action = $_POST['action'] ?? '';
    $resolution = trim($_POST['resolution'] ?? '');

    if ($action === 'start' && $status === 'Submitted') {
        db_execute(
            $conn,
            "UPDATE disputes SET dispute_status = 'Under Review', reviewed_by = ? WHERE dispute_id = ?",
            'ii',
            [$_SESSION['user_id'], $id]
        );
        audit($conn, 'UPDATE', 'disputes', $id, ['status_from' => $status, 'status_to' => 'Under Review']);
        set_flash('success', 'Review started.');
        redirect('dispute_view.php?id=' . $id);
    }

    if (in_array($action, ['Upheld', 'Amended', 'Rejected'], true) && $status === 'Under Review') {
        if (mb_strlen($resolution) < 10) {
            $error = 'Write the reason for your decision (at least 10 characters).';
        } else {
            db_execute(
                $conn,
                'UPDATE disputes SET dispute_status = ?, resolution = ?, reviewed_by = ?, reviewed_at = NOW() WHERE dispute_id = ?',
                'ssii',
                [$action, $resolution, $_SESSION['user_id'], $id]
            );
            // An upheld dispute clears the person on that incident.
            if ($action === 'Upheld') {
                db_execute(
                    $conn,
                    "UPDATE incident_offenders SET outcome = 'Cleared on appeal' WHERE incident_offender_id = ?",
                    'i',
                    [$dispute['incident_offender_id']]
                );
            }
            audit($conn, 'UPDATE', 'disputes', $id, ['status_from' => $status, 'status_to' => $action]);
            set_flash('success', 'Decision saved: ' . $action . '.');
            redirect('dispute_view.php?id=' . $id);
        }
    }
}

$page_title = 'Dispute ' . $id;
$active = 'disputes';
require 'includes/header.php';
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="disputes.php">Disputes</a></li>
        <li class="breadcrumb-item active" aria-current="page">Dispute <?= $id ?></li>
    </ol>
</nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <h1 class="mb-0">Dispute <?= $id ?> <?= status_badge($status) ?></h1>
    <?php if ($is_owner && $status === 'Submitted'): ?>
        <div class="d-flex gap-2">
            <a href="dispute_form.php?id=<?= $id ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
            <form method="post" action="dispute_delete.php" data-confirm="Withdraw this dispute?">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <button class="btn btn-sm btn-outline-danger">Withdraw</button>
            </form>
        </div>
    <?php endif; ?>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Incident</dt>
                    <dd class="col-sm-8"><a href="incident_view.php?id=<?= (int) $dispute['incident_id'] ?>"><?= e($dispute['incident_no']) ?></a>
                        <?= status_badge($dispute['incident_status']) ?></dd>
                    <dt class="col-sm-4">Person</dt>
                    <dd class="col-sm-8"><?= e($dispute['first_name'] . ' ' . $dispute['last_name']) ?> (<?= e(status_label($dispute['link_role'])) ?>)</dd>
                    <dt class="col-sm-4">Current outcome</dt>
                    <dd class="col-sm-8"><?= e($dispute['outcome'] ?? '-') ?></dd>
                    <dt class="col-sm-4">Filed by</dt>
                    <dd class="col-sm-8"><?= e($dispute['submitter_name']) ?>, <?= e($dispute['submitter_org']) ?><br>
                        <span class="small text-muted"><?= e(format_date($dispute['submitted_at'], true)) ?></span></dd>
                    <dt class="col-sm-4">Reviewer</dt>
                    <dd class="col-sm-8 mb-0"><?= e($dispute['reviewer_name'] ?? 'Not assigned yet') ?>
                        <?php if ($dispute['reviewed_at']): ?><br><span class="small text-muted">Decided <?= e(format_date($dispute['reviewed_at'], true)) ?></span><?php endif; ?></dd>
                </dl>
            </div>
        </div>
        <div class="card mb-3">
            <div class="card-header">Reason</div>
            <div class="card-body"><?= nl2br(e($dispute['reason'])) ?></div>
        </div>
        <div class="card mb-3">
            <div class="card-header">Decision</div>
            <div class="card-body">
                <?= $dispute['resolution'] ? nl2br(e($dispute['resolution'])) : '<span class="text-muted">No decision yet.</span>' ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <?php if ($is_reviewer && $status === 'Submitted'): ?>
            <div class="card">
                <div class="card-header">Review</div>
                <div class="card-body">
                    <p class="small">Start the review to assign this dispute to yourself.</p>
                    <form method="post">
                        <?= csrf_field() ?>
                        <button class="btn btn-primary" name="action" value="start">Start review</button>
                    </form>
                </div>
            </div>
        <?php elseif ($is_reviewer && $status === 'Under Review'): ?>
            <div class="card">
                <div class="card-header">Record a decision</div>
                <div class="card-body">
                    <?php if ($error): ?>
                        <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
                    <?php endif; ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label for="resolution" class="form-label">Reason for the decision</label>
                            <textarea id="resolution" name="resolution" rows="5" class="form-control" required><?= e($_POST['resolution'] ?? '') ?></textarea>
                        </div>
                        <ul class="small text-muted ps-3">
                            <li><strong>Upheld</strong>: the person is cleared on this incident.</li>
                            <li><strong>Amended</strong>: the record was corrected, the link stays.</li>
                            <li><strong>Rejected</strong>: no change to the record.</li>
                        </ul>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-success" name="action" value="Upheld">Uphold</button>
                            <button class="btn btn-primary" name="action" value="Amended">Amend</button>
                            <button class="btn btn-outline-danger" name="action" value="Rejected">Reject</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
