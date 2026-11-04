<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
requireEditor();

$page_title = 'Categories';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    if (isset($_POST['create'])) {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            setFlash('danger', 'Name is required.');
        } else {
            $slug = slugify($name);
            try {
                $pdo->prepare("INSERT INTO categories (name, slug) VALUES (:n, :s)")
                    ->execute([':n' => $name, ':s' => $slug]);
                $cid = (int)$pdo->lastInsertId();
                cacheBustContent();
                logActivity('category.created', 'category', $cid, 'Created category "' . $name . '"');
                setFlash('success', 'Category created.');
            } catch (PDOException $e) {
                setFlash('danger', 'Category already exists or invalid.');
            }
        }
        header('Location: ' . BASE_URL . '/admin/categories.php');
        exit;
    }

    if (isset($_POST['delete'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("DELETE FROM categories WHERE id = :id")->execute([':id' => $id]);
            cacheBustContent();
            logActivity('category.deleted', 'category', $id, 'Deleted category #' . $id);
            setFlash('success', 'Category deleted.');
        }
        header('Location: ' . BASE_URL . '/admin/categories.php');
        exit;
    }
}

$categories = $pdo->query("
    SELECT c.*, COUNT(p.id) AS post_count
    FROM categories c
    LEFT JOIN posts p ON p.category_id = c.id
    GROUP BY c.id
    ORDER BY c.name
")->fetchAll();

include __DIR__ . '/../templates/admin_header.php';
?>

<div class="page-header">
    <h1>Categories</h1>
</div>

<div style="display:grid;grid-template-columns:1fr 320px;gap:24px" class="cat-layout">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Slug</th>
                    <th>Posts</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($categories)): ?>
                    <tr><td colspan="4" class="text-muted">No categories yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($categories as $c): ?>
                        <tr>
                            <td><?= htmlspecialchars($c['name']) ?></td>
                            <td class="text-muted"><?= htmlspecialchars($c['slug']) ?></td>
                            <td><?= (int)$c['post_count'] ?></td>
                            <td>
                                <form method="post" onsubmit="return confirm('Delete this category? Posts will be uncategorized.');">
        <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                    <button type="submit" name="delete" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="form-card">
        <h3 style="margin-bottom:16px">Add category</h3>
        <form method="post">
        <?= csrfField() ?>
            <div class="form-group">
                <label for="name">Name</label>
                <input type="text" id="name" name="name" class="form-control" required>
            </div>
            <button type="submit" name="create" class="btn btn-primary">Create</button>
        </form>
    </div>
</div>

<style>
@media (max-width: 700px) {
    .cat-layout { grid-template-columns: 1fr !important; }
}
</style>

<?php include __DIR__ . '/../templates/admin_footer.php'; ?>
