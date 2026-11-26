/*
 * Germination Check: Scan page (scan.php). Shows the order + open check of the last scanned tray: totals, every bed with
 * its 10% target, the trays already scanned, and Finish check (only when every bed is done).
 * The tray popup (gc_traymodal.js) tells this page when a tray was found (onResolved) and saved (onSaved).
 */
(function ($, GC) {
    'use strict';

    var sid = Number($('#gcScan').data('id')) || 0;
    var S = null, beds = null, trays = [], lastBedKey = null;

    function bedKey(ph, bed) {
        ph = Number(ph) || 0;
        bed = $.trim(bed || '');
        return (ph > 0 || bed) ? ph + '|' + bed : 'none';
    }
    function bedLabel(b) { return b.key === 'none' ? 'No bed yet' : ((b.polyhouse ? b.polyhouse + ' · ' : '') + (b.bed || 'bed not set')); }

    function load(id) {
        if (id) { sid = Number(id); }
        if (!sid) { return; }
        var q = new URLSearchParams(window.location.search);
        if (q.get('id') !== String(sid)) {
            q.set('id', sid);
            window.history.replaceState(null, '', window.location.pathname + '?' + q.toString());
        }
        return GC.post({ action: 'session_get', session_id: sid }).then(function (res) {
            S = res.data.session;
            trays = res.data.trays || [];
            beds = res.data.beds || { beds: [] };
            GC.lowPct = Number(res.data.low_pct) || GC.lowPct;
            render();
        }, function (msg) { GC.error(msg); });
    }

    function render() {
        $('#spEmpty').hide();
        $('#spOrder').show();
        $('#spOrderNo').text(S.stockorder_no);
        $('#spPart').text(S.part_label || '');
        $('#spProduct').text(S.product_name || '');
        $('#spMeta').text([S.client_name, S.psono, 'sown ' + GC.date(S.sowing_date)]
            .filter(Boolean).join(' · ') + ' · ' + GC.int(S.total_trays) + ' trays');
        $('#spCheck').html('Check ' + S.check_no + '<br>' + GC.statusBadge(S.status));
        $('#spFullLink').attr('href', GC.sessionUrl(S.session_id));

        var cav = 0, g = 0, f = 0;
        trays.forEach(function (t) { cav += Number(t.total_cavities); g += Number(t.germinated); f += Number(t.failed); });
        $('#spTotals').html(
            '<div><span>Trays</span><b>' + trays.length + '</b></div>' +
            '<div><span>Germinated</span><b class="pct-good">' + GC.int(g) + '</b></div>' +
            '<div><span>Failed</span><b class="pct-fail">' + GC.int(f) + '</b></div>' +
            '<div><span>Germination</span><b class="' + GC.pctCls(GC.pctOf(g, cav)) + '">' + (cav ? GC.pct(GC.pctOf(g, cav)) : '-') + '</b></div>');

        // beds
        var list = beds.beds || [], need = 0, got = 0;
        list.forEach(function (b) { need += b.need; got += Math.min(b.scanned, b.need); });
        $('#spBar').css('width', (need ? Math.min(100, got * 100 / need) : 0) + '%').toggleClass('done', !!beds.all_done);
        $('#spBarTxt').html('Beds done <b>' + beds.beds_done + ' of ' + beds.beds_total + '</b>');
        $('#spBedCount').text(beds.beds_done + ' of ' + beds.beds_total + ' done');
        $('#spBeds').html(list.map(function (b) {
            var w = b.need ? Math.min(100, b.scanned * 100 / b.need) : 100;
            if (b.pending) {
                return '<div class="sp-bed pending"><div class="sp-bed-name">' + GC.esc(bedLabel(b)) + '</div>' +
                    '<div class="sp-bed-nums">' + b.trays + ' trays</div>' +
                    '<div class="sp-bed-st"><i class="fa fa-hourglass-half"></i> Bed physical verification pending</div></div>';
            }
            return '<div class="sp-bed' + (b.done ? ' done' : '') + (b.key === lastBedKey ? ' last' : '') + '">' +
                '<div class="sp-bed-name">' + (b.key === 'none' ? '<i class="fa fa-exclamation-circle"></i> ' : '') + GC.esc(bedLabel(b)) + '</div>' +
                '<div class="sp-bed-nums"><b>' + b.scanned + '</b> of ' + b.need + ' <span class="muted">(' + b.verified + ' verified trays' + (b.waiting ? ', ' + b.waiting + ' waiting for verification' : '') + ')</span></div>' +
                '<div class="gc-progress"><div class="bar' + (b.done ? ' done' : '') + '" style="width:' + w + '%"></div></div>' +
                '<div class="sp-bed-st">' + (b.done ? '<span class="pct-good"><i class="fa fa-check"></i> Complete</span>'
                    : '<span class="pct-low">' + b.left + ' more</span>') + '</div>' +
                '</div>';
        }).join('') || '<div class="gc-empty">No beds found for this order.</div>');

        // finish
        var open = S.status === 'Open';
        $('#btnFinish').toggle(open).prop('disabled', !beds.all_done)
            .toggleClass('btn-gc', !!beds.all_done).toggleClass('btn-light', !beds.all_done);
        var left = list.filter(function (b) { return !b.done; });
        $('#spFinishHint').html(!open ? 'This check is ' + (S.status === 'Completed' ? 'finished' : S.status.toLowerCase()) + '.'
            : beds.all_done ? 'Every bed has ' + Number(S.min_percent) + '% of its trays. You can finish the check.'
                : left.length + ' bed' + (left.length === 1 ? '' : 's') + ' still need trays: ' +
                  left.slice(0, 4).map(function (b) { return GC.esc(bedLabel(b)) + ' (' + b.left + ')'; }).join(', ') + (left.length > 4 ? '…' : ''));

        // scanned trays, newest first
        var byKey = {};
        list.forEach(function (b) { byKey[b.key] = b; });
        $('#spTrays').html(trays.slice().reverse().map(function (t) {
            var gp = GC.pctOf(t.germinated, t.total_cavities), b = byKey[bedKey(t.polyhouseid, t.bed_no)];
            return '<div class="sp-tray">' +
                '<div class="sp-tray-qr"><span class="mono">' + GC.esc(t.tray_qr || 'No QR') + '</span><span class="muted">' +
                GC.esc(b ? bedLabel(b) : (t.bed_no || 'No bed yet')) + '</span></div>' +
                '<div class="sp-tray-n"><span class="pct-good">' + t.germinated + '</span> / <span class="pct-fail">' + t.failed + '</span>' +
                ' <b class="' + GC.pctCls(gp) + '">' + GC.pct(gp) + '</b></div>' +
                (t.photo_path ? '<img class="gc-thumb" src="' + GC.esc(t.photo_path) + '" alt="Tray photo">' : '') +
                '</div>';
        }).join('') || '<div class="gc-empty">No trays yet in this check.</div>');
    }

    function finish() {
        if (!S || !beds.all_done) { return; }
        GC.confirm('Finish check ' + S.check_no + '?', S.stockorder_no + ': every bed has ' + Number(S.min_percent) + '% of its trays. ' +
            'The order report will show this result.', 'Finish').then(function (ok) {
            if (!ok) { return; }
            GC.post({ action: 'session_finish', session_id: S.session_id }).then(function (res) {
                GC.toast(res.message);
                load();
            }, GC.error);
        });
    }

    $(function () {
        window.GCTray = window.GCTray || {};
        window.GCTray.onResolved = function (d) {
            if (d.bed) { lastBedKey = d.bed.key; }
            if (d.session && d.session.session_id !== sid) { load(d.session.session_id); } else if (S) { render(); }
        };
        window.GCTray.onSaved = function () { load(); };
        window.GCTray.onFinished = function () { load(); };
        $('#btnFinish').on('click', finish);
        if (sid) { load(); }
    });
})(jQuery, window.GC);
