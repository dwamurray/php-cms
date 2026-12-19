<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
requireLogin();

$user = getCurrentUser();
$page_title = 'Profile';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $username = strtolower(trim($_POST['username'] ?? ''));
    $newPassword = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($username) < 3 || strlen($username) > 50) {
        $errors[] = 'Username must be 3–50 characters.';
    }
    if ($newPassword !== '') {
        if (strlen($newPassword) < MIN_PASSWORD_LENGTH) {
            $errors[] = 'Password must be at least ' . MIN_PASSWORD_LENGTH . ' characters.';
        } elseif ($newPassword !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }
    }

    if (!$errors) {
        $check = $pdo->prepare("SELECT id FROM users WHERE username = :u AND id != :id");
        $check->execute([':u' => $username, ':id' => $user['id']]);
        if ($check->fetch()) {
            $errors[] = 'That username is already in use.';
        } else {
            if ($newPassword !== '') {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET username = :u, password_hash = :p WHERE id = :id")
                    ->execute([':u' => $username, ':p' => $hash, ':id' => $user['id']]);
            } else {
                $pdo->prepare("UPDATE users SET username = :u WHERE id = :id")
                    ->execute([':u' => $username, ':id' => $user['id']]);
            }
            logActivity('user.profile_updated', 'user', (int)$user['id'], 'Updated own profile');
            setFlash('success', 'Profile updated.');
            header('Location: ' . BASE_URL . '/admin/profile.php');
            exit;
        }
    }
    $user['username'] = $username;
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
        <input type="email" id="email" class="form-control" value="<?= htmlspecialchars($user['email']) ?>" disabled>
        <p class="text-muted" style="margin-top:6px;font-size:13px">Only an admin can change your email.</p>
    </div>
    <div class="form-group">
        <label>Role</label>
        <input type="text" class="form-control" value="<?= htmlspecialchars($user['role']) ?>" disabled>
    </div>
    <hr style="margin:20px 0;border:none;border-top:1px solid #eee">
    <p class="text-muted" style="margin-bottom:12px">Leave blank to keep current password</p>
    <div class="form-group">
        <label for="new_password">New password</label>
        <input type="password" id="new_password" name="new_password" class="form-control" minlength="<?= (int)MIN_PASSWORD_LENGTH ?>" autocomplete="new-password">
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
