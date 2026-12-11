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

    // hls.js is large, so it is fetched only when a VideoFlowEngine video needs it.
    var hlsPromise = null;
    function loadHls() {
        if (window.Hls) return Promise.resolve();
        if (hlsPromise) return hlsPromise;
        hlsPromise = new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            script.src = data.hlsUrl;
            script.onload = resolve;
            script.onerror = function () { hlsPromise = null; reject(); };
            document.head.appendChild(script);
        });
        return hlsPromise;
    }

    // With protection on, a video's plain address is refused by the CDN; this site hands out a signed one
    // (after its own "Who can watch" rules say yes). Cached per video so a gallery asks once each.
    var tokenPromises = {};
    function playAddress(videoId, force) {
        if (!force && tokenPromises[videoId]) return tokenPromises[videoId];
        tokenPromises[videoId] = fetch(ajaxUrl + '?action=vfhls_play_token&id=' + videoId)
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (res) { return res && typeof res.url === 'string' && res.url ? res.url : null; })
            .catch(function () { return null; });
        return tokenPromises[videoId];
    }

    function attachHls(video, url, onQuality, videoId, hero) {
        if (data.protected && videoId) {
            playAddress(videoId).then(function (signed) {
                attachHlsNow(video, signed || url, onQuality, videoId, hero);
            });
            return;
        }
        attachHlsNow(video, url, onQuality, videoId, hero);
    }

    function attachHlsNow(video, url, onQuality, videoId, hero) {
        // Browsers without Media Source Extensions (older iPhones) can only play
        // HLS themselves, so hls.js would be useless there.
        var canUseHlsJs = !!(window.MediaSource || window.ManagedMediaSource);
        if (canUseHlsJs && !window.Hls) {
            loadHls().then(function () {
                startPlayback(video, url, onQuality, videoId, hero);
            }, function () {
                // The library failed to load: try the browser's own HLS support.
                video.src = url;
            });
            return;
        }
        startPlayback(video, url, onQuality, videoId, hero);
    }

    function startPlayback(video, url, onQuality, videoId, hero) {
        var retriedOnce = false;

        function rebuildWithFreshUrl() {
            if (retriedOnce) return;
            retriedOnce = true;
            // Protected sites ask for a new playback link; others re-read the address WordPress has cached.
            var fresh = data.protected ? playAddress(videoId, true) : refreshUrlsOnce().then(function () {
                // The refresh above rewrote this video's address in WordPress, so read it
                // back from the site. (The API's /api/video route needs the account key,
                // which a visitor's browser does not have.)
                return fetch(ajaxUrl + '?action=vfhls_check_status&id=' + videoId)
                  .then(function (r) { return r.ok ? r.json() : null; })
                  .then(function (res) { return res && res.url; });
            });
            fresh.then(function (freshUrl) {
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

    // Videos placed by a theme, ACF field or page builder: attach only to streams
    // that VideoFlowEngine serves. Other videos are left completely alone.
    var streamHosts = data.streamHosts || [];

    function vfeSource(video) {
        var src = video.getAttribute('src') || '';
        if (!src) {
            var source = video.querySelector('source');
            src = source ? source.getAttribute('src') || '' : '';
        }
        if (src.indexOf('.m3u8') === -1) return '';
        try {
            var url = new URL(src, window.location.href);
            var ours = streamHosts.indexOf(url.hostname) !== -1;
            return ours && /\.m3u8$/.test(url.pathname) ? url.href : '';
        } catch (e) {
            return '';
        }
    }

    function adopt(video) {
        if (video.closest('[id^="vfhls-player-"], .vfhls-gallery')) return; // shortcode players
        var src = vfeSource(video);
        if (!src || video.getAttribute('data-vfhls-src') === src) return;
        video.setAttribute('data-vfhls-src', src);

        var idMatch = src.match(/\/processed\/(\d+)\/index\.m3u8/);
        var videoId = idMatch ? parseInt(idMatch[1], 10) : 0;
        var tracker = videoId ? trackPlayer(video, videoId) : { quality: function () {} };
        attachHls(video, src, tracker.quality, videoId, video.loop);
    }

    function scan(node) {
        if (!node || node.nodeType !== 1) return;
        if (node.tagName === 'VIDEO') adopt(node);
        else if (node.tagName === 'SOURCE' && node.parentNode && node.parentNode.tagName === 'VIDEO') adopt(node.parentNode);
        else Array.prototype.forEach.call(node.querySelectorAll('video'), adopt);
    }

    function start() {
        scan(document.body);
        if (!window.MutationObserver) return;
        // Page builders often add or fill in a video after the page has loaded.
        new MutationObserver(function (changes) {
            changes.forEach(function (change) {
                if (change.type === 'attributes') scan(change.target);
                else Array.prototype.forEach.call(change.addedNodes, scan);
            });
        }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['src'] });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
