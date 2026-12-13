<?php
/*
 * Customer Ledger > Payments with no customer (krf_customer_ledger/client_missing.php).
 * Payment rows saved with customer id 0 / empty. The ledger already puts them under the order's customer;
 * "Fix" copies the order's customer id onto the payment row.
 */
include('../header.php');
$clv = function (string $rel): string {
    $full = dirname(__DIR__) . '/' . $rel;
    return '../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
$qs = htmlspecialchars($_SERVER['QUERY_STRING'] ?? '');
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($clv('css/karjee_pages.css')); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($clv('krf_customer_ledger/css/customer_ledger.css')); ?>">

<div class="proc-page" id="clPage">
    <div class="proc-head">
        <div>
            <h4>Payments with no customer</h4>
            <div class="sub">Payments saved without a customer id. The Customer Ledger already shows them under the order's customer. "Fix" saves that customer on the payment too.</div>
        </div>
        <div class="head-actions"><a class="btn btn-light btn-sm" href="index.php?<?php echo $qs; ?>"><i class="fa fa-arrow-left"></i> Customer Ledger</a></div>
    </div>
    <div class="proc-card">
        <div class="pf-summary"><span id="mCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table cl-table">
                <thead><tr><th class="cl-sr">#</th><th>Date</th><th>Order</th><th>Name on payment</th><th class="num">Amount</th><th>Mode / UTR</th><th>Status</th><th>Customer of the order</th><th></th></tr></thead>
                <tbody id="mBody"><tr><td colspan="9" class="proc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script>
(function ($) {
    'use strict';
    var AJAX = 'ajax/customer_ledger_ajax.php';
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function money(n) { return '₹' + (Number(n) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function dmy(d) { return d ? d.slice(8, 10) + '-' + d.slice(5, 7) + '-' + d.slice(0, 4) : ''; }
    function load() {
        $.post(AJAX, { action: 'missing_list' }, null, 'json').done(function (r) {
            if (!r || !r.ok) { $('#mBody').html('<tr><td colspan="9" class="proc-empty">' + esc((r && r.message) || 'Could not load.') + '</td></tr>'); return; }
            var html = '';
            r.rows.forEach(function (x, i) {
                html += '<tr><td class="cl-sr">' + (i + 1) + '</td><td>' + dmy(x.paymentdate) + '</td><td><b>' + esc(x.invoiceno || '-') + '</b></td><td>' + esc(x.clientname) + '</td>' +
                    '<td class="num">' + money(x.advanceamount) + '</td><td>' + esc(x.sourceofpayment) + (x.utrnumber ? ' &middot; ' + esc(x.utrnumber) : '') + '</td>' +
                    '<td>' + esc(x.verification) + '</td>' +
                    '<td>' + (x.order_clientid ? esc(x.order_clientname) + ' <span class="cl-muted">' + esc(x.order_clientid) + '</span>' : '<span class="cl-dr">order has no customer</span>') + '</td>' +
                    '<td>' + (x.order_clientid ? '<button type="button" class="btn btn-proc btn-xs m-fix" data-sno="' + x.sno + '">Fix</button>' : '') + '</td></tr>';
            });
            $('#mBody').html(html || '<tr><td colspan="9" class="proc-empty">Every payment has a customer.</td></tr>');
            $('#mCount').html('<b>' + r.rows.length + '</b> payments with no customer id');
        });
    }
    $(document).on('click', '.m-fix', function () {
        var $b = $(this).prop('disabled', true);
        $.post(AJAX, { action: 'missing_fix', sno: $b.data('sno') }, null, 'json').done(function (r) {
            if (r && r.ok) $b.closest('tr').fadeOut(200, function () { $(this).remove(); });
            else { $b.prop('disabled', false); Swal.fire('Not fixed', (r && r.message) || 'Could not fix.', 'error'); }
        });
    });
    $(load);
})(jQuery);
</script>
