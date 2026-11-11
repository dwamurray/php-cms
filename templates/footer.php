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

document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.classList || !form.classList.contains('comment-form')) return;
    e.preventDefault();
    var y = window.scrollY;
    var data = new FormData(form);
    if (e.submitter && e.submitter.name) data.set(e.submitter.name, e.submitter.value);
    data.set('add_comment', '1');
    data.set('ajax', '1');
    var btn = form.querySelector('[type="submit"]');
    if (btn) btn.disabled = true;

    function showMsg(kind, text, extra) {
        form.querySelectorAll('.comment-ajax-msg').forEach(function (n) { n.remove(); });
        var msg = document.createElement('div');
        msg.className = 'alert alert-' + kind + ' comment-ajax-msg';
        msg.textContent = text;
        form.appendChild(msg);
        window.scrollTo(window.scrollX, y + (extra || 0));
        if (kind !== 'danger') {
            window.setTimeout(function () {
                var h = msg.offsetHeight;
                msg.style.boxSizing = 'border-box';
                msg.style.overflow = 'hidden';
                msg.style.height = h + 'px';
                msg.style.transition = 'opacity 0.35s ease, height 0.35s ease, margin 0.35s ease, padding 0.35s ease';
                requestAnimationFrame(function () {
                    msg.style.opacity = '0';
                    msg.style.height = '0';
                    msg.style.marginBottom = '0';
                    msg.style.paddingTop = '0';
                    msg.style.paddingBottom = '0';
                });
                window.setTimeout(function () {
                    if (msg.parentNode) msg.remove();
                }, 400);
            }, 4000);
        }
    }

    fetch(window.location.pathname + window.location.search, {
        method: 'POST',
        body: data,
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'fetch' }
    }).then(function (r) { return r.json(); }).then(function (res) {
        if (btn) btn.disabled = false;
        if (!res || !res.ok) {
            showMsg('danger', (res && res.errors && res.errors[0]) || 'Could not post that comment.');
            return;
        }
        var ta = form.querySelector('textarea');
        if (ta) ta.value = '';
        var added = 0;
        if (res.html) {
            var section = form.closest('.comments-section');
            var list = section && section.querySelector('.comment-list');
            if (section && !list) {
                var empty = section.querySelector('p.text-muted');
                list = document.createElement('ul');
                list.className = 'comment-list';
                if (empty) empty.replaceWith(list);
                else section.insertBefore(list, form.closest('.comment-form-wrap'));
            }
            if (list) {
                var holder = document.createElement('div');
                holder.innerHTML = res.html;
                if (holder.firstElementChild) {
                    var before = list.getBoundingClientRect().bottom;
                    list.appendChild(holder.firstElementChild);
                    added = list.getBoundingClientRect().bottom - before;
                }
                var count = section.querySelector('h2 .text-muted');
                if (count) {
                    var n = parseInt(String(count.textContent).replace(/\D/g, ''), 10) || 0;
                    count.textContent = '(' + (n + 1) + ')';
                }
            }
        }
        showMsg(res.approved ? 'success' : 'warning', res.message || 'Comment posted.', added);
    }).catch(function () {
        if (btn) btn.disabled = false;
        showMsg('danger', 'Could not post that comment.');
    });
});

document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.classList || !form.classList.contains('comment-actions')) return;
    if (e.defaultPrevented) return;
    e.preventDefault();
    var y = window.scrollY;
    var data = new FormData(form);
    if (e.submitter && e.submitter.name) data.set(e.submitter.name, e.submitter.value);
    data.set('delete_comment', '1');
    data.set('ajax', '1');
    var btn = form.querySelector('[type="submit"]');
    if (btn) btn.disabled = true;
    fetch(window.location.pathname + window.location.search, {
        method: 'POST',
        body: data,
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'fetch' }
    }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res || !res.ok) {
            if (btn) btn.disabled = false;
            window.alert((res && res.message) || 'Could not delete that comment.');
            window.scrollTo(window.scrollX, y);
            return;
        }
        var item = form.closest('.comment-item');
        var section = form.closest('.comments-section');
        var list = item && item.parentNode;
        if (item) item.remove();
        if (list && !list.querySelector('.comment-item')) {
            var empty = document.createElement('p');
            empty.className = 'text-muted';
            empty.textContent = 'No comments yet.';
            list.replaceWith(empty);
        }
        if (section) {
            var count = section.querySelector('h2 .text-muted');
            if (count) {
                var n = parseInt(String(count.textContent).replace(/\D/g, ''), 10) || 0;
                count.textContent = '(' + Math.max(0, n - 1) + ')';
            }
        }
        window.scrollTo(window.scrollX, y);
    }).catch(function () {
        if (btn) btn.disabled = false;
        window.alert('Could not delete that comment.');
        window.scrollTo(window.scrollX, y);
    });
});
</script>

</body>
</html>
