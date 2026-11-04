<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
requireEditor();
ensureSchema();

$page_title = 'Dashboard';

$published = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'published'")->fetchColumn();
$drafts    = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'draft'")->fetchColumn();
$cats      = (int)$pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
$tags      = (int)$pdo->query("SELECT COUNT(*) FROM tags")->fetchColumn();
$users     = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$comments  = (int)$pdo->query("SELECT COUNT(*) FROM comments")->fetchColumn();

$recent = $pdo->query("
    SELECT p.id, p.title, p.slug, p.status, p.created_at, u.username AS author_name, c.name AS category_name
    FROM posts p
    JOIN users u ON p.author_id = u.id
    LEFT JOIN categories c ON p.category_id = c.id
    ORDER BY p.created_at DESC
    LIMIT 8
")->fetchAll();

$activity = $pdo->query("
    SELECT a.*, u.username
    FROM activity_log a
    LEFT JOIN users u ON a.user_id = u.id
    ORDER BY a.created_at DESC
    LIMIT 20
")->fetchAll();

include __DIR__ . '/../templates/admin_header.php';
?>

<div class="page-header">
    <h1>Dashboard</h1>
    <a href="<?= BASE_URL ?>/admin/posts/create.php" class="btn btn-primary">+ New Post</a>
</div>

<div class="stats-grid">
    <div class="stat-card"><div class="num"><?= $published ?></div><div class="label">Published</div></div>
    <div class="stat-card"><div class="num"><?= $drafts ?></div><div class="label">Drafts</div></div>
    <div class="stat-card"><div class="num"><?= $comments ?></div><div class="label">Comments</div></div>
    <div class="stat-card"><div class="num"><?= $cats ?></div><div class="label">Categories</div></div>
    <div class="stat-card"><div class="num"><?= $tags ?></div><div class="label">Tags</div></div>
    <?php if (isAdmin()): ?>
        <div class="stat-card"><div class="num"><?= $users ?></div><div class="label">Users</div></div>
    <?php endif; ?>
</div>

<div class="dashboard-grid">
    <div>
        <div class="page-header" style="margin-top:8px">
            <h2 style="font-size:1.2rem">Recent posts</h2>
            <a href="<?= BASE_URL ?>/admin/posts/index.php" class="btn btn-outline btn-sm">View all</a>
        </div>

        <?php if (empty($recent)): ?>
            <div class="empty-state">
                <h3>No posts yet</h3>
                <p><a href="<?= BASE_URL ?>/admin/posts/create.php" class="btn btn-primary">Create your first post</a></p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Status</th>
                            <th>Author</th>
                            <th>Created</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent as $p): ?>
                            <tr>
                                <td><a href="<?= BASE_URL ?>/admin/posts/edit.php?id=<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['title']) ?></a></td>
                                <td><span class="badge badge-<?= htmlspecialchars($p['status']) ?>"><?= htmlspecialchars($p['status']) ?></span></td>
                                <td><?= htmlspecialchars($p['author_name']) ?></td>
                                <td><?= date('M j, Y', strtotime($p['created_at'])) ?></td>
                                <td class="actions">
                                    <a href="<?= BASE_URL ?>/admin/posts/edit.php?id=<?= (int)$p['id'] ?>" class="btn btn-primary btn-sm">Edit</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div>
        <div class="page-header" style="margin-top:8px">
            <h2 style="font-size:1.2rem">Activity log</h2>
            <a href="<?= BASE_URL ?>/admin/comments.php" class="btn btn-outline btn-sm">Moderate comments</a>
        </div>

        <?php if (empty($activity)): ?>
            <div class="empty-state">
                <h3>No activity yet</h3>
                <p class="text-muted">Actions like creating posts or comments will appear here.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>User</th>
                            <th>Action</th>
                            <th>Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activity as $a): ?>
                            <tr>
                                <td class="text-muted" style="white-space:nowrap"><?= date('M j, H:i', strtotime($a['created_at'])) ?></td>
                                <td><?= htmlspecialchars($a['username'] ?? 'System') ?></td>
                                <td><span class="badge badge-info"><?= htmlspecialchars($a['action']) ?></span></td>
                                <td><?= htmlspecialchars($a['detail'] ?? '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../templates/admin_footer.php'; ?>
