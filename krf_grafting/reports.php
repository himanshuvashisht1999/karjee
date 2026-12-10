<?php
/* Grafting Process > Reports: all grafting reports in one page. Pick a report, a grafting unit and dates. */
include('../header.php');
include_once('functions/graft_functions.php');
include_once('functions/graft_reports.php');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfReportPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t"><h4><i class="fa fa-bar-chart"></i> Grafting Reports</h4></div>
    </div>

    <div class="rp-types" id="rpTypes">
        <?php foreach (gf_report_types() as $k => $t) { ?>
            <button type="button" class="rp-type" data-type="<?php echo gf_h($k); ?>"><?php echo gf_h($t['name']); ?></button>
        <?php } ?>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fUnit">Grafting unit</label>
                <select class="form-control" id="fUnit"><option value="">All grafting units</option></select>
            </div>
            <div class="gf-field">
                <label for="fFrom">From <span class="rp-basis" id="rpBasis"></span></label>
                <input type="date" class="form-control" id="fFrom" data-wf="today,last30" value="<?php echo date('Y-m-01'); ?>">
            </div>
            <div class="gf-field">
                <label for="fTo">To</label>
                <input type="date" class="form-control" id="fTo" value="<?php echo date('Y-m-t'); ?>">
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Search in this report">
            </div>
            <button type="button" class="btn btn-gf-o" id="btnDownload"><i class="fa fa-download"></i> Download</button>
        </div>
        <div class="gf-count" id="gfCount"></div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list rp-table">
                <thead id="gfHead"></thead>
                <tbody id="gfBody"><tr><td class="gf-empty">Loading…</td></tr></tbody>
                <tfoot id="gfFoot"></tfoot>
            </table>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/reports.js'); ?>"></script>
