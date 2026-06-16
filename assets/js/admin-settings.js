(function () {
    'use strict';
    var cfg = window.VFHLS_SETTINGS || {};
    var videos = Array.isArray(cfg.videos) ? cfg.videos : [];

    // Small helpers
    function post(action, body) {
        var form = new FormData();
        form.append('action', action);
        form.append('nonce', cfg.nonce);
        Object.keys(body || {}).forEach(function (k) { form.append(k, body[k]); });
        return fetch(cfg.ajaxUrl, { method: 'POST', body: form }).then(function (r) { return r.json(); });
    }
    function openInNewTab(url) {
        // Programmatic anchor click — avoids the window.open + 'noopener' quirk
        // where the call returns null on success, causing the
        // popup-blocker fallback to redirect the current tab as well.
        var a = document.createElement('a');
        a.href = url;
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    }
    function byId(id) { return document.getElementById(id); }
    function getVideoTitle(videoId) {
        for (var i = 0; i < videos.length; i++) {
            if (videos[i].id === videoId) return videos[i].title;
        }
        return '#' + videoId;
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!cfg.ajaxUrl) return;

        // Captured for use in the unsubscribe confirm dialog (built later).
        // Populated when plan-info loads — Free users won't see the button so
        // race-condition-safe.
        var planInfoCache = null;

        // Fetch plan-info once, then populate limits, upgrade buttons, Hero card
        post('vfhls_get_plan_info', {}).then(function (res) {
            if (!res || !res.success || !res.data) return;
            var d = res.data;
            planInfoCache = d;

            // --- Plan limits table ---
            var fs = byId('vfhls-s-filesize');
            var du = byId('vfhls-s-duration');
            var vi = byId('vfhls-s-videos');
            var st = byId('vfhls-s-storage');
            if (fs) fs.textContent = d.max_file_size_mb + ' MB';
            if (du) du.textContent = Math.floor(d.max_duration_sec / 60) + ' min';
            if (vi) vi.textContent = String(d.max_videos);
            if (st) st.textContent = d.storage_mb >= 1024 ? (d.storage_mb / 1024) + ' GB' : d.storage_mb + ' MB';

            // --- Upgrade buttons (hide ones for the current plan or lower) ---
            var plan = String(d.plan_name || 'free').toLowerCase();
            var upgWrap = byId('vfhls-upgrade-buttons');
            if (upgWrap) {
                var starterBtn = upgWrap.querySelector('[data-plan="starter"]');
                var proBtn     = upgWrap.querySelector('[data-plan="pro"]');
                // Starter upgrade only shown to Free
                if (starterBtn) starterBtn.style.display = (plan === 'free') ? '' : 'none';
                // Pro upgrade shown to Free + Starter
                if (proBtn)     proBtn.style.display     = (plan === 'free' || plan === 'starter') ? '' : 'none';
                // Only show the whole block if at least one button is visible
                if (plan === 'free' || plan === 'starter') upgWrap.style.display = '';
            }

            // --- Plan unsubscribe button (Starter/Pro only) ---
            var planCancelBtn = byId('vfhls-plan-cancel-btn');
            if (planCancelBtn) {
                planCancelBtn.style.display = (plan === 'starter' || plan === 'pro') ? '' : 'none';
            }

            // --- Hero card — three states ---
            //   Free, no sub         → Offer (pay $9/mo)
            //   Starter/Pro, no hero → Free-feature (pick a video, included)
            //   Any tier, hero set   → Active (Change / Cancel-or-Remove)
            var heroCard = byId('vfhls-hero-card');
            if (heroCard) {
                var isPaidTier = (plan === 'starter' || plan === 'pro');
                var hasHeroVideo = !!d.hero_video_id;
                var isActiveFreeSub = !!d.hero_addon_active;

                heroCard.style.display = '';
                // Hide all three states first
                byId('vfhls-hero-card-offer').style.display = 'none';
                byId('vfhls-hero-card-free-feature').style.display = 'none';
                byId('vfhls-hero-card-active').style.display = 'none';

                if (isActiveFreeSub || (isPaidTier && hasHeroVideo)) {
                    // State 3: Active
                    byId('vfhls-hero-card-active').style.display = '';
                    var vid = d.hero_video_id;
                    var label = vid ? (getVideoTitle(vid) + ' (ID ' + vid + ')') : 'No video selected yet';
                    byId('vfhls-hero-video-label').textContent = label;

                    var subtitle = byId('vfhls-hero-active-subtitle');
                    var desc = byId('vfhls-hero-active-desc');
                    var cancelBtn = byId('vfhls-hero-cancel-btn');
                    if (isPaidTier) {
                        if (subtitle) subtitle.textContent = '(included with your ' + plan + ' plan)';
                        if (desc) desc.textContent = 'Your plan already streams every video in 1080p with no watermark — marking this one as Hero makes it easy to embed with autoplay + no controls.';
                        if (cancelBtn) { cancelBtn.textContent = 'Remove hero'; cancelBtn.dataset.tier = 'paid'; }
                    } else {
                        if (subtitle) subtitle.textContent = '($9/month)';
                        if (desc) desc.textContent = 'That video streams at 1080p with no watermark. You can switch to another video anytime.';
                        if (cancelBtn) { cancelBtn.textContent = 'Cancel add-on'; cancelBtn.dataset.tier = 'free'; }
                    }
                } else if (isPaidTier) {
                    // State 2: Starter/Pro, free feature, no hero assigned yet
                    byId('vfhls-hero-card-free-feature').style.display = '';
                } else {
                    // State 1: Free, no sub — sell them Hero
                    byId('vfhls-hero-card-offer').style.display = '';
                }
            }
        }).catch(function () {});

        // --- Upgrade button handlers ---
        Array.prototype.forEach.call(document.querySelectorAll('.vfhls-upgrade-btn'), function (btn) {
            btn.addEventListener('click', function () {
                var targetPlan = btn.getAttribute('data-plan');
                if (!targetPlan) return;
                var origText = btn.innerHTML;
                btn.disabled = true;
                btn.textContent = 'Loading…';
                post('vfhls_plan_start_checkout', { plan: targetPlan }).then(function (res) {
                    if (res && res.success && res.data && res.data.website_url) {
                        openInNewTab(res.data.website_url);
                    } else {
                        alert((res && res.data) || 'Could not start upgrade. Please try again.');
                    }
                }).catch(function () {
                    alert('Network error. Please try again.');
                }).finally(function () {
                    btn.disabled = false;
                    btn.innerHTML = origText;
                });
            });
        });

        // --- Hero: Add (open checkout) ---
        var heroAddBtn = byId('vfhls-hero-add-btn');
        if (heroAddBtn) {
            heroAddBtn.addEventListener('click', function () {
                heroAddBtn.disabled = true;
                var orig = heroAddBtn.textContent;
                heroAddBtn.textContent = 'Loading…';
                post('vfhls_hero_start_checkout', {}).then(function (res) {
                    if (res && res.success && res.data && res.data.website_url) {
                        openInNewTab(res.data.website_url);
                    } else {
                        alert((res && res.data) || 'Could not start Hero checkout.');
                    }
                }).catch(function () {
                    alert('Network error. Please try again.');
                }).finally(function () {
                    heroAddBtn.disabled = false;
                    heroAddBtn.textContent = orig;
                });
            });
        }

        // --- Plan: Unsubscribe (Starter/Pro) ---
        // Cancels the Stripe subscription. Webhook reverts plan_id → free
        // and dispatches the cancellation email server-side. Existing videos
        // remain accessible — only new uploads are gated by Free limits.
        var planCancelBtn = byId('vfhls-plan-cancel-btn');
        if (planCancelBtn) {
            planCancelBtn.addEventListener('click', function () {
                var d = planInfoCache || {};
                var videoCount = d.video_count || 0;
                var storageMb = Math.round(d.storage_used_mb || 0);
                var storageStr = storageMb >= 1024
                    ? (storageMb / 1024).toFixed(1) + ' GB'
                    : storageMb + ' MB';

                var msg =
                    'Cancel your subscription?\n\n' +
                    'Your existing videos keep streaming as-is — nothing is deleted. ' +
                    'New uploads will be paused since Free allows 10 videos / 1 GB' +
                    (videoCount ? ' and you currently have ' + videoCount + ' videos / ' + storageStr : '') + '.\n\n' +
                    'You can re-subscribe anytime to lift the cap.';

                if (!window.confirm(msg)) return;
                planCancelBtn.disabled = true;
                var orig = planCancelBtn.textContent;
                planCancelBtn.textContent = 'Cancelling…';
                post('vfhls_plan_cancel', {}).then(function (res) {
                    if (res && res.success) {
                        alert('Subscription cancelled. You\'ll receive an email confirmation shortly. The plan will revert to Free within a minute.');
                        window.location.reload();
                    } else {
                        alert((res && res.data) || 'Cancel failed.');
                        planCancelBtn.disabled = false;
                        planCancelBtn.textContent = orig;
                    }
                }).catch(function () {
                    alert('Network error. Please try again.');
                    planCancelBtn.disabled = false;
                    planCancelBtn.textContent = orig;
                });
            });
        }

        // --- Hero: Cancel add-on / Remove hero (tier-aware copy) ---
        var heroCancelBtn = byId('vfhls-hero-cancel-btn');
        if (heroCancelBtn) {
            heroCancelBtn.addEventListener('click', function () {
                var isPaid = heroCancelBtn.dataset.tier === 'paid';
                var msg = isPaid
                    ? 'Remove the Hero designation from your current hero video? The video itself stays at 1080p with no watermark (your plan\'s defaults) — you just lose the Hero badge and the [vfhls_player id="X" hero] embed convenience.'
                    : 'Cancel your Hero add-on? Your assigned video will re-encode back to Free plan limits (720p with watermark). You can re-subscribe anytime.';
                if (!window.confirm(msg)) return;
                heroCancelBtn.disabled = true;
                post('vfhls_hero_cancel', {}).then(function (res) {
                    if (res && res.success) {
                        var doneMsg = isPaid
                            ? 'Hero designation removed.'
                            : 'Hero add-on cancelled. Your video will revert to Free plan limits within a few minutes.';
                        alert(doneMsg);
                        window.location.reload();
                    } else {
                        alert((res && res.data) || 'Cancel failed.');
                        heroCancelBtn.disabled = false;
                    }
                }).catch(function () {
                    alert('Network error.');
                    heroCancelBtn.disabled = false;
                });
            });
        }

        // --- Hero: Change video (Active state) / Mark a hero video (Free-feature state) ---
        // Both buttons open the same video-chooser modal.
        var heroChangeBtn = byId('vfhls-hero-change-btn');
        var heroPickBtn   = byId('vfhls-hero-pick-btn');
        var heroModal = byId('vfhls-hero-modal');
        var heroModalCancel = byId('vfhls-hero-modal-cancel');
        var heroModalList = byId('vfhls-hero-modal-list');

        function renderHeroModal() {
            if (!heroModalList) return;
            if (videos.length === 0) {
                heroModalList.innerHTML = '<p style="padding:20px;color:#646970;text-align:center;">No videos yet. Upload one first.</p>';
                return;
            }
            var html = '';
            videos.forEach(function (v) {
                var disabled = v.status !== 'ready';
                var statusLabel = v.status === 'ready' ? '' : ' <span style="color:#b32d2e;font-size:11px;">(' + v.status + ')</span>';
                html += '<div class="vfhls-hero-pick" data-vid="' + v.id + '" style="display:flex;justify-content:space-between;align-items:center;padding:10px 12px;border-bottom:1px solid #f1f5f9;' + (disabled ? 'opacity:0.5;' : 'cursor:pointer;') + '">';
                html += '<div style="flex:1;min-width:0;"><div style="font-weight:600;color:#1d2327;font-size:13px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + escapeHtml(v.title) + statusLabel + '</div><div style="font-size:11px;color:#646970;">ID ' + v.id + '</div></div>';
                if (!disabled) html += '<span class="button button-primary button-small" style="margin-left:12px;">Select</span>';
                html += '</div>';
            });
            heroModalList.innerHTML = html;
            // Wire up clicks
            Array.prototype.forEach.call(heroModalList.querySelectorAll('.vfhls-hero-pick'), function (row) {
                row.addEventListener('click', function () {
                    var vid = parseInt(row.getAttribute('data-vid'), 10);
                    if (!vid) return;
                    var v = videos.find(function (x) { return x.id === vid; });
                    if (!v || v.status !== 'ready') return;
                    // No confirm() — the modal title + description already
                    // explain what selection does; clicking Select IS the
                    // confirmation. Inline status replaces the success alert().
                    row.style.opacity = '0.5';
                    showHeroMsg('Assigning "' + v.title + '" — this takes a few minutes…', 'info');
                    post('vfhls_hero_assign', { video_id: vid }).then(function (res) {
                        if (res && res.success) {
                            showHeroMsg('Hero assigned. Re-encoding started — refreshing…', 'success');
                            setTimeout(function () { window.location.reload(); }, 1200);
                        } else {
                            showHeroMsg((res && res.data) || 'Assign failed.', 'error');
                            row.style.opacity = '';
                        }
                    }).catch(function () {
                        showHeroMsg('Network error. Please try again.', 'error');
                        row.style.opacity = '';
                    });
                });
            });
        }

        function showHeroMsg(text, kind) {
            var el = byId('vfhls-hero-modal-msg');
            if (!el) return;
            var styles = {
                success: 'background:#d1fae5;border:1px solid #6ee7b7;color:#065f46;',
                error:   'background:#fee2e2;border:1px solid #fca5a5;color:#991b1b;',
                info:    'background:#dbeafe;border:1px solid #93c5fd;color:#1e40af;',
            };
            el.style.cssText = 'display:block;margin-top:12px;padding:10px 12px;border-radius:6px;font-size:13px;' + (styles[kind] || styles.info);
            el.textContent = text;
        }
        function clearHeroMsg() {
            var el = byId('vfhls-hero-modal-msg');
            if (el) { el.style.display = 'none'; el.textContent = ''; }
        }

        function openHeroModal() {
            renderHeroModal();
            clearHeroMsg();
            if (heroModal) heroModal.style.display = 'flex';
        }
        function closeHeroModal() {
            if (heroModal) heroModal.style.display = 'none';
        }
        if (heroChangeBtn) heroChangeBtn.addEventListener('click', openHeroModal);
        if (heroPickBtn)   heroPickBtn.addEventListener('click', openHeroModal);
        if (heroModalCancel) heroModalCancel.addEventListener('click', closeHeroModal);
        if (heroModal) {
            heroModal.addEventListener('click', function (e) {
                if (e.target === heroModal) closeHeroModal();
            });
        }
    });

    function escapeHtml(s) {
        return String(s || '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
})();
