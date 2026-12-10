/* Grafting Process > Labour Allocation (labour_allocation.php): orders with root / scion left; Allocate opens labour_allocate.php. */
(function ($) {
    'use strict';

    var data = { rows: [], date: '' };

    function load() {
        $('#gfBody').html('<tr><td colspan="8" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post({ action: 'labour_list', date: $('#fDate').val() }).done(function (r) {
            data = r.data;
            var keep = $('#fUnit').val() || localStorage.getItem('gfLabourUnit') || '';   // all units of Polyhouse Master, choice kept
            $('#fUnit').html('<option value="">As per demand</option>' + (data.units || []).map(function (u) {
                return '<option value="' + u.id + '">' + GF.esc(u.name) + '</option>';
            }).join(''));
            if ((data.units || []).some(function (u) { return String(u.id) === String(keep); })) { $('#fUnit').val(keep); }
            render();
            GF.fitTable();
        }).fail(function (m) {
            $('#gfBody').html('<tr><td colspan="8" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    function allocUrl(x, page) {
        return (page || 'labour_allocate.php') + '?k=' + $('#gfLabourPage').data('key') + '&order=' + encodeURIComponent(x.stockorder_no) + '&unit=' + (+$('#fUnit').val() || +x.unit_id || 0) +
            '&date=' + encodeURIComponent(data.date) + (/[?&]iframe=true/.test(window.location.search) ? '&iframe=true' : '');
    }

    function sowing(r) { return r ? GF.d(r[0]) + (r[1] && r[1] !== r[0] ? ' to ' + GF.d(r[1]) : '') : '<span class="muted">—</span>'; }

    function num(v) { return v > 0 ? GF.n(v) : '<span class="bad">' + GF.n(v) + '</span>'; }

    function render() {
        var q = $('#fSearch').val().trim().toLowerCase();
        var rows = data.rows.filter(function (x) {
            return !q || (x.stockorder_no + ' ' + x.demand_nos + ' ' + (x.product_name || '') + ' ' + GF.ptext(x)).toLowerCase().indexOf(q) >= 0;
        });
        $('#gfBody').html(rows.map(function (x, i) {
            return '<tr><td class="num">' + (i + 1) + '</td><td class="mono"><b>' + GF.esc(x.stockorder_no) + '</b></td>' +
                '<td class="prod gp-pname" title="' + GF.esc(GF.ptext(x)) + '">' + GF.pname(x) + '</td>' +
                '<td class="text-nowrap">Root ' + sowing(x.sow_root) + '<br>Scion ' + sowing(x.sow_scion) + '</td>' +
                '<td class="num bl gp-tr"><b>' + num(x.root_received - x.allocated) + '</b></td><td class="num bl gp-ts"><b>' + num(x.scion_received - x.allocated) + '</b></td>' +
                '<td class="num">' + (x.day_trays ? GF.n(x.day_trays) : '<span class="muted">—</span>') + '</td>' +
                '<td class="text-nowrap"><a class="btn btn-gf btn-sm" href="' + allocUrl(x) + '">Allocate</a> <a class="btn btn-gf-o btn-sm" href="' + allocUrl(x, 'labour_stickers.php') + '"><i class="fa fa-print"></i> Stickers</a></td></tr>';
        }).join('') || '<tr><td colspan="8" class="gf-empty">' + (data.rows.length ? 'No order found.' : 'No plants received yet.') + '</td></tr>');
    }

    $(function () {
        load();
        $('#fDate').on('change', function () { if ($(this).val()) { load(); } });
        $('#fSearch').on('input', render);
        $('#fUnit').on('change', function () { localStorage.setItem('gfLabourUnit', $(this).val() || ''); render(); });
    });
})(jQuery);
