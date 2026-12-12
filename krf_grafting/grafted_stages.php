<?php
/* Polyhouse > Grafted Tray Stages (sql 38): grafted trays received in the polyhouse go Hardening -> Clip Stick Removal -> Ready to Sale (then dispatch);
   trays emptied when plants are put together -> Empty After Shifting. Scan one tray: the step works on its order's trays in that bed. */
include('../header.php');
include_once('functions/graft_functions.php');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfStagePage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t">
            <h4><i class="fa fa-leaf"></i> Grafted Tray Stages</h4>
            <span class="sub">Grafted trays received from grafting are in Hardening. Then Clip Stick Removal, then Ready to Sale: only Ready to Sale trays can be loaded and dispatched.
                Scan one tray: the step works on the trays of its order in that bed.</span>
        </div>
    </div>

    <div class="gf-card">
        <div class="ld-scan">
            <label for="gsCode"><i class="fa fa-barcode"></i> Scan one grafted tray of a bed</label>
            <div class="d-flex">
                <input type="text" class="form-control" id="gsCode" placeholder="Scan or type the tray barcode, then Enter" autocomplete="off">
                <button type="button" class="btn btn-gf ml-2" id="gsScan"><i class="fa fa-search"></i> Scan tray</button>
                <button type="button" class="btn btn-gf-o ml-2 text-nowrap" id="gsCam"><i class="fa fa-camera"></i> Camera</button>
            </div>
            <div class="dc-cam" id="gsCamBox" style="display:none">
                <div id="gsReader"></div>
                <div class="dc-last" id="gsCamTxt">Point the camera at a tray barcode.</div>
            </div>
        </div>
        <div id="gsResult"></div>
        <div class="gf-msg gf-warn mt-2" id="gsMsg"></div>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field grow">
                <label for="bSearch">Beds now: search</label>
                <input type="search" class="form-control" id="bSearch" placeholder="Order no., product, client, location, polyhouse or bed">
            </div>
            <div class="gf-field">
                <label for="bStage">Show</label>
                <select class="form-control" id="bStage">
                    <option value="">All stages</option>
                    <option value="Hardening">Has Hardening</option>
                    <option value="Clip Stick Removal">Has Clip Stick Removal</option>
                    <option value="Readytosale">Has Ready to Sale</option>
                </select>
            </div>
            <button type="button" class="btn btn-gf" id="bReload"><i class="fa fa-refresh"></i> Refresh</button>
        </div>
        <div class="gf-count" id="bCount"></div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list">
                <thead>
                    <tr>
                        <th class="num">Sr.</th><th>Location / Polyhouse</th><th>Bed</th><th>Order no. · Client</th><th>Product</th>
                        <th class="num" title="Trays (plants) and days since the oldest tray came in">Hardening</th>
                        <th class="num">Clip Stick Removal</th><th class="num">Ready to Sale</th><th class="num">Total trays</th><th></th>
                    </tr>
                </thead>
                <tbody id="bBody"><tr><td colspan="10" class="gf-empty">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fFrom">Steps done from</label>
                <input type="date" class="form-control" id="fFrom">
            </div>
            <div class="gf-field">
                <label for="fTo">To</label>
                <input type="date" class="form-control" id="fTo">
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Order no., product, client, polyhouse, bed or tray">
            </div>
            <div class="gf-field">
                <label for="fState">Show</label>
                <select class="form-control" id="fState">
                    <option value="Active" selected>Done</option>
                    <option value="Undone">Undone</option>
                    <option value="">All</option>
                </select>
            </div>
            <button type="button" class="btn btn-light border" id="btnClear"><i class="fa fa-eraser"></i> Clear filters</button>
            <button type="button" class="btn btn-gf" id="btnReload"><i class="fa fa-refresh"></i> Refresh</button>
        </div>
        <div class="gf-count" id="gfCount"></div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list">
                <thead>
                    <tr>
                        <th class="num">Sr.</th><th>Done at</th><th>Order no. · Client</th><th>Product</th><th>Location / Polyhouse</th><th>Bed</th>
                        <th>Step</th><th class="num">Trays</th><th class="num">Plants</th><th>Done by</th><th>Status</th><th></th>
                    </tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="12" class="gf-empty">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/grafted_stages.js'); ?>"></script>
