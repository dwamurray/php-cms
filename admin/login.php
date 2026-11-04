<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

if (isLoggedIn()) {
    header('Location: ' . BASE_URL . '/admin/dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    if (!rateLimitCheck('login', RATE_LIMIT_LOGIN, RATE_LIMIT_LOGIN_WINDOW)) {
        $error = 'Too many login attempts. Please wait and try again.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $error = 'Please enter username and password.';
        } elseif (!accountLockoutCheck($username)) {
            $error = 'This account is temporarily locked. Try again in a few minutes.';
        } elseif (login($username, $password)) {
            accountLockoutClear($username);
            ensureSchema();
            logActivity('user.login', 'user', (int)$_SESSION['user_id'], 'Logged in');
            $redirect = $_SESSION['login_redirect'] ?? '/admin/dashboard.php';
            unset($_SESSION['login_redirect']);
            if (str_starts_with($redirect, 'http') || str_contains($redirect, "\n") || str_contains($redirect, '..')) {
                $redirect = '/admin/dashboard.php';
            }
            if (!str_starts_with($redirect, '/')) {
                $redirect = '/admin/dashboard.php';
            }
            header('Location: ' . BASE_URL . $redirect);
            exit;
        } else {
            if ($username !== '') {
                accountLockoutFail($username);
            }
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= SITE_NAME ?></title>
    <script>
    (function () {
        try {
            var t = localStorage.getItem('cms_theme') || 'light';
            document.documentElement.setAttribute('data-theme', t);
        } catch (e) {}
    })();
    </script>
    <link rel="stylesheet" href="<?= BASE_URL ?>/static/css/style.css">
</head>
<body class="login-page">
<div class="login-box">
    <h1><?= siteLogoHtml() ?></h1>
    <p class="subtitle">Admin panel login</p>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post">
        <?= csrfField() ?>
        <div class="form-group">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" class="form-control" required autofocus
                   value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" autocomplete="username">
        </div>
        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" class="form-control" required autocomplete="current-password">
        </div>
        <button type="submit" class="btn btn-primary">Log in</button>
    </form>

    <p class="footer-link">
        <a href="<?= BASE_URL ?>/">← Back to site</a>
    </p>
</div>
</body>
</html>
