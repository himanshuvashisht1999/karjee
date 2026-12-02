<?php
include('../header.php');
$srv = function (string $rel): string {
    $full = dirname(__DIR__) . '/' . $rel;
    return '../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($srv('procurement/css/procurement.css')); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($srv('sticker_reprint/css/sticker_reprint.css')); ?>">

<div class="proc-page" id="srPage" data-printedby="<?php echo htmlspecialchars((string)($loginname ?? '')); ?>">

    <div class="proc-head">
        <div>
            <h4>Missing Sticker Reprint</h4>
            <div class="sub">Trays that were sown but never reached the polyhouse (checked code by code). Tick the codes for the trays kept aside and print.</div>
        </div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="srQuery">Production order</label>
                <input type="search" class="form-control" id="srQuery" list="srOrderList" placeholder="e.g. KFP9799 (or scan a tray code)" autocomplete="off">
                <datalist id="srOrderList"></datalist>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-success btn-sm" id="srShow"><i class="fa fa-search"></i> Show</button>
            </div>
        </div>
        <div id="srOrdersBox">
            <div class="pf-bar sr-filter-bar">
                <div class="pf-field pf-grow">
                    <label for="srFind">Find</label>
                    <input type="search" class="form-control" id="srFind" placeholder="Production order or seed" autocomplete="off">
                </div>
                <div class="pf-field sr-f-date">
                    <label for="srFFrom">Sowing from</label>
                    <input type="date" class="form-control" id="srFFrom">
                </div>
                <div class="pf-field sr-f-date">
                    <label for="srFTo">Sowing to</label>
                    <input type="date" class="form-control" id="srFTo">
                </div>
                <div class="pf-actions">
                    <button type="button" class="btn btn-light btn-sm" id="srFClear">Clear</button>
                    <button type="button" class="btn btn-light btn-sm" id="srOrdersRefresh" title="Refresh"><i class="fa fa-refresh"></i></button>
                </div>
            </div>
            <div class="sr-orders-info" id="srOrdersInfo">Loading...</div>
            <div class="proc-table-wrap sr-codes-wrap">
                <table class="table proc-table sr-table">
                    <thead><tr>
                        <th class="sr-no">Sr.</th><th>Production order</th><th>Seed</th><th>Sowing date</th>
                        <th class="text-end">Sown trays</th><th class="text-end">In polyhouse</th><th class="text-end">Not in polyhouse</th><th></th>
                    </tr></thead>
                    <tbody id="srOrders"><tr><td colspan="8" class="proc-empty">Loading...</td></tr></tbody>
                </table>
            </div>
        </div>

        <div id="srResult" style="display:none">
            <div class="sr-back"><button type="button" class="btn btn-light btn-sm" id="srBack"><i class="fa fa-arrow-left"></i> Back to list</button></div>
            <div class="sr-counts" id="srCounts"></div>
            <div class="pf-summary sr-bar">
                <span><span id="srCodesInfo"></span> <span class="sr-printnote" id="srPrintNote"></span></span>
                <span class="sr-bar-right">
                    <input type="search" class="form-control form-control-sm" id="srCodeFilter" placeholder="Find code">
                    <button type="button" class="btn btn-light btn-sm" id="srRefresh" title="Refresh"><i class="fa fa-refresh"></i></button>
                    <button type="button" class="btn btn-success btn-sm" id="srPrint" disabled><i class="fa fa-print"></i> Print selected</button>
                </span>
            </div>
            <div class="proc-table-wrap sr-codes-wrap">
                <table class="table proc-table sr-table">
                    <thead><tr>
                        <th class="sr-chk"><input type="checkbox" id="srAll" title="Select all"></th>
                        <th class="sr-no">Sr.</th><th>Code</th><th>Sowing batch</th><th>Seed lot</th><th>Status in sowing</th><th>Reprinted before</th>
                    </tr></thead>
                    <tbody id="srCodes"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="../krf-orderandsales/js/qz-tray.js"></script>
<script src="<?php echo htmlspecialchars($srv('sticker_reprint/js/sticker_reprint.js')); ?>"></script>
