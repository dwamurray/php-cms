<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../auth.php';
requireEditor();
ensureSchema();

$id = (int)($_GET['id'] ?? 0);
if ($id < 1) {
    setFlash('danger', 'Invalid post.');
    header('Location: ' . BASE_URL . '/admin/posts/index.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM posts WHERE id = :id");
$stmt->execute([':id' => $id]);
$post = $stmt->fetch();

if (!$post) {
    setFlash('danger', 'Post not found.');
    header('Location: ' . BASE_URL . '/admin/posts/index.php');
    exit;
}

if (!isAdmin() && (int)$post['author_id'] !== (int)$_SESSION['user_id']) {
    http_response_code(403);
    die('You do not have permission to edit this post.');
}

$page_title = 'Edit: ' . $post['title'];
$use_editor = true;
$errors = [];

$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll();
$allTags = $pdo->query("SELECT id, name FROM tags ORDER BY name")->fetchAll();

$currentTags = $pdo->prepare("SELECT tag_id FROM post_tags WHERE post_id = :id");
$currentTags->execute([':id' => $id]);
$currentTagIds = array_column($currentTags->fetchAll(), 'tag_id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $excerpt = trim($_POST['excerpt'] ?? '');
    $category_id = (int)($_POST['category_id'] ?? 0) ?: null;
    $status = in_array($_POST['status'] ?? '', ['draft', 'published', 'archived'], true)
        ? $_POST['status'] : 'draft';
    $featured = !empty($_POST['featured']) ? 1 : 0;
    $tag_ids = array_map('intval', $_POST['tags'] ?? []);
    $slugInput = trim($_POST['slug'] ?? '');
    $removeFeatured = !empty($_POST['remove_featured_image']);

    if ($title === '') {
        $errors[] = 'Title is required.';
    }
    $plain = trim(strip_tags($content));
    if ($plain === '') {
        $errors[] = 'Content is required.';
    }

    $featuredImage = $post['featured_image'] ?? null;
    if ($removeFeatured) {
        $featuredImage = null;
    }
    if (!empty($_FILES['featured_image']['name'])) {
        $uploadError = null;
        $newImg = handleImageUpload($_FILES['featured_image'], $uploadError);
        if ($newImg === null && $uploadError) {
            $errors[] = $uploadError;
        } elseif ($newImg) {
            $featuredImage = $newImg;
        }
    }

    $slug = $slugInput !== '' ? slugify($slugInput) : slugify($title);
    $check = $pdo->prepare("SELECT id FROM posts WHERE slug = :slug AND id != :id");
    $check->execute([':slug' => $slug, ':id' => $id]);
    if ($check->fetch()) {
        $slug .= '-' . $id;
    }

    if (!$errors) {
        $content = sanitizeHtml($content);

        $upd = $pdo->prepare("
            UPDATE posts SET
                title = :title, slug = :slug, content = :content, excerpt = :excerpt,
                category_id = :category_id, status = :status, featured = :featured,
                featured_image = :featured_image
            WHERE id = :id
        ");
        $upd->execute([
            ':title'          => $title,
            ':slug'           => $slug,
            ':content'        => $content,
            ':excerpt'        => $excerpt ?: null,
            ':category_id'    => $category_id,
            ':status'         => $status,
            ':featured'       => $featured,
            ':featured_image' => $featuredImage,
            ':id'             => $id,
        ]);

        $pdo->prepare("DELETE FROM post_tags WHERE post_id = :id")->execute([':id' => $id]);
        if ($tag_ids) {
            $ins = $pdo->prepare("INSERT IGNORE INTO post_tags (post_id, tag_id) VALUES (:pid, :tid)");
            foreach ($tag_ids as $tid) {
                if ($tid > 0) {
                    $ins->execute([':pid' => $id, ':tid' => $tid]);
                }
            }
        }

        $newTags = trim($_POST['new_tags'] ?? '');
        if ($newTags !== '') {
            foreach (array_filter(array_map('trim', explode(',', $newTags))) as $tagName) {
                $tSlug = slugify($tagName);
                $pdo->prepare("INSERT IGNORE INTO tags (name, slug) VALUES (:n, :s)")
                    ->execute([':n' => $tagName, ':s' => $tSlug]);
                $tid = $pdo->query("SELECT id FROM tags WHERE slug = " . $pdo->quote($tSlug))->fetchColumn();
                if ($tid) {
                    $pdo->prepare("INSERT IGNORE INTO post_tags (post_id, tag_id) VALUES (?, ?)")
                        ->execute([$id, $tid]);
                }
            }
        }

        cacheBustContent();
        logActivity('post.updated', 'post', $id, 'Updated post "' . $title . '" (' . $status . ')');
        setFlash('success', 'Post updated.');
        header('Location: ' . BASE_URL . '/admin/posts/edit.php?id=' . $id);
        exit;
    }

    $post = array_merge($post, [
        'title' => $title, 'content' => $content, 'excerpt' => $excerpt,
        'category_id' => $category_id, 'status' => $status, 'featured' => $featured,
        'slug' => $slug, 'featured_image' => $featuredImage,
    ]);
    $currentTagIds = $tag_ids;
}

include __DIR__ . '/../../templates/admin_header.php';
?>

<div class="page-header">
    <h1>Edit Post</h1>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <?php if ($post['status'] === 'published'): ?>
            <a href="<?= BASE_URL ?>/post_view.php?slug=<?= urlencode($post['slug']) ?>" class="btn btn-outline btn-sm" target="_blank">View live ↗</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/admin/posts/index.php" class="btn btn-outline btn-sm">← All posts</a>
    </div>
</div>

<?php foreach ($errors as $e): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($e) ?></div>
<?php endforeach; ?>

<form method="post" class="form-card form-wide" enctype="multipart/form-data">
        <?= csrfField() ?>
    <div class="form-group">
        <label for="title">Title *</label>
        <input type="text" id="title" name="title" class="form-control" required maxlength="255"
               value="<?= htmlspecialchars($post['title']) ?>">
    </div>
    <div class="form-group">
        <label for="slug">Slug</label>
        <input type="text" id="slug" name="slug" class="form-control"
               value="<?= htmlspecialchars($post['slug']) ?>">
    </div>

    <div class="form-group">
        <label for="content">Content *</label>
        <textarea id="content" name="content" class="form-control" rows="14"><?= htmlspecialchars($post['content']) ?></textarea>
        <p class="field-hint">Use the toolbar to format text and insert images.</p>
    </div>

    <div class="form-group">
        <label for="excerpt">Excerpt</label>
        <textarea id="excerpt" name="excerpt" class="form-control" rows="3"><?= htmlspecialchars($post['excerpt'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
        <label for="featured_image_file">Featured image</label>
        <input type="hidden" name="remove_featured_image" id="remove_featured_image" value="0">
        <input type="file" id="featured_image_file" name="featured_image" class="form-control" accept="image/jpeg,image/png,image/gif,image/webp">
        <?php
        $hasImg = !empty($post['featured_image']);
        ?>
        <img id="featured_preview" class="featured-preview" alt="Preview"
             src="<?= $hasImg ? htmlspecialchars($post['featured_image']) : '' ?>"
             style="<?= $hasImg ? '' : 'display:none' ?>">
        <button type="button" id="remove_featured" class="btn btn-outline btn-sm" style="margin-top:8px;<?= $hasImg ? '' : 'display:none' ?>">Remove image</button>
        <p class="field-hint">JPEG, PNG, GIF or WebP · max <?= MAX_UPLOAD_SIZE / 1024 / 1024 ?>MB</p>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label for="category_id">Category</label>
            <select id="category_id" name="category_id" class="form-control">
                <option value="">— None —</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= (int)$post['category_id'] === (int)$c['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="status">Status</label>
            <select id="status" name="status" class="form-control">
                <option value="draft" <?= $post['status'] === 'draft' ? 'selected' : '' ?>>Draft</option>
                <option value="published" <?= $post['status'] === 'published' ? 'selected' : '' ?>>Published</option>
                <option value="archived" <?= $post['status'] === 'archived' ? 'selected' : '' ?>>Archived</option>
            </select>
        </div>
    </div>

    <div class="form-group">
        <label class="form-check">
            <input type="checkbox" name="featured" value="1" <?= $post['featured'] ? 'checked' : '' ?>>
            Featured post
        </label>
    </div>

    <?php if ($allTags): ?>
        <div class="form-group">
            <label>Tags</label>
            <div class="tag-checks">
                <?php foreach ($allTags as $t): ?>
                    <label class="form-check">
                        <input type="checkbox" name="tags[]" value="<?= (int)$t['id'] ?>"
                            <?= in_array((int)$t['id'], array_map('intval', $currentTagIds), true) ? 'checked' : '' ?>>
                        <?= htmlspecialchars($t['name']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="form-group">
        <label for="new_tags">Add new tags (comma-separated)</label>
        <input type="text" id="new_tags" name="new_tags" class="form-control" placeholder="e.g. php, tutorial">
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save changes</button>
        <?php if (hasPermission('delete_post')): ?>
            <a href="<?= BASE_URL ?>/admin/posts/delete.php?id=<?= $id ?>" class="btn btn-danger">Delete</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/admin/posts/index.php" class="btn btn-outline">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../../templates/admin_footer.php'; ?>
