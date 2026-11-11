<?php
// admin/comments.php - Moderate comments
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
requireEditor();
ensureSchema();

$page_title = 'Comments';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    requireCsrf();
    $cid = (int)$_POST['delete_id'];
    if ($cid > 0) {
        $row = $pdo->prepare("SELECT c.*, p.title AS post_title FROM comments c JOIN posts p ON c.post_id = p.id WHERE c.id = :id");
        $row->execute([':id' => $cid]);
        $comment = $row->fetch();
        if ($comment) {
            // Editors can only delete comments on their own posts unless admin
            $post = $pdo->prepare("SELECT author_id FROM posts WHERE id = :id");
            $post->execute([':id' => $comment['post_id']]);
            $postRow = $post->fetch();
            if (isAdmin() || ($postRow && (int)$postRow['author_id'] === (int)$_SESSION['user_id'])) {
                $pdo->prepare("DELETE FROM comments WHERE id = :id")->execute([':id' => $cid]);
                logActivity('comment.deleted', 'comment', $cid, 'Moderated comment on "' . ($comment['post_title'] ?? '') . '"');
                setFlash('success', 'Comment deleted.');
            } else {
                setFlash('danger', 'You cannot moderate this comment.');
            }
        }
    }
    header('Location: ' . BASE_URL . '/admin/comments.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['approve_id'])) {
    requireCsrf();
    $cid = (int)$_POST['approve_id'];
    if ($cid > 0) {
        $row = $pdo->prepare("SELECT c.*, p.title AS post_title, p.author_id FROM comments c JOIN posts p ON c.post_id = p.id WHERE c.id = :id");
        $row->execute([':id' => $cid]);
        $comment = $row->fetch();
        if ($comment && (isAdmin() || (int)$comment['author_id'] === (int)$_SESSION['user_id'])) {
            $pdo->prepare("UPDATE comments SET is_approved = 1 WHERE id = :id")->execute([':id' => $cid]);
            logActivity('comment.approved', 'comment', $cid, 'Approved comment on "' . ($comment['post_title'] ?? '') . '"');
            cacheBustContent();
            setFlash('success', 'Comment approved.');
        } else {
            setFlash('danger', 'You cannot moderate this comment.');
        }
    }
    header('Location: ' . BASE_URL . '/admin/comments.php');
    exit;
}

$q = trim($_GET['q'] ?? '');
$params = [];
$where = '1=1';
if ($q !== '') {
    $where = '(c.body LIKE :q_body OR u.username LIKE :q_user OR p.title LIKE :q_title)';
    $like = '%' . $q . '%';
    $params[':q_body'] = $like;
    $params[':q_user'] = $like;
    $params[':q_title'] = $like;
}
if (!isAdmin()) {
    $where .= ' AND p.author_id = :uid';
    $params[':uid'] = $_SESSION['user_id'];
}

$stmt = $pdo->prepare("
    SELECT c.*, u.username, p.title AS post_title, p.slug AS post_slug
    FROM comments c
    JOIN users u ON c.user_id = u.id
    JOIN posts p ON c.post_id = p.id
    WHERE $where
    ORDER BY c.created_at DESC
    LIMIT 100
");
$stmt->execute($params);
$comments = $stmt->fetchAll();

include __DIR__ . '/../templates/admin_header.php';
?>

<div class="page-header">
    <h1>Comments <span class="text-muted" style="font-size:1rem;font-weight:400">(<?= count($comments) ?>)</span></h1>
</div>

<form method="get" class="filters">
    <input type="text" name="q" class="form-control" placeholder="Search comments, users, posts…" value="<?= htmlspecialchars($q) ?>">
    <button type="submit" class="btn btn-primary btn-sm">Search</button>
    <?php if ($q !== ''): ?>
        <a href="<?= BASE_URL ?>/admin/comments.php" class="btn btn-outline btn-sm">Clear</a>
    <?php endif; ?>
</form>

<?php if (empty($comments)): ?>
    <div class="empty-state">
        <h3>No comments found</h3>
        <p class="text-muted">Comments from registered users will show up here.</p>
    </div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Author</th>
                    <th>Post</th>
                    <th>Comment</th>
                    <th>When</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($comments as $c): ?>
                    <tr>
                        <td><?= htmlspecialchars($c['username']) ?></td>
                        <td>
                            <a href="<?= BASE_URL ?>/post_view.php?slug=<?= urlencode($c['post_slug']) ?>#comments" target="_blank">
                                <?= htmlspecialchars($c['post_title']) ?>
                            </a>
                        </td>
                        <td style="max-width:360px"><?= htmlspecialchars(mb_substr(html_entity_decode($c['body']), 0, 160)) ?><?= mb_strlen($c['body']) > 160 ? '…' : '' ?></td>
                        <td style="white-space:nowrap"><?= date('M j, Y H:i', strtotime($c['created_at'])) ?></td>
                        <td><?= !empty($c['is_approved']) ? 'Published' : 'Pending' ?></td>
                        <td class="actions">
                            <?php if (empty($c['is_approved'])): ?>
                                <form method="post" style="display:inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="approve_id" value="<?= (int)$c['id'] ?>">
                                    <button type="submit" class="btn btn-success btn-sm">Approve</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" style="display:inline" onsubmit="return confirm('Delete this comment?');">
        <?= csrfField() ?>
                                <input type="hidden" name="delete_id" value="<?= (int)$c['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../templates/admin_footer.php'; ?>
