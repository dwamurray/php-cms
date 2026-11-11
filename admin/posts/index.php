<?php
// admin/posts/index.php - Full post list (admin only area)
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../auth.php';
requireEditor();

$page_title = 'Manage Posts';

$status = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;

$where = ['1=1'];
$params = [];

// Editors only see their own posts; admins see all
if (!isAdmin()) {
    $where[] = 'p.author_id = :uid';
    $params[':uid'] = $_SESSION['user_id'];
}

if (in_array($status, ['draft', 'published', 'archived'], true)) {
    $where[] = 'p.status = :status';
    $params[':status'] = $status;
}

if ($q !== '') {
    $where[] = '(p.title LIKE :q_title OR p.content LIKE :q_content)';
    $like = '%' . $q . '%';
    $params[':q_title'] = $like;
    $params[':q_content'] = $like;
}

$whereSql = implode(' AND ', $where);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM posts p WHERE $whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare("
    SELECT p.*, u.username AS author_name, c.name AS category_name
    FROM posts p
    JOIN users u ON p.author_id = u.id
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE $whereSql
    ORDER BY p.updated_at DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$posts = $stmt->fetchAll();

include __DIR__ . '/../../templates/admin_header.php';
?>

<div class="page-header">
    <h1>Posts <span class="text-muted" style="font-size:1rem;font-weight:400">(<?= $total ?>)</span></h1>
    <a href="<?= BASE_URL ?>/admin/posts/create.php" class="btn btn-primary">+ New Post</a>
</div>

<form method="get" class="filters">
    <input type="text" name="q" class="form-control" placeholder="Search title or content…" value="<?= htmlspecialchars($q) ?>">
    <select name="status" class="form-control">
        <option value="">All statuses</option>
        <option value="published" <?= $status === 'published' ? 'selected' : '' ?>>Published</option>
        <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>Draft</option>
        <option value="archived" <?= $status === 'archived' ? 'selected' : '' ?>>Archived</option>
    </select>
    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    <?php if ($q !== '' || $status !== ''): ?>
        <a href="<?= BASE_URL ?>/admin/posts/index.php" class="btn btn-outline btn-sm">Clear</a>
    <?php endif; ?>
</form>

<?php if (empty($posts)): ?>
    <div class="empty-state">
        <h3>No posts found</h3>
        <p><a href="<?= BASE_URL ?>/admin/posts/create.php" class="btn btn-primary">Create a post</a></p>
    </div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Status</th>
                    <th>Author</th>
                    <th>Category</th>
                    <th>Updated</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($posts as $p): ?>
                    <tr>
                        <td>
                            <a href="<?= BASE_URL ?>/admin/posts/edit.php?id=<?= (int)$p['id'] ?>">
                                <?= htmlspecialchars($p['title']) ?>
                            </a>
                            <?php if ($p['featured']): ?>
                                <span class="badge badge-featured">Featured</span>
                            <?php endif; ?>
                            <?php if ($p['status'] === 'published'): ?>
                                <br><a href="<?= BASE_URL ?>/post_view.php?slug=<?= urlencode($p['slug']) ?>" class="text-muted" style="font-size:12px" target="_blank">View live ↗</a>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-<?= htmlspecialchars($p['status']) ?>"><?= htmlspecialchars($p['status']) ?></span></td>
                        <td><?= htmlspecialchars($p['author_name']) ?></td>
                        <td><?= htmlspecialchars($p['category_name'] ?? '—') ?></td>
                        <td><?= date('M j, Y H:i', strtotime($p['updated_at'])) ?></td>
                        <td class="actions">
                            <a href="<?= BASE_URL ?>/admin/posts/edit.php?id=<?= (int)$p['id'] ?>" class="btn btn-primary btn-sm">Edit</a>
                            <?php if (hasPermission('delete_post')): ?>
                                <a href="<?= BASE_URL ?>/admin/posts/delete.php?id=<?= (int)$p['id'] ?>" class="btn btn-danger btn-sm">Delete</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="pagination">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <?php $qs = http_build_query(array_filter(['page' => $i, 'status' => $status ?: null, 'q' => $q ?: null])); ?>
                <a href="?<?= $qs ?>" class="<?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/../../templates/admin_footer.php'; ?>
