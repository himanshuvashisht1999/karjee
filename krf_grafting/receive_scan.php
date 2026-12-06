<?php
/* Polyhouse > Receive from Grafting > Scan trays: pick the location, scan one tray of each order (a card per order with the total sent),
   trays received (can be less: the grafting unit is told) and trays per polyhouse + bed, in any polyhouses of that location
   (room = bed capacity - trays in it now) -> Receive all in one save.
   Opened from Receive from Grafting; not in the menu. */
include('../header.php');
include_once('functions/graft_functions.php');
$gfBack = 'receive_grafting.php?k=' . urlencode($key) . ((($_GET['iframe'] ?? '') === 'true') ? '&iframe=true' : '');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfRecvScanPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t"><h4><a href="<?php echo htmlspecialchars($gfBack); ?>" class="la-back" title="Back to Receive from Grafting"><i class="fa fa-arrow-left"></i></a> Scan trays to receive</h4></div>
    </div>

    <div class="gf-card mb-2">
        <div class="gf-field">
            <label for="rsLoc">Location</label>
            <select class="form-control" id="rsLoc"><option value="">Loading…</option></select>
        </div>
        <div class="gf-count mt-1 mb-0" id="rsWait"></div>
    </div>

    <div class="gf-card dc-scan mb-2">
        <label for="rsScan" class="dc-lbl">Scan one tray of each order</label>
        <div class="dc-scanrow">
            <input type="text" class="form-control form-control-lg" id="rsScan" placeholder="Scan or type tray number" autocomplete="off">
            <button type="button" class="btn btn-gf-o btn-lg" id="rsAdd"><i class="fa fa-plus"></i> Add</button>
            <button type="button" class="btn btn-gf btn-lg" id="rsCam"><i class="fa fa-camera"></i> Camera</button>
        </div>
        <div class="dc-cam" id="rsCamBox" style="display:none">
            <div id="rsReader" class="gp-reader"></div>
            <div class="dc-last" id="rsLast">Point the camera at a tray sticker. Keep scanning, the camera stays on.</div>
        </div>
        <div class="gf-msg gf-warn mt-1" id="rsMsg"></div>
    </div>

    <div class="gf-card">
        <div class="gf-count" id="rsCount">No orders scanned.</div>
        <div class="ss-cards rs-cards" id="rsBody"></div>
    </div>

    <div class="gf-card sp-box mt-2" id="rsSaveBox" style="display:none">
        <div class="sp-form">
            <div class="gf-count ss-tot" id="rsTot"></div>
            <button type="button" class="btn btn-gf btn-lg" id="rsSave"><i class="fa fa-check"></i> Receive all</button>
        </div>
        <div class="gf-msg gf-warn dc-savemsg mt-1" id="rsSaveMsg"></div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script>GF.ajaxUrl = 'ajax/poly_ajax.php';</script>
<script src="<?php echo gf_asset('js/receive_scan.js'); ?>"></script>
