<?php
/* Grafting Process > Send to Polyhouse > Scan trays: scan one tray per order + rack + level (each scan adds a line with the trays there),
   set trays to send per line, pick the location once (polyhouse picked on receive), Send all lines in one save. Opened from Send to Polyhouse; not in the menu. */
include('../header.php');
include_once('functions/graft_functions.php');
$gfBack = 'send_polyhouse.php?k=' . urlencode($key) . ((($_GET['iframe'] ?? '') === 'true') ? '&iframe=true' : '');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfSendScanPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t"><h4><a href="<?php echo htmlspecialchars($gfBack); ?>" class="la-back" title="Back to Send to Polyhouse"><i class="fa fa-arrow-left"></i></a> Scan trays to send</h4></div>
    </div>

    <div class="gf-card dc-scan mb-2">
        <label for="ssScan" class="dc-lbl">Scan one tray of each order</label>
        <div class="dc-scanrow">
            <input type="text" class="form-control form-control-lg" id="ssScan" placeholder="Scan or type tray number" autocomplete="off">
            <button type="button" class="btn btn-gf-o btn-lg" id="ssAdd"><i class="fa fa-plus"></i> Add</button>
            <button type="button" class="btn btn-gf btn-lg" id="ssCam"><i class="fa fa-camera"></i> Camera</button>
        </div>
        <div class="dc-cam" id="ssCamBox" style="display:none">
            <div id="ssReader" class="gp-reader"></div>
            <div class="dc-last" id="ssLast">Point the camera at a tray sticker. Keep scanning, the camera stays on.</div>
        </div>
        <div class="gf-msg gf-warn mt-1" id="ssMsg"></div>
    </div>

    <div class="gf-card">
        <div class="gf-count" id="ssCount">No trays scanned.</div>
        <div class="ss-cards" id="ssBody"></div>
    </div>
    <div class="gf-card sp-box mt-2" id="ssSendBox" style="display:none">
        <div class="sp-form">
            <div class="gf-field">
                <label for="ssLoc">Location</label>
                <select class="form-control" id="ssLoc"></select>
            </div>
            <div class="gf-field sv-field">
                <label>Vehicle</label>
                <label class="sv-chk" for="ssVeh"><input type="checkbox" id="ssVeh"> Vehicle needed</label>
            </div>
        </div>
        <div class="sv-body" id="ssVehBody" style="display:none">
            <div class="gf-count sv-info" id="ssVehInfo"></div>
            <div class="sv-list" id="ssVehList"></div>
        </div>
        <div class="sp-form sv-send mt-2">
            <div class="gf-count ss-tot" id="ssTot"></div>
            <button type="button" class="btn btn-gf btn-lg" id="ssSave"><i class="fa fa-paper-plane"></i> Send all</button>
        </div>
        <div class="gf-msg gf-warn dc-savemsg mt-1" id="ssSaveMsg"></div>
    </div>

</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script>GF.ajaxUrl = 'ajax/poly_ajax.php';</script>
<script src="<?php echo gf_asset('js/send_scan.js'); ?>"></script>
