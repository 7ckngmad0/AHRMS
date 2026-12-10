<?php
require_once 'includes/auth.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
$incident = find_visible_incident($conn, $id);
if (!$incident) {
    http_response_code(404);
    set_flash('warning', 'That incident does not exist or you do not have access to it.');
    redirect('incidents.php');
}

// Viewing a record is logged, as required by the project outline.
audit($conn, 'VIEW', 'incidents', $id);

$people = db_select(
    $conn,
    "SELECT io.incident_offender_id, io.role, io.outcome, o.offender_id, o.first_name, o.last_name, o.alias,
            (SELECT COUNT(*) FROM disputes d WHERE d.incident_offender_id = io.incident_offender_id) AS dispute_count
     FROM incident_offenders io
     JOIN offenders o ON o.offender_id = io.offender_id
     WHERE io.incident_id = ?
     ORDER BY io.incident_offender_id",
    'i',
    [$id]
);

$animals = db_select(
    $conn,
    'SELECT incident_animal_id, species, name, condition_outcome FROM incident_animals WHERE incident_id = ? ORDER BY incident_animal_id',
    'i',
    [$id]
);

$evidence = db_select(
    $conn,
    'SELECT e.evidence_id, e.source_link, e.media_type, e.caption, e.uploaded_at, e.uploaded_by, u.full_name
     FROM evidence e JOIN users u ON u.user_id = e.uploaded_by
     WHERE e.incident_id = ? ORDER BY e.uploaded_at',
    'i',
    [$id]
);

$user_id = $_SESSION['user_id'];
$is_police = has_role('POLICE_OFFICER');
$can_edit = can_edit_incident($incident);
$can_add_evidence = can_add_evidence($incident);
$status_changes = allowed_status_changes($incident);
$can_link_people = $is_police && $can_edit;
$can_dispute = has_role('POLICE_OFFICER', 'SHELTER_STAFF');
$can_delete = $incident['status'] === 'REPORTED'
    && (has_role('ADMIN') || (int) $incident['reported_by'] === $user_id);

// Shelter staff from other organizations do not see the narrative.
$show_narrative = !has_role('SHELTER_STAFF') || $incident['reporter_org'] === $_SESSION['organization_name'];

$page_title = $incident['incident_no'];
$active = 'incidents';
$page_scripts = ['incident_view.js'];
require 'includes/header.php';
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="incidents.php">Incidents</a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= e($incident['incident_no']) ?></li>
    </ol>
</nav>

<div id="messages"></div>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="mb-1"><?= e($incident['incident_no']) ?> <?= status_badge($incident['status']) ?></h1>
        <div class="text-muted">
            <?= e($incident['offense_name']) ?>
            &middot; severity <span class="sev sev-<?= (int) $incident['severity_level'] ?>"><?= (int) $incident['severity_level'] ?></span>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php foreach ($status_changes as $new_status): ?>
            <button type="button" class="btn btn-sm <?= $new_status === 'DISMISSED' ? 'btn-outline-danger' : 'btn-outline-primary' ?> js-status"
                    data-id="<?= $id ?>" data-status="<?= e($new_status) ?>">
                Mark as <?= e(status_label($new_status)) ?>
            </button>
        <?php endforeach; ?>
        <?php if ($can_edit): ?>
            <a href="incident_form.php?id=<?= $id ?>" class="btn btn-sm btn-outline-secondary">Edit details</a>
        <?php endif; ?>
        <?php if ($can_delete): ?>
            <form method="post" action="incident_delete.php" data-confirm="Delete <?= e($incident['incident_no']) ?>? This cannot be undone.">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <button class="btn btn-sm btn-outline-danger">Delete</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Details</div>
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-3">Date of incident</dt>
            <dd class="col-sm-9"><?= e(format_date($incident['incident_date'])) ?></dd>
            <dt class="col-sm-3">Location</dt>
            <dd class="col-sm-9"><?= e($incident['location']) ?></dd>
            <dt class="col-sm-3">Reported by</dt>
            <dd class="col-sm-9"><?= e($incident['reporter_name']) ?>, <?= e($incident['reporter_org']) ?></dd>
            <dt class="col-sm-3">Encoded on</dt>
            <dd class="col-sm-9">
                <?= e(format_date($incident['created_at'], true)) ?>
                <?php if ($incident['updated_at']): ?>
                    <span class="text-muted small">(last updated <?= e(format_date($incident['updated_at'], true)) ?>)</span>
                <?php endif; ?>
            </dd>
            <dt class="col-sm-3">What happened</dt>
            <dd class="col-sm-9 mb-0">
                <?php if ($show_narrative): ?>
                    <?= nl2br(e($incident['description'])) ?>
                <?php else: ?>
                    <span class="restricted">Hidden. Only the reporting organization, police and reviewers can read the narrative.</span>
                <?php endif; ?>
            </dd>
        </dl>
    </div>
</div>

<!-- People involved -->
<div class="card mb-3">
    <div class="card-header">People involved (<?= count($people) ?>)</div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>Name</th><th>Role</th><th>Outcome</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($people as $p): ?>
                <tr>
                    <td>
                        <?php if (has_role('SHELTER_STAFF')): ?>
                            <?= e($p['first_name'] . ' ' . $p['last_name']) ?>
                        <?php else: ?>
                            <a href="offender_view.php?id=<?= (int) $p['offender_id'] ?>"><?= e($p['first_name'] . ' ' . $p['last_name']) ?></a>
                        <?php endif; ?>
                        <?php if ($p['alias']): ?><span class="text-muted small">"<?= e($p['alias']) ?>"</span><?php endif; ?>
                    </td>
                    <td><?= e(status_label($p['role'])) ?></td>
                    <td>
                        <?php if ($is_police): ?>
                            <form class="d-flex gap-1 js-outcome-form" data-link-id="<?= (int) $p['incident_offender_id'] ?>">
                                <label class="visually-hidden" for="outcome<?= (int) $p['incident_offender_id'] ?>">Outcome</label>
                                <input type="text" class="form-control form-control-sm" maxlength="100"
                                       id="outcome<?= (int) $p['incident_offender_id'] ?>"
                                       name="outcome" value="<?= e($p['outcome'] ?? '') ?>" placeholder="e.g. Charges filed">
                                <button class="btn btn-sm btn-outline-secondary">Save</button>
                            </form>
                        <?php else: ?>
                            <?= e($p['outcome'] ?? '-') ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php if ($p['dispute_count'] > 0): ?>
                            <a href="disputes.php?link=<?= (int) $p['incident_offender_id'] ?>" class="small me-2"><?= (int) $p['dispute_count'] ?> dispute(s)</a>
                        <?php endif; ?>
                        <?php if ($can_dispute): ?>
                            <a href="dispute_form.php?link=<?= (int) $p['incident_offender_id'] ?>" class="btn btn-sm btn-outline-secondary">File dispute</a>
                        <?php endif; ?>
                        <?php if ($can_link_people && $p['dispute_count'] == 0): ?>
                            <button type="button" class="btn btn-sm btn-outline-danger js-unlink"
                                    data-link-id="<?= (int) $p['incident_offender_id'] ?>"
                                    data-name="<?= e($p['first_name'] . ' ' . $p['last_name']) ?>">Remove</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$people): ?>
                <tr><td colspan="4" class="text-muted text-center py-3">No one has been linked to this incident yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($can_link_people): ?>
        <div class="card-body border-top">
            <h2 class="h6">Link a person</h2>
            <div class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label for="personSearch" class="form-label small mb-1">Search existing offender profiles</label>
                    <input type="search" id="personSearch" class="form-control" placeholder="Name, alias or birth date (YYYY-MM-DD)">
                </div>
                <div class="col-md-3">
                    <label for="personRole" class="form-label small mb-1">Role in this incident</label>
                    <select id="personRole" class="form-select">
                        <option value="ALLEGED_OFFENDER">Alleged offender</option>
                        <option value="ACCOMPLICE">Accomplice</option>
                        <option value="SUSPECT">Suspect</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <a href="offender_form.php?incident=<?= $id ?>" class="btn btn-outline-secondary w-100">Create a new profile instead</a>
                </div>
            </div>
            <ul class="list-group mt-2" id="personResults" data-incident-id="<?= $id ?>"></ul>
        </div>
    <?php endif; ?>
</div>

<!-- Animals -->
<div class="card mb-3">
    <div class="card-header">Animals (<span id="animalCount"><?= count($animals) ?></span>)</div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>Species</th><th>Name</th><th>Condition / outcome</th><?php if ($can_edit): ?><th></th><?php endif; ?></tr></thead>
            <tbody id="animalRows">
            <?php foreach ($animals as $a): ?>
                <tr>
                    <td><?= e($a['species']) ?></td>
                    <td><?= e($a['name'] ?? '-') ?></td>
                    <td><?= e($a['condition_outcome'] ?? '-') ?></td>
                    <?php if ($can_edit): ?>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-danger js-remove-animal"
                                    data-animal-id="<?= (int) $a['incident_animal_id'] ?>">Remove</button>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (!$animals): ?>
                <tr class="js-empty"><td colspan="4" class="text-muted text-center py-3">No animals recorded yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($can_edit): ?>
        <div class="card-body border-top">
            <form id="animalForm" class="row g-2 align-items-end" data-incident-id="<?= $id ?>" novalidate>
                <div class="col-md-3">
                    <label for="species" class="form-label small mb-1">Species</label>
                    <input type="text" id="species" name="species" class="form-control" maxlength="60" required placeholder="e.g. Dog">
                </div>
                <div class="col-md-3">
                    <label for="animal_name" class="form-label small mb-1">Name (if known)</label>
                    <input type="text" id="animal_name" name="name" class="form-control" maxlength="100">
                </div>
                <div class="col-md-4">
                    <label for="condition_outcome" class="form-label small mb-1">Condition / outcome</label>
                    <input type="text" id="condition_outcome" name="condition_outcome" class="form-control" maxlength="100"
                           placeholder="e.g. In shelter care">
                </div>
                <div class="col-md-2">
                    <button class="btn btn-outline-primary w-100">Add animal</button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

<!-- Evidence -->
<div class="card mb-3">
    <div class="card-header">Evidence (<?= count($evidence) ?>)</div>
    <?php if (!$evidence && in_array($incident['status'], ['VERIFIED', 'CLOSED'], true)): ?>
        <div class="alert alert-warning m-3 mb-0">This incident is <?= e(status_label($incident['status'])) ?> but has no
            evidence files. Ask <?= e($incident['reporter_org']) ?> to upload them.</div>
    <?php endif; ?>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>File</th><th>Type</th><th>Caption</th><th>Uploaded</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($evidence as $ev): ?>
                <tr>
                    <td><a href="download.php?id=<?= (int) $ev['evidence_id'] ?>"><?= e(basename($ev['source_link'])) ?></a></td>
                    <td class="small"><?= e($ev['media_type']) ?></td>
                    <td><?= e($ev['caption'] ?? '') ?></td>
                    <td class="small"><?= e($ev['full_name']) ?><br><span class="text-muted"><?= e(format_date($ev['uploaded_at'], true)) ?></span></td>
                    <td class="text-end">
                        <?php if ($can_edit && ((int) $ev['uploaded_by'] === $user_id || $is_police)): ?>
                            <form method="post" action="evidence_delete.php" data-confirm="Delete this evidence file?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $ev['evidence_id'] ?>">
                                <button class="btn btn-sm btn-outline-danger">Delete</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$evidence): ?>
                <tr><td colspan="5" class="text-muted text-center py-3">No evidence uploaded yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($can_add_evidence): ?>
        <div class="card-body border-top">
            <form method="post" action="evidence_upload.php" enctype="multipart/form-data" class="row g-2 align-items-end">
                <?= csrf_field() ?>
                <input type="hidden" name="incident_id" value="<?= $id ?>">
                <div class="col-md-5">
                    <label for="evidence_file" class="form-label small mb-1">File (JPG, PNG, PDF or MP4, max 5 MB)</label>
                    <input type="file" id="evidence_file" name="evidence_file" class="form-control"
                           accept=".jpg,.jpeg,.png,.pdf,.mp4" required>
                </div>
                <div class="col-md-5">
                    <label for="caption" class="form-label small mb-1">Caption</label>
                    <input type="text" id="caption" name="caption" class="form-control" maxlength="500"
                           placeholder="e.g. Photo of the animal on intake">
                </div>
                <div class="col-md-2">
                    <button class="btn btn-outline-primary w-100">Upload</button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>
<?php require 'includes/footer.php'; ?>
