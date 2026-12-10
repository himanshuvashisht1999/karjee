<?php
/* Grafting Process > Tray Receive: list of finished (scanned) grafted trays with filters; Scan trays opens day_scan.php. */
include('../header.php');
include_once('functions/graft_functions.php');
$gfScan = 'day_scan.php?k=' . urlencode($key) . ((($_GET['iframe'] ?? '') === 'true') ? '&iframe=true' : '');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfDayPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t"><h4><i class="fa fa-check-square-o"></i> Tray Receive</h4></div>
        <a class="btn btn-gf" href="<?php echo htmlspecialchars($gfScan); ?>"><i class="fa fa-barcode"></i> Scan trays</a>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fUnit">Grafting unit</label>
                <select class="form-control" id="fUnit"><option value="">All grafting units</option></select>
            </div>
            <div class="gf-field">
                <label for="fFrom">From</label>
                <input type="date" class="form-control" id="fFrom" data-wf="today" value="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="gf-field">
                <label for="fTo">To</label>
                <input type="date" class="form-control" id="fTo" value="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Labour, labour ID, order no. or tray">
            </div>
            <div class="gf-field">
                <label for="fRack">Rack</label>
                <select class="form-control" id="fRack"><option value="">All racks</option></select>
            </div>
        </div>
        <div class="gf-count" id="gfCount"></div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list la-list">
                <thead>
                    <tr><th>Sr.</th><th>Scanned on</th><th>Tray</th><th>Labour ID</th><th>Labour</th><th>Order no.</th><th>Product</th>
                        <th>Grafting unit</th><th>Rack</th><th>Allocated on</th><th class="num">Tray no.</th><th>Bonus</th></tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="12" class="gf-empty">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/day_completion.js'); ?>"></script>
