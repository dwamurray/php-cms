<?php
if (!defined('SITE_NAME')) {
    require_once __DIR__ . '/../config.php';
    require_once __DIR__ . '/../auth.php';
}
$user = getCurrentUser();
$flash = getFlash();
$page_title = $page_title ?? 'Admin';
$current = basename($_SERVER['PHP_SELF']);
$use_editor = $use_editor ?? false;
$vendor = BASE_URL . '/static/vendor';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?> — <?= SITE_NAME ?> Admin</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/static/css/style.css">
    <?php if ($use_editor): ?>
        <link rel="stylesheet" href="<?= $vendor ?>/trumbowyg/ui/trumbowyg.min.css">
        <link rel="stylesheet" href="<?= $vendor ?>/trumbowyg/plugins/colors/ui/trumbowyg.colors.min.css">
        <link rel="stylesheet" href="<?= $vendor ?>/trumbowyg/plugins/table/ui/trumbowyg.table.min.css">
    <?php endif; ?>
</head>
<body class="admin-body">
<header class="admin-header">
    <div class="admin-header-inner">
        <a href="<?= BASE_URL ?>/admin/dashboard.php" class="admin-logo"><?= SITE_NAME ?> <span>Admin</span></a>
        <nav class="admin-nav">
            <a href="<?= BASE_URL ?>/admin/dashboard.php" class="<?= $current === 'dashboard.php' ? 'active' : '' ?>">Dashboard</a>
            <a href="<?= BASE_URL ?>/admin/posts/index.php" class="<?= str_contains($_SERVER['PHP_SELF'], '/posts/') ? 'active' : '' ?>">Posts</a>
            <a href="<?= BASE_URL ?>/admin/categories.php" class="<?= $current === 'categories.php' ? 'active' : '' ?>">Categories</a>
            <a href="<?= BASE_URL ?>/admin/comments.php" class="<?= $current === 'comments.php' ? 'active' : '' ?>">Comments</a>
            <?php if (isAdmin()): ?>
                <a href="<?= BASE_URL ?>/admin/users.php" class="<?= $current === 'users.php' ? 'active' : '' ?>">Users</a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/admin/profile.php" class="<?= $current === 'profile.php' ? 'active' : '' ?>">Profile</a>
            <a href="<?= BASE_URL ?>/" class="nav-view-site">View Site</a>
            <a href="<?= BASE_URL ?>/logout.php" class="nav-logout">Logout</a>
        </nav>
    </div>
</header>
<main class="admin-main">
<?php if ($flash): ?>
    <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>
