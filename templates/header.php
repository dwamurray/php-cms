<?php
if (!defined('SITE_NAME')) {
    require_once __DIR__ . '/../config.php';
    require_once __DIR__ . '/../auth.php';
}
$user = getCurrentUser();
$flash = getFlash();
$page_title = $page_title ?? SITE_NAME;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?> — <?= SITE_NAME ?></title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/static/css/style.css">
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a href="<?= BASE_URL ?>/" class="logo"><?= SITE_NAME ?></a>
        <nav class="nav-menu">
            <ul>
                <li><a href="<?= BASE_URL ?>/">Home</a></li>
                <?php if ($user): ?>
                    <li><a href="<?= BASE_URL ?>/admin/dashboard.php">Dashboard</a></li>
                    <li><a href="<?= BASE_URL ?>/admin/posts/index.php">Posts</a></li>
                    <?php if (isAdmin()): ?>
                        <li><a href="<?= BASE_URL ?>/admin/users.php">Users</a></li>
                    <?php endif; ?>
                    <li><a href="<?= BASE_URL ?>/admin/profile.php">Profile</a></li>
                    <li><a href="<?= BASE_URL ?>/logout.php" class="btn-nav">Logout</a></li>
                <?php else: ?>
                    <li><a href="<?= BASE_URL ?>/admin/login.php" class="btn-nav">Login</a></li>
                <?php endif; ?>
            </ul>
        </nav>
    </div>
</header>
<main class="container main-content">
<?php if ($flash): ?>
    <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>
