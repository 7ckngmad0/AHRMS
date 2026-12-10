<?php
// Add a new offender profile, or edit one (offender_form.php?id=3).
// If ?incident=ID is given, the new profile is linked to that incident after saving.
require_once 'includes/auth.php';
require_role('POLICE_OFFICER');

$id = (int) ($_GET['id'] ?? 0);
$is_edit = $id > 0;
$link_incident = null;

if ($is_edit) {
    $offender = db_select_one($conn, 'SELECT * FROM offenders WHERE offender_id = ?', 'i', [$id]);
    if (!$offender) {
        set_flash('warning', 'Offender profile not found.');
        redirect('offenders.php');
    }
} elseif (!empty($_GET['incident'])) {
    $link_incident = find_visible_incident($conn, (int) $_GET['incident']);
    if (!$link_incident || !can_edit_incident($link_incident)) {
        $link_incident = null;
    }
}

$fields = ['first_name', 'middle_name', 'last_name', 'alias', 'birth_date', 'sex', 'address'];
$form = [];
foreach ($fields as $field) {
    $form[$field] = $is_edit ? ($offender[$field] ?? '') : '';
}
$form['role'] = 'ALLEGED_OFFENDER';
$errors = [];
$duplicates = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    foreach (array_keys($form) as $field) {
        $form[$field] = trim($_POST[$field] ?? '');
    }

    if ($form['first_name'] === '' || mb_strlen($form['first_name']) > 100) {
        $errors['first_name'] = 'Enter the first name.';
    }
    if ($form['last_name'] === '' || mb_strlen($form['last_name']) > 100) {
        $errors['last_name'] = 'Enter the last name.';
    }
    if (mb_strlen($form['middle_name']) > 100 || mb_strlen($form['alias']) > 100) {
        $errors['alias'] = 'Middle name and alias can be up to 100 characters.';
    }
    if ($form['birth_date'] !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $form['birth_date']);
        if (!$d || $d->format('Y-m-d') !== $form['birth_date'] || $form['birth_date'] > date('Y-m-d')) {
            $errors['birth_date'] = 'Enter a valid birth date.';
        }
    }
    if (!in_array($form['sex'], ['', 'M', 'F', 'O'], true)) {
        $errors['sex'] = 'Choose a valid option.';
    }
    if (mb_strlen($form['address']) > 250) {
        $errors['address'] = 'The address can be up to 250 characters.';
    }
    if (!in_array($form['role'], ['ALLEGED_OFFENDER', 'ACCOMPLICE', 'SUSPECT'], true)) {
        $form['role'] = 'ALLEGED_OFFENDER';
    }

    // Duplicate check with the stored procedure. The user can still save by
    // ticking "This is a different person".
    if (!$errors && $form['birth_date'] !== '' && empty($_POST['confirm_new'])) {
        $duplicates = find_duplicate_offenders($conn, $form['first_name'], $form['last_name'], $form['birth_date'], $id);
        if ($duplicates) {
            $errors['duplicate'] = 'A profile with the same name and birth date already exists.';
        }
    }

    if (!$errors) {
        // Empty optional fields are saved as NULL.
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = $form[$field] === '' ? null : $form[$field];
        }

        if ($is_edit) {
            db_execute(
                $conn,
                'UPDATE offenders SET first_name = ?, middle_name = ?, last_name = ?, alias = ?, birth_date = ?, sex = ?, address = ?
                 WHERE offender_id = ?',
                'sssssssi',
                [$values['first_name'], $values['middle_name'], $values['last_name'], $values['alias'],
                 $values['birth_date'], $values['sex'], $values['address'], $id]
            );
            audit($conn, 'UPDATE', 'offenders', $id);
            set_flash('success', 'Offender profile updated.');
            redirect('offender_view.php?id=' . $id);
        }

        db_execute(
            $conn,
            'INSERT INTO offenders (first_name, middle_name, last_name, alias, birth_date, sex, address)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            'sssssss',
            [$values['first_name'], $values['middle_name'], $values['last_name'], $values['alias'],
             $values['birth_date'], $values['sex'], $values['address']]
        );
        $new_id = $conn->insert_id;
        audit($conn, 'CREATE', 'offenders', $new_id);

        if ($link_incident) {
            db_execute(
                $conn,
                'INSERT INTO incident_offenders (incident_id, offender_id, role) VALUES (?, ?, ?)',
                'iis',
                [$link_incident['incident_id'], $new_id, $form['role']]
            );
            audit($conn, 'CREATE', 'incident_offenders', $conn->insert_id,
                ['incident_id' => (int) $link_incident['incident_id'], 'offender_id' => $new_id]);
            set_flash('success', 'Profile created and linked to ' . $link_incident['incident_no'] . '.');
            redirect('incident_view.php?id=' . $link_incident['incident_id']);
        }

        set_flash('success', 'Offender profile created.');
        redirect('offender_view.php?id=' . $new_id);
    }
}

function invalid_class($errors, $field)
{
    return isset($errors[$field]) ? ' is-invalid' : '';
}

$page_title = $is_edit ? 'Edit offender profile' : 'Add offender';
$active = 'offenders';
$page_scripts = ['offender_form.js'];
require 'includes/header.php';
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb small">
        <?php if ($link_incident): ?>
            <li class="breadcrumb-item"><a href="incident_view.php?id=<?= (int) $link_incident['incident_id'] ?>"><?= e($link_incident['incident_no']) ?></a></li>
        <?php else: ?>
            <li class="breadcrumb-item"><a href="offenders.php">Offenders</a></li>
        <?php endif; ?>
        <li class="breadcrumb-item active" aria-current="page"><?= $is_edit ? 'Edit' : 'Add' ?></li>
    </ol>
</nav>
<h1 class="mb-3"><?= e($page_title) ?></h1>
<?php if ($link_incident): ?>
    <p class="text-muted">The new profile will be linked to incident <?= e($link_incident['incident_no']) ?>.</p>
<?php endif; ?>

<div class="card" style="max-width: 760px">
    <div class="card-body">
        <form method="post" novalidate id="offenderForm" data-exclude="<?= $id ?>">
            <?= csrf_field() ?>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="first_name" class="form-label">First name</label>
                    <input type="text" id="first_name" name="first_name" maxlength="100" required
                           class="form-control js-dup<?= invalid_class($errors, 'first_name') ?>" value="<?= e($form['first_name']) ?>">
                    <div class="invalid-feedback"><?= e($errors['first_name'] ?? '') ?></div>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="middle_name" class="form-label">Middle name</label>
                    <input type="text" id="middle_name" name="middle_name" maxlength="100"
                           class="form-control" value="<?= e($form['middle_name']) ?>">
                </div>
                <div class="col-md-4 mb-3">
                    <label for="last_name" class="form-label">Last name</label>
                    <input type="text" id="last_name" name="last_name" maxlength="100" required
                           class="form-control js-dup<?= invalid_class($errors, 'last_name') ?>" value="<?= e($form['last_name']) ?>">
                    <div class="invalid-feedback"><?= e($errors['last_name'] ?? '') ?></div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="alias" class="form-label">Alias</label>
                    <input type="text" id="alias" name="alias" maxlength="100"
                           class="form-control<?= invalid_class($errors, 'alias') ?>" value="<?= e($form['alias']) ?>">
                    <div class="invalid-feedback"><?= e($errors['alias'] ?? '') ?></div>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="birth_date" class="form-label">Birth date</label>
                    <input type="date" id="birth_date" name="birth_date" max="<?= date('Y-m-d') ?>"
                           class="form-control js-dup<?= invalid_class($errors, 'birth_date') ?>" value="<?= e($form['birth_date']) ?>">
                    <div class="invalid-feedback"><?= e($errors['birth_date'] ?? '') ?></div>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="sex" class="form-label">Sex</label>
                    <select id="sex" name="sex" class="form-select<?= invalid_class($errors, 'sex') ?>">
                        <option value="">Not recorded</option>
                        <option value="M" <?= $form['sex'] === 'M' ? 'selected' : '' ?>>Male</option>
                        <option value="F" <?= $form['sex'] === 'F' ? 'selected' : '' ?>>Female</option>
                        <option value="O" <?= $form['sex'] === 'O' ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>
            </div>
            <div class="mb-3">
                <label for="address" class="form-label">Last known address</label>
                <input type="text" id="address" name="address" maxlength="250"
                       class="form-control<?= invalid_class($errors, 'address') ?>" value="<?= e($form['address']) ?>">
                <div class="form-text">Restricted. Shelter staff cannot see addresses.</div>
                <div class="invalid-feedback"><?= e($errors['address'] ?? '') ?></div>
            </div>
            <?php if ($link_incident): ?>
                <div class="mb-3">
                    <label for="role" class="form-label">Role in <?= e($link_incident['incident_no']) ?></label>
                    <select id="role" name="role" class="form-select" style="max-width: 260px">
                        <option value="ALLEGED_OFFENDER">Alleged offender</option>
                        <option value="ACCOMPLICE" <?= $form['role'] === 'ACCOMPLICE' ? 'selected' : '' ?>>Accomplice</option>
                        <option value="SUSPECT" <?= $form['role'] === 'SUSPECT' ? 'selected' : '' ?>>Suspect</option>
                    </select>
                </div>
            <?php endif; ?>

            <!-- Filled by offender_form.js, and by PHP when the server finds a duplicate -->
            <div id="duplicateBox" aria-live="polite">
                <?php if (isset($errors['duplicate'])): ?>
                    <div class="alert alert-warning">
                        <strong><?= e($errors['duplicate']) ?></strong>
                        <ul class="mb-2">
                            <?php foreach ($duplicates as $dup): ?>
                                <li><a href="offender_view.php?id=<?= (int) $dup['offender_id'] ?>">
                                    <?= e($dup['first_name'] . ' ' . $dup['last_name']) ?></a>,
                                    born <?= e($dup['birth_date']) ?>, <?= (int) $dup['linked_incidents'] ?> linked incident(s)</li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="confirm_new" value="1" id="confirm_new">
                            <label class="form-check-label" for="confirm_new">I checked these. This is a different person, save anyway.</label>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary"><?= $is_edit ? 'Save changes' : 'Save profile' ?></button>
            <a href="<?= $is_edit ? 'offender_view.php?id=' . $id : ($link_incident ? 'incident_view.php?id=' . (int) $link_incident['incident_id'] : 'offenders.php') ?>"
               class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
