<?php
// index.php - Public homepage
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
ensureSchema();

$page_title = 'Home';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 8;
$search = trim($_GET['search'] ?? '');
$categorySlug = trim($_GET['category'] ?? '');

$cacheKey = 'home:' . $page . ':' . md5($search . '|' . $categorySlug);
$cached = cacheGet($cacheKey);

if ($cached) {
    $posts = $cached['posts'];
    $categories = $cached['categories'];
    $featured = $cached['featured'];
    $totalPosts = $cached['totalPosts'];
    $totalPages = $cached['totalPages'];
    $page = $cached['page'];
} else {
    $where = ["p.status = 'published'"];
    $params = [];

    if ($search !== '') {
        $where[] = '(p.title LIKE :search_title OR p.content LIKE :search_content OR p.excerpt LIKE :search_excerpt)';
        $like = '%' . $search . '%';
        $params[':search_title'] = $like;
        $params[':search_content'] = $like;
        $params[':search_excerpt'] = $like;
    }
    if ($categorySlug !== '') {
        $where[] = 'c.slug = :cat_slug';
        $params[':cat_slug'] = $categorySlug;
    }

    $whereSql = implode(' AND ', $where);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM posts p LEFT JOIN categories c ON p.category_id = c.id WHERE $whereSql");
    $countStmt->execute($params);
    $totalPosts = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalPosts / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare("
        SELECT p.*, c.name AS category_name, c.slug AS category_slug, u.username AS author_name
        FROM posts p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN users u ON p.author_id = u.id
        WHERE $whereSql
        ORDER BY p.featured DESC, p.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $posts = $stmt->fetchAll();

    $categories = $pdo->query("
        SELECT c.id, c.name, c.slug, COUNT(p.id) AS post_count
        FROM categories c
        LEFT JOIN posts p ON p.category_id = c.id AND p.status = 'published'
        GROUP BY c.id
        ORDER BY c.name
    ")->fetchAll();

    $featured = $pdo->query("
        SELECT p.*, c.name AS category_name, u.username AS author_name
        FROM posts p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN users u ON p.author_id = u.id
        WHERE p.status = 'published' AND p.featured = 1
        ORDER BY p.created_at DESC LIMIT 1
    ")->fetch();

    cacheSet($cacheKey, [
        'posts' => $posts,
        'categories' => $categories,
        'featured' => $featured,
        'totalPosts' => $totalPosts,
        'totalPages' => $totalPages,
        'page' => $page,
    ], CACHE_TTL);
}

include __DIR__ . '/templates/header.php';
?>

<?php if ($featured && $page === 1 && $search === '' && $categorySlug === ''): ?>
<div class="hero">
    <p style="font-size:13px;opacity:.8;margin-bottom:6px;">Featured</p>
    <h1><?= htmlspecialchars($featured['title']) ?></h1>
    <p><?= htmlspecialchars($featured['excerpt'] ?: mb_substr(strip_tags($featured['content']), 0, 160) . '…') ?></p>
    <p class="meta" style="color:rgba(255,255,255,.8)">
        By <?= htmlspecialchars($featured['author_name'] ?? 'Unknown') ?>
        · <?= date('M j, Y', strtotime($featured['created_at'])) ?>
        <?php if ($featured['category_name']): ?> · <?= htmlspecialchars($featured['category_name']) ?><?php endif; ?>
    </p>
    <a href="<?= BASE_URL ?>/post_view.php?slug=<?= urlencode($featured['slug']) ?>" class="btn" style="background:#fff;color:var(--primary);margin-top:8px">Read article →</a>
</div>
<?php endif; ?>

<div class="layout-sidebar">
    <div class="post-list">
        <h2 style="margin-bottom:16px">
            <?php if ($search !== ''): ?>
                Search: “<?= htmlspecialchars($search) ?>”
            <?php elseif ($categorySlug !== ''): ?>
                Category: <?= htmlspecialchars($categorySlug) ?>
            <?php else: ?>
                Latest Posts
            <?php endif; ?>
            <span class="text-muted" style="font-size:14px;font-weight:400">(<?= $totalPosts ?>)</span>
        </h2>

        <?php if (empty($posts)): ?>
            <div class="empty-state">
                <h3>No posts found</h3>
                <p>Try a different search or check back later.</p>
            </div>
        <?php else: ?>
            <?php foreach ($posts as $post): ?>
                <article class="card post-card">
                    <?php if (!empty($post['featured_image'])): ?>
                        <a href="<?= BASE_URL ?>/post_view.php?slug=<?= urlencode($post['slug']) ?>" class="card-thumb">
                            <img src="<?= htmlspecialchars($post['featured_image']) ?>" alt="">
                        </a>
                    <?php endif; ?>
                    <div class="card-body">
                        <h2>
                            <a href="<?= BASE_URL ?>/post_view.php?slug=<?= urlencode($post['slug']) ?>">
                                <?= htmlspecialchars($post['title']) ?>
                            </a>
                            <?php if ($post['featured']): ?><span class="badge badge-featured">Featured</span><?php endif; ?>
                        </h2>
                        <p class="meta">
                            By <?= htmlspecialchars($post['author_name'] ?? 'Unknown') ?>
                            · <?= date('M j, Y', strtotime($post['created_at'])) ?>
                            <?php if ($post['category_name']): ?>
                                · <a href="<?= BASE_URL ?>/?category=<?= urlencode($post['category_slug']) ?>"><?= htmlspecialchars($post['category_name']) ?></a>
                            <?php endif; ?>
                        </p>
                        <p class="excerpt">
                            <?= htmlspecialchars($post['excerpt'] ?: mb_substr(strip_tags($post['content']), 0, 200) . (mb_strlen(strip_tags($post['content'])) > 200 ? '…' : '')) ?>
                        </p>
                    </div>
                    <div class="card-footer">
                        <span></span>
                        <a href="<?= BASE_URL ?>/post_view.php?slug=<?= urlencode($post['slug']) ?>" class="btn btn-primary btn-sm">Read more →</a>
                    </div>
                </article>
            <?php endforeach; ?>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <?php
                        $qs = http_build_query(array_filter([
                            'page' => $i,
                            'search' => $search ?: null,
                            'category' => $categorySlug ?: null,
                        ]));
                        ?>
                        <a href="?<?= $qs ?>" class="<?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <aside class="sidebar">
        <div class="card">
            <div class="card-body">
                <h3>Search</h3>
                <form method="get" class="search-form">
                    <input type="text" name="search" class="form-control" placeholder="Search posts…" value="<?= htmlspecialchars($search) ?>">
                    <button type="submit" class="btn btn-primary btn-sm">Go</button>
                </form>
            </div>
        </div>
        <div class="card">
            <div class="card-body">
                <h3>Categories</h3>
                <ul>
                    <li><a href="<?= BASE_URL ?>/">All</a></li>
                    <?php foreach ($categories as $cat): ?>
                        <li>
                            <a href="<?= BASE_URL ?>/?category=<?= urlencode($cat['slug']) ?>">
                                <?= htmlspecialchars($cat['name']) ?>
                                <span class="text-muted">(<?= (int)$cat['post_count'] ?>)</span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </aside>
</div>

<?php include __DIR__ . '/templates/footer.php'; ?>
