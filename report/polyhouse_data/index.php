<?php
/*
 * Report > Polyhouse Data (report/polyhouse_data/index.php).
 * Every tray in the plant details (krf_polyhouse_plant_details), in any status, by production order:
 * total plants, dispatched (Final Dispatch) and pending, for the tray statuses the user ticks (all at first).
 * Read only. Rules are at the top of ajax/polyhouse_data_ajax.php.
 */
include('../../header.php');
// Asset URL relative to this page, from a path under the app root, with a cache-busting version
$pdv = function (string $rel): string {
    $full = dirname(__DIR__, 2) . '/' . $rel;
    return '../../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($pdv('css/karjee_pages.css')); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($pdv('report/polyhouse_data/css/polyhouse_data.css')); ?>">

<div class="proc-page" id="pdPage">

    <div class="proc-head">
        <div>
            <h4>Polyhouse Data</h4>
            <div class="sub">All trays in the plant details, by production order: total plants (sown &minus; germination failures), dispatched and pending, for the tray statuses you choose.</div>
        </div>
    </div>

    <div class="proc-tiles pd-tiles">
        <div class="proc-tile pd-t-orders">
            <span class="tile-ic"><i class="fa fa-list-alt"></i></span>
            <div class="lbl">Production orders</div>
            <div class="val" id="pdOrders">0</div>
        </div>
        <div class="proc-tile pd-t-trays">
            <span class="tile-ic"><i class="fa fa-th"></i></span>
            <div class="lbl">Trays</div>
            <div class="val" id="pdTrays">0</div>
        </div>
        <div class="proc-tile pd-t-total" title="Total plants = sown plants &minus; germination failures">
            <span class="tile-ic"><i class="fa fa-leaf"></i></span>
            <div class="lbl">Total plants<div class="pd-tsub" id="pdTotalSub">&minus; 0 germ. failures</div></div>
            <div class="val" id="pdTotal">0</div>
        </div>
        <div class="proc-tile pd-t-disp">
            <span class="tile-ic"><i class="fa fa-truck"></i></span>
            <div class="lbl">Dispatched<div class="pd-tsub" id="pdDispPct">0% of plants</div></div>
            <div class="val" id="pdDisp">0</div>
        </div>
        <div class="proc-tile pd-t-pend">
            <span class="tile-ic"><i class="fa fa-hourglass-half"></i></span>
            <div class="lbl">Pending</div>
            <div class="val" id="pdPend">0</div>
        </div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="pdSearch">Search</label>
                <input type="search" class="form-control" id="pdSearch" placeholder="Production order no. or variety">
            </div>
            <div class="pf-field">
                <label for="pdType">Order type</label>
                <select class="form-control" id="pdType">
                    <option value="">All types</option>
                    <option value="KFP">KFP</option>
                    <option value="RSO">RSO</option>
                    <option value="OS">OS</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="pdCrop">Crop</label>
                <select class="form-control" id="pdCrop"><option value="">All crops</option></select>
            </div>
            <div class="pf-field pd-status-field">
                <label for="pdStatusBtn">Tray status</label>
                <div class="pd-ms" id="pdStatus">
                    <button type="button" class="form-control pd-ms-btn" id="pdStatusBtn" aria-haspopup="true" aria-expanded="false">All statuses</button>
                    <div class="pd-ms-panel" id="pdStatusPanel" role="dialog" aria-label="Tray status">
                        <div class="pd-ms-tools">
                            <button type="button" class="btn btn-light btn-sm" id="pdStAll">Select all</button>
                            <button type="button" class="btn btn-light btn-sm" id="pdStNone">Clear</button>
                        </div>
                        <div class="pd-ms-list" id="pdStatusList"></div>
                    </div>
                </div>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" id="pdClear">Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="pdExport" title="Download as Excel (CSV)"><i class="fa fa-file-excel-o"></i> Excel</button>
                <button type="button" class="btn btn-light btn-sm" id="pdReload" title="Refresh"><i class="fa fa-refresh"></i></button>
            </div>
        </div>
        <div class="pf-summary"><span id="pdCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table pd-table">
                <thead id="pdHead"></thead>
                <tbody id="pdBody"><tr><td class="proc-empty">Loading&hellip;</td></tr></tbody>
                <tfoot id="pdFoot"></tfoot>
            </table>
        </div>
        <div class="pd-note">
            Click a production order to see its trays and plants per status. <b>Total plants</b> = <b>Sown plants</b> (plants per tray) &minus; <b>Germ. failures</b> (germination failures marked on the trays), for trays in the ticked statuses.
            <b>Dispatched</b> = trays in status <b>Final Dispatch</b>. <b>Pending</b> = trays in every other ticked status.
            All statuses are ticked at first; untick the ones you don't want to count (for example Removed, Empty After Shifting or Move for Grafting, whose plants are counted again in other trays).
        </div>
    </div>
</div>

<?php include('../../footer.php'); ?>
<script src="<?php echo htmlspecialchars($pdv('report/polyhouse_data/js/polyhouse_data.js')); ?>"></script>
