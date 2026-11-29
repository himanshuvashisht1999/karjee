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
            <div class="sub">Enter the production order, tick the codes for the trays kept aside, and print.</div>
        </div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="srQuery">Production order</label>
                <input type="search" class="form-control" id="srQuery" list="srOrderList" placeholder="e.g. KFP9799 (or scan a tray code)" autocomplete="off">
                <datalist id="srOrderList"></datalist>
            </div>
            <div class="pf-field sr-stage-field">
                <label for="srStage">Waiting at</label>
                <select class="form-control" id="srStage">
                    <option value="germ" selected>Not sent from sowing</option>
                    <option value="bed">Bed not verified</option>
                    <option value="">Both</option>
                </select>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-success btn-sm" id="srShow"><i class="fa fa-search"></i> Show</button>
            </div>
        </div>

        <div id="srResult" style="display:none">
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
                        <th class="sr-no">Sr.</th><th>Code</th><th>Sowing batch</th><th>Waiting at</th><th>Where it should be</th><th>Reprinted before</th>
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
