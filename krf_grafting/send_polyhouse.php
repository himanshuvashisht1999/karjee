<?php
/* Grafting Process > Send to Polyhouse: list of sends (Change / Cancel), short trays (Back to rack / Mark lost). Scan trays opens send_scan.php
   Trays get status 'Move for Polyhouse' until the polyhouse receives them (Receive from Grafting). Short trays: Back to rack or Mark lost. */
include('../header.php');
include_once('functions/graft_functions.php');
$gfScan = 'send_scan.php?k=' . urlencode($key) . ((($_GET['iframe'] ?? '') === 'true') ? '&iframe=true' : '');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfSendPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t"><h4><i class="fa fa-truck"></i> Send to Polyhouse</h4></div>
        <a class="btn btn-gf" href="<?php echo htmlspecialchars($gfScan); ?>"><i class="fa fa-barcode"></i> Scan trays</a>
    </div>

    <div class="gf-card sp-short mb-2" id="spShort" style="display:none">
        <div class="sp-short-h"><i class="fa fa-exclamation-triangle"></i> Trays less received in the polyhouse</div>
        <div class="gf-alloc-side">
            <table class="gf-table gf-mini">
                <thead><tr><th>Send no.</th><th>Sent on</th><th>Order no.</th><th>From</th><th>To</th><th class="num">Sent</th><th class="num">Received</th><th class="num">Less</th><th></th></tr></thead>
                <tbody id="spShortBody"></tbody>
            </table>
        </div>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fUnit">Grafting unit</label>
                <select class="form-control" id="fUnit"><option value="">All grafting units</option></select>
            </div>
            <div class="gf-field">
                <label for="fFrom">Sent from</label>
                <input type="date" class="form-control" id="fFrom" data-wf="today,last30" value="<?php echo date('Y-m-d', strtotime('-30 day')); ?>">
            </div>
            <div class="gf-field">
                <label for="fTo">To</label>
                <input type="date" class="form-control" id="fTo" value="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="gf-field">
                <label for="fStatus">Status</label>
                <select class="form-control" id="fStatus">
                    <option value="">All</option>
                    <option>Sent</option><option>Received</option><option>Short</option><option>Closed</option><option>Cancelled</option>
                </select>
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Send no., order, product or location">
            </div>
        </div>
        <div class="gf-count" id="gfCount"></div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list">
                <thead>
                    <tr>
                        <th>Sr.</th><th>Send no.</th><th>Sent on</th><th>Order no.</th><th>Product</th><th>From</th><th>To</th>
                        <th class="num">Trays</th><th class="num">Plants</th><th class="num">Received</th><th>Status</th><th></th>
                    </tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="12" class="gf-empty">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade gf-modal" id="chgModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="chgTitle">Change location</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="gf-count" id="chgInfo"></div>
                <div class="gf-field">
                    <label for="chgLoc">Location</label>
                    <select class="form-control" id="chgLoc"></select>
                </div>
                <div class="gf-msg gf-warn mt-2" id="chgMsg"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-gf" id="chgSave"><i class="fa fa-save"></i> Save</button>
            </div>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script>GF.ajaxUrl = 'ajax/poly_ajax.php';</script>
<script src="<?php echo gf_asset('js/send_polyhouse.js'); ?>"></script>
