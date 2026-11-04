<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
requireAdmin();
ensureSchema();

$page_title = 'Settings';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    if (!empty($_POST['clear_logo'])) {
        setSetting('site_logo', '');
        logActivity('settings.updated', 'setting', null, 'Cleared site logo');
        setFlash('success', 'Logo removed. Text name will be shown.');
        header('Location: ' . BASE_URL . '/admin/settings.php');
        exit;
    }

    if (!empty($_FILES['logo']['name'])) {
        $error = null;
        $url = handleImageUpload($_FILES['logo'], $error);
        if ($url === null) {
            $errors[] = $error ?: 'Logo upload failed.';
        } else {
            setSetting('site_logo', $url);
            logActivity('settings.updated', 'setting', null, 'Updated site logo');
            setFlash('success', 'Logo updated.');
            header('Location: ' . BASE_URL . '/admin/settings.php');
            exit;
        }
    } else {
        $errors[] = 'Choose an image to upload, or clear the current logo.';
    }
}

$logo = siteLogoUrl();

include __DIR__ . '/../templates/admin_header.php';
?>

<div class="page-header">
    <h1>Settings</h1>
</div>

<div class="form-card" style="max-width:560px">
    <h3 style="margin-bottom:12px">Site logo</h3>
    <p class="text-muted" style="margin-bottom:14px;font-size:13px">
        Upload a logo image (PNG, JPG, GIF, WebP). Leave empty to use the site name as text.
        You can also set <code>SITE_LOGO</code> in <code>config.php</code>.
    </p>

    <?php foreach ($errors as $e): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($e) ?></div>
    <?php endforeach; ?>

    <?php if ($logo): ?>
        <div style="margin-bottom:16px">
            <p class="text-muted" style="font-size:13px;margin-bottom:6px">Current logo</p>
            <img src="<?= htmlspecialchars($logo) ?>" alt="Logo" style="max-height:64px;max-width:240px;object-fit:contain;background:#fff;padding:8px;border-radius:8px;border:1px solid #e8e8e8">
        </div>
    <?php else: ?>
        <p class="text-muted" style="margin-bottom:14px">No logo image set — using text “<?= htmlspecialchars(SITE_NAME) ?>”.</p>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">
        <?= csrfField() ?>
        <div class="form-group">
            <label for="logo">Upload logo</label>
            <input type="file" id="logo" name="logo" class="form-control" accept="image/jpeg,image/png,image/gif,image/webp">
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save logo</button>
            <?php if ($logo): ?>
                <button type="submit" name="clear_logo" value="1" class="btn btn-outline">Remove logo</button>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="form-card" style="max-width:560px;margin-top:20px">
    <h3 style="margin-bottom:10px">Themes</h3>
    <p class="text-muted" style="font-size:14px">
        Visitors and admins can switch between <strong>Light</strong>, <strong>Dark</strong>, and <strong>Sepia</strong>
        using the buttons in the header. The choice is saved in the browser (localStorage).
    </p>
</div>

<?php include __DIR__ . '/../templates/admin_footer.php'; ?>
