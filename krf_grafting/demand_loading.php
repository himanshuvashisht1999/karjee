<?php
/* Polyhouse > Grafting Demand Loading: scan one tray per allocated bed; its allocated trays move for grafting. */
include('../header.php');
include_once('functions/graft_functions.php');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfLoadPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t">
            <h4><i class="fa fa-barcode"></i> Grafting Demand Loading</h4>
            <span class="sub">Allocated grafting demands. Open a demand and scan one tray of each bed: the allocated trays of that bed move for grafting.</span>
        </div>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fFrom">Grafting date from</label>
                <input type="date" class="form-control" id="fFrom" data-wf="all,today">
            </div>
            <div class="gf-field">
                <label for="fTo">To</label>
                <input type="date" class="form-control" id="fTo">
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Demand no., order no., product or client">
            </div>
            <div class="gf-field">
                <label for="fState">Loading</label>
                <select class="form-control" id="fState">
                    <option value="todo" selected>To load</option>
                    <option value="done">Fully loaded</option>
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
                        <th rowspan="2">Sr.</th><th rowspan="2">Demand no.</th><th rowspan="2" title="The day the demand was made">Demand date</th><th rowspan="2" title="Expected grafting date, from the Grafting Plan">Grafting date</th><th rowspan="2">Order no. · Client</th>
                        <th rowspan="2">Product</th><th rowspan="2">Grafting unit</th>
                        <th colspan="2" class="grp gp-hr">Root trays</th><th colspan="2" class="grp gp-hs">Scion trays</th>
                        <th rowspan="2">Beds loaded</th><th rowspan="2">Loading</th>
                    </tr>
                    <tr>
                        <th class="num">Allocated</th><th class="num">Loaded</th>
                        <th class="num">Allocated</th><th class="num">Loaded</th>
                    </tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="13" class="gf-empty">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Load one demand: scan a tray per bed -->
<div class="modal fade gf-modal" id="loadModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg gf-alloc-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Load demand <span id="ldNo"></span></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="mb-2" id="ldInfo"></div>
                <div class="ld-scan">
                    <label for="ldCode"><i class="fa fa-barcode"></i> Scan one tray of a bed</label>
                    <div class="d-flex">
                        <input type="text" class="form-control" id="ldCode" placeholder="Scan or type the tray barcode, then Enter" autocomplete="off">
                        <button type="button" class="btn btn-gf ml-2" id="ldScan"><i class="fa fa-search"></i> Scan tray</button>
                        <button type="button" class="btn btn-gf-o ml-2 text-nowrap" id="ldCam"><i class="fa fa-camera"></i> Camera</button>
                    </div>
                    <div class="dc-cam" id="ldCamBox" style="display:none">
                        <div id="ldReader"></div>
                        <div class="dc-last" id="ldCamTxt">Point the camera at a tray barcode of a bed.</div>
                    </div>
                </div>
                <div id="ldResult"></div>
                <div class="gf-msg gf-warn mt-2" id="ldMsg"></div>
                <h6 class="mt-3 mb-1">Beds of this demand</h6>
                <div id="ldBeds"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/demand_loading.js'); ?>"></script>
