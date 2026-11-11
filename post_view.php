<?php
// post_view.php - Single post + comments
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
ensureSchema();

$slug = trim($_GET['slug'] ?? '');
if ($slug === '') {
    header('Location: ' . BASE_URL . '/');
    exit;
}

$page_title = '';
$commentErrors = [];
$currentUser = getCurrentUser();

// Mutations first (never served from cache)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['vote_entity'])) {
    requireCsrf();
    if (!$currentUser) {
        setFlash('warning', 'Please log in to vote.');
        header('Location: ' . BASE_URL . '/admin/login.php');
        exit;
    }
    $etype = $_POST['vote_entity'] ?? '';
    $eid = (int)($_POST['vote_id'] ?? 0);
    $val = (int)($_POST['vote_value'] ?? 0);
    if (in_array($etype, ['post', 'comment'], true) && $eid > 0 && in_array($val, [1, -1], true)) {
        // Verify entity exists and belongs to this post
        $ok = false;
        if ($etype === 'post') {
            $chk = $pdo->prepare("SELECT id FROM posts WHERE id = :id AND slug = :slug AND status = 'published'");
            $chk->execute([':id' => $eid, ':slug' => $slug]);
            $ok = (bool)$chk->fetch();
        } else {
            $chk = $pdo->prepare("SELECT c.id FROM comments c JOIN posts p ON p.id = c.post_id WHERE c.id = :id AND p.slug = :slug AND c.is_approved = 1");
            $chk->execute([':id' => $eid, ':slug' => $slug]);
            $ok = (bool)$chk->fetch();
        }
        if ($ok) {
            castVote((int)$currentUser['id'], $etype, $eid, $val);
            cacheBustContent();
        }
        $wantsJson = ($_POST['ajax'] ?? '') === '1'
            || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
        if ($wantsJson) {
            $summary = $ok
                ? getVoteSummary($etype, $eid, (int)$currentUser['id'])
                : ['score' => 0, 'mine' => 0];
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => $ok,
                'score' => $summary['score'],
                'mine' => $summary['mine'],
            ]);
            exit;
        }
    }
    $hash = $etype === 'comment' ? '#comments' : '#post-votes';
    header('Location: ' . BASE_URL . '/post_view.php?slug=' . urlencode($slug) . $hash);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_comment'])) {
    $wantsJson = ($_POST['ajax'] ?? '') === '1'
        || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    $jsonOut = static function (array $payload, int $code = 200): void {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    };
    requireCsrf();
    if (!$currentUser) {
        if ($wantsJson) {
            $jsonOut(['ok' => false, 'errors' => ['Please log in to comment.']], 401);
        }
        setFlash('warning', 'Please log in to comment.');
        header('Location: ' . BASE_URL . '/admin/login.php');
        exit;
    }
    if (!rateLimitCheck('comment', RATE_LIMIT_COMMENT, RATE_LIMIT_COMMENT_WINDOW)
        || !rateLimitHit('comment-user:' . (int)$currentUser['id'], RATE_LIMIT_COMMENT, RATE_LIMIT_COMMENT_WINDOW)) {
        $commentErrors[] = 'Too many comments. Please wait a few minutes.';
    } else {
        $body = trim($_POST['body'] ?? '');
        if ($body === '') {
            $commentErrors[] = 'Comment cannot be empty.';
        } elseif (mb_strlen($body) > 5000) {
            $commentErrors[] = 'Comment is too long (max 5000 characters).';
        } else {
            $stmt = $pdo->prepare("SELECT id, title FROM posts WHERE slug = :slug AND status = 'published' LIMIT 1");
            $stmt->execute([':slug' => $slug]);
            $postRow = $stmt->fetch();
            if (!$postRow) {
                if ($wantsJson) {
                    $jsonOut(['ok' => false, 'errors' => ['Post not found.']], 404);
                }
                http_response_code(404);
                die('Post not found');
            }
            $bodyClean = htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $approved = (!COMMENTS_REQUIRE_APPROVAL || isAdmin()) ? 1 : 0;
            $ins = $pdo->prepare("INSERT INTO comments (post_id, user_id, body, is_approved) VALUES (:pid, :uid, :body, :ok)");
            $ins->execute([
                ':pid'  => $postRow['id'],
                ':uid'  => $currentUser['id'],
                ':body' => $bodyClean,
                ':ok'   => $approved,
            ]);
            $commentId = (int)$pdo->lastInsertId();
            logActivity('comment.created', 'comment', $commentId, 'Commented on "' . $postRow['title'] . '"');
            cacheBustContent();
            $message = $approved ? 'Comment posted.' : 'Comment submitted and waiting for approval.';
            if ($wantsJson) {
                $html = '';
                if ($approved) {
                    $username = htmlspecialchars($currentUser['username'], ENT_QUOTES, 'UTF-8');
                    $when = htmlspecialchars(date('M j, Y H:i'), ENT_QUOTES, 'UTF-8');
                    $html = '<li class="comment-item" id="comment-' . $commentId . '">'
                        . '<div class="comment-meta"><strong>' . $username . '</strong>'
                        . '<span class="text-muted"> · ' . $when . '</span></div>'
                        . '<div class="comment-body">' . nl2br($bodyClean) . '</div>'
                        . '<div class="comment-footer">'
                        . renderVoteWidget('comment', $commentId, 0, 0, true)
                        . '<form method="post" class="comment-actions" onsubmit="return confirm(\'Delete this comment?\');">'
                        . csrfField()
                        . '<input type="hidden" name="comment_id" value="' . $commentId . '">'
                        . '<button type="submit" name="delete_comment" class="btn btn-outline btn-sm">Delete</button>'
                        . '</form></div></li>';
                }
                $jsonOut([
                    'ok' => true,
                    'approved' => (bool)$approved,
                    'message' => $message,
                    'html' => $html,
                ]);
            }
            setFlash('success', $message);
            header('Location: ' . BASE_URL . '/post_view.php?slug=' . urlencode($slug) . '#comments');
            exit;
        }
    }
    if ($wantsJson && $commentErrors) {
        $jsonOut(['ok' => false, 'errors' => $commentErrors], 422);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_comment'])) {
    $wantsJson = ($_POST['ajax'] ?? '') === '1'
        || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    requireCsrf();
    $cid = (int)($_POST['comment_id'] ?? 0);
    $deleted = false;
    if ($currentUser && $cid > 0) {
        $stmt = $pdo->prepare("SELECT id, title FROM posts WHERE slug = :slug AND status = 'published' LIMIT 1");
        $stmt->execute([':slug' => $slug]);
        $postRow = $stmt->fetch();
        if ($postRow) {
            $cStmt = $pdo->prepare("SELECT * FROM comments WHERE id = :id AND post_id = :pid");
            $cStmt->execute([':id' => $cid, ':pid' => $postRow['id']]);
            $comment = $cStmt->fetch();
            if ($comment && (isAdmin() || (int)$comment['user_id'] === (int)$currentUser['id'])) {
                $pdo->prepare("DELETE FROM comments WHERE id = :id")->execute([':id' => $cid]);
                logActivity('comment.deleted', 'comment', $cid, 'Deleted comment on "' . $postRow['title'] . '"');
                cacheBustContent();
                $deleted = true;
            }
        }
    }
    if ($wantsJson) {
        http_response_code($deleted ? 200 : 403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => $deleted,
            'id' => $cid,
            'message' => $deleted ? 'Comment deleted.' : 'You cannot delete this comment.',
        ]);
        exit;
    }
    if ($deleted) {
        setFlash('success', 'Comment deleted.');
    }
    header('Location: ' . BASE_URL . '/post_view.php?slug=' . urlencode($slug) . '#comments');
    exit;
}

// Cache full post payload for guests (logged-in users skip cache so forms stay fresh)
$cacheKey = 'post_view:' . $slug;
$cached = (!$currentUser && empty($commentErrors)) ? cacheGet($cacheKey) : null;

if ($cached) {
    $post = $cached['post'];
    $tags = $cached['tags'];
    $comments = $cached['comments'];
    $page_title = $post['title'];
} else {
    $stmt = $pdo->prepare("
        SELECT p.*, c.name AS category_name, c.slug AS category_slug, u.username AS author_name
        FROM posts p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN users u ON p.author_id = u.id
        WHERE p.slug = :slug AND p.status = 'published'
        LIMIT 1
    ");
    $stmt->execute([':slug' => $slug]);
    $post = $stmt->fetch();

    if (!$post) {
        http_response_code(404);
        $page_title = 'Not Found';
        include __DIR__ . '/templates/header.php';
        echo '<div class="empty-state"><h3>Post not found</h3><p><a href="' . BASE_URL . '/">Back to home</a></p></div>';
        include __DIR__ . '/templates/footer.php';
        exit;
    }

    $page_title = $post['title'];

    $tagStmt = $pdo->prepare("
        SELECT t.name, t.slug FROM tags t
        JOIN post_tags pt ON t.id = pt.tag_id
        WHERE pt.post_id = :id ORDER BY t.name
    ");
    $tagStmt->execute([':id' => $post['id']]);
    $tags = $tagStmt->fetchAll();

    $commentsStmt = $pdo->prepare("
        SELECT c.*, u.username
        FROM comments c
        JOIN users u ON c.user_id = u.id
        WHERE c.post_id = :pid AND c.is_approved = 1
        ORDER BY c.created_at ASC
    ");
    $commentsStmt->execute([':pid' => $post['id']]);
    $comments = $commentsStmt->fetchAll();

    if (!$currentUser) {
        cacheSet($cacheKey, ['post' => $post, 'tags' => $tags, 'comments' => $comments], CACHE_TTL);
    }
}

$uid = $currentUser ? (int)$currentUser['id'] : null;
$postVote = getVoteSummary('post', (int)$post['id'], $uid);
$commentIds = array_map(static fn($c) => (int)$c['id'], $comments);
$commentVotes = getVoteSummaries('comment', $commentIds, $uid);

include __DIR__ . '/templates/header.php';
?>

<article class="post-article">
    <p class="meta">
        <a href="<?= BASE_URL ?>/">Home</a>
        <?php if ($post['category_name']): ?>
            / <a href="<?= BASE_URL ?>/?category=<?= urlencode($post['category_slug']) ?>"><?= htmlspecialchars($post['category_name']) ?></a>
        <?php endif; ?>
    </p>
    <h1><?= htmlspecialchars($post['title']) ?></h1>
    <?php
    $canEdit = $currentUser && (
        isAdmin() || (int)($post['author_id'] ?? 0) === (int)$currentUser['id']
    );
    ?>
    <?php if ($canEdit): ?>
        <p class="post-actions" style="margin: 8px 0 16px;">
            <a href="<?= BASE_URL ?>/admin/posts/edit.php?id=<?= (int)$post['id'] ?>" class="btn btn-outline btn-sm">Edit post</a>
        </p>
    <?php endif; ?>
    <p class="meta">
        By <?= htmlspecialchars($post['author_name'] ?? 'Unknown') ?>
        · <?= date('F j, Y', strtotime($post['created_at'])) ?>
        <?php if ($post['updated_at'] !== $post['created_at']): ?>
            · Updated <?= date('M j, Y', strtotime($post['updated_at'])) ?>
        <?php endif; ?>
    </p>

    <?php if (!empty($post['featured_image'])): ?>
        <figure class="post-featured">
            <img src="<?= htmlspecialchars($post['featured_image']) ?>" alt="<?= htmlspecialchars($post['title']) ?>">
        </figure>
    <?php endif; ?>

    <div class="post-content">
        <?= sanitizeHtml($post['content']) ?>
    </div>

    <div id="post-votes" class="post-votes">
        <?= renderVoteWidget('post', (int)$post['id'], $postVote['score'], $postVote['mine'], (bool)$currentUser) ?>
        <span class="vote-label text-muted">
            <?= $currentUser ? 'Vote on this post' : '<a href="' . BASE_URL . '/admin/login.php">Log in</a> to vote' ?>
        </span>
    </div>

    <?php if ($tags): ?>
        <div class="tags">
            <?php foreach ($tags as $tag): ?>
                <a class="tag-pill" href="<?= BASE_URL ?>/tag_view.php?slug=<?= urlencode($tag['slug']) ?>">
                    <?= htmlspecialchars($tag['name']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="comments-section" id="comments">
        <h2>Comments <span class="text-muted">(<?= count($comments) ?>)</span></h2>

        <?php if ($comments): ?>
            <ul class="comment-list">
                <?php foreach ($comments as $c): ?>
                    <li class="comment-item" id="comment-<?= (int)$c['id'] ?>">
                        <div class="comment-meta">
                            <strong><?= htmlspecialchars($c['username']) ?></strong>
                            <span class="text-muted">· <?= date('M j, Y H:i', strtotime($c['created_at'])) ?></span>
                        </div>
                        <div class="comment-body"><?= nl2br($c['body']) ?></div>
                        <div class="comment-footer">
                            <?php
                            $cv = $commentVotes[(int)$c['id']] ?? ['score' => 0, 'mine' => 0];
                            echo renderVoteWidget('comment', (int)$c['id'], $cv['score'], $cv['mine'], (bool)$currentUser);
                            ?>
                            <?php if ($currentUser && (isAdmin() || (int)$c['user_id'] === (int)$currentUser['id'])): ?>
                                <form method="post" class="comment-actions" onsubmit="return confirm('Delete this comment?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="comment_id" value="<?= (int)$c['id'] ?>">
                                    <button type="submit" name="delete_comment" class="btn btn-outline btn-sm">Delete</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="text-muted">No comments yet.</p>
        <?php endif; ?>

        <div class="comment-form-wrap">
            <?php if ($currentUser): ?>
                <h3>Leave a comment</h3>
                <?php foreach ($commentErrors as $e): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($e) ?></div>
                <?php endforeach; ?>
                <form method="post" class="comment-form">
                    <?= csrfField() ?>
                    <div class="form-group">
                        <label for="body">Comment as <strong><?= htmlspecialchars($currentUser['username']) ?></strong></label>
                        <textarea id="body" name="body" class="form-control" rows="4" required maxlength="5000"
                                  placeholder="Write your comment…"><?= htmlspecialchars($_POST['body'] ?? '') ?></textarea>
                    </div>
                    <button type="submit" name="add_comment" value="1" class="btn btn-primary">Post comment</button>
                </form>
            <?php else: ?>
                <div class="comment-login-prompt">
                    <p><a href="<?= BASE_URL ?>/admin/login.php">Log in</a> to leave a comment. Registration is by invitation only.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <p class="mt-2"><a href="<?= BASE_URL ?>/" class="btn btn-outline btn-sm">← All posts</a></p>
</article>

<?php include __DIR__ . '/templates/footer.php'; ?>
