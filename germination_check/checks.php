<?php
include('../header.php');
include_once('functions/gc_functions.php');
?>
<link rel="stylesheet" href="<?php echo gc_asset('css/germination.css'); ?>">

<div class="gc-page" id="gcList">

    <div class="gc-head">
        <div class="title">
            <a href="<?php echo gc_h(gc_link('index.php')); ?>" class="gc-back"><i class="fa fa-arrow-left"></i> Orders</a>
            <h4>All Checks</h4>
            <span class="sub">Check at least <?php echo GC_MIN_PERCENT; ?>% of a production order's trays and see how many seeds came up.</span>
        </div>
        <div class="actions">
            <a class="btn btn-light btn-sm" id="btnTraining" href="export_training.php" title="Camera-counted trays with every cavity labelled, ready to upload to Roboflow">
                <i class="fa fa-download"></i> Training data for Roboflow</a>
        </div>
    </div>

    <div class="gc-tiles">
        <div class="gc-tile t-amber" data-quick="open"><div class="ic"><i class="fa fa-hourglass-half"></i></div>
            <div><div class="lbl">Checks open</div><div class="val" id="tOpen">0</div></div></div>
        <div class="gc-tile t-green" data-quick="done"><div class="ic"><i class="fa fa-check"></i></div>
            <div><div class="lbl">Checks finished</div><div class="val" id="tDone">0</div></div></div>
        <div class="gc-tile t-teal" data-quick=""><div class="ic"><i class="fa fa-seedling"></i></div>
            <div><div class="lbl">Average germination</div><div class="val" id="tAvg">-</div></div></div>
        <div class="gc-tile t-red" data-quick="low"><div class="ic"><i class="fa fa-exclamation-triangle"></i></div>
            <div><div class="lbl">Low germination (below <?php echo GC_LOW_PCT; ?>%)</div><div class="val" id="tLow">0</div></div></div>
        <div class="gc-tile t-slate" data-quick="all"><div class="ic"><i class="fa fa-th"></i></div>
            <div><div class="lbl">Trays checked</div><div class="val" id="tTrays">0</div></div></div>
    </div>

    <div class="gc-card">
        <div class="gc-filters">
            <div class="f grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Order no, product or check no">
            </div>
            <div class="f gc-more">
                <label for="fStatus">Status</label>
                <select class="form-control" id="fStatus">
                    <option value="">Open and finished</option>
                    <option value="Open">Open</option>
                    <option value="Completed">Finished</option>
                    <option value="Cancelled">Cancelled</option>
                    <option value="all">All</option>
                </select>
            </div>
            <div class="f gc-more">
                <label for="fFrom">Check date from</label>
                <input type="date" class="form-control" id="fFrom">
            </div>
            <div class="f gc-more">
                <label for="fTo">Check date to</label>
                <input type="date" class="form-control" id="fTo">
            </div>
            <button type="button" class="btn btn-light btn-sm gc-phone-btn" id="btnMoreF"><i class="fa fa-filter"></i> Filters</button>
            <div class="fa-btns gc-more">
                <button type="button" class="btn btn-light btn-sm" id="btnClear">Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport"><i class="fa fa-file-excel"></i><span class="hide-phone"> Download</span></button>
            </div>
        </div>
        <div class="gc-count" id="fCount">Loading&hellip;</div>
        <div class="gc-table-wrap gc-desk">
            <table class="gc-table" id="listTable">
                <thead>
                    <tr>
                        <th class="num">Sr.</th><th>Check no</th><th>Check date</th><th>Order no</th><th>Product</th><th>Part</th>
                        <th class="num">Days after sowing</th><th class="num">Trays in order</th><th class="num">Trays checked</th>
                        <th class="num">Cavities checked</th><th class="num">Germinated</th><th class="num">Failed</th>
                        <th class="num">Germination %</th><th class="num">Failure %</th><th>Status</th><th>Started by</th>
                    </tr>
                </thead>
                <tbody id="listBody"><tr><td colspan="16" class="gc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
        <div class="gc-cards gc-phone" id="listCards"></div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo gc_asset('js/gc_common.js'); ?>"></script>
<script src="<?php echo gc_asset('js/gc_list.js'); ?>"></script>
