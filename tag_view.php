<?php
// tag_view.php - Posts by tag
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

$slug = trim($_GET['slug'] ?? '');
if ($slug === '') {
    header('Location: ' . BASE_URL . '/');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM tags WHERE slug = :slug LIMIT 1");
$stmt->execute([':slug' => $slug]);
$tag = $stmt->fetch();

if (!$tag) {
    http_response_code(404);
    $page_title = 'Tag not found';
    include __DIR__ . '/templates/header.php';
    echo '<div class="empty-state"><h3>Tag not found</h3><p><a href="' . BASE_URL . '/">Back to home</a></p></div>';
    include __DIR__ . '/templates/footer.php';
    exit;
}

$page_title = 'Tag: ' . $tag['name'];

$postsStmt = $pdo->prepare("
    SELECT p.*, c.name AS category_name, c.slug AS category_slug, u.username AS author_name
    FROM posts p
    JOIN post_tags pt ON p.id = pt.post_id
    LEFT JOIN categories c ON p.category_id = c.id
    LEFT JOIN users u ON p.author_id = u.id
    WHERE pt.tag_id = :tid AND p.status = 'published'
    ORDER BY p.created_at DESC
");
$postsStmt->execute([':tid' => $tag['id']]);
$posts = $postsStmt->fetchAll();

include __DIR__ . '/templates/header.php';
?>

<h1 style="margin-bottom:20px">Tag: <?= htmlspecialchars($tag['name']) ?></h1>
<p class="text-muted mb-2"><?= count($posts) ?> post(s)</p>

<div class="post-list">
    <?php if (empty($posts)): ?>
        <div class="empty-state"><h3>No published posts with this tag</h3></div>
    <?php else: ?>
        <?php foreach ($posts as $post): ?>
            <article class="card">
                <div class="card-body">
                    <h2><a href="<?= BASE_URL ?>/post_view.php?slug=<?= urlencode($post['slug']) ?>"><?= htmlspecialchars($post['title']) ?></a></h2>
                    <p class="meta">
                        By <?= htmlspecialchars($post['author_name'] ?? 'Unknown') ?>
                        · <?= date('M j, Y', strtotime($post['created_at'])) ?>
                    </p>
                    <p class="excerpt"><?= htmlspecialchars($post['excerpt'] ?: mb_substr(strip_tags($post['content']), 0, 180) . '…') ?></p>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<p class="mt-2"><a href="<?= BASE_URL ?>/" class="btn btn-outline btn-sm">← Home</a></p>

<?php include __DIR__ . '/templates/footer.php'; ?>
