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
    </div>

    <div class="form-group">
        <label for="laUnit">Grafting unit</label>
        <select class="form-control form-control-lg" id="laUnit"></select>
    </div>

    <div class="form-group la-pick">
        <label for="laLabour">Labour name or employee ID</label>
        <input type="search" class="form-control form-control-lg" id="laLabour" placeholder="Type name or ID" autocomplete="off">
        <div class="la-drop" id="laDrop"></div>
    </div>

    <div class="form-group">
        <label for="laQty">Trays</label>
        <input type="number" class="form-control form-control-lg" id="laQty" min="1" step="1" inputmode="numeric" placeholder="0">
    </div>

    <button type="button" class="btn btn-gf btn-lg btn-block" id="laSave"><i class="fa fa-save"></i> Save</button>
    <div class="gf-msg gf-warn mt-2" id="laMsg"></div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/labour_allocate.js'); ?>"></script>
