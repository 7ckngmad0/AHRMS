<?php
// Create a new incident report, or edit one (incident_form.php?id=5).
require_once 'includes/auth.php';
require_role(['POLICE_OFFICER', 'SHELTER_STAFF']);

$id = (int) ($_GET['id'] ?? 0);
$is_edit = $id > 0;
$incident = null;

if ($is_edit) {
    $incident = find_visible_incident($conn, $id);
    if (!$incident || !can_edit_incident($incident)) {
        set_flash('danger', 'That incident cannot be edited.');
        redirect('incidents.php');
    }
}

$offense_types = db_select($conn, 'SELECT offense_type_id, name, severity_level FROM offense_types ORDER BY name');
$valid_type_ids = array_map('intval', array_column($offense_types, 'offense_type_id'));

$form = [
    'offense_type_id' => $incident['offense_type_id'] ?? '',
    'incident_date'   => $incident['incident_date'] ?? date('Y-m-d'),
    'location'        => $incident['location'] ?? '',
    'description'     => $incident['description'] ?? '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    foreach ($form as $key => $value) {
        $form[$key] = trim($_POST[$key] ?? '');
    }

    if (!in_array((int) $form['offense_type_id'], $valid_type_ids, true)) {
        $errors['offense_type_id'] = 'Choose an offense type.';
    }
    $date = DateTime::createFromFormat('Y-m-d', $form['incident_date']);
    if (!$date || $date->format('Y-m-d') !== $form['incident_date']) {
        $errors['incident_date'] = 'Enter a valid date.';
    } elseif ($form['incident_date'] > date('Y-m-d')) {
        $errors['incident_date'] = 'The date cannot be in the future.';
    }
    if ($form['location'] === '' || mb_strlen($form['location']) > 100) {
        $errors['location'] = 'Enter the location (up to 100 characters), e.g. Brgy. Ususan, Taguig.';
    }
    if (mb_strlen($form['description']) < 10) {
        $errors['description'] = 'Describe what happened (at least 10 characters).';
    }

    if (!$errors) {
        if ($is_edit) {
            db_execute(
                $conn,
                'UPDATE incidents SET offense_type_id = ?, incident_date = ?, location = ?, description = ?, updated_at = NOW()
                 WHERE incident_id = ?',
                'isssi',
                [(int) $form['offense_type_id'], $form['incident_date'], $form['location'], $form['description'], $id]
            );
            audit($conn, 'UPDATE', 'incidents', $id, ['fields' => ['offense_type_id', 'incident_date', 'location', 'description']]);
            set_flash('success', 'Incident ' . $incident['incident_no'] . ' was updated.');
            redirect('incident_view.php?id=' . $id);
        }

        // Incident numbers look like INC-2026-0061. Find the next number for
        // this year inside a transaction so two reports do not get the same one.
        $year = date('Y');
        $conn->begin_transaction();
        try {
            $last = db_select_one(
                $conn,
                'SELECT MAX(CAST(SUBSTRING(incident_no, 10) AS UNSIGNED)) AS last_no
                 FROM incidents WHERE incident_no LIKE ? FOR UPDATE',
                's',
                ['INC-' . $year . '-%']
            );
            $incident_no = sprintf('INC-%s-%04d', $year, ((int) $last['last_no']) + 1);

            db_execute(
                $conn,
                'INSERT INTO incidents (incident_no, reported_by, offense_type_id, incident_date, location, description, status)
                 VALUES (?, ?, ?, ?, ?, ?, \'REPORTED\')',
                'siisss',
                [$incident_no, $_SESSION['user_id'], (int) $form['offense_type_id'], $form['incident_date'],
                 $form['location'], $form['description']]
            );
            $new_id = $conn->insert_id;
            audit($conn, 'CREATE', 'incidents', $new_id, ['incident_no' => $incident_no, 'offense_type_id' => (int) $form['offense_type_id']]);
            $conn->commit();
        } catch (mysqli_sql_exception $ex) {
            $conn->rollback();
            throw $ex;
        }

        set_flash('success', "Incident $incident_no was saved. You can now add the animals, people involved and evidence.");
        redirect('incident_view.php?id=' . $new_id);
    }
}

$page_title = $is_edit ? 'Edit ' . $incident['incident_no'] : 'New incident report';
$active = 'incidents';
require 'includes/header.php';
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="incidents.php">Incidents</a></li>
        <?php if ($is_edit): ?>
            <li class="breadcrumb-item"><a href="incident_view.php?id=<?= $id ?>"><?= e($incident['incident_no']) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page">Edit</li>
        <?php else: ?>
            <li class="breadcrumb-item active" aria-current="page">New report</li>
        <?php endif; ?>
    </ol>
</nav>
<h1 class="mb-3"><?= e($page_title) ?></h1>

<div class="card" style="max-width: 760px">
    <div class="card-body">
        <?php if (!$is_edit): ?>
            <p class="text-muted small">Fill in the basic details first. After saving you can add the animals,
                the people involved and evidence files on the incident page.</p>
        <?php endif; ?>
        <form method="post" novalidate>
            <?= csrf_field() ?>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="offense_type_id" class="form-label">Offense type</label>
                    <select id="offense_type_id" name="offense_type_id"
                            class="form-select<?= isset($errors['offense_type_id']) ? ' is-invalid' : '' ?>" required>
                        <option value="">Choose...</option>
                        <?php foreach ($offense_types as $type): ?>
                            <option value="<?= (int) $type['offense_type_id'] ?>"
                                <?= (int) $form['offense_type_id'] === (int) $type['offense_type_id'] ? 'selected' : '' ?>>
                                <?= e($type['name']) ?> (severity <?= (int) $type['severity_level'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="invalid-feedback"><?= e($errors['offense_type_id'] ?? '') ?></div>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="incident_date" class="form-label">Date of incident</label>
                    <input type="date" id="incident_date" name="incident_date" max="<?= date('Y-m-d') ?>"
                           class="form-control<?= isset($errors['incident_date']) ? ' is-invalid' : '' ?>"
                           value="<?= e($form['incident_date']) ?>" required>
                    <div class="invalid-feedback"><?= e($errors['incident_date'] ?? '') ?></div>
                </div>
            </div>
            <div class="mb-3">
                <label for="location" class="form-label">Location</label>
                <input type="text" id="location" name="location" maxlength="100"
                       class="form-control<?= isset($errors['location']) ? ' is-invalid' : '' ?>"
                       value="<?= e($form['location']) ?>" placeholder="Barangay, City" required>
                <div class="invalid-feedback"><?= e($errors['location'] ?? '') ?></div>
            </div>
            <div class="mb-3">
                <label for="description" class="form-label">What happened</label>
                <textarea id="description" name="description" rows="5"
                          class="form-control<?= isset($errors['description']) ? ' is-invalid' : '' ?>"
                          required><?= e($form['description']) ?></textarea>
                <div class="form-text">Only police, reviewers, admins and your own organization can read this.</div>
                <div class="invalid-feedback"><?= e($errors['description'] ?? '') ?></div>
            </div>
            <button type="submit" class="btn btn-primary"><?= $is_edit ? 'Save changes' : 'Save report' ?></button>
            <a href="<?= $is_edit ? 'incident_view.php?id=' . $id : 'incidents.php' ?>" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
