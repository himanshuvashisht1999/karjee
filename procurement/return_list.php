<?php
include('../header.php');
include_once('functions/proc_functions.php');
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">

<div class="proc-page" id="retListPage">

    <div class="proc-head">
        <div>
            <h4>Returns to Vendor</h4>
            <div class="sub">Goods sent back to a vendor (damaged, wrong or bad quality). Returned goods are taken out of stock.</div>
        </div>
        <div class="head-actions">
            <a class="btn btn-proc btn-sm" href="return_form.php?k=<?php echo urlencode($key); ?>"><i class="fa fa-plus"></i> Return goods</a>
        </div>
    </div>

    <div class="proc-tiles">
        <div class="proc-tile" data-all><div class="lbl">Returns shown</div><div class="val" id="tCount">0</div></div>
        <div class="proc-tile red" data-all><div class="lbl">Value returned (&#8377;)</div><div class="val" id="tValue">0</div></div>
        <div class="proc-tile" data-quick="nodn"><div class="lbl">No debit note number yet</div><div class="val" id="tNoDn">0</div></div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Return no., receipt no., order no. or vendor">
            </div>
            <div class="pf-field">
                <label for="fStatus">Status</label>
                <select class="form-control" id="fStatus" data-default="Posted">
                    <option value="">All</option>
                    <option value="Posted" selected>Done</option>
                    <option value="Cancelled">Cancelled</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="fVendor">Vendor</label>
                <select class="form-control" id="fVendor"><option value="">All vendors</option></select>
            </div>
            <div class="pf-field pf-date">
                <label for="fFrom">Return date from</label>
                <input type="date" class="form-control" id="fFrom">
            </div>
            <div class="pf-field pf-date">
                <label for="fTo">Return date to</label>
                <input type="date" class="form-control" id="fTo">
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" data-clear-filters>Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download this list as an Excel file"><i class="fa fa-file-excel-o"></i> Excel</button>
            </div>
        </div>
        <div class="pf-summary"><span id="fCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table">
                <thead>
                    <tr>
                        <th>Return no.</th><th>Return date</th><th>From receipt / order</th><th>Vendor</th><th>From store</th><th>Reason</th><th>Debit note no.</th>
                        <th class="num">Items</th><th class="num">Value (&#8377;)</th><th>Status</th><th class="row-actions"></th>
                    </tr>
                </thead>
                <tbody id="listBody"><tr><td colspan="11" class="proc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script>
(function ($, P) {
    'use strict';
    var AJAX = 'ajax/return_ajax.php', rows = [], k = encodeURIComponent(P.key());

    function load() {
        P.post(AJAX, { action: 'list', from: $('#fFrom').val(), to: $('#fTo').val() }).then(function (res) {
            rows = res.data || [];
            P.fillOptions($('#fVendor'), rows.map(function (r) { return r.vendor_name; }), 'All vendors');
            render();
        }, function (msg) { $('#listBody').html('<tr><td colspan="11" class="proc-empty text-danger">' + P.esc(msg) + '</td></tr>'); });
    }

    P.quickTests.nodn = function (r) { return r.status === 'Posted' && !r.debit_note_no; };   // "No debit note number yet" card

    function filtered() {
        var q = $('#fSearch').val().toLowerCase().trim(), s = $('#fStatus').val(), v = $('#fVendor').val();
        return rows.filter(function (r) {
            if (!P.quickOk(r)) { return false; }
            if (s && r.status !== s) { return false; }
            if (v && r.vendor_name !== v) { return false; }
            return !q || [r.return_no, r.grn_no, r.po_no, r.vendor_name, r.debit_note_no].join(' ').toLowerCase().indexOf(q) !== -1;
        });
    }

    function render() {
        var list = filtered(), done = list.filter(function (r) { return r.status === 'Posted'; });
        $('#tCount').text(list.length);
        $('#tValue').text(P.money(done.reduce(function (a, r) { return a + r.total_amount; }, 0)));
        $('#tNoDn').text(done.filter(function (r) { return !r.debit_note_no; }).length);
        $('#fCount').html(P.showing(list.length, rows.length, 'returns'));
        if (!list.length) {
            $('#listBody').html('<tr><td colspan="11" class="proc-empty">' + (rows.length ? 'No returns match your filters.' : 'No goods returned yet.') + '</td></tr>');
            return;
        }
        $('#listBody').html(list.map(function (r) {
            var view = 'return_view.php?k=' + k + '&id=' + r.return_id;
            return '<tr>' +
                '<td class="font-monospace name"><a href="' + view + '">' + P.esc(r.return_no) + '</a></td>' +
                '<td class="text-nowrap">' + P.date(r.return_date) + '</td>' +
                '<td class="font-monospace"><a href="grn_view.php?k=' + k + '&id=' + r.grn_id + '">' + P.esc(r.grn_no) + '</a>' +
                ' / <a href="po_view.php?k=' + k + '&id=' + r.po_id + '">' + P.esc(r.po_no) + '</a></td>' +
                '<td>' + P.esc(r.vendor_name) + '</td>' +
                '<td>' + (P.esc(r.location) || P.dash) + '</td>' +
                '<td class="wrap">' + P.esc(r.reason) + '</td>' +
                '<td>' + (P.esc(r.debit_note_no) || P.dash) + '</td>' +
                '<td class="num">' + r.lines + '</td>' +
                '<td class="num">' + P.money(r.total_amount) + '</td>' +
                '<td>' + P.badge(r.status) + '</td>' +
                '<td class="row-actions"><a class="btn btn-light btn-icon" href="' + view + '">Open</a></td></tr>';
        }).join(''));
    }

    $('#fSearch').on('input', render);
    $('#fStatus, #fVendor').on('change', render);
    $('#fFrom, #fTo').on('change', load);
    $('#btnExport').on('click', function () {
        P.csv('Returns_to_Vendor', [['Return no.', 'Return date', 'Receipt no.', 'Order no.', 'Vendor', 'From store', 'Reason', 'Debit note no.', 'Items', 'Value', 'Status', 'Entered by']]
            .concat(filtered().map(function (r) {
                return [r.return_no, r.return_date, r.grn_no, r.po_no, r.vendor_name, r.location || '', r.reason, r.debit_note_no || '', r.lines,
                    r.total_amount.toFixed(2), P.STATUS_TEXT[r.status] || r.status, r.created_by || ''];
            })));
    });
    load();
})(jQuery, window.Proc);
</script>
