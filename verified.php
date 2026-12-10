<?php
// Cross-agency list of verified and closed records, read from the
// verified_incident view (no addresses, no unverified cases).
require_once 'includes/auth.php';
require_login();

$q = trim($_GET['q'] ?? '');
$like = '%' . $q . '%';
$rows = db_select(
    $conn,
    "SELECT * FROM verified_incident
     WHERE ? = '' OR incident_no LIKE ? OR location LIKE ? OR offender_name LIKE ? OR offender_alias LIKE ?
     ORDER BY severity_level DESC, incident_date DESC",
    'sssss',
    [$q, $like, $like, $like, $like]
);

// The view has one row per offender/animal combination; group them by incident.
$incidents = [];
foreach ($rows as $row) {
    $no = $row['incident_no'];
    if (!isset($incidents[$no])) {
        $incidents[$no] = $row + ['people' => [], 'animals' => []];
    }
    if ($row['offender_name']) {
        $person = $row['offender_name'] . ($row['offender_alias'] ? ' "' . $row['offender_alias'] . '"' : '')
            . ' (' . status_label($row['offender_role']) . ')';
        $incidents[$no]['people'][$person] = true;
    }
    if ($row['animal_species']) {
        $incidents[$no]['animals'][$row['animal_species'] . ($row['animal_outcome'] ? ' - ' . $row['animal_outcome'] : '')] = true;
    }
}

$page_title = 'Verified records';
$active = 'verified';
require 'includes/header.php';
?>
<h1 class="mb-2">Verified records</h1>
<p class="text-muted">Verified and closed incidents shared across all agencies. Addresses and unverified reports are not shown here.</p>

<form method="get" class="d-flex gap-2 mb-3" role="search">
    <label for="q" class="visually-hidden">Search verified records</label>
    <input type="search" id="q" name="q" class="form-control" style="max-width: 360px" value="<?= e($q) ?>"
           placeholder="Incident no., location, name or alias">
    <button class="btn btn-primary">Search</button>
    <?php if ($q !== ''): ?><a href="verified.php" class="btn btn-outline-secondary">Clear</a><?php endif; ?>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Incident</th><th>Date</th><th>Offense</th><th>Severity</th><th>Agency</th><th>People</th><th>Animals</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($incidents as $inc): ?>
                <tr>
                    <td><a href="incident_view.php?id=<?= (int) $inc['incident_id'] ?>"><?= e($inc['incident_no']) ?></a></td>
                    <td class="text-nowrap"><?= e(format_date($inc['incident_date'])) ?></td>
                    <td><?= e($inc['offense_type']) ?></td>
                    <td><span class="sev sev-<?= (int) $inc['severity_level'] ?>"><?= (int) $inc['severity_level'] ?></span></td>
                    <td class="small"><?= e($inc['reporting_agency']) ?></td>
                    <td class="small"><?= $inc['people'] ? implode('<br>', array_map('e', array_keys($inc['people']))) : '-' ?></td>
                    <td class="small"><?= $inc['animals'] ? implode('<br>', array_map('e', array_keys($inc['animals']))) : '-' ?></td>
                    <td><?= status_badge($inc['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$incidents): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No verified records found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer small text-muted"><?= count($incidents) ?> record(s)</div>
</div>
<?php require 'includes/footer.php'; ?>
