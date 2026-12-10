<?php
require_once 'includes/auth.php';
require_login();

[$vis_sql, $vis_types, $vis_params] = incident_visibility_filter();

// Count incidents per status (only the ones this user can see).
$status_counts = array_fill_keys(INCIDENT_STATUSES, 0);
$rows = db_select(
    $conn,
    "SELECT i.status, COUNT(*) AS total
     FROM incidents i JOIN users u ON u.user_id = i.reported_by
     WHERE $vis_sql GROUP BY i.status",
    $vis_types,
    $vis_params
);
foreach ($rows as $row) {
    $status_counts[$row['status']] = (int) $row['total'];
}
$total_incidents = array_sum($status_counts);

// Incidents per offense type
$by_type = db_select(
    $conn,
    "SELECT ot.name, ot.severity_level, COUNT(i.incident_id) AS total
     FROM offense_types ot
     LEFT JOIN (incidents i JOIN users u ON u.user_id = i.reported_by)
            ON i.offense_type_id = ot.offense_type_id AND $vis_sql
     GROUP BY ot.offense_type_id, ot.name, ot.severity_level
     ORDER BY total DESC, ot.name",
    $vis_types,
    $vis_params
);

// Incidents per city (the last part of the location, after the last comma)
$by_city = db_select(
    $conn,
    "SELECT TRIM(SUBSTRING_INDEX(i.location, ',', -1)) AS city, COUNT(*) AS total
     FROM incidents i JOIN users u ON u.user_id = i.reported_by
     WHERE $vis_sql
     GROUP BY city ORDER BY total DESC, city LIMIT 8",
    $vis_types,
    $vis_params
);

// Latest incidents
$recent = db_select(
    $conn,
    "SELECT i.incident_id, i.incident_no, i.incident_date, i.location, i.status, ot.name AS offense_name
     FROM incidents i
     JOIN offense_types ot ON ot.offense_type_id = i.offense_type_id
     JOIN users u ON u.user_id = i.reported_by
     WHERE $vis_sql
     ORDER BY i.created_at DESC LIMIT 6",
    $vis_types,
    $vis_params
);

// Repeat offenders (2 or more linked incidents). Not shown to shelter staff.
$repeat = [];
if (!has_role('SHELTER_STAFF')) {
    $repeat = db_select(
        $conn,
        "SELECT o.offender_id, o.first_name, o.last_name, o.alias, COUNT(*) AS total
         FROM offenders o JOIN incident_offenders io ON io.offender_id = o.offender_id
         GROUP BY o.offender_id, o.first_name, o.last_name, o.alias
         HAVING COUNT(*) >= 2
         ORDER BY total DESC, o.last_name LIMIT 8"
    );
}

// Verified or closed incidents with no evidence (query 5.1 from the outline).
$missing_evidence = [];
if (has_role('REVIEWER', 'POLICE_OFFICER', 'ADMIN')) {
    $missing_evidence = db_select(
        $conn,
        "SELECT i.incident_id, i.incident_no, i.status, ot.name AS offense_name, ot.severity_level,
                u.organization_name
         FROM incidents i
         JOIN offense_types ot ON ot.offense_type_id = i.offense_type_id
         JOIN users u ON u.user_id = i.reported_by
         LEFT JOIN evidence e ON e.incident_id = i.incident_id
         WHERE e.evidence_id IS NULL AND i.status IN ('VERIFIED', 'CLOSED')
         ORDER BY ot.severity_level DESC, i.incident_date"
    );
}

// Shelter staff only count the disputes they filed (same rule as disputes.php).
if (has_role('SHELTER_STAFF')) {
    $open_disputes = db_select_one(
        $conn,
        "SELECT COUNT(*) AS total FROM disputes
         WHERE dispute_status IN ('Submitted', 'Under Review') AND submitted_by = ?",
        'i',
        [$_SESSION['user_id']]
    )['total'];
} else {
    $open_disputes = db_select_one(
        $conn,
        "SELECT COUNT(*) AS total FROM disputes WHERE dispute_status IN ('Submitted', 'Under Review')"
    )['total'];
}

$pending_accounts = 0;
if (has_role('ADMIN')) {
    $pending_accounts = db_select_one(
        $conn,
        'SELECT COUNT(*) AS total FROM users WHERE is_active = 0 AND last_login_at IS NULL'
    )['total'];
}

$page_title = 'Dashboard';
$active = 'dashboard';
require 'includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <h1 class="mb-0">Dashboard</h1>
    <?php if (has_role('POLICE_OFFICER', 'SHELTER_STAFF')): ?>
        <a href="incident_form.php" class="btn btn-primary">New incident report</a>
    <?php endif; ?>
</div>

<?php if (has_role('SHELTER_STAFF')): ?>
    <p class="text-muted">Counts include verified and closed incidents from all agencies, plus every report from
        <?= e($_SESSION['organization_name']) ?>.</p>
<?php endif; ?>

<?php if ($pending_accounts > 0): ?>
    <div class="alert alert-info">
        <?= (int) $pending_accounts ?> new account(s) are waiting for activation.
        <a href="users.php?status=pending">Review accounts</a>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="stat-number"><?= $total_incidents ?></div>
            <div class="text-muted small">Total incidents</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="stat-number"><?= $status_counts['REPORTED'] + $status_counts['UNDER_INVESTIGATION'] ?></div>
            <div class="text-muted small">Open (reported or under investigation)</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="stat-number"><?= $status_counts['VERIFIED'] + $status_counts['CLOSED'] ?></div>
            <div class="text-muted small">Verified or closed</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="stat-number"><?= (int) $open_disputes ?></div>
            <div class="text-muted small"><a href="disputes.php?status=open">Open disputes</a></div>
        </div></div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between">
                <span>Latest incidents</span>
                <a href="incidents.php" class="small fw-normal">View all</a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead><tr><th>Incident</th><th>Date</th><th>Offense</th><th>Location</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $row): ?>
                        <tr>
                            <td><a href="incident_view.php?id=<?= (int) $row['incident_id'] ?>"><?= e($row['incident_no']) ?></a></td>
                            <td><?= e(format_date($row['incident_date'])) ?></td>
                            <td><?= e($row['offense_name']) ?></td>
                            <td><?= e($row['location']) ?></td>
                            <td><?= status_badge($row['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$recent): ?>
                        <tr><td colspan="5" class="text-muted text-center py-3">No incidents yet.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($missing_evidence): ?>
        <div class="card mb-3">
            <div class="card-header">Verified or closed incidents with no evidence</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead><tr><th>Incident</th><th>Offense</th><th>Severity</th><th>Reported by</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($missing_evidence as $row): ?>
                        <tr>
                            <td><a href="incident_view.php?id=<?= (int) $row['incident_id'] ?>"><?= e($row['incident_no']) ?></a></td>
                            <td><?= e($row['offense_name']) ?></td>
                            <td><span class="sev sev-<?= (int) $row['severity_level'] ?>"><?= (int) $row['severity_level'] ?></span></td>
                            <td><?= e($row['organization_name']) ?></td>
                            <td><?= status_badge($row['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($repeat): ?>
        <div class="card mb-3">
            <div class="card-header">Repeat offenders (2 or more incidents)</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Name</th><th>Alias</th><th>Incidents</th></tr></thead>
                    <tbody>
                    <?php foreach ($repeat as $row): ?>
                        <tr>
                            <td><a href="offender_view.php?id=<?= (int) $row['offender_id'] ?>"><?= e($row['first_name'] . ' ' . $row['last_name']) ?></a></td>
                            <td><?= e($row['alias'] ?? '') ?></td>
                            <td><?= (int) $row['total'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header">By status</div>
            <ul class="list-group list-group-flush">
                <?php foreach ($status_counts as $status => $count): ?>
                    <li class="list-group-item d-flex justify-content-between">
                        <a href="incidents.php?status=<?= e($status) ?>"><?= e(status_label($status)) ?></a>
                        <span><?= $count ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="card mb-3">
            <div class="card-header">By offense type</div>
            <table class="table table-sm mb-0">
                <thead><tr><th>Offense</th><th>Severity</th><th class="text-end">Incidents</th></tr></thead>
                <tbody>
                <?php foreach ($by_type as $row): ?>
                    <tr>
                        <td><?= e($row['name']) ?></td>
                        <td><span class="sev sev-<?= (int) $row['severity_level'] ?>"><?= (int) $row['severity_level'] ?></span></td>
                        <td class="text-end"><?= (int) $row['total'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card mb-3">
            <div class="card-header">By city</div>
            <table class="table table-sm mb-0">
                <tbody>
                <?php foreach ($by_city as $row): ?>
                    <tr><td><?= e($row['city']) ?></td><td class="text-end"><?= (int) $row['total'] ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
