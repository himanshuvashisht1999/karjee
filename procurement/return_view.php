<?php
include('../header.php');
include_once('functions/proc_functions.php');

$retId = (int) ($_GET['id'] ?? 0);
$r = $retId ? proc_row($krfconn, "SELECT * FROM proc_return WHERE return_id = ?", 'i', [$retId]) : null;
$g = $r ? proc_row($krfconn, "SELECT grn_id, grn_no, grn_date, vendor_invoice_no, vendor_invoice_date, tax_type FROM proc_grn WHERE grn_id = ?", 'i', [(int) $r['grn_id']]) : null;
$po = $r ? proc_row($krfconn, "SELECT po_id, po_no, po_date, vendor_name, vendor_gstno, tax_type FROM proc_po WHERE po_id = ?", 'i', [(int) $r['po_id']]) : null;
$items = $r ? proc_rows($krfconn,
    "SELECT ri.*, pi.item_name, COALESCE(NULLIF(ri.hsn_code, ''), pi.hsn_code) AS hsn_code, pi.unit_name, gi.batch_no
     FROM proc_return_items ri JOIN proc_po_items pi ON pi.po_item_id = ri.po_item_id
     LEFT JOIN proc_grn_items gi ON gi.grn_item_id = ri.grn_item_id
     WHERE ri.return_id = ? ORDER BY pi.line_no, ri.return_item_id", 'i', [$retId]) : [];
$history = $r ? proc_rows($krfconn,
    "SELECT action, details, done_by, done_at FROM proc_history WHERE doc_type = 'PRN' AND doc_id = ? ORDER BY done_at, hist_id", 'i', [$retId]) : [];
$vendor = $r ? proc_row($mconn, "SELECT supplieraddress FROM supplier_authorizedperson WHERE paytoid = ? LIMIT 1", 'i', [(int) $r['vendor_paytoid']]) : null;
$locs = proc_locations($hrmconn);
$proj = proc_row($mconn, "SELECT projectname, project_inchargepersonaddress FROM tbl_project_master WHERE projectid = ? LIMIT 1", 'i', [(int) $projectid]);
$inter = (($g['tax_type'] ?? '') ?: ($po['tax_type'] ?? '')) === 'INTER';
$k = urlencode($key);
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">

<div class="proc-page" id="retViewPage" data-return-id="<?php echo $retId; ?>">

<?php if (!$r): ?>
    <div class="proc-card proc-empty">Return not found. <a href="return_list.php?k=<?php echo $k; ?>">Back to the list</a></div>
<?php else: ?>
    <div class="proc-head no-print">
        <div>
            <a class="proc-back no-print" href="return_list.php?k=<?php echo $k; ?>" title="Back to Returns"><i class="fa fa-arrow-left"></i> Back</a>
            <h4><?php echo proc_h($r['return_no']); ?>
                <span class="proc-badge <?php echo proc_h(strtolower($r['status'])); ?> ml-1"><?php echo proc_h(proc_status_text($r['status'])); ?></span></h4>
            <div class="sub"><?php echo proc_h($po['vendor_name']); ?> &middot; from
                <a href="grn_view.php?k=<?php echo $k; ?>&id=<?php echo (int) $g['grn_id']; ?>"><?php echo proc_h($g['grn_no']); ?></a> /
                <a href="po_view.php?k=<?php echo $k; ?>&id=<?php echo (int) $po['po_id']; ?>"><?php echo proc_h($po['po_no']); ?></a></div>
        </div>
        <div class="head-actions">
            <?php if ($r['status'] === 'Posted'): ?>
                <button type="button" class="btn btn-outline-danger btn-sm" id="btnCancel"><i class="fa fa-ban"></i> Cancel this return</button>
            <?php endif; ?>
            <button type="button" class="btn btn-light btn-sm js-pdf" title="Download as a PDF file"><i class="fa fa-file-pdf-o"></i> PDF</button>
            <button type="button" class="btn btn-proc btn-sm" onclick="window.print()"><i class="fa fa-print"></i> Print debit note</button>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-9 mb-3">
            <div class="po-doc" data-print>
                <div class="d-flex justify-content-between align-items-start flex-wrap mb-3" style="gap:1rem">
                    <div>
                        <div class="co-name"><?php echo proc_h($proj['projectname'] ?? $companyname); ?></div>
                        <?php $cg = proc_company_gst($krfconn); if ($cg['gstin']): ?><div class="small">GSTIN: <b><?php echo proc_h($cg['gstin']); ?></b> &middot; <?php echo proc_h($cg['state']); ?></div><?php endif; ?>
                        <div class="small text-muted" style="max-width:380px"><?php echo proc_h($proj['project_inchargepersonaddress'] ?? ''); ?></div>
                    </div>
                    <div class="text-right">
                        <h2>PURCHASE RETURN / DEBIT NOTE</h2>
                        <div class="font-monospace font-weight-bold"><?php echo proc_h($r['return_no']); ?></div>
                        <div class="small">Date: <?php echo date('d-m-Y', strtotime($r['return_date'])); ?></div>
                        <?php if ($r['debit_note_no']): ?><div class="small">Debit note no.: <b><?php echo proc_h($r['debit_note_no']); ?></b></div><?php endif; ?>
                        <?php if ($r['status'] === 'Cancelled'): ?><div class="small text-danger font-weight-bold">CANCELLED</div><?php endif; ?>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-md-6 mb-2">
                        <div class="box">
                            <div class="ttl">Returned to</div>
                            <div class="font-weight-bold"><?php echo proc_h($po['vendor_name']); ?></div>
                            <?php if ($po['vendor_gstno']): ?><div class="small">GSTIN: <b><?php echo proc_h($po['vendor_gstno']); ?></b></div><?php endif; ?>
                            <div class="small"><?php echo nl2br(proc_h($vendor['supplieraddress'] ?? '')); ?></div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-2">
                        <div class="box">
                            <div class="ttl">Against</div>
                            <div class="small">GRN <b><?php echo proc_h($g['grn_no']); ?></b> dated <?php echo date('d-m-Y', strtotime($g['grn_date'])); ?></div>
                            <div class="small">PO <b><?php echo proc_h($po['po_no']); ?></b> dated <?php echo date('d-m-Y', strtotime($po['po_date'])); ?></div>
                            <?php if ($g['vendor_invoice_no']): ?><div class="small">Your invoice <b><?php echo proc_h($g['vendor_invoice_no']); ?></b>
                                <?php if ($g['vendor_invoice_date']): ?> dated <?php echo date('d-m-Y', strtotime($g['vendor_invoice_date'])); ?><?php endif; ?></div><?php endif; ?>
                            <div class="small">Dispatched from: <?php echo proc_h($locs[(int) $r['location_id']] ?? ''); ?></div>
                        </div>
                    </div>
                </div>

                <div class="small mb-2"><b>Reason:</b> <?php echo proc_h($r['reason']); ?></div>

                <div class="table-responsive">
                    <table class="table table-sm lines mb-2">
                        <thead>
                            <tr><th>#</th><th>Item</th><th>HSN</th><th>Batch</th><th class="num">Quantity</th><th>Unit</th><th class="num">Price</th>
                                <th class="num">GST %</th><th class="num">Amount</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $i => $it): ?>
                            <tr>
                                <td><?php echo $i + 1; ?></td>
                                <td><?php echo proc_h($it['item_name']); ?><?php if ($it['reason']): ?><div class="small text-muted"><?php echo proc_h($it['reason']); ?></div><?php endif; ?></td>
                                <td class="small"><?php echo proc_h($it['hsn_code'] ?: '—'); ?></td>
                                <td><?php echo proc_h($it['batch_no']); ?></td>
                                <td class="num"><?php echo proc_qty($it['qty']); ?></td>
                                <td><?php echo proc_h($it['unit_name']); ?></td>
                                <td class="num"><?php echo number_format((float) $it['rate'], 2); ?></td>
                                <td class="num"><?php echo proc_qty($it['gst_pct']); ?></td>
                                <td class="num font-weight-bold"><?php echo number_format((float) $it['taxable_amount'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ((float) $r['gst_amount'] > 0) {
                    echo proc_hsn_summary_html(array_map(function ($it) {
                        return ['hsn' => (string) $it['hsn_code'], 'rate' => (float) $it['gst_pct'], 'taxable' => (float) $it['taxable_amount'],
                            'cgst' => (float) $it['cgst_amount'], 'sgst' => (float) $it['sgst_amount'], 'igst' => (float) $it['igst_amount']];
                    }, $items), $inter);
                } ?>

                <div class="row">
                    <div class="col-md-7 small">
                        <div class="mb-2"><b>Amount in words:</b> <?php echo proc_h(proc_amount_words((float) $r['total_amount'])); ?></div>
                        <?php if (trim((string) $r['remarks']) !== ''): ?><b>Remarks</b><br><?php echo nl2br(proc_h($r['remarks'])); ?><?php endif; ?>
                        <?php if ($r['status'] === 'Cancelled'): ?>
                            <div class="text-danger mt-2"><b>Cancelled</b> by <?php echo proc_h($r['cancelled_by']); ?> on <?php echo date('d-m-Y H:i', strtotime($r['cancelled_at'])); ?>: <?php echo proc_h($r['cancel_reason']); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-5">
                        <table class="table table-sm tot mb-0">
                            <?php if ((float) $r['gst_amount'] > 0): ?>
                                <tr><td>Taxable value</td><td class="num"><?php echo number_format((float) $r['taxable_amount'], 2); ?></td></tr>
                                <?php if ($inter): ?><tr><td>IGST</td><td class="num"><?php echo number_format((float) $r['igst_amount'], 2); ?></td></tr>
                                <?php else: ?><tr><td>CGST</td><td class="num"><?php echo number_format((float) $r['cgst_amount'], 2); ?></td></tr>
                                <tr><td>SGST</td><td class="num"><?php echo number_format((float) $r['sgst_amount'], 2); ?></td></tr><?php endif; ?>
                            <?php endif; ?>
                            <tr class="grand"><td>Amount to be debited (&#8377;)</td><td class="num"><?php echo number_format((float) $r['total_amount'], 2); ?></td></tr>
                        </table>
                    </div>
                </div>

                <div class="row mt-2">
                    <div class="col-4"><div class="sign">Prepared by<br><b><?php echo proc_h($r['created_by']); ?></b></div></div>
                    <div class="col-4"><div class="sign">Store in-charge</div></div>
                    <div class="col-4"><div class="sign">Received by (vendor)</div></div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 mb-3 no-print">
            <div class="proc-card p-3">
                <div class="font-weight-bold mb-2">What happened</div>
                <ul class="list-unstyled po-hist small mb-0">
                    <?php foreach ($history as $h): ?>
                        <li><span class="proc-badge <?php echo $h['action'] === 'CANCELLED' ? 'cancelled' : 'partial'; ?>"><?php echo proc_h($h['action']); ?></span>
                            <div><?php echo proc_h($h['details']); ?></div>
                            <div class="muted"><?php echo proc_h($h['done_by']); ?> &middot; <?php echo date('d-m-Y H:i', strtotime($h['done_at'])); ?></div></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
<?php endif; ?>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script src="<?php echo proc_asset('js/proc_pdf.js'); ?>"></script>
<script>
(function ($, P) {
    $('#btnCancel').on('click', function () {
        P.confirm('Cancel <?php echo proc_h($r['return_no'] ?? ''); ?>?', 'The returned goods will be put back into stock.', 'Cancel return',
            { input: 'Why are you cancelling?', inputRequired: true, icon: 'warning' })
            .then(function (reason) {
                P.post('ajax/return_ajax.php', { action: 'cancel', return_id: $('#retViewPage').data('return-id'), reason: reason })
                    .then(function (res) {
                        Swal.fire({ icon: 'success', title: res.message, timer: 1500, showConfirmButton: false })
                            .then(function () { window.location.reload(); });
                    }, function (msg) { P.error(msg, 'Something went wrong'); });
            });
    });
})(jQuery, window.Proc);
</script>
