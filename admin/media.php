<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
requireEditor();
ensureSchema();

$page_title = 'Media';

function mediaSizeLabel(int $bytes): string {
    if ($bytes < 1024 * 1024) {
        $kb = $bytes / 1024;
        return number_format($kb < 10 ? $kb : round($kb), $kb < 10 ? 1 : 0) . ' KB';
    }
    return number_format($bytes / 1024 / 1024, 1) . ' MB';
}

function mediaFilenameOk(string $name): bool {
    return (bool)preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,80}\.(jpe?g|png|gif|webp|pdf|docx?|xlsx?)$/i', $name);
}

function mediaPath(string $name): ?string {
    if (!mediaFilenameOk($name)) {
        return null;
    }
    $path = UPLOAD_DIR . '/' . $name;
    $real = realpath($path);
    $root = realpath(UPLOAD_DIR);
    if ($real === false || $root === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
        return null;
    }
    return $real;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    if (isset($_POST['upload']) && !empty($_FILES['file']['name'])) {
        $error = null;
        $url = handleMediaUpload($_FILES['file'], $error);
        if ($url) {
            logActivity('media.uploaded', 'file', null, $url);
            setFlash('success', 'File uploaded.');
        } else {
            setFlash('danger', $error ?? 'Upload failed.');
        }
    } elseif (isset($_POST['delete'])) {
        $name = basename((string)($_POST['name'] ?? ''));
        $path = mediaPath($name);
        if ($path && is_file($path) && @unlink($path)) {
            logActivity('media.deleted', 'file', null, $name);
            setFlash('success', 'File deleted.');
        } else {
            setFlash('danger', 'Could not delete that file.');
        }
    }
    header('Location: ' . BASE_URL . '/admin/media.php');
    exit;
}

$files = [];
foreach (scandir(UPLOAD_DIR) ?: [] as $name) {
    if (!mediaFilenameOk($name)) {
        continue;
    }
    $path = mediaPath($name);
    if (!$path) {
        continue;
    }
    $files[] = [
        'name' => $name,
        'url' => UPLOAD_URL . '/' . rawurlencode($name),
        'type' => match (true) {
            (bool)preg_match('/\.pdf$/i', $name) => 'pdf',
            (bool)preg_match('/\.docx?$/i', $name) => 'word',
            (bool)preg_match('/\.xlsx?$/i', $name) => 'excel',
            default => 'image',
        },
        'size' => filesize($path) ?: 0,
        'size_label' => mediaSizeLabel((int)(filesize($path) ?: 0)),
        'mtime' => filemtime($path) ?: 0,
    ];
}
usort($files, static fn($a, $b) => $b['mtime'] <=> $a['mtime']);

if (isset($_GET['json'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'files' => array_map(static fn($f) => [
            'name' => $f['name'],
            'url' => $f['url'],
            'type' => $f['type'],
            'size' => $f['size_label'],
        ], $files),
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

$usage = [];
try {
    $posts = $pdo->query("SELECT title, featured_image, content FROM posts")->fetchAll();
    foreach ($files as $file) {
        $needle = '/uploads/' . $file['name'];
        $titles = [];
        foreach ($posts as $post) {
            $hay = ($post['featured_image'] ?? '') . ' ' . ($post['content'] ?? '');
            if (str_contains($hay, $needle)) {
                $titles[] = $post['title'];
            }
        }
        $usage[$file['name']] = $titles;
    }
} catch (Throwable $e) {
    error_log('media usage: ' . $e->getMessage());
}
$logo = siteLogoUrl();

include __DIR__ . '/../templates/admin_header.php';
?>

<div class="page-header">
    <h1>Media <span class="text-muted" style="font-size:1rem;font-weight:400">(<?= count($files) ?>)</span></h1>
</div>

<form method="post" enctype="multipart/form-data" class="form-card" style="margin-bottom:24px;max-width:none">
    <?= csrfField() ?>
    <label for="file">Upload a file</label>
    <div class="filters">
        <input type="file" id="file" name="file" class="form-control" accept="image/jpeg,image/png,image/gif,image/webp,application/pdf,.doc,.docx,.xls,.xlsx" required>
        <button type="submit" name="upload" value="1" class="btn btn-primary">Upload</button>
    </div>
    <p class="field-hint">Images up to <?= (int)(MAX_UPLOAD_SIZE / 1024 / 1024) ?>MB are re-encoded. PDF, Word, and Excel files up to <?= (int)(MAX_OFFICE_SIZE / 1024 / 1024) ?>MB are stored as files. Macro-enabled Office files are rejected.</p>
</form>

<?php if (!$files): ?>
    <div class="empty-state">
        <h3>No uploads yet</h3>
        <p class="text-muted">Images, PDFs, Word, and Excel files you upload will show up here.</p>
    </div>
<?php else: ?>
    <div class="media-grid">
        <?php foreach ($files as $file):
            $used = $usage[$file['name']] ?? [];
            $isLogo = $logo !== '' && str_contains($logo, '/uploads/' . $file['name']);
        ?>
            <article class="media-card">
                <a href="<?= htmlspecialchars($file['url']) ?>" target="_blank" rel="noopener" class="media-thumb">
                    <?php
                    $fileLabel = match ($file['type']) {
                        'pdf' => 'PDF',
                        'word' => 'DOC',
                        'excel' => 'XLS',
                        default => '',
                    };
                    ?>
                    <?php if ($fileLabel !== ''): ?>
                        <span class="media-file-label"><?= $fileLabel ?></span>
                    <?php else: ?>
                        <img src="<?= htmlspecialchars($file['url']) ?>" alt="">
                    <?php endif; ?>
                </a>
                <div class="media-meta">
                    <code class="media-name" title="<?= htmlspecialchars($file['name']) ?>"><?= htmlspecialchars($file['name']) ?></code>
                    <p class="text-muted">
                        <?= htmlspecialchars($file['size_label']) ?>
                        · <?= date('M j, Y', $file['mtime']) ?>
                    </p>
                    <?php if ($isLogo): ?>
                        <span class="badge badge-info">Site logo</span>
                    <?php endif; ?>
                    <?php if ($used): ?>
                        <p class="field-hint">Used in <?= count($used) ?> post<?= count($used) === 1 ? '' : 's' ?>: <?= htmlspecialchars(implode(', ', array_slice($used, 0, 3))) ?><?= count($used) > 3 ? '…' : '' ?></p>
                    <?php else: ?>
                        <p class="field-hint">Not used in a post.</p>
                    <?php endif; ?>
                    <div class="actions" style="margin-top:8px">
                        <a class="btn btn-outline btn-sm" href="<?= htmlspecialchars($file['url']) ?>" download>Download</a>
                        <button type="button" class="btn btn-outline btn-sm" data-copy="<?= htmlspecialchars($file['url']) ?>">Copy URL</button>
                        <form method="post" onsubmit="return confirm(<?= htmlspecialchars(json_encode($used || $isLogo ? 'This file is in use. Delete it anyway?' : 'Delete this file?'), ENT_QUOTES) ?>);">
                            <?= csrfField() ?>
                            <input type="hidden" name="name" value="<?= htmlspecialchars($file['name']) ?>">
                            <button type="submit" name="delete" value="1" class="btn btn-danger btn-sm">Delete</button>
                        </form>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <script>
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var url = btn.getAttribute('data-copy') || '';
            var done = function () { btn.textContent = 'Copied'; setTimeout(function () { btn.textContent = 'Copy URL'; }, 1200); };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(done).catch(function () { window.prompt('Copy this URL', url); });
            } else {
                window.prompt('Copy this URL', url);
            }
        });
    });
    </script>
<?php endif; ?>

<?php include __DIR__ . '/../templates/admin_footer.php'; ?>
