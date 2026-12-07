<?php
/*
 * Report > Sales Orders (report/sales_orders/index.php).
 * Every booked order with all statuses, one row per plant (crop + variety).
 * Opens on the last 1 month of bookings. Read only. Rules are at the top of ajax/sales_orders_ajax.php.
 */
include('../../header.php');
require_once __DIR__ . '/functions/sales_orders_functions.php';
$sorRange = sor_default_range();   // last 1 month by default
// Asset URL relative to this page, from a path under the app root, with a cache-busting version
$sorv = function (string $rel): string {
    $full = dirname(__DIR__, 2) . '/' . $rel;
    return '../../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($sorv('css/karjee_pages.css')); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($sorv('report/sales_orders/css/sales_orders.css')); ?>">

<div class="proc-page" id="sorPage">

    <div class="proc-head">
        <div>
            <h4>Sales Orders</h4>
            <div class="sub">Every order with its status: one line for each crop and variety in the order.</div>
        </div>
    </div>

    <div class="proc-tiles sor-tiles">
        <div class="proc-tile clickable sor-t-all" data-status="" tabindex="0" title="Show all orders">
            <span class="tile-ic"><i class="fa fa-file-text-o"></i></span>
            <div class="lbl">Orders<div class="sor-tsub" id="tFarmers">0 farmers</div></div>
            <div class="val" id="tOrders">0</div>
        </div>
        <div class="proc-tile clickable sor-t-qty" data-status="active" tabindex="0" title="Click to see all orders except cancelled">
            <span class="tile-ic"><i class="fa fa-pagelines"></i></span>
            <div class="lbl">Plants ordered<div class="sor-tsub">without cancelled</div></div>
            <div class="val" id="tPlants">0</div>
        </div>
        <div class="proc-tile clickable sor-t-amt" data-status="active" tabindex="0" title="Click to see all orders except cancelled">
            <span class="tile-ic"><i class="fa fa-inr"></i></span>
            <div class="lbl">Amount<div class="sor-tsub">without cancelled</div></div>
            <div class="val" id="tAmount">0</div>
        </div>
        <div class="proc-tile clickable sor-t-open" data-status="open" tabindex="0" title="Click to see plants not fully dispatched yet (confirmed, allocated, loading, part dispatched)">
            <span class="tile-ic"><i class="fa fa-hourglass-half"></i></span>
            <div class="lbl">To dispatch<div class="sor-tsub" id="tOpenRows">0 lines</div></div>
            <div class="val" id="tOpen">0</div>
        </div>
        <div class="proc-tile clickable sor-t-disp" data-status="Dispatched" tabindex="0" title="Click to see dispatched plants">
            <span class="tile-ic"><i class="fa fa-truck"></i></span>
            <div class="lbl">Dispatched<div class="sor-tsub" id="tDispRows">0 lines</div></div>
            <div class="val" id="tDisp">0</div>
        </div>
        <div class="proc-tile clickable sor-t-can" data-status="Cancelled" tabindex="0" title="Click to see cancelled orders and lines">
            <span class="tile-ic"><i class="fa fa-ban"></i></span>
            <div class="lbl">Cancelled<div class="sor-tsub" id="tCanRows">0 lines</div></div>
            <div class="val" id="tCan">0</div>
        </div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Farmer name, phone or order no.">
            </div>
            <div class="pf-field sor-farmer-field">
                <label for="fFarmer">Farmer</label>
                <select class="form-control sor-s2" id="fFarmer"><option value="">All farmers</option></select>
            </div>
            <div class="pf-field">
                <label for="fStatus">Status</label>
                <select class="form-control" id="fStatus">
                    <option value="">All statuses</option>
                    <option value="active">All except cancelled</option>
                    <option value="open">To dispatch (not fully sent)</option>
                    <option value="Draft">Draft</option>
                    <option value="Pending approval">Pending approval</option>
                    <option value="Emergency sowing">Emergency sowing</option>
                    <option value="Confirmed">Confirmed</option>
                    <option value="Allocated">Allocated</option>
                    <option value="Loading">Loading</option>
                    <option value="Part dispatched">Part dispatched</option>
                    <option value="Dispatched">Dispatched</option>
                    <option value="Cancelled">Cancelled</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="fCrop">Crop</label>
                <select class="form-control sor-s2" id="fCrop"><option value="">All crops</option></select>
            </div>
            <div class="pf-field">
                <label for="fVariety">Variety</label>
                <select class="form-control sor-s2" id="fVariety"><option value="">All varieties</option></select>
            </div>
            <div class="pf-field pf-date">
                <label for="fFrom">Booking date from</label>
                <input type="date" class="form-control" id="fFrom" value="<?php echo htmlspecialchars($sorRange['from']); ?>">
            </div>
            <div class="pf-field pf-date">
                <label for="fTo">Booking date to</label>
                <input type="date" class="form-control" id="fTo" value="<?php echo htmlspecialchars($sorRange['to']); ?>">
            </div>
            <div class="pf-field sor-period-field">
                <label for="fPeriod">Period</label>
                <select class="form-control" id="fPeriod" title="Quick choice of booking dates">
                    <option value="1">Last 1 month</option>
                    <option value="3">Last 3 months</option>
                    <option value="6">Last 6 months</option>
                    <option value="12">Last 12 months</option>
                    <option value="all">All dates</option>
                    <option value="custom">Own dates</option>
                </select>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" id="btnClear">Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download as Excel (CSV)"><i class="fa fa-file-excel-o"></i> Excel</button>
                <button type="button" class="btn btn-light btn-sm" id="btnReload" title="Refresh"><i class="fa fa-refresh"></i></button>
            </div>
        </div>
        <div class="pf-summary"><span id="fCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table sor-table">
                <thead id="sorHead"></thead>
                <tbody id="sorBody"><tr><td class="proc-empty">Loading&hellip;</td></tr></tbody>
                <tfoot id="sorFoot"></tfoot>
            </table>
        </div>
        <div class="sor-note">
            One line for each crop and variety of an order (an order with 2 crops of 2 varieties each shows 4 lines).
            <b>Total order</b> = plants ordered, <b>Amount</b> = amount of that line as saved on the order.
            Confirmed orders show the sales order (with later changes and dispatch status); others show the booking.
            Totals do not count cancelled lines (except when you choose the Cancelled status).
        </div>
    </div>
</div>

<?php include('../../footer.php'); ?>
<script src="<?php echo htmlspecialchars($sorv('report/sales_orders/js/sales_orders.js')); ?>"></script>
