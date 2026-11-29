<?php
/* Report > Product Wise Tracking: plants available to sell, crop -> variety -> batch -> bed. */
include('../../header.php');
// Asset URL relative to this page, from a path under the app root, with a cache-busting version
$osv = function (string $rel): string {
    $full = dirname(__DIR__, 2) . '/' . $rel;
    return '../../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($osv('procurement/css/procurement.css')); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($osv('report/product_wise_tracking/css/product_wise_tracking.css')); ?>">

<div class="proc-page" id="osPage">

    <div class="proc-head">
        <div>
            <h4>Product Wise Tracking</h4>
            <div class="sub">Plants available to sell (not booked for any farmer). Click the stages you want, pick a crop or variety, then click a variety to see its batches. Grafted: one root + one scion = one plant.</div>
        </div>
    </div>

    <!-- Stage buttons: click one or more -->
    <div class="proc-tiles os-stages" id="osTiles">
        <div class="proc-tile clickable" data-stage="av_planned" tabindex="0"><span class="tile-ic"><i class="fa fa-calendar"></i></span><div class="lbl">To sow</div><div class="val" id="t_av_planned">0</div></div>
        <div class="proc-tile clickable" data-stage="av_sowing" tabindex="0"><span class="tile-ic"><i class="fa fa-pagelines"></i></span><div class="lbl">Sowing</div><div class="val" id="t_av_sowing">0</div></div>
        <div class="proc-tile clickable" data-stage="av_germ" tabindex="0"><span class="tile-ic"><i class="fa fa-tint"></i></span><div class="lbl">Germination</div><div class="val" id="t_av_germ">0</div></div>
        <div class="proc-tile clickable" data-stage="av_poly" tabindex="0"><span class="tile-ic"><i class="fa fa-home"></i></span><div class="lbl">Polyhouse</div><div class="val" id="t_av_poly">0</div></div>
        <div class="proc-tile clickable os-graft-tile" data-stage="av_graft" tabindex="0"><span class="tile-ic"><i class="fa fa-scissors"></i></span><div class="lbl">Grafted</div><div class="val" id="t_av_graft">0</div></div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field">
                <label for="fType">Plant type</label>
                <select class="form-control" id="fType">
                    <option value="">All plants</option>
                    <option value="Non-grafted">Non-grafted</option>
                    <option value="Grafted">Grafted</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="fCrop">Crop</label>
                <select class="form-control" id="fCrop"><option value="">All crops</option></select>
            </div>
            <div class="pf-field">
                <label for="fVariety">Variety</label>
                <select class="form-control" id="fVariety"><option value="">All varieties</option></select>
            </div>
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Variety or batch no.">
            </div>
            <div class="pf-field os-chosen">
                <label>Stages shown</label>
                <div id="fStagesText" class="os-chosen-text">All stages</div>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" id="btnClear">Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExpand"><i class="fa fa-list"></i> Show all batches</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download as Excel (CSV)"><i class="fa fa-file-excel-o"></i> Excel</button>
                <button type="button" class="btn btn-light btn-sm" id="btnReload" title="Refresh"><i class="fa fa-refresh"></i></button>
            </div>
        </div>
        <div class="pf-summary"><span id="fCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table os-table">
                <thead><tr id="osHead"></tr></thead>
                <tbody id="osBody"><tr><td colspan="9" class="proc-empty">Loading open stock&hellip;</td></tr></tbody>
                <tfoot id="osFoot"></tfoot>
            </table>
        </div>
    </div>
</div>

<!-- One batch -->
<div class="modal fade proc-modal" id="batchModal" tabindex="-1" role="dialog" aria-labelledby="batchTitle">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="batchTitle">Batch</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div id="batchSum" class="os-sum"></div>
                <div class="os-sec-title"><i class="fa fa-map-marker"></i> Where the plants are</div>
                <div class="os-modal-table">
                    <table class="table proc-table mb-0">
                        <thead><tr><th class="os-sr">Sr.</th><th>Stage</th><th>Location</th><th>Polyhouse</th><th>Bed</th><th class="num">Trays</th><th class="num">Plants</th></tr></thead>
                        <tbody id="bedBody"></tbody>
                    </table>
                </div>
                <div class="os-note">Bed plants are all plants of the batch in that bed; some of them may be booked for farmers.</div>
            </div>
        </div>
    </div>
</div>

<?php include('../../footer.php'); ?>
<script src="<?php echo htmlspecialchars($osv('report/product_wise_tracking/js/product_wise_tracking.js')); ?>"></script>
