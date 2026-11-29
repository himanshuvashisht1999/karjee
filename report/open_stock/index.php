<?php
/* Report > Open Stock: per crop, variety and location: total plants, farmer orders, dead, dispatched, open for sale. */
include('../../header.php');
// Asset URL relative to this page, from a path under the app root, with a cache-busting version
$osv = function (string $rel): string {
    $full = dirname(__DIR__, 2) . '/' . $rel;
    return '../../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($osv('procurement/css/procurement.css')); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($osv('report/open_stock/css/open_stock.css')); ?>">

<div class="proc-page" id="osrPage">

    <div class="proc-head">
        <div>
            <h4>Open Stock</h4>
            <div class="sub">Current batches only. Total plants = Farmer orders + Dead + Dispatched + Open for sale. Example: 13,000 = 6,000 ordered (not dispatched) + 1,000 dead + 4,000 dispatched + 2,000 open for sale.</div>
        </div>
    </div>

    <div class="proc-tiles osr-tiles">
        <div class="proc-tile"><span class="tile-ic"><i class="fa fa-leaf"></i></span><div class="lbl">Total plants</div><div class="val" id="tTotal">0</div></div>
        <div class="proc-tile osr-orders"><span class="tile-ic"><i class="fa fa-shopping-cart"></i></span><div class="lbl">Farmer orders</div><div class="val" id="tOrders">0</div></div>
        <div class="proc-tile red"><span class="tile-ic"><i class="fa fa-times"></i></span><div class="lbl">Dead</div><div class="val" id="tDead">0</div></div>
        <div class="proc-tile osr-disp"><span class="tile-ic"><i class="fa fa-truck"></i></span><div class="lbl">Dispatched</div><div class="val" id="tDisp">0</div></div>
        <div class="proc-tile green"><span class="tile-ic"><i class="fa fa-cubes"></i></span><div class="lbl">Open for sale<div class="osr-tsub" id="tShort"></div></div><div class="val" id="tOpen">0</div></div>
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
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Crop or variety">
            </div>
            <div class="pf-field osr-range">
                <label for="fSowFrom">Also count plants to be sown between</label>
                <div class="osr-dates">
                    <input type="date" class="form-control" id="fSowFrom" value="<?php echo date('Y-m-d'); ?>" data-default="<?php echo date('Y-m-d'); ?>" aria-label="Sowing from">
                    <span>to</span>
                    <input type="date" class="form-control" id="fSowTo" value="<?php echo date('Y-m-d', strtotime('+30 days')); ?>" data-default="<?php echo date('Y-m-d', strtotime('+30 days')); ?>" aria-label="Sowing to">
                    <button type="button" class="btn btn-light btn-sm" id="btnNoSow" title="Count only plants already sown">Only sown</button>
                </div>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" id="btnClear">Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download as Excel (CSV)"><i class="fa fa-file-excel-o"></i> Excel</button>
                <button type="button" class="btn btn-light btn-sm" id="btnReload" title="Refresh"><i class="fa fa-refresh"></i></button>
            </div>
        </div>
        <div class="pf-summary"><span id="fCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table osr-table">
                <thead>
                    <tr>
                        <th class="osr-sr">Sr.</th>
                        <th>Crop</th>
                        <th>Variety</th>
                        <th class="num" title="Live + dead + dispatched (+ plants to be sown in the chosen dates)">Total plants</th>
                        <th class="num" title="Booked by farmers and not yet dispatched">Farmer orders</th>
                        <th class="num" title="Died or removed in sowing, germination or polyhouse">Dead</th>
                        <th class="num" title="Already sent out">Dispatched</th>
                        <th class="num osr-open-h" title="Total - Farmer orders - Dead - Dispatched">Open for sale</th>
                    </tr>
                </thead>
                <tbody id="osrBody"><tr><td colspan="8" class="proc-empty">Loading&hellip;</td></tr></tbody>
                <tfoot id="osrFoot"></tfoot>
            </table>
        </div>
        <div class="osr-note">Click a variety to see it location wise. Farmer orders = booked and not yet dispatched. An order is for a whole batch, so it is shared over the batch's locations by their live plants. "Short" = farmers booked more than the plants we have. Grafted: one root + one scion = one plant.</div>
    </div>
</div>

<?php include('../../footer.php'); ?>
<script src="<?php echo htmlspecialchars($osv('report/open_stock/js/open_stock.js')); ?>"></script>
