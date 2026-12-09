(function () {
    'use strict';
    var cfg = window.VFHLS_ANALYTICS || {};
    var ajaxUrl = cfg.ajaxUrl;
    var nonce = cfg.nonce;

    function ajaxGet(action, params) {
        var merged = Object.assign({ action: action, nonce: nonce }, params || {});
        var q = new URLSearchParams(merged);
        return fetch(ajaxUrl + '?' + q.toString())
            .then(function (r) { return r.json(); })
            .then(function (res) { return (res && res.success) ? res.data : null; });
    }

    function loadAnalytics() {
        document.getElementById('vfhls-analytics-loading').style.display = 'none';
        document.getElementById('vfhls-analytics-main').style.display = 'block';
        document.getElementById('vfhls-detail-th').style.display = '';

        ajaxGet('vfhls_analytics_overview', { days: 30 })
            .then(function (data) {
                if (!data) return;
                document.getElementById('vfhls-total-views').textContent = (data.totals.total_views || 0).toLocaleString();
                document.getElementById('vfhls-total-videos').textContent = String(data.totals.total_videos || 0);

                var storageMb = data.totals.total_storage_mb || 0;
                document.getElementById('vfhls-total-storage').textContent = storageMb >= 1024 ? (storageMb / 1024).toFixed(1) + ' GB' : Math.round(storageMb) + ' MB';

                var today = new Date().toISOString().split('T')[0];
                var todayData = data.daily_views.find(function (d) { return d.date === today; });
                document.getElementById('vfhls-views-today').textContent = String(todayData ? todayData.views : 0);

                renderChart(data.daily_views);
                renderTopVideos(data.top_videos);
            })
            .catch(function (err) { console.error('Analytics error:', err); });
    }

    function renderChart(dailyViews) {
        var chart = document.getElementById('vfhls-chart');
        var labels = document.getElementById('vfhls-chart-labels');
        chart.textContent = '';
        labels.textContent = '';
        if (!dailyViews.length) {
            var empty = document.createElement('div');
            empty.style.cssText = 'text-align:center;color:#646970;width:100%;padding:80px 0;';
            empty.textContent = 'No view data yet';
            chart.appendChild(empty);
            return;
        }

        var maxViews = Math.max.apply(null, dailyViews.map(function (d) { return d.views || 0; }).concat([1]));

        dailyViews.forEach(function (d) {
            var h = Math.max(2, ((d.views || 0) / maxViews) * 180);
            var bar = document.createElement('div');
            bar.className = 'vfhls-chart-bar';
            bar.style.cssText = 'height:' + h + 'px;flex:1;';
            bar.title = d.date + ': ' + (d.views || 0) + ' views';
            chart.appendChild(bar);
        });

        dailyViews.forEach(function (d, i) {
            var show = i === 0 || i === dailyViews.length - 1 || i % 7 === 0;
            var span = document.createElement('span');
            span.style.flex = '1';
            span.textContent = show ? d.date.slice(5) : '';
            labels.appendChild(span);
        });
    }

    function renderTopVideos(videos) {
        var tbody = document.getElementById('vfhls-top-videos');
        tbody.textContent = '';
        if (!videos.length) {
            var tr = document.createElement('tr');
            var td = document.createElement('td');
            td.colSpan = 5;
            td.style.cssText = 'text-align:center;color:#646970;padding:16px;';
            td.textContent = 'No videos yet';
            tr.appendChild(td);
            tbody.appendChild(tr);
            return;
        }

        videos.forEach(function (v) {
            var dur = v.duration_sec ? Math.floor(v.duration_sec / 60) + ':' + String(Math.round(v.duration_sec % 60)).padStart(2, '0') : '-';
            var size = v.file_size_mb ? v.file_size_mb.toFixed(1) + ' MB' : '-';
            var tr = document.createElement('tr');
            [String(v.video_id), String(v.total_views || 0), dur, size].forEach(function (text) {
                var td = document.createElement('td');
                td.textContent = text;
                tr.appendChild(td);
            });
            var td = document.createElement('td');
            var a = document.createElement('a');
            a.href = '#';
            a.style.color = '#2271b1';
            a.textContent = 'View';
            a.addEventListener('click', function (e) { e.preventDefault(); loadVideoDetail(v.video_id); });
            td.appendChild(a);
            tr.appendChild(td);
            tbody.appendChild(tr);
        });
    }

    function loadVideoDetail(videoId) {
        var panel = document.getElementById('vfhls-video-detail');
        panel.classList.add('active');
        document.getElementById('vfhls-detail-id').textContent = String(videoId);

        ajaxGet('vfhls_analytics_video', { id: videoId })
            .then(function (data) {
                if (!data) return;
                var ws = data.watch_stats || {};
                document.getElementById('vfhls-detail-viewers').textContent = String(ws.unique_plays || 0);
                document.getElementById('vfhls-detail-avg-watch').textContent = formatTime(ws.avg_watch_time);
                document.getElementById('vfhls-detail-total-watch').textContent = formatTime(ws.total_watch_time);
                document.getElementById('vfhls-detail-max-watch').textContent = formatTime(ws.max_watch_time);

                var qDiv = document.getElementById('vfhls-detail-quality');
                qDiv.textContent = '';
                var qb = data.quality_breakdown || [];
                if (qb.length) {
                    qb.forEach(function (q) {
                        var row = document.createElement('div');
                        row.style.cssText = 'display:flex;justify-content:space-between;padding:4px 0;font-size:13px;border-bottom:1px solid #f0f0f1;';
                        var left = document.createElement('span');
                        left.textContent = String(q.quality);
                        var right = document.createElement('span');
                        right.textContent = String(q.sessions) + ' sessions';
                        row.appendChild(left);
                        row.appendChild(right);
                        qDiv.appendChild(row);
                    });
                } else {
                    var p = document.createElement('p');
                    p.style.cssText = 'color:#646970;font-size:13px;';
                    p.textContent = 'No quality data yet';
                    qDiv.appendChild(p);
                }

                var doDiv = document.getElementById('vfhls-detail-dropoff');
                var insightEl = document.getElementById('vfhls-detail-dropoff-insight');
                doDiv.textContent = '';
                var drop = data.drop_off || [];
                if (drop.length) {
                    var total = drop.reduce(function (s, d) { return s + d.sessions; }, 0);
                    var colors = ['#28a745','#5cb85c','#8bc34a','#cddc39','#ffc107','#ff9800','#ff5722','#f44336','#d32f2f','#b71c1c'];

                    var bar = document.createElement('div');
                    bar.className = 'vfhls-dropoff-bar';
                    drop.forEach(function (d) {
                        var pct = (d.sessions / total * 100).toFixed(1);
                        var seg = document.createElement('div');
                        seg.className = 'vfhls-dropoff-segment';
                        var color = colors[d.bucket] || '#ccc';
                        seg.style.cssText = 'width:' + pct + '%;background:' + color + ';';
                        seg.title = (d.bucket * 10) + '-' + ((d.bucket + 1) * 10) + '%: ' + d.sessions + ' viewers';
                        bar.appendChild(seg);
                    });
                    doDiv.appendChild(bar);

                    var legend = document.createElement('div');
                    legend.style.cssText = 'display:flex;justify-content:space-between;font-size:11px;color:#646970;margin-top:4px;';
                    var s = document.createElement('span'); s.textContent = 'Start';
                    var e = document.createElement('span'); e.textContent = 'End';
                    legend.appendChild(s); legend.appendChild(e);
                    doDiv.appendChild(legend);

                    var beforeMid = 0;
                    drop.forEach(function (d) { if (d.bucket < 5) beforeMid += d.sessions; });
                    var dropPct = Math.round((beforeMid / total) * 100);
                    if (dropPct > 50) {
                        insightEl.textContent = '~' + dropPct + '% of viewers dropped before midpoint. Consider making the first half more engaging.';
                    } else {
                        var peak = drop.reduce(function (m, d) { return d.sessions > m.sessions ? d : m; }, drop[0]);
                        insightEl.textContent = 'Most viewers watched up to ' + (peak.bucket * 10) + '-' + ((peak.bucket + 1) * 10) + '% of this video.';
                    }
                } else {
                    var p = document.createElement('p');
                    p.style.cssText = 'color:#646970;font-size:13px;';
                    p.textContent = 'No drop-off data yet';
                    doDiv.appendChild(p);
                    insightEl.textContent = '';
                }
            })
            .catch(function (err) { console.error('Video detail error:', err); });
    }

    function formatTime(sec) {
        sec = Math.round(sec || 0);
        if (sec < 60) return sec + 's';
        if (sec < 3600) return Math.floor(sec / 60) + 'm ' + (sec % 60) + 's';
        return Math.floor(sec / 3600) + 'h ' + Math.floor((sec % 3600) / 60) + 'm';
    }

    document.addEventListener('DOMContentLoaded', function () {
        var backLink = document.querySelector('.vfhls-back-link');
        if (backLink) {
            backLink.addEventListener('click', function () {
                document.getElementById('vfhls-video-detail').classList.remove('active');
            });
        }

        loadAnalytics();
    });
})();
