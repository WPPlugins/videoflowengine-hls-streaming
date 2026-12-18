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

    function byId(id) { return document.getElementById(id); }

    function formatDate(iso) {
        try {
            var d = new Date(iso);
            return d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
        } catch (e) { return iso; }
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!cfg.ajaxUrl) return;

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
    });
})();
