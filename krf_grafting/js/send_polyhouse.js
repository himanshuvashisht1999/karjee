/* Grafting Process > Send to Polyhouse (send_polyhouse.php, ajax/poly_ajax.php).
 * Scanning + sending is on send_scan.php (Scan trays button).
 * Sends go to a LOCATION; the polyhouse person picks the polyhouse(s) on receive.
 * List of sends: Change location / Cancel while not received. Short trays (polyhouse received less): Back to rack or Mark lost. */
(function ($) {
    'use strict';

    var init = { locations: [], units: [] }, rows = [], chgRow = null;

    function rackText(rack, level) { return rack ? rack + (level !== '' && level != null ? ' · level ' + level : '') : 'No rack'; }
    function dt(v) { return v ? GF.d(v) + ' <span class="muted">' + String(v).slice(11, 16) + '</span>' : ''; }
    function pl(n, w) { return GF.n(n) + ' ' + w + (+n === 1 ? '' : 's'); }   // 1 tray, 2 trays

    function fillLoc($loc, loc) {
        $loc.html('<option value="">Pick location</option>' + init.locations.map(function (l) {
            return '<option value="' + GF.esc(l.id) + '">' + GF.esc(l.name) + '</option>';
        }).join('')).val(loc || '');
        if ($loc.val() === null) { $loc.val(''); }
    }
    // where the trays went: location, plus the polyhouse(s) once received (old sends kept their polyhouse)
    function toText(s, two) {
        var ph = s.received_in || s.to_polyhouse_name || '';
        return two ? '<b>' + GF.esc(s.to_location) + '</b>' + (ph ? '<br><span class="muted">' + GF.esc(ph) + '</span>' : '')
                   : GF.esc(s.to_location + (ph ? ' · ' + ph : ''));
    }

    /* ---------- list of sends ---------- */
    function load() {
        GF.post({ action: 'send_list', from: $('#fFrom').val(), to: $('#fTo').val(), unit: $('#fUnit').val() }).done(function (r) {
            rows = r.data.rows;
            render();
            renderShort(r.data.short);
            GF.fitTable();
        }).fail(function (m) { $('#gfBody').html('<tr><td colspan="12" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>'); });
    }

    var BADGE = { Sent: 'pend', Received: 'full', Short: 'cancel', Closed: 'part', Cancelled: 'none' };

    function render() {
        var st = $('#fStatus').val(), q = $('#fSearch').val().trim().toLowerCase(), tot = 0;
        var list = rows.filter(function (s) {
            if (st && s.status !== st) { return false; }
            return !q || [s.send_no, s.stockorder_no, s.product_name, s.to_location, s.received_in, s.to_polyhouse_name, s.trip_no, s.vehicle_name, s.grafting_unit_name].join(' ').toLowerCase().indexOf(q) >= 0;
        });
        $('#gfBody').html(list.map(function (s, i) {
            tot += s.trays;
            var rec = s.status === 'Sent' || s.status === 'Cancelled' ? '<span class="muted">—</span>' : GF.n(s.received_trays) + (s.short_trays ? ' <span class="bad">(' + s.short_trays + ' less)</span>' : '');
            var act = s.status === 'Sent'
                ? '<button type="button" class="btn btn-sm btn-gf-o spChg" data-id="' + s.id + '"><i class="fa fa-exchange"></i> Change</button> ' +
                  '<button type="button" class="btn btn-sm btn-light border spCancel" data-id="' + s.id + '" title="Cancel: trays stay in the grafting unit"><i class="fa fa-undo"></i> Cancel</button>'
                : (s.status === 'Closed' && s.short_action ? '<span class="muted">' + GF.esc(s.short_trays + ' ' + (s.short_action === 'Lost' ? 'lost' : 'back to rack')) + '</span>' : '');
            return '<tr><td class="num">' + (i + 1) + '</td><td class="mono"><b>' + GF.esc(s.send_no) + '</b></td><td class="text-nowrap">' + dt(s.sent_at) + '</td>' +
                '<td class="mono"><b>' + GF.esc(s.stockorder_no) + '</b></td><td class="prod" title="' + GF.esc(s.product_name) + '">' + GF.esc(s.product_name) + '</td>' +
                '<td>' + GF.esc(s.grafting_unit_name) + '<br><span class="muted">' + GF.esc(rackText(s.bedrackname, s.shelf_level)) + '</span></td>' +
                '<td>' + toText(s, true) + (s.trip_no ? '<br><span class="muted" title="Vehicle trip"><i class="fa fa-truck"></i> ' + GF.esc(s.vehicle_name) + ' · ' + GF.esc(s.trip_no) + ' · Rs ' + GF.esc(s.freight_amount) + '</span>' : '') + '</td>' +
                '<td class="num"><b>' + GF.n(s.trays) + '</b></td><td class="num">' + GF.n(s.plants) + '</td><td class="num">' + rec + '</td>' +
                '<td><span class="gf-badge ' + (BADGE[s.status] || '') + '">' + GF.esc(s.status === 'Sent' ? 'Not received' : s.status) + '</span></td>' +
                '<td class="text-nowrap">' + act + '</td></tr>';
        }).join('') || '<tr><td colspan="12" class="gf-empty">' + (rows.length ? 'Nothing matches.' : 'No trays sent in these days.') + '</td></tr>');
        $('#gfCount').text(pl(list.length, 'send') + ' · ' + pl(tot, 'tray') + ' · ' + GF.d($('#fFrom').val()) + ' to ' + GF.d($('#fTo').val()));
    }

    function renderShort(list) {
        $('#spShort').toggle(list.length > 0);
        $('#spShortBody').html(list.map(function (s) {
            return '<tr><td class="mono"><b>' + GF.esc(s.send_no) + '</b></td><td class="text-nowrap">' + dt(s.sent_at) + '</td><td class="mono">' + GF.esc(s.stockorder_no) + '</td>' +
                '<td>' + GF.esc(s.grafting_unit_name) + ' · ' + GF.esc(rackText(s.bedrackname, s.shelf_level)) + '</td><td>' + toText(s, false) + '</td>' +
                '<td class="num">' + GF.n(s.trays) + '</td><td class="num">' + GF.n(s.received_trays) + '</td><td class="num bad"><b>' + GF.n(s.short_trays) + '</b></td>' +
                '<td class="text-nowrap"><button type="button" class="btn btn-sm btn-gf spShortAct" data-id="' + s.id + '" data-what="back"><i class="fa fa-undo"></i> Back to rack</button> ' +
                '<button type="button" class="btn btn-sm btn-light border spShortAct" data-id="' + s.id + '" data-what="lost"><i class="fa fa-times"></i> Mark lost</button></td></tr>';
        }).join(''));
    }

    $(function () {
        GF.post({ action: 'send_init' }).done(function (r) {
            init = r.data;
            var keep = localStorage.getItem('gfSendUnit') || '';
            $('#fUnit').html('<option value="">All grafting units</option>' + init.units.map(function (u) {
                return '<option value="' + u.id + '">' + GF.esc(u.name) + '</option>';
            }).join('')).val(keep);
            if ($('#fUnit').val() === null) { $('#fUnit').val(''); }
            load();
        }).fail(function (m) { GF.toast(m, false); });
        $('#fUnit').on('change', function () { localStorage.setItem('gfSendUnit', $(this).val()); load(); });
        $('#fFrom, #fTo').on('change', function () { if ($('#fFrom').val() && $('#fTo').val()) { load(); } });
        $('#fStatus').on('change', render);
        $('#fSearch').on('input', render);

        $('#gfBody').on('click', '.spChg', function () {
            chgRow = rows.filter(function (s) { return s.id === +$(this).data('id'); }, this)[0];
            if (!chgRow) { return; }
            $('#chgTitle').text('Change location · ' + chgRow.send_no);
            $('#chgInfo').text(chgRow.trays + ' trays of ' + chgRow.stockorder_no + ' now go to ' + chgRow.to_location + '.');
            fillLoc($('#chgLoc'), chgRow.to_locationid);
            $('#chgMsg').text('');
            $('#chgModal').modal('show');
        });
        $('#chgSave').on('click', function () {
            if (!$('#chgLoc').val()) { $('#chgMsg').text('Please pick the location.'); return; }
            $('#chgSave').prop('disabled', true);
            GF.post({ action: 'send_change', id: chgRow.id, location: $('#chgLoc').val() }).done(function (r) {
                GF.toast(r.message);
                $('#chgModal').modal('hide');
                load();
            }).fail(function (m) { $('#chgMsg').text(m); }).always(function () { $('#chgSave').prop('disabled', false); });
        });
        $('#gfBody').on('click', '.spCancel', function () {
            var s = rows.filter(function (x) { return x.id === +$(this).data('id'); }, this)[0];
            if (!s || !confirm('Cancel ' + s.send_no + '? Its ' + s.trays + ' trays stay in ' + s.grafting_unit_name + ' (' + rackText(s.bedrackname, s.shelf_level) + ').')) { return; }
            GF.post({ action: 'send_cancel', id: s.id }).done(function (r) { GF.toast(r.message); load(); }).fail(function (m) { GF.toast(m, false); });
        });
        $('#spShortBody').on('click', '.spShortAct', function () {
            var id = +$(this).data('id'), what = $(this).data('what');
            var msg = what === 'back' ? 'Put the trays not received back on their rack in the grafting unit?' : 'Mark the trays not received as lost (status Tray Dead)?';
            if (!confirm(msg)) { return; }
            GF.post({ action: 'short_action', id: id, what: what }).done(function (r) { GF.toast(r.message); load(); }).fail(function (m) { GF.toast(m, false); });
        });
    });
})(jQuery);
