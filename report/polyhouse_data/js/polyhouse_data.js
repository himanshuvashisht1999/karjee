/* Report > Polyhouse Data: every tray by production order (total plants, dispatched, pending), for the ticked tray statuses. */
(function ($) {
    'use strict';

    var AJAX = 'ajax/polyhouse_data_ajax.php';
    var DISP = 'Final Dispatch';   // trays in this status are dispatched
    var orders = [], statuses = [], chosen = {}, TODAY = '', loaded = false, loading = false;
    var open = {};
    var sort = { key: 'so', dir: 1 };

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function fmt(n) { return (Number(n) || 0).toLocaleString('en-IN'); }
    function dmy(d) { return d ? d.slice(8, 10) + '-' + d.slice(5, 7) + '-' + d.slice(2, 4) : ''; }
    function numCell(n, cls) {
        n = Number(n) || 0;
        return '<td class="num ' + (cls || '') + (n === 0 ? ' zero' : '') + '">' + (n === 0 ? '-' : fmt(n)) + '</td>';
    }
    /** Dispatched share of the plants (rounded down, so 100% only when nothing is pending). */
    function pct(p, d) { return p > 0 ? Math.min(100, Math.floor(d * 100 / p)) : 0; }
    function barCell(p, d) {
        var v = pct(p, d);
        return '<td><span class="pd-bar ' + (v >= 100 ? '' : 'part') + '"><span class="track"><span class="fill" style="width:' + v + '%"></span></span><span class="pct">' + v + '%</span></span></td>';
    }
    function plantText(o) {
        return '<span class="pd-crop">' + esc(o.crop) + '</span> &ndash; ' + esc(o.variety) + (o.g ? '<span class="pd-tag g">Grafted</span>' : '');
    }
    function natCmp(a, b) { return String(a).localeCompare(String(b), undefined, { numeric: true, sensitivity: 'base' }); }

    /* ---------- Rows for the current filters and ticked statuses ---------- */
    function rows() {
        var q = $.trim($('#pdSearch').val()).toLowerCase(), type = $('#pdType').val(), crop = $('#pdCrop').val(), out = [];
        orders.forEach(function (o) {
            if (type && o.type !== type) return;
            if (crop && o.crop !== crop) return;
            if (q && (o.so + ' ' + o.crop + ' ' + o.variety + ' ' + o.name).toLowerCase().indexOf(q) < 0) return;
            var t = 0, p = 0, d = 0, sw = 0, f = 0;
            Object.keys(o.st).forEach(function (s) {
                if (!chosen[s]) return;
                t += o.st[s][0]; p += o.st[s][1]; sw += o.st[s][2] || 0; f += o.st[s][3] || 0;
                if (s === DISP) d += o.st[s][1];
            });
            if (t === 0) return;
            out.push({ o: o, t: t, s: sw, f: f, p: p, d: d, pend: p - d });
        });
        return out;
    }

    /* ---------- Table ---------- */
    var COLS = [
        { k: 'sr', t: 'Sr.', cls: 'pd-sr' },
        { k: 'so', t: 'Production order' },
        { k: 'plant', t: 'Plant' },
        { k: 'due', t: 'Delivery', tip: 'Expected delivery date of the production order' },
        { k: 't', t: 'Trays', num: 1 },
        { k: 's', t: 'Sown plants', num: 1, tip: 'Plants per tray x trays, before germination failures' },
        { k: 'f', t: 'Germ. failures', num: 1, tip: 'Germination failures marked on the trays (failure count)' },
        { k: 'p', t: 'Total plants', num: 1, tip: 'Sown plants - germination failures' },
        { k: 'd', t: 'Dispatched', num: 1, tip: 'Plants in Final Dispatch trays' },
        { k: 'pend', t: 'Pending', num: 1, tip: 'Plants in trays of every other ticked status' },
        { k: 'pct', t: 'Disp. %', tip: 'Dispatched share of the total plants' }
    ];
    function sortVal(r, k) {
        switch (k) {
            case 'so': return r.o.so;
            case 'plant': return r.o.crop + ' ' + r.o.variety;
            case 'due': return r.o.due || '9999';
            case 'pct': return pct(r.p, r.d);
            default: return r[k];
        }
    }
    function doSort(list) {
        list.sort(function (a, b) {
            var x = sortVal(a, sort.key), y = sortVal(b, sort.key), c;
            c = (typeof x === 'number' && typeof y === 'number') ? x - y : natCmp(x, y);
            return c !== 0 ? c * sort.dir : natCmp(a.o.so, b.o.so);
        });
        return list;
    }
    function headHtml() {
        return '<tr>' + COLS.map(function (c) {
            var cls = (c.cls || '') + (c.num ? ' num' : '') + (c.k !== 'sr' ? ' sortable' : '') +
                (c.k === sort.key ? (sort.dir > 0 ? ' sort-asc' : ' sort-desc') : '');
            return '<th class="' + cls + '" data-k="' + c.k + '" title="' + esc((c.tip ? c.tip + '. ' : '') + (c.k !== 'sr' ? 'Click to sort' : '')) + '">' + c.t + '</th>';
        }).join('') + '</tr>';
    }
    /** Every status of the order: trays, plants, and whether it counts as dispatched, pending or not counted. */
    function detail(r) {
        var o = r.o, list = Object.keys(o.st).sort(function (a, b) { return o.st[b][1] - o.st[a][1]; });
        var body = list.map(function (s) {
            var on = !!chosen[s], tag = !on ? '<span class="pd-st off">Not counted</span>'
                : (s === DISP ? '<span class="pd-st done">Dispatched</span>' : '<span class="pd-st part">Pending</span>');
            return '<tr' + (on ? '' : ' class="pd-off" title="This status is not ticked in Tray status"') + '><td>' + esc(s) + '</td>' +
                numCell(o.st[s][0]) + numCell(o.st[s][2]) + numCell(o.st[s][3], 'pd-fail') + numCell(o.st[s][1]) + '<td>' + tag + '</td></tr>';
        }).join('');
        var info = [];
        if (o.name) info.push(esc(o.name));
        if (o.qty) info.push('Order qty ' + fmt(o.qty));
        if (o.ost) info.push('Order status: ' + esc(o.ost));
        return '<tr class="pd-detail"><td colspan="' + COLS.length + '"><table class="pd-sub"><thead><tr>' +
            '<th>Tray status</th><th class="num">Trays</th><th class="num">Sown plants</th><th class="num">Germ. failures</th><th class="num">Total plants</th><th>Counted as</th></tr></thead><tbody>' + body +
            '<tr class="pd-osum"><td>Total (ticked statuses)</td>' + numCell(r.t) + numCell(r.s) + numCell(r.f, 'pd-fail') + numCell(r.p) + '<td></td></tr></tbody></table>' +
            (info.length ? '<div class="pd-small" style="margin-top:4px">' + info.join(' &nbsp;·&nbsp; ') + '</div>' : '') + '</td></tr>';
    }

    function render() {
        if (!loaded) return;
        $('#pdCrop').trigger('change.select2');
        var list = doSort(rows()), html = [], S = { t: 0, s: 0, f: 0, p: 0, d: 0, pend: 0 };
        list.forEach(function (r, i) {
            S.t += r.t; S.s += r.s; S.f += r.f; S.p += r.p; S.d += r.d; S.pend += r.pend;
            var key = r.o.so, isOpen = !!open[key];
            var ost = /cancel|remove|delete/i.test(r.o.ost) ? '<span class="pd-ost" title="Production order status">' + esc(r.o.ost) + '</span>' : '';
            html.push('<tr class="pd-row' + (isOpen ? ' open' : '') + '" data-key="' + esc(key) + '" title="Click to see the trays per status">' +
                '<td class="pd-sr">' + (i + 1) + '</td>' +
                '<td class="pd-so" title="' + esc(r.o.so + (r.o.ost ? ' (order status: ' + r.o.ost + ')' : '')) + '"><span class="pd-caret"><i class="fa fa-caret-right"></i></span><b>' + esc(r.o.so) + '</b><span class="pd-type">' + esc(r.o.type) + '</span>' + ost + '</td>' +
                '<td class="pd-plant" title="' + esc(r.o.crop + ' - ' + r.o.variety + (r.o.g ? ' (Grafted)' : '')) + '">' + plantText(r.o) + '</td>' +
                '<td' + (r.pend > 0 && r.o.due && r.o.due < TODAY ? ' class="pd-late" title="Delivery date has passed"' : '') + '>' + (r.o.due ? dmy(r.o.due) : '<span class="pd-small">-</span>') + '</td>' +
                numCell(r.t) + numCell(r.s) + numCell(r.f, 'pd-fail') + numCell(r.p, 'pd-net') + numCell(r.d, 'pd-disp') + numCell(r.pend, 'pd-pend') + barCell(r.p, r.d) + '</tr>');
            if (isOpen) html.push(detail(r));
        });
        $('#pdHead').html(headHtml());
        $('#pdBody').html(html.length ? html.join('') : '<tr><td colspan="' + COLS.length + '" class="proc-empty">No production orders match these filters.</td></tr>');
        $('#pdFoot').html(list.length ? '<tr><td></td><td colspan="3">Total (' + fmt(list.length) + ' production orders)</td><td class="num">' + fmt(S.t) +
            '</td><td class="num">' + fmt(S.s) + '</td><td class="num">' + fmt(S.f) + '</td><td class="num">' + fmt(S.p) + '</td><td class="num">' + fmt(S.d) + '</td><td class="num">' + fmt(S.pend) + '</td><td>' + pct(S.p, S.d) + '%</td></tr>' : '');
        $('#pdOrders').text(fmt(list.length));
        $('#pdTrays').text(fmt(S.t));
        $('#pdTotal').text(fmt(S.p));
        $('#pdTotalSub').text('− ' + fmt(S.f) + ' germ. failures');
        $('#pdTotalSub').closest('.proc-tile').attr('title', 'Total plants ' + fmt(S.p) + ' = sown plants ' + fmt(S.s) + ' − germination failures ' + fmt(S.f));
        $('#pdDisp').text(fmt(S.d));
        $('#pdDispPct').text(pct(S.p, S.d) + '% of plants');
        $('#pdPend').text(fmt(S.pend));
        var n = Object.keys(chosen).length;
        $('#pdCount').html('<b>' + fmt(list.length) + '</b> production orders &nbsp;·&nbsp; tray status: <b>' +
            (n === statuses.length ? 'all ' + n : n + ' of ' + statuses.length) + '</b>' + (window.pdAt ? ' &nbsp;·&nbsp; updated ' + window.pdAt : ''));
        statusButton();
    }

    /* ---------- Tray status picker (all ticked by default) ---------- */
    function buildStatusList() {
        $('#pdStatusList').html(statuses.map(function (s) {
            return '<label><input type="checkbox" value="' + esc(s.name) + '"' + (chosen[s.name] ? ' checked' : '') + '>' +
                '<span class="nm">' + esc(s.name) + (s.name === DISP ? '<span class="dsp">dispatched</span>' : '') + '</span>' +
                '<span class="ct">' + fmt(s.trays) + ' trays · ' + fmt(s.plants) + '</span></label>';
        }).join(''));
    }
    function statusButton() {
        var n = Object.keys(chosen).length, txt;
        if (n === statuses.length) txt = 'All statuses (' + n + ')';
        else if (n === 0) txt = 'No status ticked';
        else if (n <= 2) txt = Object.keys(chosen).join(', ');
        else txt = n + ' of ' + statuses.length + ' statuses';
        $('#pdStatusBtn').text(txt).toggleClass('some', n !== statuses.length)
            .attr('title', n === statuses.length ? 'All tray statuses are counted' : 'Counted: ' + Object.keys(chosen).join(', '));
    }
    function setAll(on) {
        chosen = {};
        if (on) statuses.forEach(function (s) { chosen[s.name] = true; });
        $('#pdStatusList input').prop('checked', on);
        render();
    }
    function togglePanel(show) {
        var $m = $('#pdStatus');
        if (show === undefined) show = !$m.hasClass('open');
        $m.toggleClass('open', show);
        if (show) {
            // open towards the left when the panel would run off the right edge of the screen
            var $p = $('#pdStatusPanel').css({ left: 0, right: 'auto' }), r = $p[0].getBoundingClientRect();
            if (r.right > window.innerWidth - 8) $p.css({ left: 'auto', right: 0 });
        }
        $('#pdStatusBtn').attr('aria-expanded', show ? 'true' : 'false');
    }

    /* ---------- Load / export ---------- */
    function load() {
        if (loading) return;
        loading = true;
        $('#pdBody').html('<tr><td colspan="' + COLS.length + '" class="proc-empty">Loading&hellip;</td></tr>');
        $('#pdCount').text('Loading…');
        $.post(AJAX, { action: 'list' }, null, 'json').done(function (res) {
            if (!res || !res.ok) {
                $('#pdBody').html('<tr><td colspan="' + COLS.length + '" class="proc-empty">' + esc((res && res.message) || 'Could not load the report.') + '</td></tr>');
                $('#pdCount').text('');
                return;
            }
            DISP = res.dispatched || DISP;
            orders = res.orders || [];
            TODAY = res.today || new Date().toISOString().slice(0, 10);
            var first = !loaded, old = chosen, oldNames = statuses.map(function (s) { return s.name; });
            statuses = res.statuses || [];
            // First load: every status ticked. Refresh: keep the user's ticks; a new status comes in ticked.
            chosen = {};
            statuses.forEach(function (s) { if (first || old[s.name] || oldNames.indexOf(s.name) < 0) chosen[s.name] = true; });
            buildStatusList();
            var crops = {};
            orders.forEach(function (o) { crops[o.crop] = 1; });
            var cur = $('#pdCrop').val(), list = Object.keys(crops).sort();
            $('#pdCrop').html('<option value="">All crops</option>' + list.map(function (c) { return '<option value="' + esc(c) + '">' + esc(c) + '</option>'; }).join(''))
                .val(list.indexOf(cur) >= 0 ? cur : '');
            var n = new Date();
            window.pdAt = ('0' + n.getHours()).slice(-2) + ':' + ('0' + n.getMinutes()).slice(-2);
            loaded = true;
            render();
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not load the report. Please try again.';
            $('#pdBody').html('<tr><td colspan="' + COLS.length + '" class="proc-empty">' + esc(msg) + '</td></tr>');
            $('#pdCount').text('');
        }).always(function () { loading = false; });
    }
    function exportCsv() {
        if (!loaded) return;
        var ticked = statuses.map(function (s) { return s.name; }).filter(function (s) { return chosen[s]; });
        var out = [['Production order', 'Type', 'Crop', 'Variety', 'Plant type', 'Delivery date', 'Order status', 'Trays', 'Sown plants', 'Germination failures', 'Total plants', 'Dispatched', 'Pending']
            .concat(ticked.map(function (s) { return s + ' (plants)'; }))];
        doSort(rows()).forEach(function (r) {
            var o = r.o;
            out.push([o.so, o.type, o.crop, o.variety, o.g ? 'Grafted' : 'Non-grafted', dmy(o.due), o.ost, r.t, r.s, r.f, r.p, r.d, r.pend]
                .concat(ticked.map(function (s) { return o.st[s] ? o.st[s][1] : 0; })));
        });
        var csv = out.map(function (l) {
            return l.map(function (x) { x = x == null ? '' : String(x); return /[",\n]/.test(x) ? '"' + x.replace(/"/g, '""') + '"' : x; }).join(',');
        }).join('\r\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
        a.download = 'polyhouse_data_' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
    }

    $(function () {
        var t;
        if ($.fn.select2) $('#pdCrop').select2({ width: '100%' });
        $('#pdSearch').on('input', function () { clearTimeout(t); t = setTimeout(render, 200); });
        $('#pdType, #pdCrop').on('change', render);
        $('#pdStatusBtn').on('click', function (e) { e.stopPropagation(); togglePanel(); });
        $('#pdStatusPanel').on('click', function (e) { e.stopPropagation(); });
        $('#pdStatusList').on('change', 'input', function () {
            if (this.checked) chosen[this.value] = true; else delete chosen[this.value];
            render();
        });
        $('#pdStAll').on('click', function () { setAll(true); });
        $('#pdStNone').on('click', function () { setAll(false); });
        $(document).on('click', function () { togglePanel(false); });
        $(document).on('keydown', function (e) { if (e.key === 'Escape') togglePanel(false); });
        $('#pdClear').on('click', function () {
            $('#pdSearch').val(''); $('#pdType').val(''); $('#pdCrop').val('');
            open = {};
            setAll(true);
        });
        $('#pdReload').on('click', load);
        $('#pdExport').on('click', exportCsv);
        $('#pdHead').on('click', 'th.sortable', function () {
            var k = $(this).data('k');
            if (sort.key === k) sort.dir = -sort.dir;
            else { sort.key = k; sort.dir = ['t', 's', 'f', 'p', 'd', 'pend', 'pct'].indexOf(k) >= 0 ? -1 : 1; }
            render();
        });
        $('#pdBody').on('click', 'tr.pd-row', function () {
            var k = String($(this).data('key'));
            if (open[k]) delete open[k]; else open[k] = true;
            render();
        });
        load();
    });
})(jQuery);
