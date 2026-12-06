<?php
/*
 * Report > Farmer Orders & Dispatch (report/farmer_orders/index.php).
 * For every farmer: plants ordered (sales orders), plants dispatched, plants still pending.
 * Read only. Rules are at the top of ajax/farmer_orders_ajax.php.
 */
include('../../header.php');
require_once dirname(__DIR__) . '/functions/stock_functions.php';
require_once __DIR__ . '/functions/farmer_orders_functions.php';
$foAdmin = fo_is_admin();         // only admins may change the order dates
$foRange = fo_default_range();    // last 3 months by default
// Asset URL relative to this page, from a path under the app root, with a cache-busting version
$fov = function (string $rel): string {
    $full = dirname(__DIR__, 2) . '/' . $rel;
    return '../../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($fov('css/karjee_pages.css')); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($fov('report/farmer_orders/css/farmer_orders.css')); ?>">

<div class="proc-page" id="foPage">

    <div class="proc-head">
        <div>
            <h4>Farmer Orders &amp; Dispatch</h4>
            <div class="sub">What each farmer ordered, how many plants we have dispatched, and how many are still pending.</div>
        </div>
    </div>

    <div class="proc-tiles fo-tiles">
        <div class="proc-tile clickable" data-status="" tabindex="0" title="Show all orders">
            <span class="tile-ic"><i class="fa fa-users"></i></span>
            <div class="lbl">Farmers<div class="fo-tsub" id="tOrders">0 orders</div></div>
            <div class="val" id="tFarmers">0</div>
        </div>
        <div class="proc-tile" title="Plants in these orders">
            <span class="tile-ic"><i class="fa fa-shopping-basket"></i></span>
            <div class="lbl">Plants ordered</div>
            <div class="val" id="tOrdered">0</div>
        </div>
        <div class="proc-tile clickable fo-t-disp" data-status="done" tabindex="0" title="Click to see orders fully dispatched">
            <span class="tile-ic"><i class="fa fa-truck"></i></span>
            <div class="lbl">Plants dispatched<div class="fo-tsub" id="tDispPct">0% of ordered</div></div>
            <div class="val" id="tDisp">0</div>
        </div>
        <div class="proc-tile clickable fo-t-pend" data-status="pending" tabindex="0" title="Click to see orders with plants still pending">
            <span class="tile-ic"><i class="fa fa-hourglass-half"></i></span>
            <div class="lbl">Plants pending<div class="fo-tsub" id="tPendOrders">0 orders</div></div>
            <div class="val" id="tPend">0</div>
        </div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Farmer name, mobile or order no.">
            </div>
            <div class="pf-field">
                <label for="fStatus">Dispatch status</label>
                <select class="form-control" id="fStatus">
                    <option value="">All orders</option>
                    <option value="pending">Plants pending</option>
                    <option value="none">Nothing dispatched yet</option>
                    <option value="part">Part dispatched</option>
                    <option value="done">Fully dispatched</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="fCrop">Crop</label>
                <select class="form-control fo-s2" id="fCrop"><option value="">All crops</option></select>
            </div>
            <div class="pf-field">
                <label for="fVariety">Variety</label>
                <select class="form-control fo-s2" id="fVariety"><option value="">All varieties</option></select>
            </div>
            <div class="pf-field">
                <label for="fDistrict">District</label>
                <select class="form-control fo-s2" id="fDistrict"><option value="">All districts</option></select>
            </div>
            <?php $foLock = $foAdmin ? '' : ' disabled title="Only an admin can change the order dates"'; ?>
            <div class="pf-field pf-date">
                <label for="fFrom">Order date from<?php if ($foAdmin): ?> <span class="fo-admin-tag">admin</span><?php endif; ?></label>
                <input type="date" class="form-control" id="fFrom" value="<?php echo htmlspecialchars($foRange['from']); ?>"<?php echo $foLock; ?>>
            </div>
            <div class="pf-field pf-date">
                <label for="fTo">Order date to</label>
                <input type="date" class="form-control" id="fTo" value="<?php echo htmlspecialchars($foRange['to']); ?>"<?php echo $foLock; ?>>
            </div>
            <?php if ($foAdmin): ?>
            <div class="pf-field fo-period-field">
                <label for="fPeriod">Period</label>
                <select class="form-control" id="fPeriod" title="Quick choice of order dates">
                    <option value="3">Last 3 months</option>
                    <option value="6">Last 6 months</option>
                    <option value="12">Last 12 months</option>
                    <option value="all">All dates</option>
                    <option value="custom">Own dates</option>
                </select>
            </div>
            <?php endif; ?>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" id="btnClear">Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download as Excel (CSV)"><i class="fa fa-file-excel-o"></i> Excel</button>
                <button type="button" class="btn btn-light btn-sm" id="btnReload" title="Refresh"><i class="fa fa-refresh"></i></button>
            </div>
        </div>
        <div class="pf-summary fo-sumbar">
            <span id="fCount">Loading&hellip;</span>
            <div class="btn-group btn-group-sm" role="group" aria-label="List view">
                <button type="button" class="btn btn-light fo-view-btn active" data-view="farmer" aria-pressed="true" title="One line per farmer; click a farmer to see the orders">Farmer wise</button>
                <button type="button" class="btn btn-light fo-view-btn" data-view="order" aria-pressed="false" title="One line per order; click an order to see the plants">Order wise</button>
            </div>
        </div>
        <div class="proc-table-wrap">
            <table class="table proc-table fo-table">
                <thead id="foHead"></thead>
                <tbody id="foBody"><tr><td class="proc-empty">Loading&hellip;</td></tr></tbody>
                <tfoot id="foFoot"></tfoot>
            </table>
        </div>
        <div class="fo-note">
            Click a line to see its detail. <b>Ordered</b> = plants in the farmer's sales order (cancelled orders and lines are left out).
            <b>Dispatched</b> = plants on dispatched invoices (old orders without an invoice: lines marked dispatched).
            <b>Pending</b> = ordered &minus; dispatched. <b>Loading</b> = on an invoice that is being loaded, not dispatched yet (still in pending).
        </div>
    </div>
</div>

<?php include('../../footer.php'); ?>
<script src="<?php echo htmlspecialchars($fov('report/farmer_orders/js/farmer_orders.js')); ?>"></script>
