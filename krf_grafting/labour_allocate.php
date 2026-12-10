<?php
/* Grafting Process > Labour Allocation > Allocate: simple mobile page for one production order.
   Root / scion left to give, one labour field (ID or name), trays, Save. Opened from the Allocate button; not in the menu. */
include('../header.php');
include_once('functions/graft_functions.php');
$gfOrder = trim((string) ($_GET['order'] ?? ''));
$gfUnit = (int) ($_GET['unit'] ?? 0);
$gfDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['date'] ?? '')) ? $_GET['date'] : date('Y-m-d');
if ($gfDate < date('Y-m-d')) {
    $gfDate = date('Y-m-d');
}
$gfBack = 'labour_allocation.php?k=' . urlencode($key) . ((($_GET['iframe'] ?? '') === 'true') ? '&iframe=true' : '');
?>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page la-page" id="gfAllocPage" data-projectid="<?php echo (int) $projectid; ?>"
     data-order="<?php echo htmlspecialchars($gfOrder); ?>" data-unit="<?php echo $gfUnit; ?>" data-date="<?php echo $gfDate; ?>">

    <div class="la-title">
        <a href="<?php echo htmlspecialchars($gfBack); ?>" class="la-back" title="Back"><i class="fa fa-arrow-left"></i></a>
        Order <b><?php echo htmlspecialchars($gfOrder); ?></b>
    </div>

    <div class="la-left">
        <div class="la-box"><span>Root left to give</span><b id="laRoot">…</b></div>
        <div class="la-box"><span>Scion left to give</span><b id="laScion">…</b></div>
        <!-- day target of the grafting unit's location (Set Grafting Target), trays per labour -->
        <div class="la-box la-tgt"><span id="laTgtLbl">Today's target</span><b id="laTgt">…</b></div>
    </div>

    <div class="form-group">
        <label for="laUnit">Grafting unit</label>
        <select class="form-control form-control-lg" id="laUnit"></select>
    </div>

    <div class="form-group la-pick">
        <label for="laLabour">Labour name or employee ID</label>
        <div class="la-idrow">
            <input type="search" class="form-control form-control-lg" id="laLabour" placeholder="Type name or ID, or scan the ID card" autocomplete="off">
            <button type="button" class="btn btn-gf-o btn-lg text-nowrap" id="laCam" title="Scan the QR code on the labour ID card with the camera"><i class="fa fa-id-card-o"></i> Scan ID card</button>
        </div>
        <div class="la-drop" id="laDrop"></div>
        <!-- ID card QR = EmployeeID (labourpayment ID card print). A handheld scanner types it here + Enter; the camera reads it here -->
        <div class="dc-cam la-cam" id="laCamBox" style="display:none">
            <div id="laReader"></div>
            <div class="dc-last" id="laCamTxt">Point the camera at the QR code on the ID card.</div>
        </div>
    </div>

    <div class="form-group">
        <label for="laQty">Trays</label>
        <div class="la-today" id="laToday" style="display:none"></div>
        <input type="number" class="form-control form-control-lg" id="laQty" min="1" step="1" inputmode="numeric" placeholder="0">
    </div>

    <button type="button" class="btn btn-gf btn-lg btn-block" id="laSave"><i class="fa fa-save"></i> Save</button>
    <div class="gf-msg gf-warn mt-2" id="laMsg"></div>

    <!-- last 5 days of the labour picked: trays given, finished, master target, bonus (same rules as the Bonus Report) -->
    <div class="la-hist" id="laHist" style="display:none"></div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/labour_allocate.js'); ?>"></script>
