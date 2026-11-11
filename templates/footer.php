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

document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.classList || !form.classList.contains('vote-form')) return;
    e.preventDefault();
    var data = new FormData(form);
    if (e.submitter && e.submitter.name) data.set(e.submitter.name, e.submitter.value);
    data.set('ajax', '1');
    fetch(window.location.href, {
        method: 'POST',
        body: data,
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'fetch' }
    }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res || !res.ok) return;
        var scoreEl = form.querySelector('.vote-score');
        var score = parseInt(res.score, 10) || 0;
        scoreEl.textContent = String(score);
        scoreEl.classList.toggle('positive', score > 0);
        scoreEl.classList.toggle('negative', score < 0);
        var up = form.querySelector('.vote-btn.up');
        var down = form.querySelector('.vote-btn.down');
        if (up) up.classList.toggle('active', res.mine === 1);
        if (down) down.classList.toggle('active', res.mine === -1);
    }).catch(function () {
        form.submit();
    });
});
</script>

</body>
</html>
