<?php
// Admin only: add, edit and delete offense types.
require_once 'includes/auth.php';
require_role('ADMIN');

$errors = [];
$edit_id = (int) ($_GET['edit'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    $type_id = (int) ($_POST['id'] ?? 0);

    if ($action === 'delete') {
        $used = db_select_one($conn, 'SELECT COUNT(*) AS total FROM incidents WHERE offense_type_id = ?', 'i', [$type_id]);
        if ($used['total'] > 0) {
            set_flash('danger', 'This offense type is used by ' . $used['total'] . ' incident(s) and cannot be deleted.');
        } elseif (db_execute($conn, 'DELETE FROM offense_types WHERE offense_type_id = ?', 'i', [$type_id])) {
            audit($conn, 'DELETE', 'offense_types', $type_id);
            set_flash('success', 'Offense type deleted.');
        }
        redirect('offense_types.php');
    }

    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $severity = (int) ($_POST['severity_level'] ?? 0);

    if ($name === '' || mb_strlen($name) > 100) {
        $errors[] = 'Enter a name (up to 100 characters).';
    }
    if ($severity < 1 || $severity > 5) {
        $errors[] = 'Severity must be from 1 to 5.';
    }
    $same = db_select_one(
        $conn,
        'SELECT offense_type_id FROM offense_types WHERE name = ? AND offense_type_id <> ?',
        'si',
        [$name, $type_id]
    );
    if ($same) {
        $errors[] = 'An offense type with this name already exists.';
    }

    if (!$errors) {
        $desc_value = $description === '' ? null : $description;
        if ($action === 'update' && $type_id > 0) {
            db_execute(
                $conn,
                'UPDATE offense_types SET name = ?, description = ?, severity_level = ? WHERE offense_type_id = ?',
                'ssii',
                [$name, $desc_value, $severity, $type_id]
            );
            audit($conn, 'UPDATE', 'offense_types', $type_id, ['severity_level' => $severity]);
            set_flash('success', 'Offense type updated.');
        } else {
            db_execute(
                $conn,
                'INSERT INTO offense_types (name, description, severity_level) VALUES (?, ?, ?)',
                'ssi',
                [$name, $desc_value, $severity]
            );
            audit($conn, 'CREATE', 'offense_types', $conn->insert_id);
            set_flash('success', 'Offense type added.');
        }
        redirect('offense_types.php');
    }
    $edit_id = $action === 'update' ? $type_id : 0;
}

$types = db_select(
    $conn,
    'SELECT ot.*, (SELECT COUNT(*) FROM incidents i WHERE i.offense_type_id = ot.offense_type_id) AS used
     FROM offense_types ot ORDER BY ot.severity_level DESC, ot.name'
);

$form = ['name' => '', 'description' => '', 'severity_level' => 3];
foreach ($types as $t) {
    if ((int) $t['offense_type_id'] === $edit_id) {
        $form = $t;
    }
}
if ($errors) {
    $form = ['name' => $_POST['name'] ?? '', 'description' => $_POST['description'] ?? '', 'severity_level' => (int) ($_POST['severity_level'] ?? 3)];
}

$page_title = 'Offense types';
$active = 'offense_types';
require 'includes/header.php';
?>
<h1 class="mb-3">Offense types</h1>
<div class="row g-3">
    <div class="col-lg-8">
        <div class="card">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Name</th><th>Severity</th><th>Description</th><th>Incidents</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($types as $t): ?>
                        <tr<?= (int) $t['offense_type_id'] === $edit_id ? ' class="table-active"' : '' ?>>
                            <td><?= e($t['name']) ?></td>
                            <td><span class="sev sev-<?= (int) $t['severity_level'] ?>"><?= (int) $t['severity_level'] ?></span></td>
                            <td class="small"><?= e($t['description'] ?? '') ?></td>
                            <td><?= (int) $t['used'] ?></td>
                            <td class="text-end text-nowrap">
                                <a href="offense_types.php?edit=<?= (int) $t['offense_type_id'] ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                                <?php if ((int) $t['used'] === 0): ?>
                                    <form method="post" class="d-inline" data-confirm="Delete <?= e($t['name']) ?>?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $t['offense_type_id'] ?>">
                                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><?= $edit_id ? 'Edit offense type' : 'Add offense type' ?></div>
            <div class="card-body">
                <?php foreach ($errors as $error): ?>
                    <div class="alert alert-danger py-2" role="alert"><?= e($error) ?></div>
                <?php endforeach; ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $edit_id ? 'update' : 'create' ?>">
                    <input type="hidden" name="id" value="<?= $edit_id ?>">
                    <div class="mb-3">
                        <label for="name" class="form-label">Name</label>
                        <input type="text" id="name" name="name" class="form-control" maxlength="100" value="<?= e($form['name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="severity_level" class="form-label">Severity (1 = minor, 5 = severe)</label>
                        <select id="severity_level" name="severity_level" class="form-select">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <option value="<?= $i ?>" <?= (int) $form['severity_level'] === $i ? 'selected' : '' ?>><?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description</label>
                        <textarea id="description" name="description" rows="3" class="form-control"><?= e($form['description'] ?? '') ?></textarea>
                    </div>
                    <button class="btn btn-primary"><?= $edit_id ? 'Save changes' : 'Add' ?></button>
                    <?php if ($edit_id): ?><a href="offense_types.php" class="btn btn-outline-secondary">Cancel</a><?php endif; ?>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
