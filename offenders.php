<?php
require_once 'includes/auth.php';
require_role(['ADMIN', 'POLICE_OFFICER', 'REVIEWER']);

$page_title = 'Offenders';
$active = 'offenders';
$page_scripts = ['offenders.js'];
require 'includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <h1 class="mb-0">Offender profiles</h1>
    <?php if (has_role('POLICE_OFFICER')): ?>
        <a href="offender_form.php" class="btn btn-primary">Add offender</a>
    <?php endif; ?>
</div>

<div class="card card-body mb-3">
    <label for="offenderSearch" class="form-label small mb-1">Search by name, alias or birth date</label>
    <input type="search" id="offenderSearch" class="form-control" style="max-width: 420px"
           placeholder="e.g. Mercado, Roger, 1978-03-14">
    <div class="form-text">Search before adding a new profile so the same person is not entered twice.</div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Name</th><th>Alias</th><th>Birth date</th><th>Sex</th><th>Linked incidents</th><th>Open disputes</th></tr></thead>
            <tbody id="offenderRows">
            <tr><td colspan="6" class="text-center text-muted py-4">Loading...</td></tr>
            </tbody>
        </table>
    </div>
    <div class="card-footer small text-muted" id="offenderCount"></div>
</div>
<?php require 'includes/footer.php'; ?>
