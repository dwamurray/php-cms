<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../auth.php';
requireEditor();

if (!hasPermission('delete_post')) {
    http_response_code(403);
    die('Access Denied');
}

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id < 1) {
    setFlash('danger', 'Invalid post.');
    header('Location: ' . BASE_URL . '/admin/posts/index.php');
    exit;
}

$stmt = $pdo->prepare("SELECT id, title, author_id FROM posts WHERE id = :id");
$stmt->execute([':id' => $id]);
$post = $stmt->fetch();

if (!$post) {
    setFlash('danger', 'Post not found.');
    header('Location: ' . BASE_URL . '/admin/posts/index.php');
    exit;
}

if (!isAdmin() && (int)$post['author_id'] !== (int)$_SESSION['user_id']) {
    http_response_code(403);
    die('You cannot delete this post.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['confirm'])) {
    requireCsrf();
    $title = $post['title'] ?? ('#' . $id);
    $pdo->prepare("DELETE FROM posts WHERE id = :id")->execute([':id' => $id]);
    cacheBustContent();
        logActivity('post.deleted', 'post', $id, 'Deleted post "' . $title . '"');
    setFlash('success', 'Post deleted.');
    header('Location: ' . BASE_URL . '/admin/posts/index.php');
    exit;
}

$page_title = 'Delete Post';
include __DIR__ . '/../../templates/admin_header.php';
?>

<div class="page-header">
    <h1>Delete Post</h1>
</div>

<div class="form-card">
    <p>Are you sure you want to permanently delete this post?</p>
    <p style="font-size:1.15rem;font-weight:600;margin:16px 0"><?= htmlspecialchars($post['title']) ?></p>
    <p class="text-muted">This cannot be undone.</p>
    <form method="post" class="form-actions">
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <button type="submit" name="confirm" value="1" class="btn btn-danger">Yes, delete</button>
        <a href="<?= BASE_URL ?>/admin/posts/index.php" class="btn btn-outline">Cancel</a>
    </form>
</div>

<?php include __DIR__ . '/../../templates/admin_footer.php'; ?>
