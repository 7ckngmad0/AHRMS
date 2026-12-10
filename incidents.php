<?php
require_once 'includes/auth.php';
require_login();

$offense_types = db_select($conn, 'SELECT offense_type_id, name FROM offense_types ORDER BY name');
$organizations = db_select(
    $conn,
    "SELECT DISTINCT organization_name FROM users
     WHERE organization_name IS NOT NULL AND role IN ('POLICE_OFFICER', 'SHELTER_STAFF')
     ORDER BY organization_name"
);

// A status can be passed in the URL, e.g. from the dashboard links.
$preset_status = in_array($_GET['status'] ?? '', INCIDENT_STATUSES, true) ? $_GET['status'] : '';

$page_title = 'Incidents';
$active = 'incidents';
$page_scripts = ['incidents.js'];
require 'includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <h1 class="mb-0">Incidents</h1>
    <?php if (has_role('POLICE_OFFICER', 'SHELTER_STAFF')): ?>
        <a href="incident_form.php" class="btn btn-primary">New incident report</a>
    <?php endif; ?>
</div>

<?php if (has_role('SHELTER_STAFF')): ?>
    <p class="text-muted">You can see verified and closed incidents from all agencies, and every report from your own organization.</p>
<?php endif; ?>

<form id="filterForm" class="card card-body mb-3" role="search">
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <label for="q" class="form-label small mb-1">Search</label>
            <input type="search" id="q" name="q" class="form-control"
                   placeholder="Incident no., location<?= has_role('SHELTER_STAFF') ? '' : ', offender name or alias' ?>">
        </div>
        <div class="col-6 col-md-2">
            <label for="status" class="form-label small mb-1">Status</label>
            <select id="status" name="status" class="form-select">
                <option value="">All</option>
                <?php foreach (INCIDENT_STATUSES as $status): ?>
                    <option value="<?= e($status) ?>" <?= $preset_status === $status ? 'selected' : '' ?>><?= e(status_label($status)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label for="offense_type" class="form-label small mb-1">Offense type</label>
            <select id="offense_type" name="offense_type" class="form-select">
                <option value="">All</option>
                <?php foreach ($offense_types as $type): ?>
                    <option value="<?= (int) $type['offense_type_id'] ?>"><?= e($type['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label for="date_from" class="form-label small mb-1">From</label>
            <input type="date" id="date_from" name="date_from" class="form-control">
        </div>
        <div class="col-6 col-md-2">
            <label for="date_to" class="form-label small mb-1">To</label>
            <input type="date" id="date_to" name="date_to" class="form-control">
        </div>
        <div class="col-md-4">
            <label for="organization" class="form-label small mb-1">Reporting organization</label>
            <select id="organization" name="organization" class="form-select">
                <option value="">All</option>
                <?php foreach ($organizations as $org): ?>
                    <option value="<?= e($org['organization_name']) ?>"><?= e($org['organization_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <button type="reset" class="btn btn-outline-secondary w-100">Clear filters</button>
        </div>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Incident</th><th>Date</th><th>Offense</th><th>Severity</th><th>Location</th>
                <th>Reported by</th><th>Evidence</th><th>Status</th>
            </tr>
            </thead>
            <tbody id="incidentRows">
            <tr><td colspan="8" class="text-center text-muted py-4">Loading...</td></tr>
            </tbody>
        </table>
    </div>
    <div class="card-footer small text-muted" id="resultCount"></div>
</div>
<?php require 'includes/footer.php'; ?>
