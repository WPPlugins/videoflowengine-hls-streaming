(function () {
    'use strict';
    var cfg = window.VFHLS_NOTICE || {};
    document.addEventListener('DOMContentLoaded', function () {
        var btn = document.getElementById('vfhls-dismiss-review');
        var notice = document.getElementById('vfhls-review-notice');
        if (!btn || !notice) return;
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            notice.remove();
            try {
                fetch(cfg.ajaxUrl + '?action=vfhls_dismiss_review&_wpnonce=' + encodeURIComponent(cfg.nonce));
            } catch (err) {}
        });
    });
})();
