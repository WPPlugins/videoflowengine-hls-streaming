/* global Hls */
(function () {
    'use strict';

    var data = (window.VFHLS_DATA || {});
    var workerUrl = data.workerUrl || '';
    var ajaxUrl = data.ajaxUrl || '';
    var analyticsEnabled = !!data.analyticsEnabled;

    function trackPlayer(video, videoId) {
        var currentQuality = '';
        function quality(q) { currentQuality = q; }

        if (!analyticsEnabled) return { quality: quality };

        var sessionId = 'vfhls-' + Math.random().toString(36).substr(2, 9) + '-' + Date.now();
        var watchStart = 0;
        var heartbeatInterval = null;
        var viewTracked = false;

        function sendEvent(type) {
            var watchTime = Math.round(video.currentTime - watchStart);
            if (watchTime < 0) watchTime = 0;
            fetch(workerUrl + '/api/video/' + videoId + '/event', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    session_id: sessionId,
                    event_type: type,
                    watch_time_sec: watchTime,
                    position_sec: Math.round(video.currentTime || 0),
                    duration_sec: Math.round(video.duration || 0),
                    quality: currentQuality
                })
            }).catch(function () {});
        }

        video.addEventListener('play', function () {
            if (!viewTracked) {
                fetch(workerUrl + '/api/video/' + videoId + '/view', { method: 'POST' }).catch(function () {});
                viewTracked = true;
            }
            watchStart = video.currentTime;
            sendEvent('play');
            if (!heartbeatInterval) {
                heartbeatInterval = setInterval(function () {
                    if (!video.paused) sendEvent('heartbeat');
                }, 30000);
            }
        });
        video.addEventListener('pause', function () { sendEvent('pause'); });
        video.addEventListener('ended', function () {
            sendEvent('ended');
            if (heartbeatInterval) { clearInterval(heartbeatInterval); heartbeatInterval = null; }
        });

        return { quality: quality };
    }

    function attachHls(video, url, onQuality) {
        if (window.Hls && Hls.isSupported()) {
            var hls = new Hls();
            hls.loadSource(url);
            hls.attachMedia(video);
            hls.on(Hls.Events.LEVEL_SWITCHED, function (e, d) {
                var level = hls.levels[d.level];
                if (level && onQuality) onQuality(level.height + 'p');
            });
        } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
            video.src = url;
        }
    }

    function renderPlayer(wrap, videoId, url) {
        var video = document.createElement('video');
        video.id = 'vfhls-vid-' + videoId;
        video.controls = true;
        video.playsInline = true;
        video.setAttribute('playsinline', '');
        video.style.cssText = 'width:100%;height:auto;border-radius:8px;background:#000;display:block;';
        wrap.textContent = '';
        wrap.appendChild(video);
        var tracker = trackPlayer(video, videoId);
        attachHls(video, url, tracker.quality);
    }

    function renderError(wrap) {
        wrap.textContent = '';
        var err = document.createElement('div');
        err.className = 'vfhls-error';
        var p1 = document.createElement('p');
        var strong = document.createElement('strong');
        strong.textContent = 'Encoding failed.';
        p1.appendChild(strong);
        var p2 = document.createElement('p');
        p2.textContent = 'This video could not be processed. Please try uploading again.';
        err.appendChild(p1);
        err.appendChild(p2);
        wrap.appendChild(err);
    }

    window.VFHLS = window.VFHLS || {};

    window.VFHLS.initPlayer = function (opts) {
        var videoId = parseInt(opts.id, 10);
        var wrap = document.getElementById('vfhls-player-' + videoId);
        if (!wrap) return;
        var status = opts.status || '';
        var savedUrl = opts.savedUrl || '';

        if (status === 'ready' && savedUrl) {
            renderPlayer(wrap, videoId, savedUrl);
            return;
        }
        if (status === 'ready' || status === 'failed') return;

        var missCount = 0;
        var poll = setInterval(function () {
            fetch(ajaxUrl + '?action=vfhls_check_status&id=' + videoId)
                .then(function (r) {
                    if (r.status === 400 || r.status === 404) {
                        clearInterval(poll);
                        renderError(wrap);
                        return null;
                    }
                    return r.json();
                })
                .then(function (res) {
                    if (!res) return;
                    // Rate-limit (429) or an error payload — don't crash, just wait a few more ticks.
                    if (res.success === false) {
                        missCount++;
                        if (missCount >= 6) {
                            clearInterval(poll);
                            renderError(wrap);
                        }
                        return;
                    }
                    missCount = 0;
                    var pct = document.getElementById('vfhls-pct-' + videoId);
                    var bar = document.getElementById('vfhls-bar-' + videoId);
                    if (pct) pct.textContent = Math.round(res.progress || 0) + '%';
                    if (bar) bar.style.width = (res.progress || 0) + '%';
                    if (res.status === 'ready' && res.url) {
                        clearInterval(poll);
                        renderPlayer(wrap, videoId, res.url);
                    } else if (res.status === 'failed') {
                        clearInterval(poll);
                        renderError(wrap);
                    }
                }).catch(function () {});
        }, 5000);
    };

    window.VFHLS.initGalleryItem = function (opts) {
        var videoId = parseInt(opts.id, 10);
        var video = document.getElementById(opts.elementId);
        if (!video) return;
        var tracker = trackPlayer(video, videoId);
        attachHls(video, opts.url, tracker.quality);
    };
})();
