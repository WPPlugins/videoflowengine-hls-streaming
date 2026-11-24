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

    // Page-scoped one-shot refresh: if any video on the page hits 403/404 we
    // ask WP to re-sync hls_url post_meta from the server (forward-compat for
    // CDN URL changes). Shared across all players on the page so repeated
    // failures fire one refresh, not N.
    var refreshPromise = null;
    function refreshUrlsOnce() {
        if (refreshPromise) return refreshPromise;
        refreshPromise = fetch(ajaxUrl + '?action=vfhls_refresh_urls', { method: 'POST' })
            .then(function (r) { return r.json(); })
            .catch(function () { return null; });
        return refreshPromise;
    }

    function attachHls(video, url, onQuality, videoId, hero) {
        var retriedOnce = false;

        function rebuildWithFreshUrl() {
            if (retriedOnce) return;
            retriedOnce = true;
            refreshUrlsOnce().then(function () {
                // Ask api-server directly for THIS video's current URL so we
                // don't need to round-trip through WP post_meta again.
                fetch(workerUrl + '/api/video/' + videoId, {
                    headers: {}
                }).then(function (r) { return r.ok ? r.json() : null; })
                  .then(function (res) {
                    var freshUrl = res && res.hls_url;
                    if (!freshUrl || freshUrl === url) return;
                    // Rebuild playback with the new URL.
                    if (window.Hls && Hls.isSupported()) {
                        var hls2 = new Hls();
                        hls2.loadSource(freshUrl);
                        hls2.attachMedia(video);
                    } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
                        video.src = freshUrl;
                    }
                  }).catch(function () {});
            });
        }

        if (window.Hls && Hls.isSupported()) {
            // Hero videos start at the lowest rung (480p) so the first segment
            // fetched is small — hls.js's normal ABR then measures real
            // throughput and steps up to 720p/1080p on its own, usually within
            // the first few segments. This also benefits looped playback:
            // each quality level has its own segment files, so once ABR steps
            // up, the loop restart fetches the higher-quality segment 0, not
            // a cached low-quality one.
            var hlsConfig = hero ? { startLevel: 0 } : {};
            var hls = new Hls(hlsConfig);
            hls.loadSource(url);
            hls.attachMedia(video);
            hls.on(Hls.Events.LEVEL_SWITCHED, function (e, d) {
                var level = hls.levels[d.level];
                if (level && onQuality) onQuality(level.height + 'p');
            });
            // HLS.js fires ERROR on 403/404 from playlist or segments. Trigger
            // a one-time URL refresh + rebuild if that happens.
            hls.on(Hls.Events.ERROR, function (e, d) {
                if (!d || !d.fatal) return;
                var isNetwork = d.type === (Hls.ErrorTypes && Hls.ErrorTypes.NETWORK_ERROR);
                if (!isNetwork) return;
                hls.destroy();
                rebuildWithFreshUrl();
            });
        } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
            video.src = url;
            // Native Safari HLS: no structured error callback, but the
            // <video> element fires 'error' when the source fails to load.
            video.addEventListener('error', function () {
                if (!video.error) return;
                // MEDIA_ERR_NETWORK (2) / MEDIA_ERR_SRC_NOT_SUPPORTED (4) can
                // both indicate a dead URL; try once.
                if (video.error.code === 2 || video.error.code === 4) {
                    rebuildWithFreshUrl();
                }
            }, { once: true });
        }
    }

    function renderPlayer(wrap, videoId, url, hero) {
        var video = document.createElement('video');
        video.id = 'vfhls-vid-' + videoId;
        if (hero) {
            video.autoplay = true;
            video.muted = true;
            video.loop = true;
            video.setAttribute('autoplay', '');
            video.setAttribute('muted', '');
            video.setAttribute('loop', '');
        } else {
            video.controls = true;
        }
        video.playsInline = true;
        video.setAttribute('playsinline', '');
        wrap.textContent = '';
        wrap.appendChild(video);
        var tracker = trackPlayer(video, videoId);
        attachHls(video, url, tracker.quality, videoId, hero);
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
        var hero = !!opts.hero;

        if (status === 'ready' && savedUrl) {
            renderPlayer(wrap, videoId, savedUrl, hero);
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
                        renderPlayer(wrap, videoId, res.url, hero);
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
        attachHls(video, opts.url, tracker.quality, videoId);
    };

    // Auto-attach HLS to any <video> on the page whose src ends in .m3u8.
    // Extracts VFE video ID from the R2 URL so analytics/heartbeat fire normally.
    // Skips videos already managed by the VFE shortcode player.
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('video').forEach(function (video) {
            if (video.closest('[id^="vfhls-player-"]')) return;

            var src = video.src || '';
            if (!src && video.querySelector('source')) {
                src = video.querySelector('source').src || '';
            }
            if (!src.endsWith('.m3u8')) return;

            var idMatch = src.match(/\/processed\/(\d+)\/index\.m3u8/);
            var videoId = idMatch ? parseInt(idMatch[1], 10) : 0;

            var isHero = video.loop;
            var tracker = videoId ? trackPlayer(video, videoId) : { quality: function () {} };
            attachHls(video, src, tracker.quality, videoId, isHero);
        });
    });
})();
