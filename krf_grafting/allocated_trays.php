<?php
/* Grafting Process > Allocated Trays (user, 2026-12-10): every labour allocation (all orders) for the days picked, after Labour Allocation.
   Same actions as the Stickers page of one order: View stickers, Print, Print all not printed (QZ Tray), delete / remove not scanned.
   Uses js/labour_stickers.js with data-mode="all" (action sticker_list with from / to). */
include('../header.php');
include_once('functions/graft_functions.php');
$gfWeekFrom = date('Y-m-d', strtotime('monday this week'));
$gfWeekTo = date('Y-m-d', strtotime('sunday this week'));
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfStickerPage" data-projectid="<?php echo (int) $projectid; ?>" data-mode="all">

    <div class="gf-head">
        <div class="t"><h4><i class="fa fa-th-list"></i> Allocated Trays</h4>
            <span class="muted">Trays given to labours on Labour Allocation, all orders. View or print their stickers.</span></div>
        <button type="button" class="btn btn-gf" id="stAll" title="Print the stickers not printed yet of the rows shown"><i class="fa fa-print"></i> Print all not printed</button>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fFrom">Allocation date from</label>
                <input type="date" class="form-control" id="fFrom" data-wf="all,today" value="<?php echo $gfWeekFrom; ?>">
            </div>
            <div class="gf-field">
                <label for="fTo">To</label>
                <input type="date" class="form-control" id="fTo" value="<?php echo $gfWeekTo; ?>">
            </div>
            <div class="gf-field">
                <label for="fUnit">Grafting unit</label>
                <select class="form-control" id="fUnit"><option value="">All grafting units</option></select>
            </div>
            <div class="gf-field">
                <label for="fPrint">Stickers</label>
                <select class="form-control" id="fPrint">
                    <option value="">All</option>
                    <option value="new">Not printed</option>
                    <option value="printed">All printed</option>
                    <option value="open">Not all scanned</option>
                </select>
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Labour name or ID, order no. or product">
            </div>
            <button type="button" class="btn btn-light border" id="btnClear"><i class="fa fa-eraser"></i> Clear filters</button>
        </div>
        <div class="gf-count" id="gfCount"></div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list la-list">
                <thead>
                    <tr><th class="num">Sr.</th><th>Date</th><th>Labour ID</th><th>Labour</th><th>Order no.</th><th>Product</th><th>Grafting unit</th>
                        <th class="num">Trays</th><th class="num" title="Stickers printed">Printed</th><th class="num" title="Finished trays scanned on Tray Receive">Scanned</th><th>Allocated by</th><th></th></tr>
                </thead>
                <tbody id="stBody"><tr><td colspan="12" class="gf-empty">Loading…</td></tr></tbody>
                <tfoot id="stFoot"></tfoot>
            </table>
        </div>
    </div>
</div>
<!-- View the stickers of one allocation row -->
<div class="modal fade gf-modal" id="svModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="svTitle">Stickers</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="mb-2" id="svInfo"></div>
                <div class="sv-grid" id="svGrid"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-gf" id="svPrint"><i class="fa fa-print"></i> Print these</button>
            </div>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="../krf-orderandsales/js/qz-tray.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/labour_stickers.js'); ?>"></script>
