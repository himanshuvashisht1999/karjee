/* Procurement > Units of measure */
(function ($, P) {
    'use strict';

    var AJAX = 'ajax/uom_ajax.php';
    var rows = [];
    var TYPE_LABEL = { QUANTITY: 'Quantity', WEIGHT: 'Weight', VOLUME: 'Volume', LENGTH: 'Length', AREA: 'Area', TIME: 'Time', OTHER: 'Other' };

    function load() {
        P.post(AJAX, { action: 'list' }).then(function (res) {
            rows = res.data || [];
            render();
        }, function (msg) {
            $('#listBody').html('<tr><td colspan="8" class="proc-empty text-danger">' + P.esc(msg) + '</td></tr>');
        });
    }

    function filtered() {
        var q = $('#fSearch').val().toLowerCase().trim(), t = $('#fType').val(), s = $('#fStatus').val();
        return rows.filter(function (r) {
            if (t && r.uom_type !== t) { return false; }
            if (s && r.status !== s) { return false; }
            return !q || (r.uom_code + ' ' + r.uom_name + ' ' + r.uom_symbol).toLowerCase().indexOf(q) !== -1;
        });
    }

    $('#btnExport').on('click', function () {
        P.csv('Units', [['Code', 'Name', 'Symbol', 'Type', 'Decimal places', 'Items using it', 'Status']].concat(filtered().map(function (r) {
            return [r.uom_code, r.uom_name, r.uom_symbol, TYPE_LABEL[r.uom_type] || r.uom_type, r.decimal_places, r.items || 0, P.STATUS_TEXT[r.status] || r.status];
        })));
    });

    function render() {
        var list = filtered();
        $('#fCount').html(P.showing(list.length, rows.length, 'units'));
        if (!list.length) {
            $('#listBody').html('<tr><td colspan="8" class="proc-empty">No units match your filters.</td></tr>');
            return;
        }
        $('#listBody').html(list.map(function (r) {
            var on = r.status === 'Active';
            return '<tr data-id="' + r.uom_id + '">' +
                '<td class="font-monospace name">' + P.esc(r.uom_code) + '</td>' +
                '<td>' + P.esc(r.uom_name) + '</td>' +
                '<td>' + P.esc(r.uom_symbol) + '</td>' +
                '<td>' + P.esc(TYPE_LABEL[r.uom_type] || r.uom_type) + '</td>' +
                '<td class="num">' + r.decimal_places + '</td>' +
                '<td class="num">' + (r.items || P.dash) + '</td>' +
                '<td>' + P.badge(r.status) + '</td>' +
                '<td class="row-actions">' +
                '<button type="button" class="btn btn-light btn-icon js-edit">Edit</button> ' +
                '<button type="button" class="btn btn-light btn-icon js-toggle">' + (on ? 'Stop using' : 'Use again') + '</button>' +
                '</td></tr>';
        }).join(''));
    }

    $('#fSearch').on('input', render);
    $('#fType, #fStatus').on('change', render);

    $('#btnAdd').on('click', function () {
        $('#uomForm')[0].reset();
        $('#uId').val('0');
        $('#uCode').prop('readonly', false);
        $('#uCodeHint').text('Short code, e.g. KG');
        $('#uomModalTitle').text('Add unit');
        $('#uomModal').modal('show');
    });

    $('#listBody').on('click', '.js-edit', function () {
        var id = $(this).closest('tr').data('id');
        var r = rows.filter(function (x) { return x.uom_id === id; })[0];
        if (!r) { return; }
        $('#uId').val(r.uom_id);
        $('#uCode').val(r.uom_code).prop('readonly', r.items > 0);
        $('#uCodeHint').text(r.items > 0 ? r.items + ' item(s) use this unit, so the code cannot be changed.' : 'Short code, e.g. KG');
        $('#uName').val(r.uom_name);
        $('#uSymbol').val(r.uom_symbol);
        $('#uType').val(r.uom_type);
        $('#uDec').val(r.decimal_places);
        $('#uomModalTitle').text('Edit unit: ' + r.uom_code);
        $('#uomModal').modal('show');
    });

    $('#uCode').on('input', function () { this.value = this.value.toUpperCase().replace(/\s/g, ''); });

    $('#uomForm').on('submit', function (e) {
        e.preventDefault();
        var $b = $('#btnSave').prop('disabled', true);
        P.post(AJAX, $(this).serialize() + '&action=save').then(function (res) {
            $('#uomModal').modal('hide');
            P.toast('success', res.message);
            load();
        }, function (msg) { P.error(msg); }).always(function () { $b.prop('disabled', false); });
    });

    $('#listBody').on('click', '.js-toggle', function () {
        var id = $(this).closest('tr').data('id');
        var r = rows.filter(function (x) { return x.uom_id === id; })[0];
        var off = r.status === 'Active';
        P.confirm((off ? 'Stop using ' : 'Use again: ') + r.uom_code + '?',
            off ? 'You will not be able to pick it for new items. Items that already use it stay as they are.' : '',
            off ? 'Stop using' : 'Use again').then(function () {
            P.post(AJAX, { action: 'toggle_status', uom_id: id }).then(function (res) {
                P.toast('success', res.message);
                load();
            }, function (msg) { P.error(msg, 'Error'); });
        });
    });

    load();
})(jQuery, window.Proc);
