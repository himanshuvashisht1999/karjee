<?php
/* Polyhouse > Receive from Grafting: trays waiting per location + receipts list (received in any polyhouse of the location). Scan trays opens receive_scan.php (scan orders, beds, receive). */
include('../header.php');
include_once('functions/graft_functions.php');
$gfScan = 'receive_scan.php?k=' . urlencode($key) . ((($_GET['iframe'] ?? '') === 'true') ? '&iframe=true' : '');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfRecvPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t"><h4><i class="fa fa-inbox"></i> Receive from Grafting</h4></div>
        <a class="btn btn-gf" href="<?php echo htmlspecialchars($gfScan); ?>"><i class="fa fa-barcode"></i> Scan trays</a>
    </div>

    <div class="rg-tabbar mb-2">
        <div class="rg-tabs" role="tablist">
            <button type="button" class="rg-tab active" data-tab="pend" role="tab"><i class="fa fa-clock-o"></i> Pending <span class="rg-badge" id="rgPendN">0</span></button>
            <button type="button" class="rg-tab" data-tab="recv" role="tab"><i class="fa fa-check-circle"></i> Received <span class="rg-badge" id="rgRecvN">0</span></button>
        </div>
        <div class="gf-field rg-phf">
            <label for="rgLoc">Location</label>
            <select class="form-control" id="rgLoc"><option value="">All locations</option></select>
        </div>
    </div>

    <div class="gf-card rg-pane" id="rgPanePend">
        <div class="gf-count rg-pend-t" id="rgPendT"></div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list">
                <thead><tr><th>Sr.</th><th>Location</th><th>Order no.</th><th>Product</th><th>From</th><th class="num">Trays sent</th><th class="num">Plants</th><th>Sent on</th></tr></thead>
                <tbody id="rgPend"><tr><td colspan="8" class="gf-empty">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>

    <div class="gf-card rg-pane" id="rgPaneRecv" style="display:none">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fFrom">Received from</label>
                <input type="date" class="form-control" id="fFrom" data-wf="today,last30" value="<?php echo date('Y-m-d', strtotime('-30 day')); ?>">
            </div>
            <div class="gf-field">
                <label for="fTo">To</label>
                <input type="date" class="form-control" id="fTo" value="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Order, product, location, polyhouse or bed">
            </div>
        </div>
        <div class="gf-count" id="gfCount"></div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list">
                <thead>
                    <tr>
                        <th>Sr.</th><th>Received on</th><th>Order no.</th><th>Product</th><th>Location · polyhouse</th>
                        <th class="num">Sent</th><th class="num">Received</th><th class="num">Less</th><th>Beds</th><th>Received by</th>
                    </tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="10" class="gf-empty">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script>GF.ajaxUrl = 'ajax/poly_ajax.php';</script>
<script src="<?php echo gf_asset('js/receive_grafting.js'); ?>"></script>
