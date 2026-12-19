<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
requireAdmin();

$id = (int)($_GET['id'] ?? $_POST['user_id'] ?? 0);
$stmt = $pdo->prepare("SELECT id, username, email, role, is_active FROM users WHERE id = :id");
$stmt->execute([':id' => $id]);
$editUser = $stmt->fetch();
if (!$editUser) {
    setFlash('danger', 'User not found.');
    header('Location: ' . BASE_URL . '/admin/users.php');
    exit;
}

$page_title = 'Edit user';
$errors = [];
$isSelf = (int)$editUser['id'] === (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $username = strtolower(trim($_POST['username'] ?? ''));
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $role = $isSelf ? $editUser['role'] : ($_POST['role'] ?? $editUser['role']);

    if (strlen($username) < 3 || strlen($username) > 50) {
        $errors[] = 'Username must be 3–50 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $errors[] = 'A valid email is required.';
    }
    if (!in_array($role, ['admin', 'editor'], true)) {
        $errors[] = 'Role must be admin or editor.';
    }
    if ($password !== '') {
        if (strlen($password) < MIN_PASSWORD_LENGTH) {
            $errors[] = 'Password must be at least ' . MIN_PASSWORD_LENGTH . ' characters.';
        } elseif ($password !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }
    }
    if (!$errors && $role !== $editUser['role'] && $editUser['role'] === 'admin') {
        $admins = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
        if ($admins <= 1) {
            $errors[] = 'You cannot remove the last active admin.';
        }
    }

    if (!$errors) {
        $check = $pdo->prepare("SELECT id FROM users WHERE (username = :u OR email = :e) AND id != :id");
        $check->execute([':u' => $username, ':e' => $email, ':id' => $id]);
        if ($check->fetch()) {
            $errors[] = 'Username or email is already in use.';
        }
    }

    if (!$errors) {
        if ($password !== '') {
            $pdo->prepare("UPDATE users SET username = :u, email = :e, role = :r, password_hash = :p WHERE id = :id")
                ->execute([
                    ':u' => $username,
                    ':e' => $email,
                    ':r' => $role,
                    ':p' => password_hash($password, PASSWORD_DEFAULT),
                    ':id' => $id,
                ]);
        } else {
            $pdo->prepare("UPDATE users SET username = :u, email = :e, role = :r WHERE id = :id")
                ->execute([':u' => $username, ':e' => $email, ':r' => $role, ':id' => $id]);
        }
        if ($isSelf) {
            $_SESSION['role'] = $role;
        }
        logActivity('user.updated', 'user', $id, 'Updated user "' . $username . '"');
        setFlash('success', 'User updated.');
        header('Location: ' . BASE_URL . '/admin/users.php');
        exit;
    }

    $editUser['username'] = $username;
    $editUser['email'] = $email;
    $editUser['role'] = $role;
}

include __DIR__ . '/../templates/admin_header.php';
?>

<div class="page-header">
    <h1>Edit user</h1>
    <a href="<?= BASE_URL ?>/admin/users.php" class="btn btn-outline btn-sm">← Users</a>
</div>

<?php foreach ($errors as $e): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($e) ?></div>
<?php endforeach; ?>

<form method="post" class="form-card" style="max-width:520px">
    <?= csrfField() ?>
    <input type="hidden" name="user_id" value="<?= (int)$editUser['id'] ?>">
    <div class="form-group">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" class="form-control" required minlength="3" maxlength="50"
               value="<?= htmlspecialchars($editUser['username']) ?>">
    </div>
    <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" class="form-control" required maxlength="100"
               value="<?= htmlspecialchars($editUser['email']) ?>">
    </div>
    <div class="form-group">
        <label for="role">Role</label>
        <?php if ($isSelf): ?>
            <input type="text" id="role" class="form-control" value="<?= htmlspecialchars($editUser['role']) ?>" disabled>
            <p class="text-muted" style="margin-top:6px;font-size:13px">You cannot change your own role.</p>
        <?php else: ?>
            <select id="role" name="role" class="form-control">
                <option value="editor" <?= $editUser['role'] === 'editor' ? 'selected' : '' ?>>editor</option>
                <option value="admin" <?= $editUser['role'] === 'admin' ? 'selected' : '' ?>>admin</option>
            </select>
        <?php endif; ?>
    </div>
    <hr style="margin:20px 0;border:none;border-top:1px solid #eee">
    <p class="text-muted" style="margin-bottom:12px">Leave blank to keep the current password.</p>
    <div class="form-group">
        <label for="new_password">New password</label>
        <input type="password" id="new_password" name="new_password" class="form-control" minlength="<?= MIN_PASSWORD_LENGTH ?>" autocomplete="new-password">
    </div>
    <div class="form-group">
        <label for="confirm_password">Confirm new password</label>
        <input type="password" id="confirm_password" name="confirm_password" class="form-control" autocomplete="new-password">
    </div>
    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save user</button>
    </div>
</form>

<?php include __DIR__ . '/../templates/admin_footer.php'; ?>
