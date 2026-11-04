<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
requireLogin();

$user = getCurrentUser();
$page_title = 'Profile';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $newPassword = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($username) < 3) {
        $errors[] = 'Username must be at least 3 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Valid email required.';
    }
    if ($newPassword !== '') {
        if (strlen($newPassword) < MIN_PASSWORD_LENGTH) {
            $errors[] = 'Password must be at least ' . MIN_PASSWORD_LENGTH . ' characters.';
        } elseif ($newPassword !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }
    }

    if (!$errors) {
        $check = $pdo->prepare("SELECT id FROM users WHERE (username = :u OR email = :e) AND id != :id");
        $check->execute([':u' => strtolower($username), ':e' => strtolower($email), ':id' => $user['id']]);
        if ($check->fetch()) {
            $errors[] = 'Username or email already in use.';
        } else {
            if ($newPassword !== '') {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET username = :u, email = :e, password_hash = :p WHERE id = :id")
                    ->execute([':u' => strtolower($username), ':e' => strtolower($email), ':p' => $hash, ':id' => $user['id']]);
            } else {
                $pdo->prepare("UPDATE users SET username = :u, email = :e WHERE id = :id")
                    ->execute([':u' => strtolower($username), ':e' => strtolower($email), ':id' => $user['id']]);
            }
            setFlash('success', 'Profile updated.');
            header('Location: ' . BASE_URL . '/admin/profile.php');
            exit;
        }
    }
    $user['username'] = $username;
    $user['email'] = $email;
}

include __DIR__ . '/../templates/admin_header.php';
?>

<div class="page-header">
    <h1>Your Profile</h1>
</div>

<?php foreach ($errors as $e): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($e) ?></div>
<?php endforeach; ?>

<form method="post" class="form-card">
        <?= csrfField() ?>
    <div class="form-group">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" class="form-control" required
               value="<?= htmlspecialchars($user['username']) ?>">
    </div>
    <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" class="form-control" required
               value="<?= htmlspecialchars($user['email']) ?>">
    </div>
    <div class="form-group">
        <label>Role</label>
        <input type="text" class="form-control" value="<?= htmlspecialchars($user['role']) ?>" disabled>
    </div>
    <hr style="margin:20px 0;border:none;border-top:1px solid #eee">
    <p class="text-muted" style="margin-bottom:12px">Leave blank to keep current password</p>
    <div class="form-group">
        <label for="new_password">New password</label>
        <input type="password" id="new_password" name="new_password" class="form-control" minlength="6">
    </div>
    <div class="form-group">
        <label for="confirm_password">Confirm new password</label>
        <input type="password" id="confirm_password" name="confirm_password" class="form-control">
    </div>
    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save profile</button>
    </div>
</form>

<?php include __DIR__ . '/../templates/admin_footer.php'; ?>
