/* Grafting Process > Bonus Report (bonus_report.php). Trays only, no money. */
(function ($) {
    'use strict';

    var data = { labours: [], from: '', to: '' }, shown = [], openId = '';

    function ymd(dt) { return dt.getFullYear() + '-' + ('0' + (dt.getMonth() + 1)).slice(-2) + '-' + ('0' + dt.getDate()).slice(-2); }

    function period(p) {
        var now = new Date(), from, to = new Date(now);
        if (p === 'week') { from = new Date(now); from.setDate(now.getDate() - ((now.getDay() + 6) % 7)); }
        else if (p === 'month') { from = new Date(now.getFullYear(), now.getMonth(), 1); }
        else { from = new Date(now.getFullYear(), now.getMonth() - 1, 1); to = new Date(now.getFullYear(), now.getMonth(), 0); }
        $('#fFrom').val(ymd(from));
        $('#fTo').val(ymd(to));
        load();
    }

    function load() {
        $('#gfBody').html('<tr><td colspan="13" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        $('#gfFoot').empty();
        GF.post({ action: 'bonus_report', from: $('#fFrom').val(), to: $('#fTo').val() }).done(function (r) {
            data = r.data;
            render();
            GF.fitTable();
        }).fail(function (m) {
            $('#gfBody').html('<tr><td colspan="13" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    function dash(v) { return +v ? GF.n(v) : '<span class="muted">—</span>'; }

    function render() {
        var q = $('#fSearch').val().trim().toLowerCase(), show = $('#fShow').val(), html = [];
        var t = { tg: 0, g: 0, f: 0, b: 0, bd: 0, s: 0, p: 0, nt: 0 };
        shown = data.labours.filter(function (l) {
            if (show === 'bonus' && !l.bonus_trays) { return false; }
            if (show === 'short' && !l.short_trays) { return false; }
            if (q && (l.labourname + ' ' + l.labourid).toLowerCase().indexOf(q) < 0) { return false; }
            return true;
        });
        shown.forEach(function (l, i) {
            html.push('<tr class="main' + (openId === l.labourid ? ' open' : '') + '" data-id="' + GF.esc(l.labourid) + '" title="Click to see each day">' +
                '<td class="num">' + (i + 1) + '</td><td><b>' + GF.esc(l.labourname || '') + '</b></td><td class="mono">' + GF.esc(l.labourid) + '</td>' +
                '<td>' + GF.esc(l.units) + '</td>' +
                '<td class="num">' + GF.n(l.days) + '</td><td class="num">' + GF.n(l.target_trays) + '</td><td class="num">' + GF.n(l.given_trays) + '</td><td class="num"><b>' + GF.n(l.completed_trays) + '</b></td>' +
                '<td class="num">' + (l.bonus_trays ? '<span class="gf-badge full">+' + GF.n(l.bonus_trays) + '</span>' : '<span class="muted">—</span>') + '</td>' +
                '<td class="num">' + dash(l.bonus_days) + '</td>' +
                '<td class="num">' + (l.short_trays ? '<span class="bad">' + GF.n(l.short_trays) + '</span>' : '<span class="muted">—</span>') + '</td>' +
                '<td class="num">' + GF.n(l.plants) + '</td>' +
                '<td class="num">' + (l.no_target_days ? '<span class="bad">' + GF.n(l.no_target_days) + '</span>' : '<span class="muted">—</span>') + '</td></tr>');
            if (openId === l.labourid) { html.push(detail(l)); }
            t.tg += l.target_trays; t.g += l.given_trays; t.nt += l.no_target_days; t.f += l.completed_trays; t.b += l.bonus_trays; t.bd += l.bonus_days; t.s += l.short_trays; t.p += l.plants;
        });
        if (!shown.length) {
            html.push('<tr><td colspan="13" class="gf-empty">' + (data.labours.length ? 'No labour matches the filters.' :
                'No finished trays were entered on Day Completion from ' + GF.d(data.from) + ' to ' + GF.d(data.to) + '.') + '</td></tr>');
            $('#gfFoot').empty();
        } else {
            $('#gfFoot').html('<tr><td></td><td colspan="4">Total (' + shown.length + ' labours)</td><td class="num">' + GF.n(t.tg) + '</td><td class="num">' + GF.n(t.g) + '</td><td class="num">' + GF.n(t.f) +
                '</td><td class="num">' + GF.n(t.b) + '</td><td class="num">' + GF.n(t.bd) + '</td><td class="num">' + GF.n(t.s) + '</td><td class="num">' + GF.n(t.p) + '</td><td class="num">' + GF.n(t.nt) + '</td></tr>');
        }
        $('#gfBody').html(html.join(''));
        $('#gfCount').text('Showing ' + shown.length + ' of ' + data.labours.length + ' labours · ' + GF.d(data.from) + ' to ' + GF.d(data.to) +
            ' · bonus trays = day finished above the day target (Set Grafting Target) · click a labour to see each day');
    }

    function detail(l) {
        var dash = '<span class="muted">—</span>';
        var body = l.rows.map(function (r) {
            return '<tr><td>' + GF.d(r.date) + '</td><td>' + GF.esc(r.demands) + '</td>' +
                '<td class="num">' + (r.target === null ? '<span class="bad">Not set</span>' : GF.n(r.target)) + '</td><td class="num">' + GF.n(r.given) + '</td>' +
                '<td class="num"><b>' + GF.n(r.finished) + '</b></td>' +
                '<td class="num">' + (r.bonus === null ? dash : (r.bonus ? '<span class="gf-badge full">+' + GF.n(r.bonus) + '</span>' : '0')) + '</td>' +
                '<td class="num">' + (r.short === null ? dash : (r.short ? '<span class="bad">' + GF.n(r.short) + '</span>' : '0')) + '</td>' +
                '<td class="num">' + GF.n(r.plants) + '</td><td>' + GF.esc(r.notes || '') + '</td></tr>';
        }).join('');
        return '<tr class="detail"><td colspan="13"><div class="gf-detail-box"><h6 class="mb-1">Each day of ' + GF.esc(l.labourname) + '</h6>' +
            '<table class="gf-mini"><thead><tr><th>Day</th><th>Orders</th><th class="num">Day target</th><th class="num">Trays given</th>' +
            '<th class="num">Finished</th><th class="num">Bonus</th><th class="num">Short</th><th class="num">Plants</th><th>Note</th></tr></thead><tbody>' + body + '</tbody></table></div></td></tr>';
    }
    function download() {
        var rows = [['Sr.', 'Labour', 'Labour ID', 'Grafting unit', 'Days worked', 'Target trays', 'Trays given', 'Finished trays', 'Bonus trays', 'Bonus days', 'Short trays', 'Plants grafted', 'Days without target']];
        shown.forEach(function (l, i) {
            rows.push([i + 1, l.labourname, l.labourid, l.units, l.days, l.target_trays, l.given_trays, l.completed_trays, l.bonus_trays, l.bonus_days, l.short_trays, l.plants, l.no_target_days]);
        });
        GF.csv('bonus_report_' + data.from + '_to_' + data.to + '.csv', rows);
    }

    $(function () {
        load();
        $('[data-p]').on('click', function () { period($(this).data('p')); });
        $('#fFrom, #fTo').on('change', function () { if ($('#fFrom').val() && $('#fTo').val()) { load(); } });
        $('#fSearch').on('input', render);
        $('#fShow').on('change', render);
        $('#btnDownload').on('click', download);
        $('#gfBody').on('click', 'tr.main', function () {
            var id = String($(this).data('id'));
            openId = openId === id ? '' : id;
            render();
        });
    });
})(jQuery);
