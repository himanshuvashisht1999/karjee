/* Duplicate Tray QR in Polyhouse (read only). */
(function ($) {
    'use strict';

    var AJAX = 'ajax/duplicate_qr_ajax.php';
    var rows = [];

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
        return fmtDate(d) + ' ' + String(d).substr(11, 5);
    }

    function load() {
        $('#dqInfo').text('Loading...');
        $('#dqRows').html('<tr><td colspan="11" class="proc-empty">Loading...</td></tr>');
        $.ajax({ url: AJAX, type: 'POST', data: { action: 'list' }, dataType: 'json' }).then(function (r) {
            if (!r || !r.ok) throw new Error((r && r.message) || 'Could not load.');
            rows = r.rows || [];
            render();
        }).fail(function (x) {
            var m = (x && x.responseJSON && x.responseJSON.message) || (x && x.message) || 'Could not load.';
            $('#dqInfo').text(m);
            $('#dqRows').html('<tr><td colspan="11" class="proc-empty">' + esc(m) + '</td></tr>');
        });
    }

    function render() {
        var q = $.trim($('#dqFind').val()).toLowerCase();
        var show = $('#dqShow').val();
        var list = rows.filter(function (r) {
            if (show === 'same' && r.orders !== 1) return false;
            if (show === 'diff' && r.orders < 2) return false;
            if (!q) return true;
            return (r.barcode + ' ' + r.so + ' ' + r.productname + ' ' + (r.variety || '')).toLowerCase().indexOf(q) >= 0;
        });

        var codes = {};
        list.forEach(function (r) { codes[r.barcode] = true; });
        var nCodes = Object.keys(codes).length;
        $('#dqInfo').html('<b>' + fmt(nCodes) + '</b> tray codes used more than once, <b>' + fmt(list.length) + '</b> rows');

        if (!list.length) {
            $('#dqRows').html('<tr><td colspan="11" class="proc-empty">No duplicate tray codes.</td></tr>');
            return;
        }

        var html = [], sr = 0, last = null, band = false;
        list.forEach(function (r) {
            var first = r.barcode !== last;
            if (first) { sr++; band = !band; last = r.barcode; }
            var status = esc(r.status) + (r.tedit ? ' <span class="dq-edit" title="tedit: ' + esc(r.tedit) + '">(edited)</span>' : '');
            html.push('<tr class="' + (band ? 'dq-band' : '') + (first ? ' dq-first' : '') + '">' +
                '<td class="sr-no">' + (first ? sr : '') + '</td>' +
                '<td><b>' + (first ? esc(r.barcode) : '') + '</b></td>' +
                '<td class="text-end">' + (first ? r.times : '') + '</td>' +
                '<td' + (r.orders > 1 ? ' class="dq-diff"' : '') + '>' + esc(r.so) + '</td>' +
                '<td>' + esc(r.productname) + (r.variety ? ' / ' + esc(r.variety) : '') + '</td>' +
                '<td>' + esc(r.bed) + '</td>' +
                '<td>' + status + '</td>' +
                '<td>' + fmtDate(r.planted_date) + '</td>' +
                '<td>' + esc(r.created_by) + '</td>' +
                '<td>' + fmtDateTime(r.created_at) + '</td>' +
                '<td class="text-end">' + r.id + '</td></tr>');
        });
        $('#dqRows').html(html.join(''));
    }

    $(function () {
        $('#dqFind').on('input', render);
        $('#dqShow').on('change', render);
        $('#dqClear').on('click', function () { $('#dqFind').val(''); $('#dqShow').val(''); render(); });
        $('#dqRefresh').on('click', load);
        load();
    });
})(jQuery);
