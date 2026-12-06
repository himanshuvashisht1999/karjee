/* Grafting Process > Day Completion (day_completion.php): finished (scanned) grafted trays with filters. Scanning is on day_scan.php. */
(function ($) {
    'use strict';

    var data = { rows: [] };

    function rack(x) { return x.bedrackname ? x.bedrackname + (x.shelf_level ? ' · level ' + x.shelf_level : '') : ''; }

    function load() {
        $('#gfBody').html('<tr><td colspan="12" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post({ action: 'done_list', from: $('#fFrom').val(), to: $('#fTo').val() }).done(function (r) {
            data = r.data;
            var ku = $('#fUnit').val() || localStorage.getItem('gfDoneUnit') || '', names = {};
            (data.units || []).forEach(function (u) { names[u.id] = u.name; });
            data.rows.forEach(function (x) { if (x.grafting_unit_id && !names[x.grafting_unit_id]) { names[x.grafting_unit_id] = x.grafting_unit_name; } });
            $('#fUnit').html('<option value="">All grafting units</option>' + Object.keys(names).map(function (id) { return '<option value="' + id + '">' + GF.esc(names[id]) + '</option>'; }).join('')).val(ku);
            if ($('#fUnit').val() === null) { $('#fUnit').val(''); }
            fillRacks();
            render();
            GF.fitTable();
        }).fail(function (m) {
            $('#gfBody').html('<tr><td colspan="12" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    function fillRacks() {
        var keep = $('#fRack').val(), racks = {}, un = $('#fUnit').val();
        data.rows.forEach(function (x) { if (rack(x) && (!un || String(x.grafting_unit_id) === un)) { racks[rack(x)] = true; } });
        $('#fRack').html('<option value="">All racks</option>' + Object.keys(racks).sort().map(function (k) { return '<option>' + GF.esc(k) + '</option>'; }).join('')).val(keep || '');
        if ($('#fRack').val() === null) { $('#fRack').val(''); }
    }

    function render() {
        var q = $('#fSearch').val().trim().toLowerCase(), rk = $('#fRack').val(), un = $('#fUnit').val(), labs = {};
        var rows = data.rows.filter(function (x) {
            if (un && String(x.grafting_unit_id) !== un) { return false; }
            if (rk && rack(x) !== rk) { return false; }
            return !q || (x.labourname + ' ' + x.labourid + ' ' + x.stockorder_no + ' ' + x.barcode).toLowerCase().indexOf(q) >= 0;
        });
        $('#gfBody').html(rows.map(function (x, i) {
            labs[x.labourid] = true;
            return '<tr><td class="num">' + (i + 1) + '</td><td class="text-nowrap">' + GF.d(x.scanned_at.slice(0, 10)) + ' <span class="muted">' + x.scanned_at.slice(11, 16) + '</span></td>' +
                '<td class="mono"><b>' + GF.esc(x.barcode) + '</b></td><td class="mono">' + GF.esc(x.labourid) + '</td><td><b>' + GF.esc(x.labourname || '') + '</b></td>' +
                '<td class="mono">' + GF.esc(x.stockorder_no) + '</td><td class="prod" title="' + GF.esc(x.product_name) + '">' + GF.esc(x.product_name || '') + '</td>' +
                '<td>' + GF.esc(x.grafting_unit_name || '') + '</td><td>' + (rack(x) ? GF.esc(rack(x)) : '<span class="muted">—</span>') + '</td>' +
                '<td>' + GF.d(x.alloc_date) + '</td><td class="num">' + x.tray_no + ' / ' + x.given_trays + '</td>' +
                '<td>' + (+x.is_bonus ? '<span class="gf-badge full">Bonus</span>' : '') + '</td></tr>';
        }).join('') || '<tr><td colspan="12" class="gf-empty">' + (data.rows.length ? 'No tray matches the filters.' :
            'No trays scanned from ' + GF.d(data.from) + ' to ' + GF.d(data.to) + '. Click Scan trays to start.') + '</td></tr>');
        $('#gfCount').text(rows.length + ' trays · ' + Object.keys(labs).length + ' labours · ' + rows.filter(function (x) { return +x.is_bonus; }).length + ' bonus trays');
    }

    $(function () {
        load();
        $('#fFrom, #fTo').on('change', function () { if ($('#fFrom').val() && $('#fTo').val()) { load(); } });
        $('#fSearch').on('input', render);
        $('#fRack').on('change', render);
        $('#fUnit').on('change', function () { localStorage.setItem('gfDoneUnit', $(this).val()); fillRacks(); render(); });
    });
})(jQuery);
