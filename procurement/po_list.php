<?php
include('../header.php');
include_once('functions/proc_functions.php');
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">

<div class="proc-page" id="poListPage">

    <div class="proc-head">
        <div>
            <h4>Purchase Orders</h4>
            <div class="sub">Seed orders and item orders sent to vendors. A new order starts as Draft. Open it to approve it; after that you can receive the goods.</div>
        </div>
        <div class="head-actions">
            <a class="btn btn-proc btn-sm" id="btnNewSeed" href="po_form.php?k=<?php echo urlencode($key); ?>&type=seed"><i class="fa fa-leaf"></i> New seed order</a>
            <a class="btn btn-proc btn-sm btn-proc-alt" id="btnNewItem" href="po_form.php?k=<?php echo urlencode($key); ?>&type=item"><i class="fa fa-cubes"></i> New item order</a>
        </div>
    </div>

    <div class="proc-tiles">
        <div class="proc-tile" data-set='{"fStatus":"Draft"}'><div class="lbl">Waiting for approval</div><div class="val" id="tDraft">0</div></div>
        <div class="proc-tile" data-set='{"fStatus":"open"}'><div class="lbl">Goods not yet received</div><div class="val" id="tOpen">0</div></div>
        <div class="proc-tile red" data-quick="late"><div class="lbl">Delivery is late</div><div class="val" id="tOverdue">0</div></div>
        <div class="proc-tile" data-all><div class="lbl">Total value (&#8377;)</div><div class="val" id="tValue">0</div></div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Order number or vendor name">
            </div>
            <div class="pf-field">
                <label for="fType">Order for</label>
                <select class="form-control" id="fType">
                    <option value="">Seeds and items</option>
                    <option value="SEED">Seeds</option>
                    <option value="ITEM">Other items</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="fStatus">Status</label>
                <select class="form-control" id="fStatus">
                    <option value="">All</option>
                    <option value="open">Not fully received</option>
                    <option value="Draft">Draft</option>
                    <option value="Approved">Approved</option>
                    <option value="Partial">Partly received</option>
                    <option value="Received">Received</option>
                    <option value="Closed">Completed</option>
                    <option value="Cancelled">Cancelled</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="fVendor">Vendor</label>
                <select class="form-control" id="fVendor"><option value="">All vendors</option></select>
            </div>
            <div class="pf-field pf-date">
                <label for="fFrom">Order date from</label>
                <input type="date" class="form-control" id="fFrom">
            </div>
            <div class="pf-field pf-date">
                <label for="fTo">Order date to</label>
                <input type="date" class="form-control" id="fTo">
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" data-clear-filters>Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download this list as an Excel file"><i class="fa fa-file-excel-o"></i> Excel</button>
            </div>
        </div>
        <div class="pf-summary"><span id="fCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table">
                <thead>
                    <tr>
                        <th>Order no.</th><th>Order for</th><th>Order date</th><th>Vendor</th><th>Deliver to store</th><th class="num">Items</th>
                        <th class="num">Amount (&#8377;)</th><th>Delivery by</th><th>Received</th><th>Status</th><th class="row-actions"></th>
                    </tr>
                </thead>
                <tbody id="listBody"><tr><td colspan="11" class="proc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script src="<?php echo proc_asset('js/po_list.js'); ?>"></script>
