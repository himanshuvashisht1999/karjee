/* Procurement > Purchase order list */
(function ($, P) {
    'use strict';

    var AJAX = 'ajax/po_ajax.php';
    var rows = [];
    var k = encodeURIComponent(P.key());
    P.quickTests.late = function (r) { return r.overdue; };   // "Delivery is late" card

    function load() {
        P.post(AJAX, { action: 'list', from: $('#fFrom').val(), to: $('#fTo').val() }).then(function (res) {
            rows = res.data || [];
            P.fillOptions($('#fVendor'), rows.map(function (r) { return r.vendor_name; }), 'All vendors');
            render();
        }, function (msg) {
            $('#listBody').html('<tr><td colspan="11" class="proc-empty text-danger">' + P.esc(msg) + '</td></tr>');
        });
    }

    function filtered() {
        var q = $('#fSearch').val().toLowerCase().trim(), s = $('#fStatus').val(), v = $('#fVendor').val(), t = $('#fType').val();
        return rows.filter(function (r) {
            if (!P.quickOk(r)) { return false; }
            if (t && r.order_type !== t) { return false; }
            if (s === 'open' && r.status !== 'Approved' && r.status !== 'Partial') { return false; }
            if (s && s !== 'open' && r.status !== s) { return false; }
            if (v && r.vendor_name !== v) { return false; }
            return !q || (r.po_no + ' ' + r.vendor_name).toLowerCase().indexOf(q) !== -1;
        });
    }

    function render() {
        var list = filtered();
        $('#tDraft').text(rows.filter(function (r) { return r.status === 'Draft'; }).length);
        $('#tOpen').text(rows.filter(function (r) { return r.status === 'Approved' || r.status === 'Partial'; }).length);
        $('#tOverdue').text(rows.filter(function (r) { return r.overdue; }).length);
        $('#tValue').text(P.money(list.filter(function (r) { return r.status !== 'Cancelled'; })
            .reduce(function (a, r) { return a + r.total_amount; }, 0)));
        $('#fCount').html(P.showing(list.length, rows.length, 'orders'));

        if (!list.length) {
            $('#listBody').html('<tr><td colspan="11" class="proc-empty">' +
                (rows.length ? 'No orders match your filters.' : 'No purchase orders yet. Click <b>New seed order</b> or <b>New item order</b> to make one.') + '</td></tr>');
            return;
        }
        $('#listBody').html(list.map(function (r) {
            var view = 'po_view.php?k=' + k + '&id=' + r.po_id;
            var btns = '<a class="btn btn-light btn-icon" href="' + view + '">Open</a> ';
            if (r.status === 'Draft') {
                btns += '<a class="btn btn-light btn-icon" href="po_form.php?k=' + k + '&id=' + r.po_id + '">Edit</a> ' +
                    '<button type="button" class="btn btn-outline-success btn-icon js-approve">Approve</button>';
            }
            if (r.status === 'Approved' || r.status === 'Partial') {
                btns += '<a class="btn btn-outline-success btn-icon" href="grn_form.php?k=' + k + '&po_id=' + r.po_id + '">Receive goods</a>';
            }
            var recv = (r.status === 'Draft' || r.status === 'Cancelled') ? P.dash :
                '<div class="d-flex align-items-center" style="gap:6px"><div class="progress" style="height:6px;width:60px">' +
                '<div class="progress-bar bg-success" style="width:' + r.received_pct + '%"></div></div><span>' + r.received_pct + '%</span></div>';
            return '<tr data-id="' + r.po_id + '">' +
                '<td class="font-monospace name"><a href="' + view + '">' + P.esc(r.po_no) + '</a></td>' +
                '<td>' + P.orderType(r.order_type) + '</td>' +
                '<td class="text-nowrap">' + P.date(r.po_date) + '</td>' +
                '<td>' + P.esc(r.vendor_name) + '</td>' +
                '<td>' + (P.esc(r.location) || P.dash) + '</td>' +
                '<td class="num">' + r.lines + '</td>' +
                '<td class="num">' + P.money(r.total_amount) + '</td>' +
                '<td class="text-nowrap' + (r.overdue ? ' text-danger font-weight-bold' : '') + '">' + (P.date(r.expected_date) || P.dash) +
                (r.overdue ? ' <span class="small">late</span>' : '') + '</td>' +
                '<td>' + recv + '</td>' +
                '<td>' + P.badge(r.status) + '</td>' +
                '<td class="row-actions">' + btns + '</td></tr>';
        }).join(''));
    }

    $('#fSearch').on('input', render);
    $('#fType, #fStatus, #fVendor').on('change', render);
    $('#fFrom, #fTo').on('change', load);

    $('#listBody').on('click', '.js-approve', function () {
        var id = $(this).closest('tr').data('id');
        var r = rows.filter(function (x) { return x.po_id === id; })[0];
        P.confirm('Approve order ' + r.po_no + '?', r.vendor_name + ', Rs ' + P.money(r.total_amount) + '. You cannot change the order after this.', 'Approve')
            .then(function () {
                P.post(AJAX, { action: 'approve', po_id: id }).then(function (res) {
                    P.toast('success', res.message);
                    load();
                }, function (msg) { P.error(msg, 'Could not approve'); });
            });
    });

    $('#btnExport').on('click', function () {
        P.csv('Purchase_Orders', [['Order no.', 'Order for', 'Order date', 'Vendor', 'Deliver to', 'Items', 'Amount', 'Delivery by', 'Received %', 'Status', 'Made by', 'Approved by']]
            .concat(filtered().map(function (r) {
                return [r.po_no, r.order_type === 'SEED' ? 'Seeds' : 'Other items', r.po_date, r.vendor_name, r.location, r.lines, r.total_amount.toFixed(2), r.expected_date || '',
                    r.received_pct, P.STATUS_TEXT[r.status] || r.status, r.created_by || '', r.approved_by || ''];
            })));
    });

    load();
})(jQuery, window.Proc);
