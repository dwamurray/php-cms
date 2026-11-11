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
<script src="<?= $vendor ?>/trumbowyg/plugins/fontsize/trumbowyg.fontsize.js"></script>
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
            },
            mediaLibrary: {
                fn: function () {
                    openMediaPicker($('#content').data('trumbowyg'));
                },
                title: 'Insert an uploaded file',
                text: 'Library',
                hasIcon: false
            },
            indent: { fn: 'indent', ico: 'indent', title: 'Indent' },
            outdent: { fn: 'outdent', ico: 'outdent', title: 'Outdent' }
        },
        btns: [
            ['viewHTML'],
            ['undo', 'redo'],
            ['formatting', 'fontsize'],
            ['strong', 'em', 'del'],
            ['superscript', 'subscript'],
            ['link'],
            ['insertImage', 'upload', 'mediaLibrary'],
            ['table'],
            // Code sample = <pre> block (preformatted plugin)
            ['preformatted'],
            ['emoji'],
            ['justifyLeft', 'justifyCenter', 'justifyRight', 'justifyFull'],
            ['outdent', 'indent', 'unorderedList', 'orderedList'],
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
                        var labels = { pdf: 'Download PDF', word: 'Download Word', excel: 'Download Excel' };
                        if (labels[data.type]) {
                            var safeUrl = String(url).replace(/"/g, '');
                            trumbowyg.execCmd('insertHTML', '<a href="' + safeUrl + '">' + labels[data.type] + '</a>');
                        } else {
                            trumbowyg.execCmd('insertImage', url, false, true);
                            setTimeout(function () {
                                $(trumbowyg.$box).find('img[src="' + url + '"]').css('max-width', '100%');
                            }, 0);
                        }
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
            },
            fontsize: {
                sizeList: ['x-small', 'small', 'medium', 'large', 'x-large'],
                allowCustomSize: true
            }
        }
    });

    var mediaListUrl = <?= json_encode(BASE_URL . '/admin/media.php?json=1') ?>;
    var mediaPageUrl = <?= json_encode(BASE_URL . '/admin/media.php') ?>;

    function openMediaPicker(tb) {
        var existing = document.getElementById('media-picker');
        if (existing) existing.remove();

        var overlay = document.createElement('div');
        overlay.id = 'media-picker';
        overlay.className = 'media-picker';
        overlay.innerHTML = '<div class="media-picker-panel" role="dialog" aria-label="Media library">'
            + '<div class="media-picker-head"><strong>Media library</strong>'
            + '<a href="' + mediaPageUrl + '">Manage</a>'
            + '<button type="button" class="btn btn-outline btn-sm" data-close>Close</button></div>'
            + '<div class="media-picker-body"><p class="text-muted">Loading…</p></div></div>';
        document.body.appendChild(overlay);

        function close() { overlay.remove(); }
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay || e.target.closest('[data-close]')) close();
        });

        fetch(mediaListUrl, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var body = overlay.querySelector('.media-picker-body');
                var files = (data && data.files) || [];
                if (!files.length) {
                    body.innerHTML = '<p class="text-muted">Nothing uploaded yet. Add images, PDFs, Word, or Excel files on the Media page.</p>';
                    return;
                }
                body.innerHTML = '';
                var grid = document.createElement('div');
                grid.className = 'media-picker-grid';
                files.forEach(function (file) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'media-picker-item';
                    btn.title = file.name + (file.size ? ' (' + file.size + ')' : '');
                    var labels = { pdf: ['PDF', 'Download PDF'], word: ['DOC', 'Download Word'], excel: ['XLS', 'Download Excel'] };
                    if (labels[file.type]) {
                        btn.classList.add('is-pdf');
                        btn.textContent = labels[file.type][0] + (file.size ? ' ' + file.size : '');
                    } else {
                        var img = document.createElement('img');
                        img.src = file.url;
                        img.alt = file.name;
                        btn.appendChild(img);
                    }
                    btn.addEventListener('click', function () {
                        if (!tb) {
                            close();
                            return;
                        }
                        if (labels[file.type]) {
                            var safeUrl = String(file.url).replace(/"/g, '');
                            tb.execCmd('insertHTML', '<a href="' + safeUrl + '">' + labels[file.type][1] + '</a>');
                        } else {
                            tb.execCmd('insertImage', file.url, false, true);
                            setTimeout(function () {
                                $(tb.$box).find('img[src="' + file.url + '"]').css('max-width', '100%');
                            }, 0);
                        }
                        close();
                    });
                    grid.appendChild(btn);
                });
                body.appendChild(grid);
            })
            .catch(function () {
                overlay.querySelector('.media-picker-body').innerHTML = '<p class="text-muted">Could not load the library.</p>';
            });
    }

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
.trumbowyg-button-pane .trumbowyg-mediaLibrary-button {
    width: auto;
    padding: 0 8px;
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
