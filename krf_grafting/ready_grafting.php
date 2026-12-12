<?php
/* Polyhouse > Mark Ready for Grafting (sql 36): scan one tray of a bed; the bed's Polyhouse trays of that order and side become Ready for Grafting. */
include('../header.php');
include_once('functions/graft_functions.php');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfReadyPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t">
            <h4><i class="fa fa-check-square-o"></i> Mark Ready for Grafting</h4>
            <span class="sub">Scan one tray of a bed: all trays of that order (root or scion) in that bed become Ready for Grafting. Only Ready for Grafting plants can be allocated to a grafting demand.</span>
        </div>
    </div>

    <div class="gf-card">
        <div class="ld-scan">
            <label for="rgCode"><i class="fa fa-barcode"></i> Scan one tray of a bed</label>
            <div class="d-flex">
                <input type="text" class="form-control" id="rgCode" placeholder="Scan or type the tray barcode, then Enter" autocomplete="off">
                <button type="button" class="btn btn-gf ml-2" id="rgScan"><i class="fa fa-search"></i> Scan tray</button>
                <button type="button" class="btn btn-gf-o ml-2 text-nowrap" id="rgCam"><i class="fa fa-camera"></i> Camera</button>
            </div>
            <div class="dc-cam" id="rgCamBox" style="display:none">
                <div id="rgReader"></div>
                <div class="dc-last" id="rgCamTxt">Point the camera at a tray barcode.</div>
            </div>
        </div>
        <div id="rgResult"></div>
        <div class="gf-msg gf-warn mt-2" id="rgMsg"></div>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fFrom">Marked from</label>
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
                    <option value="Active" selected>Marked</option>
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
                        <th class="num">Sr.</th><th>Marked at</th><th>Order no. · Client</th><th>Product</th><th>Side</th>
                        <th>Location / Polyhouse</th><th>Bed</th><th class="num">Trays</th><th class="num">Plants</th><th class="num" title="Trays of this mark still Ready for Grafting now">Still ready</th>
                        <th>Marked by</th><th>Status</th><th></th>
                    </tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="13" class="gf-empty">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/ready_grafting.js'); ?>"></script>
