(function () {
    'use strict';
    var cfg = window.VFHLS_SETTINGS || {};

    function post(action, body) {
        var form = new FormData();
        form.append('action', action);
        form.append('nonce', cfg.nonce);
        Object.keys(body || {}).forEach(function (k) { form.append(k, body[k]); });
        return fetch(cfg.ajaxUrl, { method: 'POST', body: form }).then(function (r) { return r.json(); });
    }

    function openInNewTab(url) {
        var a = document.createElement('a');
        a.href = url;
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    }

    function byId(id) { return document.getElementById(id); }

    function formatDate(iso) {
        try {
            var d = new Date(iso);
            return d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
        } catch (e) { return iso; }
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!cfg.ajaxUrl) return;

        var balanceEl = byId('vfhls-credits-balance');

        // ==============================
        // Purchase history
        // ==============================
        var historyEl = byId('vfhls-purchase-history');
        if (historyEl) {
            post('vfhls_get_credit_history', {}).then(function (res) {
                if (!res || !res.success || !res.data || !res.data.purchases) {
                    historyEl.innerHTML = '<p style="color:#646970;font-size:13px;">Could not load purchase history.</p>';
                    return;
                }
                var purchases = res.data.purchases;
                if (purchases.length === 0) {
                    historyEl.innerHTML = '<p style="color:#646970;font-size:13px;">No purchases yet.</p>';
                    return;
                }
                var html = '<table style="width:100%;border-collapse:collapse;font-size:13px;">';
                html += '<thead><tr style="border-bottom:2px solid #e9ecef;">';
                html += '<th style="text-align:left;padding:6px 12px;color:#646970;font-weight:600;">Date</th>';
                html += '<th style="text-align:left;padding:6px 12px;color:#646970;font-weight:600;">Pack</th>';
                html += '<th style="text-align:right;padding:6px 12px;color:#646970;font-weight:600;">Minutes</th>';
                html += '<th style="text-align:right;padding:6px 12px;color:#646970;font-weight:600;">Amount</th>';
                html += '</tr></thead><tbody>';
                purchases.forEach(function (p) {
                    var packLabel = p.pack.charAt(0).toUpperCase() + p.pack.slice(1);
                    var amount = '$' + (p.amount_paid / 100).toFixed(2);
                    html += '<tr style="border-bottom:1px solid #f0f0f1;">';
                    html += '<td style="padding:8px 12px;">' + formatDate(p.created_at) + '</td>';
                    html += '<td style="padding:8px 12px;">' + packLabel + '</td>';
                    html += '<td style="padding:8px 12px;text-align:right;">' + p.minutes + ' min</td>';
                    html += '<td style="padding:8px 12px;text-align:right;">' + amount + '</td>';
                    html += '</tr>';
                });
                html += '</tbody></table>';
                historyEl.innerHTML = html;
            }).catch(function () {
                if (historyEl) historyEl.innerHTML = '<p style="color:#646970;font-size:13px;">Could not load purchase history.</p>';
            });
        }

        // ==============================
        // Buy Credits pack cards
        // ==============================
        var pollInterval = null;
        var pollCount = 0;
        var lastKnownBalance = parseInt((balanceEl && balanceEl.textContent) || '0', 10) || 0;

        function startPollingCredits() {
            pollCount = 0;
            pollInterval = setInterval(function () {
                pollCount++;
                if (pollCount > 12) { // 12 × 5s = 60s
                    clearInterval(pollInterval);
                    return;
                }
                post('vfhls_get_credits', {}).then(function (res) {
                    if (!res || !res.success || !res.data) return;
                    var newBalance = parseInt(res.data.credits_minutes || '0', 10);
                    if (newBalance !== lastKnownBalance) {
                        lastKnownBalance = newBalance;
                        if (balanceEl) balanceEl.textContent = newBalance;
                        clearInterval(pollInterval);
                    }
                }).catch(function () {});
            }, 5000);
        }

        Array.prototype.forEach.call(document.querySelectorAll('.vfhls-buy-btn'), function (btn) {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                var pack = btn.getAttribute('data-pack');
                if (!pack) return;
                var origText = btn.textContent;
                btn.disabled = true;
                btn.textContent = 'Loading…';

                post('vfhls_buy_credits', { pack: pack }).then(function (res) {
                    if (res && res.success && res.data && res.data.url) {
                        openInNewTab(res.data.url);
                        startPollingCredits();
                    } else {
                        alert((res && res.data) || 'Could not start checkout. Please try again.');
                    }
                }).catch(function () {
                    alert('Network error. Please try again.');
                }).finally(function () {
                    btn.disabled = false;
                    btn.textContent = origText;
                });
            });
        });
    });
})();
