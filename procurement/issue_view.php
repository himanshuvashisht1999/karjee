<?php
include('../header.php');
include_once('functions/proc_functions.php');

$issueId = (int) ($_GET['id'] ?? 0);
$is = $issueId ? proc_row($krfconn, "SELECT * FROM proc_issue WHERE issue_id = ?", 'i', [$issueId]) : null;
$items = $is ? proc_rows($krfconn, "SELECT * FROM proc_issue_items WHERE issue_id = ? ORDER BY issue_item_id", 'i', [$issueId]) : [];
$history = $is ? proc_rows($krfconn,
    "SELECT action, details, done_by, done_at FROM proc_history WHERE doc_type = 'ISS' AND doc_id = ? ORDER BY done_at, hist_id", 'i', [$issueId]) : [];
$locs = proc_locations($hrmconn);
$proj = proc_row($mconn, "SELECT projectname, project_inchargepersonaddress FROM tbl_project_master WHERE projectid = ? LIMIT 1", 'i', [(int) $projectid]);
$withPerson = 0.0;
// Each line keeps its own store (one slip can take from several stores); old lines use the slip's store
$lineStore = function ($it) use ($is, $locs) {
    $id = (int) ($it['location_id'] ?: ($is['location_id'] ?? 0));
    return $locs[$id] ?? ('Store ' . $id);
};
$storeNames = [];
foreach ($items as $it) {
    $storeNames[$lineStore($it)] = true;
}
$storeNames = array_keys($storeNames);
// Give at: where each line was taken to and used
$lineGiveAt = function ($it) use ($is, $locs) {
    $id = (int) ($it['to_location_id'] ?: ($is['to_location_id'] ?? 0));
    return $id ? ($locs[$id] ?? ('Store ' . $id)) : '';
};
$giveAtNames = [];
foreach ($items as $it) {
    if ($lineGiveAt($it) !== '') {
        $giveAtNames[$lineGiveAt($it)] = true;
    }
}
$giveAtNames = array_keys($giveAtNames);
$manyGiveAt = count($giveAtNames) > 1;
$manyStores = count($storeNames) > 1;
foreach ($items as $it) {
    $withPerson += (float) $it['qty'] - (float) $it['returned_qty'];
}
$posted = $is && $is['status'] === 'Posted';
$k = urlencode($key);
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">

<div class="proc-page" id="issViewPage" data-issue-id="<?php echo $issueId; ?>">

<?php if (!$is): ?>
    <div class="proc-card proc-empty">Issue not found. <a href="issue_list.php?k=<?php echo $k; ?>">Back to the list</a></div>
<?php else: ?>
    <div class="proc-head no-print">
        <div>
            <a class="proc-back no-print" href="issue_list.php?k=<?php echo $k; ?>" title="Back to Stock Issued to Staff"><i class="fa fa-arrow-left"></i> Back</a>
            <h4><?php echo proc_h($is['issue_no']); ?>
                <span class="proc-badge <?php echo proc_h(strtolower($is['status'])); ?> ml-1"><?php echo proc_h(proc_status_text($is['status'])); ?></span></h4>
            <div class="sub">To <?php echo proc_h($is['employee_name']); ?><?php echo $giveAtNames ? ' at ' . proc_h(implode(', ', $giveAtNames)) : ''; ?> &middot; <?php echo proc_h($is['purpose']); ?></div>
        </div>
        <div class="head-actions">
            <?php if ($posted && $withPerson > 0): ?>
                <button type="button" class="btn btn-outline-success btn-sm" id="btnReturn"><i class="fa fa-reply"></i> Return unused stock to store</button>
                <button type="button" class="btn btn-outline-danger btn-sm" id="btnCancel"><i class="fa fa-ban"></i> Cancel this slip</button>
            <?php endif; ?>
            <button type="button" class="btn btn-light btn-sm js-pdf" title="Download as a PDF file"><i class="fa fa-file-pdf-o"></i> PDF</button>
            <button type="button" class="btn btn-proc btn-sm" onclick="window.print()"><i class="fa fa-print"></i> Print slip</button>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-9 mb-3">
            <div class="po-doc" data-print>
                <div class="d-flex justify-content-between align-items-start flex-wrap mb-3" style="gap:1rem">
                    <div>
                        <div class="co-name"><?php echo proc_h($proj['projectname'] ?? $companyname); ?></div>
                        <div class="small text-muted" style="max-width:380px"><?php echo proc_h($proj['project_inchargepersonaddress'] ?? ''); ?></div>
                    </div>
                    <div class="text-right">
                        <h2>STOCK ISSUE SLIP</h2>
                        <div class="font-monospace font-weight-bold"><?php echo proc_h($is['issue_no']); ?></div>
                        <div class="small">Date: <?php echo date('d-m-Y', strtotime($is['issue_date'])); ?></div>
                        <?php if (!$posted): ?><div class="small text-danger font-weight-bold">CANCELLED</div><?php endif; ?>
                    </div>
                </div>
                <div class="row mb-3">
                    <div class="col-md-6 mb-2"><div class="box">
                        <div class="ttl">Issued to</div>
                        <div class="font-weight-bold"><?php echo proc_h($is['employee_name']); ?></div>
                        <div class="small">Employee ID: <?php echo (int) $is['employee_id']; ?></div>
                    </div></div>
                    <div class="col-md-6 mb-2"><div class="box">
                        <div class="ttl">Details</div>
                        <div class="small">From store: <b><?php echo proc_h(implode(', ', $storeNames)); ?></b></div>
                        <?php if ($giveAtNames): ?><div class="small">Used at: <b><?php echo proc_h(implode(', ', $giveAtNames)); ?></b></div><?php endif; ?>
                        <div class="small">Purpose: <b><?php echo proc_h($is['purpose']); ?></b></div>
                        <?php if ($is['stockorder_no']): ?><div class="small">Batch: <b><?php echo proc_h($is['stockorder_no']); ?></b></div><?php endif; ?>
                    </div></div>
                </div>
                <table class="table table-sm lines mb-2">
                    <thead><tr><th>#</th><th>Item</th><th>From store</th><?php if ($manyGiveAt): ?><th>Used at</th><?php endif; ?><th class="num">Issued</th><th>Unit</th><th class="num">Returned to store</th><th class="num">With staff / used</th><th>Note</th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $i => $it): $left = (float) $it['qty'] - (float) $it['returned_qty']; ?>
                        <tr>
                            <td><?php echo $i + 1; ?></td>
                            <td><?php echo proc_h($it['item_name']); ?><?php if (!empty($it['stockorder_no']) && $it['stockorder_no'] !== $is['stockorder_no']): ?><div class="small text-muted">Batch <?php echo proc_h($it['stockorder_no']); ?></div><?php endif; ?></td>
                            <td><?php echo proc_h($lineStore($it)); ?></td>
                            <?php if ($manyGiveAt): ?><td><?php echo proc_h($lineGiveAt($it)); ?></td><?php endif; ?>
                            <td class="num font-weight-bold"><?php echo proc_qty($it['qty']); ?></td>
                            <td><?php echo proc_h($it['unit_name']); ?></td>
                            <td class="num"><?php echo (float) $it['returned_qty'] > 0 ? proc_qty($it['returned_qty']) : ''; ?></td>
                            <td class="num"><?php echo proc_qty($left); ?></td>
                            <td class="small"><?php echo proc_h($it['remark']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if (trim((string) $is['remarks']) !== ''): ?><div class="small"><b>Remarks:</b> <?php echo proc_h($is['remarks']); ?></div><?php endif; ?>
                <?php if (!$posted): ?>
                    <div class="small text-danger mt-2"><b>Cancelled</b> by <?php echo proc_h($is['cancelled_by']); ?> on <?php echo date('d-m-Y H:i', strtotime($is['cancelled_at'])); ?>: <?php echo proc_h($is['cancel_reason']); ?></div>
                <?php endif; ?>
                <div class="row mt-2">
                    <div class="col-4"><div class="sign">Issued by<br><b><?php echo proc_h($is['created_by']); ?></b></div></div>
                    <div class="col-4"><div class="sign">Store in-charge</div></div>
                    <div class="col-4"><div class="sign">Received by<br><b><?php echo proc_h($is['employee_name']); ?></b></div></div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 mb-3 no-print">
            <div class="proc-card p-3">
                <div class="font-weight-bold mb-2">What happened</div>
                <ul class="list-unstyled po-hist small mb-0">
                    <?php foreach ($history as $h): ?>
                        <li><span class="proc-badge <?php echo ['CANCELLED' => 'cancelled', 'RETURNED' => 'partial'][$h['action']] ?? 'received'; ?>"><?php echo proc_h($h['action']); ?></span>
                            <div><?php echo proc_h($h['details']); ?></div>
                            <div class="muted"><?php echo proc_h($h['done_by']); ?> &middot; <?php echo date('d-m-Y H:i', strtotime($h['done_at'])); ?></div></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>

    <!-- Take back unused -->
    <div class="modal fade proc-modal" id="retModal" tabindex="-1" role="dialog" aria-labelledby="retTitle">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <form id="retForm" autocomplete="off">
                    <div class="modal-header"><h5 class="modal-title" id="retTitle">Return unused stock to store</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
                    <div class="modal-body">
                        <div class="hint mb-2"><?php echo $manyStores ? 'Each item goes back into the store it came from.' : 'It goes back into stock at ' . proc_h($storeNames[0] ?? '') . '.'; ?></div>
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Item</th><?php if ($manyStores): ?><th>Store</th><?php endif; ?><th class="text-right">With staff</th><th class="text-right" style="width:120px">Return now</th></tr></thead>
                            <tbody>
                            <?php foreach ($items as $it): $left = (float) $it['qty'] - (float) $it['returned_qty']; if ($left <= 0) { continue; } ?>
                                <tr><td><?php echo proc_h($it['item_name']); ?><input type="hidden" name="r_item[]" value="<?php echo (int) $it['issue_item_id']; ?>"></td>
                                    <?php if ($manyStores): ?><td><?php echo proc_h($lineStore($it)); ?></td><?php endif; ?>
                                    <td class="text-right"><?php echo proc_qty($left) . ' ' . proc_h($it['unit_name']); ?></td>
                                    <td><input type="number" class="form-control form-control-sm text-right" name="r_qty[]" min="0" max="<?php echo proc_qty($left); ?>" step="any"></td></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light btn-sm" data-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-proc btn-sm"><i class="fa fa-reply"></i> Save</button>
                    </div>
                </form>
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
    var id = $('#issViewPage').data('issue-id');
    function done(res) {
        Swal.fire({ icon: 'success', title: res.message, timer: 1400, showConfirmButton: false }).then(function () { window.location.reload(); });
    }
    $('#btnReturn').on('click', function () { $('#retModal').modal('show'); });
    $('#retForm').on('submit', function (e) {
        e.preventDefault();
        P.post('ajax/issue_ajax.php', $(this).serialize() + '&action=return_unused&issue_id=' + id).then(done, function (msg) { P.error(msg); });
    });
    $('#btnCancel').on('click', function () {
        P.confirm('Cancel ' + <?php echo json_encode((string) ($is['issue_no'] ?? '')); ?> + '?', 'Everything the person still has goes back into stock.', 'Cancel slip',
            { input: 'Why are you cancelling?', inputRequired: true, icon: 'warning' })
            .then(function (reason) {
                P.post('ajax/issue_ajax.php', { action: 'cancel', issue_id: id, reason: reason }).then(done, function (msg) { P.error(msg, 'Error'); });
            });
    });
})(jQuery, window.Proc);
</script>
