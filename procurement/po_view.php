<?php
include('../header.php');
include_once('functions/proc_functions.php');

$poId = (int) ($_GET['id'] ?? 0);
$po = $poId ? proc_row($krfconn, "SELECT * FROM proc_po WHERE po_id = ?", 'i', [$poId]) : null;
$items = $po ? proc_rows($krfconn, "SELECT * FROM proc_po_items WHERE po_id = ? ORDER BY line_no, po_item_id", 'i', [$poId]) : [];
$history = $po ? proc_rows($krfconn,
    "SELECT doc_type, doc_no, action, details, done_by, done_at FROM proc_history WHERE po_id = ? ORDER BY done_at, hist_id", 'i', [$poId]) : [];
$vendor = $po ? proc_row($mconn,
    "SELECT s.paytoname, s.gstno, s.supplieraddress, s.emailaddress, p.mobileno, p.city, p.state
     FROM supplier_authorizedperson s
     LEFT JOIN tbl_payto_master p ON p.sno = (SELECT MIN(p2.sno) FROM tbl_payto_master p2 WHERE p2.paytoid = s.paytoid)
     WHERE s.paytoid = ? LIMIT 1", 'i', [(int) $po['vendor_paytoid']]) : null;
$vprof = $po ? proc_row($krfconn, "SELECT contact_person, mobile FROM proc_vendor_profile WHERE paytoid = ?", 'i', [(int) $po['vendor_paytoid']]) : null;
$loc = $po ? proc_row($hrmconn, "SELECT LocationName FROM hrm_AttendanceLocationMaster WHERE sno = ?", 'i', [(int) $po['location_id']]) : null;
$proj = proc_row($mconn, "SELECT projectname, project_inchargepersonaddress, project_inchargeperson, project_inchargepersonmobile
                          FROM tbl_project_master WHERE projectid = ? LIMIT 1", 'i', [(int) $projectid]);

$received = 0.0;
foreach ($items as $it) {
    $received += (float) $it['received_qty'];
}
$st = $po['status'] ?? '';
$canApprove = $st === 'Draft';
$canCancel = in_array($st, ['Draft', 'Approved'], true) && $received == 0.0;
$canClose = $st === 'Partial';
$canReceive = in_array($st, ['Approved', 'Partial'], true);
$grns = $po ? proc_rows($krfconn,
    "SELECT grn_id, grn_no, grn_date, vendor_invoice_no, status, total_amount FROM proc_grn WHERE po_id = ? ORDER BY grn_date, grn_id",
    'i', [$poId]) : [];
$rets = $po ? proc_rows($krfconn,
    "SELECT return_id, return_no, return_date, status, total_amount FROM proc_return WHERE po_id = ? ORDER BY return_date, return_id",
    'i', [$poId]) : [];
$inter = ($po['tax_type'] ?? '') === 'INTER';
$k = urlencode($key);

// proc_words() / proc_amount_words() are in functions/proc_functions.php
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">

<div class="proc-page" id="poViewPage" data-po-id="<?php echo $poId; ?>">

<?php if (!$po): ?>
    <div class="proc-card proc-empty">Purchase order not found. <a href="po_list.php?k=<?php echo $k; ?>">Back to the list</a></div>
<?php else: ?>
    <div class="proc-head no-print">
        <div>
            <a class="proc-back no-print" href="po_list.php?k=<?php echo $k; ?>" title="Back to Purchase Orders"><i class="fa fa-arrow-left"></i> Back</a>
            <h4><?php echo proc_h($po['po_no']); ?>
                <span class="type-tag <?php echo ($po['order_type'] ?? 'ITEM') === 'SEED' ? 'seed' : 'item'; ?> ml-1"><?php echo ($po['order_type'] ?? 'ITEM') === 'SEED' ? '<i class="fa fa-leaf"></i> Seeds' : '<i class="fa fa-cubes"></i> Other items'; ?></span>
                <span class="proc-badge <?php echo proc_h(strtolower($st)); ?> ml-1"><?php echo proc_h(proc_status_text($st)); ?></span></h4>
            <div class="sub"><?php echo proc_h($po['vendor_name']); ?> &middot; Rs <?php echo number_format((float) $po['total_amount'], 2); ?></div>
        </div>
        <div class="head-actions">
            <?php $canEdit = in_array($st, ['Draft', 'Approved'], true) && empty($grns); // until the first goods receipt (also a cancelled one) ?>
            <?php if ($canEdit): ?>
                <a class="btn btn-light btn-sm" href="po_form.php?k=<?php echo $k; ?>&id=<?php echo $poId; ?>"
                   title="<?php echo $st === 'Approved' ? 'After editing, the order goes back to draft and must be approved again' : 'Change this order'; ?>"><i class="fa fa-pencil"></i> Edit</a>
            <?php endif; ?>
            <?php if ($canApprove): ?>
                <button type="button" class="btn btn-success btn-sm js-act" data-act="approve"><i class="fa fa-check"></i> Approve</button>
            <?php endif; ?>
            <?php if ($canCancel): ?>
                <button type="button" class="btn btn-outline-danger btn-sm js-act" data-act="cancel"><i class="fa fa-ban"></i> Cancel order</button>
            <?php endif; ?>
            <?php if ($canReceive): ?>
                <a class="btn btn-success btn-sm" href="grn_form.php?k=<?php echo $k; ?>&po_id=<?php echo $poId; ?>"><i class="fa fa-download"></i> Receive goods</a>
            <?php endif; ?>
            <?php if ($canClose): ?>
                <button type="button" class="btn btn-outline-secondary btn-sm js-act" data-act="close"><i class="fa fa-check"></i> Mark as completed (rest will not come)</button>
            <?php endif; ?>
            <button type="button" class="btn btn-light btn-sm js-pdf" title="Download as a PDF file"><i class="fa fa-file-pdf-o"></i> PDF</button>
            <button type="button" class="btn btn-proc btn-sm" onclick="window.print()"><i class="fa fa-print"></i> Print</button>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-9 mb-3">
            <div class="po-doc" id="poDoc" data-print>
                <div class="d-flex justify-content-between align-items-start flex-wrap mb-3" style="gap:1rem">
                    <div>
                        <div class="co-name"><?php echo proc_h($proj['projectname'] ?? $companyname); ?></div>
                        <?php $cg = proc_company_gst($krfconn); if ($cg['gstin']): ?><div class="small">GSTIN: <b><?php echo proc_h($cg['gstin']); ?></b> &middot; <?php echo proc_h($cg['state']); ?></div><?php endif; ?>
                        <div class="small text-muted" style="max-width:380px"><?php echo proc_h($proj['project_inchargepersonaddress'] ?? ''); ?></div>
                    </div>
                    <div class="text-right">
                        <h2>PURCHASE ORDER</h2>
                        <div class="font-monospace font-weight-bold"><?php echo proc_h($po['po_no']); ?></div>
                        <div class="small">Date: <?php echo date('d-m-Y', strtotime($po['po_date'])); ?></div>
                        <?php if ($st === 'Draft'): ?><div class="small text-danger font-weight-bold">DRAFT, not approved yet</div><?php endif; ?>
                        <?php if ($st === 'Cancelled'): ?><div class="small text-danger font-weight-bold">CANCELLED</div><?php endif; ?>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-md-6 mb-2">
                        <div class="box">
                            <div class="ttl">Vendor</div>
                            <div class="font-weight-bold"><?php echo proc_h($po['vendor_name']); ?></div>
                            <?php if ($po['vendor_gstno']): ?><div class="small">GSTIN: <b><?php echo proc_h($po['vendor_gstno']); ?></b></div><?php endif; ?>
                            <div class="small"><?php echo nl2br(proc_h($vendor['supplieraddress'] ?? '')); ?></div>
                            <div class="small"><?php echo proc_h(trim(($vendor['city'] ?? '') . ', ' . ($vendor['state'] ?? ''), ', ')); ?></div>
                            <?php $vm = $vprof['mobile'] ?? ($vendor['mobileno'] ?? ''); if ($vm || !empty($vprof['contact_person'])): ?>
                                <div class="small">Contact: <?php echo proc_h(trim(($vprof['contact_person'] ?? '') . ' ' . $vm)); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-6 mb-2">
                        <div class="box">
                            <div class="ttl">Deliver to</div>
                            <div class="font-weight-bold"><?php echo proc_h($loc['LocationName'] ?? ''); ?></div>
                            <div class="small">Expected delivery: <b><?php echo $po['expected_date'] ? date('d-m-Y', strtotime($po['expected_date'])) : '&mdash;'; ?></b></div>
                            <div class="small">Payment terms: <?php echo proc_h($po['payment_terms'] ?: '—'); ?></div>
                            <?php if (!empty($proj['project_inchargeperson'])): ?>
                                <div class="small">Contact: <?php echo proc_h($proj['project_inchargeperson'] . ' ' . ($proj['project_inchargepersonmobile'] ?? '')); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm lines mb-2">
                        <thead>
                            <tr>
                                <th>#</th><th>Item</th><th>HSN</th><th class="num">Quantity</th><th>Unit</th><th class="num">Price</th>
                                <th class="num">Discount %</th><th class="num">GST %</th><th class="num">Amount</th>
                                <?php if (!in_array($st, ['Draft', 'Cancelled'], true)): ?><th class="num no-print">Received</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $i => $it): ?>
                            <tr>
                                <td><?php echo $i + 1; ?></td>
                                <td><?php echo proc_h($it['item_name']); ?>
                                    <?php if ((float) $it['conversion_factor'] != 1): ?><div class="small text-muted">= <?php echo rtrim(rtrim(number_format((float) $it['base_qty'], 3), '0'), '.'); ?></div><?php endif; ?>
                                    <?php if ($it['remark']): ?><div class="small text-muted"><?php echo proc_h($it['remark']); ?></div><?php endif; ?></td>
                                <td class="small"><?php echo proc_h($it['hsn_code'] ?: '—'); ?></td>
                                <td class="num"><?php echo rtrim(rtrim(number_format((float) $it['qty'], 3), '0'), '.'); ?></td>
                                <td><?php echo proc_h($it['unit_name']); ?></td>
                                <td class="num"><?php echo number_format((float) $it['rate'], 2); ?></td>
                                <td class="num"><?php echo (float) $it['discount_pct'] ? rtrim(rtrim($it['discount_pct'], '0'), '.') : ''; ?></td>
                                <td class="num"><?php echo proc_qty($it['gst_pct']); ?></td>
                                <td class="num font-weight-bold"><?php echo number_format((float) $it['taxable_amount'], 2); ?></td>
                                <?php if (!in_array($st, ['Draft', 'Cancelled'], true)): ?>
                                    <td class="num no-print"><?php echo rtrim(rtrim(number_format((float) $it['received_qty'], 3), '0'), '.') ?: '0'; ?> / <?php echo rtrim(rtrim(number_format((float) $it['qty'], 3), '0'), '.'); ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ((float) $po['gst_amount'] > 0) {
                    echo proc_hsn_summary_html(array_map(function ($it) {
                        return ['hsn' => (string) $it['hsn_code'], 'rate' => (float) $it['gst_pct'], 'taxable' => (float) $it['taxable_amount'],
                            'cgst' => (float) $it['cgst_amount'], 'sgst' => (float) $it['sgst_amount'], 'igst' => (float) $it['igst_amount']];
                    }, $items), $inter);
                } ?>

                <div class="row">
                    <div class="col-md-7">
                        <div class="small mb-2"><b>Amount in words:</b> <?php echo proc_h(proc_amount_words((float) $po['total_amount'])); ?></div>
                        <?php if (trim((string) $po['terms']) !== ''): ?>
                            <div class="small"><b>Terms &amp; conditions</b><br><?php echo nl2br(proc_h($po['terms'])); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-5">
                        <table class="table table-sm tot mb-0">
                            <tr><td>Items total</td><td class="num"><?php echo number_format((float) $po['subtotal'], 2); ?></td></tr>
                            <?php if ((float) $po['discount_amount']): ?><tr><td>Discount</td><td class="num">- <?php echo number_format((float) $po['discount_amount'], 2); ?></td></tr><?php endif; ?>
                            <?php if ((float) $po['gst_amount'] > 0): ?>
                                <tr><td>Taxable value</td><td class="num"><?php echo number_format((float) $po['taxable_amount'], 2); ?></td></tr>
                                <?php if ($inter): ?><tr><td>IGST</td><td class="num"><?php echo number_format((float) $po['igst_amount'], 2); ?></td></tr>
                                <?php else: ?><tr><td>CGST</td><td class="num"><?php echo number_format((float) $po['cgst_amount'], 2); ?></td></tr>
                                <tr><td>SGST</td><td class="num"><?php echo number_format((float) $po['sgst_amount'], 2); ?></td></tr><?php endif; ?>
                            <?php endif; ?>
                            <?php if ((float) $po['other_charges']): ?><tr><td>Other charges</td><td class="num"><?php echo number_format((float) $po['other_charges'], 2); ?></td></tr><?php endif; ?>
                            <?php if ((float) $po['round_off']): ?><tr><td>Round off</td><td class="num"><?php echo number_format((float) $po['round_off'], 2); ?></td></tr><?php endif; ?>
                            <tr class="grand"><td>Total (&#8377;)</td><td class="num"><?php echo number_format((float) $po['total_amount'], 2); ?></td></tr>
                        </table>
                    </div>
                </div>

                <div class="row mt-2">
                    <div class="col-4"><div class="sign">Prepared by<br><b><?php echo proc_h($po['created_by']); ?></b></div></div>
                    <div class="col-4"><div class="sign">Approved by<br><b><?php echo proc_h($po['approved_by'] ?? ''); ?></b></div></div>
                    <div class="col-4"><div class="sign">Authorised signatory</div></div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 mb-3 no-print">
            <?php if ($grns): ?>
            <div class="proc-card p-3 mb-3">
                <div class="font-weight-bold mb-2">Deliveries received</div>
                <ul class="list-unstyled small mb-0">
                    <?php foreach ($grns as $gr): ?>
                        <li class="mb-1 d-flex justify-content-between" style="gap:.5rem">
                            <span><a class="font-monospace" href="grn_view.php?k=<?php echo $k; ?>&id=<?php echo (int) $gr['grn_id']; ?>"><?php echo proc_h($gr['grn_no']); ?></a>
                                <span class="muted"><?php echo date('d-m-Y', strtotime($gr['grn_date'])); ?></span>
                                <?php if ($gr['status'] === 'Cancelled'): ?><span class="proc-badge cancelled">Cancelled</span><?php endif; ?></span>
                            <span class="text-nowrap"><?php echo number_format((float) $gr['total_amount'], 2); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <?php if ($rets): ?>
            <div class="proc-card p-3 mb-3">
                <div class="font-weight-bold mb-2">Returned to vendor</div>
                <ul class="list-unstyled small mb-0">
                    <?php foreach ($rets as $rt): ?>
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
                <?php if (!$history): ?><div class="muted">No history yet.</div><?php endif; ?>
                <ul class="list-unstyled po-hist small mb-0">
                    <?php foreach ($history as $h): ?>
                        <li>
                            <span class="proc-badge <?php echo proc_h(['APPROVED' => 'approved', 'CANCELLED' => 'cancelled', 'CLOSED' => 'closed', 'RECEIVED' => 'received', 'RETURNED' => 'partial'][$h['action']] ?? 'draft'); ?>"><?php echo proc_h($h['action'] === 'CLOSED' ? 'COMPLETED' : $h['action']); ?></span>
                            <?php if ($h['doc_type'] !== 'PO'): ?><b><?php echo proc_h($h['doc_no']); ?></b><?php endif; ?>
                            <div><?php echo proc_h($h['details']); ?></div>
                            <div class="muted"><?php echo proc_h($h['done_by']); ?> &middot; <?php echo date('d-m-Y H:i', strtotime($h['done_at'])); ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if (!empty($po['remarks'])): ?>
                    <hr><div class="small"><b>Note for our team</b><br><?php echo nl2br(proc_h($po['remarks'])); ?></div>
                <?php endif; ?>
                <?php if (!empty($po['close_reason'])): ?>
                    <hr><div class="small"><b>Why it was <?php echo $st === "Closed" ? "marked completed" : "cancelled"; ?></b><br><?php echo proc_h($po['close_reason']); ?></div>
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
    var id = $('#poViewPage').data('po-id');
    var no = <?php echo json_encode($po['po_no'] ?? ''); ?>;
    var cfg = {
        approve: ['Approve order ' + no + '?', 'You can then receive the goods. The order can still be edited until goods are received (it then needs approval again).', 'Approve', null],
        cancel: ['Cancel order ' + no + '?', 'The order stays in the list, marked Cancelled.', 'Cancel order', 'Why are you cancelling?'],
        close: ['Mark order ' + no + ' as completed?', 'Use this when the rest of the goods will not come. They will no longer be waited for.', 'Mark as completed', 'Why will the rest not come?']
    };
    $('.js-act').on('click', function () {
        var act = $(this).data('act'), c = cfg[act];
        P.confirm(c[0], c[1], c[2], c[3] ? { input: c[3], inputRequired: true, icon: act === 'approve' ? 'question' : 'warning' } : null)
            .then(function (reason) {
                P.post('ajax/po_ajax.php', { action: act, po_id: id, reason: reason || '' }).then(function (res) {
                    Swal.fire({ icon: 'success', title: res.message, timer: 1400, showConfirmButton: false })
                        .then(function () { window.location.reload(); });
                }, function (msg) { P.error(msg, 'Something went wrong'); });
            });
    });
})(jQuery, window.Proc);
</script>
