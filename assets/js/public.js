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

    // A message in place of a player that cannot play (a blocked country or site, or a link that stayed dead).
    function showBlocked(video, text) {
        var wrap = video.parentNode;
        if (!wrap || wrap.querySelector('.vfhls-blocked')) return;
        video.style.display = 'none';
        var box = document.createElement('div');
        box.className = 'vfhls-blocked';
        box.setAttribute('role', 'alert');
        box.textContent = text;
        wrap.insertBefore(box, video);
    }
    // Maps the CDN's refusal text (see cdn-worker/src/index.js) to the message shown to the viewer; null for anything else.
    function blockedText(t) {
        t = String(t || '');
        if (t.indexOf('your country') !== -1) return 'This video is not available in your country.';
        if (t.indexOf('this site') !== -1) return 'This video cannot be played on this site.';
        return null;
    }
    // Asks the address that just failed with a 403 why it refused, so the viewer can be told. hls.js does not hand over
    // the answer in every version, so read it directly. Resolves to a message, or null when it was not a deliberate refusal.
    function refusalMessage(d) {
        var status = (d && d.response && d.response.code) || (d && d.networkDetails && d.networkDetails.status);
        if (status !== 403) return Promise.resolve(null);
        var addr = (d && d.url) || (d && d.response && d.response.url) || (d && d.frag && d.frag.url);
        var inline = d && d.response && (typeof d.response.data === 'string' ? d.response.data : d.response.text);
        var known = blockedText(inline);
        if (known) return Promise.resolve(known);
        if (!addr) return Promise.resolve(null);
        return fetch(addr, { cache: 'no-store' }).then(function (r) { return r.text(); }).then(blockedText).catch(function () { return null; });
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
                    if (!freshUrl || freshUrl === url) {
                        // Nothing new to try: say so instead of leaving an empty player.
                        showBlocked(video, 'This video could not be loaded. Please try again later.');
                        return;
                    }
                    // Rebuild playback with the new URL.
                    if (window.Hls && Hls.isSupported()) {
                        var hls2 = new Hls();
                        hls2.loadSource(freshUrl);
                        hls2.attachMedia(video);
                        // A second failure is not an expired link: tell the viewer instead of leaving an empty player.
                        hls2.on(Hls.Events.ERROR, function (e2, d2) {
                            if (!d2 || !d2.fatal) return;
                            hls2.destroy();
                            refusalMessage(d2).then(function (blocked) {
                                showBlocked(video, blocked || 'This video could not be loaded. Please try again later.');
                            });
                        });
                    } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
                        video.src = freshUrl;
                    }
            }).catch(function () {
                showBlocked(video, 'This video could not be loaded. Please try again later.');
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
                // A refusal on purpose (country or site rule) will not change with a new link: say so now.
                refusalMessage(d).then(function (blocked) {
                    if (blocked) showBlocked(video, blocked);
                    else rebuildWithFreshUrl();
                });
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

    function renderPlayer(wrap, videoId, url, hero, extra) {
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
            var o = (extra && extra.options) || {};
            if (o.muted) { video.muted = true; video.setAttribute('muted', ''); }
            if (o.loop) { video.loop = true; video.setAttribute('loop', ''); }
            if (o.autoplay) { video.autoplay = true; video.setAttribute('autoplay', ''); }
        }
        video.playsInline = true;
        video.setAttribute('playsinline', '');
        wrap.textContent = '';
        wrap.appendChild(video);
        var tracker = trackPlayer(video, videoId);
        attachHls(video, url, tracker.quality, videoId, hero);
        wrap.removeAttribute('data-vfhls-wm-on');
        wrap.removeAttribute('data-vfhls-ov');
        applyWatermark(wrap);
        if (!hero) decorate(wrap, video, videoId, extra);
    }

    // Viewer watermark: a faint label (the logged-in viewer's name/email) that moves around the player.
    // Fullscreen is moved to the wrapper so the label stays visible; iPhone's own fullscreen cannot show it.
    function applyWatermark(host) {
        var label = host.getAttribute('data-vfhls-wm');
        var video = host.querySelector('video');
        if (!label || !video || host.getAttribute('data-vfhls-wm-on')) return;
        host.setAttribute('data-vfhls-wm-on', '1');
        host.classList.add('vfhls-wm-host');

        var tag = document.createElement('div');
        tag.className = 'vfhls-wm';
        tag.setAttribute('aria-hidden', 'true');
        tag.textContent = label;
        host.appendChild(tag);
        function move() {
            tag.style.top = (6 + Math.random() * 70) + '%';
            tag.style.left = (4 + Math.random() * 45) + '%';
        }
        move();
        setInterval(move, 8000);

        // Put the label back if a script removes or edits it.
        if (window.MutationObserver) {
            new MutationObserver(function () {
                if (tag.parentNode !== host) host.appendChild(tag);
                if (tag.textContent !== label) tag.textContent = label;
            }).observe(host, { childList: true, characterData: true, subtree: true });
        }

        enableOverlayHost(host, video);
    }

    // Anything drawn over the video (watermark, logo) must stay visible in fullscreen, so fullscreen is
    // moved from the bare video to the wrapper. iPhone cannot do that, so its own button is left alone.
    function enableOverlayHost(host, video) {
        if (host.getAttribute('data-vfhls-ov')) return;
        host.setAttribute('data-vfhls-ov', '1');
        host.classList.add('vfhls-wm-host');
        var enter = host.requestFullscreen || host.webkitRequestFullscreen;
        if (!enter) return; // iPhone: no wrapper fullscreen, so the phone's own button is left alone.
        video.setAttribute('controlsList', 'nofullscreen');
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'vfhls-wm-fs';
        btn.setAttribute('aria-label', 'Fullscreen');
        btn.textContent = '\u26F6';
        btn.addEventListener('click', function () {
            var isFull = document.fullscreenElement || document.webkitFullscreenElement;
            if (isFull) { (document.exitFullscreen || document.webkitExitFullscreen).call(document); }
            else { enter.call(host); }
        });
        host.appendChild(btn);
        // Browsers that still show the video's own fullscreen button: move fullscreen to the wrapper.
        function onFs() {
            var el = document.fullscreenElement || document.webkitFullscreenElement;
            if (el === video) {
                try { var p = enter.call(host); if (p && p.catch) p.catch(function () {}); } catch (e) {}
            }
        }
        document.addEventListener('fullscreenchange', onFs);
        document.addEventListener('webkitfullscreenchange', onFs);
    }

    function applyWatermarks() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-vfhls-wm]'), applyWatermark);
    }

    function fmtTime(sec) {
        sec = Math.max(0, Math.floor(sec));
        var h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60), r = sec % 60;
        return (h ? h + ':' + (m < 10 ? '0' : '') : '') + m + ':' + (r < 10 ? '0' : '') + r;
    }

    function storeGet(key) { try { return window.localStorage.getItem(key); } catch (e) { return null; } }
    function storeSet(key, val) { try { window.localStorage.setItem(key, val); } catch (e) {} }
    function storeDel(key) { try { window.localStorage.removeItem(key); } catch (e) {} }

    // Captions: one <track> per language file chosen for this video; the browser adds the CC button.
    function addCaptions(video, captions) {
        (captions || []).forEach(function (c) {
            if (!c || !c.url) return;
            var t = document.createElement('track');
            t.kind = 'subtitles';
            t.src = c.url;
            t.label = c.label || c.lang || 'Captions';
            t.srclang = c.lang || 'en';
            video.appendChild(t);
        });
    }

    // Chapters: a clickable list under the video; the chapter being played is highlighted.
    function addChapters(wrap, video, chapters) {
        if (!chapters || !chapters.length) return;
        var list = document.createElement('ol');
        list.className = 'vfhls-chapters';
        var items = chapters.map(function (c) {
            var li = document.createElement('li');
            var b = document.createElement('button');
            b.type = 'button';
            var time = document.createElement('span');
            time.className = 'vfhls-ch-time';
            time.textContent = fmtTime(c.t);
            b.appendChild(time);
            b.appendChild(document.createTextNode(' ' + c.title));
            b.addEventListener('click', function () {
                video.currentTime = c.t;
                var p = video.play();
                if (p && p.catch) p.catch(function () {});
            });
            li.appendChild(b);
            list.appendChild(li);
            return li;
        });
        wrap.appendChild(list);
        var shown = -1;
        video.addEventListener('timeupdate', function () {
            var active = -1;
            for (var i = 0; i < chapters.length; i++) if (video.currentTime >= chapters[i].t) active = i;
            if (active === shown) return;
            shown = active;
            items.forEach(function (li, i) { li.className = i === active ? 'vfhls-ch-active' : ''; });
        });
    }

    // Logo: a small image in one corner of the video.
    function addLogo(wrap, video, cfg) {
        if (!cfg.logo) return;
        var img = document.createElement('img');
        img.className = 'vfhls-logo vfhls-logo--' + (cfg.logoPos || 'top-right');
        img.src = cfg.logo;
        img.alt = '';
        img.setAttribute('aria-hidden', 'true');
        img.style.opacity = String((cfg.logoOpacity || 80) / 100);
        wrap.appendChild(img);
        enableOverlayHost(wrap, video);
    }

    // Resume: remember the position in this browser; offer "Start over" when a viewer comes back.
    function addResume(wrap, video, videoId) {
        var key = 'vfhls:pos:' + videoId;
        var saved = parseFloat(storeGet(key)) || 0;
        var restored = false, last = 0;
        video.addEventListener('loadedmetadata', function () {
            if (restored) return;
            restored = true;
            var d = video.duration;
            if (!(saved > 10) || !isFinite(d) || saved >= d - 15) return;
            video.currentTime = saved;
            var toast = document.createElement('div');
            toast.className = 'vfhls-resume';
            toast.appendChild(document.createTextNode('Resumed at ' + fmtTime(saved) + ' '));
            var b = document.createElement('button');
            b.type = 'button';
            b.textContent = 'Start over';
            b.addEventListener('click', function () { video.currentTime = 0; toast.remove(); });
            toast.appendChild(b);
            wrap.appendChild(toast);
            setTimeout(function () { if (toast.parentNode) toast.remove(); }, 8000);
        });
        video.addEventListener('timeupdate', function () {
            var now = Date.now();
            if (now - last < 5000 || video.currentTime < 2) return;
            last = now;
            storeSet(key, String(Math.floor(video.currentTime)));
        });
        video.addEventListener('ended', function () { storeDel(key); });
    }

    // Completion: fires once when the viewer plays through into the last 10% (jumping ahead does not count).
    // Gives a page event, and tells the site so a membership/LMS integration can mark the lesson done.
    function addCompletion(wrap, video, videoId) {
        var done = false, lastT = 0, played = 0;
        function fire() {
            if (done) return;
            done = true;
            try { wrap.dispatchEvent(new CustomEvent('vfhls:complete', { bubbles: true, detail: { videoId: videoId } })); } catch (e) {}
            var form = new FormData();
            form.append('action', 'vfhls_video_complete');
            form.append('video_id', String(videoId));
            fetch(ajaxUrl, { method: 'POST', body: form, credentials: 'same-origin' }).catch(function () {});
        }
        video.addEventListener('timeupdate', function () {
            var cur = video.currentTime, d = video.duration;
            var dt = cur - lastT;
            lastT = cur;
            if (dt > 0 && dt < 2) played += dt;
            if (d > 0 && isFinite(d) && cur >= d * 0.9 && dt > 0 && dt < 2 && played >= 5) fire();
        });
        video.addEventListener('ended', function () { if (played >= 5) fire(); });
    }

    // Shortcode start= / end= (seconds): begin at a given time and stop at a given time.
    function addTrim(video, o) {
        if (!(o.start > 0) && !(o.end > 0)) return;
        var started = false;
        video.addEventListener('loadedmetadata', function () {
            if (started) return;
            started = true;
            if (o.start > 0 && isFinite(video.duration) && o.start < video.duration) video.currentTime = o.start;
        });
        // With loop on, the clip repeats between start and end. The browser's own loop only knows the whole file,
        // so it would never wrap at end, and would wrap to 0:00 instead of start.
        var looping = !!(o.loop || video.loop);
        var from = o.start > 0 ? o.start : 0;
        video.addEventListener('timeupdate', function () {
            if (o.end > 0 && video.currentTime >= o.end && !video.paused) {
                if (looping) { video.currentTime = from; return; }
                video.pause();
                try { video.dispatchEvent(new Event('ended')); } catch (e) {}
            } else if (looping && started && from > 0 && video.currentTime < from - 0.5) {
                video.currentTime = from; // the file looped to the beginning: go back to start
            }
        });
    }

    // Page events for developers. They fire on the player's wrapper and bubble, so one listener on document hears every player:
    //   vfhls:ready, vfhls:play, vfhls:pause, vfhls:ended, vfhls:timeupdate (about once a second), vfhls:complete (see addCompletion).
    // detail = { videoId, currentTime, duration }. VFHLS.players[videoId] is the <video> element, for play(), pause() or currentTime.
    function addEvents(wrap, video, videoId) {
        function emit(type) {
            try {
                wrap.dispatchEvent(new CustomEvent('vfhls:' + type, { bubbles: true, detail: {
                    videoId: videoId,
                    currentTime: video.currentTime || 0,
                    duration: isFinite(video.duration) ? video.duration : 0
                } }));
            } catch (e) {}
        }
        video.addEventListener('play', function () { emit('play'); });
        video.addEventListener('pause', function () { emit('pause'); });
        video.addEventListener('ended', function () { emit('ended'); });
        var lastSec = -1;
        video.addEventListener('timeupdate', function () {
            var sec = Math.floor(video.currentTime || 0);
            if (sec !== lastSec) { lastSec = sec; emit('timeupdate'); }
        });
        window.VFHLS.players[videoId] = video;
        emit('ready');
    }

    function decorate(wrap, video, videoId, extra) {
        var cfg = data.player || {};
        if (cfg.accent) wrap.style.setProperty('--vfhls-accent', cfg.accent);
        addCaptions(video, extra && extra.captions);
        addLogo(wrap, video, cfg);
        addChapters(wrap, video, extra && extra.chapters);
        var o = (extra && extra.options) || {};
        addTrim(video, o);
        // An explicit start= from the shortcode wins over remembering where the viewer stopped.
        if (cfg.resume && !(o.start > 0)) addResume(wrap, video, videoId);
        addCompletion(wrap, video, videoId);
        addEvents(wrap, video, videoId);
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
    window.VFHLS.players = window.VFHLS.players || {};
    window.VFHLS.applyWatermark = applyWatermark;
    window.VFHLS.decorate = decorate;

    window.VFHLS.initPlayer = function (opts) {
        var videoId = parseInt(opts.id, 10);
        var wrap = document.getElementById('vfhls-player-' + videoId);
        if (!wrap) return;
        var status = opts.status || '';
        var savedUrl = opts.savedUrl || '';
        var hero = !!opts.hero;

        if (status === 'ready' && savedUrl) {
            renderPlayer(wrap, videoId, savedUrl, hero, opts);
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
                        renderPlayer(wrap, videoId, res.url, hero, opts);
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
        applyWatermarks();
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
