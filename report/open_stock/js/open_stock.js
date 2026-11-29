/* Report > Open Stock: per crop, variety and location: total plants, farmer orders, dead, dispatched, open for sale. */
(function ($) {
    'use strict';

    var AJAX = 'ajax/open_stock_ajax.php';
    var all = [];
    var openVar = {};   // productid => true when its batches are shown

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function fmt(n) { return (Number(n) || 0).toLocaleString('en-IN'); }
    function fmtDate(d) {
        if (!d) return '';
        var p = d.split('-');
        if (p.length !== 3) return d;
        return p[2] + ' ' + ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][parseInt(p[1], 10) - 1] + ' ' + p[0].slice(2);
    }
    function numCell(n, cls) {
        n = Number(n) || 0;
        return '<td class="num ' + (cls || '') + (n === 0 ? ' zero' : '') + '">' + (n === 0 ? '-' : fmt(n)) + '</td>';
    }
    /** Open for sale cell; when farmers wait for more than the live plants, show how many are short. */
    function openCell(open) {
        if (open < 0) return '<td class="num osr-open"><span class="osr-short">Short ' + fmt(-open) + '</span></td>';
        return numCell(open, 'osr-open');
    }

    /**
     * The five numbers from live / dead / dispatched / still-waiting plants (each plant in one column):
     *   Total = live + dead + dispatched, Farmer orders = booked and not yet dispatched,
     *   Open for sale = live - farmer orders, so Total = Farmer orders + Dead + Dispatched + Open for sale.
     */
    function five(s) {
        return { total: s.live + s.dead + s.disp, orders: s.wait, dead: s.dead, disp: s.disp, open: s.live - s.wait };
    }
    function cells(s) {
        var f = five(s);
        return numCell(f.total, 'osr-total') + numCell(f.orders) + numCell(f.dead, 'osr-dead') + numCell(f.disp) + openCell(f.open);
    }
    function blank() { return { live: 0, dead: 0, disp: 0, wait: 0 }; }
    function addTo(t, l) { t.live += l.live; t.dead += l.dead; t.disp += l.disp; t.wait += l.wait; }

    // The server already counts "to sow" plants only for the chosen sowing date range
    function sowText() {
        var f = $('#fSowFrom').val(), t = $('#fSowTo').val();
        if (!f && !t) return 'only plants already sown';
        return 'incl. plants to be sown ' + (f ? fmtDate(f) : 'any time') + ' to ' + (t ? fmtDate(t) : 'any time');
    }

    function filterOk(r) {
        var type = $('#fType').val(), crop = $('#fCrop').val(), variety = $('#fVariety').val();
        if (type && r.type !== type) return false;
        if (crop && r.crop !== crop) return false;
        if (variety && r.variety !== variety) return false;
        var q = $.trim($('#fSearch').val()).toLowerCase();
        return !q || (r.crop + ' ' + r.variety + ' ' + r.product + ' ' + r.batch).toLowerCase().indexOf(q) >= 0;
    }

    function fillCrops() {
        var crops = {}, type = $('#fType').val(), cur = $('#fCrop').val();
        all.forEach(function (r) { if (!type || r.type === type) crops[r.crop] = true; });
        $('#fCrop').html('<option value="">All crops</option>' + Object.keys(crops).sort().map(function (c) {
            return '<option value="' + esc(c) + '"' + (c === cur ? ' selected' : '') + '>' + esc(c) + '</option>';
        }).join(''));
        if (cur && !crops[cur]) $('#fCrop').val('');
        fillVarieties();
    }
    function fillVarieties() {
        var crop = $('#fCrop').val(), type = $('#fType').val(), cur = $('#fVariety').val(), list = {};
        all.forEach(function (r) { if ((!crop || r.crop === crop) && (!type || r.type === type)) list[r.variety] = r.crop; });
        $('#fVariety').html('<option value="">All varieties</option>' + Object.keys(list).sort().map(function (v) {
            return '<option value="' + esc(v) + '"' + (v === cur ? ' selected' : '') + '>' + esc(v) + (crop ? '' : ' (' + esc(list[v]) + ')') + '</option>';
        }).join(''));
        if (cur && !list.hasOwnProperty(cur)) $('#fVariety').val('');
    }

    /** Location list for the Location filter (real farm locations first, then "To sow" / "No plants yet"). */
    var LAST = { 'To sow (not sown yet)': 1, 'Orders not sown yet': 2, 'Location not set': 0.5 };
    function locOrder(a, b) { return (LAST[a] || 0) - (LAST[b] || 0) || a.localeCompare(b); }
    function fillLocations() {
        var list = {}, cur = $('#fLoc').val();
        all.forEach(function (r) { (r.locs || []).forEach(function (l) { list[l.loc] = true; }); });
        $('#fLoc').html('<option value="">All locations</option>' + Object.keys(list).sort(locOrder).map(function (l) {
            return '<option value="' + esc(l) + '"' + (l === cur ? ' selected' : '') + '>' + esc(l) + '</option>';
        }).join(''));
        if (cur && !list[cur]) $('#fLoc').val('');
    }

    /** One row per crop + variety + plant type, with its plants and orders per location. */
    function varieties() {
        var by = {}, onlyLoc = $('#fLoc').val();
        all.filter(filterOk).forEach(function (r) {
            // The same variety on two rootstocks is one row
            var key = r.crop + '|' + r.variety + '|' + r.type;
            (r.locs || []).forEach(function (l) {
                if (onlyLoc && l.loc !== onlyLoc) return;
                if (l.live + l.dead + l.disp + l.wait <= 0) return;
                if (!by[key]) by[key] = { productid: key, crop: r.crop, variety: r.variety, type: r.type, product: r.product, sum: blank(), locs: {} };
                var v = by[key];
                if (v.product.indexOf(r.product) < 0) v.product += ' / ' + r.product;
                addTo(v.sum, l);
                if (!v.locs[l.loc]) { v.locs[l.loc] = blank(); v.locs[l.loc].loc = l.loc; }
                addTo(v.locs[l.loc], l);
            });
        });
        return Object.keys(by).map(function (k) {
            var v = by[k];
            v.open = five(v.sum).open;
            v.locList = Object.keys(v.locs).sort(locOrder).map(function (l) { return v.locs[l]; });
            return v;
        }).sort(function (a, b) { return a.crop.localeCompare(b.crop) || b.open - a.open; });
    }

    function render() {
        var vars = varieties();
        var T = blank(), OPEN = 0;
        var SHORT = 0;
        vars.forEach(function (v) { addTo(T, v.sum); if (v.open >= 0) OPEN += v.open; else SHORT -= v.open; });
        var f = five(T);
        $('#tTotal').text(fmt(f.total));
        $('#tOrders').text(fmt(f.orders));
        $('#tDead').text(fmt(f.dead));
        $('#tDisp').text(fmt(f.disp));
        $('#tOpen').text(fmt(OPEN));
        // Varieties where farmers booked more than we have: shown apart so the boxes still add up to Total
        $('#tShort').text(SHORT > 0 ? 'short ' + fmt(SHORT) : '');

        var html = [];
        vars.forEach(function (v, i) {
            var isOpen = !!openVar[v.productid];
            html.push('<tr class="osr-var' + (isOpen ? ' open' : '') + '" data-pid="' + esc(v.productid) + '">' +
                '<td class="osr-sr">' + (i + 1) + '</td>' +
                '<td><span class="osr-crop">' + esc(v.crop) + '</span></td>' +
                '<td title="' + esc(v.product) + '"><span class="osr-caret"><i class="fa fa-caret-right"></i></span>' + esc(v.variety) +
                (v.type === 'Grafted' ? ' <span class="osr-gtag">Grafted</span>' : '') +
                '<span class="osr-sub">' + v.locList.length + ' location' + (v.locList.length > 1 ? 's' : '') + '</span></td>' +
                cells(v.sum) + '</tr>');
            if (isOpen) {
                v.locList.forEach(function (l) {
                    var icon = LAST[l.loc] ? 'fa-calendar' : 'fa-map-marker';
                    html.push('<tr class="osr-batch"><td></td><td></td>' +
                        '<td class="osr-bname"><i class="fa ' + icon + ' osr-loc-ic"></i> ' + esc(l.loc) + '</td>' +
                        cells(l) + '</tr>');
                });
            }
        });
        if (!html.length) html.push('<tr><td colspan="8" class="proc-empty">No plants match these filters.</td></tr>');
        $('#osrBody').html(html.join(''));
        $('#osrFoot').html(vars.length ? '<tr><td></td><td colspan="2">Total (' + vars.length + ' varieties)</td><td class="num">' + fmt(f.total) +
            '</td><td class="num">' + fmt(f.orders) + '</td><td class="num">' + fmt(f.dead) + '</td><td class="num">' + fmt(f.disp) +
            '</td><td class="num">' + fmt(OPEN) + (SHORT > 0 ? '<div class="osr-fshort">short ' + fmt(SHORT) + '</div>' : '') + '</td></tr>' : '');
        $('#fCount').text(vars.length + ' varieties  ·  ' + sowText() + (window.osrAt ? '  ·  updated ' + window.osrAt : ''));
    }

    function load() {
        $('#osrBody').html('<tr><td colspan="8" class="proc-empty"><i class="fa fa-spinner fa-spin"></i> Loading&hellip;</td></tr>');
        $('#osrFoot').html('');
        $('.osr-dates').toggleClass('none', !$('#fSowFrom').val() && !$('#fSowTo').val());
        $.post(AJAX, { action: 'list', sow_from: $('#fSowFrom').val(), sow_to: $('#fSowTo').val() }, null, 'json').done(function (res) {
            if (!res || !res.ok) { fail(res && res.message); return; }
            all = res.rows || [];
            window.osrAt = res.at || '';
            fillCrops();
            fillLocations();
            render();
        }).fail(function (xhr) { fail(xhr.responseJSON && xhr.responseJSON.message); });
    }
    function fail(msg) {
        $('#osrBody').html('<tr><td colspan="8" class="proc-empty" style="color:#b91c1c">' + esc(msg || 'Could not load open stock. Please try again.') + '</td></tr>');
        $('#fCount').text('');
    }

    function exportCsv() {
        var lines = [['Crop', 'Variety', 'Plant type', 'Location', 'Total plants', 'Farmer orders', 'Dead', 'Dispatched', 'Open for sale']];
        varieties().forEach(function (v) {
            v.locList.forEach(function (l) {
                var f = five(l);
                lines.push([v.crop, v.variety, v.type, l.loc, f.total, f.orders, f.dead, f.disp, f.open]);
            });
        });
        var csv = lines.map(function (l) {
            return l.map(function (x) { x = x == null ? '' : String(x); return /[",\n]/.test(x) ? '"' + x.replace(/"/g, '""') + '"' : x; }).join(',');
        }).join('\r\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
        a.download = 'open_stock_' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
    }

    $(function () {
        var t;
        $('#fSearch').on('input', function () { clearTimeout(t); t = setTimeout(render, 200); });
        $('#fType').on('change', function () { fillCrops(); render(); });
        $('#fCrop').on('change', function () { $('#fVariety').val(''); fillVarieties(); render(); });
        $('#fVariety, #fLoc').on('change', render);
        // A new sowing date range needs a fresh calculation from the server
        $('#fSowFrom, #fSowTo').on('change', load);
        $('#btnNoSow').on('click', function () { $('#fSowFrom, #fSowTo').val(''); load(); });
        $('#btnClear').on('click', function () {
            $('#fSearch').val(''); $('#fType').val(''); $('#fCrop').val(''); $('#fVariety').val(''); $('#fLoc').val('');
            $('#fSowFrom').val($('#fSowFrom').data('default')); $('#fSowTo').val($('#fSowTo').data('default'));
            openVar = {}; load();
        });
        $('#btnReload').on('click', load);
        $('#btnExport').on('click', exportCsv);
        $('#osrBody').on('click', 'tr.osr-var', function () {
            var pid = String($(this).data('pid'));
            if (openVar[pid]) delete openVar[pid]; else openVar[pid] = true;
            render();
        });
        load();
    });
})(jQuery);
