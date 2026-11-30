/* Report > Open Stock (Full): free stock from production order to polyhouse, crop wise (ready date, variety, location, stage, trays, plants). */
(function ($) {
    'use strict';

    var AJAX = 'ajax/open_stock_full_ajax.php';
    var all = [];

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function fmt(n) { return (Number(n) || 0).toLocaleString('en-IN'); }
    function numCell(n, cls) {
        n = Number(n) || 0;
        return '<td class="num ' + (cls || '') + (n === 0 ? ' zero' : '') + '">' + (n === 0 ? '-' : fmt(n)) + '</td>';
    }
    /** Open for sale cell; when farmers booked more than the plants we have, show how many are short. */
    function openCell(open) {
        if (open < 0) return '<td class="num osr-open"><span class="osr-short">Short ' + fmt(-open) + '</span></td>';
        return numCell(open, 'osr-open');
    }

    /** Open for sale = Total plants - Farmer orders (not yet dispatched). */
    function openOf(s) { return s.total - s.orders; }
    function cells(s) {
        return numCell(s.total, 'osr-total') + numCell(s.orders) + openCell(openOf(s));
    }
    var STAGES = ['plan', 'sowing', 'germ', 'poly'];
    var STAGE_NAME = { plan: 'Not sown', sowing: 'Sowing', germ: 'Germination', poly: 'Polyhouse' };
    function blank() { return { total: 0, orders: 0, plan: 0, sowing: 0, germ: 0, poly: 0 }; }
    function addTo(t, l) {
        t.total += l.total; t.orders += l.orders;
        if (l.stage) t[l.stage] += l.total;                                   // a raw entry (one stage)
        else STAGES.forEach(function (k) { t[k] += l[k] || 0; });            // a sum of entries
    }

    /* ---- Periods of the expected delivery date (3 a month), used by the Expected delivery filter ---- */
    var MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    function ymd(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
    function nice(d) { return d.getDate() + ' ' + MON[d.getMonth()] + ' ' + String(d.getFullYear()).slice(2); }
    var TODAY = ymd(new Date());
    /**
     * Period of an expected delivery date. A month has 3 periods: 5-15, 16-25, 26-4 (of next month).
     * Dates before today are "Ready now"; batches without a date go last.
     */
    function periodOf(date) {
        if (!date) return { key: '9999-99-99', label: 'Date not set', cls: 'none' };
        if (date < TODAY) return { key: '0000-00-00', label: 'Ready now (date passed)', cls: 'ready' };
        var p = date.split('-'), y = +p[0], m = +p[1] - 1, d = +p[2], from, to;
        if (d >= 5 && d <= 15) { from = new Date(y, m, 5); to = new Date(y, m, 15); }
        else if (d >= 16 && d <= 25) { from = new Date(y, m, 16); to = new Date(y, m, 25); }
        else if (d >= 26) { from = new Date(y, m, 26); to = new Date(y, m + 1, 4); }
        else { from = new Date(y, m - 1, 26); to = new Date(y, m, 4); }
        return { key: ymd(from), label: nice(from) + ' – ' + nice(to), cls: '' };
    }

    /**
     * Expected delivery filter (a client says "I want these plants in February").
     * Value: '' all, 'ready' = date passed, 'none' = no date, 'M:2027-02' = a month (its 3 periods),
     * 'P:2027-02-05' = one period (start date). A 26th-4th period belongs to the month it starts in.
     */
    function deliveryOk(date) {
        var f = $('#fDel').val();
        if (!f) return true;
        var p = periodOf(date);
        if (f === 'ready') return p.key === '0000-00-00';
        if (f === 'none') return p.key === '9999-99-99';
        if (f.indexOf('M:') === 0) return p.key.slice(0, 7) === f.slice(2) && p.key !== '0000-00-00';
        if (f.indexOf('P:') === 0) return p.key === f.slice(2);
        return true;
    }
    function fillDelivery() {
        var cur = $('#fDel').val(), months = {}, hasReady = false, hasNone = false;
        all.forEach(function (r) {
            var p = periodOf(r.date);
            if (p.key === '0000-00-00') hasReady = true;
            else if (p.key === '9999-99-99') hasNone = true;
            else { var m = p.key.slice(0, 7); (months[m] = months[m] || {})[p.key] = p.label; }
        });
        var html = '<option value="">All dates</option>' + (hasReady ? '<option value="ready">Ready now (date passed)</option>' : '');
        Object.keys(months).sort().forEach(function (m) {
            var name = MON[+m.slice(5, 7) - 1] + ' ' + m.slice(0, 4);
            html += '<optgroup label="' + name + '"><option value="M:' + m + '">Whole ' + name + '</option>' +
                Object.keys(months[m]).sort().map(function (k) { return '<option value="P:' + k + '">' + esc(months[m][k]) + '</option>'; }).join('') +
                '</optgroup>';
        });
        if (hasNone) html += '<option value="none">Date not set</option>';
        $('#fDel').html(html).val(cur);
        if ($('#fDel').val() === null) $('#fDel').val('');
    }

    /** Sticky table header: sit just below the app's fixed top bar, in whatever box scrolls the page. */
    function setStickyTop() {
        var el = document.getElementById('osrPage'), sc = null, e = el && el.parentElement;
        while (e && e !== document.body && e !== document.documentElement) {
            if (/(auto|scroll)/.test(getComputedStyle(e).overflowY) && e.scrollHeight > e.clientHeight) { sc = e; break; }
            e = e.parentElement;
        }
        var bar = 0;
        document.querySelectorAll('nav, header, .navbar, .main-header, .topbar').forEach(function (n) {
            var cs = getComputedStyle(n), r = n.getBoundingClientRect();
            if ((cs.position === 'fixed' || cs.position === 'sticky') && r.top <= 0 && r.height < 200 && r.width > innerWidth / 2) bar = Math.max(bar, r.bottom);
        });
        var top = sc ? Math.max(0, bar - sc.getBoundingClientRect().top) : bar;
        if (el) el.style.setProperty('--osr-top', Math.round(top) + 'px');
    }

    function filterOk(r) {
        var type = $('#fType').val(), crop = $('#fCrop').val(), variety = $('#fVariety').val();
        if (type && r.type !== type) return false;
        if (crop && r.crop !== crop) return false;
        if (variety && r.variety !== variety) return false;
        if (!deliveryOk(r.date)) return false;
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

    function locOrder(a, b) { return (a === 'Location not set') - (b === 'Location not set') || a.localeCompare(b); }
    function fillLocations() {
        var list = {}, cur = $('#fLoc').val();
        all.forEach(function (r) { (r.locs || []).forEach(function (l) { list[l.loc] = true; }); });
        $('#fLoc').html('<option value="">All locations</option>' + Object.keys(list).sort(locOrder).map(function (l) {
            return '<option value="' + esc(l) + '"' + (l === cur ? ' selected' : '') + '>' + esc(l) + '</option>';
        }).join(''));
        if (cur && !list[cur]) $('#fLoc').val('');
    }

    /** One row per crop + variety + plant type, with its numbers per location. */
    function varieties() {
        var by = {}, onlyLoc = $('#fLoc').val();
        all.filter(filterOk).forEach(function (r) {
            // The same variety on two rootstocks is one row
            var key = r.crop + '|' + r.variety + '|' + r.type;
            (r.locs || []).forEach(function (l0) {
                var l = l0;
                if (freeOnly) {
                    // Free stock only: plants on this batch not booked by any farmer order (trays in proportion)
                    var f = Math.max(0, l0.total - l0.orders);
                    l = { loc: l0.loc, stage: l0.stage, size: l0.size, total: f, orders: 0,
                          trays: l0.total > 0 ? Math.round((l0.trays || 0) * f / l0.total) : 0 };
                }
                if (onlyLoc && l.loc !== onlyLoc) return;
                if (l.total + l.orders <= 0) return;
                if (!by[key]) by[key] = { key: key, crop: r.crop, variety: r.variety, type: r.type, product: r.product, sum: blank(), locs: {}, lines: {} };
                var v = by[key];
                if (v.product.indexOf(r.product) < 0) v.product += ' / ' + r.product;
                addTo(v.sum, l);
                if (!v.locs[l.loc]) { v.locs[l.loc] = blank(); v.locs[l.loc].loc = l.loc; }
                addTo(v.locs[l.loc], l);
                // Crop detail lines: ready date + location + tray type (batches with the same date add up)
                // all dates already passed are one "READY" line
                var ld = r.date && r.date < TODAY ? 'READY' : (r.date || '');
                var lk = ld + '|' + l.loc + '|' + (l.size || 0);   // stages of the same date add up
                if (!v.lines[lk]) v.lines[lk] = { date: r.date || '', loc: l.loc, stage: l.stage, size: l.size || 0, trays: 0, total: 0, orders: 0 };
                v.lines[lk].trays += l.trays || 0;
                v.lines[lk].total += l.total;
                v.lines[lk].orders += l.orders;
            });
        });
        return Object.keys(by).map(function (k) {
            var v = by[k];
            v.open = openOf(v.sum);
            v.locList = Object.keys(v.locs).sort(locOrder).map(function (l) { return v.locs[l]; });
            return v;
        }).sort(function (a, b) { return a.crop.localeCompare(b.crop) || b.open - a.open; });
    }

    /* ---- Crop list: one row per crop; its detail is ready date / variety / location / trays ---- */
    var openCrop = {};   // crop => true when its detail is shown
    var viewMode = 'each';   // 'each' = plants ready on each date, 'cum' = total ready by that date
    // Always only free stock: plants not booked by any farmer order (user, 2026-11-29)
    var freeOnly = true;
    function readyText(date) {
        if (!date) return 'Not set';
        if (date < TODAY) return 'READY';
        var p = date.split('-');
        return p[2] + '-' + p[1] + '-' + p[0].slice(2);
    }
    function cropList(vars) {
        var by = {};
        vars.forEach(function (v) {
            var c = by[v.crop] = by[v.crop] || { crop: v.crop, sum: blank(), vars: [], lines: [] };
            addTo(c.sum, v.sum);
            c.vars.push(v);
            Object.keys(v.lines).forEach(function (k) {
                var l = v.lines[k];
                if (l.total <= 0) return;
                c.lines.push($.extend({ variety: v.variety, type: v.type, key: v.key, ready: readyText(l.date) }, l));
            });
        });
        return Object.keys(by).sort().map(function (k) {
            var c = by[k];
            // READY first, then by date; then variety, location
            c.lines.sort(function (a, b) {
                var da = a.ready === 'READY' ? '0' : (a.date || '9'), db = b.ready === 'READY' ? '0' : (b.date || '9');
                return da.localeCompare(db) || a.variety.localeCompare(b.variety) || locOrder(a.loc, b.loc) || b.size - a.size;
            });
            // "Total by date": running total per variety + location, in date order (lines are sorted by date first)
            var run = {};
            c.lines.forEach(function (l) {
                var rk = l.key + '|' + l.loc, x = run[rk] = run[rk] || { trays: 0, total: 0 };
                x.trays += l.trays; x.total += l.total;
                l.runTrays = x.trays; l.runTotal = x.total;
            });
            c.open = openOf(c.sum);
            c.trays = c.lines.reduce(function (a, l) { return a + l.trays; }, 0);
            return c;
        });
    }
    /** Trays / plants of a detail line in the chosen view (each date, or total by date). */
    function lineTrays(l) { return viewMode === 'cum' ? l.runTrays : l.trays; }
    function lineTotal(l) { return viewMode === 'cum' ? l.runTotal : l.total; }
    function cropDetail(c) {
        var rows = c.lines.map(function (l) {
            return '<tr class="osr-dline">' +
                '<td class="' + (l.ready === 'READY' ? 'osr-ready' : '') + '">' + esc(l.ready) + '</td>' +
                '<td class="osr-dvar">' + esc(l.variety) + (l.type === 'Grafted' ? ' <span class="osr-gtag">Grafted</span>' : '') + '</td>' +
                '<td><i class="fa fa-map-marker osr-loc-ic"></i> ' + esc(l.loc) + '</td>' +
                '<td class="num">' + fmt(lineTrays(l)) + '</td><td class="num">' + (l.size ? fmt(l.size) : '-') + '</td>' +
                '<td class="num osr-dtotal">' + fmt(lineTotal(l)) +
                (viewMode === 'cum' && l.runTotal !== l.total ? '<span class="osr-dadd">+' + fmt(l.total) + '</span>' : '') + '</td></tr>';
        }).join('');
        var cum = viewMode === 'cum';
        return '<tr class="osr-detail-row"><td></td><td colspan="4"><div class="osr-detail">' +
            '<div class="osr-detail-h">' + esc(c.crop.toUpperCase()) + (cum ? ' &middot; total by date' : '') + '</div>' +
            '<table class="osr-detail-t"><thead><tr><th>Ready date</th><th>Variety</th><th>Location</th>' +
            '<th class="num">' + (cum ? 'Trays by date' : 'Total trays') + '</th>' +
            '<th class="num">Tray type</th><th class="num">' + (cum ? 'Plants by date' : 'Total plants') + '</th></tr></thead>' +
            '<tbody>' + rows + '</tbody></table></div></td></tr>';
    }

    /* ---- Tray status filter (admins only; the page shows it only to them and the server checks the role) ---- */
    var statusDefault = [];   // standard statuses that exist in the data
    var statusTimer = null;
    function chosenStatuses() { return $('#fStatus').length ? ($('#fStatus').val() || []) : []; }
    function statusChanged() {
        var c = chosenStatuses().slice().sort().join('|');
        return $('#fStatus').length && c !== statusDefault.slice().sort().join('|');
    }
    function initStatusFilter(then) {
        if (!$('#fStatus').length) { then(); return; }
        $.post(AJAX, { action: 'statuses' }, null, 'json').done(function (res) {
            var def = (res && res.default) || [], opts = (res && res.options) || [];
            statusDefault = opts.filter(function (o) { return def.indexOf(o.status) >= 0; }).map(function (o) { return o.status; });
            $('#fStatus').html(opts.map(function (o) {
                var txt = o.status + '  (' + fmt(o.trays) + ' trays, ' + fmt(o.plants) + ' plants)' + (o.risky ? '  ⚠ left / dead / counted elsewhere' : '');
                return '<option value="' + esc(o.status) + '"' + (statusDefault.indexOf(o.status) >= 0 ? ' selected' : '') + '>' + esc(txt) + '</option>';
            }).join(''));
            if ($.fn.select2) {
                $('#fStatus').select2({
                    width: '100%', placeholder: 'Standard statuses', closeOnSelect: false,
                    // the box shows only the status names; the list shows trays, plants and a warning
                    templateSelection: function (o) { return o.id || o.text; }
                });
            }
            then();
        }).fail(function () { then(); });
    }
    /** Filter dropdowns use Select2 (like other reports); keep what they show in step with the real selects. */
    var S2 = '#fType, #fCrop, #fVariety, #fLoc, #fDel';
    function syncS2() { if ($.fn.select2) $(S2).trigger('change.select2'); }

    function render() {
        syncS2();
        var vars = varieties();
        // Page shows plants only (user, 2026-11-29): no farmer orders / open for sale on the list
        var T = blank(), TRAYS = 0, LINES = 0;
        vars.forEach(function (v) { addTo(T, v.sum); });
        var html = [], crops = cropList(vars);
        crops.forEach(function (c) { TRAYS += c.trays; LINES += c.lines.length; });
        $('#tTotal').text(fmt(T.total));
        $('#tTrays').text(fmt(TRAYS));
        $('#tPlan').text(fmt(T.plan)); $('#tSowing').text(fmt(T.sowing)); $('#tGerm').text(fmt(T.germ)); $('#tPoly').text(fmt(T.poly));
        crops.forEach(function (c, i) {
            var isOpen = !!openCrop[c.crop];
            // Click a crop: its detail (ready date, variety, location, trays) opens right under it
            html.push('<tr class="osr-var osr-crop-row' + (isOpen ? ' open' : '') + '" data-crop="' + esc(c.crop) + '" title="Click to see the detail">' +
                '<td class="osr-sr">' + (i + 1) + '</td>' +
                '<td><span class="osr-caret"><i class="fa fa-caret-right"></i></span><span class="osr-crop">' + esc(c.crop) + '</span></td>' +
                '<td>' + c.vars.length + ' variet' + (c.vars.length > 1 ? 'ies' : 'y') + '<span class="osr-sub">' + c.lines.length + ' line' + (c.lines.length > 1 ? 's' : '') + '</span></td>' +
                numCell(c.trays) + numCell(c.sum.total, 'osr-total') + '</tr>');
            if (isOpen) html.push(cropDetail(c));
        });
        if (!html.length) html.push('<tr><td colspan="5" class="proc-empty">No plants match these filters.</td></tr>');
        $('#osrBody').html(html.join(''));
        $('#osrFoot').html(vars.length ? '<tr><td></td><td colspan="2">Total (' + crops.length + ' crops, ' + vars.length + ' varieties)</td><td class="num">' + fmt(TRAYS) +
            '</td><td class="num">' + fmt(T.total) + '</td></tr>' : '');
        $('#fCount').text(crops.length + ' crops  ·  ' + vars.length + ' varieties' + ($('#fDel').val() ? '  ·  expected delivery: ' + $('#fDel option:selected').text().replace(/^Whole /, '') : '') + (statusChanged() ? '  ·  tray statuses changed (' + chosenStatuses().length + ')' : '') + (window.osrAt ? '  ·  updated ' + window.osrAt : ''));
        setStickyTop();
    }

    function load() {
        $('#osrBody').html('<tr><td colspan="5" class="proc-empty"><i class="fa fa-spinner fa-spin"></i> Loading&hellip;</td></tr>');
        $('#osrFoot').html('');
        // Admin's tray statuses (none sent = the server uses the standard ones)
        $.post(AJAX, { action: 'list', statuses: chosenStatuses() }, null, 'json').done(function (res) {
            if (!res || !res.ok) { fail(res && res.message); return; }
            all = res.rows || [];
            window.osrAt = res.at || '';
            fillCrops();
            fillLocations();
            fillDelivery();
            render();
        }).fail(function (xhr) { fail(xhr.responseJSON && xhr.responseJSON.message); });
    }
    function fail(msg) {
        $('#osrBody').html('<tr><td colspan="5" class="proc-empty" style="color:#b91c1c">' + esc(msg || 'Could not load open stock. Please try again.') + '</td></tr>');
        $('#fCount').text('');
    }

    function exportCsv() {
        // Same layout as the crop detail: crop, ready date, variety, location, trays, tray type, plants
        var cum = viewMode === 'cum';
        var lines = [['Crop', 'Ready date', 'Variety', 'Plant type', 'Location', cum ? 'Trays by date' : 'Total trays', 'Tray type', cum ? 'Plants by date' : 'Total plants']];
        cropList(varieties()).forEach(function (c) {
            c.lines.forEach(function (l) {
                lines.push([c.crop, l.ready, l.variety, l.type, l.loc, lineTrays(l), l.size, lineTotal(l)]);
            });
        });
        var csv = lines.map(function (l) {
            return l.map(function (x) { x = x == null ? '' : String(x); return /[",\n]/.test(x) ? '"' + x.replace(/"/g, '""') + '"' : x; }).join(',');
        }).join('\r\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
        a.download = 'open_stock_full_' + (cum ? 'by_date_' : '') + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
    }

    $(function () {
        var t;
        if ($.fn.select2) $(S2).select2({ width: '100%' });
        $('#fSearch').on('input', function () { clearTimeout(t); t = setTimeout(render, 200); });
        $('#fType').on('change', function () { fillCrops(); render(); });
        $('#fCrop').on('change', function () { $('#fVariety').val(''); fillVarieties(); render(); });
        $('#fVariety, #fLoc, #fDel').on('change', render);
        $('#btnClear').on('click', function () {
            $('#fSearch').val(''); $('#fType').val(''); $('#fCrop').val(''); $('#fVariety').val(''); $('#fLoc').val(''); $('#fDel').val('');
            openCrop = {}; fillCrops(); render();
        });
        $('#btnReload').on('click', load);
        $('#btnExport').on('click', exportCsv);
        // View: plants on each date, or total by date (running total per variety + location)
        $('.osr-view-btn').on('click', function () {
            viewMode = $(this).data('view');
            $('.osr-view-btn').removeClass('active').attr('aria-pressed', 'false');
            $(this).addClass('active').attr('aria-pressed', 'true');
            render();
        });
        // Crop row: show / hide its detail
        $('#osrBody').on('click', 'tr.osr-crop-row', function () {
            var c = String($(this).data('crop'));
            if (openCrop[c]) delete openCrop[c]; else openCrop[c] = true;
            render();
        });
        setStickyTop();
        $(window).on('resize', setStickyTop);
        initStatusFilter(load);
        $('#fStatus').on('change', function () { clearTimeout(statusTimer); statusTimer = setTimeout(load, 600); });
        $('#btnStatusDefault').on('click', function () { $('#fStatus').val(statusDefault).trigger('change'); });
    });
})(jQuery);
