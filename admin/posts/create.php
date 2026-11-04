<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../auth.php';
requireEditor();
ensureSchema();

$page_title = 'New Post';
$use_editor = true;
$errors = [];

$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll();
$allTags = $pdo->query("SELECT id, name FROM tags ORDER BY name")->fetchAll();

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

    if ($title === '') {
        $errors[] = 'Title is required.';
    } elseif (strlen($title) > 255) {
        $errors[] = 'Title must be under 255 characters.';
    }
    // Strip empty editor markup
    $plain = trim(strip_tags($content));
    if ($plain === '') {
        $errors[] = 'Content is required.';
    }

    $featuredImage = null;
    if (!empty($_FILES['featured_image']['name'])) {
        $uploadError = null;
        $featuredImage = handleImageUpload($_FILES['featured_image'], $uploadError);
        if ($featuredImage === null && $uploadError) {
            $errors[] = $uploadError;
        }
    }

    if (!$errors) {
        $content = sanitizeHtml($content);
        $slug = slugify($title);
        $check = $pdo->prepare("SELECT id FROM posts WHERE slug = :slug");
        $check->execute([':slug' => $slug]);
        if ($check->fetch()) {
            $slug .= '-' . time();
        }

        $stmt = $pdo->prepare("
            INSERT INTO posts (title, slug, content, excerpt, author_id, category_id, status, featured, featured_image)
            VALUES (:title, :slug, :content, :excerpt, :author_id, :category_id, :status, :featured, :featured_image)
        ");
        $stmt->execute([
            ':title'          => $title,
            ':slug'           => $slug,
            ':content'        => $content,
            ':excerpt'        => $excerpt ?: null,
            ':author_id'      => $_SESSION['user_id'],
            ':category_id'    => $category_id,
            ':status'         => $status,
            ':featured'       => $featured,
            ':featured_image' => $featuredImage,
        ]);
        $postId = (int)$pdo->lastInsertId();

        if ($tag_ids) {
            $ins = $pdo->prepare("INSERT IGNORE INTO post_tags (post_id, tag_id) VALUES (:pid, :tid)");
            foreach ($tag_ids as $tid) {
                if ($tid > 0) {
                    $ins->execute([':pid' => $postId, ':tid' => $tid]);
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
                        ->execute([$postId, $tid]);
                }
            }
        }

        cacheBustContent();
        logActivity('post.created', 'post', $postId, 'Created post "' . $title . '" (' . $status . ')');
        setFlash('success', 'Post created successfully.');
        header('Location: ' . BASE_URL . '/admin/posts/edit.php?id=' . $postId);
        exit;
    }
}

include __DIR__ . '/../../templates/admin_header.php';
?>

<div class="page-header">
    <h1>New Post</h1>
    <a href="<?= BASE_URL ?>/admin/posts/index.php" class="btn btn-outline btn-sm">← All posts</a>
</div>

<?php foreach ($errors as $e): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($e) ?></div>
<?php endforeach; ?>

<form method="post" class="form-card form-wide" enctype="multipart/form-data">
        <?= csrfField() ?>
    <div class="form-group">
        <label for="title">Title *</label>
        <input type="text" id="title" name="title" class="form-control" required maxlength="255"
               value="<?= htmlspecialchars($_POST['title'] ?? '') ?>">
    </div>

    <div class="form-group">
        <label for="content">Content *</label>
        <textarea id="content" name="content" class="form-control" rows="14"><?= htmlspecialchars($_POST['content'] ?? '') ?></textarea>
        <p class="field-hint">Use the toolbar to format text and insert images.</p>
    </div>

    <div class="form-group">
        <label for="excerpt">Excerpt</label>
        <textarea id="excerpt" name="excerpt" class="form-control" rows="3" placeholder="Short summary (optional)"><?= htmlspecialchars($_POST['excerpt'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
        <label for="featured_image_file">Featured image</label>
        <input type="file" id="featured_image_file" name="featured_image" class="form-control" accept="image/jpeg,image/png,image/gif,image/webp">
        <img id="featured_preview" class="featured-preview" alt="Preview" style="display:none">
        <p class="field-hint">JPEG, PNG, GIF or WebP · max <?= MAX_UPLOAD_SIZE / 1024 / 1024 ?>MB</p>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label for="category_id">Category</label>
            <select id="category_id" name="category_id" class="form-control">
                <option value="">— None —</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= ((int)($_POST['category_id'] ?? 0) === (int)$c['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="status">Status</label>
            <select id="status" name="status" class="form-control">
                <option value="draft" <?= ($_POST['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft</option>
                <option value="published" <?= ($_POST['status'] ?? '') === 'published' ? 'selected' : '' ?>>Published</option>
                <option value="archived" <?= ($_POST['status'] ?? '') === 'archived' ? 'selected' : '' ?>>Archived</option>
            </select>
        </div>
    </div>

    <div class="form-group">
        <label class="form-check">
            <input type="checkbox" name="featured" value="1" <?= !empty($_POST['featured']) ? 'checked' : '' ?>>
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
                            <?= in_array($t['id'], array_map('intval', $_POST['tags'] ?? []), true) ? 'checked' : '' ?>>
                        <?= htmlspecialchars($t['name']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="form-group">
        <label for="new_tags">Add new tags (comma-separated)</label>
        <input type="text" id="new_tags" name="new_tags" class="form-control" placeholder="e.g. php, tutorial"
               value="<?= htmlspecialchars($_POST['new_tags'] ?? '') ?>">
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Create post</button>
        <a href="<?= BASE_URL ?>/admin/posts/index.php" class="btn btn-outline">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../../templates/admin_footer.php'; ?>
