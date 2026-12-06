/* Grafting Process > Reports (reports.php): one page for every grafting report.
 * The server sends the columns + rows of the report picked; this file draws any of them, adds totals, search and Download.
 * Click a row of a summary report to see its trays (Tray details). */
(function ($) {
    'use strict';

    var data = { cols: [], rows: [] }, type = localStorage.getItem('gfReportType') || 'order', req = 0;

    function cell(c, v) {
        if (v === null || v === undefined || v === '') {
            return c.f === 'num' ? '0' : '<span class="muted">—</span>';
        }
        if (c.f === 'num') { return GF.n(v); }
        if (c.f === 'date') { return GF.d(v); }
        if (c.f === 'dt') { return GF.d(v) + ' <span class="muted">' + String(v).slice(11, 16) + '</span>'; }
        if (c.k === 'where') {   // Tray tracking: where the tray is now
            var cls = { 'With labour': 'pend', 'In grafting unit': 'full', 'Removed': 'cancel' }[v] || '';
            return '<span class="gf-badge ' + cls + '">' + GF.esc(v) + '</span>';
        }
        if (c.f === 'b') { return '<b>' + GF.esc(v) + '</b>'; }
        if (v === 'Bonus' || v === 'Finished' || v === 'Yes') { return '<span class="gf-badge full">' + GF.esc(v) + '</span>'; }
        if (v === 'Pending' || v === 'Sent') { return '<span class="gf-badge pend">' + GF.esc(v) + '</span>'; }
        if (v === 'Cancelled') { return '<span class="gf-badge cancel">' + GF.esc(v) + '</span>'; }
        return GF.esc(v);
    }

    function text(c, v) {   // plain value for search and Download
        if (v === null || v === undefined) { return c.f === 'num' ? 0 : ''; }
        if (c.f === 'date') { return GF.d(v); }
        if (c.f === 'dt') { return GF.d(v) + ' ' + String(v).slice(11, 16); }
        return v;
    }

    function load() {
        var n = ++req;
        $('.rp-type').removeClass('on').filter('[data-type="' + type + '"]').addClass('on');
        $('#gfBody').html('<tr><td class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        $('#gfHead, #gfFoot').empty();
        GF.post({ action: 'report', type: type, from: $('#fFrom').val(), to: $('#fTo').val(), unit: $('#fUnit').val() || localStorage.getItem('gfReportUnit') || '' }).done(function (r) {
            if (n !== req) { return; }
            data = r.data;
            var keep = $('#fUnit').val() || localStorage.getItem('gfReportUnit') || '';
            $('#fUnit').html('<option value="">All grafting units</option>' + (data.units || []).map(function (u) {
                return '<option value="' + u.id + '">' + GF.esc(u.name) + '</option>';
            }).join('')).val(keep);
            if ($('#fUnit').val() === null) { $('#fUnit').val(''); }
            $('#rpBasis').text('(' + data.basis.toLowerCase() + ')');
            $('#gfHead').html('<tr><th>Sr.</th>' + data.cols.map(function (c) {
                return '<th' + (c.f === 'num' ? ' class="num"' : '') + (c.tip ? ' title="' + GF.esc(c.tip) + '"' : '') + '>' + GF.esc(c.t) + '</th>';
            }).join('') + '</tr>');
            render();
            GF.fitTable();
        }).fail(function (m) {
            if (n !== req) { return; }
            $('#gfBody').html('<tr><td class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    function shown() {
        var q = $('#fSearch').val().trim().toLowerCase();
        if (!q) { return data.rows; }
        return data.rows.filter(function (r) {
            return data.cols.some(function (c) { return String(text(c, r[c.k])).toLowerCase().indexOf(q) >= 0; });
        });
    }

    function render() {
        var rows = shown(), span = data.cols.length + 1, sum = {};
        $('#gfBody').html(rows.map(function (r, i) {
            return '<tr' + (data.drill ? ' class="rp-click" data-i="' + data.rows.indexOf(r) + '" title="Click to see the trays"' : '') + '><td class="num">' + (i + 1) + '</td>' +
                data.cols.map(function (c) {
                    if (c.f === 'num') { sum[c.k] = (sum[c.k] || 0) + (Number(r[c.k]) || 0); }
                    return '<td class="' + (c.f === 'num' ? 'num' : c.f === 'prod' ? 'prod' : c.f === 'mono' ? 'mono' : '') + '"' +
                        (c.f === 'prod' ? ' title="' + GF.esc(r[c.k]) + '"' : '') + '>' + cell(c, r[c.k]) + '</td>';
                }).join('') + '</tr>';
        }).join('') || '<tr><td colspan="' + span + '" class="gf-empty">' + (data.rows.length ? 'Nothing matches the search.' :
            'No data for ' + GF.esc(data.name) + ' from ' + GF.d(data.from) + ' to ' + GF.d(data.to) + '.') + '</td></tr>');
        $('#gfFoot').html(rows.length > 1 ? '<tr><td></td>' + data.cols.map(function (c, i) {
            return '<td class="num">' + (c.f === 'num' ? GF.n(sum[c.k]) : (i === 0 ? '<b>Total</b>' : '')) + '</td>';
        }).join('') + '</tr>' : '');
        $('#gfCount').text(data.name + ' · ' + rows.length + ' rows · ' + GF.d(data.from) + ' to ' + GF.d(data.to) +
            ($('#fUnit').val() ? ' · ' + $('#fUnit option:selected').text() : ''));
    }

    function ymd(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }

    function period(p) {
        var now = new Date(), from = new Date(now), to = new Date(now);
        if (p === 'week') { from.setDate(now.getDate() - ((now.getDay() + 6) % 7)); }
        else if (p === 'month') { from = new Date(now.getFullYear(), now.getMonth(), 1); }
        else if (p === 'last') { from = new Date(now.getFullYear(), now.getMonth() - 1, 1); to = new Date(now.getFullYear(), now.getMonth(), 0); }
        $('#fFrom').val(ymd(from));
        $('#fTo').val(ymd(to));
        load();
    }

    function setType(t) {
        type = t;
        localStorage.setItem('gfReportType', t);
        load();
    }

    $(function () {
        load();
        $('#rpTypes').on('click', '.rp-type', function () { $('#fSearch').val(''); setType($(this).data('type')); });
        $('[data-p]').on('click', function () { period($(this).data('p')); });
        $('#fFrom, #fTo').on('change', function () { if ($('#fFrom').val() && $('#fTo').val()) { load(); } });
        $('#fUnit').on('change', function () { localStorage.setItem('gfReportUnit', $(this).val()); load(); });
        $('#fSearch').on('input', render);
        // summary row -> its trays
        $('#gfBody').on('click', 'tr.rp-click', function () {
            var r = data.rows[+$(this).data('i')], v = r[data.drill];
            if (data.drill === 'alloc_date') { $('#fFrom, #fTo').val(v); $('#fSearch').val(''); }
            else { $('#fSearch').val(v == null ? '' : v); }
            setType('trays');
        });
        $('#btnDownload').on('click', function () {
            var rows = shown();
            if (!rows.length) { GF.toast('Nothing to download.', false); return; }
            var out = [['Sr.'].concat(data.cols.map(function (c) { return c.t; }))];
            rows.forEach(function (r, i) { out.push([i + 1].concat(data.cols.map(function (c) { return text(c, r[c.k]); }))); });
            GF.csv('Grafting ' + data.name + ' ' + data.from + ' to ' + data.to + '.csv', out);
        });
    });
})(jQuery);
