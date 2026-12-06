/* Grafting Process > Tray Tracking (tray_tracking.php): grafted trays finished, received and still in the grafting unit.
 * One row per grafting unit + rack / bed + level with trays and plants; click a row = its trays per order with the expected dispatch date.
 * Filters (on this page): rack / bed, level, expected dispatch from / to, search (order, product or tray).
 * The server sends one row per rack + level + order (places) and each tray (trays). */
(function ($) {
    'use strict';

    var data = { places: [], trays: [], units: [] }, req = 0, racks = [], popRack = null;

    function dash(v) { return v === null || v === undefined || v === '' ? '<span class="muted">—</span>' : GF.esc(v); }
    function rackText(rack, level) { return rack ? rack + (level !== '' ? ' · level ' + level : '') : 'No rack'; }
    function dmy(v) { return v ? GF.d(v) : ''; }

    function load() {
        var n = ++req;
        $('#gfBody').html('<tr><td colspan="8" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post({ action: 'tracking', unit: $('#fUnit').val() || localStorage.getItem('gfTrackUnit') || '' }).done(function (r) {
            if (n !== req) { return; }
            data = r.data;
            var keep = $('#fUnit').val() || localStorage.getItem('gfTrackUnit') || '';
            $('#fUnit').html('<option value="">All grafting units</option>' + (data.units || []).map(function (u) {
                return '<option value="' + u.id + '">' + GF.esc(u.name) + '</option>';
            }).join('')).val(keep);
            if ($('#fUnit').val() === null) { $('#fUnit').val(''); }
            fillRacks();
            render();
            GF.fitTable();
        }).fail(function (m) {
            if (n !== req) { return; }
            $('#gfBody').html('<tr><td colspan="8" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    // racks and levels of the grafting unit(s) shown, from the polyhouse master + the ones in use
    function fillRacks() {
        var unit = $('#fUnit').val(), rk = {}, lvs = {}, r0 = $('#fRack').val(), l0 = $('#fLevel').val();
        (data.units || []).forEach(function (u) {
            if (unit && String(u.id) !== unit) { return; }
            (u.racks || []).forEach(function (r) { rk[r.bed] = true; if (r.level !== '') { lvs[r.level] = true; } });
        });
        data.places.forEach(function (p) { rk[p.rack || '-'] = true; if (p.level !== '') { lvs[p.level] = true; } });
        $('#fRack').html('<option value="">All racks</option>' + Object.keys(rk).sort().map(function (r) {
            return '<option value="' + GF.esc(r) + '">' + (r === '-' ? 'No rack' : GF.esc(r)) + '</option>';
        }).join('')).val(rk[r0] ? r0 : '');
        $('#fLevel').html('<option value="">All levels</option>' + Object.keys(lvs).sort().map(function (l) {
            return '<option value="' + GF.esc(l) + '">Level ' + GF.esc(l) + '</option>';
        }).join('')).val(lvs[l0] ? l0 : '');
    }

    // an order row of a rack (p) passes the filters
    function match(p) {
        var rk = $('#fRack').val(), lv = $('#fLevel').val(), from = $('#fFrom').val(), to = $('#fTo').val(), q = $('#fSearch').val().trim().toLowerCase();
        if (rk && (p.rack || '-') !== rk) { return false; }
        if (lv && p.level !== lv) { return false; }
        if ((from || to) && !p.dispatch_date) { return false; }
        if (from && p.dispatch_date < from) { return false; }
        if (to && p.dispatch_date > to) { return false; }
        return !q || (p.stockorder_no + ' ' + p.product_name).toLowerCase().indexOf(q) >= 0 ||
            data.trays.some(function (t) { return t.key === p.key && t.barcode.toLowerCase().indexOf(q) >= 0; });
    }

    function render() {
        // one row per grafting unit + rack + level, from its order rows that pass the filters
        var by = {}, tot = { trays: 0, plants: 0 };
        data.places.forEach(function (p) {
            if (!match(p)) { return; }
            var k = p.grafting_unit_id + '|' + p.rack + '|' + p.level;
            if (!by[k]) {
                by[k] = { grafting_unit_name: p.grafting_unit_name, location: p.location, rack: p.rack, level: p.level, trays: 0, plants: 0, orders: [] };
            }
            by[k].trays += p.trays;
            by[k].plants += p.plants;
            by[k].orders.push(p);
        });
        racks = Object.keys(by).sort().map(function (k) { return by[k]; });
        $('#gfBody').html(racks.map(function (r, i) {
            tot.trays += r.trays;
            tot.plants += r.plants;
            return '<tr class="rp-click" data-i="' + i + '" title="Click to see the orders on this rack"><td class="num">' + (i + 1) + '</td>' +
                '<td>' + GF.esc(r.grafting_unit_name) + '</td><td>' + dash(r.location) + '</td>' +
                '<td><b>' + (r.rack ? GF.esc(r.rack) : '<span class="bad">No rack</span>') + '</b></td><td>' + dash(r.level) + '</td>' +
                '<td class="num"><b>' + GF.n(r.trays) + '</b></td><td class="num">' + GF.n(r.plants) + '</td>' +
                '<td class="text-center"><button type="button" class="btn btn-sm btn-gf-o ttView" title="View orders on this rack"><i class="fa fa-eye"></i> View</button></td></tr>';
        }).join('') || '<tr><td colspan="8" class="gf-empty">' + (data.places.length ? 'Nothing matches the filters.' : 'No finished trays in the grafting unit.') + '</td></tr>');
        $('#gfFoot').html(racks.length > 1 ? '<tr><td></td><td colspan="4"><b>Total</b></td><td class="num">' + GF.n(tot.trays) + '</td><td class="num">' + GF.n(tot.plants) + '</td><td></td></tr>' : '');
        var f = [];
        if ($('#fUnit').val()) { f.push($('#fUnit option:selected').text()); }
        if ($('#fRack').val()) { f.push($('#fRack option:selected').text()); }
        if ($('#fLevel').val()) { f.push($('#fLevel option:selected').text()); }
        if ($('#fFrom').val() || $('#fTo').val()) { f.push('dispatch ' + (dmy($('#fFrom').val()) || '…') + ' to ' + (dmy($('#fTo').val()) || '…')); }
        $('#gfCount').text(GF.n(tot.trays) + ' trays · ' + GF.n(tot.plants) + ' plants on ' + racks.length + (racks.length === 1 ? ' rack' : ' racks') + (f.length ? ' · ' + f.join(' · ') : ''));
    }

    // popup: the trays of one rack per order, with the expected dispatch date
    function openRack(r) {
        popRack = r;
        var today = GF.today(), orders = r.orders.slice().sort(function (a, b) {
            return (a.dispatch_date || '9999') < (b.dispatch_date || '9999') ? -1 : (a.dispatch_date || '9999') > (b.dispatch_date || '9999') ? 1 : a.stockorder_no.localeCompare(b.stockorder_no);
        });
        $('#ttTitle').text(r.grafting_unit_name + ' · ' + rackText(r.rack, r.level));
        $('#ttInfo').text(orders.length + (orders.length === 1 ? ' order · ' : ' orders · ') + GF.n(r.trays) + ' trays · ' + GF.n(r.plants) + ' plants');
        $('#ttBody').html(orders.map(function (o, i) {
            var late = o.dispatch_date && o.dispatch_date < today;
            return '<tr><td class="num">' + (i + 1) + '</td><td class="mono"><b>' + GF.esc(o.stockorder_no) + '</b></td>' +
                '<td class="prod" title="' + GF.esc(o.product_name) + '">' + GF.esc(o.product_name) + '</td>' +
                '<td class="num"><b>' + GF.n(o.trays) + '</b></td><td class="num">' + GF.n(o.plants) + '</td>' +
                '<td class="text-nowrap' + (late ? ' bad' : '') + '"' + (late ? ' title="Dispatch date is past"' : '') + '>' + (o.dispatch_date ? '<b>' + GF.d(o.dispatch_date) + '</b>' : '<span class="muted">—</span>') + '</td></tr>';
        }).join(''));
        $('#ttFoot').html(orders.length > 1 ? '<tr><td></td><td colspan="2"><b>Total</b></td><td class="num">' + GF.n(r.trays) + '</td><td class="num">' + GF.n(r.plants) + '</td><td></td></tr>' : '');
        popRack.sorted = orders;
        $('#ttModal').modal('show');
    }

    $(function () {
        load();
        $('#fUnit').on('change', function () { localStorage.setItem('gfTrackUnit', $(this).val()); load(); });
        $('#fRack, #fLevel, #fFrom, #fTo').on('change', render);
        $('#fSearch').on('input', render);
        $('#btnClear').on('click', function () { $('#fRack, #fLevel, #fFrom, #fTo, #fSearch').val(''); render(); });
        $('#gfBody').on('click', 'tr.rp-click', function () { openRack(racks[+$(this).data('i')]); });
        $('#btnDownload').on('click', function () {
            if (!racks.length) { GF.toast('Nothing to download.', false); return; }
            var out = [['Sr.', 'Grafting unit', 'Location', 'Rack / bed', 'Level', 'Trays', 'Plants']];
            racks.forEach(function (r, i) { out.push([i + 1, r.grafting_unit_name, r.location, r.rack || 'No rack', r.level, r.trays, r.plants]); });
            GF.csv('Grafting tray tracking.csv', out);
        });
        $('#ttDownload').on('click', function () {
            if (!popRack) { return; }
            var out = [['Sr.', 'Grafting unit', 'Rack / bed', 'Level', 'Order no.', 'Product', 'Trays', 'Plants', 'Expected dispatch']];
            popRack.sorted.forEach(function (o, i) {
                out.push([i + 1, popRack.grafting_unit_name, popRack.rack || 'No rack', popRack.level, o.stockorder_no, o.product_name, o.trays, o.plants, dmy(o.dispatch_date)]);
            });
            GF.csv('Grafting trays ' + $('#ttTitle').text() + '.csv', out);
        });
    });
})(jQuery);
