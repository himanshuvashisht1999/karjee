<?php
/* Grafting Process > Tray Tracking: grafted trays finished by the labours, received (scanned on Tray Receive) and still in their grafting unit:
 * one row per rack / bed + level with trays and plants; click a row = its trays per order with the expected dispatch date. Filters: grafting unit, rack, level, dispatch from / to. */
include('../header.php');
include_once('functions/graft_functions.php');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfTrackPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t"><h4><i class="fa fa-map-marker"></i> Tray Tracking</h4></div>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fUnit">Grafting unit</label>
                <select class="form-control" id="fUnit"><option value="">All grafting units</option></select>
            </div>
            <div class="gf-field">
                <label for="fRack">Rack / bed</label>
                <select class="form-control" id="fRack"><option value="">All racks</option></select>
            </div>
            <div class="gf-field">
                <label for="fLevel">Level</label>
                <select class="form-control" id="fLevel"><option value="">All levels</option></select>
            </div>
            <div class="gf-field">
                <label for="fFrom">Dispatch from</label>
                <input type="date" class="form-control" id="fFrom" data-wf="all,today">
            </div>
            <div class="gf-field">
                <label for="fTo">Dispatch to</label>
                <input type="date" class="form-control" id="fTo">
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Order, product or tray">
            </div>
            <button type="button" class="btn btn-light border" id="btnClear" title="Clear the filters"><i class="fa fa-times"></i></button>
            <button type="button" class="btn btn-gf-o" id="btnDownload"><i class="fa fa-download"></i> Download</button>
        </div>
        <div class="gf-count" id="gfCount"></div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list rp-table">
                <thead>
                    <tr>
                        <th>Sr.</th><th>Grafting unit</th><th>Location</th><th>Rack / bed</th><th>Level</th><th class="num">Trays</th><th class="num">Plants</th><th class="text-center">View</th>
                    </tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="8" class="gf-empty">Loading…</td></tr></tbody>
                <tfoot id="gfFoot"></tfoot>
            </table>
        </div>
    </div>
</div>

<div class="modal fade gf-modal" id="ttModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg tt-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="ttTitle">Trays</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="gf-count" id="ttInfo"></div>
                <div class="gf-alloc-side">
                    <table class="gf-table gf-mini">
                        <thead><tr><th>Sr.</th><th>Order no.</th><th>Product</th><th class="num">Trays</th><th class="num">Plants</th><th>Expected dispatch</th></tr></thead>
                        <tbody id="ttBody"></tbody>
                        <tfoot id="ttFoot"></tfoot>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-gf-o" id="ttDownload"><i class="fa fa-download"></i> Download</button>
                <button type="button" class="btn btn-light border" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/tray_tracking.js'); ?>"></script>
