<?php
/* Report > Open Stock (Full): free stock from production order to polyhouse (not sown, sowing, germination, polyhouse), crop wise. */
include('../../header.php');
require_once dirname(__DIR__) . '/functions/stock_functions.php';
$osAdmin = os_is_status_admin();   // admins may change which tray statuses are counted
// Asset URL relative to this page, from a path under the app root, with a cache-busting version
$osv = function (string $rel): string {
    $full = dirname(__DIR__, 2) . '/' . $rel;
    return '../../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($osv('procurement/css/procurement.css')); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($osv('report/open_stock/css/open_stock.css')); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($osv('report/open_stock_full/css/open_stock_full.css')); ?>">

<div class="proc-page" id="osrPage">

    <div class="proc-head">
        <div>
            <h4>Open Stock (Full)</h4>
            <div class="sub">Free stock from production order to polyhouse (plants not booked by any farmer order), crop wise: ready date, variety, location, trays and plants.</div>
        </div>
    </div>

    <div class="proc-tiles osr-tiles osr-tiles-2">
        <div class="proc-tile"><span class="tile-ic"><i class="fa fa-leaf"></i></span><div class="lbl">Total plants</div><div class="val" id="tTotal">0</div></div>
        <div class="proc-tile green"><span class="tile-ic"><i class="fa fa-th"></i></span><div class="lbl">Total trays</div><div class="val" id="tTrays">0</div></div>
    </div>
    <div class="osf-stages">
        <div><span class="osf-dot plan"></span>Not sown <b id="tPlan">0</b></div>
        <div><span class="osf-dot sowing"></span>Sowing <b id="tSowing">0</b></div>
        <div><span class="osf-dot germ"></span>Germination <b id="tGerm">0</b></div>
        <div><span class="osf-dot poly"></span>Polyhouse <b id="tPoly">0</b></div>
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
            <div class="pf-field">
                <label for="fLoc">Location</label>
                <select class="form-control" id="fLoc"><option value="">All locations</option></select>
            </div>
            <div class="pf-field">
                <label for="fDel" title="Expected delivery date of the batch (production order)">Expected delivery</label>
                <select class="form-control" id="fDel"><option value="">All dates</option></select>
            </div>
            <?php if ($osAdmin): ?>
            <div class="pf-field osr-status-field">
                <label for="fStatus">Tray status <span class="osr-admin-tag">admin</span>
                    <button type="button" class="osr-status-reset" id="btnStatusDefault" title="Tick the standard statuses again">Default</button></label>
                <select class="form-control" id="fStatus" multiple="multiple"></select>
            </div>
            <?php endif; ?>
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Crop or variety">
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" id="btnClear">Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download as Excel (CSV)"><i class="fa fa-file-excel-o"></i> Excel</button>
                <button type="button" class="btn btn-light btn-sm" id="btnReload" title="Refresh"><i class="fa fa-refresh"></i></button>
            </div>
        </div>
        <div class="pf-summary osr-sumbar">
            <span id="fCount">Loading&hellip;</span>
            <div class="osr-view">
                <div class="btn-group btn-group-sm" role="group" aria-label="Crop detail view">
                    <button type="button" class="btn btn-light osr-view-btn active" data-view="each" aria-pressed="true" title="Plants that become ready on each date">Each date</button>
                    <button type="button" class="btn btn-light osr-view-btn" data-view="cum" aria-pressed="false" title="Plants ready on or before each date (running total per variety and location)">Total by date</button>
                </div>
            </div>
        </div>
        <div class="proc-table-wrap">
            <table class="table proc-table osr-table">
                <thead>
                    <tr>
                        <th class="osr-sr">Sr.</th>
                        <th>Crop</th>
                        <th>Varieties</th>
                        <th class="num" title="Sowing, germination and polyhouse trays (not sown has no trays yet)">Total trays</th>
                        <th class="num" title="Free stock at every stage (not sown, sowing, germination, polyhouse) minus farmer orders. Grafted: root side only.">Total plants</th>
                    </tr>
                </thead>
                <tbody id="osrBody"><tr><td colspan="5" class="proc-empty">Loading&hellip;</td></tr></tbody>
                <tfoot id="osrFoot"></tfoot>
            </table>
        </div>
        <div class="osr-note">Click a crop to see its detail: ready date, variety, location, trays, tray type and plants. Stages: Not sown = confirmed production orders whose sowing has not started (sowing schedule qty, else order + 30%; no trays yet); Sowing = sowing trays; Germination = germination trays x the latest germination %; Polyhouse = polyhouse trays now. Each plant is counted once, at its current stage. Ready date = expected delivery date of the batch (krf_production_stockorder); READY = date already passed. Use Expected delivery to see only batches due in a month or period. Total plants = free stock: plants at every stage minus what farmers have booked and not yet received, per batch, with trays in the same proportion; dispatched plants are not counted. Grafted: root trays only, so one plant is not counted twice.</div>
    </div>
</div>


<?php include('../../footer.php'); ?>
<script src="<?php echo htmlspecialchars($osv('report/open_stock_full/js/open_stock_full.js')); ?>"></script>
