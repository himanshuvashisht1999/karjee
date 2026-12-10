<?php
/* Grafting Process > Labour Allocation: one row per production order with root / scion left; Allocate opens labour_allocate.php. */
include('../header.php');
include_once('functions/graft_functions.php');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfLabourPage" data-projectid="<?php echo (int) $projectid; ?>" data-key="<?php echo htmlspecialchars(urlencode($key)); ?>">

    <div class="gf-head">
        <div class="t"><h4><i class="fa fa-users"></i> Labour Allocation</h4></div>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fDate">Allocation day</label>
                <input type="date" class="form-control" id="fDate" data-wf-day value="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="gf-field">
                <label for="fUnit" title="Grafting unit where the trays are given; Allocate opens with it">Grafting unit</label>
                <select class="form-control" id="fUnit"><option value="">As per demand</option></select>
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Order no. or product">
            </div>
        </div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list la-list">
                <thead>
                    <tr>
                        <th>Sr.</th><th>Order no.</th><th>Product</th><th>Sowing date</th>
                        <th class="num gp-hr">Root left</th><th class="num gp-hs">Scion left</th><th class="num">Trays given that day</th><th></th>
                    </tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="8" class="gf-empty">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/labour_allocation.js'); ?>"></script>
