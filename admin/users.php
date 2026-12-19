<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
requireAdmin();
ensureSchema();

$page_title = 'Users';
$createErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $userId = (int)($_POST['user_id'] ?? 0);

    if (isset($_POST['create_user'])) {
        $username = trim($_POST['new_username'] ?? '');
        $email = trim($_POST['new_email'] ?? '');
        $password = $_POST['new_password'] ?? '';
        $role = $_POST['new_role'] ?? 'editor';

        if (strlen($username) < 3) {
            $createErrors[] = 'Username must be at least 3 characters.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $createErrors[] = 'Valid email required.';
        }
        if (strlen($password) < MIN_PASSWORD_LENGTH) {
            $createErrors[] = 'Password must be at least ' . MIN_PASSWORD_LENGTH . ' characters.';
        }
        if (!in_array($role, ['admin', 'editor'], true)) {
            $role = 'editor';
        }
        if (!$createErrors) {
            $newId = registerUser($username, $email, $password, $role);
            if (!$newId) {
                $createErrors[] = 'Could not create user (username or email may already exist).';
            } else {
                logActivity('user.created', 'user', (int)$newId, 'Created user "' . strtolower($username) . '" (' . $role . ')');
                setFlash('success', 'User created.');
                header('Location: ' . BASE_URL . '/admin/users.php');
                exit;
            }
        }
    }

    if (isset($_POST['update_role']) && $userId > 0) {
        $role = $_POST['role'] ?? '';
        if (in_array($role, ['admin', 'editor'], true) && $userId !== (int)$_SESSION['user_id']) {
            $pdo->prepare("UPDATE users SET role = :role WHERE id = :id")
                ->execute([':role' => $role, ':id' => $userId]);
            logActivity('user.role_updated', 'user', $userId, 'Changed role to ' . $role);
            setFlash('success', 'Role updated.');
        } elseif ($userId === (int)$_SESSION['user_id']) {
            setFlash('warning', 'You cannot change your own role here.');
        }
        header('Location: ' . BASE_URL . '/admin/users.php');
        exit;
    }

    if (isset($_POST['toggle_active']) && $userId > 0 && $userId !== (int)$_SESSION['user_id']) {
        $pdo->prepare("UPDATE users SET is_active = NOT is_active WHERE id = :id")
            ->execute([':id' => $userId]);
        logActivity('user.status_updated', 'user', $userId, 'Toggled active status');
        setFlash('success', 'User status updated.');
        header('Location: ' . BASE_URL . '/admin/users.php');
        exit;
    }

    if (isset($_POST['delete_user']) && $userId > 0) {
        if ($userId === (int)$_SESSION['user_id']) {
            setFlash('danger', 'You cannot delete your own account.');
        } else {
            $pdo->prepare("DELETE FROM users WHERE id = :id")->execute([':id' => $userId]);
            logActivity('user.deleted', 'user', $userId, 'Deleted user #' . $userId);
            setFlash('success', 'User deleted.');
        }
        header('Location: ' . BASE_URL . '/admin/users.php');
        exit;
    }
}

$users = $pdo->query("SELECT id, username, email, role, is_active, created_at FROM users ORDER BY username")->fetchAll();

include __DIR__ . '/../templates/admin_header.php';
?>

<div class="page-header">
    <h1>Users</h1>
</div>

<div class="form-card mb-2" style="max-width:520px;margin-bottom:24px">
    <h3 style="margin-bottom:14px">Create user</h3>
    <p class="text-muted" style="margin-bottom:12px;font-size:13px">Public registration is disabled. Add accounts here.</p>
    <?php foreach ($createErrors as $e): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($e) ?></div>
    <?php endforeach; ?>
    <form method="post">
        <?= csrfField() ?>
        <div class="form-group">
            <label for="new_username">Username</label>
            <input type="text" id="new_username" name="new_username" class="form-control" required
                   value="<?= htmlspecialchars($_POST['new_username'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="new_email">Email</label>
            <input type="email" id="new_email" name="new_email" class="form-control" required
                   value="<?= htmlspecialchars($_POST['new_email'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="new_password">Password (min <?= MIN_PASSWORD_LENGTH ?>)</label>
            <input type="password" id="new_password" name="new_password" class="form-control" required minlength="<?= MIN_PASSWORD_LENGTH ?>">
        </div>
        <div class="form-group">
            <label for="new_role">Role</label>
            <select id="new_role" name="new_role" class="form-control">
                <option value="editor">editor</option>
                <option value="admin">admin</option>
            </select>
        </div>
        <button type="submit" name="create_user" value="1" class="btn btn-primary">Create user</button>
    </form>
</div>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Username</th>
                <th>Email</th>
                <th>Role</th>
                <th>Status</th>
                <th>Joined</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= htmlspecialchars($u['username']) ?></td>
                    <td><?= htmlspecialchars($u['email']) ?></td>
                    <td>
                        <?php if ((int)$u['id'] === (int)$_SESSION['user_id']): ?>
                            <?= htmlspecialchars($u['role']) ?>
                        <?php else: ?>
                            <form method="post" style="display:inline-flex;gap:6px;align-items:center">
                                <?= csrfField() ?>
                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                <select name="role" class="form-control" style="width:auto;padding:4px 8px">
                                    <option value="editor" <?= $u['role'] === 'editor' ? 'selected' : '' ?>>editor</option>
                                    <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>admin</option>
                                </select>
                                <button type="submit" name="update_role" class="btn btn-primary btn-sm">Save</button>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($u['is_active']): ?>
                            <span class="badge badge-published">Active</span>
                        <?php else: ?>
                            <span class="badge badge-archived">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td><?= date('M j, Y', strtotime($u['created_at'])) ?></td>
                    <td class="actions">
                        <a href="<?= BASE_URL ?>/admin/user_edit.php?id=<?= (int)$u['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                        <?php if ((int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                            <form method="post" style="display:inline">
                                <?= csrfField() ?>
                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                <button type="submit" name="toggle_active" class="btn btn-outline btn-sm">
                                    <?= $u['is_active'] ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                            <form method="post" style="display:inline" onsubmit="return confirm('Delete this user?');">
                                <?= csrfField() ?>
                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                <button type="submit" name="delete_user" class="btn btn-danger btn-sm">Delete</button>
                            </form>
                        <?php else: ?>
                            <span class="text-muted">You</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/../templates/admin_footer.php'; ?>
