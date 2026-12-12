// Analytics for one video, on its own page.
(function () {
    'use strict';
    var cfg = window.VFHLS_VIDEO_ANALYTICS || {};
    var box = document.getElementById('vfhls-va');
    if (!box) return;

    function part(name) { return box.querySelector('[data-va="' + name + '"]'); }

    function el(tag, text, css) {
        var node = document.createElement(tag);
        if (text != null) node.textContent = text;
        if (css) node.style.cssText = css;
        return node;
    }

    function formatTime(sec) {
        sec = Math.round(Number(sec) || 0);
        if (sec < 60) return sec + 's';
        if (sec < 3600) return Math.floor(sec / 60) + 'm ' + (sec % 60) + 's';
        return Math.floor(sec / 3600) + 'h ' + Math.floor((sec % 3600) / 60) + 'm';
    }

    function meter(container, label, value, percent) {
        var row = el('div', null, 'display:flex;align-items:center;gap:10px;margin:3px 0;font-size:12px;');
        row.appendChild(el('span', label, 'width:70px;'));
        var track = el('span', null, 'flex:1;background:#f0f0f1;border-radius:3px;height:10px;overflow:hidden;');
        track.appendChild(el('span', null, 'display:block;height:10px;background:#2271b1;width:' + percent + '%;'));
        row.appendChild(track);
        row.appendChild(el('span', value, 'width:80px;text-align:right;'));
        container.appendChild(row);
    }

    function render(data) {
        var stats = data.watch_stats || {};
        var plays = Number(stats.unique_plays) || 0;
        if (!plays) {
            part('message').textContent = 'No plays recorded for this video yet.';
            return;
        }
        part('message').style.display = 'none';
        part('body').style.display = '';
        part('plays').textContent = plays.toLocaleString();
        part('avg').textContent = formatTime(stats.avg_watch_time);
        part('total').textContent = formatTime(stats.total_watch_time);
        part('max').textContent = formatTime(stats.max_watch_time);

        var daily = data.daily_views || [];
        var most = daily.reduce(function (m, d) { return Math.max(m, Number(d.views) || 0); }, 1);
        daily.forEach(function (d) {
            var views = Number(d.views) || 0;
            var bar = el('div', null, 'flex:1;max-width:28px;background:#2271b1;border-radius:2px 2px 0 0;height:' + Math.max(2, views / most * 90) + 'px;');
            bar.title = String(d.date).slice(0, 10) + ': ' + views + ' plays';
            part('daily').appendChild(bar);
        });

        // drop_off groups viewers by the furthest tenth they reached; turn it into "share who got at least this far".
        var drop = data.drop_off || [];
        var viewers = drop.reduce(function (sum, d) { return sum + Number(d.sessions); }, 0);
        [0, 30, 50, 70, 90].forEach(function (mark) {
            if (!viewers) return;
            var reached = drop.reduce(function (sum, d) {
                return sum + (Number(d.bucket) >= Math.floor(mark / 10) ? Number(d.sessions) : 0);
            }, 0);
            var pct = Math.round(reached / viewers * 100);
            meter(part('reach'), mark === 0 ? 'Started' : mark + '%', pct + '%', pct);
        });
        if (!viewers) part('reach').appendChild(el('p', 'No data yet.'));

        var quality = data.quality_breakdown || [];
        var sessions = quality.reduce(function (sum, q) { return sum + Number(q.sessions); }, 0);
        quality.forEach(function (q) {
            meter(part('quality'), String(q.quality), q.sessions + ' plays', Math.round(Number(q.sessions) / sessions * 100));
        });
        if (!quality.length) part('quality').appendChild(el('p', 'No data yet.'));
    }

    var query = new URLSearchParams({ action: 'vfhls_analytics_video', nonce: cfg.nonce, id: box.getAttribute('data-video-id') });
    fetch(cfg.ajaxUrl + '?' + query.toString(), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            if (!res || !res.success || !res.data) throw new Error('no data');
            // The service answers { error } for a video it has no record of (for example the sample videos).
            if (res.data.error) { part('message').textContent = 'No analytics for this video yet.'; return; }
            render(res.data);
        })
        .catch(function () { part('message').textContent = 'Analytics could not be loaded. Reload the page to try again.'; });
})();
