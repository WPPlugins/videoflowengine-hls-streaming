(function () {
    'use strict';
    var cfg = window.VFHLS_UPLOAD || {};
    var ajaxUrl = cfg.ajaxUrl;
    var nonce = cfg.nonce;

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.vfhls-auto-dismiss').forEach(function (notice) {
            setTimeout(function () {
                notice.style.transition = 'opacity 0.4s ease';
                notice.style.opacity = '0';
                setTimeout(function () { notice.remove(); }, 400);
            }, 5000);
        });
        try {
            var url = new URL(window.location);
            if (url.searchParams.has('uploaded') || url.searchParams.has('deleted')) {
                url.searchParams.delete('uploaded');
                url.searchParams.delete('deleted');
                window.history.replaceState({}, '', url);
            }
        } catch (e) {}

        var dropzone = document.getElementById('vfhls-dropzone');
        var fileInput = document.getElementById('vfhls-file-input');
        var fileName = document.getElementById('vfhls-file-name');
        var submitRow = document.getElementById('vfhls-submit-row');
        var browseBtn = document.getElementById('vfhls-browse-btn');
        var uploadBtn = document.getElementById('vfhls-upload-btn');
        var uploadStatus = document.getElementById('vfhls-upload-status');
        if (!dropzone || !fileInput) return;

        browseBtn.addEventListener('click', function () { fileInput.click(); });
        dropzone.addEventListener('click', function (e) {
            if (e.target === dropzone || e.target.tagName === 'P' || e.target.classList.contains('dashicons')) {
                fileInput.click();
            }
        });
        ['dragenter', 'dragover'].forEach(function (evt) {
            dropzone.addEventListener(evt, function (e) { e.preventDefault(); dropzone.classList.add('dragover'); });
        });
        ['dragleave', 'drop'].forEach(function (evt) {
            dropzone.addEventListener(evt, function (e) { e.preventDefault(); dropzone.classList.remove('dragover'); });
        });
        dropzone.addEventListener('drop', function (e) {
            if (e.dataTransfer.files.length) {
                fileInput.files = e.dataTransfer.files;
                showFile(e.dataTransfer.files[0]);
            }
        });
        fileInput.addEventListener('change', function () {
            if (fileInput.files.length) showFile(fileInput.files[0]);
        });

        function showFile(file) {
            var fileSizeMB = file.size / 1048576;
            var fileError = document.getElementById('vfhls-file-error');
            var fileErrorText = document.getElementById('vfhls-file-error-text');
            if (fileSizeMB > MAX_FILE_SIZE_MB) {
                fileError.style.display = 'block';
                fileErrorText.textContent = 'File is too large (' + fileSizeMB.toFixed(0) + ' MB). Maximum file size is 2 GB.';
                submitRow.style.display = 'none';
                return;
            }
            fileName.textContent = file.name + ' (' + fileSizeMB.toFixed(1) + ' MB)';
            fileName.style.display = 'block';
            submitRow.style.display = 'block';
            browseBtn.textContent = 'Change File';
            fileError.style.display = 'none';
            uploadStatus.style.display = 'none';
        }

        // Flat limits for credits model — no per-plan variance
        var MAX_FILE_SIZE_MB = 2048;  // 2 GB
        var MAX_DURATION_MIN = 60;    // enforced server-side; shown as info to user

        // --- Hero first-upload toast ---
        var heroToast = document.getElementById('vfhls-hero-toast');
        var heroToastCta = document.getElementById('vfhls-hero-toast-cta');
        var heroToastDismiss = document.getElementById('vfhls-hero-toast-dismiss');

        function maybeShowHeroToast(plan) {
            if (!heroToast) return;
            if (plan.plan_name !== 'free') return;
            if (plan.hero_addon_active) return;
            if (plan.hero_toast_dismissed) return;
            if (cfg.toastDismissed) return;
            var firstUpload = parseInt(cfg.firstUploadAt || 0, 10);
            if (!firstUpload) return;
            var ageSec = (Date.now() / 1000) - firstUpload;
            if (ageSec < (cfg.toastDelaySec || 86400)) return;
            heroToast.style.display = '';
        }

        if (heroToastCta) {
            heroToastCta.addEventListener('click', function () {
                heroToastCta.disabled = true;
                var orig = heroToastCta.textContent;
                heroToastCta.textContent = 'Loading...';
                var f = new FormData();
                f.append('action', 'vfhls_hero_start_checkout');
                f.append('nonce', nonce);
                fetch(ajaxUrl, { method: 'POST', body: f })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (res && res.success && res.data && res.data.website_url) {
                            // Programmatic anchor click — avoids window.open + 'noopener'
                            // quirk where the call returns null on success, causing the
                            // popup-blocker fallback to redirect the current tab as well.
                            var a = document.createElement('a');
                            a.href = res.data.website_url;
                            a.target = '_blank';
                            a.rel = 'noopener noreferrer';
                            document.body.appendChild(a);
                            a.click();
                            document.body.removeChild(a);
                        } else {
                            alert((res && res.data) || 'Could not start Hero checkout.');
                        }
                    })
                    .catch(function () { alert('Network error.'); })
                    .finally(function () {
                        heroToastCta.disabled = false;
                        heroToastCta.textContent = orig;
                    });
            });
        }

        if (heroToastDismiss) {
            heroToastDismiss.addEventListener('click', function () {
                if (heroToast) heroToast.style.display = 'none';
                var f = new FormData();
                f.append('action', 'vfhls_hero_dismiss_toast');
                f.append('nonce', nonce);
                fetch(ajaxUrl, { method: 'POST', body: f }).catch(function () {});
            });
        }

        // --- First-ready toast ---
        // Shown when ANY video reaches ready state, once, dismissible.
        // Encourages copying the shortcode and pasting it into a page to verify playback.
        var firstReadyToast = document.getElementById('vfhls-first-ready-toast');
        var firstReadyShortcode = document.getElementById('vfhls-first-ready-shortcode');
        var firstReadyCopyBtn = document.getElementById('vfhls-first-ready-copy');
        var firstReadyHlsUrl = document.getElementById('vfhls-first-ready-hls-url');
        var firstReadyCopyUrlBtn = document.getElementById('vfhls-first-ready-copy-url');
        var firstReadyDismissBtn = document.getElementById('vfhls-first-ready-toast-dismiss');

        function maybeShowFirstReadyToast(videoId, hlsUrl) {
            if (!firstReadyToast) return;
            if (cfg.firstReadyToastDismissed) return;
            if (firstReadyToast.style.display !== 'none') return; // already visible
            var shortcode = '[vfhls_player id="' + videoId + '"]';
            if (firstReadyShortcode) firstReadyShortcode.textContent = shortcode;
            if (firstReadyHlsUrl && hlsUrl) firstReadyHlsUrl.textContent = hlsUrl;
            firstReadyToast.style.display = '';
        }

        if (firstReadyCopyBtn) {
            firstReadyCopyBtn.addEventListener('click', function () {
                if (!firstReadyShortcode) return;
                var text = firstReadyShortcode.textContent || '';
                if (!text) return;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(function () {
                        var orig = firstReadyCopyBtn.textContent;
                        firstReadyCopyBtn.textContent = 'Copied!';
                        setTimeout(function () { firstReadyCopyBtn.textContent = orig; }, 1500);
                    }).catch(function () {});
                } else {
                    // Fallback for older browsers
                    var ta = document.createElement('textarea');
                    ta.value = text;
                    document.body.appendChild(ta);
                    ta.select();
                    try { document.execCommand('copy'); } catch (e) {}
                    document.body.removeChild(ta);
                    var orig = firstReadyCopyBtn.textContent;
                    firstReadyCopyBtn.textContent = 'Copied!';
                    setTimeout(function () { firstReadyCopyBtn.textContent = orig; }, 1500);
                }
            });
        }

        if (firstReadyCopyUrlBtn) {
            firstReadyCopyUrlBtn.addEventListener('click', function () {
                if (!firstReadyHlsUrl) return;
                var text = firstReadyHlsUrl.textContent || '';
                if (!text) return;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(function () {
                        var orig = firstReadyCopyUrlBtn.textContent;
                        firstReadyCopyUrlBtn.textContent = 'Copied!';
                        setTimeout(function () { firstReadyCopyUrlBtn.textContent = orig; }, 1500);
                    }).catch(function () {});
                } else {
                    var ta = document.createElement('textarea');
                    ta.value = text;
                    document.body.appendChild(ta);
                    ta.select();
                    try { document.execCommand('copy'); } catch (e) {}
                    document.body.removeChild(ta);
                    var orig = firstReadyCopyUrlBtn.textContent;
                    firstReadyCopyUrlBtn.textContent = 'Copied!';
                    setTimeout(function () { firstReadyCopyUrlBtn.textContent = orig; }, 1500);
                }
            });
        }

        if (firstReadyDismissBtn) {
            firstReadyDismissBtn.addEventListener('click', function () {
                if (firstReadyToast) firstReadyToast.style.display = 'none';
                cfg.firstReadyToastDismissed = true;
                var f = new FormData();
                f.append('action', 'vfhls_first_ready_dismiss_toast');
                f.append('nonce', nonce);
                fetch(ajaxUrl, { method: 'POST', body: f }).catch(function () {});
            });
        }

        // On page load: if any existing video is already in ready state,
        // show the toast for the first one we find.
        (function showFirstReadyOnLoad() {
            if (!firstReadyToast) return;
            if (cfg.firstReadyToastDismissed) return;
            var readyBadge = document.querySelector('.vfhls-badge-ready');
            if (!readyBadge) return;
            var row = readyBadge.closest('tr[data-video-id]');
            if (!row) return;
            var vid = row.getAttribute('data-video-id');
            var urlBtn = row.querySelector('.vfhls-copy-url-btn'); // carries the stream URL in data-url
            if (vid) maybeShowFirstReadyToast(vid, urlBtn ? urlBtn.dataset.url : '');
        })();

        function buildEl(tag, opts) {
            var el = document.createElement(tag);
            if (opts) {
                if (opts.className) el.className = opts.className;
                if (opts.text != null) el.textContent = opts.text;
                if (opts.attrs) Object.keys(opts.attrs).forEach(function (k) { el.setAttribute(k, opts.attrs[k]); });
                if (opts.style) el.style.cssText = opts.style;
            }
            return el;
        }

        var processingIds = [];
        var pollRunning = false;

        function addRowToTable(videoId, title) {
            var emptyState = document.querySelector('.vfhls-empty-state');
            if (emptyState) {
                var table = buildEl('table', { className: 'vfhls-table' });
                var thead = document.createElement('thead');
                var headRow = document.createElement('tr');
                ['ID','Thumbnail','Title','Status','Progress','Embed','Who can watch','Minutes','Actions'].forEach(function (label) {
                    headRow.appendChild(buildEl('th', { text: label }));
                });
                thead.appendChild(headRow);
                table.appendChild(thead);
                table.appendChild(document.createElement('tbody'));
                emptyState.replaceWith(table);
            }
            var tbody = document.querySelector('.vfhls-table tbody');
            if (!tbody) return;

            var row = buildEl('tr', { attrs: { 'data-video-id': videoId } });
            row.appendChild(buildEl('td', { text: String(videoId) }));
            var thumbTd = document.createElement('td');
            thumbTd.appendChild(buildEl('span', {
                className: 'dashicons dashicons-format-video',
                attrs: { 'data-field': 'thumbnail' },
                style: 'width:56px;height:32px;line-height:32px;text-align:center;color:#c3c4c7;background:#f0f0f1;border-radius:4px;display:block;'
            }));
            row.appendChild(thumbTd);
            row.appendChild(buildEl('td', { text: String(title) }));

            var statusTd = document.createElement('td');
            statusTd.appendChild(buildEl('span', {
                className: 'vfhls-badge vfhls-badge-queued',
                text: 'uploading',
                attrs: { 'data-field': 'status' }
            }));
            row.appendChild(statusTd);

            var progTd = buildEl('td', { className: 'vfhls-progress-cell' });
            var barBg = buildEl('div', { className: 'vfhls-progress-bar-bg' });
            barBg.appendChild(buildEl('div', {
                className: 'vfhls-progress-bar-fill',
                attrs: { 'data-field': 'bar' },
                style: 'width:0%'
            }));
            progTd.appendChild(barBg);
            progTd.appendChild(buildEl('div', {
                className: 'vfhls-progress-text',
                text: 'Uploading... 0%',
                attrs: { 'data-field': 'pct' }
            }));
            row.appendChild(progTd);

            var scTd = document.createElement('td');
            var scWrap = document.createElement('div');
            scWrap.className = 'vfhls-shortcode-wrap';
            var sc = buildEl('button', {
                className: 'button vfhls-btn vfhls-copy-shortcode-btn',
                text: 'Copy shortcode',
                attrs: {
                    type: 'button',
                    'data-shortcode': '[vfhls_player id="' + videoId + '"]',
                    title: 'For pages and lessons. Keeps "Who can watch".'
                }
            });
            sc.addEventListener('click', function () { copyShortcode(sc); });
            scWrap.appendChild(sc);
            scTd.appendChild(scWrap);
            row.appendChild(scTd);

            var accessTd = document.createElement('td');
            var accessSelect = buildEl('select', {
                className: 'vfhls-access',
                attrs: { 'data-video-id': videoId, 'aria-label': 'Who can watch' }
            });
            var choices = (window.VFHLS_UPLOAD && window.VFHLS_UPLOAD.accessOptions) || { everyone: 'Everyone' };
            Object.keys(choices).forEach(function (value) {
                accessSelect.appendChild(buildEl('option', { text: choices[value], attrs: { value: value } }));
            });
            accessTd.appendChild(accessSelect);
            accessTd.appendChild(buildEl('span', {
                className: 'vfhls-access-msg',
                attrs: { 'aria-live': 'polite' },
                style: 'display:block;font-size:12px;color:#50575e;'
            }));
            row.appendChild(accessTd);

            var minutesTd = buildEl('td', {
                text: '—',
                attrs: { 'data-field': 'minutes' },
                style: 'min-width:80px;font-size:13px;color:#1d2327;'
            });
            row.appendChild(minutesTd);

            var actionsTd = document.createElement('td');
            var del = document.createElement('a');
            del.href = '#';
            del.className = 'button vfhls-btn vfhls-delete-link';
            del.textContent = 'Delete';
            del.setAttribute('data-video-id', String(videoId));
            del.addEventListener('click', function (e) {
                e.preventDefault();
                if (!window.confirm('Delete this video and its files?')) return;
                var form = new FormData();
                form.append('action', 'vfhls_delete_video');
                form.append('nonce', nonce);
                form.append('video_id', String(videoId));
                fetch(ajaxUrl, { method: 'POST', body: form })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (res && res.success) {
                            row.remove();
                        } else {
                            alert('Failed to delete video.');
                        }
                    })
                    .catch(function () { alert('Failed to delete video.'); });
            });
            actionsTd.appendChild(del);
            row.appendChild(actionsTd);

            tbody.insertBefore(row, tbody.firstChild);
            processingIds.push(String(videoId));
            return row;
        }

        function copyText(text, btn, label) {
            label = label || btn.textContent;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function () {
                    btn.textContent = 'Copied!';
                    setTimeout(function () { btn.textContent = label; }, 1500);
                }).catch(function () {});
            } else {
                var ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed'; ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); } catch (e) {}
                document.body.removeChild(ta);
                btn.textContent = 'Copied!';
                setTimeout(function () { btn.textContent = label; }, 1500);
            }
        }

        function copyShortcode(btn) {
            copyText(btn.dataset.shortcode, btn, 'Copy shortcode');
        }

        function makeCopyUrlBtn(url) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'button vfhls-btn vfhls-copy-url-btn';
            btn.textContent = 'Copy URL';
            btn.title = 'Raw stream address. Anyone with it can watch.';
            btn.dataset.url = url;
            btn.addEventListener('click', function () {
                copyText(url, btn, 'Copy URL');
            });
            return btn;
        }

        function injectCopyUrlBtn(row, url) {
            if (!url) return;
            var wrap = row.querySelector('.vfhls-shortcode-wrap');
            if (!wrap) return;
            if (wrap.querySelector('.vfhls-copy-url-btn')) return;
            wrap.appendChild(makeCopyUrlBtn(url));
        }

        document.querySelectorAll('.vfhls-copy-shortcode-btn').forEach(function (el) {
            el.addEventListener('click', function () { copyShortcode(el); });
        });

        document.addEventListener('click', function (e) {
            var el = e.target.closest('.vfhls-copy-url-btn, .vfhls-hls-url');
            if (!el) return;
            var url = el.dataset.url || '';
            if (!url) return;
            copyText(url, el, 'Copy URL');
        });

        document.querySelectorAll('[data-vfhls-confirm]').forEach(function (el) {
            el.addEventListener('click', function (e) {
                var msg = el.getAttribute('data-vfhls-confirm');
                if (!window.confirm(msg)) e.preventDefault();
            });
        });

        document.querySelectorAll('tr[data-video-id]').forEach(function (row) {
            var badge = row.querySelector('[data-field="status"]');
            if (badge && (badge.textContent.trim() === 'processing' || badge.textContent.trim() === 'queued')) {
                processingIds.push(row.dataset.videoId);
            }
        });

        function setProgressCellComplete(row, color, label) {
            var cell = row.querySelector('.vfhls-progress-cell');
            if (!cell) return;
            cell.textContent = '';
            var span = document.createElement('span');
            span.style.color = color;
            span.textContent = label;
            cell.appendChild(span);
        }

        function startPolling() {
            if (pollRunning) return;
            if (processingIds.length === 0) return;
            pollRunning = true;

            var pollInterval = setInterval(function () {
                processingIds.slice().forEach(function (id) {
                    var params = new URLSearchParams({
                        action: 'vfhls_video_status',
                        nonce: nonce,
                        id: id
                    });
                    fetch(ajaxUrl + '?' + params.toString())
                        .then(function (r) { return r.json(); })
                        .then(function (res) {
                            if (!res || !res.success) return;
                            var data = res.data || {};
                            var row = document.querySelector('tr[data-video-id="' + id + '"]');
                            if (!row) return;

                            var badge = row.querySelector('[data-field="status"]');
                            var bar = row.querySelector('[data-field="bar"]');
                            var pct = row.querySelector('[data-field="pct"]');

                            if (data.status === 'processing') {
                                if (badge) { badge.className = 'vfhls-badge vfhls-badge-processing'; badge.textContent = 'processing'; }
                                if (pct) pct.textContent = Math.round(data.progress || 0) + '%';
                                if (bar) bar.style.width = (data.progress || 0) + '%';
                            } else if (data.status === 'ready') {
                                if (badge) { badge.className = 'vfhls-badge vfhls-badge-ready'; badge.textContent = 'ready'; }
                                setProgressCellComplete(row, '#155724', 'Complete');
                                var hlsUrl = data.hls_url || data.url || '';
                                injectCopyUrlBtn(row, hlsUrl);
                                // Update Minutes cell live — no reload needed
                                if (data.duration_sec && data.duration_sec > 0) {
                                    var minCell = row.querySelector('[data-field="minutes"]');
                                    if (minCell) minCell.textContent = Math.ceil(data.duration_sec / 60) + ' min';
                                }
                                if (data.thumbnail_url) {
                                    var thumbCell = row.querySelector('[data-field="thumbnail"]');
                                    if (thumbCell && thumbCell.tagName !== 'IMG') {
                                        var img = document.createElement('img');
                                        img.src = data.thumbnail_url;
                                        img.alt = '';
                                        img.setAttribute('data-field', 'thumbnail');
                                        img.style.cssText = 'width:56px;height:32px;object-fit:cover;border-radius:4px;display:block;';
                                        thumbCell.parentNode.replaceChild(img, thumbCell);
                                    }
                                }
                                processingIds.splice(processingIds.indexOf(id), 1);
                                maybeShowFirstReadyToast(id, hlsUrl);
                            } else if (data.status === 'failed') {
                                if (badge) { badge.className = 'vfhls-badge vfhls-badge-failed'; badge.textContent = 'failed'; }
                                setProgressCellComplete(row, '#721c24', 'Failed');
                                processingIds.splice(processingIds.indexOf(id), 1);
                            }

                            if (processingIds.length === 0) {
                                clearInterval(pollInterval);
                                pollRunning = false;
                            }
                        }).catch(function () {});
                });
            }, 5000);
        }

        if (uploadBtn) {
            uploadBtn.addEventListener('click', async function () {
                var file = fileInput.files[0];
                if (!file) return alert('Select a video file first.');

                uploadBtn.disabled = true;
                uploadBtn.textContent = 'Uploading...';
                var videoId = null;

                try {
                    var regForm = new FormData();
                    regForm.append('action', 'vfhls_register_video');
                    regForm.append('nonce', nonce);
                    regForm.append('title', file.name);
                    var regRes = await fetch(ajaxUrl, { method: 'POST', body: regForm });
                    var regData = await regRes.json();
                    if (!regData.success) throw new Error(regData.data || 'Failed to register video');
                    videoId = regData.data.video_id;

                    var urlForm = new FormData();
                    urlForm.append('action', 'vfhls_get_upload_url');
                    urlForm.append('nonce', nonce);
                    urlForm.append('video_id', videoId);
                    urlForm.append('filename', file.name);
                    var urlRes = await fetch(ajaxUrl, { method: 'POST', body: urlForm });
                    var urlData = await urlRes.json();
                    if (!urlData.success) throw new Error(urlData.data || 'Failed to get upload URL');

                    submitRow.style.display = 'none';
                    dropzone.style.pointerEvents = 'none';
                    dropzone.style.opacity = '0.5';
                    var row = addRowToTable(videoId, file.name);
                    var rowPct = row.querySelector('[data-field="pct"]');
                    var rowBar = row.querySelector('[data-field="bar"]');
                    var rowBadge = row.querySelector('[data-field="status"]');

                    var xhr = new XMLHttpRequest();
                    xhr.open('PUT', urlData.data.upload_url, true);
                    xhr.setRequestHeader('Content-Type', file.type || 'video/mp4');
                    xhr.upload.onprogress = function (e) {
                        if (e.lengthComputable) {
                            var pct = Math.round((e.loaded / e.total) * 100);
                            if (rowBar) rowBar.style.width = pct + '%';
                            if (rowPct) rowPct.textContent = 'Uploading ' + pct + '%';
                        }
                    };

                    await new Promise(function (resolve, reject) {
                        xhr.onload = function () {
                            if (xhr.status >= 200 && xhr.status < 300) resolve();
                            else reject(new Error('Upload failed: HTTP ' + xhr.status));
                        };
                        xhr.onerror = function () { reject(new Error('Upload failed')); };
                        xhr.send(file);
                    });

                    if (rowBadge) rowBadge.textContent = 'processing';
                    if (rowPct) rowPct.textContent = '0%';
                    if (rowBar) rowBar.style.width = '0%';

                    var completeForm = new FormData();
                    completeForm.append('action', 'vfhls_upload_complete');
                    completeForm.append('nonce', nonce);
                    completeForm.append('video_id', videoId);
                    completeForm.append('file_key', urlData.data.file_key);
                    completeForm.append('file_size_mb', (file.size / 1048576).toFixed(2));
                    var completeRes = await fetch(ajaxUrl, { method: 'POST', body: completeForm });
                    var completeData = await completeRes.json();
                    if (!completeData.success) throw new Error('Failed to start encoding');

                    dropzone.style.pointerEvents = '';
                    dropzone.style.opacity = '';
                    submitRow.style.display = 'none';
                    fileName.style.display = 'none';
                    fileInput.value = '';
                    browseBtn.textContent = 'Choose File';
                    uploadBtn.disabled = false;
                    uploadBtn.textContent = 'Upload & Encode';

                    startPolling();
                } catch (err) {
                    uploadStatus.style.display = 'block';
                    uploadStatus.textContent = 'Error: ' + err.message;
                    uploadBtn.disabled = false;
                    uploadBtn.textContent = 'Upload & Encode';
                    dropzone.style.pointerEvents = '';
                    dropzone.style.opacity = '';
                    submitRow.style.display = 'block';

                    if (videoId) {
                        fetch(ajaxUrl, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: 'action=vfhls_delete_video&nonce=' + nonce + '&video_id=' + videoId
                        });
                    }
                }
            });
        }

        startPolling();
    });
})();

// "Who can watch" setting on the video list.
(function () {
    'use strict';
    var cfg = window.VFHLS_UPLOAD || {};
    document.addEventListener('change', function (e) {
        var select = e.target;
        if (!select || !select.classList || !select.classList.contains('vfhls-access')) return;
        var msg = select.parentNode.querySelector('.vfhls-access-msg');
        var form = new FormData();
        form.append('action', 'vfhls_set_access');
        form.append('nonce', cfg.nonce);
        form.append('video_id', select.getAttribute('data-video-id'));
        form.append('access', select.value);
        if (msg) msg.textContent = 'Saving...';
        fetch(cfg.ajaxUrl, { method: 'POST', body: form })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (msg) msg.textContent = res && res.success ? 'Saved' : 'Not saved';
            })
            .catch(function () { if (msg) msg.textContent = 'Not saved'; });
    });
})();
