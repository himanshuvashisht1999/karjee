/* Report > Sales Orders: every order with its status, one row per crop + variety of the order. */
(function ($) {
    'use strict';

    var AJAX = 'ajax/sales_orders_ajax.php';
    var S2 = '#fFarmer, #fCrop, #fVariety';
    // Booking dates: the server sends only orders booked in this range (last 1 month by default)
    var RANGE = { from: '', to: '' }, DEF = null;
    var rows = [];           // one per plant line: { o: order, l: line, i: line no. in the order }
    var TODAY = '';
    var sort = { key: 'date', dir: -1 };
    var OPEN = ['Confirmed', 'Allocated', 'Loading', 'Part dispatched'];
    var ST_CLS = {
        'Draft': 's-draft', 'Pending approval': 's-approval', 'Emergency sowing': 's-emergency', 'Confirmed': 's-confirmed',
        'Allocated': 's-allocated', 'Loading': 's-loading', 'Part dispatched': 's-part', 'Dispatched': 's-dispatched', 'Cancelled': 's-cancelled'
    };
    var ST_ORDER = ['Draft', 'Pending approval', 'Emergency sowing', 'Confirmed', 'Allocated', 'Loading', 'Part dispatched', 'Dispatched', 'Cancelled'];

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function fmt(n) { return (Number(n) || 0).toLocaleString('en-IN'); }
    function money(n) { return '₹' + (Number(n) || 0).toLocaleString('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 }); }
    /** yyyy-mm-dd -> dd-mm-yy */
    function dmy(d) { return d ? d.slice(8, 10) + '-' + d.slice(5, 7) + '-' + d.slice(2, 4) : ''; }
    function farmerKey(o) { return o.cid || ('name:' + o.client.toLowerCase()); }
    function isCancel(l) { return l.st === 'Cancelled'; }

    /* ---------- Filters ---------- */
    function matchStatus(l, st) {
        if (!st) return true;
        if (st === 'active') return !isCancel(l);
        if (st === 'open') return OPEN.indexOf(l.st) >= 0;
        return l.st === st;
    }
    function filtered(ignoreStatus) {
        var q = $.trim($('#fSearch').val()).toLowerCase(), farmer = $('#fFarmer').val(),
            crop = $('#fCrop').val(), variety = $('#fVariety').val(),
            st = ignoreStatus ? '' : $('#fStatus').val();
        // (booking dates are applied by the server)
        return rows.filter(function (r) {
            if (farmer && farmerKey(r.o) !== farmer) return false;
            if (crop && r.l.crop !== crop) return false;
            if (variety && r.l.variety !== variety) return false;
            if (q && (r.o.client + ' ' + r.o.mobile + ' ' + r.o.no + ' ' + r.o.sono).toLowerCase().indexOf(q) < 0) return false;
            return matchStatus(r.l, st);
        });
    }
    function fillSelect(sel, items, allText) {
        // items: [{ v: value, t: text }]
        var cur = $(sel).val(), html = '<option value="">' + allText + '</option>', has = false;
        items.forEach(function (it) {
            if (it.v === cur) has = true;
            html += '<option value="' + esc(it.v) + '">' + esc(it.t) + '</option>';
        });
        $(sel).html(html).val(has ? cur : '');
    }
    function plain(list) { return list.map(function (v) { return { v: v, t: v }; }); }
    function fillFilters() {
        var crops = {}, farmers = {};
        rows.forEach(function (r) {
            crops[r.l.crop] = 1;
            var k = farmerKey(r.o), f = farmers[k];
            // newest order gives the name / phone shown
            if (!f || r.o.date > f.date) farmers[k] = { name: r.o.client, mobile: r.o.mobile, date: r.o.date };
        });
        var fl = Object.keys(farmers).map(function (k) {
            var f = farmers[k];
            return { v: k, t: f.name + (f.mobile ? ' (' + f.mobile + ')' : ''), s: f.name.toLowerCase() };
        }).sort(function (a, b) { return a.s < b.s ? -1 : (a.s > b.s ? 1 : 0); });
        fillSelect('#fFarmer', fl, 'All farmers');
        fillSelect('#fCrop', plain(Object.keys(crops).sort()), 'All crops');
        fillVarieties();
    }
    /** Varieties of the chosen crop (all varieties when no crop is chosen). */
    function fillVarieties() {
        var crop = $('#fCrop').val(), vars = {};
        rows.forEach(function (r) { if (!crop || r.l.crop === crop) vars[r.l.variety] = 1; });
        fillSelect('#fVariety', plain(Object.keys(vars).sort()), 'All varieties');
    }
    function syncS2() { if ($.fn.select2) $(S2).trigger('change.select2'); }

    /* ---------- Booking dates ---------- */
    /** yyyy-mm-dd of today minus n months */
    function monthsAgo(n) {
        var d = new Date(TODAY ? TODAY + 'T00:00:00' : Date.now()), day = d.getDate();
        d.setDate(1); d.setMonth(d.getMonth() - n);
        d.setDate(Math.min(day, new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate()));
        return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
    }
    /** Which Period choice the dates match. */
    function syncPeriod() {
        var f = $('#fFrom').val(), t = $('#fTo').val(), p = 'custom';
        if (!f && !t) p = 'all';
        else if (DEF && f === DEF.from && t === DEF.to) p = '1';
        else if (t === TODAY && f === monthsAgo(3)) p = '3';
        else if (t === TODAY && f === monthsAgo(6)) p = '6';
        else if (t === TODAY && f === monthsAgo(12)) p = '12';
        $('#fPeriod').val(p);
    }
    function rangeText() {
        if (!RANGE.from && !RANGE.to) return 'all booking dates';
        if (DEF && RANGE.from === DEF.from && RANGE.to === DEF.to) return 'booked in the last 1 month (' + dmy(RANGE.from) + ' to ' + dmy(RANGE.to) + ')';
        if (!RANGE.to) return 'booked from ' + dmy(RANGE.from);
        if (!RANGE.from) return 'booked up to ' + dmy(RANGE.to);
        return 'booked ' + dmy(RANGE.from) + ' to ' + dmy(RANGE.to);
    }
    function datesChanged() {
        if ($('#fFrom').val() !== RANGE.from || $('#fTo').val() !== RANGE.to) load();
    }

    /* ---------- Sorting ---------- */
    var COLS = [
        { k: 'sr', t: 'Sr. no.', cls: 'sor-sr' },
        { k: 'date', t: 'Booking date' },
        { k: 'no', t: 'Order no.' },
        { k: 'name', t: 'Farmer name' },
        { k: 'mobile', t: 'Phone number' },
        { k: 'crop', t: 'Crop' },
        { k: 'variety', t: 'Variety' },
        { k: 'q', t: 'Total order', num: 1, tip: 'Plants ordered' },
        { k: 'due', t: 'Expected delivery', tip: 'Expected delivery date' },
        { k: 'a', t: 'Amount', num: 1 },
        { k: 'st', t: 'Status' }
    ];
    function sortVal(r, key) {
        switch (key) {
            case 'date': return r.o.date + ' ' + r.o.time;
            case 'no': return r.o.no;
            case 'name': return r.o.client.toLowerCase();
            case 'mobile': return r.o.mobile;
            case 'crop': return r.l.crop.toLowerCase();
            case 'variety': return r.l.variety.toLowerCase();
            case 'q': return r.l.q;
            case 'due': return r.l.due || '9999';
            case 'a': return r.l.a;
            case 'st': return ST_ORDER.indexOf(r.l.st);
        }
        return '';
    }
    function cmp(x, y) { return x < y ? -1 : (x > y ? 1 : 0); }
    function doSort(list) {
        var k = sort.key, d = sort.dir;
        return list.sort(function (a, b) {
            var c = cmp(sortVal(a, k), sortVal(b, k)) * d;
            if (c) return c;
            // same value: newest booking first, lines of one order in booking order
            return cmp(b.o.date + b.o.time, a.o.date + a.o.time) || cmp(b.o.no, a.o.no) || (a.i - b.i);
        });
    }
    function headHtml() {
        return '<tr>' + COLS.map(function (c) {
            // arrows come from karjee_pages.css (sortable / sort-asc / sort-desc)
            var cls = (c.cls || '') + (c.num ? ' num' : '') + (c.k !== 'sr' ? ' sortable' : '') +
                (c.k === sort.key ? (sort.dir > 0 ? ' sort-asc' : ' sort-desc') : '');
            return '<th class="' + cls + '" data-k="' + c.k + '"' +
                ' title="' + esc((c.tip ? c.tip + '. ' : '') + (c.k !== 'sr' ? 'Click to sort' : '')) + '">' + c.t + '</th>';
        }).join('') + '</tr>';
    }

    /* ---------- Render ---------- */
    function stChip(l) {
        var tip = l.st === 'Part dispatched' && l.dq ? fmt(l.dq) + ' of ' + fmt(l.q) + ' plants dispatched' : '';
        return '<span class="sor-st ' + (ST_CLS[l.st] || 's-draft') + '"' + (tip ? ' title="' + esc(tip) + '"' : '') + '>' + esc(l.st) + '</span>' +
            (tip ? '<span class="sor-sent">' + fmt(l.dq) + ' sent</span>' : '');
    }
    function dueCell(l) {
        if (!l.due) return '<td class="sor-small">-</td>';
        var late = l.due < TODAY && OPEN.indexOf(l.st) >= 0;
        return '<td' + (late ? ' class="sor-late" title="Expected delivery date has passed, plants not fully dispatched"' : '') + '>' + dmy(l.due) + '</td>';
    }
    function totals(list, countCancelled) {
        var T = { q: 0, a: 0, orders: {}, farmers: {} };
        list.forEach(function (r) {
            T.orders[r.o.no] = 1; T.farmers[farmerKey(r.o)] = 1;
            if (!countCancelled && isCancel(r.l)) return;
            T.q += r.l.q; T.a += r.l.a;
        });
        T.nOrders = Object.keys(T.orders).length; T.nFarmers = Object.keys(T.farmers).length;
        return T;
    }
    function render() {
        syncS2();
        // Tiles: every filter except the status, so they don't change when a tile is clicked
        var base = filtered(true), B = totals(base, false), open = { q: 0, n: 0 }, disp = { q: 0, n: 0 }, can = { q: 0, n: 0 };
        base.forEach(function (r) {
            var l = r.l;
            if (OPEN.indexOf(l.st) >= 0) { open.q += Math.max(0, l.q - (l.dq || 0)); open.n++; }
            if (l.st === 'Dispatched') { disp.q += l.q; disp.n++; }
            if (l.st === 'Part dispatched') disp.q += l.dq || 0;
            if (isCancel(l)) { can.q += l.q; can.n++; }
        });
        var lines = function (n) { return fmt(n) + ' line' + (n === 1 ? '' : 's'); };
        $('#tOrders').text(fmt(B.nOrders));
        $('#tFarmers').text(fmt(B.nFarmers) + ' farmer' + (B.nFarmers === 1 ? '' : 's'));
        $('#tPlants').text(fmt(B.q));
        $('#tAmount').text(money(Math.round(B.a)));
        $('#tOpen').text(fmt(open.q));
        $('#tOpenRows').text(lines(open.n));
        $('#tDisp').text(fmt(disp.q));
        $('#tDispRows').text(lines(disp.n) + ' fully sent');
        $('#tCan').text(fmt(can.q));
        $('#tCanRows').text(lines(can.n));
        var st = $('#fStatus').val();
        $('.sor-tiles .proc-tile.clickable').each(function () {
            $(this).toggleClass('active', st !== '' && String($(this).data('status')) === st);
        });

        var list = doSort(filtered(false)), html = [], prev = null;
        $('#sorHead').html(headHtml());
        list.forEach(function (r, n) {
            var o = r.o, l = r.l, first = prev !== o;
            prev = o;
            var cls = (first ? 'sor-ofirst' : 'sor-more') + (isCancel(l) ? ' sor-cancel' : '');
            html.push('<tr class="' + cls + '">' +
                '<td class="sor-sr">' + (n + 1) + '</td>' +
                '<td class="sor-od" title="Booked ' + esc(dmy(o.date) + (o.time ? ' ' + o.time : '')) + '">' + dmy(o.date) + '</td>' +
                '<td class="sor-od"><span class="sor-ono"' + (o.sono ? ' title="Sales order ' + esc(o.sono) + '"' : '') + '>' + esc(o.no) + '</span></td>' +
                '<td class="sor-od"><span class="sor-name" title="' + esc(o.client) + '">' + esc(o.client) + '</span></td>' +
                '<td class="sor-od">' + esc(o.mobile) + '</td>' +
                '<td><span class="sor-crop">' + esc(l.crop) + '</span></td>' +
                '<td><span class="sor-var" title="' + esc(l.variety) + '">' + esc(l.variety) + '</span>' + (l.g ? '<span class="sor-tag g">Grafted</span>' : '') + '</td>' +
                '<td class="num sor-qty">' + fmt(l.q) + '</td>' +
                dueCell(l) +
                '<td class="num sor-amt">' + (l.free ? '<span class="sor-tag free" title="Full discount on this line">free</span> ' : '') + money(l.a) + '</td>' +
                '<td>' + stChip(l) + '</td></tr>');
        });
        if (!html.length) html.push('<tr><td colspan="' + COLS.length + '" class="proc-empty">No orders match these filters.</td></tr>');
        $('#sorBody').html(html.join(''));

        // Footer: cancelled lines are not counted, unless only cancelled lines are shown
        var onlyCan = st === 'Cancelled', S = totals(list, onlyCan), hasCan = !onlyCan && list.some(function (r) { return isCancel(r.l); });
        var many = function (n, word) { return fmt(n) + ' ' + word + (n === 1 ? '' : 's'); };
        $('#sorFoot').html(list.length ? '<tr><td></td><td colspan="6">Total (' + many(list.length, 'line') + ' · ' + many(S.nOrders, 'order') + ')' +
            (hasCan ? ' <span style="font-weight:400">· cancelled lines not counted</span>' : '') + '</td>' +
            '<td class="num">' + fmt(S.q) + '</td><td></td><td class="num">' + money(S.a) + '</td><td></td></tr>' : '');
        var bold = function (n, word) { return '<b>' + fmt(n) + '</b> ' + word + (n === 1 ? '' : 's'); };
        $('#fCount').html(bold(list.length, 'line') + ' &nbsp;·&nbsp; ' + bold(S.nOrders, 'order') + ' &nbsp;·&nbsp; ' +
            bold(S.nFarmers, 'farmer') + ' &nbsp;·&nbsp; <span class="sor-range">' + esc(rangeText()) + '</span>' +
            (window.sorAt ? ' &nbsp;·&nbsp; updated ' + window.sorAt : ''));
    }

    /* ---------- Load / export ---------- */
    var loadNo = 0;
    function load() {
        var my = ++loadNo;
        $('#sorBody').html('<tr><td colspan="' + COLS.length + '" class="proc-empty">Loading&hellip;</td></tr>');
        $('#fCount').text('Loading…');
        $.post(AJAX, { action: 'list', from: $('#fFrom').val() || '', to: $('#fTo').val() || '' }, null, 'json').done(function (res) {
            if (my !== loadNo) return;   // an older request (dates changed again since)
            if (!res || !res.ok) {
                $('#sorBody').html('<tr><td colspan="' + COLS.length + '" class="proc-empty">' + esc((res && res.message) || 'Could not load the report.') + '</td></tr>');
                $('#fCount').text('');
                return;
            }
            rows = [];
            (res.orders || []).forEach(function (o) {
                o.lines.forEach(function (l, i) { rows.push({ o: o, l: l, i: i }); });
            });
            TODAY = res.today || new Date().toISOString().slice(0, 10);
            DEF = res.def || DEF;
            RANGE = { from: res.from || '', to: res.to || '' };
            $('#fFrom').val(RANGE.from);   // show the range the server used
            $('#fTo').val(RANGE.to);
            syncPeriod();
            var n = new Date();
            window.sorAt = ('0' + n.getHours()).slice(-2) + ':' + ('0' + n.getMinutes()).slice(-2);
            fillFilters();
            render();
        }).fail(function (xhr) {
            if (my !== loadNo) return;
            var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not load the report. Please try again.';
            $('#sorBody').html('<tr><td colspan="' + COLS.length + '" class="proc-empty">' + esc(msg) + '</td></tr>');
            $('#fCount').text('');
        });
    }
    function exportCsv() {
        var out = [['Sr. no.', 'Booking date', 'Order no.', 'Sales order no.', 'Farmer name', 'Phone number', 'Crop', 'Variety', 'Plant type',
                    'Total order', 'Expected delivery date', 'Amount', 'Free (full discount)', 'Status', 'Plants dispatched (part dispatch)']];
        doSort(filtered(false)).forEach(function (r, n) {
            var o = r.o, l = r.l;
            out.push([n + 1, dmy(o.date), o.no, o.sono, o.client, o.mobile, l.crop, l.variety, l.g ? 'Grafted' : 'Non-grafted',
                      l.q, dmy(l.due), l.a, l.free ? 'Yes' : '', l.st, l.st === 'Part dispatched' ? l.dq : '']);
        });
        var csv = out.map(function (line) {
            return line.map(function (x) { x = x == null ? '' : String(x); return /[",\n]/.test(x) ? '"' + x.replace(/"/g, '""') + '"' : x; }).join(',');
        }).join('\r\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
        a.download = 'sales_orders_' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
    }

    $(function () {
        var t;
        if ($.fn.select2) $(S2).select2({ width: '100%' });
        $('#fSearch').on('input', function () { clearTimeout(t); t = setTimeout(render, 200); });
        $('#fStatus, #fVariety, #fFarmer').on('change', render);
        $('#fCrop').on('change', function () { fillVarieties(); render(); });
        $('#fFrom, #fTo').on('change', function () { syncPeriod(); datesChanged(); });
        $('#fPeriod').on('change', function () {
            var p = $(this).val();
            if (p === 'custom') { $('#fFrom').trigger('focus'); return; }
            if (p === 'all') { $('#fFrom, #fTo').val(''); }
            else if (p === '1' && DEF) { $('#fFrom').val(DEF.from); $('#fTo').val(DEF.to); }
            else { $('#fFrom').val(monthsAgo(+p)); $('#fTo').val(TODAY); }
            datesChanged();
        });
        $('#btnClear').on('click', function () {
            $('#fSearch').val('');
            $('#fStatus, #fCrop, #fFarmer').val('');
            fillVarieties();
            $('#fVariety').val('');
            // back to the last 1 month
            if (DEF) { $('#fFrom').val(DEF.from); $('#fTo').val(DEF.to); syncPeriod(); }
            if ($('#fFrom').val() !== RANGE.from || $('#fTo').val() !== RANGE.to) load(); else render();
        });
        $('#btnReload').on('click', load);
        $('#btnExport').on('click', exportCsv);
        // Tiles: filter by status (click again to show all)
        $('.sor-tiles').on('click keydown', '.proc-tile.clickable', function (e) {
            if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
            e.preventDefault();
            var st = String($(this).data('status'));
            $('#fStatus').val($('#fStatus').val() === st ? '' : st);
            render();
        });
        $('#sorHead').on('click', 'th.sortable', function () {
            var k = $(this).data('k');
            if (sort.key === k) sort.dir = -sort.dir;
            else { sort.key = k; sort.dir = ['date', 'q', 'a'].indexOf(k) >= 0 ? -1 : 1; }
            render();
        });
        load();
    });
})(jQuery);
