<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

// Public registration is disabled
http_response_code(403);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration closed — <?= SITE_NAME ?></title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/static/css/style.css">
</head>
<body class="login-page">
<div class="login-box">
    <h1><?= SITE_NAME ?></h1>
    <p class="subtitle">Registration is closed</p>
    <div class="alert alert-warning">
        Public registration is disabled. Contact a site administrator if you need an account.
    </div>
    <p class="footer-link">
        <a href="<?= BASE_URL ?>/admin/login.php">Log in</a>
        · <a href="<?= BASE_URL ?>/">← Site</a>
    </p>
</div>
</body>
</html>
