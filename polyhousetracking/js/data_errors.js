/* Polyhouse Location Errors: trays whose location is wrong for their polyhouse, with a Fix location button. */
(function ($) {
    'use strict';

    var AJAX = 'ajax/data_errors_ajax.php';
    var TYPES = {
        location_mismatch:  { lbl: 'Location does not match polyhouse', hint: 'Polyhouse belongs to another location' },
        location_not_found: { lbl: 'Location not found',                hint: 'Location is not in the location master' },
        no_location:        { lbl: 'Location missing',                  hint: 'Location is empty' }
    };
    var rows = [];
    var shown = [];

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function fmt(n) { return (Number(n) || 0).toLocaleString('en-IN'); }
    function fmtDate(d) {
        if (!d || String(d).indexOf('0000') === 0) return '';
        var p = String(d).substr(0, 10).split('-');
        return p.length === 3 ? p[2] + '-' + p[1] + '-' + p[0] : String(d);
    }
    function fmtDateTime(d) {
        if (!d || String(d).indexOf('0000') === 0) return '';
        var t = String(d).substr(11, 5);
        return fmtDate(d) + (t ? ' ' + t : '');
    }
    function errMsg(x, def) {
        return (x && x.responseJSON && x.responseJSON.message) || (x && x.message) || def;
    }
    function canFix(r) { return !!r.expected_locid && r.expected_locid !== r.locationid; }

    function groupData(r, extra) {
        return $.extend({
            scope: $('#deScope').val(), locationid: r.locationid, polyhouseid: r.polyhouseid,
            bed: r.bed, so: r.so, productid: r.productid, status: r.status
        }, extra || {});
    }

    function post(data) {
        return $.ajax({ url: AJAX, type: 'POST', data: data, dataType: 'json' }).then(function (res) {
            if (!res || !res.ok) return $.Deferred().reject({ message: (res && res.message) || 'Could not load.' });
            return res;
        });
    }

    function load() {
        $('#deInfo').text('Loading...');
        $('#deRows').html('<tr><td colspan="11" class="proc-empty">Loading...</td></tr>');
        post({ action: 'list', scope: $('#deScope').val() }).then(function (r) {
            rows = r.rows || [];
            renderTiles();
            render();
        }).fail(function (x) {
            var m = errMsg(x, 'Could not load.');
            $('#deInfo').text(m);
            $('#deRows').html('<tr><td colspan="11" class="proc-empty">' + esc(m) + '</td></tr>');
        });
    }

    function renderTiles() {
        var cnt = {};
        rows.forEach(function (r) {
            r.errors.forEach(function (e) { cnt[e] = (cnt[e] || 0) + r.trays; });
        });
        var cur = $('#deType').val();
        var tiles = [], opts = ['<option value="">All location errors</option>'];
        Object.keys(TYPES).forEach(function (k) {
            if (!cnt[k]) return;
            tiles.push('<div class="proc-tile red' + (cur === k ? ' on' : '') + '" data-type="' + k + '">' +
                '<div class="lbl">' + esc(TYPES[k].lbl) + '</div>' +
                '<div class="val">' + fmt(cnt[k]) + '</div>' +
                '<div class="hint">' + esc(TYPES[k].hint) + '</div></div>');
            opts.push('<option value="' + k + '"' + (cur === k ? ' selected' : '') + '>' + esc(TYPES[k].lbl) + ' (' + fmt(cnt[k]) + ')</option>');
        });
        if (!tiles.length) tiles.push('<div class="proc-tile green"><div class="lbl">Location errors</div><div class="val">0</div><div class="hint">Every tray has the location of its polyhouse</div></div>');
        $('#deTiles').html(tiles.join(''));
        $('#deType').html(opts.join(''));
    }

    function render() {
        var q = $.trim($('#deFind').val()).toLowerCase();
        var type = $('#deType').val();
        $('#deTiles .proc-tile').each(function () { $(this).toggleClass('on', $(this).data('type') === type); });

        shown = rows.filter(function (r) {
            if (type && r.errors.indexOf(type) < 0) return false;
            if (!q) return true;
            return [r.so, r.productname, r.polyhouse, r.polyhouseid, r.bed, r.location, r.locationid, r.expected_loc, r.status]
                .join(' ').toLowerCase().indexOf(q) >= 0;
        });

        var trays = 0;
        shown.forEach(function (r) { trays += r.trays; });
        $('#deInfo').html('<b>' + fmt(trays) + '</b> trays in <b>' + fmt(shown.length) + '</b> groups. Click a row to see its tray QR codes.');

        if (!shown.length) {
            $('#deRows').html('<tr><td colspan="11" class="proc-empty">No location errors found.</td></tr>');
            return;
        }

        var html = [];
        shown.forEach(function (r, i) {
            var errs = r.errors.map(function (e) { return '<span class="de-err">' + esc(TYPES[e] ? TYPES[e].lbl : e) + '</span>'; }).join('');
            html.push('<tr class="de-group" data-i="' + i + '">' +
                '<td class="text-end"><span class="de-caret">&#9656;</span>' + (i + 1) + '</td>' +
                '<td>' + errs + '</td>' +
                '<td><span class="de-bad">' + esc(r.location || r.locationid || '(empty)') + '</span></td>' +
                '<td class="de-exp">' + esc(r.expected_loc) + '</td>' +
                '<td>' + esc(r.polyhouse || (r.polyhouseid ? 'Id ' + r.polyhouseid : '(empty)')) + '</td>' +
                '<td>' + esc(r.bed) + '</td>' +
                '<td>' + esc(r.so) + '</td>' +
                '<td>' + esc(r.productname) + '</td>' +
                '<td>' + esc(r.status) + '</td>' +
                '<td class="text-end"><b>' + fmt(r.trays) + '</b></td>' +
                '<td>' + (canFix(r) ? '<button type="button" class="btn btn-sm de-fix" data-i="' + i + '">Fix location</button>' : '') + '</td></tr>');
        });
        $('#deRows').html(html.join(''));
    }

    function fixLocation(r, $btn) {
        var msg = 'Change location of ' + fmt(r.trays) + ' trays\n' +
            'Order ' + r.so + ', ' + (r.polyhouse || r.polyhouseid) + ', ' + (r.bed || 'no bed') + ', status ' + r.status + '\n\n' +
            'From: ' + (r.location || r.locationid || '(empty)') + '\nTo: ' + r.expected_loc + '\n\nContinue?';
        if (!window.confirm(msg)) return;
        $btn.prop('disabled', true).text('Saving...');
        post(groupData(r, { action: 'fix_location' })).then(function (res) {
            window.alert(res.message);
            load();
        }).fail(function (x) {
            window.alert(errMsg(x, 'Could not save.'));
            $btn.prop('disabled', false).text('Fix location');
        });
    }

    function toggle($tr) {
        var $next = $tr.next('tr.de-detail');
        if ($next.length) {
            $next.remove();
            $tr.removeClass('de-open').find('.de-caret').html('&#9656;');
            return;
        }
        var r = shown[+$tr.data('i')];
        if (!r) return;
        $tr.addClass('de-open').find('.de-caret').html('&#9662;');
        var $d = $('<tr class="de-detail"><td colspan="11">Loading trays...</td></tr>').insertAfter($tr);
        post(groupData(r, { action: 'trays' })).then(function (res) {
            var list = res.rows || [];
            if (!list.length) { $d.children('td').text('No trays found.'); return; }
            var h = ['<table class="table proc-table de-trays"><thead><tr><th class="text-end">Sr.</th><th>Tray QR code</th><th>Tray</th>' +
                '<th>Working status</th><th>Planted</th><th>Entry by</th><th>Entry at</th><th>Changed by</th><th>Changed at</th><th class="text-end">Row id</th></tr></thead><tbody>'];
            list.forEach(function (t, j) {
                h.push('<tr><td class="text-end">' + (j + 1) + '</td><td><b>' + esc(t.barcode) + '</b></td><td>' + esc(t.tray_id) + '</td>' +
                    '<td>' + esc(t.workingstatus) + '</td><td>' + fmtDate(t.planted_date) + '</td>' +
                    '<td>' + esc(t.created_by) + '</td><td>' + fmtDateTime(t.created_at) + '</td>' +
                    '<td>' + esc(t.updated_by) + '</td><td>' + fmtDateTime(t.updated_at) + '</td>' +
                    '<td class="text-end">' + esc(t.id) + '</td></tr>');
            });
            h.push('</tbody></table>');
            if (list.length >= 3000) h.push('<div class="muted">Showing first 3,000 trays.</div>');
            $d.children('td').html(h.join(''));
        }).fail(function (x) {
            $d.children('td').text(errMsg(x, 'Could not load trays.'));
        });
    }

    $(function () {
        $('#deFind').on('input', render);
        $('#deType').on('change', render);
        $('#deScope').on('change', load);
        $('#deTiles').on('click', '.proc-tile[data-type]', function () {
            var t = $(this).data('type');
            $('#deType').val($('#deType').val() === t ? '' : t);
            render();
        });
        $('#deRows').on('click', 'tr.de-group', function (e) {
            if ($(e.target).closest('.de-fix').length) return;
            toggle($(this));
        });
        $('#deRows').on('click', '.de-fix', function () { fixLocation(shown[+$(this).data('i')], $(this)); });
        $('#deClear').on('click', function () { $('#deFind').val(''); $('#deType').val(''); render(); });
        $('#deRefresh').on('click', load);
        load();
    });
})(jQuery);
