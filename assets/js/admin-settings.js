(function () {
    'use strict';
    var cfg = window.VFHLS_SETTINGS || {};
    document.addEventListener('DOMContentLoaded', function () {
        if (!cfg.ajaxUrl) return;
        var form = new FormData();
        form.append('action', 'vfhls_get_plan_info');
        form.append('nonce', cfg.nonce);
        fetch(cfg.ajaxUrl, { method: 'POST', body: form })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.success || !res.data) return;
                var d = res.data;
                var fs = document.getElementById('vfhls-s-filesize');
                var du = document.getElementById('vfhls-s-duration');
                var vi = document.getElementById('vfhls-s-videos');
                var st = document.getElementById('vfhls-s-storage');
                if (fs) fs.textContent = d.max_file_size_mb + ' MB';
                if (du) du.textContent = Math.floor(d.max_duration_sec / 60) + ' min';
                if (vi) vi.textContent = String(d.max_videos);
                if (st) st.textContent = d.storage_mb >= 1024 ? (d.storage_mb / 1024) + ' GB' : d.storage_mb + ' MB';
            }).catch(function () {});
    });
})();
