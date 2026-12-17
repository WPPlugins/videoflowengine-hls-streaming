/* Media Library picker for the caption file and logo fields. */
(function () {
    'use strict';
    function init() {
        if (!window.wp || !wp.media) return;
        Array.prototype.forEach.call(document.querySelectorAll('[data-vfhls-pick]'), function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                var input = document.querySelector(btn.getAttribute('data-vfhls-pick'));
                if (!input) return;
                var type = btn.getAttribute('data-vfhls-type') || '';
                var args = { title: type === 'image' ? 'Choose a logo' : 'Choose a caption file', multiple: false, button: { text: 'Use this file' } };
                if (type === 'image') args.library = { type: 'image' };
                var frame = wp.media(args);
                frame.on('select', function () {
                    var file = frame.state().get('selection').first().toJSON();
                    if (file && file.url) input.value = file.url;
                });
                frame.open();
            });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();

// "Who can watch" box on a video's own page, including the password.
(function () {
    var box = document.getElementById('vfhls-access-box');
    var cfg = window.VFHLS_VIDEO_ACCESS;
    if (!box || !cfg) return;
    var select = document.getElementById('vfhls-access-select');
    var row = document.getElementById('vfhls-access-password-row');
    var input = document.getElementById('vfhls-access-password');
    var save = document.getElementById('vfhls-access-save');
    var msg = document.getElementById('vfhls-access-msg');
    select.addEventListener('change', function () { row.style.display = select.value === 'password' ? '' : 'none'; });
    save.addEventListener('click', function () {
        var form = new FormData();
        form.append('action', 'vfhls_set_access');
        form.append('nonce', cfg.nonce);
        form.append('video_id', box.getAttribute('data-video-id'));
        form.append('access', select.value);
        if (select.value === 'password') form.append('password', input.value);
        msg.textContent = 'Saving...';
        save.disabled = true;
        fetch(cfg.ajaxUrl, { method: 'POST', body: form })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res && res.success) {
                    msg.textContent = 'Saved';
                    if (select.value === 'password') input.placeholder = 'Leave empty to keep the current password';
                    input.value = '';
                } else {
                    msg.textContent = (res && res.data) ? String(res.data) : 'Not saved';
                }
            })
            .catch(function () { msg.textContent = 'Not saved'; })
            .then(function () { save.disabled = false; });
    });
})();

// Copy and delete controls on a video's own page.
(function () {
    document.querySelectorAll('[data-vfhls-copy]').forEach(function (btn) {
        var label = btn.textContent;
        btn.addEventListener('click', function () {
            var text = btn.getAttribute('data-vfhls-copy');
            function done() { btn.textContent = 'Copied!'; setTimeout(function () { btn.textContent = label; }, 1500); }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done).catch(function () {});
            } else {
                var ta = document.createElement('textarea');
                ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
                document.body.appendChild(ta); ta.select();
                try { document.execCommand('copy'); } catch (e) {}
                document.body.removeChild(ta); done();
            }
        });
    });
    document.querySelectorAll('[data-vfhls-confirm]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            if (!window.confirm(el.getAttribute('data-vfhls-confirm'))) e.preventDefault();
        });
    });
})();
