<?php
/* Grafting Process > Tray Receive > Scan trays: scan stickers one by one (each shows its labour, order, unit), pick a rack of that unit, Save.
   Opened from the Scan trays button on Tray Receive; not in the menu. */
include('../header.php');
include_once('functions/graft_functions.php');
$gfBack = 'day_completion.php?k=' . urlencode($key) . ((($_GET['iframe'] ?? '') === 'true') ? '&iframe=true' : '');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfScanPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t"><h4><a href="<?php echo htmlspecialchars($gfBack); ?>" class="la-back" title="Back to Tray Receive"><i class="fa fa-arrow-left"></i></a> Scan trays</h4></div>
    </div>

    <div class="gf-card dc-scan mb-2">
        <label for="dcScan" class="dc-lbl">Scan tray sticker</label>
        <div class="dc-scanrow">
            <input type="text" class="form-control form-control-lg" id="dcScan" placeholder="Scan or type tray number" autocomplete="off">
            <button type="button" class="btn btn-gf-o btn-lg" id="dcAdd"><i class="fa fa-plus"></i> Add</button>
            <button type="button" class="btn btn-gf btn-lg" id="dcCam"><i class="fa fa-camera"></i> Camera</button>
        </div>
        <div class="dc-cam" id="dcCamBox" style="display:none">
            <div id="dcReader"></div>
            <div class="dc-last" id="dcLast">Point the camera at a sticker. Keep scanning, the camera stays on.</div>
        </div>
        <div class="gf-msg gf-warn mt-1" id="dcMsg"></div>
    </div>

    <div class="gf-card dc-save mb-2" id="dcSaveBox" style="display:none">
        <div id="dcRacks"></div>
        <button type="button" class="btn btn-gf btn-lg" id="dcSave"><i class="fa fa-save"></i> Save</button>
        <div class="gf-msg gf-warn dc-savemsg" id="dcSaveMsg"></div>
    </div>

    <div class="gf-card">
        <div class="gf-count" id="dcCount">No trays scanned.</div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list la-list">
                <thead>
                    <tr><th>Sr.</th><th>Tray</th><th>Labour ID</th><th>Labour</th><th>Order no.</th><th>Product</th><th>Grafting unit</th><th>Allocated on</th><th class="num">Tray no.</th><th></th></tr>
                </thead>
                <tbody id="dcBody"></tbody>
            </table>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/day_scan.js'); ?>"></script>
