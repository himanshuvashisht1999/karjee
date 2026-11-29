/* Germination Check: helpers shared by every page. Exposes window.GC */
(function ($, window) {
    'use strict';

    var GC = { url: 'ajax/gc_ajax.php', lowPct: 80 };

    /**
     * Link to another page of this module, keeping the dashboard's "k" and "iframe" settings from the address,
     * so a page opened inside the dashboard does not show the header a second time.
     */
    GC.link = function (page, params) {
        var cur = new URLSearchParams(window.location.search);
        var q = new URLSearchParams();
        ['k', 'iframe'].forEach(function (key) { if (cur.has(key)) { q.set(key, cur.get(key)); } });
        $.each(params || {}, function (key, v) { q.set(key, v); });
        var s = q.toString();
        return page + (s ? '?' + s : '');
    };
    GC.sessionUrl = function (id) { return GC.link('session.php', { id: Number(id) }); };
    GC.orderUrl = function (order, part) { return GC.link('order.php', { order: order, part: part || '' }); };

    /**
     * Trays progress of a check against the 10% minimum.
     * Returns { done, min, total, pctOfTrays, ready, text, short } e.g. text "3 of 23 trays (1.3% of 224 trays, minimum 10%)".
     */
    GC.trayProgress = function (done, min, total, minPct) {
        done = Number(done) || 0; min = Number(min) || 1; total = Number(total) || 0; minPct = Number(minPct) || 10;
        var p = total ? Math.round(done * 1000 / total) / 10 : 0;
        var ready = done >= min;
        return {
            done: done, min: min, total: total, pctOfTrays: p, ready: ready,
            text: done + ' of ' + min + ' trays (' + p + '% of ' + GC.int(total) + ' trays, minimum ' + minPct + '%)',
            short: done + '/' + min + ' trays · ' + p + '%'
        };
    };

    GC.esc = function (v) { return $('<div>').text(v == null ? '' : String(v)).html(); };
    GC.int = function (n) { return Number(n || 0).toLocaleString('en-IN'); };
    GC.dash = '<span class="muted">&ndash;</span>';

    /** dd-mm-yyyy from yyyy-mm-dd */
    GC.date = function (d) {
        if (!d || String(d).indexOf('0000') === 0) { return ''; }
        var p = String(d).substr(0, 10).split('-');
        return p.length === 3 ? p[2] + '-' + p[1] + '-' + p[0] : d;
    };
    GC.dateTime = function (d) {
        if (!d) { return ''; }
        return GC.date(d) + ' ' + String(d).substr(11, 5);
    };

    /** 62.5 -> "62.5%", null -> dash */
    GC.pct = function (p) {
        if (p === null || p === undefined || p === '') { return GC.dash; }
        var x = Math.round(Number(p) * 10) / 10;
        return x.toLocaleString('en-IN', { maximumFractionDigits: 1 }) + '%';
    };
    GC.pctOf = function (part, total) {
        total = Number(total) || 0;
        return total > 0 ? Math.round(Number(part) * 1000 / total) / 10 : null;
    };
    GC.pctCls = function (p) {
        if (p === null || p === undefined || p === '') { return ''; }
        return Number(p) < GC.lowPct ? 'pct-low' : 'pct-good';
    };

    GC.statusBadge = function (s) {
        var label = { Open: 'Open', Completed: 'Finished', Cancelled: 'Cancelled' }[s] || s;
        return '<span class="gc-badge ' + GC.esc(String(s).toLowerCase()) + '">' + GC.esc(label) + '</span>';
    };
    GC.sourceLabel = { MANUAL: 'By hand', AUTO: 'Camera', AUTO_EDITED: 'Camera, corrected' };
    GC.sourceBadge = function (s) {
        return '<span class="gc-badge src-' + GC.esc(s) + '">' + GC.esc(GC.sourceLabel[s] || s) + '</span>';
    };

    /** POST; resolves with the reply when status = success, otherwise rejects with a message (or the reply for "exists"). */
    GC.post = function (data, opts) {
        var ajax = $.extend({ url: GC.url, method: 'POST', data: data, dataType: 'json' }, opts || {});
        return $.ajax(ajax).then(function (res) {
            if (!res || res.status !== 'success') {
                return $.Deferred().reject(res && res.message ? res.message : 'Something went wrong.', res);
            }
            return res;
        }, function (xhr) {
            if (xhr.status === 401) {
                return $.Deferred().reject('Your session has expired. Please log in again.');
            }
            var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not reach the server. Please try again.';
            return $.Deferred().reject(msg);
        });
    };

    GC.toast = function (msg, icon) {
        if (window.Swal) {
            window.Swal.fire({ toast: true, position: 'top-end', timer: 2200, showConfirmButton: false, icon: icon || 'success', title: String(msg) });
        }
    };
    GC.error = function (msg) {
        if (window.Swal) { window.Swal.fire({ icon: 'error', title: 'Not saved', text: String(msg) }); } else { window.alert(msg); }
    };
    GC.confirm = function (title, text, okText, danger) {
        if (!window.Swal) { return $.Deferred().resolve(window.confirm(title + '\n' + (text || ''))).promise(); }
        return window.Swal.fire({
            icon: danger ? 'warning' : 'question', title: String(title), text: text ? String(text) : undefined,
            showCancelButton: true, confirmButtonText: okText || 'Yes', cancelButtonText: 'No',
            confirmButtonColor: danger ? '#c62828' : '#2e7d32'
        }).then(function (r) { return !!r.isConfirmed; });
    };

    /** Download rows as a CSV file that opens in Excel. */
    GC.downloadCsv = function (fileName, header, rows) {
        var esc = function (v) {
            v = v == null ? '' : String(v);
            return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v;
        };
        var lines = [header.map(esc).join(',')];
        rows.forEach(function (r) { lines.push(r.map(esc).join(',')); });
        var blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = fileName;
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
    };

    window.GC = GC;
})(jQuery, window);
