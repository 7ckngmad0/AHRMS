<?php
// Shared page header. Set $page_title and $active before including this file.
$user = current_user();
$page_title = $page_title ?? 'AHRMS';
$active = $active ?? '';

function nav_item($file, $label, $active)
{
    $class = $active === $file ? 'nav-link active' : 'nav-link';
    $aria = $active === $file ? ' aria-current="page"' : '';
    return '<li class="nav-item"><a class="' . $class . '"' . $aria . ' href="' . $file . '.php">' . e($label) . '</a></li>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($page_title) ?> - AHRMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php if ($user): ?>
<nav class="navbar navbar-expand-lg navbar-dark app-navbar">
    <div class="container-fluid">
        <a class="navbar-brand" href="dashboard.php">AHRMS</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto">
                <?= nav_item('dashboard', 'Dashboard', $active) ?>
                <?= nav_item('incidents', 'Incidents', $active) ?>
                <?= nav_item('verified', 'Verified records', $active) ?>
                <?php if (!has_role('SHELTER_STAFF')): ?>
                    <?= nav_item('offenders', 'Offenders', $active) ?>
                <?php endif; ?>
                <?= nav_item('disputes', 'Disputes', $active) ?>
                <?php if (has_role('ADMIN')): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle <?= in_array($active, ['users', 'offense_types', 'audit_log'], true) ? 'active' : '' ?>"
                           href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Admin</a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="users.php">User accounts</a></li>
                            <li><a class="dropdown-item" href="offense_types.php">Offense types</a></li>
                            <li><a class="dropdown-item" href="audit_log.php">Audit log</a></li>
                        </ul>
                    </li>
                <?php endif; ?>
            </ul>
            <ul class="navbar-nav">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <?= e($user['name']) ?> <span class="small opacity-75">(<?= e(role_label($user['role'])) ?>)</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><span class="dropdown-item-text small text-muted"><?= e($user['org'] ?: 'No organization') ?></span></li>
                        <li><a class="dropdown-item" href="account.php">My account</a></li>
                        <li><a class="dropdown-item" href="ahrms-1.html">Open the new interface</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form action="logout.php" method="post" class="px-3">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-link p-0 text-decoration-none">Log out</button>
                            </form>
                        </li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>
<?php endif; ?>
<main class="container-lg py-4">
<?php foreach (get_flashes() as $flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
        <?= e($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endforeach; ?>
