<?php
/* Polyhouse > Open Sale Demand Loading: scan one tray of each bed of an open sale demand; its trays move for open sale. */
include('../header.php');
include_once('functions/osd_functions.php');
?>
<link rel="stylesheet" href="<?php echo osd_asset('../krf_grafting/css/grafting.css'); ?>">
<link rel="stylesheet" href="<?php echo osd_asset('css/osd.css'); ?>">

<div class="gf-page" id="osdLoadPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t">
            <h4><i class="fa fa-barcode"></i> Open Sale Demand Loading</h4>
            <span class="sub">Open sale demands from Dispatch Management. Open a demand and scan one tray of each bed: the trays of that bed move for open sale.</span>
        </div>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fFrom">Demand date from</label>
                <input type="date" class="form-control" id="fFrom">
            </div>
            <div class="gf-field">
                <label for="fTo">To</label>
                <input type="date" class="form-control" id="fTo">
            </div>
            <div class="gf-field">
                <label for="fPh">Polyhouse</label>
                <select class="form-control" id="fPh"><option value="">All polyhouses</option></select>
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Demand no., variety, bed or centre">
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
            <table class="gf-table">
                <thead>
                    <tr>
                        <th rowspan="2">Sr.</th><th rowspan="2">Demand no.</th><th rowspan="2">Demand date</th><th rowspan="2">Location</th><th rowspan="2">Polyhouse</th>
                        <th rowspan="2">Variety</th><th rowspan="2">Open sale centre</th>
                        <th colspan="2" class="grp">Trays</th><th colspan="2" class="grp">Plants</th>
                        <th rowspan="2">Beds loaded</th><th rowspan="2">Vehicle</th><th rowspan="2">Loading</th>
                    </tr>
                    <tr>
                        <th class="num grp">To take</th><th class="num">Loaded</th>
                        <th class="num grp">To take</th><th class="num">Loaded</th>
                    </tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="14" class="gf-empty">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Load one demand: scan a tray per bed -->
<div class="modal fade gf-modal os-modal" id="loadModal" tabindex="-1" role="dialog" aria-hidden="true">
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
                        <button type="button" class="btn btn-gf ml-2 text-nowrap" id="ldScan"><i class="fa fa-search"></i> Scan tray</button>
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
<script src="<?php echo osd_asset('../krf_grafting/js/grafting_common.js'); ?>"></script>
<script src="<?php echo osd_asset('js/osd_common.js'); ?>"></script>
<script src="<?php echo osd_asset('js/osd_loading.js'); ?>"></script>
