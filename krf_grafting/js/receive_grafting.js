/* Polyhouse > Receive from Grafting (receive_grafting.php, ajax/poly_ajax.php).
 * Trays waiting per location + receipts list (trays sent to a location are received in any of its polyhouses). Scanning, trays received and beds are on receive_scan.php (Scan trays button). */
(function ($) {
    'use strict';

    var init = { waiting: [], locations: [], pending: [] }, rows = [];

    function dt(v) { return v ? GF.d(v) + ' <span class="muted">' + String(v).slice(11, 16) + '</span>' : ''; }
    function pl(n, w) { return GF.n(n) + ' ' + w + (+n === 1 ? '' : 's'); }   // 1 tray, 2 trays

    /* ---------- locations (all; the ones with trays waiting first, with the count) ---------- */
    function loadInit() {
        GF.post({ action: 'recv_init' }).done(function (r) {
            init = r.data;
            var keep = $('#rgLoc').val() || localStorage.getItem('gfRecvLoc') || '', wait = {};
            init.waiting.forEach(function (l) { wait[l.id] = l.trays; });
            var all = (init.locations || []).slice().sort(function (a, b) { return (wait[b.id] ? 1 : 0) - (wait[a.id] ? 1 : 0); });
            $('#rgLoc').html('<option value="">All locations</option>' + all.map(function (l) {
                return '<option value="' + GF.esc(l.id) + '">' + GF.esc(l.name) + (wait[l.id] ? ' · ' + GF.n(wait[l.id]) + ' trays waiting' : '') + '</option>';
            }).join('')).val(keep);
            if ($('#rgLoc').val() === null) { $('#rgLoc').val(''); }
            pending();
        }).fail(function (m) { $('#rgPend').html('<tr><td colspan="8" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>'); });
    }

    function pending() {
        var loc = $('#rgLoc').val(), tot = 0;
        var list = init.pending.filter(function (p) { return !loc || String(p.to_locationid) === loc; });
        $('#rgPend').html(list.map(function (p, i) {
            tot += +p.trays;
            return '<tr><td class="num">' + (i + 1) + '</td><td><b>' + GF.esc(p.location) + '</b></td><td class="mono"><b>' + GF.esc(p.stockorder_no) + '</b></td>' +
                '<td class="prod" title="' + GF.esc(p.product_name) + '">' + GF.esc(p.product_name) + '</td><td>' + GF.esc(p.grafting_unit_name) + '</td>' +
                '<td class="num"><b>' + GF.n(p.trays) + '</b></td><td class="num">' + GF.n(p.plants) + '</td><td class="text-nowrap">' + dt(p.first_at) + '</td></tr>';
        }).join('') || '<tr><td colspan="8" class="gf-empty">No trays waiting to be received' + (loc ? ' in this location' : '') + '.</td></tr>');
        $('#rgPendT').text(list.length ? pl(list.length, 'order') + ' · ' + pl(tot, 'tray') + ' waiting. Press Scan trays to receive.' : '');
        $('#rgPendN').text(GF.n(tot));
        GF.fitTable();
    }

    // Pending / Received tabs (last one remembered)
    function tab(t) {
        $('.rg-tab').removeClass('active').filter('[data-tab="' + t + '"]').addClass('active');
        $('#rgPanePend').toggle(t === 'pend');
        $('#rgPaneRecv').toggle(t === 'recv');
        localStorage.setItem('gfRecvTab', t);
        GF.fitTable();
    }

    /* ---------- receipts ---------- */
    function load() {
        GF.post({ action: 'recv_list', from: $('#fFrom').val(), to: $('#fTo').val(), location: $('#rgLoc').val() }).done(function (r) {
            rows = r.data.rows;
            render();
            GF.fitTable();
        }).fail(function (m) { $('#gfBody').html('<tr><td colspan="10" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>'); });
    }

    function render() {
        var q = $('#fSearch').val().trim().toLowerCase(), tot = 0;
        var list = rows.filter(function (r) { return !q || [r.stockorder_no, r.product_name, r.location, r.polyhouse_name, r.beds].join(' ').toLowerCase().indexOf(q) >= 0; });
        $('#gfBody').html(list.map(function (r, i) {
            tot += r.received_trays;
            return '<tr><td class="num">' + (i + 1) + '</td><td class="text-nowrap">' + dt(r.received_at) + '</td><td class="mono"><b>' + GF.esc(r.stockorder_no) + '</b></td>' +
                '<td class="prod" title="' + GF.esc(r.product_name) + '">' + GF.esc(r.product_name) + '</td><td><b>' + GF.esc(r.location || '') + '</b><br><span class="muted">' + GF.esc(r.polyhouse_name || '') + '</span></td>' +
                '<td class="num">' + GF.n(r.sent_trays) + '</td><td class="num"><b>' + GF.n(r.received_trays) + '</b></td>' +
                '<td class="num">' + (r.short_trays ? '<span class="bad"><b>' + GF.n(r.short_trays) + '</b></span>' : '<span class="muted">—</span>') + '</td>' +
                '<td class="tt-names">' + GF.esc(r.beds || '—') + '</td><td>' + GF.esc(r.received_by || '') + (r.remark ? '<br><span class="muted">' + GF.esc(r.remark) + '</span>' : '') + '</td></tr>';
        }).join('') || '<tr><td colspan="10" class="gf-empty">' + (rows.length ? 'Nothing matches.' : 'Nothing received in these days.') + '</td></tr>');
        $('#rgRecvN').text(GF.n(tot));
        $('#gfCount').text(pl(list.length, 'receipt') + ' · ' + pl(tot, 'tray') + ' received · ' + GF.d($('#fFrom').val()) + ' to ' + GF.d($('#fTo').val()));
    }

    $(function () {
        loadInit();
        load();
        $('#rgLoc').on('change', function () { localStorage.setItem('gfRecvLoc', $(this).val()); pending(); load(); });
        $('#fFrom, #fTo').on('change', function () { if ($('#fFrom').val() && $('#fTo').val()) { load(); } });
        $('#fSearch').on('input', render);
        $('.rg-tab').on('click', function () { tab($(this).data('tab')); });
        tab(localStorage.getItem('gfRecvTab') === 'recv' ? 'recv' : 'pend');
    });
})(jQuery);
