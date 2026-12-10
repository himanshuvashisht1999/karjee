/* Grafting Process > Set Target (target.php): day target per labour per grafting unit + date (table krf_grafting_target_daily). */
(function ($) {
    'use strict';

    var data = { rows: [], units: [], locations: {}, trays: [] }, ready = false;
    var DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    function unitOfLoc(loc) { return data.units.filter(function (u) { return u.locationid === loc; })[0] || null; }
    function trayName(id) { var t = data.trays.filter(function (x) { return +x.id === +id; })[0]; return t ? t.name : ''; }

    function load() {
        $('#gfBody').html('<tr><td colspan="9" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post({ action: 'target_list', from: $('#fFrom').val(), to: $('#fTo').val() }).done(function (r) {
            data = r.data;
            if (!ready) {   // pickers once: units and trays from the masters
                ready = true;
                var keep = localStorage.getItem('gfTargetUnit') || '';
                var opts = data.units.map(function (u) { return '<option value="' + u.id + '">' + GF.esc(u.name) + '</option>'; }).join('');
                $('#tUnit').html('<option value="">Select grafting unit</option>' + opts);
                $('#fUnit').html('<option value="">All grafting units</option>' + opts);
                if (data.units.some(function (u) { return String(u.id) === keep; })) { $('#tUnit').val(keep); }
                $('#tTray').html('<option value="">—</option>' + data.trays.map(function (t) {
                    return '<option value="' + t.id + '" data-cav="' + t.cavity + '">' + GF.esc(t.name) + '</option>';
                }).join(''));
                if (data.trays.length) { $('#tTray').val(String(data.trays[0].id)).trigger('change'); }
            }
            render();
        }).fail(function (m) { $('#gfBody').html('<tr><td colspan="9" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>'); });
    }

    function render() {
        var fu = $('#fUnit').val(), loc = '';
        if (fu) { loc = (data.units.filter(function (u) { return String(u.id) === fu; })[0] || {}).locationid || '-'; }
        var rows = data.rows.filter(function (x) { return !loc || x.locationid === loc; });
        $('#gfBody').html(rows.map(function (x, i) {
            var u = unitOfLoc(x.locationid), dt = new Date(x.target_date + 'T00:00:00');
            return '<tr data-id="' + x.id + '"><td class="num">' + (i + 1) + '</td><td>' + GF.d(x.target_date) + '</td><td>' + DAYS[dt.getDay()] + '</td>' +
                '<td><b>' + (u ? GF.esc(u.name) : '<span class="muted">—</span>') + '</b></td><td>' + GF.esc(data.locations[x.locationid] || x.locationid) + '</td>' +
                '<td class="num"><b>' + GF.n(x.target_traycount) + '</b></td>' +
                '<td>' + GF.esc(trayName(x.trayid)) + (+x.plantpertray ? ' <span class="muted">(' + x.plantpertray + '/tray)</span>' : '') + '</td>' +
                '<td class="text-nowrap" title="' + GF.esc(x.updated_at || '') + '">' + GF.esc(x.set_by || '') + '</td>' +
                '<td class="text-nowrap">' + (u ? '<button type="button" class="btn btn-sm btn-gf-o tEdit"><i class="fa fa-pencil"></i> Change</button> ' : '') +
                '<button type="button" class="btn btn-sm btn-light border tDel" title="Delete this target"><i class="fa fa-trash"></i></button></td></tr>';
        }).join('') || '<tr><td colspan="9" class="gf-empty">No target set in these days.</td></tr>');
        $('#gfCount').text(rows.length + ' day targets');
    }

    function hint() {
        var f = $('#tFrom').val(), t = $('#tTo').val() || f, n = 0;
        if (f && t >= f) {
            for (var d = new Date(f + 'T00:00:00'), e = new Date(t + 'T00:00:00'); d <= e; d.setDate(d.getDate() + 1)) {
                if (!($('#tSkipTue').is(':checked') && d.getDay() === 2)) { n++; }
            }
        }
        var tr = +$('#tTrays').val() || 0, ppt = +$('#tPpt').val() || 0;
        $('#tHint').html(n ? 'Saves <b>' + n + '</b> day' + (n > 1 ? 's' : '') + (tr ? ' · ' + tr + ' trays per labour' + (ppt ? ' = ' + GF.n(tr * ppt) + ' plants' : '') : '') +
            '. A day that already has a target gets the new number.' : '');
    }

    function save() {
        $('#tMsg').text('');
        if (!$('#tUnit').val()) { $('#tMsg').text('Please pick the grafting unit.'); return; }
        if (!$('#tFrom').val()) { $('#tMsg').text('Please pick the date.'); return; }
        var v = $('#tTrays').val().trim();
        if (!/^\d+$/.test(v) || +v < 1) { $('#tMsg').text('Please enter the target trays per labour.'); $('#tTrays').trigger('focus'); return; }
        $('#tSave').prop('disabled', true);
        GF.post({ action: 'target_save', unit: $('#tUnit').val(), from: $('#tFrom').val(), to: $('#tTo').val() || $('#tFrom').val(), trays: v,
            trayid: $('#tTray').val() || '', plantpertray: $('#tPpt').val() || '', skip_tuesday: $('#tSkipTue').is(':checked') ? '1' : '' })
            .done(function (r) { GF.toast(r.message); $('#tModal').modal('hide'); load(); })
            .fail(function (m) { $('#tMsg').text(m); })
            .always(function () { $('#tSave').prop('disabled', false); });
    }

    $(function () {
        load();
        $('#fFrom, #fTo').on('change', load);
        $('#fUnit').on('change', render);
        $('#tUnit').on('change', function () { localStorage.setItem('gfTargetUnit', $(this).val() || ''); });
        $('#tTray').on('change', function () { var c = +$(this).find(':selected').data('cav') || 0; if (c) { $('#tPpt').val(c); } hint(); });
        $('#tFrom').on('change', function () { if (!$('#tTo').val() || $('#tTo').val() < $(this).val()) { $('#tTo').val($(this).val()); } hint(); });
        $('#tTo, #tTrays, #tPpt, #tSkipTue').on('input change', hint);
        $('#tSave').on('click', save);
        $('#tModal').on('shown.bs.modal', function () { $($('#tUnit').val() ? '#tTrays' : '#tUnit').trigger('focus'); });
        $('#tNew').on('click', function () {   // empty form: today, unit kept from last time
            var today = GF.today();
            $('#tTitle').text('New Grafting Target');
            $('#tFrom, #tTo').val(today); $('#tSkipTue').prop('checked', false); $('#tTrays').val(''); $('#tMsg').text('');
            if (data.trays.length) { $('#tTray').val(String(data.trays[0].id)).trigger('change'); }
            hint();
            $('#tModal').modal('show');
        });
        $('#tTrays').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
        $('#gfBody').on('click', '.tEdit', function () {   // fill the form with this day, change the number, Save
            var x = data.rows.filter(function (r) { return +r.id === +$(this).closest('tr').data('id'); }.bind(this))[0], u = unitOfLoc(x.locationid);
            $('#tUnit').val(String(u.id)); $('#tFrom, #tTo').val(x.target_date); $('#tSkipTue').prop('checked', false);
            if (x.trayid) { $('#tTray').val(String(x.trayid)); }
            if (+x.plantpertray) { $('#tPpt').val(x.plantpertray); }
            $('#tTrays').val(x.target_traycount); $('#tMsg').text('');
            $('#tTitle').text('Change Target · ' + GF.d(x.target_date) + ' · ' + u.name);
            hint();
            $('#tModal').modal('show');
        });
        $('#gfBody').on('click', '.tDel', function () {
            var id = $(this).closest('tr').data('id'), x = data.rows.filter(function (r) { return +r.id === +id; })[0];
            if (!window.confirm('Delete the target of ' + GF.d(x.target_date) + ' (' + (data.locations[x.locationid] || x.locationid) + ')? That day will have no target and no bonus.')) { return; }
            GF.post({ action: 'target_delete', id: id }).done(function (r) { GF.toast(r.message); load(); }).fail(function (m) { GF.toast(m, false); });
        });
    });
})(jQuery);
