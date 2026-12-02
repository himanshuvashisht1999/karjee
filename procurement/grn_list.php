<?php
include('../header.php');
include_once('functions/proc_functions.php');
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">

<div class="proc-page" id="grnListPage">

    <div class="proc-head">
        <div>
            <h4>Goods Received</h4>
            <div class="sub">Every delivery that came in against a purchase order. Received goods are added to stock.</div>
        </div>
        <div class="head-actions">
            <a class="btn btn-proc btn-sm" href="grn_form.php?k=<?php echo urlencode($key); ?>"><i class="fa fa-plus"></i> Receive goods</a>
        </div>
    </div>

    <div class="proc-tiles">
        <div class="proc-tile" data-href="grn_form.php"><div class="lbl">Orders waiting for goods</div><div class="val" id="tOpen">0</div></div>
        <div class="proc-tile" data-all><div class="lbl">Receipts shown</div><div class="val" id="tCount">0</div></div>
        <div class="proc-tile" data-all><div class="lbl">Value received (&#8377;)</div><div class="val" id="tValue">0</div></div>
        <div class="proc-tile red" data-quick="rej"><div class="lbl">Receipts with rejected goods</div><div class="val" id="tRej">0</div></div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Receipt no., order no., vendor or bill no.">
            </div>
            <div class="pf-field">
                <label for="fType">Order for</label>
                <select class="form-control" id="fType">
                    <option value="">Seeds and items</option>
                    <option value="SEED">Seeds</option>
                    <option value="ITEM">Other items</option>
                </select>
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
            <div class="pf-field">
                <label for="fLoc">Received at store</label>
                <select class="form-control" id="fLoc"><option value="">All places</option></select>
            </div>
            <div class="pf-field pf-date">
                <label for="fFrom">Date received from</label>
                <input type="date" class="form-control" id="fFrom">
            </div>
            <div class="pf-field pf-date">
                <label for="fTo">Date received to</label>
                <input type="date" class="form-control" id="fTo">
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" data-clear-filters>Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download this list as an Excel file"><i class="fa fa-file-excel-o"></i> Excel</button>
                <button type="button" class="btn btn-light btn-sm" id="btnGstReg" title="GST purchase register for the dates chosen: one row per receipt, HSN and GST rate"><i class="fa fa-file-excel-o"></i> GST register</button>
            </div>
        </div>
        <div class="pf-summary"><span id="fCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table">
                <thead>
                    <tr>
                        <th>Receipt no.</th><th>Date received</th><th>Order no.</th><th>Order for</th><th>Vendor</th><th>Vendor bill no.</th><th>Received at store</th>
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
    var AJAX = 'ajax/grn_ajax.php', rows = [], k = encodeURIComponent(P.key());

    function load() {
        P.post(AJAX, { action: 'list', from: $('#fFrom').val(), to: $('#fTo').val() }).then(function (res) {
            rows = res.data || [];
            P.fillOptions($('#fVendor'), rows.map(function (r) { return r.vendor_name; }), 'All vendors');
            P.fillOptions($('#fLoc'), rows.map(function (r) { return r.location; }), 'All places');
            render();
        }, function (msg) { $('#listBody').html('<tr><td colspan="11" class="proc-empty text-danger">' + P.esc(msg) + '</td></tr>'); });
        P.post(AJAX, { action: 'open_pos' }).then(function (res) { $('#tOpen').text((res.data || []).length); });
    }

    P.quickTests.rej = function (r) { return r.has_rejects; };   // "Receipts with rejected goods" card

    function filtered() {
        var q = $('#fSearch').val().toLowerCase().trim(), s = $('#fStatus').val(), v = $('#fVendor').val(), l = $('#fLoc').val(), t = $('#fType').val();
        return rows.filter(function (r) {
            if (!P.quickOk(r)) { return false; }
            if (t && r.order_type !== t) { return false; }
            if (s && r.status !== s) { return false; }
            if (v && r.vendor_name !== v) { return false; }
            if (l && r.location !== l) { return false; }
            return !q || [r.grn_no, r.po_no, r.vendor_name, r.vendor_invoice_no].join(' ').toLowerCase().indexOf(q) !== -1;
        });
    }

    function render() {
        var list = filtered(), done = list.filter(function (r) { return r.status === 'Posted'; });
        $('#tCount').text(list.length);
        $('#tValue').text(P.money(done.reduce(function (a, r) { return a + r.total_amount; }, 0)));
        $('#tRej').text(done.filter(function (r) { return r.has_rejects; }).length);
        $('#fCount').html(P.showing(list.length, rows.length, 'receipts'));
        if (!list.length) {
            $('#listBody').html('<tr><td colspan="11" class="proc-empty">' + (rows.length ? 'No receipts match your filters.' :
                'No goods received yet. Click <b>Receive goods</b> when a delivery comes in.') + '</td></tr>');
            return;
        }
        $('#listBody').html(list.map(function (r) {
            var view = 'grn_view.php?k=' + k + '&id=' + r.grn_id;
            return '<tr>' +
                '<td class="font-monospace name"><a href="' + view + '">' + P.esc(r.grn_no) + '</a></td>' +
                '<td class="text-nowrap">' + P.date(r.grn_date) + '</td>' +
                '<td class="font-monospace"><a href="po_view.php?k=' + k + '&id=' + r.po_id + '">' + P.esc(r.po_no) + '</a></td>' +
                '<td>' + P.orderType(r.order_type) + '</td>' +
                '<td>' + P.esc(r.vendor_name) + '</td>' +
                '<td>' + (P.esc(r.vendor_invoice_no) || P.dash) + (r.vendor_invoice_date ? '<span class="inline-note">' + P.date(r.vendor_invoice_date) + '</span>' : '') + '</td>' +
                '<td>' + (P.esc(r.location) || P.dash) + '</td>' +
                '<td class="num">' + r.lines + (r.has_rejects ? ' <span class="text-danger small">some rejected</span>' : '') + '</td>' +
                '<td class="num">' + P.money(r.total_amount) + '</td>' +
                '<td>' + P.badge(r.status) + '</td>' +
                '<td class="row-actions"><a class="btn btn-light btn-icon" href="' + view + '">Open</a></td></tr>';
        }).join(''));
    }

    $('#fSearch').on('input', render);
    $('#fType, #fStatus, #fVendor, #fLoc').on('change', render);
    $('#fFrom, #fTo').on('change', load);
    $('#btnGstReg').on('click', function () {
        P.post(AJAX, { action: 'gst_register', from: $('#fFrom').val(), to: $('#fTo').val() }).then(function (res) {
            var rows = res.data || [];
            if (!rows.length) { P.error('No goods received in these dates.', 'Nothing to download'); return; }
            P.csv('GST_Purchase_Register', [['Receipt date', 'Receipt no.', 'Order no.', 'Vendor', 'Vendor GSTIN', 'Bill no.', 'Bill date', 'Tax',
                'HSN', 'GST %', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Total tax', 'Total']].concat(rows.map(function (r) {
                var tax = Math.round((Number(r.cgst) + Number(r.sgst) + Number(r.igst)) * 100) / 100;
                return [r.grn_date, r.grn_no, r.po_no, r.vendor_name, r.vendor_gstno || 'Not registered', r.vendor_invoice_no || '', r.vendor_invoice_date || '',
                    !r.vendor_gstno ? 'No GST' : (r.tax_type === 'INTER' ? 'IGST' : 'CGST + SGST'), r.hsn, Number(r.gst_pct), Number(r.taxable),
                    Number(r.cgst), Number(r.sgst), Number(r.igst), tax, Math.round((Number(r.taxable) + tax) * 100) / 100];
            })));
        }, function (msg) { P.error(msg); });
    });
    $('#btnExport').on('click', function () {
        P.csv('Goods_Received', [['Receipt no.', 'Date received', 'Order no.', 'Order for', 'Vendor', 'Vendor bill no.', 'Bill date', 'Received at store', 'Items', 'Value', 'Status', 'Entered by']]
            .concat(filtered().map(function (r) {
                return [r.grn_no, r.grn_date, r.po_no, r.order_type === 'SEED' ? 'Seeds' : 'Other items', r.vendor_name, r.vendor_invoice_no || '', r.vendor_invoice_date || '', r.location,
                    r.lines, r.total_amount.toFixed(2), P.STATUS_TEXT[r.status] || r.status, r.created_by || ''];
            })));
    });
    load();
})(jQuery, window.Proc);
</script>
