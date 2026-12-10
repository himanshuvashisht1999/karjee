<?php
/* Grafting Process > Labour Allocation > Stickers: allocation rows of one production order (date, labour, trays, unit), print their tray stickers.
   Opened from the Stickers button on Labour Allocation; not in the menu. */
include('../header.php');
include_once('functions/graft_functions.php');
$gfOrder = trim((string) ($_GET['order'] ?? ''));
$gfIframe = (($_GET['iframe'] ?? '') === 'true') ? '&iframe=true' : '';
$gfBack = 'labour_allocation.php?k=' . urlencode($key) . $gfIframe;
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfStickerPage" data-projectid="<?php echo (int) $projectid; ?>" data-order="<?php echo htmlspecialchars($gfOrder); ?>">

    <div class="gf-head">
        <div class="t"><h4><a href="<?php echo htmlspecialchars($gfBack); ?>" class="la-back" title="Back"><i class="fa fa-arrow-left"></i></a>
            Stickers · Order <?php echo htmlspecialchars($gfOrder); ?></h4></div>
        <button type="button" class="btn btn-gf" id="stAll"><i class="fa fa-print"></i> Print all not printed</button>
    </div>

    <div class="gf-card">
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list la-list">
                <thead>
                    <tr><th>Sr.</th><th>Date</th><th>Labour ID</th><th>Labour</th><th>Grafting unit</th>
                        <th class="num">Trays</th><th class="num">Printed</th><th class="num">Scanned</th><th></th></tr>
                </thead>
                <tbody id="stBody"><tr><td colspan="9" class="gf-empty">Loading…</td></tr></tbody>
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
