<?php
include('../header.php');
include_once('functions/proc_functions.php');

$grnId = (int) ($_GET['id'] ?? 0);
$g = $grnId ? proc_row($krfconn, "SELECT * FROM proc_grn WHERE grn_id = ?", 'i', [$grnId]) : null;
$po = $g ? proc_row($krfconn, "SELECT po_id, po_no, po_date, vendor_name, vendor_gstno, status, tax_type FROM proc_po WHERE po_id = ?", 'i', [(int) $g['po_id']]) : null;
$items = $g ? proc_rows($krfconn,
    "SELECT gi.*, pi.item_name, COALESCE(NULLIF(gi.hsn_code, ''), pi.hsn_code) AS hsn_code, pi.unit_name, pi.qty AS ordered_qty, m.base_uom
     FROM proc_grn_items gi
     JOIN proc_po_items pi ON pi.po_item_id = gi.po_item_id
     LEFT JOIN inventory_purchase_item_master m ON m.item_id = gi.item_id
     WHERE gi.grn_id = ? ORDER BY pi.line_no, gi.grn_item_id", 'i', [$grnId]) : [];
$history = $g ? proc_rows($krfconn,
    "SELECT action, details, done_by, done_at FROM proc_history WHERE doc_type = 'GRN' AND doc_id = ? ORDER BY done_at, hist_id", 'i', [$grnId]) : [];
$locs = proc_locations($hrmconn);
$proj = proc_row($mconn, "SELECT projectname, project_inchargepersonaddress FROM tbl_project_master WHERE projectid = ? LIMIT 1", 'i', [(int) $projectid]);
$returned = 0.0;
$rejected = 0.0;
foreach ($items as $it) {
    $returned += (float) $it['returned_qty'];
    $rejected += (float) $it['rejected_qty'];
}
$canCancel = $g && $g['status'] === 'Posted' && $returned == 0.0 && ($po['status'] ?? '') !== 'Closed';
$canEdit = $g && $g['status'] === 'Posted' && $returned == 0.0;   // nothing returned yet; stock is checked when saving
$accepted = 0.0;
foreach ($items as $it) {
    $accepted += (float) $it['accepted_qty'];
}
$canReturn = $g && $g['status'] === 'Posted' && $accepted - $returned > 0.0005;
$returns = $g ? proc_rows($krfconn,
    "SELECT return_id, return_no, return_date, status, total_amount FROM proc_return WHERE grn_id = ? ORDER BY return_date, return_id",
    'i', [$grnId]) : [];
$k = urlencode($key);
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">

<div class="proc-page" id="grnViewPage" data-grn-id="<?php echo $grnId; ?>">

<?php if (!$g): ?>
    <div class="proc-card proc-empty">GRN not found. <a href="grn_list.php?k=<?php echo $k; ?>">Back to the list</a></div>
<?php else: ?>
    <div class="proc-head no-print">
        <div>
            <a class="proc-back no-print" href="grn_list.php?k=<?php echo $k; ?>" title="Back to Goods Received"><i class="fa fa-arrow-left"></i> Back</a>
            <h4><?php echo proc_h($g['grn_no']); ?>
                <span class="proc-badge <?php echo proc_h(strtolower($g['status'])); ?> ml-1"><?php echo proc_h(proc_status_text($g['status'])); ?></span></h4>
            <div class="sub"><?php echo proc_h($po['vendor_name']); ?> &middot; for order <a href="po_view.php?k=<?php echo $k; ?>&id=<?php echo (int) $po['po_id']; ?>"><?php echo proc_h($po['po_no']); ?></a> (order is <?php echo proc_h(strtolower(proc_status_text($po['status']))); ?>)</div>
        </div>
        <div class="head-actions">
            <?php if (in_array($po['status'], ['Approved', 'Partial'], true)): ?>
                <a class="btn btn-light btn-sm" href="grn_form.php?k=<?php echo $k; ?>&po_id=<?php echo (int) $po['po_id']; ?>"><i class="fa fa-plus"></i> Receive more for this order</a>
            <?php endif; ?>
            <?php if ($canReturn): ?>
                <a class="btn btn-light btn-sm" href="return_form.php?k=<?php echo $k; ?>&grn_id=<?php echo $grnId; ?>"><i class="fa fa-undo"></i> Return goods to vendor</a>
            <?php endif; ?>
            <?php if ($canCancel): ?>
                <button type="button" class="btn btn-outline-danger btn-sm" id="btnCancel"><i class="fa fa-ban"></i> Cancel this receipt</button>
            <?php endif; ?>
            <?php if ($canEdit): ?><a class="btn btn-light btn-sm" href="grn_form.php?k=<?php echo $k; ?>&id=<?php echo (int) $g['grn_id']; ?>" title="Correct the quantities or details of this receipt"><i class="fa fa-pencil"></i> Edit</a><?php endif; ?>
            <button type="button" class="btn btn-light btn-sm js-pdf" title="Download as a PDF file"><i class="fa fa-file-pdf-o"></i> PDF</button>
            <button type="button" class="btn btn-proc btn-sm" onclick="window.print()"><i class="fa fa-print"></i> Print</button>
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
                        <h2>GOODS RECEIPT NOTE</h2>
                        <div class="font-monospace font-weight-bold"><?php echo proc_h($g['grn_no']); ?></div>
                        <div class="small">Date: <?php echo date('d-m-Y', strtotime($g['grn_date'])); ?></div>
                        <?php if ($g['status'] === 'Cancelled'): ?><div class="small text-danger font-weight-bold">CANCELLED</div><?php endif; ?>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-md-6 mb-2">
                        <div class="box">
                            <div class="ttl">Vendor</div>
                            <div class="font-weight-bold"><?php echo proc_h($po['vendor_name']); ?></div>
                            <?php if ($po['vendor_gstno']): ?><div class="small">GSTIN: <b><?php echo proc_h($po['vendor_gstno']); ?></b></div><?php endif; ?>
                            <div class="small">Vendor bill / challan: <b><?php echo proc_h($g['vendor_invoice_no'] ?: '—'); ?></b>
                                <?php if ($g['vendor_invoice_date']): ?> dated <?php echo date('d-m-Y', strtotime($g['vendor_invoice_date'])); ?><?php endif; ?></div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-2">
                        <div class="box">
                            <div class="ttl">Received at</div>
                            <div class="font-weight-bold"><?php echo proc_h($locs[(int) $g['location_id']] ?? ''); ?></div>
                            <div class="small">PO: <b><?php echo proc_h($po['po_no']); ?></b> dated <?php echo date('d-m-Y', strtotime($po['po_date'])); ?></div>
                            <?php if ($g['vehicle_no'] || $g['transporter']): ?>
                                <div class="small">Vehicle: <?php echo proc_h(trim($g['vehicle_no'] . ' ' . ($g['transporter'] ? '(' . $g['transporter'] . ')' : ''))); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm lines mb-2">
                        <thead>
                            <tr>
                                <th>#</th><th>Item</th><th>HSN</th><th>Unit</th><th class="num">Received</th><th class="num">Accepted</th><th class="num">Rejected</th>
                                <th>Batch / expiry</th><th class="num">Price</th><th class="num">GST %</th><th class="num">Amount</th>
                                <?php if ($returned > 0): ?><th class="num">Returned</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $i => $it): ?>
                            <tr>
                                <td><?php echo $i + 1; ?></td>
                                <td><?php echo proc_h($it['item_name']); ?>
                                    <?php if ((float) $it['conversion_factor'] != 1): ?><div class="small text-muted">Stock added: <?php echo proc_qty($it['accepted_base_qty']) . ' ' . proc_h($it['base_uom']); ?></div><?php endif; ?>
                                    <?php if ($it['reject_reason']): ?><div class="small text-danger">Rejected: <?php echo proc_h($it['reject_reason']); ?></div><?php endif; ?>
                                    <?php if (trim((string) ($it['remark'] ?? '')) !== ''): ?><div class="small text-muted">Note: <?php echo proc_h($it['remark']); ?></div><?php endif; ?></td>
                                <td class="small"><?php echo proc_h($it['hsn_code'] ?: '—'); ?></td>
                                <td><?php echo proc_h($it['unit_name']); ?></td>
                                <td class="num"><?php echo proc_qty($it['received_qty']); ?></td>
                                <td class="num font-weight-bold"><?php echo proc_qty($it['accepted_qty']); ?></td>
                                <td class="num<?php echo (float) $it['rejected_qty'] > 0 ? ' text-danger' : ''; ?>"><?php echo (float) $it['rejected_qty'] > 0 ? proc_qty($it['rejected_qty']) : ''; ?></td>
                                <td class="small"><?php echo proc_h($it['batch_no']); ?><?php if ($it['expiry_date']): ?><br>Exp <?php echo date('d-m-Y', strtotime($it['expiry_date'])); ?><?php endif; ?></td>
                                <td class="num"><?php echo number_format((float) $it['rate'], 2); ?></td>
                                <td class="num"><?php echo proc_qty($it['gst_pct']); ?></td>
                                <td class="num"><?php echo number_format((float) $it['taxable_amount'], 2); ?></td>
                                <?php if ($returned > 0): ?><td class="num"><?php echo (float) $it['returned_qty'] > 0 ? proc_qty($it['returned_qty']) : ''; ?></td><?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php $gInter = ($g['tax_type'] ?: $po['tax_type']) === 'INTER';
                if ((float) $g['gst_amount'] > 0) {
                    echo proc_hsn_summary_html(array_map(function ($it) {
                        return ['hsn' => (string) $it['hsn_code'], 'rate' => (float) $it['gst_pct'], 'taxable' => round((float) $it['taxable_amount'] - (float) $it['discount_amount'], 2),
                            'cgst' => (float) $it['cgst_amount'], 'sgst' => (float) $it['sgst_amount'], 'igst' => (float) $it['igst_amount']];
                    }, array_filter($items, function ($it) { return (float) $it['accepted_qty'] > 0; })), $gInter);
                } ?>

                <div class="row">
                    <div class="col-md-7 small">
                        <div class="mb-2"><b>Amount in words:</b> <?php echo proc_h(proc_amount_words((float) $g['total_amount'])); ?></div>
                        <?php if (trim((string) $g['remarks']) !== ''): ?><b>Remarks</b><br><?php echo nl2br(proc_h($g['remarks'])); ?><?php endif; ?>
                        <?php if ($g['status'] === 'Cancelled'): ?>
                            <div class="text-danger mt-2"><b>Cancelled</b> by <?php echo proc_h($g['cancelled_by']); ?> on <?php echo date('d-m-Y H:i', strtotime($g['cancelled_at'])); ?>: <?php echo proc_h($g['cancel_reason']); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-5">
                        <table class="table table-sm tot mb-0">
                            <?php if ((float) ($g['discount_amount'] ?? 0) > 0 || (float) $g['gst_amount'] > 0): ?>
                            <tr><td>Subtotal (&#8377;)</td><td class="num"><?php echo number_format((float) $g['subtotal'], 2); ?></td></tr>
                            <tr><td>Discount<?php echo ($g['discount_type'] ?? '') === 'PCT' ? ' (' . proc_qty($g['discount_value']) . ' %)' : ''; ?> (&#8377;)</td>
                                <td class="num text-danger">- <?php echo number_format((float) $g['discount_amount'], 2); ?></td></tr>
                            <?php endif; ?>
                            <?php if ((float) $g['gst_amount'] > 0): ?>
                                <tr><td>Taxable value</td><td class="num"><?php echo number_format((float) $g['taxable_amount'], 2); ?></td></tr>
                                <?php if ($gInter): ?><tr><td>IGST</td><td class="num"><?php echo number_format((float) $g['igst_amount'], 2); ?></td></tr>
                                <?php else: ?><tr><td>CGST</td><td class="num"><?php echo number_format((float) $g['cgst_amount'], 2); ?></td></tr>
                                <tr><td>SGST</td><td class="num"><?php echo number_format((float) $g['sgst_amount'], 2); ?></td></tr><?php endif; ?>
                            <?php endif; ?>
                            <?php if ((float) ($g['round_off'] ?? 0) != 0): ?><tr><td>Round off</td><td class="num"><?php echo number_format((float) $g['round_off'], 2); ?></td></tr><?php endif; ?>
                            <tr class="grand"><td><?php echo (float) $g['gst_amount'] > 0 ? 'Bill total' : 'Value of accepted goods'; ?> (&#8377;)</td><td class="num"><?php echo number_format((float) $g['total_amount'], 2); ?></td></tr>
                        </table>
                    </div>
                </div>

                <div class="row mt-2">
                    <div class="col-4"><div class="sign">Received by<br><b><?php echo proc_h($g['created_by']); ?></b></div></div>
                    <div class="col-4"><div class="sign">Checked by</div></div>
                    <div class="col-4"><div class="sign">Store in-charge</div></div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 mb-3 no-print">
            <?php if ($returns): ?>
            <div class="proc-card p-3 mb-3">
                <div class="font-weight-bold mb-2">Returned to vendor</div>
                <ul class="list-unstyled small mb-0">
                    <?php foreach ($returns as $rt): ?>
                        <li class="mb-1 d-flex justify-content-between" style="gap:.5rem">
                            <span><a class="font-monospace" href="return_view.php?k=<?php echo $k; ?>&id=<?php echo (int) $rt['return_id']; ?>"><?php echo proc_h($rt['return_no']); ?></a>
                                <span class="muted"><?php echo date('d-m-Y', strtotime($rt['return_date'])); ?></span>
                                <?php if ($rt['status'] === 'Cancelled'): ?><span class="proc-badge cancelled">Cancelled</span><?php endif; ?></span>
                            <span class="text-nowrap"><?php echo number_format((float) $rt['total_amount'], 2); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <div class="proc-card p-3">
                <div class="font-weight-bold mb-2">What happened</div>
                <ul class="list-unstyled po-hist small mb-0">
                    <?php foreach ($history as $h): ?>
                        <li><span class="proc-badge <?php echo $h['action'] === 'CANCELLED' ? 'cancelled' : 'received'; ?>"><?php echo proc_h($h['action']); ?></span>
                            <div><?php echo proc_h($h['details']); ?></div>
                            <div class="muted"><?php echo proc_h($h['done_by']); ?> &middot; <?php echo date('d-m-Y H:i', strtotime($h['done_at'])); ?></div></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($g['status'] === 'Posted' && !$canCancel): ?>
                    <hr><div class="small muted"><?php echo $returned > 0 ? 'Some goods from this delivery were returned, so it cannot be cancelled. Cancel the return first.' : 'The order is closed, so this delivery cannot be cancelled.'; ?></div>
                <?php endif; ?>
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
        P.confirm('Cancel <?php echo proc_h($g['grn_no'] ?? ''); ?>?',
            'The accepted quantity will be taken out of stock again, and the order will wait for it again.', 'Cancel receipt',
            { input: 'Why are you cancelling?', inputRequired: true, icon: 'warning' })
            .then(function (reason) {
                P.post('ajax/grn_ajax.php', { action: 'cancel', grn_id: $('#grnViewPage').data('grn-id'), reason: reason })
                    .then(function (res) {
                        Swal.fire({ icon: 'success', title: res.message, timer: 1500, showConfirmButton: false })
                            .then(function () { window.location.reload(); });
                    }, function (msg) { P.error(msg, 'Something went wrong'); });
            });
    });
})(jQuery, window.Proc);
</script>
