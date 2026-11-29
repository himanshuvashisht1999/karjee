<?php
include('../header.php');
$bdv = function (string $rel): string {
    $full = dirname(__DIR__) . '/' . $rel;
    return '../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($bdv('procurement/css/procurement.css')); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($bdv('bed_data_check/css/bed_data_check.css')); ?>">

<div class="proc-page" id="bdcPage">

    <div class="proc-head">
        <div>
            <h4>Bed Data Check</h4>
            <div class="sub">Tray records in polyhouse beds that are probably wrong. Check them in the polyhouse and correct them. This page only reads data.</div>
        </div>
    </div>

    <div class="proc-tiles bdc-tabs" id="bdcTabs">
        <div class="proc-tile clickable active" data-tab="old" tabindex="0"><span class="tile-ic"><i class="fa fa-clock-o"></i></span><div class="lbl">Old trays still in bed</div><div class="val" id="c_old">-</div></div>
        <div class="proc-tile clickable" data-tab="unverified" tabindex="0"><span class="tile-ic"><i class="fa fa-question-circle"></i></span><div class="lbl">Bed not verified (2+ days)</div><div class="val" id="c_unverified">-</div></div>
        <div class="proc-tile clickable" data-tab="overfull" tabindex="0"><span class="tile-ic"><i class="fa fa-exclamation-triangle"></i></span><div class="lbl">Beds over capacity</div><div class="val" id="c_overfull">-</div></div>
        <div class="proc-tile clickable" data-tab="other" tabindex="0"><span class="tile-ic"><i class="fa fa-ban"></i></span><div class="lbl">No bed / wrong bed / blank status</div><div class="val" id="c_other">-</div></div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field">
                <label for="fPh">Polyhouse</label>
                <select class="form-control" id="fPh"><option value="0">All polyhouses</option></select>
            </div>
            <div class="pf-field" id="fDaysWrap">
                <label for="fDays">Dispatch date passed by</label>
                <select class="form-control" id="fDays">
                    <option value="7">More than 7 days</option>
                    <option value="15" selected>More than 15 days</option>
                    <option value="30">More than 30 days</option>
                    <option value="60">More than 60 days</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="fType">Order type</label>
                <select class="form-control" id="fType">
                    <option value="">All orders</option>
                    <option value="KFP">Farmer orders (KFP)</option>
                    <option value="RSO">Ready stock (RSO)</option>
                    <option value="other">Other</option>
                </select>
            </div>
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Bed, order no. or product">
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-success btn-sm" id="btnPdf" title="Download this list as PDF: polyhouse wise, beds in order"><i class="fa fa-file-pdf-o"></i> PDF</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download this list as Excel (CSV)"><i class="fa fa-file-excel-o"></i> Excel</button>
                <button type="button" class="btn btn-light btn-sm" id="btnReload" title="Refresh"><i class="fa fa-refresh"></i></button>
            </div>
        </div>
        <div class="bdc-help" id="bdcHelp"></div>
        <div class="pf-summary"><span id="bdcCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap bdc-wrap">
            <table class="table proc-table bdc-table">
                <thead><tr id="bdcHead"></tr></thead>
                <tbody id="bdcBody"><tr><td class="proc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Tray codes of one row -->
<div class="modal fade proc-modal" id="codesModal" tabindex="-1" role="dialog" aria-labelledby="codesTitle">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="codesTitle">Tray codes</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div class="bdc-codes-bar">
                    <span id="codesInfo"></span>
                    <button type="button" class="btn btn-light btn-sm" id="codesExport"><i class="fa fa-file-excel-o"></i> Excel</button>
                </div>
                <div class="bdc-codes-wrap">
                    <table class="table proc-table mb-0">
                        <thead><tr><th class="bdc-no">Sr.</th><th>Code</th><th>Order</th><th>Status</th><th>Bed</th><th>Dispatch date</th><th>Last verified</th></tr></thead>
                        <tbody id="codesBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo htmlspecialchars($bdv('bed_data_check/js/bed_data_check.js')); ?>"></script>
