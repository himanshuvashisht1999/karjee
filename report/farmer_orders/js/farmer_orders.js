/* Farmer Orders & Dispatch: per farmer (or per order) plants ordered, dispatched and pending. */
(function ($) {
    'use strict';

    var AJAX = 'ajax/farmer_orders_ajax.php';
    var S2 = '#fCrop, #fVariety, #fDistrict';
    // Order dates: the server sends only orders in this range (last 3 months by default; admins may change it)
    var RANGE = { from: '', to: '' }, DEF = null, ADMIN = false;
    var all = [];            // orders from the server
    var TODAY = '';
    var view = 'farmer';     // 'farmer' | 'order'
    var open = {};           // open detail rows: 'f:<farmer key>' / 'o:<order no>'
    var sort = { farmer: { key: 'p', dir: -1 }, order: { key: 'date', dir: -1 } };

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function fmt(n) { return (Number(n) || 0).toLocaleString('en-IN'); }
    /** yyyy-mm-dd -> dd-mm-yy */
    function dmy(d) { return d ? d.slice(8, 10) + '-' + d.slice(5, 7) + '-' + d.slice(2, 4) : ''; }
    function numCell(n, cls, extra) {
        n = Number(n) || 0;
        return '<td class="num ' + (cls || '') + (n === 0 ? ' zero' : '') + '">' + (n === 0 ? '-' : fmt(n)) + (extra || '') + '</td>';
    }
    /** Share of the ordered plants already dispatched: (ordered - pending) / ordered. Extra plants sent do not count. */
    function pct(o, p) { return o > 0 ? Math.max(0, Math.min(100, Math.floor((o - p) * 100 / o))) : 100; }

    /* ---------- Numbers of one order under the current crop filter ---------- */
    function sumLines(lines) {
        var s = { o: 0, d: 0, l: 0, p: 0, x: 0 };
        lines.forEach(function (l) {
            s.o += l.o; s.d += l.d; s.l += l.l;
            s.p += Math.max(0, l.o - l.d);       // pending per plant line, never below 0
            s.x += Math.max(0, l.d - l.o);       // sent more than ordered
        });
        return s;
    }
    function statusOf(s) { return s.p <= 0 ? 'done' : (s.d > 0 ? 'part' : 'none'); }
    var ST_TEXT = { done: 'Fully dispatched', part: 'Part dispatched', none: 'Not dispatched' };
    function stChip(st) { return '<span class="fo-st ' + st + '">' + ST_TEXT[st] + '</span>'; }
    /** Delivery date: the earliest of plant lines still pending, else the latest one. */
    function dueOf(lines) {
        var pend = '', any = '';
        lines.forEach(function (l) {
            if (!l.due) return;
            if (l.o > l.d && (!pend || l.due < pend)) pend = l.due;
            if (l.due > any) any = l.due;
        });
        return pend || any;
    }
    function dueCell(due, pending) {
        if (!due) return '<td class="fo-small">-</td>';
        var late = pending > 0 && due < TODAY;
        return '<td' + (late ? ' class="fo-late" title="Delivery date has passed, plants still pending"' : '') + '>' + dmy(due) + '</td>';
    }
    function plantText(l) {
        return '<span class="fo-crop">' + esc(l.crop) + '</span> &ndash; ' + esc(l.variety) +
            (l.g ? '<span class="fo-tag g">Grafted</span>' : '') +
            (l.x ? '<span class="fo-tag x" title="This plant was dispatched but is not in the order">not in order</span>' : '');
    }
    function pendCell(p, l) {
        return numCell(p, 'fo-pend', l > 0 ? '<span class="fo-loading" title="On an invoice being loaded now">' + fmt(l) + ' loading</span>' : '');
    }
    function dispCell(d, x) {
        return numCell(d, 'fo-disp', x > 0 ? '<span class="fo-extra" title="Dispatched more than ordered">+' + fmt(x) + ' extra</span>' : '');
    }
    function barCell(o, p) {
        var v = pct(o, p);
        return '<td><span class="fo-bar ' + (v >= 100 ? '' : 'part') + '"><span class="track"><span class="fill" style="width:' + v + '%"></span></span><span class="pct">' + v + '%</span></span></td>';
    }

    /* ---------- Filters ---------- */
    function filtered(ignoreStatus) {
        var q = $.trim($('#fSearch').val()).toLowerCase(),
            crop = $('#fCrop').val(), variety = $('#fVariety').val(), dist = $('#fDistrict').val(),
            st = ignoreStatus ? '' : $('#fStatus').val(), out = [];
        // (order dates are applied by the server)
        all.forEach(function (o) {
            if (dist && o.district !== dist) return;
            if (q && (o.client + ' ' + o.mobile + ' ' + o.no + ' ' + o.district).toLowerCase().indexOf(q) < 0) return;
            var lines = (crop || variety) ? o.lines.filter(function (l) {
                return (!crop || l.crop === crop) && (!variety || l.variety === variety);
            }) : o.lines;
            if (!lines.length) return;
            var s = sumLines(lines), status = statusOf(s);
            if (st === 'pending' && s.p <= 0) return;
            if (st && st !== 'pending' && st !== status) return;
            out.push({ o: o, lines: lines, s: s, st: status, due: dueOf(lines) });
        });
        return out;
    }
    function fillSelect(sel, values, allText) {
        var cur = $(sel).val(), html = '<option value="">' + allText + '</option>';
        values.forEach(function (v) { html += '<option value="' + esc(v) + '">' + esc(v) + '</option>'; });
        $(sel).html(html).val(values.indexOf(cur) >= 0 ? cur : '');
    }
    function fillFilters() {
        var crops = {}, dists = {};
        all.forEach(function (o) {
            if (o.district) dists[o.district] = 1;
            o.lines.forEach(function (l) { crops[l.crop] = 1; });
        });
        fillSelect('#fCrop', Object.keys(crops).sort(), 'All crops');
        fillSelect('#fDistrict', Object.keys(dists).sort(), 'All districts');
        fillVarieties();
    }
    /** Varieties of the chosen crop (all varieties when no crop is chosen). */
    function fillVarieties() {
        var crop = $('#fCrop').val(), vars = {};
        all.forEach(function (o) {
            o.lines.forEach(function (l) { if (!crop || l.crop === crop) vars[l.variety] = 1; });
        });
        fillSelect('#fVariety', Object.keys(vars).sort(), 'All varieties');
    }

    /* ---------- Order dates ---------- */
    /** yyyy-mm-dd of today minus n months */
    function monthsAgo(n) {
        var d = new Date(TODAY ? TODAY + 'T00:00:00' : Date.now()), day = d.getDate();
        d.setDate(1); d.setMonth(d.getMonth() - n);
        d.setDate(Math.min(day, new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate()));
        return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
    }
    /** Which Period choice the dates match (admins only). */
    function syncPeriod() {
        if (!$('#fPeriod').length) return;
        var f = $('#fFrom').val(), t = $('#fTo').val(), p = 'custom';
        if (!f && !t) p = 'all';
        else if (DEF && f === DEF.from && t === DEF.to) p = '3';
        else if (t === TODAY && f === monthsAgo(6)) p = '6';
        else if (t === TODAY && f === monthsAgo(12)) p = '12';
        $('#fPeriod').val(p);
    }
    function rangeText() {
        if (!RANGE.from && !RANGE.to) return 'all order dates';
        if (DEF && RANGE.from === DEF.from && RANGE.to === DEF.to) return 'last 3 months (' + dmy(RANGE.from) + ' to ' + dmy(RANGE.to) + ')';
        if (!RANGE.to) return 'orders from ' + dmy(RANGE.from);
        if (!RANGE.from) return 'orders up to ' + dmy(RANGE.to);
        return 'orders ' + dmy(RANGE.from) + ' to ' + dmy(RANGE.to);
    }
    /** Dates changed (admin): load the orders of the new range. */
    function datesChanged() {
        if ($('#fFrom').val() !== RANGE.from || $('#fTo').val() !== RANGE.to) load();
    }
    function syncS2() { if ($.fn.select2) $(S2).trigger('change.select2'); }

    /* ---------- Farmers ---------- */
    function farmerKey(o) { return o.cid || ('name:' + o.client.toLowerCase()); }
    function farmers(rows) {
        var map = {}, list = [];
        rows.forEach(function (r) {
            var k = farmerKey(r.o), f = map[k];
            if (!f) {
                f = map[k] = { key: k, name: r.o.client, mobile: r.o.mobile, district: r.o.district, state: r.o.state,
                               orders: [], o: 0, d: 0, l: 0, p: 0, x: 0, last: '' };
                list.push(f);
            }
            f.orders.push(r);
            f.o += r.s.o; f.d += r.s.d; f.l += r.s.l; f.p += r.s.p; f.x += r.s.x;
            if (r.o.date >= (f.lastDate || '')) {   // newest order gives the name / mobile / district shown
                f.lastDate = r.o.date; f.name = r.o.client || f.name; f.mobile = r.o.mobile || f.mobile; f.district = r.o.district || f.district;
            }
            if (r.o.last > f.last) f.last = r.o.last;
        });
        list.forEach(function (f) { f.pct = pct(f.o, f.p); f.n = f.orders.length; });
        return list;
    }

    /* ---------- Sorting ---------- */
    var COLS = {
        farmer: [
            { k: 'sr', t: 'Sr.', cls: 'fo-sr' },
            { k: 'name', t: 'Farmer' },
            { k: 'mobile', t: 'Mobile' },
            { k: 'district', t: 'District' },
            { k: 'n', t: 'Orders', num: 1 },
            { k: 'o', t: 'Ordered', num: 1, tip: 'Plants ordered' },
            { k: 'd', t: 'Dispatched', num: 1, tip: 'Plants dispatched' },
            { k: 'p', t: 'Pending', num: 1, tip: 'Plants still to dispatch' },
            { k: 'pct', t: 'Dispatched %' },
            { k: 'last', t: 'Last dispatch' }
        ],
        order: [
            { k: 'sr', t: 'Sr.', cls: 'fo-sr' },
            { k: 'no', t: 'Order no.' },
            { k: 'date', t: 'Order date' },
            { k: 'name', t: 'Farmer' },
            { k: 'mobile', t: 'Mobile' },
            { k: 'district', t: 'District' },
            { k: 'plants', t: 'Plants' },
            { k: 'due', t: 'Delivery date', tip: 'Earliest delivery date of the plants still pending' },
            { k: 'o', t: 'Ordered', num: 1, tip: 'Plants ordered' },
            { k: 'd', t: 'Dispatched', num: 1, tip: 'Plants dispatched' },
            { k: 'p', t: 'Pending', num: 1, tip: 'Plants still to dispatch' },
            { k: 'st', t: 'Status' },
            { k: 'last', t: 'Last dispatch' }
        ]
    };
    function sortVal(item, key) {
        if (view === 'farmer') return item[key];
        var r = item;
        switch (key) {
            case 'no': return r.o.no;
            case 'date': return r.o.date;
            case 'name': return r.o.client.toLowerCase();
            case 'mobile': return r.o.mobile;
            case 'district': return r.o.district;
            case 'plants': return r.lines.length ? r.lines[0].crop + ' ' + r.lines[0].variety : '';
            case 'due': return r.due || '9999';
            case 'st': return { none: 0, part: 1, done: 2 }[r.st];
            case 'last': return r.o.last;
            default: return r.s[key];
        }
    }
    function doSort(list) {
        var s = sort[view];
        list.sort(function (a, b) {
            var x = sortVal(a, s.key), y = sortVal(b, s.key);
            if (typeof x === 'string' || typeof y === 'string') {
                x = String(x == null ? '' : x).toLowerCase(); y = String(y == null ? '' : y).toLowerCase();
            }
            if (x < y) return -1 * s.dir;
            if (x > y) return 1 * s.dir;
            // tie: more pending first, then name
            var pa = view === 'farmer' ? a.p : a.s.p, pb = view === 'farmer' ? b.p : b.s.p;
            if (pa !== pb) return pb - pa;
            var na = view === 'farmer' ? a.name : a.o.client, nb = view === 'farmer' ? b.name : b.o.client;
            return na < nb ? -1 : (na > nb ? 1 : 0);
        });
        return list;
    }
    function headHtml() {
        var s = sort[view];
        return '<tr>' + COLS[view].map(function (c) {
            // arrows come from procurement.css (sortable / sort-asc / sort-desc)
            var cls = (c.cls || '') + (c.num ? ' num' : '') + (c.k !== 'sr' ? ' sortable' : '') +
                (c.k === s.key ? (s.dir > 0 ? ' sort-asc' : ' sort-desc') : '');
            return '<th class="' + cls + '" data-k="' + c.k + '"' +
                ' title="' + esc((c.tip ? c.tip + '. ' : '') + (c.k !== 'sr' ? 'Click to sort' : '')) + '">' + c.t + '</th>';
        }).join('') + '</tr>';
    }

    /* ---------- Detail tables ---------- */
    /** Plant lines of one order (rows of the sub-table); withOrder = first columns show the order no. and date. */
    function orderLinesHtml(r, withOrder) {
        var html = [];
        r.lines.forEach(function (l, i) {
            var p = Math.max(0, l.o - l.d), x = Math.max(0, l.d - l.o);
            var first = i === 0;
            html.push('<tr' + (withOrder && first ? ' class="fo-ofirst"' : '') + '>' +
                (withOrder ? (first
                    ? '<td class="fo-ono">' + esc(r.o.no) + (r.o.ap ? '<span class="fo-tag ap" title="Order waiting for approval">approval pending</span>' : '') + '</td><td>' + dmy(r.o.date) + '</td>'
                    : '<td></td><td></td>') : '') +
                '<td>' + plantText(l) + '</td>' + dueCell(l.due, p) +
                numCell(l.o) + dispCell(l.d, x) + pendCell(p, l.l) +
                '<td>' + stChip(statusOf({ p: p, d: l.d })) + '</td></tr>');
        });
        if (withOrder && r.lines.length > 1) {
            html.push('<tr class="fo-osum"><td></td><td></td><td>Order total (' + r.lines.length + ' plants)</td><td></td>' +
                numCell(r.s.o) + dispCell(r.s.d, r.s.x) + pendCell(r.s.p, r.s.l) + '<td>' + stChip(r.st) + '</td></tr>');
        }
        return html.join('');
    }
    function farmerDetail(f, cols) {
        var orders = f.orders.slice().sort(function (a, b) { return a.o.date < b.o.date ? 1 : (a.o.date > b.o.date ? -1 : 0); });
        var rows = orders.map(function (r) { return orderLinesHtml(r, true); }).join('');
        return '<tr class="fo-detail"><td colspan="' + cols + '"><table class="fo-sub"><thead><tr>' +
            '<th>Order no.</th><th>Order date</th><th>Plant</th><th>Delivery date</th><th class="num">Ordered</th><th class="num">Dispatched</th><th class="num">Pending</th><th>Status</th>' +
            '</tr></thead><tbody>' + rows + '</tbody></table></td></tr>';
    }
    function orderDetail(r, cols) {
        return '<tr class="fo-detail"><td colspan="' + cols + '"><table class="fo-sub"><thead><tr>' +
            '<th>Plant</th><th>Delivery date</th><th class="num">Ordered</th><th class="num">Dispatched</th><th class="num">Pending</th><th>Status</th>' +
            '</tr></thead><tbody>' + orderLinesHtml(r, false) + '</tbody></table>' +
            (r.o.last ? '<div class="fo-small" style="margin-top:4px">Last dispatch: ' + dmy(r.o.last) + (r.o.state ? ' &nbsp;·&nbsp; ' + esc(r.o.state) : '') + '</div>' : '') +
            '</td></tr>';
    }
    function plantsSummary(lines) {
        if (lines.length === 1) return plantText(lines[0]);
        var crops = [];
        lines.forEach(function (l) { if (crops.indexOf(l.crop) < 0) crops.push(l.crop); });
        return '<span class="fo-crop">' + esc(crops.join(', ')) + '</span> <span class="fo-small">(' + lines.length + ' plants)</span>';
    }

    /* ---------- Render ---------- */
    function render() {
        syncS2();
        // Tiles: every filter except the dispatch status, so they don't change when a tile is clicked
        var base = filtered(true), T = { o: 0, d: 0, l: 0, p: 0 }, fk = {}, pendOrders = 0;
        base.forEach(function (r) {
            T.o += r.s.o; T.d += r.s.d; T.l += r.s.l; T.p += r.s.p; fk[farmerKey(r.o)] = 1;
            if (r.s.p > 0) pendOrders++;
        });
        $('#tFarmers').text(fmt(Object.keys(fk).length));
        $('#tOrders').text(fmt(base.length) + ' order' + (base.length === 1 ? '' : 's'));
        $('#tOrdered').text(fmt(T.o));
        $('#tDisp').text(fmt(T.d));
        $('#tDispPct').text(pct(T.o, T.p) + '% of ordered');
        $('#tPend').text(fmt(T.p));
        $('#tPendOrders').text(fmt(pendOrders) + ' order' + (pendOrders === 1 ? '' : 's') + (T.l > 0 ? ' · ' + fmt(T.l) + ' loading' : ''));
        var st = $('#fStatus').val();
        $('.fo-tiles .proc-tile.clickable').each(function () {
            $(this).toggleClass('active', st !== '' && String($(this).data('status')) === st);
        });

        var rows = filtered(false), cols = COLS[view].length, html = [], S = { o: 0, d: 0, l: 0, p: 0, x: 0 };
        rows.forEach(function (r) { S.o += r.s.o; S.d += r.s.d; S.l += r.s.l; S.p += r.s.p; S.x += r.s.x; });
        $('#foHead').html(headHtml());

        if (view === 'farmer') {
            var list = doSort(farmers(rows));
            list.forEach(function (f, i) {
                var key = 'f:' + f.key, isOpen = !!open[key];
                html.push('<tr class="fo-row' + (isOpen ? ' open' : '') + '" data-key="' + esc(key) + '" title="Click to see the orders">' +
                    '<td class="fo-sr">' + (i + 1) + '</td>' +
                    '<td><span class="fo-caret"><i class="fa fa-caret-right"></i></span><span class="fo-name" title="' + esc(f.name) + '">' + esc(f.name) + '</span></td>' +
                    '<td>' + esc(f.mobile) + '</td><td><span class="fo-dist" title="' + esc(f.district) + '">' + esc(f.district) + '</span></td>' +
                    numCell(f.n) + numCell(f.o) + dispCell(f.d, f.x) + pendCell(f.p, f.l) + barCell(f.o, f.p) +
                    '<td>' + (f.last ? dmy(f.last) : '<span class="fo-small">-</span>') + '</td></tr>');
                if (isOpen) html.push(farmerDetail(f, cols));
            });
            $('#fCount').html('<b>' + fmt(list.length) + '</b> farmers &nbsp;·&nbsp; <b>' + fmt(rows.length) + '</b> orders &nbsp;·&nbsp; <span class="fo-range">' + esc(rangeText()) + '</span>' + (window.foAt ? ' &nbsp;·&nbsp; updated ' + window.foAt : ''));
            $('#foFoot').html(list.length ? '<tr><td></td><td colspan="3">Total (' + fmt(list.length) + ' farmers)</td>' +
                '<td class="num">' + fmt(rows.length) + '</td><td class="num">' + fmt(S.o) + '</td><td class="num">' + fmt(S.d) +
                '</td><td class="num">' + fmt(S.p) + '</td><td>' + pct(S.o, S.p) + '%</td><td></td></tr>' : '');
        } else {
            doSort(rows);
            rows.forEach(function (r, i) {
                var key = 'o:' + r.o.no, isOpen = !!open[key];
                html.push('<tr class="fo-row' + (isOpen ? ' open' : '') + '" data-key="' + esc(key) + '" title="Click to see the plants">' +
                    '<td class="fo-sr">' + (i + 1) + '</td>' +
                    '<td><span class="fo-caret"><i class="fa fa-caret-right"></i></span><b>' + esc(r.o.no) + '</b>' +
                    (r.o.ap ? '<span class="fo-tag ap" title="Order waiting for approval">approval pending</span>' : '') + '</td>' +
                    '<td>' + dmy(r.o.date) + '</td>' +
                    '<td><span class="fo-name" title="' + esc(r.o.client) + '">' + esc(r.o.client) + '</span></td><td>' + esc(r.o.mobile) + '</td>' +
                    '<td><span class="fo-dist" title="' + esc(r.o.district) + '">' + esc(r.o.district) + '</span></td>' +
                    '<td>' + plantsSummary(r.lines) + '</td>' + dueCell(r.due, r.s.p) +
                    numCell(r.s.o) + dispCell(r.s.d, r.s.x) + pendCell(r.s.p, r.s.l) +
                    '<td>' + stChip(r.st) + '</td><td>' + (r.o.last ? dmy(r.o.last) : '<span class="fo-small">-</span>') + '</td></tr>');
                if (isOpen) html.push(orderDetail(r, cols));
            });
            var nf = {};
            rows.forEach(function (r) { nf[farmerKey(r.o)] = 1; });
            $('#fCount').html('<b>' + fmt(rows.length) + '</b> orders &nbsp;·&nbsp; <b>' + fmt(Object.keys(nf).length) + '</b> farmers &nbsp;·&nbsp; <span class="fo-range">' + esc(rangeText()) + '</span>' + (window.foAt ? ' &nbsp;·&nbsp; updated ' + window.foAt : ''));
            $('#foFoot').html(rows.length ? '<tr><td></td><td colspan="7">Total (' + fmt(rows.length) + ' orders)</td>' +
                '<td class="num">' + fmt(S.o) + '</td><td class="num">' + fmt(S.d) + '</td><td class="num">' + fmt(S.p) + '</td><td colspan="2"></td></tr>' : '');
        }
        if (!html.length) html.push('<tr><td colspan="' + cols + '" class="proc-empty">No orders match these filters.</td></tr>');
        $('#foBody').html(html.join(''));
    }

    /* ---------- Load / export ---------- */
    var loadNo = 0;
    function load() {
        var my = ++loadNo;
        $('#foBody').html('<tr><td colspan="' + COLS[view].length + '" class="proc-empty">Loading&hellip;</td></tr>');
        $('#fCount').text('Loading…');
        // Order dates: the server keeps non-admins on the last 3 months whatever is sent
        $.post(AJAX, { action: 'list', from: $('#fFrom').val() || '', to: $('#fTo').val() || '' }, null, 'json').done(function (res) {
            if (my !== loadNo) return;   // an older request (dates changed again since)
            if (!res || !res.ok) {
                $('#foBody').html('<tr><td colspan="' + COLS[view].length + '" class="proc-empty">' + esc((res && res.message) || 'Could not load the report.') + '</td></tr>');
                $('#fCount').text('');
                return;
            }
            all = res.orders || [];
            TODAY = res.today || new Date().toISOString().slice(0, 10);
            ADMIN = !!res.admin;
            DEF = res.def || DEF;
            RANGE = { from: res.from || '', to: res.to || '' };
            $('#fFrom').val(RANGE.from);   // show the range the server used
            $('#fTo').val(RANGE.to);
            syncPeriod();
            var n = new Date();
            window.foAt = ('0' + n.getHours()).slice(-2) + ':' + ('0' + n.getMinutes()).slice(-2);
            fillFilters();
            render();
        }).fail(function (xhr) {
            if (my !== loadNo) return;
            var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not load the report. Please try again.';
            $('#foBody').html('<tr><td colspan="' + COLS[view].length + '" class="proc-empty">' + esc(msg) + '</td></tr>');
            $('#fCount').text('');
        });
    }
    function exportCsv() {
        var out = [['Farmer', 'Mobile', 'District', 'State', 'Order no.', 'Order date', 'Crop', 'Variety', 'Plant type',
                    'Delivery date', 'Ordered', 'Dispatched', 'Pending', 'Loading now', 'Extra sent', 'Status', 'Last dispatch']];
        var rows = filtered(false);
        rows.sort(function (a, b) {
            var x = a.o.client.toLowerCase(), y = b.o.client.toLowerCase();
            return x < y ? -1 : (x > y ? 1 : (a.o.date < b.o.date ? -1 : (a.o.date > b.o.date ? 1 : 0)));
        });
        rows.forEach(function (r) {
            r.lines.forEach(function (l) {
                var p = Math.max(0, l.o - l.d);
                out.push([r.o.client, r.o.mobile, r.o.district, r.o.state, r.o.no, dmy(r.o.date), l.crop, l.variety + (l.x ? ' (not in order)' : ''),
                          l.g ? 'Grafted' : 'Non-grafted', dmy(l.due), l.o, l.d, p, l.l, Math.max(0, l.d - l.o),
                          ST_TEXT[statusOf({ p: p, d: l.d })], dmy(r.o.last)]);
            });
        });
        var csv = out.map(function (l) {
            return l.map(function (x) { x = x == null ? '' : String(x); return /[",\n]/.test(x) ? '"' + x.replace(/"/g, '""') + '"' : x; }).join(',');
        }).join('\r\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
        a.download = 'farmer_orders_dispatch_' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
    }

    $(function () {
        var t;
        if ($.fn.select2) $(S2).select2({ width: '100%' });
        $('#fSearch').on('input', function () { clearTimeout(t); t = setTimeout(render, 200); });
        $('#fStatus, #fVariety, #fDistrict').on('change', render);
        $('#fCrop').on('change', function () { fillVarieties(); render(); });
        // Order dates (admins only; the inputs are disabled for everyone else)
        $('#fFrom, #fTo').on('change', function () { syncPeriod(); datesChanged(); });
        $('#fPeriod').on('change', function () {
            var p = $(this).val();
            if (p === 'custom') { $('#fFrom').trigger('focus'); return; }
            if (p === 'all') { $('#fFrom, #fTo').val(''); }
            else if (p === '3' && DEF) { $('#fFrom').val(DEF.from); $('#fTo').val(DEF.to); }
            else { $('#fFrom').val(monthsAgo(+p)); $('#fTo').val(TODAY); }
            datesChanged();
        });
        $('#btnClear').on('click', function () {
            $('#fSearch').val('');
            $('#fStatus, #fCrop, #fDistrict').val('');
            fillVarieties();
            $('#fVariety').val('');
            open = {};
            // back to the last 3 months
            if (DEF) { $('#fFrom').val(DEF.from); $('#fTo').val(DEF.to); syncPeriod(); }
            if ($('#fFrom').val() !== RANGE.from || $('#fTo').val() !== RANGE.to) load(); else render();
        });
        $('#btnReload').on('click', load);
        $('#btnExport').on('click', exportCsv);
        // Tiles: filter by dispatch status (click again to show all)
        $('.fo-tiles').on('click keydown', '.proc-tile.clickable', function (e) {
            if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
            e.preventDefault();
            var st = String($(this).data('status'));
            $('#fStatus').val($('#fStatus').val() === st ? '' : st);
            render();
        });
        $('.fo-view-btn').on('click', function () {
            view = $(this).data('view');
            $('.fo-view-btn').removeClass('active').attr('aria-pressed', 'false');
            $(this).addClass('active').attr('aria-pressed', 'true');
            render();
        });
        $('#foHead').on('click', 'th.sortable', function () {
            var k = $(this).data('k'), s = sort[view];
            if (s.key === k) s.dir = -s.dir;
            else { s.key = k; s.dir = ['o', 'd', 'p', 'n', 'pct', 'date', 'last'].indexOf(k) >= 0 ? -1 : 1; }
            render();
        });
        $('#foBody').on('click', 'tr.fo-row', function () {
            var k = String($(this).data('key'));
            if (open[k]) delete open[k]; else open[k] = true;
            render();
        });
        load();
    });
})(jQuery);
