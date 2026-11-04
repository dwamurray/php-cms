</main>
<footer class="site-footer">
    <div class="container">
        <p>&copy; <?= date('Y') ?> <?= SITE_NAME ?>. Built with PHP.</p>
    </div>
</footer>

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
