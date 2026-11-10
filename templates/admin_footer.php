</main>
<footer class="admin-footer">
    <p>&copy; <?= date('Y') ?> <?= SITE_NAME ?></p>
</footer>
<?php if (!empty($use_editor)):
    $vendor = BASE_URL . '/static/vendor';
?>
<script src="<?= $vendor ?>/jquery/jquery.min.js"></script>
<script src="<?= $vendor ?>/jquery-resizable/jquery-resizable.js"></script>
<script src="<?= $vendor ?>/trumbowyg/trumbowyg.min.js"></script>
<script src="<?= $vendor ?>/trumbowyg/plugins/upload/trumbowyg.upload.min.js"></script>
<script src="<?= $vendor ?>/trumbowyg/plugins/colors/trumbowyg.colors.min.js"></script>
<script src="<?= $vendor ?>/trumbowyg/plugins/table/trumbowyg.table.min.js"></script>
<script src="<?= $vendor ?>/trumbowyg/plugins/preformatted/trumbowyg.preformatted.min.js"></script>
<script src="<?= $vendor ?>/trumbowyg/plugins/emoji/trumbowyg.emoji.min.js"></script>
<script src="<?= $vendor ?>/trumbowyg/plugins/resizimg/trumbowyg.resizimg.js"></script>
<script>
(function () {
    var uploadUrl = <?= json_encode(BASE_URL . '/admin/upload.php?_csrf=' . urlencode(csrfToken())) ?>;
    var iconsPath = window.location.origin + <?= json_encode(BASE_URL . '/static/vendor/trumbowyg/ui/icons.svg') ?>;

    // Force local icons (avoids CDN + CSP errors)
    $.trumbowyg.svgPath = iconsPath;

    // Confirm table plugin registered (helps debug load/order issues)
    if (!$.trumbowyg.plugins || !$.trumbowyg.plugins.table) {
        console.error('Trumbowyg table plugin did not load. Check Network tab for trumbowyg.table.min.js');
    }

    $('#content').trumbowyg({
        svgPath: iconsPath,
        autogrow: true,
        // Keep the toolbar pinned while scrolling long posts
        fixedBtnPane: true,
        fixedFullWidth: false,
        btnsDef: {
            // Extend Formatting dropdown with inline <code>
            formatting: {
                dropdown: ['p', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'code'],
                ico: 'p'
            }
        },
        btns: [
            ['viewHTML'],
            ['undo', 'redo'],
            ['formatting'],
            ['strong', 'em', 'del'],
            ['superscript', 'subscript'],
            ['link'],
            ['insertImage', 'upload'],
            ['table'],
            // Code sample = <pre> block (preformatted plugin)
            ['preformatted'],
            ['emoji'],
            ['justifyLeft', 'justifyCenter', 'justifyRight', 'justifyFull'],
            ['unorderedList', 'orderedList'],
            ['horizontalRule'],
            ['removeformat'],
            ['fullscreen']
        ],
        plugins: {
            upload: {
                serverPath: uploadUrl,
                fileFieldName: 'fileToUpload',
                urlPropertyName: 'file',
                success: function (data, trumbowyg, $modal) {
                    if (data.success && data.file) {
                        var url = data.file;
                        trumbowyg.execCmd('insertImage', url, false, true);
                        setTimeout(function () {
                            $(trumbowyg.$box).find('img[src="' + url + '"]').css('max-width', '100%');
                        }, 0);
                        trumbowyg.closeModal();
                    } else {
                        trumbowyg.addErrorOnModalField(
                            $('input[type=file]', $modal),
                            data.message || 'Upload failed'
                        );
                    }
                },
                error: function () {}
            },
            table: {
                rows: 8,
                columns: 8,
                styler: 'table'
            },
            resizimg: {
                minSize: 64,
                step: 16
            }
        }
    });

    // Featured image preview
    var input = document.getElementById('featured_image_file');
    var preview = document.getElementById('featured_preview');
    var removeBtn = document.getElementById('remove_featured');
    var removeFlag = document.getElementById('remove_featured_image');

    if (input && preview) {
        input.addEventListener('change', function () {
            if (this.files && this.files[0]) {
                var reader = new FileReader();
                reader.onload = function (e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                    if (removeBtn) removeBtn.style.display = 'inline-flex';
                    if (removeFlag) removeFlag.value = '0';
                };
                reader.readAsDataURL(this.files[0]);
            }
        });
    }
    if (removeBtn && removeFlag) {
        removeBtn.addEventListener('click', function (e) {
            e.preventDefault();
            if (input) input.value = '';
            if (preview) {
                preview.src = '';
                preview.style.display = 'none';
            }
            removeFlag.value = '1';
            this.style.display = 'none';
        });
    }
})();
</script>
<style>
.trumbowyg-button-pane .trumbowyg-table-button {
    min-width: 32px;
}
</style>
<?php endif; ?>

<script>
(function () {
    function apply(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        try { localStorage.setItem('cms_theme', theme); } catch (e) {}
        document.querySelectorAll('.theme-switcher button').forEach(function (b) {
            b.classList.toggle('active', b.getAttribute('data-theme') === theme);
        });
    }
    var current = document.documentElement.getAttribute('data-theme') || 'light';
    document.querySelectorAll('.theme-switcher button').forEach(function (btn) {
        if (btn.getAttribute('data-theme') === current) btn.classList.add('active');
        btn.addEventListener('click', function () { apply(this.getAttribute('data-theme')); });
    });
})();
</script>

</body>
</html>
